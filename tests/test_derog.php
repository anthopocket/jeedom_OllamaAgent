<?php
/* Tests : dérogations de l'agent Énergie (marche normale = règles ; dérogation = appareil tenu jusqu'à une heure ou au retour) */
require_once getenv('JT_ROOT') . '/plugins/ollamaAgent/core/class/ollamaAgent.class.php';
$ok = 0; $ko = 0;
function check($label, $cond, $detail = '') { global $ok, $ko; if ($cond) { $ok++; echo "  ok   $label\n"; } else { $ko++; echo "  ÉCHEC $label" . ($detail !== '' ? " → $detail" : '') . "\n"; } }
function tag($c) { return '#' . $c->getId() . '#'; }
function mk($eq, $name, $type, $sub, $lid) { $c = new cmd(); $c->eq = $eq; $c->name = $name; $c->type = $type; $c->subType = $sub; $c->logicalId = $lid; $c->save(); return $c; }
function eqn($plugin, $name) { $e = new eqLogic(); $e->setEqType_name($plugin)->setName($name)->setIsEnable(1); $e->save(); return $e; }
function clearGap() { config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false; }, ARRAY_FILTER_USE_KEY); }

echo "Dérogations\n";
$ce = eqn('virtual', 'Chauffe-eau');
$st = mk($ce, 'Etat', 'info', 'binary', 'etat'); $st->value = 0;
$on = mk($ce, 'On', 'action', 'other', 'on'); $on->link = $st->getId();
$off = mk($ce, 'Off', 'action', 'other', 'off'); $off->link = $st->getId();
$pac = eqn('virtual', 'PAC');
$cons = mk($pac, 'Consigne', 'action', 'slider', 'consigne');
$lamp = mk(eqn('virtual', 'Lampe'), 'On', 'action', 'other', 'lon');
$pres = mk(eqn('owntracks', 'GEO'), 'Présence', 'info', 'binary', 'presence'); $pres->value = 1;
$e = new ollamaAgent(); $e->setEqType_name('ollamaAgent')->setName('Agent Energie')->setIsEnable(1);
foreach (['agent_type' => 'energie', 'en_enable' => 1, 'en_presence' => tag($pres) . ' ; =1'] as $k => $v) { $e->setConfiguration($k, $v); }
$e->save();
$e->setEnergyRules([
    ['on' => 1, 'nom' => 'Chauffe-eau en marche', 'si' => 'VRAI', 'alors' => tag($on)],
    ['on' => 1, 'nom' => 'Chauffage 20 °C', 'si' => 'VRAI', 'alors' => tag($cons) . ' = 20'],
]);
$e->energyTick();
check('marche normale : chauffe-eau allumé par sa règle', count($on->executed) == 1);
$devs = $e->derogationDevices();
check('appareils dérogeables : ceux des règles, avec On et Off', count($devs) == 2 && isset(reset($devs)['cmds'][$off->getId()]), json_encode($devs, JSON_UNESCAPED_UNICODE));
check('refusé : un appareil sans marche normale', strpos($e->derogationAdd(['appareil' => tag($lamp), 'fin' => date('Y-m-d H:i', time() + 3600)]), 'pas piloté') !== false);
check('refusé : sans fin', strpos($e->derogationAdd(['appareil' => tag($off)]), 'Il faut une fin') !== false);
check('refusé : consigne sans valeur', strpos($e->derogationAdd(['appareil' => tag($cons), 'fin' => date('Y-m-d H:i', time() + 3600)]), 'valeur') !== false);
$st->value = 1;
$r = $e->derogationAdd(['appareil' => tag($off), 'fin' => date('Y-m-d H:i', time() + 3600), 'raison' => 'absent ce soir']);
check('dérogation posée', strpos($r, 'Dérogation : Chauffe-eau Off') === 0 && strpos($r, 'règles normales reprennent') !== false, $r);
clearGap(); $e->energyTick();
check('le chauffe-eau est coupé (la dérogation passe avant la règle normale)', count($off->executed) == 1 && count($on->executed) == 1, json_encode([count($off->executed), count($on->executed)]));
$st->value = 0; clearGap(); $e->energyTick();
check('pendant la dérogation, la règle normale ne le rallume pas', count($on->executed) == 1);
$e->derogationAdd(['appareil' => tag($cons), 'valeur' => '16', 'fin' => date('Y-m-d H:i', time() + 7200)]);
clearGap(); $e->energyTick();
check('consigne de dérogation envoyée (16)', end($cons->executed)['slider'] == 16, json_encode($cons->executed));
check('deux dérogations en cours', count($e->derogations()) == 2);
check('remplace la dérogation du même appareil', strpos($e->derogationAdd(['appareil' => tag($cons), 'valeur' => '15', 'fin' => date('Y-m-d H:i', time() + 7200)]), '15') !== false && count($e->derogations()) == 2);
// fin à l'heure dite : la marche normale reprend
$list = ollamaAgent::cfgJson('en_derog_' . $e->getId(), '[]');
foreach ($list as &$d) { if ($d['cmd'] == $off->getId()) { $d['fin'] = time() - 1; } } unset($d);
config::save('en_derog_' . $e->getId(), json_encode($list), 'ollamaAgent');
$send = mk(eqn('jeewhatsapp', 'WA'), 'Envoyer', 'action', 'message', 'send'); $e->setConfiguration('notify_cmd', tag($send)); $e->save();
clearGap(); $e->energyTick();
check('fin : chauffe-eau rendu à sa règle normale (rallumé)', count($on->executed) == 2, json_encode(count($on->executed)));
check('fin : message « reprise normale »', (bool)preg_grep('/Fin de dérogation : Chauffe-eau Off \(heure de fin atteinte\)/', array_column($send->executed, 'message')), json_encode($send->executed, JSON_UNESCAPED_UNICODE));
// au retour : ne compte qu'après un départ
$e->derogationAdd(['appareil' => tag($off), 'au_retour' => true]);
$e->derogations();
check('au retour : encore là tant que je ne suis pas parti', count($e->derogations()) == 2);
$pres->value = 0; $e->derogations();
$pres->value = 1;
check('au retour : finie quand je rentre', count($e->derogations()) == 1);
check('annuler par nom', strpos($e->derogationCancel('PAC'), 'annulée') !== false && count($e->derogations()) == 0);
check('30 jours au plus', ($x = $e->derogationAdd(['appareil' => tag($off), 'fin' => date('Y-m-d H:i', time() + 90 * 86400)])) && (int)ollamaAgent::cfgJson('en_derog_' . $e->getId(), '[]')[0]['fin'] <= time() + 30 * 86400 + 5, $x);
$e->derogationCancel('toutes');
echo "Fin « au travail »\n";
check('refusé si les zones de travail ne sont pas réglées', strpos($e->derogationAdd(['appareil' => tag($off), 'au_travail' => true]), 'zones de travail') !== false);
$zone = mk(eqn('owntracks', 'GEO2'), 'Zone', 'info', 'string', 'zone'); $zone->value = 'Charlotte';
$e->setConfiguration('en_zone', tag($zone)); $e->setConfiguration('en_work_zones', 'Airbus, Agence'); $e->save();
$r = $e->derogationAdd(['appareil' => tag($off), 'au_travail' => true, 'fin' => date('Y-m-d', time() + 86400) . ' 12:00', 'raison' => 'nuit chez Charlotte']);
check('posée : « ou dès que tu es au travail »', strpos($r, 'dès que tu es au travail') !== false, $r);
$e->derogations();
check('chez Charlotte : la dérogation continue', count($e->derogations()) == 1);
$zone->value = 'Airbus';
check('vu chez Airbus : fin, marche normale', count($e->derogations()) == 0 && (bool)preg_grep('/tu es au travail/', array_column($send->executed, 'message')));
echo "Majordome → agent Énergie\n";
$mj = new ollamaAgent(); $mj->setEqType_name('ollamaAgent')->setName('Majordome')->setIsEnable(1); $mj->setConfiguration('agent_type', 'majordome'); $mj->save();
check('le Majordome peut déroger (via l\'agent Énergie)', $mj->canDerogate() && strpos($mj->derogationHelp(), 'Chauffe-eau') !== false && strpos($mj->derogationHelp(), 'au_travail') !== false, $mj->derogationHelp());
$run = new ReflectionMethod($mj, 'runClaudeActions'); $run->setAccessible(true);
list($clean, $done) = $run->invoke($mj, "Bonne soirée.\n```actions\n[{\"faire\":\"derogation\",\"appareil\":" . $off->getId() . ",\"fin\":\"" . date('Y-m-d', time() + 86400) . " 05:00\",\"raison\":\"pas là ce soir\"}]\n```", []);
$dl = $e->derogations();
check('Claude : le bloc « derogation » du Majordome est posé chez l\'agent Énergie', $clean === 'Bonne soirée.' && count($dl) == 1 && $dl[0]['par'] === 'Majordome', json_encode($done, JSON_UNESCAPED_UNICODE));
list($clean, $done) = $run->invoke($mj, "C'est noté.\n```actions\n[{\"faire\":\"fin_derogation\",\"quoi\":\"toutes\"}]\n```", []);
check('Claude : fin de dérogation', count($e->derogations()) == 0, json_encode($done, JSON_UNESCAPED_UNICODE));
check('une dérogation est une action (proposée en mode « Proposer »)', (new ReflectionMethod('ollamaAgent', 'isActionTool'))->invoke(null, 'deroger'));

echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
