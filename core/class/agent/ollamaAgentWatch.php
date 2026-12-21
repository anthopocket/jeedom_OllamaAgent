<?php
/* Veilles de l'agent Surveillance : la maison surveillée en continu. Tu ajoutes autant de veilles que tu veux
 * (type, nom, commande, seuil, durée) ; le moteur est dans le code. Message seulement :
 * l'agent prévient (WhatsApp, et annonce sur l'enceinte si tu es là pour les veilles urgentes), il n'agit sur rien. */

trait ollamaAgentWatch {

    /** Types de veille : [libellé, opérateur, seuil par défaut, durée par défaut (min), message, urgent] */
    const WATCH_TYPES = [
        'eau' => ['Fuite d\'eau', '=', '1', 0, '💧 Fuite d\'eau détectée : {nom} !', 1],
        'alarme' => ['Absent, alarme pas armée', '', '', 15, '🔓 Tu es parti depuis {duree} et l\'alarme n\'est pas armée.', 0],
        'frigo' => ['Réfrigérateur trop chaud', '>', '8', 30, '🥛 {nom} trop chaud : {valeur} depuis {duree} (alerte au-dessus de {seuil}).', 0],
        'haute' => ['Congélateur trop chaud', '>', '-12', 30, '🧊 {nom} trop chaud : {valeur} depuis {duree} (alerte au-dessus de {seuil}).', 0],
        'sup' => ['Valeur trop haute', '>', '', 15, '🔺 {nom} trop haut : {valeur} depuis {duree} (alerte au-dessus de {seuil}).', 0],
        'inf' => ['Valeur trop basse', '<', '', 15, '🔻 {nom} trop bas : {valeur} depuis {duree} (alerte en dessous de {seuil}).', 0],
        'ouvert' => ['Ouvert / allumé trop longtemps', 'on', '', 30, '🚪 {nom} : ouvert / allumé depuis {duree}.', 0],
        'muette' => ['Sonde sans nouvelle', 'muette', '', 120, '📵 {nom} : plus aucune nouvelle depuis {duree} (dernière valeur {valeur}).', 0],
        'fin' => ['Fin de cycle hOn (lave-linge, sèche-linge)', 'fin', '', 0, '✅ {machine} : cycle terminé{programme}.', 0],
        'equation' => ['Équation Jeedom', 'eq', '', 0, '🔔 {nom}', 0],
        'demon' => ['Démon de plugin arrêté', 'demon', '', 0, '⚠️ Démon {nom} arrêté.', 0],
        'alerte' => ['Alerte (incendie, panne de la centrale…)', 'on', '', 0, '🚨 {nom} !', 1],
        'depart' => ['Ouvert à mon départ', 'liste', '', 10, '🚪 Tu es parti, encore ouvert : {liste}.', 0],
        'soir' => ['Ouvert le soir', 'liste', '23:00', 0, '🌙 Encore ouvert : {liste}.', 0],
        'chauffe' => ['Ouvert pendant que le chauffage tourne', 'on', '', 10, '🪟 {nom} ouvert depuis {duree}, chauffage en marche.', 0],
        'horsligne' => ['Équipement hors ligne', 'sante', 'ip,zigbee,zwave,bluetooth', 720, "📵 Ne répond plus depuis plus de 12 h :\n{liste}", 0],
    ];

    /** Types où la case « Inversé » compte (capteurs qui valent 1 quand c'est fermé, ex. contacts zigbee) */
    const WATCH_INVERTIBLE = ['eau', 'ouvert', 'alerte', 'depart', 'soir', 'chauffe'];

    /** Réglages du moteur par type : [répéter (min), annonce, retour à la normale, quand, seuil réglable, durée réglable] */
    const WATCH_DEFAULTS = [
        'eau' => [10, 1, 1, 'toujours', 0, 0],
        'alarme' => [0, 0, 0, 'absent', 0, 1], // une seule fois par départ : rien jusqu'au retour
        'frigo' => [60, 1, 1, 'toujours', 1, 1],
        'haute' => [60, 1, 1, 'toujours', 1, 1],
        'sup' => [60, 0, 1, 'toujours', 1, 1],
        'inf' => [60, 0, 1, 'toujours', 1, 1],
        'ouvert' => [60, 0, 1, 'toujours', 0, 1],
        'muette' => [0, 0, 1, 'toujours', 0, 1],
        'fin' => [0, 0, 0, 'toujours', 0, 0],
        'equation' => [0, 0, 0, 'toujours', 0, 1],
        'demon' => [0, 0, 1, 'toujours', 0, 0], // contrôle toutes les heures : un message par arrêt, et un quand il repart
        'alerte' => [10, 1, 1, 'toujours', 0, 1],
        'depart' => [0, 0, 0, 'toujours', 0, 1], // un seul message par départ, seulement s'il reste quelque chose d'ouvert
        'soir' => [0, 0, 0, 'toujours', 1, 0], // seuil = heure (23:00), un message par soir s'il reste quelque chose d'ouvert
        'chauffe' => [0, 0, 0, 'toujours', 0, 1],
        'horsligne' => [0, 0, 0, 'toujours', 1, 1], // seuil = familles ; un contrôle par jour (9 h), une fois par coupure
    ];

    /** Une veille complète à partir d'une ligne saisie (type, nom, commande(s), seuil, durée) : le reste vient du moteur */
    public static function watchFromRow($r) {
        $type = isset(self::WATCH_TYPES[$r['type'] ?? '']) ? $r['type'] : 'sup';
        $t = self::WATCH_TYPES[$type];
        $d = self::WATCH_DEFAULTS[$type];
        $seuil = str_replace(',', '.', trim((string)($r['seuil'] ?? '')));
        $duree = trim((string)($r['duree'] ?? ''));
        return ['on' => isset($r['on']) ? (int)!empty($r['on']) : 1, 'type' => $type,
            'nom' => trim((string)($r['nom'] ?? '')) !== '' ? trim((string)$r['nom']) : $t[0],
            'cmds' => (string)($r['cmd'] ?? ($r['cmds'] ?? '')), 'op' => $t[1],
            'seuil' => $d[4] && $seuil !== '' ? $seuil : $t[2],
            'duree' => $d[5] && is_numeric($duree) ? max(0, (int)$duree) : $t[3],
            'repeter' => $d[0], 'annonce' => $d[1], 'retour' => $d[2], 'seulement' => $d[3],
            'message' => trim((string)($r['message'] ?? '')), 'inv' => in_array($type, self::WATCH_INVERTIBLE, true) && !empty($r['inv']) ? 1 : 0];
    }

    private static $_daemonsKo = null;
    private static $_daemonsKoAt = 0;

    /**
     * Démons de plugins arrêtés alors que leur gestion automatique est activée : [pluginId => nom].
     * Lu une fois par heure (deamon_info de chaque plugin). $ignore : ids séparés par des virgules.
     */
    public static function watchDaemonsKo($now, $ignore = '') {
        if (self::$_daemonsKo === null || $now - self::$_daemonsKoAt >= 3600) {
            self::$_daemonsKo = [];
            self::$_daemonsKoAt = $now;
            if (class_exists('plugin')) {
                foreach (plugin::listPlugin(true) as $plugin) {
                    try {
                        if ($plugin->getHasOwnDeamon() != 1 || $plugin->getId() == 'ollamaAgent') {
                            continue;
                        }
                        $info = $plugin->deamon_info();
                        if (isset($info['state']) && $info['state'] != 'ok' && (!isset($info['auto']) || $info['auto'] == 1)) {
                            self::$_daemonsKo[$plugin->getId()] = $plugin->getName();
                        }
                    } catch (Throwable $e) {
                        log::add('ollamaAgent', 'debug', '[Veille] Démon ' . $plugin->getId() . ' : ' . $e->getMessage());
                    }
                }
            }
        }
        $skip = array_map('mb_strtolower', array_filter(array_map('trim', explode(',', (string)$ignore))));
        return array_filter(self::$_daemonsKo, function ($name, $id) use ($skip) {
            return !in_array(mb_strtolower($id), $skip, true) && !in_array(mb_strtolower($name), $skip, true);
        }, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Pourquoi un démon est arrêté : état Jeedom (lançable ?, dépendances) et fin des logs du plugin, secrets masqués,
     * envoyés à l'IA de l'agent en arrière-plan ; la réponse part par la commande d'envoi de l'agent.
     */
    public function daemonDiagnose($pid, $name) {
        $facts = [];
        try {
            $plugin = plugin::byId($pid);
            $info = $plugin->deamon_info();
            $facts[] = 'État du démon : ' . ($info['state'] ?? '?') . ' ; lançable : ' . ($info['launchable'] ?? '?')
                . (!empty($info['launchable_message']) ? ' (' . $info['launchable_message'] . ')' : '') . ' ; dernier lancement : ' . ($info['last_launch'] ?? '?');
            if ($plugin->getHasDependency() == 1) {
                $dep = $plugin->dependancy_info();
                $facts[] = 'Dépendances : ' . ($dep['state'] ?? '?');
            }
        } catch (Throwable $e) {
            $facts[] = 'État du démon illisible : ' . $e->getMessage();
        }
        $logs = self::daemonLogTail($pid);
        if ($logs === '') {
            $facts[] = 'Aucun log trouvé pour ce plugin (niveau de log peut-être trop bas).';
        }
        $prompt = 'Le démon du plugin Jeedom « ' . $name . ' » (' . $pid . ') est arrêté alors que sa gestion automatique est activée. '
            . "Explique en 3 phrases au plus pourquoi il s'est probablement arrêté, d'après ces éléments, puis la chose à faire en premier. "
            . "Si les logs ne permettent pas de conclure, dis-le et propose de passer le log du plugin en debug.\n\n"
            . implode("\n", $facts) . ($logs !== '' ? "\n\nFin des logs :\n" . $logs : '');
        if (!config::byKey('sv_demon_ai', 'ollamaAgent', 1)) {
            return;
        }
        log::add('ollamaAgent', 'info', '[Veille] Démon ' . $pid . ' arrêté : analyse des logs demandée à l\'IA');
        $this->triggerAsyncRequest($prompt, '', 'Analyse de l\'arrêt du démon ' . $name, ['source' => 'veille']);
    }

    /** Fin des logs d'un plugin (lignes d'erreur et d'avertissement d'abord), secrets masqués ; ~6 Ko au plus */
    public static function daemonLogTail($pid) {
        $out = [];
        foreach ([$pid, $pid . '_daemon', $pid . '_deamon', $pid . 'd', $pid . '_dep', $pid . '_update'] as $name) {
            $file = class_exists('log') ? log::getPathToLog($name) : '';
            if ($file === '' || !is_file($file)) {
                continue;
            }
            $size = filesize($file);
            $fh = @fopen($file, 'r');
            if (!$fh) {
                continue;
            }
            fseek($fh, max(0, $size - 40000));
            $lines = array_filter(explode("\n", (string)stream_get_contents($fh)));
            fclose($fh);
            $err = array_values(array_filter($lines, function ($l) {
                return preg_match('/\b(ERROR|ERREUR|CRITICAL|WARNING|Traceback|Exception|Error|Errno|killed|Killed)\b/u', $l);
            }));
            $pick = array_merge(array_slice($err, -15), array_slice($lines, -15));
            $out[] = '[' . $name . "]\n" . implode("\n", array_unique($pick));
        }
        $txt = implode("\n\n", $out);
        if (class_exists('ollamaAgentData')) {
            $txt = ollamaAgentData::maskSecrets($txt);
        }
        return mb_strlen($txt) > 6000 ? mb_substr($txt, -6000) : $txt;
    }

    /** Pour les tests : liste imposée */
    public static function watchDaemonsSet($list) {
        self::$_daemonsKo = $list;
        self::$_daemonsKoAt = PHP_INT_MAX - 1000;
    }

    /**
     * Veille « Équation Jeedom » : la condition est évaluée par Jeedom lui-même (mêmes règles que les scénarios :
     * #[Objet][Équipement][Commande]#, ==, !=, >, <, &&, ||, matches, guillemets pour le texte, fonctions comme stateDuration…).
     * Retourne [vrai ?, résultat brut, erreur]
     */
    public static function watchEvaluate($expr) {
        $expr = trim((string)$expr);
        if ($expr === '') {
            return [false, '', 'condition vide'];
        }
        try {
            if (class_exists('jeedom') && method_exists('jeedom', 'fromHumanReadable')) {
                $expr = jeedom::fromHumanReadable($expr);
            }
            $res = jeedom::evaluateExpression($expr);
        } catch (Throwable $e) {
            return [false, '', $e->getMessage()];
        }
        $true = $res === true || (is_numeric($res) && (float)$res != 0) || (is_string($res) && in_array(mb_strtolower(trim($res)), ['true', 'vrai', 'on'], true));
        return [$true, is_bool($res) ? ($res ? 'vrai' : 'faux') : (string)$res, ''];
    }

    /** Lignes saisies (sv_list) ; tant que la liste n'a jamais été enregistrée, reprise des anciennes cartes */
    public function watchRows() {
        $raw = $this->getConfiguration('sv_list', null);
        if (is_string($raw) && trim($raw) !== '') {
            $raw = json_decode($raw, true);
        }
        if (is_array($raw)) {
            return array_values(array_filter($raw, 'is_array'));
        }
        $rows = [];
        foreach (['eau', 'alarme', 'frigo', 'basse', 'haute', 'muette', 'fin'] as $type) {
            if ($this->getConfiguration('sv_' . $type . '_on', 0) != 1) {
                continue;
            }
            if ($type == 'alarme') {
                $rows[] = ['on' => 1, 'type' => 'alarme'];
                continue;
            }
            foreach (preg_split('/[\r\n;,]+/', (string)$this->getConfiguration('sv_' . $type . '_cmds', '')) as $ref) {
                if (trim($ref) !== '') {
                    $rows[] = ['on' => 1, 'type' => $type == 'basse' ? 'inf' : $type, 'cmd' => trim($ref), 'seuil' => $this->getConfiguration('sv_' . $type . '_seuil', '')];
                }
            }
        }
        return $rows;
    }

    /** Veilles actives */
    public function watchList() {
        $l = [];
        foreach ($this->watchRows() as $r) {
            $w = self::watchFromRow($r);
            if ($w['on'] && (in_array($w['type'], ['alarme', 'demon', 'horsligne'], true) || trim($w['cmds']) !== '') && (!self::WATCH_DEFAULTS[$w['type']][4] || $w['seuil'] !== '')) {
                $l[] = $w;
            }
        }
        return $l;
    }

    /** Commandes écoutées par le démon pour les veilles */
    public function watchCmdIds() {
        $ids = [];
        foreach ($this->watchList() as $w) {
            if (empty($w['on'])) {
                continue;
            }
            foreach ($this->watchCmds($w) as $c) {
                $ids[(int)$c->getId()] = 1;
            }
        }
        foreach (['sv_presence', 'sv_alarm'] as $k) {
            preg_match_all('/#(\d+)#/', (string)$this->getConfiguration($k, ''), $m);
            foreach ($m[1] as $id) {
                $ids[(int)$id] = 1;
            }
        }
        return array_keys($ids);
    }

    private function watchCmds($w) {
        $out = [];
        if (($w['type'] ?? '') == 'equation') {
            // commandes citées dans l'équation (écoutées par le démon)
            $txt = (string)($w['cmds'] ?? '');
            preg_match_all('/#(\d+)#|#(\[[^#]+\])#/u', $txt, $m, PREG_SET_ORDER);
            foreach ($m as $x) {
                $c = self::cmdFromConfig($x[0]);
                if (is_object($c) && $c->getType() == 'info') {
                    $out[(int)$c->getId()] = $c;
                }
            }
            return array_values($out);
        }
        foreach (preg_split('/[\r\n;,]+/', (string)($w['cmds'] ?? '')) as $ref) {
            $c = self::cmdFromConfig(ltrim(trim($ref), '!')); // « ! » devant = capteur inversé (vaut 1 quand c'est fermé)
            if (is_object($c) && $c->getType() == 'info') {
                $out[] = $c;
            }
        }
        return $out;
    }

    /** Capteurs inversés d'une veille : « ! » devant la commande, et la case « Inversé » de la veille inverse tout */
    private function watchIsInv($w, $c) {
        $inv = false;
        foreach (preg_split('/[\r\n;,]+/', (string)($w['cmds'] ?? '')) as $ref) {
            $ref = trim($ref);
            if ($ref !== '' && $ref[0] === '!') {
                $x = self::cmdFromConfig(ltrim($ref, '!'));
                if (is_object($x) && $x->getId() == $c->getId()) {
                    $inv = true;
                    break;
                }
            }
        }
        return !empty($w['inv']) ? !$inv : $inv;
    }

    /** Types génériques à proposer selon la veille : portes et fenêtres, fuites, fumée */
    const WATCH_GENERIC = [
        'ouvrants' => ['OPENING', 'OPENING_WINDOW', 'GARAGE_STATE', 'BARRIER_STATE'],
        'fenetres' => ['OPENING_WINDOW'],
        'eau' => ['FLOOD', 'WATER_LEAK'],
        'alerte' => ['SMOKE'],
    ];

    /**
     * Commandes info typées (type générique) pour remplir une veille : [[human, inv]] ; les contacts zigbee
     * (logicalId « contact ») valent 1 quand c'est fermé : inversés d'office.
     */
    public static function watchGenericCmds($kind) {
        $types = self::WATCH_GENERIC[$kind] ?? self::WATCH_GENERIC['ouvrants'];
        $out = [];
        foreach ($types as $gt) {
            foreach ((array)cmd::byGenericType($gt) as $c) {
                if (!is_object($c) || $c->getType() != 'info') {
                    continue;
                }
                $eq = $c->getEqLogic();
                if (!is_object($eq) || !$eq->getIsEnable()) {
                    continue;
                }
                $out[$c->getId()] = ['cmd' => '#' . $c->getId() . '#', 'human' => $c->getHumanName(), 'inv' => $c->getLogicalId() === 'contact' ? 1 : 0];
            }
        }
        return array_values($out);
    }

    /** Présence : réglage de l'agent (« commande ; condition »), sinon l'agent Énergie ou Majordome ; null = inconnue */
    public function watchPresent() {
        $p = $this->enCondition('sv_presence');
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

    /** Alarme armée : commandes de l'agent, sinon celles de l'agent Vision (lecture seulement) ; null = inconnue */
    /** Tu es en train de rentrer, d'après l'agent Énergie (zone Approche, heure de retour donnée, fin d'absence) */
    public static function watchReturning() {
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if ($eq->agentType() == 'energie' && $eq->returnSoon()) {
                return true;
            }
        }
        return false;
    }

    public function watchAlarmArmed() {
        $cmds = $this->cmdList('sv_alarm');
        if (!empty($cmds)) {
            $read = false;
            foreach ($cmds as $c) {
                $v = $c->execCmd();
                if (ollamaAgentRules::truthy($v)) {
                    return true;
                }
                $read = $read || (string)$v !== '';
            }
            return $read ? false : null; // toutes illisibles (centrale muette) : inconnue, pas « pas armée »
        }
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if ($eq->agentType() == 'vision' && trim((string)$eq->getConfiguration('intr_armed', '')) !== '') {
                $vals = array_map(function ($c) {
                    return (string)$c->execCmd();
                }, $eq->cmdList('intr_armed'));
                return (!empty($vals) && count(array_filter($vals, 'strlen')) === 0) ? null : $eq->alarmArmed();
            }
        }
        return null;
    }

    /** Valeur lisible : 5,1 °C (virgule, 1 décimale, unité de la commande) */
    public static function watchFmt($v, $c = null) {
        if (!is_numeric($v)) {
            return (string)$v;
        }
        $u = ($c && $c->getUnite()) ? ' ' . $c->getUnite() : '';
        return str_replace('.', ',', (string)round((float)$v, 1)) . $u;
    }

    private static function watchCompare($v, $op, $seuil) {
        if (!is_numeric($v) || !is_numeric($seuil)) {
            return $op == '=' ? (string)$v === (string)$seuil : ($op == '!=' ? (string)$v !== (string)$seuil : false);
        }
        $v = (float)$v;
        $s = (float)$seuil;
        switch ($op) {
            case '=': return abs($v - $s) < 1e-9;
            case '!=': return abs($v - $s) >= 1e-9;
            case '>': return $v > $s;
            case '>=': return $v >= $s;
            case '<': return $v < $s;
            case '<=': return $v <= $s;
        }
        return false;
    }

    private static function watchDuration($sec) {
        $m = (int)round($sec / 60);
        return $m < 60 ? $m . ' min' : intdiv($m, 60) . ' h' . ($m % 60 ? sprintf('%02d', $m % 60) : '');
    }

    /**
     * Un passage : chaque veille, pour chaque commande. État gardé entre deux passages (depuis quand c'est vrai,
     * dernier message). Renvoie la liste des messages envoyés (pour les tests).
     */
    public function watchTick($now = null) {
        $now = $now ?? time();
        $key = 'sv_state_' . $this->getId();
        $state = self::cfgJson($key, '{}') ?: [];
        $present = null;
        $presentKnown = false;
        $sent = [];
        $hour = (int)date('G', $now);
        foreach ($this->watchList() as $i => $w) {
            if (empty($w['on'])) {
                continue;
            }
            $type = (string)($w['type'] ?? 'sup');
            $def = self::WATCH_TYPES[$type] ?? self::WATCH_TYPES['sup'];
            // « seulement si » : toujours / absent / nuit (22h-7h)
            $only = (string)($w['seulement'] ?? 'toujours');
            if ($only == 'absent' || $type == 'alarme') {
                if (!$presentKnown) {
                    $present = $this->watchPresent();
                    $presentKnown = true;
                }
            }
            $gate = $only == 'toujours' || ($only == 'absent' && $present === false) || ($only == 'nuit' && ($hour >= 22 || $hour < 7));
            $op = (string)($w['op'] ?? $def[1]);
            $seuil = trim((string)($w['seuil'] ?? $def[2])) !== '' ? (string)$w['seuil'] : $def[2];
            $dur = max(0, (int)($w['duree'] ?? $def[3])) * 60;
            $repeat = max(0, (int)($w['repeter'] ?? 0)) * 60;
            if ($type == 'demon') {
                // démons des plugins (gestion automatique activée) : un message s'il reste arrêté, un autre quand il repart
                $ko = self::watchDaemonsKo($now, (string)$w['cmds']);
                $known = [];
                foreach (array_keys($state) as $k) {
                    if (strpos($k, 'demon:') === 0) {
                        $known[] = substr($k, 6);
                    }
                }
                foreach (array_unique(array_merge(array_keys($ko), $known)) as $pid) {
                    $sk = 'demon:' . $pid;
                    $st = $state[$sk] ?? ['since' => 0, 'sent' => 0];
                    if (isset($ko[$pid])) {
                        $st['name'] = $ko[$pid];
                        if (!$st['since']) {
                            $st['since'] = $now;
                        }
                        if (!$st['sent'] && $gate && $now - (int)$st['since'] >= $dur) {
                            $tpl = $w['message'] !== '' ? $w['message'] : $def[4];
                            $msg = strtr($tpl, ['{nom}' => $st['name'], '{duree}' => self::watchDuration(max(60, $now - (int)$st['since'])), '{valeur}' => 'arrêté', '{seuil}' => '', '{machine}' => '', '{programme}' => '']);
                            $this->watchSend($msg, false);
                            $sent[] = $msg;
                            $st['sent'] = $now;
                            $this->daemonDiagnose($pid, $st['name']); // pourquoi : l'IA lit les logs (en arrière-plan)
                        }
                        $state[$sk] = $st;
                    } else {
                        if (!empty($st['sent'])) {
                            $msg = '✅ Démon ' . ($st['name'] ?? $pid) . ' reparti.';
                            $this->watchSend($msg, false);
                            $sent[] = $msg;
                        }
                        unset($state[$sk]);
                    }
                }
                continue;
            }
            if ($type == 'horsligne') {
                foreach ($this->watchOfflineTick($w, $state, $now, $i) as $msg) {
                    $sent[] = $msg;
                }
                continue;
            }
            if ($type == 'depart' || $type == 'soir') {
                $msg = $this->watchListTick($w, $def, $state, $now, $i);
                if ($msg !== null) {
                    $sent[] = $msg;
                }
                continue;
            }
            $targets = in_array($type, ['alarme', 'equation'], true) ? [null] : $this->watchCmds($w);
            foreach ($targets as $c) {
                $sk = $type == 'equation' ? 'equation:' . md5((string)$w['cmds']) : $type . ':' . ($c ? $c->getId() : 'alarme') . ':' . $seuil;
                $st = $state[$sk] ?? ['since' => 0, 'sent' => 0, 'high' => 0];
                $val = $c ? $c->execCmd() : '';
                if ($c && in_array($type, self::WATCH_INVERTIBLE, true) && $this->watchIsInv($w, $c)) {
                    $val = ollamaAgentRules::truthy($val) ? 0 : 1; // capteur qui vaut 1 quand c'est fermé
                }
                $eqErr = '';
                if ($type == 'equation') {
                    list($eqTrue, $val, $eqErr) = self::watchEvaluate($w['cmds']);
                    if ($eqErr !== '') {
                        log::add('ollamaAgent', 'warning', '[Veille] « ' . $w['nom'] . ' » : équation invalide (' . $eqErr . ')');
                        continue;
                    }
                    if (!array_key_exists('seen', $st)) {
                        // premier passage : déjà vraie = point de départ, pas de notification
                        $st['seen'] = 1;
                        if ($eqTrue) {
                            $st['since'] = $now;
                            $st['sent'] = $now;
                        }
                        $state[$sk] = $st;
                        continue;
                    }
                }
                $name = $c ? self::watchName($w, $c) : ($type == 'equation' ? (string)$w['nom'] : '');
                if ($type == 'alarme') {
                    $armed = $this->watchAlarmArmed();
                    // désarmée à distance parce que tu rentres (zone Approche, « je rentre à… ») : pas d'alerte
                    $true = $present === false && $armed === false && !self::watchReturning();
                    if ($present === null || $armed === null) {
                        // réglage manquant ou commande introuvable : la veille ne peut rien voir, on le dit (1 fois par heure)
                        $wk = 'sv_warn_' . $this->getId();
                        if ($now - (int)config::byKey($wk, 'ollamaAgent', 0) >= 3600) {
                            config::save($wk, $now, 'ollamaAgent');
                            log::add('ollamaAgent', 'warning', '[Veille] « Absent, alarme pas armée » ne peut pas fonctionner : '
                                . ($present === null ? 'présence inconnue (règle « Tu es là si », ex. #[Famille][GEO][Présence]# ; =1) ' : '')
                                . ($armed === null ? 'alarme inconnue (règle « Alarme armée si »)' : ''));
                        }
                    }
                    if ($present !== false) {
                        config::remove('sv_absent_' . $this->getId(), 'ollamaAgent'); // de retour : le compteur d'absence repart de zéro
                    }
                } elseif ($type == 'muette') {
                    $vd = strtotime((string)$c->getValueDate());
                    $true = $vd !== false && $now - $vd >= $dur;
                } elseif ($type == 'equation') {
                    $true = $eqTrue;
                } elseif ($type == 'fin' && !is_numeric($val)) {
                    // commande texte (État machine…) : notification au passage à « Terminé », et seulement là
                    $isEnd = (bool)preg_match('/termin/iu', (string)$val);
                    if ($isEnd && array_key_exists('last', $st) && (string)$st['last'] !== (string)$val) {
                        $st['high'] = 1;
                    }
                    $st['last'] = (string)$val;
                    $true = !empty($st['high']) && $isEnd;
                } elseif ($type == 'fin') {
                    // fin de cycle hOn (valeur numérique) : la machine tournait, puis elle a fini
                    list($running, $ended) = self::honCycle($c, $val);
                    if ($running) {
                        $st['high'] = 1;
                    }
                    $true = !empty($st['high']) && $ended;
                } elseif ($type == 'ouvert' || $type == 'alerte') {
                    $true = ollamaAgentRules::truthy($val);
                } elseif ($type == 'chauffe') {
                    $true = ollamaAgentRules::truthy($val) && self::heatRunning() && !isset(self::watchOfflineIds()[(int)$c->getEqLogic()->getId()]);
                } else {
                    $true = self::watchCompare($val, $op, $seuil);
                }
                $true = $true && $gate;
                if (!$true) {
                    if (!empty($st['sent']) && !empty($w['retour']) && $type != 'fin') {
                        $msg = '👍 Retour à la normale : ' . ($name !== '' ? $name . ' (' . $val . ')' : ($def[0]));
                        $this->watchSend($msg, false);
                        $sent[] = $msg;
                    }
                    $st = ['since' => 0, 'sent' => 0, 'high' => $type == 'fin' ? (int)($st['high'] ?? 0) : 0] + (array_key_exists('last', $st) ? ['last' => $st['last']] : []) + (array_key_exists('seen', $st) ? ['seen' => 1] : []);
                    $state[$sk] = $st;
                    continue;
                }
                if (empty($st['since'])) {
                    $st['since'] = $now;
                }
                $elapsed = $type == 'muette' ? $now - (int)strtotime((string)$c->getValueDate()) : ($type == 'alarme' ? $this->watchAbsentFor($now) : $now - $st['since']);
                // alarme : absent depuis la durée ET désarmée depuis la durée (désarmée à distance juste avant de rentrer : pas d'alerte)
                $ready = $type == 'muette' ? $elapsed >= $dur : ($type == 'alarme' ? $elapsed >= $dur && $now - $st['since'] >= $dur : $now - $st['since'] >= $dur);
                if ($ready && (empty($st['sent']) || ($repeat > 0 && $now - $st['sent'] >= $repeat))) {
                    $tpl = trim((string)($w['message'] ?? '')) !== '' ? (string)$w['message'] : $def[4];
                    $prog = '';
                    if ($c && $type == 'fin') {
                        $pc = $c->getEqLogic()->getCmd('info', 'prCodeTranslated');
                        $prog = is_object($pc) && trim((string)$pc->execCmd()) !== '' ? ' (' . trim((string)$pc->execCmd()) . ')' : '';
                    }
                    $msg = strtr($tpl, ['{machine}' => $c ? $c->getEqLogic()->getName() : '', '{programme}' => $prog, '{nom}' => $name, '{valeur}' => self::watchFmt($val, $c),
                        '{duree}' => self::watchDuration(max($elapsed, $dur)), '{seuil}' => is_numeric($seuil) ? self::watchFmt($seuil, $c) : $seuil]);
                    $this->watchSend($msg, !empty($w['annonce']) || $def[5]);
                    $this->journal('Veille « ' . ($w['nom'] ?? $def[0]) . ' » : ' . $msg);
                    $sent[] = $msg;
                    $st['sent'] = $now;
                    if ($type == 'fin') {
                        $st['high'] = 0;
                    }
                }
                $state[$sk] = $st;
            }
        }
        self::cfgSave($key, json_encode($state));
        return $sent;
    }

    /**
     * « Équipement hors ligne » : une fois par jour, à 9 h, d'après le contrôle de santé de la nuit. Seulement ce qui ne
     * communique plus depuis la durée choisie (12 h par défaut, vraie coupure : pas un module 230 V qui se tait parce
     * que rien ne change). Chaque équipement n'est signalé qu'une fois par coupure. Familles dans le seuil, exclusions dans la commande.
     */
    private function watchOfflineTick($w, &$state, $now, $i = 0) {
        $sk = 'horsligne:' . $i;
        $st = $state[$sk] ?? [];
        if ((int)date('G', $now) < 9 || ($st['_day'] ?? '') === date('Y-m-d', $now)) {
            return [];
        }
        $fam = array_filter(preg_split('/[\s,.;\/]+/', mb_strtolower((string)$w['seuil']))); // « , » devient « . » dans le seuil (nombres)
        $skip = array_filter(array_map('trim', preg_split('/[\r\n;,]+/', mb_strtolower((string)$w['cmds']))));
        $min = max(720, (int)$w['duree']) * 60; // jamais moins de 12 h : une vraie coupure
        $down = [];
        $flaky = [];
        foreach (self::watchOfflineIds() as $id => $e) {
            if (!empty($fam) && !in_array($e['cat'], $fam, true) && empty($e['instable'])) {
                continue;
            }
            $n = mb_strtolower($e['name']);
            foreach ($skip as $x) {
                if ($x === (string)$id || ($x !== '' && mb_strpos($n, $x) !== false)) {
                    continue 2;
                }
            }
            if ($e['cat'] === 'instable') {
                $flaky[$id] = $e; // répond en ce moment, mais coupe souvent
                continue;
            }
            $down[$id] = $e;
        }
        $new = [];
        $newFlaky = [];
        $keep = ['_day' => date('Y-m-d', $now)];
        foreach ($flaky as $id => $e) {
            if (empty($st['i' . $id])) {
                $newFlaky[] = $e['name'];
            }
            $keep['i' . $id] = 1; // signalé une fois, tant qu'il reste instable
        }
        foreach ($down as $id => $e) {
            $since = (int)($e['ts'] ?? 0) > 0 ? (int)$e['ts'] : (int)($st[$id]['since'] ?? $now); // dernière communication, sinon vu hors ligne depuis
            $told = !empty($st[$id]['told']);
            if (!$told && $now - $since >= $min) {
                $new[] = $e['name'];
                $told = true;
            }
            $keep[$id] = ['since' => $since, 'told' => $told ? 1 : 0];
        }
        $state[$sk] = $keep; // revenu en ligne : oublié, il pourra être signalé à la prochaine coupure
        if (empty($new) && empty($newFlaky)) {
            return [];
        }
        $parts = [];
        if (!empty($new)) {
            $tpl = trim((string)($w['message'] ?? '')) !== '' ? (string)$w['message'] : self::WATCH_TYPES['horsligne'][4];
            $parts[] = strtr($tpl, ['{liste}' => self::watchPretty($new), '{nom}' => (string)$w['nom']]);
        }
        if (!empty($newFlaky)) {
            $parts[] = "〰️ Coupe souvent (3 fois ou plus en 48 h), je ne me fie plus à lui :\n" . self::watchPretty($newFlaky);
        }
        $msg = implode("\n\n", $parts);
        $this->watchSend($msg, false);
        $this->journal('Veille « ' . $w['nom'] . ' » : ' . $msg);
        return [$msg];
    }

    /**
     * Liste lisible par tout le monde : regroupée par pièce, une ligne par pièce, sans les noms techniques
     * (« 0x0c43… » devient « 1 module sans nom »). $names : noms Jeedom « [Pièce][Équipement] ».
     */
    public static function watchPretty($names) {
        $rooms = [];
        $unnamed = 0;
        foreach ($names as $n) {
            $p = explode('][', trim((string)$n, '[]'));
            $eq = trim((string)end($p));
            $room = count($p) > 1 ? trim((string)$p[count($p) - 2]) : '';
            if (preg_match('/^0x[0-9a-f]{6,}$/i', $eq)) {
                $unnamed++;
                continue;
            }
            $rooms[in_array(mb_strtolower($room), ['', 'aucun', 'none'], true) ? '' : $room][] = $eq;
        }
        $lines = [];
        foreach ($rooms as $room => $eqs) {
            $lines[] = '• ' . ($room !== '' ? $room . ' : ' : '') . implode(', ', $eqs);
        }
        if ($unnamed) {
            $lines[] = '• ' . $unnamed . ' module' . ($unnamed > 1 ? 's' : '') . ' sans nom';
        }
        return implode("\n", $lines);
    }


    /** Nom court d'un capteur dans une liste : « Fenêtre (Chambre Papa) » */
    private static function watchShort($c) {
        $eq = $c->getEqLogic();
        $obj = is_object($eq) && method_exists($eq, 'getObject') ? $eq->getObject() : null;
        return $eq->getName() . (is_object($obj) ? ' (' . $obj->getName() . ')' : '');
    }

    /** Équipements hors ligne d'après le dernier contrôle de santé (en cache) : [eqLogicId => famille] */
    public static function watchOfflineIds() {
        $h = json_decode((string)cache::byKey('ollamaAgent::health')->getValue(''), true);
        $out = [];
        // modules radio revus toutes les 10 min : plus frais que le contrôle de 3 h (null = pas encore fait)
        $radio = config::byKey('radio_off', 'ollamaAgent', '') === '' ? null : (self::cfgJson('radio_off', '{}') ?: []);
        foreach ((array)($h['categories'] ?? []) as $cat => $c) {
            if ($radio !== null && in_array($cat, ['zigbee', 'zwave', 'bluetooth'], true)) {
                continue;
            }
            foreach ((array)($c['hs'] ?? []) as $e) {
                $out[(int)$e['id']] = ['cat' => $cat, 'name' => (string)$e['name'], 'ts' => (int)($e['ts'] ?? 0)];
            }
        }
        foreach ((array)$radio as $id => $e) {
            $out[(int)$id] = $e;
        }
        // coupe souvent (3 fois ou plus en 48 h) : considéré muet même s'il répond en ce moment
        foreach (self::radioUnstable() as $id => $n) {
            if (!isset($out[$id])) {
                $eq = eqLogic::byId($id);
                if (is_object($eq)) {
                    $out[$id] = ['cat' => 'instable', 'name' => $eq->getHumanName(), 'ts' => 0, 'instable' => $n];
                }
            } else {
                $out[$id]['instable'] = $n;
            }
        }
        return $out;
    }

    /** Ce qui est ouvert dans une veille (case « Inversé » prise en compte) ; un capteur hors ligne est cité « (capteur muet) » */
    private function watchOpenNames($w) {
        $open = [];
        $off = self::watchOfflineIds();
        foreach ($this->watchCmds($w) as $c) {
            if (isset($off[(int)$c->getEqLogic()->getId()])) {
                $o = $off[(int)$c->getEqLogic()->getId()];
                $open[] = self::watchShort($c) . ($o['cat'] === 'instable' ? ' (capteur instable)' : ' (ne répond plus)'); // sa valeur n'est plus sûre
                continue;
            }
            $v = ollamaAgentRules::truthy($c->execCmd());
            if ($this->watchIsInv($w, $c) ? !$v : $v) {
                $open[] = self::watchShort($c);
            }
        }
        return $open;
    }

    /**
     * « Ouvert à mon départ » (une fois par départ, après la durée) et « Ouvert le soir » (une fois par soir, à l'heure dite) :
     * un seul message avec la liste, et seulement s'il reste quelque chose d'ouvert.
     */
    private function watchListTick($w, $def, &$state, $now, $i = 0) {
        // clé par place dans la liste, pas par capteurs : modifier la veille (cocher « Inversé », ajouter un capteur) ne relance pas le message
        $sk = $w['type'] . ':' . $i;
        $st = $state[$sk] ?? [];
        $due = false;
        if ($w['type'] == 'depart') {
            $present = $this->watchPresent();
            if ($present !== false) {
                unset($state[$sk]); // de retour (ou présence inconnue) : prêt pour le prochain départ
                return null;
            }
            $due = empty($st['done']) && $this->watchAbsentFor($now) >= max(0, (int)$w['duree']) * 60;
        } else {
            $at = preg_match('/^(\d{1,2})[:h]?(\d{2})?$/', trim((string)$w['seuil']), $m) ? sprintf('%02d%02d', (int)$m[1], (int)($m[2] ?? 0)) : '2300';
            $due = date('Hi', $now) >= $at && ($st['day'] ?? '') !== date('Y-m-d', $now);
        }
        if (!$due) {
            return null;
        }
        $state[$sk] = $w['type'] == 'depart' ? ['done' => 1] : ['day' => date('Y-m-d', $now)];
        $open = $this->watchOpenNames($w);
        if (empty($open)) {
            return null; // tout est fermé : rien à dire
        }
        $tpl = trim((string)($w['message'] ?? '')) !== '' ? (string)$w['message'] : $def[4];
        $msg = strtr($tpl, ['{liste}' => implode(', ', $open), '{nom}' => (string)$w['nom']]);
        $this->watchSend($msg, false);
        $this->journal('Veille « ' . $w['nom'] . ' » : ' . $msg);
        return $msg;
    }

    /** Nom dans le message : le nom donné à la veille, sinon « équipement commande » */
    private static function watchName($w, $c) {
        $t = self::WATCH_TYPES[$w['type']][0] ?? '';
        $many = count(array_filter(preg_split('/[\r\n;,]+/', (string)($w['cmds'] ?? '')), 'trim')) > 1;
        if (in_array($w['type'], ['chauffe', 'alerte', 'ouvert'], true) && ($many || ($w['nom'] ?? '') === '' || $w['nom'] === $t)) {
            return self::watchShort($c); // plusieurs capteurs dans la veille : celui qui est concerné, « Fenêtre (Chambre Papa) »
        }
        return ($w['nom'] ?? '') !== '' && $w['nom'] !== $t ? $w['nom'] : $c->getEqLogic()->getName() . ' ' . $c->getName();
    }

    /**
     * Commande du plugin hOn → [en marche, terminé]. Mode machine (machMode) : 2 à 6 = en marche, 7 = terminé ;
     * Phase programme (prPhase) ou Temps restant : plus de 0 = en marche, 0 = fini ; État machine (texte) : « Terminé / Fin » = fini.
     */
    public static function honCycle($c, $val) {
        $lid = is_object($c) ? (string)$c->getLogicalId() : '';
        // commandes texte (État machine, Mode machine ou Phase traduits en français) : lues par leur texte
        if (!is_numeric($val)) {
            $t = mb_strtolower(trim((string)$val));
            if ($t === '' || preg_match('/hors ligne|d[ée]connect|offline|indisponible|inconnu/u', $t)) {
                return [false, false]; // machine injoignable : ni en marche, ni finie
            }
            $done = (bool)preg_match('/termin|fin\b|fini|prêt|pret|arr[eê]t|veille|[ée]teint|repos|inactif|\\bidle\\b|\\bready\\b|\\bend\\b/u', $t);
            return [!$done, $done];
        }
        $v = (int)$val;
        if ($lid == 'machMode') {
            return [$v >= 2 && $v <= 6, $v === 7 || $v === 1];
        }
        return [$v > 0, $v === 0];
    }

    /** Depuis combien de secondes tu es parti (présence de l'agent Énergie / Majordome), sinon depuis le premier passage « absent » */
    private function watchAbsentFor($now) {
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if (in_array($eq->agentType(), ['energie', 'majordome'], true) && trim((string)$eq->getConfiguration('en_presence', '')) !== '') {
                $v = $eq->presenceVars();
                $m = (int)($v['depuis_depart'][0] ?? 0);
                if ($m > 0 && $m < 9999) {
                    return $m * 60;
                }
            }
        }
        $k = 'sv_absent_' . $this->getId();
        $t = (int)config::byKey($k, 'ollamaAgent', 0);
        if ($t == 0) {
            config::save($k, $now, 'ollamaAgent');
            return 0;
        }
        return $now - $t;
    }

    /** Message de veille : WhatsApp (commande d'envoi de l'agent) ; urgent et tu es là : annonce sur l'enceinte en plus */
    private function watchSend($msg, $announce) {
        $cmd = self::cmdFromConfig($this->getConfiguration('notify_cmd', ''));
        if (is_object($cmd) && $cmd->getType() == 'action') {
            try {
                $isWa = $cmd->getEqLogic()->getEqType_name() == 'jeewhatsapp';
                $cmd->execCmd($isWa ? ['title' => '', 'message' => $msg] : ['title' => $this->getName(), 'message' => $msg]);
            } catch (Throwable $e) {
                log::add('ollamaAgent', 'warning', '[Veille] Envoi : ' . $e->getMessage());
            }
        } else {
            log::add('ollamaAgent', 'warning', '[Veille] Pas de commande d\'envoi sur l\'agent ' . $this->getName() . ' : ' . $msg);
        }
        if ($announce && $this->watchPresent() === true) {
            $spk = self::cmdFromConfig($this->getConfiguration('sv_speaker_cmd', ''));
            if (is_object($spk) && $spk->getType() == 'action' && ollamaAgentData::safetyReason($spk) === null) {
                try {
                    self::speak($spk, preg_replace('/[^\p{L}\p{N}\s,.:;!?\'°%-]/u', '', $msg), $this->getConfiguration('sv_speaker_volume', ''));
                } catch (Throwable $e) {
                    log::add('ollamaAgent', 'warning', '[Veille] Annonce : ' . $e->getMessage());
                }
            }
        }
    }

    /** Bouton Tester d'une veille : envoie le message tel qu'il partirait, avec les valeurs actuelles */
    public function watchTest($w) {
        $type = (string)($w['type'] ?? 'sup');
        $def = self::WATCH_TYPES[$type] ?? self::WATCH_TYPES['sup'];
        $tpl = trim((string)($w['message'] ?? '')) !== '' ? (string)$w['message'] : $def[4];
        if ($type == 'demon') {
            $ko = self::watchDaemonsKo(time(), (string)$w['cmds']);
            $msg = '🧪 Test — voici le message que tu recevras : « ' . strtr($tpl, ['{nom}' => 'Zigbee', '{duree}' => '', '{valeur}' => 'arrêté', '{seuil}' => '', '{machine}' => '', '{programme}' => '']) . ' » (contrôle toutes les heures) En ce moment : '
                . (empty($ko) ? 'tous les démons tournent.' : 'arrêté(s) : ' . implode(', ', $ko) . '.');
            $this->watchSend($msg, false);
            return $msg;
        }
        if ($type == 'equation') {
            list($ok, $res, $err) = self::watchEvaluate($w['cmds']);
            if ($err !== '') {
                return 'Équation invalide : ' . $err;
            }
            $msg = '🧪 ' . strtr($tpl, ['{nom}' => (string)$w['nom'], '{valeur}' => $res, '{machine}' => '', '{programme}' => '', '{duree}' => self::watchDuration(max(60, (int)$w['duree'] * 60)), '{seuil}' => ''])
                . ' (condition ' . ($ok ? 'VRAIE' : 'fausse') . ' maintenant, résultat : ' . $res . ')';
            $this->watchSend($msg, false);
            return $msg;
        }
        if ($type == 'alarme') {
            $present = $this->watchPresent();
            $armed = $this->watchAlarmArmed();
            $msg = '🧪 Test — voici le message que tu recevras : « ' . strtr($tpl, ['{duree}' => self::watchDuration(max(60, (int)($w['duree'] ?? $def[3]) * 60))]) . ' » En ce moment : '
                . ($present === null ? 'présence INCONNUE (règle « Tu es là si » vide ou commande introuvable)' : ($present ? 'tu es là' : 'tu es absent'))
                . ', alarme ' . ($armed === null ? 'INCONNUE (règle « Alarme armée si »)' : ($armed ? 'armée' : 'pas armée'))
                . ($present === false && $armed === false ? ' → alerte quand l\'absence aura duré ' . (int)($w['duree'] ?? $def[3]) . ' min.' : ($present === null || $armed === null ? ' → la veille ne peut pas fonctionner.' : ' → pas d\'alerte.'));
            $this->watchSend($msg, false);
            return $msg;
        }
        if ($type == 'horsligne') {
            if (!is_array(json_decode((string)cache::byKey('ollamaAgent::health')->getValue(''), true))) {
                self::refreshHealth();
            }
            $l = array_column(self::watchOfflineIds(), 'name');
            $msg = empty($l) ? '🧪 Tout répond, rien à signaler.'
                : '🧪 Au dernier contrôle, ' . count($l) . ' appareil' . (count($l) > 1 ? 's ne répondaient' : ' ne répondait') . " pas :\n" . self::watchPretty($l)
                    . "\n(contrôle chaque jour à 9 h : seuls ceux muets depuis plus de 12 h te seront signalés, une fois par coupure)";
            $this->watchSend($msg, false);
            return $msg;
        }
        if (in_array($type, ['depart', 'soir', 'chauffe', 'ouvert'], true)) {
            // test des portes et fenêtres : ce qui est ouvert maintenant (pour vérifier la case « Inversé »)
            $w = self::watchFromRow($w);
            if (empty($this->watchCmds($w))) {
                return 'Choisis au moins une commande.';
            }
            $open = $this->watchOpenNames($w);
            $msg = '🧪 En ce moment, ' . (empty($open) ? 'tout est fermé.' : 'ouvert : ' . implode(', ', $open) . '.')
                . ' Si c\'est à l\'envers, coche ou décoche « Inversé ».';
            $this->watchSend($msg, false);
            return $msg;
        }
        $cmds = $type == 'alarme' ? [null] : $this->watchCmds($w);
        if (empty($cmds)) {
            return 'Choisis au moins une commande.';
        }
        $out = [];
        foreach ($cmds as $c) {
            $val = $c ? $c->execCmd() : '';
            $seuil = (string)($w['seuil'] ?? $def[2]);
            $msg = strtr($tpl, ['{machine}' => $c ? $c->getEqLogic()->getName() : '', '{programme}' => '', '{nom}' => $c ? self::watchName($w, $c) : '', '{valeur}' => self::watchFmt($val, $c),
                '{duree}' => self::watchDuration(max(60, (int)($w['duree'] ?? $def[3]) * 60)), '{seuil}' => is_numeric($seuil) ? self::watchFmt($seuil, $c) : $seuil]);
            // ce que dit la veille en ce moment, en clair
            $now = '';
            if (in_array($type, ['frigo', 'haute', 'sup', 'inf', 'eau'], true) && $c) {
                $alert = self::watchCompare($val, (string)($w['op'] ?? $def[1]), $seuil);
                $now = 'En ce moment : ' . self::watchFmt($val, $c) . ($alert ? ' → condition remplie, alerte si ça dure.' : ' → tout va bien, pas d\'alerte.');
            } elseif ($type == 'ouvert' && $c) {
                $now = 'En ce moment : ' . (ollamaAgentRules::truthy($val) ? 'ouvert / allumé.' : 'fermé / éteint, pas d\'alerte.');
            } elseif ($type == 'muette' && $c) {
                $now = 'Dernière nouvelle il y a ' . self::watchDuration(max(60, time() - (int)strtotime((string)$c->getValueDate()))) . '.';
            }
            $msg = '🧪 Test — voici le message que tu recevras : « ' . $msg . ' »' . ($now !== '' ? ' ' . $now : '');
            $this->watchSend($msg, !empty($w['annonce']) || $def[5]);
            $out[] = $msg;
        }
        return implode("\n", $out);
    }
}
