<?php
/* Règles d'énergie modifiables (agent Énergie) :
 * - les calculs du plugin deviennent des variables (surplus, soc, pleine_a…) et des commandes info Jeedom ;
 * - les règles « SI … ALORS … SINON … » écrites dans l'agent pilotent, de haut en bas, toutes les 5 minutes ;
 * - l'IA peut proposer une règle (depuis l'agent ou par message), que tu valides.
 * Le code garde seulement les calculs et les garde-fous (sûreté, anti-va-et-vient, journal). */

trait ollamaAgentEnergyRules {

    private $_enVars = null;
    private $_approving = false;

    /* ---------- Variables ---------- */

    /** Commandes info publiées : variable => [nom, sous-type, unité, visible] */
    public static function energyInfoCmds() {
        return [
            'surplus' => ['Surplus disponible', 'numeric', 'W', 1],
            'achat' => ['Achat réseau', 'numeric', 'W', 0],
            'batterie_pleine' => ['Batterie pleine', 'binary', '', 0],
            'pleine_a' => ['Batterie pleine vers', 'string', '', 1],
            'soc_coucher' => ['Batterie au coucher du soleil', 'numeric', '%', 0],
            'soc_nuit' => ['Batterie point bas cette nuit', 'numeric', '%', 1],
            'prod_restante' => ['Production restante aujourd\'hui', 'numeric', 'kWh', 0],
            'prod_demain' => ['Production prévue demain', 'numeric', 'kWh', 0],
            'achat_jour' => ['Achat prévu d\'ici minuit', 'numeric', 'kWh', 0],
            'achat_nuit' => ['Achat prévu cette nuit', 'numeric', 'kWh', 0],
            'vente_jour' => ['Vente prévue d\'ici minuit', 'numeric', 'kWh', 0],
            'jour_travail' => ['Jour de travail', 'binary', '', 0],
            'present' => ['Présent', 'binary', '', 0],
            'retour_proche' => ['Retour proche', 'binary', '', 0],
            'temp_retour' => ['Température prévue à mon retour', 'numeric', '°C', 0],
            'heure_prechauffage' => ['Heure de préchauffage', 'string', '', 0],
            'perte_heure' => ['Perte de la maison', 'numeric', '°C/h', 0],
            'kwh_par_degre' => ['kWh pour gagner 1 °C', 'numeric', 'kWh', 0],
            'decision' => ['Dernière décision', 'string', '', 1],
        ];
    }

    /** Crée les commandes info de l'agent Énergie (appelé par postSave) */
    public function energyEnsureCmds() {
        foreach (self::energyInfoCmds() as $var => $d) {
            $c = $this->getCmd(null, 'en_' . $var);
            if (!is_object($c)) {
                $c = $this->ensureCmd('en_' . $var, $d[0], 'info', $d[1], $d[3]);
                if ($d[2] !== '') {
                    $c->setUnite($d[2]);
                    $c->save();
                }
            }
        }
    }

    /** Retour bientôt (jour de travail, heure de retour moins l'avance) ou condition « approche » vraie */
    public function returnSoon() {
        if ($this->enCondition('en_approach') === true) {
            return true;
        }
        if ($this->isPresent() || !$this->isWorkday()) {
            return false;
        }
        $back = strtotime(date('Y-m-d', $this->enNow()) . ' ' . ((string)$this->getConfiguration('en_return_time', '17:30') ?: '17:30'));
        $ahead = $this->enNum('en_heat_ahead', 60) * 60;
        $now = $this->enNow();
        return $back !== false && $now >= $back - $ahead && $now <= $back + 3 * 3600;
    }

    /**
     * Toutes les variables utilisables dans les règles : nom => ['v' => valeur, 'd' => description, 'u' => unité].
     * Calculées une fois par passage.
     */
    public function energyVars($refresh = false) {
        if ($this->_enVars !== null && !$refresh) {
            return $this->_enVars;
        }
        $now = $this->enNow();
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
            'soc_nuit' => [$f['soc_min_night'], 'point le plus bas prévu cette nuit', '%'],
            'achat_jour' => [$f['import_today'], 'achat prévu d\'ici minuit', 'kWh'],
            'achat_nuit' => [$f['import_night'], 'achat prévu cette nuit', 'kWh'],
            'vente_jour' => [$f['export_today'], 'vente prévue d\'ici minuit', 'kWh'],
            'heure' => [(int)date('Gi', $now), 'heure actuelle (14h30 = 1430)', ''],
            'jour' => [(int)date('N', $now), 'jour de la semaine (1 = lundi … 7 = dimanche)', ''],
            'mois' => [(int)date('n', $now), 'mois (1 à 12)', ''],
            'ete' => [in_array((int)date('n', $now), [6, 7, 8], true) ? 1 : 0, 'juin, juillet, août', ''],
            'hiver' => [$winter ? 1 : 0, 'mois d\'hiver réglés dans l\'agent', ''],
            'present' => [$this->isPresent() ? 1 : 0, 'quelqu\'un à la maison (condition Présence)', ''],
            'jour_travail' => [$this->isWorkday() ? 1 : 0, 'jour de travail (Réveils, OwnTracks, sinon lundi-vendredi)', ''],
            'retour_proche' => [$this->returnSoon() ? 1 : 0, 'retour à la maison bientôt', ''],
            'voiture_branchee' => [in_array($status, ['preparing', 'charging', 'suspendedev', 'suspendedevse', 'finishing'], true) ? 1 : 0, 'voiture branchée à la borne', ''],
            'voiture_charge' => [$status === 'charging' ? 1 : 0, 'voiture en charge', ''],
            'puissance_voiture' => [(float)($this->enRead('en_ev_power') ?? 0), 'puissance prise par la voiture', 'W'],
        ];
        $v += $this->thermalVars() + $this->presenceVars();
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
            if ($var === 'decision') {
                continue;
            }
            $val = $vars[$var]['v'] ?? null;
            if ($var === 'pleine_a' || $var === 'heure_prechauffage') {
                $val = $val ? sprintf('%dh%02d', intdiv($val, 100), $val % 100) : ($var === 'pleine_a' ? 'pas aujourd\'hui' : '—');
            }
            if ($val !== null) {
                $this->checkAndUpdateCmd('en_' . $var, $val);
            }
        }
    }

    /**
     * Confort garanti : une consigne de chauffage ne descend jamais sous le minimum quand tu es là
     * (ou rentres bientôt), quoi que disent le solaire, la batterie ou une règle. null si pas concernée.
     */
    public function comfortFloor($cmdId) {
        if (!isset($this->cmdList('en_heat_guard')[$cmdId])) {
            return null;
        }
        $vars = $this->energyVars();
        if (empty($vars['present']['v']) && empty($vars['retour_proche']['v'])) {
            return null;
        }
        return $this->enNum('en_heat_min', 19);
    }

    /** Contexte d'évaluation des règles */
    private function ruleCtx() {
        $vars = $this->energyVars();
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
    public function ruleCmdProblem($ref, $kind) {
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
        }
        return null;
    }

    public function checkRule($r) {
        $me = $this;
        return ollamaAgentRules::check($r, array_keys($this->energyVars()), function ($ref, $kind) use ($me) {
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

    /**
     * Premières règles d'un agent Énergie : les réglages des versions précédentes (chauffage, consignes et charges sur
     * surplus) deviennent des règles ; sinon des exemples désactivés.
     */
    public function seedEnergyRules() {
        $rules = [];
        $heat = trim((string)$this->getConfiguration('en_heat_cmd', ''));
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
        if (empty($rules)) {
            $rules = [
                ['on' => 0, 'nom' => 'Exemple : chauffe-eau sur le surplus', 'si' => 'batterie_pleine ET surplus >= 600', 'duree' => 10,
                    'alors' => '#[Salle de bain][Chauffe-eau][Consigne]# = 65', 'sinon' => '#[Salle de bain][Chauffe-eau][Consigne]# = 55'],
                ['on' => 0, 'nom' => 'Exemple : chauffage baissé en mon absence', 'si' => 'NON present ET NON retour_proche', 'alors' => '#[Maison][PAC][Consigne]# = 17'],
                ['on' => 0, 'nom' => 'Exemple : préchauffage sur le surplus', 'si' => 'batterie_pleine ET surplus >= 800', 'alors' => '#[Maison][PAC][Consigne]# = 21.5'],
                ['on' => 0, 'nom' => 'Exemple : chauffage normal', 'si' => 'VRAI', 'alors' => '#[Maison][PAC][Consigne]# = 20'],
                ['on' => 1, 'nom' => 'Prévenir si on achètera la nuit', 'si' => 'heure entre 18h00 et 18h10 ET achat_nuit >= 2', 'alors' => 'message "Cette nuit la batterie ne suffira pas : environ {achat_nuit} kWh achetés (point bas {soc_nuit} %)."'],
            ];
        }
        $this->setEnergyRules($rules);
        $this->setConfiguration('en_rules_init', 1);
    }

    /* ---------- Exécution ---------- */

    /** Commandes tenues par les briques voiture et machines : les règles ne les touchent pas */
    private function bricksClaimed() {
        $ids = [];
        if ($this->getConfiguration('en_ev_enable', 0) == 1) {
            foreach (['en_ev_current', 'en_ev_start', 'en_ev_stop', 'en_batt_off_cmd', 'en_batt_on_cmd'] as $k) {
                $c = $this->enCmd($k);
                if (is_object($c)) {
                    $ids[$c->getId()] = 'la brique voiture';
                }
            }
        }
        if ($this->getConfiguration('en_mach_enable', 0) == 1) {
            foreach (self::honMachines() as $eq) {
                $c = $eq->getCmd('action', 'start_selected');
                if (is_object($c)) {
                    $ids[$c->getId()] = 'la brique machines';
                }
            }
        }
        return $ids;
    }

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

    /**
     * Les règles, de haut en bas. $dry = true : rien n'est fait, retourne ce qui serait fait.
     * Une commande pilotée par une règle n'est plus touchée par les règles du dessous dans le même passage.
     */
    public function runEnergyRules($dry = false, $only = null) {
        $rules = $only !== null ? [ollamaAgentRules::normalize($only)] : $this->energyRules();
        $ctx = $this->ruleCtx();
        $claimed = $this->bricksClaimed();
        $stateKey = 'en_rules_state_' . $this->getId();
        $state = json_decode((string)config::byKey($stateKey, 'ollamaAgent', '{}'), true) ?: [];
        $newState = [];
        $report = [];
        $gap = max(0, $this->enNum('en_rule_gap', 10)) * 60;
        foreach ($rules as $idx => $r) {
            if (!$r['on'] && $only === null) {
                continue;
            }
            $name = $r['nom'] !== '' ? $r['nom'] : 'règle ' . ($idx + 1);
            $key = self::ruleKey($r);
            $st = $state[$key] ?? ['b' => '', 's' => 0];
            $trace = [];
            $lines = [];
            try {
                $cond = ollamaAgentRules::truthy(ollamaAgentRules::evaluate(ollamaAgentRules::parse($r['si']), $ctx, $trace));
                $since = $cond ? ((int)$st['s'] ?: time()) : 0;
                $waiting = $cond && $r['duree'] > 0 && time() - $since < $r['duree'] * 60;
                $branch = $cond && !$waiting ? 'alors' : ($r['sinon'] !== '' ? 'sinon' : '');
                $changed = $branch !== ($st['b'] ?? '');
                $lines[] = 'Condition ' . ($cond ? 'VRAIE' : 'fausse') . ($waiting ? ' depuis ' . round((time() - $since) / 60) . ' min, j\'attends ' . $r['duree'] . ' min' : '')
                    . (empty($trace) ? '' : ' (' . implode(', ', array_map(function ($k, $v) {
                        return $k . ' = ' . (is_float($v) ? round($v, 2) : $v);
                    }, array_keys($trace), $trace)) . ')');
                $retry = false;
                $acted = [];
                foreach ($branch === '' ? [] : ollamaAgentRules::parseActions($r[$branch]) as $a) {
                    if ($a[0] === 'message' || $a[0] === 'journal') {
                        $txt = ollamaAgentRules::fill($a[1], $ctx);
                        if (!$changed) {
                            $lines[] = ($a[0] === 'message' ? 'Message' : 'Journal') . ' déjà fait (seulement quand la condition change)';
                        } elseif ($dry) {
                            $lines[] = ($a[0] === 'message' ? 'Enverrait : ' : 'Noterait : ') . $txt;
                        } else {
                            $a[0] === 'message' ? $this->sendToUser('⚡ ' . $txt) : $this->journal('Énergie : ' . $txt);
                            $acted[] = $txt;
                        }
                        continue;
                    }
                    $cmd = self::cmdFromConfig($a[1]);
                    $p = $this->ruleCmdProblem($a[1], $a[0]);
                    if ($p !== null) {
                        $lines[] = 'Impossible : ' . $p;
                        continue;
                    }
                    $cid = $cmd->getId();
                    if (isset($claimed[$cid])) {
                        $lines[] = $cmd->getHumanName() . ' déjà pilotée par ' . $claimed[$cid] . ' : rien';
                        continue;
                    }
                    $claimed[$cid] = '« ' . $name . ' » (au-dessus)';
                    if ($a[0] === 'set') {
                        $opts = self::setOptions($cmd, ollamaAgentRules::evaluate($a[2], $ctx, $trace));
                        $floor = $this->comfortFloor($cid);
                        if ($floor !== null && isset($opts['slider']) && $opts['slider'] < $floor) {
                            $lines[] = 'Confort garanti : ' . $cmd->getHumanName() . ' pas sous ' . $floor . ' (demandé ' . $opts['slider'] . ')';
                            $opts['slider'] = $floor;
                        }
                        $val = reset($opts);
                        $mem = 'en_sp_' . $this->getId() . '_' . $cid;
                        if ((string)config::byKey($mem, 'ollamaAgent', '') === (string)$val) {
                            $lines[] = $cmd->getHumanName() . ' déjà à ' . $val;
                            continue;
                        }
                        if ($dry) {
                            $lines[] = 'Mettrait ' . $cmd->getHumanName() . ' à ' . $val;
                            continue;
                        }
                        if ($this->enActCmd($cmd, $opts, $name . ' : ' . $val, false, $gap) === true) {
                            config::save($mem, (string)$val, 'ollamaAgent');
                            $acted[] = $cmd->getName() . ' ' . $val;
                        }
                        continue;
                    }
                    // commande sans valeur : seulement quand la condition change
                    if (!$changed) {
                        $lines[] = $cmd->getHumanName() . ' déjà lancée (seulement quand la condition change)';
                        continue;
                    }
                    if ($dry) {
                        $lines[] = 'Lancerait ' . $cmd->getHumanName();
                        continue;
                    }
                    $res = $this->enActCmd($cmd, [], $name, false, 60);
                    if ($res === null) {
                        $retry = true; // trop tôt (anti-va-et-vient) : on réessaie au prochain passage
                    } elseif ($res === true) {
                        $acted[] = $cmd->getName();
                    }
                }
                if (!$dry && $r['prevenir'] && !empty($acted)) {
                    $this->sendToUser('⚡ ' . $name . ' : ' . implode(', ', $acted));
                }
                $newState[$key] = ['b' => $retry ? ($st['b'] ?? '') : $branch, 's' => $since];
            } catch (ollamaAgentRulesError $e) {
                $lines[] = 'Erreur : ' . $e->getMessage();
                $newState[$key] = $st;
                if (!$dry) {
                    log::add('ollamaAgent', 'warning', '[Énergie] Règle « ' . $name . ' » : ' . $e->getMessage());
                }
            }
            $report[] = ['nom' => $name, 'lignes' => $lines];
        }
        if (!$dry && $only === null) {
            config::save($stateKey, json_encode($newState), 'ollamaAgent');
        }
        return $report;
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
        foreach ($this->energyVars() as $k => $x) {
            $vars[] = '- ' . $k . ' : ' . $x['d'] . ($x['u'] !== '' ? ' (' . $x['u'] . ')' : '') . ', maintenant ' . (is_float($x['v']) ? round($x['v'], 1) : $x['v']);
        }
        $cur = [];
        foreach ($this->energyRules() as $i => $r) {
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
        if ($this->agentType() != 'energie') {
            return 'Seul l\'agent Énergie a des règles.';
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
