<?php
require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
require_once dirname(__FILE__) . '/ollamaAgentRepas.php';
require_once dirname(__FILE__) . '/ollamaAgentMessaging.php';
require_once dirname(__FILE__) . '/ollamaAgentData.php';
require_once dirname(__FILE__) . '/ollamaAgentClaude.php';

class ollamaAgent extends eqLogic {

    /* Types d'équipements (eqType_name) par famille radio — modifiables dans la configuration du plugin */
    const DEFAULT_ZIGBEE_TYPES = 'zigbee,z2m,zigbee2mqtt,deconz,zigate,zhaJeedom';
    const DEFAULT_ZWAVE_TYPES = 'zwavejs,openzwave,zwave';
    const DEFAULT_BT_TYPES = 'blea,ble,theengs';

    /* Commandes info de la surveillance : logicalId => [nom, sous-type] */
    const HEALTH_CMDS = [
        'sante_resume'       => ['Santé - Résumé', 'string'],
        'sante_liste'        => ['Santé - Hors ligne', 'string'],
        'sante_nouveaux'     => ['Santé - Nouveaux hors ligne', 'string'],
        'sante_revenus'      => ['Santé - Revenus en ligne', 'string'],
        'sante_probleme'     => ['Santé - Problème', 'binary'],
        'sante_hs_zigbee'    => ['Santé - HS Zigbee', 'numeric'],
        'sante_hs_zwave'     => ['Santé - HS Z-Wave', 'numeric'],
        'sante_hs_bluetooth' => ['Santé - HS Bluetooth', 'numeric'],
        'sante_hs_ip'        => ['Santé - HS IP', 'numeric'],
        'sante_hs_autres'    => ['Santé - HS autres', 'numeric'],
        'sante_hs_serveurs'  => ['Santé - Serveurs HS', 'numeric'],
        'sante_demons_ko'    => ['Santé - Démons KO', 'numeric'],
        'sante_piles'        => ['Santé - Piles faibles', 'numeric'],
    ];

    /* Types d'agent : un agent par type de plugin ou pour la surveillance */
    const AGENT_TYPES = [
        'general' => ['Général', 'fas fa-brain'],
        'majordome' => ['Majordome (chef d\'orchestre)', 'fas fa-user-tie'],
        'repas' => ['Repas', 'fas fa-utensils'],
        'energie' => ['Énergie', 'fas fa-solar-panel'],
        'agenda' => ['Agenda', 'fas fa-calendar-alt'],
        'surveillance' => ['Surveillance', 'fas fa-heartbeat'],
        'vision' => ['Vision', 'fas fa-eye'],
    ];

    /* Outils de chaque type (general = selon les cases cochées) */
    const TYPE_FEATURES = [
        'repas' => ['repas'],
        'energie' => ['plugins', 'history'],
        'agenda' => ['agenda'],
        'surveillance' => ['health'],
        'vision' => [],
    ];

    /* Boutons prêts à l'emploi par type d'agent : logicalId => [nom, question par défaut] (question modifiable dans l'agent) */
    const TYPE_PRESETS = [
        'repas' => [
            'preset_menu_jour' => ['Menu du jour', 'Quel est le menu d\'aujourd\'hui (midi et soir), avec les calories de la journée ?'],
            'preset_courses' => ['Liste de courses', 'Donne la liste de courses de la semaine, rangée par rayon, seulement ce qu\'il reste à acheter.'],
            'preset_ce_soir' => ['Idée pour ce soir', 'Propose une idée pour ce soir avec ce qu\'il reste au frigo, en respectant le régime et le plan.'],
        ],
        'energie' => [
            'preset_conseil' => ['Conseil du jour', 'Donne un conseil court pour l\'énergie aujourd\'hui : production solaire prévue, batterie, quand lancer les machines.'],
            'preset_bilan_hier' => ['Bilan d\'hier', 'Fais un bilan court de l\'énergie d\'hier : production, consommation, achat au réseau, batterie.'],
        ],
        'agenda' => [
            'preset_semaine' => ['Ma semaine', 'Qu\'est-ce qui est prévu dans l\'agenda cette semaine ?'],
        ],
    ];

    /** Commandes inutiles selon le type d'agent (retirées à la sauvegarde) */
    const TYPE_NO_CMDS = [
        'vision' => ['moteur', 'nouvelle_conversation', 'memoire_echanges'],
        'surveillance' => ['moteur'],
    ];

    public function presetQuestion($lid) {
        $def = self::TYPE_PRESETS[$this->agentType()][$lid] ?? null;
        if ($def === null) {
            return '';
        }
        $q = trim((string)$this->getConfiguration($lid, ''));
        return $q !== '' ? $q : $def[1];
    }

    const CAT_LABELS = [
        'zigbee' => 'Zigbee',
        'zwave' => 'Z-Wave',
        'bluetooth' => 'Bluetooth',
        'ip' => 'IP',
        'autres' => 'Autres',
    ];

    /* ============================================================
     * Appel direct (scénario / autre plugin)
     * ============================================================ */

    /**
     * Appel direct (équivalent AI Task / appel programmatique depuis un autre plugin ou scénario).
     * Supporte prompt, instruction système, modèle, image locale, format JSON structuré et options Ollama (num_ctx, think, etc.).
     */
    /** Pour les autres plugins : moteur qui répondra pour cet agent (ex. « Claude (sonnet) » ou « Ollama ») */
    public static function engineLabel($agentId, $prompt = '') {
        $agent = self::byId((int)$agentId);
        if (!is_object($agent)) {
            return 'Ollama';
        }
        $eng = ollamaAgentClaude::engineFor($agent, $prompt, false);
        return $eng['engine'] == 'claude' ? 'Claude (' . ollamaAgentClaude::model() . ')' : 'Ollama';
    }

    public static function askDirect($prompt, $customSystemPrompt = '', $model = '', $imagePath = '', $options = []) {
        if (empty($model)) {
            $model = 'qwen2.5vl:7b';
        }
        // Appel d'un autre plugin (ex. repas) pour un agent précis : on respecte son « Moteur IA »
        $caller = '';
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3) as $f) {
            if (!empty($f['class']) && $f['class'] !== __CLASS__) {
                $caller = $f['class'] . '::' . ($f['function'] ?? '?');
                break;
            }
        }
        log::add('ollamaAgent', 'info', '[askDirect] Appel' . ($caller !== '' ? ' de ' . $caller : '') . ' | agent=' . (!empty($options['agent']) ? '#' . (int)$options['agent'] : 'aucun') . ' | modèle Ollama=' . $model . ' | demande ' . round(strlen((string)$prompt) / 1024, 1) . ' Ko' . (trim((string)$imagePath) !== '' ? ' + image' : '') . (!empty($options['format']) ? ' | format JSON' : ''));
        $agent = !empty($options['agent']) ? self::byId((int)$options['agent']) : null;
        if (!empty($options['agent']) && !is_object($agent)) {
            log::add('ollamaAgent', 'warning', '[askDirect] Agent #' . (int)$options['agent'] . ' introuvable : réponse par Ollama');
        } elseif (empty($options['agent'])) {
            log::add('ollamaAgent', 'info', '[askDirect] Pas d\'agent indiqué par le plugin appelant : réponse par Ollama (le Moteur IA d\'un agent ne s\'applique pas)');
        } elseif ($agent->getIsEnable() != 1) {
            log::add('ollamaAgent', 'info', '[askDirect] Agent ' . $agent->getName() . ' désactivé : son Moteur IA s\'applique quand même');
        }
        if (is_object($agent) && $agent->getEqType_name() == 'ollamaAgent') {
            $eng = ollamaAgentClaude::engineFor($agent, $prompt, trim((string)$imagePath) !== '');
            log::add('ollamaAgent', 'info', '[askDirect] Agent ' . $agent->getName() . ' : ' . ($eng['engine'] == 'claude' ? 'Claude (' . ollamaAgentClaude::model() . ')' : 'Ollama (' . $model . ')') . ' — ' . $eng['why']);
            if ($eng['engine'] == 'claude') {
                $msgs = [];
                $sys = trim((string)$customSystemPrompt);
                if ($sys === '') {
                    $sys = trim((string)$agent->getConfiguration('system_prompt', ''));
                }
                if ($sys !== '') {
                    $msgs[] = ['role' => 'system', 'content' => ollamaAgentData::maskSecrets($sys)];
                }
                $msgs[] = ['role' => 'user', 'content' => ollamaAgentData::maskSecrets((string)$prompt)];
                $payload = ['messages' => $msgs];
                if (!empty($options['format'])) {
                    $payload['format'] = $options['format'];
                }
                $timeout = (!empty($options['timeout']) && (int)$options['timeout'] > 0) ? (int)$options['timeout'] : 300;
                $agent->checkAndUpdateCmd('moteur', 'Claude');
                $res = ollamaAgentClaude::chat($payload, $timeout);
                if ($res['ok']) {
                    $content = trim((string)$res['data']['message']['content']);
                    log::add('ollamaAgent', 'info', '[askDirect] Réponse Claude (' . mb_strlen($content) . ' caractères)');
                    return $content;
                }
                if (!empty($res['stopped']) || !ollamaAgentClaude::fallbackToOllama()) {
                    return 'Erreur Claude : ' . $res['error'];
                }
                log::add('ollamaAgent', 'warning', '[askDirect] ' . $res['error'] . ' — secours Ollama (' . $model . ')');
                $agent->checkAndUpdateCmd('moteur', 'Ollama (secours)');
            } else {
                $agent->checkAndUpdateCmd('moteur', 'Ollama');
            }
        }

        $messages = [];
        if (!empty($customSystemPrompt)) {
            $messages[] = ['role' => 'system', 'content' => $customSystemPrompt];
        }

        $userMessage = ['role' => 'user', 'content' => $prompt];
        if (!empty($imagePath)) {
            if (file_exists($imagePath)) {
                $imageData = file_get_contents($imagePath);
                if ($imageData !== false) {
                    $userMessage['images'] = [base64_encode($imageData)];
                    log::add('ollamaAgent', 'debug', '[askDirect] Image encodée en Base64 : ' . $imagePath . ' (' . strlen($imageData) . ' octets)');
                } else {
                    log::add('ollamaAgent', 'error', '[askDirect] Impossible de lire le fichier image : ' . $imagePath);
                }
            } else {
                log::add('ollamaAgent', 'warning', '[askDirect] Fichier image introuvable : ' . $imagePath);
            }
        }
        $messages[] = $userMessage;

        $payload = [
            'model' => $model,
            'messages' => $messages,
            'stream' => false
        ];
        if (!empty($options['format'])) {
            $payload['format'] = $options['format'];
        }
        if (isset($options['think']) && $options['think'] !== '') {
            $payload['think'] = (bool)$options['think'];
        }
        if (!empty($options['num_ctx']) && (int)$options['num_ctx'] > 0) {
            $payload['options'] = ['num_ctx' => (int)$options['num_ctx']];
        }
        $timeout = (!empty($options['timeout']) && (int)$options['timeout'] > 0) ? (int)$options['timeout'] : 300;

        log::add('ollamaAgent', 'info', '[askDirect] Envoi à Ollama (' . $model . ')');
        $res = self::chatOllama($payload, $timeout);
        if (!$res['ok']) {
            log::add('ollamaAgent', 'warning', '[askDirect] ' . $res['error']);
            return $res['error'];
        }
        if (!isset($res['data']['message']['content'])) {
            return "Aucune réponse reçue d'Ollama.";
        }
        $content = trim($res['data']['message']['content']);
        log::add('ollamaAgent', 'info', '[askDirect] Réponse générée (' . mb_strlen($content) . ' caractères)');
        return $content;
    }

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

    /* ============================================================
     * Contexte
     * ============================================================ */

    public static function dateContext() {
        $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
        $week = (int)date('W');
        return 'Date et heure actuelles : ' . $jours[(int)date('w')] . ' ' . date('d/m/Y H:i') . ' (' . date('Y-m-d') . '), semaine ISO ' . $week . ' (' . ($week % 2 == 0 ? 'paire' : 'impaire') . ').';
    }

    public function agentType() {
        $t = (string)$this->getConfiguration('agent_type', 'general');
        return isset(self::AGENT_TYPES[$t]) ? $t : 'general';
    }

    /**
     * L'agent a-t-il cette fonction ? (repas, agenda, health, plugins, history, full_read)
     * Type spécialisé : uniquement ses fonctions. Type général : selon les cases cochées.
     */
    public function hasFeature($f) {
        $type = $this->agentType();
        if ($type != 'general' && $type != 'majordome') {
            return in_array($f, self::TYPE_FEATURES[$type], true);
        }
        switch ($f) {
            case 'repas':
                return $this->getConfiguration('repas_enable', 0) == 1;
            case 'agenda':
                return $this->getConfiguration('agenda_enable', 0) == 1;
            case 'health':
                return $this->getConfiguration('health_enable', 0) == 1;
            case 'history':
                return $this->getConfiguration('history_tool', 1) == 1;
            case 'full_read':
                return $this->getConfiguration('full_read', 0) == 1;
            case 'plugins':
                return true;
        }
        return false;
    }

    /** Liste des plugins que cet agent a le droit de lire */
    public function allowedPlugins() {
        $out = [];
        if (!$this->hasFeature('plugins')) {
            return $out;
        }
        $conf = $this->getConfiguration('readable_plugins', []);
        if (is_array($conf)) {
            foreach ($conf as $id => $checked) {
                if ($checked == 1) {
                    $out[] = (string)$id;
                }
            }
        }
        return $out;
    }

    /** Outils repas : case cochée et plugin repas installé */
    public function repasEnabled() {
        return $this->hasFeature('repas') && ollamaAgentRepas::disponible();
    }

    private function isFullRead() {
        return $this->hasFeature('full_read');
    }

    /**
     * Commandes cochées : liste « id,id,… » dans un seul champ (exposed_list / exposed_action_list).
     * Si ce champ n'a jamais été enregistré, on relit l'ancien format (une case par commande).
     */
    private function exposedIds($listKey, $legacyKey) {
        $list = $this->getConfiguration($listKey, null);
        if ($list !== null && !is_array($list)) {
            return array_values(array_filter(array_map('trim', explode(',', (string)$list)), 'ctype_digit'));
        }
        $ids = [];
        $legacy = $this->getConfiguration($legacyKey, []);
        if (is_array($legacy)) {
            foreach ($legacy as $cmdId => $checked) {
                if ($checked == 1) {
                    $ids[] = (string)$cmdId;
                }
            }
        }
        return $ids;
    }

    public function exposedInfoIds() {
        return $this->exposedIds('exposed_list', 'exposed_cmds');
    }

    public function exposedActionIds() {
        return $this->exposedIds('exposed_action_list', 'exposed_action_cmds');
    }

    /** Commandes à afficher dans l'onglet « Infos & Actions exposées » (chargées à la demande) */
    public static function listCmdsForUi($plugins, $ids) {
        $rows = [];
        $seen = [];
        $add = function ($eq, $cmd) use (&$rows, &$seen) {
            if (isset($seen[$cmd->getId()])) {
                return;
            }
            $seen[$cmd->getId()] = true;
            $obj = $eq->getObject();
            $val = '';
            if ($cmd->getType() == 'info') {
                $v = $cmd->execCmd();
                $val = mb_substr(is_array($v) ? json_encode($v) : (string)$v, 0, 80) . ($cmd->getUnite() !== '' ? ' ' . $cmd->getUnite() : '');
            }
            $rows[] = [
                'id' => (string)$cmd->getId(),
                'type' => $cmd->getType(),
                'subType' => $cmd->getSubType(),
                'plugin' => $eq->getEqType_name(),
                'object' => is_object($obj) ? $obj->getName() : 'Aucun',
                'eq' => $eq->getName(),
                'name' => $cmd->getName(),
                'value' => $val,
            ];
        };
        foreach ($plugins as $p) {
            foreach (eqLogic::byType((string)$p) as $eq) {
                foreach ($eq->getCmd() as $cmd) {
                    $add($eq, $cmd);
                }
            }
        }
        foreach ($ids as $id) {
            $cmd = cmd::byId((int)$id);
            if (is_object($cmd) && is_object($cmd->getEqLogic())) {
                $add($cmd->getEqLogic(), $cmd);
            }
        }
        return $rows;
    }

    private static function shortValue($val, $max = 300) {
        if (is_array($val) || is_object($val)) {
            $val = json_encode($val, JSON_UNESCAPED_UNICODE);
        }
        $val = trim(preg_replace('/\s+/', ' ', strip_tags((string)$val)));
        if (mb_strlen($val) > $max) {
            $val = mb_substr($val, 0, $max) . '…';
        }
        return $val;
    }

    /** Commentaire de l'équipement (champ « Commentaire » de Jeedom), sur une ligne */
    public static function eqComment($eq) {
        if (!is_object($eq) || !method_exists($eq, 'getComment')) {
            return '';
        }
        $c = trim(preg_replace('/\s+/', ' ', strip_tags((string)$eq->getComment())));
        return mb_strlen($c) > 400 ? mb_substr($c, 0, 400) . '…' : $c;
    }

    /**
     * Ligne « commentaire » d'un équipement, une seule fois par équipement :
     * $seen garde les équipements déjà expliqués dans ce texte.
     */
    private static function eqCommentLine($eq, &$seen, $indent = '  ') {
        if (!is_object($eq) || isset($seen[$eq->getId()])) {
            return null;
        }
        $seen[$eq->getId()] = true;
        $c = self::eqComment($eq);
        return $c === '' ? null : $indent . '(À savoir sur ' . $eq->getHumanName() . ' : ' . $c . ')';
    }

    private static function cmdLine($cmd, $max = 300) {
        $eq = $cmd->getEqLogic();
        $eqName = is_object($eq) ? $eq->getHumanName() : '';
        $val = ollamaAgentData::isSecretName($cmd->getName()) ? '***' : self::shortValue($cmd->execCmd(), $max);
        $unit = $cmd->getUnite();
        $date = $cmd->getValueDate();
        return '- #' . $cmd->getId() . ' ' . $eqName . '[' . $cmd->getName() . '] = ' . $val . ($unit !== '' ? ' ' . $unit : '') . ($date ? ' (' . date('d/m H:i', strtotime($date)) . ')' : '');
    }

    /** Toutes les commandes info des équipements actifs d'un plugin */
    /* Équivalents pour le filtre de lire_plugin (les plugins mélangent noms français et anglais) */
    const FILTER_SYNONYMS = [
        'batterie' => ['batterie', 'battery', 'batt', 'soc', 'charge'],
        'charge' => ['charge', 'soc', 'state of charge', 'charging'],
        'soc' => ['soc', 'charge', 'state of charge'],
        'production' => ['production', 'pv', 'solaire', 'solar', 'yield', 'mppt', 'onduleur', 'inverter'],
        'solaire' => ['solaire', 'solar', 'pv', 'production', 'mppt', 'yield'],
        'consommation' => ['consommation', 'consumption', 'conso', 'load', 'charge ac', 'ac out', 'critical'],
        'puissance' => ['puissance', 'power', 'watt', ' w'],
        'reseau' => ['reseau', 'grid', 'edf', 'linky', 'ac in', 'import', 'export'],
        'tension' => ['tension', 'voltage', 'volt'],
        'courant' => ['courant', 'current', 'ampere'],
        'temperature' => ['temperature', 'temp'],
        'prevision' => ['prevision', 'forecast', 'estimate', 'estimation'],
    ];

    private static function fold($t) {
        $t = mb_strtolower((string)$t);
        return strtr($t, ['à' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ù' => 'u', 'û' => 'u', 'ç' => 'c']);
    }

    /** Un mot du filtre correspond-il ? (avec ses équivalents français / anglais) */
    private static function filterMatch($word, $hay) {
        $alts = self::FILTER_SYNONYMS[$word] ?? [$word];
        foreach ($alts as $a) {
            if (mb_strpos($hay, $a) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Commandes info d'un plugin, groupées par équipement et compactes (taille limitée pour
     * ne pas déborder le contexte du modèle). $filtre = mots à chercher (équipement ou commande).
     */
    public static function dumpPlugin($pluginId, $maxCmds = 60, $filtre = '', $maxChars = 6000) {
        $eqs = eqLogic::byType($pluginId, true);
        if (!is_array($eqs) || count($eqs) == 0) {
            return "Plugin {$pluginId} : aucun équipement actif.";
        }
        $words = array_values(array_filter(preg_split('/\s+/', self::fold(trim((string)$filtre)))));
        $lines = ["Plugin {$pluginId}" . (!empty($words) ? ' (filtre : ' . implode(' ', $words) . ')' : '') . ' — #id = numéro de commande pour lire_commande / lire_historique :'];
        $n = 0;
        $skipped = 0;
        $chars = 0;
        foreach ($eqs as $eq) {
            $eqLines = [];
            $eqName = self::fold($eq->getName());
            foreach ($eq->getCmd('info') as $cmd) {
                if (!empty($words)) {
                    $hay = $eqName . ' ' . self::fold($cmd->getName() . ' ' . $cmd->getLogicalId() . ' ' . $cmd->getUnite());
                    foreach ($words as $w) {
                        if (!self::filterMatch($w, $hay)) {
                            continue 2;
                        }
                    }
                } elseif ($cmd->getIsVisible() != 1) {
                    continue; // sans filtre : seulement les commandes visibles
                }
                $val = $cmd->execCmd();
                if ($val === '' || $val === null) {
                    continue;
                }
                if ($n >= $maxCmds || $chars > $maxChars) {
                    $skipped++;
                    continue;
                }
                $unit = $cmd->getUnite();
                $l = '  #' . $cmd->getId() . ' ' . $cmd->getName() . ' = ' . self::shortValue($val, 120) . ($unit !== '' ? ' ' . $unit : '');
                $eqLines[] = $l;
                $chars += strlen($l);
                $n++;
            }
            if (!empty($eqLines)) {
                $lines[] = '- ' . $eq->getHumanName() . ' :';
                $c = self::eqComment($eq);
                if ($c !== '') {
                    $lines[] = '  (À savoir : ' . $c . ')';
                }
                $lines = array_merge($lines, $eqLines);
            }
        }
        if ($n == 0 && !empty($words)) {
            // rien trouvé : on donne les noms disponibles pour que le modèle choisisse un meilleur filtre
            $names = [];
            foreach ($eqs as $eq) {
                foreach ($eq->getCmd('info') as $cmd) {
                    if ($cmd->getIsVisible() == 1) {
                        $names[$cmd->getName()] = true;
                    }
                }
            }
            $list = implode(', ', array_slice(array_keys($names), 0, 80));
            return "Plugin {$pluginId} : aucune commande ne correspond à « " . implode(' ', $words) . " ». Noms des commandes disponibles : " . $list . '. Relance lire_plugin avec un de ces mots comme filtre.';
        }
        if ($n == 0) {
            return "Plugin {$pluginId} : aucune commande visible avec une valeur.";
        }
        if ($skipped > 0) {
            $lines[] = "… {$skipped} autre(s) commande(s) non affichée(s) : relance lire_plugin avec un filtre (ex. batterie, production, consommation).";
        }
        return implode("\n", $lines);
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

    /* Dépendances : Claude Code (seulement si un agent utilise Claude) */
    public static function dependancy_info() {
        return ollamaAgentClaude::dependancyInfo();
    }

    public static function dependancy_install() {
        return ollamaAgentClaude::dependancyInstall();
    }

    /**
     * Claude n'a pas d'outils : il écrit les actions voulues dans un bloc ```actions,
     * l'agent les vérifie (liste cochée, sûreté) puis les exécute lui-même.
     */
    private function claudeActionsCatalog($allowedActionIds) {
        $l = [];
        foreach ($allowedActionIds as $id) {
            $cmd = cmd::byId(trim($id));
            if (!is_object($cmd) || $cmd->getType() != 'action' || ollamaAgentData::safetyReason($cmd) !== null) {
                continue;
            }
            $sub = $cmd->getSubType();
            $how = ['other' => 'sans valeur', 'slider' => 'valeur numérique', 'message' => 'valeur = texte du message', 'color' => 'valeur = couleur #rrggbb', 'select' => 'valeur parmi : ' . implode(', ', array_column(array_slice(ollamaAgentData::listChoices($cmd), 0, 20), 'value'))][$sub] ?? 'sans valeur';
            $l[] = '- commande ' . $cmd->getId() . ' : ' . $cmd->getHumanName() . ' (' . $how . ')';
        }
        $can = [];
        if (!empty($l)) {
            $can[] = "Commandes Jeedom que tu peux lancer :\n" . implode("\n", $l);
        }
        if ($this->hasFeature('agenda')) {
            $can[] = "Agenda : {\"faire\":\"agenda\",\"nom\":\"Foot\",\"date\":\"AAAA-MM-JJ\",\"moment\":\"matin|midi|après-midi|soir|journée\",\"effet\":\"info|absent|dehors|couverts\",\"couverts\":-1} (absent = maison vide ; dehors = repas pris dehors ; couverts = en plus ou en moins pour les repas)";
        }
        if ($this->memoryEnabled() && $this->notesWritable()) {
            $can[] = "Mémoire : {\"faire\":\"retenir\",\"texte\":\"…\"} ou {\"faire\":\"oublier\",\"numero\":2}";
        }
        if (empty($can)) {
            return '';
        }
        return "\n--- TES ACTIONS ---\n"
            . "Tu ne peux agir qu'avec la liste ci-dessous. Tu n'as jamais le droit d'agir sur la sûreté de la maison (alarme, caméras, portes, serrures, modes).\n"
            . implode("\n", $can) . "\n"
            . "Pour agir, termine ta réponse par un bloc :\n```actions\n[{\"faire\":\"commande\",\"id\":123,\"valeur\":\"…\"}]\n```\n"
            . "N'agis que si c'est demandé ou clairement utile, et dis en une phrase ce que tu fais. Sans action, pas de bloc.";
    }

    /** Exécute le bloc ```actions de la réponse de Claude ; renvoie [réponse sans le bloc, comptes rendus] */
    private function runClaudeActions($reply, $allowedActionIds) {
        if (!preg_match('/```actions\s*(.*?)```/s', $reply, $m)) {
            return [$reply, []];
        }
        $clean = trim(str_replace($m[0], '', $reply));
        $list = json_decode(trim($m[1]), true);
        if (!is_array($list)) {
            log::add('ollamaAgent', 'warning', '[Claude] Bloc actions illisible : ' . mb_substr($m[1], 0, 200));
            return [$clean, ['actions illisibles, rien n\'a été fait']];
        }
        if (isset($list['faire'])) {
            $list = [$list];
        }
        $done = [];
        foreach (array_slice($list, 0, 10) as $a) {
            if (!is_array($a)) {
                continue;
            }
            $faire = (string)($a['faire'] ?? '');
            if ($faire === 'commande') {
                $id = (int)($a['id'] ?? 0);
                $cmd = cmd::byId($id);
                $args = [];
                if (is_object($cmd) && isset($a['valeur'])) {
                    $k = ['slider' => 'slider', 'message' => 'message', 'color' => 'color', 'select' => 'select'][$cmd->getSubType()] ?? null;
                    if ($k !== null) {
                        $args[$k] = $a['valeur'];
                    }
                }
                $r = $this->executeToolCall('exec_cmd_' . $id, $args, $allowedActionIds);
            } elseif ($faire === 'agenda') {
                $r = $this->executeToolCall('ajouter_agenda', $a, $allowedActionIds);
            } elseif ($faire === 'retenir') {
                $r = $this->executeToolCall('retenir', $a, $allowedActionIds);
            } elseif ($faire === 'oublier') {
                $r = $this->executeToolCall('oublier_note', $a, $allowedActionIds);
            } else {
                $r = 'Action inconnue : ' . $faire;
            }
            log::add('ollamaAgent', 'info', '[Claude] Action ' . json_encode($a, JSON_UNESCAPED_UNICODE) . ' → ' . $r);
            $done[] = self::shortValue($r, 200);
        }
        return [$clean, $done];
    }

    /**
     * Dossier préparé par l'agent pour Claude : Claude ne lit rien dans Jeedom,
     * c'est le plugin qui lui donne les infos (plugins autorisés, repas, agenda).
     * La santé de Jeedom (IP, serveurs) n'est jamais envoyée.
     */
    private function claudeDossier($alreadyInjected) {
        $parts = [];
        $add = function ($title, $text) use (&$parts) {
            $text = trim((string)$text);
            if ($text !== '') {
                // le régime et le plan passent en entier (règles à respecter), le reste est limité
                $parts[] = '--- ' . $title . ' ---' . "\n" . mb_substr($text, 0, strpos($title, 'RÉGIME') === 0 ? 20000 : 5000);
            }
        };
        if (!$alreadyInjected) {
            foreach ($this->allowedPlugins() as $pluginId) {
                $parts[] = self::dumpPlugin($pluginId, 40, '', 3000);
            }
        }
        if ($this->repasEnabled()) {
            $repas = [
                'RÉGIME ET PLAN DIÉTÉTIQUE (plugin repas, à respecter)' => ['repas_regime', []],
                'REPAS DU JOUR' => ['repas_jour', []],
                'MENU DE LA SEMAINE' => ['repas_semaine', ['decalage' => 0]],
                'LISTE DE COURSES' => ['repas_courses', ['decalage' => 0]],
                'FRIGO / CONGÉLATEUR / PLACARD' => ['repas_frigo', []],
                'GOÛTS' => ['repas_gouts', []],
                'RECETTES DU CARNET (aimées d\'abord)' => ['repas_recettes', []],
            ];
            foreach ($repas as $title => $t) {
                $add($title, $this->executeToolCall($t[0], $t[1], []));
            }
        }
        if ($this->hasFeature('agenda')) {
            $add('AGENDA (14 prochains jours)', self::agendaRead('today', '+14 days'));
        }
        return implode("\n\n", $parts);
    }

    private function injectedContext() {
        $parts = [];
        foreach ($this->allowedPlugins() as $pluginId) {
            $parts[] = self::dumpPlugin($pluginId, 40, '', 3000);
        }
        if ($this->repasEnabled()) {
            try {
                $parts[] = '--- REPAS ---' . "\n" . ollamaAgentRepas::resume();
            } catch (Throwable $e) {
                log::add('ollamaAgent', 'warning', '[Repas] ' . $e->getMessage());
            }
        }
        if ($this->hasFeature('health')) {
            $health = self::getHealth();
            $parts[] = '--- SANTÉ JEEDOM ---' . "\n" . self::healthText($health, false);
        }
        return implode("\n\n", $parts);
    }

    /* ============================================================
     * Surveillance de Jeedom (connectivité, démons, piles, serveurs)
     * ============================================================ */

    /* ============================================================
     * Modèles gardés en mémoire (keep_alive)
     * ============================================================ */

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

    /* ---------- Messagerie (jeeWhatsapp, Telegram…) ---------- */

    /** Appelé par l'écouteur Jeedom sur la commande « message reçu » */
    public static function onMessage($_option) {
        ollamaAgentMessaging::onMessage($_option);
    }

    public static function postConfig_msg_enable($_value) {
        ollamaAgentMessaging::syncListener();
    }

    public static function postConfig_msg_in_cmd($_value) {
        ollamaAgentMessaging::syncListener();
    }

    public static function postConfig_msg_jw_eq($_value) {
        ollamaAgentMessaging::syncListener();
    }

    public static function cron5() {
        try {
            ollamaAgentMessaging::syncListener();
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'warning', '[Messagerie] ' . $e->getMessage());
        }
        // pings, tests de ports et préchargement des modèles peuvent être longs :
        // en arrière-plan, pour ne pas retarder les tâches des autres plugins
        $worker = dirname(__FILE__) . '/../php/worker.php';
        $phpBin = defined('PHP_BINARY') && !empty(PHP_BINARY) ? PHP_BINARY : 'php';
        exec(escapeshellcmd($phpBin) . ' ' . escapeshellarg($worker) . ' maintenance >> ' . escapeshellarg(log::getPathToLog('ollamaAgent')) . ' 2>&1 &');
    }

    /** Tâche de fond des 5 minutes : modèles permanents + surveillance (jamais deux en même temps) */
    /* ============================================================
     * Fiabilité : le majordome se surveille lui-même
     * ============================================================ */

    /** Alerte (message Jeedom + envoi du majordome), une fois par jour et par sujet */
    public static function selfAlert($key, $text) {
        $k = 'alert_' . $key;
        if (config::byKey($k, 'ollamaAgent', '') == date('Y-m-d')) {
            return;
        }
        config::save($k, date('Y-m-d'), 'ollamaAgent');
        log::add('ollamaAgent', 'warning', '[Surveillance de l\'agent] ' . $text);
        message::add('ollamaAgent', "Majord'IA : " . $text);
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if ($eq->agentType() != 'majordome') {
                continue;
            }
            $cmd = self::cmdFromConfig($eq->getConfiguration('notify_cmd', ''));
            if (is_object($cmd) && $cmd->getType() == 'action') {
                try {
                    $cmd->execCmd(['message' => "Majord'IA : " . $text]);
                } catch (Throwable $e) {
                }
                break;
            }
        }
    }

    /** Une demande bloquée (processus disparu) ne doit jamais laisser l'agent muet */
    public static function watchdog() {
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            $st = $eq->getCmd(null, 'statut');
            if (!is_object($st)) {
                continue;
            }
            $val = (string)$st->execCmd();
            if (!preg_match('/^(Analyse en cours|En attente|En pause|Lecture des sorties)/u', $val)) {
                continue;
            }
            $since = strtotime((string)$st->getValueDate());
            $max = max(900, 3 * (int)$eq->getConfiguration('timeout', 300));
            if (!$since || time() - $since < $max) {
                continue;
            }
            $out = [];
            exec('pgrep -f ' . escapeshellarg('worker.php ' . $eq->getId() . ' ') . ' 2>/dev/null', $out);
            if (!empty($out)) {
                continue; // la demande tourne encore
            }
            $msg = 'Erreur : la demande est restée bloquée plus de ' . round($max / 60) . ' min sans réponse, elle a été abandonnée.';
            $eq->checkAndUpdateCmd('reponse', $msg);
            $eq->checkAndUpdateCmd('statut', 'Erreur');
            self::selfAlert('bloque_' . $eq->getId(), 'agent ' . $eq->getName() . ' bloqué, demande abandonnée.');
        }
    }

    /** Contrôles toutes les heures : Claude (jeton, erreurs) et Ollama (joignable) */
    public static function selfCheck() {
        if ((int)date('i') >= 5) {
            return;
        }
        $useClaude = false;
        $useOllama = false;
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            $e = (string)$eq->getConfiguration('engine', 'ollama');
            if ($e == 'claude' || $e == 'auto') {
                $useClaude = true;
            }
            if ($e != 'claude' || in_array($eq->agentType(), ['vision', 'surveillance'], true) || ollamaAgentClaude::fallbackToOllama()) {
                $useOllama = true;
            }
        }
        if ($useClaude) {
            if (!ollamaAgentClaude::installed()) {
                self::selfAlert('claude_install', 'Claude Code n\'est pas installé : relance les dépendances du plugin.');
            } elseif (ollamaAgentClaude::token() === '') {
                self::selfAlert('claude_token', 'pas de jeton Claude : clique sur « Connecter mon abonnement Claude » dans la configuration.');
            }
            $d = (string)config::byKey('claude_token_date', 'ollamaAgent', '');
            if ($d !== '' && time() - strtotime($d) > 330 * 86400) {
                self::selfAlert('claude_expire', 'le jeton Claude a été créé le ' . date('d/m/Y', strtotime($d)) . ' et expire bientôt (1 an) : reconnecte ton abonnement.');
            }
            if ((int)config::byKey('claude_fail_count', 'ollamaAgent', 0) >= 3) {
                self::selfAlert('claude_erreurs', 'Claude échoue depuis plusieurs demandes (dernière erreur ' . config::byKey('claude_last_error', 'ollamaAgent', '?') . ').');
            }
        }
        if ($useOllama) {
            $n = self::loadedModels() === null ? (int)config::byKey('ollama_down', 'ollamaAgent', 0) + 1 : 0;
            config::save('ollama_down', $n, 'ollamaAgent');
            if ($n >= 2) {
                self::selfAlert('ollama', 'Ollama ne répond plus (' . config::byKey('ollama_url', 'ollamaAgent', '') . ') depuis au moins 1 h.');
            }
        }
    }

    public static function maintenance() {
        $lock = @fopen(self::tmpDir() . '/maintenance.lock', 'c');
        if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
            log::add('ollamaAgent', 'debug', '[Maintenance] Le contrôle précédent tourne encore : passage ignoré.');
            fclose($lock);
            return;
        }
        try {
            self::watchdog();
            self::selfCheck();
            self::warmPermanentModels();
            $hasHealth = false;
            foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
                if ($eq->hasFeature('health')) {
                    $hasHealth = true;
                    break;
                }
            }
            if ($hasHealth) {
                $t = microtime(true);
                self::refreshHealth();
                log::add('ollamaAgent', 'debug', '[Santé] Contrôle fait en ' . round(microtime(true) - $t, 1) . ' s');
            }
        } finally {
            if ($lock) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    private static function typesFor($key, $default) {
        $raw = config::byKey($key, 'ollamaAgent', $default);
        if (trim((string)$raw) === '') {
            $raw = $default;
        }
        return array_filter(array_map(function ($t) {
            return strtolower(trim($t));
        }, explode(',', $raw)));
    }

    /** Famille d'un équipement + adresse IP éventuelle */
    private static function classify($eq, $zigbee, $zwave, $bt) {
        $type = strtolower($eq->getEqType_name());
        if (in_array($type, $zigbee)) {
            return ['zigbee', ''];
        }
        if (in_array($type, $zwave)) {
            return ['zwave', ''];
        }
        if (in_array($type, $bt)) {
            return ['bluetooth', ''];
        }
        $conf = $eq->getConfiguration();
        if (is_array($conf)) {
            foreach ($conf as $k => $v) {
                if (!is_string($v) || $v === '') {
                    continue;
                }
                if (!in_array(strtolower($k), ['ip', 'addr', 'address', 'adresse', 'host', 'hostname', 'ipaddress', 'ip_address', 'ipaddr', 'ip_addr', 'localip'])) {
                    continue;
                }
                $host = preg_replace('#^[a-z]+://#i', '', trim($v));
                $host = preg_replace('#[:/].*$#', '', $host);
                if ($host === '' || in_array($host, ['127.0.0.1', 'localhost'])) {
                    continue;
                }
                if (filter_var($host, FILTER_VALIDATE_IP) || preg_match('/^[a-z0-9][a-z0-9.\-]*\.[a-z0-9\-]+$/i', $host)) {
                    return ['ip', $host];
                }
            }
        }
        return ['autres', ''];
    }

    /** Ping parallèle : [clé => hôte] → [clé => bool] */
    /**
     * Ping parallèle en deux temps : un essai rapide pour tous, puis, pour ceux qui n'ont pas
     * répondu, plusieurs essais avec un délai plus long (équipements lents à répondre).
     */
    public static function pingMany(array $hosts) {
        $out = self::pingPass($hosts, 1, 2);
        $retry = array_intersect_key($hosts, array_filter($out, function ($ok) {
            return $ok === false;
        }));
        if (!empty($retry)) {
            $wait = max(1, min(20, (int)config::byKey('ping_timeout', 'ollamaAgent', 3)));
            $count = max(1, min(10, (int)config::byKey('ping_count', 'ollamaAgent', 3)));
            foreach (self::pingPass($retry, $count, $wait) as $k => $ok) {
                $out[$k] = $ok;
            }
        }
        return $out;
    }

    /** Un passage de ping : réussi si au moins une réponse sur $count essais */
    private static function pingPass(array $hosts, $count, $wait) {
        $out = [];
        if (empty($hosts) || !self::pingAvailable()) {
            return $out;
        }
        foreach (array_chunk($hosts, 40, true) as $chunk) {
            $parts = [];
            foreach ($chunk as $k => $h) {
                $parts[] = '(ping -c ' . (int)$count . ' -i 0.5 -W ' . (int)$wait . ' ' . escapeshellarg($h) . ' >/dev/null 2>&1 && echo ' . escapeshellarg($k . ' OK') . ' || echo ' . escapeshellarg($k . ' KO') . ') &';
            }
            $lines = [];
            exec('/bin/bash -c ' . escapeshellarg(implode(' ', $parts) . ' wait'), $lines);
            foreach ($lines as $l) {
                $p = explode(' ', trim($l));
                if (count($p) == 2) {
                    $out[$p[0]] = ($p[1] == 'OK');
                }
            }
        }
        return $out;
    }

    /** ping utilisable par l'utilisateur de Jeedom ? (testé une fois sur 127.0.0.1) */
    public static function pingAvailable() {
        static $pingOk = null; // pas de propriété de classe : Jeedom les enregistre comme colonnes de eqLogic
        if ($pingOk === null) {
            $rc = 1;
            $o = [];
            exec('ping -c 1 -W 1 127.0.0.1 >/dev/null 2>&1', $o, $rc);
            $pingOk = ($rc === 0);
            if (!$pingOk) {
                log::add('ollamaAgent', 'warning', '[Santé] La commande ping ne fonctionne pas pour l\'utilisateur Jeedom : les tests par ping sont ignorés.');
            }
        }
        return $pingOk;
    }

    /** Liste des serveurs de la configuration : « Nom;hôte[;port] » par ligne */
    /**
     * Échecs réseau consécutifs : un équipement IP ou un serveur n'est déclaré hors ligne
     * qu'après N contrôles ratés de suite (un ping perdu une fois ne suffit pas).
     */
    private static function netFailed($key, $failedNow, &$fails) {
        if (!$failedNow) {
            unset($fails[$key]);
            return false;
        }
        $fails[$key] = (int)($fails[$key] ?? 0) + 1;
        return $fails[$key] >= max(1, (int)config::byKey('net_fail_count', 'ollamaAgent', 2));
    }

    public static function parseServers() {
        $list = [];
        $raw = (string)config::byKey('health_servers', 'ollamaAgent', '');
        foreach (preg_split('/\r?\n/', $raw) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] == '#') {
                continue;
            }
            $p = array_map('trim', preg_split('/[;|]/', $line));
            if (count($p) < 2 || $p[1] === '') {
                continue;
            }
            $list[] = ['name' => $p[0], 'host' => $p[1], 'port' => (isset($p[2]) && ctype_digit($p[2])) ? (int)$p[2] : 0];
        }
        return $list;
    }

    private static function fmtDate($ts) {
        return $ts > 0 ? date('d/m H:i', $ts) : 'jamais';
    }

    /** Calcule l'état complet de Jeedom */
    public static function computeHealth() {
        $now = time();
        $zigbee = self::typesFor('types_zigbee', self::DEFAULT_ZIGBEE_TYPES);
        $zwave = self::typesFor('types_zwave', self::DEFAULT_ZWAVE_TYPES);
        $bt = self::typesFor('types_bt', self::DEFAULT_BT_TYPES);
        $defTimeout = [
            'zigbee' => (int)config::byKey('timeout_zigbee', 'ollamaAgent', 240),
            'zwave' => (int)config::byKey('timeout_zwave', 'ollamaAgent', 240),
            'bluetooth' => (int)config::byKey('timeout_bt', 'ollamaAgent', 60),
            'ip' => 0,
            'autres' => 0,
        ];
        $batThreshold = (int)config::byKey('battery_threshold', 'ollamaAgent', 20);
        $lqiThreshold = (int)config::byKey('lqi_threshold', 'ollamaAgent', 30);
        $pingIp = config::byKey('ping_ip', 'ollamaAgent', 1) == 1;
        $ignore = array_filter(array_map('trim', explode(',', (string)config::byKey('ignore_ids', 'ollamaAgent', ''))));

        $h = [
            'date' => date('Y-m-d H:i:s'),
            'categories' => [],
            'piles' => [],
            'signal' => [],
            'serveurs' => ['total' => 0, 'hs' => []],
            'demons' => [],
            'dependances' => [],
            'systeme' => self::systemInfo(),
            'ping' => $pingIp,
        ];
        foreach (array_keys(self::CAT_LABELS) as $c) {
            $h['categories'][$c] = ['total' => 0, 'hs' => []];
        }

        $toPing = [];
        $ipEntries = [];
        foreach (eqLogic::all() as $eq) {
            if (!$eq->getIsEnable() || $eq->getEqType_name() == 'ollamaAgent' || in_array((string)$eq->getId(), $ignore, true)) {
                continue;
            }
            list($cat, $ip) = self::classify($eq, $zigbee, $zwave, $bt);
            $name = $eq->getHumanName();
            // la clé / le contrôleur (Z-Stick, coordinateur Zigbee) n'émet pas comme un équipement
            if (in_array($cat, ['zigbee', 'zwave']) && preg_match('/contr[oô]leur|controller|z[\s\-‐]?stick|coordinat|coordinator|\bbridge\b|passerelle/iu', $eq->getName() . ' ' . $eq->getLogicalId())) {
                continue;
            }
            $last = $eq->getStatus('lastCommunication', '');
            $lastTs = $last ? (int)strtotime($last) : 0;
            $timeoutMin = (int)$eq->getTimeout();
            if ($timeoutMin <= 0) {
                $timeoutMin = $defTimeout[$cat];
                // sur pile (contacts de fenêtre…) : ils ne parlent qu'au changement d'état ou au réveil
                if ($timeoutMin > 0 && $eq->getStatus('battery', '') !== '') {
                    $timeoutMin = max($timeoutMin, (int)config::byKey('timeout_battery', 'ollamaAgent', 1500));
                }
            }
            $h['categories'][$cat]['total']++;

            $reason = '';
            if ($eq->getStatus('timeout', 0) == 1) {
                $reason = 'délai de communication Jeedom dépassé';
            } elseif ($timeoutMin > 0 && $lastTs > 0 && ($now - $lastTs) > $timeoutMin * 60) {
                $reason = 'aucune communication depuis plus de ' . $timeoutMin . ' min';
            } elseif ($timeoutMin > 0 && $lastTs == 0 && in_array($cat, ['zigbee', 'zwave', 'bluetooth'])) {
                $reason = 'aucune communication enregistrée';
            }
            $entry = ['id' => $eq->getId(), 'name' => $name, 'type' => $eq->getEqType_name(), 'last' => self::fmtDate($lastTs), 'reason' => $reason, 'ip' => $ip];
            if ($cat == 'ip' && $pingIp) {
                $toPing['e' . $eq->getId()] = $ip;
                $ipEntries['e' . $eq->getId()] = $entry;
            } elseif ($reason !== '') {
                $h['categories'][$cat]['hs'][] = $entry;
            }

            $bat = $eq->getStatus('battery', '');
            if ($bat !== '' && is_numeric($bat) && (int)$bat <= $batThreshold) {
                $h['piles'][] = ['id' => $eq->getId(), 'name' => $name, 'level' => (int)$bat];
            }

            if ($cat == 'zigbee' || $cat == 'zwave') {
                foreach ($eq->getCmd('info') as $cmd) {
                    $lid = strtolower($cmd->getLogicalId() . ' ' . $cmd->getName());
                    if (preg_match('/\b(linkquality|lqi)\b/', $lid)) {
                        $v = $cmd->execCmd();
                        if (is_numeric($v) && (int)$v < $lqiThreshold) {
                            $h['signal'][] = ['id' => $eq->getId(), 'name' => $name, 'value' => (int)$v];
                        }
                        break;
                    }
                }
            }
        }

        $fails = self::configArray('net_fails') ?? [];
        $h['verification'] = [];

        // Ping des équipements IP
        if (!empty($toPing)) {
            $results = self::pingMany($toPing);
            if (!self::pingAvailable()) {
                $h['ping'] = false;
            }
            foreach ($ipEntries as $k => $entry) {
                $noReply = isset($results[$k]) && $results[$k] === false;
                if (self::netFailed('ip_' . $k, $noReply, $fails)) {
                    $entry['reason'] = trim('ne répond pas au ping (' . $entry['ip'] . ', ' . $fails['ip_' . $k] . ' contrôles de suite)' . ($entry['reason'] !== '' ? ', ' . $entry['reason'] : ''));
                } elseif ($noReply) {
                    $h['verification'][] = $entry['name'] . ' (' . $entry['ip'] . ')';
                }
                if ($entry['reason'] !== '') {
                    $h['categories']['ip']['hs'][] = $entry;
                }
            }
        }

        // Serveurs déclarés dans la configuration
        $servers = self::parseServers();
        $h['serveurs']['total'] = count($servers);
        $pingServers = [];
        foreach ($servers as $i => $s) {
            if ($s['port'] > 0) {
                $tcpWait = max(1, min(30, (int)config::byKey('tcp_timeout', 'ollamaAgent', 5)));
                $errstr = '';
                $open = false;
                for ($try = 0; $try < 2 && !$open; $try++) {
                    $errno = 0;
                    $fp = @fsockopen($s['host'], $s['port'], $errno, $errstr, $tcpWait);
                    if ($fp) {
                        fclose($fp);
                        $open = true;
                    }
                }
                if (self::netFailed('srv_' . $s['name'], !$open, $fails)) {
                    $h['serveurs']['hs'][] = ['name' => $s['name'], 'reason' => 'port ' . $s['port'] . ' fermé sur ' . $s['host'] . ($errstr ? ' (' . $errstr . ')' : '') . ', ' . $fails['srv_' . $s['name']] . ' contrôles de suite'];
                } elseif (!$open) {
                    $h['verification'][] = 'Serveur ' . $s['name'];
                }
            } else {
                $pingServers['s' . $i] = $s['host'];
            }
        }
        if (!empty($pingServers)) {
            $r = self::pingMany($pingServers);
            foreach ($pingServers as $k => $host) {
                $s = $servers[(int)substr($k, 1)];
                $noReply = isset($r[$k]) && $r[$k] === false;
                if (self::netFailed('srv_' . $s['name'], $noReply, $fails)) {
                    $h['serveurs']['hs'][] = ['name' => $s['name'], 'reason' => 'ne répond pas au ping (' . $host . ', ' . $fails['srv_' . $s['name']] . ' contrôles de suite)'];
                } elseif ($noReply) {
                    $h['verification'][] = 'Serveur ' . $s['name'];
                }
            }
        }
        config::save('net_fails', json_encode($fails), 'ollamaAgent');

        // Démons et dépendances des plugins
        foreach (plugin::listPlugin(true) as $plugin) {
            try {
                if ($plugin->getHasOwnDeamon() == 1) {
                    $info = $plugin->deamon_info();
                    if (isset($info['state']) && $info['state'] != 'ok' && (!isset($info['auto']) || $info['auto'] == 1)) {
                        $h['demons'][] = $plugin->getName() . ' (' . $plugin->getId() . ')';
                    }
                }
                if ($plugin->getHasDependency() == 1) {
                    $dep = $plugin->dependancy_info();
                    if (isset($dep['state']) && $dep['state'] == 'nok') {
                        $h['dependances'][] = $plugin->getName() . ' (' . $plugin->getId() . ')';
                    }
                }
            } catch (Throwable $e) {
                log::add('ollamaAgent', 'debug', '[Santé] Plugin ' . $plugin->getId() . ' : ' . $e->getMessage());
            }
        }

        // Comparaison avec le passage précédent
        $current = [];
        foreach ($h['categories'] as $cat => $c) {
            foreach ($c['hs'] as $e) {
                $current['eq' . $e['id']] = $e['name'];
            }
        }
        foreach ($h['serveurs']['hs'] as $s) {
            $current['srv_' . $s['name']] = 'Serveur ' . $s['name'];
        }
        foreach ($h['demons'] as $d) {
            $current['dem_' . $d] = 'Démon ' . $d;
        }
        $prev = self::configArray('health_prev');
        if ($prev === null) {
            // tout premier contrôle : ce qui est déjà en panne n'est pas « nouveau »
            log::add('ollamaAgent', 'info', '[Santé] Premier contrôle : ' . count($current) . ' problème(s) déjà présent(s), pris comme point de départ.');
            $prev = $current;
        }
        $h['nouveaux'] = array_values(array_diff_key($current, $prev));
        $h['revenus'] = array_values(array_diff_key($prev, $current));
        config::save('health_prev', json_encode($current, JSON_UNESCAPED_UNICODE), 'ollamaAgent');
        return $h;
    }

    public static function systemInfo() {
        $s = [];
        try {
            $s['jeedom'] = jeedom::version();
        } catch (Throwable $e) {
        }
        $total = @disk_total_space('/');
        $free = @disk_free_space('/');
        if ($total > 0) {
            $s['disque'] = round(100 - $free * 100 / $total) . ' % utilisé (' . round($free / 1073741824, 1) . ' Go libres)';
        }
        $load = function_exists('sys_getloadavg') ? sys_getloadavg() : false;
        if (is_array($load)) {
            $s['charge'] = implode(' / ', array_map(function ($v) {
                return round($v, 2);
            }, $load));
        }
        $mem = @file_get_contents('/proc/meminfo');
        if ($mem && preg_match('/MemTotal:\s+(\d+)/', $mem, $t) && preg_match('/MemAvailable:\s+(\d+)/', $mem, $a)) {
            $s['memoire'] = round(100 - $a[1] * 100 / $t[1]) . ' % utilisée';
        }
        $up = @file_get_contents('/proc/uptime');
        if ($up) {
            $s['uptime'] = round(((float)$up) / 86400, 1) . ' jours';
        }
        return $s;
    }

    /** Erreurs récentes dans les logs Jeedom : [log => ['count' => n, 'last' => texte]] */
    public static function logErrors($hours = 24) {
        $out = [];
        $limit = time() - $hours * 3600;
        $dir = dirname(log::getPathToLog('ollamaAgent'));
        foreach (glob($dir . '/*') as $file) {
            if (!is_file($file) || filemtime($file) < $limit) {
                continue;
            }
            $fh = @fopen($file, 'r');
            if (!$fh) {
                continue;
            }
            $size = filesize($file);
            if ($size > 131072) {
                fseek($fh, -131072, SEEK_END);
            }
            $content = stream_get_contents($fh);
            fclose($fh);
            $count = 0;
            $lastMsg = '';
            foreach (explode("\n", $content) as $line) {
                if (strpos($line, '[ERROR]') === false) {
                    continue;
                }
                if (preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\]/', $line, $m) && strtotime($m[1]) < $limit) {
                    continue;
                }
                $count++;
                $lastMsg = $line;
            }
            if ($count > 0) {
                $out[basename($file)] = ['count' => $count, 'last' => ollamaAgentData::maskSecrets(self::shortValue($lastMsg, 200))];
            }
        }
        arsort($out);
        return $out;
    }

    /** État en cache (moins de 5 min) ou recalculé */
    public static function getHealth($maxAge = 300) {
        $cached = json_decode((string)cache::byKey('ollamaAgent::health')->getValue(''), true);
        if (is_array($cached) && isset($cached['date']) && (time() - strtotime($cached['date'])) < $maxAge) {
            return $cached;
        }
        return self::refreshHealth();
    }

    /** Recalcule et met à jour les commandes des agents qui ont la surveillance */
    public static function refreshHealth() {
        $h = self::computeHealth();
        cache::set('ollamaAgent::health', json_encode($h, JSON_UNESCAPED_UNICODE));

        $hsNames = [];
        $totalHs = 0;
        foreach ($h['categories'] as $cat => $c) {
            $totalHs += count($c['hs']);
            foreach ($c['hs'] as $e) {
                $hsNames[] = $e['name'];
            }
        }
        foreach ($h['serveurs']['hs'] as $s) {
            $hsNames[] = 'Serveur ' . $s['name'];
        }
        foreach ($h['demons'] as $d) {
            $hsNames[] = 'Démon ' . $d;
        }
        $probleme = ($totalHs + count($h['serveurs']['hs']) + count($h['demons'])) > 0 ? 1 : 0;

        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if (!$eq->hasFeature('health')) {
                continue;
            }
            $eq->checkAndUpdateCmd('sante_resume', self::healthSummary($h));
            $eq->checkAndUpdateCmd('sante_liste', empty($hsNames) ? 'Aucun' : implode(', ', $hsNames));
            $eq->checkAndUpdateCmd('sante_nouveaux', implode(', ', $h['nouveaux']));
            $eq->checkAndUpdateCmd('sante_revenus', implode(', ', $h['revenus']));
            $eq->checkAndUpdateCmd('sante_probleme', $probleme);
            foreach (array_keys(self::CAT_LABELS) as $cat) {
                $eq->checkAndUpdateCmd('sante_hs_' . $cat, count($h['categories'][$cat]['hs']));
            }
            $eq->checkAndUpdateCmd('sante_hs_serveurs', count($h['serveurs']['hs']));
            $eq->checkAndUpdateCmd('sante_demons_ko', count($h['demons']));
            $eq->checkAndUpdateCmd('sante_piles', count($h['piles']));
        }
        if (!empty($h['nouveaux'])) {
            log::add('ollamaAgent', 'warning', '[Santé] Nouveaux hors ligne : ' . implode(', ', $h['nouveaux']));
        }
        return $h;
    }

    public static function healthSummary($h) {
        $parts = [];
        foreach (self::CAT_LABELS as $cat => $label) {
            $c = $h['categories'][$cat];
            if ($c['total'] > 0 && ($cat != 'autres' || count($c['hs']) > 0)) {
                $parts[] = $label . ' ' . count($c['hs']) . '/' . $c['total'] . ' HS';
            }
        }
        if ($h['serveurs']['total'] > 0) {
            $parts[] = 'Serveurs ' . count($h['serveurs']['hs']) . '/' . $h['serveurs']['total'] . ' HS';
        }
        $parts[] = 'Démons KO ' . count($h['demons']);
        $parts[] = 'Piles faibles ' . count($h['piles']);
        return implode(' · ', $parts);
    }

    /** Texte lisible de l'état (pour l'IA ou l'affichage) */
    public static function healthText($h, $detailed = true, $withLogs = false) {
        $l = ['État de Jeedom au ' . date('d/m/Y H:i', strtotime($h['date'])) . ' : ' . self::healthSummary($h)];
        $max = $detailed ? 40 : 10;
        foreach (self::CAT_LABELS as $cat => $label) {
            $c = $h['categories'][$cat];
            if (count($c['hs']) == 0) {
                continue;
            }
            $l[] = $label . ' hors ligne (' . count($c['hs']) . ') :';
            foreach (array_slice($c['hs'], 0, $max) as $e) {
                $l[] = '  - ' . $e['name'] . ' [' . $e['type'] . '] : ' . $e['reason'] . ', dernière communication ' . $e['last'];
            }
        }
        if (!empty($h['serveurs']['hs'])) {
            $l[] = 'Serveurs hors service :';
            foreach ($h['serveurs']['hs'] as $s) {
                $l[] = '  - ' . $s['name'] . ' : ' . $s['reason'];
            }
        }
        if (!empty($h['demons'])) {
            $l[] = 'Démons arrêtés : ' . implode(', ', $h['demons']);
        }
        if (!empty($h['dependances'])) {
            $l[] = 'Dépendances à réinstaller : ' . implode(', ', $h['dependances']);
        }
        if (!empty($h['piles'])) {
            $l[] = 'Piles faibles :';
            foreach (array_slice($h['piles'], 0, $max) as $p) {
                $l[] = '  - ' . $p['name'] . ' : ' . $p['level'] . ' %';
            }
        }
        if (!empty($h['signal'])) {
            $l[] = 'Signal radio faible (LQI) :';
            foreach (array_slice($h['signal'], 0, $max) as $p) {
                $l[] = '  - ' . $p['name'] . ' : ' . $p['value'];
            }
        }
        if (!empty($h['verification'])) {
            $l[] = 'Sans réponse à ce contrôle, en vérification (pas encore hors ligne) : ' . implode(', ', $h['verification']);
        }
        if (!empty($h['nouveaux'])) {
            $l[] = 'Nouveaux problèmes depuis le dernier contrôle : ' . implode(', ', $h['nouveaux']);
        }
        if (!empty($h['revenus'])) {
            $l[] = 'Revenus en ligne depuis le dernier contrôle : ' . implode(', ', $h['revenus']);
        }
        if ($detailed && !empty($h['systeme'])) {
            $s = [];
            foreach ($h['systeme'] as $k => $v) {
                $s[] = $k . ' : ' . $v;
            }
            $l[] = 'Système : ' . implode(' · ', $s);
        }
        if (!$h['ping']) {
            $l[] = '(Ping des équipements IP désactivé ou indisponible)';
        }
        if ($withLogs) {
            $errors = self::logErrors(24);
            if (empty($errors)) {
                $l[] = 'Aucune erreur dans les logs sur 24 h.';
            } else {
                $l[] = 'Erreurs dans les logs sur 24 h :';
                foreach (array_slice($errors, 0, 15, true) as $log => $e) {
                    $l[] = '  - ' . $log . ' : ' . $e['count'] . ' erreur(s), dernière : ' . $e['last'];
                }
            }
        }
        return implode("\n", $l);
    }

    /* ============================================================
     * Agenda
     * ============================================================ */

    private static function cmdFromConfig($value) {
        $value = trim((string)$value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^#?(\d+)#?$/', $value, $m)) {
            $cmd = cmd::byId($m[1]);
            return is_object($cmd) ? $cmd : null;
        }
        $id = str_replace('#', '', cmd::humanReadableToCmd($value));
        if (ctype_digit($id)) {
            $cmd = cmd::byId($id);
            return is_object($cmd) ? $cmd : null;
        }
        return null;
    }

    /** Commande action « Ajouter » de l'agenda : celle choisie, sinon recherche dans le plugin agenda */
    public function agendaAddCmd() {
        $cmd = self::cmdFromConfig($this->getConfiguration('agenda_cmd', ''));
        if (is_object($cmd)) {
            return $cmd;
        }
        $eqs = [];
        if (class_exists('agenda') && method_exists('agenda', 'mainAgenda')) {
            $main = agenda::mainAgenda();
            if (is_object($main)) {
                $eqs[] = $main;
            }
        }
        if (empty($eqs)) {
            $eqs = eqLogic::byType('agenda', true);
        }
        foreach ($eqs as $eq) {
            foreach ($eq->getCmd('action') as $c) {
                if ($c->getSubType() == 'message' && (in_array(strtolower($c->getLogicalId()), ['ajouter', 'add', 'quickadd']) || stripos($c->getName(), 'ajout') !== false)) {
                    return $c;
                }
            }
        }
        return null;
    }

    public static function normalizeMoment($m) {
        $m = strtolower(trim((string)$m));
        $m = str_replace(['é', 'è', 'ê', 'à', ' ', '-', '_'], ['e', 'e', 'e', 'a', '', '', ''], $m);
        $map = [
            'matin' => 'matin', 'midi' => 'midi', 'dejeuner' => 'midi',
            'apresmidi' => 'après-midi', 'aprem' => 'après-midi',
            'soir' => 'soir', 'soiree' => 'soir', 'diner' => 'soir',
            'journee' => 'journée', 'jour' => 'journée', 'toutelajournee' => 'journée',
        ];
        return $map[$m] ?? 'journée';
    }

    /** Construit le message compris par la commande « Ajouter » de l'agenda */
    public static function agendaMessage($args) {
        $date = trim((string)($args['date'] ?? ''));
        $d = DateTime::createFromFormat('Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) {
            $d2 = DateTime::createFromFormat('d/m/Y', $date);
            $date = ($d2) ? $d2->format('Y-m-d') : $date;
        }
        $parts = [];
        if ($date !== '') {
            $parts[] = $date;
        }
        $parts[] = self::normalizeMoment($args['moment'] ?? 'journée');
        $effet = strtolower(trim((string)($args['effet'] ?? 'info')));
        if ($effet == 'absent' || $effet == 'maison_vide' || $effet == 'maisonvide') {
            $parts[] = 'absent';
        } elseif ($effet == 'dehors' || $effet == 'repas_dehors') {
            $parts[] = 'dehors';
        } elseif ($effet == 'couverts') {
            $delta = (int)($args['couverts'] ?? 0);
            if ($delta != 0) {
                $parts[] = sprintf('%+d', $delta);
            }
        }
        return implode(' ', $parts);
    }

    private function agendaAdd($args) {
        $cmd = $this->agendaAddCmd();
        if (!is_object($cmd)) {
            return "Erreur : commande « Ajouter » de l'agenda introuvable (à choisir dans l'onglet Plugins & outils de l'agent).";
        }
        $nom = trim((string)($args['nom'] ?? ''));
        if ($nom === '') {
            return 'Erreur : le nom de l\'évènement est obligatoire.';
        }
        $message = self::agendaMessage($args);
        log::add('ollamaAgent', 'info', "[Agenda] Ajout via #{$cmd->getId()}# : titre=« {$nom} » message=« {$message} »");
        $cmd->execCmd(['title' => $nom, 'message' => $message]);
        return "Ajouté dans l'agenda : « {$nom} » — {$message}";
    }

    public static function agendaRead($from, $to) {
        $start = strtotime((string)$from) ?: strtotime('today');
        $end = strtotime((string)$to) ?: $start + 6 * 86400;
        if ($end < $start) {
            $end = $start;
        }
        if ($end - $start > 31 * 86400) {
            $end = $start + 31 * 86400;
        }
        if (class_exists('agenda') && method_exists('agenda', 'dayInfoFor')) {
            $jours = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'];
            $lines = [];
            for ($t = $start; $t <= $end; $t += 86400) {
                $day = date('Y-m-d', $t);
                $info = agenda::dayInfoFor($day);
                if (!is_array($info)) {
                    return "Agenda : aucun agenda actif.";
                }
                $line = $jours[(int)date('w', $t)] . ' ' . date('d/m', $t) . ' : ' . (trim((string)($info['summary'] ?? '')) ?: 'rien');
                if (isset($info['moments']['midi']['couverts'], $info['moments']['soir']['couverts'])) {
                    $line .= ' | couverts midi ' . $info['moments']['midi']['couverts'] . ', soir ' . $info['moments']['soir']['couverts'];
                }
                if (!empty($info['emptyMoments'])) {
                    $line .= ' | maison vide : ' . implode(', ', $info['emptyMoments']);
                }
                $lines[] = $line;
            }
            return implode("\n", $lines);
        }
        return self::dumpPlugin('agenda');
    }

    /* ============================================================
     * Outils (tools) proposés au modèle
     * ============================================================ */

    private static function tool($name, $description, $properties = [], $required = []) {
        return [
            'type' => 'function',
            'function' => [
                'name' => $name,
                'description' => $description,
                'parameters' => [
                    'type' => 'object',
                    'properties' => empty($properties) ? new stdClass() : (object)$properties,
                    'required' => $required,
                ],
            ],
        ];
    }

    private function buildReadTools() {
        $tools = [];
        if ($this->memoryEnabled() && $this->notesWritable()) {
            $tools[] = self::tool('retenir', 'Retient une information durable que l\'utilisateur donne ou demande de retenir (habitude, préférence, info sur la maison). Une phrase courte. Pas pour les infos du moment.', [
                'texte' => ['type' => 'string', 'description' => 'L\'information à retenir, en une phrase courte'],
            ], ['texte']);
            $tools[] = self::tool('oublier_note', 'Oublie une note permanente devenue fausse ou que l\'utilisateur demande d\'oublier.', [
                'numero' => ['type' => 'integer', 'description' => 'Numéro de la note dans la liste « ce que tu as retenu »'],
            ], ['numero']);
        }
        $plugins = $this->allowedPlugins();
        $full = $this->isFullRead();
        if (!empty($plugins) || $full) {
            $prop = ['type' => 'string', 'description' => 'Identifiant du plugin Jeedom' . (!empty($plugins) ? ' (ex. ' . implode(', ', $plugins) . ')' : '')];
            if (!$full) {
                $prop['enum'] = $plugins;
            }
            $tools[] = self::tool('lire_plugin', "Lit l'état actuel (commandes info et valeurs) des équipements d'un plugin Jeedom : repas, énergie, agenda, etc. Utilise filtre pour ne lire que ce qui t'intéresse.", [
                'plugin' => $prop,
                'filtre' => ['type' => 'string', 'description' => 'Mots à chercher dans le nom de l\'équipement ou de la commande (ex. batterie, soc, production, puissance). Conseillé.'],
            ], ['plugin']);
        }
        if ($full) {
            $tools[] = self::tool('chercher_commandes', 'Cherche dans tout Jeedom les commandes info dont l\'objet, l\'équipement ou le nom contient le texte, et donne leur valeur.', [
                'texte' => ['type' => 'string', 'description' => 'Texte à chercher (ex. température salon, batterie, piscine)'],
            ], ['texte']);
        }
        if (!empty($plugins) || $full || !empty($this->exposedInfoIds())) {
            $idsProp = ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'IDs des commandes (le nombre après #), plusieurs d\'un coup si besoin'];
            $tools[] = self::tool('lire_commande', 'Lit la valeur actuelle d\'une ou plusieurs commandes info Jeedom par leur ID (en un seul appel).', [
                'ids' => $idsProp,
            ], ['ids']);
            $tools[] = self::tool('duree_etat', 'Depuis combien de temps une commande a sa valeur actuelle (porte ouverte, lumière allumée, chauffage en marche…), ou la dernière fois qu\'elle a eu une valeur donnée.', [
                'ids' => $idsProp,
                'valeur' => ['type' => 'string', 'description' => 'Optionnel : valeur recherchée (ex. 1, 0, on). Vide = valeur actuelle'],
            ], ['ids']);
            if ($this->hasFeature('history')) {
                $tools[] = self::tool('lire_historique', 'Statistiques d\'une ou plusieurs commandes info historisées sur une période : min et max avec leur heure, moyenne, dernière valeur, tendance, énergie ; regroupement possible par heure, jour, semaine ou mois.', [
                    'ids' => $idsProp,
                    'heures' => ['type' => 'integer', 'description' => 'Nombre d\'heures en arrière (défaut 24). Ignoré si du/au est donné'],
                    'du' => ['type' => 'string', 'description' => 'Début : AAAA-MM-JJ [HH:MM], hier, début du mois, il y a 3 jours…'],
                    'au' => ['type' => 'string', 'description' => 'Fin (défaut : maintenant)'],
                    'regroupement' => ['type' => 'string', 'enum' => ['', 'heure', 'jour', 'semaine', 'mois'], 'description' => 'Une valeur par heure, jour, semaine ou mois'],
                    'calcul' => ['type' => 'string', 'enum' => ['moyenne', 'somme', 'min', 'max', 'ecart'], 'description' => 'Calcul par groupe. ecart = max-min, pour un compteur cumulé (kWh du jour)'],
                ], ['ids']);
            }
        }
        if (in_array($this->agentType(), ['general', 'majordome'], true) || $this->isFullRead()) {
            $tools[] = self::tool('resume_pieces', 'Résumé de chaque pièce Jeedom (température, lumières allumées, ouvertures, mouvements, puissance… selon les résumés configurés).', [
                'piece' => ['type' => 'string', 'description' => 'Optionnel : nom de la pièce (ex. salon). Vide = toute la maison'],
            ]);
        }
        if ($this->hasFeature('health')) {
            $tools[] = self::tool('etat_jeedom', 'Donne l\'état complet de Jeedom : équipements Zigbee, Z-Wave, Bluetooth et IP hors ligne, serveurs, démons, piles faibles, signal radio, erreurs des logs.');
        }
        if ($this->repasEnabled()) {
            $tools[] = self::tool('repas_regime', 'Régime et plan diététique du plugin repas (règles, quantités par repas, aliments autorisés, sauces maison) : à lire et respecter avant de proposer ou modifier un repas.');
            $tools[] = self::tool('repas_jour', 'Repas d\'un jour (plugin repas) : collations, midi et soir, couverts, gamelles, ingrédients, préparation et calories de la journée.', [
                'date' => ['type' => 'string', 'description' => 'Date AAAA-MM-JJ (défaut : aujourd\'hui)'],
            ]);
            $tools[] = self::tool('repas_semaine', 'Menu de la semaine (vendredi soir au vendredi midi) avec couverts, calories, moyenne par jour et alertes du plan.', [
                'decalage' => ['type' => 'integer', 'description' => '0 = semaine en cours, 1 = suivante, -1 = précédente'],
            ]);
            $tools[] = self::tool('repas_courses', 'Liste de courses de la semaine, rangée par rayon, avec ce qui reste à acheter.', [
                'decalage' => ['type' => 'integer', 'description' => '0 = semaine en cours, 1 = suivante'],
            ]);
            $tools[] = self::tool('repas_frigo', 'Contenu du frigo, du congélateur et du placard, avec les dates limites et ce qui est à finir.');
            $tools[] = self::tool('repas_recettes', 'Cherche dans le carnet de recettes du plugin repas (nom, protéine, ingrédient). Sans texte : les recettes aimées d\'abord.', [
                'texte' => ['type' => 'string', 'description' => 'Mots à chercher (ex. poulet, courgette, gratin). Vide = tout'],
                'moment' => ['type' => 'string', 'enum' => ['', 'midi', 'soir'], 'description' => 'Filtrer sur midi ou soir'],
            ]);
            $tools[] = self::tool('repas_recette', 'Détail d\'une recette du carnet : ingrédients pour 1 portion au plan, apports, préparation.', [
                'id' => ['type' => 'integer', 'description' => 'ID de la recette (#…)'],
                'moment' => ['type' => 'string', 'enum' => ['midi', 'soir'], 'description' => 'Quantités du plan du midi ou du soir'],
            ], ['id']);
            $tools[] = self::tool('repas_gouts', 'Goûts enregistrés dans le plugin repas : je n\'aime pas (avec remplaçant), j\'adore, et ce que l\'IA du plugin a noté.');
        }
        if ($this->hasFeature('agenda')) {
            $tools[] = self::tool('lire_agenda', 'Lit l\'agenda (évènements par moment de la journée, couverts, maison vide) entre deux dates.', [
                'du' => ['type' => 'string', 'description' => 'Date de début AAAA-MM-JJ'],
                'au' => ['type' => 'string', 'description' => 'Date de fin AAAA-MM-JJ'],
            ], ['du', 'au']);
            $tools[] = self::tool('ajouter_agenda', 'Ajoute UN évènement dans l\'agenda. Appeler une fois par évènement quand on demande d\'en ajouter plusieurs.', [
                'nom' => ['type' => 'string', 'description' => 'Nom court de l\'évènement (ex. Foot, Rugby Armand, Restau, Mamie)'],
                'date' => ['type' => 'string', 'description' => 'Date au format AAAA-MM-JJ, calculée à partir de la date du jour'],
                'moment' => ['type' => 'string', 'enum' => ['matin', 'midi', 'après-midi', 'soir', 'journée'], 'description' => 'Moment de la journée'],
                'effet' => ['type' => 'string', 'enum' => ['info', 'absent', 'dehors', 'couverts'], 'description' => 'info = simple info ; absent = maison vide ; dehors = repas pris dehors ; couverts = couverts en plus ou en moins'],
                'couverts' => ['type' => 'integer', 'description' => 'Seulement si effet = couverts : nombre de couverts en plus (positif) ou en moins (négatif)'],
            ], ['nom', 'date', 'moment']);
        }
        return $tools;
    }

    /**
     * Construit les déclarations d'outils (tools) pour les commandes actions exposées à l'agent.
     * Inspiré du mode Device control (Conversation + AI tools) d'Home Assistant.
     */
    private function buildActionTools($allowedActionCmdIds) {
        $tools = [];
        foreach ($allowedActionCmdIds as $cmdId) {
            $cmd = cmd::byId(trim($cmdId));
            if (!is_object($cmd) || $cmd->getType() != 'action') {
                continue;
            }
            if (ollamaAgentData::safetyReason($cmd) !== null) {
                continue; // jamais proposée à l'IA
            }
            $eqName = is_object($cmd->getEqLogic()) ? $cmd->getEqLogic()->getHumanName() : '';
            $properties = [];
            $required = [];
            if ($cmd->getSubType() == 'message') {
                $properties = [
                    'title' => ['type' => 'string', 'description' => 'Titre ou sujet'],
                    'message' => ['type' => 'string', 'description' => 'Contenu ou message à envoyer'],
                ];
                $required = ['message'];
            } elseif ($cmd->getSubType() == 'slider') {
                $properties = ['slider' => ['type' => 'number', 'description' => 'Valeur numérique cible']];
                $required = ['slider'];
            } elseif ($cmd->getSubType() == 'color') {
                $properties = ['color' => ['type' => 'string', 'description' => 'Couleur hexadécimale ex: #ff0000']];
                $required = ['color'];
            } elseif ($cmd->getSubType() == 'select') {
                $choices = ollamaAgentData::listChoices($cmd);
                $properties = ['select' => ['type' => 'string', 'description' => 'Valeur à choisir' . (!empty($choices) ? ' : ' . implode(', ', array_map(function ($c) {
                    return $c['value'] . ($c['label'] !== $c['value'] ? ' (' . $c['label'] . ')' : '');
                }, array_slice($choices, 0, 30))) : '')]];
                if (!empty($choices) && count($choices) <= 30) {
                    $properties['select']['enum'] = array_column($choices, 'value');
                }
                $required = ['select'];
            }
            $tools[] = self::tool('exec_cmd_' . $cmd->getId(), "Exécute la commande Jeedom '{$cmd->getName()}' de l'équipement '{$eqName}' (ID #{$cmd->getId()}#)", $properties, $required);
        }
        return $tools;
    }

    /** La commande info est-elle lisible par cet agent ? */
    private function canRead($cmd) {
        if ($this->isFullRead()) {
            return true;
        }
        if (in_array((string)$cmd->getId(), $this->exposedInfoIds(), true)) {
            return true;
        }
        $eq = $cmd->getEqLogic();
        return is_object($eq) && in_array($eq->getEqType_name(), $this->allowedPlugins(), true);
    }

    /** Conservé pour compatibilité : statistiques sur les N dernières heures */
    public static function readHistory($cmd, $hours) {
        return ollamaAgentData::statsText($cmd, ['heures' => $hours]);
    }

    public static function searchCmds($text, $limit = 40) {
        $needle = mb_strtolower(trim((string)$text));
        if ($needle === '') {
            return 'Texte de recherche vide.';
        }
        $words = array_filter(preg_split('/\s+/', $needle));
        $lines = [];
        $seen = [];
        foreach (eqLogic::all() as $eq) {
            if (!$eq->getIsEnable()) {
                continue;
            }
            $eqText = mb_strtolower($eq->getHumanName() . ' ' . $eq->getEqType_name());
            foreach ($eq->getCmd('info') as $cmd) {
                $hay = $eqText . ' ' . mb_strtolower($cmd->getName());
                $ok = true;
                foreach ($words as $w) {
                    if (mb_strpos($hay, $w) === false) {
                        $ok = false;
                        break;
                    }
                }
                if ($ok) {
                    $lines[] = self::cmdLine($cmd, 150);
                    $cl = self::eqCommentLine($eq, $seen);
                    if ($cl !== null) {
                        $lines[] = $cl;
                    }
                    if (count($lines) >= $limit) {
                        $lines[] = '… (résultats tronqués, préciser la recherche)';
                        return implode("\n", $lines);
                    }
                }
            }
        }
        return empty($lines) ? "Aucune commande trouvée pour « {$text} »." : implode("\n", $lines);
    }

    /** IDs demandés à un outil : ids (liste ou « 12, 15 ») ou id ; 20 au plus */
    public static function toolIds($args) {
        $raw = $args['ids'] ?? ($args['id'] ?? []);
        if (!is_array($raw)) {
            $raw = preg_split('/[\s,;]+/', (string)$raw);
        }
        $ids = [];
        foreach ($raw as $r) {
            $n = (int)preg_replace('/\D/', '', (string)$r);
            if ($n > 0 && !in_array($n, $ids, true)) {
                $ids[] = $n;
            }
        }
        return array_slice($ids, 0, 20);
    }

    private function executeToolCall($toolName, $args, $allowedActionCmdIds) {
        if (!is_array($args)) {
            $args = [];
        }
        log::add('ollamaAgent', 'info', "[ToolCall] {$toolName} " . ollamaAgentData::maskSecrets(json_encode($args, JSON_UNESCAPED_UNICODE)));
        try {
            switch ($toolName) {
                case 'retenir':
                    return ($this->memoryEnabled() && $this->notesWritable()) ? $this->addNote($args['texte'] ?? '') : 'Mémoire non autorisée.';
                case 'oublier_note':
                    return ($this->memoryEnabled() && $this->notesWritable()) ? $this->delNote($args['numero'] ?? 0) : 'Mémoire non autorisée.';
                case 'lire_plugin':
                    $p = (string)($args['plugin'] ?? '');
                    if (!$this->isFullRead() && !in_array($p, $this->allowedPlugins(), true)) {
                        return "Plugin « {$p} » non autorisé pour cet agent.";
                    }
                    return self::dumpPlugin($p, 60, (string)($args['filtre'] ?? ''));
                case 'chercher_commandes':
                    return $this->isFullRead() ? self::searchCmds($args['texte'] ?? '') : 'Recherche non autorisée.';
                case 'lire_commande':
                case 'lire_historique':
                case 'duree_etat':
                    if ($toolName == 'lire_historique' && !$this->hasFeature('history')) {
                        return 'Historique non autorisé pour cet agent.';
                    }
                    $out = [];
                    $seen = [];
                    foreach (self::toolIds($args) as $id) {
                        $cmd = cmd::byId($id);
                        if (!is_object($cmd) || $cmd->getType() != 'info') {
                            $out[] = "#{$id} : commande info introuvable.";
                            continue;
                        }
                        if (!$this->canRead($cmd)) {
                            $out[] = "#{$id} : commande non autorisée pour cet agent.";
                            continue;
                        }
                        $why = ollamaAgentData::unusableReason($cmd);
                        if ($why !== null) {
                            $out[] = "#{$id} : " . $why . ' (valeur peut-être périmée).';
                            if ($toolName != 'lire_commande') {
                                continue;
                            }
                        }
                        if (ollamaAgentData::isSecretName($cmd->getName()) && $toolName != 'lire_commande') {
                            $out[] = "#{$id} : valeur confidentielle.";
                            continue;
                        }
                        if ($toolName == 'lire_commande') {
                            $out[] = self::cmdLine($cmd, count($out) > 0 ? 400 : 1000);
                            $cl = self::eqCommentLine($cmd->getEqLogic(), $seen, '  ');
                            if ($cl !== null) {
                                $out[] = $cl;
                            }
                        } elseif ($toolName == 'duree_etat') {
                            $out[] = ollamaAgentData::durationText($cmd, isset($args['valeur']) ? (string)$args['valeur'] : null);
                        } else {
                            $out[] = ollamaAgentData::statsText($cmd, $args);
                        }
                    }
                    return empty($out) ? 'Aucun ID de commande donné.' : implode("\n", $out);
                case 'resume_pieces':
                    return (in_array($this->agentType(), ['general', 'majordome'], true) || $this->isFullRead()) ? ollamaAgentData::roomsText($args['piece'] ?? '') : 'Résumés des pièces non autorisés.';
                case 'etat_jeedom':
                    return self::healthText(self::getHealth(), true, true);
                case 'lire_agenda':
                    return $this->hasFeature('agenda') ? self::agendaRead($args['du'] ?? 'today', $args['au'] ?? '+6 days') : 'Agenda non autorisé.';
                case 'ajouter_agenda':
                    return $this->hasFeature('agenda') ? $this->agendaAdd($args) : 'Agenda non autorisé.';
            }
            if (strpos($toolName, 'repas_') === 0) {
                if (!$this->repasEnabled()) {
                    return 'Outils repas non disponibles (plugin repas absent ou non autorisé).';
                }
                switch ($toolName) {
                    case 'repas_regime':
                        return ollamaAgentRepas::regime();
                    case 'repas_jour':
                        return ollamaAgentRepas::jour($args['date'] ?? '');
                    case 'repas_semaine':
                        return ollamaAgentRepas::semaine((int)($args['decalage'] ?? 0));
                    case 'repas_courses':
                        return ollamaAgentRepas::courses((int)($args['decalage'] ?? 0));
                    case 'repas_frigo':
                        return ollamaAgentRepas::frigo();
                    case 'repas_recettes':
                        return ollamaAgentRepas::recettes($args['texte'] ?? '', $args['moment'] ?? '');
                    case 'repas_recette':
                        return ollamaAgentRepas::recette((int)($args['id'] ?? 0), $args['moment'] ?? '');
                    case 'repas_gouts':
                        return ollamaAgentRepas::gouts();
                }
            }
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'error', "[ToolCall] {$toolName} : " . $e->getMessage());
            return 'Erreur : ' . $e->getMessage();
        }

        if (!preg_match('/^exec_cmd_(\d+)$/', $toolName, $matches)) {
            return "Outil inconnu : {$toolName}";
        }
        $cmdId = $matches[1];
        if (!in_array((string)$cmdId, array_map('strval', $allowedActionCmdIds), true)) {
            log::add('ollamaAgent', 'warning', "[ToolCall] Commande action #{$cmdId}# non autorisée pour cet agent");
            return "Commande #{$cmdId}# non autorisée.";
        }
        $cmd = cmd::byId($cmdId);
        if (!is_object($cmd) || $cmd->getType() != 'action') {
            return "Commande action #{$cmdId}# introuvable.";
        }
        $safety = ollamaAgentData::safetyReason($cmd);
        if ($safety !== null) {
            log::add('ollamaAgent', 'warning', "[Sûreté] #{$cmdId}# ({$cmd->getHumanName()}) refusée : " . $safety);
            return "Commande #{$cmdId}# refusée : l'IA n'a pas le droit d'agir sur la sûreté de la maison (" . $safety . ').';
        }
        $why = ollamaAgentData::unusableReason($cmd);
        if ($why !== null) {
            log::add('ollamaAgent', 'warning', "[ToolCall] #{$cmdId}# non exécutée : " . $why);
            return "Commande #{$cmdId}# non exécutée : " . $why . '.';
        }
        $options = [];
        foreach (['title', 'message', 'slider', 'color', 'select'] as $key) {
            if (isset($args[$key])) {
                $options[$key] = $args[$key];
            }
        }
        if ($cmd->getSubType() == 'select') {
            $v = ollamaAgentData::resolveSelect($cmd, $options['select'] ?? '');
            if ($v === null) {
                $choices = array_column(ollamaAgentData::listChoices($cmd), 'value');
                return "Valeur « " . ($options['select'] ?? '') . " » impossible pour #{$cmdId}#. Choix possibles : " . implode(', ', $choices) . '.';
            }
            $options['select'] = $v;
        }
        if ($cmd->getSubType() == 'slider' && isset($options['slider'])) {
            if (!is_numeric($options['slider'])) {
                return "Valeur numérique attendue pour #{$cmdId}#.";
            }
            $mn = $cmd->getConfiguration('minValue', '');
            $mx = $cmd->getConfiguration('maxValue', '');
            if ($mn !== '' && is_numeric($mn) && $options['slider'] < $mn || $mx !== '' && is_numeric($mx) && $options['slider'] > $mx) {
                return "Valeur {$options['slider']} hors limites pour #{$cmdId}# (de {$mn} à {$mx}).";
            }
        }
        log::add('ollamaAgent', 'info', "[ToolCall] Exécution commande action #{$cmdId}# ({$cmd->getName()}) avec options=" . json_encode($options));
        $cmd->execCmd($options);
        return "Commande #{$cmdId}# exécutée avec succès.";
    }

    /* ============================================================
     * Commandes de l'agent
     * ============================================================ */

    private function ensureCmd($logicalId, $name, $type, $subType, $visible = 1) {
        $cmd = $this->getCmd(null, $logicalId);
        if (!is_object($cmd)) {
            $cmd = new ollamaAgentCmd();
            $cmd->setName(__($name, __FILE__));
            $cmd->setLogicalId($logicalId);
            $cmd->setEqLogic_id($this->getId());
            $cmd->setType($type);
            $cmd->setSubType($subType);
            $cmd->setIsVisible($visible);
            $cmd->save();
        }
        return $cmd;
    }

    /** Rendez-vous du majordome proposés à la création (modifiables ou supprimables ensuite) */
    const MAJORDOME_ROUTINES = "07:00;1-5;Briefing du matin : agenda du jour, repas du jour, conseil énergie (soleil, batterie, quand lancer les machines). Court.\n"
        . "08:30;6,7;Briefing du week-end : agenda, repas, conseil énergie. Court.\n"
        . "12:00;5;Liste de courses de la semaine, rangée par rayon, avant les courses de cet après-midi.\n"
        . "20:30;*;Bilan du soir : ce qui est prévu demain (agenda, repas), alertes de Jeedom à traiter. Ajuste ce qui doit l'être. Court.";

    public function preSave() {
        // un nouveau majordome reçoit son rythme de base (une seule fois)
        if ($this->agentType() == 'majordome' && trim((string)$this->getConfiguration('schedules', '')) === '' && $this->getConfiguration('routines_init', 0) != 1) {
            $this->setConfiguration('schedules', self::MAJORDOME_ROUTINES);
            $this->setConfiguration('routines_init', 1);
        }
    }

    public function postSave() {
        $rep = $this->ensureCmd('reponse', 'Réponse', 'info', 'string');
        // « toujours répéter » : deux réponses identiques déclenchent quand même les scénarios
        if ($rep->getConfiguration('repeatEventManagement', '') != 'always') {
            $rep->setConfiguration('repeatEventManagement', 'always');
            $rep->save();
        }
        $this->ensureCmd('statut', 'Statut', 'info', 'string');
        $noCmds = self::TYPE_NO_CMDS[$this->agentType()] ?? [];
        if (!in_array('moteur', $noCmds, true)) {
            $this->ensureCmd('moteur', 'Moteur utilisé', 'info', 'string', 0);
        }
        $duree = $this->ensureCmd('duree', 'Durée dernière réponse', 'info', 'numeric', 0);
        if ($duree->getUnite() != 's') {
            $duree->setUnite('s');
            $duree->save();
        }

        // Sorties structurées : une commande info par champ déclaré
        $fields = $this->parseOutputs();
        foreach ($fields as $slug => $f) {
            $sub = self::OUTPUT_TYPES[$f['type']];
            $c = $this->getCmd(null, 'out_' . $slug);
            if (!is_object($c)) {
                $c = $this->ensureCmd('out_' . $slug, $f['name'], 'info', $sub, 1);
            }
            $changed = false;
            if ($c->getSubType() != $sub) {
                $c->setSubType($sub);
                $changed = true;
            }
            if ($c->getConfiguration('repeatEventManagement', '') != 'always') {
                $c->setConfiguration('repeatEventManagement', 'always');
                $changed = true;
            }
            if ($changed) {
                $c->save();
            }
        }
        foreach ($this->getCmd('info') as $c) {
            if (strpos($c->getLogicalId(), 'out_') === 0 && !isset($fields[substr($c->getLogicalId(), 4)])) {
                $c->remove();
            }
        }
        if (!empty($fields)) {
            $this->ensureCmd('sorties_json', 'Sorties (JSON)', 'info', 'string', 0);
        } else {
            $c = $this->getCmd(null, 'sorties_json');
            if (is_object($c)) {
                $c->remove();
            }
        }

        $visionCmds = [
            'description' => ['Description', 'string', 1],
            'intrusion' => ['Intrusion', 'binary', 1],
            'fausse_alarme' => ['Fausse alarme', 'binary', 0],
            'verdict' => ['Verdict', 'string', 1],
        ];
        if ($this->agentType() == 'vision') {
            foreach ($visionCmds as $lid => $d) {
                $c = $this->ensureCmd($lid, $d[0], 'info', $d[1], $d[2]);
                if ($c->getConfiguration('repeatEventManagement', '') != 'always') {
                    $c->setConfiguration('repeatEventManagement', 'always');
                    $c->save();
                }
            }
            $this->ensureCmd('analyser', 'Analyser', 'action', 'other');
        } else {
            foreach (array_merge(array_keys($visionCmds), ['analyser']) as $lid) {
                $c = $this->getCmd(null, $lid);
                if (is_object($c)) {
                    $c->remove();
                }
            }
        }
        if (!in_array('nouvelle_conversation', $noCmds, true)) {
            $this->ensureCmd('nouvelle_conversation', 'Nouvelle conversation', 'action', 'other');
        }
        if (!in_array('memoire_echanges', $noCmds, true)) {
            $this->ensureCmd('memoire_echanges', 'Mémoire - échanges', 'info', 'numeric', 0);
        }
        foreach ($noCmds as $lid) {
            $c = $this->getCmd(null, $lid);
            if (is_object($c)) {
                $c->remove();
            }
        }
        // boutons prêts à l'emploi du type ; ceux d'un autre type sont retirés
        $presets = self::TYPE_PRESETS[$this->agentType()] ?? [];
        foreach ($presets as $lid => $def) {
            $this->ensureCmd($lid, $def[0], 'action', 'other');
        }
        foreach ($this->getCmd('action') as $c) {
            if (strpos($c->getLogicalId(), 'preset_') === 0 && !isset($presets[$c->getLogicalId()])) {
                $c->remove();
            }
        }
        $demande = $this->getCmd(null, 'demande');
        if (!is_object($demande)) {
            $demande = $this->ensureCmd('demande', 'Demande', 'action', 'message');
            $demande->setDisplay('title_placeholder', __('Chemin image (optionnel)', __FILE__));
            $demande->setDisplay('message_placeholder', __('Votre question ou consigne...', __FILE__));
            $demande->save();
        }

        if ($this->hasFeature('health')) {
            foreach (self::HEALTH_CMDS as $lid => $def) {
                $visible = in_array($lid, ['sante_resume', 'sante_liste', 'sante_probleme']) ? 1 : 0;
                $this->ensureCmd($lid, $def[0], 'info', $def[1], $visible);
            }
            $analyse = $this->getCmd(null, 'analyser_sante');
            if (!is_object($analyse)) {
                $analyse = $this->ensureCmd('analyser_sante', 'Bilan santé', 'action', 'message');
                $analyse->setDisplay('title_disable', 1);
                $analyse->setDisplay('message_placeholder', __('Consigne (vide = consigne de l\'agent)', __FILE__));
                $analyse->save();
            }
            $refresh = $this->ensureCmd('rafraichir_sante', 'Rafraîchir santé', 'action', 'other');
        } else {
            foreach (array_merge(array_keys(self::HEALTH_CMDS), ['analyser_sante', 'rafraichir_sante']) as $lid) {
                $cmd = $this->getCmd(null, $lid);
                if (is_object($cmd)) {
                    $cmd->remove();
                }
            }
        }
    }

    /* ============================================================
     * Mémoire : conversation courte + notes permanentes
     * ============================================================ */

    const MAX_NOTES = 40;
    const NOTE_MAX_LEN = 250;

    public function memoryEnabled() {
        if ($this->agentType() == 'vision') {
            return false; // chaque image est analysée seule
        }
        return $this->getConfiguration('memory_disable', 0) != 1;
    }

    public function memoryTurns() {
        $n = (int)$this->getConfiguration('memory_turns', 5);
        return $n > 0 ? min($n, 20) : 5;
    }

    /** Minutes sans échange avant d'oublier la conversation (0 = jamais) */
    public function memoryMinutes() {
        $v = $this->getConfiguration('memory_minutes', '');
        return ($v === '' || !is_numeric($v)) ? 30 : max(0, (int)$v);
    }

    public function notesWritable() {
        return $this->getConfiguration('notes_agent_disable', 0) != 1;
    }

    /** Nombre d'échanges conservés en base par agent (pour l'historique) */
    const KEEP_EXCHANGES = 200;

    /** Table de la conversation (créée à l'installation, ou au premier usage si les fichiers ont été copiés à la main) */
    public static function ensureTable() {
        static $tableOk = false; // pas de propriété de classe (voir pingAvailable)
        if ($tableOk) {
            return;
        }
        DB::Prepare("CREATE TABLE IF NOT EXISTS `ollamaAgent_message` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `eqLogic_id` INT NOT NULL,
            `datetime` DATETIME NOT NULL,
            `user` MEDIUMTEXT NULL,
            `assistant` MEDIUMTEXT NULL,
            PRIMARY KEY (`id`),
            KEY `eqLogic_id` (`eqLogic_id`, `id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", [], DB::FETCH_TYPE_ROW);
        $tableOk = true;
    }

    /** Échanges encore valides de la conversation en cours : [['user' => …, 'assistant' => …, 'ts' => …], …] */
    public function getHistory() {
        self::ensureTable();
        $rows = DB::Prepare('SELECT `user`, `assistant`, `datetime` FROM `ollamaAgent_message` WHERE `eqLogic_id` = :id ORDER BY `id` DESC LIMIT ' . (int)$this->memoryTurns(),
            ['id' => $this->getId()], DB::FETCH_TYPE_ALL);
        if (!is_array($rows) || empty($rows)) {
            return [];
        }
        // du plus récent au plus ancien : on s'arrête au premier trou de plus de N minutes (= conversation précédente)
        $minutes = $this->memoryMinutes();
        $out = [];
        $ref = time();
        foreach ($rows as $r) {
            $ts = (int)strtotime($r['datetime']);
            if ($minutes > 0 && $ref - $ts > $minutes * 60) {
                break;
            }
            $out[] = ['user' => (string)$r['user'], 'assistant' => (string)$r['assistant'], 'ts' => $ts];
            $ref = $ts;
        }
        return array_reverse($out);
    }

    public function saveExchange($user, $assistant) {
        self::ensureTable();
        DB::Prepare('INSERT INTO `ollamaAgent_message` (`eqLogic_id`, `datetime`, `user`, `assistant`) VALUES (:id, :dt, :u, :a)', [
            'id' => $this->getId(),
            'dt' => date('Y-m-d H:i:s'),
            'u' => self::shortValue($user, 2000),
            'a' => mb_substr(trim((string)$assistant), 0, 3000),
        ], DB::FETCH_TYPE_ROW);
        // on garde les 200 derniers échanges de l'agent
        $row = DB::Prepare('SELECT `id` FROM `ollamaAgent_message` WHERE `eqLogic_id` = :id ORDER BY `id` DESC LIMIT 1 OFFSET ' . (self::KEEP_EXCHANGES - 1),
            ['id' => $this->getId()], DB::FETCH_TYPE_ROW);
        if (is_array($row) && !empty($row['id'])) {
            DB::Prepare('DELETE FROM `ollamaAgent_message` WHERE `eqLogic_id` = :id AND `id` < :min', ['id' => $this->getId(), 'min' => (int)$row['id']], DB::FETCH_TYPE_ROW);
        }
        $this->checkAndUpdateCmd('memoire_echanges', count($this->getHistory()));
    }

    /** Nouvelle conversation : les échanges en base sont effacés */
    public function clearHistory() {
        self::ensureTable();
        DB::Prepare('DELETE FROM `ollamaAgent_message` WHERE `eqLogic_id` = :id', ['id' => $this->getId()], DB::FETCH_TYPE_ROW);
        $this->checkAndUpdateCmd('memoire_echanges', 0);
        log::add('ollamaAgent', 'info', '[Mémoire] Conversation effacée pour l\'agent ' . $this->getName());
    }

    /** Suppression de l'agent : sa conversation et ses notes partent avec lui */
    public function preRemove() {
        try {
            self::ensureTable();
            DB::Prepare('DELETE FROM `ollamaAgent_message` WHERE `eqLogic_id` = :id', ['id' => $this->getId()], DB::FETCH_TYPE_ROW);
            config::remove($this->notesKey(), 'ollamaAgent');
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'warning', '[Mémoire] Nettoyage à la suppression : ' . $e->getMessage());
        }
    }

    private function notesKey() {
        return 'notes_' . $this->getId();
    }

    /** Notes permanentes (une par ligne), modifiables dans la page de l'agent */
    public function getNotes() {
        $raw = (string)config::byKey($this->notesKey(), 'ollamaAgent', '');
        return array_values(array_filter(array_map('trim', preg_split('/\R/', $raw)), 'strlen'));
    }

    public function setNotes($notes) {
        if (!is_array($notes)) {
            $notes = preg_split('/\R/', (string)$notes);
        }
        $clean = [];
        foreach ($notes as $n) {
            $n = trim(preg_replace('/\s+/', ' ', (string)$n));
            if ($n !== '') {
                $clean[] = mb_substr($n, 0, self::NOTE_MAX_LEN);
            }
        }
        config::save($this->notesKey(), implode("\n", array_slice($clean, 0, self::MAX_NOTES)), 'ollamaAgent');
    }

    private function addNote($texte) {
        $texte = trim(preg_replace('/\s+/', ' ', (string)$texte));
        if ($texte === '') {
            return 'Note vide : rien retenu.';
        }
        $notes = $this->getNotes();
        foreach ($notes as $n) {
            if (mb_strtolower($n) == mb_strtolower($texte)) {
                return 'Déjà retenu.';
            }
        }
        if (count($notes) >= self::MAX_NOTES) {
            return 'Mémoire pleine (' . self::MAX_NOTES . ' notes) : demande d\'abord d\'oublier une note.';
        }
        $notes[] = $texte;
        $this->setNotes($notes);
        log::add('ollamaAgent', 'info', '[Mémoire] ' . $this->getName() . ' retient : ' . $texte);
        return 'Retenu (note ' . count($notes) . ') : ' . $texte;
    }

    private function delNote($numero) {
        $notes = $this->getNotes();
        $i = (int)$numero - 1;
        if (!isset($notes[$i])) {
            return "Note {$numero} introuvable.";
        }
        $old = $notes[$i];
        unset($notes[$i]);
        $this->setNotes(array_values($notes));
        log::add('ollamaAgent', 'info', '[Mémoire] ' . $this->getName() . ' oublie : ' . $old);
        return 'Oublié : ' . $old;
    }

    private function notesContext() {
        $notes = $this->getNotes();
        if (empty($notes)) {
            return '';
        }
        $l = ["\n--- CE QUE TU AS RETENU (notes permanentes) ---"];
        foreach ($notes as $i => $n) {
            $l[] = ($i + 1) . '. ' . $n;
        }
        return implode("\n", $l);
    }

    public static function tmpDir() {
        $dir = sys_get_temp_dir();
        try {
            if (method_exists('jeedom', 'getTmpFolder')) {
                $dir = jeedom::getTmpFolder('ollamaAgent');
            }
        } catch (Throwable $e) {
        }
        return rtrim($dir, '/');
    }

    /** Une seule demande à la fois par agent : la suivante attend et voit l'échange précédent */
    private function lockFile() {
        return self::tmpDir() . '/agent_' . $this->getId() . '.lock';
    }

    /* ---------- Priorité (vision) ---------- */

    public function isPriority() {
        return $this->agentType() == 'vision' || $this->getConfiguration('priority', 0) == 1;
    }

    /** Un agent prioritaire est-il en train de travailler ? (marqueurs de plus de 5 min ignorés) */
    /* Bouton « Arrêter les demandes en cours » : les demandes commencées avant l'appui s'arrêtent */
    public static function stopFile() {
        return self::tmpDir() . '/stop.flag';
    }

    public static function stopRequested($since) {
        $f = self::stopFile();
        if (!is_file($f)) {
            return false;
        }
        return (float)trim((string)@file_get_contents($f)) >= (float)$since;
    }

    /** Arrête tout : demandes Ollama et Claude en cours (agents et autres plugins), modèles déchargés */
    public static function stopAll() {
        @file_put_contents(self::stopFile(), (string)microtime(true));
        $killed = 0;
        foreach (['plugins/ollamaAgent/core/php/worker.php', 'ollamaAgent/data/claude/home/.local'] as $pattern) {
            $out = [];
            exec('pgrep -f ' . escapeshellarg($pattern) . ' 2>/dev/null', $out);
            foreach ($out as $pid) {
                $pid = (int)$pid;
                if ($pid > 1 && $pid != getmypid()) {
                    if (function_exists('posix_kill')) {
                        @posix_kill($pid, 9);
                    } else {
                        exec('kill -9 ' . $pid . ' 2>/dev/null');
                    }
                    $killed++;
                }
            }
        }
        foreach (glob(self::tmpDir() . '/priority_*.flag') ?: [] as $f) {
            @unlink($f);
        }
        sleep(1); // laisse les demandes des autres plugins (repas…) voir l'arrêt et couper Ollama
        try {
            $unloaded = self::unloadAll();
        } catch (Exception $e) {
            $unloaded = ['(Ollama injoignable)'];
        }
        foreach (eqLogic::byType('ollamaAgent') as $eq) {
            $eq->checkAndUpdateCmd('statut', 'Arrêté');
        }
        log::add('ollamaAgent', 'info', '[Arrêt] Bouton Arrêter : ' . $killed . ' processus arrêté(s), modèles déchargés : ' . (empty($unloaded) ? 'aucun' : implode(', ', $unloaded)));
        return 'Demandes arrêtées (' . $killed . ' processus). Modèles déchargés : ' . (empty($unloaded) ? 'aucun' : implode(', ', $unloaded)) . '.';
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

    public static function priorityActive() {
        foreach (glob(self::tmpDir() . '/priority_*.flag') ?: [] as $f) {
            $mt = @filemtime($f);
            if ($mt !== false && time() - $mt < 300) {
                return true;
            }
            @unlink($f);
        }
        return false;
    }

    /** Attend la fin des agents prioritaires (5 min max) */
    public static function waitPriority($max = 300) {
        $start = time();
        while (self::priorityActive() && time() - $start < $max) {
            usleep(300000);
        }
    }

    /** Les demandes de cet agent peuvent-elles être coupées par un agent prioritaire ? */
    private function interruptible() {
        return !$this->isPriority() && $this->getConfiguration('cpu_only', 0) != 1;
    }

    /* ============================================================
     * Image (vision)
     * ============================================================ */

    /** Image depuis un fichier, une URL (http) ou une commande Jeedom (#id# ou #[Objet][Eq][Cmd]#) dont la valeur est un chemin ou une URL */
    public function loadImage($source, $depth = 0) {
        $source = trim((string)$source);
        if ($source === '' || $depth > 2) {
            return null;
        }
        if (preg_match('/^#.+#$/', $source)) {
            $cmd = self::cmdFromConfig($source);
            if (is_object($cmd) && $cmd->getType() == 'info') {
                return $this->loadImage((string)$cmd->execCmd(), $depth + 1);
            }
            log::add('ollamaAgent', 'warning', '[Image] Commande introuvable : ' . $source);
            return null;
        }
        if (preg_match('#^https?://#i', $source)) {
            $ch = curl_init($source);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 4);
            $data = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($data === false || $data === '' || $code < 200 || $code >= 300) {
                log::add('ollamaAgent', 'warning', '[Image] Téléchargement impossible (HTTP ' . $code . ') : ' . $source);
                return null;
            }
        } else {
            if (!is_file($source)) {
                log::add('ollamaAgent', 'warning', '[Image] Fichier introuvable : ' . $source);
                return null;
            }
            $data = @file_get_contents($source);
            if ($data === false) {
                return null;
            }
        }
        return self::resizeImage($data, (int)$this->getConfiguration('image_max_width', $this->agentType() == 'vision' ? 640 : 0));
    }

    /** Réduit l'image à une largeur maximale (plus rapide à analyser). 0 = taille d'origine */
    public static function resizeImage($data, $maxWidth) {
        if ($maxWidth <= 0 || !function_exists('imagecreatefromstring')) {
            return $data;
        }
        $img = @imagecreatefromstring($data);
        if ($img === false) {
            return $data;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        if ($w <= $maxWidth) {
            imagedestroy($img);
            return $data;
        }
        $nh = (int)round($h * $maxWidth / $w);
        $small = imagecreatetruecolor($maxWidth, $nh);
        imagecopyresampled($small, $img, 0, 0, 0, 0, $maxWidth, $nh, $w, $h);
        ob_start();
        imagejpeg($small, null, 85);
        $out = ob_get_clean();
        imagedestroy($img);
        imagedestroy($small);
        return $out !== '' ? $out : $data;
    }

    /** Verdict de la vision : INTRUSION / RAS / DOUTE (réponse hors format = DOUTE, erreur = ERREUR) */
    public static function parseVerdict($reply, $isError = false) {
        if ($isError) {
            return ['verdict' => 'ERREUR', 'description' => (string)$reply];
        }
        $txt = trim((string)$reply);
        if (preg_match('/\b(INTRUSION|RAS|DOUTE)\b\s*[:\-–—]?\s*(.*)$/su', $txt, $m)) {
            return ['verdict' => $m[1], 'description' => trim(preg_replace('/\s+/', ' ', $m[2]))];
        }
        return ['verdict' => 'DOUTE', 'description' => self::shortValue($txt, 200)];
    }

    /* ============================================================
     * Fin de demande : commandes, vision, durée, notification
     * ============================================================ */

    /* ============================================================
     * Sorties structurées : champs déclarés → commandes info
     * ============================================================ */

    const OUTPUT_TYPES = ['binaire' => 'binary', 'nombre' => 'numeric', 'texte' => 'string', 'liste' => 'string'];

    /**
     * Lit une valeur JSON de la configuration du plugin.
     * Jeedom décode déjà lui-même le JSON enregistré : config::byKey renvoie un tableau.
     * Retourne null si la clé n'a jamais été enregistrée.
     */
    public static function configArray($key) {
        $v = config::byKey($key, 'ollamaAgent', null);
        if (is_array($v)) {
            return $v;
        }
        if ($v === null || $v === '') {
            return null;
        }
        $j = json_decode((string)$v, true);
        return is_array($j) ? $j : null;
    }

    public static function slug($txt) {
        $t = mb_strtolower(trim((string)$txt));
        $t = strtr($t, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'œ' => 'oe']);
        return trim(preg_replace('/[^a-z0-9]+/', '_', $t), '_');
    }

    /**
     * Champs déclarés, une ligne par champ : « nom;type;description »
     * type : binaire, nombre, texte, ou liste(valeur1|valeur2|…)
     */
    public function parseOutputs() {
        if ($this->agentType() == 'vision') {
            return [];
        }
        $out = [];
        foreach (preg_split('/\R/', (string)$this->getConfiguration('outputs', '')) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] == '#') {
                continue;
            }
            $p = array_map('trim', explode(';', $line, 3));
            $slug = self::slug($p[0] ?? '');
            if ($slug === '' || isset($out[$slug])) {
                continue;
            }
            $typeRaw = mb_strtolower($p[1] ?? 'texte');
            $values = [];
            if (preg_match('/^liste\s*\((.*)\)$/u', $typeRaw, $m)) {
                $type = 'liste';
                $values = array_values(array_filter(array_map('trim', explode('|', $m[1])), 'strlen'));
            } else {
                $type = isset(self::OUTPUT_TYPES[$typeRaw]) ? $typeRaw : 'texte';
            }
            $out[$slug] = ['name' => $p[0], 'type' => $type, 'values' => $values, 'description' => $p[2] ?? ''];
        }
        return array_slice($out, 0, 20, true);
    }

    /** Schéma JSON envoyé à Ollama (format) */
    public static function outputsSchema($fields) {
        $props = [];
        foreach ($fields as $slug => $f) {
            switch ($f['type']) {
                case 'binaire':
                    $props[$slug] = ['type' => ['integer', 'null'], 'enum' => [0, 1, null]];
                    break;
                case 'nombre':
                    $props[$slug] = ['type' => ['number', 'null']];
                    break;
                case 'liste':
                    $props[$slug] = ['type' => ['string', 'null'], 'enum' => array_merge($f['values'], [null])];
                    break;
                default:
                    $props[$slug] = ['type' => ['string', 'null']];
            }
            if ($f['description'] !== '') {
                $props[$slug]['description'] = $f['description'];
            }
        }
        return ['type' => 'object', 'properties' => $props, 'required' => array_keys($fields)];
    }

    /** Ligne ajoutée au contexte de l'agent pour que sa réponse contienne ces informations */
    private function outputsContext($fields) {
        $l = ["\n--- INFORMATIONS À DONNER CLAIREMENT DANS TA RÉPONSE ---"];
        foreach ($fields as $f) {
            $l[] = '- ' . $f['name'] . ($f['description'] !== '' ? ' : ' . $f['description'] : '') . ($f['type'] == 'liste' ? ' (' . implode(', ', $f['values']) . ')' : '');
        }
        return implode("\n", $l);
    }

    /** 2e demande, sans outils et au format imposé : remplit les champs à partir de la réponse */
    private function extractOutputs($fields, $prompt, $reply, $model, $timeout, $useClaude = false, &$usedFallback = false) {
        $desc = [];
        foreach ($fields as $slug => $f) {
            $t = $f['type'] == 'liste' ? 'une valeur parmi : ' . implode(', ', $f['values']) : ($f['type'] == 'binaire' ? '1 = oui, 0 = non' : $f['type']);
            $desc[] = '- ' . $slug . ' (' . $t . ')' . ($f['description'] !== '' ? ' : ' . $f['description'] : '');
        }
        $payload = [
            'model' => $model,
            'stream' => false,
            'think' => false,
            'format' => self::outputsSchema($fields),
            'messages' => [
                ['role' => 'system', 'content' => "Tu remplis des champs à partir de la réponse d'un assistant. Réponds uniquement avec l'objet JSON demandé. Si la réponse ne contient pas l'information, mets null. N'invente rien."],
                ['role' => 'user', 'content' => "Question posée :\n" . $prompt . "\n\nRéponse de l'assistant :\n" . $reply . "\n\nChamps à remplir :\n" . implode("\n", $desc)],
            ],
            'options' => ['temperature' => 0],
        ];
        if ($this->getConfiguration('cpu_only', 0) == 1) {
            $payload['options']['num_gpu'] = 0;
        }
        $keepAlive = $this->keepAliveDuring();
        if ($keepAlive !== null) {
            $payload['keep_alive'] = $keepAlive;
        }
        if ($useClaude) {
            $res = ollamaAgentClaude::chat($payload, $timeout);
            if (ollamaAgentClaude::isFallbackError($res) && ollamaAgentClaude::fallbackToOllama()) {
                $useClaude = false;
                if (!$usedFallback) {
                    $usedFallback = true;
                    $this->prepareFallback($model);
                }
            }
        }
        for ($try = 0; !$useClaude && $try < 5; $try++) {
            $res = self::chatOllama($payload, $timeout, $this->interruptible());
            if (!empty($res['interrupted'])) {
                self::waitPriority();
                continue;
            }
            break;
        }
        if (!$res['ok']) {
            log::add('ollamaAgent', 'warning', '[Sorties] ' . $res['error']);
            return null;
        }
        $content = trim((string)($res['data']['message']['content'] ?? ''));
        $content = preg_replace('/^```(?:json)?\s*|\s*```$/', '', $content);
        $data = json_decode($content, true);
        if (!is_array($data)) {
            log::add('ollamaAgent', 'warning', '[Sorties] JSON illisible : ' . mb_substr($content, 0, 300));
            return null;
        }
        return $data;
    }

    /** Écrit les valeurs dans les commandes (null = commande inchangée) */
    private function applyOutputs($fields, $data) {
        $clean = [];
        foreach ($fields as $slug => $f) {
            $v = $data[$slug] ?? null;
            if ($v === null || $v === '') {
                continue;
            }
            switch ($f['type']) {
                case 'binaire':
                    $v = (in_array($v, [1, '1', true, 'true', 'oui'], true) || $v === 1.0) ? 1 : 0;
                    break;
                case 'nombre':
                    if (!is_numeric(str_replace(',', '.', (string)$v))) {
                        continue 2;
                    }
                    $v = 0 + str_replace(',', '.', (string)$v);
                    break;
                case 'liste':
                    if (!in_array((string)$v, $f['values'], true)) {
                        continue 2;
                    }
                    break;
                default:
                    $v = self::shortValue($v, 1000);
            }
            $clean[$slug] = $v;
            $this->checkAndUpdateCmd('out_' . $slug, $v);
        }
        $this->checkAndUpdateCmd('sorties_json', json_encode($clean, JSON_UNESCAPED_UNICODE));
        log::add('ollamaAgent', 'info', '[Sorties] ' . $this->getName() . ' : ' . json_encode($clean, JSON_UNESCAPED_UNICODE));
        return $clean;
    }

    private function finishRequest($reply, $isError, $imageFile, $tStart, $context = []) {
        $verdict = null;
        if ($this->agentType() == 'vision') {
            $v = self::parseVerdict($reply, $isError);
            $verdict = $v['verdict'];
            // description et binaires d'abord, Verdict en dernier (déclencheur conseillé) : le scénario lit des valeurs à jour
            $this->checkAndUpdateCmd('description', $v['description']);
            $this->checkAndUpdateCmd('intrusion', $verdict == 'INTRUSION' ? 1 : 0);
            $this->checkAndUpdateCmd('fausse_alarme', $verdict == 'RAS' ? 1 : 0);
            $this->checkAndUpdateCmd('verdict', $verdict);
            log::add('ollamaAgent', 'info', '[Vision] Verdict ' . $verdict . ' : ' . $v['description']);
        }
        $duree = round(microtime(true) - $tStart, 1);
        $this->checkAndUpdateCmd('duree', $duree);
        $this->checkAndUpdateCmd('reponse', $reply);
        $this->checkAndUpdateCmd('statut', $isError ? 'Erreur' : 'Prêt');
        log::add('ollamaAgent', 'info', '[Agent ' . $this->getName() . '] Réponse en ' . $duree . ' s (statut=' . ($isError ? 'Erreur' : 'Prêt') . ')');
        $viaMessaging = isset($context['reply_to']);
        if ($viaMessaging) {
            $msgText = $isError ? 'Désolé, je n\'ai pas pu répondre. ' . preg_replace('/^Erreur Ollama\s*:\s*/u', '', $reply) : $reply;
            ollamaAgentMessaging::sendReply($msgText, (string)$context['reply_to'], $this->getName());
        }
        // pas de double envoi si la commande d'envoi de l'agent est celle de la messagerie
        $notifyCmd = self::cmdFromConfig($this->getConfiguration('notify_cmd', ''));
        if (!$viaMessaging || !is_object($notifyCmd) || (string)$notifyCmd->getId() !== ollamaAgentMessaging::replyCmdId()) {
            $this->notify($reply, $isError, $verdict, $imageFile);
        }
    }

    /** Envoie la réponse à la commande de notification choisie (Telegram, Pushover, Alexa…) */
    private function notify($reply, $isError, $verdict, $imageFile) {
        $cmd = self::cmdFromConfig($this->getConfiguration('notify_cmd', ''));
        if (!is_object($cmd) || $cmd->getType() != 'action') {
            return;
        }
        if ($isError && $this->getConfiguration('notify_no_errors', 0) == 1) {
            return;
        }
        if ($verdict == 'RAS' && $this->getConfiguration('notify_ras', 0) != 1) {
            return;
        }
        $options = ['title' => $this->getName() . ($verdict !== null ? ' : ' . $verdict : ''), 'message' => $reply];
        if ($imageFile !== '' && is_file($imageFile) && $this->getConfiguration('notify_no_image', 0) != 1) {
            $options['files'] = [$imageFile];
        }
        try {
            $cmd->execCmd($options);
            log::add('ollamaAgent', 'debug', '[Notification] Envoyée via #' . $cmd->getId() . '#');
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'warning', '[Notification] ' . $e->getMessage());
        }
    }

    /* ============================================================
     * Demandes programmées
     * ============================================================ */

    /** Lignes « HH:MM;jours;demande » — jours : * (tous), 1-5 (lun→ven), 6,7 (week-end) */
    public function parseSchedules() {
        $out = [];
        foreach (preg_split('/\R/', (string)$this->getConfiguration('schedules', '')) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] == '#') {
                continue;
            }
            $p = explode(';', $line, 3);
            if (count($p) < 3 || !preg_match('/^(\d{1,2}):(\d{2})$/', trim($p[0]), $t) || trim($p[2]) === '') {
                continue;
            }
            $days = [];
            $spec = str_replace(' ', '', trim($p[1]));
            foreach (explode(',', $spec === '' ? '*' : $spec) as $part) {
                if ($part == '*') {
                    $days = range(1, 7);
                } elseif (preg_match('/^([1-7])-([1-7])$/', $part, $r)) {
                    $days = array_merge($days, range((int)$r[1], (int)$r[2]));
                } elseif (preg_match('/^[1-7]$/', $part)) {
                    $days[] = (int)$part;
                }
            }
            $out[] = ['time' => sprintf('%02d:%02d', $t[1], $t[2]), 'days' => array_values(array_unique($days)), 'prompt' => trim($p[2])];
        }
        return $out;
    }

    public static function cron() {
        $now = date('H:i');
        $day = (int)date('N');
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            foreach ($eq->parseSchedules() as $sch) {
                if ($sch['time'] == $now && in_array($day, $sch['days'], true)) {
                    log::add('ollamaAgent', 'info', '[Programmation] ' . $eq->getName() . ' à ' . $now . ' : ' . $sch['prompt']);
                    $eq->triggerAsyncRequest($sch['prompt']);
                }
            }
        }
    }

    public function triggerAsyncRequest($prompt, $imagePath = '', $memoryPrompt = null) {
        log::add('ollamaAgent', 'info', '[Agent ' . $this->getName() . ' #' . $this->getId() . '] Nouvelle demande reçue : ' . mb_substr($prompt, 0, 120));
        $this->checkAndUpdateCmd('statut', 'Analyse en cours...');

        $worker = dirname(__FILE__) . '/../php/worker.php';
        $phpBin = defined('PHP_BINARY') && !empty(PHP_BINARY) ? PHP_BINARY : 'php';
        $cmd = escapeshellcmd($phpBin) . ' ' . escapeshellarg($worker) . ' ' . escapeshellarg($this->getId()) . ' ' . escapeshellarg(base64_encode($prompt)) . ' ' . escapeshellarg(base64_encode((string)$imagePath)) . ' ' . escapeshellarg(base64_encode($memoryPrompt === null ? $prompt : (string)$memoryPrompt)) . ' >> ' . escapeshellarg(log::getPathToLog('ollamaAgent')) . ' 2>&1 &';

        log::add('ollamaAgent', 'debug', '[triggerAsyncRequest] Lancement commande : ' . $cmd);
        $output = [];
        $retVar = 0;
        exec($cmd, $output, $retVar);
        if ($retVar !== 0) {
            log::add('ollamaAgent', 'error', '[triggerAsyncRequest] Code retour exec non nul : ' . $retVar);
        }
    }

    public function processOllamaRequest($prompt, $imagePath = '', $memoryPrompt = null, $context = []) {
        $flag = null;
        if ($this->isPriority()) {
            // posé AVANT d'attendre le verrou : les autres agents s'arrêtent tout de suite
            $flag = self::tmpDir() . '/priority_' . $this->getId() . '_' . getmypid() . '.flag';
            @touch($flag);
        }
        $lock = @fopen($this->lockFile(), 'c');
        if ($lock) {
            flock($lock, LOCK_EX);
        }
        try {
            $this->runOllamaRequest($prompt, $imagePath, $memoryPrompt === null ? $prompt : $memoryPrompt, is_array($context) ? $context : []);
        } finally {
            if ($lock) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
            if ($flag) {
                @unlink($flag);
            }
        }
    }

    private function runOllamaRequest($prompt, $imagePath, $memoryPrompt, $context = []) {
        $tStart = microtime(true);
        $model = $this->getConfiguration('model', 'qwen2.5vl:7b');
        if (trim($model) === '') {
            $model = 'qwen2.5vl:7b';
        }
        $systemPrompt = $this->getConfiguration('system_prompt', '');
        $includeLogs = $this->getConfiguration('include_logs', 0);
        $deviceControl = $this->getConfiguration('device_control', 0);
        $jsonFormat = $this->getConfiguration('json_format', 0);
        $disableThink = $this->getConfiguration('disable_think', 0);
        $numCtx = (int)$this->getConfiguration('num_ctx', 0);
        $timeout = (int)$this->getConfiguration('timeout', 300);
        if ($timeout <= 0) {
            $timeout = 300;
        }

        log::add('ollamaAgent', 'debug', '[processOllamaRequest] Agent=' . $this->getName() . ' | modèle=' . $model . ' | deviceControl=' . $deviceControl);

        $contextParts = [];
        if (!empty($systemPrompt)) {
            $contextParts[] = $systemPrompt;
        }
        $contextParts[] = self::dateContext();
        if (!empty($this->allowedPlugins()) || $this->isFullRead() || !empty($this->exposedInfoIds())) {
            $contextParts[] = 'Outils : pour plusieurs commandes, mets tous les IDs dans un seul appel (ids). « Depuis quand » → duree_etat.' . ($this->hasFeature('history') ? ' Une période (hier, cette semaine, ce mois) → lire_historique avec du/au, et regroupement par jour pour comparer les jours.' : '');
        }
        $outputFields = $this->parseOutputs();
        if (!empty($outputFields)) {
            $contextParts[] = $this->outputsContext($outputFields);
        }
        if ($this->memoryEnabled()) {
            $nc = $this->notesContext();
            if ($nc !== '') {
                $contextParts[] = $nc;
            }
        }

        $selectedInfoIds = $this->exposedInfoIds();
        if (!empty($selectedInfoIds)) {
            $contextParts[] = "\n--- ÉTAT ACTUEL DES ÉQUIPEMENTS JEEDOM ---";
            $seen = [];
            foreach ($selectedInfoIds as $id) {
                $cmd = cmd::byId(trim($id));
                if (is_object($cmd) && $cmd->getType() == 'info') {
                    $why = ollamaAgentData::unusableReason($cmd);
                    $contextParts[] = self::cmdLine($cmd) . ($why !== null ? ' [' . $why . ', valeur peut-être périmée]' : '');
                    $cl = self::eqCommentLine($cmd->getEqLogic(), $seen);
                    if ($cl !== null) {
                        $contextParts[] = $cl;
                    }
                }
            }
        }

        if ($includeLogs == 1) {
            $errors = self::logErrors(24);
            $contextParts[] = "\n--- ERREURS DES LOGS JEEDOM (24 h) ---";
            if (empty($errors)) {
                $contextParts[] = 'Aucune erreur.';
            }
            foreach (array_slice($errors, 0, 10, true) as $log => $e) {
                $contextParts[] = '- ' . $log . ' : ' . $e['count'] . ' erreur(s), dernière : ' . $e['last'];
            }
        }

        $injected = false;
        if ($this->getConfiguration('inject_plugins', 0) == 1) {
            $ctx = $this->injectedContext();
            if ($ctx !== '') {
                $contextParts[] = "\n--- ÉTAT DES PLUGINS ---\n" . $ctx;
            }
            $injected = true;
        }

        $selectedActionIds = $deviceControl == 1 ? $this->exposedActionIds() : [];

        $tools = $this->buildReadTools();
        if ($deviceControl == 1) {
            $tools = array_merge($tools, $this->buildActionTools($selectedActionIds));
        }

        $messages = [['role' => 'system', 'content' => ollamaAgentData::maskSecrets(implode("\n", $contextParts))]];
        if ($this->memoryEnabled()) {
            foreach ($this->getHistory() as $ex) {
                $messages[] = ['role' => 'user', 'content' => (string)$ex['user']];
                $messages[] = ['role' => 'assistant', 'content' => (string)$ex['assistant']];
            }
        }
        $userMessage = ['role' => 'user', 'content' => $prompt];
        $imageFile = '';
        if (trim((string)$imagePath) === '' && $this->agentType() == 'vision') {
            $imagePath = $this->getConfiguration('image_source', '');
        }
        if (trim((string)$imagePath) !== '') {
            $imageData = $this->loadImage($imagePath);
            if ($imageData !== null) {
                $userMessage['images'] = [base64_encode($imageData)];
                $imageFile = self::tmpDir() . '/image_' . $this->getId() . '.jpg';
                @file_put_contents($imageFile, $imageData);
            } elseif ($this->agentType() == 'vision') {
                $this->finishRequest('Erreur : image introuvable ou illisible (' . $imagePath . ')', true, $imageFile, $tStart, $context);
                return;
            }
        }
        $messages[] = $userMessage;

        // Moteur : Claude (cloud) pour le non sensible, Ollama (local) pour les images et le sensible
        $eng = ollamaAgentClaude::engineFor($this, $prompt, isset($userMessage['images']));
        $useClaude = $eng['engine'] === 'claude';
        log::add('ollamaAgent', 'info', '[Agent ' . $this->getName() . '] Moteur : ' . ($useClaude ? 'Claude (' . ollamaAgentClaude::model() . ')' : 'Ollama (' . $model . ')') . ' — ' . $eng['why']);
        $this->checkAndUpdateCmd('moteur', $useClaude ? 'Claude' : 'Ollama');
        $allTools = $tools;
        $usedFallback = false; // secours Ollama : la vision finit, est déchargée, puis rechargée à la fin
        if ($useClaude) {
            // Claude ne lit rien et n'agit sur rien : l'agent lui donne les infos, Claude répond
            $tools = [];
            $dossier = $this->claudeDossier($injected);
            $dossier .= $this->claudeActionsCatalog($selectedActionIds);
            if ($dossier !== '') {
                $messages[0]['content'] .= "\n\n--- DONNÉES FOURNIES PAR JEEDOM (tu n'as pas d'autre accès) ---\n" . ollamaAgentData::maskSecrets($dossier);
            }
            log::add('ollamaAgent', 'debug', '[Agent ' . $this->getName() . '] Dossier pour Claude : ' . round(strlen($dossier) / 1024, 1) . ' Ko');
        }

        // Boucle d'outils
        $maxTurns = (int)$this->getConfiguration('max_turns', 8);
        if ($maxTurns <= 0) {
            $maxTurns = 8;
        }
        $reply = '';
        $isError = false;
        $retriedWithoutTools = false;
        $actions = [];
        $interruptible = $this->interruptible();
        $interruptions = 0;

        for ($turn = 0; $turn < $maxTurns; $turn++) {
            if (!$useClaude && $interruptible && self::priorityActive()) {
                $this->checkAndUpdateCmd('statut', 'En attente (agent prioritaire)');
                self::waitPriority();
                $this->checkAndUpdateCmd('statut', 'Analyse en cours...');
            }
            $payload = ['model' => $model, 'messages' => $messages, 'stream' => false];
            if (!empty($tools)) {
                $payload['tools'] = $tools;
            }
            if ($jsonFormat == 1) {
                $payload['format'] = 'json';
            }
            if ($disableThink == 1) {
                $payload['think'] = false;
            }
            if ($numCtx > 0) {
                $payload['options'] = ['num_ctx' => $numCtx];
            }
            if ($this->getConfiguration('cpu_only', 0) == 1) {
                $payload['options']['num_gpu'] = 0;
            }
            $keepAlive = $this->keepAliveDuring();
            if ($keepAlive !== null) {
                $payload['keep_alive'] = $keepAlive;
            }

            $ctxChars = strlen(json_encode($payload['messages'], JSON_UNESCAPED_UNICODE)) + (isset($payload['tools']) ? strlen(json_encode($payload['tools'], JSON_UNESCAPED_UNICODE)) : 0);
            $ctxTokens = (int)round($ctxChars / 3.2);
            $ctxMax = $numCtx > 0 ? $numCtx : 4096;
            if (!$useClaude && $ctxTokens > $ctxMax * 0.85) {
                log::add('ollamaAgent', 'warning', '[Agent ' . $this->getName() . '] Contexte d\'environ ' . $ctxTokens . ' tokens pour num_ctx=' . ($numCtx > 0 ? $numCtx : 'défaut Ollama (4096)') . ' : le début risque d\'être coupé. Augmente num_ctx ou réduis les plugins/infos exposés.');
            }

            if ($useClaude) {
                $res = ollamaAgentClaude::chat($payload, $timeout);
                if (ollamaAgentClaude::isFallbackError($res) && ollamaAgentClaude::fallbackToOllama()) {
                    log::add('ollamaAgent', 'warning', '[Agent ' . $this->getName() . '] ' . $res['error'] . ' — bascule sur Ollama (' . $model . ')');
                    $useClaude = false;
                    $usedFallback = true;
                    $tools = $allTools;
                    $this->checkAndUpdateCmd('moteur', 'Ollama (secours)');
                    $this->prepareFallback($model);
                    $turn--;
                    continue;
                }
            } else {
                $res = self::chatOllama($payload, $timeout, $interruptible);
            }

            if (!empty($res['interrupted']) && $interruptions < 10) {
                $interruptions++;
                $this->checkAndUpdateCmd('statut', 'En pause (agent prioritaire)');
                self::waitPriority();
                log::add('ollamaAgent', 'info', '[Agent ' . $this->getName() . '] Reprise après l\'agent prioritaire (' . $interruptions . ')');
                $this->checkAndUpdateCmd('statut', 'Analyse en cours...');
                $turn--;
                continue;
            }

            // Modèle sans support des outils (ex. qwen2.5vl) : on relance sans outils, avec l'état des plugins injecté
            if (!$res['ok'] && $res['http'] == 400 && !empty($tools) && !$retriedWithoutTools && stripos($res['raw'], 'support') !== false && stripos($res['raw'], 'tool') !== false) {
                log::add('ollamaAgent', 'warning', '[processOllamaRequest] Le modèle ' . $model . ' ne gère pas les outils : relance sans outils (lecture seule par contexte, pas d\'agenda ni d\'actions).');
                $tools = [];
                $retriedWithoutTools = true;
                if (!$injected) {
                    $ctx = $this->injectedContext();
                    if ($ctx !== '') {
                        $messages[0]['content'] .= "\n\n--- ÉTAT DES PLUGINS ---\n" . $ctx;
                    }
                    $injected = true;
                }
                $turn--;
                continue;
            }
            if (!$res['ok']) {
                $reply = $res['error'];
                $isError = true;
                break;
            }
            $data = $res['data'];
            if (!isset($data['message'])) {
                $reply = "Aucune réponse reçue d'Ollama.";
                $isError = true;
                break;
            }

            $assistantMsg = $data['message'];
            unset($assistantMsg['thinking']);
            $messages[] = $assistantMsg;

            if (!empty($assistantMsg['tool_calls']) && is_array($assistantMsg['tool_calls'])) {
                foreach ($assistantMsg['tool_calls'] as $call) {
                    $fnName = $call['function']['name'] ?? '';
                    $fnArgs = $call['function']['arguments'] ?? [];
                    if (is_string($fnArgs)) {
                        $decodedArgs = json_decode($fnArgs, true);
                        $fnArgs = is_array($decodedArgs) ? $decodedArgs : [];
                    }
                    $toolResult = ollamaAgentData::maskSecrets((string)$this->executeToolCall($fnName, $fnArgs, $selectedActionIds));
                    if (in_array($fnName, ['ajouter_agenda', 'retenir', 'oublier_note'], true) || strpos($fnName, 'exec_cmd_') === 0) {
                        $actions[] = self::shortValue($toolResult, 200);
                    }
                    $toolMsg = ['role' => 'tool', 'tool_name' => $fnName, 'content' => $toolResult];
                    if (!empty($call['id'])) {
                        $toolMsg['tool_call_id'] = (string)$call['id'];
                    }
                    $messages[] = $toolMsg;
                }
                if ($turn == $maxTurns - 1) {
                    $reply = 'Trop d\'appels d\'outils sans réponse finale (limite ' . $maxTurns . ').';
                    $isError = true;
                }
                continue;
            }

            $reply = trim($assistantMsg['content'] ?? '');
            if ($useClaude && $reply !== '') {
                list($reply, $done) = $this->runClaudeActions($reply, $selectedActionIds);
                $actions = array_merge($actions, $done);
                if (!empty($done)) {
                    $reply .= "\n(Fait : " . implode(' ; ', $done) . ')';
                }
            }
            if ($reply === '') {
                $reply = "Aucune réponse reçue d'Ollama.";
                $isError = true;
            }
            break;
        }

        if (!$isError && $this->memoryEnabled()) {
            $this->saveExchange($memoryPrompt, $reply . (empty($actions) || $useClaude ? '' : "\n(Fait : " . implode(' ; ', $actions) . ')'));
        }
        if (!$isError && !empty($outputFields)) {
            $this->checkAndUpdateCmd('statut', 'Lecture des sorties...');
            $data = $this->extractOutputs($outputFields, $prompt, $reply, $model, $timeout, $useClaude, $usedFallback);
            if (is_array($data)) {
                $this->applyOutputs($outputFields, $data);
            }
        }
        $this->finishRequest($reply, $isError, $imageFile, $tStart, $context);
        // « Décharger juste après » : une seule fois, quand toute la demande est finie
        if ($usedFallback || (!$useClaude && $this->keepAlive() === 0)) {
            self::unloadModel($model);
        }
        // cet agent a pu faire sortir un modèle permanent (ex. vision) de la carte graphique : on le recharge
        if ($this->keepAlive() !== -1) {
            self::warmPermanentModels();
        }
        log::add('ollamaAgent', 'info', '[processOllamaRequest] Commandes Réponse & Statut mises à jour (statut=' . ($isError ? 'Erreur' : 'Prêt') . ')');
    }
}

class ollamaAgentCmd extends cmd {
    public function execute($_options = array()) {
        log::add('ollamaAgent', 'debug', '[ollamaAgentCmd::execute] logicalId=' . $this->getLogicalId() . ' | options=' . json_encode($_options));
        $eqLogic = $this->getEqLogic();
        switch ($this->getLogicalId()) {
            case 'demande':
                $prompt = $_options['message'] ?? '';
                // image : option « files » (scénarios, comme pour WhatsApp), sinon le titre s'il ressemble à une image
                $imagePath = '';
                $files = $_options['files'] ?? [];
                if (is_string($files)) {
                    $files = [$files];
                }
                foreach ((array)$files as $f) {
                    if (trim((string)$f) !== '') {
                        $imagePath = trim((string)$f);
                        break;
                    }
                }
                $title = trim((string)($_options['title'] ?? ''));
                if ($imagePath === '' && $title !== '' && preg_match('~^(https?://|/|#.+#$)|\.(jpe?g|png|webp|gif)$~i', $title)) {
                    $imagePath = $title;
                } elseif ($title !== '' && $imagePath === '') {
                    log::add('ollamaAgent', 'debug', '[ollamaAgentCmd::execute] Titre « ' . $title . ' » ignoré (ce n\'est pas une image)');
                }
                if (empty($prompt) && empty($imagePath)) {
                    log::add('ollamaAgent', 'warning', '[ollamaAgentCmd::execute] Demande vide ignorée.');
                    return;
                }
                if (preg_match('#^\s*/(oublie|nouveau|nouvelle|reset)\b#iu', $prompt)) {
                    $eqLogic->clearHistory();
                    $eqLogic->checkAndUpdateCmd('reponse', 'Nouvelle conversation : j\'ai oublié l\'échange en cours (les notes permanentes restent).');
                    $eqLogic->checkAndUpdateCmd('statut', 'Prêt');
                    return;
                }
                $eqLogic->triggerAsyncRequest($prompt, $imagePath);
                break;
            case 'analyser':
                $eqLogic->triggerAsyncRequest('Analyse cette image.', (string)$eqLogic->getConfiguration('image_source', ''));
                break;
            case 'nouvelle_conversation':
                $eqLogic->clearHistory();
                break;
            default:
                if (strpos($this->getLogicalId(), 'preset_') === 0) {
                    $q = $eqLogic->presetQuestion($this->getLogicalId());
                    if ($q !== '') {
                        $eqLogic->triggerAsyncRequest($q);
                    }
                }
                break;
            case 'rafraichir_sante':
                ollamaAgent::refreshHealth();
                break;
            case 'analyser_sante':
                $consigne = trim((string)($_options['message'] ?? ''));
                if ($consigne === '') {
                    $consigne = trim((string)$eqLogic->getConfiguration('health_prompt', ''));
                }
                if ($consigne === '') {
                    $consigne = 'Fais un bilan court de la santé de Jeedom à partir de cet état.';
                }
                $health = ollamaAgent::refreshHealth();
                $eqLogic->triggerAsyncRequest($consigne . "\n\n" . ollamaAgent::healthText($health, true, true), '', 'Bilan santé : ' . $consigne);
                break;
        }
    }
}
