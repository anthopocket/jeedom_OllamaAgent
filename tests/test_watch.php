<?php
/* Veilles de l'agent Surveillance */
require_once getenv('JT_ROOT') . '/plugins/ollamaAgent/core/class/ollamaAgent.class.php';
$ok = 0; $ko = 0;
function check($label, $cond, $detail = '') { global $ok, $ko; if ($cond) { $ok++; echo "  ok   $label\n"; } else { $ko++; echo "  ÉCHEC $label" . ($detail !== '' ? " → $detail" : '') . "\n"; } }
$send = cmd::fake('jeewhatsapp', 'WhatsApp', 'Envoyer un message', 'action', 'message');
$spk = cmd::fake('alexaapiv2', 'Echo', 'Parler', 'action', 'message');
$leak = cmd::fake('zigbee', 'Détecteur eau cuisine', 'Fuite', 'info', 'binary'); $leak->value = 0;
$freezer = cmd::fake('zigbee', 'Congélateur', 'Température', 'info', 'numeric'); $freezer->value = -18;
$pres = cmd::fake('owntracks', 'GEO', 'Présence', 'info', 'binary'); $pres->value = 1;
$armed = cmd::fake('risco', 'Centrale', 'Armé', 'info', 'binary'); $armed->value = 0;
$wash = cmd::fake('hon', 'Lave-linge', 'Mode machine', 'info', 'numeric'); $wash->logicalId = 'machMode'; $wash->value = 1; $wash->save();
$fridge = cmd::fake('zigbee', 'Réfrigérateur', 'Température', 'info', 'numeric'); $fridge->value = 4;
$siren = cmd::fake('virtual', 'Sirène', 'On');
$a = new ollamaAgent(); $a->setEqType_name('ollamaAgent')->setName('Surveillance')->setIsEnable(1);
$tag = function ($c) { return '#' . $c->getId() . '#'; };
foreach (['agent_type' => 'surveillance', 'notify_cmd' => $tag($send), 'sv_presence' => $tag($pres) . ' ; =1', 'sv_alarm' => $tag($armed), 'sv_speaker_cmd' => $tag($spk),
    'sv_eau_on' => 1, 'sv_eau_cmds' => $tag($leak), 'sv_alarme_on' => 1, 'sv_haute_on' => 1, 'sv_haute_cmds' => $tag($freezer), 'sv_fin_on' => 1, 'sv_fin_cmds' => $tag($wash),
    'sv_frigo_on' => 0, 'sv_frigo_cmds' => $tag($fridge)] as $k => $v) { $a->setConfiguration($k, $v); }
$a->save();
$t = time();
echo "Écoute\n";
check('commandes des veilles écoutées par le démon', count(array_intersect($a->realtimeWatch(), [$leak->getId(), $freezer->getId(), $wash->getId(), $pres->getId(), $armed->getId()])) == 5, json_encode($a->realtimeWatch()));
check('rien à signaler au départ', $a->watchTick($t) === []);
echo "Fuite d'eau\n";
$leak->value = 1; $send->executed = []; $spk->executed = [];
$m = $a->watchTick($t + 5);
check('alerte immédiate + annonce (tu es là)', count($m) == 1 && strpos($m[0], '💧 Fuite d\'eau détectée : Détecteur eau cuisine Fuite') !== false && count($send->executed) == 1 && count($spk->executed) == 1, json_encode($m, JSON_UNESCAPED_UNICODE));
check('carte non cochée : pas de veille (réfrigérateur)', count($a->watchList()) == 4);
check('pas de répétition avant 10 min', $a->watchTick($t + 60) === []);
check('répétée après 10 min', count($a->watchTick($t + 5 + 601)) == 1);
$leak->value = 0;
$m = $a->watchTick($t + 700);
check('retour à la normale', count($m) == 1 && strpos($m[0], 'Retour à la normale') !== false);
check('la sirène n\'est jamais touchée', count($siren->executed) == 0);
echo "Absent, alarme pas armée\n";
$pres->value = 0;
$a->watchTick($t + 1000);
$m = $a->watchTick($t + 1000 + 15 * 60 + 1);
check('rappel après 15 min d\'absence', count($m) == 1 && strpos($m[0], 'l\'alarme n\'est pas armée') !== false, json_encode($m, JSON_UNESCAPED_UNICODE));
$armed->value = 1;
check('alarme armée : plus de rappel', $a->watchTick($t + 1000 + 99 * 60) === []);
$pres->value = 1; $armed->value = 0; $a->watchTick($t + 3000);
$pres->value = 0;
check('reparti plus tard : pas de rappel immédiat (compteur remis à zéro)', $a->watchTick($t + 3100) === []);
$pres->value = 1; $a->watchTick($t + 3150); $armed->value = 1; $pres->value = 0;
$a->watchTick($t + 3160); $a->watchTick($t + 3160 + 4 * 3600);
$armed->value = 0;
check('absent depuis 4 h, alarme désarmée à distance : pas de message tout de suite', $a->watchTick($t + 3160 + 4 * 3600 + 60) === []);
$appr = cmd::fake('virtual', 'GEO', 'Approche', 'info', 'binary'); $appr->value = 1;
$en2 = new ollamaAgent(); $en2->setEqType_name('ollamaAgent')->setName('Énergie')->setIsEnable(1);
foreach (['agent_type' => 'energie', 'en_presence' => $tag($pres) . ' ; =1', 'en_approach' => $tag($appr) . ' ; =1'] as $k => $v) { $en2->setConfiguration($k, $v); }
$en2->save();
check('… ni 15 min plus tard si tu es en train de rentrer (zone Approche)', $a->watchTick($t + 3160 + 4 * 3600 + 60 + 16 * 60) === []);
$appr->value = 0;
$a->watchTick($t + 3160 + 4 * 3600 + 60 + 17 * 60);
$m = $a->watchTick($t + 3160 + 4 * 3600 + 60 + 33 * 60);
check('désarmée depuis 15 min et pas en train de rentrer : rappel', count($m) == 1, json_encode($m, JSON_UNESCAPED_UNICODE));
$en2->setIsEnable(0); $en2->save(); $armed->value = 0;
$pres->value = 1; $a->watchTick($t + 30000);
$pres->value = 0; $armed->value = '';
$a->watchTick($t + 31000);
check('alarme illisible (centrale muette) : pas de « pas armée »', $a->watchTick($t + 31000 + 20 * 60) === [] && $a->watchTick($t + 31000 + 40 * 60) === []);
$armed->value = 0;
$pres->value = 1; $a->watchTick($t + 32000);
echo "Congélateur\n";
$freezer->value = -8;
check('pas tout de suite', $a->watchTick($t + 5000) === []);
$m = $a->watchTick($t + 5000 + 30 * 60);
check('trop chaud depuis 30 min', count($m) == 1 && strpos($m[0], 'Congélateur Température trop chaud : -8') !== false, json_encode($m, JSON_UNESCAPED_UNICODE));
$freezer->value = -18; $a->watchTick($t + 8000);
echo "Fin de cycle hOn\n";
check('machine prête, jamais lancée : rien', $a->watchTick($t + 9000) === []);
$wash->value = 2; $a->watchTick($t + 10000);
check('en marche : rien', $a->watchTick($t + 10050) === []);
$wash->value = 7;
$m = $a->watchTick($t + 10100);
check('mode 7 après la marche : cycle terminé', count($m) == 1 && strpos($m[0], '✅ Lave-linge : cycle terminé') === 0, json_encode($m, JSON_UNESCAPED_UNICODE));
$wash->value = 1;
check('une seule fois par cycle', $a->watchTick($t + 10200) === []);
check('état machine en texte compris', ollamaAgent::honCycle(cmd::fake('hon', 'Sèche-linge', 'État machine', 'info', 'string'), 'Séchage en cours') === [true, false] && ollamaAgent::honCycle(cmd::fake('hon', 'Sèche-linge', 'État machine', 'info', 'string'), 'Terminé')[1] === true);
$wash->value = 'Prêt'; $a->watchTick($t + 11000);
$wash->value = 'Lavage';
check('texte : en lavage, rien', $a->watchTick($t + 11100) === []);
$wash->value = 'Prêt';
check('texte : retour à « Prêt » (annulé), rien', $a->watchTick($t + 11200) === []);
$wash->value = 'Terminé';
$m = $a->watchTick($t + 11300);
check('texte : passage à « Terminé » → notification', count($m) == 1 && strpos($m[0], '✅ Lave-linge : cycle terminé') === 0, json_encode($m, JSON_UNESCAPED_UNICODE));
check('texte : reste « Terminé », pas de deuxième notification', $a->watchTick($t + 11400) === []);
$wash->value = 'Prêt'; $a->watchTick($t + 11500); $wash->value = 'Terminé';
check('texte : nouveau passage à « Terminé » → nouvelle notification', count($a->watchTick($t + 11600)) == 1);
$a->setConfiguration('sv_list', json_encode([['on' => 1, 'type' => 'eau', 'nom' => 'Fuite test', 'cmd' => '#' . $wash->getId() . '#']])); $a->save();
$wash->value = 1;
$n1 = count($a->watchTick($t + 20000));
$n2 = count($a->watchTick($t + 20060));
check('état relu d\'un passage à l\'autre (Jeedom rend le JSON décodé) : pas de message chaque minute', $n1 == 1 && $n2 == 0, "$n1 puis $n2");
$wash->value = 'Prêt';
echo "Démons\n";
$a->setConfiguration('sv_list', json_encode([['on' => 1, 'type' => 'demon', 'nom' => 'Démons', 'cmd' => 'mcpia', 'duree' => 5]])); $a->save();
ollamaAgent::watchDaemonsSet(['z2m' => 'JeeZigbee', 'mcpia' => 'Mcp IA']);
config::save('sv_demon_ai', 0, 'ollamaAgent'); // pas de vrai appel à l'IA dans les tests
$m = $a->watchTick($t + 40000);
check('démon arrêté : un message, plugin ignoré exclu', count($m) == 1 && strpos($m[0], '⚠️ Démon JeeZigbee arrêté') === 0, json_encode($m, JSON_UNESCAPED_UNICODE));
check('toujours arrêté : pas de répétition', $a->watchTick($t + 40400) === []);
ollamaAgent::watchDaemonsSet([]);
$m = $a->watchTick($t + 40500);
check('reparti : message de retour', count($m) == 1 && strpos($m[0], '✅ Démon JeeZigbee reparti.') === 0, json_encode($m, JSON_UNESCAPED_UNICODE));
$a->setConfiguration('sv_list', ''); $a->save();
file_put_contents('/tmp/jt_z2m.log', implode("\n", array_merge(array_fill(0, 40, '[2026-12-14 10:00:00][INFO] ok'), ['[2026-12-14 10:01:00][ERROR] Serial port /dev/ttyACM0 not found', '[2026-12-14 10:01:01][DEBUG] url=http://x/?apikey=SECRET123456'])));
$tail = ollamaAgent::daemonLogTail('z2m');
check('logs pour l\'IA : lignes d\'erreur gardées, clés masquées', strpos($tail, 'Serial port /dev/ttyACM0 not found') !== false && strpos($tail, 'SECRET123456') === false, $tail);
@unlink('/tmp/jt_z2m.log');
echo "Équation Jeedom\n";
$a->setConfiguration('sv_list', json_encode([['on' => 1, 'type' => 'equation', 'nom' => 'Lave-linge', 'cmd' => '#' . $wash->getId() . '# == "Terminé"', 'duree' => 0, 'message' => '✅ Lave-linge terminé ({valeur})']])); $a->save();
$wash->value = 'Terminé';
check('équation déjà vraie au premier passage : pas de message', $a->watchTick($t + 30000) === []);
$wash->value = 'Prêt'; $a->watchTick($t + 30100);
$wash->value = 'Terminé';
$m = $a->watchTick($t + 30200);
check('équation qui devient vraie → message saisi', count($m) == 1 && strpos($m[0], '✅ Lave-linge terminé') === 0, json_encode($m, JSON_UNESCAPED_UNICODE));
check('toujours vraie : pas de répétition', $a->watchTick($t + 30300) === []);
check('commande de l\'équation écoutée par le démon', in_array((int)$wash->getId(), $a->watchCmdIds(), true));
check('équation invalide : signalée au test', strpos($a->watchTest(ollamaAgent::watchFromRow(['type' => 'equation', 'cmd' => '#[x][y]# ==', 'nom' => 'x'])), 'Équation invalide') === 0);
$a->setConfiguration('sv_list', ''); $a->save();
echo "Réfrigérateur\n";
$a->setConfiguration('sv_frigo_on', 1); $fridge->value = 11;
$a->watchTick($t + 20000);
$m = $a->watchTick($t + 20000 + 30 * 60);
check('réfrigérateur trop chaud depuis 30 min', count($m) == 1 && strpos($m[0], 'Réfrigérateur Température trop chaud : 11') !== false, json_encode($m, JSON_UNESCAPED_UNICODE));
echo "Liste libre (sv_list)\n";
$dry = cmd::fake('hon', 'Sèche-linge', 'Mode machine', 'info', 'numeric'); $dry->logicalId = 'machMode'; $dry->value = 1; $dry->save();
$door = cmd::fake('zigbee', 'Porte garage', 'Ouverture', 'info', 'binary'); $door->value = 0;
$hum = cmd::fake('zigbee', 'Cave', 'Humidité', 'info', 'numeric'); $hum->value = 60;
$fridge->value = 4;
$b = new ollamaAgent(); $b->setEqType_name('ollamaAgent')->setName('Veilles')->setIsEnable(1);
foreach (['agent_type' => 'surveillance', 'notify_cmd' => $tag($send), 'sv_presence' => $tag($pres) . ' ; =1', 'sv_eau_on' => 1, 'sv_eau_cmds' => $tag($leak),
    'sv_list' => json_encode([
        ['on' => 1, 'type' => 'fin', 'nom' => 'Lave-linge', 'cmd' => $tag($wash)],
        ['on' => 1, 'type' => 'fin', 'nom' => 'Sèche-linge', 'cmd' => $tag($dry)],
        ['on' => 1, 'type' => 'frigo', 'nom' => 'Frigo cuisine', 'cmd' => $tag($fridge), 'seuil' => '6', 'duree' => '10'],
        ['on' => 1, 'type' => 'sup', 'nom' => 'Humidité cave', 'cmd' => $tag($hum), 'seuil' => '80', 'duree' => '5'],
        ['on' => 1, 'type' => 'sup', 'nom' => 'Sans seuil', 'cmd' => $tag($hum)],
        ['on' => 1, 'type' => 'ouvert', 'nom' => 'Porte du garage', 'cmd' => $tag($door), 'duree' => '20'],
        ['on' => 0, 'type' => 'eau', 'cmd' => $tag($leak)],
    ])] as $k => $v) { $b->setConfiguration($k, $v); }
$b->save();
check('la liste remplace les anciennes cartes (5 veilles actives, sans seuil ignorée)', count($b->watchList()) == 5, json_encode($b->watchList(), JSON_UNESCAPED_UNICODE));
$t2 = $t + 50000;
$b->watchTick($t2);
$wash->value = 3; $dry->value = 3; $b->watchTick($t2 + 10);
$wash->value = 7;
$m = $b->watchTick($t2 + 20);
check('deux fins de cycle séparées : lave-linge fini', count($m) == 1 && strpos($m[0], 'Lave-linge : cycle terminé') !== false, json_encode($m, JSON_UNESCAPED_UNICODE));
$dry->value = 7;
$m = $b->watchTick($t2 + 30);
check('puis sèche-linge fini', count($m) == 1 && strpos($m[0], 'Sèche-linge : cycle terminé') !== false, json_encode($m, JSON_UNESCAPED_UNICODE));
$fridge->value = 7; $b->watchTick($t2 + 100);
$m = $b->watchTick($t2 + 100 + 10 * 60);
check('seuil et durée du réfrigérateur réglés par toi (6 °C, 10 min)', count($m) == 1 && strpos($m[0], 'Frigo cuisine trop chaud : 7') !== false && strpos($m[0], 'au-dessus de 6') !== false, json_encode($m, JSON_UNESCAPED_UNICODE));
$hum->value = 85; $b->watchTick($t2 + 2000);
$m = $b->watchTick($t2 + 2000 + 5 * 60);
check('valeur trop haute avec ton seuil', count($m) == 1 && strpos($m[0], 'Humidité cave trop haut : 85') !== false, json_encode($m, JSON_UNESCAPED_UNICODE));
$door->value = 1; $b->watchTick($t2 + 3000);
check('porte ouverte : pas avant la durée', $b->watchTick($t2 + 3000 + 60) === []);
$m = $b->watchTick($t2 + 3000 + 20 * 60);
check('porte ouverte depuis 20 min', count($m) == 1 && strpos($m[0], 'Porte du garage : ouvert') !== false, json_encode($m, JSON_UNESCAPED_UNICODE));
$b->setConfiguration('sv_list', '[]');
check('liste vidée : plus aucune veille (pas de retour des anciennes cartes)', $b->watchList() === []);
$mm = cmd::fake('hon', 'Lave-linge', 'Mode machine', 'info', 'string'); $mm->logicalId = 'machMode';
check('mode machine traduit en texte : « Lavage » en marche, « Prêt » fini', ollamaAgent::honCycle($mm, 'Lavage') === [true, false] && ollamaAgent::honCycle($mm, 'Prêt') === [false, true]);
check('machine hors ligne : ni en marche ni finie', ollamaAgent::honCycle($mm, 'Hors ligne') === [false, false]);
check('« Suspendu » reste en marche', ollamaAgent::honCycle($mm, 'Suspendu') === [true, false]);

echo "Test\n";
$send->executed = [];
$r = $a->watchTest(ollamaAgent::watchFromRow(['type' => 'haute', 'cmd' => $tag($freezer), 'seuil' => '']));
check('bouton Tester : message envoyé', count($send->executed) == 1 && strpos($r, '🧪') === 0);
echo "Sûreté : portes et fenêtres (case « Inversé »)\n";
$w1 = cmd::fake('z2m', 'Fenêtre Salon', 'contact', 'info', 'binary'); $w1->value = 1; // zigbee : 1 = fermé
$w2 = cmd::fake('z2m', 'Fenêtre Chambre', 'contact', 'info', 'binary'); $w2->value = 0; // ouverte
$both = $tag($w1) . ' ; ' . $tag($w2);
$base = time();
$a->setConfiguration('sv_list', json_encode([['on' => 1, 'type' => 'depart', 'nom' => 'Départ', 'cmd' => $both, 'inv' => 1, 'duree' => 10]])); $a->save();
$send->executed = []; $pres->value = 1;
check('à la maison : rien', $a->watchTick($base) === []);
$pres->value = 0; config::remove('sv_absent_' . $a->getId(), 'ollamaAgent');
check('parti depuis 1 min : rien encore', $a->watchTick($base + 60) === []);
$m = $a->watchTick($base + 60 + 601);
check('parti depuis 10 min : un message avec ce qui est ouvert (inversé pris en compte)', $m === ['🚪 Tu es parti, encore ouvert : Fenêtre Chambre.'], json_encode($m, JSON_UNESCAPED_UNICODE));
check('une seule fois par départ', $a->watchTick($base + 2000) === []);
$a->setConfiguration('sv_list', json_encode([['on' => 1, 'type' => 'depart', 'nom' => 'Départ', 'cmd' => '!' . $tag($w1) . ' ; !' . $tag($w2), 'duree' => 10]])); $a->save();
check('veille modifiée pendant l\'absence (sens d\'un capteur) : pas de nouveau message', $a->watchTick($base + 2050) === []);
$pres->value = 1; $a->watchTick($base + 2100); $pres->value = 0; config::remove('sv_absent_' . $a->getId(), 'ollamaAgent');
$a->watchTick($base + 2200);
check('nouveau départ : de nouveau', count($a->watchTick($base + 2200 + 601)) == 1);
$w2->value = 1; $pres->value = 1; $a->watchTick($base + 3000); $pres->value = 0; config::remove('sv_absent_' . $a->getId(), 'ollamaAgent');
$a->watchTick($base + 3100);
check('tout fermé au départ : aucun message', $a->watchTick($base + 3100 + 601) === []);
$pres->value = 1; $w2->value = 0;
$a->setConfiguration('sv_list', json_encode([['on' => 1, 'type' => 'soir', 'nom' => 'Soir', 'cmd' => $both, 'inv' => 1, 'seuil' => '23:00']])); $a->save();
check('soir, avant 23h : rien', $a->watchTick(strtotime('today 22:59')) === []);
$m = $a->watchTick(strtotime('today 23:01'));
check('soir, 23h : « 🌙 Encore ouvert : Fenêtre Chambre. »', $m === ['🌙 Encore ouvert : Fenêtre Chambre.'], json_encode($m, JSON_UNESCAPED_UNICODE));
check('une fois par soir', $a->watchTick(strtotime('today 23:30')) === []);
$a->setConfiguration('sv_list', json_encode([['on' => 1, 'type' => 'soir', 'nom' => 'Soir', 'cmd' => $both, 'inv' => 0, 'seuil' => '23:00']])); $a->save();
config::save('sv_state_' . $a->getId(), '{}', 'ollamaAgent');
$m = $a->watchTick(strtotime('today 23:01'));
check('sans « Inversé » : c\'est l\'autre fenêtre qui est vue ouverte', $m === ['🌙 Encore ouvert : Fenêtre Salon.'], json_encode($m, JSON_UNESCAPED_UNICODE));
$r = $a->watchTest(['type' => 'soir', 'cmd' => $both, 'inv' => 1]);
check('bouton Tester : dit ce qui est ouvert maintenant', strpos($r, 'ouvert : Fenêtre Chambre.') !== false, $r);

echo "Sûreté : fenêtre ouverte et chauffage en marche\n";
$hst = cmd::fake('z2m', 'PAC', 'Etat', 'info', 'binary'); $hst->value = 0;
$hon = cmd::fake('z2m', 'PAC', 'On', 'action', 'other'); $hon->link = $hst->getId();
$en = new ollamaAgent(); $en->setEqType_name('ollamaAgent')->setName('Énergie')->setIsEnable(1);
foreach (['agent_type' => 'energie', 'en_has_heat' => 1, 'en_heat_run' => $tag($hon)] as $k => $v) { $en->setConfiguration($k, $v); }
$en->save();
$a->setConfiguration('sv_list', json_encode([['on' => 1, 'type' => 'chauffe', 'nom' => 'Fenêtres', 'cmd' => $both, 'inv' => 1, 'duree' => 10]])); $a->save();
config::save('sv_state_' . $a->getId(), '{}', 'ollamaAgent');
check('chauffage arrêté : rien', $a->watchTick($base) === [] && $a->watchTick($base + 700) === []);
$hst->value = 1;
$a->watchTick($base + 800);
$m = $a->watchTick($base + 800 + 601);
check('chauffage en marche + fenêtre ouverte 10 min : message avec la bonne fenêtre', count($m) == 1 && strpos($m[0], '🪟 Fenêtre Chambre ouvert depuis') === 0, json_encode($m, JSON_UNESCAPED_UNICODE));
check('pas de répétition', $a->watchTick($base + 3000) === []);
$en->setIsEnable(0); $en->save();

echo "Sûreté : alerte (incendie, panne)\n";
$fire = cmd::fake('risco', 'Centrale Risco', 'Z1 Alarme', 'info', 'binary'); $fire->value = 0;
$a->setConfiguration('sv_list', json_encode([['on' => 1, 'type' => 'alerte', 'nom' => 'Incendie RDC', 'cmd' => $tag($fire)]])); $a->save();
config::save('sv_state_' . $a->getId(), '{}', 'ollamaAgent');
check('pas d\'alerte : rien', $a->watchTick($base) === []);
$fire->value = 1;
check('alerte : « 🚨 Incendie RDC ! » tout de suite', $a->watchTick($base + 60) === ['🚨 Incendie RDC !']);
$a->setConfiguration('sv_list', ''); $a->save();

echo "Sûreté : un sens par capteur (« ! » devant) et types génériques\n";
$g1 = cmd::fake('z2m', 'Fenêtre Bureau', 'contact', 'info', 'binary', 'OPENING_WINDOW'); $g1->logicalId = 'contact'; $g1->value = 0; // zigbee ouvert
$g2 = cmd::fake('ipx800v4', 'Porte de garage', 'Position', 'info', 'binary', 'GARAGE_STATE'); $g2->value = 1; // IPX : 1 = fermé ici
$g3 = cmd::fake('virtual', 'Lampe', 'Etat', 'info', 'binary', 'LIGHT_STATE');
$gen = ollamaAgent::watchGenericCmds('ouvrants');
$ids = array_column($gen, 'inv', 'cmd');
check('types génériques : fenêtre et garage proposés, pas la lampe', isset($ids[$tag($g1)]) && isset($ids[$tag($g2)]) && !isset($ids[$tag($g3)]), json_encode($gen, JSON_UNESCAPED_UNICODE));
check('contact zigbee inversé d\'office, garage non', $ids[$tag($g1)] === 1 && $ids[$tag($g2)] === 0);
$a->setConfiguration('sv_list', json_encode([['on' => 1, 'type' => 'soir', 'nom' => 'Soir', 'cmd' => '!' . $tag($g1) . ' ; !' . $tag($g2), 'seuil' => '23:00']])); $a->save();
config::save('sv_state_' . $a->getId(), '{}', 'ollamaAgent');
$m = $a->watchTick(strtotime('today 23:01'));
check('« ! » par capteur : seule la fenêtre ouverte est citée', $m === ['🌙 Encore ouvert : Fenêtre Bureau.'], json_encode($m, JSON_UNESCAPED_UNICODE));
$a->setConfiguration('sv_list', ''); $a->save();

echo "Équipement hors ligne : un contrôle par jour à 9 h, plus de 12 h sans nouvelles\n";
$setH = function ($hs) { cache::set('ollamaAgent::health', json_encode(['date' => date('Y-m-d H:i:s'), 'categories' => ['ip' => ['total' => 3, 'hs' => $hs], 'zigbee' => ['total' => 1, 'hs' => []]]])); };
$a->setConfiguration('sv_list', json_encode([['on' => 1, 'type' => 'horsligne', 'nom' => 'Hors ligne', 'cmd' => 'Ping mesh', 'seuil' => 'ip,zigbee', 'duree' => 60]])); $a->save();
config::save('sv_state_' . $a->getId(), '{}', 'ollamaAgent'); $send->executed = [];
$d0 = strtotime('today 09:05');
$setH([['id' => 901, 'name' => '[Garage][Caméra]', 'ts' => $d0 - 13 * 3600], ['id' => 903, 'name' => '[Salon][Prise TV]', 'ts' => $d0 - 5 * 3600], ['id' => 902, 'name' => '[Infrastructure][Ping mesh RDC]', 'ts' => $d0 - 20 * 3600]]);
check('avant 9 h : rien', $a->watchTick(strtotime('today 08:30')) === []);
$m = $a->watchTick($d0);
check('9 h : seulement ce qui est muet depuis plus de 12 h (pas la prise muette depuis 5 h, pas les exclus)', $m === ["📵 Ne répond plus depuis plus de 12 h :\n• Garage : Caméra"], json_encode($m, JSON_UNESCAPED_UNICODE));
check('une seule fois par jour', $a->watchTick($d0 + 3600) === []);
$m = $a->watchTick($d0 + 86400);
check('le lendemain : la prise (maintenant 29 h) oui, la caméra déjà signalée non', $m === ["📵 Ne répond plus depuis plus de 12 h :\n• Salon : Prise TV"], json_encode($m, JSON_UNESCAPED_UNICODE));
$setH([]);
check('revenus : pas de message', $a->watchTick($d0 + 2 * 86400) === []);
$setH([['id' => 901, 'name' => '[Garage][Caméra]', 'ts' => $d0 + 3 * 86400 - 14 * 3600]]);
check('nouvelle coupure de la caméra : de nouveau signalée', count($a->watchTick($d0 + 3 * 86400)) == 1);
check('liste lisible : par pièce, modules sans nom regroupés', ollamaAgent::watchPretty(['[Aucun][0x0c4314fffef9e07c]', '[Salon][Fenêtre est gauche]', '[Salon][Porte entrée]', '[Chien][Collier]']) === "• Salon : Fenêtre est gauche, Porte entrée\n• Chien : Collier\n• 1 module sans nom");
echo "Capteur muet dans les portes et fenêtres\n";
$wm = cmd::fake('z2m', 'Fenêtre Grenier', 'contact', 'info', 'binary'); $wm->value = 1;
$setH([['id' => $wm->getEqLogic()->getId(), 'name' => '[Grenier][Fenêtre Grenier]']]);
$a->setConfiguration('sv_list', json_encode([['on' => 1, 'type' => 'soir', 'nom' => 'Soir', 'cmd' => '!' . $tag($wm), 'seuil' => '23:00']])); $a->save();
config::save('sv_state_' . $a->getId(), '{}', 'ollamaAgent');
$m = $a->watchTick(strtotime('today 23:01'));
check('capteur hors ligne : cité « (ne répond plus) »', $m === ['🌙 Encore ouvert : Fenêtre Grenier (ne répond plus).'], json_encode($m, JSON_UNESCAPED_UNICODE));
echo "Modules qui coupent souvent (instables)\n";
cache::set('ollamaAgent::health', '');
$fl = $wm->getEqLogic(); $fl->setStatus('battery', 80);
foreach (eqLogic::$all as $x) { if ($x !== $fl) { $x->setStatus('lastCommunication', date('Y-m-d H:i:s', strtotime('+10 days'))); } } // les autres répondent
$tz = strtotime('today 10:00');
$cut = function ($on, $t) use ($fl) { $fl->setStatus('lastCommunication', date('Y-m-d H:i:s', $on ? $t - 60 : $t - 30 * 3600)); };
config::save('radio_drops', '{}', 'ollamaAgent'); config::save('radio_off', '{}', 'ollamaAgent');
foreach ([0, 3, 6] as $k => $h) { $cut(false, $tz + $h * 3600); ollamaAgent::radioTick($tz + $h * 3600); $cut(true, $tz + $h * 3600 + 600); ollamaAgent::radioTick($tz + $h * 3600 + 600); if ($k == 1) { check('2 coupures : pas encore instable', !isset(ollamaAgent::radioUnstable()[$fl->getId()])); } }
check('3 coupures en 48 h : instable', (ollamaAgent::radioUnstable()[$fl->getId()] ?? 0) === 3);
config::save('sv_state_' . $a->getId(), '{}', 'ollamaAgent');
$m = $a->watchTick(strtotime('today 23:01'));
check('répond en ce moment mais instable : cité « (capteur instable) »', $m === ['🌙 Encore ouvert : Fenêtre Grenier (capteur instable).'], json_encode($m, JSON_UNESCAPED_UNICODE));
$a->setConfiguration('sv_list', json_encode([['on' => 1, 'type' => 'horsligne', 'nom' => 'Hors ligne', 'seuil' => 'zigbee', 'duree' => 60]])); $a->save();
config::save('sv_state_' . $a->getId(), '{}', 'ollamaAgent');
$m = $a->watchTick(strtotime('tomorrow 09:05'));
check('contrôle de 9 h : « 〰️ Coupe souvent… », une fois', count($m) == 1 && strpos($m[0], '〰️ Coupe souvent') !== false && strpos($m[0], 'Fenêtre Grenier') !== false, json_encode($m, JSON_UNESCAPED_UNICODE));
$m = $a->watchTick(strtotime('tomorrow 09:05') + 86400); check('le lendemain, toujours instable : pas répété', $m === [], json_encode($m, JSON_UNESCAPED_UNICODE));
config::remove('radio_drops', 'ollamaAgent'); config::remove('radio_off', 'ollamaAgent');
cache::set('ollamaAgent::health', '');
$a->setConfiguration('sv_list', ''); $a->save();
echo "Hors ligne d'après le réseau radio, pas d'après le silence\n";
config::save('radio_drops', '{}', 'ollamaAgent'); config::save('radio_off', '{}', 'ollamaAgent'); config::save('radio_pend', '{}', 'ollamaAgent');
$T = strtotime('today 11:00');
$mk2 = function ($plugin, $name, $lid, $sub) { $c = cmd::fake($plugin, $name, $lid, 'info', $sub); $c->logicalId = $lid; $c->getEqLogic()->cmds[$lid] = $c; return $c; };
$ls = $mk2('z2m', 'Prise salon', 'last_seen', 'string'); $ls->value = date('Y-m-d H:i:s', $T - 5 * 60);
$pr = $ls->getEqLogic(); $pr->setStatus('lastCommunication', date('Y-m-d H:i:s', $T - 10 * 3600)); // Jeedom ne voit rien depuis 1 h du matin
$lsb = $mk2('z2m', 'Contact cave', 'last_seen', 'string'); $lsb->value = date('Y-m-d H:i:s', $T - 20 * 3600);
$bt = $mk2('z2m', 'Contact cave', 'battery', 'numeric'); $lsb->getEqLogic()->cmds['battery'] = $bt; $bt->eq = $lsb->getEqLogic(); $bt->value = 80;
$ns = $mk2('zwavejs', 'Volet est', '0-0-nodeStatus', 'string'); $ns->value = 'Alive'; $ns->getEqLogic()->setStatus('lastCommunication', date('Y-m-d H:i:s', $T - 30 * 3600));
foreach ([$pr, $lsb->getEqLogic(), $ns->getEqLogic()] as $x) { $x->setIsEnable(1); }
ollamaAgent::radioTick($T); $off = ollamaAgent::radioTick($T + 600);
$ls->value = date('Y-m-d H:i:s', $T - 3 * 3600); $off = ollamaAgent::radioTick($T + 610); $off = ollamaAgent::radioTick($T + 620);
check('éclairage pas vu depuis 3 h (rien à dire) : pas hors ligne', !isset($off[$pr->getId()]));
$ls->value = date('Y-m-d H:i:s', $T - 5 * 60);
check('routeur vu par Z2M il y a 5 min, silencieux pour Jeedom depuis 1 h : pas hors ligne', !isset($off[$pr->getId()]));
check('contact sur pile vu il y a 20 h : normal (délai 25 h)', !isset($off[$lsb->getEqLogic()->getId()]));
check('Z-Wave « Alive », muet depuis 30 h : pas hors ligne', !isset($off[$ns->getEqLogic()->getId()]));
$ls->value = date('Y-m-d H:i:s', $T - 13 * 3600); $ns->value = 'Dead';
$off = ollamaAgent::radioTick($T + 1200);
check('premier contrôle où il manque : pas encore signalé (peut revenir)', !isset($off[$pr->getId()]) && !isset($off[$ns->getEqLogic()->getId()]));
$ls->value = date('Y-m-d H:i:s', $T - 14 * 3600);
$off = ollamaAgent::radioTick($T + 1800);
check('toujours absent 10 min après : hors ligne (routeur et nœud Z-Wave mort)', isset($off[$pr->getId()]) && isset($off[$ns->getEqLogic()->getId()]), json_encode(array_keys($off)));
$zs = $mk2('zwavejs', 'Fenêtre ami', '0-0-nodeStatus', 'string'); $zs->value = 'Asleep'; $zs->getEqLogic()->setIsEnable(1); $zs->getEqLogic()->setStatus('battery', 0); $zs->getEqLogic()->setStatus('lastCommunication', date('Y-m-d H:i:s', $T - 40 * 3600));
ollamaAgent::radioTick($T + 1810); $off = ollamaAgent::radioTick($T + 1820);
check('Z-Wave sur pile « Asleep » sans réveil depuis 40 h (pile vide) : hors ligne quand même', isset($off[$zs->getEqLogic()->getId()]));
$ls->value = date('Y-m-d H:i:s', $T + 1790); $ns->value = 'Alive';
$off = ollamaAgent::radioTick($T + 2400);
check('revient : plus hors ligne', !isset($off[$pr->getId()]) && !isset($off[$ns->getEqLogic()->getId()]));
config::remove('radio_drops', 'ollamaAgent'); config::remove('radio_off', 'ollamaAgent'); config::remove('radio_pend', 'ollamaAgent');


echo "Onglet Fonctionnement\n";
$ov = $a->overview();
$vl = array_values(array_filter($ov, function ($x) { return strpos($x['titre'], 'Veilles') === 0; }));
check('Surveillance : veilles listées', !empty($vl) && count($vl[0]['lignes']) >= 1, json_encode($ov, JSON_UNESCAPED_UNICODE));
echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
