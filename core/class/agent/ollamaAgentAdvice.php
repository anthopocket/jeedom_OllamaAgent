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

    /** Consigne donnée à l'IA avec le dossier : court et concret */
    public static function adviceInstruction() {
        return "Tu es le conseiller énergie de la maison, tu écris un SMS. Voici le dossier préparé par l'agent. "
            . "Réponds en 3 lignes au plus (400 caractères maximum), en français simple, comme un humain : seulement ce qu'il faut FAIRE ou ÉVITER aujourd'hui, avec l'heure. "
            . "Une ligne par action, qui commence par un emoji. Ne cite rien qui reste comme il est (appareil qui reste arrêté, consigne inchangée, voiture pas branchée). "
            . "Pas de numéro de règle, pas de nom de commande, pas d'explication technique, pas de fourchette de prévision, pas de formule de politesse. "
            . "Production solaire n'est pas surplus : le soleil n'est gratuit que quand la batterie est pleine. Suis « CE QUE ÇA VEUT DIRE » : s'il n'y a pas de surplus aujourd'hui, ne dis jamais de lancer une machine maintenant, propose le créneau de surplus de demain s'il existe. "
            . "N'invente aucun chiffre. Le confort passe avant les économies. Ne parle jamais d'alarme, de portes ni de caméras. "
            . "Ne donne jamais de chiffre ni de conseil pour la nuit (achat réseau, batterie) : le chauffage peut tout changer. "
            . "Pas de phrase vague (« évite les usages inutiles », « quand tu veux »). "
            . "Sans surplus aujourd'hui : une seule ligne, le créneau de surplus de demain s'il existe, sinon « Rien à faire aujourd'hui. »";
    }

    /** Consigne pour une réévaluation après un évènement (voiture branchée, machine prête, retour…) */
    public static function adviceEventInstruction($event) {
        return "Tu es le conseiller énergie de la maison, tu écris un SMS. Il vient de se passer : " . $event . ". "
            . "En 1 ou 2 phrases (250 caractères maximum), dis ce qu'il vaut mieux faire maintenant, avec une heure si c'est utile, d'après la situation ci-dessous. "
            . "Le soleil n'est gratuit que quand la batterie est pleine : suis « CE QUE ÇA VEUT DIRE ». Aucun chiffre pour la nuit, pas de phrase vague ; si rien ne change, dis-le en une phrase. Commence par un emoji. Pas de numéro de règle, pas de nom de commande, pas de chiffre inventé, pas de politesse.";
    }

    /** Situation courte (sans les historiques) pour une réévaluation */
    public function adviceShortDossier() {
        $now = $this->enNow();
        $d = ['Maintenant : ' . date('H:i', $now) . ' · ' . ($this->isWorkday() ? 'jour de travail' : 'jour de repos') . ' · ' . ($this->isPresent() ? 'quelqu\'un à la maison' : 'personne à la maison')];
        try {
            $d[] = $this->energyText();
        } catch (Throwable $e) {
        }
        try {
            $s = $this->solcastData();
            if ($s['eq'] !== null) {
                $d[] = 'Solcast : aujourd\'hui ' . round(($s['jour'] ?? 0) / 1000, 1) . ' kWh dont ' . round(($s['faite'] ?? 0) / 1000, 1) . ' déjà produits'
                    . (isset($s['jours'][1]) ? ', demain ' . round($s['jours'][1]['wh'] / 1000, 1) . ' kWh' : '');
            }
        } catch (Throwable $e) {
        }
        $m = $this->machineVars();
        if ($m['machine_prete'][0]) {
            $d[] = 'Machine prête : ' . $m['machine'][0] . ', ' . $m['machine_kwh'][0] . ' kWh, départ au plus tard ' . ollamaAgentLearn::hhmm(intdiv($m['machine_limite'][0], 100) * 60 + $m['machine_limite'][0] % 100)
                . ($m['machine_creneau'][0] ? ', assez de soleil à partir de ' . ollamaAgentLearn::hhmm(intdiv($m['machine_creneau'][0], 100) * 60 + $m['machine_creneau'][0] % 100) : ', pas assez de soleil (environ ' . $m['machine_achat'][0] . ' kWh au réseau)');
        }
        return implode("\n", $d);
    }

    /**
     * Évènements qui relancent l'IA : voiture branchée, machine prête, retour à la maison,
     * et chaque commande de « Relancer aussi quand » qui change. Front montant seulement, 10 min entre deux relances.
     * Renvoie la liste des évènements détectés (pour les tests).
     */
    public function adviceEvents($send = true) {
        if ($this->agentType() != 'energie' || $this->getConfiguration('en_adv_off', 0) == 1) {
            return [];
        }
        $vars = $this->ruleVars();
        $cur = [
            'voiture' => (int)($vars['voiture_branchee']['v'] ?? 0),
            'machine' => (int)($vars['machine_prete']['v'] ?? 0),
            'present' => (int)($vars['present']['v'] ?? 0),
            'conso' => round((float)($vars['conso']['v'] ?? 0)),
        ];
        $watch = [];
        foreach ($this->cmdList('en_adv_watch') as $c) {
            if ($c->getType() == 'info') {
                $v = $c->execCmd();
                $cur['c' . $c->getId()] = is_scalar($v) ? (string)$v : '';
                $watch['c' . $c->getId()] = $c;
            }
        }
        $key = 'en_adv_prev_' . $this->getId();
        $prev = json_decode((string)config::byKey($key, 'ollamaAgent', ''), true);
        config::save($key, json_encode($cur), 'ollamaAgent');
        if (!is_array($prev)) {
            return []; // premier passage : on retient l'état
        }
        $ev = [];
        if ($cur['voiture'] == 1 && (int)($prev['voiture'] ?? 0) == 0) {
            $ev[] = 'la voiture vient d\'être branchée à ' . date('H\hi');
        }
        if ($cur['machine'] == 1 && (int)($prev['machine'] ?? 0) == 0) {
            $ev[] = 'une machine est prête à partir : ' . ($vars['machine']['v'] ?? 'machine');
        }
        if ($cur['present'] == 1 && (int)($prev['present'] ?? 1) == 0) {
            $ev[] = 'quelqu\'un vient de rentrer à la maison';
        }
        $jump = (int)$this->getConfiguration('en_adv_jump', 1500);
        $jumpKey = 'en_adv_jump_' . $this->getId();
        if ($jump > 0 && isset($prev['conso']) && $cur['conso'] - (float)$prev['conso'] >= $jump && $cur['voiture'] == (int)($prev['voiture'] ?? 0)
            && time() - (int)config::byKey($jumpKey, 'ollamaAgent', 0) >= 3600) {
            config::save($jumpKey, time(), 'ollamaAgent');
            $ev[] = 'un gros appareil vient de démarrer (la maison passe de ' . round($prev['conso']) . ' à ' . $cur['conso'] . ' W)';
        }
        foreach ($watch as $k => $c) {
            if (array_key_exists($k, $prev) && (string)$prev[$k] !== $cur[$k]) {
                $ev[] = $c->getName() . ' (' . $c->getEqLogic()->getName() . ') passe à ' . $cur[$k];
            }
        }
        if (empty($ev)) {
            return [];
        }
        $last = 'en_adv_last_' . $this->getId();
        if (time() - (int)config::byKey($last, 'ollamaAgent', 0) < 600) {
            $this->journal('Évènement sans relance (moins de 10 min) : ' . implode(' ; ', $ev));
            return $ev;
        }
        config::save($last, time(), 'ollamaAgent');
        $this->journal('Réévaluation : ' . implode(' ; ', $ev));
        if ($send) {
            $this->triggerAsyncRequest(self::adviceEventInstruction(implode(' ; ', $ev)) . "\n\nSITUATION :\n" . $this->adviceShortDossier(), '', 'Réévaluation énergie', ['source' => 'event']);
        }
        return $ev;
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
