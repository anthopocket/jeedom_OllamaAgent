<?php
/* Courbes de consommation des machines (agent Énergie) : la puissance est relevée toutes les 10 s par le démon
 * pendant chaque cycle, puis gardée par programme : courbe minute par minute (moyenne et pic), durée, kWh, pic.
 * Un cycle commence au-dessus de « Démarrage » W et finit après 10 min sous « Arrêt » W (ou à la fin de cycle hOn). */
trait ollamaAgentCurves {

    private static $_cycles = [];

    /** Machines suivies par cet agent : [eqId => [machine, commande de puissance]] */
    public function curveMachines() {
        $out = [];
        if ($this->agentType() != 'energie' || $this->getConfiguration('en_has_mach', 0) != 1) {
            return $out;
        }
        $off = array_filter(array_map('trim', explode(',', (string)$this->getConfiguration('en_mach_off', ''))));
        foreach (self::honMachines() as $id => $eq) {
            if (in_array((string)$id, $off, true)) {
                continue;
            }
            $c = self::cmdFromConfig($this->getConfiguration('en_mach_power_' . $id, ''));
            if (is_object($c)) {
                $out[$id] = [$eq, $c];
            }
        }
        return $out;
    }

    /** Appelé par le démon (toutes les 10 s) : un relevé par machine suivie, pour tous les agents Énergie */
    public static function curveSampleAll($now = null) {
        $now = $now ?? time();
        foreach (eqLogic::byType('ollamaAgent', true) as $ag) {
            if ($ag->agentType() != 'energie') {
                continue;
            }
            foreach ($ag->curveMachines() as $id => $m) {
                try {
                    $ag->curveSample($m[0], (float)$m[1]->execCmd(), $now);
                } catch (Throwable $e) {
                    log::add('ollamaAgent', 'warning', '[Courbes] ' . $m[0]->getName() . ' : ' . $e->getMessage());
                }
            }
        }
    }

    /** Un relevé de puissance (W) d'une machine à l'instant $now */
    public function curveSample($eq, $w, $now) {
        $key = 'en_cycle_' . $this->getId() . '_' . $eq->getId();
        $c = self::$_cycles[$key] ?? (self::cfgJson($key, '') ?: null);
        $startW = $this->enNum('en_curve_start_w', 10);
        $endW = $this->enNum('en_curve_end_w', 5);
        $w = max(0, $w);
        if ($c === null) {
            if ($w < $startW) {
                return;
            }
            $prog = '';
            $p = $eq->getCmd('info', 'prCodeTranslated') ?: $eq->getCmd('info', 'selectedProgram');
            if (is_object($p)) {
                $prog = trim((string)$p->execCmd());
            }
            $c = ['t0' => $now, 'last' => $now, 'active' => $now, 'prog' => $prog, 'wh' => 0.0, 'peak' => $w, 'min' => [], 'low' => 0, 'saved' => 0];
            log::add('ollamaAgent', 'info', '[Courbes] ' . $eq->getName() . ' : début de cycle' . ($prog !== '' ? ' (' . $prog . ')' : '') . ' à ' . round($w) . ' W');
        }
        $dt = max(0, min(60, $now - (int)$c['last'])); // un trou (démon arrêté) ne compte pas plus d'une minute
        $c['wh'] += $w * $dt / 3600;
        $c['last'] = $now;
        $c['peak'] = max((float)$c['peak'], $w);
        $m = (int)floor(($now - (int)$c['t0']) / 60);
        $b = $c['min'][$m] ?? [0, 0, 0];
        $c['min'][$m] = [$b[0] + $w, $b[1] + 1, max($b[2], $w)];
        if ($w >= $endW) {
            $c['active'] = $now;
            $c['low'] = 0;
        } elseif (!$c['low']) {
            $c['low'] = $now;
        }
        $ended = false;
        if ($c['low'] && $now - (int)$c['low'] >= 600) {
            $ended = true; // 10 min sous le seuil d'arrêt
        } elseif ($c['low']) {
            foreach (['machine_state', 'machMode'] as $lid) {
                $s = $eq->getCmd('info', $lid);
                if (is_object($s) && self::honCycle($s, $s->execCmd())[1]) {
                    $ended = true; // hOn dit que c'est fini, et la puissance est retombée
                    break;
                }
            }
        }
        if ($now - (int)$c['t0'] > 6 * 3600) {
            $ended = true; // garde-fou
        }
        if ($ended) {
            unset(self::$_cycles[$key]);
            config::remove($key, 'ollamaAgent');
            $this->curveFinish($eq, $c);
            return;
        }
        self::$_cycles[$key] = $c;
        if ($now - (int)$c['saved'] >= 60) {
            $c['saved'] = $now;
            self::$_cycles[$key] = $c;
            config::save($key, json_encode($c), 'ollamaAgent'); // reprise après un redémarrage du démon
        }
    }

    /** Fin de cycle : courbe gardée pour le programme, kWh et durée appris */
    private function curveFinish($eq, $c) {
        $dur = (int)ceil(((int)$c['active'] - (int)$c['t0']) / 60);
        $kwh = round((float)$c['wh'] / 1000, 3);
        if ($dur < 5 || $kwh < 0.02) {
            log::add('ollamaAgent', 'info', '[Courbes] ' . $eq->getName() . ' : cycle trop court ignoré (' . $dur . ' min, ' . $kwh . ' kWh)');
            return;
        }
        $curve = [];
        for ($i = 0; $i < $dur; $i++) {
            $b = $c['min'][$i] ?? ($c['min'][(string)$i] ?? null);
            $curve[] = $b ? [(int)round($b[0] / max(1, $b[1])), (int)round($b[2])] : [0, 0];
        }
        $prog = (string)$c['prog'] !== '' ? (string)$c['prog'] : 'sans programme';
        $all = self::cfgJson('en_curves_' . $eq->getId(), '{}') ?: [];
        $o = $all[$prog] ?? null;
        $n = (int)($o['n'] ?? 0);
        $all[$prog] = [
            'n' => $n + 1,
            'kwh' => $o ? round(0.7 * (float)$o['kwh'] + 0.3 * $kwh, 3) : $kwh,
            'min' => $o ? (int)round(0.7 * (float)$o['min'] + 0.3 * $dur) : $dur,
            'peak' => max((int)round((float)$c['peak']), (int)($o['peak'] ?? 0)),
            'date' => date('Y-m-d H:i', (int)$c['t0']),
            'curve' => $curve, // dernier cycle : [moyenne, pic] de chaque minute
        ];
        config::save('en_curves_' . $eq->getId(), json_encode($all, JSON_UNESCAPED_UNICODE), 'ollamaAgent');
        // le kWh appris sert aussi au choix du créneau
        $learn = self::cfgJson('en_learn_' . $eq->getId(), '{}') ?: [];
        $learn[(string)$c['prog']] = $all[$prog]['kwh'];
        config::save('en_learn_' . $eq->getId(), json_encode($learn, JSON_UNESCAPED_UNICODE), 'ollamaAgent');
        $msg = $eq->getName() . ' « ' . $prog . ' » : ' . str_replace('.', ',', (string)round($kwh, 2)) . ' kWh en ' . self::curveDur($dur)
            . ', pic ' . round((float)$c['peak']) . ' W. ' . self::curveShape($curve);
        log::add('ollamaAgent', 'info', '[Courbes] ' . $msg);
        $this->journal('Énergie : cycle mémorisé — ' . $msg);
    }

    private static function curveDur($min) {
        return $min < 60 ? $min . ' min' : intdiv($min, 60) . ' h ' . sprintf('%02d', $min % 60);
    }

    /** Description de la courbe en clair : phases fortes (chauffe) et puissance du reste */
    public static function curveShape($curve) {
        if (empty($curve)) {
            return '';
        }
        $peak = max(array_column($curve, 1)) ?: 1;
        $hi = max(300, 0.5 * $peak);
        $phases = [];
        $start = null;
        foreach ($curve as $i => $p) {
            if ($p[0] >= $hi && $start === null) {
                $start = $i;
            } elseif ($p[0] < $hi && $start !== null) {
                $phases[] = [$start, $i - 1];
                $start = null;
            }
        }
        if ($start !== null) {
            $phases[] = [$start, count($curve) - 1];
        }
        $low = array_filter(array_column($curve, 0), function ($w) use ($hi) {
            return $w < $hi;
        });
        $base = empty($low) ? 0 : (int)round(array_sum($low) / count($low));
        if (empty($phases)) {
            return 'Courbe plate, ~' . $base . ' W.';
        }
        $txt = array_map(function ($ph) use ($curve) {
            $avg = (int)round(array_sum(array_column(array_slice($curve, $ph[0], $ph[1] - $ph[0] + 1), 0)) / ($ph[1] - $ph[0] + 1));
            return 'de ' . $ph[0] . ' à ' . ($ph[1] + 1) . ' min ~' . $avg . ' W';
        }, array_slice($phases, 0, 4));
        return 'Forte conso ' . implode(', ', $txt) . ' ; le reste ~' . $base . ' W.';
    }

    /** Profil appris d'un programme (ou null) */
    public function curveProfile($eqId, $prog) {
        $all = self::cfgJson('en_curves_' . $eqId, '{}') ?: [];
        $p = $prog !== '' ? $prog : 'sans programme';
        return $all[$p] ?? null;
    }

    /** Résumé des profils appris d'une machine (pour la page de l'agent) */
    public static function curveSummary($eqId) {
        $all = self::cfgJson('en_curves_' . $eqId, '{}') ?: [];
        $out = [];
        foreach ($all as $prog => $p) {
            $out[] = $prog . ' : ' . str_replace('.', ',', (string)round($p['kwh'], 2)) . ' kWh, ' . self::curveDur((int)$p['min']) . ', pic ' . $p['peak'] . ' W (' . $p['n'] . ' cycle' . ($p['n'] > 1 ? 's' : '') . ')';
        }
        return $out;
    }

    /** Forme de la courbe de la machine prête, pour l'IA : « (Forte conso de 2 à 18 min ~2000 W ; le reste ~150 W.) » */
    private function machineShapeText() {
        if (!is_object($this->_enMachine)) {
            return '';
        }
        $prof = $this->curveProfile($this->_enMachine->getId(), $this->machineNeed($this->_enMachine)[0]);
        return is_array($prof) && !empty($prof['curve']) ? ' (' . self::curveShape($prof['curve']) . ')' : '';
    }
}
