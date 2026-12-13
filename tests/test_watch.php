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
$wash = cmd::fake('zigbee', 'Lave-linge', 'Puissance', 'info', 'numeric'); $wash->value = 2;
$siren = cmd::fake('virtual', 'Sirène', 'On');
$a = new ollamaAgent(); $a->setEqType_name('ollamaAgent')->setName('Surveillance')->setIsEnable(1);
$tag = function ($c) { return '#' . $c->getId() . '#'; };
foreach (['agent_type' => 'surveillance', 'notify_cmd' => $tag($send), 'sv_presence' => $tag($pres) . ' ; =1', 'sv_alarm' => $tag($armed), 'sv_speaker_cmd' => $tag($spk),
    'sv_watches' => json_encode([
        ['on' => 1, 'nom' => 'Eau', 'type' => 'eau', 'cmds' => $tag($leak), 'op' => '=', 'seuil' => '1', 'duree' => 0, 'repeter' => 10, 'annonce' => 1, 'retour' => 1],
        ['on' => 1, 'nom' => 'Alarme', 'type' => 'alarme', 'duree' => 15, 'repeter' => 60],
        ['on' => 1, 'nom' => 'Congélo', 'type' => 'haute', 'cmds' => $tag($freezer), 'op' => '>', 'seuil' => '-12', 'duree' => 30, 'repeter' => 0],
        ['on' => 1, 'nom' => 'Lessive', 'type' => 'fin', 'cmds' => $tag($wash), 'seuil' => '5', 'marche' => '50', 'duree' => 3],
        ['on' => 0, 'nom' => 'Off', 'type' => 'eau', 'cmds' => $tag($leak)],
    ])] as $k => $v) { $a->setConfiguration($k, $v); }
$a->save();
$t = time();
echo "Écoute\n";
check('commandes des veilles écoutées par le démon', count(array_intersect($a->realtimeWatch(), [$leak->getId(), $freezer->getId(), $wash->getId(), $pres->getId(), $armed->getId()])) == 5, json_encode($a->realtimeWatch()));
check('rien à signaler au départ', $a->watchTick($t) === []);
echo "Fuite d'eau\n";
$leak->value = 1; $send->executed = []; $spk->executed = [];
$m = $a->watchTick($t + 5);
check('alerte immédiate + annonce (tu es là)', count($m) == 1 && strpos($m[0], '💧 Fuite d\'eau : Détecteur eau cuisine Fuite') !== false && count($send->executed) == 1 && count($spk->executed) == 1, json_encode($m, JSON_UNESCAPED_UNICODE));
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
$pres->value = 1; $a->watchTick($t + 3200);
echo "Congélateur\n";
$freezer->value = -8;
check('pas tout de suite', $a->watchTick($t + 5000) === []);
$m = $a->watchTick($t + 5000 + 30 * 60);
check('trop chaud depuis 30 min', count($m) == 1 && strpos($m[0], 'Congélateur Température : -8') !== false, json_encode($m, JSON_UNESCAPED_UNICODE));
echo "Fin de cycle\n";
$wash->value = 2;
check('jamais lancé : rien', $a->watchTick($t + 9000 + 300) === []);
$wash->value = 1800; $a->watchTick($t + 10000);
$wash->value = 2; $a->watchTick($t + 10100);
$m = $a->watchTick($t + 10100 + 181);
check('cycle terminé après 3 min sous le seuil', count($m) == 1 && strpos($m[0], 'Lave-linge Puissance : cycle terminé') !== false, json_encode($m, JSON_UNESCAPED_UNICODE));
check('une seule fois par cycle', $a->watchTick($t + 10100 + 900) === []);
echo "Test\n";
$send->executed = [];
$r = $a->watchTest(['type' => 'haute', 'cmds' => $tag($freezer), 'seuil' => '-12', 'duree' => 30]);
check('bouton Tester : message envoyé', count($send->executed) == 1 && strpos($r, '🧪') === 0);
echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
