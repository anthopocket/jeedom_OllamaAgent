<?php
/* Lecture de Jeedom pour l'IA : commandes cochées, plugins, dossier donné à Claude */

trait ollamaAgentContext {

    public static function dateContext() {
        $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
        $week = (int)date('W');
        return 'Date et heure actuelles : ' . $jours[(int)date('w')] . ' ' . date('d/m/Y H:i') . ' (' . date('Y-m-d') . '), semaine ISO ' . $week . ' (' . ($week % 2 == 0 ? 'paire' : 'impaire') . ').';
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

    /** Où est l'équipement, objets parents compris : « Maison › Étage › Chambre Papa » (pour savoir sans demander ce qui est à l'étage) */
    public static function eqPlace($eq) {
        if (!is_object($eq) || !method_exists($eq, 'getObject')) {
            return '';
        }
        $names = [];
        $o = $eq->getObject();
        for ($i = 0; is_object($o) && $i < 6; $i++) {
            array_unshift($names, $o->getName());
            $o = method_exists($o, 'getFather') ? $o->getFather() : null;
        }
        return implode(' › ', $names);
    }

    private static function cmdLine($cmd, $max = 300) {
        $eq = $cmd->getEqLogic();
        $eqName = is_object($eq) ? $eq->getHumanName() : '';
        $val = ollamaAgentData::isSecretName($cmd->getName()) ? '***' : self::shortValue($cmd->execCmd(), $max);
        $unit = $cmd->getUnite();
        $date = $cmd->getValueDate();
        return '- #' . $cmd->getId() . ' ' . $eqName . '[' . $cmd->getName() . '] = ' . $val . ($unit !== '' ? ' ' . $unit : '') . ($date ? ' (' . date('d/m H:i', strtotime($date)) . ')' : '');
    }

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

    /** Rôle du majordome : il fait le lien entre les agents au lieu de refaire leur travail */
    const MAJORDOME_ROLE = "Tu es le majordome de la maison, le seul à qui l'utilisateur parle : les autres agents (Énergie, Repas, Surveillance, Vision, Robot, Piscine…) travaillent pour toi. "
        . "Pour l'énergie, les repas, la santé de Jeedom et les caméras, appuie-toi sur leurs derniers résultats (partie « LES AUTRES AGENTS ») et sur l'état réel des appareils, au lieu de tout recalculer. "
        . "Ne renvoie jamais l'utilisateur vers un autre agent (pas de « écris à @Énergie », « demande à l'agent… ») : réponds toi-même, ou fais-le avec tes outils (chauffage, actions, rappels…). Si tu ne peux pas, dis-le en une phrase. "
        . "Ton domaine à toi : les questions qui touchent plusieurs sujets, le résumé de la journée, et le confort de la maison (lumières, volets, départ et retour). "
        . "Un repas isolé pris dehors (« je ne mange pas là demain midi ») : absence_repas. "
        . "Ne parle que de ce qui figure dans les données : un appareil de l'agent Énergie (chauffage, chauffe-eau, piscine…) n'existe pour toi que s'il est dans ses « Appareils qu'il pilote » ; sinon n'en dis rien, et n'invente pas de cause à une panne : rapporte ce que disent les agents (pile vide, hors ligne depuis…). "
        . "« je suis là dans 10 min », « j'arrive », « je rentre », « je suis sur la route » = retour. Un départ habituel (« je pars », « je vais au boulot ») ne change pas l'état : la maison reste Normal. "
        . "État absent seulement pour une soirée ou une nuit dehors (« je dors chez Charlotte ») ; vacances pour plusieurs jours (« vacances jusqu'à jeudi »). "
        . "Ce que dit l'utilisateur passe avant la présence détectée : la géolocalisation peut être en retard, ou il prépare son départ depuis la maison ; ne lui oppose jamais la présence. "
        . "Nuit dehors, vacances, ou retour pendant une absence : change l'état de la maison (etat_maison) et dis-le en une phrase ; les repas suivent tout seuls. "
        . "Si le sens n'est pas clair, pose une seule question courte, sans rien faire ni rien lister. Le dernier message compte plus que la conversation d'avant. "
        . "Ne parle pas des alertes passées (intrusion, démon, veilles…) : l'utilisateur les a déjà reçues. "
        . "Ne propose ni règle ni action qu'on ne t'a pas demandée : ce qui est programmé se fait tout seul, n'en parle pas ; ce qui ne l'est pas, n'en parle pas non plus. "
        . "Sur la messagerie, sois court : 6 points au plus, le plus important d'abord, sans dire ce qui va bien.";

    /** Ce que les autres agents savent : dernier résultat, état utile et journal des dernières 24 h */
    public function agentsDigest() {
        $infos = [
            'energie' => ['en_present' => 'Quelqu\'un à la maison (1 = oui, 0 = non)', 'en_retour_proche' => 'Retour à la maison bientôt (1 = oui)', 'en_decision' => 'Dernière décision', 'en_surplus' => 'Surplus (W)', 'en_achat' => 'Achat réseau (W)', 'en_soc_nuit' => 'Batterie au plus bas la nuit prochaine (%, prévision)',
                'en_prod_restante' => 'Production restante aujourd\'hui (kWh)', 'en_prod_demain' => 'Production prévue demain (kWh)'],
            'surveillance' => ['sante_resume' => 'Santé de Jeedom'],
        ];
        $journal = self::journalTail(86400);
        $out = [];
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if ($eq->getId() == $this->getId() || $eq->agentType() == 'majordome') {
                continue;
            }
            $type = $eq->agentType();
            $l = ['• ' . $eq->getName() . ' (' . (self::AGENT_TYPES[$type][0] ?? $type) . ')'];
            if ($type == 'energie') {
                // ce qu'il pilote vraiment : seuls ces appareils existent pour toi (pas de chauffage s'il n'y est pas)
                $names = $eq->pilotedDevices();
                $l[] = '  Appareils qu\'il pilote (règles actives) : ' . (empty($names) ? 'aucun' : implode(', ', $names));
            }
            foreach ($infos[$type] ?? [] as $lid => $label) {
                $c = $eq->getCmd('info', $lid);
                $v = is_object($c) ? trim((string)$c->execCmd()) : '';
                if ($v !== '') {
                    $l[] = '  ' . $label . ' : ' . mb_substr($v, 0, 300);
                }
            }
            if ($type == 'repas' && !$this->repasEnabled()) {
                try {
                    if (ollamaAgentRepas::disponible()) {
                        $l[] = '  Repas du jour : ' . mb_substr(preg_replace('/\s+/u', ' ', ollamaAgentRepas::jour('', false)), 0, 600);
                    }
                } catch (Throwable $e) {
                }
            }
            $c = in_array($type, ['vision', 'surveillance'], true) ? null : $eq->getCmd('info', 'reponse'); // pas d'alertes passées
            $v = is_object($c) ? trim(preg_replace('/\s+/u', ' ', (string)$c->execCmd())) : '';
            if ($v !== '') {
                $d = method_exists($c, 'getValueDate') ? (string)$c->getValueDate() : '';
                $l[] = '  Dernière réponse' . ($d !== '' ? ' (' . substr($d, 0, 16) . ')' : '') . ' : ' . mb_substr($v, 0, 300);
            }
            // journal des 24 h : seulement l'énergie et les repas (les alertes passées, l'utilisateur les a déjà reçues)
            $j = in_array($type, ['energie', 'repas'], true) ? array_slice($journal[$eq->getName()] ?? [], -6) : [];
            if (!empty($j)) {
                $l[] = '  Journal des dernières 24 h :';
                foreach ($j as $line) {
                    $l[] = '    ' . $line;
                }
            }
            $out[] = implode("\n", $l);
        }
        return empty($out) ? '' : self::maskIps(implode("\n", $out));
    }

    private static function maskIps($txt) {
        return preg_replace('/\b\d{1,3}(\.\d{1,3}){3}(:\d+)?\b/', '[adresse]', (string)$txt);
    }

    /** Lignes récentes du journal des agents : [nom de l'agent => ['HH:MM texte', …]] */
    public static function journalTail($seconds) {
        $file = log::getPathToLog('ollamaAgent_journal');
        if (!is_file($file)) {
            return [];
        }
        $size = filesize($file);
        $h = @fopen($file, 'r');
        if (!$h) {
            return [];
        }
        fseek($h, max(0, $size - 200000));
        $raw = stream_get_contents($h);
        fclose($h);
        $out = [];
        $from = time() - $seconds;
        foreach (explode("\n", (string)$raw) as $line) {
            if (!preg_match('/^\[(\d{4}-\d\d-\d\d \d\d:\d\d):\d\d\]\[[A-Z]+\]\s*:?\s*\[([^\]]+)\]\s*(.+)$/u', $line, $m)) {
                continue;
            }
            $t = strtotime($m[1]);
            if ($t === false || $t < $from || strpos($m[3], 'Test') === 0) {
                continue;
            }
            $out[$m[2]][] = substr($m[1], 11) . ' ' . mb_substr(trim($m[3]), 0, 200);
        }
        return $out;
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
        if ($this->agentType() == 'piscine') {
            $parts[] = '--- PISCINE MAINTENANT (valeurs réelles de la sonde et de la pompe) ---' . "\n" . $this->poolNow();
        }
        if ($this->agentType() == 'robot' && ($rn = $this->robotNow()) !== '') {
            $parts[] = '--- ROBOT MAINTENANT (état réel lu sur ses commandes info) ---' . "\n" . $rn;
        }
        if (in_array($this->agentType(), ['energie', 'majordome', 'general'], true)) {
            try {
                $now = $this->agentType() == 'energie' ? $this->devicesNow() : self::energyDevicesNow();
                if ($now !== '') {
                    $parts[] = '--- APPAREILS MAINTENANT (état réel lu sur les commandes info : la seule source pour dire si un appareil marche ; ne le déduis jamais des règles ni de la présence) ---' . "\n" . $now;
                }
            } catch (Throwable $e) {
            }
        }
        return implode("\n\n", $parts);
    }

    /**
     * Dossier préparé par l'agent pour Claude : Claude ne lit rien dans Jeedom,
     * c'est le plugin qui lui donne les infos (plugins autorisés, repas, agenda, santé de Jeedom, état de la maison).
     * Les adresses IP ne sont jamais envoyées (retirées de la santé).
     */
    /** Jours cités dans la demande (« demain », « jeudi », « 31/12 ») : dates AAAA-MM-JJ, aujourd'hui exclu, 2 au plus */
    public static function joursCites($text) {
        $t = ' ' . self::homeFold((string)$text) . ' ';
        $out = [];
        if (preg_match('/ apres[ -]demain /', $t)) {
            $out[] = date('Y-m-d', strtotime('+2 days'));
        } elseif (preg_match('/ demain /', $t)) {
            $out[] = date('Y-m-d', strtotime('+1 day'));
        }
        $noms = ['lundi' => 1, 'mardi' => 2, 'mercredi' => 3, 'jeudi' => 4, 'vendredi' => 5, 'samedi' => 6, 'dimanche' => 7];
        foreach ($noms as $n => $num) {
            if (preg_match('/ ' . $n . ' /', $t)) {
                $d = ($num - (int)date('N') + 7) % 7;
                $out[] = date('Y-m-d', strtotime('+' . ($d == 0 ? 7 : $d) . ' days'));
            }
        }
        if (preg_match_all('/ (\d{1,2})\/(\d{1,2}) /', $t, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $x) {
                $ts = mktime(12, 0, 0, (int)$x[2], (int)$x[1], (int)date('Y'));
                if ($ts < strtotime('today')) {
                    $ts = mktime(12, 0, 0, (int)$x[2], (int)$x[1], (int)date('Y') + 1);
                }
                $out[] = date('Y-m-d', $ts);
            }
        }
        $out = array_values(array_unique(array_filter($out, function ($d) {
            return $d !== date('Y-m-d');
        })));
        return array_slice($out, 0, 2);
    }

    private function claudeDossier($alreadyInjected, $prompt = '') {
        $parts = [];
        $add = function ($title, $text) use (&$parts) {
            $text = trim((string)$text);
            if ($text !== '') {
                // le régime et le plan passent en entier (règles à respecter), le reste est limité
                $parts[] = '--- ' . $title . ' ---' . "\n" . mb_substr($text, 0, strpos($title, 'RÉGIME') === 0 ? 20000 : (preg_match('/^(REPAS DU|RECETTE)/u', $title) ? 12000 : 5000));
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
            // Claude ne peut rien lire de plus : le détail des jours cités (plats, ingrédients, préparation) et de la recette nommée
            foreach (self::joursCites($prompt) as $d) {
                $repas['REPAS DU ' . $d] = ['repas_jour', ['date' => $d]];
            }
            if ($prompt !== '' && ollamaAgentRepas::disponible()) {
                $mots = array_filter(preg_split('/[^a-z0-9]+/', self::homeFold($prompt)), function ($w) {
                    return mb_strlen($w) >= 4 && !in_array($w, ['recette', 'recettes', 'donne', 'avec', 'pour', 'midi', 'soir', 'quantites', 'jeudi', 'lundi', 'mardi', 'mercredi', 'vendredi', 'samedi', 'dimanche', 'demain'], true);
                });
                $best = null;
                $bestN = 1;
                foreach (repas::recettes() as $r) {
                    $nom = ' ' . self::homeFold($r['nom']) . ' ';
                    $n = 0;
                    foreach ($mots as $w) {
                        if (strpos($nom, $w) !== false) {
                            $n++;
                        }
                    }
                    if ($n > $bestN) {
                        $best = $r;
                        $bestN = $n;
                    }
                }
                if ($best !== null) {
                    $repas['RECETTE « ' . $best['nom'] . ' »'] = ['repas_recette', ['id' => $best['id']]];
                }
            }
            foreach ($repas as $title => $t) {
                $add($title, $this->executeToolCall($t[0], $t[1], []));
            }
        }
        if ($this->hasFeature('agenda')) {
            $add('AGENDA (14 prochains jours)', self::agendaRead('today', '+14 days'));
        }
        // santé de Jeedom (équipements hors ligne, serveurs, démons, piles), sans les adresses IP
        if ($this->hasFeature('health') || in_array($this->agentType(), ['surveillance', 'majordome', 'general'], true)) {
            try {
                $txt = self::healthText(self::getHealth(), true);
                $txt = preg_replace('/\b\d{1,3}(\.\d{1,3}){3}(:\d+)?\b/', '[adresse]', $txt);
                $add('SANTÉ DE JEEDOM (contrôle une fois par jour à 3 h, ou à la demande)', $txt);
            } catch (Throwable $e) {
                log::add('ollamaAgent', 'warning', '[Santé] ' . $e->getMessage());
            }
        }
        // état de la maison pour le majordome : présence, alarme, départ/retour, températures
        if ($this->agentType() == 'majordome') {
            try {
                $l = [];
                $hv = $this->homeVars();
                foreach (['present' => 'Quelqu\'un à la maison', 'alarme' => 'Alarme armée', 'jour_travail' => 'Jour de travail', 'retour_proche' => 'Retour bientôt'] as $k => $t) {
                    if (isset($hv[$k])) {
                        $l[] = $t . ' : ' . ($hv[$k][0] ? 'oui' : 'non');
                    }
                }
                foreach (['depuis_depart' => 'Parti depuis', 'depuis_retour' => 'Rentré depuis'] as $k => $t) {
                    if (isset($hv[$k]) && (int)$hv[$k][0] > 0 && (int)$hv[$k][0] < 9999) {
                        $l[] = $t . ' : ' . (int)$hv[$k][0] . ' min';
                    }
                }
                foreach (['temp_maison' => ['en_th_temp', 'Température maison'], 'temp_ext' => ['en_th_ext', 'Température extérieure']] as $k => $t) {
                    if (isset($hv[$k]) && trim((string)$this->getConfiguration($t[0], '')) !== '') {
                        $l[] = $t[1] . ' : ' . $hv[$k][0] . ' °C';
                    }
                }
                $add('MAISON MAINTENANT', implode("\n", $l));
            } catch (Throwable $e) {
                log::add('ollamaAgent', 'warning', '[Maison] ' . $e->getMessage());
            }
        }
        if ($this->agentType() == 'piscine') {
            $add('PISCINE MAINTENANT (valeurs réelles de la sonde et de la pompe ; pour les doses, utilise le volume du bassin)', $this->poolNow());
        }
        if ($this->agentType() == 'robot' && ($rn = $this->robotNow()) !== '') {
            $add('ROBOT MAINTENANT (état réel lu sur ses commandes info)', $rn);
        }
        if (in_array($this->agentType(), ['energie', 'majordome', 'general'], true)) {
            try {
                $now = $this->agentType() == 'energie' ? $this->devicesNow() : self::energyDevicesNow();
                if ($now !== '') {
                    $add('APPAREILS MAINTENANT (état réel lu sur les commandes info : la seule source pour dire si un appareil marche ; ne le déduis jamais des règles ni de la présence)', $now);
                }
            } catch (Throwable $e) {
                log::add('ollamaAgent', 'warning', '[Appareils] ' . $e->getMessage());
            }
        }
        if ($this->hasFeature('energy')) {
            try {
                $add($this->agentType() == 'energie' ? 'ÉNERGIE : DOSSIER DE L\'AGENT (prévision, habitudes, historiques)' : 'ÉNERGIE : PRÉVISION CALCULÉE', $this->agentType() == 'energie' ? $this->adviceDossier() : $this->energyText());
            } catch (Throwable $e) {
                log::add('ollamaAgent', 'warning', '[Énergie] ' . $e->getMessage());
            }
        }
        return implode("\n\n", $parts);
    }

    public static function cmdFromConfig($value) {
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

    /** Majordome : l'état réel des appareils pilotés par l'agent Énergie (chauffage, chauffe-eau…), pas déduit de son journal */
    public static function energyDevicesNow() {
        $l = [];
        foreach (eqLogic::byType('ollamaAgent', true) as $e) {
            if ($e->agentType() == 'energie' && ($n = $e->devicesNow()) !== '') {
                $l[] = $n;
            }
        }
        return implode("\n", $l);
    }
}
