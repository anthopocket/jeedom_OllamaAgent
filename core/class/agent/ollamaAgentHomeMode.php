<?php
/* État de la maison : une machine à états simple, la même pour tous les agents.
 *   Normal   : les règles habituelles.
 *   Absent   : une soirée ou une nuit dehors. Fin : vu au travail, rentré, ou heure de retour (secours : lendemain midi).
 *   Vacances : plusieurs jours, avec une date de retour. Fin : rentré (secours : 12 h après la date).
 * Les transitions sont fixes : l'IA ne décide rien, elle comprend seulement tes phrases (« je dors chez Charlotte »).
 * La position pose une question (zone de la maison quittée → vacances ? ; zone de nuit le soir → tu dors là-bas ?) :
 * rien ne change sans ton oui.
 * Effet : repas retirés puis remis si tu rentres plus tôt. L'agent Énergie garde sa marche à lui (présence, retour). */
trait ollamaAgentHomeMode {

    public static $_HOME_STATES = ['normal' => 'Normal', 'absent' => 'Absent', 'vacances' => 'Vacances'];

    public static function homeMode() {
        $m = self::cfgJson('home_mode', '{}') ?: [];
        if (!isset(self::$_HOME_STATES[$m['etat'] ?? '']) || self::homeMajordome() === null) { // sans Majordome : toujours Normal (pas d'état oublié)
            $m = ['etat' => 'normal'];
        }
        return $m;
    }

    private static function homeSave($m) {
        $was = self::homeMode()['etat'] ?? 'normal';
        self::cfgSave('home_mode', json_encode($m, JSON_UNESCAPED_UNICODE));
        if ($was !== $m['etat']) { // départ en vacances, retour… : ce qui avait été changé à la main reprend ses règles
            foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
                if ($eq->agentType() == 'energie') {
                    self::heldFree($eq->getId());
                }
            }
        }
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if ($eq->agentType() == 'majordome') {
                $eq->checkAndUpdateCmd('etat_maison', self::$_HOME_STATES[$m['etat']]);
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
        if (!isset(self::$_HOME_STATES[$etat])) {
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
        self::heatProgPublish(); // « Chauffage programmé » montre le retour de vacances
        $txt = '🏠 État de la maison : ' . self::$_HOME_STATES[$etat] . ($rt ? ', retour ' . date('d/m à H:i', $rt) : ($etat == 'vacances' ? ' (dis-moi la date de retour)' : ''))
            . '. ' . ($etat == 'absent' ? 'Retour en Normal dès que tu es vu au travail ou que tu rentres.' : 'Retour en Normal quand tu rentres.')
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
            if ($present === false && (empty($m['parti']) || !empty($m['vu']))) {
                $m['parti'] = 1; // le retour ne compte qu'après un départ
                unset($m['vu']);
                self::homeSave($m);
            }
            $why = '';
            if ($m['etat'] == 'absent' && self::homeAtWork() === true) {
                $why = 'tu es au travail';
            } elseif (!empty($m['parti']) && $present === true) {
                // rentré depuis 10 min (un trou de géolocalisation ne finit pas les vacances)
                if (empty($m['vu'])) {
                    $m['vu'] = $now;
                    self::homeSave($m);
                } elseif ($now - (int)$m['vu'] >= 600) {
                    $why = 'tu es rentré';
                }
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
        // question sans réponse (tu conduis…) : relance au bout de 30 min, puis 1 h, pas plus
        $pend = self::cfgJson('home_ask', '') ?: null;
        if (is_array($pend) && !empty($pend['q']) && (int)($pend['n'] ?? 0) < 2 && $now - (int)($pend['last'] ?? $pend['ts']) >= 1800) {
            $pend['n'] = (int)($pend['n'] ?? 0) + 1;
            $pend['last'] = $now;
            self::cfgSave('home_ask', json_encode($pend));
            self::homeJournal('Relance ' . $pend['n'] . ' : ' . $pend['q']);
            self::homeTell('🔁 ' . $pend['q']);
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
            self::cfgSave('home_ask', json_encode(['etat' => $ask['etat'], 'ts' => $now, 'q' => $ask['q']]));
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
        // « je pars en vacances (jusqu'au 2 janvier) », « je rentre de vacances » : dit par toi, sans IA
        $said = self::homeSaid($text, $now);
        if ($said !== null) {
            return $said;
        }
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
                $ask['q'] = '📅 Tu rentres quand ? (ex. jeudi 18h, le 22 à 14h)';
                $ask['n'] = 0;
                unset($ask['last']);
                self::cfgSave('home_ask', json_encode($ask));
                return 'Tu rentres quand ? (ex. jeudi 18h, le 22 à 14h)';
            }
            return self::homeSet('vacances', $rt, 'toi', 'zone quittée', $now);
        }
        return self::homeSet('absent', $rest !== '' ? (self::frenchDate($rest, $now) ?? null) : null, 'toi', 'nuit dehors', $now);
    }

    private static function homeSaid($text, $now) {
        $f = ' ' . self::homeFold(preg_replace('/^\s*@\S+\s*/u', '', (string)$text)) . ' ';
        if (strpos($f, '?') !== false || preg_match('/^ (quand|est ce|suis je|on est|c est) /', $f)) {
            return null;
        }
        if (preg_match('/ (je rentre|on rentre|retour|rentre|rentres|de retour|fini|fin) (de |des |les )?vacances /', $f)) {
            self::cfgSave('home_ask', '');
            return self::homeSet('normal', null, 'toi', 'retour de vacances', $now);
        }
        if (!preg_match('/ (je pars|on part|je suis|on est|nous sommes|je serai|on sera|depart|parti|partis|je m en vais|on s en va) en vacances /', $f)) {
            return null;
        }
        $rt = preg_match('/ (jusqu (?:au|a|a la|en)?|retour|je rentre|on rentre|je reviens|on revient|rentre|reviens) (.+)$/', $f, $m) ? self::frenchDate($m[2], $now) : null;
        if ($rt !== null && $rt > $now) {
            self::cfgSave('home_ask', '');
            return self::homeSet('vacances', $rt, 'toi', 'dit par message', $now);
        }
        // pas de date : vacances tout de suite, et la question du retour (la réponse « le 2 janvier 18h » est comprise sans IA)
        $txt = str_replace(' (dis-moi la date de retour)', '', self::homeSet('vacances', null, 'toi', 'dit par message', $now));
        self::cfgSave('home_ask', json_encode(['etat' => 'vacances', 'attend_date' => 1, 'ts' => $now]));
        return $txt . "\n❓ Tu rentres quand ? (ex. « le 2 janvier 18h », « dimanche soir »)";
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
    /** « dans 20 min », « dans 1h30 », « à 22h30 », « vers 19h » dans un texte replié ; une heure passée de plus de $past s = demain */
    public static function spokenTime($s, $now, $past) {
        if (preg_match('/ dans (\d{1,3}) ?(min|mn|minutes?) /', $s, $m)) {
            return $now + (int)$m[1] * 60;
        }
        if (preg_match('/ dans (\d{1,2}) ?h(?:eures?)? ?(\d{2})? /', $s, $m)) {
            return $now + (int)$m[1] * 3600 + (int)($m[2] ?? 0) * 60;
        }
        if (preg_match('/ (?:a|vers|pour) (\d{1,2}) ?(?:h|heures?|:) ?(\d{2})? /', $s, $m) && (int)$m[1] < 24) {
            $t = strtotime(sprintf('%s %02d:%02d', date('Y-m-d', $now), (int)$m[1], (int)($m[2] ?? 0)));
            return $t < $now - $past ? $t + 86400 : $t; // « à 7h » dit le soir : demain matin
        }
        return null;
    }

    /**
     * « je rentre à 22h30 », « j'arrive dans 20 min », « je serai là vers 19h » : heure de retour pour ce soir, sans IA.
     * Retourne la réponse courte, ou null si le message n'est pas ça (ou s'il n'y a pas d'agent Énergie).
     */
    public static function returnAnswer($text, $now = null) {
        $now = $now ?? time();
        $s = ' ' . self::homeFold(preg_replace('/^\s*@\S+\s*/u', '', (string)$text)) . ' ';
        if (!preg_match('/^ (je |j )?(rentre|rentrerai|serai la|serai a la maison|serai rentre|arrive|arriverai|suis la|suis a la maison)\b/', $s)) {
            return null;
        }
        $t = self::spokenTime($s, $now, 3600);
        if ($t === null) {
            return null;
        }
        $agents = array_filter(eqLogic::byType('ollamaAgent', true), function ($e) {
            return $e->agentType() == 'energie';
        });
        if (empty($agents)) {
            return null;
        }
        config::save('en_return_once', $t, 'ollamaAgent');
        $hm = self::homeMode();
        if ($hm['etat'] == 'absent') { // « dehors cette nuit » mais finalement je rentre
            self::homeEnd('tu rentres à ' . date('H\hi', $t), $now);
        }
        return '👍 Retour à ' . date('H\hi', $t) . ' noté.';
    }

    /**
     * « allume le chauffage », « éteins la PAC » : comme le bouton, sans IA. L'agent Énergie n'y retouche plus
     * jusqu'au prochain changement (départ, retour, surplus). Retourne la réponse courte, ou null.
     */
    /** Demandes programmées, triées : [['t' => …, 'on' => 0|1], …] (l'ancien format à une seule demande est repris) */
    private static function heatProgList() {
        $p = self::cfgJson('en_heat_at', '');
        if (!is_array($p) || empty($p)) {
            return [];
        }
        if (isset($p['t'])) {
            $p = [$p];
        }
        $p = array_values(array_filter($p, function ($x) {
            return is_array($x) && !empty($x['t']);
        }));
        usort($p, function ($a, $b) {
            return (int)$a['t'] - (int)$b['t'];
        });
        return $p;
    }

    private static function heatProgSave($list) {
        if (empty($list)) {
            config::remove('en_heat_at', 'ollamaAgent');
        } else {
            self::cfgSave('en_heat_at', json_encode(array_values($list)));
        }
        self::heatProgPublish();
    }

    /** Heure où lancer : « allume à 6h » = chaud à 6h, la chauffe part avant selon le calcul (comme pour le retour du travail) */
    private static function heatProgStart($x) {
        $t = (int)$x['t'];
        if (empty($x['on'])) {
            return $t;
        }
        foreach (eqLogic::byType('ollamaAgent', true) as $e) {
            if ($e->agentType() == 'energie' && $e->getConfiguration('en_has_heat', 0)) {
                $min = $e->heatLeadFor($t);
                return $min === null ? $t : $t - $min * 60;
            }
        }
        return $t;
    }

    private static function heatProgLabel($x, $now) {
        $t = (int)$x['t'];
        $day = date('Y-m-d', $t) === date('Y-m-d', $now) ? 'aujourd\'hui' : (date('Y-m-d', $t) === date('Y-m-d', $now + 86400) ? 'demain' : 'le ' . date('d/m', $t));
        return (!empty($x['on']) ? 'Chaud ' : 'Éteint ') . $day . ' à ' . date('H\hi', $t);
    }

    /** « Allumé demain à 05h00 ; Éteint demain à 08h00 » ou « — » : les demandes programmées, visibles dans Jeedom */
    public static function heatProgText($now = null) {
        $now = $now ?? time();
        $l = array_map(function ($x) use ($now) {
            return self::heatProgLabel($x, $now);
        }, self::heatProgList());
        return empty($l) ? '—' : implode(' ; ', $l);
    }

    /** Affiché dans « Chauffage programmé » : tes demandes, et le retour de vacances (chaud à l'heure du retour) */
    public static function heatProgDisplay($now = null) {
        $now = $now ?? time();
        $txt = self::heatProgText($now);
        $hm = self::homeMode();
        if ($hm['etat'] == 'vacances') {
            $jours = ['', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
            $vac = !empty($hm['retour'])
                ? '🏖️ Retour de vacances : chaud ' . $jours[(int)date('N', (int)$hm['retour'])] . ' ' . date('d/m à H\hi', (int)$hm['retour'])
                : '🏖️ Vacances : pas de chauffage (date de retour inconnue)';
            $txt = $txt === '—' ? $vac : $txt . ' ; ' . $vac;
        }
        return $txt;
    }

    public static function heatProgPublish() {
        foreach (eqLogic::byType('ollamaAgent', true) as $e) {
            if ($e->agentType() == 'energie' && is_object($e->getCmd('info', 'en_chauffage_prog'))) {
                $e->checkAndUpdateCmd('en_chauffage_prog', self::heatProgDisplay());
            }
        }
    }

    public static function heatAnswer($text) {
        $s = ' ' . self::homeFold(preg_replace('/^\s*@\S+\s*/u', '', (string)$text)) . ' ';
        // « annule le chauffage programmé » : une seule → annulée ; plusieurs → je les liste et je demande laquelle
        // « annule le chauffage de 8h » → celle-là ; « annule tout le chauffage » → toutes
        if (preg_match('/^ (?:tu peux |peux tu )?(annul\w*|supprim\w*|oubli\w*) /', $s) && preg_match('/ (chauffage|pac) /', $s)) {
            $list = self::heatProgList();
            if (empty($list)) {
                return '🤷 Aucun chauffage programmé.';
            }
            $now = time();
            if (preg_match('/ (?:de |a )?(\d{1,2}) ?h ?(\d{2})? /', $s, $m)) {
                $hm = sprintf('%02d%02d', $m[1], $m[2] ?? 0);
                $keep = array_filter($list, function ($x) use ($hm) {
                    return date('Hi', (int)$x['t']) !== $hm;
                });
                if (count($keep) === count($list)) {
                    return '🤷 Rien de programmé à ' . sprintf('%02dh%02d', $m[1], $m[2] ?? 0) . '. Programmé : ' . self::heatProgText($now) . '.';
                }
                self::heatProgSave($keep);
                return '👍 Annulé. ' . (empty($keep) ? 'Plus rien de programmé.' : 'Reste : ' . self::heatProgText($now) . '.');
            }
            if (count($list) === 1 || preg_match('/ (tout|tous|toutes) /', $s)) {
                self::heatProgSave([]);
                return '👍 Chauffage programmé annulé' . (count($list) > 1 ? ' (' . count($list) . ' demandes)' : '') . '.';
            }
            $n = 0;
            $lines = array_map(function ($x) use ($now, &$n) {
                return (++$n) . '. ' . self::heatProgLabel($x, $now);
            }, $list);
            return "❓ Lequel ?\n" . implode("\n", $lines) . "\nRéponds par exemple « annule le chauffage de " . date('G\h', (int)$list[0]['t']) . " », ou « annule tout le chauffage ».";
        }
        // « à quelle heure la maison sera chaude ? » : calculé, sans IA (et surtout sans rien allumer)
        if (preg_match('/ (quand|quel\w* heure|a quel\w*|vers quel\w*|dans combien) /', $s) && preg_match('/ (chaud\w*|consigne|temperature|chauffe\w*) /', $s)
            && !preg_match('/ (chauffe\W?eau|ballon|eau chaude|ce) /u', $s)) { // le chauffe-eau : pas le chauffage
            foreach (eqLogic::byType('ollamaAgent', true) as $e) {
                if ($e->agentType() == 'energie' && $e->getConfiguration('en_has_heat', 0)) {
                    return $e->heatWhenText();
                }
            }
            return null;
        }
        // « que l'on soit à la consigne à 22h30 », « je veux qu'il fasse chaud à 6h », « chaud pour 18h » : maison chaude à cette heure
        $warm = (bool)preg_match('/ (consigne|chaud|au chaud|temperature) (?:a |pour |vers |des )(?:\d{1,2} ?h|midi|minuit)/', $s)
            && !preg_match('/\?|^ (quand|est ce|combien|pourquoi|quelle?) /', $s . (string)$text);
        // fautes de frappe tolérées : « eteints », « allumes », « arret »…
        if (!$warm && !preg_match('/^ (?:tu peux |peux tu |stp |svp )?(r?allum\w*|r?e?lanc\w*|demarr\w*|redemarr\w*|r?e?mets? en marche|remets?|etein\w*|eteind\w*|coup\w*|arret\w*|stop\w*) (?:le |la |du )?(chauffage|pac)\b/', $s, $m)) {
            return null;
        }
        $on = $warm || (bool)preg_match('/^(r?allum|r?e?lanc|demarr|redemarr|r?e?mets? en marche|remets?$)/', $m[1]);
        $now = time();
        $t = self::spokenTime($s, $now, 300);
        if ($t !== null && strpos($s, ' demain ') !== false && date('Y-m-d', $t) === date('Y-m-d', $now)) {
            $t += 86400; // « demain à 15h » dit le matin : c'est bien demain
        }
        if ($t !== null && $t > $now + 60) { // « lance le chauffage à 22h30 » : plus tard, pas tout de suite
            if (!self::heatPiloted()) {
                return null;
            }
            // plusieurs demandes possibles ; à la même heure, la nouvelle remplace l'ancienne
            $list = array_filter(self::heatProgList(), function ($x) use ($t) {
                return date('Y-m-d H:i', (int)$x['t']) !== date('Y-m-d H:i', $t);
            });
            $item = ['t' => $t, 'on' => $on ? 1 : 0];
            $list[] = $item;
            self::heatProgSave($list);
            $day = date('Y-m-d', $t) === date('Y-m-d', $now) ? '' : (date('Y-m-d', $t) === date('Y-m-d', $now + 86400) ? 'demain ' : 'le ' . date('d/m', $t) . ' ');
            if (!$on) {
                return '⏰ Chauffage éteint ' . $day . 'à ' . date('H\hi', $t) . '.';
            }
            $start = self::heatProgStart($item);
            return '⏰ Maison chaude ' . $day . 'à ' . date('H\hi', $t) . ($start < $t ? ' : chauffe lancée vers ' . date('H\hi', $start) . ' selon la température (recalculé en temps réel).' : '.');
        }
        return self::heatSet($on);
    }

    /** Chaque minute : chauffage programmé par message (« lance le chauffage à 22h30 ») */
    public static function heatTick($now = null) {
        $now = $now ?? time();
        $list = self::heatProgList();
        $due = [];
        $keep = [];
        foreach ($list as $x) {
            if ($now >= self::heatProgStart($x)) {
                $due[] = $x;
            } else {
                $keep[] = $x;
            }
        }
        if (empty($due)) {
            return;
        }
        self::heatProgSave($keep);
        $last = end($due); // plusieurs en retard (démon arrêté) : seule la dernière compte
        if ($now - (int)$last['t'] > 3600) {
            return; // démon ou Jeedom arrêté longtemps : trop tard
        }
        $r = self::heatSet(!empty($last['on']));
        if ($r !== null) {
            self::homeTell($r);
        }
    }

    /** Chauffage marche ou arrêt, comme le bouton : l'état est vérifié d'abord. Réponse courte, ou null sans chauffage piloté. */
    public static function heatSet($on) {
        foreach (eqLogic::byType('ollamaAgent', true) as $e) {
            if ($e->agentType() != 'energie' || !$e->getConfiguration('en_has_heat', 0)) {
                continue;
            }
            $cmd = cmd::byId(trim((string)$e->getConfiguration($on ? 'en_heat_run' : 'en_heat_stop', ''), '#'));
            if (!is_object($cmd)) {
                return null;
            }
            $t = self::targetState($cmd);
            if ($t !== null && (ollamaAgentRules::truthy($t[0]->execCmd()) ? 1 : 0) === $t[1]) {
                return $on ? '🔥 Le chauffage est déjà en marche.' : '❄️ Le chauffage est déjà arrêté.';
            }
            $cmd->execCmd();
            $hk = 'en_held_' . $e->getId();
            $held = self::cfgJson($hk, '{}') ?: [];
            $held[self::claimKey($cmd)] = 'main|*'; // comme à la main, quelle que soit la règle qui pilote
            self::cfgSave($hk, json_encode($held));
            $e->_oaQuiet = true; // une seule réponse : pas de 🧪 du journal en plus
            $e->journal('Énergie : chauffage ' . ($on ? 'allumé' : 'éteint') . ' par message ; plus de pilotage jusqu\'au prochain changement.');
            $e->_oaQuiet = false;
            return $on ? '👍 Chauffage allumé.' : '👍 Chauffage éteint. Il reste arrêté jusqu\'à ton prochain départ ou retour.';
        }
        return null;
    }

    /** Le chauffage piloté par l'agent Énergie tourne en ce moment (lecture seule) */
    public static function heatRunning() {
        foreach (eqLogic::byType('ollamaAgent', true) as $e) {
            if ($e->agentType() != 'energie' || !$e->getConfiguration('en_has_heat', 0)) {
                continue;
            }
            $cmd = cmd::byId(trim((string)$e->getConfiguration('en_heat_run', ''), '#'));
            $t = is_object($cmd) ? self::targetState($cmd) : null;
            return $t !== null && (ollamaAgentRules::truthy($t[0]->execCmd()) ? 1 : 0) === $t[1];
        }
        return false;
    }

    /** Un agent Énergie actif pilote le chauffage (carte cochée) */
    public static function heatPiloted() {
        foreach (eqLogic::byType('ollamaAgent', true) as $e) {
            if ($e->agentType() == 'energie' && $e->getConfiguration('en_has_heat', 0) && trim((string)$e->getConfiguration('en_heat_run', '')) !== '') {
                return true;
            }
        }
        return false;
    }

    /** Heure de retour donnée pour aujourd'hui (« je rentre à 22h30 »), encore valable */
    public static function returnOnce($now = null) {
        $now = $now ?? time();
        $t = (int)config::byKey('en_return_once', 'ollamaAgent', 0);
        return ($t > 0 && $now <= $t + 3 * 3600) ? $t : null;
    }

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
        return 'État de la maison : ' . self::$_HOME_STATES[$m['etat']]
            . (!empty($m['retour']) ? ', retour prévu ' . date('d/m à H:i', (int)$m['retour']) : '')
            . ($m['etat'] != 'normal' && !empty($m['raison']) ? ' (' . $m['raison'] . ')' : '');
    }

    /* ---------- Pour le Majordome : ce que l'agent Énergie pilote ---------- */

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

    /**
     * La 2.55 rangeait sa grille sous « en_grid », la clé de la commande Réseau : on la retire
     * (la commande Réseau est alors à choisir de nouveau).
     */
    public function gridCleanup() {
        $old = $this->getConfiguration('en_grid', '');
        if (is_array($old) || (is_string($old) && strpos(ltrim($old), '{') === 0)) {
            $this->setConfiguration('en_grid', '');
            log::add('ollamaAgent', 'warning', '[Énergie] ' . $this->getName() . ' : la commande Réseau a été effacée par la version 2.55, choisis-la de nouveau (carte Batterie / réseau).');
        }
        // la 2.56 désactivait les règles qui touchaient le chauffage ou le chauffe-eau : on les remet comme avant
        $rules = $this->energyRules();
        $changed = false;
        foreach ($rules as &$r) {
            if (strpos($r['nom'], '[remplacée par la grille] ') === 0) {
                $r['nom'] = substr($r['nom'], strlen('[remplacée par la grille] '));
                $r['on'] = 1;
                $changed = true;
            }
        }
        unset($r);
        if ($changed) {
            $this->setEnergyRules($rules);
            log::add('ollamaAgent', 'info', '[Énergie] ' . $this->getName() . ' : règles désactivées par la grille (2.56) réactivées.');
        }
    }
}
