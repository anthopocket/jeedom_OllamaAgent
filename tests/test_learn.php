<?php
/* Tests de l'apprentissage : la maison (perte, kWh/°C, préchauffage) et les habitudes */
require_once getenv('JT_ROOT') . '/plugins/ollamaAgent/core/class/ollamaAgent.class.php';
$ok = 0; $ko = 0;
function check($label, $cond, $detail = '') { global $ok, $ko; if ($cond) { $ok++; echo "  ok   $label\n"; } else { $ko++; echo "  ÉCHEC $label" . ($detail !== '' ? " → $detail" : '') . "\n"; } }
function tag($c) { return '#' . $c->getId() . '#'; }
function mkcmd($eq, $name, $type, $sub, $lid) { $c = new cmd(); $c->eq = $eq; $c->name = $name; $c->type = $type; $c->subType = $sub; $c->logicalId = $lid; $c->save(); return $c; }

echo "La maison (calcul)\n";
// maison simulée : perd 5 % de l'écart par heure, gagne 0,5 °C par kWh ; chauffe 2 kW de 6 h à 9 h et de 17 h à 22 h
$from = strtotime('today') - 14 * 86400; $to = strtotime('today');
$tin = []; $text = []; $pw = []; $T = 19.0;
for ($t = $from; $t <= $to; $t += 3600) {
    $h = (int)date('G', $t); $Te = 5 + 3 * sin($h / 24 * 6.28);
    $P = ($h >= 6 && $h < 9) || ($h >= 17 && $h < 22) ? 2000 : 0;
    $tin[] = [$t, round($T, 2)]; $text[] = [$t, round($Te, 2)]; $pw[] = [$t + 60, $P];
    $T = $T + 0.5 * $P / 1000 - 0.05 * ($T - $Te);
}
$fit = ollamaAgentLearn::thermalFit($tin, $text, $pw, $from, $to);
check('perte apprise (k ≈ 0,05)', abs($fit['k'] - 0.05) < 0.01, json_encode($fit));
check('kWh pour 1 °C appris (≈ 2)', abs($fit['kwh_degre'] - 2) < 0.3, json_encode($fit));
check('puissance de chauffe apprise (2000 W)', $fit['pmax'] == 2000);
$cool = ollamaAgentLearn::coolTo(20, 5, 0.05, 8);
check('refroidissement sur 8 h (20 → ~15,1 °C)', abs($cool - (5 + 15 * exp(-0.4))) < 0.01);
$min = ollamaAgentLearn::heatMinutes(16, 20, 5, 0.05, 0.5, 2000);
check('minutes de chauffe 16 → 20 °C (4 °C à 0,35 °C/h ≈ 686 min)', $min == 686, (string)$min);
check('chauffage trop faible : null', ollamaAgentLearn::heatMinutes(10, 20, -10, 0.1, 0.1, 500) === null);

echo "Habitudes (calcul)\n";
$ch = [];
for ($d = 13; $d >= 0; $d--) {
    $day = strtotime('today') - $d * 86400;
    if ((int)date('N', $day) <= 5) { $ch[] = [$day + 7 * 3600 + (10 + $d) * 60, '1']; $ch[] = [$day + 8 * 3600, '0']; }
    if ($d % 5 == 0) { $ch[] = [$day + 15 * 3600, '1']; }
}
usort($ch, function ($a, $b) { return $a[0] <=> $b[0]; });
$hab = ollamaAgentLearn::timeHabits($ch, strtotime('today') - 13 * 86400, strtotime('today') + 86399);
$on = array_values(array_filter($hab, function ($h) { return $h['valeur'] === '1'; }));
check('allumage vers 7h en semaine trouvé', count($on) == 1 && $on[0]['quand'] === 'semaine' && $on[0]['minute'] >= 7 * 60 + 10 && $on[0]['minute'] <= 7 * 60 + 25, json_encode($hab));
check('geste rare (15h, 3 fois) ignoré', count($on) == 1);
$dep = [1000, 50000, 90000, 130000, 170000];
$chg = [[1100, '0'], [50300, '0'], [90100, '0'], [130200, '0'], [200000, '0']];
$eh = ollamaAgentLearn::eventHabits($dep, $chg);
check('en partant : éteint 4 fois sur 5', count($eh) == 1 && $eh[0]['fois'] == 4 && $eh[0]['sur'] == 5, json_encode($eh));

echo "Agent Énergie\n";
$eqL = new eqLogic(); $eqL->setEqType_name('virtual')->setName('Lumière salon')->setIsEnable(1); $eqL->save();
$state = mkcmd($eqL, 'Etat', 'info', 'binary', 'etat');
$lon = mkcmd($eqL, 'On', 'action', 'other', 'on'); $lon->link = $state->getId();
$loff = mkcmd($eqL, 'Off', 'action', 'other', 'off'); $loff->link = $state->getId();
history::$data[$state->getId()] = array_merge([[strtotime('today') - 14 * 86400, '0']], $ch);
$eqP = new eqLogic(); $eqP->setEqType_name('owntracks')->setName('GEO')->setIsEnable(1); $eqP->save();
$pres = mkcmd($eqP, 'Présence', 'info', 'binary', 'presence'); $pres->value = 1;
$room = mkcmd($eqP, 'Température Salon', 'info', 'numeric', 'tsalon'); $room->value = 19;
$work = mkcmd($eqP, 'Travail', 'info', 'binary', 'travail'); $work->value = 1; // jour de travail forcé : le test ne dépend pas du jour de la semaine
$ext = mkcmd($eqP, 'T ext', 'info', 'numeric', 'text'); $ext->value = 5;
$pac = mkcmd($eqP, 'Puissance PAC', 'info', 'numeric', 'ppac');
$tinS = array_map(function ($p) { return $p; }, $tin);
history::$data[$room->getId()] = $tin; history::$data[$ext->getId()] = $text; history::$data[$pac->getId()] = $pw;
$a = new ollamaAgent(); $a->setEqType_name('ollamaAgent')->setName('Énergie')->setIsEnable(1);
foreach (['agent_type' => 'energie', 'en_presence' => tag($pres) . ' ; =1', 'en_hab_cmds' => tag($state), 'en_th_temp' => tag($room), 'en_th_ext' => tag($ext), 'en_th_power' => tag($pac), 'en_th_target' => '20', 'en_return_time' => '18:00', 'en_workday' => tag($work) . ' ; =1'] as $k => $x) { $a->setConfiguration($k, $x); }
$a->save();
// historique décalé d'un jour pour couvrir « les 14 derniers jours »
foreach ([$room, $ext, $pac] as $c) { history::$data[$c->getId()] = array_map(function ($p) { return [$p[0] + 86400 - 3600, $p[1]]; }, history::$data[$c->getId()]); }
$nRules = count($a->energyRules());
$txt = $a->energyLearn();
check('maison apprise depuis l\'historique', strpos($txt, 'kWh pour gagner 1 °C') !== false && $a->thermalModel()['k'] !== null, $txt);
$props = $a->habitProposals();
$p = array_values(array_filter($props, function ($x) { return strpos($x['key'], '_1_') !== false; }))[0] ?? null;
check('habitude proposée avec la commande On liée', $p && $p['rule']['alors'] === tag($lon) && strpos($p['rule']['si'], 'jour <= 5') !== false && strpos($p['rule']['si'], 'present') !== false, json_encode($props, JSON_UNESCAPED_UNICODE));
check('règle proposée valide', $p && empty($a->checkRule($p['rule'])['errors']), json_encode($p ? $a->checkRule($p['rule']) : []));
check('rien appliqué tout seul', count($lon->executed) == 0 && count($a->energyRules()) == $nRules);
$a->dropHabit($p['key'], true);
$a->learnHabits();
check('« Ignorer » : plus proposée', !in_array($p['key'], array_column($a->habitProposals(), 'key')));

$a->setConfiguration('en_th_loss', '0,5'); $a->setConfiguration('en_th_kwh_deg', '2'); $a->setConfiguration('en_th_pmax', '4000');
$m = $a->thermalModel();
check('valeurs à la main prioritaires', abs($m['k'] - 0.05) < 1e-9 && abs($m['a'] - 0.5) < 1e-9 && strpos($m['source'], 'saisi') !== false, json_encode($m));
config::save('en_test_now', strtotime('today 09:00'), 'ollamaAgent');
$tv = $a->thermalVars();
check('température prévue au retour (19 °C à 9h → 13,9 °C à 18h)', abs($tv['temp_retour'][0] - 13.9) < 0.11, json_encode($tv));
check('préchauffage : 6,1 °C à 1,4 °C/h ≈ 4h20 → vers 13h40', $tv['heure_prechauffage'][0] >= 1330 && $tv['heure_prechauffage'][0] <= 1350, json_encode([$tv['heure_prechauffage'], $tv['minutes_prechauffage']]));
$work->value = 0; $tvR = $a->thermalVars();
check('jour de repos : pas de préchauffage à l\'heure habituelle', (int)$tvR['heure_prechauffage'][0] === 0, json_encode($tvR['heure_prechauffage']));
$work->value = 1;
// préchauffage lancé : gardé même si la maison chauffe et que l'heure calculée recule (pas de marche / arrêt / marche)
$pres->value = 0; $oldT = $room->value;
for ($t = strtotime('today 14:00'); $t < strtotime('today 18:00'); $t += 300) { // jusqu'à l'heure du lancement
    config::save('en_test_now', $t, 'ollamaAgent');
    $tv1 = $a->thermalVars();
    if ($tv1['heure_prechauffage'][0] > 0 && (int)date('Gi', $t) >= $tv1['heure_prechauffage'][0]) {
        break;
    }
}
$t1 = $t;
$room->value = 19.8;
config::save('en_test_now', $t1 + 1800, 'ollamaAgent');
$tv2 = $a->thermalVars();
check('préchauffage lancé : gardé jusqu\'au retour', $tv1['heure_prechauffage'][0] > 0 && $tv2['heure_prechauffage'][0] === $tv1['heure_prechauffage'][0] && $tv2['heure_prechauffage'][0] <= (int)date('Gi', $t1), json_encode([$tv1['heure_prechauffage'], $tv2['heure_prechauffage'], $tv2['minutes_prechauffage']]));
$pres->value = 1; $room->value = $oldT;
$a->thermalVars();
check('rentré : préchauffage remis à zéro', config::byKey('en_preheat_' . $a->getId(), 'ollamaAgent', '') === '');
config::save('en_test_now', 0, 'ollamaAgent');
check('variables dispo dans les règles', isset($a->energyVars(true)['heure_prechauffage']) && isset($a->energyVars()['depuis_depart']));

echo "Départ / retour\n";
$v = $a->presenceVars();
check('présent : depuis_depart = 9999', $v['depuis_depart'][0] == 9999);
$pres->value = 0; $v = $a->presenceVars();
check('parti à l\'instant : depuis_depart = 0', $v['depuis_depart'][0] == 0 && $v['depuis_retour'][0] == 9999, json_encode($v));
$pres->value = 1; $v = $a->presenceVars();
check('rentré : depuis_retour = 0', $v['depuis_retour'][0] == 0);

echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
