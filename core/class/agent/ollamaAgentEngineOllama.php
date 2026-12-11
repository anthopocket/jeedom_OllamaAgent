<?php
/* Moteur Ollama : appels /api/chat (au fil de l'eau), modèles chargés, secours quand Claude ne répond pas */

trait ollamaAgentEngineOllama {

    /**
     * Envoi d'une requête /api/chat à Ollama.
     * Retourne ['ok' => bool, 'data' => array|null, 'error' => string, 'http' => int, 'raw' => string]
     */
    /**
     * Envoi d'une requête /api/chat à Ollama, réponse reçue au fil de l'eau (stream).
     * $timeout = temps maximal SANS RIEN recevoir (lecture du contexte, puis entre deux morceaux) :
     * un modèle lent mais qui avance n'est plus coupé. Plafond total : 4 × $timeout.
     * Retourne ['ok' => bool, 'data' => array|null, 'error' => string, 'http' => int, 'raw' => string]
     */
    public static function chatOllama($payload, $timeout = 300, $interruptible = false) {
        $ollamaUrl = rtrim(config::byKey('ollama_url', 'ollamaAgent', 'http://127.0.0.1:11434'), '/');
        $endpoint = $ollamaUrl . '/api/chat';
        $payload['stream'] = true;
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        log::add('ollamaAgent', 'debug', '[chatOllama] POST ' . $endpoint . ' modèle=' . ($payload['model'] ?? '?') . ' outils=' . (isset($payload['tools']) ? count($payload['tools']) : 0) . ' taille=' . round(strlen($body) / 1024, 1) . ' Ko timeout=' . $timeout . 's');

        $t0 = microtime(true);
        $state = ['buf' => '', 'raw' => '', 'content' => '', 'thinking' => '', 'tool_calls' => [], 'done' => false, 'final' => [], 'error' => '', 'first' => 0.0, 'role' => 'assistant'];
        $ch = curl_init($endpoint);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_TIMEOUT, max(60, $timeout * 4));
        curl_setopt($ch, CURLOPT_LOW_SPEED_LIMIT, 1);
        curl_setopt($ch, CURLOPT_LOW_SPEED_TIME, max(10, $timeout));
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, $chunk) use (&$state, $t0) {
            if ($state['first'] == 0.0) {
                $state['first'] = microtime(true) - $t0;
            }
            if (strlen($state['raw']) < 4000) {
                $state['raw'] .= substr($chunk, 0, 4000 - strlen($state['raw']));
            }
            $state['buf'] .= $chunk;
            while (($pos = strpos($state['buf'], "\n")) !== false) {
                self::streamLine(substr($state['buf'], 0, $pos), $state);
                $state['buf'] = substr($state['buf'], $pos + 1);
            }
            return strlen($chunk);
        });
        // coupure de la connexion (Ollama arrête alors la génération) :
        //  - bouton « Arrêter les demandes en cours » (toujours)
        //  - un agent prioritaire (vision) démarre (demandes interruptibles seulement)
        $lastCheck = 0.0;
        $stopped = false;
        curl_setopt($ch, CURLOPT_NOPROGRESS, false);
        curl_setopt($ch, CURLOPT_PROGRESSFUNCTION, function () use (&$lastCheck, &$stopped, $interruptible, $t0) {
            $now = microtime(true);
            if ($now - $lastCheck < 0.25) {
                return 0;
            }
            $lastCheck = $now;
            if (self::stopRequested($t0)) {
                $stopped = true;
                return 1;
            }
            return ($interruptible && self::priorityActive()) ? 1 : 0;
        });
        curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErrno = curl_errno($ch);
        $curlError = curl_error($ch);
        curl_close($ch);
        if (trim($state['buf']) !== '') {
            self::streamLine($state['buf'], $state);
        }

        $res = ['ok' => false, 'data' => null, 'error' => '', 'http' => $httpCode, 'raw' => $state['raw'], 'interrupted' => false, 'timeout' => false, 'stopped' => false];
        if ($stopped) {
            log::add('ollamaAgent', 'info', '[chatOllama] Demande arrêtée (bouton Arrêter)');
            $res['stopped'] = true;
            $res['error'] = 'Erreur : demande arrêtée (bouton Arrêter)';
            return $res;
        }
        if ($interruptible && $curlErrno == 42) {
            log::add('ollamaAgent', 'info', '[chatOllama] Demande interrompue : un agent prioritaire passe devant.');
            $res['interrupted'] = true;
            $res['error'] = 'Interrompu par un agent prioritaire';
            return $res;
        }
        if ($curlError) {
            $res['timeout'] = in_array($curlErrno, [28], true);
            $what = $state['first'] == 0.0 ? 'aucune réponse d\'Ollama en ' . round(microtime(true) - $t0) . ' s (lecture du contexte trop longue ?)' : 'Ollama s\'est arrêté de répondre';
            log::add('ollamaAgent', 'error', '[chatOllama] ' . $what . ' — cURL : ' . $curlError);
            $res['error'] = 'Erreur Ollama : ' . $what;
            return $res;
        }
        if ($httpCode < 200 || $httpCode >= 300) {
            log::add('ollamaAgent', 'error', '[chatOllama] HTTP ' . $httpCode . ' : ' . mb_substr($state['raw'], 0, 500));
            $res['error'] = 'Erreur Ollama (HTTP ' . $httpCode . ') : ' . mb_substr($state['error'] !== '' ? $state['error'] : $state['raw'], 0, 300);
            return $res;
        }
        if ($state['error'] !== '') {
            $res['error'] = 'Erreur Ollama : ' . $state['error'];
            log::add('ollamaAgent', 'error', '[chatOllama] ' . $state['error']);
            return $res;
        }
        $message = ['role' => $state['role'], 'content' => $state['content']];
        if ($state['thinking'] !== '') {
            $message['thinking'] = $state['thinking'];
        }
        if (!empty($state['tool_calls'])) {
            $message['tool_calls'] = $state['tool_calls'];
        }
        $data = $state['final'];
        $data['message'] = $message;
        $res['ok'] = true;
        $res['data'] = $data;
        $evalN = (int)($state['final']['prompt_eval_count'] ?? 0);
        $genN = (int)($state['final']['eval_count'] ?? 0);
        log::add('ollamaAgent', 'debug', '[chatOllama] Réponse en ' . round(microtime(true) - $t0, 1) . ' s (' . ($state['first'] > 0 ? '1er octet ' . round($state['first'], 1) . ' s' : 'rien reçu') . ($evalN ? ', contexte ' . $evalN . ' tokens' : '') . ($genN ? ', ' . $genN . ' tokens générés' : '') . ')');
        return $res;
    }

    /** Une ligne du flux Ollama (NDJSON) : on assemble contenu, réflexion et appels d'outils */
    private static function streamLine($line, &$state) {
        $line = trim($line);
        if ($line === '') {
            return;
        }
        $j = json_decode($line, true);
        if (!is_array($j)) {
            return;
        }
        if (isset($j['error'])) {
            $state['error'] = is_string($j['error']) ? $j['error'] : json_encode($j['error']);
            return;
        }
        $m = $j['message'] ?? [];
        if (isset($m['role'])) {
            $state['role'] = $m['role'];
        }
        $state['content'] .= (string)($m['content'] ?? '');
        $state['thinking'] .= (string)($m['thinking'] ?? '');
        if (!empty($m['tool_calls']) && is_array($m['tool_calls'])) {
            foreach ($m['tool_calls'] as $tc) {
                $state['tool_calls'][] = $tc;
            }
        }
        if (!empty($j['done']) || !isset($j['done'])) {
            $final = $j;
            unset($final['message']);
            $state['final'] = $final;
            $state['done'] = true;
        }
    }

    /** keep_alive envoyé à Ollama : -1 = toujours chargé, 0 = déchargé après la réponse, null = défaut Ollama (5 min) */
    public function keepAlive() {
        $keep = $this->getConfiguration('keep_model', '');
        if ($keep === '' && $this->agentType() == 'vision') {
            $keep = 'permanent';
        }
        switch ($keep) {
            case 'permanent':
                return -1;
            case 'decharger':
                return 0;
        }
        return null;
    }

    /**
     * keep_alive des appels PENDANT une demande : « décharger » ne doit pas vider la carte
     * entre deux tours d'outils, sinon le modèle est rechargé à chaque appel.
     */
    public function keepAliveDuring() {
        $k = $this->keepAlive();
        return $k === 0 ? '5m' : $k;
    }

    /** Décharge le modèle de la carte graphique (fin de demande, réglage « Décharger juste après ») */
    public static function unloadModel($model) {
        if (trim((string)$model) === '') {
            return;
        }
        if (self::ollamaRequest('POST', '/api/generate', ['model' => $model, 'keep_alive' => 0], 30) === null) {
            log::add('ollamaAgent', 'debug', '[Modèles] Déchargement de ' . $model . ' impossible (Ollama injoignable ?)');
        } else {
            log::add('ollamaAgent', 'debug', '[Modèles] ' . $model . ' déchargé');
        }
    }

    public function modelName() {
        $m = trim((string)$this->getConfiguration('model', ''));
        return $m === '' ? 'qwen2.5vl:7b' : $m;
    }

    /** Modèles des agents actifs réglés sur « Toujours chargé » */
    public static function permanentModels() {
        $out = [];
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if ($eq->keepAlive() === -1) {
                $out[$eq->modelName()] = ($eq->getConfiguration('cpu_only', 0) == 1);
            }
        }
        return $out;
    }

    private static function ollamaRequest($method, $path, $payload = null, $timeout = 10) {
        $url = rtrim(config::byKey('ollama_url', 'ollamaAgent', 'http://127.0.0.1:11434'), '/') . $path;
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        if ($method == 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        }
        $response = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($response === false || $code < 200 || $code >= 300) {
            return null;
        }
        $data = json_decode($response, true);
        return is_array($data) ? $data : [];
    }

    /** Modèles actuellement chargés dans Ollama : [nom => octets en VRAM] */
    public static function loadedModels() {
        $ps = self::ollamaRequest('GET', '/api/ps');
        if (!is_array($ps)) {
            return null;
        }
        $out = [];
        foreach ($ps['models'] ?? [] as $m) {
            $out[$m['name'] ?? ($m['model'] ?? '')] = (int)($m['size_vram'] ?? 0);
        }
        return $out;
    }

    /** Recharge les modèles « Toujours chargé » qui ne sont plus en mémoire */
    public static function warmPermanentModels() {
        $wanted = self::permanentModels();
        if (empty($wanted)) {
            return;
        }
        $loaded = self::loadedModels();
        if ($loaded === null) {
            log::add('ollamaAgent', 'debug', '[Modèles] Ollama injoignable : préchargement reporté.');
            return;
        }
        foreach ($wanted as $model => $cpuOnly) {
            $name = strpos($model, ':') === false ? $model . ':latest' : $model;
            if (isset($loaded[$model]) || isset($loaded[$name])) {
                continue;
            }
            log::add('ollamaAgent', 'info', '[Modèles] Rechargement du modèle permanent ' . $model);
            $payload = ['model' => $model, 'keep_alive' => -1];
            if ($cpuOnly) {
                $payload['options'] = ['num_gpu' => 0];
            }
            if (self::ollamaRequest('POST', '/api/generate', $payload, 180) === null) {
                log::add('ollamaAgent', 'warning', '[Modèles] Impossible de charger ' . $model);
            }
        }
    }

    /** Décharge tous les modèles chargés dans Ollama ; renvoie leurs noms */
    public static function unloadAll() {
        $loaded = self::loadedModels();
        if (!is_array($loaded)) {
            throw new Exception('Ollama injoignable');
        }
        foreach (array_keys($loaded) as $m) {
            self::unloadModel($m);
        }
        return array_keys($loaded);
    }

    /** Le contexte injecté directement (modèles sans outils, ou option cochée) */
    /**
     * Secours Ollama quand Claude ne répond pas : on laisse finir la vision en cours,
     * on décharge les modèles « toujours chargés » de la carte graphique pour faire de la place.
     * Ils sont rechargés à la fin de la demande (warmPermanentModels).
     */
    private function prepareFallback($model) {
        if (self::priorityActive()) {
            $this->checkAndUpdateCmd('statut', 'Secours Ollama : attente de la vision');
            self::waitPriority();
        }
        // agent réglé « Calcul sur le processeur » : pas besoin de libérer la carte
        foreach ($this->getConfiguration('cpu_only', 0) == 1 ? [] : self::permanentModels() as $m => $cpuOnly) {
            if (!$cpuOnly && $m !== $model) {
                log::add('ollamaAgent', 'info', '[Secours] Déchargement de ' . $m . ' pour laisser la carte à ' . $model);
                self::unloadModel($m);
            }
        }
        $this->checkAndUpdateCmd('statut', 'Analyse en cours (secours Ollama)...');
    }
}
