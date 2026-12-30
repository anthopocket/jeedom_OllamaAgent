<?php
/* Tests : tous les cas du chauffage (PAC marche/arrêt) et du chauffe-eau, sur une journée simulée.
 * La PAC répond comme la vraie : « state off » → état 0 (en marche), « state on » → état 1 (arrêtée). */
require_once getenv('JT_ROOT') . '/plugins/ollamaAgent/core/class/ollamaAgent.class.php';
$ok = 0; $ko = 0;
function check($label, $cond, $detail = '') { global $ok, $ko; if ($cond) { $ok++; echo "  ok   $label\n"; } else { $ko++; echo "  ÉCHEC $label" . ($detail !== '' ? " → $detail" : '') . "\n"; } }
function tag($c) { return '#' . $c->getId() . '#'; }
function mk($eq, $name, $type, $sub, $lid) { $c = new cmd(); $c->eq = $eq; $c->name = $name; $c->type = $type; $c->subType = $sub; $c->logicalId = $lid; $c->save(); return $c; }
function eqn($plugin, $name) { $e = new eqLogic(); $e->setEqType_name($plugin)->setName($name)->setIsEnable(1); $e->save(); return $e; }

$pres = mk(eqn('owntracks', 'GEO'), 'Présence', 'info', 'binary', 'presence'); $pres->value = 1;
$bat = eqn('victron', 'Batterie');
$soc = mk($bat, 'Charge', 'info', 'numeric', 'soc'); $soc->value = 60;
$grid = mk($bat, 'Grid', 'info', 'numeric', 'grid'); $grid->value = 500;
$z = eqn('z2m', 'Arrêt PAC');
$st = mk($z, 'state', 'info', 'binary', 'state'); $st->value = 1; $st->vdate = date('Y-m-d H:i:s', time() - 7200);
$soff = mk($z, 'state off', 'action', 'other', 'json::{"state":"OFF"}'); $soff->link = $st->getId();
$son = mk($z, 'state on', 'action', 'other', 'json::{"state":"ON"}'); $son->link = $st->getId();
$ceq = eqn('jMQTT', 'Chauffe-eau');
$ce = mk($ceq, 'Consigne', 'action', 'slider', 'consigne');
$vacB = mk($ceq, 'Bp Vacances', 'action', 'other', 'bpvac'); $autoB = mk($ceq, 'auto', 'action', 'other', 'auto');
$send = mk(eqn('whatsapp', 'Moi'), 'Envoyer', 'action', 'message', 'send');
$e = new ollamaAgent(); $e->setEqType_name('ollamaAgent')->setName('Énergie')->setIsEnable(1);
foreach (['agent_type' => 'energie', 'en_enable' => 1, 'en_presence' => tag($pres) . ' ; =1', 'en_soc' => tag($soc), 'en_grid' => tag($grid),
          'en_has_heat' => 1, 'en_heat_run' => tag($soff), 'en_heat_stop' => tag($son), 'en_heat_surplus' => 1500, 'en_heat_preheat_return' => 0,
          'en_has_wh' => 1, 'en_wh_cmd' => tag($ce), 'en_wh_normal' => 50, 'en_wh_boost' => 60, 'en_wh_surplus' => 600, 'en_wh_vac_cmd' => tag($vacB), 'en_wh_normal_cmd' => tag($autoB),
          'en_return_time' => date('H:i', time() + 8 * 3600), 'en_night_msg' => 0, 'notify_cmd' => tag($send), 'en_test_notify' => 1] as $k => $v) { $e->setConfiguration($k, $v); }
$e->save();

$clock = 10;
$seen = ['on' => 0, 'off' => 0];
/** un passage de l'agent ; la PAC suit les ordres reçus */
function tick() {
    global $e, $st, $soff, $son, $clock, $seen;
    // le temps passe : les pauses anti-va-et-vient sont écoulées (la mémoire des envois reste, elle sert à reconnaître une main)
    $a = ollamaAgent::cfgJson('en_act_' . $e->getId()) ?: [];
    foreach ($a as $k => $t) { $a[$k] = $t - 700; }
    config::save('en_act_' . $e->getId(), json_encode($a), 'ollamaAgent');
    $e->energyVars(true);
    $e->energyTick();
    foreach (['on' => [$soff, 0], 'off' => [$son, 1]] as $k => $x) {
        if (count($x[0]->executed) > $seen[$k]) {
            $seen[$k] = count($x[0]->executed);
            $st->value = $x[1];
            $st->vdate = date('Y-m-d H:i:s', time() + ($clock += 10));
        }
    }
}
/** le temps passe : les conditions vraies le sont depuis 11 min */
function later($sec = 660) {
    global $e;
    $s = ollamaAgent::cfgJson('en_rules_state_' . $e->getId()) ?: [];
    foreach ($s as $k => $x) { if (!empty($x['s'])) { $s[$k]['s'] -= $sec; } }
    config::save('en_rules_state_' . $e->getId(), json_encode($s), 'ollamaAgent');
    tick();
}
function hand($v) { global $st, $clock; $st->value = $v; $st->vdate = date('Y-m-d H:i:s', time() + ($clock += 10)); }
function msgs() { global $send; $m = array_column($send->executed, 'message'); $send->executed = []; return $m; }
function pac() { global $st; return $st->value ? 'arrêtée' : 'en marche'; }
function wh() { global $ce; return $ce->executed ? end($ce->executed)['slider'] : null; }

echo "Chauffage : à la maison\n";
tick();
check('le matin, à la maison : PAC en marche', pac() === 'en marche');
msgs(); tick(); tick();
check('rien de plus ensuite (pas de rafale, pas de message)', pac() === 'en marche' && msgs() === []);
hand(1); tick();
check('je l\'arrête à la main : elle reste arrêtée', pac() === 'arrêtée');
check('prévenu une fois « ✋ »', count(preg_grep('/✋/u', msgs())) == 1);
tick(); tick();
check('toujours arrêtée, pas de nouveau message', pac() === 'arrêtée' && msgs() === []);
hand(0); tick();
check('je la rallume : « 👍 je reprends le pilotage »', count(preg_grep('/👍/u', msgs())) == 1 && pac() === 'en marche');
hand(1); tick(); msgs();
check('arrêtée à la main de nouveau', pac() === 'arrêtée');
ollamaAgent::homeSet('vacances', time() + 3 * 86400, 'toi', ''); ollamaAgent::homeSet('normal'); tick(); msgs();
check('retour de vacances (condition déjà vraie) : la main est oubliée, PAC relancée', pac() === 'en marche');

echo "Chauffage : départ\n";
$pres->value = 0; tick();
check('trou de géolocalisation (absent depuis 1 min) : la PAC continue', pac() === 'en marche');
$pres->value = 1; tick(); msgs();
check('de retour : toujours en marche', pac() === 'en marche');
$pres->value = 0; tick(); later();
check('parti depuis 10 min : PAC arrêtée', pac() === 'arrêtée');
check('message « ❄️ Chauffage arrêté »', count(preg_grep('/❄️/u', msgs())) == 1);
tick(); tick();
check('absent : rien de plus', pac() === 'arrêtée' && msgs() === []);
hand(0); tick();
check('absent, je la rallume à distance : l\'agent la laisse en marche', pac() === 'en marche' && count(preg_grep('/✋/u', msgs())) == 1);
later();
check('… même plus tard', pac() === 'en marche');
$pres->value = 1; tick(); msgs();
check('retour : en marche', pac() === 'en marche');
$pres->value = 0; tick(); later(); msgs();
check('nouveau départ : arrêtée de nouveau (la main est oubliée)', pac() === 'arrêtée');

echo "Chauffage : surplus en mon absence\n";
$soc->value = 97; $grid->value = -2000; tick();
check('surplus depuis 1 min : on attend', pac() === 'arrêtée');
later();
check('surplus depuis 10 min : PAC en marche', pac() === 'en marche' && count(preg_grep('/☀️ Batterie pleine : surplus dans le chauffage/u', msgs())) == 1);
$grid->value = -400; tick(); later();
check('la PAC mange le surplus (400 W renvoyés) : elle continue', pac() === 'en marche');
$grid->value = 0; $soc->value = 93; later();
check('plus de surplus, batterie à 93 %, pas d\'achat : elle continue (chaleur gratuite)', pac() === 'en marche');
$soc->value = 89; tick();
check('batterie sous 90 % : PAC arrêtée (pas prise pour une main)', pac() === 'arrêtée' && count(preg_grep('/✋/u', msgs())) == 0);
$soc->value = 97; $grid->value = -2000; tick(); later(); msgs();
hand(1); tick();
check('surplus : je l\'arrête à la main → elle reste arrêtée', pac() === 'arrêtée' && count(preg_grep('/✋/u', msgs())) == 1);
later();
check('… même si le surplus continue', pac() === 'arrêtée');
$grid->value = 300; $soc->value = 85; tick(); later();
check('fin du surplus : arrêtée', pac() === 'arrêtée');
$grid->value = -2000; $soc->value = 97; tick(); later();
check('surplus le lendemain : de nouveau en marche (la main est oubliée)', pac() === 'en marche');
$grid->value = 500; $soc->value = 85; tick(); later(); msgs();

echo "Chauffage : surplus à la maison puis départ\n";
$pres->value = 1; tick();
$soc->value = 97; $grid->value = -400; tick(); later();
check('à la maison, soleil : en marche', pac() === 'en marche');
$pres->value = 0; tick(); later();
check('je pars, batterie pleine, pas d\'achat : elle continue sur le soleil', pac() === 'en marche');
$grid->value = 400; tick();
check('on achète : arrêtée', pac() === 'arrêtée');
$soc->value = 60; msgs();

echo "Chauffe-eau\n";
$grid->value = 500; tick();
check('on achète : consigne normale 50 °C', wh() == 50);
$soc->value = 97; $grid->value = -800; tick();
check('surplus depuis 1 min : on attend', wh() == 50);
later(1260);
check('surplus depuis 20 min : 60 °C', wh() == 60);
$grid->value = -100; tick(); later();
check('le chauffe-eau mange le surplus : reste à 60 °C', wh() == 60);
$grid->value = 0; $soc->value = 92; later();
check('ni surplus ni achat, batterie 92 % : reste à 60 °C', wh() == 60);
$soc->value = 85; tick();
check('batterie sous 90 % : retour à 50 °C', wh() == 50);
$n = count($ce->executed); tick(); later();
check('pas de renvoi de la même consigne', count($ce->executed) == $n);

echo "Vacances\n";
$m = new ollamaAgent(); $m->setEqType_name('ollamaAgent')->setName('Majordome')->setIsEnable(1); $m->setConfiguration('agent_type', 'majordome'); $m->save();
msgs(); ollamaAgent::homeSet('vacances', time() + 3 * 86400);
$pres->value = 0; $grid->value = 400; $soc->value = 50; tick(); later();
check('vacances : PAC arrêtée', pac() === 'arrêtée');
check('vacances : chauffe-eau en mode vacances (une fois)', count($vacB->executed) == 1, count($vacB->executed));
$mm = implode("\n", msgs());
check('message : « 🏖️ Chauffe-eau en mode vacances », pas « surplus » (la nuit, c\'est le sinon qui agit)', strpos($mm, 'surplus dans le chauffe-eau') === false && strpos($mm, '🏖️ Chauffe-eau en mode vacances') !== false, $mm);
$soc->value = 97; $grid->value = -800; tick(); later(1260);
check('vacances, surplus : chauffe-eau à 60 °C (gratuit)', wh() == 60);
$grid->value = 0; $soc->value = 96; tick();
check('vacances, plus d\'export mais on n\'achète pas : il continue', wh() == 60 && count($vacB->executed) == 1);
$grid->value = 400; $soc->value = 95; tick();
check('vacances, on achète : retour en mode vacances', count($vacB->executed) == 2, count($vacB->executed));
$grid->value = 400; $soc->value = 60; tick(); tick();
check('vacances sans surplus : il reste en mode vacances (pas de nouvel appui)', count($vacB->executed) <= 3, count($vacB->executed));
ollamaAgent::homeSet('vacances', time() + 5 * 3600);
$grid->value = 0; $soc->value = 96; tick();
check('retour dans 5 h : chauffe-eau en mode normal', count($autoB->executed) >= 1);
ollamaAgent::homeSet('vacances', time() + 2 * 3600); tick();
check('retour dans 2 h : préchauffage, PAC en marche', pac() === 'en marche');
$m->setIsEnable(0); $m->save();
check('Majordome supprimé : la maison revient en Normal', ollamaAgent::homeMode()['etat'] === 'normal');


/* ---------- Plus de cas : chaque partie repart d'un agent neuf ---------- */
$zone = mk(eqn('owntracks', 'GEO Zone'), 'Zone', 'info', 'string', 'zone'); $zone->value = 'Maison';
$base = ['agent_type' => 'energie', 'en_enable' => 1, 'en_presence' => tag($pres) . ' ; =1', 'en_soc' => tag($soc), 'en_grid' => tag($grid), 'en_zone' => tag($zone), 'en_work_zones' => 'Airbus',
         'en_has_heat' => 1, 'en_heat_run' => tag($soff), 'en_heat_stop' => tag($son), 'en_heat_surplus' => 1500, 'en_heat_preheat_return' => 0,
         'en_has_wh' => 1, 'en_wh_cmd' => tag($ce), 'en_wh_normal' => 50, 'en_wh_boost' => 60, 'en_wh_surplus' => 600, 'en_wh_vac_cmd' => tag($vacB), 'en_wh_normal_cmd' => tag($autoB),
         'en_return_time' => date('H:i', time() + 8 * 3600), 'en_night_msg' => 0, 'notify_cmd' => tag($send), 'en_test_notify' => 1];
/** agent neuf, maison à l'état donné ; PAC arrêtée depuis longtemps */
function fresh($cfg = [], $pacState = 1) {
    global $e, $base, $st, $soff, $son, $ce, $send, $seen, $pres, $soc, $grid, $zone, $m;
    $e->setIsEnable(0); $e->save();
    if (isset($m)) { $m->setIsEnable(0); $m->save(); }
    config::save('home_mode', '{}', 'ollamaAgent');
    $e = new ollamaAgent(); $e->setEqType_name('ollamaAgent')->setName('Énergie')->setIsEnable(1);
    foreach (array_merge($base, $cfg) as $k => $v) { $e->setConfiguration($k, $v); }
    $e->save();
    $st->value = $pacState; $st->vdate = date('Y-m-d H:i:s', time() - 7200);
    $soff->executed = []; $son->executed = []; $ce->executed = []; $send->executed = []; $seen = ['on' => 0, 'off' => 0];
    $pres->value = 1; $soc->value = 60; $grid->value = 500; $zone->value = 'Maison';
}
function majordome() { global $m; $m = new ollamaAgent(); $m->setEqType_name('ollamaAgent')->setName('Majordome')->setIsEnable(1); $m->setConfiguration('agent_type', 'majordome'); $m->save(); }
function sent() { global $soff, $son; return count($soff->executed) + count($son->executed); }

echo "PAC qui ne répond pas, ou lentement\n";
fresh();
config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false; }, ARRAY_FILTER_USE_KEY);
$e->energyVars(true); $e->energyTick();
$st->value = 1; // l'ordre est perdu : la PAC reste arrêtée
$n = count($soff->executed);
$e->energyVars(true); $e->energyTick();
check('ordre perdu : pas de rafale dans la minute', count($soff->executed) == $n);
tick();
check('ordre perdu : renvoyé après la pause', count($soff->executed) == $n + 1 && pac() === 'en marche');
check('aucun « ✋ » pour un ordre perdu', count(preg_grep('/✋/u', msgs())) == 0);
$st->vdate = date('Y-m-d H:i:s', time() + ($clock += 120)); tick(); tick();
check('la PAC répète son état (même valeur) : pas une main', count(preg_grep('/✋/u', msgs())) == 0 && pac() === 'en marche');

echo "Géolocalisation\n";
fresh([], 0);
tick(); msgs();
$pres->value = 0; tick(); later();
check('fausse absence de plus de 10 min : PAC arrêtée', pac() === 'arrêtée');
$pres->value = 1; tick();
check('… et relancée dès que je suis revu', pac() === 'en marche');
$pres->value = 0; tick(); $pres->value = 1; tick(); $pres->value = 0; tick(); $pres->value = 1; tick();
check('présence qui clignote : la PAC reste en marche', pac() === 'en marche' && count($son->executed) == 1);

echo "Retour du travail (heure habituelle)\n";
fresh(['en_return_time' => date('H:i', time() + 30 * 60), 'en_workday' => tag($pres) . ' ; =0'], 0);
$pres->value = 0; $zone->value = 'Airbus'; tick(); later();
check('jour de travail, retour dans 30 min, pas d\'heure calculée : pas d\'heure fixe, PAC arrêtée', pac() === 'arrêtée');
check('… sans message « 🚗 Tu rentres bientôt »', strpos(implode("\n", msgs()), 'rentres bientôt') === false);
fresh(['en_return_time' => date('H:i', time() + 30 * 60), 'en_workday' => tag($pres) . ' ; =0', 'en_approach' => tag($zone) . ' ; =Approche'], 0);
$pres->value = 0; $zone->value = 'Approche'; tick(); later();
check('zone Approche : PAC en marche avant que j\'arrive', pac() === 'en marche');
fresh(['en_return_time' => date('H:i', time() + 30 * 60), 'en_workday' => tag($pres) . ' ; =0', 'en_approach' => tag($zone) . ' ; =Approche'], 0);
$pres->value = 1; $zone->value = 'Maison'; tick(); later(); tick(); hand(1); tick(); msgs();
check('à la maison, PAC arrêtée à la main', pac() === 'arrêtée');
config::save('en_pres_' . $e->getId(), json_encode(['p' => 1, 'depart' => time() - 86400, 'retour' => time() - 43200]), 'ollamaAgent'); // parti hier, rentré hier soir
$pres->value = 0; $zone->value = 'Approche'; tick();
check('je pars à pied (zone Approche en sortant) : pas de préchauffage', pac() === 'arrêtée');
fresh(['en_return_time' => date('H:i', time() + 3 * 3600), 'en_workday' => tag($pres) . ' ; =0'], 0);
$pres->value = 0; $zone->value = 'Airbus'; tick(); later();
check('retour dans 3 h : arrêtée en attendant', pac() === 'arrêtée');
fresh(['en_return_time' => date('H:i', time() + 30 * 60), 'en_workday' => tag($soc) . ' ; =1'], 0);
$pres->value = 0; $zone->value = 'Ailleurs'; tick(); later();
check('jour de repos, sorti : pas de relance à l\'heure du travail', pac() === 'arrêtée');

echo "Soirée dehors (état Absent)\n";
fresh(['en_return_time' => date('H:i', time() + 30 * 60), 'en_workday' => tag($pres) . ' ; =0'], 0);
majordome(); $pres->value = 0;
ollamaAgent::homeSet('absent');
tick(); later();
check('nuit dehors : pas de relance à l\'heure habituelle', pac() === 'arrêtée');
$pres->value = 1; ollamaAgent::homeTick(); tick();
check('je rentre quand même : PAC en marche tout de suite', pac() === 'en marche');

echo "Vacances : cas limites\n";
fresh([], 0); majordome(); $pres->value = 0;
ollamaAgent::homeSet('vacances', time() + 4 * 86400);
tick(); later();
check('vacances : arrêtée, chauffe-eau en mode vacances', pac() === 'arrêtée' && count($vacB->executed) >= 1);
$pres->value = 1; ollamaAgent::homeTick(); tick();
check('trou de géolocalisation en vacances (vu 1 min) : toujours en vacances', ollamaAgent::homeMode()['etat'] === 'vacances');
$pres->value = 0; ollamaAgent::homeTick(); tick(); later();
check('… la PAC relancée 1 min se ré-arrête après 10 min', pac() === 'arrêtée');
$pres->value = 1; $now = time(); ollamaAgent::homeTick($now); ollamaAgent::homeTick($now + 660); tick();
check('rentré plus tôt (vu 10 min) : fin des vacances, PAC en marche', ollamaAgent::homeMode()['etat'] === 'normal' && pac() === 'en marche');
$grid->value = 500; tick();
check('… chauffe-eau revenu à 50 °C', wh() == 50);
fresh([], 0); majordome(); $pres->value = 0;
ollamaAgent::homeSet('vacances');
tick(); later();
check('vacances sans date : chauffe-eau en mode vacances, PAC arrêtée', count($vacB->executed) >= 1 && pac() === 'arrêtée');

echo "Surplus : cas limites\n";
fresh(); $pres->value = 0; tick(); later(); msgs();
$soc->value = 97; $grid->value = -2000; tick();
$s0 = ollamaAgent::cfgJson('en_rules_state_' . $e->getId()) ?: [];
foreach ($s0 as $k => $x) { if (!empty($x['s'])) { $s0[$k]['s'] -= 300; } }
config::save('en_rules_state_' . $e->getId(), json_encode($s0), 'ollamaAgent');
$grid->value = -1000; tick(); $grid->value = -2000; tick();
$s0 = ollamaAgent::cfgJson('en_rules_state_' . $e->getId()) ?: [];
foreach ($s0 as $k => $x) { if (!empty($x['s'])) { $s0[$k]['s'] -= 400; } }
config::save('en_rules_state_' . $e->getId(), json_encode($s0), 'ollamaAgent');
tick();
check('le surplus retombe sous le seuil pendant l\'attente : on recompte 10 min', pac() === 'arrêtée');
later();
check('10 min de surplus d\'affilée : en marche', pac() === 'en marche');
$soc->value = 94; $grid->value = 0; tick(); later();
check('batterie 94 % (plus « pleine »), pas d\'achat : continue', pac() === 'en marche');
$grid->value = 250; tick();
check('achat de 250 W : arrêtée', pac() === 'arrêtée');
$grid->value = 150; $soc->value = 96; tick(); later();
check('achat de 150 W, batterie pleine, pas de surplus : reste arrêtée', pac() === 'arrêtée');
fresh(['en_soc' => '']); $pres->value = 0; $grid->value = -3000; tick(); later();
check('sans batterie réglée : jamais de chauffage sur le surplus', pac() === 'arrêtée');

echo "Cartes et réglages\n";
fresh(['en_has_heat' => 0], 1);
tick(); later();
check('carte chauffage décochée : la PAC n\'est jamais touchée', sent() == 0);
fresh(['en_heat_absent_stop' => 0], 0);
$pres->value = 0; tick(); later();
check('« arrêter en mon absence » décoché : elle reste en marche', pac() === 'en marche' && count($son->executed) == 0);
fresh(['en_heat_surplus' => ''], 1);
$pres->value = 0; $soc->value = 100; $grid->value = -3000; tick(); later();
check('pas de seuil de surplus : pas de chauffage sur le surplus', pac() === 'arrêtée' && count($soff->executed) == 0);
fresh(['en_has_wh' => 0]);
$soc->value = 100; $grid->value = -3000; tick(); later();
check('carte chauffe-eau décochée : consigne jamais touchée', count($ce->executed) == 0);
fresh(['en_presence' => '']);
$pres->value = 0; tick(); later();
check('présence non réglée : on considère que tu es là (PAC en marche)', pac() === 'en marche');

echo "Redémarrage du démon\n";
fresh([], 0); tick(); tick();
$n = sent();
config::save('en_rules_state_' . $e->getId(), '{}', 'ollamaAgent');
tick(); tick();
check('mémoire des règles perdue : au plus un ordre (le même), pas de va-et-vient', sent() <= $n + 1 && pac() === 'en marche');

echo "Chauffe-eau : à la main\n";
fresh(); tick();
check('départ : 50 °C', wh() == 50);
$n = count($ce->executed); tick(); later();
check('je le règle à 55 °C à la main : l\'agent ne le remet pas à 50', count($ce->executed) == $n);
$soc->value = 97; $grid->value = -900; tick(); later(1260);
check('surplus : 60 °C', wh() == 60);
$grid->value = 400; $soc->value = 85; tick();
check('on achète : 50 °C', wh() == 50);
$soc->value = 92; $grid->value = 0; tick(); later();
check('batterie entre 90 et 95 %, ni achat ni surplus : rien ne bouge', wh() == 50 && count($ce->executed) == $n + 2);
fresh(['en_wh_surplus' => 600]);
$soc->value = 97; $grid->value = -700; tick();
$soc->value = 97; $grid->value = -500; tick(); later();
check('surplus qui retombe sous 600 W pendant l\'attente : pas de 60 °C', wh() != 60);

echo "Les deux en même temps\n";
fresh(); $pres->value = 0; tick(); later(); msgs();
$soc->value = 97; $grid->value = -2500; tick(); later(1260);
check('gros surplus en mon absence : PAC en marche et chauffe-eau à 60 °C', pac() === 'en marche' && wh() == 60);
$grid->value = 300; $soc->value = 89; tick();
check('fin du soleil : PAC arrêtée et chauffe-eau à 50 °C', pac() === 'arrêtée' && wh() == 50);
check('un message par action, sans « ✋ »', count(preg_grep('/✋/u', $mm = msgs())) == 0, json_encode($mm, JSON_UNESCAPED_UNICODE));

echo "« Je rentre à 22h30 »\n";
fresh(['en_workday' => tag($soc) . ' ; =1'], 1); // jour de repos : l'heure habituelle ne compte pas
$pres->value = 0; tick(); later(); msgs();
$at = time() + 30 * 60;
$r = ollamaAgent::returnAnswer('Je rentre a ' . date('G\hi', $at));
check('« Je rentre a 22h30 » compris sans IA, réponse courte', $r === '👍 Retour à ' . date('H\hi', $at) . ' noté.', (string)$r);
tick(); later();
check('retour dans 30 min : PAC en marche (même un jour de repos)', pac() === 'en marche');
check('message « Préchauffage lancé pour ton retour »', count(preg_grep('/Préchauffage lancé/u', msgs())) == 1);
$pres->value = 1; tick(); tick();
check('je rentre, la PAC tourne déjà : aucun message « préchauffage » de plus', pac() === 'en marche' && count(preg_grep('/chauffage/ui', msgs())) == 0);
config::save('en_return_once', 0, 'ollamaAgent');
$fmt = function ($t) { return date('H\hi', $t); };
$n0 = time();
check('« j\'arrive dans 20 min »', ollamaAgent::returnAnswer('j\'arrive dans 20 min') === '👍 Retour à ' . $fmt($n0 + 1200) . ' noté.');
check('« @energie je serai là vers 19h »', strpos((string)ollamaAgent::returnAnswer('@energie je serai là vers 19h'), 'noté') !== false);
check('« je rentre dans 1h30 »', ollamaAgent::returnAnswer('je rentre dans 1h30') === '👍 Retour à ' . $fmt(time() + 5400) . ' noté.');
check('une autre phrase n\'est pas prise pour un retour', ollamaAgent::returnAnswer('je rentre les poubelles') === null && ollamaAgent::returnAnswer('quelle heure est-il à 22h ?') === null);
config::save('en_return_once', 0, 'ollamaAgent');

echo "Réponse de l'IA quand une action est refusée\n";
check('commande refusée : la réponse ne prétend pas l\'avoir faite', ollamaAgent::failedActions(['Commande #13309# non autorisée.']) === ['je n\'ai pas le droit de piloter cet appareil (il n\'est pas dans les « Commandes autorisées » de l\'agent)']);
check('commande faite : rien à corriger', ollamaAgent::failedActions(['Commande #13309# exécutée avec succès.']) === []);

echo "« Allume le chauffage » par message\n";
fresh([], 1); tick(); msgs(); // à la maison : la règle la met en marche
check('« allume le chauffage » quand elle tourne : déjà en marche, rien envoyé', ollamaAgent::heatAnswer('allume le chauffage') === '🔥 Le chauffage est déjà en marche.');
$n = count($son->executed);
$r = ollamaAgent::heatAnswer('@majordome eteints le chauffage');
hand(1);
check('« éteins la PAC » : arrêtée, réponse courte', count($son->executed) == $n + 1 && strpos((string)$r, '👍 Chauffage éteint') === 0, (string)$r);
tick(); tick();
check('l\'agent la laisse arrêtée, sans « ✋ » en plus', pac() === 'arrêtée' && count(preg_grep('/✋/u', msgs())) == 0);
$pres->value = 0; tick(); later(); $pres->value = 1; tick();
check('départ puis retour : le pilotage normal reprend', pac() === 'en marche');
check('une autre phrase n\'allume rien', ollamaAgent::heatAnswer('le chauffage consomme combien ?') === null);
$r = ollamaAgent::heatAnswer('relance le chauffage demain à 6h');
check('« relance le chauffage demain à 6h » : programmé une fois, pas une règle', strpos((string)$r, '⏰ Maison chaude') === 0 && strpos($r, 'à 06h00') !== false, (string)$r);
$r = ollamaAgent::heatAnswer('rallume la pac demain à 15h');
check('« demain à 15h » : bien demain, même dit le matin', strpos((string)$r, 'demain à 15h00') !== false, (string)$r);
check('deux demandes gardées, dans l\'ordre : « Chaud demain à 06h00 ; Chaud demain à 15h00 »', ollamaAgent::heatProgText() === 'Chaud demain à 06h00 ; Chaud demain à 15h00', ollamaAgent::heatProgText());
ollamaAgent::heatAnswer('éteins le chauffage demain à 8h');
$r = ollamaAgent::heatAnswer('annule le chauffage programmé');
check('« annule le chauffage programmé » avec 3 demandes : il les liste et demande laquelle, rien d\'annulé', strpos($r, '❓ Lequel ?') === 0 && strpos($r, '2. Éteint demain à 08h00') !== false && substr_count(ollamaAgent::heatProgText(), ';') === 2, $r);
$r = ollamaAgent::heatAnswer('annule le chauffage de 8h');
check('« annule le chauffage de 8h » : seulement celle-là', ollamaAgent::heatProgText() === 'Chaud demain à 06h00 ; Chaud demain à 15h00', $r . ' | ' . ollamaAgent::heatProgText());
$r = ollamaAgent::heatAnswer('annule le chauffage de 10h');
check('« de 10h » qui n\'existe pas : rien d\'annulé, il dit ce qui est programmé', strpos($r, 'Rien de programmé à 10h00') !== false);
check('« annule tout le chauffage » : toutes', strpos(ollamaAgent::heatAnswer('annule tout le chauffage'), '(2 demandes)') !== false && ollamaAgent::heatProgText() === '—');
ollamaAgent::heatAnswer('allume le chauffage demain à 6h');
check('une seule : « annule le chauffage programmé » l\'annule directement', ollamaAgent::heatAnswer('annule le chauffage programmé') === '👍 Chauffage programmé annulé.' && ollamaAgent::heatProgText() === '—');
$t5 = strtotime("tomorrow 05:00");
ollamaAgent::heatAnswer('allume le chauffage demain à 5h'); ollamaAgent::heatAnswer('éteins le chauffage demain à 8h');
ollamaAgent::heatTick($t5 + 30);
check('à 5h : la première s\'exécute et disparaît, celle de 8h reste', ollamaAgent::heatProgText($t5 + 30) === 'Éteint aujourd\'hui à 08h00', ollamaAgent::heatProgText($t5 + 30));
config::remove('en_heat_at', 'ollamaAgent');
config::remove('en_heat_at', 'ollamaAgent');

echo "Outil « chauffage » de l'IA\n";
fresh([], 1); tick(); msgs();
$call = function ($obj, $name, $args) { $m = new ReflectionMethod($obj, $name); $m->setAccessible(true); return $m->invokeArgs($obj, $args); };
$names = array_map(function ($t) { return $t['function']['name'] ?? ''; }, $call($e, 'buildReadTools', []));
check('l\'IA de l\'agent Énergie a l\'outil « chauffage »', in_array('chauffage', $names, true), json_encode($names));
check('« marche » quand elle tourne : déjà en marche, rien envoyé', $call($e, 'executeToolCall', ['chauffage', ['etat' => 'marche'], []]) === '🔥 Le chauffage est déjà en marche.');
$n = count($son->executed);
$r = $call($e, 'executeToolCall', ['chauffage', ['etat' => 'arret'], []]);
hand(1);
check('« arret » : PAC arrêtée, réponse du plugin', count($son->executed) == $n + 1 && strpos($r, '👍 Chauffage éteint') === 0, $r);
tick(); tick();
check('l\'agent la laisse arrêtée', pac() === 'arrêtée' && count(preg_grep('/✋/u', msgs())) == 0);
$hand0 = count($soff->executed);
$e->energyVars(true);
$res = $call($e, 'runClaudeActions', ['{"faire":"chauffage","etat":"marche"}', []]);
hand(0); $send->executed = [];
check('Claude écrit {"faire":"chauffage"…} sans bloc ```actions : fait quand même', count($soff->executed) == $hand0 + 1 && strpos($res[1][0] ?? '', '👍 Chauffage allumé') === 0, json_encode($res, JSON_UNESCAPED_UNICODE));
check('… et le JSON n\'est pas renvoyé tel quel', $res[0] === '');
tick(); tick();
check('une seule réponse : ni 🧪 du journal ni « 👍 remis comme le veut la règle » en plus', msgs() === [], json_encode($send->executed, JSON_UNESCAPED_UNICODE));
$e->setConfiguration('en_has_heat', 0); $e->save();
$names = array_map(function ($t) { return $t['function']['name'] ?? ''; }, $call($e, 'buildReadTools', []));
check('carte chauffage décochée : pas d\'outil « chauffage »', !in_array('chauffage', $names, true));

echo "« Lance le chauffage à 22h38 »\n";
fresh(['en_heat_absent_stop' => 0], 1); $pres->value = 0; tick(); msgs();
$n = count($soff->executed);
$at = time() + 30 * 60;
$r = ollamaAgent::heatAnswer('@majordome lance le chauffage a ' . date('G\hi', $at));
check('heure à venir : rien tout de suite, réponse « ⏰ »', count($soff->executed) == $n && $r === '⏰ Maison chaude à ' . date('H\hi', $at) . '.', (string)$r);
ollamaAgent::heatTick($at - 60);
check('pas avant l\'heure', count($soff->executed) == $n);
ollamaAgent::heatTick($at + 10); hand(0);
check('à l\'heure : allumé, et prévenu « 👍 Chauffage allumé. »', count($soff->executed) == $n + 1 && in_array('👍 Chauffage allumé.', msgs(), true));
ollamaAgent::heatTick($at + 120);
check('une seule fois', count($soff->executed) == $n + 1);
$past = time() - 58 * 60;
$r = ollamaAgent::heatAnswer('lance le chauffage a ' . date('G\hi', $past));
check('heure déjà passée (il y a 58 min) : programmé demain, et dit clairement', $r === '⏰ Maison chaude demain à ' . date('H\hi', $past) . '.', (string)$r);
$r = ollamaAgent::heatAnswer('eteins le chauffage dans 20 min');
check('« éteins le chauffage dans 20 min »', $r === '⏰ Chauffage éteint à ' . date('H\hi', time() + 1200) . '.', (string)$r);
config::remove('en_heat_at', 'ollamaAgent');

echo "« Chauffage à 6h » = chaud à 6h, calcul de démarrage en temps réel\n";
$tin = mk(eqn('z2m', 'Salon temp'), 'Température', 'info', 'numeric', 'tin'); $tin->value = 16;
$tex = mk(eqn('meteo', 'Dehors'), 'Température', 'info', 'numeric', 'tex'); $tex->value = 5;
fresh(['en_heat_absent_stop' => 0, 'en_th_temp' => '#' . $tin->id . '#', 'en_th_ext' => '#' . $tex->id . '#', 'en_th_loss' => '0.3', 'en_th_kwh_deg' => '1.5', 'en_th_pmax' => '3000', 'en_th_target' => '20'], 1);
$pres->value = 0; tick(); msgs();
$n = count($soff->executed);
$at = time() + 5 * 3600;
$lead = $e->heatLeadFor($at);
$r = ollamaAgent::heatAnswer('allume le chauffage a ' . date('G\hi', $at));
check('réponse : chaude à l\'heure, chauffe lancée avant', $lead > 0 && strpos((string)$r, '⏰ Maison chaude ') === 0 && strpos($r, 'à ' . date('H\hi', $at)) !== false && strpos($r, 'chauffe lancée vers') !== false, $r . ' lead=' . $lead);
ollamaAgent::heatTick($at - $lead * 60 - 120);
check('pas avant l\'heure calculée', count($soff->executed) == $n);
ollamaAgent::heatTick($at - $lead * 60 + 60); hand(0);
check('lancé à l\'heure calculée (' . $lead . ' min avant), pas à l\'heure dite', count($soff->executed) == $n + 1);
$tin->value = 21;
$at2 = time() + 3 * 3600;
check('déjà chaud : lancé à l\'heure dite, pas avant', $e->heatLeadFor($at2) < 60);
config::remove('en_heat_at', 'ollamaAgent');
$at3 = time() + 4 * 3600;
$r = ollamaAgent::heatAnswer('Que l\'on soit a la consigne a ' . date('G\hi', $at3));
check('« que l\'on soit à la consigne à 22h30 » : maison chaude à cette heure, sans IA', strpos((string)$r, '⏰ Maison chaude') === 0 && (function () { $v = config::byKey('en_heat_at', 'ollamaAgent', '[]'); $v = is_array($v) ? $v : (json_decode((string)$v, true) ?: []); return count($v) === 1; })(), (string)$r);
config::remove('en_heat_at', 'ollamaAgent');
$r = ollamaAgent::heatAnswer('je veux qu\'il fasse chaud pour ' . date('G\h', $at3));
check('« qu\'il fasse chaud pour 6h » : idem', strpos((string)$r, '⏰ Maison chaude') === 0, (string)$r);
config::remove('en_heat_at', 'ollamaAgent');
$tin->value = 18.6; $n0 = count($son->executed ?? []) + count($soff->executed);
$r = ollamaAgent::heatAnswer('@majordome a quel heure la maison sera chaude?');
check('« à quelle heure la maison sera chaude ? » : heure calculée, rien allumé', strpos((string)$r, 'chaud vers') !== false && count($son->executed ?? []) + count($soff->executed) === $n0, (string)$r);
check('question détectée', ollamaAgent::isQuestion('a quel heure la maison sera chaude?') && ollamaAgent::isQuestion('@majordome quand est-ce que le robot passe'));
check('demande polie ou impérative avec « ? » : pas une question', !ollamaAgent::isQuestion('tu peux allumer le chauffage ?') && !ollamaAgent::isQuestion('allume le chauffage ?') && !ollamaAgent::isQuestion('ferme les volets'));
check('Majordome : état réel du chauffage lu chez l\'agent Énergie', strpos(ollamaAgent::energyDevicesNow(), 'Chauffage : ') !== false, ollamaAgent::energyDevicesNow());
check('question « quelle consigne à 22h ? » : pas une demande', ollamaAgent::heatAnswer('quelle consigne a 22h ?') === null);
config::remove('en_heat_at', 'ollamaAgent');

echo "Façons de dire courantes : chauffage, retour, vacances compris sans IA\n";
foreach (ollamaAgentMessaging::phrases() as $p) {
    if (!in_array($p[2], ['heat', 'return', 'home'], true)) { continue; }
    $r = $p[2] === 'heat' ? ollamaAgent::heatAnswer($p[1]) : ($p[2] === 'return' ? ollamaAgent::returnAnswer($p[1]) : ollamaAgent::homeAnswer($p[1]));
    check('« ' . $p[0] . ' » → « ' . $p[1] . ' »', $r !== null, 'pas compris');
    config::remove('en_heat_at', 'ollamaAgent');
}
ollamaAgent::homeSet('normal', null, 'toi', '');
check('phrase connue reconnue telle quelle (sans IA)', ollamaAgentMessaging::knownPhrase('On mange quoi ?') === 'qu\'est-ce qu\'on mange ce soir ?');
echo "Protection de la batterie (mode de l'onduleur)\n";
$mode = mk(eqn('victron', 'MultiPlus'), 'Choisir Mode', 'action', 'select', 'mode_set');
$lastMode = function () use ($mode) { return $mode->executed ? end($mode->executed)['select'] : null; };
fresh(['en_has_heat' => 0, 'en_has_wh' => 0, 'en_has_batmode' => 1, 'en_bat_mode' => tag($mode)]);
$soc->value = 60; tick(); later();
$n0 = count($mode->executed);
$soc->value = ''; tick(); later(); later();
check('charge illisible (MQTT muet, vide) : pas de « Charger only »', $lastMode() !== 'Charger only', json_encode($mode->executed));
$soc->value = 30; tick(); later();
check('entre 20 et 40 % : rien ne change', count($mode->executed) == $n0 && $lastMode() !== 'Charger only');
$soc->value = 20; tick();
check('20 % depuis 1 min : on attend (2 min)', $lastMode() !== 'Charger only');
later();
check('20 % depuis 2 min : « Charger only »', $lastMode() === 'Charger only', json_encode($mode->executed));
check('message « 🔋 Batterie à 20 % »', count(preg_grep('/🔋 Batterie à 20 %/u', msgs())) == 1);
$n = count($mode->executed);
$soc->value = 25; tick(); later(); $soc->value = 39; tick(); later();
check('remonte à 39 % : reste en « Charger only »', count($mode->executed) == $n);
$soc->value = 40; tick(); later();
check('40 % : remis en « On »', $lastMode() === 'On', json_encode($mode->executed));
$n = count($mode->executed); tick(); later();
check('pas de renvoi', count($mode->executed) == $n);
$soc->value = 60;

echo "Mode de l'onduleur : vérifié, renvoyé toutes les 10 min s'il n'est pas passé\n";
$modeInfo = mk($mode->eq, 'Mode', 'info', 'string', 'mode'); $modeInfo->value = 'On';
$mode->link = $modeInfo->getId(); $mode->executed = [];
fresh(['en_has_heat' => 0, 'en_has_wh' => 0, 'en_has_batmode' => 1, 'en_bat_mode' => tag($mode)]);
$soc->value = 60; tick(); later();
check('premier passage, déjà en « On » : rien envoyé, pas de message', $mode->executed === [] && count(preg_grep('/🔋/u', msgs())) == 0);
$soc->value = 20; tick(); later(); msgs();
check('20 % : « Charger only » envoyé', $lastMode() === 'Charger only');
$n = count($mode->executed);
tick(); later();
check('pas passé (toujours « On ») : on attend 10 min', count($mode->executed) == $n);
$spt = 'en_spt_' . $e->getId() . '_' . $mode->getId();
config::save($spt, time() - 601, 'ollamaAgent');
tick();
check('10 min plus tard, toujours pas passé : renvoyé, avec « 🔁 … je renvoie la commande »', count($mode->executed) == $n + 1 && count(preg_grep('/🔁 MultiPlus toujours en « On » au lieu de « Charger only »/u', msgs())) == 1);
$modeInfo->value = 'Charger only'; tick();
check('passé : « ✅ MultiPlus : « Charger only » bien passé »', count(preg_grep('/✅ MultiPlus : « Charger only » bien passé/u', msgs())) == 1);
tick(); later();
check('ensuite plus rien', count($mode->executed) == $n + 1 && msgs() === []);
// l'onduleur repasse tout seul en « Off » (BMS) : 2 fois on renvoie (en silence la 2e), la 3e on s'arrête 2 h avec un seul ⚠️
$flip = function () use ($modeInfo, $spt) {
    $modeInfo->value = 'Off'; config::save($spt, time() - 601, 'ollamaAgent'); tick(); // renvoi
    $modeInfo->value = 'Charger only'; tick(); // passé
};
$flip();
$m1 = msgs();
check('repassé tout seul en « Off » (1re fois) : renvoyé, avec messages', count($mode->executed) == $n + 2 && count(preg_grep('/🔁/u', $m1)) == 1, json_encode($m1, JSON_UNESCAPED_UNICODE));
$flip();
check('2e fois : renvoyé en silence', count($mode->executed) == $n + 3 && msgs() === []);
$modeInfo->value = 'Off'; config::save($spt, time() - 601, 'ollamaAgent'); tick();
$m3 = msgs();
check('3e fois en 2 h : plus de renvoi, un seul « ⚠️ … repasse tout seul en « Off » »', count($mode->executed) == $n + 3 && count(preg_grep('/⚠️ MultiPlus repasse tout seul en « Off » \(3 fois en 2 h\)/u', $m3)) == 1, json_encode($m3, JSON_UNESCAPED_UNICODE));
config::save($spt, time() - 601, 'ollamaAgent'); tick(); later();
check('pendant la pause : rien, pas de message', count($mode->executed) == $n + 3 && msgs() === []);
foreach (['_rev', '_pause', '_ok', '_n'] as $x) config::remove($spt . $x, 'ollamaAgent');
$modeInfo->value = 'Charger only';
$soc->value = 60; $mode->link = '';

echo "Fenêtre ouverte : chauffage arrêté (durée réglable)\n";
$weq = eqn('z2m', 'Fenêtre Chambre');
$win = mk($weq, 'contact', 'info', 'binary', 'contact'); $win->value = 1; // contact zigbee : 1 = fermé
fresh(['en_heat_win' => 1, 'en_heat_win_min' => 15, 'en_heat_win_cmds' => '!' . tag($win)], 0);
tick(); msgs();
check('fenêtre fermée : PAC en marche', pac() === 'en marche');
$win->value = 0; tick();
check('fenêtre ouverte depuis 1 min : la PAC continue', pac() === 'en marche');
later();
check('ouverte depuis 11 min (réglé à 15) : toujours en marche', pac() === 'en marche');
later();
check('ouverte depuis plus de 15 min : PAC arrêtée', pac() === 'arrêtée');
$m1 = msgs();
check('message « 🪟 Fenêtre Chambre ouverte depuis 15 min : chauffage arrêté »', count(array_filter($m1, function ($x) { return strpos($x, '🪟 Fenêtre Chambre ouverte depuis 15 min') !== false; })) === 1, json_encode($m1));
check('pas de « ✋ » : ce n\'est pas une main', strpos(implode("\n", $m1), '✋') === false);
tick(); tick();
check('toujours ouverte : rien de plus', pac() === 'arrêtée' && msgs() === []);
$win->value = 1; tick();
check('fenêtre refermée : la PAC repart toute seule (tu es là)', pac() === 'en marche');
$win->value = 0; tick();
fresh(['en_heat_win' => 0, 'en_heat_win_cmds' => '!' . tag($win)], 0);
tick(); later(); later();
check('case décochée : fenêtre ouverte, la PAC continue', pac() === 'en marche');
$win->value = 1;

echo "Ce que l'IA lit sur les appareils (état réel)\n";
fresh([], 0);
tick(); msgs();
check('à la maison, PAC en marche : « Chauffage : EN MARCHE »', strpos($e->devicesNow(), 'Chauffage : EN MARCHE') !== false, $e->devicesNow());
hand(1); tick(); msgs();
$dn = $e->devicesNow();
check('je l\'arrête alors que je suis là : « Chauffage : ARRÊTÉ — changé par toi »', strpos($dn, 'Chauffage : ARRÊTÉ — changé par toi') !== false, $dn);
foreach (['injectedContext' => [], 'claudeDossier' => [false]] as $meth => $args) {
    $txt = (function () use ($meth, $args) { $r = new ReflectionMethod($this, $meth); $r->setAccessible(true); return $r->invokeArgs($this, $args); })->call($e);
    check('dossier de l\'IA (' . $meth . ') : état réel, avec la consigne de ne rien déduire des règles', strpos($txt, 'APPAREILS MAINTENANT') !== false && strpos($txt, 'ARRÊTÉ — changé par toi') !== false);
}

echo "Mesures illisibles : on ne décide rien sur une valeur vide\n";
fresh([], 0);
tick(); msgs();
check('à la maison : PAC en marche', pac() === 'en marche');
$st->value = ''; $st->vdate = date('Y-m-d H:i:s', time() + 3600); tick(); later();
$m = msgs();
check('état de la PAC illisible (module hors ligne) : pas de « ✋ », rien envoyé', strpos(implode("\n", $m), '✋') === false, json_encode($m));
check('l\'IA lit « état illisible », pas « ARRÊTÉ »', strpos($e->devicesNow(), 'état illisible') !== false, $e->devicesNow());
$st->value = 0; tick(); msgs();
$pres->value = ''; tick(); later(); later();
check('présence illisible : la PAC n\'est pas arrêtée pour autant', pac() === 'en marche', json_encode(msgs()));
$pres->value = 1; tick(); msgs();

echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
