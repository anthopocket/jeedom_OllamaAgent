<?php
/* Énergie (agent Énergie) : prévision calculée en code (Solcast + batterie + consommation habituelle),
 * deux briques réglables (voiture, machines hOn) et les règles que tu écris (ollamaAgentEnergyRules).
 * L'IA ne fait qu'expliquer et proposer des règles. */

trait ollamaAgentEnergy {

    /* ---------- Réglages ---------- */

    public function energyEnabled() {
        return in_array($this->agentType(), ['energie', 'majordome'], true) && $this->pilotMode() == 'piloter';
    }

    private function enNum($key, $default) {
        $v = $this->getConfiguration($key, '');
        return is_numeric($v) ? (float)$v : (float)$default;
    }

    /** Valeur d'une commande info réglée dans l'agent (null si absente) */
    private function enRead($key) {
        $c = self::cmdFromConfig($this->getConfiguration($key, ''));
        if (!is_object($c)) {
            return null;
        }
        $v = $c->execCmd();
        return $v === '' ? null : $v;
    }

    private function enCmd($key) {
        return self::cmdFromConfig(self::enSpec((string)$this->getConfiguration($key, ''))[0]);
    }

    /** « #commande# » ou « #commande# = valeur » (ex. MultiPlus-II : Choisir Mode = Charger only) → [commande, valeur|null] */
    private static function enSpec($s) {
        if (preg_match('/^\s*(#[^#]+#)\s*=\s*(.+?)\s*$/s', $s, $m)) {
            return [$m[1], trim($m[2], " \"'")];
        }
        return [trim($s), null];
    }

    /* ---------- Prévision ---------- */

    /**
     * Production prévue heure par heure (Wh) : [timestamp de début d'heure => Wh], aujourd'hui puis demain.
     * Solcast donne aujourd'hui heure par heure (« Jour 0 entre 10h et 11h ») et demain en total :
     * demain reprend la forme d'aujourd'hui, mise à l'échelle.
     */
    public function pvForecast() {
        $eq = $this->solcastEq();
        $out = [];
        if (!is_object($eq)) {
            return $out;
        }
        $today = strtotime('today');
        $shape = [];
        foreach ($eq->getCmd('info') as $c) {
            if (preg_match('/^d0h(\d{1,2})$/', (string)$c->getLogicalId(), $m)) {
                $h = (int)$m[1] - 1; // « d0h11 » = entre 10h et 11h
                $wh = max(0, (float)$c->execCmd());
                $out[$today + $h * 3600] = $wh;
                $shape[$h] = $wh;
            }
        }
        $sum = array_sum($shape);
        $d1 = $eq->getCmd('info', 'd1_total_watt');
        $tot1 = is_object($d1) ? (float)$d1->execCmd() : 0;
        if ($sum > 0 && $tot1 > 0) {
            foreach ($shape as $h => $wh) {
                $out[$today + 86400 + $h * 3600] = $wh / $sum * $tot1;
            }
        }
        ksort($out);
        return $out;
    }

    /** Équipement Solcast réglé, sinon le premier qui a des prévisions sur plusieurs jours (« global ») */
    public function solcastEq() {
        $eq = eqLogic::byId((int)$this->getConfiguration('en_solcast_eq', 0));
        if (is_object($eq)) {
            return $eq;
        }
        $first = null;
        foreach (eqLogic::byType('solcast') as $e) {
            if (!$e->getIsEnable()) {
                continue;
            }
            if (is_object($e->getCmd('info', 'd2_total_watt'))) {
                return $e;
            }
            $first = $first ?: $e;
        }
        return $first;
    }

    /**
     * Toutes les prévisions Solcast utiles (Wh), null si absentes :
     * jour (total, fourchette nuageuse/dégagée), déjà produit, écart, fiabilité, heure suivante, meilleures heures,
     * heure par heure aujourd'hui, demain et les jours suivants.
     */
    public function solcastData() {
        $eq = $this->solcastEq();
        $r = ['eq' => null, 'heures' => [], 'top' => [], 'jours' => []];
        if (!is_object($eq)) {
            return $r;
        }
        $r['eq'] = $eq->getName();
        $num = function ($lid) use ($eq) {
            $c = $eq->getCmd('info', $lid);
            if (!is_object($c)) {
                return null;
            }
            $v = $c->execCmd();
            return ($v === '' || $v === null || !is_numeric($v)) ? null : (float)$v;
        };
        foreach ($eq->getCmd('info') as $c) {
            if (preg_match('/^d0h(\d{1,2})$/', (string)$c->getLogicalId(), $m) && is_numeric($c->execCmd())) {
                $r['heures'][(int)$m[1] - 1] = round((float)$c->execCmd());
            }
        }
        ksort($r['heures']);
        foreach (['jour' => 'd0_total_watt', 'jour_min' => 'd0_total_watt_10', 'jour_max' => 'd0_total_watt_90', 'jour_6h' => 'd0_total_watt_6h',
                  'faite' => 'd0_prod', 'ecart' => 'd0_ecart_prod_prev', 'ecart_pct' => 'd0_ecart_prod_prev_percent', 'fiabilite' => 'd0_ReliabilityIndex',
                  'heure_suivante' => 'forecastnexthour'] as $k => $lid) {
            $r[$k] = $num($lid);
        }
        for ($i = 1; $i <= 3; $i++) {
            $v = $num('top' . $i . 'value');
            $h = $num('top' . $i . 'endhour');
            if ($v !== null && $h !== null && $v > 0) {
                $r['top'][] = ['h' => (int)$h, 'wh' => round($v)];
            }
        }
        for ($d = 1; $d <= 9; $d++) {
            $t = $num('d' . $d . '_total_watt');
            if ($t === null) {
                continue;
            }
            $r['jours'][$d] = ['wh' => $t, 'min' => $num('d' . $d . '_total_watt_10'), 'max' => $num('d' . $d . '_total_watt_90')];
        }
        return $r;
    }

    /** La prévision Solcast en clair, pour l'IA */
    public function solcastText() {
        $s = $this->solcastData();
        if ($s['eq'] === null) {
            return '(aucun équipement Solcast)';
        }
        $k = function ($wh) {
            return $wh === null ? '—' : str_replace('.', ',', (string)round($wh / 1000, 1)) . ' kWh';
        };
        $l = ['Source : ' . $s['eq']];
        if ($s['jour'] !== null) {
            $l[] = '- Aujourd\'hui : ' . $k($s['jour']) . ' prévus'
                . ($s['jour_min'] !== null && $s['jour_max'] !== null ? ' (entre ' . $k($s['jour_min']) . ' si plus nuageux et ' . $k($s['jour_max']) . ' si dégagé)' : '')
                . ($s['jour_6h'] !== null && $s['jour_6h'] > 0 ? ', prévision de 6h : ' . $k($s['jour_6h']) : '');
        }
        if ($s['faite'] !== null) {
            $l[] = '- Déjà produit aujourd\'hui : ' . $k($s['faite'])
                . ($s['ecart_pct'] !== null ? ' (écart avec la prévision : ' . round($s['ecart_pct']) . ' %)' : ($s['ecart'] !== null ? ' (écart avec la prévision : ' . $k($s['ecart']) . ')' : ''));
        }
        if ($s['fiabilite'] !== null) {
            $l[] = '- Indice de fiabilité de la prévision du jour : ' . $s['fiabilite'];
        }
        if ($s['heure_suivante'] !== null) {
            $l[] = '- Heure suivante : ' . round($s['heure_suivante']) . ' Wh';
        }
        if (!empty($s['heures'])) {
            $h = [];
            foreach ($s['heures'] as $start => $wh) {
                if ($wh > 0) {
                    $h[] = $start . 'h-' . ($start + 1) . 'h ' . $wh;
                }
            }
            $l[] = '- Aujourd\'hui heure par heure (Wh) : ' . (empty($h) ? 'rien' : implode(', ', $h));
        }
        if (!empty($s['top'])) {
            $l[] = '- Meilleures heures restantes : ' . implode(', ', array_map(function ($t) {
                return 'jusqu\'à ' . $t['h'] . 'h (' . $t['wh'] . ' Wh)';
            }, $s['top']));
        }
        $noms = [1 => 'Demain', 2 => 'Après-demain'];
        foreach ($s['jours'] as $d => $j) {
            $l[] = '- ' . ($noms[$d] ?? ['', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'][(int)date('N', strtotime('+' . $d . ' day'))] . ' ' . date('d/m', strtotime('+' . $d . ' day'))) . ' : ' . $k($j['wh'])
                . ($j['min'] !== null && $j['max'] !== null ? ' (entre ' . $k($j['min']) . ' et ' . $k($j['max']) . ')' : '');
        }
        return implode("\n", $l);
    }

    /**
     * Consommation habituelle de la maison (Wh) pour chaque heure 0..23 : moyenne de la commande de puissance
     * sur les 14 derniers jours (historique Jeedom), recalculée une fois par jour. Sinon une valeur fixe.
     */
    public function loadProfile() {
        $cache = self::cfgJson('en_profile_' . $this->getId(), '');
        if (is_array($cache) && ($cache['date'] ?? '') == date('Y-m-d') && count($cache['wh'] ?? []) == 24) {
            return $cache['wh'];
        }
        $default = $this->enNum('en_load_default', 500);
        $wh = array_fill(0, 24, $default);
        $c = $this->enCmd('en_load');
        if (is_object($c) && class_exists('history')) {
            $sum = array_fill(0, 24, 0.0);
            $n = array_fill(0, 24, 0);
            try {
                foreach ((array)history::all($c->getId(), date('Y-m-d H:i:s', strtotime('-14 days')), date('Y-m-d H:i:s')) as $h) {
                    $hour = (int)date('G', strtotime($h->getDatetime()));
                    $sum[$hour] += (float)$h->getValue();
                    $n[$hour]++;
                }
            } catch (Throwable $e) {
                log::add('ollamaAgent', 'warning', '[Énergie] Historique de consommation : ' . $e->getMessage());
            }
            for ($h = 0; $h < 24; $h++) {
                if ($n[$h] >= 3) {
                    $wh[$h] = round($sum[$h] / $n[$h]);
                }
            }
        }
        config::save('en_profile_' . $this->getId(), json_encode(['date' => date('Y-m-d'), 'wh' => $wh]), 'ollamaAgent');
        return $wh;
    }

    /**
     * Simulation heure par heure de la batterie (calcul pur, testable) :
     * la production couvre d'abord la maison, le reste charge la batterie, puis part au réseau ;
     * la nuit la batterie couvre la maison jusqu'à son minimum, puis le réseau.
     * Retourne ['rows' => [[t, pv, load, soc, import, export]], résumé…]
     */
    public static function simulateEnergy($socNow, $capKwh, $socMin, $pvWh, $loadWh, $from, $hours = 36) {
        $cap = max(0.1, (float)$capKwh) * 1000;
        $e = max(0, min(100, (float)$socNow)) / 100 * $cap;
        $eMin = max(0, min(100, (float)$socMin)) / 100 * $cap;
        $rows = [];
        $sum = ['import_today' => 0, 'export_today' => 0, 'import_night' => 0, 'pv_today' => 0];
        $fullAt = null;
        $minSoc = 100;
        $minAt = null;
        $sunsetSoc = null;
        $endToday = strtotime('tomorrow', $from);
        $start = $from - ($from % 3600);
        for ($i = 0; $i < $hours; $i++) {
            $t = $start + $i * 3600;
            $frac = $i == 0 ? (3600 - ($from - $start)) / 3600 : 1;
            $pv = ($pvWh[$t] ?? 0) * $frac;
            $load = ($loadWh[(int)date('G', $t)] ?? 500) * $frac;
            $net = $pv - $load;
            $imp = 0;
            $exp = 0;
            if ($net >= 0) {
                $charge = min($net, $cap - $e);
                $e += $charge;
                $exp = $net - $charge;
            } else {
                $dis = min(-$net, max(0, $e - $eMin));
                $e -= $dis;
                $imp = -$net - $dis;
            }
            $soc = round($e / $cap * 100, 1);
            $rows[] = ['t' => $t, 'pv' => round($pv), 'load' => round($load), 'soc' => $soc, 'import' => round($imp), 'export' => round($exp)];
            if ($fullAt === null && $soc >= 99.5) {
                $fullAt = $t;
            }
            if ($t < $endToday) {
                $sum['import_today'] += $imp;
                $sum['export_today'] += $exp;
                $sum['pv_today'] += $pv;
                if ($pv > 0) {
                    $sunsetSoc = $soc;
                }
            } elseif ($t < $endToday + 8 * 3600) {
                $sum['import_night'] += $imp;
            }
            if ($t >= $endToday - 6 * 3600 && $t < $endToday + 9 * 3600 && $soc < $minSoc) {
                $minSoc = $soc;
                $minAt = $t;
            }
        }
        return ['rows' => $rows, 'full_at' => $fullAt, 'soc_sunset' => $sunsetSoc, 'soc_min_night' => $minSoc, 'soc_min_at' => $minAt]
            + array_map(function ($v) {
                return round($v / 1000, 1);
            }, $sum);
    }

    /** Prévision du moment, avec les vraies valeurs de l'installation */
    public function energyForecast() {
        $soc = $this->enRead('en_soc');
        $socMin = $this->enRead('en_soc_min');
        return self::simulateEnergy($soc === null ? 50 : (float)$soc, $this->enNum('en_batt_kwh', 15), $socMin === null ? $this->enNum('en_soc_min_default', 20) : (float)$socMin,
            $this->pvForecast(), $this->loadProfile(), time());
    }

    /**
     * Ce que la prévision veut dire pour les machines, en clair : le soleil n'est gratuit que quand la batterie
     * est pleine (vrai surplus). Tant qu'elle se charge, une machine prend l'énergie de la batterie, rachetée la nuit.
     */
    public static function energyVerdict($f, $from = null) {
        $from = $from ?? time();
        $tomorrow = strtotime('tomorrow', $from);
        $today = [];
        $next = [];
        foreach ($f['rows'] as $r) {
            if ($r['export'] < 300) {
                continue;
            }
            if ($r['t'] < $tomorrow) {
                $today[] = (int)date('G', $r['t']);
            } elseif ($r['t'] < $tomorrow + 86400) {
                $next[] = (int)date('G', $r['t']);
            }
        }
        $span = function ($hs) {
            return min($hs) . 'h-' . (max($hs) + 1) . 'h';
        };
        $l = [];
        if (!empty($today)) {
            $l[] = 'VRAI SURPLUS AUJOURD\'HUI de ' . $span($today) . ' (batterie pleine' . ($f['full_at'] ? ' vers ' . date('G\hi', $f['full_at']) : '') . ') : c\'est le moment des machines et des gros appareils, pas avant.';
        } else {
            $l[] = 'PAS DE SURPLUS AUJOURD\'HUI : la batterie ne sera pas pleine (' . ($f['soc_sunset'] !== null ? $f['soc_sunset'] . ' % au coucher du soleil' : 'charge insuffisante')
                . '), toute la production solaire part dans la batterie. Rien à conseiller pour les machines aujourd\'hui : ne dis ni de les lancer, ni quand, ni que « le coût est le même ».';
        }
        if (empty($today)) {
            $l[] = !empty($next) ? 'Demain : vrai surplus prévu de ' . $span($next) . ' → c\'est là qu\'il faut placer les machines qui peuvent attendre.'
                : 'Demain : pas de surplus prévu non plus.';
        }
        return $l;
    }

    /** Texte de la prévision, pour l'IA (rapports à la demande) */
    public function energyText() {
        $f = $this->energyForecast();
        $h = function ($t) {
            return $t ? date('H\hi', $t) : '—';
        };
        $l = array_merge(['CE QUE ÇA VEUT DIRE (calculé par l\'agent, à respecter) :'], array_map(function ($x) {
            return '- ' . $x;
        }, self::energyVerdict($f)), ['', 'Calculé par le plugin (Solcast, batterie, consommation habituelle) :']);
        $l[] = '- Production prévue aujourd\'hui (reste de la journée) : ' . $f['pv_today'] . ' kWh';
        $l[] = '- Batterie pleine vers : ' . ($f['full_at'] ? $h($f['full_at']) : 'pas aujourd\'hui');
        $l[] = '- Charge de la batterie au coucher du soleil : ' . ($f['soc_sunset'] !== null ? $f['soc_sunset'] . ' %' : '—');
        $l[] = '- Surplus vendu prévu : ' . $f['export_today'] . ' kWh. Achat réseau : estimation incertaine (le chauffage de la nuit peut tout changer), NE PAS l\'annoncer.';
        $win = [];
        foreach ($f['rows'] as $r) {
            if ($r['t'] < strtotime('tomorrow') && $r['export'] >= 500) {
                $win[] = date('G', $r['t']) . 'h';
            }
        }
        $l[] = '- Heures avec surplus (≥ 0,5 kWh) : ' . (empty($win) ? 'aucune' : implode(', ', $win));
        $state = [];
        foreach (['en_soc' => 'charge batterie (%)', 'en_grid' => 'réseau (W, + = achat)', 'en_load' => 'consommation maison (W)'] as $k => $n) {
            $v = $this->enRead($k);
            if ($v !== null) {
                $state[] = $n . ' ' . $v;
            }
        }
        if (!empty($state)) {
            $l[] = '- Maintenant : ' . implode(', ', $state);
        }
        $m = $this->thermalModel();
        if ($m['k'] !== null || $m['kwh_degre'] !== null) {
            $tv = $this->thermalVars();
            $l[] = '- Maison : ' . ($m['k'] !== null ? 'perd ' . round($m['k'] * 10, 2) . ' °C/h pour 10 °C d\'écart avec l\'extérieur' : '')
                . ($m['kwh_degre'] !== null ? ', ' . $m['kwh_degre'] . ' kWh pour gagner 1 °C' : '')
                . ($tv['temp_retour'][0] ? ', ' . $tv['temp_retour'][0] . ' °C prévus à ton retour' : '')
                . ($tv['heure_prechauffage'][0] ? ', préchauffage à lancer vers ' . sprintf('%dh%02d', intdiv($tv['heure_prechauffage'][0], 100), $tv['heure_prechauffage'][0] % 100) : '');
        }
        $active = array_filter($this->allRules(), function ($r) {
            return $r['on'];
        });
        if (!empty($active)) {
            $l[] = '- Règles actives (écrites par l\'utilisateur, de haut en bas) : ' . implode(' ; ', array_map(function ($r) {
                return ($r['nom'] !== '' ? $r['nom'] . ' = ' : '') . ollamaAgentRules::text($r);
            }, $active));
        }
        $dec = trim((string)config::byKey('en_decisions_' . $this->getId(), 'ollamaAgent', ''));
        if ($dec !== '') {
            $l[] = '- Dernières décisions du pilotage : ' . $dec;
        }
        return implode("\n", $l);
    }

    /* ---------- Pilotage (à chaque passage du démon ; le cron toutes les 5 min s'il est arrêté) ---------- */

    /** Surplus disponible maintenant (W) : ce qui part au réseau (la batterie passe avant) */
    private function enSurplus() {
        $grid = $this->enRead('en_grid');
        return $grid === null ? 0 : -(float)$grid;
    }

    private function enSocFull() {
        $soc = $this->enRead('en_soc');
        return $soc !== null && (float)$soc >= $this->enNum('en_soc_full', 95);
    }

    private function enActCmd($c, $opts, $why, $notify = false, $minGap = 600) {
        if (!is_object($c) || $c->getType() != 'action') {
            return false;
        }
        if (ollamaAgentData::safetyReason($c) !== null) {
            $this->journal('Énergie : ' . $c->getHumanName() . ' refusée (sûreté)');
            return false;
        }
        $state = self::cfgJson('en_act_' . $this->getId(), '{}') ?: [];
        $id = (string)$c->getId();
        if (isset($state[$id]) && time() - $state[$id] < $minGap) {
            return null;
        }
        try {
            $c->execCmd($opts);
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'warning', '[Énergie] ' . $c->getHumanName() . ' : ' . $e->getMessage());
            return false;
        }
        $state[$id] = time();
        self::cfgSave('en_act_' . $this->getId(), json_encode($state));
        $this->journal('Énergie : ' . $why . ' (' . $c->getHumanName() . ')');
        $dec = array_slice(array_filter(explode(' | ', (string)config::byKey('en_decisions_' . $this->getId(), 'ollamaAgent', ''))), -4);
        $dec[] = date('H:i') . ' ' . $why;
        self::cfgSave('en_decisions_' . $this->getId(), implode(' | ', $dec));
        $this->checkAndUpdateCmd('en_decision', date('H:i') . ' ' . $why);
        if ($notify && $this->getConfiguration('en_notify', 1) == 1 && !$this->testNotify()) {
            $this->sendToUser('⚡ ' . $why);
        }
        return true;
    }

    /**
     * À chaque passage (démon, ou cron toutes les 5 min s'il est arrêté) : calculs publiés en commandes info (toujours), puis, si le pilotage est actif,
     * la brique voiture, les règles (de haut en bas), la brique machines.
     */
    public function energyTick() {
        if ($this->agentType() == 'surveillance') {
            // veilles de l'agent Surveillance
            if (!empty($this->watchList()) && $this->tickLock()) {
                try {
                    $this->watchTick();
                } catch (Throwable $e) {
                    log::add('ollamaAgent', 'warning', '[Veille] ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
                } finally {
                    $this->tickUnlock();
                }
            }
            return;
        }
        if (!in_array($this->agentType(), ['energie', 'majordome'], true) || !$this->tickLock()) {
            return;
        }
        try {
            $this->energyTickRun();
        } finally {
            $this->tickUnlock();
        }
    }

    private function energyTickRun() {
        $this->_enVars = null;
        try {
            $vars = $this->ruleVars();
            if ($this->agentType() == 'energie') {
                $this->energyPublish($vars);
                $this->whChkRun();
            }
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'warning', '[Énergie] Calculs : ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
        }
        if ($this->getConfiguration('en_rules_init', 0) != 1 || $this->getConfiguration('en_rules_v2', 0) != 1) {
            $this->save(); // preSave pose ou complète les règles
            $this->_enVars = null;
        }
        // apprentissage une fois par nuit (dans les deux modes)
        if (config::byKey('en_learn_date_' . $this->getId(), 'ollamaAgent', '') !== date('Y-m-d') && (int)date('G') >= 3) {
            $this->energyLearn();
        }
        $steps = $this->agentType() == 'energie' ? ['machinesTrack', 'runEnergyRules', 'adviceEvents'] : ['runEnergyRules', 'adviceEvents'];
        foreach ($steps as $step) {
            try {
                $this->$step();
            } catch (Throwable $e) {
                log::add('ollamaAgent', 'warning', '[Énergie] ' . $step . ' : ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
            }
        }
    }

    /* ---------- Maison : présence, jour de travail, heure limite ---------- */

    /** Une condition saisie « commande ; condition » (ex. « #[Réveil][Origine]# ; =semaine ») */
    private function enCondition($key) {
        $raw = trim((string)$this->getConfiguration($key, ''));
        if ($raw === '') {
            return null;
        }
        $p = array_map('trim', explode(';', $raw, 2));
        $c = self::cmdFromConfig($p[0]);
        if (!is_object($c)) {
            return null;
        }
        return self::conditionMet($p[1] ?? '=1', $c->execCmd());
    }

    public function isPresent() {
        $raw = trim((string)$this->getConfiguration('en_presence', ''));
        if ($raw !== '') {
            $c = self::cmdFromConfig(trim(explode(';', $raw, 2)[0]));
            if (is_object($c) && (string)$c->execCmd() === '') {
                // présence illisible (OwnTracks muet un instant) : on garde la dernière présence connue, pas « parti »
                $st = self::cfgJson('en_pres_' . $this->getId(), '') ?: [];
                return isset($st['p']) ? (bool)$st['p'] : true;
            }
        }
        $p = $this->enCondition('en_presence');
        return $p === null ? true : $p;
    }

    /** Jour de travail : condition Réveils, ou zone OwnTracks de travail */
    public function isWorkday() {
        $w = $this->enCondition('en_workday');
        if ($w !== null) {
            return $w; // ta condition, si tu en as mis une
        }
        // vacances (état de la maison), congé ou férié (plugin Réveil) : repos, même si on passe près d'une zone « travail »
        if (self::homeMode()['etat'] == 'vacances') {
            return false;
        }
        $off = self::wakeDayOff(date('Y-m-d', $this->enNow()));
        if ($off === true && (int)date('N', $this->enNow()) <= 5) {
            return false;
        }
        // au travail : zone OwnTracks dont le nom contient « travail » (travail Airbus, travail Agence…), depuis 10 min au moins
        // (traverser la zone en voiture ne compte pas) ; vaut aussi le week-end
        $zc = $this->enCmd('en_zone');
        $zone = is_object($zc) ? (string)$zc->execCmd() : '';
        $zones = array_filter(array_map(function ($z) {
            return mb_strtolower(trim($z));
        }, explode(',', (string)$this->getConfiguration('en_work_zones', ''))));
        $since = is_object($zc) && method_exists($zc, 'getValueDate') ? strtotime((string)$zc->getValueDate()) : 0;
        if ($zone !== '' && (in_array(mb_strtolower($zone), $zones, true) || mb_stripos($zone, 'travail') !== false)
            && (!$since || $this->enNow() - $since >= 600)) {
            return true;
        }
        if (self::inWorkZone()) {
            return true;
        }
        if ((int)date('N', $this->enNow()) > 5) {
            return false;
        }
        return $off === null ? true : !$off;
    }

    /** OwnTracks : un lieu dont le nom contient « travail » est à 1 */
    public static function inWorkZone() {
        try {
            if (!class_exists('owntracks')) {
                return false;
            }
            foreach (eqLogic::byType('owntracks', true) as $eq) {
                foreach ($eq->getCmd('info') as $c) {
                    if (mb_stripos($c->getName(), 'travail') !== false && $c->getSubType() == 'binary' && (int)$c->execCmd() === 1
                        && time() - (int)strtotime((string)$c->getValueDate()) >= 600) {
                        return true; // dans la zone depuis 10 min (la traverser ne compte pas)
                    }
                }
            }
        } catch (Throwable $e) {
        }
        return false;
    }

    /** Plugin Réveil : ce jour est-il sans travail (congé, férié, absence, pas de réveil) ? null si le plugin n'est pas là */
    public static function wakeDayOff($date) {
        try {
            if (!class_exists('reveil')) {
                return null;
            }
            // congé ou férié déclaré dans le Réveil : repos, même si un réveil est posé ce jour-là (exception à 8 h…)
            if (class_exists('reveilCalendar') && (reveilCalendar::isPersonalLeave($date) !== false || reveilCalendar::isFerie($date) !== false)) {
                return true;
            }
            foreach (eqLogic::byType('reveil', true) as $eq) {
                $d = reveil::computeDay($eq->getPlanning(), $date);
                return empty($d['time']) || preg_match('/^(conges|ferie|absence)/', (string)($d['source'] ?? ''));
            }
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'debug', '[Énergie] Réveil illisible : ' . $e->getMessage());
        }
        return null;
    }

    /** Heure limite de fin d'une machine aujourd'hui (timestamp) */
    public function machineDeadline($day = null) {
        $hm = $this->isWorkday() ? (string)$this->getConfiguration('en_deadline_work', '17:30') : (string)$this->getConfiguration('en_deadline_off', '20:00');
        if (!preg_match('/^(\d{1,2})[:h](\d{2})?$/', trim($hm), $m)) {
            $m = [0, 18, 0];
        }
        return strtotime(($day ?: date('Y-m-d')) . ' ' . sprintf('%02d:%02d', $m[1], $m[2] ?? 0));
    }

    /** Heure de référence (réglable pour les tests) */
    private function enNow() {
        $t = (int)config::byKey('en_test_now', 'ollamaAgent', 0);
        return $t > 0 ? $t : time();
    }

    private function hm($key, $default) {
        foreach ([trim((string)$this->getConfiguration($key, '')), $default] as $v) {
            if (preg_match('/^(\d{1,2})[:h](\d{2})$/', $v, $m)) {
                return (int)$m[1] * 100 + (int)$m[2];
            }
        }
        return 0;
    }

    /* ---------- Brique machines hOn préparées ---------- */

    public static function honMachines() {
        $out = [];
        if (!class_exists('eqLogic')) {
            return $out;
        }
        foreach (eqLogic::byType('hon') as $eq) {
            if (is_object($eq->getCmd('info', 'remoteCtrValid')) && is_object($eq->getCmd('action', 'start_selected'))) {
                $out[$eq->getId()] = $eq;
            }
        }
        return $out;
    }

    private function machineState($eqId) {
        $s = self::cfgJson('en_mach_' . $this->getId() . '_' . $eqId, '{}');
        return is_array($s) ? $s : [];
    }

    private function setMachineState($eqId, $s) {
        self::cfgSave('en_mach_' . $this->getId() . '_' . $eqId, json_encode($s));
    }

    /** Énergie (kWh) et durée (h) d'un cycle : appris par programme, sinon les valeurs de l'agent */
    private function machineNeed($eq) {
        $prog = $this->machineProgSel($eq);
        $learn = self::cfgJson('en_learn_' . $eq->getId(), '{}') ?: [];
        $lk = self::progLookup($learn, $prog);
        $kwh = $lk !== null ? (float)$lk : $this->enNum('en_mach_kwh_' . $eq->getId(), 1.0);
        $hours = max(0.5, $this->enNum('en_mach_hours_' . $eq->getId(), 2));
        $prof = $this->curveProfile($eq->getId(), $prog);
        if (is_array($prof) && (int)$prof['min'] > 0) {
            $hours = max(0.25, (int)$prof['min'] / 60); // durée réelle apprise sur la courbe
        }
        return [$prog, $kwh, $hours];
    }

    /**
     * Meilleur départ avant l'heure limite : le premier créneau où le surplus prévu couvre le cycle ;
     * sinon null (pas assez de soleil) et la part qui serait achetée au réseau.
     */
    public static function bestMachineSlot($rows, $kwh, $hours, $deadline, $now, $coverPct = 80, $hourly = null) {
        $best = null;
        $bestCover = -1;
        $need = $kwh * 1000;
        $n = (int)ceil($hours);
        foreach ($rows as $i => $r) {
            if ($r['t'] + 3600 < $now) {
                continue;
            }
            $start = max($r['t'], $now);
            if ($start + $hours * 3600 > $deadline) {
                break;
            }
            $cover = 0;
            for ($k = 0; $k < $n && isset($rows[$i + $k]); $k++) {
                // avec la vraie courbe : le surplus de chaque heure ne couvre que ce que la machine consomme cette heure-là
                $cover += is_array($hourly) ? min($rows[$i + $k]['export'], $hourly[$k] ?? 0) : $rows[$i + $k]['export'];
            }
            if ($cover >= $need * $coverPct / 100) {
                return ['start' => $start, 'cover' => $cover, 'ok' => true];
            }
            if ($cover > $bestCover) {
                $bestCover = $cover;
                $best = $start;
            }
        }
        return ['start' => $best, 'cover' => max(0, $bestCover), 'ok' => false];
    }

    private $_enMachine = null;

    /**
     * Machine hOn prête et en attente de décision (la première) : contrôle distant activé, ni lancée,
     * ni en attente de ta réponse, ni reportée à un autre jour.
     */
    private function waitingMachine() {
        $off = array_filter(array_map('trim', explode(',', (string)$this->getConfiguration('en_mach_off', ''))));
        foreach (self::honMachines() as $id => $eq) {
            if (in_array((string)$id, $off, true) || (int)$eq->getCmd('info', 'remoteCtrValid')->execCmd() != 1) {
                continue;
            }
            $s = $this->machineState($id);
            $st = $s['status'] ?? '';
            if (in_array($st, ['started', 'asked', 'planned'], true) || ($st === 'tomorrow' && ($s['day'] ?? '') > date('Y-m-d', $this->enNow()))) {
                continue;
            }
            return $eq;
        }
        return null;
    }

    /** Variables des machines pour les règles (calculs seulement) */
    public function machineVars() {
        $eq = $this->waitingMachine();
        $this->_enMachine = $eq;
        $v = [
            'machine_prete' => [0, 'une machine hOn est prête (contrôle distant) et attend une décision', ''],
            'machine' => ['', 'nom et programme de la machine prête', ''],
            'machine_creneau' => [0, 'départ où le surplus prévu couvre au moins « soleil suffisant » % du cycle (80 par défaut), avant l\'heure limite (0 = pas assez de soleil)', ''],
            'machine_meilleur' => [0, 'départ le plus ensoleillé avant l\'heure limite, même s\'il ne suffit pas (0 = aucun)', ''],
            'machine_achat' => [0, 'kWh achetés au réseau si elle part au meilleur moment', 'kWh'],
            'machine_limite' => [0, 'départ au plus tard pour finir avant l\'heure limite', ''],
            'machine_kwh' => [0, 'consommation du cycle (apprise par programme avec un compteur, sinon réglée)', 'kWh'],
            'machine_reportee' => [0, 'la machine a déjà été reportée d\'un jour', ''],
            'machine_pic' => [0, 'pic de puissance du programme (appris sur la courbe ; 0 = pas encore appris)', 'W'],
            'machine_duree' => [0, 'durée du programme (apprise sur la courbe, sinon réglée)', 'min'],
            'machine_connu' => [0, 'le programme choisi a déjà été mesuré (courbe ou kWh appris) ; 0 = jamais vu, valeurs par défaut', ''],
            'machine_programme' => [0, 'un programme est choisi sur la machine prête (0 = aucun : pas de conseil)', ''],
        ];
        if ($eq === null) {
            return $v;
        }
        list($prog, $kwh, $hours) = $this->machineNeed($eq);
        if ($prog === '') {
            return $v; // pas encore de programme choisi : la machine n'attend pas encore de décision (ni conseil, ni lancement)
        }
        $now = $this->enNow();
        $deadline = $this->machineDeadline();
        $prof = $this->curveProfile($eq->getId(), $prog);
        $hourly = is_array($prof) && !empty($prof['curve']) ? self::curveHourly($prof['curve']) : null;
        if ($hourly !== null) {
            $kwh = round(array_sum($hourly) / 1000, 3);
        }
        $slot = self::bestMachineSlot($this->energyForecast()['rows'], $kwh, $hours, $deadline, $now, $this->enNum('en_mach_cover', 80), $hourly);
        $v['machine_prete'][0] = 1;
        $v['machine'][0] = $eq->getName() . ($prog !== '' ? ' (' . $prog . ')' : '');
        $v['machine_creneau'][0] = $slot['ok'] ? (int)date('Gi', $slot['start']) : 0;
        $v['machine_meilleur'][0] = $slot['start'] ? (int)date('Gi', $slot['start']) : 0;
        $v['machine_achat'][0] = round(max(0, $kwh * 1000 - $slot['cover']) / 1000, 1);
        $v['machine_limite'][0] = (int)date('Gi', max($now, $deadline - (int)($hours * 3600)));
        $v['machine_kwh'][0] = $kwh;
        $v['machine_reportee'][0] = ($this->machineState($eq->getId())['status'] ?? '') === 'tomorrow' ? 1 : 0;
        $v['machine_pic'][0] = is_array($prof) ? (int)$prof['peak'] : 0;
        $learned = self::cfgJson('en_learn_' . $eq->getId(), '{}') ?: [];
        $v['machine_connu'][0] = (is_array($prof) || self::progLookup($learned, $prog) !== null) ? 1 : 0;
        $v['machine_duree'][0] = (int)round($hours * 60);
        $v['machine_programme'][0] = $prog !== '' ? 1 : 0;
        return $v;
    }

    /** Toutes les lumières allumées (types génériques LIGHT_OFF / LIGHT_STATE), sauf celles à garder */
    private function lightsOff($why) {
        $keep = [];
        foreach ($this->cmdList('en_lights_keep') as $c) {
            $keep[$c->getId()] = 1;
            if (is_object($c->getEqLogic())) {
                $keep['e' . $c->getEqLogic()->getId()] = 1;
            }
        }
        $done = [];
        foreach (eqLogic::all() as $eq) {
            if (!$eq->getIsEnable() || isset($keep['e' . $eq->getId()])) {
                continue;
            }
            $state = null;
            $offs = [];
            foreach ((array)$eq->getCmd() as $c) {
                $g = strtoupper((string)$c->getGeneric_type());
                if ($c->getType() == 'info' && $g === 'LIGHT_STATE') {
                    $state = $c;
                }
                if ($c->getType() == 'action' && $g === 'LIGHT_OFF' && !isset($keep[$c->getId()])) {
                    $offs[] = $c;
                }
            }
            if ($state === null || empty($offs) || !ollamaAgentRules::truthy($state->execCmd())) {
                continue;
            }
            foreach ($offs as $c) {
                if ($this->enActCmd($c, [], $why . ' : ' . $eq->getName() . ' éteinte', false, 60) === true) {
                    $done[] = $eq->getName();
                }
                break;
            }
        }
        return empty($done) ? 'aucune lumière allumée' : 'éteintes : ' . implode(', ', $done);
    }

    /** Actions nommées des règles */
    public function ruleDo($what, $why) {
        if ($what === 'eteindre_lumieres') {
            return $this->lightsOff($why);
        }
        $eq = $this->_enMachine ?: $this->waitingMachine();
        if (!is_object($eq)) {
            return $what . ' : aucune machine prête';
        }
        $id = $eq->getId();
        list($prog) = $this->machineNeed($eq);
        $name = $eq->getName() . ($prog !== '' ? ' (' . $prog . ')' : '');
        if ($what === 'lancer_machine') {
            return $this->startMachine($eq, $why);
        }
        if ($what === 'machine_demain') {
            return $this->energyMachineAction(['eq' => $id, 'do' => 'tomorrow']);
        }
        // demander_machine
        $buy = $this->energyVars()['machine_achat']['v'] ?? 0;
        $this->setMachineState($id, ['status' => 'asked']);
        $this->askQuestion($name . ' est prête, mais pas assez de soleil aujourd\'hui (environ ' . $buy . ' kWh au réseau).',
            [['tool' => 'energy_machine', 'args' => ['eq' => $id, 'do' => 'start'], 'desc' => 'lancer ' . $name . ' maintenant']],
            [['tool' => 'energy_machine', 'args' => ['eq' => $id, 'do' => 'tomorrow'], 'desc' => 'déplacer ' . $name . ' à demain']]);
        $this->sendToUser('⚡ ' . $name . ' est prête, mais pas assez de soleil aujourd\'hui (environ ' . $buy . ' kWh au réseau).' . "\n"
            . 'Réponds « oui » pour la lancer quand même, « non » pour la déplacer à demain, ou une heure (ex. « 15h »).');
        $this->journal('Énergie : question posée pour ' . $name . ' (' . $why . ')');
        return 'question posée pour ' . $name;
    }

    /** Suivi des machines (pas de décision) : fin de cycle → consommation apprise ; heure choisie par toi → lancée */
    private function machinesTrack() {
        foreach (self::honMachines() as $id => $eq) {
            $s = $this->machineState($id);
            if (empty($s)) {
                continue;
            }
            if ((int)$eq->getCmd('info', 'remoteCtrValid')->execCmd() != 1) {
                $this->learnMachine($eq, $s);
                $this->setMachineState($id, []);
                continue;
            }
            if (($s['status'] ?? '') === 'planned' && time() >= (int)$s['at']) {
                $this->startMachine($eq, 'heure prévue');
            }
        }
    }

    private function machineMeter($eqId) {
        $c = self::cmdFromConfig($this->getConfiguration('en_mach_meter_' . $eqId, ''));
        return is_object($c) ? (float)$c->execCmd() : null;
    }

    public function startMachine($eq, $why) {
        $c = $eq->getCmd('action', 'start_selected');
        if (!is_object($c) || ollamaAgentData::safetyReason($c) !== null) {
            return 'Démarrage impossible.';
        }
        try {
            $c->execCmd();
        } catch (Throwable $e) {
            return 'Erreur : ' . $e->getMessage();
        }
        $this->setMachineState($eq->getId(), ['status' => 'started', 'at' => time(), 'meter' => $this->machineMeter($eq->getId()), 'prog' => $this->machineNeed($eq)[0]]);
        $this->journal('Énergie : ' . $eq->getName() . ' lancée (' . $why . ')');
        if ($this->getConfiguration('en_notify', 1) == 1) {
            $this->sendToUser('⚡ ' . $eq->getName() . ' lancée (' . $why . ').');
        }
        return $eq->getName() . ' lancée.';
    }

    /** Fin de cycle lancé par l'agent : kWh du compteur retenu pour ce programme, seulement s'il n'a pas encore de courbe */
    private function learnMachine($eq, $s) {
        if (($s['status'] ?? '') !== 'started' || !isset($s['meter']) || $s['meter'] === null) {
            return;
        }
        $now = $this->machineMeter($eq->getId());
        if ($now === null) {
            return;
        }
        $kwh = ($now - (float)$s['meter']) * $this->enNum('en_meter_factor', 1);
        if ($kwh <= 0.05 || $kwh > 10) {
            return;
        }
        $p = (string)($s['prog'] ?? '');
        if ($p !== '' && isset((self::cfgJson('en_curves_' . $eq->getId(), '{}') ?: [])[$p])) {
            return; // programme déjà mesuré par sa courbe : c'est elle qui fait foi, on ne la réapprend pas
        }
        $learn = self::cfgJson('en_learn_' . $eq->getId(), '{}') ?: [];
        $learn[$p] = isset($learn[$p]) ? round(0.7 * $learn[$p] + 0.3 * $kwh, 2) : round($kwh, 2);
        config::save('en_learn_' . $eq->getId(), json_encode($learn, JSON_UNESCAPED_UNICODE), 'ollamaAgent');
        $this->journal('Énergie : ' . $eq->getName() . ' « ' . $p . ' » a consommé ' . round($kwh, 2) . ' kWh (retenu ' . $learn[$p] . ')');
    }

    /** Réponses aux questions sur les machines (oui = lancer, non = demain) */
    public function energyMachineAction($args) {
        $eq = eqLogic::byId((int)($args['eq'] ?? 0));
        if (!is_object($eq)) {
            return 'Machine introuvable.';
        }
        if (($args['do'] ?? '') === 'tomorrow') {
            $this->setMachineState($eq->getId(), ['status' => 'tomorrow', 'day' => date('Y-m-d', strtotime('tomorrow'))]);
            $this->journal('Énergie : ' . $eq->getName() . ' déplacée à demain');
            return $eq->getName() . ' : je regarde demain le meilleur moment.';
        }
        return $this->startMachine($eq, 'tu as dit oui');
    }

    /** Courant possible pour la voiture sur le seul surplus : (ce qui part au réseau + ce qu'elle prend déjà) ÷ tension */
    public function carVars() {
        $carW = (float)($this->enRead('en_ev_power') ?? 0);
        $volts = $this->enNum('en_ev_volts', 230);
        return [
            'courant_surplus' => [max(0, floor(($carW + $this->enSurplus()) / max(1, $volts))), '(surplus + puissance_voiture) ÷ tension, arrondi en dessous : ce que la voiture peut prendre sans toucher à la maison ni à la batterie', 'A'],
        ];
    }
}
