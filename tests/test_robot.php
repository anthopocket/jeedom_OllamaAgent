<?php
/* Tests : agent Robot ménage (aspirateur Roborock) — créneaux, alertes, ordres par message. */
define('OA_TESTS', 1);
require_once getenv('JT_ROOT') . '/plugins/ollamaAgent/core/class/ollamaAgent.class.php';
$ok = 0; $ko = 0;
function check($label, $cond, $detail = '') { global $ok, $ko; if ($cond) { $ok++; echo "  ok   $label\n"; } else { $ko++; echo "  ÉCHEC $label" . ($detail !== '' ? " → $detail" : '') . "\n"; } }
function tag($c) { return '#' . $c->getId() . '#'; }
function mk($eq, $name, $type, $sub, $lid, $v = null) { $c = new cmd(); $c->eq = $eq; $c->name = $name; $c->type = $type; $c->subType = $sub; $c->logicalId = $lid; $c->value = $v; $c->save(); return $c; }
function eqn($plugin, $name) { $e = new eqLogic(); $e->setEqType_name($plugin)->setName($name)->setIsEnable(1); $e->save(); return $e; }
if (!class_exists('owntracks')) { eval('class owntracks {}'); }
function at($when) { config::save('en_test_now', strtotime($when), 'ollamaAgent'); }

// aspirateur
$rb = eqn('roborock', 'Aspirateur Roborock');
$C = [];
foreach (['start' => 'Demarrer', 'pause' => 'Pause', 'resume' => 'Reprendre', 'start_dust_collection' => 'Vider le bac', 'stop' => 'Arreter', 'dock' => 'Rentrer base', 'set_clean_type' => 'Type nettoyage', 'clean_rooms' => 'Nettoyer des pieces', 'routine_1' => 'Routine: Balayage intensif'] as $lid => $n) {
    $C[$lid] = mk($rb, $n, 'action', $lid == 'set_clean_type' ? 'select' : ($lid == 'clean_rooms' ? 'message' : 'other'), $lid);
}
foreach (['online' => 1, 'is_cleaning' => 0, 'vacuum_has_error' => 0, 'vacuum_error_label' => '', 'dock_has_error' => 0, 'dock_error_label' => '', 'battery' => 100, 'cleaning_progress' => 0,
          'current_room' => '', 'status' => 'En charge', 'in_returning' => 0, 'is_paused' => 0, 'last_clean_end' => '', 'last_clean_complete' => 1,
          'clear_water_empty' => 0, 'dirty_water_full' => 0, 'dust_bag_alert' => 0, 'main_brush_pct' => 80, 'side_brush_pct' => 80, 'filter_pct' => 80, 'moproller_pct' => 80, 'sensor_pct' => 80] as $lid => $v) {
    $C[$lid] = mk($rb, $lid, 'info', is_int($v) ? 'numeric' : 'string', $lid, $v);
}
// présence, zone de travail, envoi
$geo = eqn('owntracks', 'GEO');
$pres = mk($geo, 'Présence', 'info', 'binary', 'presence', 0);
$work = mk($geo, 'travail Airbus', 'info', 'binary', 'lieu_x', 0);
$send = mk(eqn('whatsapp', 'Moi'), 'Envoyer', 'action', 'message', 'send');
$en = new ollamaAgent(); $en->setEqType_name('ollamaAgent')->setName('Énergie')->setIsEnable(1);
$en->setConfiguration('agent_type', 'energie'); $en->setConfiguration('en_presence', tag($pres) . ' ; =1'); $en->save();
$a = new ollamaAgent(); $a->setEqType_name('ollamaAgent')->setName('Robot')->setIsEnable(1);
foreach (['agent_type' => 'robot', 'rb_eq' => $rb->getId(), 'rb_slots' => "10:00 Routine: Balayage intensif\n13:00 vac_and_mop", 'notify_cmd' => tag($send)] as $k => $v) { $a->setConfiguration($k, $v); }
$a->save();
function msgs() { global $send; $m = array_column($send->executed, 'message'); $send->executed = []; return $m; }
function runs() { global $C; $n = []; foreach (['start', 'routine_1', 'set_clean_type', 'stop', 'dock', 'clean_rooms'] as $k) { $n[$k] = count($C[$k]->executed); } return $n; }
function reset_runs() { global $C; foreach ($C as $c) { $c->executed = []; } }

echo "Créneaux les jours de travail\n";
at('2026-12-21 09:00'); // lundi (pas de plugin Réveil ici : lundi = travail)
ollamaAgent::robotTick();
check('9h : rien', array_sum(runs()) === 0);
at('2026-12-21 10:00');
ollamaAgent::robotTick();
check('10h, pas encore passé au travail : rien', array_sum(runs()) === 0, $a->robotBlocked());
$work->value = 1; at('2026-12-21 10:05');
ollamaAgent::robotTick();
check('10h05 au travail : routine « Balayage intensif » lancée', runs()['routine_1'] === 1 && runs()['start'] === 0, json_encode(runs()));
$work->value = 0; $C['is_cleaning']->value = 1; at('2026-12-21 10:06');
ollamaAgent::robotTick();
check('une seule fois pour ce créneau', runs()['routine_1'] === 1);
$C['is_cleaning']->value = 0; reset_runs();
at('2026-12-21 13:00'); $pres->value = 1;
ollamaAgent::robotTick();
check('13h, rentré déjeuner : il attend', array_sum(runs()) === 0, $a->robotBlocked());
at('2026-12-21 13:20'); $pres->value = 0;
ollamaAgent::robotTick();
check('13h20, reparti : aspiration + lavage (type vac_and_mop puis Démarrer)', runs()['set_clean_type'] === 1 && ($C['set_clean_type']->executed[0]['select'] ?? '') === 'vac_and_mop' && runs()['start'] === 1, json_encode(runs()));
reset_runs();
at('2026-12-22 13:40'); config::save('rb_work_seen', '2026-12-22', 'ollamaAgent');
ollamaAgent::robotTick();
check('plus de 30 min après le créneau : rien', array_sum(runs()) === 0);
at('2026-12-26 10:00'); $work->value = 1; // samedi
ollamaAgent::robotTick();
check('samedi au travail (zone « travail… ») : lancé, tu travailles', runs()['routine_1'] === 1);
$work->value = 0; reset_runs();
at('2026-12-27 10:00'); // dimanche
ollamaAgent::robotTick();
check('dimanche : rien', array_sum(runs()) === 0);
at('2026-12-28 10:00'); config::save('rb_work_seen', '2026-12-28', 'ollamaAgent'); $C['vacuum_has_error']->value = 1;
ollamaAgent::robotTick();
check('robot en erreur : rien lancé', runs()['routine_1'] === 0);
$C['vacuum_has_error']->value = 0; msgs();

echo "Alertes : un message par souci\n";
$C['vacuum_has_error']->value = 1; $C['vacuum_error_label']->value = 'Brosse principale coincée';
ollamaAgent::robotTick();
$m = msgs();
check('erreur : « 🤖 … erreur robot : Brosse principale coincée »', count($m) === 1 && strpos($m[0], 'erreur robot : Brosse principale coincée') !== false, json_encode($m));
ollamaAgent::robotTick();
check('toujours en erreur : pas de répétition', msgs() === []);
$C['vacuum_has_error']->value = 0; ollamaAgent::robotTick();
check('erreur réglée : pas de message', msgs() === []);
$C['dirty_water_full']->value = 1; $C['filter_pct']->value = 8;
ollamaAgent::robotTick();
$m = msgs();
check('bac d\'eau sale plein + filtre à 8 % : un seul message', count($m) === 1 && strpos($m[0], 'bac d\'eau sale plein') !== false && strpos($m[0], 'filtre à 8 %') !== false, json_encode($m));
ollamaAgent::robotTick();
check('pas de répétition', msgs() === []);
$C['dirty_water_full']->value = 0; $C['filter_pct']->value = 100; ollamaAgent::robotTick(); msgs();

echo "Par message\n";
config::remove('en_test_now', 'ollamaAgent');
reset_runs();
check('« lance le robot » : Démarrer', ollamaAgent::robotAnswer('lance le robot') === '👍 Ménage lancé.' && runs()['start'] === 1);
check('« robot rentre à la base » : Rentrer base', strpos((string)ollamaAgent::robotAnswer('robot rentre à la base'), 'base') !== false && runs()['dock'] === 1);
check('« arrête l\'aspirateur » : Arrêter', ollamaAgent::robotAnswer('arrête l\'aspirateur') === '👍 Robot arrêté.' && runs()['stop'] === 1);
reset_runs();
$r = ollamaAgent::robotAnswer('@majordome lance uniquement l\'aspiration du robot');
check('« lance uniquement l\'aspiration du robot » : aspiration seule puis Démarrer', ($C['set_clean_type']->executed[0]['select'] ?? '') === 'vacuum' && runs()['start'] === 1 && strpos((string)$r, 'aspiration seule') !== false, (string)$r);
reset_runs();
$r = ollamaAgent::robotAnswer('robot lave le sol');
check('« robot lave le sol » : lavage seul', ($C['set_clean_type']->executed[0]['select'] ?? '') === 'mop' && runs()['start'] === 1, (string)$r);
reset_runs();
$r = ollamaAgent::robotAnswer('robot aspiration et lavage');
check('« aspiration et lavage » : les deux', ($C['set_clean_type']->executed[0]['select'] ?? '') === 'vac_and_mop' && runs()['start'] === 1, (string)$r);
reset_runs();
$r = ollamaAgent::robotAnswer('lance l\'aspirateur');
check('« lance l\'aspirateur » : le mode n\'est pas touché', runs()['set_clean_type'] === 0 && runs()['start'] === 1, (string)$r);
reset_runs();
$r = ollamaAgent::robotAnswer('@robot aspire dans la cuisine');
check('« aspire dans la cuisine » : aspiration seule dans la cuisine', ($C['set_clean_type']->executed[0]['select'] ?? '') === 'vacuum' && ($C['clean_rooms']->executed[0]['message'] ?? '') === 'cuisine', (string)$r);
reset_runs();
$r = ollamaAgent::robotAnswer('@robot passe dans la cuisine');
check('« @robot passe dans la cuisine » : Nettoyer des pièces « cuisine »', runs()['clean_rooms'] === 1 && ($C['clean_rooms']->executed[0]['message'] ?? '') === 'cuisine', $r);
$C['is_cleaning']->value = 1; $C['cleaning_progress']->value = 45; $C['current_room']->value = 'Salon'; $C['battery']->value = 80;
$r = ollamaAgent::robotAnswer('robot il en est où ?');
check('« il en est où ? » : état réel', strpos($r, 'En nettoyage, 45 %, Salon, batterie 80 %') !== false, $r);
check('« lance le robot » alors qu\'il nettoie : refusé, rien envoyé', strpos((string)ollamaAgent::robotAnswer('lance le robot'), 'déjà') !== false && runs()['start'] === 0);
$C['is_cleaning']->value = 0;
$r = ollamaAgent::robotAnswer('@majordome ou est roborock?');
check('« @majordome où est roborock ? » : l\'agent Robot répond (pas Vision)', strpos((string)$r, '🤖') === 0, (string)$r);
check('message sans robot : pas pour lui', ollamaAgent::robotAnswer('lance le chauffage') === null);
check('« passe dans la cuisine » sans @robot : pas pour lui', ollamaAgent::robotAnswer('passe dans la cuisine') === null);
check('dossier de l\'IA de l\'agent Robot : état réel', strpos((function () { $r = new ReflectionMethod($this, 'injectedContext'); $r->setAccessible(true); return $r->invoke($this); })->call($a), 'ROBOT MAINTENANT') !== false);

echo "Deux robots\n";
$rb2 = eqn('roborock', 'Roborock Étage');
$C2 = [];
foreach (['start' => 'Demarrer', 'stop' => 'Arreter', 'dock' => 'Rentrer base', 'clean_rooms' => 'Nettoyer des pieces'] as $lid => $n) { $C2[$lid] = mk($rb2, $n, 'action', $lid == 'clean_rooms' ? 'message' : 'other', $lid); }
foreach (['online' => 1, 'is_cleaning' => 0, 'vacuum_has_error' => 0, 'battery' => 60, 'status' => 'En charge'] as $lid => $v) { $C2[$lid] = mk($rb2, $lid, 'info', is_int($v) ? 'numeric' : 'string', $lid, $v); }
$a2 = new ollamaAgent(); $a2->setEqType_name('ollamaAgent')->setName('Robot étage')->setIsEnable(1);
$a2->setConfiguration('agent_type', 'robot'); $a2->setConfiguration('rb_eq', $rb2->getId()); $a2->save();
reset_runs();
$r = ollamaAgent::robotAnswer('lance les robots');
check('« lance les robots » : les deux démarrent', runs()['start'] === 1 && count($C2['start']->executed) === 1, $r);
$r = ollamaAgent::robotAnswer('robot étage rentre à la base');
check('« robot étage rentre à la base » : seulement celui de l\'étage', count($C2['dock']->executed) === 1 && runs()['dock'] === 0, $r);
$r = ollamaAgent::robotAnswer('robot passe dans la cuisine');
check('pièce sans dire lequel : il demande lequel', strpos($r, 'Lequel') !== false && runs()['clean_rooms'] === 0, $r);
$r = ollamaAgent::robotAnswer('@robotetage passe dans la chambre');
check('« @robotetage passe dans la chambre » : celui de l\'étage', count($C2['clean_rooms']->executed) === 1, $r);
$r = ollamaAgent::robotAnswer('robots ils en sont où ?');
check('« où en sont les robots ? » : une ligne par robot', substr_count($r, '🤖') === 2, $r);

echo "Façons de dire courantes : comprises par l'agent Robot (et la bonne commande)\n";
foreach (['pause' => 'Pause', 'resume' => 'Reprendre', 'locate' => 'Localiser', 'spot_clean' => 'Nettoyage ponctuel', 'sync' => 'Synchroniser', 'refresh_map' => 'Rafraichir carte',
          'start_dust_collection' => 'Vider le bac', 'stop_dust_collection' => 'Arreter vidage bac', 'child_lock_on' => 'Verr. enfant On', 'child_lock_off' => 'Verr. enfant Off',
          'led_on' => 'LED On', 'led_off' => 'LED Off', 'dnd_on' => 'NDD On', 'dnd_off' => 'NDD Off', 'reset_filter' => 'Reset filtre', 'reset_main_brush' => 'Reset brosse princ.',
          'reset_side_brush' => 'Reset brosse lat.', 'routine_2' => 'Routine: En profondeur', 'routine_3' => 'Routine: En profondeur+'] as $lid => $n) { if (!isset($C[$lid])) { $C[$lid] = mk($rb, $n, 'action', 'other', $lid); } }
foreach (['set_fan_speed' => 'select', 'set_mop_intensity' => 'select', 'set_mop_mode' => 'select', 'set_volume' => 'slider'] as $lid => $sub) { $C[$lid] = mk($rb, $lid, 'action', $sub, $lid); }
foreach (['volume' => 50, 'last_clean_duration' => 42, 'last_clean_area' => 61, 'last_clean_finish_reason' => 'Terminé'] as $lid => $v) { $C[$lid] = mk($rb, $lid, 'info', 'numeric', $lid, $v); }
$C['last_clean_end']->value = '2026-12-24 10:42';
$seen = [];
foreach (ollamaAgentMessaging::phrases() as $p) {
    if ($p[2] !== 'robot') { continue; }
    if (isset($seen[$p[0]]) && $seen[$p[0]] !== $p[1]) { check('« ' . $p[0] . ' » en double avec un autre sens', false, $seen[$p[0]] . ' / ' . $p[1]); }
    $seen[$p[0]] = $p[1];
    reset_runs();
    $r = ollamaAgent::robotAnswer($p[1]);
    $want = $p[3] ?? '';
    if ($want === '' ) { $good = $r !== null; }
    elseif ($want === 'info') { $good = $r !== null && count($C['start']->executed) + count($C['stop']->executed) === 0; }
    elseif ($want === 'routine') { $good = $r !== null && (count($C['routine_1']->executed) + count($C['routine_2']->executed) + count($C['routine_3']->executed)) === 1; }
    else { $good = $r !== null && count($C[$want]->executed) === 1; }
    check('« ' . $p[0] . ' » → « ' . $p[1] . ' »' . ($want !== '' ? ' → ' . $want : ''), $good, (string)$r);
}
echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
