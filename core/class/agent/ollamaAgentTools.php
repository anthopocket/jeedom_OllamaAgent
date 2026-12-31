<?php
/* Outils de l'IA : déclarations, exécution (lecture et actions, avec le verrou de sûreté), actions demandées par Claude */

trait ollamaAgentTools {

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
        if ($this->agentType() != 'vision' && (in_array($this->agentType(), ['general', 'majordome'], true) || $this->isFullRead()) && self::visionAgent() !== null) {
            $tools[] = self::tool('regarder_cameras', 'Regarde maintenant toutes les caméras de la maison (photos prises par l\'agent Vision) pour répondre à une question visuelle : où est quelqu\'un ou un animal, porte ou portail ouvert, lumière allumée, voitures, colis… Donne la réponse et ce que montre chaque caméra.', [
                'question' => ['type' => 'string', 'description' => 'La question à poser aux caméras (ex. où est le chien ?)'],
            ], ['question']);
        }
        if ($this->hasFeature('health')) {
            $tools[] = self::tool('etat_jeedom', 'Donne l\'état complet de Jeedom : équipements Zigbee, Z-Wave, Bluetooth et IP hors ligne, serveurs, démons, piles faibles.');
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
            $tools[] = self::tool('repas_creer_recette', 'Crée une recette dans le carnet du plugin repas, quand l\'utilisateur demande de la créer, l\'ajouter ou l\'enregistrer. Lis repas_regime et repas_gouts avant : fait maison, quantités pour 1 portion selon le plan, pas d\'aliment qu\'il n\'aime pas.', [
                'nom' => ['type' => 'string', 'description' => 'Nom de la recette'],
                'moment' => ['type' => 'string', 'enum' => ['midi', 'soir', 'tous'], 'description' => 'Repas où elle va (tous = midi ou soir)'],
                'proteine' => ['type' => 'string', 'enum' => array_keys(class_exists('repas') ? repas::$_proteines : ['autre' => 1]), 'description' => 'Protéine principale'],
                'temps' => ['type' => 'integer', 'description' => 'Temps total en minutes'],
                'ingredients' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Une ligne par ingrédient pour 1 portion : « 150 g blanc de poulet », « 1 cs huile d\'olive »'],
                'etapes' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Étapes de préparation, dans l\'ordre'],
                'famille' => ['type' => 'string', 'enum' => ['', 'neutre', 'francais', 'mediterraneen', 'oriental', 'indien', 'asiatique', 'mexicain'], 'description' => 'Style de cuisine'],
            ], ['nom', 'ingredients', 'etapes']);
        }
        if ($this->canSetMeals()) {
            $tools[] = self::tool('absence_repas', 'Dit au plugin repas que personne ne mange à la maison pour un repas (départ, repas dehors) : 0 couvert ; les courses et la gamelle prévue pour ce midi se mettent à jour toutes seules. annuler = vrai pour revenir aux couverts automatiques.', [
                'date' => ['type' => 'string', 'description' => 'Date AAAA-MM-JJ, calculée à partir de la date du jour'],
                'moment' => ['type' => 'string', 'enum' => ['midi', 'soir', 'journée'], 'description' => 'Repas concerné (journée = midi et soir)'],
                'annuler' => ['type' => 'boolean', 'description' => 'Vrai pour annuler (couverts automatiques)'],
            ], ['date', 'moment']);
            $tools[] = self::tool('changer_repas', 'Change le plat d\'un repas du menu (plugin repas), quand l\'utilisateur le demande : une recette du carnet (nom ou numéro ; crée-la d\'abord avec repas_creer_recette si elle n\'existe pas), ou une autre au hasard si recette est vide. Avec un ingrédient (« moules ») et plusieurs recettes possibles, rien n\'est changé : la liste numérotée te revient, montre-la telle quelle (l\'utilisateur répond par le numéro). Les courses et les gamelles suivent toutes seules.', [
                'date' => ['type' => 'string', 'description' => 'Date AAAA-MM-JJ, calculée à partir de la date du jour'],
                'moment' => ['type' => 'string', 'enum' => ['midi', 'soir'], 'description' => 'Repas concerné'],
                'recette' => ['type' => 'string', 'description' => 'Nom, ingrédient ou numéro (#…) de la recette du carnet ; vide = une autre au hasard'],
            ], ['date', 'moment']);
        }
        if ($this->agentType() == 'majordome') {
            $tools[] = self::tool('etat_maison', 'Change l\'état de la maison : absent (soirée ou nuit dehors), vacances (plusieurs jours, avec date de retour) ou normal (rentré). Les repas suivent tout seuls.', [
                'etat' => ['type' => 'string', 'enum' => ['normal', 'absent', 'vacances'], 'description' => 'Nouvel état'],
                'retour' => ['type' => 'string', 'description' => 'Retour prévu AAAA-MM-JJ HH:MM (obligatoire pour vacances, facultatif pour absent)'],
                'raison' => ['type' => 'string', 'description' => 'En quelques mots (ex. nuit chez Charlotte)'],
            ], ['etat']);
        }
        if (in_array($this->agentType(), ['energie', 'majordome'], true) && self::heatPiloted()) {
            $tools[] = self::tool('chauffage', 'Met le chauffage en marche ou l\'arrête, comme le bouton (l\'état est vérifié avant), maintenant ou une seule fois à une heure donnée (« demain à 6h »). La réponse de l\'outil est la réponse à donner, telle quelle. Seulement si l\'utilisateur le demande. Pour une demande ponctuelle, c\'est cet outil, jamais une règle.', [
                'etat' => ['type' => 'string', 'enum' => ['marche', 'arret'], 'description' => 'marche ou arret'],
                'quand' => ['type' => 'string', 'description' => 'facultatif : heure, une seule fois, ex. « demain à 6h », « à 22h30 », « dans 20 min ». Vide = maintenant.'],
            ], ['etat']);
        }
        if ($this->hasFeature('energy')) {
            $tools[] = self::tool('energie_prevision', 'Prévision énergie calculée par le plugin : production solaire prévue, batterie pleine à quelle heure, point bas de la nuit prochaine, achat et surplus, heures de soleil, règles actives, dernières décisions du pilotage. À lire avant de parler de la journée énergie.');
        }
        if ($this->agentType() == 'energie') {
            $tools[] = self::tool('dossier_energie', 'Dossier préparé par l\'agent : prévision calculée, habitudes repérées et historiques sur 14 jours des commandes suivies. À lire avant de conseiller.');
        }
        if (in_array($this->agentType(), ['energie', 'majordome'], true)) {
            $tools[] = self::tool('regles_energie', 'Aide pour écrire une règle d\'énergie : syntaxe, variables avec leur valeur actuelle, commandes Jeedom connues, règles actuelles. À lire avant proposer_regle.');
            $tools[] = self::tool('proposer_regle', 'Propose UNE règle de pilotage (SI condition ALORS actions SINON actions) quand l\'utilisateur donne une consigne durable (« l\'été garde 30 % de batterie pour la nuit »). Une règle est permanente et revient chaque semaine : jamais pour une demande ponctuelle (« demain à 6h », « ce soir ») ; pour le chauffage, utilise l\'outil chauffage avec « quand ». Elle est vérifiée puis proposée à l\'utilisateur, qui répond oui ou non. Lis regles_energie avant.', [
                'nom' => ['type' => 'string', 'description' => 'Titre court'],
                'si' => ['type' => 'string', 'description' => 'Condition, ex. ete ET soc_nuit < 30'],
                'alors' => ['type' => 'string', 'description' => 'Actions séparées par ; ex. #[Salle de bain][Chauffe-eau][Consigne]# = 55'],
                'sinon' => ['type' => 'string', 'description' => 'Actions quand la condition est fausse (facultatif)'],
                'duree' => ['type' => 'integer', 'description' => 'Minutes pendant lesquelles la condition doit rester vraie avant d\'agir (0 = tout de suite)'],
            ], ['si', 'alors']);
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
            $place = self::eqPlace($cmd->getEqLogic());
            $tools[] = self::tool('exec_cmd_' . $cmd->getId(), "Exécute la commande Jeedom '{$cmd->getName()}' de l'équipement '{$eqName}'" . ($place !== '' ? " (lieu : {$place})" : '') . " (ID #{$cmd->getId()}#)", $properties, $required);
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
                case 'regarder_cameras':
                    $vis = self::visionAgent();
                    if ($vis === null || $this->agentType() == 'vision') {
                        return 'Pas d\'agent Vision avec des caméras.';
                    }
                    $r = $vis->cameraAnswer((string)($args['question'] ?? ''));
                    return 'Réponse des caméras : ' . $r['answer'] . "\nCe que montre chaque caméra :\n" . $r['notes'];
                case 'etat_jeedom':
                    return self::healthText(self::getHealth(), true, true);
                case 'lire_agenda':
                    return $this->hasFeature('agenda') ? self::agendaRead($args['du'] ?? 'today', $args['au'] ?? '+6 days') : 'Agenda non autorisé.';
                case 'energy_machine':
                    return $this->energyEnabled() ? $this->energyMachineAction($args) : 'Pilotage énergie non actif.';
                case 'energie_prevision':
                    return $this->hasFeature('energy') ? $this->energyText() : 'Prévision énergie non autorisée.';
                case 'dossier_energie':
                    return $this->agentType() == 'energie' ? $this->adviceDossier() : 'Seul l\'agent Énergie a ce dossier.';
                case 'regles_energie':
                    return in_array($this->agentType(), ['energie', 'majordome'], true) ? $this->rulesAiHelp() : 'Seuls les agents Énergie et Majordome ont des règles.';
                case 'etat_maison':
                    if ($this->agentType() != 'majordome') {
                        return 'Seul le Majordome change l\'état de la maison.';
                    }
                    $gate = $this->gateAction($toolName, $args);
                    if ($gate !== null) {
                        return $gate;
                    }
                    return self::homeSet($args['etat'] ?? '', $args['retour'] ?? null, $this->getName(), $args['raison'] ?? '');
                case 'chauffage':
                    if (!in_array($this->agentType(), ['energie', 'majordome'], true)) {
                        return 'Seuls les agents Énergie et Majordome pilotent le chauffage.';
                    }
                    $gate = $this->gateAction($toolName, $args);
                    if ($gate !== null) {
                        return $gate;
                    }
                    if (trim((string)($args['quand'] ?? '')) !== '') {
                        // une seule fois, plus tard : même programmation que « lance le chauffage à 22h30 » par message
                        $r = self::heatAnswer((($args['etat'] ?? '') === 'marche' ? 'allume' : 'eteins') . ' le chauffage ' . $args['quand']);
                        if ($r !== null) {
                            $this->_heatReply = $r;
                            return $r;
                        }
                    }
                    $r = self::heatSet(($args['etat'] ?? '') === 'marche');
                    if ($r === null) {
                        return 'Pas de chauffage piloté par l\'agent Énergie (carte Chauffage non cochée).';
                    }
                    $this->_heatReply = $r;
                    return $r;
                case 'proposer_regle':
                    return $this->energyRulePropose($args);
                case 'energy_rule_add':
                    return in_array($this->agentType(), ['energie', 'majordome'], true) ? $this->energyRuleAdd($args) : 'Seuls les agents Énergie et Majordome ont des règles.';
                case 'absence_repas':
                    if (!$this->canSetMeals()) {
                        return 'Plugin repas absent ou non autorisé.';
                    }
                    $gate = $this->gateAction($toolName, $args);
                    return $gate !== null ? $gate : ollamaAgentRepas::absence($args['date'] ?? '', $args['moment'] ?? 'journée', !empty($args['annuler']));
                case 'changer_repas':
                    if (!$this->canSetMeals()) {
                        return 'Plugin repas absent ou non autorisé.';
                    }
                    $gate = $this->gateAction($toolName, $args);
                    if ($gate !== null) {
                        return $gate;
                    }
                    $this->_mealTried = true;
                    return ollamaAgentRepas::changer($args['date'] ?? '', $args['moment'] ?? '', (string)($args['recette'] ?? ''));
                case 'ajouter_agenda':
                    if (!$this->hasFeature('agenda')) {
                        return 'Agenda non autorisé.';
                    }
                    $gate = $this->gateAction($toolName, $args);
                    return $gate !== null ? $gate : $this->agendaAdd($args);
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
                    case 'repas_creer_recette':
                        $this->_recipeTried = true; // tenté (créée, ou refusée avec une raison que l'IA dira)
                        return $this->repasEnabled() ? ollamaAgentRepas::creerRecette($args) : 'Plugin repas non autorisé pour cet agent.';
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
        $done = ollamaAgentData::alreadyDone($cmd, $options);
        if ($done !== null) {
            log::add('ollamaAgent', 'info', "[ToolCall] #{$cmdId}# ({$cmd->getHumanName()}) pas lancée : " . $done);
            return "Commande #{$cmdId}# pas lancée : {$cmd->getHumanName()} est " . $done . '. Rien à faire, dis-le simplement.';
        }
        log::add('ollamaAgent', 'info', "[ToolCall] Exécution commande action #{$cmdId}# ({$cmd->getName()}) avec options=" . json_encode($options));
        $gate = $this->gateAction($toolName, $options);
        if ($gate !== null) {
            return $gate;
        }
        $cmd->execCmd($options);
        if (($exp = ollamaAgentData::actionExpect($cmd, $options)) !== null) {
            $eq = $cmd->getEqLogic();
            $room = is_object($eq) && method_exists($eq, 'getObject') && is_object($eq->getObject()) ? $eq->getObject()->getName() : '';
            $eqn = is_object($eq) ? $eq->getName() : '';
            // nom court : la pièce (« Chambre Papa »), avec l'équipement s'il dit plus que « Volet roulant » / « Éclairage » (« Salon Volet roulant est »)
            $plain = preg_match('/^(volet( roulant)?|store|eclairage|éclairage|lumiere|lumière|lampe|prise)$/iu', trim($eqn));
            $this->_coverChecks[] = $exp + ['name' => $room === '' ? $eqn : ($plain ? $room : $room . ' ' . $eqn)];
        }
        return "Commande #{$cmdId}# exécutée avec succès.";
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
            $place = self::eqPlace($cmd->getEqLogic());
            $l[] = '- commande ' . $cmd->getId() . ' : ' . $cmd->getHumanName() . ($place !== '' ? ' — lieu : ' . $place : '') . ' (' . $how . ')';
        }
        $can = [];
        if (!empty($l)) {
            $can[] = "Commandes Jeedom que tu peux lancer :\n" . implode("\n", $l);
        }
        if ($this->hasFeature('agenda')) {
            $can[] = "Agenda : {\"faire\":\"agenda\",\"nom\":\"Foot\",\"date\":\"AAAA-MM-JJ\",\"moment\":\"matin|midi|après-midi|soir|journée\",\"effet\":\"info|absent|dehors|couverts\",\"couverts\":-1} (absent = maison vide ; dehors = repas pris dehors ; couverts = en plus ou en moins pour les repas)";
        }
        if (in_array($this->agentType(), ['energie', 'majordome'], true)) {
            $can[] = "Règle d'énergie (seulement pour une consigne durable ; elle sera proposée à l'utilisateur, qui répond oui ou non) : {\"faire\":\"regle\",\"nom\":\"…\",\"si\":\"…\",\"alors\":\"…\",\"sinon\":\"\",\"duree\":0}\n" . $this->rulesAiHelp();
        }
        if (in_array($this->agentType(), ['energie', 'majordome'], true) && self::heatPiloted()) {
            $can[] = "Chauffage en marche ou arrêté (seulement si l'utilisateur le demande, même avec des fautes) : {\"faire\":\"chauffage\",\"etat\":\"marche|arret\"}. N'utilise jamais une commande de la PAC pour ça. N'écris rien d'autre : la réponse est donnée par le plugin.";
        }
        if ($this->agentType() == 'majordome') {
            $can[] = "État de la maison (départ, nuit dehors, vacances, retour) : {\"faire\":\"etat_maison\",\"etat\":\"absent|vacances|normal\",\"retour\":\"AAAA-MM-JJ HH:MM\",\"raison\":\"…\"}. Les repas suivent tout seuls.";
        }
        if ($this->canSetMeals()) {
            $can[] = "Repas pas pris à la maison (départ, repas dehors ; seulement si l'utilisateur le dit ou le confirme) : {\"faire\":\"absence_repas\",\"date\":\"AAAA-MM-JJ\",\"moment\":\"midi|soir|journée\"} ; ajoute \"annuler\":true pour revenir aux couverts automatiques. Les courses et les gamelles se mettent à jour toutes seules : ne demande pas de le faire ailleurs.";
            $can[] = "Changer le plat d'un repas (quand l'utilisateur le demande) : {\"faire\":\"changer_repas\",\"date\":\"AAAA-MM-JJ\",\"moment\":\"midi|soir\",\"recette\":\"nom ou numéro du carnet (vide = une autre au hasard)\"}. Pour un plat ou un ingrédient (« des moules ») : changer_repas avec ce mot, sans créer de recette ; s'il y en a plusieurs au carnet, l'utilisateur reçoit la liste pour choisir, alors mets cette action et écris seulement « Je regarde le carnet. ». Crée une recette (action recette, puis changer_repas avec son nom) seulement si on te demande de la créer ou si rien n'existe.";
        }
        if ($this->repasEnabled()) {
            $can[] = "Recette (seulement quand on te demande de la créer, l'ajouter ou l'enregistrer ; fait maison, quantités pour 1 portion selon le plan, rien de ce qu'il n'aime pas) : "
                . "{\"faire\":\"recette\",\"nom\":\"…\",\"moment\":\"midi|soir|tous\",\"proteine\":\"" . implode('|', array_keys(repas::$_proteines)) . "\",\"temps\":30,"
                . "\"ingredients\":[\"150 g blanc de poulet\",\"1 cs huile d'olive\"],\"etapes\":[\"…\",\"…\"],\"famille\":\"neutre|francais|mediterraneen|oriental|indien|asiatique|mexicain\"}";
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
            . "Pour agir, termine ta réponse par un bloc :\n```actions\n[{\"faire\":\"commande\",\"id\":123,\"valeur\":\"…\"}, {\"faire\":\"commande\",\"id\":456}] (un objet par commande)\n```\n"
            . "N'agis que si c'est demandé ou clairement utile, et dis en une phrase ce que tu fais. Sans action, pas de bloc.";
    }

    /** Exécute le bloc ```actions de la réponse de Claude ; renvoie [réponse sans le bloc, comptes rendus] */
    private function runClaudeActions($reply, $allowedActionIds) {
        if (preg_match('/```(?:actions|json)?\s*(\[?\s*\{.*?"faire".*?\}\s*\]?)\s*```/s', $reply, $m)) {
            $clean = trim(str_replace($m[0], '', $reply));
            $list = json_decode(trim($m[1]), true);
        } elseif (preg_match_all('/\{[^{}]*"faire"\s*:[^{}]*\}/u', $reply, $mm)) {
            // le modèle a oublié le bloc ```actions : les objets {"faire":…} écrits tels quels comptent quand même
            $clean = trim(str_replace($mm[0], '', $reply), " \t\n\r[],");
            $list = array_values(array_filter(array_map(function ($j) {
                return json_decode($j, true);
            }, $mm[0]), 'is_array'));
        } else {
            return [$reply, []];
        }
        if (!is_array($list)) {
            log::add('ollamaAgent', 'warning', '[Claude] Bloc actions illisible : ' . mb_substr($m[1], 0, 200));
            return [$clean, ['actions illisibles, rien n\'a été fait']];
        }
        if (isset($list['faire'])) {
            $list = [$list];
        }
        // {"faire":"commande","ids":[1,2,3]} : plusieurs commandes d'un coup (vu avec Claude) → une action par commande
        $flat = [];
        foreach ((array)$list as $a) {
            if (is_array($a) && ($a['faire'] ?? '') === 'commande' && !isset($a['id']) && is_array($a['ids'] ?? null)) {
                foreach ($a['ids'] as $one) {
                    $flat[] = array_merge($a, ['id' => $one]);
                }
            } else {
                $flat[] = $a;
            }
        }
        $list = $flat;
        $done = [];
        foreach (array_slice($list, 0, 20) as $a) {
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
            } elseif ($faire === 'regle') {
                $r = $this->executeToolCall('proposer_regle', $a, $allowedActionIds);
            } elseif ($faire === 'chauffage') {
                $r = $this->executeToolCall('chauffage', $a, $allowedActionIds);
            } elseif ($faire === 'etat_maison') {
                $r = $this->executeToolCall('etat_maison', $a, $allowedActionIds);
            } elseif ($faire === 'absence_repas') {
                $r = $this->executeToolCall('absence_repas', $a, $allowedActionIds);
            } elseif ($faire === 'changer_repas') {
                $r = $this->executeToolCall('changer_repas', $a, $allowedActionIds);
            } elseif ($faire === 'recette') {
                $r = $this->executeToolCall('repas_creer_recette', $a, $allowedActionIds);
            } elseif ($faire === 'oublier') {
                $r = $this->executeToolCall('oublier_note', $a, $allowedActionIds);
            } else {
                $r = 'Action inconnue : ' . $faire;
            }
            log::add('ollamaAgent', 'info', '[Claude] Action ' . json_encode($a, JSON_UNESCAPED_UNICODE) . ' → ' . $r);
            $done[] = strpos((string)$r, '🍽️') === 0 ? (string)$r : self::shortValue($r, 200); // la liste à choisir : entière, avec ses retours à la ligne
        }
        return [$clean, $done];
    }
}
