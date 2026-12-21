<?php
/* Agent Piscine : filtre chaque jour le temps recommandé par la sonde (iopool), de préférence sur le surplus solaire,
 * rattrape en fin de journée, ne tourne pas en hivernage, prévient une fois par souci, et répond sur la chimie (IA). */

trait ollamaAgentPool {

    /** Réglage => [nom de l'équipement à chercher, nom de la commande] : trouvé tout seul si la case est vide */
    const POOL_AUTO = [
        'pl_on' => ['Piscine synthèse', 'On Filtration'],
        'pl_off' => ['Piscine synthèse', 'Off Filtration'],
        'pl_state' => ['Piscine synthèse', 'Etat Filtration'],
        'pl_rec' => ['iopool', 'Temps de filtration recommandé'],
        'pl_mode' => ['iopool', 'Mode de la sonde'],
        'pl_health' => ['iopool', 'Etat général'],
        'pl_action' => ['iopool', 'Action requise'],
        'pl_temp' => ['iopool', 'Dernière mesure - Température'],
        'pl_ph' => ['iopool', 'Dernière mesure - pH'],
        'pl_orp' => ['iopool', 'Dernière mesure - orp'],
        'pl_power' => ['pompe piscine', 'Puissance'],
    ];

    private static function plTime() {
        $t = (int)config::byKey('en_test_now', 'ollamaAgent', 0); // heure simulée des tests
        return $t > 0 ? $t : time();
    }

    /** Commande d'un réglage : celle choisie, sinon trouvée par son nom */
    public function poolCmd($key) {
        $c = self::cmdFromConfig((string)$this->getConfiguration($key, ''));
        if (is_object($c) || !isset(self::POOL_AUTO[$key])) {
            return $c;
        }
        list($eqName, $cmdName) = self::POOL_AUTO[$key];
        foreach (cmd::all() as $x) {
            $eq = $x->getEqLogic();
            if (is_object($eq) && $eq->getIsEnable() && self::homeFold($x->getName()) === self::homeFold($cmdName)
                && (mb_stripos($eq->getName(), $eqName) !== false || mb_stripos($eq->getEqType_name(), $eqName) !== false)) {
                return $x;
            }
        }
        return null;
    }

    private function poolVal($key) {
        $c = $this->poolCmd($key);
        if (!is_object($c)) {
            return null;
        }
        $v = $c->execCmd();
        return (string)$v === '' ? null : $v;
    }

    /** Hivernage : case cochée, ou sonde en mode WINTER */
    public function poolWinter() {
        return $this->getConfiguration('pl_winter', 0) == 1 || strtoupper((string)$this->poolVal('pl_mode')) === 'WINTER';
    }

    /** [surplus, achat] de l'agent Énergie (W), null s'il n'y en a pas */
    private static function poolSurplus() {
        foreach (eqLogic::byType('ollamaAgent', true) as $e) {
            if ($e->agentType() == 'energie') {
                $v = $e->energyVars(true); // relu à chaque passage
                return isset($v['surplus']['v']) ? [(float)$v['surplus']['v'], (float)($v['achat']['v'] ?? 0)] : null;
            }
        }
        return null;
    }

    public static function poolTick() {
        foreach (eqLogic::byType('ollamaAgent', true) as $a) {
            if ($a->agentType() == 'piscine') {
                $a->poolRun();
                $a->poolAlerts();
            }
        }
    }

    /** État du jour : minutes filtrées, dernier ordre, main */
    private function poolDay() {
        $ts = self::plTime();
        $d = self::cfgJson('pl_day_' . $this->getId(), '{}') ?: [];
        if (($d['d'] ?? '') !== date('Y-m-d', $ts)) {
            $d = ['d' => date('Y-m-d', $ts), 'min' => 0, 'last' => $ts, 'sent' => null, 'sent_at' => 0, 'since' => 0, 'hand' => 0]; // nouvelle journée : la main d'hier est oubliée
        }
        return $d;
    }

    /**
     * Chaque minute : compte le temps filtré, puis décide.
     * Fini → arrêt. Surplus suffisant → marche. Plus assez de temps avant l'heure de fin → marche (rattrapage). Sinon arrêt.
     * Au moins 30 min de marche et 10 min d'arrêt entre deux ordres (pas de va-et-vient).
     */
    public function poolRun() {
        $ts = self::plTime();
        $d = $this->poolDay();
        $on = $this->poolVal('pl_state');
        if ($on !== null && ollamaAgentRules::truthy($on)) {
            $d['min'] += max(0, min(5, ($ts - (int)$d['last']) / 60)); // trou de plus de 5 min : on ne compte pas
        }
        $d['last'] = $ts;
        $save = function () use (&$d) {
            self::cfgSave('pl_day_' . $this->getId(), json_encode($d));
        };
        if ($on === null) {
            $save();
            return; // état illisible : on ne décide rien
        }
        $isOn = ollamaAgentRules::truthy($on);
        // changé à la main (l'état ne suit pas mon dernier ordre depuis plus de 2 min) : je n'y touche plus aujourd'hui
        if ($d['sent'] !== null && (int)$d['sent'] !== ($isOn ? 1 : 0) && $ts - (int)$d['sent_at'] > 120 && empty($d['hand'])) {
            $d['hand'] = 1;
            $this->sendToUser('✋ Filtration ' . ($isOn ? 'lancée' : 'arrêtée') . ' à la main : je n\'y touche plus aujourd\'hui.');
        }
        if (!empty($d['hand'])) {
            $save();
            return;
        }
        $want = $this->poolWant($d, $ts, $isOn);
        if ($want !== $isOn && $ts - (int)$d['since'] >= ($isOn ? 1800 : 600)) {
            $c = $this->poolCmd($want ? 'pl_on' : 'pl_off');
            if (is_object($c)) {
                $c->execCmd();
                $d['sent'] = $want ? 1 : 0;
                $d['sent_at'] = $ts;
                $d['since'] = $ts;
                $this->journal('Filtration ' . ($want ? 'lancée' : 'arrêtée') . ' (' . round($d['min']) . ' min faites sur ' . $this->poolNeed() . ')');
            }
        }
        $save();
    }

    /** Minutes à filtrer aujourd'hui : temps recommandé par la sonde (heures) */
    public function poolNeed() {
        $h = $this->poolVal('pl_rec');
        return $h === null ? (int)$this->getConfiguration('pl_default_min', 240) : (int)round((float)$h * 60);
    }

    private function poolWant($d, $ts, $isOn) {
        if ($this->poolWinter()) {
            return false;
        }
        $left = $this->poolNeed() - $d['min'];
        if ($left <= 0) {
            return false;
        }
        $day = date('Y-m-d', $ts);
        $start = strtotime($day . ' ' . ((string)$this->getConfiguration('pl_start', '') ?: '10:00'));
        $end = strtotime($day . ' ' . ((string)$this->getConfiguration('pl_end', '') ?: '22:00'));
        if ($ts < $start || $ts >= $end) {
            return false;
        }
        if ($ts >= $end - $left * 60) {
            return true; // plus assez de temps : rattrapage jusqu'à l'heure de fin
        }
        $sp = self::poolSurplus();
        if ($sp === null) {
            return true; // pas d'agent Énergie : dès l'heure de début
        }
        $need = (float)($this->getConfiguration('pl_surplus', '') ?: 600);
        // déjà en marche, le surplus compte ce que la pompe consomme : on garde tant qu'on n'achète presque rien
        return $isOn ? $sp[1] < 200 : $sp[0] >= $need;
    }

    /** Un message par souci, au moment où il apparaît (rien en hivernage) */
    public function poolAlerts() {
        $key = 'pl_al_' . $this->getId();
        $prev = self::cfgJson($key, '{}') ?: [];
        $cur = ['_init' => 1];
        $msgs = [];
        if (!$this->poolWinter()) {
            if (ollamaAgentRules::truthy($this->poolVal('pl_action')) || strtoupper((string)$this->poolVal('pl_health')) === 'RED') {
                $cur['eau'] = 1;
                if (!isset($prev['eau'])) {
                    $msgs[] = '💧 Eau de la piscine à corriger (' . $this->poolWater() . '). Demande-moi « que dois-je faire ? ».';
                }
            }
            $d = $this->poolDay();
            $w = $this->poolVal('pl_power');
            if (ollamaAgentRules::truthy($this->poolVal('pl_state')) && $w !== null && (float)$w < 20 && self::plTime() - (int)$d['since'] > 300 && (int)$d['since'] > 0) {
                $cur['pompe'] = 1;
                if (!isset($prev['pompe'])) {
                    $msgs[] = '⚠️ Filtration en marche mais la pompe ne consomme rien (' . round((float)$w) . ' W) : pompe ou relais ?';
                }
            }
        }
        if ($cur != $prev) {
            self::cfgSave($key, json_encode($cur));
        }
        if (!empty($prev) && !empty($msgs)) {
            $this->sendToUser(implode("\n", $msgs));
        }
    }

    private function poolWater() {
        $l = [];
        foreach (['pl_ph' => 'pH %s', 'pl_orp' => 'ORP %s mV', 'pl_temp' => 'eau %s °C'] as $k => $f) {
            if (($v = $this->poolVal($k)) !== null) {
                $l[] = sprintf($f, str_replace('.', ',', (string)round((float)$v, 2)));
            }
        }
        return implode(', ', $l);
    }

    /** État réel pour l'IA et « piscine ? » */
    public function poolNow() {
        $d = $this->poolDay();
        $l = [];
        $l[] = 'Volume du bassin : ' . ((string)$this->getConfiguration('pl_volume', '') ?: '?') . ' m³';
        $l[] = $this->poolWinter() ? 'Hivernage : la pompe ne tourne pas' : 'En service';
        $st = $this->poolVal('pl_state');
        $l[] = 'Filtration : ' . ($st === null ? 'état illisible' : (ollamaAgentRules::truthy($st) ? 'EN MARCHE' : 'ARRÊTÉE')) . (!empty($d['hand']) ? ' (changée à la main aujourd\'hui)' : '');
        if (!$this->poolWinter()) {
            $l[] = 'Aujourd\'hui : ' . round($d['min']) . ' min filtrées sur ' . $this->poolNeed() . ' recommandées par la sonde';
        }
        if (($w = $this->poolWater()) !== '') {
            $l[] = 'Eau (dernière mesure de la sonde) : ' . $w;
        }
        if (($h = $this->poolVal('pl_health')) !== null) {
            $l[] = 'État de la sonde : ' . $h . (ollamaAgentRules::truthy($this->poolVal('pl_action')) ? ', action requise' : '');
        }
        return implode("\n", $l);
    }
}
