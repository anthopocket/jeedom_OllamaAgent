<?php
/* Apprentissage de l'agent Énergie (une fois par nuit, ou bouton « Apprendre maintenant ») :
 * - la maison : °C perdus par heure, kWh pour gagner 1 °C, heure de préchauffage (corrigeables à la main) ;
 * - tes habitudes (gestes à heure fixe, en partant, en rentrant, machines) : proposées en règles dans l'agent,
 *   jamais appliquées sans toi. Calculs dans ollamaAgentLearn. */

trait ollamaAgentEnergyLearn {

    /** Série d'historique [[ts, valeur]] sur $days jours */
    private static function historySeries($cmd, $days = 14) {
        $out = [];
        if (!is_object($cmd) || !class_exists('history')) {
            return $out;
        }
        try {
            foreach ((array)history::all($cmd->getId(), date('Y-m-d H:i:s', time() - $days * 86400), date('Y-m-d H:i:s')) as $h) {
                $out[] = [strtotime($h->getDatetime()), $h->getValue()];
            }
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'warning', '[Apprentissage] Historique ' . $cmd->getHumanName() . ' : ' . $e->getMessage());
        }
        usort($out, function ($a, $b) {
            return $a[0] <=> $b[0];
        });
        return $out;
    }

    /** Commandes d'un champ (séparées par ; , ou retour à la ligne ; aussi les #id# collés) */
    private function cmdList($key) {
        $out = [];
        $raw = preg_replace('/#\s+#/', "#\n#", (string)$this->getConfiguration($key, ''));
        foreach (preg_split('/[;,\n]+/', $raw) as $ref) {
            $c = self::cmdFromConfig(trim($ref));
            if (is_object($c)) {
                $out[$c->getId()] = $c;
            }
        }
        return $out;
    }

    /* ---------- La maison ---------- */

    /** Modèle appris, corrigé par tes valeurs à la main : ['k', 'a', 'pmax', 'kwh_degre', 'source'] */
    public function thermalModel() {
        $m = self::cfgJson('en_th_model_' . $this->getId(), '') ?: [];
        $k = $m['k'] ?? null;
        $a = $m['a'] ?? null;
        $pmax = $m['pmax'] ?? null;
        $src = [];
        $loss = $this->getConfiguration('en_th_loss', '');
        if (is_numeric(str_replace(',', '.', $loss))) {
            $k = (float)str_replace(',', '.', $loss) / 10;
            $src[] = 'perte saisie';
        }
        $kd = $this->getConfiguration('en_th_kwh_deg', '');
        if (is_numeric(str_replace(',', '.', $kd)) && (float)str_replace(',', '.', $kd) > 0) {
            $a = 1 / (float)str_replace(',', '.', $kd);
            $src[] = 'kWh/°C saisi';
        }
        $pm = $this->getConfiguration('en_th_pmax', '');
        if (is_numeric($pm) && (float)$pm > 0) {
            $pmax = (float)$pm;
            $src[] = 'puissance saisie';
        }
        return ['k' => $k, 'a' => $a, 'pmax' => $pmax, 'kwh_degre' => $a ? round(1 / $a, 2) : null,
            'source' => empty($src) ? (isset($m['k']) || isset($m['a']) ? 'appris' : 'rien encore') : implode(', ', $src) . (isset($m['k']) ? ' + appris' : ''),
            'appris' => $m];
    }

    private function thermalTarget() {
        $t = trim((string)$this->getConfiguration('en_th_target', ''));
        if ($t === '') {
            return 20.0;
        }
        if (is_numeric(str_replace(',', '.', $t))) {
            return (float)str_replace(',', '.', $t);
        }
        $c = self::cmdFromConfig($t);
        return is_object($c) && is_numeric($c->execCmd()) ? (float)$c->execCmd() : 20.0;
    }

    /**
     * « Chauffage à 6h » : minutes de chauffe à prévoir avant $t pour être à la consigne à cette heure,
     * calculées maintenant (température d'aujourd'hui, refroidissement jusqu'à $t). null = pas de modèle appris.
     */
    public function heatLeadFor($t) {
        $tin = $this->enRead('en_th_temp');
        $text = $this->enRead('en_th_ext');
        $m = $this->thermalModel();
        if ($tin === null || $text === null || $m['k'] === null || !$m['a'] || !$m['pmax']) {
            return null;
        }
        $now = $this->enNow();
        $tr = ollamaAgentLearn::coolTo((float)$tin, (float)$text, $m['k'], max(0, $t - $now) / 3600);
        $min = ollamaAgentLearn::heatMinutes($tr, $this->thermalTarget(), (float)$text, $m['k'], $m['a'], $m['pmax']);
        return $min === null ? 360 : min(360, (int)$min); // consigne inatteignable : 6 h au plus
    }

    /** « À quelle heure la maison sera chaude ? » : réponse calculée (température, consigne, état réel du chauffage, programmation) */
    public function heatWhenText() {
        $tin = $this->enRead('en_th_temp');
        $target = $this->thermalTarget();
        if ($tin === null) {
            return '🤷 Température intérieure illisible : je ne peux pas le calculer.';
        }
        $deg = function ($v) {
            return str_replace('.', ',', (string)round((float)$v, 1)) . ' °C';
        };
        $here = $deg($tin) . ' pour une consigne de ' . $deg($target);
        if ((float)$tin >= $target - 0.2) {
            return '🌡️ Déjà chaud : ' . $here . '.';
        }
        $c = $this->enCmd('en_heat_run');
        $t = is_object($c) ? self::targetState($c) : null;
        $on = $t !== null && (string)$t[0]->execCmd() !== '' && (ollamaAgentRules::truthy($t[0]->execCmd()) ? 1 : 0) === $t[1];
        $m = $this->thermalModel();
        $text = $this->enRead('en_th_ext');
        $min = ($text !== null && $m['k'] !== null && $m['a'] && $m['pmax'])
            ? ollamaAgentLearn::heatMinutes((float)$tin, $target, (float)$text, $m['k'], $m['a'], $m['pmax']) : null;
        $eta = $min === null ? '' : date('H\hi', $this->enNow() + (int)$min * 60);
        if ($on) {
            return '🔥 Chauffage en marche, ' . $here . ($eta !== '' ? ' : chaud vers ' . $eta . '.' : '. Pas encore assez appris pour donner l\'heure.');
        }
        $prog = self::heatProgText($this->enNow());
        return '❄️ Chauffage arrêté, ' . $here . '.'
            . ($prog !== '' && $prog !== '—' ? ' Programmé : ' . $prog . '.' : '')
            . ($eta !== '' ? ' Allumé maintenant, ce serait chaud vers ' . $eta . '.' : '');
    }

    /** Variables de la maison pour les règles */
    public function thermalVars() {
        $tin = $this->enRead('en_th_temp');
        $text = $this->enRead('en_th_ext');
        $m = $this->thermalModel();
        $v = [
            'consigne' => [$this->thermalTarget(), 'consigne de température à ton retour (celle de la PAC si elle est choisie)', '°C'],
            'kwh_par_degre' => [$m['kwh_degre'] ?? 0, 'kWh de chauffage pour gagner 1 °C (appris ou saisi)', 'kWh'],
            'perte_heure' => [0, '°C perdus par heure sans chauffage, maintenant', '°C'],
            'temp_retour' => [0, 'température prévue à ton retour sans chauffage', '°C'],
            'minutes_prechauffage' => [0, 'minutes de chauffe pour être à la consigne à ton retour', 'min'],
            'heure_prechauffage' => [0, 'heure où lancer le chauffage pour ton retour (0 = rien à faire)', ''],
        ];
        if ($tin !== null && $text !== null && $m['k'] !== null) {
            $tin = (float)$tin;
            $text = (float)$text;
            $v['perte_heure'][0] = round($m['k'] * ($tin - $text), 2);
            $now = $this->enNow();
            $back = $this->expectedReturn($now); // rien pendant une nuit dehors, la date de retour pendant des vacances
            if ($back !== null && $back > $now && $back - $now <= 24 * 3600) {
                $tr = ollamaAgentLearn::coolTo($tin, $text, $m['k'], ($back - $now) / 3600);
                $v['temp_retour'][0] = round($tr, 1);
                if ($m['a'] && $m['pmax']) {
                    $min = ollamaAgentLearn::heatMinutes($tr, $this->thermalTarget(), $text, $m['k'], $m['a'], $m['pmax']);
                    $v['minutes_prechauffage'][0] = $min === null ? 720 : $min;
                    if ($min !== null && $min > 0 && date('Y-m-d', max($now, $back - $min * 60)) === date('Y-m-d', $now)) {
                        $v['heure_prechauffage'][0] = (int)date('Gi', max($now, $back - $min * 60));
                    }
                }
            }
            // préchauffage lancé : on le garde jusqu'au retour, même si la maison se réchauffe et que l'heure calculée recule
            // (sinon : lancé, arrêté, relancé…)
            $key = 'en_preheat_' . $this->getId();
            $latch = self::cfgJson($key, '{}') ?: [];
            if ($this->isPresent() || ($latch['date'] ?? '') !== date('Y-m-d', $now) || $back === null || $now > $back + 2 * 3600) {
                if (!empty($latch)) {
                    self::cfgSave($key, '');
                }
                $latch = [];
            }
            $h = (int)$v['heure_prechauffage'][0];
            if (empty($latch) && $h > 0 && (int)date('Gi', $now) >= $h && !$this->isPresent()) {
                $latch = ['date' => date('Y-m-d', $now), 'at' => $h];
                self::cfgSave($key, json_encode($latch));
            }
            if (!empty($latch)) {
                $v['heure_prechauffage'][0] = (int)$latch['at'];
            }
        }
        return $v;
    }

    /** Départ, retour, changement d'état de la maison : les appareils « changés à la main » reprennent leurs règles au prochain passage */
    public static function heldFree($eqId) {
        $hk = 'en_held_' . $eqId;
        $held = self::cfgJson($hk, '{}') ?: [];
        foreach ($held as $k => $v) {
            $held[$k] = 'libre';
        }
        self::cfgSave($hk, json_encode($held));
    }

    /** Départ / retour : minutes depuis le dernier changement de présence */
    public function presenceVars() {
        $p = $this->isPresent() ? 1 : 0;
        $key = 'en_pres_' . $this->getId();
        $st = self::cfgJson($key, '') ?: [];
        $now = $this->enNow();
        if (!isset($st['p']) || (int)$st['p'] !== $p) {
            if (isset($st['p'])) {
                $st[$p ? 'retour' : 'depart'] = $now;
                self::heldFree($this->getId()); // départ ou retour : ce qui avait été changé à la main reprend ses règles
            }
            $st['p'] = $p;
            config::save($key, json_encode($st), 'ollamaAgent');
        }
        $since = function ($k) use ($st, $now) {
            return isset($st[$k]) ? (int)floor(($now - $st[$k]) / 60) : 9999;
        };
        return [
            'depuis_depart' => [$p ? 9999 : $since('depart'), 'minutes depuis ton départ (9999 si tu es là)', 'min'],
            'depuis_retour' => [$p ? $since('retour') : 9999, 'minutes depuis ton retour (9999 si tu es parti)', 'min'],
        ];
    }

    /** Apprend la maison sur 14 jours d'historique */
    public function learnHouse() {
        $tin = $this->enCmd('en_th_temp');
        $text = $this->enCmd('en_th_ext');
        $pw = $this->cmdList('en_th_power');
        $onSpec = trim((string)$this->getConfiguration('en_th_on', ''));
        if ($onSpec === '' && is_object($run = $this->enCmd('en_heat_run')) && ($t = self::targetState($run)) !== null) {
            // la carte Chauffage suffit : « en marche » = l'état que met la commande Marche
            $onSpec = '#' . $t[0]->getId() . '# ; =' . $t[1];
        }
        if (!is_object($tin) || !is_object($text) || (empty($pw) && $onSpec === '')) {
            return 'Maison : règle la température intérieure, extérieure et la puissance du chauffage (ou « Chauffage en marche si ») pour apprendre.';
        }
        $from = time() - 14 * 86400;
        $to = time();
        // puissance totale = somme des compteurs historisés, heure par heure
        $sum = [];
        foreach ($pw as $c) {
            foreach (ollamaAgentLearn::hourlyMean(self::historySeries($c), $from, $to) as $t => $w) {
                $sum[$t] = ($sum[$t] ?? 0) + abs($w);
            }
        }
        // sinon : marche / arrêt × puissance de chauffe saisie
        $how = 'compteurs';
        if (empty($sum) && $onSpec !== '') {
            $p = array_map('trim', explode(';', $onSpec, 2));
            $sc = self::cmdFromConfig($p[0]);
            $pm = (float)$this->enNum('en_th_pmax', 2000);
            $bin = array_map(function ($x) use ($p) {
                return [$x[0], self::conditionMet($p[1] ?? '=1', $x[1]) ? 1 : 0];
            }, self::historySeries($sc));
            foreach (ollamaAgentLearn::hourlyOnFraction($bin, $from, $to) as $t => $f) {
                $sum[$t] = $f * $pm;
            }
            $how = 'marche/arrêt × ' . round($pm) . ' W';
        }
        $power = [];
        foreach ($sum as $t => $w) {
            $power[] = [$t + 1, $w];
        }
        $fit = ollamaAgentLearn::thermalFit(self::historySeries($tin), self::historySeries($text), $power, $from, $to);
        $old = self::cfgJson('en_th_model_' . $this->getId(), '') ?: [];
        // on garde l'ancien chiffre si les 14 jours n'en donnent pas (ex. été sans chauffage)
        foreach (['k', 'a', 'kwh_degre', 'pmax'] as $f) {
            if ($fit[$f] === null && isset($old[$f])) {
                $fit[$f] = $old[$f];
            }
        }
        $fit['date'] = date('Y-m-d H:i');
        config::save('en_th_model_' . $this->getId(), json_encode($fit), 'ollamaAgent');
        $m = $this->thermalModel();
        if (empty($sum)) {
            return 'Maison : pas d\'historique de chauffage (historise tes compteurs, ou règle « Chauffage en marche si »).';
        }
        return 'Maison (' . $how . ', ' . $fit['n_froid'] . ' h sans chauffage, ' . $fit['n_chauffe'] . ' h de chauffe) : '
            . ($m['k'] !== null ? 'perd ' . round($m['k'] * 10, 2) . ' °C/h quand il fait 10 °C de moins dehors' : 'perte pas encore connue (il faut des heures sans chauffage)')
            . ', ' . ($m['kwh_degre'] !== null ? $m['kwh_degre'] . ' kWh pour gagner 1 °C' : 'kWh/°C pas encore connu')
            . ($m['pmax'] ? ', chauffage jusqu\'à ' . round($m['pmax']) . ' W' : '') . ' (' . $m['source'] . ').';
    }

    /* ---------- Tes habitudes ---------- */

    /** Actions liées à une commande info : valeur → ['run'|'set', commande action] */
    public static function habitActions($info) {
        $out = [];
        $eq = $info->getEqLogic();
        if (!is_object($eq)) {
            return $out;
        }
        foreach ((array)$eq->getCmd('action') as $a) {
            if ((string)$a->getValue() !== (string)$info->getId() || ollamaAgentData::safetyReason($a) !== null) {
                continue;
            }
            if ($a->getSubType() == 'slider') {
                $out['*'] = ['set', $a];
                continue;
            }
            if ($a->getSubType() != 'other') {
                continue;
            }
            $g = strtoupper((string)$a->getGeneric_type());
            $n = ollamaAgentRules::fold($a->getName());
            if (substr($g, -4) === '_OFF' || preg_match('/\b(off|eteindre|eteint|arret|arreter|fermer|ferme|stop)\b/', $n)) {
                $out['0'] = ['run', $a];
            } elseif (substr($g, -3) === '_ON' || preg_match('/\b(on|allumer|allume|marche|ouvrir|ouvre|start)\b/', $n)) {
                $out['1'] = ['run', $a];
            }
        }
        return $out;
    }

    private static function habitAction($acts, $value) {
        if (isset($acts[$value])) {
            return '#' . $acts[$value][1]->getId() . '#';
        }
        if (isset($acts['*']) && is_numeric($value)) {
            return '#' . $acts['*'][1]->getId() . '# = ' . $value;
        }
        return null;
    }

    private static function habitLabel($value) {
        return ['0' => 'éteint / arrêté', '1' => 'allumé / en marche'][$value] ?? (string)$value;
    }

    /** Machines hOn : démarrages (phase qui quitte 0) */
    private static function machineStarts($eq) {
        // phase du programme, sinon mode machine, sinon état machine (commandes numériques ou texte)
        $c = $eq->getCmd('info', 'prPhase') ?: ($eq->getCmd('info', 'machMode') ?: $eq->getCmd('info', 'machine_state'));
        $out = [];
        $prev = null;
        foreach (self::historySeries($c) as $p) {
            $run = self::honCycle($c, $p[1])[0]; // numérique ou texte (phase traduite)
            if ($prev === false && $run) {
                $out[] = [$p[0], 'start'];
            }
            $prev = $run;
        }
        return $out;
    }

    /** Cherche les habitudes sur 14 jours et met à jour les propositions de l'agent */
    public function learnHabits() {
        $from = time() - 14 * 86400;
        $to = time();
        $withPresence = trim((string)$this->getConfiguration('en_presence', '')) !== '';
        $props = [];
        $add = function ($key, $nom, $si, $alors, $texte) use (&$props) {
            $props[$key] = ['key' => $key, 'texte' => $texte, 'rule' => ['on' => 1, 'nom' => $nom, 'si' => $si, 'alors' => $alors, 'sinon' => '', 'duree' => 0, 'prevenir' => 0]];
        };
        $win = function ($m, $quand) {
            $lo = max(0, $m - 15);
            $hi = min(23 * 60 + 59, $m + 15);
            return 'heure entre ' . ollamaAgentLearn::hhmm($lo) . ' et ' . ollamaAgentLearn::hhmm($hi)
                . ($quand === 'semaine' ? ' ET jour <= 5' : ($quand === 'weekend' ? ' ET jour >= 6' : ''));
        };
        $quandTxt = ['tous' => 'tous les jours', 'semaine' => 'en semaine', 'weekend' => 'le week-end'];
        $days = max(2, (int)$this->enNum('en_hab_days', 4));
        $ratio = max(0, min(100, $this->enNum('en_hab_ratio', 40))) / 100;
        $window = max(10, (int)$this->enNum('en_hab_window', 60));
        $after = max(1, (int)$this->enNum('en_hab_after', 15));

        // départs et retours (présence)
        $moves = ['departs' => [], 'retours' => []];
        if ($withPresence) {
            $pc = self::cmdFromConfig(trim(explode(';', (string)$this->getConfiguration('en_presence', ''))[0]));
            $cond = trim(explode(';', (string)$this->getConfiguration('en_presence', '') . ';')[1]);
            $bin = array_map(function ($p) use ($cond) {
                return [$p[0], self::conditionMet($cond === '' ? '=1' : $cond, $p[1]) ? 1 : 0];
            }, self::historySeries($pc));
            $moves = ollamaAgentLearn::transitions($bin);
        }

        foreach (trim((string)$this->getConfiguration('en_hab_cmds', '')) !== '' ? $this->cmdList('en_hab_cmds') : $this->cmdList('en_follow') as $info) {
            if ($info->getType() != 'info') {
                continue;
            }
            $acts = self::habitActions($info);
            if (empty($acts)) {
                continue;
            }
            $name = $info->getEqLogic()->getName();
            $ch = ollamaAgentLearn::changes(self::historySeries($info));
            foreach (ollamaAgentLearn::timeHabits($ch, $from, $to, $days, $window, $ratio) as $h) {
                $act = self::habitAction($acts, $h['valeur']);
                if ($act === null) {
                    continue;
                }
                $si = $win($h['minute'], $h['quand']) . ($withPresence ? ' ET present' : '');
                $add('t' . $info->getId() . '_' . $h['valeur'] . '_' . $h['quand'] . '_' . intdiv($h['minute'], 30),
                    'Habitude : ' . $name . ' ' . self::habitLabel($h['valeur']) . ' vers ' . ollamaAgentLearn::hhmm($h['minute']),
                    $si, $act,
                    $name . ' ' . self::habitLabel($h['valeur']) . ' vers ' . ollamaAgentLearn::hhmm($h['minute']) . ' ' . $quandTxt[$h['quand']] . ' (' . $h['jours'] . ' jours sur 14)');
            }
            foreach (['departs' => ['depuis_depart', 'en partant'], 'retours' => ['depuis_retour', 'en rentrant']] as $k => $d) {
                foreach (ollamaAgentLearn::eventHabits($moves[$k], $ch, $after * 60) as $h) {
                    $act = self::habitAction($acts, $h['valeur']);
                    if ($act === null) {
                        continue;
                    }
                    $add($k . $info->getId() . '_' . $h['valeur'], 'Habitude : ' . $d[1] . ', ' . $name . ' ' . self::habitLabel($h['valeur']),
                        $d[0] . ' <= ' . $after, $act,
                        ucfirst($d[1]) . ', tu mets ' . $name . ' ' . self::habitLabel($h['valeur']) . ' (' . $h['fois'] . ' fois sur ' . $h['sur'] . ')');
                }
            }
        }

        foreach (self::honMachines() as $eq) {
            foreach (ollamaAgentLearn::timeHabits(self::machineStarts($eq), $from, $to, max(2, $days - 1), $window, $ratio) as $h) {
                $add('m' . $eq->getId() . '_' . $h['quand'] . '_' . intdiv($h['minute'], 30), 'Habitude : rappel ' . $eq->getName(),
                    $win($h['minute'], $h['quand']),
                    'message "D\'habitude tu lances le ' . $eq->getName() . ' vers ' . ollamaAgentLearn::hhmm($h['minute']) . ' : pense à le préparer, je choisirai le meilleur moment."',
                    'Tu lances le ' . $eq->getName() . ' vers ' . ollamaAgentLearn::hhmm($h['minute']) . ' ' . $quandTxt[$h['quand']] . ' (' . $h['jours'] . ' fois sur 14 jours)');
            }
        }

        // sans ce que tu as écarté ni ce qui est déjà une règle
        $ignored = json_decode((string)$this->getConfiguration('en_hab_ignored', '[]'), true) ?: [];
        $have = [];
        foreach ($this->energyRules() as $r) {
            $have[$r['si'] . '|' . $r['alors']] = 1;
        }
        $list = [];
        foreach ($props as $p) {
            if (!in_array($p['key'], $ignored, true) && !isset($have[$p['rule']['si'] . '|' . $p['rule']['alors']])) {
                $list[] = $p;
            }
        }
        config::save('en_habits_' . $this->getId(), json_encode($list, JSON_UNESCAPED_UNICODE), 'ollamaAgent');
        return count($list) . ' habitude(s) proposée(s).';
    }

    public function habitProposals() {
        return self::cfgJson('en_habits_' . $this->getId(), '[]') ?: [];
    }

    /** Retire une proposition : $ignore = true pour ne plus jamais la proposer */
    public function dropHabit($key, $ignore) {
        $list = array_values(array_filter($this->habitProposals(), function ($p) use ($key) {
            return $p['key'] !== $key;
        }));
        config::save('en_habits_' . $this->getId(), json_encode($list, JSON_UNESCAPED_UNICODE), 'ollamaAgent');
        if ($ignore) {
            $ign = json_decode((string)$this->getConfiguration('en_hab_ignored', '[]'), true) ?: [];
            $ign[] = $key;
            $this->setConfiguration('en_hab_ignored', json_encode(array_values(array_unique($ign))));
            $this->save();
        }
        return $list;
    }

    /** Tout apprendre (nuit ou bouton) */
    public function energyLearn() {
        $out = [];
        foreach (['learnHouse', 'learnHabits'] as $f) {
            try {
                $out[] = $this->$f();
            } catch (Throwable $e) {
                $out[] = $f . ' : ' . $e->getMessage();
                log::add('ollamaAgent', 'warning', '[Apprentissage] ' . $f . ' : ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
            }
        }
        config::save('en_learn_date_' . $this->getId(), date('Y-m-d'), 'ollamaAgent');
        $this->journal('Apprentissage : ' . implode(' ', $out));
        return implode("\n", $out);
    }
}
