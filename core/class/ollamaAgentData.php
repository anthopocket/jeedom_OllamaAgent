<?php
/* Lecture avancée des données Jeedom pour l'agent : statistiques, regroupements, durées d'état,
 * résumés des pièces, contrôles avant lecture/exécution et masquage des secrets.
 * Classe statique uniquement (aucune propriété). */

class ollamaAgentData {

    /* ============================================================
     * Secrets : jamais envoyés au modèle ni écrits dans les logs
     * ============================================================ */

    const SECRET_WORDS = 'apikey|api_key|api-key|apiKey|clef|cle|key|token|access_token|refresh_token|accesstoken|refreshtoken|client_secret|clientsecret|secret|password|passwd|pass|pwd|mot_de_passe|motdepasse|jeton|cle_api';

    /** Le nom d'une commande ou d'une clé désigne-t-il un secret ? */
    public static function isSecretName($name) {
        $n = strtolower(preg_replace('/[\s\-]+/', '_', (string)$name));
        return (bool)preg_match('/(^|_)(' . self::SECRET_WORDS . ')(_|$)/', $n);
    }

    /** Remplace les secrets d'un texte par *** (clé=valeur, JSON, Bearer, JWT, identifiants dans une URL, longues clés) */
    /** Valeurs secrètes connues de ce Jeedom (clés API du core et des plugins, jeton Claude), retirées partout */
    private static $knownSecrets = null;

    public static function knownSecrets() {
        if (self::$knownSecrets !== null) {
            return self::$knownSecrets;
        }
        $list = [];
        try {
            if (class_exists('config')) {
                foreach (['api', 'apipro', 'apimarket', 'market::password', 'market::apikey'] as $k) {
                    $list[] = (string)config::byKey($k, 'core', '');
                }
                $list[] = (string)config::byKey('claude_token', 'ollamaAgent', '');
            }
            if (class_exists('jeedom') && method_exists('jeedom', 'getApiKey') && class_exists('plugin')) {
                foreach ((array)plugin::listPlugin(true) as $pl) {
                    $list[] = (string)jeedom::getApiKey($pl->getId());
                }
            }
        } catch (Throwable $e) {
        }
        self::$knownSecrets = array_values(array_unique(array_filter($list, function ($v) {
            return strlen(trim($v)) >= 8;
        })));
        return self::$knownSecrets;
    }

    public static function maskSecrets($text) {
        $t = (string)$text;
        if ($t === '') {
            return $t;
        }
        // valeurs exactes des clés de ce Jeedom
        foreach (self::knownSecrets() as $sec) {
            $t = str_replace($sec, '***', $t);
        }
        // paramètre d'URL key=, apikey=, api=, token=, jeton=, sig=, signature=
        $t = preg_replace('/([?&](?:key|apikey|api|api_key|token|access_token|jeton|sig|signature|auth|code)=)[^&\s"\'<>]+/i', '$1***', $t);
        // clés d'API connues par leur préfixe (Anthropic, OpenAI, GitHub, Google, Slack…)
        $t = preg_replace('/\b(?:sk-[A-Za-z0-9_\-]{16,}|sk-ant-[A-Za-z0-9_\-]{16,}|gh[pousr]_[A-Za-z0-9]{20,}|AIza[0-9A-Za-z_\-]{20,}|xox[abprs]-[A-Za-z0-9\-]{10,})\b/', '***', $t);
        $w = self::SECRET_WORDS;
        // "token":"xxx" / 'token' => 'xxx'
        $t = preg_replace('/(["\']?\b(?:' . $w . ')\b["\']?\s*(?::|=>)\s*["\'])[^"\']+(["\'])/i', '$1***$2', $t);
        // token=xxx / password: xxx
        $t = preg_replace('/(\b(?:' . $w . ')\b\s*[=:]\s*)(?!\*\*\*)[^\s,;&"\'<>]+/i', '$1***', $t);
        // en-tête Bearer
        $t = preg_replace('/\b(Bearer|Basic)\s+[A-Za-z0-9\-._~+\/]{8,}=*/i', '$1 ***', $t);
        // jeton JWT
        $t = preg_replace('/\beyJ[A-Za-z0-9_\-]{8,}\.[A-Za-z0-9_\-]{8,}\.[A-Za-z0-9_\-]{8,}\b/', '***', $t);
        // identifiants dans une URL : http://user:pass@hote
        $t = preg_replace('#(\b[a-z][a-z0-9+.\-]*://)[^/\s:@]+:[^/\s@]+@#i', '$1***:***@', $t);
        // longue chaîne aléatoire (clé d'API) : 32 caractères ou plus, lettres ET chiffres
        $t = preg_replace_callback('/\b[A-Za-z0-9_\-]{32,}\b/', function ($m) {
            return (preg_match('/[0-9]/', $m[0]) && preg_match('/[A-Za-z]/', $m[0])) ? '***' : $m[0];
        }, $t);
        return $t;
    }

    /* ============================================================
     * Contrôles avant lecture ou exécution
     * ============================================================ */

    /** null si la commande est utilisable, sinon la raison (plugin désactivé, équipement désactivé…) */
    /* ---------- Sûreté de la maison : aucune IA n'y touche, jamais ---------- */

    /** Plugins de sûreté : alarme, caméras, interphone (ouverture de porte), modes de la maison, accès à distance */
    const SAFETY_PLUGINS = ['risco', 'frigate', 'camera', 'hikinterphone', 'mode', 'alarm', 'openvpn', 'networks', 'sshmanager'];
    /** Types génériques de sûreté (début du nom) */
    const SAFETY_GENERIC = ['ALARM_', 'LOCK_', 'SIREN_', 'CAMERA_', 'GB_', 'BARRIER_', 'GARAGE_', 'MODE_', 'PRESENCE', 'SMOKE', 'FLOOD', 'GAS', 'SABOTAGE'];
    /** Mots dans le nom (pièce, équipement ou commande) */
    const SAFETY_WORDS = 'alarme|alarm|sirene|serrure|verrou|gache|portail|porte de garage|garage door|camera|interphone|portier|securite|surete|intrusion|detecteur|detection|armement|armer|desarmer|mode maison|vpn|ssh';

    /** Raison pour laquelle cette commande touche à la sûreté de la maison, ou null */
    public static function safetyReason($cmd) {
        if (!is_object($cmd)) {
            return null;
        }
        $eq = $cmd->getEqLogic();
        $plugin = is_object($eq) ? strtolower((string)$eq->getEqType_name()) : '';
        if (in_array($plugin, self::SAFETY_PLUGINS, true)) {
            return 'plugin ' . $plugin . ' (sûreté de la maison)';
        }
        $gt = strtoupper((string)$cmd->getGeneric_type());
        foreach (self::SAFETY_GENERIC as $g) {
            if ($gt !== '' && strpos($gt, $g) === 0) {
                return 'type ' . $gt . ' (sûreté de la maison)';
            }
        }
        $name = self::foldText((is_object($eq) ? $eq->getHumanName() : '') . ' ' . $cmd->getName());
        if (preg_match('/\b(' . self::SAFETY_WORDS . ')/u', $name, $m)) {
            return '« ' . $m[1] . ' » (sûreté de la maison)';
        }
        // liste perso (configuration du plugin) : ID de commandes, d'équipements ou mots
        foreach (preg_split('/[,;\n]+/', (string)config::byKey('safety_extra', 'ollamaAgent', '')) as $x) {
            $x = trim($x);
            if ($x === '') {
                continue;
            }
            $id = trim($x, '#');
            if (ctype_digit($id) && ((string)$cmd->getId() === $id || (is_object($eq) && (string)$eq->getId() === $id))) {
                return 'liste de sûreté perso (#' . $id . '#)';
            }
            if (!ctype_digit($id) && strpos($name, self::foldText($x)) !== false) {
                return 'liste de sûreté perso (« ' . $x . ' »)';
            }
        }
        return null;
    }

    private static function foldText($t) {
        $t = mb_strtolower((string)$t);
        $t = strtr($t, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'à' => 'a', 'â' => 'a', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'û' => 'u', 'ù' => 'u', 'ç' => 'c', '[' => ' ', ']' => ' ']);
        return $t;
    }

    /**
     * L'action est-elle inutile, l'équipement étant déjà dans l'état voulu ? Lit l'info liée à l'action
     * (« Valeur » de la commande dans Jeedom). Renvoie la phrase « déjà … » ou null (on lance l'action).
     * Sans info liée, ou état illisible, on ne sait pas : on lance.
     */
    public static function alreadyDone($cmd, $options = []) {
        $info = self::linkedState($cmd); // info liée, sinon curseur du volet, sinon sa position en %
        if ($info === null) {
            return null;
        }
        $v = $info->execCmd();
        if ($v === null || $v === '' || !is_numeric($v)) {
            return null;
        }
        $v = (float)$v;
        $state = $info->getName() . ' = ' . ($v == (int)$v ? (int)$v : $v) . ($info->getUnite() !== '' ? ' ' . $info->getUnite() : '');
        if ($cmd->getSubType() == 'slider') {
            return (isset($options['slider']) && is_numeric($options['slider']) && abs((float)$options['slider'] - $v) < 1) ? 'déjà à ' . $state : null;
        }
        if ($cmd->getSubType() != 'other') {
            return null;
        }
        $gt = strtoupper((string)$cmd->getGeneric_type());
        $n = ' ' . str_replace('_', ' ', ollamaAgent::slug($cmd->getName())) . ' ';
        $bin = $info->getSubType() == 'binary';
        // allumer / éteindre : état binaire, ou intensité (0 = éteint)
        if (preg_match('/_ON$/', $gt) || (!preg_match('/(UP|DOWN|OPEN|CLOSE|OFF)/', $gt) && preg_match('/ (on|allumer|allume|marche) /', $n))) {
            return $v > 0 ? 'déjà allumé (' . $state . ')' : null;
        }
        if (preg_match('/_OFF$/', $gt) || (!preg_match('/(UP|DOWN|OPEN|CLOSE|_ON)/', $gt) && preg_match('/ (off|eteindre|eteint|arret) /', $n))) {
            return $v == 0 ? 'déjà éteint (' . $state . ')' : null;
        }
        // ouvrir / fermer un volet : position en % (100 = ouvert, 0 = fermé)
        if ($bin) {
            return null; // état ouvert/fermé binaire : sens variable selon les modules, on ne devine pas
        }
        if (preg_match('/(UP|OPEN)$/', $gt) || preg_match('/ (ouvrir|ouvre|haut|monter|monte|up|open) /', $n)) {
            return $v >= 99 ? 'déjà ouvert (' . $state . ')' : null;
        }
        if (preg_match('/(DOWN|CLOSE)$/', $gt) || preg_match('/ (fermer|ferme|bas|descendre|descend|down|close) /', $n)) {
            return $v <= 1 ? 'déjà fermé (' . $state . ')' : null;
        }
        return null;
    }

    /** Info d'état liée à la commande (« Valeur » dans Jeedom), sinon celle du curseur du même équipement */
    private static function linkedState($cmd) {
        $link = trim(str_replace('#', '', (string)$cmd->getValue()));
        $eq = $cmd->getEqLogic();
        if (!ctype_digit($link) && is_object($eq) && !preg_match('/^(LIGHT|ENERGY)_/', strtoupper((string)$cmd->getGeneric_type()))) {
            // volet sans lien : celui de son curseur de position
            foreach ($eq->getCmd('action') as $c) {
                $l = trim(str_replace('#', '', (string)$c->getValue()));
                if ($c->getSubType() == 'slider' && ctype_digit($l)) {
                    $link = $l;
                    break;
                }
            }
        }
        $info = ctype_digit($link) ? cmd::byId($link) : null;
        $info = (is_object($info) && $info->getType() == 'info') ? $info : null;
        if ($info !== null && $info->getSubType() != 'string') {
            return $info; // lien « Valeur » utilisable : prioritaire
        }
        // sinon par les types génériques du même équipement : LIGHT_ON → LIGHT_STATE (ou LIGHT_BRIGHTNESS), ENERGY_ON → ENERGY_STATE,
        // FLAP_UP / « Ouvrir » (souvent lié à « Etat » OPEN / CLOSE, du texte) → FLAP_STATE (position en %)
        if (is_object($eq)) {
            $gt = strtoupper((string)$cmd->getGeneric_type());
            $want = [];
            if (strpos($gt, 'LIGHT_') === 0) {
                $want = $gt === 'LIGHT_SLIDER' ? ['LIGHT_BRIGHTNESS', 'LIGHT_STATE'] : ['LIGHT_STATE', 'LIGHT_BRIGHTNESS'];
            } elseif (strpos($gt, 'ENERGY_') === 0) {
                $want = ['ENERGY_STATE'];
            } elseif (strpos($gt, 'FLAP_') === 0 || $info !== null || preg_match('/volet|store|rideau|shutter|cover|blind/i', $eq->getName())) {
                $want = ['FLAP_STATE'];
            }
            $infos = $eq->getCmd('info');
            foreach ($want as $w) {
                foreach ($infos as $c) {
                    if (strtoupper((string)$c->getGeneric_type()) === $w && $c->getSubType() != 'string') {
                        return $c;
                    }
                }
            }
            if (in_array('FLAP_STATE', $want, true)) {
                foreach ($infos as $c) {
                    if ($c->getSubType() == 'numeric' && $c->getLogicalId() === 'position') {
                        return $c;
                    }
                }
            }
        }
        return $info;
    }

    /**
     * Ce que la commande doit donner, pour vérifier le retour d'état : ['info' => cmd d'état, 'want' => open|close|on|off|nombre, 'kind' => volet|appareil].
     * null si on ne sait pas lire le retour d'état (pas d'info liée).
     */
    public static function actionExpect($cmd, $options = []) {
        $info = self::linkedState($cmd);
        if ($info === null) {
            return null;
        }
        $eq = $cmd->getEqLogic();
        $gt = strtoupper((string)$cmd->getGeneric_type());
        $n = ' ' . str_replace('_', ' ', ollamaAgent::slug($cmd->getName())) . ' ';
        $bin = $info->getSubType() == 'binary';
        $isCover = !$bin && (strpos($gt, 'FLAP') === 0 || preg_match('/volet|store|rideau|shutter|cover|blind/i', is_object($eq) ? $eq->getName() : ''));
        // volet dont le module estime la position au temps de course (opening_time / closing_time) : il annonce la position visée
        // tout de suite ; on attend au moins ce temps avant de dire que c'est bon
        // volet : on attend 3 s avant de regarder l'état (envoyé à 50 %, il remonte d'abord à 100 avant de descendre : rebond)
        $settle = $isCover ? 3 : 0;
        if ($cmd->getSubType() == 'slider') {
            return (!$bin && isset($options['slider']) && is_numeric($options['slider'])) ? ['info' => $info, 'want' => (float)$options['slider'], 'kind' => $isCover ? 'volet' : 'appareil', 'min' => $settle] : null;
        }
        if ($cmd->getSubType() != 'other') {
            return null;
        }
        if ($isCover) {
            if (preg_match('/(UP|OPEN)$/', $gt) || preg_match('/ (ouvrir|ouvre|haut|monter|monte|up|open) /', $n)) {
                return ['info' => $info, 'want' => 'open', 'kind' => 'volet', 'min' => $settle];
            }
            if (preg_match('/(DOWN|CLOSE)$/', $gt) || preg_match('/ (fermer|ferme|bas|descendre|descend|down|close) /', $n)) {
                return ['info' => $info, 'want' => 'close', 'kind' => 'volet', 'min' => $settle];
            }
            return null;
        }
        if (preg_match('/_ON$/', $gt) || (!preg_match('/(UP|DOWN|OPEN|CLOSE|OFF)/', $gt) && preg_match('/ (on|allumer|allume|marche) /', $n))) {
            return ['info' => $info, 'want' => 'on', 'kind' => 'appareil'];
        }
        if (preg_match('/_OFF$/', $gt) || (!preg_match('/(UP|DOWN|OPEN|CLOSE|_ON)/', $gt) && preg_match('/ (off|eteindre|eteint|arret) /', $n))) {
            return ['info' => $info, 'want' => 'off', 'kind' => 'appareil'];
        }
        return null;
    }

    /** Ancien nom (volets seulement) */
    public static function coverExpect($cmd, $options = []) {
        $x = self::actionExpect($cmd, $options);
        return ($x !== null && $x['kind'] === 'volet') ? $x : null;
    }

    private static function stateGood($c, $v) {
        if (!is_numeric($v)) {
            return false;
        }
        $v = (float)$v;
        $w = $c['want'];
        if ($w === 'open') {
            return $v >= 95;
        }
        if ($w === 'close') {
            return $v <= 5;
        }
        if ($w === 'on') {
            return $v > 0;
        }
        if ($w === 'off') {
            return $v == 0;
        }
        return abs($v - (float)$w) <= 5;
    }

    /**
     * Attend le retour d'état des commandes lancées, poussé par Jeedom (file d'événements, comme le démon : réveil dès qu'une
     * valeur change, aucune lecture en boucle). Fini dès que tout est bon, ou quand plus rien n'a bougé depuis $idle s
     * (un volet qui roule change de position : on attend qu'il arrive), $max s au plus. Renvoie le compte rendu.
     */
    public static function waitStates($checks, $idle = 60, $poll = 2, $max = 180) {
        $start = microtime(true);
        $lastChange = $start;
        $byInfo = [];
        $val = [];
        foreach ($checks as $k => $c) {
            $byInfo[(int)$c['info']->getId()][] = $k;
            $val[$k] = $c['info']->execCmd();
        }
        $push = class_exists('event') && method_exists('event', 'changes');
        $since = microtime(true);
        $minWait = 0;
        foreach ($checks as $c) {
            $minWait = max($minWait, (int)($c['min'] ?? 0));
        }
        while (true) {
            $allGood = microtime(true) - $start >= $minWait; // temps de course du volet le plus lent, s'il est connu
            foreach ($checks as $k => $c) {
                if (!self::stateGood($c, $val[$k])) {
                    $allGood = false;
                }
            }
            $left = min(max($idle - (microtime(true) - $lastChange), $minWait - (microtime(true) - $start)), $max - (microtime(true) - $start));
            if ($allGood || $left <= 0) {
                break;
            }
            if ($push) {
                $ch = event::changes($since, (int)max(1, min($left, 10))); // attend un changement, 10 s au plus
                $since = $ch['datetime'] ?? microtime(true);
                foreach ((array)($ch['result'] ?? []) as $ev) {
                    $id = (int)($ev['option']['cmd_id'] ?? 0);
                    if (($ev['name'] ?? '') === 'cmd::update' && isset($byInfo[$id])) {
                        foreach ($byInfo[$id] as $k) {
                            // valeur de l'événement, sinon relue sur la commande (le contenu de l'événement varie selon les versions de Jeedom)
                            $v = $ev['option']['value'] ?? null;
                            if (!is_numeric($v)) {
                                $v = $checks[$k]['info']->execCmd();
                            }
                            if ((string)$val[$k] !== (string)$v) {
                                $val[$k] = $v;
                                $lastChange = microtime(true);
                            }
                        }
                    }
                }
            } else {
                sleep($poll); // sans file d'événements (tests) : relecture
                foreach ($checks as $k => $c) {
                    $v = $c['info']->execCmd();
                    if ((string)$v !== (string)$val[$k]) {
                        $val[$k] = $v;
                        $lastChange = microtime(true);
                    }
                }
            }
        }
        return self::coverReport($checks, (int)round(microtime(true) - $start), $val);
    }

    /** Compte rendu du retour d'état, court : « ✅ Volets ouverts : Salle de bain, Chambre Papa. » / « ⚠️ Chambre Papa : pas fermé (40 %). » */
    public static function coverReport($checks, $secs = null, $vals = null) {
        $ok = [];
        $bad = [];
        $words = ['open' => ['ouvert', 'pas ouvert'], 'close' => ['fermé', 'pas fermé'], 'on' => ['allumé', 'pas allumé'], 'off' => ['éteint', 'pas éteint']];
        foreach ($checks as $k => $c) {
            $v = is_array($vals) && array_key_exists($k, $vals) && is_numeric($vals[$k]) ? $vals[$k] : $c['info']->execCmd();
            if (is_numeric($v) && self::stateGood($c, $v)) {
                $ok[] = $c['name'];
                continue;
            }
            $w = $c['want'];
            $bad[] = $c['name'] . ' : ' . (!is_numeric($v) ? 'pas de retour d\'état' : (isset($words[$w]) ? $words[$w][1] : 'pas à ' . round((float)$w) . ' %')
                . ($c['kind'] === 'volet' && $w !== (float)$v ? ' (' . round((float)$v) . ' %)' : ''));
        }
        $first = $checks[0];
        $label = ($first['kind'] === 'volet' ? 'Volets ' : '') . (isset($words[$first['want']]) ? $words[$first['want']][0] . 's' : 'en position');
        if (empty($bad)) {
            return '✅ ' . ucfirst($label) . ' : ' . implode(', ', $ok) . '.';
        }
        return '⚠️ ' . implode(' ; ', $bad) . '.' . (empty($ok) ? '' : ' OK : ' . implode(', ', $ok) . '.');
    }

    public static function unusableReason($cmd) {
        if (!is_object($cmd)) {
            return 'commande introuvable';
        }
        $eq = $cmd->getEqLogic();
        if (!is_object($eq)) {
            return 'équipement introuvable';
        }
        if (class_exists('plugin') && method_exists('plugin', 'byId')) {
            try {
                $pl = plugin::byId($eq->getEqType_name());
                if (is_object($pl) && method_exists($pl, 'isActive') && !$pl->isActive()) {
                    return "plugin « " . $eq->getEqType_name() . " » désactivé";
                }
            } catch (Throwable $e) {
                // plugin sans info.json (équipement d'un plugin supprimé…) : on laisse la lecture se faire
            }
        }
        if (!$eq->getIsEnable()) {
            return "équipement « " . $eq->getName() . " » désactivé";
        }
        return null;
    }

    /** Choix d'une commande liste : « valeur|libellé;… » → [['value'=>…, 'label'=>…], …] */
    public static function listChoices($cmd) {
        $out = [];
        foreach (explode(';', (string)$cmd->getConfiguration('listValue', '')) as $item) {
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            $p = explode('|', $item, 2);
            $value = trim($p[0]);
            if ($value === '' || isset($out[$value])) {
                continue;
            }
            $out[$value] = ['value' => $value, 'label' => trim($p[1] ?? $value)];
        }
        return array_values($out);
    }

    /** Valeur d'une commande liste : accepte la valeur ou le libellé ; null si elle n'existe pas */
    public static function resolveSelect($cmd, $wanted) {
        $choices = self::listChoices($cmd);
        if (empty($choices)) {
            return (string)$wanted; // liste non déclarée : on laisse passer
        }
        $w = mb_strtolower(trim((string)$wanted));
        foreach ($choices as $c) {
            if (mb_strtolower($c['value']) === $w || mb_strtolower($c['label']) === $w) {
                return $c['value'];
            }
        }
        return null;
    }

    /* ============================================================
     * Périodes
     * ============================================================ */

    /** « 2026-11-28 », « 28/11 08:00 », « aujourd'hui », « hier », « il y a 3 jours », « début du mois »… → timestamp */
    public static function parseWhen($when, $default) {
        $w = trim(mb_strtolower((string)$when));
        if ($w === '') {
            return $default;
        }
        $map = [
            "aujourd'hui" => 'today', 'aujourdhui' => 'today', 'maintenant' => 'now', 'hier' => 'yesterday',
            'avant-hier' => '-2 days 00:00', 'demain' => 'tomorrow',
            'cette semaine' => 'monday this week', 'debut de semaine' => 'monday this week', 'début de semaine' => 'monday this week',
            'semaine derniere' => 'monday last week', 'semaine dernière' => 'monday last week',
            'ce mois' => 'first day of this month 00:00', 'debut du mois' => 'first day of this month 00:00', 'début du mois' => 'first day of this month 00:00',
            'mois dernier' => 'first day of last month 00:00', 'cette annee' => 'first day of january this year 00:00', 'cette année' => 'first day of january this year 00:00',
        ];
        if (isset($map[$w])) {
            return strtotime($map[$w]);
        }
        if (preg_match('/^il y a (\d+)\s*(min|minute|minutes|h|heure|heures|j|jour|jours|semaine|semaines|mois)$/u', $w, $m)) {
            $units = ['min' => 'minutes', 'minute' => 'minutes', 'minutes' => 'minutes', 'h' => 'hours', 'heure' => 'hours', 'heures' => 'hours',
                'j' => 'days', 'jour' => 'days', 'jours' => 'days', 'semaine' => 'weeks', 'semaines' => 'weeks', 'mois' => 'months'];
            return strtotime('-' . (int)$m[1] . ' ' . $units[$m[2]]);
        }
        if (preg_match('#^(\d{1,2})/(\d{1,2})(?:/(\d{2,4}))?(?:\s+(\d{1,2})[:h](\d{2})?)?$#u', $w, $m)) {
            $y = isset($m[3]) && $m[3] !== '' ? ((int)$m[3] < 100 ? 2000 + (int)$m[3] : (int)$m[3]) : (int)date('Y');
            return mktime(isset($m[4]) ? (int)$m[4] : 0, isset($m[5]) && $m[5] !== '' ? (int)$m[5] : 0, 0, (int)$m[2], (int)$m[1], $y);
        }
        $ts = strtotime(str_replace('h', ':', preg_replace('/(\d)h(\d)/', '$1:$2', $w)));
        return $ts !== false ? $ts : $default;
    }

    /** Période demandée : du/au, sinon les N dernières heures (24 par défaut), 400 jours au plus */
    public static function range($args) {
        $now = time();
        if (!empty($args['du']) || !empty($args['au'])) {
            $to = self::parseWhen($args['au'] ?? '', $now);
            $from = self::parseWhen($args['du'] ?? '', $to - 86400);
            // « hier » seul en fin de période = toute la journée d'hier
            if (!empty($args['au']) && preg_match('/^\d{4}-\d{2}-\d{2}$|^hier$|^aujourd/u', trim(mb_strtolower((string)$args['au']))) && date('H:i:s', $to) == '00:00:00') {
                $to += 86399;
            }
        } else {
            $hours = max(1, min(24 * 400, (int)($args['heures'] ?? 24) ?: 24));
            $to = $now;
            $from = $now - $hours * 3600;
        }
        if ($from > $to) {
            list($from, $to) = [$to, $from];
        }
        $from = max($from, $to - 400 * 86400);
        return [$from, min($to, $now)];
    }

    public static function fmtNum($v) {
        if (!is_numeric($v)) {
            return (string)$v;
        }
        $v = (float)$v;
        $r = abs($v) >= 100 ? round($v) : (abs($v) >= 10 ? round($v, 1) : round($v, 2));
        return str_replace('.', ',', (string)$r);
    }

    public static function fmtDuration($seconds) {
        $s = max(0, (int)round($seconds));
        if ($s < 60) {
            return $s . ' s';
        }
        $d = intdiv($s, 86400);
        $h = intdiv($s % 86400, 3600);
        $m = intdiv($s % 3600, 60);
        $parts = [];
        if ($d) {
            $parts[] = $d . ' j';
        }
        if ($h) {
            $parts[] = $h . ' h';
        }
        if ($m && $d == 0) {
            $parts[] = $m . ' min';
        }
        return implode(' ', $parts);
    }

    private static function fmtDate($ts, $from, $to) {
        return date('Y-m-d', $from) == date('Y-m-d', $to) ? date('H:i', $ts) : date('d/m H:i', $ts);
    }

    /* ============================================================
     * Historique : statistiques, tendance, heures du min / max, regroupement
     * ============================================================ */

    /** Points [timestamp, valeur numérique] de l'historique sur la période */
    private static function points($cmd, $from, $to) {
        $pts = [];
        foreach (history::all($cmd->getId(), date('Y-m-d H:i:s', $from), date('Y-m-d H:i:s', $to)) as $h) {
            $v = $h->getValue();
            if (is_numeric($v)) {
                $pts[] = [strtotime($h->getDatetime()), (float)$v];
            }
        }
        usort($pts, function ($a, $b) {
            return $a[0] <=> $b[0];
        });
        return $pts;
    }

    /** Tendance par heure (régression linéaire) → texte « en hausse (+x /h) », « en baisse », « stable » */
    private static function trend($pts, $unit) {
        $n = count($pts);
        if ($n < 3) {
            return '';
        }
        $t0 = $pts[0][0];
        $sx = $sy = $sxx = $sxy = 0.0;
        foreach ($pts as $p) {
            $x = ($p[0] - $t0) / 3600;
            $sx += $x;
            $sy += $p[1];
            $sxx += $x * $x;
            $sxy += $x * $p[1];
        }
        $den = $n * $sxx - $sx * $sx;
        if (abs($den) < 1e-9) {
            return '';
        }
        $slope = ($n * $sxy - $sx * $sy) / $den;
        $vals = array_column($pts, 1);
        $span = max($vals) - min($vals);
        $hours = max(1e-6, ($pts[$n - 1][0] - $t0) / 3600);
        if ($span == 0 || abs($slope * $hours) < 0.05 * $span) {
            return 'stable';
        }
        return ($slope > 0 ? 'en hausse' : 'en baisse') . ' (' . ($slope > 0 ? '+' : '') . self::fmtNum($slope) . ($unit !== '' ? ' ' . $unit : '') . ' par heure en moyenne)';
    }

    /** Regroupe les points par heure / jour / semaine / mois avec un calcul (moyenne, somme, min, max, écart) */
    public static function group($pts, $period, $calc) {
        $fmt = ['heure' => 'd/m H\h', 'jour' => 'D d/m', 'semaine' => '\s\e\m. W', 'mois' => 'm/Y'][$period] ?? 'D d/m';
        $buckets = [];
        foreach ($pts as $p) {
            $k = $period == 'semaine' ? date('o-W', $p[0]) : ($period == 'mois' ? date('Y-m', $p[0]) : ($period == 'heure' ? date('Y-m-d H', $p[0]) : date('Y-m-d', $p[0])));
            if (!isset($buckets[$k])) {
                $buckets[$k] = ['ts' => $p[0], 'v' => []];
            }
            $buckets[$k]['v'][] = $p[1];
        }
        $jours = ['Mon' => 'lun.', 'Tue' => 'mar.', 'Wed' => 'mer.', 'Thu' => 'jeu.', 'Fri' => 'ven.', 'Sat' => 'sam.', 'Sun' => 'dim.'];
        $out = [];
        $prevLast = null;
        foreach ($buckets as $b) {
            $v = $b['v'];
            $lastV = end($v);
            switch ($calc) {
                case 'somme':
                    $r = array_sum($v);
                    break;
                case 'min':
                    $r = min($v);
                    break;
                case 'max':
                    $r = max($v);
                    break;
                case 'ecart':
                    // compteur cumulé (index kWh) : dernière valeur du groupe moins celle du groupe précédent
                    $r = $prevLast !== null ? $lastV - $prevLast : max($v) - min($v);
                    break;
                default:
                    $r = array_sum($v) / count($v);
            }
            $out[] = [strtr(date($fmt, $b['ts']), $jours), $r];
            $prevLast = $lastV;
        }
        return $out;
    }

    /** Texte complet pour une commande : statistiques, heures du min / max, tendance, regroupement éventuel */
    public static function statsText($cmd, $args) {
        list($from, $to) = self::range($args);
        $unit = (string)$cmd->getUnite();
        $u = $unit !== '' ? ' ' . $unit : '';
        $head = '#' . $cmd->getId() . ' ' . (is_object($cmd->getEqLogic()) ? $cmd->getEqLogic()->getHumanName() : '') . '[' . $cmd->getName() . ']';
        if ($cmd->getIsHistorized() != 1) {
            return $head . " n'est pas historisée : seule la valeur actuelle est connue (" . self::fmtNum($cmd->execCmd()) . $u . ').';
        }
        $pts = self::points($cmd, $from, $to);
        $period = 'du ' . date('d/m H:i', $from) . ' au ' . date('d/m H:i', $to);
        if (empty($pts)) {
            return $head . ' : aucune valeur numérique ' . $period . '.';
        }
        $vals = array_column($pts, 1);
        $minV = min($vals);
        $maxV = max($vals);
        $minAt = $maxAt = null;
        foreach ($pts as $p) {
            if ($minAt === null && $p[1] == $minV) {
                $minAt = $p[0];
            }
            if ($maxAt === null && $p[1] == $maxV) {
                $maxAt = $p[0];
            }
        }
        $avg = array_sum($vals) / count($vals);
        // moyenne pondérée par le temps (une valeur qui reste longtemps compte plus) : plus juste pour une puissance ou une température
        if (count($pts) > 1) {
            $area = 0.0;
            $dur = 0;
            for ($i = 0; $i < count($pts) - 1; $i++) {
                $dt = $pts[$i + 1][0] - $pts[$i][0];
                $area += $pts[$i][1] * $dt;
                $dur += $dt;
            }
            if ($dur > 0) {
                $avg = $area / $dur;
            }
        }
        $last = end($pts);
        $l = [$head . ' ' . $period . ' (' . count($pts) . ' valeurs) :'];
        $l[] = '  min ' . self::fmtNum($minV) . $u . ' à ' . self::fmtDate($minAt, $from, $to) . ' · max ' . self::fmtNum($maxV) . $u . ' à ' . self::fmtDate($maxAt, $from, $to)
            . ' · moyenne ' . self::fmtNum($avg) . $u . ' · dernière ' . self::fmtNum($last[1]) . $u . ' (' . self::fmtDate($last[0], $from, $to) . ')';
        $tr = self::trend($pts, $unit);
        if ($tr !== '') {
            $l[] = '  tendance : ' . $tr;
        }
        // compteur d'énergie (kWh, Wh) : l'écart max - min est la consommation / production de la période
        if (preg_match('/^(k?wh|m3|m³|l)$/i', trim($unit))) {
            $l[] = '  écart sur la période (si c\'est un compteur cumulé) : ' . self::fmtNum($maxV - $minV) . $u;
        }
        // puissance en W / kW : énergie de la période (intégrale)
        if (preg_match('/^k?w$/i', trim($unit)) && isset($area) && $area > 0) {
            $kwh = $area / 3600 / (strtolower(trim($unit)) == 'kw' ? 1 : 1000);
            $l[] = '  énergie correspondante sur la période : ' . self::fmtNum($kwh) . ' kWh';
        }
        $groupBy = (string)($args['regroupement'] ?? '');
        if (in_array($groupBy, ['heure', 'jour', 'semaine', 'mois'], true)) {
            $calc = in_array(($args['calcul'] ?? ''), ['moyenne', 'somme', 'min', 'max', 'ecart'], true) ? $args['calcul'] : 'moyenne';
            $g = self::group($pts, $groupBy, $calc);
            $parts = array_map(function ($r) use ($u) {
                return $r[0] . ' ' . self::fmtNum($r[1]) . $u;
            }, array_slice($g, -60));
            $l[] = '  par ' . $groupBy . ' (' . ($calc == 'ecart' ? 'écart d\'index = consommation' : $calc) . ') : ' . implode(' | ', $parts);
        } else {
            $step = max(1, (int)ceil(count($pts) / 12));
            $ev = [];
            for ($i = 0; $i < count($pts); $i += $step) {
                $ev[] = self::fmtDate($pts[$i][0], $from, $to) . ' ' . self::fmtNum($pts[$i][1]);
            }
            $l[] = '  évolution : ' . implode(' | ', $ev);
        }
        return implode("\n", $l);
    }

    /* ============================================================
     * Durée dans un état
     * ============================================================ */

    /**
     * Depuis combien de temps la commande a sa valeur actuelle (ou une valeur donnée).
     * Sans valeur : date du dernier changement de valeur (valueDate du Core), même sans historique.
     */
    public static function durationText($cmd, $value = null) {
        $head = '#' . $cmd->getId() . ' ' . (is_object($cmd->getEqLogic()) ? $cmd->getEqLogic()->getHumanName() : '') . '[' . $cmd->getName() . ']';
        $cur = $cmd->execCmd();
        $u = $cmd->getUnite() !== '' ? ' ' . $cmd->getUnite() : '';
        $since = strtotime((string)$cmd->getValueDate());
        if ($value === null || $value === '' || (string)$value === (string)$cur) {
            if (!$since) {
                return $head . ' = ' . self::fmtNum($cur) . $u . ' (date du dernier changement inconnue).';
            }
            return $head . ' = ' . self::fmtNum($cur) . $u . ' depuis ' . self::fmtDuration(time() - $since) . ' (depuis le ' . date('d/m à H:i', $since) . ').';
        }
        // valeur demandée différente de l'actuelle : dernière fois qu'elle a eu cette valeur
        if ($cmd->getIsHistorized() == 1) {
            $last = null;
            $end = null;
            $pts = [];
            foreach (history::all($cmd->getId(), date('Y-m-d H:i:s', time() - 90 * 86400), date('Y-m-d H:i:s')) as $h) {
                $pts[] = [strtotime($h->getDatetime()), (string)$h->getValue()];
            }
            usort($pts, function ($a, $b) {
                return $a[0] <=> $b[0];
            });
            for ($i = count($pts) - 1; $i >= 0; $i--) {
                if ($pts[$i][1] === (string)$value || (is_numeric($pts[$i][1]) && is_numeric($value) && (float)$pts[$i][1] == (float)$value)) {
                    $end = $pts[$i + 1][0] ?? time();
                    $j = $i;
                    while ($j > 0 && ($pts[$j - 1][1] === $pts[$i][1])) {
                        $j--;
                    }
                    $last = $pts[$j][0];
                    break;
                }
            }
            if ($last !== null) {
                return $head . ' vaut actuellement ' . self::fmtNum($cur) . $u . '. Il a valu ' . $value . ' pour la dernière fois du ' . date('d/m H:i', $last) . ' au ' . date('d/m H:i', $end) . ' (' . self::fmtDuration($end - $last) . ').';
            }
        }
        return $head . ' vaut actuellement ' . self::fmtNum($cur) . $u . ($since ? ' depuis ' . self::fmtDuration(time() - $since) : '') . ' ; pas trouvé de période à ' . $value . ' dans l\'historique des 90 derniers jours.';
    }

    /* ============================================================
     * Résumés des pièces (objets Jeedom)
     * ============================================================ */

    public static function roomsText($filter = '') {
        $def = config::byKey('object:summary');
        if (!is_array($def) || empty($def)) {
            return "Aucun résumé de pièce n'est configuré dans Jeedom (Réglages → Système → Configuration → Résumés).";
        }
        $words = array_filter(preg_split('/\s+/', mb_strtolower(trim((string)$filter))));
        $lines = [];
        $global = [];
        foreach ($def as $key => $d) {
            if (method_exists('jeeObject', 'getGlobalSummary')) {
                $v = jeeObject::getGlobalSummary($key);
                if ($v !== null && $v !== '') {
                    $global[] = ($d['name'] ?? $key) . ' ' . self::fmtNum($v) . (!empty($d['unite']) ? ' ' . $d['unite'] : '');
                }
            }
        }
        if (empty($words) && !empty($global)) {
            $lines[] = 'Maison : ' . implode(' · ', $global);
        }
        foreach (jeeObject::all() as $obj) {
            $name = $obj->getName();
            if (!empty($words)) {
                $ok = false;
                foreach ($words as $w) {
                    if (mb_strpos(mb_strtolower($name), $w) !== false) {
                        $ok = true;
                    }
                }
                if (!$ok) {
                    continue;
                }
            }
            $parts = [];
            foreach ($def as $key => $d) {
                $v = $obj->getSummary($key);
                if ($v !== null && $v !== '') {
                    $parts[] = ($d['name'] ?? $key) . ' ' . self::fmtNum($v) . (!empty($d['unite']) ? ' ' . $d['unite'] : '');
                }
            }
            if (!empty($parts)) {
                $lines[] = $name . ' : ' . implode(' · ', $parts);
            }
        }
        if (empty($lines)) {
            return empty($words) ? 'Aucune pièce n\'a de résumé rempli.' : 'Aucune pièce ne correspond à « ' . $filter . ' ».';
        }
        return implode("\n", $lines);
    }
}
