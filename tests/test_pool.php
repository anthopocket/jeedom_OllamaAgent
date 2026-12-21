<?php
/* Tests : agent Piscine — filtration du jour (temps de la sonde, surplus, rattrapage), hivernage, main, alertes. */
define('OA_TESTS', 1);
require_once getenv('JT_ROOT') . '/plugins/ollamaAgent/core/class/ollamaAgent.class.php';
$ok = 0; $ko = 0;
function check($label, $cond, $detail = '') { global $ok, $ko; if ($cond) { $ok++; echo "  ok   $label\n"; } else { $ko++; echo "  ÉCHEC $label" . ($detail !== '' ? " → $detail" : '') . "\n"; } }
function tag($c) { return '#' . $c->getId() . '#'; }
function mk($eq, $name, $type, $sub, $lid, $v = null) { $c = new cmd(); $c->eq = $eq; $c->name = $name; $c->type = $type; $c->subType = $sub; $c->logicalId = $lid; $c->value = $v; $c->save(); return $c; }
function eqn($plugin, $name) { $e = new eqLogic(); $e->setEqType_name($plugin)->setName($name)->setIsEnable(1); $e->save(); return $e; }
function at($when) { config::save('en_test_now', strtotime($when), 'ollamaAgent'); }

$syn = eqn('virtual', 'Piscine synthèse');
$on = mk($syn, 'On Filtration', 'action', 'other', '');
$off = mk($syn, 'Off Filtration', 'action', 'other', '');
$st = mk($syn, 'Etat Filtration', 'info', 'binary', '', 0);
$on->onExec = function () use ($st) { $st->value = 1; }; $off->onExec = function () use ($st) { $st->value = 0; };
$io = eqn('iopool_EcO', 'Sonde iopool');
$rec = mk($io, 'Temps de filtration recommandé', 'info', 'numeric', '', 4);
$mode = mk($io, 'Mode de la sonde', 'info', 'string', '', 'STANDARD');
$hl = mk($io, 'Etat général', 'info', 'string', '', 'GREEN');
$act = mk($io, 'Action requise', 'info', 'binary', '', 0);
$ph = mk($io, 'Dernière mesure - pH', 'info', 'numeric', '', 7.3);
$orp = mk($io, 'Dernière mesure - orp', 'info', 'numeric', '', 650);
$tp = mk($io, 'Dernière mesure - Température', 'info', 'numeric', '', 24);
$pw = mk(eqn('mymodbus', 'Compteur pompe piscine'), 'Puissance', 'info', 'numeric', '', 800);
$send = mk(eqn('whatsapp', 'Moi'), 'Envoyer', 'action', 'message', 'send');
$a = new ollamaAgent(); $a->setEqType_name('ollamaAgent')->setName('Piscine')->setIsEnable(1);
foreach (['agent_type' => 'piscine', 'pl_volume' => 18, 'notify_cmd' => tag($send)] as $k => $v) { $a->setConfiguration($k, $v); }
$a->save();
function msgs() { global $send; $m = array_column($send->executed, 'message'); $send->executed = []; return $m; }
function run($from, $to, $step = 60) { for ($t = strtotime($from); $t <= strtotime($to); $t += $step) { config::save('en_test_now', $t, 'ollamaAgent'); ollamaAgent::poolTick(); } }
function onExec($c) { if (isset($c->onExec)) { ($c->onExec)(); } }

echo "Commandes trouvées toutes seules\n";
check('marche, arrêt, état, temps recommandé, puissance', $a->poolCmd('pl_on') === $on && $a->poolCmd('pl_off') === $off && $a->poolCmd('pl_state') === $st && $a->poolCmd('pl_rec') === $rec && $a->poolCmd('pl_power') === $pw);

echo "Sans agent Énergie : dès 10 h, le temps de la sonde (4 h)\n";
// le stub n'exécute pas onExec : on suit les ordres à la main
$follow = function () use ($on, $off, $st) { static $n = [0, 0]; if (count($on->executed) > $n[0]) { $st->value = 1; } if (count($off->executed) > $n[1]) { $st->value = 0; } $n = [count($on->executed), count($off->executed)]; };
for ($t = strtotime('2027-06-01 08:00'); $t <= strtotime('2027-06-01 23:00'); $t += 60) { config::save('en_test_now', $t, 'ollamaAgent'); ollamaAgent::poolTick(); $follow(); }
check('lancée une fois, arrêtée une fois', count($on->executed) === 1 && count($off->executed) === 1, count($on->executed) . '/' . count($off->executed));
$d = ollamaAgent::cfgJson('pl_day_' . $a->getId(), '{}');
check('4 h filtrées (240 min)', abs($d['min'] - 240) <= 2, (string)$d['min']);
check('aucun message', msgs() === []);

echo "Hivernage\n";
$mode->value = 'WINTER'; $on->executed = []; $off->executed = [];
for ($t = strtotime('2027-06-02 08:00'); $t <= strtotime('2027-06-02 23:00'); $t += 300) { config::save('en_test_now', $t, 'ollamaAgent'); ollamaAgent::poolTick(); $follow(); }
check('sonde en WINTER : la pompe ne tourne pas', count($on->executed) === 0);
$act->value = 1; $hl->value = 'RED'; ollamaAgent::poolTick();
check('hivernage : pas d\'alerte sur l\'eau', msgs() === []);
$mode->value = 'STANDARD'; $a->setConfiguration('pl_winter', 1); $a->save();
ollamaAgent::poolTick();
check('case « hivernée » : pareil, pas d\'alerte', msgs() === [] && count($on->executed) === 0);
$a->setConfiguration('pl_winter', 0); $a->save();

echo "Alertes, une fois par souci\n";
ollamaAgent::poolTick();
$m = msgs();
check('eau à corriger : un message avec pH et ORP', count($m) === 1 && strpos($m[0], 'pH 7,3') !== false && strpos($m[0], 'ORP 650 mV') !== false, json_encode($m, JSON_UNESCAPED_UNICODE));
ollamaAgent::poolTick();
check('pas de répétition', msgs() === []);
$act->value = 0; $hl->value = 'GREEN'; ollamaAgent::poolTick(); msgs();

echo "Changée à la main\n";
$on->executed = []; $off->executed = [];
for ($t = strtotime('2027-06-03 10:00'); $t <= strtotime('2027-06-03 10:30'); $t += 60) { config::save('en_test_now', $t, 'ollamaAgent'); ollamaAgent::poolTick(); $follow(); }
check('10 h : lancée', count($on->executed) === 1 && $st->value == 1);
$st->value = 0; // arrêtée à la main
for ($t = strtotime('2027-06-03 10:31'); $t <= strtotime('2027-06-03 23:00'); $t += 60) { config::save('en_test_now', $t, 'ollamaAgent'); ollamaAgent::poolTick(); $follow(); }
$m = msgs();
check('« ✋ Filtration arrêtée à la main » une fois, et plus rien ce jour-là', count($m) === 1 && strpos($m[0], '✋ Filtration arrêtée à la main') !== false && count($on->executed) === 1, json_encode($m, JSON_UNESCAPED_UNICODE));
for ($t = strtotime('2027-06-04 10:00'); $t <= strtotime('2027-06-04 10:05'); $t += 60) { config::save('en_test_now', $t, 'ollamaAgent'); ollamaAgent::poolTick(); $follow(); }
check('le lendemain : reprend', count($on->executed) === 2);

echo "Pompe qui ne consomme rien\n";
$pw->value = 0;
for ($t = strtotime('2027-06-04 10:06'); $t <= strtotime('2027-06-04 10:20'); $t += 60) { config::save('en_test_now', $t, 'ollamaAgent'); ollamaAgent::poolTick(); $follow(); }
$m = msgs();
check('en marche depuis plus de 5 min à 0 W : un message', count($m) === 1 && strpos($m[0], 'ne consomme rien') !== false, json_encode($m, JSON_UNESCAPED_UNICODE));

echo "État illisible\n";
$st->value = ''; $n = count($on->executed) + count($off->executed);
for ($t = strtotime('2027-06-04 20:00'); $t <= strtotime('2027-06-04 20:30'); $t += 60) { config::save('en_test_now', $t, 'ollamaAgent'); ollamaAgent::poolTick(); }
check('état de la filtration vide : rien envoyé, pas de « ✋ »', count($on->executed) + count($off->executed) === $n && strpos(implode('', msgs()), '✋') === false);
$st->value = 1;
check('l\'IA reçoit volume, état, eau', strpos($a->poolNow(), '18 m³') !== false && strpos($a->poolNow(), 'pH 7,3') !== false, $a->poolNow());
echo "Avec l'agent Énergie : attend le surplus, rattrape le soir\n";
$grid = mk(eqn('victron', 'Réseau'), 'Réseau', 'info', 'numeric', '', 300); // on achète
$en = new ollamaAgent(); $en->setEqType_name('ollamaAgent')->setName('Énergie')->setIsEnable(1);
$en->setConfiguration('agent_type', 'energie'); $en->setConfiguration('en_grid', tag($grid)); $en->save();
$on->executed = []; $off->executed = []; $st->value = 0; $pw->value = 800;
$day = '2027-06-05';
$tick = function ($from, $to) use ($follow, $day) { for ($t = strtotime("$day $from"); $t <= strtotime("$day $to"); $t += 60) { config::save('en_test_now', $t, 'ollamaAgent'); ollamaAgent::poolTick(); $follow(); } };
$tick('10:00', '12:00');
check('10 h–12 h sans surplus : elle attend', count($on->executed) === 0);
$grid->value = -900; $tick('12:01', '12:05');
check('900 W partent au réseau : lancée', count($on->executed) === 1);
$grid->value = -50; $tick('12:06', '13:00');
check('elle consomme le surplus (on n\'achète pas) : elle continue', count($off->executed) === 0);
$grid->value = 400; $tick('13:01', '13:40');
check('on achète : arrêtée (après ses 30 min mini)', count($off->executed) === 1);
$tick('13:41', '23:00');
$dd = ollamaAgent::cfgJson('pl_day_' . $a->getId(), '{}');
check('rattrapage le soir : 4 h faites avant 22 h', abs($dd['min'] - 240) <= 3 && count($on->executed) === 2, round($dd['min']) . ' min, ' . count($on->executed) . ' lancements');
config::remove('en_test_now', 'ollamaAgent');

echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
