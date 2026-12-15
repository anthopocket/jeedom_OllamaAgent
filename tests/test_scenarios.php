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
$ce = mk(eqn('jMQTT', 'Chauffe-eau'), 'Consigne', 'action', 'slider', 'consigne');
$send = mk(eqn('whatsapp', 'Moi'), 'Envoyer', 'action', 'message', 'send');
$e = new ollamaAgent(); $e->setEqType_name('ollamaAgent')->setName('Énergie')->setIsEnable(1);
foreach (['agent_type' => 'energie', 'en_enable' => 1, 'en_presence' => tag($pres) . ' ; =1', 'en_soc' => tag($soc), 'en_grid' => tag($grid),
          'en_has_heat' => 1, 'en_heat_run' => tag($soff), 'en_heat_stop' => tag($son), 'en_heat_surplus' => 1500, 'en_heat_preheat_return' => 0,
          'en_has_wh' => 1, 'en_wh_cmd' => tag($ce), 'en_wh_normal' => 50, 'en_wh_boost' => 60, 'en_wh_surplus' => 600, 'en_wh_vac' => 20,
          'en_return_time' => date('H:i', time() + 8 * 3600), 'en_night_msg' => 0, 'notify_cmd' => tag($send), 'en_test_notify' => 1] as $k => $v) { $e->setConfiguration($k, $v); }
$e->save();

$clock = 10;
$seen = ['on' => 0, 'off' => 0];
/** un passage de l'agent ; la PAC suit les ordres reçus */
function tick() {
    global $e, $st, $soff, $son, $clock, $seen;
    // le temps passe : les pauses anti-va-et-vient sont écoulées (la mémoire des envois reste, elle sert à reconnaître une main)
    $a = ollamaAgent::cfgJson('en_act_' . $e->getId());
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
function later() {
    global $e;
    $s = ollamaAgent::cfgJson('en_rules_state_' . $e->getId());
    foreach ($s as $k => $x) { if (!empty($x['s'])) { $s[$k]['s'] -= 660; } }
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
later();
check('surplus depuis 10 min : 60 °C', wh() == 60);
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
ollamaAgent::homeSet('vacances', time() + 3 * 86400);
$pres->value = 0; $grid->value = 400; $soc->value = 50; tick(); later();
check('vacances : PAC arrêtée', pac() === 'arrêtée');
check('vacances : chauffe-eau à 20 °C', wh() == 20);
$soc->value = 97; $grid->value = -800; tick(); later();
check('vacances, surplus : chauffe-eau à 60 °C (gratuit)', wh() == 60);
$grid->value = 400; $soc->value = 85; tick();
check('vacances, on achète : 20 °C', wh() == 20);
ollamaAgent::homeSet('vacances', time() + 5 * 3600);
$grid->value = 0; $soc->value = 96; tick();
check('retour dans 5 h, même sans achat : 50 °C pour avoir de l\'eau chaude', wh() == 50);
ollamaAgent::homeSet('vacances', time() + 2 * 3600); tick();
check('retour dans 2 h : préchauffage, PAC en marche', pac() === 'en marche');
$m->setIsEnable(0); $m->save();
check('Majordome supprimé : la maison revient en Normal', ollamaAgent::homeMode()['etat'] === 'normal');

echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
