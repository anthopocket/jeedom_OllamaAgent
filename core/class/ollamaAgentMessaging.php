<?php
/* Passerelle de messagerie (jeeWhatsapp, Telegram…) :
 * message reçu → choix de l'agent → réponse renvoyée à l'expéditeur.
 * Pas de propriété de classe ici non plus : tout passe par la configuration du plugin. */

class ollamaAgentMessaging {

    const TYPE_DESCRIPTIONS = [
        'repas' => 'repas et cuisine : menu du jour ou de la semaine, recettes, quoi manger ce midi ou ce soir, liste de courses, frigo et placards, calories et régime, gamelles, sauces maison',
        'energie' => 'énergie et électricité : solaire, batterie, consommation, achat au réseau, surplus, quand lancer les machines (lave-linge, sèche-linge, lave-vaisselle), chauffe-eau, chauffage et PAC, voiture et borne, piscine, prévisions Solcast',
        'agenda' => 'agenda : ajouter, lire ou supprimer un évènement, rendez-vous, sorties, absences, vacances, anniversaires, invités, sport (rugby, foot, entraînement, match), école et garde des enfants',
        'surveillance' => 'santé de Jeedom : équipements en panne ou hors ligne, piles faibles, Zigbee, Z-Wave, Wi-Fi, serveurs, démons, plugins, erreurs dans les logs, sauvegardes, disque et mémoire',
        'general' => 'toute question sur la maison (il lit Jeedom et peut regarder les caméras) et le reste',
        'majordome' => 'questions qui touchent plusieurs sujets à la fois (« je pars ce soir, qu\'est-ce que je dois savoir ? »), résumé de la journée, état général de la maison, qui est là, températures ; le confort au quotidien : lumières, volets, portes et fenêtres, départ et retour, présence, alarme armée ou non',
        'vision' => 'caméras : photo maintenant, où est quelqu\'un ou un animal dans la maison (chien, chat : recherche sur toutes les caméras), que voit-on dehors, qui est devant la maison ou au portail, qui a sonné, livreur, colis, intrusion, radar, analyse d\'image ou de vidéo',
    ];

    /** Mots-clés par type d'agent (en plus du nom, du type et des mots-clés saisis) : servent au tri sans IA */
    const TYPE_KEYWORDS = [
        'repas' => ['repas', 'menu', 'menus', 'recette', 'recettes', 'cuisine', 'cuisiner', 'manger', 'mange', 'diner', 'dejeuner', 'petit dejeuner', 'gouter', 'collation', 'plat', 'plats',
            'ingredient', 'courses', 'liste de courses', 'frigo', 'frigidaire', 'congelateur', 'placard', 'calorie', 'calories', 'regime', 'diet', 'dieteticienne', 'proteine',
            'gamelle', 'gamelles', 'sauce', 'sauces', 'legume', 'legumes', 'viande', 'poisson', 'dessert', 'soupe', 'salade', 'faim', 'super u', 'picard', 'grand frais', 'cuisson', 'midi', 'ce soir on'],
        'energie' => ['energie', 'electricite', 'electrique', 'solaire', 'panneau', 'panneaux', 'photovoltaique', 'production', 'soleil', 'batterie', 'soc', 'multiplus', 'victron', 'onduleur',
            'reseau electrique', 'edf', 'achat reseau', 'surplus', 'consommation', 'conso', 'kwh', 'watt', 'watts', 'puissance', 'compteur', 'facture', 'machine', 'machines',
            'lave linge', 'seche linge', 'lave vaisselle', 'lessive', 'chauffe eau', 'eau chaude', 'ballon', 'chauffage', 'chauffer', 'pac', 'pompe a chaleur', 'radiateur',
            'voiture', 'borne', 'recharge', 'recharger', 'solcast', 'prevision solaire', 'delester'],
        'agenda' => ['agenda', 'calendrier', 'rendez vous', 'rdv', 'evenement', 'planning', 'sortie', 'absence', 'absent', 'vacances', 'conge', 'conges', 'anniversaire', 'invite', 'invites',
            'rugby', 'foot', 'football', 'match', 'entrainement', 'sport', 'ecole', 'garde', 'semaine paire', 'semaine impaire', 'rappel', 'noter', 'note'],
        'surveillance' => ['jeedom', 'panne', 'hors ligne', 'offline', 'pile', 'piles', 'batterie faible', 'equipement', 'equipements', 'zigbee', 'zwave', 'z wave', 'wifi', 'serveur', 'serveurs',
            'proxmox', 'demon', 'demons', 'plugin', 'plugins', 'log', 'logs', 'erreur', 'erreurs', 'communication', 'capteur', 'sonde', 'ne repond plus', 'mise a jour', 'sauvegarde', 'backup',
            'disque', 'memoire', 'cpu', 'sante'],
        'vision' => ['camera', 'cameras', 'photo', 'photos', 'image', 'images', 'video', 'videos', 'filme', 'regarde', 'dehors', 'devant', 'portail', 'jardin', 'qui est la', 'qui a sonne',
            'quelqu un', 'intrusion', 'intrus', 'radar', 'radars', 'sonnette', 'interphone', 'livreur', 'colis', 'rodeur', 'frigate', 'analyse d image', 'analyse image', 'voir',
            'ou est', 'ou sont', 'chien', 'chat', 'animal', 'animaux', 'cherche', 'trouve'],
        'majordome' => ['maison', 'lumiere', 'lumieres', 'lampe', 'lampes', 'eclairage', 'eclairages', 'spot', 'spots', 'led', 'ampoule', 'plafonnier', 'applique', 'prise', 'prises', 'store', 'stores',
            'allume', 'etein', 'ouvre', 'ferme', 'monte', 'descend', 'volet', 'volets', 'ouvrir', 'fermer', 'porte', 'fenetre', 'fenetres', 'depart', 'retour', 'pars', 'partir', 'rentre', 'rentrer',
            'routine', 'temperature', 'temperatures', 'resume', 'journee', 'bonjour', 'bonne nuit', 'reveil', 'chez moi', 'presence', 'alarme', 'alexa', 'scenario', 'mode nuit', 'mode absent'],
        'piscine' => ['piscine', 'filtration', 'ph', 'chlore', 'orp', 'iopool', 'bassin'],
        'robot' => ['robot', 'aspirateur', 'aspi', 'roborock', 'menage', 'serpilliere', 'brosse', 'filtre'],
        'general' => ['question', 'info', 'aide'],
    ];

    public static function enabled() {
        return config::byKey('msg_enable', 'ollamaAgent', 0) == 1;
    }

    private static function cmdFrom($value) {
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

    /* ---------- Source : équipement jeeWhatsapp ou commandes au choix ---------- */

    /** Équipement jeeWhatsapp choisi (mode intégré), sinon null (mode générique) */
    public static function jwEq() {
        $id = (string)config::byKey('msg_jw_eq', 'ollamaAgent', '');
        if ($id === '') {
            return null;
        }
        $eq = eqLogic::byId($id);
        return (is_object($eq) && $eq->getEqType_name() == 'jeewhatsapp') ? $eq : null;
    }

    private static function jwValue($eq, $logicalId) {
        $cmd = $eq->getCmd('info', $logicalId);
        return is_object($cmd) ? trim((string)$cmd->execCmd()) : '';
    }

    /** Commande écoutée : « Reçu le » de jeeWhatsapp (mise à jour après le message et l'expéditeur), sinon la commande choisie */
    private static function listenedCmd() {
        $jw = self::jwEq();
        if ($jw !== null) {
            $cmd = $jw->getCmd('info', 'last_received_at');
            return is_object($cmd) ? $cmd : null;
        }
        $cmd = self::cmdFrom(config::byKey('msg_in_cmd', 'ollamaAgent', ''));
        return (is_object($cmd) && $cmd->getType() == 'info') ? $cmd : null;
    }

    /** Une question « Demander » d'un scénario attend-elle une réponse sur cet équipement jeeWhatsapp ? */
    private static function jwAskPending($eq) {
        foreach ($eq->getCmd('action') as $cmd) {
            if ($cmd->getCache('ask::variable', 'none') === 'none') {
                continue;
            }
            $end = $cmd->getCache('ask::endtime', null);
            if ($end !== null && $end >= time()) {
                return true;
            }
        }
        return false;
    }

    /* ---------- Écoute ---------- */

    /** Crée, met à jour ou supprime l'écouteur Jeedom sur la commande du message reçu */
    public static function syncListener() {
        $listener = listener::byClassAndFunction('ollamaAgent', 'onMessage');
        $in = self::listenedCmd();
        if (!self::enabled() || !is_object($in)) {
            if (is_object($listener)) {
                $listener->remove();
                log::add('ollamaAgent', 'info', '[Messagerie] Écoute arrêtée');
            }
            return;
        }
        $event = '#' . $in->getId() . '#';
        if (is_object($listener) && $listener->getEvent() == [$event]) {
            return;
        }
        if (!is_object($listener)) {
            $listener = new listener();
            $listener->setClass('ollamaAgent');
            $listener->setFunction('onMessage');
            $listener->setOption([]);
        }
        $listener->emptyEvent();
        $listener->addEvent($in->getId());
        $listener->save();
        log::add('ollamaAgent', 'info', '[Messagerie] Écoute de ' . $in->getHumanName());
    }

    /** Appelé par l'écouteur : lit le message, filtre, puis le tri et la réponse se font en arrière-plan */
    public static function onMessage($_option) {
        $in = self::readIncoming($_option);
        if ($in === null) {
            return;
        }
        list($text, $ctx) = $in;
        $worker = dirname(__FILE__) . '/../php/worker.php';
        $phpBin = defined('PHP_BINARY') && !empty(PHP_BINARY) ? PHP_BINARY : 'php';
        $cmd = escapeshellcmd($phpBin) . ' ' . escapeshellarg($worker) . ' route ' . escapeshellarg(base64_encode($text)) . ' ' . escapeshellarg(base64_encode('')) . ' ' . escapeshellarg(base64_encode($text)) . ' ' . escapeshellarg(base64_encode(json_encode($ctx))) . ' >> ' . escapeshellarg(log::getPathToLog('ollamaAgent')) . ' 2>&1 &';
        exec($cmd);
    }

    /** Message à traiter : [texte, contexte] ou null s'il doit être ignoré */
    public static function readIncoming($_option) {
        if (!self::enabled()) {
            return null;
        }
        $ctx = ['sender' => '', 'profile' => ''];
        $jw = self::jwEq();
        if ($jw !== null) {
            $text = self::jwValue($jw, 'last_message');
            $ctx['sender'] = self::jwValue($jw, 'last_sender');
            $ctx['profile'] = self::jwValue($jw, 'last_sender_profile');
            if (self::jwValue($jw, 'last_group') !== '') {
                log::add('ollamaAgent', 'debug', '[Messagerie] Message d\'un groupe additionnel ignoré');
                return null;
            }
            if (preg_match('/^\[(image|audio|video|document|sticker|voice|ptt)\]$/i', $text)) {
                return null; // média sans texte
            }
            $kw = trim((string)$jw->getConfiguration('interaction_keyword', ''));
            if ($kw !== '' && stripos(ltrim($text), $kw) === 0) {
                log::add('ollamaAgent', 'debug', '[Messagerie] Mot-clé des interactions jeeWhatsapp : laissé à jeeWhatsapp');
                return null;
            }
            if (self::jwAskPending($jw)) {
                log::add('ollamaAgent', 'debug', '[Messagerie] Réponse à une question « Demander » d\'un scénario : laissée à jeeWhatsapp');
                return null;
            }
        } else {
            $text = trim((string)($_option['value'] ?? ''));
            $ctx['from_cmd'] = 1; // l'expéditeur sera lu dans le worker (après sa mise à jour)
        }
        if ($text === '') {
            return null;
        }
        return [$text, $ctx];
    }

    /* ---------- Sécurité ---------- */

    private static function digits($s) {
        return preg_replace('/\D/', '', (string)$s);
    }

    /** Expéditeur autorisé ? Liste vide = personne (« * » = tout le monde) */
    public static function allowed($sender, $profile = '') {
        $raw = trim((string)config::byKey('msg_allowed', 'ollamaAgent', ''));
        if ($raw === '*') {
            return true;
        }
        if ($profile !== '' && $profile !== $sender && self::allowed($profile)) {
            return true; // profil de jeeWhatsapp (user_mapping), utile quand WhatsApp envoie un LID
        }
        $s = self::digits($sender);
        foreach (preg_split('/[,;\r\n]+/', $raw) as $a) {
            $a = trim($a);
            if ($a === '') {
                continue;
            }
            $d = self::digits($a);
            if ($d !== '' && $s !== '' && strlen($d) >= 9 && strlen($s) >= 9 && substr($s, -9) === substr($d, -9)) {
                return true;
            }
            if (($d === '' || !preg_match('/^[\d\s+().-]+$/', $a)) && mb_strtolower($a) === mb_strtolower(trim((string)$sender))) {
                return true; // identifiant non numérique (pseudo Telegram…)
            }
        }
        return false;
    }

    /* ---------- Agents et tri ---------- */

    /** Agents actifs qui répondent sur la messagerie (la vision répond par des photos analysées) */
    public static function agents() {
        $out = [];
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if ($eq->getConfiguration('msg_enable', 0) == 1) {
                $out[(string)$eq->getId()] = $eq;
            }
        }
        return $out;
    }

    public static function description($eq) {
        $d = trim((string)$eq->getConfiguration('msg_description', ''));
        return $d !== '' ? $d : (self::TYPE_DESCRIPTIONS[$eq->agentType()] ?? '');
    }

    /** Simple remerciement ou accord (« merci », « ok super », « 👍 ») : pas une demande */
    public static function isThanks($text) {
        $t = trim(preg_replace('/^\s*@\S+\s*/u', '', (string)$text));
        $t = mb_strtolower(trim(preg_replace('/[\s!.,…:;)(]+/u', ' ', $t)));
        if ($t === '') {
            return false;
        }
        if (preg_match('/^[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\s]+$/u', $t) === 1) {
            return true; // que des émojis
        }
        // quelques mots, tous de remerciement ou d'accord
        $ok = ['merci', 'mercii', 'beaucoup', 'bien', 'ok', 'okay', 'oki', 'd\'accord', 'daccord', 'dac', 'super', 'top', 'parfait', 'cool', 'génial', 'nickel', 'ça', 'ca', 'marche', 'reçu', 'vu', 'bravo', 'au', 'très', 'tres', 'impec', 'oui'];
        $w = preg_split('/\s+/u', $t);
        return count($w) <= 4 && count(array_diff($w, $ok)) === 0 && count(array_intersect($w, ['merci', 'mercii', 'super', 'top', 'parfait', 'cool', 'génial', 'nickel', 'reçu', 'bravo', 'impec', 'ok', 'okay', 'oki', 'marche', 'vu'])) > 0;
    }

    /** « @nom … » qui désigne un agent actif dont la messagerie n'est pas cochée ; null sinon */
    public static function namedButClosed($text, $agents) {
        if (!preg_match('/^\s*@([\p{L}\d_\-]+)/u', (string)$text, $m)) {
            return null;
        }
        $word = ollamaAgent::slug($m[1]);
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if (isset($agents[(string)$eq->getId()])) {
                continue;
            }
            if ($word === ollamaAgent::slug($eq->getName()) || $word === ollamaAgent::slug($eq->agentType())) {
                return $eq;
            }
        }
        return null;
    }

    private static function keywords($eq) {
        $k = [ollamaAgent::slug($eq->getName()), ollamaAgent::slug($eq->agentType())];
        foreach (self::TYPE_KEYWORDS[$eq->agentType()] ?? [] as $w) {
            if (strpos($w, ' ') === false) {
                $k[] = ollamaAgent::slug($w); // « @camera … », « recette: … »
            }
        }
        foreach (explode(',', (string)$eq->getConfiguration('msg_keywords', '')) as $w) {
            $w = ollamaAgent::slug($w);
            if ($w !== '') {
                $k[] = $w;
            }
        }
        return array_unique(array_filter($k));
    }

    /** Tous les mots-clés d'un agent, texte simple (sans accent), mots et expressions */
    public static function keywordList($eq) {
        $k = array_merge(self::TYPE_KEYWORDS[$eq->agentType()] ?? [], [$eq->getName(), $eq->agentType()]);
        foreach (preg_split('/[,;\n]+/', (string)$eq->getConfiguration('msg_keywords', '')) as $w) {
            $k[] = $w;
        }
        return array_values(array_unique(array_filter(array_map(function ($w) {
            return trim(str_replace('_', ' ', ollamaAgent::slug($w)));
        }, $k))));
    }

    /**
     * Tri sans IA : l'agent dont les mots-clés reviennent le plus dans le message (mot entier ou début de mot :
     * « machine » trouve « machines »). Égalité ou aucun mot : null (l'IA choisit).
     */
    public static function routeByKeywords($text, $agents) {
        $msg = ' ' . str_replace('_', ' ', ollamaAgent::slug($text)) . ' ';
        $scores = [];
        foreach ($agents as $id => $eq) {
            $n = 0;
            foreach (self::keywordList($eq) as $w) {
                if (mb_strlen($w) < 3) {
                    continue;
                }
                // expression : présente telle quelle ; mot : entier, ou début de mot pour les mots de 5 lettres et plus
                $re = '/ ' . preg_quote($w, '/') . (mb_strlen($w) >= 5 ? '' : ' ') . '/u';
                if (preg_match($re, $msg)) {
                    $n += strpos($w, ' ') !== false ? 2 : 1; // une expression compte plus
                }
            }
            if ($n > 0) {
                $scores[$id] = $n;
            }
        }
        if (empty($scores)) {
            return null;
        }
        arsort($scores);
        $top = array_slice($scores, 0, 2, true);
        $ids = array_keys($top);
        if (count($top) > 1 && $top[$ids[0]] == $top[$ids[1]]) {
            return null; // égalité : l'IA tranche
        }
        return $agents[$ids[0]];
    }

    /** « repas: …», « @agenda …» : agent choisi par le premier mot, retiré du message */
    public static function routeByPrefix($text, $agents) {
        if (!preg_match('/^\s*(@)?([\p{L}\d_\-]+)\s*([:,])?\s*(.*)$/su', $text, $m)) {
            return null;
        }
        if ($m[1] === '' && $m[3] === '') {
            return null; // il faut @mot ou mot: pour ne pas couper une phrase normale
        }
        $word = ollamaAgent::slug($m[2]);
        foreach ($agents as $eq) {
            if (in_array($word, self::keywords($eq), true) && trim($m[4]) !== '') {
                return [$eq, trim($m[4])];
            }
        }
        return null;
    }

    /** Mots d'appel (« @agent » par défaut : l'IA choisit ensuite le bon agent) */
    public static function triggerWords() {
        $raw = config::byKey('msg_trigger_words', 'ollamaAgent', '');
        if (trim((string)$raw) === '') {
            $raw = '@agent';
        }
        return array_values(array_filter(array_map(function ($w) {
            return trim(mb_strtolower($w));
        }, preg_split('/[,;\n]+/', (string)$raw)), 'strlen'));
    }

    /**
     * Le message appelle-t-il un agent ?
     * Retourne [true, texte sans le mot d'appel] ou [false, texte].
     * - « @agent … » ou « agent: … » (nom, type ou mot-clé d'un agent)
     * - un mot d'appel en début de message (« @agent … » par défaut), ou « @ … »
     * - /agents, /oublie
     * - la suite d'une conversation, si l'option est réglée (minutes)
     */
    public static function isCalled($text, $sender, $agents) {
        if (config::byKey('msg_trigger_mode', 'ollamaAgent', 'keyword') == 'always') {
            return [true, $text];
        }
        if (preg_match('#^\s*/#u', $text)) {
            return [true, $text];
        }
        if (self::routeByPrefix($text, $agents) !== null) {
            return [true, $text];
        }
        $low = mb_strtolower(ltrim($text));
        foreach (array_merge(self::triggerWords(), ['@']) as $w) {
            if (mb_strpos($low, $w) !== 0) {
                continue;
            }
            $rest = mb_substr(ltrim($text), mb_strlen($w));
            // le mot d'appel doit être un mot entier : « @agent combien… », « @agent: … » (pas « @agentcool »)
            if ($rest !== '' && !preg_match('/^[\s:,!?.\-]/u', $rest)) {
                continue;
            }
            $rest = trim(preg_replace('/^[\s:,!.\-]+/u', '', $rest));
            if ($rest !== '') {
                return [true, $rest];
            }
        }
        $minutes = (int)config::byKey('msg_followup_min', 'ollamaAgent', 0);
        if ($minutes > 0) {
            $last = self::lastRoute($sender);
            if (is_array($last) && time() - (int)($last['ts'] ?? 0) <= $minutes * 60) {
                return [true, $text]; // suite de conversation
            }
        }
        return [false, $text];
    }

    private static function lastRoute($sender) {
        $all = ollamaAgent::configArray('msg_last');
        $key = self::digits($sender) ?: (string)$sender;
        return (is_array($all) && isset($all[$key])) ? $all[$key] : null;
    }

    /** Réponse envoyée : la conversation reste ouverte à partir de maintenant */
    private static function touchRoute($sender) {
        $all = ollamaAgent::configArray('msg_last');
        $key = self::digits($sender) ?: (string)$sender;
        if (is_array($all) && isset($all[$key])) {
            $all[$key]['ts'] = time();
            config::save('msg_last', json_encode($all), 'ollamaAgent');
        }
    }

    private static function saveRoute($sender, $eq) {
        $all = ollamaAgent::configArray('msg_last');
        if (!is_array($all)) {
            $all = [];
        }
        $all[self::digits($sender) ?: (string)$sender] = ['agent' => $eq->getId(), 'ts' => time()];
        config::save('msg_last', json_encode($all), 'ollamaAgent');
    }

    private static function defaultAgent($agents) {
        $id = (string)config::byKey('msg_default_agent', 'ollamaAgent', '');
        if ($id !== '' && isset($agents[$id])) {
            return $agents[$id];
        }
        // le majordome d'abord, sinon un agent général
        foreach (['majordome', 'general'] as $type) {
            foreach ($agents as $eq) {
                if ($eq->agentType() == $type) {
                    return $eq;
                }
            }
        }
        return reset($agents);
    }

    /** Message court juste après une réponse (délai « suite sans mot d'appel », 15 min si 0) : la suite de la même conversation, chez le dernier agent */
    public static function followUp($text, $agents, $last) {
        $min = (int)config::byKey('msg_followup_min', 'ollamaAgent', 0);
        $window = $min > 0 ? $min * 60 : 900;
        if (!is_array($last) || !isset($agents[(string)$last['agent']]) || time() - (int)$last['ts'] > $window) {
            return null;
        }
        $words = preg_split('/\s+/u', trim((string)$text), -1, PREG_SPLIT_NO_EMPTY);
        return count($words) <= 6 ? $agents[(string)$last['agent']] : null;
    }

    /** Agent pour un message hors sujet : celui réglé par défaut, sinon un Majordome ou un agent général ; null sinon */
    private static function fallbackAgent($agents) {
        $id = (string)config::byKey('msg_default_agent', 'ollamaAgent', '');
        if ($id !== '' && isset($agents[$id])) {
            return $agents[$id];
        }
        foreach (['majordome', 'general'] as $type) {
            foreach ($agents as $eq) {
                if ($eq->agentType() == $type) {
                    return $eq;
                }
            }
        }
        return null;
    }

    /** Petit appel à Ollama (sans outils, réponse imposée) pour choisir l'agent */
    public static function routeByModel($text, $agents, $last) {
        $default = self::defaultAgent($agents);
        $model = trim((string)config::byKey('msg_router_model', 'ollamaAgent', ''));
        if ($model === '') {
            $model = $default->modelName();
        }
        $lines = [];
        foreach ($agents as $id => $eq) {
            $lines[] = $id . ' : ' . $eq->getName() . ' — ' . self::description($eq);
        }
        $hint = '';
        if (is_array($last) && isset($agents[(string)$last['agent']]) && time() - (int)$last['ts'] < 1800) {
            $hint = "\nLe message précédent, il y a " . max(1, round((time() - (int)$last['ts']) / 60)) . ' min, a été traité par ' . $last['agent'] . ' (' . $agents[(string)$last['agent']]->getName() . ") : si le nouveau message est la suite de cette conversation (« et samedi ? », « oui », « ajoute aussi… »), choisis-le.";
        }
        $payload = [
            'model' => $model,
            'stream' => false,
            'think' => false,
            'format' => ['type' => 'object', 'properties' => ['agent' => ['type' => 'string', 'enum' => array_merge(array_map('strval', array_keys($agents)), ['aucun'])]], 'required' => ['agent']],
            'options' => ['temperature' => 0],
            'messages' => [
                ['role' => 'system', 'content' => "Tu choisis quel assistant de la maison doit répondre au message. Réponds uniquement en JSON avec l'identifiant de l'assistant. "
                    . "Si aucun assistant ne s'occupe du sujet du message, réponds « aucun » : ne choisis jamais un assistant hors sujet.\nAssistants :\n" . implode("\n", $lines) . $hint],
                ['role' => 'user', 'content' => $text],
            ],
        ];
        $keep = $default->keepAliveDuring(); // l'agent choisi va souvent utiliser le même modèle juste après
        if ($keep !== null) {
            $payload['keep_alive'] = $keep;
        }
        for ($try = 0; $try < 5; $try++) {
            $res = ollamaAgent::chatOllama($payload, 60, true);
            if (!empty($res['interrupted'])) {
                ollamaAgent::waitPriority();
                continue;
            }
            break;
        }
        if ($res['ok']) {
            $data = json_decode(trim((string)($res['data']['message']['content'] ?? '')), true);
            $id = is_array($data) ? (string)($data['agent'] ?? '') : '';
            if (isset($agents[$id])) {
                return $agents[$id];
            }
            if ($id === 'aucun') {
                // hors sujet pour tous… sauf si c'est la suite d'une conversation récente
                if (is_array($last) && isset($agents[(string)$last['agent']]) && time() - (int)$last['ts'] < 1800) {
                    return $agents[(string)$last['agent']];
                }
                return null; // aucun agent pour ce sujet
            }
            log::add('ollamaAgent', 'warning', '[Messagerie] Tri illisible : ' . mb_substr((string)($res['data']['message']['content'] ?? ''), 0, 200));
        }
        if (is_array($last) && isset($agents[(string)$last['agent']])) {
            return $agents[(string)$last['agent']];
        }
        return $default;
    }

    /** Agent spécialisé (actif, autre que le Majordome) à qui le Majordome passe la question ; null s'il la garde */
    public static function delegate($text, $majordome, $useModel = true) {
        $spec = [];
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if ($eq->getId() != $majordome->getId() && !in_array($eq->agentType(), ['majordome', 'general'], true)) {
                $spec[(string)$eq->getId()] = $eq;
            }
        }
        if (empty($spec)) {
            return null;
        }
        // mots du sujet d'abord (« repas », « recette », « batterie »…), sinon l'IA tranche ; « aucun » → le Majordome répond.
        // Les mots du Majordome comptent aussi : « allume la lumière de la cuisine » (allume + lumière contre cuisine) reste chez lui
        $text = preg_replace('/^\s*@\S+\s*/u', '', (string)$text); // « @majordome » ne compte pas comme un mot du sujet
        $agent = self::routeByKeywords($text, $spec + [(string)$majordome->getId() => $majordome]);
        if ($agent !== null && (string)$agent->getId() === (string)$majordome->getId()) {
            log::add('ollamaAgent', 'info', '[Messagerie] Majordome : garde la question (ses mots l\'emportent)');
            return null;
        }
        $how = 'mots-clés';
        if ($agent === null && $useModel) {
            $agent = self::routeByModel($text, $spec, null);
            $how = 'IA';
        }
        $agent = ($agent !== null && isset($spec[(string)$agent->getId()])) ? $agent : null;
        log::add('ollamaAgent', 'info', '[Messagerie] Majordome : ' . ($agent !== null ? 'relaie à ' . $agent->getName() . ' (' . $how . ')' : 'garde la question (aucun agent du sujet parmi ' . implode(', ', array_map(function ($e) {
            return $e->getName() . ' [' . $e->agentType() . ']';
        }, $spec)) . ')'));
        return $agent;
    }

    /* ---------- Compréhension : le message rangé dans une fiche avant d'agir, question si pas clair, réponses retenues ---------- */

    const LEARN_KEY = 'msg_learned';

    private static function learnFold($t) {
        $t = mb_strtolower(trim(preg_replace('/^\s*@\S+\s*/u', '', (string)$t)));
        $t = strtr($t, ['à' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ù' => 'u', 'û' => 'u', 'ç' => 'c', '’' => "'"]);
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $t));
    }

    /** Façons de dire courantes (core/config/phrases.php) : [ce qu'on écrit (replié), ce que ça veut dire, qui s'en occupe] */
    public static function phrases() {
        static $p = null;
        if ($p === null) {
            $p = [];
            foreach (array_merge((array)(@include __DIR__ . '/../config/phrases.php'), (array)(@include __DIR__ . '/../config/phrases_plus.php')) as $x) {
                if (is_array($x) && count($x) >= 3) {
                    $p[] = [self::learnFold($x[0]), (string)$x[1], (string)$x[2], (string)($x[3] ?? '')];
                }
            }
        }
        return $p;
    }

    /** Les façons de dire les plus proches du message (mots en commun), comme exemples pour la fiche */
    private static function nearPhrases($text, $max = 30) {
        $w = array_filter(explode(' ', self::learnFold($text)), function ($x) {
            return strlen($x) >= 3;
        });
        $scored = [];
        foreach (self::phrases() as $i => $p) {
            $pw = explode(' ', $p[0] . ' ' . self::learnFold($p[1]));
            $scored[$i] = count(array_intersect($w, $pw));
        }
        arsort($scored);
        $out = [];
        foreach (array_slice($scored, 0, $max, true) as $i => $sc) {
            $out[] = self::phrases()[$i];
        }
        return $out;
    }

    /** Phrase reconnue telle quelle (apprise, sinon façon de dire courante) → ce qu'elle veut dire ; null sinon */
    public static function knownPhrase($text) {
        $k = self::learnFold($text);
        $l = self::learned();
        if (isset($l[$k])) {
            return $l[$k];
        }
        foreach (self::phrases() as $p) {
            if ($p[0] === $k) {
                return $p[1];
            }
        }
        return null;
    }

    /** Phrases apprises : ce que tu voulais dire, retenu après une question de précision */
    public static function learned() {
        $l = ollamaAgent::configArray(self::LEARN_KEY);
        return is_array($l) ? $l : [];
    }

    public static function learnSave($orig, $meant) {
        $l = self::learned();
        unset($l[self::learnFold($orig)]);
        $l[self::learnFold($orig)] = trim((string)$meant);
        $l = array_slice($l, -100, 100, true);
        config::save(self::LEARN_KEY, json_encode($l, JSON_UNESCAPED_UNICODE), 'ollamaAgent');
    }

    /**
     * Le message rangé dans une fiche par l'IA : type (question, action, info, discussion), phrase reformulée claire,
     * et, si on ne peut pas savoir ce que tu veux, la question à te poser. null = pas d'IA dispo (on continue comme avant).
     */
    public static function understand($text, $agents) {
        $default = self::defaultAgent($agents);
        $model = trim((string)config::byKey('msg_router_model', 'ollamaAgent', ''));
        if ($model === '') {
            $model = $default->modelName();
        }
        $ex = [];
        foreach (array_slice(self::learned(), -20, 20, true) as $k => $v) {
            $ex[] = '« ' . $k . ' » → « ' . $v . ' »';
        }
        $common = [];
        foreach (self::nearPhrases($text) as $p) {
            $common[] = '« ' . $p[0] . ' » → « ' . $p[1] . ' »';
        }
        $sys = "Tu reçois un message envoyé à la domotique de la maison. Range-le dans une fiche JSON, sans répondre au message.\n"
            . "- type : question (il demande une information : quand, combien, est-ce que, quel état…), action (il demande de faire quelque chose, maintenant ou à une heure), info (il te dit quelque chose : je rentre à 18h, je ne mange pas là), discussion (le reste : recette, conseil, bavardage).\n"
            . "- reformule : la même demande en une phrase courte et claire en français, sans rien ajouter ni retirer : mêmes appareils, pièces, heures, quantités. Une action à l'impératif (« allume le chauffage à 22h30 », « ferme les volets de l'étage », « lance le robot en aspiration seule »). Une question se termine par « ? ». Être à la consigne / au chaud à une heure = « allume le chauffage à HHhMM ».\n"
            . "- clair : false SEULEMENT si on ne peut pas savoir ce qu'il veut (appareil ou action impossible à deviner). Une demande précise est claire même si elle est mal écrite.\n"
            . "- question : si clair = false, une seule question courte pour préciser (avec 2 ou 3 choix si possible) ; sinon vide.\n"
            . "Appareils et sujets de la maison : chauffage (PAC), chauffe-eau, batterie et onduleur, voiture, volets, lumières, prises, robot ménage, piscine, machines à laver, repas et courses, caméras, alarme, agenda."
            . "\nPas clair (exemples) : « allume la lumière » sans pièce quand il y en a plusieurs → « Laquelle : salon, cuisine, couloir… ? » ; « ferme » tout seul → « Quoi : les volets, une fenêtre… ? ». Clair : « lance le robot », « je rentre à 18h », « on mange quoi ».\n"
            . "Façons de dire courantes (exemples) :\n" . implode("\n", $common)
            . (empty($ex) ? '' : "\nCe que l'utilisateur a déjà précisé (à suivre en priorité) :\n" . implode("\n", $ex));
        $payload = [
            'model' => $model,
            'stream' => false,
            'think' => false,
            'format' => ['type' => 'object', 'properties' => [
                'type' => ['type' => 'string', 'enum' => ['question', 'action', 'info', 'discussion']],
                'reformule' => ['type' => 'string'],
                'clair' => ['type' => 'boolean'],
                'question' => ['type' => 'string'],
            ], 'required' => ['type', 'reformule', 'clair', 'question']],
            'options' => ['temperature' => 0],
            'messages' => [['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => preg_replace('/^\s*@\S+\s*/u', '', $text)]],
        ];
        $keep = $default->keepAliveDuring();
        if ($keep !== null) {
            $payload['keep_alive'] = $keep;
        }
        $res = ['ok' => false];
        for ($try = 0; $try < 5; $try++) {
            $res = ollamaAgent::chatOllama($payload, 12, true); // 12 s au plus : sinon on fait sans fiche, on ne te fait pas attendre
            if (!empty($res['interrupted'])) {
                ollamaAgent::waitPriority();
                continue;
            }
            break;
        }
        $d = !empty($res['ok']) ? json_decode(trim((string)($res['data']['message']['content'] ?? '')), true) : null;
        if (!is_array($d) || trim((string)($d['reformule'] ?? '')) === '') {
            log::add('ollamaAgent', 'info', '[Compréhension] pas de fiche (IA indisponible ou réponse illisible) : message pris tel quel');
            return null;
        }
        $d['clair'] = !isset($d['clair']) || $d['clair'] === true || $d['clair'] === 'true';
        log::add('ollamaAgent', 'info', '[Compréhension] « ' . mb_substr($text, 0, 100) . ' » → ' . $d['type'] . ' : « ' . $d['reformule'] . ' »' . ($d['clair'] ? '' : ' (pas clair : ' . $d['question'] . ')'));
        return $d;
    }

    /** Réponses sans IA (chauffage, retour, robot) sur la phrase comprise ; true si c'est réglé */
    private static function quickAnswer($text, $sender) {
        $back = ollamaAgent::returnAnswer($text) ?? ollamaAgent::heatAnswer($text);
        if ($back !== null) {
            self::sendReply($back, $sender, 'Énergie');
            return true;
        }
        $rb = ollamaAgent::robotAnswer($text);
        if ($rb !== null) {
            self::sendReply($rb, $sender, 'Robot');
            return true;
        }
        return false;
    }

    /* ---------- Un agent pose une question : la réponse lui revient et il la retient ---------- */

    private static function askKey($sender) {
        return 'msg_agentask_' . (self::digits($sender) ?: md5((string)$sender));
    }

    /** La réponse d'un agent finit par une question (« … ? ») : on attend ta réponse 15 min */
    private static function noteAgentQuestion($message, $sender, $agentName) {
        $m = trim(preg_replace('/^\[[^\]]*\]\s*/u', '', $message));
        if ($agentName === '' || !preg_match('/\?\s*\)?\s*$/u', $m)) {
            return;
        }
        foreach (eqLogic::byType('ollamaAgent', true) as $e) {
            if ($e->getName() === $agentName && $e->memoryEnabled() && $e->notesWritable()) {
                $q = preg_split('/(?<=[.!])\s+/u', $m);
                config::save(self::askKey($sender), json_encode(['agent' => $e->getId(), 'q' => mb_substr(trim(end($q)), 0, 200), 'ts' => time()], JSON_UNESCAPED_UNICODE), 'ollamaAgent');
                return;
            }
        }
    }

    /** Ta réponse à la question d'un agent : retenue dans ses notes, puis il continue avec. [agent, texte pour lui] ou null */
    public static function agentQuestionAnswer($text, $sender) {
        $p = ollamaAgent::configArray(self::askKey($sender));
        if (!is_array($p) || time() - (int)($p['ts'] ?? 0) > 900 || preg_match('#^\s*[@/]#u', $text) || ollamaAgent::isQuestion($text)) {
            return null;
        }
        config::remove(self::askKey($sender), 'ollamaAgent');
        $agent = eqLogic::byId((int)$p['agent']);
        if (!is_object($agent) || !$agent->getIsEnable()) {
            return null;
        }
        $note = mb_substr('« ' . rtrim($p['q'], ' ?') . ' » : ' . trim($text), 0, 200);
        if (preg_match('/^(ok|oui|non|ouais|d accord|dac|merci|vas y|go|c est bon|bien sur|parfait|nickel|top|super)$/', self::learnFold($text))) {
            // « ok », « oui » : la réponse revient à l'agent, mais rien d'utile à retenir pour la prochaine fois
            return [$agent, 'Réponse à ta question « ' . $p['q'] . ' » : ' . trim($text) . '. Continue.'];
        }
        $agent->setNotes(array_slice(array_merge($agent->getNotes(), [$note]), -ollamaAgent::MAX_NOTES)); // pleine : la plus ancienne part
        log::add('ollamaAgent', 'info', '[Mémoire] ' . $agent->getName() . ' retient la réponse à sa question : ' . $note);
        return [$agent, 'Réponse à ta question « ' . $p['q'] . ' » : ' . trim($text) . ' (c\'est retenu dans tes notes). Fais maintenant ce qui était demandé.'];
    }

    /**
     * La phrase reformulée parle-t-elle de la même chose ? (l'IA a déjà transformé « je pars en vacances » en « ferme les volets de l'étage »)
     * Il faut au moins un mot qui compte, une heure ou un nombre en commun ; « consigne / chaud » et « chauffage » comptent comme le même sujet.
     */
    public static function sameSubject($orig, $new) {
        $syn = ['consigne' => 'chauffage', 'chaud' => 'chauffage', 'chaude' => 'chauffage', 'froid' => 'chauffage', 'pac' => 'chauffage', 'chauffe' => 'chauffage',
            'aspi' => 'robot', 'aspirateur' => 'robot', 'roborock' => 'robot', 'menage' => 'robot', 'lumieres' => 'lumiere', 'lampe' => 'lumiere', 'volets' => 'volet', 'fenetres' => 'fenetre'];
        $stop = ['est', 'sont', 'avec', 'pour', 'dans', 'quel', 'quelle', 'quels', 'quelles', 'cette', 'tout', 'tous', 'toutes', 'maintenant', 'merci', 'peux', 'veux', 'faire', 'fais', 'moi', 'nous'];
        $words = function ($t) use ($syn, $stop) {
            $out = [];
            foreach (explode(' ', self::learnFold($t)) as $w) {
                if (preg_match('/\d/', $w) || (strlen($w) >= 3 && !in_array($w, $stop, true))) {
                    $out[$syn[$w] ?? $w] = 1;
                }
            }
            return $out;
        };
        $a = $words($orig);
        $b = $words($new);
        return !empty(array_intersect_key($a, $b));
    }

    /** Question de précision en attente pour cet expéditeur (15 min) */
    private static function clarifyKey($sender) {
        return 'msg_clarify_' . (self::digits($sender) ?: md5((string)$sender));
    }

    private static function clarifyPending($sender) {
        $p = ollamaAgent::configArray(self::clarifyKey($sender));
        return (is_array($p) && time() - (int)($p['ts'] ?? 0) <= 900) ? $p : null;
    }

    /* ---------- Traitement d'un message (dans le worker, en arrière-plan) ---------- */

    public static function handleIncoming($text, $ctx) {
        $text = trim((string)$text);
        if (!is_array($ctx)) {
            $ctx = ['sender' => (string)$ctx];
        }
        $sender = (string)($ctx['sender'] ?? '');
        $profile = (string)($ctx['profile'] ?? '');
        if (!empty($ctx['from_cmd'])) {
            $from = self::cmdFrom(config::byKey('msg_from_cmd', 'ollamaAgent', ''));
            if (is_object($from)) {
                $sender = trim((string)$from->execCmd());
            }
        }
        log::add('ollamaAgent', 'info', '[Messagerie] Message de ' . ($sender !== '' ? $sender : '?') . ($profile !== '' ? ' (' . $profile . ')' : '') . ' : ' . mb_substr($text, 0, 150));
        if (!self::allowed($sender, $profile)) {
            log::add('ollamaAgent', 'warning', '[Messagerie] Expéditeur non autorisé, message ignoré. Pour l\'autoriser, ajoute dans « Expéditeurs autorisés » : ' . ($sender !== '' ? $sender : '(expéditeur inconnu)') . ($profile !== '' ? ' ou ' . $profile : ''));
            return;
        }
        // réponse à une question en attente (« Je propose… ») : oui, non ou une heure, sans mot d'appel
        $answer = ollamaAgent::answerQuestion($text);
        if ($answer !== null) {
            log::add('ollamaAgent', 'info', '[Messagerie] Réponse à la question de ' . $answer[0]->getName() . ' : ' . $text);
            self::sendReply($answer[1], $sender, $answer[0]->getName());
            return;
        }
        $agents = self::agents();
        if (empty($agents)) {
            log::add('ollamaAgent', 'warning', '[Messagerie] Aucun agent n\'a « Répond sur la messagerie » coché.');
            return;
        }
        $lower = mb_strtolower($text);
        if (in_array($lower, ['/agents', 'agents', 'agents ?', '/aide', 'aide'], true)) {
            $w = self::triggerWords();
            $l = ['Agents disponibles. Commence ton message par @nom pour en choisir un précis' . (config::byKey('msg_trigger_mode', 'ollamaAgent', 'keyword') == 'always' ? '' : ', ou par « ' . ($w[0] ?? '@agent') . ' » pour laisser l\'IA choisir') . ' :'];
            foreach ($agents as $eq) {
                $l[] = '@' . ollamaAgent::slug($eq->getName()) . ' — ' . self::description($eq);
            }
            self::sendReply(implode("\n", $l), $sender, 'Agents');
            return;
        }
        if (preg_match('#^\s*/(oublie|nouveau|nouvelle|reset)\b#iu', $text)) {
            $last = self::lastRoute($sender);
            if (is_array($last) && isset($agents[(string)$last['agent']])) {
                $agents[(string)$last['agent']]->clearHistory();
                self::sendReply('Nouvelle conversation avec ' . $agents[(string)$last['agent']]->getName() . '.', $sender, $agents[(string)$last['agent']]->getName());
            }
            return;
        }

        // réponse à une question de l'état de la maison (« oui », « non », « oui jusqu'à jeudi 18h ») : sans mot d'appel, sans IA
        $home = ollamaAgent::homeAnswer($text);
        if ($home !== null) {
            self::sendReply($home, $sender, 'Maison');
            return;
        }

        // « je rentre à 22h30 » : heure de retour notée pour le chauffage, sans IA
        $back = ollamaAgent::returnAnswer($text) ?? ollamaAgent::heatAnswer($text);
        if ($back !== null) {
            self::sendReply($back, $sender, 'Énergie');
            return;
        }
        // robot ménage : « lance le robot », « robot rentre à la base », « @robot passe dans la cuisine », « il en est où ? »
        $rb = ollamaAgent::robotAnswer($text);
        if ($rb !== null) {
            self::sendReply($rb, $sender, 'Robot');
            return;
        }

        // « 2 » juste après la liste des recettes : la 2e au menu
        if (class_exists('ollamaAgentRepas') && ($ch = ollamaAgentRepas::choisir($text)) !== null) {
            log::add('ollamaAgent', 'info', '[Messagerie] Choix de recette : ' . $text . ' → ' . $ch);
            self::touchRoute($sender);
            self::sendReply($ch, $sender, 'Repas');
            return;
        }
        // réponse à la question d'un agent (« quels volets sont à l'étage ? » → « Papa, Armand, Ami ») : il la retient et continue
        if (($qa = self::agentQuestionAnswer($text, $sender)) !== null) {
            log::add('ollamaAgent', 'info', '[Messagerie] Réponse à la question de ' . $qa[0]->getName() . ' : ' . $text);
            self::touchRoute($sender);
            $qa[0]->processOllamaRequest($qa[1], '', $qa[1], ['reply_to' => $sender]);
            return;
        }
        // réponse à ma question de précision (« lesquels ? » → « ceux de l'étage ») : je retiens ce que tu voulais dire
        $clarified = false;
        if (($p = self::clarifyPending($sender)) !== null && !preg_match('/^\s*[@\/]/u', $text)) {
            config::remove(self::clarifyKey($sender), 'ollamaAgent');
            $d = self::understand($p['text'] . ' (précision : ' . $text . ')', $agents);
            if ($d !== null && $d['clair']) {
                self::learnSave($p['text'], $d['reformule']);
                $text = $p['prefix'] . $d['reformule'];
                $clarified = true;
            } else {
                $text = $p['prefix'] . $p['text'] . ' (' . $text . ')';
            }
            $handled = self::quickAnswer($text, $sender);
            if ($handled) {
                return;
            }
        }

        list($called, $text) = self::isCalled($text, $sender, $agents);
        if (!$called && $clarified) {
            $called = true;
        }
        if (!$called) {
            log::add('ollamaAgent', 'debug', '[Messagerie] Message ignoré : pas d\'appel (« @agent … » ou « ' . implode(' » / « ', self::triggerWords()) . ' … »)');
            return;
        }
        if (self::isThanks($text)) {
            log::add('ollamaAgent', 'debug', '[Messagerie] Remerciement, pas de réponse : ' . $text);
            return; // « merci », « ok », « 👍 » : rien à demander à un agent
        }
        if (preg_match('#^\s*/appris\b(.*)$#iu', $text, $m)) {
            if (preg_match('/efface|oublie|vide/iu', $m[1])) {
                config::remove(self::LEARN_KEY, 'ollamaAgent');
                self::sendReply('👍 J\'ai oublié les phrases apprises.', $sender, '');
                return;
            }
            $l = self::learned();
            $out = [];
            foreach ($l as $k => $v) {
                $out[] = '• « ' . $k . ' » → ' . $v;
            }
            self::sendReply(empty($out) ? 'Rien d\'appris pour l\'instant.' : "Ce que j'ai appris :\n" . implode("\n", $out) . "\n« /appris efface » pour tout oublier.", $sender, '');
            return;
        }
        // compris d'abord : phrase déjà précisée → ce que tu voulais dire ; sinon fiche (question / action / info) et question si pas clair
        if (!$clarified && !preg_match('#^\s*/#u', $text) && self::followUp($text, $agents, self::lastRoute($sender)) === null) {
            preg_match('/^\s*@\S+\s*/u', $text, $pm);
            $prefix = $pm[0] ?? '';
            $learnedAs = self::knownPhrase($text);
            if ($learnedAs !== null) {
                log::add('ollamaAgent', 'info', '[Compréhension] phrase connue : « ' . $text . ' » → « ' . $learnedAs . ' »');
                $text = $prefix . $learnedAs;
            } elseif (mb_strlen(self::learnFold($text)) >= 12
                && ollamaAgentClaude::engineFor(self::defaultAgent($agents), $text, false)['engine'] !== 'claude' // Claude comprend et demande lui-même : pas d'appel Ollama en plus
                && (!is_object($kwa = self::routeByKeywords(trim(mb_substr($text, mb_strlen($prefix))), $agents)) || in_array($kwa->agentType(), ['majordome', 'general'], true))
                && ($d = self::understand($text, $agents)) !== null) {
                // fiche (un appel IA) seulement si le sujet n'est pas déjà clair : sujet d'un agent spécialisé (repas, énergie…) → direct
                if (!$d['clair'] && trim((string)$d['question']) !== '') {
                    config::save(self::clarifyKey($sender), json_encode(['text' => trim(mb_substr($text, mb_strlen($prefix))), 'prefix' => $prefix, 'ts' => time()], JSON_UNESCAPED_UNICODE), 'ollamaAgent');
                    self::sendReply('❓ ' . trim($d['question']), $sender, '');
                    return;
                }
                if (in_array($d['type'], ['action', 'question'], true) && self::sameSubject($text, $d['reformule'])) {
                    $text = $prefix . $d['reformule'];
                } elseif ($d['type'] !== 'discussion') {
                    log::add('ollamaAgent', 'info', '[Compréhension] reformulation écartée (hors sujet), message gardé tel quel');
                }
            }
            if (self::quickAnswer($text, $sender)) {
                return;
            }
        }

        $route = self::routeByPrefix($text, $agents);
        if ($route === null && ($off = self::namedButClosed($text, $agents)) !== null) {
            // « @majordome … » vers un agent qui n'accepte pas les messages : on le dit au lieu de l'envoyer à un autre
            log::add('ollamaAgent', 'info', '[Messagerie] ' . $off->getName() . ' nommé mais messagerie non cochée');
            self::sendReply('« ' . $off->getName() . ' » ne reçoit pas les messages : coche « Répond sur la messagerie » dans cet agent (onglet Messagerie & programmation), puis renvoie ton message.', $sender, '');
            return;
        }
        if ($route !== null) {
            list($agent, $text) = $route;
            $how = 'choisi par le message';
        } elseif (count($agents) == 1) {
            $agent = reset($agents);
            $how = 'seul agent';
        } elseif (($kw = self::routeByKeywords($text, $agents)) !== null) {
            $agent = $kw;
            $how = 'mots-clés';
        } elseif (($follow = self::followUp($text, $agents, self::lastRoute($sender))) !== null) {
            // « enregistre-la », « oui », « et pour 2 ? » juste après une réponse : même agent, sans demander à l'IA
            $agent = $follow;
            $how = 'suite de la conversation';
        } else {
            $agent = self::routeByModel($text, $agents, self::lastRoute($sender));
            $how = 'choisi par l\'IA';
            if ($agent === null) {
                // hors sujet pour tous : agent par défaut réglé, sinon Majordome / général, sinon on le dit
                $agent = self::fallbackAgent($agents);
                $how = 'aucun agent du sujet, agent par défaut';
                if ($agent === null) {
                    log::add('ollamaAgent', 'info', '[Messagerie] Aucun agent pour : ' . mb_substr($text, 0, 120));
                    self::sendReply('Aucun de mes agents ne s\'occupe de ça. Agents : ' . implode(', ', array_map(function ($eq) {
                        return $eq->getName() . ' (' . self::description($eq) . ')';
                    }, $agents)) . '. Pour une question sur toute la maison, crée un agent Majordome ou choisis un « agent par défaut » dans la configuration.', $sender, '');
                    return;
                }
            }
        }
        // Majordome (ou agent général) : si la question revient à un agent spécialisé (repas, énergie, vision…), il lui passe la main
        // C'est le patron : on ne parle qu'à lui, il passe le travail à l'agent du sujet sans le dire. Appelé par son nom (« @majordome … »)
        // ou par ses mots (« ouvre les volets ») : il ne relaie que sur les mots d'un autre agent, sans demander à l'IA (qui se trompait)
        if (in_array($agent->agentType(), ['majordome', 'general'], true)) {
            $spec = self::delegate($text, $agent, !in_array($how, ['mots-clés', 'choisi par le message'], true));
            if ($spec !== null) {
                $agent = $spec;
                $how .= ', relayé par le Majordome';
            }
        }
        log::add('ollamaAgent', 'info', '[Messagerie] → ' . $agent->getName() . ' (' . $how . ')');
        self::saveRoute($sender, $agent);

        if (config::byKey('msg_ack', 'ollamaAgent', 0) == 1) {
            self::sendReply('⏳ ' . $agent->getName() . ' réfléchit…', $sender, $agent->getName());
        }
        if ($agent->agentType() == 'vision') {
            // agent Vision : photo de ses caméras maintenant, analysée selon la demande
            $agent->photosNow($text);
            return;
        }
        $agent->processOllamaRequest($text, '', $text, ['reply_to' => $sender]);
    }

    /** Commande d'envoi : « Envoyer un message » de jeeWhatsapp, sinon la commande choisie */
    private static function replyCmd() {
        $jw = self::jwEq();
        if ($jw !== null) {
            $cmd = $jw->getCmd('action', 'send_message');
            return is_object($cmd) ? $cmd : null;
        }
        $cmd = self::cmdFrom(config::byKey('msg_reply_cmd', 'ollamaAgent', ''));
        return (is_object($cmd) && $cmd->getType() == 'action') ? $cmd : null;
    }

    /** Envoie la réponse : dans le groupe canal jeeWhatsapp (ou en privé à l'expéditeur), sinon avec la commande choisie */
    public static function sendReply($message, $sender, $agentName) {
        self::touchRoute($sender); // le délai « suite sans mot d'appel » part de la réponse, pas de la question
        self::noteAgentQuestion((string)$message, $sender, (string)$agentName);
        $cmd = self::replyCmd();
        if (!is_object($cmd)) {
            log::add('ollamaAgent', 'warning', '[Messagerie] Pas de commande de réponse valide : réponse non envoyée.');
            return;
        }
        if (self::jwEq() !== null) {
            // jeeWhatsapp : titre vide = groupe canal ; titre = numéro = message privé
            $title = (config::byKey('msg_private', 'ollamaAgent', 0) == 1 && $sender !== '' && strpos($sender, '@lid') === false) ? $sender : '';
        } else {
            $title = strtr((string)config::byKey('msg_reply_title', 'ollamaAgent', ''), ['#agent#' => $agentName, '#expediteur#' => $sender]);
        }
        if (config::byKey('msg_prefix_agent', 'ollamaAgent', 1) == 1 && $agentName !== '') {
            $message = '[' . $agentName . '] ' . $message;
        }
        try {
            $cmd->execCmd(['title' => $title, 'message' => $message]);
            log::add('ollamaAgent', 'debug', '[Messagerie] Réponse envoyée via #' . $cmd->getId() . '#' . ($title !== '' ? ' à ' . $title : ' (groupe canal)'));
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'error', '[Messagerie] Envoi impossible : ' . $e->getMessage());
        }
    }

    public static function replyCmdId() {
        $cmd = self::replyCmd();
        return is_object($cmd) ? (string)$cmd->getId() : '';
    }

    /** Avertissements affichés dans la configuration (doublons de réponses) */
    public static function warnings() {
        $w = [];
        $jw = self::jwEq();
        if ($jw !== null && $jw->getConfiguration('interactions_enabled', 0) == 1 && trim((string)$jw->getConfiguration('interaction_keyword', '')) === '') {
            $w[] = "Les interactions de jeeWhatsapp sont actives sans mot-clé : Jeedom et les agents risquent de répondre tous les deux. Désactive-les ou mets un mot-clé (ex. /jeedom) dans l'équipement jeeWhatsapp.";
        }
        return $w;
    }
}
