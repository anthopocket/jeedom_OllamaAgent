<?php
/* Conseil IA (agent Énergie, version actuelle) : l'agent prépare un dossier — historiques de tes commandes
 * sur 14 jours, habitudes repérées, prévision et état actuel — et l'IA propose les décisions de la journée.
 * L'agent ne pilote rien : tu décides. Le pilotage (cartes, règles) reste disponible plus tard. */

trait ollamaAgentAdvice {

    /** Commandes suivies (« Ce que l'IA doit suivre ») */
    public function followedCmds() {
        return array_filter($this->cmdList('en_follow'), function ($c) {
            return $c->getType() == 'info';
        });
    }

    private static function fmtVal($v) {
        if (!is_numeric($v)) {
            return (string)$v;
        }
        $v = (float)$v;
        return abs($v) >= 100 ? (string)round($v) : (string)round($v, 1);
    }

    /** Résumé d'une commande sur 14 jours : profil par heure, hier heure par heure, 7 derniers jours */
    private function historyDigest($cmd) {
        $series = self::historySeries($cmd, 14);
        $name = $cmd->getHumanName() . ($cmd->getUnite() !== '' ? ' (' . $cmd->getUnite() . ')' : '');
        // sens d'un état marche / arrêt du chauffage (ex. relais « Arrêt PAC » : 0 = en marche)
        $run = $this->enCmd('en_heat_run');
        if (is_object($run) && ($t = self::targetState($run)) !== null && $t[0]->getId() == $cmd->getId()) {
            $name .= ' — ' . $t[1] . ' = chauffage en marche, ' . (1 - $t[1]) . ' = chauffage arrêté';
        }
        $cur = $cmd->execCmd();
        if (empty($series)) {
            return '- ' . $name . ' : maintenant ' . self::fmtVal($cur) . ' (pas d\'historique : active l\'historique de cette commande)';
        }
        $to = time();
        $from = $to - 14 * 86400;
        $sub = $cmd->getSubType();
        $lines = ['- ' . $name . ' : maintenant ' . self::fmtVal($cur)];
        if ($sub == 'string') {
            $ch = array_slice(ollamaAgentLearn::changes($series), -8);
            $lines[] = '  derniers changements : ' . implode(', ', array_map(function ($c) {
                return date('D H:i', $c[0]) . ' → ' . $c[1];
            }, $ch));
            return implode("\n", $lines);
        }
        $binary = $sub == 'binary';
        $hours = $binary ? ollamaAgentLearn::hourlyOnFraction($series, $from, $to) : ollamaAgentLearn::hourlyMean($series, $from, $to);
        // profil moyen par heure (semaine / week-end)
        $prof = ['semaine' => [], 'weekend' => []];
        foreach ($hours as $t => $v) {
            $prof[ollamaAgentLearn::dayClass($t)][(int)date('G', $t)][] = $v;
        }
        foreach ($prof as $cls => $byH) {
            if (empty($byH)) {
                continue;
            }
            ksort($byH);
            $parts = [];
            foreach ($byH as $h => $vals) {
                $m = array_sum($vals) / count($vals);
                $parts[] = $h . 'h ' . ($binary ? round($m * 100) . '%' : self::fmtVal($m));
            }
            $lines[] = '  moyenne par heure ' . ($cls === 'semaine' ? 'en semaine' : 'le week-end') . ($binary ? ' (% du temps à 1)' : '') . ' : ' . implode(', ', $parts);
        }
        // hier heure par heure
        $y0 = strtotime('yesterday', $to);
        $parts = [];
        for ($h = 0; $h < 24; $h++) {
            if (isset($hours[$y0 + $h * 3600])) {
                $v = $hours[$y0 + $h * 3600];
                $parts[] = $h . 'h ' . ($binary ? round($v * 100) . '%' : self::fmtVal($v));
            }
        }
        if (!empty($parts)) {
            $lines[] = '  hier : ' . implode(', ', $parts);
        }
        // 7 derniers jours (min / moyenne / max)
        if (!$binary) {
            $days = [];
            foreach ($hours as $t => $v) {
                if ($t >= $to - 7 * 86400) {
                    $days[date('D d', $t)][] = $v;
                }
            }
            $lines[] = '  7 derniers jours (min/moy/max) : ' . implode(', ', array_map(function ($d, $vals) {
                return $d . ' ' . self::fmtVal(min($vals)) . '/' . self::fmtVal(array_sum($vals) / count($vals)) . '/' . self::fmtVal(max($vals));
            }, array_keys($days), $days));
        }
        return implode("\n", $lines);
    }

    /** Habitudes repérées sur les commandes suivies (sans besoin de commande action) */
    public function habitFacts() {
        $from = time() - 14 * 86400;
        $to = time();
        $quand = ['tous' => 'tous les jours', 'semaine' => 'en semaine', 'weekend' => 'le week-end'];
        $out = [];
        foreach ($this->followedCmds() as $c) {
            if (!in_array($c->getSubType(), ['binary', 'string'], true)) {
                continue;
            }
            foreach (ollamaAgentLearn::timeHabits(ollamaAgentLearn::changes(self::historySeries($c)), $from, $to, max(2, (int)$this->enNum('en_hab_days', 4)), 60, 0.4) as $h) {
                $out[] = $c->getHumanName() . ' passe à ' . $h['valeur'] . $this->stateMeaning($c, $h['valeur']) . ' vers ' . ollamaAgentLearn::hhmm($h['minute']) . ' ' . $quand[$h['quand']] . ' (' . $h['jours'] . ' jours sur 14)';
            }
        }
        foreach (self::honMachines() as $eq) {
            foreach (ollamaAgentLearn::timeHabits(self::machineStarts($eq), $from, $to, 2) as $h) {
                $out[] = $eq->getName() . ' lancé vers ' . ollamaAgentLearn::hhmm($h['minute']) . ' ' . $quand[$h['quand']] . ' (' . $h['jours'] . ' fois sur 14 jours)';
            }
        }
        return $out;
    }

    /** « (chauffage en marche) » pour la valeur d'un état de chauffage connu */
    private function stateMeaning($cmd, $value) {
        $run = $this->enCmd('en_heat_run');
        if (is_object($run) && ($t = self::targetState($run)) !== null && $t[0]->getId() == $cmd->getId() && is_numeric($value)) {
            return (int)$value === $t[1] ? ' (chauffage en marche)' : ' (chauffage arrêté)';
        }
        return '';
    }

    /** Le dossier envoyé à l'IA (aussi visible dans l'agent : « Voir le dossier ») */
    public function adviceDossier() {
        $now = $this->enNow();
        $jours = ['', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
        $d = ['MAINTENANT : ' . $jours[(int)date('N', $now)] . ' ' . date('d/m/Y H:i', $now)
            . ' · ' . ($this->isWorkday() ? 'jour de travail' : 'jour de repos') . ' · ' . ($this->isPresent() ? 'quelqu\'un à la maison' : 'personne à la maison')];
        try {
            $d[] = "\nPRÉVISION SOLAIRE (Solcast) :\n" . $this->solcastText();
        } catch (Throwable $e) {
            $d[] = "\nPRÉVISION SOLAIRE : indisponible (" . $e->getMessage() . ')';
        }
        try {
            $d[] = "\nPRÉVISION CALCULÉE PAR L'AGENT (Solcast, batterie, consommation habituelle) :\n" . $this->energyText();
        } catch (Throwable $e) {
            $d[] = "\nPRÉVISION : indisponible (" . $e->getMessage() . ')';
        }
        $m = $this->machineVars();
        if ($m['machine_prete'][0]) {
            $d[] = "\nMACHINE PRÊTE : " . $m['machine'][0] . ', ' . $m['machine_kwh'][0] . ' kWh, à finir avant ' . ollamaAgentLearn::hhmm(intdiv($m['machine_limite'][0], 100) * 60 + $m['machine_limite'][0] % 100)
                . ($m['machine_creneau'][0] ? ', créneau solaire suffisant à partir de ' . ollamaAgentLearn::hhmm(intdiv($m['machine_creneau'][0], 100) * 60 + $m['machine_creneau'][0] % 100) : ', pas assez de soleil (environ ' . $m['machine_achat'][0] . ' kWh au réseau)');
        }
        $hab = $this->habitFacts();
        $d[] = "\nHABITUDES REPÉRÉES (14 jours) :\n" . (empty($hab) ? '(aucune nette pour l\'instant)' : '- ' . implode("\n- ", $hab));
        $hist = [];
        foreach ($this->followedCmds() as $c) {
            $hist[] = $this->historyDigest($c);
        }
        $d[] = "\nHISTORIQUES (14 jours) :\n" . (empty($hist) ? '(aucune commande suivie : choisis-les dans « Ce que l\'IA doit suivre »)' : implode("\n", $hist));
        return implode("\n", $d);
    }

    /** Consigne donnée à l'IA avec le dossier */
    public static function adviceInstruction() {
        return "Tu es le conseiller énergie de la maison. Voici le dossier préparé par l'agent : prévision calculée, habitudes, historiques. "
            . "Propose les décisions de la journée, en français simple, 4 à 8 points courts avec une heure ou un moment : machines, chauffe-eau, chauffage, voiture, gros appareils, ce qu'il vaut mieux éviter. "
            . "Appuie-toi sur les chiffres du dossier, n'en invente pas ; si une donnée manque, dis-le en une phrase. "
            . "Le confort passe avant les économies : ne propose jamais de couper le chauffage quand quelqu'un est là. Ne parle jamais d'alarme, de portes ni de caméras. "
            . "Termine par une phrase sur la nuit (batterie, achat au réseau). Pas de tableau, pas de titre.";
    }

    /** Demande le conseil (le matin à l'heure réglée, « Conseil du jour », ou le bouton) */
    public function adviceRequest($source = 'advice') {
        $this->journal('Conseil IA demandé (' . $source . ')');
        $prompt = self::adviceInstruction() . "\n\nDOSSIER :\n" . $this->adviceDossier();
        $this->triggerAsyncRequest($prompt, '', 'Conseil énergie du jour', ['source' => $source]);
    }

    /** Chaque minute : conseil du matin à l'heure réglée, une fois par jour */
    public function adviceTick() {
        $t = trim((string)$this->getConfiguration('en_advice_time', ''));
        if ($this->agentType() != 'energie' || !preg_match('/^(\d{1,2})[:h](\d{2})$/', $t, $m)) {
            return;
        }
        if (date('H:i') !== sprintf('%02d:%02d', $m[1], $m[2]) || config::byKey('en_advice_date_' . $this->getId(), 'ollamaAgent', '') === date('Y-m-d')) {
            return;
        }
        config::save('en_advice_date_' . $this->getId(), date('Y-m-d'), 'ollamaAgent');
        $this->adviceRequest('advice_morning');
    }
}
