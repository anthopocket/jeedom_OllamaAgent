<?php
/* Intrusion (agent Vision) : quand l'alarme est armée, une détection Frigate (personne, voiture…) est analysée
 * sur l'image encadrée par Frigate. Fausse alerte : journal seulement. Intrusion ou doute : WhatsApp avec la photo.
 * Intrusion : lumières, annonce Alexa, puis suivi jusqu'au désarmement. Jamais d'action sur l'alarme elle-même. */

trait ollamaAgentIntrusion {

    /* ---------- Réglages ---------- */

    public function intrusionEnabled() {
        return $this->agentType() == 'vision' && $this->getConfiguration('intr_enable', 0) == 1;
    }

    /** Liste de commandes saisies « #id# » (une par ligne ou séparées par des virgules) */
    private function cmdList($key) {
        $out = [];
        foreach (preg_split('/[\s,;]+/', (string)$this->getConfiguration($key, '')) as $s) {
            $s = trim($s);
            if ($s === '') {
                continue;
            }
            $c = self::cmdFromConfig($s);
            if (is_object($c)) {
                $out[] = $c;
            }
        }
        return $out;
    }

    /** L'alarme est-elle armée ? (au moins une des commandes choisies vaut 1) */
    public function alarmArmed() {
        foreach ($this->cmdList('intr_armed') as $c) {
            if ((int)$c->execCmd() == 1) {
                return true;
            }
        }
        return false;
    }

    public function intrusionObjects() {
        $o = array_filter(array_map('trim', explode(',', strtolower((string)$this->getConfiguration('intr_objects', 'person,car')))));
        return empty($o) ? ['person', 'car'] : array_values($o);
    }

    /**
     * Caméras Frigate de Jeedom : [eqId => ['eq', 'name' (nom Frigate), 'base' (URL du serveur), 'all', 'person']].
     * Le nom et l'adresse viennent de la commande SNAPSHOT LIVE : une nouvelle caméra apparaît toute seule.
     */
    public static function frigateCameras() {
        $out = [];
        if (!class_exists('eqLogic')) {
            return $out;
        }
        foreach (eqLogic::byType('frigate') as $eq) {
            $all = $eq->getCmd('info', 'info_detect_all');
            $live = $eq->getCmd('info', 'link_snapshot');
            if (!is_object($all) || !is_object($live)) {
                continue;
            }
            $url = (string)$live->execCmd();
            if (preg_match('/[?&]url=([^&]+)/', $url, $m)) {
                $url = urldecode($m[1]);
            }
            if (!preg_match('#^(https?://[^/]+)/api/([^/]+)/latest\.jpg#i', $url, $m)) {
                continue;
            }
            $out[$eq->getId()] = ['eq' => $eq, 'name' => $m[2], 'base' => $m[1], 'all' => $all, 'person' => $eq->getCmd('info', 'info_detect_person')];
        }
        return $out;
    }

    /** Caméras surveillées : toutes, sauf celles décochées (une nouvelle caméra est surveillée d'office) */
    public function intrusionCameras() {
        $off = array_filter(array_map('trim', explode(',', (string)$this->getConfiguration('intr_cams_off', ''))));
        return array_filter(self::frigateCameras(), function ($c) use ($off) {
            return !in_array((string)$c['eq']->getId(), $off, true) && $c['eq']->getIsEnable();
        });
    }

    /* ---------- Écoute des caméras ---------- */

    public function syncIntrusionListener() {
        $listener = listener::byClassAndFunction('ollamaAgent', 'onIntrusion', ['agent' => (int)$this->getId()]);
        $ids = [];
        if ($this->getIsEnable() && $this->intrusionEnabled()) {
            foreach ($this->intrusionCameras() as $c) {
                $ids[] = (string)$c['all']->getId();
            }
        }
        if (empty($ids)) {
            if (is_object($listener)) {
                $listener->remove();
            }
            return;
        }
        $want = array_map(function ($id) {
            return '#' . $id . '#';
        }, $ids);
        sort($want);
        if (is_object($listener)) {
            $have = (array)$listener->getEvent();
            sort($have);
            if ($have == $want) {
                return;
            }
        } else {
            $listener = new listener();
            $listener->setClass('ollamaAgent');
            $listener->setFunction('onIntrusion');
            $listener->setOption(['agent' => (int)$this->getId()]);
        }
        $listener->emptyEvent();
        foreach ($ids as $id) {
            $listener->addEvent($id);
        }
        $listener->save();
        log::add('ollamaAgent', 'info', '[Intrusion] ' . $this->getName() . ' surveille ' . count($ids) . ' caméra(s)');
    }

    private function followLockFile() {
        return self::tmpDir() . '/intrusion_follow_' . $this->getId() . '.lock';
    }

    /** Un suivi est-il en cours ? (fichier rafraîchi à chaque tour) */
    public function followActive() {
        $f = $this->followLockFile();
        return is_file($f) && time() - (int)@filemtime($f) < 120;
    }

    /** Appelée par Jeedom quand « Détection tout » d'une caméra change */
    public static function onIntrusion($_option) {
        $eq = self::byId((int)($_option['agent'] ?? 0));
        if (!is_object($eq) || !$eq->getIsEnable() || !$eq->intrusionEnabled()) {
            return;
        }
        if ((int)($_option['value'] ?? 0) != 1) {
            return;
        }
        $cam = null;
        foreach ($eq->intrusionCameras() as $c) {
            if ((string)$c['all']->getId() === (string)($_option['event_id'] ?? '')) {
                $cam = $c;
            }
        }
        if ($cam === null) {
            return;
        }
        if (!$eq->alarmArmed()) {
            log::add('ollamaAgent', 'debug', '[Intrusion] Détection ' . $cam['name'] . ' ignorée : alarme désarmée');
            return;
        }
        if ($eq->followActive()) {
            return; // le suivi en cours regarde déjà toutes les caméras
        }
        $key = 'intr_last_' . $eq->getId() . '_' . $cam['eq']->getId();
        if (time() - (int)config::byKey($key, 'ollamaAgent', 0) < 60) {
            return;
        }
        config::save($key, time(), 'ollamaAgent');
        $worker = dirname(__FILE__) . '/../../php/worker.php';
        $phpBin = defined('PHP_BINARY') && !empty(PHP_BINARY) ? PHP_BINARY : 'php';
        exec(escapeshellcmd($phpBin) . ' ' . escapeshellarg($worker) . ' intrusion ' . escapeshellarg(base64_encode('')) . ' ' . escapeshellarg(base64_encode(''))
            . ' ' . escapeshellarg(base64_encode('')) . ' ' . escapeshellarg(base64_encode(json_encode(['agent' => $eq->getId(), 'cam' => $cam['eq']->getId()])))
            . ' >> ' . escapeshellarg(log::getPathToLog('ollamaAgent')) . ' 2>&1 &');
    }

    /* ---------- Analyse ---------- */

    private static function frigateGet($url, $timeout = 5) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        $data = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($data !== false && $code >= 200 && $code < 300) ? $data : null;
    }

    /** Image encadrée : celle de l'évènement Frigate, sinon l'image en direct (avec cadre) */
    private function frigateImage($cam, $eventId = '') {
        $img = null;
        if ($eventId !== '') {
            $img = self::frigateGet($cam['base'] . '/api/events/' . rawurlencode($eventId) . '/snapshot.jpg?bbox=1&h=720');
        }
        if ($img === null || strlen($img) < 1000) {
            $img = self::frigateGet($cam['base'] . '/api/' . rawurlencode($cam['name']) . '/latest.jpg?bbox=1&h=720');
        }
        if ($img === null || strlen($img) < 1000) {
            return '';
        }
        $dir = realpath(dirname(__FILE__) . '/../../..') . '/data/intrusion';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = $dir . '/' . $cam['name'] . '_' . date('Ymd_His') . '_' . substr(md5(microtime()), 0, 4) . '.jpg';
        file_put_contents($file, $img);
        @chmod($file, 0666);
        $files = glob($dir . '/*.jpg') ?: [];
        sort($files);
        while (count($files) > 100) {
            @unlink(array_shift($files));
        }
        return $file;
    }

    /** Analyse par l'agent Vision lui-même (sans envoi automatique) ; renvoie [verdict, description] */
    private function analyzeImage($file, $question) {
        $this->processOllamaRequest($question, $file, $question, ['no_notify' => 1, 'source' => 'intrusion']);
        $v = $this->getCmd(null, 'verdict');
        $d = $this->getCmd(null, 'description');
        return [is_object($v) ? (string)$v->execCmd() : 'ERREUR', is_object($d) ? (string)$d->execCmd() : ''];
    }

    private function sendPhoto($text, $file) {
        $cmd = self::cmdFromConfig($this->getConfiguration('notify_cmd', ''));
        if (!is_object($cmd) || $cmd->getType() != 'action') {
            log::add('ollamaAgent', 'warning', '[Intrusion] Pas de commande d\'envoi réglée sur l\'agent ' . $this->getName());
            return;
        }
        $o = ['message' => $text];
        if ($file !== '' && is_file($file)) {
            $o['files'] = [$file];
        }
        try {
            $cmd->execCmd($o);
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'warning', '[Intrusion] Envoi : ' . $e->getMessage());
        }
    }

    private function sendText($text) {
        $cmd = self::cmdFromConfig($this->getConfiguration('intr_text_cmd', ''));
        if (!is_object($cmd)) {
            $cmd = self::cmdFromConfig($this->getConfiguration('notify_cmd', ''));
        }
        if (is_object($cmd) && $cmd->getType() == 'action') {
            try {
                $cmd->execCmd(['message' => $text]);
            } catch (Throwable $e) {
                log::add('ollamaAgent', 'warning', '[Intrusion] Envoi : ' . $e->getMessage());
            }
        }
    }

    /** Dissuasion : lumières et annonce (jamais la sûreté : chaque commande passe le verrou) */
    private function deter($camLabel) {
        foreach ($this->cmdList('intr_lights') as $c) {
            if ($c->getType() != 'action' || ollamaAgentData::safetyReason($c) !== null) {
                continue;
            }
            try {
                $c->execCmd();
                $this->journal('Intrusion : allumé ' . $c->getHumanName());
            } catch (Throwable $e) {
                log::add('ollamaAgent', 'warning', '[Intrusion] ' . $c->getHumanName() . ' : ' . $e->getMessage());
            }
        }
        $alexa = self::cmdFromConfig($this->getConfiguration('intr_alexa_cmd', ''));
        if (is_object($alexa) && $alexa->getType() == 'action') {
            $txt = trim((string)$this->getConfiguration('intr_alexa_text', '')) ?: 'Attention, vous êtes filmé. Le propriétaire est prévenu.';
            try {
                $alexa->execCmd(['message' => $txt]);
                $this->journal('Intrusion : annonce Alexa');
            } catch (Throwable $e) {
                log::add('ollamaAgent', 'warning', '[Intrusion] Alexa : ' . $e->getMessage());
            }
        }
    }

    /* ---------- Déroulement (worker en arrière-plan) ---------- */

    public static function runIntrusion($agentId, $camEqId) {
        $eq = self::byId((int)$agentId);
        if (!is_object($eq)) {
            return;
        }
        $cams = $eq->intrusionCameras();
        if (!isset($cams[$camEqId])) {
            return;
        }
        $eq->handleDetection($cams[$camEqId]);
    }

    public function handleDetection($cam) {
        $camLabel = $cam['eq']->getName();
        sleep((int)$this->getConfiguration('intr_wait', 2)); // laisse Frigate produire l'image de l'évènement
        $ev = json_decode((string)self::frigateGet($cam['base'] . '/api/events?cameras=' . rawurlencode($cam['name']) . '&limit=1'), true);
        $ev = is_array($ev) && isset($ev[0]) ? $ev[0] : [];
        $label = strtolower((string)($ev['label'] ?? ''));
        $score = $ev['data']['top_score'] ?? ($ev['top_score'] ?? null);
        if ($label !== '' && !in_array($label, $this->intrusionObjects(), true)) {
            $this->journal('Intrusion : ' . $camLabel . ' a vu « ' . $label . ' », ignoré');
            return;
        }
        $file = $this->frigateImage($cam, (string)($ev['id'] ?? ''));
        if ($file === '') {
            $this->journal('Intrusion : ' . $camLabel . ', image Frigate indisponible');
            $this->sendText('⚠️ Alarme armée : détection ' . ($label ?: 'inconnue') . ' sur ' . $camLabel . ' à ' . date('H:i') . ', mais image indisponible.');
            return;
        }
        $fr = ['person' => 'une personne', 'car' => 'une voiture', 'bicycle' => 'un vélo', 'motorcycle' => 'une moto', 'dog' => 'un chien', 'cat' => 'un chat'];
        $question = 'Alarme armée, maison vide. Caméra ' . $camLabel . ' : Frigate a détecté ' . ($fr[$label] ?? ($label ?: 'quelque chose'))
            . ($score !== null ? ' (' . round($score * 100) . ' %)' : '') . ', encadré sur l\'image. Est-ce une vraie intrusion ?';
        list($verdict, $desc) = $this->analyzeImage($file, $question);
        $this->journal('Intrusion : ' . $camLabel . ' → ' . $verdict . ' : ' . $desc);
        if ($verdict == 'RAS') {
            return; // fausse alerte : journal seulement
        }
        $head = $verdict == 'INTRUSION' ? '🚨 INTRUSION' : ($verdict == 'DOUTE' ? '⚠️ Doute' : '⚠️ Analyse impossible');
        $this->sendPhoto($head . ' — ' . $camLabel . ' à ' . date('H:i') . ($desc !== '' ? ' : ' . $desc : ''), $file);
        if ($verdict == 'INTRUSION') {
            $this->deter($camLabel);
            if ($this->getConfiguration('intr_follow', 1) == 1) {
                $this->follow();
            }
        }
    }

    /** Suivi : toutes les 15 s, tant que l'alarme est armée (10 min au plus), sur les caméras qui voient quelqu'un */
    public function follow() {
        $lock = $this->followLockFile();
        @touch($lock);
        $every = max(5, (int)$this->getConfiguration('intr_follow_every', 15));
        $max = max(60, (int)$this->getConfiguration('intr_follow_max', 600));
        $t0 = time();
        $lastSeen = time();
        $saidGone = false;
        $end = 'fin du suivi (' . round($max / 60) . ' min)';
        $this->journal('Intrusion : début du suivi');
        try {
            while (time() - $t0 < $max) {
                sleep($every);
                @touch($lock);
                if (!$this->alarmArmed()) {
                    $end = 'alarme désarmée, fin du suivi';
                    break;
                }
                $seen = false;
                foreach ($this->intrusionCameras() as $cam) {
                    $p = is_object($cam['person']) ? $cam['person'] : $cam['all'];
                    if ((int)$p->execCmd() != 1) {
                        continue;
                    }
                    $seen = true;
                    $file = $this->frigateImage($cam);
                    if ($file === '') {
                        continue;
                    }
                    list($verdict, $desc) = $this->analyzeImage($file, 'Suivi d\'une intrusion, caméra ' . $cam['eq']->getName() . ' : décris en une phrase où est la personne et ce qu\'elle fait.');
                    if ($verdict != 'RAS') {
                        $this->sendPhoto('👁 Suivi — ' . $cam['eq']->getName() . ' à ' . date('H:i:s') . ($desc !== '' ? ' : ' . $desc : ''), $file);
                    }
                }
                if ($seen) {
                    $lastSeen = time();
                    $saidGone = false;
                } elseif (!$saidGone && time() - $lastSeen >= 60) {
                    $this->sendText('Plus personne de visible sur les caméras depuis 1 min (alarme toujours armée).');
                    $saidGone = true;
                }
            }
        } finally {
            @unlink($lock);
        }
        $this->journal('Intrusion : ' . $end);
        $this->sendText('Intrusion : ' . $end . '.');
    }
}
