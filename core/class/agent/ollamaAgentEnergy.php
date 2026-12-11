<?php
/* Énergie (agent Énergie) : prévision calculée en code (Solcast + batterie + consommation habituelle),
 * puis pilotage dans l'ordre batterie > chauffage > surplus. L'IA ne fait qu'expliquer (rapports à la demande).
 * Chaque règle s'active à part dans l'agent, pour pouvoir l'améliorer sans toucher au reste. */

trait ollamaAgentEnergy {

    /* ---------- Réglages ---------- */

    public function energyEnabled() {
        return $this->agentType() == 'energie' && $this->getConfiguration('en_enable', 0) == 1;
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
        return self::cmdFromConfig($this->getConfiguration($key, ''));
    }

    /* ---------- Prévision ---------- */

    /**
     * Production prévue heure par heure (Wh) : [timestamp de début d'heure => Wh], aujourd'hui puis demain.
     * Solcast donne aujourd'hui heure par heure (« Jour 0 entre 10h et 11h ») et demain en total :
     * demain reprend la forme d'aujourd'hui, mise à l'échelle.
     */
    public function pvForecast() {
        $eq = eqLogic::byId((int)$this->getConfiguration('en_solcast_eq', 0));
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

    /**
     * Consommation habituelle de la maison (Wh) pour chaque heure 0..23 : moyenne de la commande de puissance
     * sur les 14 derniers jours (historique Jeedom), recalculée une fois par jour. Sinon une valeur fixe.
     */
    public function loadProfile() {
        $cache = json_decode((string)config::byKey('en_profile_' . $this->getId(), 'ollamaAgent', ''), true);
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
        return self::simulateEnergy($soc === null ? 50 : (float)$soc, $this->enNum('en_batt_kwh', 9.8), $socMin === null ? $this->enNum('en_soc_min_default', 20) : (float)$socMin,
            $this->pvForecast(), $this->loadProfile(), time());
    }

    /** Texte de la prévision, pour l'IA (rapports à la demande) */
    public function energyText() {
        $f = $this->energyForecast();
        $h = function ($t) {
            return $t ? date('H\hi', $t) : '—';
        };
        $l = ['Calculé par le plugin (Solcast, batterie, consommation habituelle) :'];
        $l[] = '- Production prévue aujourd\'hui (reste de la journée) : ' . $f['pv_today'] . ' kWh';
        $l[] = '- Batterie pleine vers : ' . ($f['full_at'] ? $h($f['full_at']) : 'pas aujourd\'hui');
        $l[] = '- Charge de la batterie au coucher du soleil : ' . ($f['soc_sunset'] !== null ? $f['soc_sunset'] . ' %' : '—');
        $l[] = '- Point le plus bas cette nuit : ' . $f['soc_min_night'] . ' % vers ' . $h($f['soc_min_at']);
        $l[] = '- Achat réseau prévu : ' . $f['import_today'] . ' kWh d\'ici minuit, ' . $f['import_night'] . ' kWh cette nuit ; surplus vendu : ' . $f['export_today'] . ' kWh';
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
        $dec = trim((string)config::byKey('en_decisions_' . $this->getId(), 'ollamaAgent', ''));
        if ($dec !== '') {
            $l[] = '- Dernières décisions du pilotage : ' . $dec;
        }
        return implode("\n", $l);
    }

    /* ---------- Pilotage (toutes les 5 minutes) ---------- */

    /** Surplus disponible maintenant (W) : ce qui part au réseau (la batterie passe avant) */
    private function enSurplus() {
        $grid = $this->enRead('en_grid');
        return $grid === null ? 0 : -(float)$grid;
    }

    private function enSocFull() {
        $soc = $this->enRead('en_soc');
        return $soc !== null && (float)$soc >= $this->enNum('en_soc_full', 95);
    }

    /**
     * Fait une action d'énergie : verrou de sûreté, anti-va-et-vient (pas deux changements de la même commande
     * en moins de $minGap s), journal, et message si demandé. Retourne true si faite.
     */
    private function enAct($key, $opts, $why, $notify = false, $minGap = 600) {
        $c = $this->enCmd($key);
        if (!is_object($c) || $c->getType() != 'action') {
            return false;
        }
        if (ollamaAgentData::safetyReason($c) !== null) {
            $this->journal('Énergie : ' . $c->getHumanName() . ' refusée (sûreté)');
            return false;
        }
        $state = json_decode((string)config::byKey('en_act_' . $this->getId(), 'ollamaAgent', '{}'), true) ?: [];
        $id = (string)$c->getId();
        if (isset($state[$id]) && time() - $state[$id] < $minGap) {
            return false;
        }
        try {
            $c->execCmd($opts);
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'warning', '[Énergie] ' . $c->getHumanName() . ' : ' . $e->getMessage());
            return false;
        }
        $state[$id] = time();
        config::save('en_act_' . $this->getId(), json_encode($state), 'ollamaAgent');
        $this->journal('Énergie : ' . $why . ' (' . $c->getHumanName() . ')');
        $dec = array_slice(array_filter(explode(' | ', (string)config::byKey('en_decisions_' . $this->getId(), 'ollamaAgent', ''))), -4);
        $dec[] = date('H:i') . ' ' . $why;
        config::save('en_decisions_' . $this->getId(), implode(' | ', $dec), 'ollamaAgent');
        if ($notify && $this->getConfiguration('en_notify', 1) == 1) {
            $this->sendToUser('⚡ ' . $why);
        }
        return true;
    }

    /** Une valeur de consigne (slider) : n'envoie que si elle change */
    private function enSetpoint($key, $value, $why) {
        $c = $this->enCmd($key);
        if (!is_object($c)) {
            return;
        }
        $mem = 'en_sp_' . $this->getId() . '_' . $c->getId();
        if ((string)config::byKey($mem, 'ollamaAgent', '') === (string)$value) {
            return;
        }
        if ($this->enAct($key, ['slider' => $value], $why . ' : ' . $value, false, 900)) {
            config::save($mem, (string)$value, 'ollamaAgent');
        }
    }

    public function energyTick() {
        if (!$this->energyEnabled()) {
            return;
        }
        foreach (['enHeating', 'enCar', 'enSurplusSetpoints', 'enSurplusLoads', 'enMachines'] as $rule) {
            try {
                $this->$rule();
            } catch (Throwable $e) {
                log::add('ollamaAgent', 'warning', '[Énergie] ' . $rule . ' : ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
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
        $p = $this->enCondition('en_presence');
        return $p === null ? true : $p;
    }

    /** Jour de travail : condition Réveils, ou zone OwnTracks de travail */
    public function isWorkday() {
        $zone = $this->enRead('en_zone');
        $zones = array_filter(array_map(function ($z) {
            return mb_strtolower(trim($z));
        }, explode(',', (string)$this->getConfiguration('en_work_zones', ''))));
        if ($zone !== null && in_array(mb_strtolower((string)$zone), $zones, true)) {
            return true;
        }
        $w = $this->enCondition('en_workday');
        if ($w !== null) {
            return $w;
        }
        return (int)date('N') <= 5;
    }

    /** Heure limite de fin d'une machine aujourd'hui (timestamp) */
    public function machineDeadline($day = null) {
        $hm = $this->isWorkday() ? (string)$this->getConfiguration('en_deadline_work', '17:30') : (string)$this->getConfiguration('en_deadline_off', '20:00');
        if (!preg_match('/^(\d{1,2})[:h](\d{2})?$/', trim($hm), $m)) {
            $m = [0, 18, 0];
        }
        return strtotime(($day ?: date('Y-m-d')) . ' ' . sprintf('%02d:%02d', $m[1], $m[2] ?? 0));
    }

    /* ---------- Règle 1 : chauffage (absence, préchauffage sur le surplus) ---------- */

    private function enHeating() {
        if ($this->getConfiguration('en_heat_enable', 0) != 1 || !is_object($this->enCmd('en_heat_cmd'))) {
            return;
        }
        $normal = $this->enNum('en_heat_normal', 20);
        $present = $this->isPresent();
        $returnSoon = false;
        if (!$present && $this->isWorkday()) {
            $back = strtotime(date('Y-m-d') . ' ' . ((string)$this->getConfiguration('en_return_time', '17:30') ?: '17:30'));
            $ahead = $this->enNum('en_heat_ahead', 60) * 60;
            $returnSoon = time() >= $back - $ahead && time() <= $back + 3 * 3600;
        }
        $approach = $this->enCondition('en_approach');
        if ($approach === true) {
            $returnSoon = true;
        }
        if (!$present && !$returnSoon) {
            $this->enSetpoint('en_heat_cmd', $this->enNum('en_heat_absent', 17), 'chauffage en absence');
            return;
        }
        if ($this->getConfiguration('en_heat_preheat', 1) == 1 && $this->enSocFull() && $this->enSurplus() >= $this->enNum('en_preheat_export', 800)) {
            $this->enSetpoint('en_heat_cmd', $this->enNum('en_heat_high', 21.5), 'préchauffage sur le surplus');
            return;
        }
        $this->enSetpoint('en_heat_cmd', $normal, $returnSoon && !$present ? 'chauffage remonté avant ton retour' : 'chauffage normal');
    }

    /* ---------- Règle 2 : voiture (OCPP) ---------- */

    /**
     * Journée (soleil) : la maison et la batterie d'abord, la voiture ne prend que le reste :
     * courant de la borne réglé sur le surplus à chaque passage, charge arrêtée s'il ne suffit plus. Batterie en marche.
     * Soir : quand la maison consomme peu, charge au courant maximal et batterie sur Off pendant la charge.
     */
    private function enCar() {
        if ($this->getConfiguration('en_ev_enable', 0) != 1) {
            return;
        }
        $status = mb_strtolower((string)$this->enRead('en_ev_status'));
        $charging = $status === 'charging';
        $plugged = in_array($status, ['preparing', 'suspendedev', 'suspendedevse'], true);
        $modeKey = 'en_ev_mode_' . $this->getId();
        $mode = (string)config::byKey($modeKey, 'ollamaAgent', '');
        $hour = (int)date('Gi', $this->enNow());
        $evening = $this->hm('en_ev_evening', '20:30');
        $isEvening = $hour >= $evening || $hour < 600;
        $load = $this->enRead('en_load');
        $lowLoad = $load !== null && (float)$load <= $this->enNum('en_ev_low_load', 1200);
        $volts = $this->enNum('en_ev_volts', 230);
        $minA = $this->enNum('en_ev_min_a', 6);
        $maxA = $this->enNum('en_ev_max_a', 16);
        // ce que la voiture peut prendre sans toucher à la maison ni à la batterie : ce qui part au réseau + ce qu'elle prend déjà
        $carW = (float)($this->enRead('en_ev_power') ?? 0);
        $availW = $carW + $this->enSurplus();

        if (!$charging && !$plugged) {
            $this->enBattery(false);
            config::save($modeKey, '', 'ollamaAgent');
            return;
        }
        if ($charging) {
            if ($mode === '') {
                // charge lancée à la main (ou par la borne) : en journée on la règle sur le surplus
                $mode = $isEvening ? 'night' : 'sun';
                config::save($modeKey, $mode, 'ollamaAgent');
            }
            if ($mode === 'sun' && $isEvening && $lowLoad) {
                $mode = 'night';
                config::save($modeKey, $mode, 'ollamaAgent');
                $this->journal('Énergie : la charge solaire de la voiture continue en charge du soir');
            }
            if ($mode === 'night') {
                $this->enBattery(true);
                $this->enCurrent($maxA, 'courant maximal (charge du soir)');
                return;
            }
            // charge solaire : courant sur le surplus, arrêt s'il ne suffit plus deux passages de suite
            $this->enBattery(false);
            $amps = floor($availW / $volts);
            $lowKey = 'en_ev_low_' . $this->getId();
            if ($amps < $minA) {
                $n = (int)config::byKey($lowKey, 'ollamaAgent', 0) + 1;
                config::save($lowKey, $n, 'ollamaAgent');
                if ($n >= 2) {
                    $this->enAct('en_ev_stop', [], 'charge de la voiture en pause (plus assez de soleil, la maison et la batterie d\'abord)', true, 600);
                    config::save($lowKey, 0, 'ollamaAgent');
                    config::save($modeKey, '', 'ollamaAgent');
                } else {
                    $this->enCurrent($minA, 'courant minimal (soleil en baisse)');
                }
                return;
            }
            config::save($lowKey, 0, 'ollamaAgent');
            $this->enCurrent(min($maxA, $amps), 'courant réglé sur le surplus (' . round($availW) . ' W)');
            return;
        }
        // branchée, pas en charge : soir calme, ou soleil en trop une fois la batterie pleine
        if ($isEvening && $lowLoad) {
            if ($this->enAct('en_ev_start', [], 'charge de la voiture lancée (maison au calme, soir)', true, 1800)) {
                config::save($modeKey, 'night', 'ollamaAgent');
            }
            return;
        }
        if ($this->enSocFull() && $availW >= max($this->enNum('en_ev_min_export', 1400), $minA * $volts)) {
            $this->enCurrent(min($maxA, floor($availW / $volts)), 'courant de départ sur le surplus');
            if ($this->enAct('en_ev_start', [], 'charge de la voiture lancée sur le surplus (maison et batterie servies d\'abord)', true, 1800)) {
                config::save($modeKey, 'sun', 'ollamaAgent');
            }
        }
    }

    /** Heure de référence (réglable pour les tests) */
    private function enNow() {
        $t = (int)config::byKey('en_test_now', 'ollamaAgent', 0);
        return $t > 0 ? $t : time();
    }

    /** Batterie sur Off (true) ou remise en marche (false), seulement si l'état change */
    private function enBattery($off) {
        $key = 'en_batt_off_' . $this->getId();
        $isOff = config::byKey($key, 'ollamaAgent', 0) == 1;
        if ($off && !$isOff) {
            if ($this->enAct('en_batt_off_cmd', [], 'batterie mise sur Off pendant la charge du soir de la voiture', false, 0)) {
                config::save($key, 1, 'ollamaAgent');
            }
        } elseif (!$off && $isOff) {
            if ($this->enAct('en_batt_on_cmd', [], 'batterie remise en marche', false, 0)) {
                config::save($key, 0, 'ollamaAgent');
            }
        }
    }

    /** Courant de la borne : envoyé seulement s'il change d'au moins 1 A */
    private function enCurrent($amps, $why) {
        $c = $this->enCmd('en_ev_current');
        if (!is_object($c)) {
            return;
        }
        $amps = (int)$amps;
        $mem = 'en_ev_a_' . $this->getId();
        if ((int)config::byKey($mem, 'ollamaAgent', -1) === $amps) {
            return;
        }
        if ($this->enAct('en_ev_current', ['slider' => $amps], $why . ' : ' . $amps . ' A', false, 0)) {
            config::save($mem, $amps, 'ollamaAgent');
        }
    }

    /** Heure « 20:30 » → 2030 (pour comparer à date('Gi')) */
    private function hm($key, $default) {
        foreach ([trim((string)$this->getConfiguration($key, '')), $default] as $v) {
            if (preg_match('/^(\d{1,2})[:h](\d{2})$/', $v, $m)) {
                return (int)$m[1] * 100 + (int)$m[2];
            }
        }
        return 0;
    }

    /* ---------- Règle 3 : consignes sur le surplus (chauffe-eau…) ---------- */

    /** Lignes « #commande slider# ; valeur normale ; valeur surplus » */
    private function enSurplusSetpoints() {
        $sunny = $this->enSocFull() && $this->enSurplus() >= $this->enNum('en_sp_export', 600);
        foreach (preg_split('/\R/', (string)$this->getConfiguration('en_setpoints', '')) as $i => $line) {
            $p = array_map('trim', explode(';', $line));
            if (count($p) < 3 || $p[0] === '') {
                continue;
            }
            $key = 'en_sp_line_' . $i;
            $this->setConfiguration($key, $p[0]);
            $this->enSetpoint($key, $sunny ? $p[2] : $p[1], $sunny ? 'consigne montée sur le surplus' : 'consigne normale');
        }
    }

    /* ---------- Règle 4 : charges marche/arrêt sur le surplus (piscine, sèche-serviettes…) ---------- */

    /** Lignes « #marche# ; #arrêt# ; puissance W », dans l'ordre de priorité */
    private function enSurplusLoads() {
        $lines = [];
        foreach (preg_split('/\R/', (string)$this->getConfiguration('en_loads', '')) as $i => $line) {
            $p = array_map('trim', explode(';', $line));
            if (count($p) >= 3 && $p[0] !== '' && is_numeric($p[2])) {
                $lines[$i] = $p;
            }
        }
        if (empty($lines)) {
            return;
        }
        $on = json_decode((string)config::byKey('en_loads_on_' . $this->getId(), 'ollamaAgent', '[]'), true) ?: [];
        $surplus = $this->enSurplus();
        $import = -$surplus;
        // trop d'achat : on coupe la dernière charge allumée
        if ($import > $this->enNum('en_import_tolerance', 300) && !empty($on)) {
            $i = array_pop($on);
            if (isset($lines[$i])) {
                $this->setConfiguration('en_load_off_' . $i, $lines[$i][1]);
                $this->enAct('en_load_off_' . $i, [], 'arrêt d\'une charge sur surplus (achat réseau)', false, 300);
            }
        } elseif ($this->enSocFull()) {
            foreach ($lines as $i => $p) {
                if (in_array($i, $on, true)) {
                    continue;
                }
                if ($surplus >= (float)$p[2] + 100) {
                    $this->setConfiguration('en_load_on_' . $i, $p[0]);
                    if ($this->enAct('en_load_on_' . $i, [], 'charge lancée sur le surplus (' . $p[2] . ' W)', false, 600)) {
                        $on[] = $i;
                    }
                }
                break; // une à la fois : on attend la mesure suivante
            }
        }
        config::save('en_loads_on_' . $this->getId(), json_encode(array_values($on)), 'ollamaAgent');
    }

    /* ---------- Règle 5 : machines hOn préparées ---------- */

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
        $s = json_decode((string)config::byKey('en_mach_' . $this->getId() . '_' . $eqId, 'ollamaAgent', '{}'), true);
        return is_array($s) ? $s : [];
    }

    private function setMachineState($eqId, $s) {
        config::save('en_mach_' . $this->getId() . '_' . $eqId, json_encode($s), 'ollamaAgent');
    }

    /** Énergie (kWh) et durée (h) d'un cycle : appris par programme, sinon les valeurs de l'agent */
    private function machineNeed($eq) {
        $prog = '';
        $p = $eq->getCmd('info', 'prCodeTranslated') ?: $eq->getCmd('info', 'selectedProgram');
        if (is_object($p)) {
            $prog = (string)$p->execCmd();
        }
        $learn = json_decode((string)config::byKey('en_learn_' . $eq->getId(), 'ollamaAgent', '{}'), true) ?: [];
        $kwh = isset($learn[$prog]) ? (float)$learn[$prog] : $this->enNum('en_mach_kwh_' . $eq->getId(), 1.0);
        return [$prog, $kwh, max(0.5, $this->enNum('en_mach_hours_' . $eq->getId(), 2))];
    }

    /**
     * Meilleur départ avant l'heure limite : le premier créneau où le surplus prévu couvre le cycle ;
     * sinon null (pas assez de soleil) et la part qui serait achetée au réseau.
     */
    public static function bestMachineSlot($rows, $kwh, $hours, $deadline, $now) {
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
                $cover += $rows[$i + $k]['export'];
            }
            if ($cover >= $need * 0.8) {
                return ['start' => $start, 'cover' => $cover, 'ok' => true];
            }
            if ($cover > $bestCover) {
                $bestCover = $cover;
                $best = $start;
            }
        }
        return ['start' => $best, 'cover' => max(0, $bestCover), 'ok' => false];
    }

    private function enMachines() {
        if ($this->getConfiguration('en_mach_enable', 0) != 1) {
            return;
        }
        $off = array_filter(array_map('trim', explode(',', (string)$this->getConfiguration('en_mach_off', ''))));
        foreach (self::honMachines() as $id => $eq) {
            if (in_array((string)$id, $off, true)) {
                continue;
            }
            $ready = (int)$eq->getCmd('info', 'remoteCtrValid')->execCmd() == 1;
            $s = $this->machineState($id);
            if (!$ready) {
                if (!empty($s)) {
                    $this->learnMachine($eq, $s);
                    $this->setMachineState($id, []);
                }
                continue;
            }
            $status = $s['status'] ?? '';
            if ($status === 'started' || $status === 'asked') {
                continue;
            }
            if ($status === 'planned' && time() >= (int)$s['at']) {
                $this->startMachine($eq, 'heure prévue');
                continue;
            }
            if ($status === 'planned' || ($status === 'tomorrow' && ($s['day'] ?? '') > date('Y-m-d'))) {
                continue;
            }
            list($prog, $kwh, $hours) = $this->machineNeed($eq);
            $f = $this->energyForecast();
            $deadline = $this->machineDeadline();
            $slot = self::bestMachineSlot($f['rows'], $kwh, $hours, $deadline, time());
            $name = $eq->getName() . ($prog !== '' ? ' (' . $prog . ')' : '');
            if ($slot['ok']) {
                if ($slot['start'] <= time() + 300) {
                    $this->startMachine($eq, 'soleil maintenant');
                } else {
                    $this->setMachineState($id, ['status' => 'planned', 'at' => $slot['start'], 'meter' => $this->machineMeter($id)]);
                    $this->journal('Énergie : ' . $name . ' prévue à ' . date('H:i', $slot['start']));
                    if ($this->getConfiguration('en_notify', 1) == 1) {
                        $this->sendToUser('⚡ ' . $name . ' : je la lance à ' . date('H\hi', $slot['start']) . ' (soleil), fin vers ' . date('H\hi', $slot['start'] + $hours * 3600) . '.');
                    }
                }
                continue;
            }
            $buy = round(max(0, $kwh * 1000 - $slot['cover']) / 1000, 1);
            $winter = in_array((int)date('n'), array_map('intval', explode(',', (string)$this->getConfiguration('en_winter_months', '11,12,1,2'))), true);
            if ($winter && $status !== 'tomorrow') {
                $this->setMachineState($id, ['status' => 'asked']);
                $this->askQuestion($name . ' est prête, mais pas assez de soleil aujourd\'hui (environ ' . $buy . ' kWh au réseau).',
                    [['tool' => 'energy_machine', 'args' => ['eq' => $id, 'do' => 'start'], 'desc' => 'lancer ' . $name . ' maintenant']],
                    [['tool' => 'energy_machine', 'args' => ['eq' => $id, 'do' => 'tomorrow'], 'desc' => 'déplacer ' . $name . ' à demain']]);
                $this->sendToUser('⚡ ' . $name . ' est prête, mais pas assez de soleil aujourd\'hui (environ ' . $buy . ' kWh au réseau).' . "\n"
                    . 'Réponds « oui » pour la lancer quand même, « non » pour la déplacer à demain, ou une heure (ex. « 15h »).');
                continue;
            }
            // hors hiver, ou déjà repoussée d'un jour : meilleur créneau quand même
            $at = $slot['start'] ?: time();
            if ($at <= time() + 300) {
                $this->startMachine($eq, 'meilleur créneau du jour');
            } else {
                $this->setMachineState($id, ['status' => 'planned', 'at' => $at, 'meter' => $this->machineMeter($id)]);
                $this->journal('Énergie : ' . $name . ' prévue à ' . date('H:i', $at) . ' (peu de soleil)');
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

    /** Fin de cycle : consommation réelle retenue pour ce programme (moyenne glissante) */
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
        $learn = json_decode((string)config::byKey('en_learn_' . $eq->getId(), 'ollamaAgent', '{}'), true) ?: [];
        $p = (string)($s['prog'] ?? '');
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
}
