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
        $d[] = "\n" . $this->advicePlanText();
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

    /**
     * Bilan jour par jour (calcul pur, Wh) : la batterie se remplit-elle, et combien de vrai surplus reste-t-il ?
     * $pvDays = [jour => Wh prévus], $dayLoad = conso pendant le soleil, $nightLoad = conso du soir et de la nuit.
     */
    public static function planDays($socStart, $cap, $reserve, $pvDays, $dayLoad, $nightLoad) {
        $out = [];
        $soc = $socStart;
        foreach ($pvDays as $d => $pv) {
            $avail = (float)$pv - $dayLoad;
            if ($avail >= 0) {
                $charge = min($cap - $soc, $avail);
                $surplus = $avail - $charge;
                $soc += $charge;
            } else {
                $surplus = 0;
                $soc = max($reserve, $soc + $avail);
            }
            $out[$d] = ['pv' => (float)$pv, 'surplus' => round($surplus), 'full' => $soc >= $cap - 1, 'soc_end' => round($soc)];
            $soc = max($reserve, $soc - $nightLoad);
        }
        return $out;
    }

    private static function dayName($d, $from) {
        if ($d == 0) {
            return 'aujourd\'hui';
        }
        if ($d == 1) {
            return 'demain';
        }
        return ['', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'][(int)date('N', strtotime('+' . $d . ' day', $from))];
    }

    /**
     * Conseils calculés par l'agent (tarif Base : seul le vrai surplus fait gagner) : machines, chauffe-eau,
     * chauffage. Chaque ligne donne le moment et le gain en kWh et en euros.
     */
    public function advicePlan() {
        $now = $this->enNow();
        $price = $this->enNum('en_price_kwh', 0.20);
        $eur = function ($wh) use ($price) {
            return str_replace('.', ',', sprintf('%.2f', $wh / 1000 * $price)) . ' €';
        };
        $kwh = function ($wh) {
            return str_replace('.', ',', (string)round($wh / 1000, 1)) . ' kWh';
        };
        $f = $this->energyForecast();
        $cap = $this->enNum('en_batt_kwh', 15) * 1000;
        $socMin = $this->enRead('en_soc_min');
        $reserve = $cap * ($socMin === null ? $this->enNum('en_soc_min_default', 20) : (float)$socMin) / 100;
        $tomorrow = strtotime('tomorrow', $now);
        // aujourd'hui et demain : la simulation heure par heure ; ensuite : bilan par jour
        $hours = [0 => [], 1 => []];
        $surplus = [0 => 0, 1 => 0];
        $socD2 = null;
        foreach ($f['rows'] as $r) {
            $d = $r['t'] < $tomorrow ? 0 : ($r['t'] < $tomorrow + 86400 ? 1 : 2);
            if ($d < 2 && $r['export'] >= 300) {
                $hours[$d][] = (int)date('G', $r['t']);
                $surplus[$d] += $r['export'];
            }
            $socD2 = $r['soc'];
        }
        $prof = $this->loadProfile();
        $dayLoad = array_sum(array_slice($prof, 9, 8));
        $nightLoad = array_sum($prof) - $dayLoad;
        $pv = [];
        foreach ($this->solcastData()['jours'] as $d => $j) {
            if ($d >= 2) {
                $pv[$d] = $j['wh'];
            }
        }
        $days = [];
        foreach ([0, 1] as $d) {
            $days[$d] = ['surplus' => $surplus[$d], 'hours' => $hours[$d]];
        }
        foreach (self::planDays($cap * ($socD2 ?? 20) / 100, $cap, $reserve, $pv, $dayLoad, $nightLoad) as $d => $p) {
            $days[$d] = ['surplus' => $p['surplus'], 'hours' => []];
        }
        ksort($days);
        $when = function ($d) use ($days, $now) {
            $h = $days[$d]['hours'];
            return self::dayName($d, $now) . (!empty($h) ? ' entre ' . min($h) . 'h et ' . (max($h) + 1) . 'h' : ' en milieu de journée');
        };
        $first = function ($need) use ($days) {
            foreach ($days as $d => $x) {
                if ($x['surplus'] >= $need) {
                    return $d;
                }
            }
            return null;
        };
        $horizon = max(array_keys($days));
        $l = [];
        // machines
        $cycle = $this->enNum('en_mach_cycle_kwh', 1.0) * 1000;
        $d = $first($cycle);
        if ($d === 0) {
            $l[] = 'Machines : ' . $when(0) . ', le soleil les paie (environ ' . $kwh($days[0]['surplus']) . ' de surplus) → ' . $eur($cycle) . ' gagnés par cycle.';
        } elseif ($d !== null) {
            $l[] = 'Machines qui peuvent attendre : ' . $when($d) . ' (vrai surplus d\'environ ' . $kwh($days[$d]['surplus']) . ') → ' . $eur($cycle) . ' gagnés par cycle. Avant, le moment ne change rien.';
        } else {
            $l[] = 'Machines : pas de surplus prévu d\'ici ' . ($horizon + 1) . ' jours, lance-les quand tu en as besoin, le moment ne change rien (tarif Base).';
        }
        // chauffe-eau
        if ($this->getConfiguration('en_has_wh', 0) == 1 || $this->getConfiguration('en_wh_cmd', '') !== '') {
            $n = $this->enNum('en_wh_normal', 50);
            $b = $this->enNum('en_wh_boost', 60);
            $store = max(0, $b - $n) * $this->enNum('en_wh_liters', 200) * 1.163;
            $d = $first($store);
            if ($d !== null && $d <= 1) {
                $l[] = 'Chauffe-eau : monter à ' . $b . ' °C ' . $when($d) . ' → ' . $kwh($store) . ' stockés gratuitement (' . $eur($store) . ').';
            } else {
                $l[] = 'Chauffe-eau : rester à ' . $n . ' °C' . ($d !== null ? ', monter à ' . $b . ' °C ' . $when($d) : '') . ' ; plus chaud sans soleil = plus de pertes, rien à gagner.';
            }
        }
        // chauffage : préchauffer sur le surplus, sinon chauffer aux heures douces
        $m = $this->thermalModel();
        $kd = $m['kwh_degre'] !== null ? $m['kwh_degre'] * 1000 : null;
        $d = $first($kd ?? 2000);
        if ($d !== null && $d <= 1) {
            $l[] = 'Chauffage : +1 °C ' . $when($d) . ', la maison stocke ' . ($kd !== null ? 'environ ' . $kwh($kd) : 'la chaleur') . ' de soleil, puis consigne normale le soir' . ($kd !== null ? ' → ' . $eur($kd) . ' gagnés' : '') . '.';
        } else {
            $ext = $this->enCmd('en_th_ext');
            if (!is_object($ext)) {
                foreach ($this->followedCmds() as $c) {
                    if (preg_match('/ext[ée]rieur|\bext\b|t ext|outdoor/iu', $c->getName() . ' ' . $c->getEqLogic()->getName())) {
                        $ext = $c;
                        break;
                    }
                }
            }
            $byHour = [];
            foreach (self::historySeries($ext, 7) as $p) {
                $byHour[(int)date('G', $p[0])][] = (float)$p[1];
            }
            if (count($byHour) >= 20) {
                $avg = array_map(function ($v) {
                    return array_sum($v) / count($v);
                }, $byHour);
                $warm = array_search(max($avg), $avg);
                $cold = array_search(min($avg), $avg);
                if (max($avg) - min($avg) >= 4) {
                    $l[] = 'Chauffage : sans soleil, la PAC rend mieux quand il fait doux (' . round(max($avg)) . ' °C vers ' . $warm . 'h contre ' . round(min($avg)) . ' °C vers ' . $cold . 'h en moyenne cette semaine) : +1 °C en début d\'après-midi et −1 °C la nuit consomme moins pour le même confort.';
                }
            }
        }
        return $l;
    }

    /** Les conseils calculés, en tête du dossier */
    public function advicePlanText() {
        try {
            $p = $this->advicePlan();
        } catch (Throwable $e) {
            return "CONSEILS CALCULÉS PAR L'AGENT : indisponibles (" . $e->getMessage() . ')';
        }
        return "CONSEILS CALCULÉS PAR L'AGENT (tarif Base " . str_replace('.', ',', (string)$this->enNum('en_price_kwh', 0.20)) . " €/kWh, seul le vrai surplus fait gagner) :\n- " . implode("\n- ", $p);
    }

    /** Consigne donnée à l'IA avec le dossier : court et concret */
    public static function adviceInstruction() {
        return "Tu es le conseiller énergie de la maison, tu écris un SMS. Le dossier contient « CONSEILS CALCULÉS PAR L'AGENT » : ce sont les seuls conseils à donner. "
            . "Reformule-les en 3 lignes au plus (400 caractères maximum), en français simple, une ligne par conseil qui commence par un emoji, en gardant le jour, l'heure et le gain en euros. "
            . "N'ajoute aucun autre conseil, aucun chiffre, rien sur la nuit (le chauffage peut tout changer), pas de phrase vague, pas de numéro de règle, pas de politesse. "
            . "Garde en priorité ce qui fait gagner quelque chose ; une ligne qui dit « le moment ne change rien » passe en dernier ou saute s'il n'y a pas la place. "
            . "Le confort passe avant les économies. Ne parle jamais d'alarme, de portes ni de caméras.";
    }

    /** Consigne pour une réévaluation après un évènement (voiture branchée, machine prête, retour…) */
    public static function adviceEventInstruction($event) {
        return "Tu es le conseiller énergie de la maison, tu écris un SMS. Il vient de se passer : " . $event . ". "
            . "En 1 ou 2 phrases (250 caractères maximum), dis ce qu'il vaut mieux faire maintenant, avec une heure si c'est utile, d'après la situation ci-dessous. "
            . "Appuie-toi sur « CONSEILS CALCULÉS PAR L'AGENT » sans rien inventer. Aucun chiffre pour la nuit, pas de phrase vague ; si rien ne change, dis-le en une phrase. Commence par un emoji. Pas de numéro de règle, pas de nom de commande, pas de chiffre inventé, pas de politesse.";
    }

    /** Situation courte (sans les historiques) pour une réévaluation */
    public function adviceShortDossier() {
        $now = $this->enNow();
        $d = ['Maintenant : ' . date('H:i', $now) . ' · ' . ($this->isWorkday() ? 'jour de travail' : 'jour de repos') . ' · ' . ($this->isPresent() ? 'quelqu\'un à la maison' : 'personne à la maison')];
        $d[] = $this->advicePlanText();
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
