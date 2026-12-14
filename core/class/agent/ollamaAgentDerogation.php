<?php
/* Dérogations (agent Énergie) : la marche normale, ce sont les règles de l'agent. Une dérogation met un appareil
 * que l'agent pilote déjà dans un état choisi (coupé, consigne…) jusqu'à une heure donnée, ou jusqu'au retour à la maison.
 * Elle passe en tête des règles : l'appareil n'est plus touché par les règles normales tant qu'elle dure.
 * À la fin, rien n'est forcé : les règles normales reprennent la main (chauffe-eau à son créneau habituel…).
 * Demandée par l'utilisateur (messagerie) ou par le Majordome ; toujours une fin (30 jours au plus) ; jamais la sûreté. */
trait ollamaAgentDerogation {

    private function derogKey() {
        return 'en_derog_' . $this->getId();
    }

    private function derogSave($list) {
        self::cfgSave($this->derogKey(), json_encode(array_values($list), JSON_UNESCAPED_UNICODE));
    }

    /** Appareils que les règles de l'agent pilotent : [clé appareil => ['nom', 'cmds' => [id => libellé], 'regles' => [texte]]] */
    public function derogationDevices() {
        $out = [];
        foreach (array_merge($this->deviceRules(), $this->energyRules()) as $r) {
            if (!$r['on']) {
                continue;
            }
            preg_match_all('/#[^#]+#/', $r['alors'] . ' ' . $r['sinon'], $m);
            foreach ($m[0] as $ref) {
                $c = self::cmdFromConfig($ref);
                if (!is_object($c) || $c->getType() != 'action' || ollamaAgentData::safetyReason($c) !== null) {
                    continue;
                }
                $k = self::claimKey($c);
                $eq = $c->getEqLogic();
                if (!isset($out[$k])) {
                    $out[$k] = ['nom' => is_object($eq) ? $eq->getName() : $c->getName(), 'cmds' => [], 'regles' => []];
                }
                $out[$k]['cmds'][$c->getId()] = $c->getName() . ($c->getSubType() == 'other' ? '' : ' (valeur)');
                $t = ($r['nom'] !== '' ? $r['nom'] . ' : ' : '') . ollamaAgentRules::text($r);
                if (!in_array($t, $out[$k]['regles'], true)) {
                    $out[$k]['regles'][] = $t;
                }
            }
        }
        // les deux commandes On / Off d'un même appareil sont proposées même si une seule est dans les règles
        foreach ($out as $k => $d) {
            $first = cmd::byId((int)key($d['cmds']));
            $eq = is_object($first) ? $first->getEqLogic() : null;
            if (!is_object($eq) || substr($k, 0, 1) === 'c') {
                continue;
            }
            foreach ($eq->getCmd('action') as $c) {
                if ($c->getSubType() == 'other' && self::claimKey($c) === $k && ollamaAgentData::safetyReason($c) === null) {
                    $out[$k]['cmds'][$c->getId()] = $c->getName();
                }
            }
        }
        return $out;
    }

    /** Texte pour l'IA : appareils, commandes et marche normale (règles) */
    public function derogationDevicesText() {
        $l = [];
        foreach ($this->derogationDevices() as $d) {
            $c = [];
            foreach ($d['cmds'] as $id => $n) {
                $c[] = $n . ' = ' . $id;
            }
            $l[] = '- ' . $d['nom'] . ' (commandes : ' . implode(', ', $c) . ")\n  marche normale : " . implode(' | ', array_slice($d['regles'], 0, 4));
        }
        return implode("\n", $l);
    }

    /** Vu dans une zone de travail (zone OwnTracks réglée dans l'agent, parmi « Zones de travail ») ; null si non réglé */
    public function atWorkZone() {
        $zones = array_filter(array_map(function ($z) {
            return mb_strtolower(trim($z));
        }, explode(',', (string)$this->getConfiguration('en_work_zones', ''))));
        if (empty($zones) || trim((string)$this->getConfiguration('en_zone', '')) === '') {
            return null;
        }
        $zone = $this->enRead('en_zone');
        return $zone !== null && in_array(mb_strtolower(trim((string)$zone)), $zones, true);
    }

    /** Dérogations en cours ; celles qui sont finies sont retirées (journal et message : reprise normale) */
    public function derogations($now = null) {
        $now = $now ?? time();
        $list = self::cfgJson($this->derogKey(), '[]') ?: [];
        if (empty($list)) {
            return [];
        }
        $present = null;
        $keep = [];
        $changed = false;
        foreach ($list as $d) {
            $why = '';
            if ((int)$d['fin'] <= $now) {
                $why = 'heure de fin atteinte';
            } elseif (!empty($d['au_travail']) && $this->atWorkZone() === true) {
                $why = 'tu es au travail';
            }
            if ($why === '' && !empty($d['au_retour'])) {
                $present = $present ?? $this->isPresent();
                if (!$present && empty($d['parti'])) {
                    $d['parti'] = 1; // le retour ne compte qu'après un départ
                    $changed = true;
                } elseif ($present && !empty($d['parti'])) {
                    $why = 'tu es rentré';
                }
            }
            if ($why === '') {
                $keep[] = $d;
                continue;
            }
            $changed = true;
            $msg = '✅ Fin de dérogation : ' . $d['appareil'] . ' (' . $why . '). Les règles normales reprennent la main.';
            $this->journal('Énergie : ' . $msg);
            $this->sendToUser($msg);
        }
        if ($changed) {
            $this->derogSave($keep);
        }
        return $keep;
    }

    /** Les dérogations en règles, à placer en tête : elles tiennent l'appareil tant qu'elles durent */
    public function derogationRules() {
        if ($this->agentType() != 'energie') {
            return [];
        }
        $out = [];
        foreach ($this->derogations() as $d) {
            $out[] = array_merge(ollamaAgentRules::normalize([
                'on' => 1,
                'nom' => 'Dérogation : ' . $d['appareil'] . ' ' . self::derogEndText($d),
                'si' => 'VRAI',
                'alors' => '#' . $d['cmd'] . '#' . ((string)$d['valeur'] !== '' ? ' = ' . $d['valeur'] : ''),
            ]), ['groupe' => 'Dérogations', 'derog' => $d['id']]);
        }
        return $out;
    }

    public static function derogEndText($d) {
        return 'jusqu\'au ' . date('d/m à H:i', (int)$d['fin']) . (!empty($d['au_travail']) ? ' ou dès que tu es au travail' : '') . (!empty($d['au_retour']) ? ' ou à ton retour' : '');
    }

    /**
     * Nouvelle dérogation. $a : appareil (id de commande), valeur (consigne, sinon vide), fin (AAAA-MM-JJ HH:MM),
     * au_retour (finit quand tu rentres), raison. Remplace une dérogation sur le même appareil.
     */
    public function derogationAdd($a, $by = 'toi') {
        if ($this->agentType() != 'energie') {
            return 'Seul l\'agent Énergie prend des dérogations.';
        }
        $cmd = self::cmdFromConfig((string)($a['appareil'] ?? ''));
        if (!is_object($cmd) || $cmd->getType() != 'action') {
            return 'Commande introuvable : donne l\'ID d\'une commande de la liste des appareils.';
        }
        if (ollamaAgentData::safetyReason($cmd) !== null) {
            return 'Refusé : ' . $cmd->getHumanName() . ' touche à la sûreté de la maison.';
        }
        $devs = $this->derogationDevices();
        $k = self::claimKey($cmd);
        if (!isset($devs[$k]['cmds'][$cmd->getId()])) {
            return 'Refusé : ' . $cmd->getHumanName() . ' n\'est pas piloté par les règles de ' . $this->getName() . ' (une dérogation ne vise qu\'un appareil qui a une marche normale).';
        }
        $val = trim((string)($a['valeur'] ?? ''));
        if ($cmd->getSubType() != 'other' && $val === '') {
            return 'Il faut une valeur pour ' . $cmd->getHumanName() . '.';
        }
        $now = time();
        $retour = !empty($a['au_retour']) && $a['au_retour'] !== 'false';
        $travail = !empty($a['au_travail']) && $a['au_travail'] !== 'false';
        if ($travail && $this->atWorkZone() === null) {
            return 'Pour finir « au travail », règle d\'abord la zone OwnTracks et les zones de travail dans ' . $this->getName() . '.';
        }
        $finTxt = trim((string)($a['fin'] ?? ''));
        $fin = $finTxt !== '' ? strtotime($finTxt) : false;
        if ($fin === false) {
            if ($travail) {
                $fin = strtotime('+2 days 12:00'); // garde-fou si tu n'es pas vu au travail
            } elseif ($retour) {
                $fin = $now + 30 * 86400;
            } else {
                return 'Il faut une fin : une date et heure (AAAA-MM-JJ HH:MM), « au retour » ou « au travail ».';
            }
        }
        if ($fin <= $now) {
            return 'La fin (' . date('d/m H:i', $fin) . ') est déjà passée.';
        }
        $fin = min($fin, $now + 30 * 86400);
        $d = [
            'id' => substr(md5($k . $now), 0, 8),
            'cmd' => (int)$cmd->getId(),
            'cle' => $k,
            'appareil' => $devs[$k]['nom'] . ' ' . $cmd->getName() . ($val !== '' ? ' ' . $val : ''),
            'valeur' => $val,
            'debut' => $now,
            'fin' => $fin,
            'au_retour' => $retour ? 1 : 0,
            'au_travail' => $travail ? 1 : 0,
            'parti' => 0,
            'raison' => mb_substr(trim((string)($a['raison'] ?? '')), 0, 120),
            'par' => $by,
        ];
        $list = array_values(array_filter($this->derogations($now), function ($x) use ($k) {
            return ($x['cle'] ?? '') !== $k;
        }));
        $list[] = $d;
        $this->derogSave($list);
        $txt = 'Dérogation : ' . $d['appareil'] . ' ' . self::derogEndText($d) . ($d['raison'] !== '' ? ' (' . $d['raison'] . ')' : '')
            . '. Ensuite, les règles normales reprennent.' . ($this->pilotMode() != 'piloter' ? ' (agent en mode observation : rien n\'est fait sur l\'appareil)' : '');
        $this->journal('Énergie : ' . $txt . ' — demandée par ' . $by);
        self::realtimeTouch();
        return $txt;
    }

    /** Annule une dérogation (id, nom d'appareil) ou toutes ('toutes') */
    public function derogationCancel($what) {
        $what = trim((string)$what);
        $list = $this->derogations();
        $keep = [];
        $gone = [];
        foreach ($list as $d) {
            $hit = $what === '' || in_array(self::slug($what), ['toutes', 'tout', 'tous'], true) || $d['id'] === $what
                || mb_stripos($d['appareil'], $what) !== false;
            if ($hit) {
                $gone[] = $d['appareil'];
            } else {
                $keep[] = $d;
            }
        }
        if (empty($gone)) {
            return 'Aucune dérogation à annuler' . ($what !== '' ? ' pour « ' . $what . ' »' : '') . '.';
        }
        $this->derogSave($keep);
        $txt = 'Dérogation annulée : ' . implode(', ', $gone) . '. Les règles normales reprennent la main.';
        $this->journal('Énergie : ' . $txt);
        self::realtimeTouch();
        return $txt;
    }

    public function derogationsText() {
        $l = [];
        foreach ($this->derogations() as $d) {
            $l[] = '- ' . $d['appareil'] . ' ' . self::derogEndText($d) . ($d['raison'] !== '' ? ' — ' . $d['raison'] : '') . ' [' . $d['id'] . ']';
        }
        return empty($l) ? 'Aucune dérogation : marche normale.' : implode("\n", $l);
    }

    /** Premier agent Énergie dont les règles pilotent cette commande (pour le Majordome) */
    public static function energyAgentFor($cmdRef) {
        $cmd = self::cmdFromConfig((string)$cmdRef);
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if ($eq->agentType() != 'energie') {
                continue;
            }
            if (!is_object($cmd)) {
                return $eq;
            }
            if (isset($eq->derogationDevices()[self::claimKey($cmd)])) {
                return $eq;
            }
        }
        return null;
    }

    /** Pour le Majordome : appareils dérogeables de tous les agents Énergie, et dérogations en cours */
    public static function derogationCatalog() {
        $l = [];
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if ($eq->agentType() != 'energie') {
                continue;
            }
            $t = $eq->derogationDevicesText();
            if ($t !== '') {
                $l[] = $eq->getName() . " :\n" . $t . "\nDérogations en cours :\n" . $eq->derogationsText();
            }
        }
        return implode("\n", $l);
    }
}
