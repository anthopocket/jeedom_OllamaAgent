<?php
/* Intrusion (agent Vision) : quand l'alarme est armée, une détection Frigate (personne, voiture…) est analysée
 * sur l'image encadrée par Frigate. Un détecteur associé à des caméras (ex. zone Risco) fait aussi prendre
 * 3 photos à 1 s d'écart sur ces caméras, analysées ensemble. Fausse alerte : journal seulement. Intrusion ou doute : WhatsApp avec la photo.
 * Intrusion : lumières, annonce Alexa, puis suivi jusqu'au désarmement. Jamais d'action sur l'alarme elle-même. */

trait ollamaAgentIntrusion {

    private $_lastVerdict = null;

    /* ---------- Réglages ---------- */

    public function intrusionEnabled() {
        return $this->agentType() == 'vision' && $this->getConfiguration('intr_enable', 0) == 1;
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
        $o = array_filter(array_map('trim', explode(',', strtolower((string)$this->getConfiguration('intr_objects', 'person')))));
        return empty($o) ? ['person'] : array_values($o);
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
            if (!is_object($all) && !is_object($live)) {
                continue;
            }
            $url = is_object($live) ? (string)$live->execCmd() : '';
            if (preg_match('/[?&]url=([^&]+)/', $url, $m)) {
                $url = urldecode($m[1]);
            }
            if (preg_match('#^(https?://[^/]+)/api/([^/]+)/latest\.jpg#i', $url, $m)) {
                $name = $m[2];
                $base = $m[1];
            } elseif (trim((string)$eq->getLogicalId()) !== '') {
                $name = trim((string)$eq->getLogicalId()); // nom de la caméra dans Frigate
                $base = '';
            } else {
                continue;
            }
            $out[$eq->getId()] = ['eq' => $eq, 'name' => $name, 'base' => $base, 'all' => $all, 'person' => $eq->getCmd('info', 'info_detect_person')];
        }
        return $out;
    }

    /** Serveur Frigate où prendre les images : celui réglé dans l'agent (ex. http://192.168.1.20:5000), sinon celui lu dans la caméra */
    public function frigateBase($camBase) {
        $u = rtrim(trim((string)$this->getConfiguration('intr_frigate_url', '')), '/');
        if ($u !== '' && !preg_match('#^https?://#i', $u)) {
            $u = 'http://' . $u;
        }
        return $u !== '' ? $u : $camBase;
    }

    /** Identifiants d'équipements Frigate d'une liste saisie avec le bouton : [{id, n}] ou ["id"] */
    public static function camIds($list) {
        $out = [];
        foreach ((array)$list as $c) {
            $id = is_array($c) ? ($c['id'] ?? '') : $c;
            if (preg_match('/(\d+)/', (string)$id, $m)) {
                $out[] = $m[1];
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * Caméras dont les détections Frigate sont analysées : celles ajoutées avec le bouton (intr_cams_sel).
     * Agents d'avant ce réglage : toutes, sauf celles décochées.
     */
    public function intrusionCameras() {
        // « Contre-vérifier les détections Frigate » : les caméras choisies avec le bouton (personne vue → analyse Vision)
        if ($this->getConfiguration('intr_frigate', 0) != 1) {
            return [];
        }
        $sel = $this->getConfiguration('intr_cams_sel', '');
        $ids = self::camIds(is_array($sel) ? $sel : json_decode((string)$sel, true));
        $out = [];
        foreach (self::frigateCameras() as $id => $c) {
            if ($c['eq']->getIsEnable() && is_object($c['all']) && in_array((string)$id, $ids, true)) {
                $c['base'] = $this->frigateBase($c['base']);
                $out[$id] = $c;
            }
        }
        return $out;
    }

    /**
     * Détecteurs associés à des caméras : [cmdId => ['cmd' => commande info, 'cams' => [eqId caméra, …]]]
     * Réglage intr_detectors (JSON) : [{"cmd": "#123#", "cams": ["1493", "1507"]}]
     */
    public function intrusionDetectors($raw = null) {
        if ($raw === null) {
            $raw = json_decode((string)$this->getConfiguration('intr_detectors', '[]'), true);
        }
        $cams = self::frigateCameras();
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $d) {
            $c = self::cmdFromConfig((string)($d['cmd'] ?? ''));
            $ids = array_values(array_filter(self::camIds($d['cams'] ?? []), function ($id) use ($cams) {
                return isset($cams[$id]);
            }));
            $caps = array_values(array_filter(array_map('trim', preg_split('/[\r\n;,]+/', (string)($d['caps'] ?? '')))));
            if (is_object($c) && $c->getType() == 'info' && (!empty($ids) || !empty($caps))) {
                $out[(int)$c->getId()] = ['cmd' => $c, 'cams' => $ids, 'caps' => $caps];
            }
        }
        return $out;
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

    /** Écoute des détecteurs associés aux caméras */
    /** Sonnettes : même forme que les détecteurs, réglage intr_bells */
    public function bellRows() {
        return $this->intrusionDetectors(json_decode((string)$this->getConfiguration('intr_bells', '[]'), true) ?: []);
    }

    public function syncDetectorListener() {
        $this->syncBellListener();
        $listener = listener::byClassAndFunction('ollamaAgent', 'onDetector', ['agent' => (int)$this->getId()]);
        $ids = ($this->getIsEnable() && $this->intrusionEnabled()) ? array_map('strval', array_keys($this->intrusionDetectors())) : [];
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
            $listener->setFunction('onDetector');
            $listener->setOption(['agent' => (int)$this->getId()]);
        }
        $listener->emptyEvent();
        foreach ($ids as $id) {
            $listener->addEvent($id);
        }
        $listener->save();
        log::add('ollamaAgent', 'info', '[Intrusion] ' . $this->getName() . ' écoute ' . count($ids) . ' détecteur(s)');
    }

    /** Appelée par Jeedom quand un détecteur associé change : photos des caméras si l'alarme est armée */
    public static function onDetector($_option) {
        $eq = self::byId((int)($_option['agent'] ?? 0));
        if (!is_object($eq) || !$eq->getIsEnable() || !$eq->intrusionEnabled()) {
            return;
        }
        $val = $_option['value'] ?? 0;
        if ($val === '' || $val === null || (is_numeric($val) && (float)$val == 0)) {
            return; // retour au repos
        }
        $id = (int)($_option['event_id'] ?? 0);
        $dets = $eq->intrusionDetectors();
        if (!isset($dets[$id])) {
            return;
        }
        if (!$eq->alarmArmed()) {
            log::add('ollamaAgent', 'debug', '[Intrusion] Détecteur ' . $dets[$id]['cmd']->getHumanName() . ' ignoré : alarme désarmée');
            return;
        }
        if ($eq->followActive()) {
            return; // le suivi en cours regarde déjà toutes les caméras
        }
        $key = 'intr_det_' . $eq->getId() . '_' . $id;
        if (time() - (int)config::byKey($key, 'ollamaAgent', 0) < 60) {
            return;
        }
        config::save($key, time(), 'ollamaAgent');
        $worker = dirname(__FILE__) . '/../../php/worker.php';
        $phpBin = defined('PHP_BINARY') && !empty(PHP_BINARY) ? PHP_BINARY : 'php';
        exec(escapeshellcmd($phpBin) . ' ' . escapeshellarg($worker) . ' detector ' . escapeshellarg(base64_encode('')) . ' ' . escapeshellarg(base64_encode(''))
            . ' ' . escapeshellarg(base64_encode('')) . ' ' . escapeshellarg(base64_encode(json_encode(['agent' => $eq->getId(), 'det' => $id])))
            . ' >> ' . escapeshellarg(log::getPathToLog('ollamaAgent')) . ' 2>&1 &');
    }

    /** Écoute des sonnettes (agent actif, alarme armée ou non) */
    public function syncBellListener() {
        $listener = listener::byClassAndFunction('ollamaAgent', 'onBell', ['agent' => (int)$this->getId()]);
        $ids = $this->getIsEnable() ? array_map('strval', array_keys($this->bellRows())) : [];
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
            $listener->setFunction('onBell');
            $listener->setOption(['agent' => (int)$this->getId()]);
        }
        $listener->emptyEvent();
        foreach ($ids as $id) {
            $listener->addEvent($id);
        }
        $listener->save();
    }

    /** Appelée par Jeedom quand une sonnette change : photos et « qui c'est » */
    public static function onBell($_option) {
        $eq = self::byId((int)($_option['agent'] ?? 0));
        if (!is_object($eq) || !$eq->getIsEnable()) {
            return;
        }
        $val = $_option['value'] ?? 0;
        if ($val === '' || $val === null || (is_numeric($val) && (float)$val == 0)) {
            return;
        }
        $id = (int)($_option['event_id'] ?? 0);
        $rows = $eq->bellRows();
        if (!isset($rows[$id])) {
            return;
        }
        $key = 'intr_bell_' . $eq->getId() . '_' . $id;
        if (time() - (int)config::byKey($key, 'ollamaAgent', 0) < 30) {
            return;
        }
        config::save($key, time(), 'ollamaAgent');
        $worker = dirname(__FILE__) . '/../../php/worker.php';
        $phpBin = defined('PHP_BINARY') && !empty(PHP_BINARY) ? PHP_BINARY : 'php';
        exec(escapeshellcmd($phpBin) . ' ' . escapeshellarg($worker) . ' detector ' . escapeshellarg(base64_encode('')) . ' ' . escapeshellarg(base64_encode(''))
            . ' ' . escapeshellarg(base64_encode('')) . ' ' . escapeshellarg(base64_encode(json_encode(['agent' => $eq->getId(), 'det' => $id, 'kind' => 'bell'])))
            . ' >> ' . escapeshellarg(log::getPathToLog('ollamaAgent')) . ' 2>&1 &');
    }

    /**
     * Vidéo de l'intrusion : demande en arrière-plan l'extrait des enregistrements Frigate autour du déclenchement
     * (N s avant, N s après). Il faut que Frigate enregistre cette caméra (record activé).
     */
    public function requestClip($cam, $label, $ts, $test = false) {
        if ($this->getConfiguration('intr_clip', 1) != 1 || !is_array($cam) || ($cam['base'] ?? '') === '') {
            return;
        }
        $worker = dirname(__FILE__) . '/../../php/worker.php';
        $phpBin = defined('PHP_BINARY') && !empty(PHP_BINARY) ? PHP_BINARY : 'php';
        $ctx = ['agent' => $this->getId(), 'base' => $cam['base'], 'name' => $cam['name'], 'label' => $label, 'ts' => (int)$ts, 'test' => $test ? 1 : 0];
        exec(escapeshellcmd($phpBin) . ' ' . escapeshellarg($worker) . ' clip ' . escapeshellarg(base64_encode('')) . ' ' . escapeshellarg(base64_encode(''))
            . ' ' . escapeshellarg(base64_encode('')) . ' ' . escapeshellarg(base64_encode(json_encode($ctx)))
            . ' >> ' . escapeshellarg(log::getPathToLog('ollamaAgent')) . ' 2>&1 &');
    }

    /** Travail en arrière-plan : attend la fin de l'extrait, le récupère dans Frigate et l'envoie */
    public static function runClip($ctx, $wait = true) {
        $eq = self::byId((int)($ctx['agent'] ?? 0));
        if (!is_object($eq)) {
            return;
        }
        log::add('ollamaAgent', 'info', '[Vidéo] Extrait demandé pour ' . ($ctx['label'] ?? $ctx['name'] ?? '?') . ' (' . date('H:i:s', (int)($ctx['ts'] ?? time())) . ')');
        $before = max(5, min(120, (int)$eq->getConfiguration('intr_clip_before', 30)));
        $after = max(5, min(120, (int)$eq->getConfiguration('intr_clip_after', 30)));
        $ts = (int)($ctx['ts'] ?? time());
        if ($wait) {
            // Frigate écrit ses enregistrements par morceaux de 10 s : on laisse finir l'« après »
            $left = $ts + $after + 15 - time();
            if ($left > 0) {
                sleep($left);
            }
        }
        $url = rtrim((string)$ctx['base'], '/') . '/api/' . rawurlencode((string)$ctx['name']) . '/start/' . ($ts - $before) . '/end/' . ($ts + $after) . '/clip.mp4';
        $data = self::frigateGet($url, 120);
        log::add('ollamaAgent', 'info', '[Vidéo] ' . $url . ' → ' . ($data === null ? 'aucune réponse' : round(strlen($data) / 1048576, 1) . ' Mo'));
        $label = (string)($ctx['label'] ?? $ctx['name']);
        $pre = !empty($ctx['test']) ? '🧪 ' : '';
        if ($data === null || strlen($data) < 10000) {
            $eq->journal('Intrusion : vidéo de ' . $label . ' indisponible (Frigate enregistre-t-il cette caméra ?)');
            $eq->sendText($pre . '🎥 Vidéo de ' . $label . ' indisponible : vérifie que Frigate enregistre cette caméra (record).');
            return;
        }
        $dir = realpath(dirname(__FILE__) . '/../../..') . '/data/intrusion';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = $dir . '/' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string)$ctx['name']) . '_clip_' . date('Ymd_His', $ts) . '.mp4';
        file_put_contents($file, $data);
        @chmod($file, 0666);
        // trop lourde pour WhatsApp (16 Mo) : réduite à 720p si ffmpeg est là
        if (strlen($data) > 15 * 1024 * 1024 && trim((string)@shell_exec('command -v ffmpeg 2>/dev/null')) !== '') {
            $small = substr($file, 0, -4) . '_720.mp4';
            @exec('ffmpeg -y -loglevel error -i ' . escapeshellarg($file) . ' -vf "scale=-2:720" -c:v libx264 -preset veryfast -crf 30 -an ' . escapeshellarg($small) . ' 2>&1');
            if (is_file($small) && filesize($small) > 10000) {
                @unlink($file);
                $file = $small;
            }
        }
        $clips = glob($dir . '/*.mp4') ?: [];
        usort($clips, function ($x, $y) {
            return (int)@filemtime($x) <=> (int)@filemtime($y); // les plus anciennes d'abord (pas par nom)
        });
        while (count($clips) > 20) {
            @unlink(array_shift($clips));
        }
        $eq->journal('Intrusion : vidéo de ' . $label . ' envoyée (' . round(filesize($file) / 1048576, 1) . ' Mo)');
        $eq->sendPhoto($pre . '🎥 ' . $label . ' : ' . $before . ' s avant → ' . $after . ' s après le déclenchement (' . date('H:i:s', $ts) . ')', $file);
    }

    /** Fait parler une enceinte, au volume voulu (Alexa : le volume passe dans le titre de « Faire parler Alexa ») */
    public static function speak($cmd, $text, $volume = '') {
        $o = ['message' => $text];
        $v = trim((string)$volume);
        if ($v !== '' && is_numeric($v)) {
            $o['title'] = (string)max(0, min(100, (int)$v));
        }
        $cmd->execCmd($o);
    }

    /** Toutes les caméras de l'agent Vision (radars et sonnettes), sans doublon, en ligne de détecteur */
    public function allCamerasRow() {
        $cams = [];
        $caps = [];
        foreach (['intr_detectors', 'intr_bells'] as $key) {
            foreach (json_decode((string)$this->getConfiguration($key, '[]'), true) ?: [] as $d) {
                foreach (self::camIds($d['cams'] ?? []) as $id) {
                    $cams[$id] = ['id' => $id];
                }
                foreach (array_filter(array_map('trim', preg_split('/[\r\n;,]+/', (string)($d['caps'] ?? '')))) as $c) {
                    $caps[$c] = $c;
                }
            }
        }
        return ['cams' => array_values($cams), 'caps' => implode(' ; ', $caps)];
    }

    /** Demande par la messagerie : une photo de chaque caméra maintenant, analysée selon la demande, envoyée avec sa description */
    public function photosNow($request) {
        list($sources, $shots) = $this->cameraShots();
        if (empty($sources)) {
            $this->sendText('📷 Aucune caméra réglée dans l\'agent ' . $this->getName() . ' (ajoute-les dans Radars ou Sonnette).');
            return;
        }
        $this->journal('Photos à la demande : ' . $request);
        if (!self::isPhotoRequest($request)) {
            // une vraie question (« où est le chien ? », « le portail est ouvert ? ») : une seule réponse
            $this->askCameras($request, $sources, $shots);
            return;
        }
        foreach ($sources as $k => $one) {
            if (empty($shots[$k])) {
                $this->sendText('📷 ' . $one[0] . ' : image indisponible.');
                continue;
            }
            $file = self::saveImage($one[1] . '_demande', $shots[$k][0]);
            $q = 'Demande de l\'utilisateur : « ' . $request . ' ». Voici la photo actuelle de la caméra ' . $one[0] . '. ' . $this->camContextText($one[0]) . 'Commence par RAS, puis réponds à la demande en 25 mots au plus, en texte simple : ce que tu vois (personnes, véhicules, animaux, ce qu\'ils font). '
                . 'Chaque caméra est regardée à part, c\'est normal : ne parle pas des autres caméras ni de ce à quoi tu as accès.';
            list($verdict, $desc) = $this->analyzeImage($file, $q, true);
            $desc = self::cleanCamText($desc, $one[0]);
            $this->sendPhoto('📷 ' . $one[0] . ' à ' . date('H:i') . ($desc !== '' ? ' : ' . $desc : ''), $file);
        }
    }

    /** « où est le chien ? », « cherche le chat », « vois-tu Armand ? » : une recherche sur toutes les caméras */
    public static function isSearch($request) {
        $t = mb_strtolower(trim((string)$request));
        return (bool)preg_match('/^\W*(o[uù]\s+(est|sont|se trouve)|cherche|trouve|vois[- ]tu|tu vois|est-ce qu.{0,3}on voit)/u', $t);
    }

    /**
     * Deuxième regard sur un DOUTE : le zoom de la zone suspecte (pleine résolution) avec une question fermée.
     * NON → RAS (doute levé), OUI → INTRUSION, sinon reste DOUTE. Retourne [verdict, description].
     */
    public function secondLook($zoom, $label, $desc, $test = false) {
        $q = 'Agrandissement de la zone qui a semblé suspecte sur la caméra ' . $label . '. ' . $this->camContextText($label)
            . 'Est-ce une personne, ou une partie d\'une personne (tête, visage, bras, jambes) ? Commence par OUI ou NON, puis dis en 10 mots au plus ce que c\'est.';
        list(, , $raw) = $this->analyzeImage($zoom, $q, true);
        $raw = trim(preg_replace('/\s+/', ' ', (string)$raw));
        $note = trim(preg_replace('/^\W*(?:RAS|INTRUSION|DOUTE)?\W*(OUI|NON)\b\W*/iu', '', $raw), " \t—-–.:");
        if (preg_match('/^\W*(?:RAS|INTRUSION|DOUTE)?\W*NON\b/iu', $raw)) {
            $verdict = 'RAS';
            $desc = 'doute levé au zoom' . ($note !== '' ? ' : ' . $note : '') . ' (avant : ' . $desc . ')';
        } elseif (preg_match('/^\W*(?:RAS|INTRUSION|DOUTE)?\W*OUI\b/iu', $raw)) {
            $verdict = 'INTRUSION';
            $desc = $desc . ' — confirmé au zoom' . ($note !== '' ? ' : ' . $note : '');
        } else {
            return ['DOUTE', $desc]; // réponse illisible : on garde le doute
        }
        if (!$test) {
            // commandes de l'agent alignées sur le verdict final
            $this->checkAndUpdateCmd('intrusion', $verdict == 'INTRUSION' ? 1 : 0);
            $this->checkAndUpdateCmd('fausse_alarme', $verdict == 'RAS' ? 1 : 0);
            $this->checkAndUpdateCmd('verdict', $verdict);
            $this->checkAndUpdateCmd('description', $desc);
        }
        $this->journal('Deuxième regard (zoom ' . $label . ') : ' . ($verdict == 'RAS' ? 'doute levé' : 'intrusion confirmée') . ($note !== '' ? ' — ' . $note : ''));
        return [$verdict, $desc];
    }

    /**
     * Contexte des caméras, écrit par l'utilisateur dans l'agent (une ligne par caméra : « Nom : ce qu'on y voit, ce qui est normal »).
     * Retourne [nom normalisé => texte].
     */
    public function camContexts() {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', (string)$this->getConfiguration('cam_context', '')) as $line) {
            if (preg_match('/^\s*([^:]+?)\s*:\s*(.+?)\s*$/u', $line, $m)) {
                $out[self::camNorm($m[1])] = $m[2];
            }
        }
        return $out;
    }

    private static function camNorm($s) {
        $s = mb_strtolower(trim((string)$s));
        $s = strtr($s, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'à' => 'a', 'â' => 'a', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ù' => 'u', 'û' => 'u', 'ç' => 'c']);
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
    }

    /** Contexte d'une caméra (nom exact, sinon un nom qui contient l'autre) ; '' si aucun */
    public function camContext($label) {
        $all = $this->camContexts();
        $n = self::camNorm($label);
        if ($n === '' || empty($all)) {
            return '';
        }
        if (isset($all[$n])) {
            return $all[$n];
        }
        foreach ($all as $k => $v) {
            if ($k !== '' && (strpos($n, $k) !== false || strpos($k, $n) !== false)) {
                return $v;
            }
        }
        return '';
    }

    /** Phrase à ajouter à la consigne d'analyse d'une photo */
    public function camContextText($label) {
        $c = $this->camContext($label);
        return $c === '' ? '' : 'Ce que tu dois savoir sur cette caméra (écrit par l\'utilisateur) : ' . $c . ' ';
    }

    /** Contexte des caméras regardées, pour rédiger la réponse */
    private function camContextList($labels) {
        $lines = [];
        foreach ((array)$labels as $l) {
            $c = $this->camContext($l);
            if ($c !== '') {
                $lines[] = $l . ' : ' . $c;
            }
        }
        return empty($lines) ? '' : "\nOù sont les caméras et ce qui y est normal :\n" . implode("\n", $lines);
    }

    /**
     * Texte d'une caméra propre : sans ponctuation orpheline au début (« . Un homme… »), sans répéter le nom de la caméra,
     * sans les phrases où l'IA parle de ce à quoi elle a accès (« Seule cette caméra m'est accessible »).
     */
    public static function cleanCamText($desc, $label = '') {
        $d = trim((string)$desc);
        if ($label !== '') {
            $d = preg_replace('/^\W*' . preg_quote($label, '/') . '\s*:\s*/iu', '', $d);
        }
        $d = preg_replace('/[^.!?]*\b(?:seule? cette caméra|qu\'?à cette caméra|n\'ai accès|m\'est accessible|autres caméras)\b[^.!?]*[.!?]?/iu', '', $d);
        $d = preg_replace('/^[\s.,;:—–-]+/u', '', $d);
        return trim(preg_replace('/\s{2,}/u', ' ', $d));
    }

    /** « envoie une photo », « montre-moi les caméras » : photos commentées, une par caméra (sinon : question) */
    public static function isPhotoRequest($request) {
        $t = mb_strtolower(trim((string)$request));
        if (self::isSearch($t)) {
            return false; // « où est le chien sur les caméras » reste une question : une seule réponse
        }
        return $t === '' || (bool)preg_match('/\b(photos?|images?|montre|envoie|capture|snapshot|cam[ée]ras?)\b/u', $t) && !preg_match('/\?\s*$/u', $t);
    }

    /** Photos de toutes les caméras de l'agent, toutes en même temps : [sources, photos] */
    public function cameraShots() {
        $row = $this->allCamerasRow();
        if (empty($row['cams']) && $row['caps'] === '') {
            return [[], []];
        }
        $det = ['cmd' => null, 'cams' => array_values(array_filter(self::camIds($row['cams']), function ($id) {
            return isset(self::frigateCameras()[$id]);
        })), 'caps' => array_values(array_filter(array_map('trim', explode(';', $row['caps']))))];
        list($sources, $shots) = $this->captureSet($det, 1);
        return [$sources, $shots];
    }

    /**
     * Répond à une question avec les caméras : chaque photo est regardée avec la question (utile ou non, et ce qu'on y voit),
     * puis une seule réponse est rédigée à partir de ces constats.
     * ['answer' => texte, 'hits' => [[caméra, constat, fichier]], 'looked' => [caméras], 'notes' => texte des constats]
     */
    public function cameraAnswer($question, $sources = null, $shots = null) {
        if ($sources === null) {
            list($sources, $shots) = $this->cameraShots();
        }
        $hits = [];
        $looked = [];
        $notes = [];
        foreach ($sources as $k => $one) {
            if (empty($shots[$k])) {
                continue;
            }
            $looked[] = $one[0];
            $file = self::saveImage($one[1] . '_question', $shots[$k][0]);
            $q = 'Question de l\'utilisateur : « ' . $question . ' ». Voici la photo actuelle de la caméra ' . $one[0] . '. ' . $this->camContextText($one[0])
                . 'Commence par SUR si on y voit clairement ce qui est demandé, PEUT-ETRE si tu n\'es pas certain (flou, de dos, en partie caché), sinon RIEN. '
                . 'Puis, en 20 mots au plus, ce que la photo montre d\'utile pour la question (où, qui, quoi, ouvert ou fermé, allumé ou éteint…). Texte simple.';
            list(, , $raw) = $this->analyzeImage($file, $q, true);
            $raw = trim(preg_replace('/\s+/', ' ', (string)$raw));
            $sure = (bool)preg_match('/^\W*(?:RAS|INTRUSION|DOUTE)?\W*(S[UÛ]R|UTILE|OUI)\b/iu', $raw);
            $maybe = !$sure && (bool)preg_match('/^\W*(?:RAS|INTRUSION|DOUTE)?\W*PEUT[- ]?[EÊ]TRE\b/iu', $raw);
            $note = trim(preg_replace('/^\W*(?:RAS|INTRUSION|DOUTE)?\W*(S[UÛ]R|PEUT[- ]?[EÊ]TRE|UTILE|RIEN|OUI|NON)\b\W*/iu', '', $raw), " \t—-–.:");
            $notes[] = [$one[0], $sure ? 'sur' : ($maybe ? 'doute' : 'rien'), $note !== '' ? $note : 'rien de particulier'];
            if ($sure || $maybe) {
                $hits[] = [$one[0], $note, $file, $sure];
            }
        }
        // vu avec certitude quelque part : on oublie les doutes des autres caméras
        $sureHits = array_values(array_filter($hits, function ($h) {
            return $h[3];
        }));
        if (!empty($sureHits)) {
            $hits = self::isSearch($question) ? [$sureHits[0]] : $sureHits; // « où est… » : un seul endroit
            $keep = array_column($hits, 0);
            $notes = array_values(array_filter($notes, function ($n) use ($keep) {
                return in_array($n[0], $keep, true) || $n[1] == 'rien';
            }));
            $notes = array_map(function ($n) {
                return $n[1] == 'doute' ? [$n[0], 'rien', 'rien de sûr'] : $n;
            }, $notes);
        }
        $notes = array_map(function ($n) {
            return $n[0] . ' : ' . ($n[1] == 'rien' ? '(rien d\'utile) ' : ($n[1] == 'doute' ? '(pas certain) ' : '')) . $n[2];
        }, $notes);
        if (empty($looked)) {
            return ['answer' => 'Aucune image de caméra disponible.', 'hits' => [], 'looked' => [], 'notes' => ''];
        }
        $notesText = implode("\n", $notes);
        $answer = '';
        // « où est… » avec plusieurs caméras possibles : l'IA désigne LA caméra la plus probable (une seule photo, pas de doute)
        $pick = self::isSearch($question) && count($hits) > 1;
        $payload = [
            'model' => $this->modelName(),
            'think' => false,
            'options' => ['temperature' => 0.1],
            'messages' => [
                ['role' => 'system', 'content' => 'Tu réponds à une question sur la maison à partir de ce que les caméras montrent maintenant. Réponds en français, en 2 phrases au plus, directement (ex. « Le chien est dans le salon, couché sur le canapé. »). '
                    . ($pick ? 'Ce qui est cherché ne peut être qu\'à un seul endroit : choisis la caméra où c\'est le plus probable, et ne parle pas des autres. ' : '')
                    . 'Si les caméras ne permettent pas de répondre, dis-le simplement. N\'invente rien.'],
                ['role' => 'user', 'content' => 'Question : ' . $question . "\nCe que montre chaque caméra :\n" . $notesText . $this->camContextList($looked)],
            ],
        ];
        if ($pick) {
            $payload['format'] = ['type' => 'object', 'properties' => [
                'camera' => ['type' => 'string', 'enum' => array_merge(array_column($hits, 0), ['aucune'])],
                'reponse' => ['type' => 'string'],
            ], 'required' => ['camera', 'reponse']];
        }
        $res = self::chatOllama($payload, 60, true);
        if (!empty($res['ok'])) {
            $answer = trim((string)($res['data']['message']['content'] ?? ''));
            if ($pick) {
                $j = json_decode($answer, true);
                $answer = is_array($j) ? trim((string)($j['reponse'] ?? '')) : '';
                $cam = is_array($j) ? (string)($j['camera'] ?? '') : '';
                $one = array_values(array_filter($hits, function ($h) use ($cam) {
                    return $h[0] === $cam;
                }));
                // caméra choisie ; sinon la première (jamais plusieurs photos pour « où est… »)
                $hits = !empty($one) ? $one : ($cam === 'aucune' ? [] : [$hits[0]]);
            }
        } elseif ($pick) {
            $hits = [$hits[0]];
        }
        if ($answer === '') {
            // pas de rédaction possible : les constats utiles tels quels
            $answer = empty($hits) ? 'Pas vu sur les caméras (' . implode(', ', $looked) . ').' : implode(' ; ', array_map(function ($h) {
                return $h[0] . ' : ' . $h[1];
            }, $hits));
        }
        return ['answer' => $answer, 'hits' => $hits, 'looked' => $looked, 'notes' => $notesText];
    }

    /** Question par la messagerie : la réponse, puis la photo des caméras utiles */
    public function askCameras($request, $sources = null, $shots = null) {
        $r = $this->cameraAnswer($request, $sources, $shots);
        $this->journal('Question caméras « ' . $request . ' » : ' . $r['answer']);
        if (count($r['hits']) == 1) {
            $this->sendPhoto('🔍 ' . $r['answer'] . ' (' . $r['hits'][0][0] . ')', $r['hits'][0][2]);
            return;
        }
        $this->sendText('🔍 ' . $r['answer']);
        foreach ($r['hits'] as $h) {
            $this->sendPhoto('📷 ' . $h[0] . ($h[1] !== '' ? ' : ' . $h[1] : ''), $h[2]);
        }
    }

    /** Agent Vision actif qui a des caméras (pour l'outil regarder_cameras des autres agents) */
    public static function visionAgent() {
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if ($eq->agentType() == 'vision') {
                $row = $eq->allCamerasRow();
                if (!empty($row['cams']) || $row['caps'] !== '') {
                    return $eq;
                }
            }
        }
        return null;
    }

    /** Présence pour la sonnette : réglage de l'agent, sinon l'agent Énergie ou Majordome ; null = inconnue */
    public function bellPresent() {
        $p = $this->enCondition('bell_presence');
        if ($p !== null) {
            return $p;
        }
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if (in_array($eq->agentType(), ['energie', 'majordome'], true) && trim((string)$eq->getConfiguration('en_presence', '')) !== '') {
                return $eq->isPresent();
            }
        }
        return null;
    }

    /** On a sonné : une photo, « qui c'est » ; tu es là → annonce sur l'enceinte, absent → photo et description sur WhatsApp */
    public function handleBell($det, $test = false) {
        $bellName = $det['cmd']->getEqLogic()->getName();
        list($sources, $shots) = $this->captureSet($det, 1);
        $present = $this->bellPresent();
        $said = [];
        $any = false;
        foreach ($sources as $k => $one) {
            $label = $one[0];
            if (empty($shots[$k])) {
                continue;
            }
            $any = true;
            $file = self::saveImage($one[1] . '_sonnette', $shots[$k][0]);
            $question = 'Quelqu\'un vient de sonner (' . $bellName . '). Voici la photo de la caméra ' . $label . '. ' . $this->camContextText($label)
                . 'Commence par RAS, puis dis en 20 mots au plus, en texte simple, qui c\'est : livreur (et la société si on la voit : Amazon, La Poste, Chronopost, DPD, UPS…), facteur, visiteur, enfant, voisin, démarcheur… combien de personnes, et ce qu\'elles tiennent (colis, lettre…). Si personne n\'est visible, dis-le.';
            list($verdict, $desc) = $this->analyzeImage($file, $question, true); // ne touche pas aux commandes d'intrusion
            $desc = trim(preg_replace('/\(?\s*photo\s*n?°?\s*\d\s*\)?\s*\.?\s*$/iu', '', $desc), " \t—-–.");
            $this->journal(($test ? 'Test sonnette : ' : 'Sonnette : ') . $bellName . ' / ' . $label . ' → ' . $desc . ' (' . ($present === true ? 'présent' : ($present === false ? 'absent' : 'présence inconnue')) . ')');
            if ($present === true) {
                $said[] = $desc;
            }
            // absent (ou inconnu) : photo + description ; pendant un test : toujours, pour voir le résultat
            if ($present !== true || $test) {
                $this->sendPhoto(($test ? '🧪 ' : '') . '🔔 On sonne — ' . $label . ' à ' . date('H:i') . ($desc !== '' ? ' : ' . $desc : '')
                    . ($test ? ' (' . ($present === true ? 'tu es là : annonce sur l\'enceinte' : ($present === false ? 'tu es absent : WhatsApp' : 'présence inconnue : WhatsApp')) . ')' : ''), $file);
            }
        }
        if (!empty($said)) {
            $spk = self::cmdFromConfig($this->getConfiguration('bell_speaker_cmd', '')) ?: self::cmdFromConfig($this->getConfiguration('intr_alexa_cmd', ''));
            if (is_object($spk) && $spk->getType() == 'action' && ollamaAgentData::safetyReason($spk) === null) {
                try {
                    $vol = $this->getConfiguration('bell_speaker_volume', '');
                    if (trim((string)$vol) === '' && trim((string)$this->getConfiguration('bell_speaker_cmd', '')) === '') {
                        $vol = $this->getConfiguration('intr_alexa_volume', ''); // même enceinte que l'intrusion
                    }
                    self::speak($spk, 'On sonne : ' . implode('. ', array_unique($said)), $vol);
                } catch (Throwable $e) {
                    log::add('ollamaAgent', 'warning', '[Sonnette] Annonce : ' . $e->getMessage());
                }
            } else {
                $this->journal('Sonnette : pas d\'enceinte réglée pour l\'annonce');
            }
        }
        if (!$any) {
            $this->sendText(($test ? '🧪 ' : '') . '🔔 On sonne (' . $bellName . ') à ' . date('H:i') . ', mais aucune image de caméra (voir le serveur Frigate et les caméras).');
        }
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

    /** Plusieurs images Frigate en même temps (une requête par caméra en parallèle) : [clé => données ou null] */
    private static function frigateGetMany(array $urls, $timeout = 6) {
        $out = array_fill_keys(array_keys($urls), null);
        if (empty($urls)) {
            return $out;
        }
        $mh = curl_multi_init();
        $hs = [];
        foreach ($urls as $k => $url) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
            curl_multi_add_handle($mh, $ch);
            $hs[$k] = $ch;
        }
        do {
            $st = curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 0.5);
            }
        } while ($running && $st == CURLM_OK);
        foreach ($hs as $k => $ch) {
            $data = curl_multi_getcontent($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $out[$k] = (is_string($data) && $data !== '' && $code >= 200 && $code < 300) ? $data : null;
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
        return $out;
    }

    /** Image encadrée : celle de l'évènement Frigate, sinon l'image en direct (avec cadre) */
    private function frigateImage($cam, $eventId = '', &$src = null) {
        $img = null;
        $src = '';
        if ($eventId !== '') {
            // l'image de la détection ; si les « snapshots » ne sont pas activés dans Frigate, sa miniature
            $img = self::frigateGet($cam['base'] . '/api/events/' . rawurlencode($eventId) . '/snapshot.jpg?bbox=1&h=720');
            $src = 'detection';
            if ($img === null || strlen($img) < 1000) {
                $img = self::frigateGet($cam['base'] . '/api/events/' . rawurlencode($eventId) . '/thumbnail.jpg');
                $src = 'miniature';
            }
        }
        if ($img === null || strlen($img) < 500) {
            $img = self::frigateGet($cam['base'] . '/api/' . rawurlencode($cam['name']) . '/latest.jpg?bbox=1&h=720');
            $src = 'direct';
        }
        if ($img === null || strlen($img) < 500) {
            return '';
        }
        return self::saveImage($cam['name'], $img);
    }

    /**
     * Image d'une capture Jeedom : commande info dont la valeur est une URL ou un chemin (ex. « SNAPSHOT LIVE » de Frigate,
     * URL d'une caméra), ou une URL / un chemin saisi directement. Une URL relative de Jeedom est complétée,
     * et le lien du proxy (…?url=http://…) est suivi jusqu'à l'image.
     */
    public static function captureGet($src, $depth = 0) {
        $src = trim((string)$src);
        if ($src === '' || $depth > 2) {
            return null;
        }
        if (preg_match('/^#.+#$/', $src)) {
            $c = self::cmdFromConfig($src);
            return (is_object($c) && $c->getType() == 'info') ? self::captureGet((string)$c->execCmd(), $depth + 1) : null;
        }
        if (preg_match('/[?&]url=(https?%3A[^&]+|https?:[^&]+)/i', $src, $m)) {
            $src = urldecode($m[1]);
        }
        if (!preg_match('#^https?://#i', $src)) {
            if (is_file($src)) {
                $d = @file_get_contents($src);
                return $d === false ? null : $d;
            }
            if (class_exists('network')) {
                $src = rtrim((string)network::getNetworkAccess('internal'), '/') . '/' . ltrim($src, '/');
            }
        }
        return self::frigateGet($src);
    }

    /**
     * Zoom sur la personne, en qualité maximale :
     * 1) l'image recadrée de Frigate s'il a vu une personne sur cette caméra depuis le déclenchement (la plus précise) ;
     * 2) sinon le cadre donné par l'IA, découpé dans la photo pleine résolution (avec une marge).
     */
    private function zoomPerson($cam, $name, $frame, $zone, $since) {
        if (is_array($cam) && ($cam['base'] ?? '') !== '') {
            $ev = json_decode((string)self::frigateGet($cam['base'] . '/api/events?cameras=' . rawurlencode($cam['name']) . '&labels=' . rawurlencode(implode(',', $this->intrusionObjects() ?: ['person'])) . '&limit=1&after=' . ($since - 20)), true);
            if (is_array($ev) && !empty($ev[0]['id'])) {
                $img = self::frigateGet($cam['base'] . '/api/events/' . rawurlencode($ev[0]['id']) . '/snapshot.jpg?crop=1&bbox=0&quality=100', 6);
                if ($img !== null && strlen($img) >= 1000) {
                    return self::saveImage($name . '_zoom', $img);
                }
            }
        }
        if ($frame === null || $zone === null || !function_exists('imagecreatefromstring')) {
            return '';
        }
        $im = @imagecreatefromstring($frame);
        if ($im === false) {
            return '';
        }
        $w = imagesx($im);
        $h = imagesy($im);
        list($x1, $y1, $x2, $y2) = array_map(function ($v) {
            return max(0, min(100, $v));
        }, $zone);
        if ($x2 <= $x1 || $y2 <= $y1) {
            imagedestroy($im);
            return '';
        }
        // marge de 15 %, au moins un quart de l'image en largeur
        $mx = ($x2 - $x1) * 0.15;
        $my = ($y2 - $y1) * 0.15;
        $l = max(0, ($x1 - $mx) / 100 * $w);
        $t = max(0, ($y1 - $my) / 100 * $h);
        $r = min($w, ($x2 + $mx) / 100 * $w);
        $b = min($h, ($y2 + $my) / 100 * $h);
        if ($r - $l < $w / 4) {
            $c = ($l + $r) / 2;
            $l = max(0, $c - $w / 8);
            $r = min($w, $c + $w / 8);
        }
        $cw = (int)round($r - $l);
        $ch = (int)round($b - $t);
        if ($cw < 32 || $ch < 32 || ($cw >= $w * 0.9 && $ch >= $h * 0.9)) {
            imagedestroy($im);
            return ''; // pas de zoom utile
        }
        $out = imagecreatetruecolor($cw, $ch);
        imagecopy($out, $im, 0, 0, (int)round($l), (int)round($t), $cw, $ch);
        ob_start();
        imagejpeg($out, null, 95);
        $data = ob_get_clean();
        imagedestroy($out);
        imagedestroy($im);
        return self::saveImage($name . '_zoom', $data);
    }

    /**
     * Cadre donné en % de la mosaïque (photos côte à côte, même mise en page que mosaic()) → [n° de photo, cadre en % de cette photo].
     * La photo est celle qui contient le centre du cadre ; le cadre est rogné à cette photo. null si impossible.
     */
    public static function mosaicZone($shots, $zone) {
        if (!function_exists('imagecreatefromstring') || count($shots) < 2) {
            return null;
        }
        $h = 480;
        $gap = 8;
        $widths = [];
        foreach ($shots as $s) {
            $im = @imagecreatefromstring($s);
            if ($im === false) {
                return null;
            }
            $widths[] = (int)round(imagesx($im) * $h / max(1, imagesy($im)));
            imagedestroy($im);
        }
        $total = array_sum($widths) + $gap * (count($widths) - 1);
        $x1 = $zone[0] / 100 * $total;
        $x2 = $zone[2] / 100 * $total;
        $cx = ($x1 + $x2) / 2;
        $off = 0;
        foreach ($widths as $i => $w) {
            if ($cx <= $off + $w + $gap / 2 || $i == count($widths) - 1) {
                $l = max(0, min(100, ($x1 - $off) / $w * 100));
                $r = max(0, min(100, ($x2 - $off) / $w * 100));
                return [$i, [(int)round($l), $zone[1], (int)round($r), $zone[3]]];
            }
            $off += $w + $gap;
        }
        return null;
    }

    /** Images mises côte à côte (de gauche à droite) en une seule, rangée dans data/intrusion. '' si aucune. */
    private function mosaic($name, $shots) {
        $cam = ['name' => $name];
        if (empty($shots)) {
            return '';
        }
        if (count($shots) == 1 || !function_exists('imagecreatefromstring')) {
            return self::saveImage($cam['name'], $shots[0]);
        }
        $ims = [];
        foreach ($shots as $s) {
            $im = @imagecreatefromstring($s);
            if ($im !== false) {
                $ims[] = $im;
            }
        }
        if (count($ims) < 2) {
            return self::saveImage($cam['name'], $shots[0]);
        }
        $h = 480;
        $w = 0;
        $sizes = [];
        foreach ($ims as $im) {
            $sw = (int)round(imagesx($im) * $h / max(1, imagesy($im)));
            $sizes[] = $sw;
            $w += $sw + 8;
        }
        $out = imagecreatetruecolor($w - 8, $h);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        $x = 0;
        foreach ($ims as $k => $im) {
            imagecopyresampled($out, $im, $x, 0, 0, 0, $sizes[$k], $h, imagesx($im), imagesy($im));
            $x += $sizes[$k] + 8;
            imagedestroy($im);
        }
        ob_start();
        imagejpeg($out, null, 85);
        $data = ob_get_clean();
        imagedestroy($out);
        return self::saveImage($cam['name'] . '_x' . count($ims), $data);
    }

    /** Range une image dans data/intrusion (100 au plus) */
    /**
     * Garde les $keep images les plus RÉCENTES du dossier (par date de fichier, pas par nom : trié par nom,
     * « GARAGE_… » passait avant « chien_… » et la photo qu'on venait de prendre était effacée). $protect n'est jamais effacé.
     */
    public static function pruneImages($dir, $keep = 150, $protect = '') {
        $files = glob($dir . '/*.jpg') ?: [];
        if (count($files) <= $keep) {
            return;
        }
        $times = [];
        foreach ($files as $f) {
            $times[$f] = (int)@filemtime($f);
        }
        asort($times); // les plus anciennes d'abord
        $extra = count($files) - $keep;
        foreach (array_keys($times) as $f) {
            if ($extra <= 0) {
                break;
            }
            if ($f === $protect) {
                continue;
            }
            @unlink($f);
            $extra--;
        }
    }

    private static function saveImage($name, $img) {
        $cam = ['name' => $name];
        $dir = realpath(dirname(__FILE__) . '/../../..') . '/data/intrusion';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = $dir . '/' . $cam['name'] . '_' . date('Ymd_His') . '_' . substr(md5(microtime()), 0, 4) . '.jpg';
        file_put_contents($file, $img);
        @chmod($file, 0666);
        self::pruneImages($dir, 150, $file);
        return $file;
    }

    /** Analyse par l'agent Vision lui-même (sans envoi automatique) ; renvoie [verdict, description] */
    private function analyzeImage($file, $question, $test = false) {
        $this->_lastVerdict = null;
        $this->processOllamaRequest($question, $file, $question, ['no_notify' => 1, 'source' => 'intrusion', 'test' => $test ? 1 : 0]);
        if (is_array($this->_lastVerdict)) {
            return [$this->_lastVerdict[0], $this->_lastVerdict[1], (string)($this->_lastVerdict[2] ?? $this->_lastVerdict[1])];
        }
        $v = $this->getCmd(null, 'verdict');
        $d = $this->getCmd(null, 'description');
        $desc = is_object($d) ? (string)$d->execCmd() : '';
        return [is_object($v) ? (string)$v->execCmd() : 'ERREUR', $desc, $desc];
    }

    /**
     * jeeWhatsapp n'envoie que des fichiers des dossiers de Jeedom (data, tmp, cache) : copie de l'image dans
     * le dossier temporaire de Jeedom pour le plugin (les copies de plus d'une heure sont effacées).
     */
    public static function mediaPath($file) {
        $dir = class_exists('jeedom') ? jeedom::getTmpFolder('ollamaAgent') . '/media' : sys_get_temp_dir() . '/ollamaAgent_media';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        foreach ((array)glob($dir . '/*') as $old) {
            if (is_file($old) && time() - (int)@filemtime($old) > 3600) {
                @unlink($old);
            }
        }
        $dest = $dir . '/' . basename($file);
        return @copy($file, $dest) ? $dest : realpath($file);
    }

    private function sendPhoto($text, $file) {
        $cmd = self::cmdFromConfig($this->getConfiguration('notify_cmd', ''));
        if (!is_object($cmd) || $cmd->getType() != 'action') {
            log::add('ollamaAgent', 'warning', '[Intrusion] Pas de commande d\'envoi réglée sur l\'agent ' . $this->getName());
            return;
        }
        // mise en forme de l'IA retirée (astérisques, titres) et message court : 300 caractères au plus, coupé à la fin d'une phrase
        $text = trim(preg_replace(['/\*\*?|__|`/u', '/^#+\s*/mu', '/\s+/u'], ['', '', ' '], (string)$text));
        if (mb_strlen($text) > 300) {
            $cut = mb_substr($text, 0, 300);
            $p = max(mb_strrpos($cut, '. ') ?: 0, mb_strrpos($cut, ' ; ') ?: 0);
            $text = $p > 120 ? mb_substr($cut, 0, $p + 1) : rtrim($cut) . '…';
        }
        $hasFile = $file !== '' && is_file($file);
        // jeeWhatsapp : la photo part par « Envoyer un média » (titre = chemin du fichier, message = légende)
        $media = null;
        if ($hasFile && $cmd->getEqLogic()->getEqType_name() == 'jeewhatsapp') {
            $media = $cmd->getEqLogic()->getCmd('action', 'send_media');
        }
        try {
            if (is_object($media)) {
                $media->execCmd(['title' => self::mediaPath($file), 'message' => $text]);
            } elseif (!$hasFile && $cmd->getLogicalId() == 'send_media' && is_object($txt = $cmd->getEqLogic()->getCmd('action', 'send_message'))) {
                $txt->execCmd(['title' => '', 'message' => $text]); // pas de photo : message texte
            } else {
                $o = ['message' => $text];
                if ($hasFile) {
                    $o['files'] = [$file];
                }
                $cmd->execCmd($o);
            }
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

    /** Annonce sur l'enceinte (dès le déclenchement du radar, sans attendre l'analyse) */
    private function announceIntrusion() {
        $alexa = self::cmdFromConfig($this->getConfiguration('intr_alexa_cmd', ''));
        if (!is_object($alexa) || $alexa->getType() != 'action') {
            return;
        }
        $txt = trim((string)$this->getConfiguration('intr_alexa_text', '')) ?: 'Attention, vous êtes filmé. Le propriétaire est prévenu.';
        try {
            self::speak($alexa, $txt, $this->getConfiguration('intr_alexa_volume', ''));
            $this->journal('Intrusion : annonce sur l\'enceinte');
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'warning', '[Intrusion] Enceinte : ' . $e->getMessage());
        }
    }

    /** Dissuasion : lumières (l'annonce est faite dès le déclenchement) ; jamais la sûreté : chaque commande passe le verrou */
    private function deter($camLabel, $speak = false) {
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
        if ($speak) {
            $this->announceIntrusion();
        }
    }

    /* ---------- Déroulement (worker en arrière-plan) ---------- */

    public static function runIntrusion($agentId, $camEqId, $test = false) {
        $eq = self::byId((int)$agentId);
        if (!is_object($eq)) {
            return;
        }
        if ($test) {
            // bouton Tester : la caméra telle qu'elle est (case cochée ou non, alarme armée ou non)
            $all = self::frigateCameras();
            if (!isset($all[$camEqId])) {
                $eq->sendText('🧪 Test : caméra Frigate introuvable (équipement supprimé ou sans SNAPSHOT LIVE).');
                return;
            }
            $c = $all[$camEqId];
            $c['base'] = $eq->frigateBase($c['base']);
            $eq->handleDetection($c, true);
            return;
        }
        $cams = $eq->intrusionCameras();
        if (!isset($cams[$camEqId])) {
            return;
        }
        $eq->handleDetection($cams[$camEqId]);
    }

    /** Question à Vision pour une détection Frigate : y a-t-il vraiment une personne ? (pas « est-ce une intrusion ») */
    private function frigateQuestion($camLabel, $label, $score) {
        $fr = ['person' => 'une personne', 'car' => 'une voiture', 'dog' => 'un chien', 'cat' => 'un chat'];
        return 'Caméra ' . $camLabel . ' : Frigate pense avoir vu ' . ($fr[$label] ?? ($label ?: 'une personne'))
            . ($score !== null ? ' (' . round($score * 100) . ' %)' : '') . ', encadré sur l\'image. ' . $this->camContextText($camLabel)
            . 'Question unique : y a-t-il vraiment une personne sur l\'image ? Ne juge pas si c\'est un habitant, un ouvrier ou un intrus. '
            . 'Réponds INTRUSION s\'il y a bien une personne, RAS si c\'est autre chose (ombre, animal, objet, reflet), DOUTE seulement si l\'image ne permet pas de le dire.';
    }

    /** Bouton « Tester » de la contre-vérification Frigate : en arrière-plan, une caméra */
    public function testFrigateCam($camEqId) {
        $worker = dirname(__FILE__) . '/../../php/worker.php';
        $phpBin = defined('PHP_BINARY') && !empty(PHP_BINARY) ? PHP_BINARY : 'php';
        exec(escapeshellcmd($phpBin) . ' ' . escapeshellarg($worker) . ' intrusion ' . escapeshellarg(base64_encode('')) . ' ' . escapeshellarg(base64_encode(''))
            . ' ' . escapeshellarg(base64_encode('')) . ' ' . escapeshellarg(base64_encode(json_encode(['agent' => $this->getId(), 'cam' => (int)$camEqId, 'test' => 1])))
            . ' >> ' . escapeshellarg(log::getPathToLog('ollamaAgent')) . ' 2>&1 &');
    }

    public static function runDetector($agentId, $detId, $test = null, $kind = 'det') {
        $eq = self::byId((int)$agentId);
        if (!is_object($eq)) {
            return;
        }
        if (is_array($test)) {
            // bouton Tester : le détecteur tel qu'il est à l'écran (pas besoin de sauvegarder)
            $dets = $eq->intrusionDetectors([$test]);
            $det = reset($dets);
            if ($det && $kind === 'bell') {
                $eq->handleBell($det, true);
            } elseif ($det) {
                $eq->handleDetector($det, true);
            } else {
                $eq->sendPhoto('🧪 Test : détecteur ou caméra manquant (choisis un détecteur et au moins une caméra).', '');
            }
            return;
        }
        if ($kind === 'bell') {
            $rows = $eq->bellRows();
            if (isset($rows[$detId])) {
                $eq->handleBell($rows[$detId]);
            }
            return;
        }
        $dets = $eq->intrusionDetectors();
        if (isset($dets[$detId])) {
            $eq->handleDetector($dets[$detId]);
        }
    }

    /** Lance le test d'un détecteur en arrière-plan : photos, analyse, message (sans lumières, annonce ni suivi) */
    public function testDetector($raw, $kind = 'det') {
        $worker = dirname(__FILE__) . '/../../php/worker.php';
        $phpBin = defined('PHP_BINARY') && !empty(PHP_BINARY) ? PHP_BINARY : 'php';
        exec(escapeshellcmd($phpBin) . ' ' . escapeshellarg($worker) . ' detector ' . escapeshellarg(base64_encode('')) . ' ' . escapeshellarg(base64_encode(''))
            . ' ' . escapeshellarg(base64_encode('')) . ' ' . escapeshellarg(base64_encode(json_encode(['agent' => $this->getId(), 'det' => 0, 'test' => $raw, 'kind' => $kind])))
            . ' >> ' . escapeshellarg(log::getPathToLog('ollamaAgent')) . ' 2>&1 &');
    }

    /** Un détecteur s'est déclenché, alarme armée : 3 photos par caméra associée, analyse, même suite que l'intrusion */
    /**
     * Photos des caméras et captures d'un détecteur ou d'une sonnette, toutes au même moment
     * (1 tour par seconde, chaque caméra à chaque tour). [sources, photos par source, caméras Frigate, début]
     */
    private function captureSet($det, $n) {
        $cams = self::frigateCameras();
        // chaque source : [nom affiché, nom de fichier, lecture d'une image]
        $sources = [];
        $followCams = [];
        foreach ($det['cams'] as $id) {
            if (isset($cams[$id])) {
                $cam = $cams[$id];
                $cam['base'] = $this->frigateBase($cam['base']);
                if ($cam['base'] === '') {
                    $this->journal('Intrusion : serveur Frigate inconnu pour ' . $cam['eq']->getName() . ' (règle « Serveur Frigate » dans l\'agent)');
                    continue;
                }
                $followCams[] = $cam;
                // pleine résolution (réduite pour l'analyse, gardée pour le zoom)
                $sources[] = [$cam['eq']->getName(), $cam['name'], function () use ($cam) {
                    return self::frigateGet($cam['base'] . '/api/' . rawurlencode($cam['name']) . '/latest.jpg?bbox=1&quality=95', 6);
                }, $cam, $cam['base'] . '/api/' . rawurlencode($cam['name']) . '/latest.jpg?bbox=1&quality=95'];
            }
        }
        foreach ($det['caps'] ?? [] as $k => $src) {
            $c = preg_match('/^#.+#$/', $src) ? self::cmdFromConfig($src) : null;
            $sources[] = [is_object($c) ? $c->getEqLogic()->getName() : 'capture ' . ($k + 1), 'capture' . ($k + 1), function () use ($src) {
                return self::captureGet($src);
            }, null];
        }
        // photos de toutes les caméras au même moment : 1 tour par seconde, chaque caméra à chaque tour
        $startTs = time();
        $shots = [];
        for ($i = 0; $i < $n; $i++) {
            if ($i > 0) {
                sleep(1);
            }
            // caméras Frigate : toutes en même temps ; captures Jeedom ensuite
            $urls = [];
            foreach ($sources as $k => $one) {
                if (!empty($one[4])) {
                    $urls[$k] = $one[4];
                }
            }
            $got = self::frigateGetMany($urls, 6);
            foreach ($sources as $k => $one) {
                $img = array_key_exists($k, $got) ? $got[$k] : ($one[2])();
                if ($img !== null && strlen($img) >= 1000) {
                    $shots[$k][] = $img;
                }
            }
        }
        log::add('ollamaAgent', 'info', '[Intrusion] ' . $n . ' photo(s) de ' . count($sources) . ' source(s) en ' . (time() - $startTs) . ' s');
        return [$sources, $shots, $followCams, $startTs];
    }

    public function handleDetector($det, $test = false) {
        $detName = $det['cmd']->getEqLogic()->getName() . ' › ' . $det['cmd']->getName();
        if (!$test) {
            // tout de suite, sans attendre les photos ni l'analyse : message et annonce sur l'enceinte
            $this->sendText('🚨 Alarme armée : ' . $detName . ' déclenché à ' . date('H:i') . '. Analyse des caméras en cours…');
            $this->announceIntrusion();
        }
        $cams = self::frigateCameras();
        $n = max(1, (int)$this->getConfiguration('intr_det_shots', 3));
        list($sources, $shots, $followCams, $startTs) = $this->captureSet($det, $n);
        // chaque caméra est analysée et a son message (test : toujours ; alarme : sauf RAS)
        $any = false;
        $intrusion = null;
        $alerted = false;
        $rasCams = [];
        foreach ($sources as $k => $one) {
            $label = $one[0];
            $file = $this->mosaic($one[1], $shots[$k] ?? []);
            if ($file === '') {
                $this->journal(($test ? 'Test : ' : 'Intrusion : ') . $detName . ', image de ' . $label . ' indisponible');
                if ($test) {
                    $this->sendText('🧪 Test — ' . $detName . ', caméra ' . $label . ' : image indisponible (voir le serveur Frigate).');
                }
                continue;
            }
            $any = true;
            $nb = count($shots[$k]);
            $question = 'Alarme armée, maison vide. Le détecteur « ' . $detName . ' » vient de se déclencher. '
                . ($nb > 1 ? 'Voici ' . $nb . ' photos de la caméra ' . $label . ' prises à 1 seconde d\'intervalle, de gauche à droite. ' : 'Voici la photo de la caméra ' . $label . '. ')
                . $this->camContextText($label)
                . 'Y a-t-il quelqu\'un ou quelque chose d\'anormal ? Est-ce une vraie intrusion ? Après le verdict, 25 mots au plus, en texte simple : le nombre de personnes visibles et ce que fait chacune en quelques mots (ex. « RAS — 2 personnes : une assise sur le canapé à l\'ordinateur, une debout près de la fenêtre »). Pas de titre, pas de liste, rien d\'autre.'
                . ($nb > 1 ? ' Termine par « (photo N) » : le numéro de la photo où l\'on voit le mieux ce qui se passe.' : '')
                . ' Si ton verdict est INTRUSION ou DOUTE, ajoute tout à la fin « [zone x1,y1,x2,y2] » : le cadre autour de la personne, ou de ce qui te fait douter, '
                . 'en pourcentage de la largeur et de la hauteur de l\'image entière que tu vois' . ($nb > 1 ? ' (les ' . $nb . ' photos ensemble)' : '') . ' (0 à 100).';
            list($verdict, $desc, $raw) = $this->analyzeImage($file, $question, $test);
            // cadre donné par l'IA (pour le zoom), cherché dans toute la réponse et retiré du texte
            $zone = null;
            $zoneRe = '/\[\s*zone\s*:?\s*(\d{1,3})\s*[,;]\s*(\d{1,3})\s*[,;]\s*(\d{1,3})\s*[,;]\s*(\d{1,3})\s*\]/iu';
            if (preg_match($zoneRe, $raw, $zm) || preg_match($zoneRe, $desc, $zm)) {
                $zone = [(int)$zm[1], (int)$zm[2], (int)$zm[3], (int)$zm[4]];
            }
            $desc = trim(preg_replace($zoneRe, '', $desc));
            $desc = trim(preg_replace('/\[\s*zone[^\]]*\]?\s*$/iu', '', $desc)); // cadre coupé en fin de texte
            // une seule photo envoyée : celle choisie par l'IA (sinon celle du milieu), pas les 3 côte à côte
            $pick = (int)floor(($nb - 1) / 2);
            if (preg_match('/\(?\s*photo\s*n?°?\s*(\d)\s*\)?\s*\.?\s*$/iu', $desc, $pm)) {
                $pick = max(0, min($nb - 1, (int)$pm[1] - 1));
                $desc = trim(preg_replace('/\(?\s*photo\s*n?°?\s*\d\s*\)?\s*\.?\s*$/iu', '', $desc), " \t—-–.");
            }
            if ($nb > 1) {
                $file = self::saveImage($one[1], $shots[$k][$pick]);
            }
            $zoom = '';
            if (in_array($verdict, ['INTRUSION', 'DOUTE'], true)) {
                // le cadre est donné sur la mosaïque : on retrouve la photo et le cadre sur cette photo
                $zFrame = $shots[$k][$pick] ?? null;
                $zLocal = $zone;
                if ($zone !== null && $nb > 1) {
                    $mz = self::mosaicZone($shots[$k], $zone);
                    if ($mz !== null) {
                        list($zi, $zLocal) = $mz;
                        $zFrame = $shots[$k][$zi];
                    }
                }
                $zoom = $this->zoomPerson($one[3], $one[1], $zFrame, $zLocal, $startTs);
                if ($zoom === '') {
                    $this->journal('Intrusion : pas de zoom pour ' . $label . ' (' . ($zone === null ? 'pas de cadre donné par l\'IA' : 'cadre ' . implode(',', $zone) . ' inutilisable') . ', et Frigate n\'a rien détecté)');
                }
            }
            if ($verdict == 'DOUTE' && $zoom !== '') {
                list($verdict, $desc) = $this->secondLook($zoom, $label, $desc, $test);
            }
            $this->journal(($test ? 'Test : ' : 'Intrusion : ') . $detName . ' / ' . $label . ' → ' . $verdict . ' : ' . $desc);
            if ($test) {
                // test : un message par caméra avec sa photo ; ni lumières, ni annonce, ni suivi
                $this->sendPhoto('🧪 Test — ' . $detName . ', caméra ' . $label . ' : ' . $verdict . ($desc !== '' ? ' — ' . $desc : ''), $file);
                if ($zoom !== '') {
                    $this->sendPhoto('🔍 Zoom — ' . $label, $zoom);
                }
                // test : la vidéo est toujours demandée (quel que soit le verdict), pour vérifier les enregistrements Frigate
                if ($this->getConfiguration('intr_clip', 1) != 1) {
                    $this->journal('Test : vidéo non demandée (case « Envoyer la vidéo » décochée)');
                } elseif (!is_array($one[3])) {
                    $this->journal('Test : pas de vidéo pour ' . $label . ' (ce n\'est pas une caméra Frigate)');
                } else {
                    $this->requestClip($one[3], $label, $startTs, true);
                    $this->sendText('🧪 🎥 Vidéo de ' . $label . ' en préparation : elle arrive dans environ ' . ((int)$this->getConfiguration('intr_clip_after', 30) + 15) . ' s.');
                }
                continue;
            }
            if ($verdict == 'RAS') {
                $rasCams[] = $label;
                continue; // rien sur cette caméra : journal seulement
            }
            $alerted = true;
            $head = $verdict == 'INTRUSION' ? '🚨 INTRUSION' : ($verdict == 'DOUTE' ? '⚠️ Doute' : '⚠️ Analyse impossible');
            $this->sendPhoto($head . ' — ' . $detName . ', caméra ' . $label . ' à ' . date('H:i') . ($desc !== '' ? ' : ' . $desc : ''), $file);
            if ($zoom !== '') {
                $this->sendPhoto('🔍 Zoom — ' . $label, $zoom);
            }
            if (in_array($verdict, ['INTRUSION', 'DOUTE'], true)) {
                $this->requestClip($one[3], $label, $startTs); // vidéo aussi pour un doute : pour lever le doute
            }
            if ($verdict == 'INTRUSION' && $intrusion === null) {
                $intrusion = $label;
                $this->deter($label); // lumières dès la première caméra qui voit l'intrusion (annonce déjà faite au déclenchement)
            }
        }
        if (!$any && !$test) {
            $this->sendText('⚠️ Alarme armée : ' . $detName . ' déclenché à ' . date('H:i') . ', mais aucune image de caméra (voir le serveur Frigate et les caméras).');
            return;
        }
        if (!$test && !$alerted && !empty($rasCams)) {
            // le message « analyse en cours » attend une suite : rien d'anormal
            $this->sendText('✅ Analyse terminée : rien d\'anormal sur ' . implode(', ', $rasCams) . ' (fausse alerte probable).');
        }
        if ($intrusion !== null && $this->getConfiguration('intr_follow', 1) == 1) {
            $this->follow($followCams);
        }
    }

    public function handleDetection($cam, $test = false) {
        $camLabel = $cam['eq']->getName();
        if (!$test) {
            sleep((int)$this->getConfiguration('intr_wait', 2)); // laisse Frigate produire l'image de l'évènement
        }
        // l'évènement qui vient de déclencher : une personne (objets choisis), de moins de 2 min ; le test prend le dernier, quel qu'il soit
        $evRaw = self::frigateGet($cam['base'] . '/api/events?cameras=' . rawurlencode($cam['name']) . '&limit=1'
            . ($test ? '' : '&labels=' . rawurlencode(implode(',', $this->intrusionObjects())) . '&after=' . (time() - 120)));
        $ev = json_decode((string)$evRaw, true);
        $ev = is_array($ev) && isset($ev[0]) ? $ev[0] : [];
        $label = strtolower((string)($ev['label'] ?? ''));
        $score = $ev['data']['top_score'] ?? ($ev['top_score'] ?? null);
        if ($test) {
            // ce qui a été lu sur le serveur Frigate, dit simplement
            $how = '';
            $file = $this->frigateImage($cam, (string)($ev['id'] ?? ''), $how);
            if ($file === '') {
                $this->sendText('🧪 Test — ' . $camLabel . ' : ❌ aucune image récupérée sur ' . $cam['base'] . ' (caméra « ' . $cam['name'] . ' »).'
                    . ($evRaw === null ? ' Le serveur Frigate ne répond pas : vérifie « Serveur Frigate » dans l\'agent.' : ''));
                return;
            }
            $what = !empty($ev['id']) ? '(' . ($label ?: '?') . ($score !== null ? ', ' . round($score * 100) . ' %' : '')
                . (!empty($ev['start_time']) ? ', ' . date('d/m H:i', (int)$ev['start_time']) : '') . ')' : '';
            if ($how == 'detection') {
                $src = 'image de la dernière détection ' . $what;
            } elseif ($how == 'miniature') {
                $src = 'miniature de la dernière détection ' . $what . ' ; pour une image nette, active « snapshots » pour cette caméra dans Frigate';
            } elseif (!empty($ev['id'])) {
                $src = 'image EN DIRECT : la détection ' . $what . ' a été trouvée mais son image ne se télécharge pas';
            } elseif ($evRaw === null) {
                $src = 'image EN DIRECT : la liste des détections (' . $cam['base'] . '/api/events) ne répond pas';
            } else {
                $src = 'image EN DIRECT : Frigate ne donne aucune détection pour la caméra « ' . $cam['name'] . ' » (vérifie que c\'est bien son nom dans Frigate)';
            }
            list($verdict, $desc) = $this->analyzeImage($file, $this->frigateQuestion($camLabel, $label, $score), true); // même question que pour de vrai
            if ($verdict == 'DOUTE' && !empty($ev['id'])) {
                $crop = self::frigateGet($cam['base'] . '/api/events/' . rawurlencode((string)$ev['id']) . '/snapshot.jpg?crop=1&h=480');
                if ($crop !== null && strlen($crop) > 1000) {
                    list($verdict, $desc) = $this->secondLook(self::saveImage($cam['name'] . '_zoom', $crop), $camLabel, $desc, true);
                }
            }
            // le verdict d'abord : le message est coupé à 300 caractères
            $say = ['INTRUSION' => '👤 personne confirmée', 'RAS' => '✅ pas de personne', 'DOUTE' => '❓ doute'][$verdict] ?? ('⚠️ analyse impossible (' . $verdict . ')');
            $this->sendPhoto('🧪 Test — ' . $camLabel . ' : Vision → ' . $say . ($desc !== '' ? ' : ' . rtrim($desc, ' .') : '') . '. Image : ' . $src . '.', $file);
            return;
        }
        if ($evRaw !== null && empty($ev)) {
            $this->journal('Intrusion : ' . $camLabel . ', aucune personne dans les détections Frigate des 2 dernières minutes, ignoré');
            return;
        }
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
        // Frigate se trompe parfois (ombre, animal, reflet) : Vision vérifie seulement qu'il y a bien une personne
        list($verdict, $desc) = $this->analyzeImage($file, $this->frigateQuestion($camLabel, $label, $score), true); // ne touche pas aux commandes d'intrusion (pas de scénario)
        if ($verdict == 'DOUTE' && ($ev['id'] ?? '') !== '') {
            // contre-vérification : deuxième regard sur la personne recadrée par Frigate
            $crop = self::frigateGet($cam['base'] . '/api/events/' . rawurlencode((string)$ev['id']) . '/snapshot.jpg?crop=1&h=480');
            if ($crop !== null && strlen($crop) > 1000) {
                list($verdict, $desc) = $this->secondLook(self::saveImage($cam['name'] . '_zoom', $crop), $camLabel, $desc, true);
            }
        }
        $this->journal('Frigate : ' . $camLabel . ' → ' . ($verdict == 'INTRUSION' ? 'personne confirmée' : $verdict) . ' : ' . $desc);
        if ($verdict == 'RAS' || $verdict == 'DOUTE') {
            return; // pas confirmé par Vision : journal seulement, pas de notification
        }
        // une notification, rien d'autre : ni lumières, ni annonce, ni suivi
        $this->sendPhoto($verdict == 'INTRUSION'
            ? '👤 Personne vue par ' . $camLabel . ' à ' . date('H:i') . ($desc !== '' ? ' : ' . $desc : '')
            : '👤 Personne vue par ' . $camLabel . ' à ' . date('H:i') . ' (Frigate ; Vision n\'a pas pu vérifier)', $file);
    }

    /** Suivi : toutes les 15 s, tant que l'alarme est armée (10 min au plus), sur les caméras qui voient quelqu'un */
    public function follow($cams = []) {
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
                // photo en direct des caméras du détecteur, à chaque tour (sans dépendre des détections Frigate)
                foreach ($cams as $cam) {
                    $file = $this->frigateImage($cam);
                    if ($file === '') {
                        continue;
                    }
                    list($verdict, $desc) = $this->analyzeImage($file, 'Suivi d\'une intrusion, caméra ' . $cam['eq']->getName() . ' : y a-t-il encore quelqu\'un ? Si oui, donne court le nombre de personnes et ce que fait chacune en quelques mots.');
                    if ($verdict != 'RAS') {
                        $seen = true;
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
