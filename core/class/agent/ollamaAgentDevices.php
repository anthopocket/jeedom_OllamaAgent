<?php
/* Version simple : tu remplis des cartes « appareils » (quelques réglages), l'agent écrit lui-même les règles
 * et te les montre en phrases. Les règles libres restent possibles (réglages avancés), après celles-ci. */

trait ollamaAgentDevices {

    private function devRef($key) {
        $c = $this->enCmd($key);
        return is_object($c) ? '#' . $c->getId() . '#' : null;
    }

    /** Chauffe-eau : après un appui sur « Mode vacances » ou « Mode normal », contrôle de l'état 1 min plus tard (il ne l'affiche que toutes les minutes) */
    public function whChkArm($cmd) {
        if (!is_object($cmd)) {
            return;
        }
        $chk = trim((string)$this->getConfiguration('en_wh_state_off', '')) !== '' && is_object($this->enCmd('en_wh_state'));
        foreach (['en_wh_vac_cmd' => 'off', 'en_wh_normal_cmd' => 'on'] as $k => $want) {
            $c = $this->enCmd($k);
            if (is_object($c) && $c->getId() == $cmd->getId()) {
                // « Mode normal » n'est appuyé qu'une fois, après un « Mode vacances » envoyé par le plugin
                self::cfgSave('en_wh_vacon_' . $this->getId(), $want == 'off' ? '1' : '');
                if ($chk) {
                    self::cfgSave('en_wh_chk_' . $this->getId(), json_encode(['w' => $want, 't' => time()]));
                }
            }
        }
    }

    public function whChkRun() {
        $k = 'en_wh_chk_' . $this->getId();
        $p = self::cfgJson($k, '') ?: [];
        if (empty($p) || time() - (int)$p['t'] < 65) {
            return;
        }
        config::remove($k, 'ollamaAgent');
        $stc = $this->enCmd('en_wh_state');
        if (!is_object($stc)) {
            return;
        }
        $v = trim((string)$stc->execCmd());
        $isOff = $v === trim((string)$this->getConfiguration('en_wh_state_off', ''));
        if ($isOff !== ($p['w'] == 'off')) {
            $what = $p['w'] == 'off' ? 'le mode vacances' : 'le mode normal';
            $this->journal('Énergie : chauffe-eau, ' . $what . ' n\'est pas passé (état ' . $v . ' après 1 min).');
            $this->sendToUser('⚠️ Chauffe-eau : ' . $what . ' n\'est pas passé (état ' . $v . ' après 1 min). Vérifie-le.');
        }
    }

    private function devName($key) {
        $c = $this->enCmd($key);
        return is_object($c) ? $c->getEqLogic()->getName() : '?';
    }

    private static function hhmm($v, $default) {
        return preg_match('/^(\d{1,2})[:h](\d{2})$/', trim((string)$v), $m) ? [(int)$m[1] . 'h' . $m[2], (int)$m[1] . 'h' . $m[2]] : [$default, $default];
    }

    /**
     * Règles écrites à partir des cartes, avec leur phrase : [['phrase', 'groupe', 'si', 'alors', …]].
     * $missing reçoit ce qui manque pour qu'une carte cochée marche.
     */
    public function deviceRules(&$missing = []) {
        $out = [];
        $add = function ($groupe, $phrase, $si, $alors, $sinon = '', $extra = []) use (&$out) {
            $court = $extra['court'] ?? '';
            $courtSinon = $extra['court_sinon'] ?? ''; // message quand c'est le « sinon » qui agit
            $aussi = $extra['aussi'] ?? []; // autres états qui conviennent aussi (pas de renvoi)
            unset($extra['court'], $extra['court_sinon'], $extra['aussi']);
            $out[] = array_merge(ollamaAgentRules::normalize(array_merge(['on' => 1, 'nom' => $phrase, 'si' => $si, 'alors' => $alors, 'sinon' => $sinon], $extra)), ['phrase' => $phrase, 'groupe' => $groupe, 'gen' => 1, 'court' => $court, 'court_sinon' => $courtSinon, 'aussi' => $aussi]);
        };
        $has = function ($k) {
            return $this->getConfiguration($k, 0) == 1;
        };
        $notify = $this->getConfiguration('en_notify', 1) == 1 ? 1 : 0;

        if ($this->agentType() == 'majordome') {
            if ($has('hm_depart_lights')) {
                $add('Départs et retours', 'En partant, j\'éteins les lumières restées allumées.', 'depuis_depart <= 15', 'eteindre_lumieres', '', ['prevenir' => $notify]);
            }
            if ($has('hm_alarm_lights')) {
                if (trim((string)$this->getConfiguration('en_alarm', '')) === '') {
                    $missing[] = 'Alarme : choisis « Alarme armée si »';
                } else {
                    $add('Départs et retours', 'Quand l\'alarme est armée, j\'éteins les lumières restées allumées.', 'alarme', 'eteindre_lumieres', '', ['prevenir' => $notify]);
                }
            }
            if (($r = $this->devRef('hm_return_light')) !== null) {
                $h = self::hhmm($this->getConfiguration('hm_return_after', ''), '17h30')[0];
                $add('Départs et retours', 'En rentrant après ' . $h . ', j\'allume ' . $this->devName('hm_return_light') . '.', 'depuis_retour <= 10 ET heure >= ' . $h, $r);
            }
            return $out;
        }

        // 🔥 Chauffage marche / arrêt
        if ($has('en_has_heat')) {
            $run = $this->devRef('en_heat_run');
            $stop = $this->devRef('en_heat_stop');
            if ($run === null) {
                $missing[] = 'Chauffage : choisis la commande « Mettre en marche »';
            } else {
                // fenêtre ouverte : passe avant tout le reste de la carte (la règle du dessus gagne) ; repart seule quand tout est fermé
                if ($this->getConfiguration('en_heat_win', 0) == 1) {
                    if ($stop === null) {
                        $missing[] = 'Chauffage : choisis la commande « Arrêter » (pour l\'arrêt sur fenêtre ouverte)';
                    } else {
                        $wm = max(1, (int)$this->enNum('en_heat_win_min', 10));
                        $add('Chauffage', 'Chauffage arrêté quand une fenêtre est ouverte depuis ' . $wm . ' min ; il repart tout seul quand tout est refermé.', 'fenetre_ouverte > 0', $stop, '', ['duree' => $wm, 'court' => '🪟 {fenetres} ouverte depuis ' . $wm . ' min : chauffage arrêté']);
                    }
                }
                $why = ['tu es là', 'tu rentres bientôt'];
                $si = 'present OU retour_proche';
                if ($this->getConfiguration('en_heat_preheat_return', 1) == 1) {
                    $si .= ' OU (heure_prechauffage > 0 ET heure >= heure_prechauffage)';
                    $why[] = 'c\'est l\'heure du préchauffage pour ton retour';
                }
                $add('Chauffage', 'Chauffage en marche quand ' . implode(', ', array_slice($why, 0, -1)) . ' ou ' . end($why) . '.', $si, $run, '', ['court' => $this->isPresent() ? '🔥 Chauffage en marche : tu es là' : '🔥 Préchauffage lancé pour ton retour']);
                $sw = trim((string)$this->getConfiguration('en_heat_surplus', ''));
                if (is_numeric($sw) && (float)$sw > 0) {
                    // pas de va-et-vient : la PAC mange elle-même le surplus en tournant ; une fois lancée,
                    // elle continue tant qu'on n'achète pas au réseau et que la batterie reste au-dessus de 90 %
                    $si = 'batterie_pleine ET surplus >= ' . (int)$sw;
                    $rc = cmd::byId(trim($run, '#'));
                    $ts = is_object($rc) ? self::targetState($rc) : null;
                    if ($ts !== null) {
                        $si = '(' . $si . ') OU (#' . $ts[0]->getId() . '# = ' . $ts[1] . ' ET achat <= 200 ET soc >= 90)';
                    }
                    $add('Chauffage', 'Chauffage en marche même en ton absence quand la batterie est pleine et qu\'on renvoie plus de ' . (int)$sw . ' W au réseau depuis 10 min (chaleur gratuite). Il continue tant qu\'on n\'achète pas au réseau et que la batterie reste au-dessus de 90 %.', $si, $run, '', ['duree' => 10, 'court' => '☀️ Batterie pleine : surplus dans le chauffage']);
                }
                if ($this->getConfiguration('en_heat_absent_stop', 1) == 1) {
                    if ($stop === null) {
                        $missing[] = 'Chauffage : choisis la commande « Arrêter » (ou décoche « arrêter en mon absence »)';
                    } else {
                        $off = 'NON present ET NON retour_proche' . ($this->getConfiguration('en_heat_preheat_return', 1) == 1 ? ' ET NON (heure_prechauffage > 0 ET heure >= heure_prechauffage)' : '');
                        $add('Chauffage', 'Chauffage arrêté quand tu es absent depuis 10 min, ne rentres pas bientôt et que le préchauffage n\'est pas lancé.', $off, $stop, '', ['duree' => 10, 'court' => '❄️ Chauffage arrêté : personne à la maison']); // 10 min : un trou de géolocalisation n'arrête pas la PAC
                    }
                }
            }
        }

        // 🚿 Chauffe-eau
        if ($has('en_has_wh')) {
            $wh = $this->devRef('en_wh_cmd');
            if ($wh === null) {
                $missing[] = 'Chauffe-eau : choisis la commande de consigne';
            } else {
                $n = $this->enNum('en_wh_normal', 50);
                $b = $this->enNum('en_wh_boost', 60);
                $w = (int)$this->enNum('en_wh_surplus', 600);
                // vacances : le mode vacances du chauffe-eau lui-même (pas de consigne) ; le mode normal revient 6 h avant le retour
                $hm = self::homeMode();
                $vac = $this->devRef('en_wh_vac_cmd');
                $back = $this->devRef('en_wh_normal_cmd');
                $far = $hm['etat'] == 'vacances' && (empty($hm['retour']) || (int)$hm['retour'] - time() > 6 * 3600);
                if ($far) {
                    if ($vac === null) {
                        $missing[] = 'Chauffe-eau : choisis la commande « Mode vacances » pour tes vacances';
                    } else {
                        $vc = self::cmdFromConfig($vac);
                        $vacAct = $vac;
                        if (is_object($vc) && $vc->getSubType() == 'slider') { // mode vacances réglé en jours : jusqu'à 6 h avant ton retour
                            // le chauffe-eau compte ses jours à partir de l'envoi : arrondi au-dessus, renvoyé chaque fois que le nombre change
                            // (donc chaque jour à l'heure « retour - 6 h ») → il sort des vacances 6 h avant le retour, pas un jour plus tôt
                            $j = empty($hm['retour']) ? 30 : max(1, min(30, (int)ceil(((int)$hm['retour'] - 6 * 3600 - time()) / 86400)));
                            $vacAct = $vac . ' = ' . $j;
                        }
                        // en vacances : mode vacances ; sur le surplus on chauffe quand même (gratuit), et dès qu'on achète
                        // ou que la batterie baisse, retour en mode vacances. « En chauffe » = dernière consigne envoyée par le plugin = surplus.
                        $whc = self::cmdFromConfig($wh);
                        $heating = is_object($whc) && (string)config::byKey('en_sp_' . $this->getId() . '_' . $whc->getId(), 'ollamaAgent', '') === (string)$b;
                        // avec le retour d'état : on n'appuie sur « Mode vacances » que s'il n'y est pas déjà, sur « Mode normal » que s'il est à l'arrêt
                        $on = ($back !== null ? $back . ' ; ' : '') . $wh . ' = ' . $b;
                        $off = $wh . ' = ' . $n . ' ; ' . $vacAct;
                        if ($heating) {
                            $add('Chauffe-eau', 'Vacances : chauffe-eau sur le surplus tant qu\'on n\'achète pas au réseau et que la batterie reste au-dessus de 90 %, sinon retour en mode vacances.',
                                'achat <= 200 ET soc >= 90', $on, $off, ['court' => '☀️ Vacances : surplus dans le chauffe-eau (' . $b . ' °C)', 'court_sinon' => '🏖️ Plus de surplus : chauffe-eau en mode vacances']);
                        } else {
                            $add('Chauffe-eau', 'Vacances : chauffe-eau en mode vacances ; à ' . $b . ' °C quand la batterie est pleine et qu\'on renvoie plus de ' . $w . ' W depuis 20 min.',
                                'batterie_pleine ET surplus >= ' . $w, $on, $off, ['duree' => 20, 'court' => '☀️ Vacances : surplus dans le chauffe-eau (' . $b . ' °C)', 'court_sinon' => '🏖️ Chauffe-eau en mode vacances' . (isset($j) ? ' (' . $j . ' j)' : '')]);
                        }
                    }
                } else {
                    // pas de va-et-vient : le chauffe-eau mange lui-même le surplus en chauffant,
                    // donc on ne redescend que quand on achète vraiment ou que la batterie baisse
                    $add('Chauffe-eau', 'Chauffe-eau à ' . $b . ' °C quand la batterie est pleine et qu\'on renvoie plus de ' . $w . ' W depuis 20 min.',
                        'batterie_pleine ET surplus >= ' . $w, $wh . ' = ' . $b, '', ['duree' => 20, 'court' => '☀️ Batterie pleine : surplus dans le chauffe-eau (' . $b . ' °C)']);
                    if ($back !== null && config::byKey('en_wh_vacon_' . $this->getId(), 'ollamaAgent', '') === '1') { // une fois, au retour de vacances
                        $add('Chauffe-eau', 'Hors vacances (et 6 h avant ton retour) : chauffe-eau en mode normal.', 'VRAI', $back, '', ['court' => '🚿 Chauffe-eau en mode normal']);
                    }
                    $add('Chauffe-eau', 'Retour à ' . $n . ' °C seulement quand on achète plus de 200 W au réseau ou que la batterie passe sous 90 %.',
                        'achat > 200 OU soc < 90', $wh . ' = ' . $n, '', ['court' => '🚿 Chauffe-eau revenu à ' . $n . ' °C']);
                }
            }
        }

        // 🔋 Protection de la batterie : chargeur seul quand elle est vide, onduleur remis en marche quand elle est remontée
        if ($has('en_has_batmode')) {
            $bm = $this->devRef('en_bat_mode');
            if ($bm === null) {
                $missing[] = 'Batterie : choisis la commande « Mode » de l\'onduleur';
            } elseif (trim((string)$this->getConfiguration('en_soc', '')) === '') {
                $missing[] = 'Batterie : choisis la commande de charge (SoC) dans les réglages';
            } else {
                $lo = (int)$this->enNum('en_bat_low', 20);
                $hi = max($lo + 5, (int)$this->enNum('en_bat_high', 40));
                $vLo = trim((string)$this->getConfiguration('en_bat_low_mode', '')) ?: 'Charger only';
                $vHi = trim((string)$this->getConfiguration('en_bat_high_mode', '')) ?: 'On';
                $q = function ($v) {
                    return '"' . str_replace('"', '', $v) . '"';
                };
                $add('Batterie', 'Batterie à ' . $lo . ' % ou moins : onduleur en « ' . $vLo . ' » (il ne décharge plus la batterie, elle se recharge).',
                    'soc <= ' . $lo, $bm . ' = ' . $q($vLo), '', ['duree' => 2, 'court' => '🔋 Batterie à ' . $lo . ' % : onduleur en « ' . $vLo . ' »',
                        // l'onduleur (ou la batterie) qui se met en « Off » ne décharge pas non plus : ça convient la nuit, on ne se bat pas avec lui
                        // (avec du soleil, « Charger only » est renvoyé pour que la batterie prenne le surplus)
                        'aussi' => ['Off']]);
                $add('Batterie', 'Batterie remontée à ' . $hi . ' % : onduleur remis en « ' . $vHi . ' ».',
                    'soc >= ' . $hi, $bm . ' = ' . $q($vHi), '', ['duree' => 2, 'court' => '🔋 Batterie à ' . $hi . ' % : onduleur remis en « ' . $vHi . ' »']);
            }
        }

        // 🚗 Voiture
        if ($has('en_has_ev')) {
            $start = $this->devRef('en_ev_start');
            $stopC = $this->devRef('en_ev_stop');
            $cur = $this->devRef('en_ev_current');
            foreach (['en_ev_status' => 'statut de la borne', 'en_ev_start' => 'démarrer la charge', 'en_ev_stop' => 'arrêter la charge', 'en_ev_current' => 'courant de la borne'] as $k => $l) {
                if (trim((string)$this->getConfiguration($k, '')) === '' || !is_object($this->enCmd($k))) {
                    $missing[] = 'Voiture : choisis « ' . $l . ' »';
                }
            }
            if ($start !== null && $stopC !== null && $cur !== null) {
                $ev = self::hhmm($this->getConfiguration('en_ev_evening', ''), '20h30')[0];
                $low = (int)$this->enNum('en_ev_low_load', 1200);
                $minA = (int)$this->enNum('en_ev_min_a', 6);
                $maxA = (int)$this->enNum('en_ev_max_a', 16);
                $night = '(heure >= ' . $ev . ' OU heure < 6h00)';
                $evening = 'voiture_branchee ET ' . $night . ' ET (voiture_charge OU conso <= ' . $low . ')';
                $bOff = trim((string)$this->getConfiguration('en_batt_off_cmd', ''));
                $bOn = trim((string)$this->getConfiguration('en_batt_on_cmd', ''));
                $batt = $bOff !== '' && $bOn !== '';
                $add('Voiture', 'Le soir après ' . $ev . ', maison calme (moins de ' . $low . ' W) : charge à fond (' . $maxA . ' A)' . ($batt ? ', batterie au repos (la voiture charge sur le réseau)' : '') . '.',
                    $evening, $cur . ' = ' . $maxA . ($batt ? ' ; ' . $bOff : '') . ' ; ' . $start, '', ['prevenir' => $notify, 'court' => '🚗 Voiture : charge à fond ce soir (' . $maxA . ' A)']);
                $add('Voiture', 'En journée, la voiture ne prend que le surplus solaire : le courant suit le soleil (' . $minA . ' à ' . $maxA . ' A).',
                    'voiture_branchee ET NON ' . $night . ' ET courant_surplus >= ' . $minA . ' ET (voiture_charge OU batterie_pleine)', $cur . ' = min(' . $maxA . ', courant_surplus) ; ' . $start, '', ['prevenir' => $notify, 'pause' => 0, 'court' => '☀️ Surplus dans la voiture']);
                $add('Voiture', 'En journée, plus assez de soleil depuis 10 min : charge en pause (la maison et la batterie d\'abord).',
                    'voiture_charge ET NON ' . $night . ' ET courant_surplus < ' . $minA, $stopC . ' ; message "Charge de la voiture en pause : plus assez de soleil."', '', ['duree' => 10, 'court' => '🚗 Voiture en pause : plus assez de soleil']);
                if ($batt) {
                    $add('Voiture', 'Le reste du temps, batterie en marche.', 'NON (' . $evening . ')', $bOn, '', ['court' => '🔋 Batterie remise en marche']);
                }
            }
        }

        // 👕 Machines hOn
        if ($has('en_has_mach')) {
            if (empty(self::honMachines())) {
                $missing[] = 'Machines : aucune machine hOn trouvée';
            }
            $add('Machines', 'Machine préparée (contrôle à distance) : je te dis à quelle heure je la lance au soleil.', 'machine_prete ET machine_creneau > heure', 'message "{machine} : je la lance à {machine_creneau} (soleil)."');
            $add('Machines', 'Je la lance à cette heure-là.', 'machine_prete ET machine_creneau > 0 ET heure >= machine_creneau', 'lancer_machine', '', ['court' => '☀️ Je lance la machine au soleil']);
            if ($this->getConfiguration('en_mach_ask', 1) == 1) {
                $add('Machines', 'En hiver sans soleil, je te demande : oui (maintenant), non (demain) ou une heure.', 'machine_prete ET machine_creneau = 0 ET hiver ET NON machine_reportee', 'demander_machine');
            }
            $add('Machines', 'Sinon je la lance au moment le plus ensoleillé avant l\'heure limite.', 'machine_prete ET machine_creneau = 0 ET (' . ($this->getConfiguration('en_mach_ask', 1) == 1 ? 'NON hiver OU machine_reportee' : 'VRAI') . ') ET heure >= machine_meilleur', 'lancer_machine', '', ['court' => '👕 Je lance la machine (meilleur moment avant l\'heure limite)']);
        }

        // 🏊 Piscine / charge sur le surplus
        if ($has('en_has_load')) {
            $on = $this->devRef('en_load_on');
            $off = $this->devRef('en_load_off');
            // même pompe pilotée par un agent Piscine : c'est lui le maître, la carte se tait
            $poolOwner = null;
            foreach (eqLogic::byType('ollamaAgent', true) as $pa) {
                if ($pa->agentType() == 'piscine' && is_object($pc = $pa->poolCmd('pl_on')) && is_object($lc = self::cmdFromConfig((string)$this->getConfiguration('en_load_on', ''))) && $pc->getId() == $lc->getId()) {
                    $poolOwner = $pa->getName();
                }
            }
            if ($poolOwner !== null) {
                $missing[] = 'Piscine / charge : pompe gérée par l\'agent « ' . $poolOwner . ' », carte ignorée';
            } elseif ($on === null || $off === null) {
                $missing[] = 'Piscine / charge : choisis Marche et Arrêt';
            } else {
                $w = (int)$this->enNum('en_load_w', 900);
                $add('Piscine', $this->devName('en_load_on') . ' en marche quand la batterie est pleine et qu\'on renvoie plus de ' . $w . ' W depuis 10 min.', 'batterie_pleine ET surplus >= ' . $w, $on, '', ['duree' => 10, 'court' => '☀️ Batterie pleine : surplus dans ' . $this->devName('en_load_on')]);
                $add('Piscine', $this->devName('en_load_on') . ' arrêtée dès qu\'on achète plus de 300 W au réseau.', 'achat > 300', $off, '', ['court' => '⏹️ ' . $this->devName('en_load_on') . ' arrêtée : on achète au réseau']);
            }
        }

        // 🌙 Message pour la nuit
        if ($this->getConfiguration('en_night_msg', 1) == 1) {
            $add('Batterie', 'À 18h, je te préviens si la batterie ne tiendra pas la nuit (plus de 2 kWh à acheter).', 'heure entre 18h00 et 18h10 ET achat_nuit >= 2', 'message "Cette nuit la batterie ne suffira pas : environ {achat_nuit} kWh achetés (point bas {soc_nuit} %)."');
        }
        return $out;
    }

    /**
     * État réel des appareils des cartes, lu sur leurs commandes info (pas déduit des règles) :
     * pour que l'IA réponde « chauffage arrêté (par toi) » et non « en marche (tu es là) ».
     */
    public function devicesNow() {
        $l = [];
        $held = self::cfgJson('en_held_' . $this->getId(), '{}') ?: [];
        $hand = function ($cmd) use ($held) {
            return self::heldState($held[self::claimKey($cmd)] ?? '') === 'main' ? ' — changé par toi (à la main ou par message) : je n\'y touche pas jusqu\'à ton prochain départ ou retour' : '';
        };
        $onOff = function ($key, $label) use (&$l, $hand) {
            $c = $this->enCmd($key);
            $t = is_object($c) ? self::targetState($c) : null;
            if ($t === null) {
                return;
            }
            if ((string)$t[0]->execCmd() === '') {
                $l[] = $label . ' : état illisible (module hors ligne ?)';
                return;
            }
            $on = (ollamaAgentRules::truthy($t[0]->execCmd()) ? 1 : 0) === $t[1];
            $l[] = $label . ' : ' . ($on ? 'EN MARCHE' : 'ARRÊTÉ') . $hand($c);
        };
        if ($this->getConfiguration('en_has_heat', 0) == 1) {
            $onOff('en_heat_run', 'Chauffage');
            $w = 0;
            $n = 0;
            foreach ($this->cmdList('en_th_power') as $c) {
                $w += (float)$c->execCmd();
                $n++;
            }
            if ($n) {
                $l[] = 'Puissance du chauffage : ' . round($w) . ' W';
            }
        }
        if ($this->getConfiguration('en_has_wh', 0) == 1 && is_object($c = $this->enCmd('en_wh_cmd'))) {
            $i = self::linkedInfo($c);
            if ($i !== null) {
                $l[] = 'Chauffe-eau : consigne ' . $i->execCmd() . ' °C' . $hand($c);
            }
        }
        if ($this->getConfiguration('en_has_batmode', 0) == 1 && is_object($c = $this->enCmd('en_bat_mode'))) {
            $i = self::linkedInfo($c);
            if ($i !== null) {
                $l[] = 'Onduleur : mode « ' . $i->execCmd() . ' »';
            }
        }
        if ($this->getConfiguration('en_has_load', 0) == 1) {
            $onOff('en_load_on', $this->devName('en_load_on'));
        }
        if ($this->getConfiguration('en_has_ev', 0) == 1 && ($v = $this->enRead('en_ev_status')) !== null) {
            $l[] = 'Borne de la voiture : ' . $v;
        }
        if (($v = $this->enRead('en_load')) !== null) {
            $l[] = 'Consommation totale de la maison : ' . round((float)$v) . ' W';
        }
        return implode("\n", $l);
    }

    /** Toutes les règles : celles des cartes d'abord, puis tes règles libres */
    public function allRules() {
        return array_merge($this->deviceRules(), $this->energyRules());
    }

    /** L'agent pilote toujours (plus de mode observation : le mode test prévient de chaque action) */
    public function pilotMode() {
        return 'piloter';
    }

    /** « Que ferais-tu maintenant ? » : chaque règle en phrase et ce qu'elle ferait */
    public function preview() {
        $out = [];
        $missing = [];
        $this->deviceRules($missing);
        foreach ($this->runEnergyRules(true) as $i => $r) {
            $acts = array_values(array_filter($r['lignes'], function ($l) {
                return preg_match('/^(Mettrait|Lancerait|Enverrait|Ferait|Noterait|Limité|Impossible|Erreur)/', $l);
            }));
            $cond = $r['lignes'][0] ?? '';
            $true = strpos($cond, 'Condition VRAIE') === 0;
            $out[] = ['phrase' => $r['nom'], 'groupe' => $r['groupe'] ?? 'Mes règles', 'vraie' => $true, 'attente' => strpos($cond, 'j\'attends') !== false,
                'maintenant' => empty($acts) ? ($true ? 'déjà fait' : 'rien à faire') : implode(' ; ', $acts), 'detail' => $cond];
        }
        return ['regles' => $out, 'manque' => $missing, 'mode' => $this->pilotMode()];
    }
}
