<?php
/* Règles d'énergie modifiables (agent Énergie) :
 * - les calculs du plugin deviennent des variables (surplus, soc, pleine_a…) et des commandes info Jeedom ;
 * - les règles « SI … ALORS … SINON … » écrites dans l'agent pilotent, de haut en bas, à chaque passage du démon ;
 * - l'IA peut proposer une règle (depuis l'agent ou par message), que tu valides.
 * Le code garde seulement les calculs et les garde-fous (sûreté, anti-va-et-vient, journal). */

trait ollamaAgentEnergyRules {

    private $_enVars = null;
    private $_enUnknown = []; // variables dont la mesure est réglée mais illisible à ce passage
    private $_approving = false;

    /* ---------- Variables ---------- */

    /** Commandes info publiées : variable => [nom, sous-type, unité, visible] */
    /** Mode test : phrases pour les infos qui changent ([quand ça passe à 0, quand ça passe à 1], ou [_, texte avec %s]) */
    const TEST_INFO = [
        'batterie_pleine' => ['🔋 La batterie n\'est plus pleine', '🔋 La batterie est pleine'],
        'present' => ['🚪 Tu es parti', '🏠 Tu es rentré'],
        'retour_proche' => ['', ''], // pas de message : la carte chauffage dit déjà « 🔥 Préchauffage lancé pour ton retour »
        'jour_travail' => ['📅 Aujourd\'hui : jour de repos', '📅 Aujourd\'hui : jour de travail'],
    ];

    public static function energyInfoCmds() {
        return [
            'surplus' => ['Surplus disponible', 'numeric', 'W', 1],
            'achat' => ['Achat réseau', 'numeric', 'W', 0],
            'batterie_pleine' => ['Batterie pleine', 'binary', '', 0],
            'pleine_a' => ['Batterie pleine vers', 'string', '', 1],
            'soc_coucher' => ['Batterie prévue au coucher du soleil', 'numeric', '%', 0],
            'soc_nuit' => ['Batterie au plus bas la nuit prochaine', 'numeric', '%', 1],
            'prod_restante' => ['Production restante aujourd\'hui', 'numeric', 'kWh', 0],
            'prod_demain' => ['Production prévue demain', 'numeric', 'kWh', 0],
            'achat_jour' => ['Achat prévu d\'ici minuit', 'numeric', 'kWh', 0],
            'achat_nuit' => ['Achat prévu la nuit prochaine', 'numeric', 'kWh', 0],
            'vente_jour' => ['Vente prévue d\'ici minuit', 'numeric', 'kWh', 0],
            'jour_travail' => ['Jour de travail', 'binary', '', 0],
            'present' => ['Présent', 'binary', '', 0],
            'retour_proche' => ['Retour proche', 'binary', '', 0],
            'temp_retour' => ['Température prévue à mon retour', 'numeric', '°C', 0],
            'heure_prechauffage' => ['Heure de préchauffage', 'string', '', 0],
            'perte_heure' => ['Perte de la maison', 'numeric', '°C/h', 0],
            'kwh_par_degre' => ['kWh pour gagner 1 °C', 'numeric', 'kWh', 0],
            'decision' => ['Dernière décision', 'string', '', 1],
            'chauffage_prog' => ['Chauffage programmé', 'string', '', 1],
        ];
    }

    /** Crée les commandes info de l'agent Énergie (appelé par postSave) */
    public function energyEnsureCmds() {
        // anciens noms ambigus (« cette nuit » lu le matin = la nuit passée) : renommés s'ils n'ont pas été changés à la main
        $anciens = ['soc_coucher' => 'Batterie au coucher du soleil', 'soc_nuit' => 'Batterie point bas cette nuit', 'achat_nuit' => 'Achat prévu cette nuit'];
        foreach (self::energyInfoCmds() as $var => $d) {
            $c = $this->getCmd(null, 'en_' . $var);
            if (is_object($c) && isset($anciens[$var]) && $c->getName() === $anciens[$var]) {
                $c->setName($d[0]);
                $c->save();
            }
            if (!is_object($c)) {
                $c = $this->ensureCmd('en_' . $var, $d[0], 'info', $d[1], $d[3]);
                if ($d[2] !== '') {
                    $c->setUnite($d[2]);
                    $c->save();
                }
            }
        }
    }

    /**
     * Heure de retour attendue : ton heure habituelle ; aucune pendant une nuit dehors (état Absent) ;
     * la date de retour pendant des vacances (état Vacances du Majordome).
     */
    public function expectedReturn($now = null) {
        $now = $now ?? $this->enNow();
        $hm = self::homeMode();
        if ($hm['etat'] == 'absent') {
            return null;
        }
        if ($hm['etat'] == 'vacances') {
            return !empty($hm['retour']) ? (int)$hm['retour'] : null;
        }
        $once = self::returnOnce($now);
        if ($once !== null) {
            return $once; // « je rentre à 22h30 »
        }
        if (!$this->isWorkday()) {
            return null; // jour de repos : pas d'heure de retour habituelle, donc pas de préchauffage (zone Approche, « je rentre à… » ou retour)
        }
        $t = strtotime(date('Y-m-d', $now) . ' ' . ((string)$this->getConfiguration('en_return_time', '17:30') ?: '17:30'));
        return $t === false ? null : $t;
    }

    /** Retour bientôt : zone Approche, « je rentre à 22h30 », avant la date de retour des vacances, (jour de travail : seulement le calcul heure_prechauffage) */
    public function returnSoon() {
        if ($this->enCondition('en_approach') === true) {
            // en partant, on traverse aussi la zone Approche : elle ne compte pour un retour que 30 min après le départ
            $st = self::cfgJson('en_pres_' . $this->getId(), '') ?: [];
            if ($this->isPresent() || !isset($st['depart']) || $this->enNow() - (int)$st['depart'] >= 1800) {
                return true;
            }
        }
        $hm = self::homeMode();
        if ($hm['etat'] == 'absent') {
            return false; // nuit dehors : pas de relance à l'heure habituelle
        }
        if ($hm['etat'] == 'vacances') {
            $back = $this->expectedReturn();
            $ahead = max($this->enNum('en_heat_ahead', 60), 180) * 60; // 3 h au moins après des jours sans chauffage
            $now = $this->enNow();
            return $back !== null && !$this->isPresent() && $now >= $back - $ahead && $now <= $back + 3 * 3600;
        }
        $once = self::returnOnce($this->enNow());
        if ($once !== null) { // « je rentre à 22h30 » : vaut aussi un jour de repos
            $now = $this->enNow();
            return !$this->isPresent() && $now >= $once - $this->enNum('en_heat_ahead', 60) * 60;
        }
        // jour de travail : pas d'heure fixe ; le préchauffage pour ton retour vient seulement du calcul (heure_prechauffage)
        return false;
    }

    /**
     * Toutes les variables utilisables dans les règles : nom => ['v' => valeur, 'd' => description, 'u' => unité].
     * Calculées une fois par passage.
     */
    /** Variables de la maison (agents Énergie et Majordome) */
    public function homeVars() {
        $now = $this->enNow();
        $winter = in_array((int)date('n', $now), array_map('intval', explode(',', (string)$this->getConfiguration('en_winter_months', '11,12,1,2'))), true);
        $alarm = 0;
        foreach ($this->cmdList('en_alarm') as $c) {
            if (ollamaAgentRules::truthy($c->execCmd())) {
                $alarm = 1;
            }
        }
        $tin = $this->enRead('en_th_temp');
        $text = $this->enRead('en_th_ext');
        $this->enMarkUnknown('en_th_temp', ['temp_maison']);
        $this->enMarkUnknown('en_th_ext', ['temp_ext']);
        // le départ est noté d'abord : sinon la zone Approche traversée en partant comptait pour un retour (vieille heure de départ)
        $pres = $this->presenceVars();
        return [
            'heure' => [(int)date('Gi', $now), 'heure actuelle (14h30 = 1430)', ''],
            'jour' => [(int)date('N', $now), 'jour de la semaine (1 = lundi … 7 = dimanche)', ''],
            'mois' => [(int)date('n', $now), 'mois (1 à 12)', ''],
            'ete' => [in_array((int)date('n', $now), [6, 7, 8], true) ? 1 : 0, 'juin, juillet, août', ''],
            'hiver' => [$winter ? 1 : 0, 'mois d\'hiver réglés dans l\'agent', ''],
            'present' => [$this->isPresent() ? 1 : 0, 'quelqu\'un à la maison (condition Présence)', ''],
            'jour_travail' => [$this->isWorkday() ? 1 : 0, 'jour de travail (zone OwnTracks « travail… », plugin Réveil : congé, férié ou pas de réveil = repos, week-end = repos)', ''],
            'retour_proche' => [$this->returnSoon() ? 1 : 0, 'retour bientôt (zone Approche, « je rentre à… », fin des vacances)', ''],
            'alarme' => [$alarm, 'alarme armée (commandes « Alarme armée si », lecture seulement)', ''],
            'temp_maison' => [$tin === null ? 0 : (float)$tin, 'température de la maison', '°C'],
            'temp_ext' => [$text === null ? 0 : (float)$text, 'température extérieure', '°C'],
        ] + $this->windowVars() + $pres;
    }

    /** Fenêtres de la carte Chauffage : liste choisie (« ! » = vaut 1 quand c'est fermé), sinon toutes les commandes de type Fenêtre */
    public function windowVars() {
        $open = [];
        if ($this->getConfiguration('en_heat_win', 0) == 1) {
            $refs = array_filter(array_map('trim', preg_split('/[\r\n;,]+/', (string)$this->getConfiguration('en_heat_win_cmds', ''))));
            if (empty($refs)) {
                foreach (self::watchGenericCmds('fenetres') as $g) {
                    $refs[] = ($g['inv'] ? '!' : '') . $g['cmd'];
                }
            }
            $off = self::watchOfflineIds();
            foreach ($refs as $ref) {
                $c = self::cmdFromConfig(ltrim($ref, '!'));
                if (!is_object($c) || isset($off[(int)$c->getEqLogic()->getId()])) {
                    continue; // capteur muet : sa valeur n'est pas sûre, il n'arrête pas le chauffage
                }
                $v = ollamaAgentRules::truthy($c->execCmd());
                if ($ref[0] === '!' ? !$v : $v) {
                    $open[] = self::watchShort($c);
                }
            }
        }
        return [
            'fenetre_ouverte' => [count($open), 'nombre de fenêtres ouvertes (carte Chauffage)', ''],
            'fenetres' => [empty($open) ? '' : implode(', ', $open), 'fenêtres ouvertes, en texte', ''],
        ];
    }

    /** Variables d'un agent : toutes pour l'Énergie, celles de la maison pour le Majordome */
    public function ruleVars($refresh = false) {
        if ($this->agentType() == 'energie') {
            return $this->energyVars($refresh);
        }
        if ($this->_enVars !== null && !$refresh) {
            return $this->_enVars;
        }
        $out = [];
        foreach ($this->homeVars() as $k => $x) {
            $out[$k] = ['v' => $x[0], 'd' => $x[1], 'u' => $x[2]];
        }
        return $this->_enVars = $out;
    }

    /** Mesure réglée mais illisible (vide, pas un nombre : MQTT muet, module hors ligne) : ses variables valent 0 mais sont « inconnues » */
    private function enMarkUnknown($key, $vars) {
        if (trim((string)$this->getConfiguration($key, '')) === '') {
            return;
        }
        $v = $this->enRead($key);
        if ($v === null || !is_numeric($v)) {
            foreach ($vars as $n) {
                $this->_enUnknown[$n] = $key;
            }
        }
    }

    public function energyVars($refresh = false) {
        if ($this->_enVars !== null && !$refresh) {
            return $this->_enVars;
        }
        $now = $this->enNow();
        $this->_enUnknown = [];
        $this->enMarkUnknown('en_grid', ['surplus', 'achat', 'reseau']);
        $this->enMarkUnknown('en_soc', ['soc', 'batterie_pleine']);
        $this->enMarkUnknown('en_load', ['conso']);
        $grid = $this->enRead('en_grid');
        $grid = $grid === null ? 0 : (float)$grid;
        $soc = $this->enRead('en_soc');
        $socMin = $this->enRead('en_soc_min');
        $load = $this->enRead('en_load');
        $f = $this->energyForecast();
        $pv = $this->pvForecast();
        $hourStart = $now - ($now % 3600);
        $prodDemain = 0;
        foreach ($pv as $t => $wh) {
            if ($t >= strtotime('tomorrow', $now) && $t < strtotime('tomorrow', $now) + 86400) {
                $prodDemain += $wh;
            }
        }
        $winter = in_array((int)date('n', $now), array_map('intval', explode(',', (string)$this->getConfiguration('en_winter_months', '11,12,1,2'))), true);
        $status = mb_strtolower((string)$this->enRead('en_ev_status'));
        $v = [
            'surplus' => [max(0, -$grid), 'ce qui part au réseau maintenant (la batterie est déjà servie)', 'W'],
            'achat' => [max(0, $grid), 'ce qu\'on achète au réseau maintenant', 'W'],
            'reseau' => [$grid, 'puissance réseau (+ achat, - vente)', 'W'],
            'conso' => [$load === null ? 0 : (float)$load, 'consommation de la maison maintenant', 'W'],
            'soc' => [$soc === null ? 0 : (float)$soc, 'charge de la batterie', '%'],
            'soc_mini' => [$socMin === null ? $this->enNum('en_soc_min_default', 20) : (float)$socMin, 'charge minimale de la batterie', '%'],
            'batterie_pleine' => [$this->enSocFull() ? 1 : 0, 'batterie au seuil « pleine »', ''],
            'prod_heure' => [round($pv[$hourStart] ?? 0), 'production prévue cette heure-ci (Solcast)', 'Wh'],
            'prod_restante' => [$f['pv_today'], 'production prévue d\'ici ce soir', 'kWh'],
            'prod_demain' => [round($prodDemain / 1000, 1), 'production prévue demain', 'kWh'],
            'pleine_a' => [$f['full_at'] ? (int)date('Gi', $f['full_at']) : 0, 'heure où la batterie sera pleine (0 = pas aujourd\'hui)', ''],
            'soc_coucher' => [$f['soc_sunset'] === null ? 0 : $f['soc_sunset'], 'charge prévue au coucher du soleil', '%'],
            'soc_nuit' => [$f['soc_min_night'], 'point le plus bas prévu la nuit prochaine', '%'],
            'achat_jour' => [$f['import_today'], 'achat prévu d\'ici minuit', 'kWh'],
            'achat_nuit' => [$f['import_night'], 'achat prévu la nuit prochaine', 'kWh'],
            'vente_jour' => [$f['export_today'], 'vente prévue d\'ici minuit', 'kWh'],
            'voiture_branchee' => [in_array($status, ['preparing', 'charging', 'suspendedev', 'suspendedevse', 'finishing'], true) ? 1 : 0, 'voiture branchée à la borne', ''],
            'voiture_charge' => [$status === 'charging' ? 1 : 0, 'voiture en charge', ''],
            'puissance_voiture' => [(float)($this->enRead('en_ev_power') ?? 0), 'puissance prise par la voiture', 'W'],
        ];
        $sc = $this->solcastData();
        $kwh = function ($wh) {
            return $wh === null ? 0 : round($wh / 1000, 1);
        };
        $v += [
            'prod_jour' => [$kwh($sc['jour'] ?? null), 'production prévue sur toute la journée (Solcast)', 'kWh'],
            'prod_jour_min' => [$kwh($sc['jour_min'] ?? null), 'production du jour si plus nuageux', 'kWh'],
            'prod_jour_max' => [$kwh($sc['jour_max'] ?? null), 'production du jour si dégagé', 'kWh'],
            'prod_faite' => [$kwh($sc['faite'] ?? null), 'déjà produit aujourd\'hui', 'kWh'],
            'prod_suivante' => [round($sc['heure_suivante'] ?? 0), 'production prévue l\'heure suivante', 'Wh'],
            'prod_demain_min' => [$kwh($sc['jours'][1]['min'] ?? null), 'production de demain si plus nuageux', 'kWh'],
            'prod_demain_max' => [$kwh($sc['jours'][1]['max'] ?? null), 'production de demain si dégagé', 'kWh'],
            'prod_apres_demain' => [$kwh($sc['jours'][2]['wh'] ?? null), 'production prévue après-demain', 'kWh'],
        ];
        $v += $this->homeVars() + $this->carVars() + $this->machineVars() + $this->thermalVars();
        $out = [];
        foreach ($v as $k => $x) {
            $out[$k] = ['v' => $x[0], 'd' => $x[1], 'u' => $x[2]];
        }
        $this->_enVars = $out;
        return $out;
    }

    /** Met à jour les commandes info de l'agent */
    private function energyPublish($vars) {
        foreach (self::energyInfoCmds() as $var => $d) {
            if ($var === 'chauffage_prog') {
                $this->checkAndUpdateCmd('en_chauffage_prog', self::heatProgDisplay());
                continue;
            }
            if ($var === 'decision' || !isset($vars[$var])) {
                continue;
            }
            $val = $vars[$var]['v'] ?? null;
            if ($var === 'pleine_a' || $var === 'heure_prechauffage') {
                $val = $val ? sprintf('%dh%02d', intdiv($val, 100), $val % 100) : ($var === 'pleine_a' ? 'pas aujourd\'hui' : '—');
            }
            if ($val !== null) {
                // mode test : chaque changement d'une info d'état (présent, retour proche, batterie pleine, jour de travail)
                if ($this->testNotify() && isset(self::TEST_INFO[$var])) {
                    $c = $this->getCmd('info', 'en_' . $var);
                    $old = is_object($c) ? (string)$c->execCmd() : '';
                    $new = (string)$val;
                    if (is_object($c) && $old !== '' && $old !== $new) {
                        $t = self::TEST_INFO[$var];
                        $msg = $d[1] === 'binary' ? ($t[(int)$new ? 1 : 0] ?? '') : str_replace('%s', $new, $t[1]);
                        if ($msg !== '') {
                            $this->sendToUser($msg);
                        }
                    }
                }
                $this->checkAndUpdateCmd('en_' . $var, $val);
            }
        }
    }

    /** Contexte d'évaluation des règles */
    private function ruleCtx() {
        $vars = $this->ruleVars();
        return [
            'var' => function ($name) use ($vars) {
                return isset($vars[$name]) ? $vars[$name]['v'] : null;
            },
            'cmd' => function ($ref) {
                $c = self::cmdFromConfig($ref);
                if (!is_object($c)) {
                    throw new ollamaAgentRulesError('commande introuvable : ' . $ref);
                }
                if ($c->getType() != 'info') {
                    throw new ollamaAgentRulesError($ref . ' est une commande action : la condition lit une commande info');
                }
                $v = $c->execCmd();
                return $v === null ? '' : $v;
            },
        ];
    }

    /** Vérifie une commande citée dans une règle : null si elle va */
    const RULE_DO = ['lancer_machine' => 'lance la machine hOn prête', 'demander_machine' => 'te demande pour la machine prête (oui = lancer, non = demain, ou une heure)', 'machine_demain' => 'reporte la machine prête à demain',
        'eteindre_lumieres' => 'éteint toutes les lumières allumées (sauf « Lumières à ne pas éteindre »)'];

    public function ruleCmdProblem($ref, $kind) {
        if ($kind === 'do') {
            return isset(self::RULE_DO[$ref]) ? null : 'action inconnue « ' . $ref . ' » (connues : ' . implode(', ', array_keys(self::RULE_DO)) . ')';
        }
        $c = self::cmdFromConfig($ref);
        if (!is_object($c)) {
            return 'commande introuvable : ' . $ref;
        }
        $want = $kind === 'info' ? 'info' : 'action';
        if ($c->getType() != $want) {
            return $ref . ($want === 'info' ? ' : une condition lit une commande info' : ' : une action pilote une commande action');
        }
        if ($want === 'action') {
            $why = ollamaAgentData::safetyReason($c);
            if ($why !== null) {
                return $c->getHumanName() . ' : interdit, c\'est la sûreté de la maison (' . $why . ')';
            }
            if ($kind === 'set' && $c->getSubType() == 'other') {
                return $c->getHumanName() . ' ne prend pas de valeur : écris-la seule, sans « = »';
            }
            $owner = $this->otherOwner($c);
            if ($owner !== null) {
                return $c->getHumanName() . ' est déjà pilotée par une règle de l\'agent « ' . $owner . ' » : un appareil, un seul maître (pas de contradiction)';
            }
        }
        return null;
    }

    public function checkRule($r) {
        $me = $this;
        return ollamaAgentRules::check($r, array_keys($this->ruleVars()), function ($ref, $kind) use ($me) {
            return $me->ruleCmdProblem($ref, $kind);
        });
    }

    /* ---------- Liste des règles ---------- */

    public function energyRules() {
        $raw = $this->getConfiguration('en_rules', '');
        $list = is_array($raw) ? $raw : json_decode((string)$raw, true);
        if (!is_array($list)) {
            return [];
        }
        return array_values(array_map(['ollamaAgentRules', 'normalize'], array_filter($list, 'is_array')));
    }

    public function setEnergyRules($rules) {
        $this->setConfiguration('en_rules', json_encode(array_values(array_map(['ollamaAgentRules', 'normalize'], $rules)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Heure « 20:30 » → « 20h30 » pour écrire une règle */
    private static function hTxt($v, $default) {
        return preg_match('/^(\d{1,2})[:h](\d{2})$/', trim((string)$v), $m) ? (int)$m[1] . 'h' . $m[2] : $default;
    }

    /** Commande d'un ancien réglage, ou un exemple à remplacer */
    private function oldRef($key, $example) {
        $v = trim((string)$this->getConfiguration($key, ''));
        return $v !== '' ? $v : $example;
    }

    /** Confort garanti, en haut de la liste */
    private function comfortRules() {
        $min = $this->enNum('en_heat_min', 19);
        $guard = array_filter(array_map('trim', preg_split('/[;,\n]+/', (string)$this->getConfiguration('en_heat_guard', ''))));
        $acts = empty($guard) ? ['#[Maison][PAC][Consigne]# au moins ' . $min] : array_map(function ($c) use ($min) {
            return $c . ' au moins ' . $min;
        }, $guard);
        return [['on' => empty($guard) ? 0 : 1, 'nom' => 'Confort garanti : jamais sous ' . $min . ' °C quand je suis là',
            'si' => 'present OU retour_proche', 'alors' => implode(' ; ', $acts)]];
    }

    /** Voiture : ce que faisait la brique, en 4 règles */
    private function carRules() {
        $on = $this->getConfiguration('en_ev_enable', 0) == 1 && trim((string)$this->getConfiguration('en_ev_start', '')) !== '' ? 1 : 0;
        $start = $this->oldRef('en_ev_start', '#[Véhicule][Borne de recharge][Démarrer]#');
        $stop = $this->oldRef('en_ev_stop', '#[Véhicule][Borne de recharge][Arrêter]#');
        $cur = $this->oldRef('en_ev_current', '#[Véhicule][Borne de recharge][Courant borne]#');
        $bOff = $this->oldRef('en_batt_off_cmd', '#[Batterie Victron][Victron MultiPlus-II][Choisir Mode]# = Charger only');
        $bOn = $this->oldRef('en_batt_on_cmd', '#[Batterie Victron][Victron MultiPlus-II][Choisir Mode]# = On');
        $ev = self::hTxt($this->getConfiguration('en_ev_evening', ''), '20h30');
        $low = $this->enNum('en_ev_low_load', 1200);
        $minA = $this->enNum('en_ev_min_a', 6);
        $maxA = $this->enNum('en_ev_max_a', 16);
        $night = '(heure >= ' . $ev . ' OU heure < 6h00)';
        $evening = 'voiture_branchee ET ' . $night . ' ET (voiture_charge OU conso <= ' . $low . ')';
        $notify = $this->getConfiguration('en_notify', 1) == 1 ? 1 : 0;
        return [
            ['on' => $on, 'nom' => 'Voiture : le soir, maison calme → pleine charge, batterie au repos', 'prevenir' => $notify,
                'si' => $evening,
                'alors' => $cur . ' = ' . $maxA . ' ; ' . $bOff . ' ; ' . $start],
            ['on' => $on, 'nom' => 'Voiture : en journée, seulement le surplus (maison et batterie d\'abord)', 'prevenir' => $notify, 'pause' => 0,
                'si' => 'voiture_branchee ET NON ' . $night . ' ET courant_surplus >= ' . $minA . ' ET (voiture_charge OU batterie_pleine)',
                'alors' => $cur . ' = min(' . $maxA . ', courant_surplus) ; ' . $start],
            ['on' => $on, 'nom' => 'Voiture : plus assez de soleil → pause', 'duree' => 10,
                'si' => 'voiture_charge ET NON ' . $night . ' ET courant_surplus < ' . $minA,
                'alors' => $stop . ' ; message "Charge de la voiture en pause : plus assez de soleil (la maison et la batterie d\'abord)."'],
            ['on' => $on, 'nom' => 'Batterie : en marche sauf pendant la charge du soir',
                'si' => 'NON (' . $evening . ')', 'alors' => $bOn],
        ];
    }

    /** Machines hOn : ce que faisait la brique, en 4 règles */
    private function machineRules() {
        $on = $this->getConfiguration('en_mach_enable', 0) == 1 ? 1 : 0;
        return [
            ['on' => $on, 'nom' => 'Machine : prévenir du créneau solaire', 'si' => 'machine_prete ET machine_creneau > heure',
                'alors' => 'message "{machine} : je la lance à {machine_creneau} (soleil)."'],
            ['on' => $on, 'nom' => 'Machine : lancer au soleil', 'si' => 'machine_prete ET machine_creneau > 0 ET heure >= machine_creneau',
                'alors' => 'lancer_machine'],
            ['on' => $on, 'nom' => 'Machine : hiver sans soleil → me demander', 'si' => 'machine_prete ET machine_creneau = 0 ET hiver ET NON machine_reportee',
                'alors' => 'demander_machine'],
            ['on' => $on, 'nom' => 'Machine : sinon au moment le plus ensoleillé', 'si' => 'machine_prete ET machine_creneau = 0 ET (NON hiver OU machine_reportee) ET heure >= machine_meilleur',
                'alors' => 'lancer_machine'],
        ];
    }

    /**
     * Premières règles d'un agent Énergie : les anciens réglages (chauffage, consignes et charges sur surplus,
     * voiture, machines) deviennent des règles ; sinon des exemples désactivés.
     */
    public function seedEnergyRules() {
        $rules = [];
        $heat = trim((string)$this->getConfiguration('en_heat_cmd', ''));
        if ($heat !== '' || trim((string)$this->getConfiguration('en_heat_guard', '')) !== '') {
            $rules = $this->comfortRules();
        }
        if ($heat !== '') {
            $on = $this->getConfiguration('en_heat_enable', 0) == 1 ? 1 : 0;
            $rules[] = ['on' => $on, 'nom' => 'Chauffage : baissé en ton absence', 'si' => 'NON present ET NON retour_proche', 'alors' => $heat . ' = ' . $this->enNum('en_heat_absent', 17)];
            $rules[] = ['on' => $on && $this->getConfiguration('en_heat_preheat', 1) == 1 ? 1 : 0, 'nom' => 'Chauffage : préchauffage sur le surplus', 'si' => 'batterie_pleine ET surplus >= ' . $this->enNum('en_preheat_export', 800), 'alors' => $heat . ' = ' . $this->enNum('en_heat_high', 21.5)];
            $rules[] = ['on' => $on, 'nom' => 'Chauffage : normal', 'si' => 'VRAI', 'alors' => $heat . ' = ' . $this->enNum('en_heat_normal', 20)];
        }
        foreach (preg_split('/\R/', (string)$this->getConfiguration('en_setpoints', '')) as $line) {
            $p = array_map('trim', explode(';', $line));
            if (count($p) >= 3 && $p[0] !== '') {
                $rules[] = ['on' => 1, 'nom' => 'Consigne montée sur le surplus', 'si' => 'batterie_pleine ET surplus >= ' . $this->enNum('en_sp_export', 600), 'alors' => $p[0] . ' = ' . $p[2], 'sinon' => $p[0] . ' = ' . $p[1]];
            }
        }
        foreach (preg_split('/\R/', (string)$this->getConfiguration('en_loads', '')) as $line) {
            $p = array_map('trim', explode(';', $line));
            if (count($p) >= 3 && $p[0] !== '' && is_numeric($p[2])) {
                $rules[] = ['on' => 1, 'nom' => 'Charge lancée sur le surplus (' . $p[2] . ' W)', 'si' => 'batterie_pleine ET surplus >= ' . ((float)$p[2] + 100), 'alors' => $p[0]];
                $rules[] = ['on' => 1, 'nom' => 'Charge coupée si on achète', 'si' => 'achat > ' . $this->enNum('en_import_tolerance', 300), 'alors' => $p[1]];
            }
        }
        // seulement ce que tu as déjà réglé ; le reste s'ajoute avec les boutons « Règles types »
        if ($this->getConfiguration('en_ev_enable', 0) == 1 || trim((string)$this->getConfiguration('en_ev_start', '')) !== '') {
            $rules = array_merge($rules, $this->carRules());
        }
        if ($this->getConfiguration('en_mach_enable', 0) == 1) {
            $rules = array_merge($rules, $this->machineRules());
        }
        $this->setEnergyRules($rules);
        $this->setConfiguration('en_rules_init', 1);
        $this->setConfiguration('en_rules_v2', 1);
        if (trim((string)$this->getConfiguration('en_advice_time', '')) === '') {
            $this->setConfiguration('en_advice_time', '07:00');
        }
    }

    /** Premières règles du Majordome : départs, retours, alarme (exemples désactivés) */
    public function seedHomeRules() {
        $this->setEnergyRules([
            ['on' => 0, 'nom' => 'En partant : éteindre les lumières', 'si' => 'depuis_depart <= 15', 'alors' => 'eteindre_lumieres', 'prevenir' => 1],
            ['on' => 0, 'nom' => 'Alarme armée : éteindre les lumières', 'si' => 'alarme', 'alors' => 'eteindre_lumieres', 'prevenir' => 1],
            ['on' => 0, 'nom' => 'Au retour, le soir : lumière de l\'entrée', 'si' => 'depuis_retour <= 10 ET heure >= 17h30', 'alors' => '#[Entrée][Lumière][On]#'],
        ]);
        $this->setConfiguration('en_rules_init', 1);
        $this->setConfiguration('en_rules_v2', 1);
    }

    /** Agents créés avant « tout en règles » : confort en haut, voiture et machines en bas */
    public function migrateRulesV2() {
        $rules = $this->energyRules();
        if (trim((string)$this->getConfiguration('en_heat_cmd', '')) !== '' || trim((string)$this->getConfiguration('en_heat_guard', '')) !== '') {
            $rules = array_merge($this->comfortRules(), $rules);
        }
        if ($this->getConfiguration('en_ev_enable', 0) == 1 || trim((string)$this->getConfiguration('en_ev_start', '')) !== '') {
            $rules = array_merge($rules, $this->carRules());
        }
        if ($this->getConfiguration('en_mach_enable', 0) == 1) {
            $rules = array_merge($rules, $this->machineRules());
        }
        $this->setEnergyRules($rules);
        $this->setConfiguration('en_rules_v2', 1);
    }

    /* ---------- Exécution ---------- */

    private static function ruleKey($r) {
        return substr(md5($r['si'] . '|' . $r['alors'] . '|' . $r['sinon'] . '|' . $r['duree']), 0, 12);
    }

    /** Valeur d'une consigne selon la commande : nombre arrondi et borné pour un slider */
    private static function setOptions($cmd, $value) {
        $sub = $cmd->getSubType();
        if ($sub == 'slider') {
            $v = round(ollamaAgentRules::num($value), 2);
            $min = $cmd->getConfiguration('minValue', '');
            $max = $cmd->getConfiguration('maxValue', '');
            if (is_numeric($min)) {
                $v = max((float)$min, $v);
            }
            if (is_numeric($max)) {
                $v = min((float)$max, $v);
            }
            return ['slider' => $v];
        }
        $k = ['select' => 'select', 'color' => 'color', 'message' => 'message'][$sub] ?? 'slider';
        return [$k => (string)$value];
    }

    /** Info d'état liée à une commande action (valeur de la commande, sinon état du même équipement pour un On/Off) */
    public static function linkedInfo($cmd) {
        $v = trim(str_replace('#', '', (string)$cmd->getValue()));
        if ($v !== '' && is_numeric($v)) {
            $i = cmd::byId((int)$v);
            if (is_object($i)) {
                return $i;
            }
        }
        return null;
    }

    /** Sens d'une commande sans valeur : 1 (on, allumer, marche…), 0 (off, éteindre, arrêt…) ou null */
    public static function onOff($cmd) {
        $g = strtoupper((string)$cmd->getGeneric_type());
        if (substr($g, -4) === '_OFF') {
            return 0;
        }
        if (substr($g, -3) === '_ON') {
            return 1;
        }
        $n = ollamaAgentRules::fold($cmd->getName() . ' ' . $cmd->getLogicalId());
        if (preg_match('/toggle|bascule/', $n)) {
            return null;
        }
        if (preg_match('/(^|[^a-z])(off|eteindre|eteint|arret|arreter|fermer|stop)([^a-z]|$)/', $n)) {
            return 0;
        }
        if (preg_match('/(^|[^a-z])(on|allumer|allume|marche|ouvrir|start)([^a-z]|$)/', $n)) {
            return 1;
        }
        return null;
    }

    /** Mémoire « changé à la main » d'un appareil : '' (rien), 'envoi' (ordre envoyé), 'ok' (vu dans l'état voulu) ou 'main' */
    public static function heldState($v) {
        $h = explode('|', (string)$v)[0];
        return $h === 'atteint' ? 'ok' : (in_array($h, ['ok', 'main', 'envoi'], true) ? $h : '');
    }

    public static function targetState($cmd) {
        $i = self::linkedInfo($cmd);
        $t = self::onOff($cmd);
        return ($i !== null && $t !== null && $cmd->getSubType() == 'other') ? [$i, $t] : null;
    }

    /** Un appareil = une seule règle maître : On et Off liés au même état comptent pour un */
    public static function claimKey($cmd) {
        if ($cmd->getSubType() == 'other') {
            $i = self::linkedInfo($cmd);
            if ($i !== null) {
                return 'i' . $i->getId();
            }
            if (self::onOff($cmd) !== null && is_object($cmd->getEqLogic())) {
                return 'e' . $cmd->getEqLogic()->getId();
            }
        }
        return 'c' . $cmd->getId();
    }

    /** Agent (autre que celui-ci) dont une règle active pilote déjà cet appareil */
    public function otherOwner($cmd) {
        $key = self::claimKey($cmd);
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) { // un agent désactivé ne tient rien
            if ($eq->getId() == $this->getId() || !in_array($eq->agentType(), ['energie', 'majordome'], true)) {
                continue;
            }
            foreach ($eq->allRules() as $r) {
                if (!$r['on']) {
                    continue;
                }
                preg_match_all('/#[^#]+#/', $r['alors'] . ' ' . $r['sinon'], $m);
                foreach ($m[0] as $ref) {
                    $c = self::cmdFromConfig($ref);
                    if (is_object($c) && $c->getType() == 'action' && self::claimKey($c) === $key) {
                        return $eq->getName();
                    }
                }
            }
        }
        return null;
    }

    /** Valeur actuelle connue d'une consigne : dernière envoyée, sinon l'info liée */
    private function knownSetpoint($cmd) {
        $v = config::byKey('en_sp_' . $this->getId() . '_' . $cmd->getId(), 'ollamaAgent', '');
        if ($v !== '' && is_numeric($v)) {
            return (float)$v;
        }
        $info = $cmd->getValue() !== '' ? cmd::byId((int)str_replace('#', '', (string)$cmd->getValue())) : null;
        if (is_object($info) && is_numeric($info->execCmd())) {
            return (float)$info->execCmd();
        }
        return null;
    }

    /**
     * Les règles, de haut en bas. $dry = true : rien n'est fait, retourne ce qui serait fait.
     * 1) chaque règle choisit ALORS ou SINON ; une commande pilotée par une règle n'est plus touchée par celles du dessous ;
     *    les « au moins / au plus » s'appliquent à toutes les règles, même au-dessus ;
     * 2) les actions sont faites (sûreté, anti-va-et-vient, journal).
     */
    public function runEnergyRules($dry = false, $only = null) {
        $this->_oaQuiet = true; // mode test : un message court par règle appliquée, pas une ligne par commande
        try {
            return $this->runEnergyRulesInner($dry, $only);
        } finally {
            $this->_oaQuiet = false;
        }
    }

    private function runEnergyRulesInner($dry = false, $only = null) {
        $rules = $only !== null ? [ollamaAgentRules::normalize($only)] : $this->allRules();
        $ctx = $this->ruleCtx();
        $claimed = [];
        $stateKey = 'en_rules_state_' . $this->getId();
        $state = self::cfgJson($stateKey, '{}') ?: [];
        $newState = [];
        $report = [];
        $gap = max(0, $this->enNum('en_rule_gap', 10)) * 60;
        $plans = [];
        $limits = [];
        // 1) décider
        foreach ($rules as $idx => $r) {
            if (!$r['on'] && $only === null) {
                continue;
            }
            $name = $r['nom'] !== '' ? $r['nom'] : 'règle ' . ($idx + 1);
            $key = self::ruleKey($r);
            $st = $state[$key] ?? ['b' => '', 's' => 0];
            $trace = [];
            $plan = ['nom' => $name, 'r' => $r, 'key' => $key, 'st' => $st, 'lines' => [], 'acts' => [], 'branch' => $st['b'] ?? '', 'since' => (int)($st['s'] ?? 0)];
            try {
                // une mesure illisible dans la condition : on ne change rien (pas de décision sur une valeur 0 inventée),
                // et l'appareil reste à cette règle pour qu'une règle du dessous ne le reprenne pas
                $vars0 = [];
                $cmds0 = [];
                ollamaAgentRules::refs(ollamaAgentRules::parse($r['si']), $cmds0, $vars0);
                $unk = array_values(array_intersect(array_unique($vars0), array_keys($this->_enUnknown)));
                foreach (array_unique($cmds0) as $ref) {
                    $c0 = self::cmdFromConfig('#' . trim($ref, '#') . '#');
                    if (is_object($c0) && $c0->getType() == 'info' && (string)$c0->execCmd() === '') {
                        $unk[] = $c0->getName();
                    }
                }
                if (!empty($unk)) {
                    $plan['lines'][] = 'Mesure illisible (' . implode(', ', $unk) . ') : je ne change rien';
                    foreach (ollamaAgentRules::parseActions($r['alors'] . ($r['sinon'] !== '' ? ' ; ' . $r['sinon'] : '')) as $a) {
                        if (in_array($a[0], ['set', 'run'], true) && is_object($c1 = self::cmdFromConfig($a[1]))) {
                            $claimed[self::claimKey($c1)] = $claimed[self::claimKey($c1)] ?? $name;
                        }
                    }
                    $plan['changed'] = false;
                    $plans[] = $plan;
                    continue;
                }
                $cond = ollamaAgentRules::truthy(ollamaAgentRules::evaluate(ollamaAgentRules::parse($r['si']), $ctx, $trace));
                $since = $cond ? ((int)$st['s'] ?: time()) : 0;
                $waiting = $cond && $r['duree'] > 0 && time() - $since < $r['duree'] * 60;
                $branch = $cond && !$waiting ? 'alors' : ($r['sinon'] !== '' ? 'sinon' : '');
                $plan['since'] = $since;
                $plan['branch'] = $branch;
                $plan['changed'] = $branch !== ($st['b'] ?? '');
                if ($plan['changed'] && !$dry) { // seulement quand SA condition bouge (pas à chaque passage d'une autre règle sur le même appareil)
                    // la condition a bougé : un appareil « changé à la main » reprend sa règle
                    $hk = 'en_held_' . $this->getId();
                    $held = self::cfgJson($hk, '{}') ?: [];
                    if (!empty($held)) {
                        preg_match_all('/#[^#]+#/', $r['alors'] . ' ' . $r['sinon'], $mm);
                        $n0 = count($held);
                        foreach ($mm[0] as $ref) {
                            $hc = self::cmdFromConfig($ref);
                            if (is_object($hc)) {
                                unset($held[self::claimKey($hc)]);
                            }
                        }
                        if (count($held) !== $n0) {
                            self::cfgSave($hk, json_encode($held));
                        }
                    }
                }
                $plan['lines'][] = 'Condition ' . ($cond ? 'VRAIE' : 'fausse') . ($waiting ? ' depuis ' . round((time() - $since) / 60) . ' min, j\'attends ' . $r['duree'] . ' min' : '')
                    . (empty($trace) ? '' : ' (' . implode(', ', array_map(function ($k, $v) {
                        return $k . ' = ' . (is_float($v) ? round($v, 2) : $v);
                    }, array_keys($trace), $trace)) . ')');
                foreach ($branch === '' ? [] : ollamaAgentRules::parseActions($r[$branch]) as $a) {
                    if (in_array($a[0], ['set', 'run', 'min', 'max'], true)) {
                        $p = $this->ruleCmdProblem($a[1], $a[0] === 'run' ? 'run' : 'set');
                        if ($p !== null) {
                            $plan['lines'][] = 'Impossible : ' . $p;
                            continue;
                        }
                        $cmd = self::cmdFromConfig($a[1]);
                        $cid = $cmd->getId();
                        if ($a[0] === 'min' || $a[0] === 'max') {
                            $v = ollamaAgentRules::num(ollamaAgentRules::evaluate($a[2], $ctx, $trace));
                            if (!isset($limits[$cid][$a[0]])) {
                                $limits[$cid][$a[0]] = $v;
                                $limits[$cid]['by'][$a[0]] = $name;
                            }
                            $plan['lines'][] = $cmd->getHumanName() . ' au ' . ($a[0] === 'min' ? 'moins ' : 'plus ') . $v;
                            continue;
                        }
                        $ck = self::claimKey($cmd);
                        if (isset($claimed[$ck])) {
                            $plan['lines'][] = $cmd->getHumanName() . ' : appareil déjà piloté par « ' . $claimed[$ck] . ' » (au-dessus) : rien';
                            continue;
                        }
                        $claimed[$ck] = $name;
                        $a[] = $cmd;
                        if ($a[0] === 'set') {
                            $a[2] = ollamaAgentRules::evaluate($a[2], $ctx, $trace);
                        }
                    } elseif ($a[0] === 'message' || $a[0] === 'journal') {
                        $a[1] = ollamaAgentRules::fill($a[1], $ctx);
                    } elseif ($a[0] === 'do' && $this->ruleCmdProblem($a[1], 'do') !== null) {
                        $plan['lines'][] = 'Impossible : ' . $this->ruleCmdProblem($a[1], 'do');
                        continue;
                    }
                    $plan['acts'][] = $a;
                }
            } catch (ollamaAgentRulesError $e) {
                $plan['lines'][] = 'Erreur : ' . $e->getMessage();
                $plan['error'] = true;
                if (!$dry) {
                    log::add('ollamaAgent', 'warning', '[Énergie] Règle « ' . $name . ' » : ' . $e->getMessage());
                }
            }
            $plans[] = $plan;
        }
        // 2) agir
        $setThisTick = [];
        foreach ($plans as $plan) {
            $name = $plan['nom'];
            $lines = $plan['lines'];
            $retry = false;
            $acted = [];
            $did = []; // ce qui a été fait, lisible (« Chauffe-eau › Vacances = 3 »), pour le message du mode test
            foreach ($plan['acts'] as $a) {
                $changed = !empty($plan['changed']);
                if ($a[0] === 'message' || $a[0] === 'journal') {
                    if (!$changed) {
                        $lines[] = ($a[0] === 'message' ? 'Message' : 'Journal') . ' déjà fait (seulement quand la condition change)';
                    } elseif ($dry) {
                        $lines[] = ($a[0] === 'message' ? 'Enverrait : ' : 'Noterait : ') . $a[1];
                    } else {
                        $a[0] === 'message' ? $this->sendToUser('⚡ ' . $a[1]) : $this->journal('Énergie : ' . $a[1]);
                        $acted[] = $a[1];
                    }
                    continue;
                }
                if ($a[0] === 'do') {
                    if (!$changed) {
                        $lines[] = $a[1] . ' déjà fait (seulement quand la condition change)';
                    } elseif ($dry) {
                        $lines[] = 'Ferait : ' . $a[1] . ' (' . self::RULE_DO[$a[1]] . ')';
                    } else {
                        $res = $this->ruleDo($a[1], $name);
                        $lines[] = $res;
                        $acted[] = $res;
                        $did[] = $res;
                    }
                    continue;
                }
                $cmd = end($a);
                $cid = $cmd->getId();
                if ($a[0] === 'set') {
                    $opts = self::setOptions($cmd, $a[2]);
                    if (isset($opts['slider'], $limits[$cid])) {
                        $want = $opts['slider'];
                        if (isset($limits[$cid]['min']) && $opts['slider'] < $limits[$cid]['min']) {
                            $opts['slider'] = $limits[$cid]['min'];
                        }
                        if (isset($limits[$cid]['max']) && $opts['slider'] > $limits[$cid]['max']) {
                            $opts['slider'] = $limits[$cid]['max'];
                        }
                        if ($opts['slider'] != $want) {
                            $lines[] = 'Limité à ' . $opts['slider'] . ' (demandé ' . $want . ') par « ' . implode(' / ', $limits[$cid]['by']) . ' »';
                        }
                    }
                    $setThisTick[$cid] = 1;
                    $val = reset($opts);
                    // « Off » convient aussi (batterie basse)… sauf s'il y a du soleil : en « Off » la batterie ne prend pas le surplus
                    $aussi = (array)($plan['r']['aussi'] ?? []);
                    $insiste = false; // soleil : on renvoie toutes les 10 min, en silence, sans pause (sinon le surplus est perdu)
                    if (!empty($aussi) && ((float)$ctx['var']('surplus') >= 100 || (float)$ctx['var']('prod_heure') >= 300)) {
                        $aussi = [];
                        $insiste = true;
                    }
                    $sp = $this->setpointSend($cmd, $opts, $name . ' : ' . $val, $plan['r']['pause'] !== '' ? $plan['r']['pause'] * 60 : $gap, $dry, $lines, $aussi, $insiste);
                    if ($sp === true) { // « renvoi » : un nouvel essai a son propre message (🔁), pas celui de la règle
                        $acted[] = $cmd->getName() . ' ' . $val;
                        $did[] = (is_object($cmd->getEqLogic()) ? $cmd->getEqLogic()->getName() . ' › ' : '') . $cmd->getName() . ' = ' . $val;
                    }
                    continue;
                }
                // commande sans valeur : quand la condition change ; si on connaît l'état de l'appareil (On/Off liés),
                // tant qu'il n'est pas dans l'état voulu
                $target = self::targetState($cmd);
                $off = false;
                if ($target !== null) {
                    $cur = ollamaAgentRules::truthy($target[0]->execCmd()) ? 1 : 0;
                    $off = $cur !== $target[1];
                    // « changé à la main », une seule mémoire par appareil : « ok » = vu dans l'état voulu, « main » = changé ensuite sans moi.
                    // Effacée quand la condition d'une règle de l'appareil change, au départ, au retour et au changement d'état de la maison.
                    $hk = 'en_held_' . $this->getId();
                    $held = self::cfgJson($hk, '{}') ?: [];
                    $cidS = self::claimKey($cmd); // par appareil : On et Off liés au même état comptent pour un
                    $hraw = (string)($held[$cidS] ?? '');
                    $hs = self::heldState($hraw);
                    if ($hs === 'envoi') { // ordre envoyé : l'appareil a réagi (son état a bougé depuis) → « ok » ; sinon ordre perdu → renvoyé
                        $vd = method_exists($target[0], 'getValueDate') ? (int)strtotime((string)$target[0]->getValueDate()) : 0;
                        $hs = $vd > (int)explode('|', $hraw)[1] + 5 ? 'ok' : '';
                    } elseif ($hs === 'ok' && ($hp = explode('|', $hraw)) && isset($hp[1]) && $hp[1] !== (string)$target[1]) {
                        $hs = ''; // vu dans l'état voulu par une autre règle (l'inverse de celui-ci) : pas une main
                    }
                    if (!$off) {
                        if ($hraw !== 'ok|' . $target[1] && !$dry) {
                            if ($hs === 'main' && strpos($hraw, '|*') === false && ($this->testNotify() || $plan['r']['prevenir'])) { // « * » : demandé par message, déjà répondu
                                $eqn = is_object($cmd->getEqLogic()) ? $cmd->getEqLogic()->getName() : $cmd->getName();
                                $this->sendToUser('👍 ' . $eqn . ' remis comme le veut la règle : je reprends le pilotage normal.');
                            }
                            $held[$cidS] = 'ok|' . $target[1];
                            self::cfgSave($hk, json_encode($held));
                        }
                        $lines[] = $cmd->getHumanName() . ' : déjà dans l\'état voulu';
                        continue;
                    }
                    if (!$changed && $hs !== '') { // il était dans l'état voulu (ou déjà changé à la main) et la condition n'a pas bougé
                        $lines[] = $cmd->getHumanName() . ' : changé à la main, je n\'y touche plus jusqu\'au prochain changement';
                        if (!$dry && $hs === 'ok') {
                            $held[$cidS] = 'main|' . time();
                            self::cfgSave($hk, json_encode($held));
                            $eqn = is_object($cmd->getEqLogic()) ? $cmd->getEqLogic()->getName() : $cmd->getName();
                            $this->journal('Énergie : ' . $eqn . ' changé à la main, la règle « ' . $name . ' » n\'y touche plus jusqu\'au prochain changement.');
                            if ($this->testNotify() || $plan['r']['prevenir']) {
                                $this->sendToUser('✋ ' . $eqn . ' changé à la main : je n\'y touche plus jusqu\'au prochain changement (départ, retour ou surplus).');
                            }
                        }
                        continue;
                    }
                } elseif (!$changed) {
                    $lines[] = $cmd->getHumanName() . ' déjà lancée (seulement quand la condition change)';
                    continue;
                }
                if ($dry) {
                    $lines[] = 'Lancerait ' . $cmd->getHumanName() . ($off && !$changed ? ' (l\'appareil n\'est pas dans l\'état voulu)' : '');
                    continue;
                }
                $res = $this->enActCmd($cmd, [], $name, false, $changed ? 60 : ($plan['r']['pause'] !== '' ? $plan['r']['pause'] * 60 : $gap));
                if ($res === null) {
                    $retry = true; // trop tôt (anti-va-et-vient) : on réessaie au prochain passage
                } elseif ($res === true) {
                    $acted[] = $cmd->getName();
                    $did[] = (is_object($cmd->getEqLogic()) ? $cmd->getEqLogic()->getName() . ' › ' : '') . $cmd->getName();
                    $this->whChkArm($cmd);
                    if ($target !== null) { // c'est moi qui change l'appareil : pas une main
                        $hk = 'en_held_' . $this->getId();
                        $held = self::cfgJson($hk, '{}') ?: [];
                        $held[self::claimKey($cmd)] = 'envoi|' . time();
                        self::cfgSave($hk, json_encode($held));
                    }
                }
            }
            if (!$dry && !empty($acted) && $this->testNotify()) {
                // le message court décrit le « alors » : quand c'est le « sinon » qui agit, son propre message (ou le nom de la règle)
                $court = $plan['branch'] === 'sinon' ? (string)($plan['r']['court_sinon'] ?? '') : (string)($plan['r']['court'] ?? '');
                $this->sendToUser(($court !== '' ? ollamaAgentRules::fill($court, $ctx) : '⚡ ' . $name)
                    . (!empty($did) ? "\n→ " . implode("\n→ ", $did) : '')); // mode test : les actions faites, pour voir
            }
            if (!$dry && $plan['r']['prevenir'] && !empty($acted) && !$this->testNotify()) {
                $this->sendToUser('⚡ ' . $name . ' : ' . implode(', ', $acted));
            }
            $newState[$plan['key']] = !empty($plan['error']) ? $plan['st'] : ['b' => $retry ? ($plan['st']['b'] ?? '') : $plan['branch'], 's' => $plan['since']];
            $report[] = ['nom' => $name, 'lignes' => $lines, 'groupe' => $plan['r']['groupe'] ?? 'Mes règles', 'court' => (string)($plan['r']['court'] ?? '')];
        }
        // limites sur des consignes qu'aucune règle n'a touchées ce passage : on corrige la valeur actuelle si besoin
        foreach ($limits as $cid => $l) {
            if (isset($setThisTick[$cid])) {
                continue;
            }
            $cmd = cmd::byId($cid);
            $cur = is_object($cmd) ? $this->knownSetpoint($cmd) : null;
            if ($cur === null) {
                continue;
            }
            $to = isset($l['min']) && $cur < $l['min'] ? $l['min'] : (isset($l['max']) && $cur > $l['max'] ? $l['max'] : null);
            if ($to !== null) {
                $lines = [];
                $this->setpointSend($cmd, self::setOptions($cmd, $to), implode(' / ', $l['by']) . ' : ' . $to, $gap, $dry, $lines);
                $report[] = ['nom' => implode(' / ', $l['by']), 'lignes' => array_merge([$cmd->getHumanName() . ' était à ' . $cur], $lines)];
            }
        }
        if (!$dry && $only === null) {
            self::cfgSave($stateKey, json_encode($newState));
        }
        return $report;
    }

    /** Envoie une consigne si elle change (mémoire de la dernière envoyée) */
    private function setpointSend($cmd, $opts, $why, $gap, $dry, &$lines, $aussi = [], $insiste = false) {
        $val = reset($opts);
        $mem = 'en_sp_' . $this->getId() . '_' . $cmd->getId();
        $sentAt = 'en_spt_' . $this->getId() . '_' . $cmd->getId();
        if ((string)config::byKey($mem, 'ollamaAgent', '') === (string)$val) {
            // commande à choix (ex. mode de l'onduleur) avec un état : on vérifie que le mode est bien passé ;
            // sinon on renvoie, au plus toutes les 10 min
            $info = $cmd->getSubType() == 'select' ? self::linkedInfo($cmd) : null;
            $now = is_object($info) ? mb_strtolower(trim((string)$info->execCmd())) : null;
            // garde-fou : l'appareil qui repasse tout seul dans un autre mode (BMS, batterie trop basse…) n'est pas combattu sans fin
            $revK = $sentAt . '_rev';
            $revRaw = config::byKey($revK, 'ollamaAgent', '[]'); // Jeedom rend déjà le JSON en tableau
            $rev = array_values(array_filter(is_array($revRaw) ? $revRaw : (array)json_decode((string)$revRaw, true), function ($t) {
                return time() - (int)$t < 7200;
            }));
            $okVals = array_map(function ($v) {
                return mb_strtolower(trim((string)$v));
            }, array_merge([$val], $aussi));
            if ($now === null || in_array($now, $okVals, true)) {
                if ($now !== null && $now !== mb_strtolower(trim((string)$val))) {
                    $lines[] = $cmd->getHumanName() . ' en « ' . $info->execCmd() . ' » : convient aussi (pas de renvoi)';
                    return false;
                }
                if ($now !== null && (int)config::byKey($sentAt . '_n', 'ollamaAgent', 0) > 0) {
                    config::remove($sentAt . '_n', 'ollamaAgent');
                    if (!$dry && count($rev) <= 1) { // la 1re fois seulement ; ensuite en silence
                        $this->sendToUser('✅ ' . $cmd->getEqLogic()->getName() . ' : « ' . $val . ' » bien passé.');
                    }
                }
                if ($now !== null && !$dry) {
                    config::save($sentAt . '_ok', 1, 'ollamaAgent'); // vu dans le bon mode
                }
                $lines[] = $cmd->getHumanName() . ' déjà à ' . $val;
                return false;
            }
            $pause = (int)config::byKey($sentAt . '_pause', 'ollamaAgent', 0);
            if (!$dry && (int)config::byKey($sentAt . '_ok', 'ollamaAgent', 0) == 1) { // il était dans le bon mode : il en est ressorti tout seul
                config::remove($sentAt . '_ok', 'ollamaAgent');
                $rev[] = time();
                config::save($revK, json_encode($rev), 'ollamaAgent');
                if (count($rev) >= 3 && $pause < time() && !$insiste) {
                    $pause = time() + 7200;
                    config::save($sentAt . '_pause', $pause, 'ollamaAgent');
                    $msg = '⚠️ ' . $cmd->getEqLogic()->getName() . ' repasse tout seul en « ' . $info->execCmd() . ' » (' . count($rev) . ' fois en 2 h) : je ne renvoie plus « ' . $val . ' » avant ' . date('H:i', $pause) . '. Vérifie-le (batterie trop basse, BMS ?).';
                    $this->journal('Énergie : ' . $msg);
                    $this->sendToUser($msg);
                }
            }
            if ($pause > time() && !$insiste) {
                $lines[] = $cmd->getHumanName() . ' : repasse tout seul en « ' . $info->execCmd() . ' », pas de nouvel essai avant ' . date('H:i', $pause);
                return false;
            }
            if (time() - (int)config::byKey($sentAt, 'ollamaAgent', 0) < 600) {
                $lines[] = $cmd->getHumanName() . ' : « ' . $val . ' » envoyé, pas encore passé (état : ' . $info->execCmd() . ') ; nouvel essai dans 10 min au plus';
                return false;
            }
            if ($dry) {
                $lines[] = 'Renverrait ' . $cmd->getHumanName() . ' à ' . $val . ' (pas passé : état ' . $info->execCmd() . ')';
                return false;
            }
            $n = (int)config::byKey($sentAt . '_n', 'ollamaAgent', 0) + 1;
            config::save($sentAt . '_n', $n, 'ollamaAgent');
            if (!$insiste && (($n == 1 && count($rev) <= 1) || $n == 3)) {
                $this->sendToUser('🔁 ' . $cmd->getEqLogic()->getName() . ' toujours en « ' . $info->execCmd() . ' » au lieu de « ' . $val . ' » : je renvoie la commande'
                    . ($n == 3 ? ' (3e essai, vérifie l\'onduleur)' : '') . '.');
            }
            $this->enActCmd($cmd, $opts, $why . ' (nouvel essai)', false, 0);
            config::save($sentAt, time(), 'ollamaAgent');
            return 'renvoi';
        }
        $info = $cmd->getSubType() == 'select' ? self::linkedInfo($cmd) : null;
        $aussiL = array_map(function ($v) {
            return mb_strtolower(trim((string)$v));
        }, $aussi);
        if (is_object($info) && in_array(mb_strtolower(trim((string)$info->execCmd())), array_merge([mb_strtolower(trim((string)$val))], $aussiL), true)) {
            // déjà dans ce mode, ou un mode qui convient aussi (premier passage, changé à la main, mis en « Off » par l'appareil) : rien à envoyer
            if (!$dry) {
                self::cfgSave($mem, (string)$val);
            }
            $lines[] = $cmd->getHumanName() . ' déjà à ' . $val;
            return false;
        }
        if ($dry) {
            $lines[] = 'Mettrait ' . $cmd->getHumanName() . ' à ' . $val;
            return false;
        }
        if ($this->enActCmd($cmd, $opts, $why, false, $gap) === true) {
            $this->whChkArm($cmd);
            self::cfgSave($mem, (string)$val);
            config::save($sentAt, time(), 'ollamaAgent');
            config::remove($sentAt . '_n', 'ollamaAgent');
            return true;
        }
        return false;
    }

    /** « Tester » dans l'agent : ce que ferait la règle maintenant, sans rien faire */
    public function testEnergyRule($r) {
        $chk = $this->checkRule($r);
        $out = [];
        foreach ($chk['errors'] as $e) {
            $out[] = '❌ ' . $e;
        }
        foreach ($chk['warnings'] as $w) {
            $out[] = '⚠️ ' . $w;
        }
        if (empty($chk['errors'])) {
            $rep = $this->runEnergyRules(true, $r);
            foreach ($rep[0]['lignes'] ?? [] as $l) {
                $out[] = $l;
            }
            $out[] = '(sans compter les règles du dessus qui pilotent peut-être déjà la même commande)';
        }
        return implode("\n", $out);
    }

    /* ---------- L'IA propose une règle ---------- */

    /** Commandes que l'IA peut citer : celles des règles, de l'agent et la liste « Commandes autorisées » */
    private function ruleCmdCatalog() {
        $ids = [];
        foreach ($this->energyRules() as $r) {
            preg_match_all('/#[^#]+#/', $r['si'] . ' ' . $r['alors'] . ' ' . $r['sinon'], $m);
            foreach ($m[0] as $ref) {
                $c = self::cmdFromConfig($ref);
                if (is_object($c)) {
                    $ids[$c->getId()] = $c;
                }
            }
        }
        foreach ((array)$this->getConfiguration() as $k => $v) {
            if (strpos((string)$k, 'en_') === 0 && is_string($v) && strpos($v, '#') !== false) {
                $c = self::cmdFromConfig(self::enSpec(trim(explode(';', $v)[0]))[0]);
                if (is_object($c)) {
                    $ids[$c->getId()] = $c;
                }
            }
        }
        foreach ($this->exposedActionIds() as $id) {
            $c = cmd::byId((int)$id);
            if (is_object($c)) {
                $ids[$c->getId()] = $c;
            }
        }
        $l = [];
        foreach (array_slice($ids, 0, 150, true) as $c) {
            if ($c->getType() == 'action' && ollamaAgentData::safetyReason($c) !== null) {
                continue;
            }
            $l[] = '- #' . $c->getHumanName() . '# (' . $c->getType() . ($c->getType() == 'action' ? ', ' . ($c->getSubType() == 'other' ? 'sans valeur' : 'avec valeur') : '') . ')';
        }
        return implode("\n", $l);
    }

    /** Aide pour l'IA : syntaxe, variables avec leur valeur, règles actuelles */
    public function rulesAiHelp() {
        $vars = [];
        foreach ($this->ruleVars() as $k => $x) {
            $vars[] = '- ' . $k . ' : ' . $x['d'] . ($x['u'] !== '' ? ' (' . $x['u'] . ')' : '') . ', maintenant ' . (is_float($x['v']) ? round($x['v'], 1) : $x['v']);
        }
        $cur = [];
        foreach ($this->allRules() as $i => $r) {
            $cur[] = ($i + 1) . '. ' . ($r['on'] ? '' : '[désactivée] ') . ($r['nom'] !== '' ? $r['nom'] . ' : ' : '') . ollamaAgentRules::text($r);
        }
        return ollamaAgentRules::syntaxHelp()
            . "\n\nVariables :\n" . implode("\n", $vars)
            . "\n\nCommandes Jeedom connues :\n" . $this->ruleCmdCatalog()
            . "\n\nRègles actuelles :\n" . (empty($cur) ? '(aucune)' : implode("\n", $cur))
            . "\n\nInterdit : alarme, caméras, portes, serrures, modes de la maison (sûreté)."
            . "\nChauffage : le confort passe avant le solaire et la batterie. Une règle peut monter le chauffage sur le surplus (préchauffage) ou le baisser en absence, jamais le baisser faute de soleil ou de batterie : on chauffe quand même et on achète au réseau.";
    }

    /** Bouton « Écrire avec l'IA » : une consigne en français devient une règle (à vérifier puis sauvegarder) */
    public function ruleFromText($text) {
        $text = trim((string)$text);
        if ($text === '') {
            throw new Exception('Écris ce que tu veux, par exemple : l\'été garde 30 % de batterie pour la nuit.');
        }
        $sys = "Tu écris UNE règle pour le pilotage énergie d'une maison (plugin Jeedom Majord'IA), à partir de la consigne de l'utilisateur.\n"
            . $this->rulesAiHelp()
            . "\n\nRéponds seulement en JSON : {\"nom\":\"titre court\",\"si\":\"condition\",\"alors\":\"actions\",\"sinon\":\"actions ou vide\",\"duree\":0,\"explication\":\"une phrase\"}. "
            . "N'utilise que les variables et commandes listées ; s'il manque une commande, écris #[?][?][?]# et dis-le dans l'explication.";
        $raw = self::askDirect('Consigne : ' . $text, $sys, (string)$this->getConfiguration('model', 'qwen2.5vl:7b'), '', ['agent' => $this->getId(), 'format' => 'json', 'timeout' => 180]);
        $raw = trim(preg_replace('/^```(?:json)?|```$/m', '', (string)$raw));
        $j = json_decode($raw, true);
        if (!is_array($j)) {
            if (preg_match('/\{.*\}/s', $raw, $m)) {
                $j = json_decode($m[0], true);
            }
        }
        if (!is_array($j)) {
            throw new Exception('L\'IA n\'a pas rendu de règle lisible : ' . mb_substr($raw, 0, 200));
        }
        $rule = ollamaAgentRules::normalize($j + ['on' => 1]);
        $rule['on'] = 1;
        $chk = $this->checkRule($rule);
        return ['rule' => $rule, 'explication' => trim((string)($j['explication'] ?? '')), 'errors' => $chk['errors'], 'warnings' => $chk['warnings']];
    }

    /** Outil de l'IA (conversation) : propose une règle, ajoutée seulement si tu réponds oui */
    public function energyRulePropose($args) {
        if (!in_array($this->agentType(), ['energie', 'majordome'], true)) {
            return 'Seuls les agents Énergie et Majordome ont des règles.';
        }
        $rule = ollamaAgentRules::normalize($args + ['on' => 1]);
        $rule['on'] = 1;
        $chk = $this->checkRule($rule);
        if (!empty($chk['errors'])) {
            return 'Règle refusée, corrige-la : ' . implode(' ; ', $chk['errors']);
        }
        $this->_pendingActions[] = ['tool' => 'energy_rule_add', 'args' => $rule,
            'desc' => 'ajouter la règle « ' . ($rule['nom'] !== '' ? $rule['nom'] : 'sans nom') . ' » : ' . ollamaAgentRules::text($rule)];
        $this->journal('Règle proposée : ' . ollamaAgentRules::text($rule));
        return 'Règle valide. Elle sera proposée à l\'utilisateur, qui répondra oui ou non.'
            . (empty($chk['warnings']) ? '' : ' Remarques : ' . implode(' ; ', $chk['warnings']));
    }

    /** Ajout validé (réponse « oui ») */
    public function energyRuleAdd($args) {
        if (!$this->_approving) {
            return 'Une règle ne s\'ajoute qu\'après ton accord.';
        }
        $rule = ollamaAgentRules::normalize($args);
        $chk = $this->checkRule($rule);
        if (!empty($chk['errors'])) {
            return 'Règle refusée : ' . implode(' ; ', $chk['errors']);
        }
        $rules = $this->energyRules();
        $rules[] = $rule;
        $this->setEnergyRules($rules);
        $this->save();
        $this->journal('Règle ajoutée : ' . ollamaAgentRules::text($rule));
        return 'règle « ' . $rule['nom'] . ' » ajoutée en bas de la liste (modifiable dans l\'agent)';
    }
}
