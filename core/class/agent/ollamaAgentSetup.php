<?php
/* Réglage facile des agents Énergie et Majordome :
 * - « Trouver mes commandes » : propose une commande pour chaque champ vide (tu valides avant de sauvegarder) ;
 * - règles types à ajouter d'un clic, remplies avec tes commandes (voiture, machines, chauffage, chauffe-eau…). */

trait ollamaAgentSetup {

    /** Première commande d'un plugin dont le nom (ou logicalId) et celui de l'équipement correspondent */
    private static function findCmd($plugins, $cmdRe, $type = 'info', $eqRe = null, $subType = null) {
        foreach ((array)$plugins as $pl) {
            foreach (eqLogic::byType($pl) as $eq) {
                if (!$eq->getIsEnable() || ($eqRe !== null && !preg_match($eqRe, ollamaAgentRules::fold($eq->getName())))) {
                    continue;
                }
                foreach ((array)$eq->getCmd($type) as $c) {
                    if ($subType !== null && $c->getSubType() != $subType) {
                        continue;
                    }
                    if (preg_match($cmdRe, ollamaAgentRules::fold($c->getName())) || preg_match($cmdRe, strtolower((string)$c->getLogicalId()))) {
                        return $c;
                    }
                }
            }
        }
        return null;
    }

    /** Toutes les commandes info d'une famille de types génériques (tous plugins) */
    private static function findGeneric($generic, $nameRe) {
        foreach (eqLogic::all() as $eq) {
            if (!$eq->getIsEnable()) {
                continue;
            }
            foreach ((array)$eq->getCmd('info') as $c) {
                if (strtoupper((string)$c->getGeneric_type()) === $generic && preg_match($nameRe, ollamaAgentRules::fold($c->getName() . ' ' . $eq->getName()))) {
                    return $c;
                }
            }
        }
        return null;
    }

    /**
     * Propositions pour les champs vides : [clé => ['valeur' => '#[…]#' ou id, 'quoi' => libellé]].
     * Rien n'est enregistré : la page remplit les champs, tu vérifies et tu sauvegardes.
     */
    public function detectSetup() {
        $found = [];
        $put = function ($key, $c, $label, $suffix = '') use (&$found) {
            if (trim((string)$this->getConfiguration($key, '')) === '' && is_object($c)) {
                $found[$key] = ['valeur' => '#' . $c->getHumanName() . '#' . $suffix, 'quoi' => $label];
            }
        };
        if (trim((string)$this->getConfiguration('en_solcast_eq', '')) === '') {
            $sc = null;
            foreach (eqLogic::byType('solcast') as $eq) {
                if ($sc === null || preg_match('/glob|total/', ollamaAgentRules::fold($eq->getName()))) {
                    $sc = $eq;
                }
            }
            if ($sc !== null) {
                $found['en_solcast_eq'] = ['valeur' => (string)$sc->getId(), 'quoi' => 'Solcast : ' . $sc->getName()];
            }
        }
        $put('en_soc', self::findCmd(['victron', 'victrongx'], '/^(charge|soc|state of charge)$|battery_soc$/', 'info', '/batter/'), 'Charge batterie');
        $put('en_soc_min', self::findCmd(['victron', 'victrongx'], '/min soc|minimum soc|min_soc_limit$/'), 'Batterie mini');
        $put('en_grid', self::findCmd(['victron', 'victrongx'], '/^grid power( l1)?$|grid_l1_power$|^puissance reseau/'), 'Puissance réseau');
        $put('en_load', self::findCmd(['victron', 'victrongx'], '/^ac loads( on l1)?$|ac_consumption|^consommation/'), 'Consommation maison');
        $put('en_presence', self::findCmd(['owntracks', 'geoloc', 'mobile'], '/^presence$/'), 'Présence', ' ; =1');
        $put('en_approach', self::findCmd(['owntracks'], '/^approche$/'), 'Retour proche', ' ; =1');
        $put('en_zone', self::findCmd(['owntracks'], '/^zone$/'), 'Zone OwnTracks');
        $put('en_ev_status', self::findCmd(['ocpp'], '/statut connecteur|status connector|connector_status/'), 'Statut de la borne');
        $put('en_ev_power', self::findCmd(['mymodbus', 'ocpp', 'virtual'], '/^puissance$|power_active_import|^power$/', 'info', '/borne|recharge|ocpp/'), 'Puissance de la voiture');
        $put('en_th_temp', self::findGeneric('TEMPERATURE', '/salon|sejour|living/'), 'Température de la maison');
        $put('en_th_ext', self::findCmd(['mqtt2', 'jMQTT', 'virtual', 'weather', 'openweathermap', 'netatmo'], '/^t ext$|exterieur|outdoor/'), 'Température extérieure');
        $put('en_th_on', self::findCmd(['z2m', 'zigbee', 'zwavejs', 'virtual'], '/^state$|^etat$/', 'info', '/pac|chauffage/'), 'Chauffage en marche si (à vérifier : =0 ou =1)', ' ; =0');
        // cartes appareils
        foreach (['en_ev_start' => ['/demarrer|start/', 'Voiture : démarrer'], 'en_ev_stop' => ['/arreter|stop/', 'Voiture : arrêter'], 'en_ev_current' => ['/courant|current/', 'Voiture : courant']] as $k => $d) {
            $put($k, self::findCmd(['ocpp'], $d[0], 'action'), $d[1]);
        }
        $mode = self::findCmd(['victron', 'victrongx'], '/^choisir mode$|inverter_mode_set$/', 'action', null, 'select');
        if (is_object($mode)) {
            $put('en_batt_off_cmd', $mode, 'Batterie au repos (Charger only)', ' = Charger only');
            $put('en_batt_on_cmd', $mode, 'Batterie en marche', ' = On');
        }
        $put('en_wh_cmd', self::findCmd(['jMQTT', 'mqtt2', 'virtual'], '/^temperature$|consigne/', 'action', '/chauffe.?eau|ballon|ecs/', 'slider'), 'Chauffe-eau : consigne');
        $put('en_load_on', self::findCmd(['virtual'], '/^on filtration$|filtration on/', 'action', '/piscine/'), 'Piscine : marche');
        $put('en_load_off', self::findCmd(['virtual'], '/^off filtration$|filtration off/', 'action', '/piscine/'), 'Piscine : arrêt');
        // chauffage marche/arrêt par un relais : « Arrêt PAC » = logique inversée (ON arrête)
        foreach (['z2m', 'zigbee', 'zwavejs', 'virtual'] as $pl) {
            foreach (eqLogic::byType($pl) as $eq) {
                $n = ollamaAgentRules::fold($eq->getName());
                if (!$eq->getIsEnable() || !preg_match('/pac|chauffage|pompe a chaleur/', $n)) {
                    continue;
                }
                $inv = (bool)preg_match('/arret|stop|delestage|coupure/', $n);
                foreach ((array)$eq->getCmd('action') as $a) {
                    $t = self::onOff($a);
                    if ($t === null || $a->getSubType() != 'other') {
                        continue;
                    }
                    $isRun = $inv ? $t === 0 : $t === 1;
                    $put($isRun ? 'en_heat_run' : 'en_heat_stop', $a, 'Chauffage : ' . ($isRun ? 'marche' : 'arrêt') . ' (à vérifier)');
                }
            }
        }
        // ce que l'IA doit suivre : les mesures trouvées (infos seulement)
        if (trim((string)$this->getConfiguration('en_follow', '')) === '') {
            $follow = [];
            foreach (['en_soc', 'en_grid', 'en_load', 'en_presence', 'en_ev_power', 'en_th_temp', 'en_th_ext', 'en_th_on'] as $k) {
                $v = $found[$k]['valeur'] ?? (string)$this->getConfiguration($k, '');
                $c = self::cmdFromConfig(trim(explode(';', $v)[0]));
                if (is_object($c) && $c->getType() == 'info') {
                    $follow['#' . $c->getHumanName() . '#'] = 1;
                }
            }
            foreach (['jMQTT', 'mqtt2', 'virtual'] as $pl) {
                foreach (eqLogic::byType($pl) as $eq) {
                    if (preg_match('/chauffe.?eau|ballon/', ollamaAgentRules::fold($eq->getName()))) {
                        foreach ((array)$eq->getCmd('info') as $c) {
                            if (preg_match('/consigne|^etat$|temp/', ollamaAgentRules::fold($c->getName()))) {
                                $follow['#' . $c->getHumanName() . '#'] = 1;
                            }
                        }
                    }
                }
            }
            if (!empty($follow)) {
                $found['en_follow'] = ['valeur' => implode("\n", array_slice(array_keys($follow), 0, 15)), 'quoi' => 'Ce que l\'IA doit suivre (' . count($follow) . ' commandes)'];
            }
        }
        $alarm = [];
        foreach (['risco', 'alarm'] as $pl) {
            foreach (eqLogic::byType($pl) as $eq) {
                foreach ((array)$eq->getCmd('info') as $c) {
                    if (preg_match('/arme$|armed$/', ollamaAgentRules::fold($c->getName()))) {
                        $alarm[] = '#' . $c->getHumanName() . '#';
                    }
                }
            }
        }
        if (!empty($alarm) && trim((string)$this->getConfiguration('en_alarm', '')) === '') {
            $found['en_alarm'] = ['valeur' => implode("\n", array_slice($alarm, 0, 6)), 'quoi' => 'Alarme armée si (' . count($alarm) . ' commandes)'];
        }
        return $found;
    }

    /** Commande action d'un équipement de la borne */
    private function evCmd($re) {
        $c = self::findCmd(['ocpp'], $re, 'action');
        return is_object($c) ? '#' . $c->getHumanName() . '#' : null;
    }

    /**
     * Règles types, remplies avec ce qu'on trouve (sinon des exemples #[…]# à remplacer).
     * $kind : voiture, machines, pac_onoff, chauffage_consigne, chauffe_eau, piscine, nuit, depart
     */
    public function ruleTemplates($kind) {
        switch ($kind) {
            case 'voiture':
                foreach (['en_ev_start' => '/demarrer|start/', 'en_ev_stop' => '/arreter|stop/', 'en_ev_current' => '/courant|current/'] as $k => $re) {
                    if (trim((string)$this->getConfiguration($k, '')) === '' && ($ref = $this->evCmd($re)) !== null) {
                        $this->setConfiguration($k, $ref);
                    }
                }
                if (trim((string)$this->getConfiguration('en_batt_off_cmd', '')) === '') {
                    $mode = self::findCmd(['victron', 'victrongx'], '/^choisir mode$|inverter_mode_set$/', 'action', null, 'select');
                    if (is_object($mode)) {
                        $this->setConfiguration('en_batt_off_cmd', '#' . $mode->getHumanName() . '# = Charger only');
                        $this->setConfiguration('en_batt_on_cmd', '#' . $mode->getHumanName() . '# = On');
                    }
                }
                $r = $this->carRules();
                break;
            case 'machines':
                $r = $this->machineRules();
                break;
            case 'pac_onoff':
                $st = self::cmdFromConfig(trim(explode(';', (string)$this->getConfiguration('en_th_on', ''))[0]));
                $runVal = trim(explode(';', (string)$this->getConfiguration('en_th_on', '') . ';')[1]) === '=1' ? 1 : 0;
                $runCmd = '#[Chauffage][PAC][Marche]#';
                $stopCmd = '#[Chauffage][PAC][Arrêt]#';
                if (is_object($st) && is_object($st->getEqLogic())) {
                    foreach ((array)$st->getEqLogic()->getCmd('action') as $a) {
                        $t = self::onOff($a);
                        if ($t === null) {
                            continue;
                        }
                        // la commande qui met l'état à la valeur « en marche » lance le chauffage
                        if ($t === $runVal) {
                            $runCmd = '#' . $a->getHumanName() . '#';
                        } else {
                            $stopCmd = '#' . $a->getHumanName() . '#';
                        }
                    }
                }
                $min = $this->enNum('en_heat_min', 19);
                $r = [
                    ['on' => 0, 'nom' => 'Confort : chauffage en marche sous ' . $min . ' °C quand je suis là', 'si' => '(present OU retour_proche) ET temp_maison < ' . $min, 'alors' => $runCmd],
                    ['on' => 0, 'nom' => 'Préchauffage pour mon retour', 'si' => 'heure_prechauffage > 0 ET heure >= heure_prechauffage', 'alors' => $runCmd],
                    ['on' => 0, 'nom' => 'Préchauffage sur le surplus', 'si' => 'batterie_pleine ET surplus >= 800 ET temp_maison < 21', 'duree' => 10, 'alors' => $runCmd],
                    ['on' => 0, 'nom' => 'Chauffage arrêté en mon absence', 'si' => 'NON present ET NON retour_proche', 'alors' => $stopCmd],
                ];
                break;
            case 'chauffage_consigne':
                $r = [
                    ['on' => 0, 'nom' => 'Confort garanti : jamais sous 19 °C quand je suis là', 'si' => 'present OU retour_proche', 'alors' => '#[Maison][PAC][Consigne]# au moins 19'],
                    ['on' => 0, 'nom' => 'Chauffage baissé en mon absence', 'si' => 'NON present ET NON retour_proche', 'alors' => '#[Maison][PAC][Consigne]# = 17'],
                    ['on' => 0, 'nom' => 'Préchauffage sur le surplus', 'si' => 'batterie_pleine ET surplus >= 800', 'alors' => '#[Maison][PAC][Consigne]# = 21.5'],
                    ['on' => 0, 'nom' => 'Chauffage normal', 'si' => 'VRAI', 'alors' => '#[Maison][PAC][Consigne]# = 20'],
                ];
                break;
            case 'chauffe_eau':
                $c = self::findCmd(['jMQTT', 'mqtt2', 'virtual'], '/^temperature$|consigne/', 'action', '/chauffe.?eau|ballon|ecs/', 'slider');
                $ref = is_object($c) ? '#' . $c->getHumanName() . '#' : '#[Salle de bain][Chauffe-eau][Consigne]#';
                $r = [['on' => 0, 'nom' => 'Chauffe-eau monté sur le surplus', 'si' => 'batterie_pleine ET surplus >= 600', 'duree' => 10, 'alors' => $ref . ' = 65', 'sinon' => $ref . ' = 55']];
                break;
            case 'piscine':
                $on = self::findCmd(['virtual'], '/^on filtration$|filtration on/', 'action', '/piscine/');
                $off = self::findCmd(['virtual'], '/^off filtration$|filtration off/', 'action', '/piscine/');
                $r = [
                    ['on' => 0, 'nom' => 'Piscine : filtration sur le surplus', 'si' => 'batterie_pleine ET surplus >= 900', 'duree' => 10, 'alors' => is_object($on) ? '#' . $on->getHumanName() . '#' : '#[Piscine][Pompe][On]#'],
                    ['on' => 0, 'nom' => 'Piscine : arrêt si on achète', 'si' => 'achat > 300', 'alors' => is_object($off) ? '#' . $off->getHumanName() . '#' : '#[Piscine][Pompe][Off]#'],
                ];
                break;
            case 'nuit':
                $r = [['on' => 0, 'nom' => 'Prévenir si on achètera la nuit', 'si' => 'heure entre 18h00 et 18h10 ET achat_nuit >= 2', 'alors' => 'message "Cette nuit la batterie ne suffira pas : environ {achat_nuit} kWh achetés (point bas {soc_nuit} %)."']];
                break;
            case 'depart':
                $r = [
                    ['on' => 0, 'nom' => 'En partant : éteindre les lumières', 'si' => 'depuis_depart <= 15', 'alors' => 'eteindre_lumieres', 'prevenir' => 1],
                    ['on' => 0, 'nom' => 'Alarme armée : éteindre les lumières', 'si' => 'alarme', 'alors' => 'eteindre_lumieres', 'prevenir' => 1],
                ];
                break;
            default:
                throw new Exception('Règles types inconnues : ' . $kind);
        }
        // en nom lisible pour la page (Jeedom les remet en #id# à la sauvegarde)
        return array_map(function ($x) {
            $x = ollamaAgentRules::normalize($x);
            foreach (['si', 'alors', 'sinon'] as $f) {
                $x[$f] = class_exists('jeedom') && method_exists('jeedom', 'toHumanReadable') ? jeedom::toHumanReadable($x[$f]) : $x[$f];
            }
            return $x;
        }, $r);
    }
}
