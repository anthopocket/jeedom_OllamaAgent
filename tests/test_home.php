<?php
/* Tests : PAC en marche/arrêt (Zigbee inversé), un appareil = un maître, Majordome (départs, alarme, lumières), apprentissage par marche/arrêt */
require_once getenv('JT_ROOT') . '/plugins/ollamaAgent/core/class/ollamaAgent.class.php';
$ok = 0; $ko = 0;
function check($label, $cond, $detail = '') { global $ok, $ko; if ($cond) { $ok++; echo "  ok   $label\n"; } else { $ko++; echo "  ÉCHEC $label" . ($detail !== '' ? " → $detail" : '') . "\n"; } }
function tag($c) { return '#' . $c->getId() . '#'; }
function mk($eq, $name, $type, $sub, $lid, $generic = '') { $c = new cmd(); $c->eq = $eq; $c->name = $name; $c->type = $type; $c->subType = $sub; $c->logicalId = $lid; $c->generic = $generic; $c->save(); return $c; }
function eqn($plugin, $name) { $e = new eqLogic(); $e->setEqType_name($plugin)->setName($name)->setIsEnable(1); $e->save(); return $e; }
function clearGap() { config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false; }, ARRAY_FILTER_USE_KEY); }

echo "PAC « Arrêt PAC » (state 1 = arrêtée)\n";
$z = eqn('z2m', 'Arrêt PAC');
$st = mk($z, 'state', 'info', 'binary', 'state'); $st->value = 1;
$soff = mk($z, 'state off', 'action', 'other', 'json::{"state":"OFF"}'); $soff->link = $st->getId();
$son = mk($z, 'state on', 'action', 'other', 'json::{"state":"ON"}'); $son->link = $st->getId();
check('sens compris : « state off » met l\'état à 0', ollamaAgent::targetState($soff)[1] === 0 && ollamaAgent::targetState($son)[1] === 1);
check('On et Off = le même appareil', ollamaAgent::claimKey($soff) === ollamaAgent::claimKey($son));
$pres = mk(eqn('owntracks', 'GEO'), 'Présence', 'info', 'binary', 'presence'); $pres->value = 1;
$room = mk(eqn('mqtt2', 'PAC Ribo'), 'Température Salon', 'info', 'numeric', 't'); $room->value = 17.2;
$e = new ollamaAgent(); $e->setEqType_name('ollamaAgent')->setName('Énergie')->setIsEnable(1);
foreach (['agent_type' => 'energie', 'en_enable' => 1, 'en_presence' => tag($pres) . ' ; =1', 'en_th_temp' => tag($room)] as $k => $v) { $e->setConfiguration($k, $v); }
$e->save();
$e->setEnergyRules([
    ['on' => 1, 'nom' => 'Confort : PAC en marche sous 19 °C quand je suis là', 'si' => '(present OU retour_proche) ET temp_maison < 19', 'alors' => tag($soff)],
    ['on' => 1, 'nom' => 'Mauvaise règle : arrêter la PAC', 'si' => 'VRAI', 'alors' => tag($son)],
]);
$e->energyTick();
check('confort : PAC remise en marche (state off envoyé)', count($soff->executed) == 1, json_encode($soff->executed));
check('la règle du dessous ne peut pas l\'arrêter (même appareil)', count($son->executed) == 0);
$e->energyTick();
check('PAC toujours arrêtée : pas de rafale (pause de 10 min)', count($soff->executed) == 1);
clearGap(); $e->energyTick();
check('toujours arrêtée après la pause : renvoyé (l\'état compte, pas seulement le changement)', count($soff->executed) == 2);
$st->value = 0; clearGap(); $e->energyTick();
check('PAC en marche : rien à faire', count($soff->executed) == 2);
$t = $e->testEnergyRule(['si' => 'VRAI', 'alors' => tag($son)]);
check('« Tester » explique', strpos($t, 'Lancerait') !== false, $t);

echo "Un appareil, un seul maître (entre agents)\n";
$m = new ollamaAgent(); $m->setEqType_name('ollamaAgent')->setName('Majordome')->setIsEnable(1);
foreach (['agent_type' => 'majordome', 'en_enable' => 1, 'en_presence' => tag($pres) . ' ; =1'] as $k => $v) { $m->setConfiguration($k, $v); }
$m->save();
$bad = $m->checkRule(['si' => 'NON present', 'alors' => tag($son)]);
check('le Majordome ne peut pas piloter la PAC déjà tenue par l\'Énergie', !empty($bad['errors']) && strpos(implode(' ', $bad['errors']), 'Énergie') !== false, json_encode($bad, JSON_UNESCAPED_UNICODE));

echo "Majordome : départs, alarme, lumières\n";
$seed = $m->energyRules();
check('exemples posés (désactivés)', count($seed) == 3 && count(array_filter(array_column($seed, 'on'))) == 0);
$l1 = eqn('z2m', 'Lumière salon'); $l1s = mk($l1, 'Etat', 'info', 'binary', 'etat', 'LIGHT_STATE'); $l1s->value = 1; $l1o = mk($l1, 'Off', 'action', 'other', 'off', 'LIGHT_OFF');
$l2 = eqn('z2m', 'Lumière cuisine'); $l2s = mk($l2, 'Etat', 'info', 'binary', 'etat', 'LIGHT_STATE'); $l2s->value = 0; $l2o = mk($l2, 'Off', 'action', 'other', 'off', 'LIGHT_OFF');
$l3 = eqn('z2m', 'Veilleuse'); $l3s = mk($l3, 'Etat', 'info', 'binary', 'etat', 'LIGHT_STATE'); $l3s->value = 1; $l3o = mk($l3, 'Off', 'action', 'other', 'off', 'LIGHT_OFF');
$armed = mk(eqn('risco', 'Alarme'), 'P1 Armé', 'info', 'binary', 'p1'); $armed->value = 0;
$m->setConfiguration('en_alarm', tag($armed)); $m->setConfiguration('en_lights_keep', tag($l3o));
$m->setEnergyRules(array_map(function ($r) { $r['on'] = 1; return $r; }, array_slice($seed, 0, 2)));
$m->energyTick();
check('présent, alarme désarmée : rien', count($l1o->executed) == 0);
check('variable alarme lue', $m->ruleVars(true)['alarme']['v'] == 0);
$pres->value = 0; $m->energyTick();
check('en partant : lumière allumée éteinte', count($l1o->executed) == 1);
check('lumière déjà éteinte : pas touchée', count($l2o->executed) == 0);
check('lumière à garder : pas touchée', count($l3o->executed) == 0);
check('alarme jamais pilotée (seulement lue)', !empty($m->checkRule(['si' => 'VRAI', 'alors' => '#' . mk($armed->eq, 'Armer', 'action', 'other', 'arm')->getId() . '#'])['errors']));

echo "Apprentissage par marche/arrêt\n";
$from = strtotime('today') - 14 * 86400 + 3600; $to = time();
$tin = []; $text = []; $state = []; $T = 19.0; $prev = null;
for ($t = $from; $t <= $to; $t += 3600) {
    $h = (int)date('G', $t); $on = ($h >= 6 && $h < 9) || ($h >= 17 && $h < 22) ? 0 : 1; // state 0 = PAC en marche
    $tin[] = [$t, round($T, 2)]; $text[] = [$t, 5];
    if ($on !== $prev) { $state[] = [$t, $on]; $prev = $on; }
    $T = $T + ($on ? 0 : 0.5 * 2.0) - 0.05 * ($T - 5);
}
$fr = ollamaAgentLearn::hourlyOnFraction([[0, 1], [5400, 0], [9000, 1]], 0, 10800);
check('part du temps en marche par heure', abs($fr[0] - 1) < 1e-9 && abs($fr[3600] - 0.5) < 1e-9 && abs($fr[7200] - 0.5) < 1e-9, json_encode($fr));
$tc = mk(eqn('mqtt2', 'Maison'), 'T salon', 'info', 'numeric', 'ts'); $ec = mk($tc->eq, 'T ext', 'info', 'numeric', 'te');
history::$data[$tc->getId()] = $tin; history::$data[$ec->getId()] = $text; history::$data[$st->getId()] = $state;
foreach (['en_th_temp' => tag($tc), 'en_th_ext' => tag($ec), 'en_th_on' => tag($st) . ' ; =0', 'en_th_pmax' => 2000, 'en_th_power' => ''] as $k => $v) { $e->setConfiguration($k, $v); }
$txt = $e->learnHouse();
$mm = $e->thermalModel();
check('appris sans compteur : perte ≈ 0,5 °C/h pour 10 °C, ≈ 2 kWh/°C', strpos($txt, 'marche/arrêt') !== false && abs($mm['k'] - 0.05) < 0.01 && abs(1 / $mm['a'] - 2) < 0.3, $txt);

echo "Réglage facile\n";
$sol = eqn('solcast', 'Prévision solaire est'); $solG = eqn('solcast', 'Prévision solaire globale');
$bat = eqn('victron', 'Batterie LG Resu'); mk($bat, 'Charge', 'info', 'numeric', 'battery_soc');
$gx = eqn('victron', 'Victron GX'); mk($gx, 'Grid power L1', 'info', 'numeric', 'grid'); mk($gx, 'AC loads on L1', 'info', 'numeric', 'loads');
$mp = eqn('victron', 'Victron MultiPlus-II'); mk($mp, 'Choisir Mode', 'action', 'select', 'vebus_inverter_mode_set');
$borne = eqn('ocpp', 'Borne de recharge'); mk($borne, 'Statut connecteur', 'info', 'string', 'status'); mk($borne, 'Démarrer charge', 'action', 'other', 'start'); mk($borne, 'Arrêter charge', 'action', 'other', 'stop'); mk($borne, 'Courant borne', 'action', 'slider', 'current');
$n = new ollamaAgent(); $n->setEqType_name('ollamaAgent')->setName('Énergie 2')->setIsEnable(1); $n->setConfiguration('agent_type', 'energie'); $n->save();
$d = $n->detectSetup();
check('Solcast global trouvé', ($d['en_solcast_eq']['valeur'] ?? '') == $solG->getId(), json_encode($d, JSON_UNESCAPED_UNICODE));
check('batterie, réseau, conso, présence, borne trouvés', isset($d['en_soc'], $d['en_grid'], $d['en_load'], $d['en_presence'], $d['en_ev_status']) && strpos($d['en_presence']['valeur'], '; =1') !== false);
check('alarme proposée (lecture)', strpos($d['en_alarm']['valeur'] ?? '', 'Armé') !== false);
check('chauffage par « Arrêt PAC » : marche = state off, arrêt = state on (à vérifier)', strpos($d['en_heat_run']['valeur'] ?? '', 'state off') !== false && strpos($d['en_heat_stop']['valeur'] ?? '', 'state on') !== false, json_encode([$d['en_heat_run'] ?? null, $d['en_heat_stop'] ?? null], JSON_UNESCAPED_UNICODE));
check('rien n\'est enregistré tout seul', $n->getConfiguration('en_soc', '') === '');
echo "Prévision Solcast complète\n";
$sv = function ($lid, $v) use ($solG) { $c = mk($solG, $lid, 'info', 'numeric', $lid); $c->value = $v; $c->save(); };
foreach (['d0h11' => 724, 'd0h13' => 2412, 'd0h15' => 1418, 'd0_total_watt' => 9399, 'd0_total_watt_10' => 6354, 'd0_total_watt_90' => 12164, 'd0_prod' => 7279,
          'd0_ecart_prod_prev_percent' => '', 'd0_ReliabilityIndex' => 1, 'forecastnexthour' => 166, 'top1value' => 166, 'top1endhour' => 17,
          'd1_total_watt' => 6232, 'd1_total_watt_10' => 2335, 'd1_total_watt_90' => 12020, 'd2_total_watt' => 8100, 'd3_total_watt' => ''] as $k => $v) { $sv($k, $v); }
$n->setConfiguration('en_solcast_eq', $solG->getId());
$sx = $n->solcastText();
check('total du jour avec fourchette', strpos($sx, '9,4 kWh prévus (entre 6,4 kWh si plus nuageux et 12,2 kWh si dégagé)') !== false, $sx);
check('déjà produit, fiabilité, heure suivante, meilleures heures', strpos($sx, 'Déjà produit aujourd\'hui : 7,3 kWh') !== false && strpos($sx, 'fiabilité') !== false && strpos($sx, 'Heure suivante : 166 Wh') !== false && strpos($sx, 'jusqu\'à 17h (166 Wh)') !== false, $sx);
check('heure par heure', strpos($sx, '10h-11h 724, 12h-13h 2412, 14h-15h 1418') !== false, $sx);
check('demain avec fourchette, après-demain, jours vides ignorés', strpos($sx, 'Demain : 6,2 kWh (entre 2,3 kWh et 12 kWh)') !== false && strpos($sx, 'Après-demain : 8,1 kWh') !== false && substr_count($sx, "\n- ") == 8, $sx);
$ev = $n->energyVars();
check('variables prod_jour, prod_faite, prod_demain_min/max', $ev['prod_jour']['v'] == 9.4 && $ev['prod_faite']['v'] == 7.3 && $ev['prod_demain_min']['v'] == 2.3 && $ev['prod_demain_max']['v'] == 12 && $ev['prod_apres_demain']['v'] == 8.1, json_encode(array_intersect_key($ev, array_flip(['prod_jour', 'prod_faite', 'prod_demain_min', 'prod_demain_max', 'prod_apres_demain']))));
check('dans le dossier du conseil IA', strpos($n->adviceDossier(), "PRÉVISION SOLAIRE (Solcast) :\nSource : Prévision solaire globale") !== false);
$n->setConfiguration('en_solcast_eq', '');
$n->setConfiguration('en_th_on', tag($st) . ' ; =0');
$t = $n->ruleTemplates('pac_onoff');
check('règles PAC : marche = « state off », arrêt = « state on » (logique inversée)', strpos($t[0]['alors'], 'state off') !== false && strpos($t[3]['alors'], 'state on') !== false, json_encode(array_column($t, 'alors'), JSON_UNESCAPED_UNICODE));
check('règles types ajoutées désactivées (à tester d\'abord)', count(array_filter(array_column($t, 'on'))) == 0);
$v = $n->ruleTemplates('voiture');
check('règles voiture remplies avec la borne et le MultiPlus-II', strpos($v[0]['alors'], 'Courant borne') !== false && strpos($v[0]['alors'], 'Charger only') !== false && strpos($v[0]['alors'], 'Démarrer') !== false, $v[0]['alors']);
check('règles types valides', empty($n->checkRule(array_merge($v[1], ['on' => 1]))['errors']), json_encode($n->checkRule($v[1])));

echo "Version simple : cartes appareils\n";
$c = new ollamaAgent(); $c->setEqType_name('ollamaAgent')->setName('Énergie simple')->setIsEnable(1);
foreach (['agent_type' => 'energie', 'en_presence' => tag($pres) . ' ; =1', 'en_has_heat' => 1, 'en_heat_run' => tag($soff), 'en_heat_stop' => tag($son), 'en_heat_surplus' => 1500,
          'en_has_wh' => 1, 'en_has_ev' => 1, 'en_night_msg' => 0] as $k => $v) { $c->setConfiguration($k, $v); }
$c->save();
$miss = [];
$dr = $c->deviceRules($miss);
check('carte chauffage → 3 règles en phrases', count(array_filter($dr, function ($r) { return $r['groupe'] === 'Chauffage'; })) == 3, json_encode(array_column($dr, 'phrase'), JSON_UNESCAPED_UNICODE));
check('phrase lisible', strpos($dr[0]['phrase'], 'Chauffage en marche quand tu es là') === 0, $dr[0]['phrase']);
check('ce qui manque est dit (chauffe-eau, voiture)', (bool)preg_grep('/Chauffe-eau/', $miss) && (bool)preg_grep('/Voiture/', $miss), json_encode($miss, JSON_UNESCAPED_UNICODE));
check('plus de mode observation : l\'agent pilote', $c->pilotMode() === 'piloter' && $c->energyEnabled());
$st->value = 1; $pres->value = 1; $son->executed = []; $soff->executed = [];
$c->setConfiguration('en_has_wh', 0); $c->setConfiguration('en_has_ev', 0);
$e->setEnergyRules([]); // l'autre agent ne tient plus la PAC
$pv = $c->preview();
check('« Que ferais-tu maintenant ? » en phrases', $pv['regles'][0]['phrase'] === $dr[0]['phrase'] && $pv['regles'][0]['vraie'] && strpos($pv['regles'][0]['maintenant'], 'Lancerait') !== false && $pv['mode'] === 'piloter', json_encode($pv['regles'][0], JSON_UNESCAPED_UNICODE));
$c->setConfiguration('en_mode', 'piloter');
$c->energyTick();
check('mode piloter : PAC remise en marche', count($soff->executed) == 1);
foreach (['en_th_temp' => tag($tc), 'en_th_ext' => tag($ec), 'en_th_pmax' => 2000] as $k => $v) { $c->setConfiguration($k, $v); }
check('maison apprise avec la seule carte Chauffage (marche = state 0)', strpos($c->learnHouse(), 'marche/arrêt') !== false && abs($c->thermalModel()['k'] - 0.05) < 0.01);

echo "Chauffe-eau sans va-et-vient\n";
$whc = cmd::fake('jMQTT', 'Chauffe-eau', 'température', 'action', 'slider');
$socW = mk(eqn('victron', 'Batterie W'), 'Charge', 'info', 'numeric', 'socw'); $socW->value = 98;
$gridW = mk($socW->eq, 'Grid', 'info', 'numeric', 'gridw'); $gridW->value = -900;
$w = new ollamaAgent(); $w->setEqType_name('ollamaAgent')->setName('Énergie CE')->setIsEnable(1);
foreach (['agent_type' => 'energie', 'en_mode' => 'piloter', 'en_soc' => tag($socW), 'en_grid' => tag($gridW), 'en_has_wh' => 1, 'en_wh_cmd' => tag($whc), 'en_night_msg' => 0] as $k => $v) { $w->setConfiguration($k, $v); }
$w->save();
$w->energyTick();
$st3 = ollamaAgent::cfgJson('en_rules_state_' . $w->getId());
foreach ($st3 as $k => $x) { if ($x['s']) { $st3[$k]['s'] = time() - 1300; } }
config::save('en_rules_state_' . $w->getId(), json_encode($st3), 'ollamaAgent');
$w->energyTick();
check('surplus depuis 20 min : 60 °C', end($whc->executed)['slider'] == 60, json_encode($whc->executed));
$gridW->value = -100; clearGap(); $w->energyTick();
check('le chauffe-eau mange le surplus (plus que 100 W renvoyés) : reste à 60 °C', end($whc->executed)['slider'] == 60 && count($whc->executed) == 1, json_encode($whc->executed));
$gridW->value = 400; clearGap(); $w->energyTick();
check('on achète 400 W : retour à 50 °C', end($whc->executed)['slider'] == 50, json_encode($whc->executed));

echo "Chauffage sur le surplus sans va-et-vient (absent)\n";
$c->setConfiguration('en_has_heat', 0); $c->save();
$h = new ollamaAgent(); $h->setEqType_name('ollamaAgent')->setName('Énergie PAC')->setIsEnable(1);
foreach (['agent_type' => 'energie', 'en_presence' => tag($pres) . ' ; =1', 'en_soc' => tag($socW), 'en_grid' => tag($gridW), 'en_has_heat' => 1, 'en_heat_run' => tag($soff), 'en_heat_stop' => tag($son),
          'en_heat_surplus' => 1500, 'en_heat_preheat_return' => 0, 'en_night_msg' => 0, 'en_return_time' => date('H:i', time() + 8 * 3600)] as $k => $v) { $h->setConfiguration($k, $v); }
$h->save();
$pres->value = 0; $st->value = 1; $st->vdate = date('Y-m-d H:i:s', time() - 3600); $socW->value = 100; $gridW->value = -2000; $soff->executed = []; $son->executed = [];
$h->energyVars(true); $h->energyTick();
$st3 = ollamaAgent::cfgJson('en_rules_state_' . $h->getId());
foreach ($st3 as $k => $x) { if ($x['s']) { $st3[$k]['s'] = time() - 700; } }
config::save('en_rules_state_' . $h->getId(), json_encode($st3), 'ollamaAgent');
clearGap(); $h->energyVars(true); $h->energyTick();
check('2000 W renvoyés depuis 10 min : PAC en marche', count($soff->executed) == 1, json_encode([$soff->executed, $son->executed]));
$son->executed = []; $st->value = 0; $st->vdate = date('Y-m-d H:i:s', time() + 20); $gridW->value = -500;
clearGap(); $h->energyVars(true); $h->energyTick();
check('la PAC mange le surplus (500 W renvoyés) : elle continue', count($son->executed) == 0, json_encode($son->executed));
$gridW->value = 300;
clearGap(); $h->energyVars(true); $h->energyTick();
check('on achète au réseau : la règle d\'absence l\'arrête (pas pris pour un changement à la main)', count($son->executed) == 1, json_encode($son->executed));
$st->value = 1; $st->vdate = date('Y-m-d H:i:s', time() + 40);
clearGap(); $h->energyVars(true); $h->energyTick();
check('arrêtée : rien de plus', count($son->executed) == 1 && count($soff->executed) == 1);
$pres->value = 1;

echo "Conseil IA (dossier)\n";
$c->setConfiguration('en_follow', tag($st) . "\n" . tag($tc) . "\n" . tag($pres));
$dos = $c->adviceDossier();
check('dossier : prévision, habitudes, historiques', strpos($dos, 'PRÉVISION') !== false && strpos($dos, 'HABITUDES') !== false && strpos($dos, 'HISTORIQUES') !== false, mb_substr($dos, 0, 300));
check('historique résumé par heure (semaine / week-end) et hier', strpos($dos, 'moyenne par heure en semaine') !== false && strpos($dos, 'hier :') !== false, $dos);
check('sens de l\'état PAC expliqué à l\'IA', strpos($dos, '0 = chauffage en marche, 1 = chauffage arrêté') !== false);
check('commande sans historique signalée', strpos($dos, 'pas d\'historique') !== false);
check('habitude repérée sur l\'état de la PAC', (bool)preg_grep('/state\] passe à 0 \(chauffage en marche\) vers 6h00/', $c->habitFacts()), json_encode($c->habitFacts(), JSON_UNESCAPED_UNICODE));
$c->setConfiguration('en_advice_time', date('H:i', time() + 3600));
$c->adviceTick();
check('conseil du matin : pas avant l\'heure', config::byKey('en_advice_date_' . $c->getId(), 'ollamaAgent', '') === '');

echo "Majordome version simple\n";
$mj = new ollamaAgent(); $mj->setEqType_name('ollamaAgent')->setName('Majordome 2')->setIsEnable(1);
foreach (['agent_type' => 'majordome', 'hm_depart_lights' => 1, 'hm_alarm_lights' => 1] as $k => $v) { $mj->setConfiguration($k, $v); }
$mj->save();
$miss = [];
$mr = $mj->deviceRules($miss);
check('départ → lumières ; alarme sans commande → signalé', count($mr) == 1 && (bool)preg_grep('/Alarme/', $miss), json_encode([$mr, $miss], JSON_UNESCAPED_UNICODE));

echo "Temps réel (démon)\n";
$w = $e->realtimeWatch();
check('écoute présence, température et état PAC', in_array($pres->getId(), $w) && in_array($tc->getId(), $w) && in_array($st->getId(), $w), json_encode($w));
check('n\'écoute pas les commandes action', !in_array($soff->getId(), $w));
check('n\'écoute pas les commandes de Majord\'IA (pas de boucle de réévaluation)', empty(array_filter($w, function ($id) { $c = cmd::byId($id); return is_object($c->getEqLogic()) && $c->getEqLogic()->getEqType_name() == 'ollamaAgent'; })));
$map = ollamaAgent::realtimeMap();
check('carte : la présence réveille l\'Énergie et le Majordome', in_array($e->getId(), $map[$pres->getId()] ?? []) && in_array($m->getId(), $map[$pres->getId()] ?? []), json_encode($map[$pres->getId()] ?? []));
$stt = ['dirty' => [], 'last' => []];
$ev = [['name' => 'cmd::update', 'option' => ['cmd_id' => $pres->getId(), 'value' => 0]], ['name' => 'eqLogic::update', 'option' => []]];
$due = ollamaAgent::realtimeDispatch($ev, $map, $stt, 1000, [$e->getId() => 20, $m->getId() => 20]);
check('changement de présence → les deux agents réévalués tout de suite', in_array($e->getId(), $due) && in_array($m->getId(), $due));
$due = ollamaAgent::realtimeDispatch([["name" => "cmd::update", "option" => ["cmd_id" => $tc->getId()]]], $map, $stt, 1005, [$e->getId() => 20, $m->getId() => 20]);
check('nouveau changement 5 s après : attend (pas de rafale)', !in_array($e->getId(), $due));
$due = ollamaAgent::realtimeDispatch([], $map, $stt, 1021, [$e->getId() => 20, $m->getId() => 20]);
check('… puis réévalué dès que les 20 s sont passées', in_array($e->getId(), $due));
$prio = ollamaAgent::realtimePriority($map);
check('présence (binaire) prioritaire, température (numérique) non', isset($prio[$pres->getId()]) && !isset($prio[$tc->getId()]));
$stP = ['dirty' => [], 'last' => [$e->getId() => 1000]];
$due = ollamaAgent::realtimeDispatch([['name' => 'cmd::update', 'option' => ['cmd_id' => $tc->getId(), 'value' => 30]]], $map, $stP, 1010, [$e->getId() => 60], 0, [], $prio);
check('mesure 10 s après un passage : attend le délai de 60 s', !in_array($e->getId(), $due));
$due = ollamaAgent::realtimeDispatch([['name' => 'cmd::update', 'option' => ['cmd_id' => $pres->getId(), 'value' => 1]]], $map, $stP, 1012, [$e->getId() => 60], 0, [], $prio);
check('départ / arrivée 12 s après un passage : réévalué tout de suite', in_array($e->getId(), $due));
$stEmpty = ['dirty' => [], 'last' => []];
$due = ollamaAgent::realtimeDispatch([['name' => 'cmd::update', 'option' => ['cmd_id' => 999999]]], $map, $stEmpty, 2000);
check('commande non écoutée : rien', empty($due));
$st2 = ['dirty' => [], 'last' => [$e->getId() => 5000]];
check('passage régulier : rien avant 60 s', empty(ollamaAgent::realtimeDispatch([], $map, $st2, 5050, [], 60, [$e->getId()])));
check('passage régulier : chaque minute même sans changement', ollamaAgent::realtimeDispatch([], $map, $st2, 5061, [], 60, [$e->getId()]) === [$e->getId()]);
$st3 = ['dirty' => [], 'last' => [], 'val' => []];
$tid = $tc->getId();
ollamaAgent::realtimeDispatch([['name' => 'cmd::update', 'option' => ['cmd_id' => $tid, 'value' => 2000]]], $map, $st3, 7000, [$e->getId() => 60]);
check('petite variation (2000 → 2040 W) : ignorée', !in_array($e->getId(), ollamaAgent::realtimeDispatch([['name' => 'cmd::update', 'option' => ['cmd_id' => $tid, 'value' => 2040]]], $map, $st3, 7100, [$e->getId() => 60])));
check('vrai changement (2000 → 2300 W) : réévalué', in_array($e->getId(), ollamaAgent::realtimeDispatch([['name' => 'cmd::update', 'option' => ['cmd_id' => $tid, 'value' => 2300]]], $map, $st3, 7200, [$e->getId() => 60])));
check('binaire 0 → 1 : toujours un changement', ollamaAgent::realtimeSignificant(0, 1) && !ollamaAgent::realtimeSignificant(1, 1));
check('température 20 → 20,4 °C ignorée, 20 → 21 °C retenue', !ollamaAgent::realtimeSignificant(20, 20.4) && ollamaAgent::realtimeSignificant(20, 21));
$st4 = ['dirty' => [], 'last' => [$e->getId() => 8000, $m->getId() => 8000]];
$due = ollamaAgent::realtimeDispatch([], $map, $st4, 8061, [], [$e->getId() => 60, $m->getId() => 300], [$e->getId(), $m->getId()]);
check('passage régulier par agent : 60 s pour l\'un, 300 s pour l\'autre', $due === [$e->getId()], json_encode($due));
check('période d\'un agent : 60 ou 300 s', in_array($e->realtimePeriod(), [60, 300], true));
check('démon arrêté : le cron fait les passages', !ollamaAgent::deamonAlive());
check('un seul passage à la fois (démon + cron)', $e->tickLock() && !$e->tickLock());
$e->tickUnlock();
check('verrou relâché', $e->tickLock()); $e->tickUnlock();

echo "Majordome recentré : il s'appuie sur les autres agents\n";
$e->checkAndUpdateCmd('en_decision', 'Chauffe-eau lancé sur le surplus');
$e->checkAndUpdateCmd('reponse', 'Lance la machine vers 12 h, le soleil couvrira 80 %.');
file_put_contents(log::getPathToLog('ollamaAgent_journal'), '[' . date('Y-m-d H:i:s', time() - 3600) . '][INFO] : [Énergie] Énergie : cycle mémorisé — Lave-linge « Coton · 40 °C » : 0,9 kWh' . "\n"
    . '[' . date('Y-m-d H:i:s', time() - 3 * 86400) . '][INFO] : [Énergie] vieux message' . "\n"
    . '[' . date('Y-m-d H:i:s', time() - 60) . '][INFO] : [Énergie] Test : ne doit pas apparaître' . "\n");
$dg = $mj->agentsDigest();
check('résumé des autres agents : décision, dernière réponse, journal des 24 h', strpos($dg, '• Énergie (Énergie)') !== false && strpos($dg, 'Chauffe-eau lancé sur le surplus') !== false && strpos($dg, 'Lance la machine vers 12 h') !== false && strpos($dg, 'cycle mémorisé') !== false, $dg);
check('l\'agent Énergie : seulement les appareils qu\'il pilote vraiment', strpos($dg, 'Appareils qu\'il pilote (règles actives) : Arrêt PAC') !== false, $dg);
check('journal : ni les vieux messages ni les tests', strpos($dg, 'vieux message') === false && strpos($dg, 'ne doit pas') === false, $dg);
check('le majordome ne se résume pas lui-même', strpos($dg, '• ' . $mj->getName() . ' ') === false && strpos($dg, '(Majordome') === false, $dg);
$old = "07:00;1-5;Briefing du matin : agenda du jour et repas du jour. Court.\n12:00;5;Liste de courses de la semaine, rangée par rayon, avant les courses de cet après-midi.\n19:00;*;Ma routine à moi";
$new = ollamaAgent::migrateRoutines($old);
check('anciens rendez-vous : résumé à partir des agents, courses retirées, les tiens gardés', strpos($new, 'Résumé du matin à partir des autres agents') !== false && strpos($new, 'Liste de courses') === false && strpos($new, 'Ma routine à moi') !== false, $new);
$mj2 = new ollamaAgent(); $mj2->setEqType_name('ollamaAgent')->setName('Majordome neuf')->setIsEnable(1); $mj2->setConfiguration('agent_type', 'majordome'); $mj2->save();
check('nouveau majordome : pas de liste de courses (agent Repas)', strpos($mj2->getConfiguration('schedules'), 'courses') === false && $mj2->getConfiguration('routines_v3') == 1);
echo "Rendez-vous sans rien à dire, alertes passées\n";
$wa = new cmd(); $wa->eq = eqn('jeewhatsapp', 'WA2'); $wa->name = 'Envoyer'; $wa->type = 'action'; $wa->subType = 'message'; $wa->logicalId = 'send2'; $wa->save();
$mj2->setConfiguration('notify_cmd', tag($wa)); $mj2->save();
$fin = new ReflectionMethod($mj2, 'finishRequest'); $fin->setAccessible(true);
$fin->invoke($mj2, 'RIEN', false, '', microtime(true), ['source' => 'schedule']);
check('rendez-vous programmé, réponse « RIEN » : aucun message', count($wa->executed) == 0, json_encode($wa->executed, JSON_UNESCAPED_UNICODE));
$fin->invoke($mj2, 'Machine à lancer vers 12 h.', false, '', microtime(true), ['source' => 'schedule']);
check('rendez-vous avec quelque chose à dire : envoyé', count($wa->executed) == 1);
$vis = new ollamaAgent(); $vis->setEqType_name('ollamaAgent')->setName('Agent Vision')->setIsEnable(1); $vis->setConfiguration('agent_type', 'vision'); $vis->save();
$vis->checkAndUpdateCmd('reponse', 'INTRUSION : un homme en pull noir');
file_put_contents(log::getPathToLog('ollamaAgent_journal'), '[' . date('Y-m-d H:i:s', time() - 600) . '][INFO] : [Agent Vision] Intrusion : Caméra garage → INTRUSION' . "\n", FILE_APPEND);
$dg = $mj->agentsDigest();
check('pas d\'alertes passées dans le résumé des agents (Vision)', strpos($dg, 'pull noir') === false && strpos($dg, 'Caméra garage → INTRUSION') === false, $dg);
check('consignes : « je suis là dans 10 min » = retour', strpos(ollamaAgent::MAJORDOME_ROLE, '« je suis là dans 10 min »') !== false && strpos(ollamaAgent::MAJORDOME_ROLE, 'une seule question courte') !== false);
check('consignes : ni alertes passées ni propositions non demandées', strpos(ollamaAgent::MAJORDOME_ROLE, 'alertes passées') !== false && strpos(ollamaAgent::MAJORDOME_ROLE, 'qu\'on ne t\'a pas demandée') !== false);

echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
