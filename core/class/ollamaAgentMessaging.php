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
        'majordome' => 'toute question sur la maison, il trouve la réponse dans Jeedom et les caméras (où est le chien, températures, qui est là, état des équipements) ; la maison au quotidien : lumières, volets, portes et fenêtres, départ et retour, routines du matin et du soir, présence, alarme armée ou non, état général',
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
            'piscine', 'filtration', 'voiture', 'borne', 'recharge', 'recharger', 'solcast', 'prevision solaire', 'delester'],
        'agenda' => ['agenda', 'calendrier', 'rendez vous', 'rdv', 'evenement', 'planning', 'sortie', 'absence', 'absent', 'vacances', 'conge', 'conges', 'anniversaire', 'invite', 'invites',
            'rugby', 'foot', 'football', 'match', 'entrainement', 'sport', 'ecole', 'garde', 'semaine paire', 'semaine impaire', 'rappel', 'noter', 'note'],
        'surveillance' => ['jeedom', 'panne', 'hors ligne', 'offline', 'pile', 'piles', 'batterie faible', 'equipement', 'equipements', 'zigbee', 'zwave', 'z wave', 'wifi', 'serveur', 'serveurs',
            'proxmox', 'demon', 'demons', 'plugin', 'plugins', 'log', 'logs', 'erreur', 'erreurs', 'communication', 'capteur', 'sonde', 'ne repond plus', 'mise a jour', 'sauvegarde', 'backup',
            'disque', 'memoire', 'cpu', 'sante'],
        'vision' => ['camera', 'cameras', 'photo', 'photos', 'image', 'images', 'video', 'videos', 'filme', 'regarde', 'dehors', 'devant', 'portail', 'jardin', 'qui est la', 'qui a sonne',
            'quelqu un', 'intrusion', 'intrus', 'radar', 'radars', 'sonnette', 'interphone', 'livreur', 'colis', 'rodeur', 'frigate', 'analyse d image', 'analyse image', 'voir',
            'ou est', 'ou sont', 'chien', 'chat', 'animal', 'animaux', 'cherche', 'trouve'],
        'majordome' => ['maison', 'lumiere', 'lumieres', 'lampe', 'eteindre', 'allumer', 'volet', 'volets', 'ouvrir', 'fermer', 'porte', 'fenetre', 'fenetres', 'depart', 'retour',
            'routine', 'bonjour', 'bonne nuit', 'reveil', 'chez moi', 'presence', 'alarme', 'alexa', 'scenario', 'mode nuit', 'mode absent'],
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

    /** Réponse envoyée : la conversation reste ouverte à partir de maintenant, et on retient quel agent a répondu quoi */
    private static function touchRoute($sender, $agentName = '', $message = '') {
        $all = ollamaAgent::configArray('msg_last');
        $key = self::digits($sender) ?: (string)$sender;
        if (!is_array($all) || !isset($all[$key])) {
            return;
        }
        $now = time();
        $all[$key]['ts'] = $now;
        $id = '';
        if ($agentName !== '' && mb_strpos(ltrim((string)$message), '⏳') !== 0) {
            foreach (self::agents() as $aid => $eq) {
                if ($eq->getName() === $agentName) {
                    $id = (string)$aid;
                    break;
                }
            }
        }
        if ($id === '') {
            // message du système (« ⏳ réfléchit… », liste, erreur) : la conversation reste ouverte, sans changer les réponses retenues
            config::save('msg_last', json_encode($all, JSON_UNESCAPED_UNICODE), 'ollamaAgent');
            return;
        }
        $recent = is_array($all[$key]['recent'] ?? null) ? $all[$key]['recent'] : [];
        foreach ($recent as $rid => $r) {
            if ($now - (int)($r['ts'] ?? 0) > 3600) {
                unset($recent[$rid]);
            }
        }
        $recent[$id] = ['ts' => $now, 'reply' => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)$message)), 0, 300)];
        $all[$key]['recent'] = $recent;
        config::save('msg_last', json_encode($all, JSON_UNESCAPED_UNICODE), 'ollamaAgent');
    }

    private static function saveRoute($sender, $eq) {
        $all = ollamaAgent::configArray('msg_last');
        if (!is_array($all)) {
            $all = [];
        }
        $key = self::digits($sender) ?: (string)$sender;
        $recent = is_array($all[$key]['recent'] ?? null) ? $all[$key]['recent'] : [];
        $all[$key] = ['agent' => $eq->getId(), 'ts' => time(), 'recent' => $recent];
        config::save('msg_last', json_encode($all, JSON_UNESCAPED_UNICODE), 'ollamaAgent');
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

    /** Agents qui ont répondu récemment (délai « suite sans mot d'appel », 15 min par défaut) : [id => ['ts', 'reply']], le plus récent d'abord */
    public static function recentAgents($agents, $last, $window = null) {
        if ($window === null) {
            $min = (int)config::byKey('msg_followup_min', 'ollamaAgent', 0);
            $window = $min > 0 ? $min * 60 : 900; // même délai que la « suite sans mot d'appel »
        }
        $out = [];
        foreach ((is_array($last) && is_array($last['recent'] ?? null)) ? $last['recent'] : [] as $id => $r) {
            if (isset($agents[(string)$id]) && time() - (int)($r['ts'] ?? 0) <= $window) {
                $out[(string)$id] = $r;
            }
        }
        if (empty($out) && is_array($last) && isset($agents[(string)$last['agent']]) && time() - (int)$last['ts'] <= $window) {
            $out[(string)$last['agent']] = ['ts' => (int)$last['ts'], 'reply' => ''];
        }
        uasort($out, function ($a, $b) {
            return (int)$b['ts'] - (int)$a['ts'];
        });
        return $out;
    }

    /**
     * Message court juste après une réponse (moins de 15 min) : la suite d'une conversation.
     * Un seul agent a répondu récemment : c'est lui. Plusieurs : l'IA choisit d'après leur dernière réponse (ou « nouvelle demande » → tri normal).
     */
    public static function followUp($text, $agents, $last) {
        $words = preg_split('/\s+/u', trim((string)$text), -1, PREG_SPLIT_NO_EMPTY);
        if (count($words) > 6) {
            return null;
        }
        $recent = self::recentAgents($agents, $last);
        if (empty($recent)) {
            return null;
        }
        if (count($recent) == 1) {
            return $agents[(string)key($recent)];
        }
        return self::routeRecent($text, $agents, $recent);
    }

    /** Plusieurs conversations en cours : l'IA choisit celle que le message continue (sinon la plus récente) */
    public static function routeRecent($text, $agents, $recent) {
        $first = $agents[(string)key($recent)];
        $model = trim((string)config::byKey('msg_router_model', 'ollamaAgent', '')) ?: self::defaultAgent($agents)->modelName();
        $lines = [];
        foreach ($recent as $id => $r) {
            $lines[] = $id . ' : ' . $agents[$id]->getName() . ' (' . self::description($agents[$id]) . '), il y a ' . max(1, round((time() - (int)$r['ts']) / 60)) . ' min, a répondu : « ' . ((string)($r['reply'] ?? '') !== '' ? $r['reply'] : '…') . ' »';
        }
        $payload = [
            'model' => $model,
            'stream' => false,
            'think' => false,
            'format' => ['type' => 'object', 'properties' => ['agent' => ['type' => 'string', 'enum' => array_merge(array_map('strval', array_keys($recent)), ['nouveau'])]], 'required' => ['agent']],
            'options' => ['temperature' => 0],
            'messages' => [
                ['role' => 'system', 'content' => "Plusieurs assistants de la maison viennent de répondre à l'utilisateur. Son nouveau message, court, est la suite d'une de ces conversations. "
                    . "Choisis l'assistant dont la dernière réponse est continuée (« enregistre-la » → celui qui a proposé une recette, « et demain ? » → celui qui parlait de la journée). Si c'est en fait une nouvelle demande sans lien avec ces réponses, réponds « nouveau ». Réponds uniquement en JSON.\nConversations :\n" . implode("\n", $lines)],
                ['role' => 'user', 'content' => $text],
            ],
        ];
        for ($try = 0; $try < 5; $try++) {
            $res = ollamaAgent::chatOllama($payload, 60, true);
            if (empty($res['interrupted'])) {
                break;
            }
            ollamaAgent::waitPriority();
        }
        if (!empty($res['ok'])) {
            $data = json_decode(trim((string)($res['data']['message']['content'] ?? '')), true);
            $id = is_array($data) ? (string)($data['agent'] ?? '') : '';
            if (isset($recent[$id])) {
                return $agents[$id];
            }
            if ($id === 'nouveau') {
                return null; // nouvelle demande : tri normal
            }
        }
        log::add('ollamaAgent', 'debug', '[Messagerie] Suite : choix impossible entre ' . count($recent) . ' conversations, la plus récente est gardée');
        return $first;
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

        list($called, $text) = self::isCalled($text, $sender, $agents);
        if (!$called) {
            log::add('ollamaAgent', 'debug', '[Messagerie] Message ignoré : pas d\'appel (« @agent … » ou « ' . implode(' » / « ', self::triggerWords()) . ' … »)');
            return;
        }

        $route = self::routeByPrefix($text, $agents);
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
        self::touchRoute($sender, $agentName, $message); // le délai « suite sans mot d'appel » part de la réponse, pas de la question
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
