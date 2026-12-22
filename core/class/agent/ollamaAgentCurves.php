<?php
/* Courbes de consommation des machines (agent Énergie) : la puissance est relevée toutes les 10 s par le démon
 * pendant chaque cycle, puis gardée par programme : courbe minute par minute (moyenne et pic), durée, kWh, pic.
 * Un cycle commence au-dessus de « Démarrage » W et finit après 10 min sous « Arrêt » W (ou à la fin de cycle hOn). */
trait ollamaAgentCurves {

    private static $_cycles = [];

    /** Toutes les machines du plugin hOn (lave-linge, sèche-linge…), avec ou sans démarrage à distance */
    public static function curveAllMachines() {
        $out = [];
        if (!class_exists('eqLogic')) {
            return $out;
        }
        foreach (eqLogic::byType('hon') as $eq) {
            if ($eq->getIsEnable()) {
                $out[$eq->getId()] = $eq;
            }
        }
        return $out;
    }

    /** Commande réglée dans l'onglet Machines ('prog_sel', 'prog_run', 'state', 'power') ; null si vide */
    public function machineCmd($eqId, $what) {
        $c = self::cmdFromConfig($this->getConfiguration('en_mach_' . $what . '_' . $eqId, ''));
        return is_object($c) ? $c : null;
    }

    /** Nom du programme sélectionné (réglé, sinon lu dans hOn) */
    private function machineProgSelName($eq) {
        // la première valeur non vide : machine « Prêt », le nom traduit est vide mais « Infos du programme » commence par le nom affiché
        $cands = [$this->machineCmd($eq->getId(), 'prog_sel'), $eq->getCmd('info', 'prCodeTranslated')];
        $sel = $eq->getCmd('info', 'selectedProgram');
        if (!is_object($sel) || trim((string)$sel->execCmd()) !== '') { // rien de sélectionné : les infos d'un ancien choix ne comptent pas
            $cands[] = $eq->getCmd('info', 'selectedProgramInfo');
            $cands[] = $sel;
        }
        foreach ($cands as $c) {
            if (is_object($c) && ($v = trim(strtok((string)$c->execCmd(), "\n"))) !== '') {
                return $v;
            }
        }
        return '';
    }

    /** « 20°C · 20 °C », « 20 °C », « 20°C » → même clé « 20 » : le nom du programme vu au choix et pendant le cycle diffère parfois */
    public static function progNorm($prog) {
        $t = preg_split('/[^a-z0-9]+/', self::homeFold((string)$prog), -1, PREG_SPLIT_NO_EMPTY);
        return implode(' ', array_values(array_unique(array_diff($t, ['c', 'degres', 'degre', 'degrees', 'fixe']))));
    }

    /** Valeur apprise pour ce programme : nom exact, sinon même nom à l'écriture près */
    public static function progLookup($all, $prog) {
        if (!is_array($all) || (string)$prog === '') {
            return null;
        }
        if (isset($all[$prog])) {
            return $all[$prog];
        }
        $n = self::progNorm($prog);
        foreach ($all as $k => $v) {
            if ($n !== '' && self::progNorm($k) === $n) {
                return $v;
            }
        }
        return null;
    }

    /** Programme sélectionné avec sa température (« Coton · 40 °C ») : clé des kWh, durées et courbes apprises */
    public function machineProgSel($eq) {
        $def = self::progWithTemp($this->machineProgSelName($eq), $this->machineTemp($eq));
        if ($def === '') {
            return ''; // rien de sélectionné
        }
        // le programme a pu être appris sous un autre nom (nom affiché, code, programme en cours, avec ou sans température) :
        // on prend le nom sous lequel il est connu, pour retrouver ses kWh, sa durée et sa courbe
        $known = (self::cfgJson('en_curves_' . $eq->getId(), '{}') ?: []) + (self::cfgJson('en_learn_' . $eq->getId(), '{}') ?: []);
        if (empty($known) || self::progLookup($known, $def) !== null) {
            return $def;
        }
        $names = [];
        foreach ([$this->machineCmd($eq->getId(), 'prog_sel'), $this->machineCmd($eq->getId(), 'prog_run'), $eq->getCmd('info', 'prCodeTranslated'),
                  $eq->getCmd('info', 'selectedProgramInfo'), $eq->getCmd('info', 'selectedProgram')] as $c) {
            if (is_object($c) && ($v = trim(strtok((string)$c->execCmd(), "\n"))) !== '') {
                $names[] = $v;
            }
        }
        $temp = $this->machineTemp($eq);
        foreach (array_unique($names) as $n) {
            foreach ([self::progWithTemp($n, $temp), $n] as $k) {
                if (self::progLookup($known, $k) !== null) {
                    foreach (array_keys($known) as $kk) {
                        if ($kk === $k || self::progNorm($kk) === self::progNorm($k)) {
                            return (string)$kk;
                        }
                    }
                }
            }
        }
        return $def;
    }

    /** Noms des programmes déjà mesurés de cette machine */
    public function machineKnownProgs($eq) {
        return array_keys((self::cfgJson('en_curves_' . $eq->getId(), '{}') ?: []) + (self::cfgJson('en_learn_' . $eq->getId(), '{}') ?: []));
    }

    /** Programme en cours (réglé, sinon le programme sélectionné), avec la température de lavage : « Coton · 40 °C » */
    public function machineProgRun($eq) {
        $c = $this->machineCmd($eq->getId(), 'prog_run');
        $v = is_object($c) ? trim((string)$c->execCmd()) : '';
        return self::progWithTemp($v !== '' ? $v : $this->machineProgSelName($eq), $this->machineTemp($eq));
    }

    /** Température de lavage réglée (commande de l'onglet Machines, sinon lue dans hOn) ; '' si inconnue */
    public function machineTemp($eq) {
        // première valeur utile : machine « Prêt », hOn met « Température » à 0 mais « Réglage température » garde 20
        $v = '';
        foreach ([$this->machineCmd($eq->getId(), 'temp'), $eq->getCmd('info', 'temp'), $eq->getCmd('info', 'tempSel')] as $c) {
            $x = is_object($c) ? trim((string)$c->execCmd()) : '';
            if ($x !== '' && !(is_numeric($x) && (float)$x <= 0)) {
                $v = $x;
                break;
            }
        }
        if (preg_match('/^(-?\d+(?:[.,]\d+)?)\s*°?\s*c?\b/iu', $v, $m)) {
            $v = str_replace(',', '.', $m[1]); // « 20 °C (fixe) », « 40°C » → 20, 40 : même clé qu'au moment de l'apprentissage
        }
        return ($v === '' || (is_numeric($v) && (float)$v <= 0)) ? '' : $v;
    }

    /** « Coton » + 40 → « Coton · 40 °C » (le programme et sa température sont appris ensemble) */
    public static function progWithTemp($prog, $temp) {
        $prog = trim((string)$prog);
        $temp = trim((string)$temp);
        if ($temp === '' || $prog === '') {
            return $prog; // pas de nom de programme : rien de choisi, la température seule ne fait pas un programme
        }
        return trim($prog . ' · ' . (is_numeric($temp) ? round((float)$temp) . ' °C' : $temp));
    }

    /** Machines suivies par cet agent : [eqId => [machine, commande de puissance]] */
    public function curveMachines() {
        $out = [];
        if ($this->agentType() != 'energie') {
            return $out;
        }
        foreach (self::curveAllMachines() as $id => $eq) {
            $c = $this->machineCmd($id, 'power');
            if (is_object($c)) {
                $out[$id] = [$eq, $c];
            }
        }
        return $out;
    }

    /** Appelé par le démon (toutes les 10 s) : un relevé par machine suivie, pour tous les agents Énergie */
    private static $_curveList = null;
    private static $_curveListAt = 0;

    public static function curveSampleAll($now = null) {
        $now = $now ?? time();
        // liste des agents et des commandes relue toutes les 5 min seulement (pas de requêtes toutes les 10 s)
        if (self::$_curveList === null || $now - self::$_curveListAt >= 300) {
            self::$_curveList = [];
            self::$_curveListAt = $now;
            foreach (eqLogic::byType('ollamaAgent', true) as $ag) {
                if ($ag->agentType() == 'energie' && !empty($m = $ag->curveMachines())) {
                    self::$_curveList[] = [$ag, $m];
                }
            }
        }
        foreach (self::$_curveList as $one) {
            $ag = $one[0];
            foreach ($one[1] as $id => $m) {
                try {
                    $ag->curveSample($m[0], (float)$m[1]->execCmd(), $now);
                } catch (Throwable $e) {
                    log::add('ollamaAgent', 'warning', '[Courbes] ' . $m[0]->getName() . ' : ' . $e->getMessage());
                }
            }
        }
    }

    /** Un relevé de puissance (W) d'une machine à l'instant $now */
    /** État de la machine : [en marche, fini] ; [null, null] si aucune commande d'état */
    private function machineRunState($eq) {
        $own = $this->machineCmd($eq->getId(), 'state');
        foreach ($own ? [$own] : [$eq->getCmd('info', 'machine_state'), $eq->getCmd('info', 'machMode')] as $s) {
            if (is_object($s)) {
                return self::honCycle($s, $s->execCmd());
            }
        }
        return [null, null];
    }

    /**
     * Un relevé de puissance (W) d'une machine à l'instant $now. Le cycle entier est gardé, du départ à « Terminé » :
     * les moments à faible puissance (prise d'eau, trempage, anti-froissage) comptent aussi.
     * Départ : la machine passe en marche (état) ou dépasse « Démarrage » W. Fin : l'état dit « Terminé » ;
     * sans commande d'état, 10 min sous « Arrêt » W.
     */
    public function curveSample($eq, $w, $now) {
        $key = 'en_cycle_' . $this->getId() . '_' . $eq->getId();
        $c = self::$_cycles[$key] ?? (self::cfgJson($key, '') ?: null);
        $startW = $this->enNum('en_curve_start_w', 10);
        $endW = $this->enNum('en_curve_end_w', 5);
        $w = max(0, $w);
        list($running, $done) = $this->machineRunState($eq);
        if ($c === null) {
            if (!($running === true || ($running === null && $w >= $startW) || ($done !== true && $w >= $startW))) {
                return;
            }
            $prog = $this->machineProgRun($eq);
            $c = ['temp' => $this->machineTemp($eq), 't0' => $now, 'last' => $now, 'active' => $now, 'prog' => $prog, 'wh' => 0.0, 'peak' => $w, 'min' => [], 'low' => 0, 'saved' => 0];
            log::add('ollamaAgent', 'info', '[Courbes] ' . $eq->getName() . ' : début de cycle' . ($prog !== '' ? ' (' . $prog . ')' : '') . ' à ' . round($w) . ' W');
        }
        if ((string)$c['prog'] === '') {
            $c['prog'] = $this->machineProgRun($eq); // programme connu un peu après le départ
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
        if ($done === true && $now - (int)$c['t0'] >= 60) {
            $ended = true; // la machine dit « Terminé » : fin du cycle entier, maintenant
            $c['end'] = $now;
        } elseif ($running !== true && $c['low'] && $now - (int)$c['low'] >= 600) {
            $ended = true; // pas d'état « en marche » et 10 min sous le seuil d'arrêt
            $c['end'] = (int)$c['active'];
        }
        if ($now - (int)$c['t0'] > 6 * 3600) {
            $ended = true; // garde-fou
            $c['end'] = $now;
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
        $dur = (int)ceil(((int)($c['end'] ?? $c['active']) - (int)$c['t0']) / 60);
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
        if ((string)$c['prog'] !== '' && isset($all[$prog])) {
            // programme déjà mesuré : on garde la courbe existante (la supprimer dans l'onglet Machines pour la refaire)
            log::add('ollamaAgent', 'info', '[Courbes] ' . $eq->getName() . ' « ' . $prog . ' » déjà connu : cycle non réenregistré.');
            return;
        }
        $o = $all[$prog] ?? null;
        $n = (int)($o['n'] ?? 0);
        $all[$prog] = [
            'temp' => (string)($c['temp'] ?? ''),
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
            . ', pic ' . round((float)$c['peak']) . ' W.';
        log::add('ollamaAgent', 'info', '[Courbes] ' . $msg);
        $this->journal('Énergie : cycle mémorisé — ' . $msg);
    }

    private static function curveDur($min) {
        return $min < 60 ? $min . ' min' : intdiv($min, 60) . ' h ' . sprintf('%02d', $min % 60);
    }

    /** Énergie (Wh) de la courbe heure par heure, depuis le départ : [heure 1, heure 2…] */
    public static function curveHourly($curve) {
        $out = [];
        foreach ($curve as $i => $p) {
            $h = intdiv($i, 60);
            $out[$h] = ($out[$h] ?? 0) + $p[0] / 60;
        }
        return array_map(function ($v) {
            return (int)round($v);
        }, $out);
    }

    /** Courbe en SVG (moyenne par minute, pics en clair) pour la page de l'agent */
    public static function curveSvg($curve, $w = 360, $h = 70) {
        if (empty($curve)) {
            return '';
        }
        $max = max(1, max(array_column($curve, 1)));
        $n = count($curve);
        $pts = function ($col) use ($curve, $n, $max, $w, $h) {
            $p = [];
            foreach ($curve as $i => $v) {
                $p[] = round($i * $w / max(1, $n - 1), 1) . ',' . round($h - $v[$col] * ($h - 4) / $max, 1);
            }
            return implode(' ', $p);
        };
        return '<svg width="' . $w . '" height="' . ($h + 14) . '" style="display:block"><polyline fill="none" stroke="#e67e22" stroke-opacity=".45" stroke-width="1" points="' . $pts(1) . '"/>'
            . '<polyline fill="none" stroke="#3498db" stroke-width="1.5" points="' . $pts(0) . '"/>'
            . '<text x="0" y="' . ($h + 12) . '" font-size="10" fill="#888">0</text><text x="' . ($w - 40) . '" y="' . ($h + 12) . '" font-size="10" fill="#888">' . $n . ' min</text>'
            . '<text x="2" y="10" font-size="10" fill="#888">' . round($max) . ' W</text></svg>';
    }

    /** Profil appris d'un programme (ou null) */
    public function curveProfile($eqId, $prog) {
        $all = self::cfgJson('en_curves_' . $eqId, '{}') ?: [];
        $p = $prog !== '' ? $prog : 'sans programme';
        return self::progLookup($all, $p);
    }

    /** Courbe de la machine prête, pour l'IA : énergie heure par heure (Wh) */
    private function machineShapeText() {
        if (!is_object($this->_enMachine)) {
            return '';
        }
        $prof = $this->curveProfile($this->_enMachine->getId(), $this->machineNeed($this->_enMachine)[0]);
        if (!is_array($prof) || empty($prof['curve'])) {
            return '';
        }
        $h = self::curveHourly($prof['curve']);
        return ' (courbe réelle : ' . implode(', ', array_map(function ($wh, $i) {
            return 'heure ' . ($i + 1) . ' ' . $wh . ' Wh';
        }, $h, array_keys($h))) . ')';
    }
}
