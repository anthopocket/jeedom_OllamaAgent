<?php
/* État de la maison : une machine à états simple, la même pour tous les agents.
 *   Normal   : les règles habituelles.
 *   Absent   : une soirée ou une nuit dehors. Fin : vu au travail, rentré, ou heure de retour (secours : lendemain midi).
 *   Vacances : plusieurs jours, avec une date de retour. Fin : rentré (secours : 12 h après la date).
 * Les transitions sont fixes : l'IA ne décide rien, elle comprend seulement tes phrases (« je dors chez Charlotte »).
 * La position pose une question (zone de la maison quittée → vacances ? ; zone de nuit le soir → tu dors là-bas ?) :
 * rien ne change sans ton oui.
 * Effets : repas retirés puis remis si tu rentres plus tôt ; appareils selon le tableau état × appareil de l'agent Énergie. */
trait ollamaAgentHomeMode {

    public static $HOME_STATES = ['normal' => 'Normal', 'absent' => 'Absent', 'vacances' => 'Vacances'];

    public static function homeMode() {
        $m = self::cfgJson('home_mode', '{}') ?: [];
        if (!isset(self::$HOME_STATES[$m['etat'] ?? ''])) {
            $m = ['etat' => 'normal'];
        }
        return $m;
    }

    private static function homeSave($m) {
        self::cfgSave('home_mode', json_encode($m, JSON_UNESCAPED_UNICODE));
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if ($eq->agentType() == 'majordome') {
                $eq->checkAndUpdateCmd('etat_maison', self::$HOME_STATES[$m['etat']]);
                $eq->checkAndUpdateCmd('retour_prevu', !empty($m['retour']) ? date('d/m H:i', (int)$m['retour']) : '');
            }
        }
        if (method_exists(__CLASS__, 'realtimeTouch')) {
            self::realtimeTouch();
        }
    }

    /** Agent qui porte les réglages de la maison : présence, zone et zones de travail (Énergie d'abord, sinon Majordome) */
    public static function homeCfgAgent($key) {
        foreach (['energie', 'majordome'] as $type) {
            foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
                if ($eq->agentType() == $type && trim((string)$eq->getConfiguration($key, '')) !== '') {
                    return $eq;
                }
            }
        }
        return null;
    }

    public static function homeMajordome() {
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if ($eq->agentType() == 'majordome') {
                return $eq;
            }
        }
        return null;
    }

    /** Quelqu'un à la maison ? null si la présence n'est réglée nulle part */
    public static function homePresent() {
        $eq = self::homeCfgAgent('en_presence');
        return $eq === null ? null : $eq->isPresent();
    }

    /** Vu dans une zone de travail ? null si la zone ou les zones de travail ne sont pas réglées */
    public static function homeAtWork() {
        $eq = self::homeCfgAgent('en_work_zones');
        if ($eq === null || trim((string)$eq->getConfiguration('en_zone', '')) === '') {
            return null;
        }
        $zones = array_filter(array_map(function ($z) {
            return mb_strtolower(trim($z));
        }, explode(',', (string)$eq->getConfiguration('en_work_zones', ''))));
        $c = self::cmdFromConfig($eq->getConfiguration('en_zone', ''));
        $zone = is_object($c) ? mb_strtolower(trim((string)$c->execCmd())) : '';
        return $zone !== '' && in_array($zone, $zones, true);
    }

    /** Heures avant le retour prévu (999 sans date de retour, ou en état Normal) */
    public static function homeHoursToReturn($now = null) {
        $m = self::homeMode();
        if ($m['etat'] == 'normal' || empty($m['retour'])) {
            return 999;
        }
        return max(0, round(((int)$m['retour'] - ($now ?? time())) / 3600, 1));
    }

    /** Heures de relance avant le retour (réglées dans le tableau de l'agent Énergie, 3 par défaut) */
    public static function homeRelance() {
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if ($eq->agentType() == 'energie') {
                return max(0, $eq->modeGrid()['relance']);
            }
        }
        return 3;
    }

    private static function cfgArrayOf($raw) {
        if (is_array($raw)) {
            return $raw;
        }
        $d = json_decode((string)$raw, true);
        return is_array($d) ? $d : [];
    }

    /** Repas (« AAAA-MM-JJ midi|soir ») dont l'heure tombe entre $from et $to */
    public static function homeMealsBetween($from, $to) {
        $out = [];
        for ($d = strtotime(date('Y-m-d', $from)); $d <= $to; $d += 86400) {
            foreach (['midi' => '12:00', 'soir' => '19:30'] as $mo => $h) {
                $t = strtotime(date('Y-m-d', $d) . ' ' . $h);
                if ($t > $from && $t < $to) {
                    $out[] = date('Y-m-d', $d) . ' ' . $mo;
                }
            }
        }
        return $out;
    }

    /**
     * Change l'état de la maison. $retour : timestamp ou texte (« jeudi 18h », « 2026-12-17 18:00 ») ; null = pas de date.
     * Renvoie le compte rendu (aussi envoyé sur la messagerie par l'appelant).
     */
    public static function homeSet($etat, $retour = null, $by = 'toi', $raison = '', $now = null) {
        $now = $now ?? time();
        $etat = self::homeFold((string)$etat);
        if (!isset(self::$HOME_STATES[$etat])) {
            return 'État inconnu : ' . $etat . ' (normal, absent ou vacances).';
        }
        $old = self::homeMode();
        if ($etat == 'normal') {
            return $old['etat'] == 'normal' ? 'La maison est déjà en état Normal.' : self::homeEnd('à ta demande', $now);
        }
        $rt = null;
        if ($retour !== null && $retour !== '') {
            $rt = is_numeric($retour) ? (int)$retour : self::frenchDate((string)$retour, $now);
            if ($rt === null) {
                return 'Je n\'ai pas compris la date de retour « ' . $retour . ' » (ex. jeudi 18h, le 22 à 14h).';
            }
            if ($rt <= $now) {
                return 'La date de retour (' . date('d/m H:i', $rt) . ') est déjà passée.';
            }
            $rt = min($rt, $now + 60 * 86400);
        }
        // si on passe d'un état d'absence à un autre, on garde les repas déjà retirés
        $removed = $old['etat'] != 'normal' ? (array)($old['repas'] ?? []) : [];
        $until = $rt ?? ($etat == 'absent' ? strtotime('tomorrow 08:00', $now) : strtotime('+2 days 08:00', $now));
        $did = [];
        if (ollamaAgentRepas::disponible()) {
            foreach (self::homeMealsBetween($now, $until) as $slot) {
                if (in_array($slot, $removed, true)) {
                    continue;
                }
                list($d, $mo) = explode(' ', $slot);
                try {
                    ollamaAgentRepas::absence($d, $mo);
                    $removed[] = $slot;
                    $did[] = date('d/m', strtotime($d)) . ' ' . $mo;
                } catch (Throwable $e) {
                    log::add('ollamaAgent', 'warning', '[Maison] Repas ' . $slot . ' : ' . $e->getMessage());
                }
            }
        }
        $m = [
            'etat' => $etat,
            'depuis' => $now,
            'retour' => $rt,
            'secours' => $rt ? $rt + ($etat == 'vacances' ? 12 * 3600 : 0) : ($etat == 'absent' ? strtotime('tomorrow 12:00', $now) : 0),
            'parti' => self::homePresent() === false ? 1 : 0,
            'repas' => array_values(array_unique($removed)),
            'raison' => mb_substr(trim((string)$raison), 0, 120),
            'par' => $by,
        ];
        self::homeSave($m);
        self::cfgSave('home_ask', '');
        $txt = '🏠 État de la maison : ' . self::$HOME_STATES[$etat] . ($rt ? ', retour ' . date('d/m à H:i', $rt) : ($etat == 'vacances' ? ' (dis-moi la date de retour)' : ''))
            . '. ' . ($etat == 'absent' ? 'Retour en Normal dès que tu es vu au travail ou que tu rentres.' : 'Retour en Normal quand tu rentres ; les appareils repartent ' . self::homeRelance() . ' h avant.')
            . (!empty($did) ? ' Repas retirés : ' . implode(', ', $did) . '.' : '');
        self::homeJournal($txt . ' (par ' . $by . ')');
        return $txt;
    }

    /** Retour en Normal : les repas retirés et encore à venir sont remis */
    public static function homeEnd($why, $now = null) {
        $now = $now ?? time();
        $m = self::homeMode();
        if ($m['etat'] == 'normal') {
            return '';
        }
        $back = [];
        foreach ((array)($m['repas'] ?? []) as $slot) {
            list($d, $mo) = explode(' ', $slot);
            $t = strtotime($d . ' ' . ($mo == 'midi' ? '12:00' : '19:30'));
            if ($t > $now + 1800 && ollamaAgentRepas::disponible()) {
                try {
                    ollamaAgentRepas::absence($d, $mo, true);
                    $back[] = date('d/m', strtotime($d)) . ' ' . $mo;
                } catch (Throwable $e) {
                }
            }
        }
        self::homeSave(['etat' => 'normal', 'depuis' => $now]);
        self::cfgSave('home_ask', '');
        $txt = '🏠 État de la maison : Normal (' . $why . '). Les règles habituelles reprennent.' . (!empty($back) ? ' Repas remis : ' . implode(', ', $back) . '.' : '');
        self::homeJournal($txt);
        return $txt;
    }

    private static function homeJournal($txt) {
        log::add('ollamaAgent_journal', 'info', '[Maison] ' . $txt);
        log::add('ollamaAgent', 'info', '[Maison] ' . $txt);
    }

    /** Message à l'utilisateur (commande d'envoi du Majordome, sinon d'un autre agent) */
    public static function homeTell($txt) {
        $mj = self::homeMajordome();
        $eqs = $mj !== null ? [$mj] : eqLogic::byType('ollamaAgent', true);
        foreach ($eqs as $eq) {
            if (trim((string)$eq->getConfiguration('notify_cmd', '')) !== '') {
                $eq->sendToUser($txt);
                return;
            }
        }
    }

    /** Chaque minute : fin des absences, et questions selon la position */
    public static function homeTick($now = null) {
        $now = $now ?? time();
        $m = self::homeMode();
        $present = self::homePresent();
        if ($m['etat'] != 'normal') {
            if ($present === false && empty($m['parti'])) {
                $m['parti'] = 1; // le retour ne compte qu'après un départ
                self::homeSave($m);
            }
            $why = '';
            if ($m['etat'] == 'absent' && self::homeAtWork() === true) {
                $why = 'tu es au travail';
            } elseif (!empty($m['parti']) && $present === true) {
                $why = 'tu es rentré';
            } elseif (!empty($m['secours']) && $now >= (int)$m['secours']) {
                $why = $m['etat'] == 'absent' ? 'heure de retour passée' : 'date de retour passée';
            }
            if ($why !== '') {
                self::homeTell(self::homeEnd($why, $now));
            }
            return;
        }
        self::homePositionAsk($now);
    }

    /** Questions selon la position (état Normal seulement) : une seule à la fois, rien ne change sans ton oui */
    private static function homePositionAsk($now) {
        $mj = self::homeMajordome();
        if ($mj === null) {
            return;
        }
        $seen = self::cfgJson('home_seen', '{}') ?: [];
        $changed = false;
        $ask = null;
        // zone de la maison quittée → vacances ?
        $leave = self::cmdFromConfig($mj->getConfiguration('hm_leave_zone', ''));
        if (is_object($leave)) {
            $v = ollamaAgentRules::truthy($leave->execCmd()) ? 1 : 0;
            $k = 'z' . $leave->getId();
            if (isset($seen[$k]) && $seen[$k] == 1 && $v == 0) {
                $ask = ['etat' => 'vacances', 'q' => '📍 Tu as quitté la zone ' . $leave->getName() . ' : tu pars en vacances ? Réponds « oui jusqu\'à jeudi 18h » ou « non ».'];
            }
            if (($seen[$k] ?? null) !== $v) {
                $seen[$k] = $v;
                $changed = true;
            }
        }
        // zone de nuit le soir → tu dors là-bas ?
        $after = (string)$mj->getConfiguration('hm_night_after', '19:00') ?: '19:00';
        $late = date('H:i', $now) >= $after || date('H:i', $now) < '04:00';
        foreach (preg_split('/[\n,;]+/', (string)$mj->getConfiguration('hm_night_zones', '')) as $ref) {
            $z = self::cmdFromConfig(trim($ref));
            if (!is_object($z)) {
                continue;
            }
            $k = 'n' . $z->getId();
            $in = ollamaAgentRules::truthy($z->execCmd());
            $day = date('Y-m-d', $now - 4 * 3600);
            if ($in && $late && ($seen[$k] ?? '') !== $day && $ask === null) {
                $ask = ['etat' => 'absent', 'q' => '📍 Tu es chez ' . $z->getName() . ' : tu dors là-bas ce soir ? Réponds « oui » ou « non ».'];
                $seen[$k] = $day;
                $changed = true;
            }
        }
        if ($changed) {
            self::cfgSave('home_seen', json_encode($seen));
        }
        if ($ask !== null) {
            self::cfgSave('home_ask', json_encode(['etat' => $ask['etat'], 'ts' => $now]));
            self::homeJournal('Question : ' . $ask['q']);
            self::homeTell($ask['q']);
        }
    }

    /**
     * Réponse à une question de position (« oui », « oui jusqu'à jeudi 18h », « non »), sans IA.
     * Renvoie le texte de réponse, ou null si le message n'est pas une réponse à une question en cours.
     */
    public static function homeAnswer($text, $now = null) {
        $now = $now ?? time();
        $ask = self::cfgJson('home_ask', '') ?: null;
        if (!is_array($ask) || $now - (int)($ask['ts'] ?? 0) > 3 * 3600) {
            return null;
        }
        $f = self::homeFold($text);
        if (preg_match('/^(non|nan|no|pas du tout)\b/', $f)) {
            self::cfgSave('home_ask', '');
            self::homeJournal('Réponse : non, rien ne change');
            return '👍 Rien ne change, la maison reste en Normal.';
        }
        if (!preg_match('/^(oui|ouais|yes|ok|exact|voila)\b/', $f) && empty($ask['attend_date'])) {
            return null;
        }
        $rest = trim(preg_replace('/^\s*(oui|ouais|yes|ok|exact|voilà|voila)\b[\s,.!:]*/iu', '', (string)$text));
        if ($ask['etat'] == 'vacances') {
            $rt = $rest !== '' ? self::frenchDate($rest, $now) : null;
            if ($rt === null) {
                if (!empty($ask['attend_date']) && $rest !== '') {
                    return 'Je n\'ai pas compris la date. Écris par exemple « jeudi 18h » ou « le 22 à 14h ».';
                }
                $ask['attend_date'] = 1;
                $ask['ts'] = $now;
                self::cfgSave('home_ask', json_encode($ask));
                return 'Tu rentres quand ? (ex. jeudi 18h, le 22 à 14h)';
            }
            return self::homeSet('vacances', $rt, 'toi', 'zone quittée', $now);
        }
        return self::homeSet('absent', $rest !== '' ? (self::frenchDate($rest, $now) ?? null) : null, 'toi', 'nuit dehors', $now);
    }

    /** Date en français → timestamp : « jeudi 18h », « demain soir », « le 22 à 14h », « 22/12 », « 2026-12-22 14:00 » ; null sinon */
    public static function frenchDate($txt, $now = null) {
        $now = $now ?? time();
        $s = ' ' . self::homeFold(str_replace('/', ' / ', (string)$txt)) . ' ';
        if (preg_match('/(\d{4})\s*-\s*(\d{2})\s*-\s*(\d{2})(?:\s+(\d{1,2})[:h](\d{2})?)?/', (string)$txt, $m)) {
            return strtotime(sprintf('%s-%s-%s %02d:%02d', $m[1], $m[2], $m[3], $m[4] ?? 18, $m[5] ?? 0)) ?: null;
        }
        $hour = 18;
        $min = 0;
        if (preg_match('/\b(\d{1,2})\s*(?:h|heures?|:)\s*(\d{2})?\b/', $s, $m) && (int)$m[1] < 24) {
            $hour = (int)$m[1];
            $min = (int)($m[2] ?? 0);
        } elseif (strpos($s, ' matin ') !== false) {
            $hour = 9;
        } elseif (strpos($s, ' midi ') !== false) {
            $hour = 12;
        } elseif (strpos($s, ' apres-midi ') !== false || strpos($s, ' apres midi ') !== false) {
            $hour = 15;
        } elseif (strpos($s, ' soir ') !== false) {
            $hour = 19;
        }
        $day = null;
        $months = ['janvier' => 1, 'fevrier' => 2, 'mars' => 3, 'avril' => 4, 'mai' => 5, 'juin' => 6, 'juillet' => 7, 'aout' => 8, 'septembre' => 9, 'octobre' => 10, 'novembre' => 11, 'decembre' => 12];
        $days = ['lundi' => 1, 'mardi' => 2, 'mercredi' => 3, 'jeudi' => 4, 'vendredi' => 5, 'samedi' => 6, 'dimanche' => 7];
        if (strpos($s, ' apres-demain ') !== false || strpos($s, ' apres demain ') !== false) {
            $day = strtotime('+2 days', strtotime(date('Y-m-d', $now)));
        } elseif (strpos($s, ' demain ') !== false) {
            $day = strtotime('+1 day', strtotime(date('Y-m-d', $now)));
        } elseif (strpos($s, ' ce soir ') !== false || strpos($s, ' aujourd') !== false) {
            $day = strtotime(date('Y-m-d', $now));
        } elseif (preg_match('/\b(\d{1,2})\s*\/\s*(\d{1,2})\b/', $s, $m)) {
            $day = self::nextDate((int)$m[1], (int)$m[2], $now);
        } elseif (preg_match('/\b(\d{1,2})\s+(' . implode('|', array_keys($months)) . ')\b/', $s, $m)) {
            $day = self::nextDate((int)$m[1], $months[$m[2]], $now);
        } elseif (preg_match('/\b(?:le|du|au)\s+(\d{1,2})\b(?!\s*(?:h|:))/', $s, $m)) {
            $d = (int)$m[1];
            $t = strtotime(date('Y-m-', $now) . sprintf('%02d', $d));
            if ($t !== false && $t < strtotime(date('Y-m-d', $now))) {
                $t = strtotime('+1 month', $t);
            }
            $day = $t ?: null;
        } else {
            foreach ($days as $n => $num) {
                if (strpos($s, ' ' . $n . ' ') !== false) {
                    $diff = ($num - (int)date('N', $now) + 7) % 7;
                    $day = strtotime('+' . ($diff == 0 ? 7 : $diff) . ' days', strtotime(date('Y-m-d', $now)));
                    break;
                }
            }
        }
        if ($day === null) {
            return null;
        }
        return strtotime(date('Y-m-d', $day) . sprintf(' %02d:%02d', $hour, $min));
    }

    /** Minuscules sans accents, ponctuation en espaces (garde / et :) */
    private static function homeFold($t) {
        $t = mb_strtolower((string)$t);
        $t = strtr($t, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', '’' => ' ', "'" => ' ']);
        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9\/:-]+/', ' ', $t)));
    }

    private static function nextDate($d, $mo, $now) {
        if ($d < 1 || $d > 31 || $mo < 1 || $mo > 12) {
            return null;
        }
        $y = (int)date('Y', $now);
        $t = strtotime(sprintf('%04d-%02d-%02d', $y, $mo, $d));
        if ($t !== false && $t < strtotime(date('Y-m-d', $now))) {
            $t = strtotime(sprintf('%04d-%02d-%02d', $y + 1, $mo, $d));
        }
        return $t ?: null;
    }

    /** Texte de l'état pour l'IA */
    public static function homeText() {
        $m = self::homeMode();
        return 'État de la maison : ' . self::$HOME_STATES[$m['etat']]
            . (!empty($m['retour']) ? ', retour prévu ' . date('d/m à H:i', (int)$m['retour']) : '')
            . ($m['etat'] != 'normal' && !empty($m['raison']) ? ' (' . $m['raison'] . ')' : '');
    }

    /* ---------- Agent Énergie : tableau état × appareil ---------- */

    /** Noms des appareils que les règles actives de l'agent pilotent */
    public function pilotedDevices() {
        $out = [];
        foreach (array_merge($this->deviceRules(), $this->energyRules()) as $r) {
            if (!$r['on']) {
                continue;
            }
            preg_match_all('/#[^#]+#/', $r['alors'] . ' ' . $r['sinon'], $m);
            foreach ($m[0] as $ref) {
                $c = self::cmdFromConfig($ref);
                if (is_object($c) && $c->getType() == 'action') {
                    $eq = $c->getEqLogic();
                    $out[] = is_object($eq) ? $eq->getName() : $c->getName();
                }
            }
        }
        return array_values(array_unique($out));
    }

    /** Lignes de la grille : travail et repos (état Normal, selon le jour), absent, vacances */
    public static $GRID_ROWS = ['travail' => 'Travail', 'repos' => 'Repos', 'absent' => 'Absent', 'vacances' => 'Vacances'];

    /** Grille par défaut : chauffage et chauffe-eau quand tu vis là, surplus solaire toujours utilisé */
    const GRID_DEFAULT = [
        'travail' => ['ch' => 1, 'ce' => 1, 'sol' => 1], 'repos' => ['ch' => 1, 'ce' => 1, 'sol' => 1],
        'absent' => ['ch' => 0, 'ce' => 0, 'sol' => 1], 'vacances' => ['ch' => 0, 'ce' => 0, 'sol' => 1],
    ];

    /**
     * La grille (le « quand ») : ['relance' => h, 'rows' => [ligne => ['ch' => 0|1, 'temp' => °C|null, 'ce' => 0|1, 'sol' => 0|1]]].
     * Les appareils eux-mêmes (le « quoi ») sont réglés dans les cartes Chauffage et Chauffe-eau.
     */
    public function modeGrid() {
        $g = self::cfgArrayOf($this->getConfiguration('house_grid', ''));
        $out = ['relance' => isset($g['relance']) && is_numeric($g['relance']) ? max(0, (float)$g['relance']) : 3, 'rows' => []];
        foreach (self::GRID_DEFAULT as $k => $def) {
            $r = isset($g['rows'][$k]) && is_array($g['rows'][$k]) ? $g['rows'][$k] : $def;
            $out['rows'][$k] = ['ch' => !empty($r['ch']) ? 1 : 0, 'temp' => isset($r['temp']) && is_numeric($r['temp']) ? (float)$r['temp'] : null,
                'ce' => !empty($r['ce']) ? 1 : 0, 'sol' => !empty($r['sol']) ? 1 : 0];
        }
        return $out;
    }

    /** Ligne de la grille qui s'applique maintenant (en vacances, la relance prend la ligne du jour du retour) */
    public function gridRow() {
        $m = self::homeMode();
        if ($m['etat'] == 'absent') {
            return 'absent';
        }
        if ($m['etat'] == 'vacances') {
            if (self::homeHoursToReturn() > $this->modeGrid()['relance']) {
                return 'vacances';
            }
            return (int)date('N', (int)$m['retour']) <= 5 ? 'travail' : 'repos';
        }
        return $this->isWorkday() ? 'travail' : 'repos';
    }

    /**
     * Règles du chauffage et du chauffe-eau, écrites à partir des cartes (commandes, températures, seuils) et de la ligne de la grille.
     * Ce sont les seules qui touchent ces deux appareils. $add = fn(groupe, phrase, si, alors, sinon, extra) ; $missing = ce qui manque.
     */
    public function gridRules($add, &$missing) {
        $row = $this->gridRow();
        $r = $this->modeGrid()['rows'][$row];
        $label = self::$GRID_ROWS[$row];
        $full = 'batterie_pleine ET surplus >= ';
        // 🔥 chauffage
        if ($this->getConfiguration('en_has_heat', 0) == 1) {
            $run = $this->devRef('en_heat_run');
            $stop = $this->devRef('en_heat_stop');
            $cons = $this->devRef('en_heat_cons');
            $frost = $this->getConfiguration('en_heat_frost', '');
            $frost = is_numeric($frost) ? (float)$frost : null;
            $sw = $this->getConfiguration('en_heat_surplus', '');
            $sw = is_numeric($sw) && (float)$sw > 0 ? (int)$sw : null;
            if ($run === null && $cons === null) {
                $missing[] = 'Chauffage : choisis « Mettre en marche » ou la consigne';
            } else {
                $on = function ($t) use ($run, $cons) {
                    $a = $run !== null ? [$run] : [];
                    if ($cons !== null && $t !== null) {
                        $a[] = $cons . ' = ' . $t;
                    }
                    return implode(' ; ', $a);
                };
                // en dehors des moments chauffés : hors-gel si réglé (consigne), sinon arrêt
                $low = ($frost !== null && $cons !== null) ? $on($frost) : (string)$stop;
                $temp = $r['temp'] ?? $this->modeGrid()['rows']['travail']['temp'] ?? null;
                $when = 'present OU retour_proche OU (heure_prechauffage > 0 ET heure >= heure_prechauffage)';
                $lowTxt = ($frost !== null && $cons !== null) ? 'hors-gel ' . $frost . ' °C' : 'arrêté';
                if ($r['ch'] && $r['sol'] && $sw !== null) {
                    $add('Chauffage', $label . ' : chauffage' . ($temp !== null ? ' à ' . $temp . ' °C' : '') . ' quand tu es là, rentres bientôt, ou qu\'il y a plus de ' . $sw . ' W de surplus (batterie pleine) ; ' . $lowTxt . ' sinon.',
                        $when . ' OU (' . $full . $sw . ')', $on($temp), $low);
                } elseif ($r['ch']) {
                    $add('Chauffage', $label . ' : chauffage' . ($temp !== null ? ' à ' . $temp . ' °C' : '') . ' quand tu es là ou rentres bientôt ; ' . $lowTxt . ' sinon.', $when, $on($temp), $low);
                } elseif ($r['sol'] && $sw !== null) {
                    $add('Chauffage', $label . ' : chauffage seulement sur le surplus (plus de ' . $sw . ' W, batterie pleine, depuis 10 min) ; ' . $lowTxt . ' sinon.', $full . $sw, $on($temp), $low, ['duree' => 10]);
                } elseif ($low !== '') {
                    $add('Chauffage', $label . ' : chauffage ' . $lowTxt . '.', 'VRAI', $low);
                }
                if ($low === '' && !$r['ch']) {
                    $missing[] = 'Chauffage : choisis « Arrêter » ou un hors-gel avec la consigne';
                }
            }
        }
        // 🚿 chauffe-eau
        if ($this->getConfiguration('en_has_wh', 0) == 1) {
            $cmd = $this->devRef('en_wh_cmd');
            $won = $this->devRef('en_wh_on');
            $woff = $this->devRef('en_wh_off');
            if ($cmd === null && $won === null) {
                $missing[] = 'Chauffe-eau : choisis la consigne ou « Mettre en marche »';
            } else {
                $n = $this->enNum('en_wh_normal', 50);
                $b = $this->enNum('en_wh_boost', 60);
                $w = (int)$this->enNum('en_wh_surplus', 600);
                $at = function ($t) use ($cmd, $won) {
                    $a = $won !== null ? [$won] : [];
                    if ($cmd !== null) {
                        $a[] = $cmd . ' = ' . $t;
                    }
                    return implode(' ; ', $a);
                };
                $rest = $r['ce'] ? $at($n) : (string)$woff;
                $restTxt = $r['ce'] ? 'à ' . $n . ' °C' : 'arrêté';
                if ($r['sol']) {
                    // pas de va-et-vient : le chauffe-eau mange lui-même le surplus, on ne revient qu'à l'achat ou quand la batterie baisse
                    $add('Chauffe-eau', $label . ' : chauffe-eau à ' . $b . ' °C quand la batterie est pleine et qu\'on renvoie plus de ' . $w . ' W depuis 10 min ; ' . $restTxt . ' dès qu\'on achète plus de 200 W ou que la batterie passe sous 90 %.',
                        $full . $w, $at($b), '', ['duree' => 10]);
                    if ($rest !== '') {
                        $add('Chauffe-eau', $label . ' : chauffe-eau ' . $restTxt . ' le reste du temps.', 'achat > 200 OU soc < 90 OU NON batterie_pleine', $rest);
                    }
                } elseif ($rest !== '') {
                    $add('Chauffe-eau', $label . ' : chauffe-eau ' . $restTxt . '.', 'VRAI', $rest);
                } else {
                    $missing[] = 'Chauffe-eau : choisis « Arrêter » pour pouvoir le couper';
                }
            }
        }
    }

    /**
     * Ménage à l'enregistrement de l'agent Énergie :
     * - la 2.55 rangeait la grille dans « en_grid », la clé de la commande Réseau : on la déplace ;
     * - les règles libres qui touchent le chauffage ou le chauffe-eau (pilotés par la grille) sont désactivées.
     */
    public function gridCleanup() {
        $old = $this->getConfiguration('en_grid', '');
        if (is_array($old) || (is_string($old) && strpos(ltrim($old), '{') === 0)) {
            $g = self::cfgArrayOf($old);
            if (trim((string)$this->getConfiguration('house_grid', '')) === '' && !empty($g['rows'])) {
                $this->setConfiguration('house_grid', json_encode(['relance' => $g['relance'] ?? 3, 'rows' => $g['rows']]));
            }
            $this->setConfiguration('en_grid', '');
            log::add('ollamaAgent', 'warning', '[Énergie] ' . $this->getName() . ' : la commande Réseau a été effacée par la version 2.55, choisis-la de nouveau (carte Batterie / réseau).');
        }
        $keys = [];
        foreach (['en_has_heat' => ['en_heat_run', 'en_heat_stop', 'en_heat_cons'], 'en_has_wh' => ['en_wh_cmd', 'en_wh_on', 'en_wh_off']] as $has => $list) {
            if ($this->getConfiguration($has, 0) != 1) {
                continue;
            }
            foreach ($list as $k) {
                $c = $this->enCmd($k);
                if (is_object($c)) {
                    $keys[self::claimKey($c)] = 1;
                }
            }
        }
        if (empty($keys)) {
            return;
        }
        $rules = $this->energyRules();
        $changed = false;
        foreach ($rules as &$r) {
            if (!$r['on']) {
                continue;
            }
            preg_match_all('/#[^#]+#/', $r['alors'] . ' ' . $r['sinon'], $m);
            foreach ($m[0] as $ref) {
                $c = self::cmdFromConfig($ref);
                if (is_object($c) && $c->getType() == 'action' && isset($keys[self::claimKey($c)])) {
                    $r['on'] = 0;
                    $r['nom'] = '[remplacée par la grille] ' . $r['nom'];
                    $changed = true;
                    log::add('ollamaAgent', 'info', '[Énergie] Règle désactivée (appareil piloté par la grille) : ' . $r['nom']);
                    break;
                }
            }
        }
        unset($r);
        if ($changed) {
            $this->setEnergyRules($rules);
        }
    }
}
