<?php
/* Agent Robot (aspirateur Roborock) : ménage les jours de travail aux créneaux choisis,
 * un message seulement s'il y a un souci, et quelques ordres par message (sans IA). */

trait ollamaAgentRobot {

    /** Alertes : logicalId de l'info binaire => texte (envoyé une fois quand ça passe à 1) */
    const ROBOT_ALERTS = [
        'clear_water_empty' => 'réservoir d\'eau propre vide',
        'dirty_water_full' => 'bac d\'eau sale plein (ou absent)',
        'dust_bag_alert' => 'sac à poussière absent',
    ];

    /** Pièces d'usure : logicalId (%) => nom */
    const ROBOT_WEAR = [
        'main_brush_pct' => 'brosse principale',
        'side_brush_pct' => 'brosse latérale',
        'filter_pct' => 'filtre',
        'moproller_pct' => 'rouleau de serpillière',
        'sensor_pct' => 'capteurs (à nettoyer)',
    ];

    private static function rbTime() {
        $t = (int)config::byKey('en_test_now', 'ollamaAgent', 0); // heure simulée des tests
        return $t > 0 ? $t : time();
    }

    /** L'équipement aspirateur choisi dans l'agent */
    public function robotEq() {
        $eq = eqLogic::byId((int)$this->getConfiguration('rb_eq', 0));
        return is_object($eq) && $eq->getIsEnable() ? $eq : null;
    }

    private static function robotVal($eq, $lid) {
        $c = $eq->getCmd('info', $lid);
        return is_object($c) ? $c->execCmd() : null;
    }

    /** Créneaux : une ligne « 10:00 Routine: Balayage intensif » ou « 13:00 vac_and_mop » → [['t' => 1000, 'hm' => '10:00', 'do' => '…']] */
    public function robotSlots() {
        $out = [];
        $raw = trim((string)$this->getConfiguration('rb_slots', ''));
        if ($raw === '') {
            $raw = "10:00 Routine: Balayage intensif\n13:00 vac_and_mop"; // case laissée vide : les créneaux de ton ancien scénario
        }
        foreach (preg_split('/\r?\n/', $raw) as $l) {
            if (preg_match('/^\s*(\d{1,2})[:h](\d{2})\s+(.+?)\s*$/u', $l, $m)) {
                $out[] = ['t' => (int)$m[1] * 100 + (int)$m[2], 'hm' => sprintf('%02d:%02d', $m[1], $m[2]), 'do' => $m[3]];
            }
        }
        return $out;
    }

    /** Jour de travail : même calcul que l'agent Énergie (zones « travail… », plugin Réveil, week-end) */
    private static function robotWorkday() {
        foreach (eqLogic::byType('ollamaAgent', true) as $e) {
            if ($e->agentType() == 'energie') {
                return $e->isWorkday();
            }
        }
        if ((int)date('N', self::rbTime()) > 5) {
            return false;
        }
        $r = self::wakeDayOff(date('Y-m-d', self::rbTime()));
        return $r === null ? true : !$r;
    }

    /** À la maison maintenant ? (présence de l'agent Énergie) ; null si on ne sait pas */
    private static function robotHome() {
        foreach (eqLogic::byType('ollamaAgent', true) as $e) {
            if ($e->agentType() == 'energie' && trim((string)$e->getConfiguration('en_presence', '')) !== '') {
                return $e->isPresent();
            }
        }
        return null;
    }

    /** Pourquoi on ne lance pas maintenant (null = on peut) */
    public function robotBlocked() {
        $eq = $this->robotEq();
        if ($eq === null) {
            return 'aspirateur non choisi';
        }
        if (self::robotVal($eq, 'online') !== null && !ollamaAgentRules::truthy(self::robotVal($eq, 'online'))) {
            return 'aspirateur hors ligne';
        }
        if (ollamaAgentRules::truthy(self::robotVal($eq, 'is_cleaning'))) {
            return 'déjà en nettoyage';
        }
        if (ollamaAgentRules::truthy(self::robotVal($eq, 'vacuum_has_error')) || ollamaAgentRules::truthy(self::robotVal($eq, 'dock_has_error'))) {
            return 'en erreur';
        }
        if ($this->getConfiguration('rb_work', 1) == 1) {
            if (!self::robotWorkday()) {
                return 'jour de repos';
            }
            if ((string)config::byKey('rb_work_seen', 'ollamaAgent', '') !== date('Y-m-d', self::rbTime()) && !self::inWorkZone()) {
                return 'pas encore passé au travail aujourd\'hui';
            }
        }
        if ($this->getConfiguration('rb_not_home', 1) == 1 && self::robotHome() === true) {
            return 'tu es à la maison';
        }
        return null;
    }

    /** Lance une action : nom d'une commande de l'aspirateur (« Routine: Balayage intensif », « Demarrer »), sinon un type de nettoyage puis Démarrer */
    public function robotDo($what) {
        $eq = $this->robotEq();
        if ($eq === null) {
            return false;
        }
        $fold = function ($s) {
            return self::homeFold($s);
        };
        foreach ($eq->getCmd('action') as $c) {
            if ($fold($c->getName()) === $fold($what) || $c->getLogicalId() === $what) {
                $c->execCmd();
                return true;
            }
        }
        $type = $eq->getCmd('action', 'set_clean_type');
        $start = $eq->getCmd('action', 'start');
        if (!is_object($type) || !is_object($start)) {
            return false;
        }
        $type->execCmd(['select' => $what]);
        if (!defined('OA_TESTS')) {
            sleep(5); // le robot prend le type avant de démarrer
        }
        $start->execCmd();
        return true;
    }

    /** Chaque minute : créneaux du jour et alertes */
    public static function robotTick() {
        if (self::inWorkZone()) {
            config::save('rb_work_seen', date('Y-m-d', self::rbTime()), 'ollamaAgent');
        }
        foreach (eqLogic::byType('ollamaAgent', true) as $a) {
            if ($a->agentType() != 'robot' || $a->robotEq() === null) {
                continue;
            }
            $a->robotSlotsTick();
            $a->robotAlertsTick();
        }
    }

    /** Un créneau se lance une fois par jour, entre son heure et 30 min après (si tu es rentré déjeuner, il attend que tu repartes) */
    public function robotSlotsTick() {
        $ts = self::rbTime();
        $now = (int)date('Gi', $ts);
        $key = 'rb_done_' . $this->getId();
        $done = self::cfgJson($key, '{}') ?: [];
        if (($done['d'] ?? '') !== date('Y-m-d', $ts)) {
            $done = ['d' => date('Y-m-d', $ts), 's' => []];
        }
        foreach ($this->robotSlots() as $s) {
            $end = (int)date('Gi', strtotime(date('Y-m-d', $ts) . ' ' . $s['hm']) + 1800);
            if ($now < $s['t'] || $now > $end || in_array($s['hm'], $done['s'], true)) {
                continue;
            }
            $why = $this->robotBlocked();
            if ($why !== null) {
                if ($now == $s['t']) {
                    log::add('ollamaAgent', 'info', '[Robot] ' . $s['hm'] . ' : pas lancé (' . $why . ')');
                }
                continue;
            }
            if ($this->robotDo($s['do'])) {
                $done['s'][] = $s['hm'];
                self::cfgSave($key, json_encode($done));
                log::add('ollamaAgent', 'info', '[Robot] ' . $s['hm'] . ' : ' . $s['do'] . ' lancé');
                $this->journal('Ménage de ' . $s['hm'] . ' lancé : ' . $s['do']);
            } else {
                log::add('ollamaAgent', 'warning', '[Robot] ' . $s['hm'] . ' : action inconnue « ' . $s['do'] . ' »');
            }
            break; // un seul lancement par passage
        }
    }

    /** Un message par souci, au moment où il apparaît ; rien quand il disparaît */
    public function robotAlertsTick() {
        if ($this->getConfiguration('rb_alerts', 1) != 1) {
            return;
        }
        $eq = $this->robotEq();
        $key = 'rb_al_' . $this->getId();
        $prev = self::cfgJson($key, '{}') ?: [];
        $cur = [];
        $msgs = [];
        foreach (['vacuum' => 'robot', 'dock' => 'base'] as $p => $who) {
            if (ollamaAgentRules::truthy(self::robotVal($eq, $p . '_has_error'))) {
                $label = trim((string)self::robotVal($eq, $p . '_error_label'));
                $cur[$p . '_error'] = $label;
                if (($prev[$p . '_error'] ?? null) !== $label) {
                    $msgs[] = 'erreur ' . $who . ($label !== '' ? ' : ' . $label : '');
                }
            }
        }
        foreach (self::ROBOT_ALERTS as $lid => $txt) {
            if (ollamaAgentRules::truthy(self::robotVal($eq, $lid))) {
                $cur[$lid] = 1;
                if (!isset($prev[$lid])) {
                    $msgs[] = $txt;
                }
            }
        }
        $wear = (int)$this->getConfiguration('rb_wear', 10);
        foreach (self::ROBOT_WEAR as $lid => $txt) {
            $v = self::robotVal($eq, $lid);
            if ($v !== null && $v !== '' && is_numeric($v) && (float)$v <= $wear) {
                $cur[$lid] = 1;
                if (!isset($prev[$lid])) {
                    $msgs[] = $txt . ' à ' . round((float)$v) . ' % (à changer bientôt)';
                }
            }
        }
        $first = empty($prev); // premier passage : on note l'état sans rien envoyer (pas de rafale à l'installation)
        $cur['_init'] = 1;
        if ($cur != $prev) {
            self::cfgSave($key, json_encode($cur));
        }
        if (!$first && !empty($msgs)) {
            $this->sendToUser('🤖 ' . $eq->getName() . ' : ' . implode(', ', $msgs) . '.');
        }
    }

    /** État réel en une ligne (réponse « il en est où ? » et dossier de l'IA) */
    public function robotNow() {
        $eq = $this->robotEq();
        if ($eq === null) {
            return '';
        }
        $v = function ($lid) use ($eq) {
            return self::robotVal($eq, $lid);
        };
        $bat = $v('battery');
        $l = [];
        if (ollamaAgentRules::truthy($v('vacuum_has_error'))) {
            $l[] = 'en erreur : ' . $v('vacuum_error_label');
        } elseif (ollamaAgentRules::truthy($v('is_cleaning'))) {
            $l[] = 'en nettoyage' . (is_numeric($v('cleaning_progress')) ? ', ' . round((float)$v('cleaning_progress')) . ' %' : '') . (trim((string)$v('current_room')) !== '' ? ', ' . $v('current_room') : '');
        } elseif (ollamaAgentRules::truthy($v('in_returning'))) {
            $l[] = 'rentre à sa base';
        } elseif (ollamaAgentRules::truthy($v('is_paused'))) {
            $l[] = 'en pause';
        } else {
            $l[] = trim((string)$v('status')) !== '' ? mb_strtolower((string)$v('status')) : 'à l\'arrêt';
        }
        if (is_numeric($bat)) {
            $l[] = 'batterie ' . round((float)$bat) . ' %';
        }
        if (trim((string)$v('last_clean_end')) !== '') {
            $l[] = 'dernier ménage fini ' . $v('last_clean_end') . (ollamaAgentRules::truthy($v('last_clean_complete')) ? '' : ' (pas complet)');
        }
        return implode(', ', $l);
    }

    /** Ordres par message, sans IA : lance, arrête, rentre à la base, passe dans la cuisine, il en est où ?
     * Plusieurs robots : celui qu'on nomme (nom de l'agent ou de l'aspirateur), sinon tous ; une pièce sans nom de robot → on demande lequel. */
    public static function robotAnswer($text) {
        $agents = [];
        foreach (eqLogic::byType('ollamaAgent', true) as $e) {
            if ($e->agentType() == 'robot' && $e->robotEq() !== null) {
                $agents[] = $e;
            }
        }
        if (empty($agents)) {
            return null;
        }
        $raw = (string)$text;
        $at = '';
        if (preg_match('/^\s*@(\S+)\s*/u', $raw, $m)) {
            $at = self::homeFold($m[1]);
            $raw = substr($raw, strlen($m[0]));
        }
        $s = ' ' . str_replace('-', ' ', self::homeFold($raw)) . ' ';
        // robot nommé : « @robot-etage », « le roborock », « l'aspirateur du haut » (un mot du nom de l'agent ou de l'aspirateur, hors mots communs)
        $common = ['robot', 'aspirateur', 'aspi', 'agent', 'menage', 'le', 'la', 'du', 'de'];
        $picked = [];
        foreach ($agents as $e) {
            $words = array_diff(array_filter(explode(' ', self::homeFold($e->getName() . ' ' . $e->robotEq()->getName()))), $common);
            foreach ($words as $w) {
                if (strlen($w) >= 3 && (strpos(' ' . $at . ' ', $w) !== false || strpos($s, ' ' . $w . ' ') !== false)) {
                    $picked[$e->getId()] = $e;
                }
            }
        }
        $named = !empty($picked) || in_array($at, ['robot', 'robots', 'aspirateur', 'aspi', 'roborock'], true);
        if (!$named && !preg_match('/ (robots?|aspi\w*|roborock) /', $s)) {
            return null;
        }
        $targets = !empty($picked) ? array_values($picked) : $agents;
        $many = count($targets) > 1;
        $who = function ($e) use ($many) {
            return $many ? $e->robotEq()->getName() . ' : ' : '';
        };
        $q = strpos((string)$text, '?') !== false || preg_match('/^ (est ce|quand|combien|quel\w*|ou |comment|pourquoi|il reste) /', $s);
        $set = function ($lid, $opt, $ok) use ($targets, $who) {
            $l = [];
            foreach ($targets as $e) {
                $c = $e->robotEq()->getCmd('action', $lid);
                if (!is_object($c)) {
                    $l[] = '🤷 ' . $who($e) . 'commande « ' . $lid . ' » absente sur cet aspirateur.';
                    continue;
                }
                $c->execCmd($opt);
                $l[] = '👍 ' . ($who($e) !== '' ? $who($e) . $ok : mb_strtoupper(mb_substr($ok, 0, 1)) . mb_substr($ok, 1));
            }
            return implode("\n", $l);
        };
        $read = function ($lid) use ($targets) {
            return self::robotVal($targets[0]->robotEq(), $lid);
        };
        // ---- pièces d'usure, base, dernier ménage : réponses lues sur le robot ----
        if (preg_match('/ (brosse\w*|filtre\w*|consommable\w*|usure|entretien|pieces? a changer|capteurs?) /', $s) && !preg_match('/ (reset|remets? a zero|remise a zero|j ai change|change) /', $s)) {
            $l = [];
            foreach (self::ROBOT_WEAR as $lid => $name) {
                $v = $read($lid);
                if (is_numeric($v)) {
                    $l[] = $name . ' ' . round((float)$v) . ' %';
                }
            }
            return empty($l) ? '🤷 Usure des pièces non lue sur le robot.' : '🔧 Reste : ' . implode(', ', $l) . '.';
        }
        if (preg_match('/ (j ai change|reset|remets? a zero|remise a zero) /', $s)) {
            foreach (['brosse principale' => 'reset_main_brush', 'principale' => 'reset_main_brush', 'laterale' => 'reset_side_brush', 'filtre' => 'reset_filter', 'capteur' => 'reset_sensor', 'brosse de nettoyage' => 'reset_cleaning_brush'] as $w => $lid) {
                if (strpos($s, ' ' . $w) !== false) {
                    return $set($lid, [], 'compteur « ' . $w . ' » remis à zéro.');
                }
            }
        }
        if (preg_match('/ (eau propre|eau sale|reservoir|sac|base|dock|station) /', $s) && ($q || preg_match('/ (plein|vide|niveau|etat) /', $s)) && !preg_match('/ (rentre|retourne|renvoie|va|vas) /', $s)) {
            $l = [];
            foreach (self::ROBOT_ALERTS as $lid => $txt) {
                if (ollamaAgentRules::truthy($read($lid))) {
                    $l[] = $txt;
                }
            }
            return empty($l) ? '✅ Base : eau propre, eau sale et sac OK.' : '⚠️ Base : ' . implode(', ', $l) . '.';
        }
        if (preg_match('/ (dernier menage|derniere fois|dernier nettoyage|dernier passage|passe quand|a nettoye|a fait combien|surface|combien de m) /', $s)) {
            $end = trim((string)$read('last_clean_end'));
            if ($end === '') {
                return '🤷 Pas de dernier ménage connu.';
            }
            $d = $read('last_clean_duration');
            $a = $read('last_clean_area');
            return '🧹 Dernier ménage fini ' . $end . (is_numeric($d) ? ', ' . round((float)$d) . ' min' : '') . (is_numeric($a) ? ', ' . round((float)$a) . ' m²' : '')
                . (trim((string)$read('last_clean_finish_reason')) !== '' ? ' (' . mb_strtolower((string)$read('last_clean_finish_reason')) . ')' : '') . '.';
        }
        // ---- réglages ----
        $level = function ($map) use ($s) {
            foreach ($map as $re => $v) {
                if (preg_match('/ (' . $re . ') /', $s)) {
                    return $v;
                }
            }
            return null;
        };
        if (!$q && preg_match('/ (puissance|ventil\w*|aspiration|aspire|force d aspiration|succion|mode (silencieux|turbo|max\w*|auto\w*|discret)) /', $s)
            && ($fan = $level(['max plus|maximum plus|max\+|a fond|au max\w* plus' => 'max_plus', 'max|maximum' => 'max', 'turbo|forte?|puissante?' => 'turbo', 'silenc\w*|discret\w*|doucement|douce|faible|calme' => 'quiet', 'equilibre\w*|normale?|moyenne?|standard' => 'balanced', 'auto\w*|intelligente?' => 'smart_mode'])) !== null) {
            $names = ['max_plus' => 'Maximum+', 'max' => 'Maximum', 'turbo' => 'Turbo', 'quiet' => 'Silencieux', 'balanced' => 'Équilibré', 'smart_mode' => 'Auto'];
            return $set('set_fan_speed', ['select' => $fan], 'aspiration réglée : ' . $names[$fan] . '.');
        }
        if (!$q && preg_match('/ (mode de lavage|mode lavage|lavage|serpill\w*|mop) /', $s)
            && ($mm = $level(['profond\w* plus|profond\w*\+|tres profond\w*|en profondeur plus' => 'deep_plus', 'profond\w*|en profondeur' => 'deep', 'rapide|vite|express' => 'fast', 'standard|normal' => 'standard'])) !== null) {
            $names = ['deep_plus' => 'Profond+', 'deep' => 'Profond', 'fast' => 'Rapide', 'standard' => 'Standard'];
            return $set('set_mop_mode', ['select' => $mm], 'mode de lavage : ' . $names[$mm] . '.');
        }
        if (!$q && preg_match('/ (lavage|serpill\w*|mop|eau|humidite|mouille\w*) /', $s)
            && ($mi = $level(['sans eau|sec|pas d eau|coupe l eau|arret' => 'off', 'tres faible|tres peu|tres leger\w*|a peine' => 'slight', 'leger\w*|faible|peu' => 'low_slide', 'modere\w*' => 'moderate', 'moyen\w*|normal\w*' => 'medium_slide', 'extreme|maximum|max|tres fort\w*|tres mouille\w*|a fond' => 'extreme', 'eleve\w*|fort\w*|beaucoup|mouille\w*' => 'high_slide'])) !== null) {
            $names = ['off' => 'arrêt', 'slight' => 'très faible', 'low_slide' => 'faible', 'medium_slide' => 'moyen', 'moderate' => 'modéré', 'high_slide' => 'élevé', 'extreme' => 'extrême'];
            return $set('set_mop_intensity', ['select' => $mi], 'eau du lavage : ' . $names[$mi] . '.');
        }
        if (!$q && preg_match('/ (volume|son|voix) /', $s)) {
            if (preg_match('/ (\d{1,3}) ?%? /', $s, $vm)) {
                $vol = min(100, (int)$vm[1]);
            } elseif (preg_match('/ (coupe|muet|sans son|silence|eteins?) /', $s)) {
                $vol = 0;
            } elseif (preg_match('/ (monte|plus fort|augmente) /', $s)) {
                $vol = min(100, (int)$read('volume') + 20);
            } elseif (preg_match('/ (baisse|moins fort|diminue) /', $s)) {
                $vol = max(0, (int)$read('volume') - 20);
            } else {
                $vol = null;
            }
            if ($vol !== null) {
                return $set('set_volume', ['slider' => $vol], 'volume à ' . $vol . ' %.');
            }
        }
        if (!$q && preg_match('/ (verrou\w*|securite enfant|blocage enfant|bloque\w*|debloque\w*|verrouille\w*|deverrouille\w*) /', $s)) {
            $offLock = (bool)preg_match('/ (debloque\w*|deverrouille\w*|enleve|retire|desactive\w*|coupe|sans|off) /', $s);
            return $set($offLock ? 'child_lock_off' : 'child_lock_on', [], $offLock ? 'verrou enfant retiré.' : 'verrou enfant mis.');
        }
        if (!$q && preg_match('/ (led|leds|voyant\w*|lumiere du robot|lumieres du robot) /', $s)) {
            $offLed = (bool)preg_match('/ (etein\w*|coupe\w*|off|desactive\w*|enleve) /', $s);
            return $set($offLed ? 'led_off' : 'led_on', [], $offLed ? 'voyants éteints.' : 'voyants allumés.');
        }
        if (!$q && preg_match('/ (ne pas deranger|ndd|mode nuit|silence la nuit) /', $s)) {
            $offDnd = (bool)preg_match('/ (enleve|retire|desactive\w*|coupe|off|arrete\w*) /', $s);
            return $set($offDnd ? 'dnd_off' : 'dnd_on', [], $offDnd ? 'mode Ne pas déranger désactivé.' : 'mode Ne pas déranger activé.');
        }
        if (!$q && preg_match('/ (localise\w*|fais du bruit|sonne|bip\w*|signale toi|manifeste toi|t es ou|tu es ou|ou es tu|ou t es) /', $s)) {
            return $set('locate', [], 'il se signale (il parle).');
        }
        if (!$q && preg_match('/ (ponctuel\w*|spot|nettoie ici|autour de lui|juste ici|sur place|petite zone) /', $s)) {
            return $set('spot_clean', [], 'nettoyage ponctuel lancé.');
        }
        if (!$q && preg_match('/ (synchronise\w*|sync|rafraichi\w*|actualise\w*|mets? a jour) /', $s) && !preg_match('/ carte /', $s)) {
            return $set('sync', [], 'robot synchronisé.');
        }
        if (!$q && preg_match('/ carte /', $s) && preg_match('/ (rafraichi\w*|actualise\w*|mets? a jour|recharge\w*) /', $s)) {
            return $set('refresh_map', [], 'carte rafraîchie.');
        }
        if (!$q && preg_match('/ (arrete\w*|stop\w*) (le |la )?(vidage|vider) /', $s)) {
            return $set('stop_dust_collection', [], 'vidage du bac arrêté.');
        }
        // routines de l'appli : « robot routine en profondeur », « lance la routine balayage intensif »
        if (preg_match('/ routine (.+?) $/', $s, $rm) || preg_match('/ (en profondeur\+?|en profondeur plus|balayage intensif) /', $s, $rm)) {
            $want = trim(str_replace(['plus', '+'], ' plus', $rm[1]));
            $best = null;
            foreach ($targets[0]->robotEq()->getCmd('action') as $c) {
                if (strpos($c->getLogicalId(), 'routine_') !== 0) {
                    continue;
                }
                $n = trim(str_replace(['plus', '+'], ' plus', self::homeFold(preg_replace('/^routine\s*:\s*/iu', '', $c->getName()))));
                if ($n === $want || ($best === null && strpos($n, $want) !== false)) {
                    $best = $c;
                }
            }
            if ($best !== null) {
                if (($why = $targets[0]->robotBusy()) !== null) {
                    return '✋ Pas maintenant : ' . $why . '.';
                }
                $best->execCmd();
                return '👍 ' . $best->getName() . ' lancée.';
            }
        }
        if (preg_match('/ (ou en est|ou en sont|il en est|ils en sont|en est ou|ou est|ou sont|ou il est|il est ou|etat|statut|fait quoi|font quoi|batterie) /', $s)) {
            $l = [];
            foreach ($targets as $e) {
                $l[] = '🤖 ' . $who($e) . ucfirst($e->robotNow()) . '.';
            }
            return implode("\n", $l);
        }
        // aspiration seule, lavage seul, ou les deux : réglé avant de lancer (« Type nettoyage » du plugin)
        $vac = (bool)preg_match('/ (aspiration|aspire|aspirer|aspires|aspirez|balay\w*|poussiere) /', $s); // « aspirateur » = le robot, pas un mode
        $mop = (bool)preg_match('/ (lav\w*|serpill\w*|mop\w*) /', $s);
        $type = $vac && $mop ? 'vac_and_mop' : ($vac ? 'vacuum' : ($mop ? 'mop' : ''));
        $typeTxt = ['vac_and_mop' => 'aspiration et lavage', 'vacuum' => 'aspiration seule', 'mop' => 'lavage seul'][$type] ?? '';
        $setType = function ($e) use ($type) {
            $c = $type !== '' ? $e->robotEq()->getCmd('action', 'set_clean_type') : null;
            if (is_object($c)) {
                $c->execCmd(['select' => $type]);
            }
        };
        $each = function ($lid, $ok, $busyCheck = false) use ($targets, $who, $setType) {
            $l = [];
            foreach ($targets as $e) {
                if ($busyCheck && ($why = $e->robotBusy()) !== null) {
                    $l[] = '✋ ' . $who($e) . 'pas maintenant, ' . $why . '.';
                    continue;
                }
                if ($lid === 'start') {
                    $setType($e);
                }
                $c = $e->robotEq()->getCmd('action', $lid);
                if (is_object($c)) {
                    $c->execCmd();
                    $l[] = '👍 ' . ($who($e) !== '' ? $who($e) . $ok : mb_strtoupper(mb_substr($ok, 0, 1)) . mb_substr($ok, 1));
                }
            }
            return empty($l) ? null : implode("\n", $l);
        };
        if (preg_match('/ (rentre|retourne|renvoie)\w* .*base | base /', $s)) {
            return $each('dock', 'il rentre à sa base.');
        }
        if (preg_match('/ pause /', $s)) {
            return $each('pause', 'robot en pause.');
        }
        if (preg_match('/ (reprend\w*|continue\w*|relance\w*) /', $s)) {
            return $each('resume', 'ménage repris.');
        }
        if (preg_match('/ vide\w* (le |la )?(bac|poussiere|sac) /', $s)) {
            return $each('start_dust_collection', 'je vide le bac.');
        }
        if (preg_match('/ (arret\w*|stop\w*|coupe\w*) /', $s)) {
            return $each('stop', 'robot arrêté.');
        }
        if (preg_match('/ (?:passe\w*|nettoie\w*|aspire\w*|fais|fait|lave\w*) (?:.* )?(?:dans|en) (?:la |le |l |les )?(.+?) $/', $s, $m)) {
            $room = trim(preg_replace('/ (stp|svp|s il te plait|merci)$/', '', $m[1]));
            if ($many) {
                return '❓ Lequel ? ' . implode(' ou ', array_map(function ($e) {
                    return $e->robotEq()->getName();
                }, $targets)) . ' (ex. « @' . preg_replace('/\s+/u', '', mb_strtolower($targets[0]->getName())) . ' passe dans la ' . $room . ' »).';
            }
            $e = $targets[0];
            $c = $e->robotEq()->getCmd('action', 'clean_rooms');
            if ($room !== '' && is_object($c)) {
                if (($why = $e->robotBusy()) !== null) {
                    return '✋ Pas maintenant : ' . $why . '.';
                }
                try {
                    $setType($e);
                    $c->execCmd(['message' => $room, 'title' => '']);
                    return '👍 Je l\'envoie : ' . $room . ($typeTxt !== '' ? ', ' . $typeTxt : '') . '.';
                } catch (Throwable $ex) {
                    return '❌ Pièce inconnue pour le robot : ' . $room . '.';
                }
            }
        }
        if (preg_match('/ (lance\w*|demarre\w*|allume\w*|mets? en route|passe\w* l aspi\w*|fais le menage|aspire\w*|lave\w*) /', $s)) {
            return $each('start', $typeTxt !== '' ? 'ménage lancé : ' . $typeTxt . '.' : 'ménage lancé.', true);
        }
        if ($type !== '' && !preg_match('/\?|combien|quand|pourquoi|comment/', $s . (string)$text)) {
            return $each('start', 'ménage lancé : ' . $typeTxt . '.', true); // « robot aspiration et lavage »
        }
        return null; // autre question sur le robot : l'IA de l'agent répond (avec son état réel)
    }

    /** Par message : seulement s'il nettoie déjà ou est en erreur (tu décides, même si tu es là) */
    public function robotBusy() {
        $eq = $this->robotEq();
        if (ollamaAgentRules::truthy(self::robotVal($eq, 'is_cleaning'))) {
            return 'il nettoie déjà';
        }
        if (ollamaAgentRules::truthy(self::robotVal($eq, 'vacuum_has_error'))) {
            return 'il est en erreur (' . self::robotVal($eq, 'vacuum_error_label') . ')';
        }
        return null;
    }
}
