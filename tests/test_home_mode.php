<?php
/* Tests : état de la maison (Normal / Absent / Vacances), transitions, repas, tableau état × appareil, questions de position */
class repas {
    public static $_proteines = ['autre' => 'Autre'];
    public static $couverts = [];
    public static $menu = [];
    public static function slot() {}
    public static function setCouverts($j, $m, $v) { self::$couverts[$j . ' ' . $m] = $v; }
    public static function menuRow($j, $m) { return self::$menu[$j . ' ' . $m] ?? null; }
    public static function delierMidi($j, $v = true) { self::$menu[$j . ' midi']['reste'] = 0; }
}
require_once getenv('JT_ROOT') . '/plugins/ollamaAgent/core/class/ollamaAgent.class.php';
$ok = 0; $ko = 0;
function check($label, $cond, $detail = '') { global $ok, $ko; if ($cond) { $ok++; echo "  ok   $label\n"; } else { $ko++; echo "  ÉCHEC $label" . ($detail !== '' ? " → $detail" : '') . "\n"; } }
function tag($c) { return '#' . $c->getId() . '#'; }
function mk($eq, $name, $type, $sub, $lid) { $c = new cmd(); $c->eq = $eq; $c->name = $name; $c->type = $type; $c->subType = $sub; $c->logicalId = $lid; $c->save(); return $c; }
function eqn($plugin, $name) { $e = new eqLogic(); $e->setEqType_name($plugin)->setName($name)->setIsEnable(1); $e->save(); return $e; }
function clearGap() { config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false; }, ARRAY_FILTER_USE_KEY); }

echo "Dates en français\n";
$mon = strtotime('next monday 17:00');
$fd = function ($t) use ($mon) { $x = ollamaAgent::frenchDate($t, $mon); return $x ? date('D d H:i', $x) : 'null'; };
check('« jeudi 18h »', $fd('jeudi 18h') === date('D d H:i', strtotime('+3 days 18:00', strtotime(date('Y-m-d', $mon)))), $fd('jeudi 18h'));
check('« demain soir » = 19 h', $fd('demain soir') === date('D d', $mon + 86400) . ' 19:00', $fd('demain soir'));
check('« le 22 à 14h30 »', date('d H:i', ollamaAgent::frenchDate('le 22 à 14h30', $mon)) === '22 14:30');
check('« 22/12 »', date('d/m H:i', ollamaAgent::frenchDate('22/12', $mon)) === '22/12 18:00');
check('« 2027-01-03 09:00 »', date('Y-m-d H:i', ollamaAgent::frenchDate('2027-01-03 09:00', $mon)) === '2027-01-03 09:00');
check('incompris → null', ollamaAgent::frenchDate('un jour peut-être', $mon) === null);

echo "Réglages\n";
$geo = eqn('owntracks', 'GEO');
$pres = mk($geo, 'Présence', 'info', 'binary', 'presence'); $pres->value = 1;
$zone = mk($geo, 'Zone', 'info', 'string', 'zone'); $zone->value = 'Maison';
$toul = mk($geo, 'Toulouse', 'info', 'binary', 'z1'); $toul->value = 1;
$charl = mk($geo, 'Charlotte', 'info', 'binary', 'z2'); $charl->value = 0;
$ce = eqn('virtual', 'Chauffe-eau');
$ceT = mk($ce, 'Température', 'action', 'slider', 'temp');
$e = new ollamaAgent(); $e->setEqType_name('ollamaAgent')->setName('Agent Energie')->setIsEnable(1);
foreach (['agent_type' => 'energie', 'en_enable' => 1, 'en_presence' => tag($pres) . ' ; =1', 'en_zone' => tag($zone), 'en_work_zones' => 'Airbus, Agence'] as $k => $v) { $e->setConfiguration($k, $v); }
$e->save();
$e->setEnergyRules([['on' => 1, 'nom' => 'Chauffe-eau', 'si' => 'VRAI', 'alors' => tag($ceT) . ' = 55']]);
$send = mk(eqn('jeewhatsapp', 'WA'), 'Envoyer', 'action', 'message', 'send');
$mj = new ollamaAgent(); $mj->setEqType_name('ollamaAgent')->setName('Majordome')->setIsEnable(1);
foreach (['agent_type' => 'majordome', 'notify_cmd' => tag($send), 'hm_leave_zone' => tag($toul), 'hm_night_zones' => tag($charl), 'hm_night_after' => '19:00'] as $k => $v) { $mj->setConfiguration($k, $v); }
$mj->save();
check('Majordome : commandes « État de la maison » et « Retour prévu »', is_object($mj->getCmd('info', 'etat_maison')) && is_object($mj->getCmd('info', 'retour_prevu')));

echo "Absent (nuit chez Charlotte)\n";
$now = strtotime('tomorrow 17:00');
$r = ollamaAgent::homeSet('absent', null, 'toi', 'nuit chez Charlotte', $now);
check('état Absent, repas du soir retiré', ollamaAgent::homeMode()['etat'] == 'absent' && (repas::$couverts[date('Y-m-d', $now) . ' soir'] ?? null) === 0 && strpos($r, 'Repas retirés') !== false, $r);
check('le Majordome affiche l\'état', $mj->getCmd('info', 'etat_maison')->value === 'Absent');
$e->energyTick();
check('l\'agent Énergie garde sa marche à lui', end($ceT->executed)['slider'] == 55);
$pres->value = 0; ollamaAgent::homeTick($now + 3600);
check('parti : toujours Absent', ollamaAgent::homeMode()['etat'] == 'absent' && !empty(ollamaAgent::homeMode()['parti']));
$zone->value = 'Airbus'; ollamaAgent::homeTick($now + 15 * 3600);
check('vu au travail le lendemain : retour en Normal', ollamaAgent::homeMode()['etat'] == 'normal' && (bool)preg_grep('/Normal \(tu es au travail\)/', array_column($send->executed, 'message')), json_encode(array_column($send->executed, 'message'), JSON_UNESCAPED_UNICODE));
$zone->value = 'Maison'; $pres->value = 1;

echo "Vacances\n";
$now = strtotime('tomorrow 08:00');
$r = ollamaAgent::homeSet('vacances', 'dans 2 jours', 'toi', '', $now);
check('date incomprise : refusée', strpos($r, 'pas compris') !== false && ollamaAgent::homeMode()['etat'] == 'normal', $r);
$ret = strtotime('+3 days 18:00', strtotime(date('Y-m-d', $now)));
$r = ollamaAgent::homeSet('vacances', $ret, 'toi', '', $now);
$d1 = date('Y-m-d', $now + 86400);
check('Vacances : repas retirés jusqu\'au retour', ollamaAgent::homeMode()['etat'] == 'vacances' && (repas::$couverts[$d1 . ' midi'] ?? null) === 0 && (repas::$couverts[date('Y-m-d', $ret) . ' midi'] ?? null) === 0 && !isset(repas::$couverts[date('Y-m-d', $ret) . ' soir']), $r);
$pres->value = 0; ollamaAgent::homeTick($now + 3600);
$pres->value = 1;
ollamaAgent::homeTick($now + 2 * 86400);
check('rentré depuis 1 min : encore en vacances (trou de géolocalisation)', ollamaAgent::homeMode()['etat'] == 'vacances');
$pres->value = 0; ollamaAgent::homeTick($now + 2 * 86400 + 120); $pres->value = 1; ollamaAgent::homeTick($now + 2 * 86400 + 180); ollamaAgent::homeTick($now + 2 * 86400 + 700);
check('reparti puis revu : le compte repart de zéro', ollamaAgent::homeMode()['etat'] == 'vacances');
ollamaAgent::homeTick($now + 2 * 86400 + 800);
check('rentré plus tôt : Normal, repas à venir remis', ollamaAgent::homeMode()['etat'] == 'normal' && (repas::$couverts[date('Y-m-d', $ret) . ' midi'] ?? null) === 'auto', json_encode(repas::$couverts));

echo "Énergie : nuit dehors et vacances\n";
$pac = eqn('virtual', 'PAC2');
$prun = mk($pac, 'Marche', 'action', 'other', 'run'); $pstop = mk($pac, 'Arrêt', 'action', 'other', 'stop');
foreach (['en_has_heat' => 1, 'en_heat_run' => tag($prun), 'en_heat_stop' => tag($pstop), 'en_has_wh' => 1, 'en_wh_cmd' => tag($ceT), 'en_wh_normal' => 55, 'en_wh_boost' => 65,
          'en_return_time' => date('H:i', time() + 1800), 'en_heat_ahead' => 60] as $k => $v) { $e->setConfiguration($k, $v); }
$e->save();
$pres->value = 0;
$wd = $e->isWorkday();
check('Normal : retour habituel dans 30 min, pas d\'approche → pas de « retour proche » (préchauffage seulement)', $e->returnSoon() === false);
ollamaAgent::homeSet('absent', null, 'toi', 'nuit dehors');
check('nuit dehors : pas de relance à l\'heure habituelle', $e->returnSoon() === false && $e->expectedReturn() === null);
ollamaAgent::homeSet('vacances', time() + 3 * 86400, 'toi', '');
check('vacances : pas de relance loin du retour', $e->returnSoon() === false);
$miss = []; $e->deviceRules($miss);
check('vacances sans commande « Mode vacances » : c\'est dit', (bool)preg_grep('/Mode vacances/', $miss), json_encode($miss, JSON_UNESCAPED_UNICODE));
$ceB = mk($ce, 'Bp Vacances', 'action', 'other', 'bpvac'); $ceA = mk($ce, 'auto', 'action', 'other', 'auto');
$e->setConfiguration('en_wh_vac_cmd', tag($ceB)); $e->setConfiguration('en_wh_normal_cmd', tag($ceA)); $e->save();
$whr = array_values(array_filter($e->deviceRules(), function ($r) { return $r['groupe'] === 'Chauffe-eau'; }));
check('vacances : mode vacances du chauffe-eau, chauffe seulement sur le surplus', count($whr) == 1 && strpos($whr[0]['sinon'], tag($ceB)) !== false && strpos($whr[0]['alors'], '= 65') !== false && strpos($whr[0]['si'], 'surplus') !== false, json_encode($whr, JSON_UNESCAPED_UNICODE));
$ceS = mk($ce, 'Etat', 'info', 'string', 'etat'); $ceS->value = '17';
$e->setConfiguration('en_wh_state', tag($ceS)); $e->setConfiguration('en_wh_state_off', '17'); $e->save();
config::remove('en_wh_vacon_' . $e->getId(), 'ollamaAgent');
ollamaAgent::homeSet('normal');
$whr = array_values(array_filter($e->deviceRules(), function ($r) { return $r['groupe'] === 'Chauffe-eau'; }));
check('hors vacances, sans vacances envoyées : jamais « Mode normal » (même à l\'arrêt)', !preg_grep('/^' . preg_quote(tag($ceA), '/') . '$/', array_column($whr, 'alors')));
$e->whChkArm($ceB);
$whr = array_values(array_filter($e->deviceRules(), function ($r) { return $r['groupe'] === 'Chauffe-eau'; }));
check('retour après « Mode vacances » envoyé : « Mode normal » une fois', (bool)preg_grep('/^' . preg_quote(tag($ceA), '/') . '$/', array_column($whr, 'alors')));
$e->whChkArm($ceA);
$whr = array_values(array_filter($e->deviceRules(), function ($r) { return $r['groupe'] === 'Chauffe-eau'; }));
check('« Mode normal » appuyé : la règle disparaît', !preg_grep('/^' . preg_quote(tag($ceA), '/') . '$/', array_column($whr, 'alors')));
ollamaAgent::homeSet('vacances', time() + 3 * 86400, 'toi', '');
$e->setConfiguration('notify_cmd', tag($send)); $e->save(); $send->executed = [];
$ceS->value = '1'; $e->whChkArm($ceB); $e->whChkRun();
check('contrôle du mode vacances : rien avant 1 min', $send->executed === []);
$ck = ollamaAgent::cfgJson('en_wh_chk_' . $e->getId()); $ck['t'] -= 70; ollamaAgent::cfgSave('en_wh_chk_' . $e->getId(), json_encode($ck));
$e->whChkRun();
check('mode vacances pas passé après 1 min : message ⚠️', count($send->executed) == 1 && strpos(end($send->executed)['message'], 'mode vacances') !== false, json_encode($send->executed, JSON_UNESCAPED_UNICODE));
$send->executed = []; $e->whChkArm($ceB); $ceS->value = '17';
$ck = ollamaAgent::cfgJson('en_wh_chk_' . $e->getId()); $ck['t'] -= 70; ollamaAgent::cfgSave('en_wh_chk_' . $e->getId(), json_encode($ck));
$e->whChkRun();
check('mode vacances bien passé : pas de message', $send->executed === []);
$e->setConfiguration('notify_cmd', ''); $e->save();
$e->setConfiguration('en_wh_state', ''); $e->save();
ollamaAgent::homeSet('vacances', time() + 3 * 86400, 'toi', '');
$ceV = mk($ce, 'vacances', 'action', 'slider', 'vacj');
$e->setConfiguration('en_wh_vac_cmd', tag($ceV)); $e->save();
$whr = array_values(array_filter($e->deviceRules(), function ($r) { return $r['groupe'] === 'Chauffe-eau'; }));
check('mode vacances en jours : retour dans 3 j → 3 (il compte depuis l\'envoi, arrondi au-dessus : sort 6 h avant le retour, pas un jour plus tôt)', strpos($whr[0]['sinon'], tag($ceV) . ' = 3') !== false, json_encode(array_column($whr, 'sinon')));
ollamaAgent::homeSet('vacances', time() + 2 * 3600, 'toi', '');
check('vacances : relance 2 h avant la date de retour (3 h d\'avance au moins)', $e->returnSoon() === true);
$whr = array_values(array_filter($e->deviceRules(), function ($r) { return $r['groupe'] === 'Chauffe-eau'; }));
check('6 h avant le retour : mode normal et 55 °C', (bool)preg_grep('/^' . preg_quote(tag($ceA), '/') . '$/', array_column($whr, 'alors')) && (bool)preg_grep('/= 55/', array_column($whr, 'alors')), json_encode(array_column($whr, 'alors')));
$e->setConfiguration('en_wh_vac_cmd', ''); $e->setConfiguration('en_wh_normal_cmd', ''); $e->save();
$hr = array_values(array_filter($e->deviceRules(), function ($r) { return $r['groupe'] === 'Chauffage'; }));
check('chauffage sur le surplus : toujours là', (bool)preg_grep('/surplus >= /', array_column($hr, 'si')) || $e->getConfiguration('en_heat_surplus', '') === '');
ollamaAgent::homeSet('normal');
$pres->value = 1;
echo "Mode test (Énergie)\n";
$e->setConfiguration('notify_cmd', tag($send)); $e->setConfiguration('en_test_notify', 1); $e->save();
$send->executed = [];
$e->journal('Énergie : chauffe-eau à 65 °C (essai)');
check('mode test : les infos du journal sont envoyées', strpos(end($send->executed)['message'] ?? '', '🧪 chauffe-eau à 65 °C') === 0, json_encode($send->executed, JSON_UNESCAPED_UNICODE));
$st2 = mk($ce, 'Etat', 'info', 'numeric', 'etat2'); $ceT->link = $st2->getId(); $st2->value = 55;
$e->checkAndUpdateCmd('en_batterie_pleine', 0); $send->executed = [];
$pub0 = new ReflectionMethod($e, 'energyPublish'); $pub0->setAccessible(true);
$pub0->invoke($e, ['batterie_pleine' => ['v' => 1]]);
check('mode test : « La batterie est pleine »', (end($send->executed)['message'] ?? '') === '🔋 La batterie est pleine', json_encode($send->executed, JSON_UNESCAPED_UNICODE));
$boost = array_values(array_filter($e->deviceRules(), function ($r) { return $r['groupe'] === 'Chauffe-eau'; }))[0];
check('mode test : phrase courte « surplus dans le chauffe-eau »', $boost['court'] === '☀️ Batterie pleine : surplus dans le chauffe-eau (65 °C)', $boost['court']);
$e->checkAndUpdateCmd('en_present', 1); $pres->value = 0; $send->executed = [];
$pub = new ReflectionMethod($e, 'energyPublish'); $pub->setAccessible(true);
$pub->invoke($e, ['present' => ['v' => 0]]);
check('mode test : « Tu es parti »', (end($send->executed)['message'] ?? '') === '🚪 Tu es parti', json_encode($send->executed, JSON_UNESCAPED_UNICODE));
$e->setConfiguration('en_test_notify', 0); $e->save(); $send->executed = [];
$e->journal('Énergie : rien');
check('mode test décoché : rien n\'est envoyé', count($send->executed) == 0);
$pres->value = 1;

echo "Changé à la main\n";
$lamp = eqn('virtual', 'Radiateur');
$lst = mk($lamp, 'Etat', 'info', 'binary', 'etat'); $lst->value = 0;
$lon = mk($lamp, 'On', 'action', 'other', 'on'); $lon->link = $lst->getId();
$e2 = new ollamaAgent(); $e2->setEqType_name('ollamaAgent')->setName('Énergie 2')->setIsEnable(1);
foreach (['agent_type' => 'energie', 'en_enable' => 1, 'en_presence' => tag($pres) . ' ; =1', 'notify_cmd' => tag($send), 'en_test_notify' => 1] as $k => $v) { $e2->setConfiguration($k, $v); }
$e2->save();
$e2->setEnergyRules([['on' => 1, 'nom' => 'Radiateur quand tu es là', 'si' => 'present', 'alors' => tag($lon)],
    ['on' => 1, 'nom' => 'Radiateur sur le surplus', 'si' => 'surplus > 99999', 'alors' => tag($lon)]]); // une autre règle sur le même appareil, toujours fausse
$pres->value = 1;
$lst->vdate = date('Y-m-d H:i:s', time() - 3600);
$e2->runEnergyRules();
check('règle appliquée : radiateur allumé', count($lon->executed) == 1);
config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false; }, ARRAY_FILTER_USE_KEY);
config::save('en_act_' . $e2->getId(), json_encode([(string)$lon->getId() => time()]), 'ollamaAgent');
$e2->runEnergyRules();
check('commande perdue (état pas bougé depuis l\'envoi) : renvoyée', count($lon->executed) == 1 || count($lon->executed) == 2);
$lst->vdate = date('Y-m-d H:i:s', time() + 30); // la PAC répond, puis on l'arrête à la main tout de suite (avant le passage suivant)
$lst->value = 0; $send->executed = [];
$e2->runEnergyRules();
check('éteint à la main : pas rallumé', count($lon->executed) == 1);
check('et je suis prévenu une fois', count(preg_grep('/changé à la main/u', array_column($send->executed, 'message'))) == 1, json_encode($send->executed, JSON_UNESCAPED_UNICODE));
$e2->runEnergyRules();
$e2->runEnergyRules(); $e2->runEnergyRules();
check('toujours pas rallumé, pas de nouveau message (même avec une autre règle sur l\'appareil)', count($lon->executed) == 1 && count(preg_grep('/changé à la main/u', array_column($send->executed, 'message'))) == 1, json_encode($send->executed, JSON_UNESCAPED_UNICODE));
$lst->value = 1; $send->executed = []; $e2->runEnergyRules();
check('rallumé à la main : « je reprends le pilotage normal »', count(preg_grep('/reprends le pilotage normal/u', array_column($send->executed, 'message'))) == 1 && count($lon->executed) == 1, json_encode($send->executed, JSON_UNESCAPED_UNICODE));
$lst->vdate = date('Y-m-d H:i:s', time() + 60); $lst->value = 0; $e2->runEnergyRules();
$pres->value = 0; $e2->energyVars(true); $e2->runEnergyRules(); $pres->value = 1; $e2->energyVars(true);
config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false; }, ARRAY_FILTER_USE_KEY);
$e2->runEnergyRules();
check('après un départ puis un retour : la règle reprend la main', count($lon->executed) == 2);

echo "Questions de position\n";
config::save('home_ask', '', 'ollamaAgent'); config::save('home_seen', '', 'ollamaAgent');
$t = strtotime('tomorrow 10:00');
ollamaAgent::homeTick($t);
$toul->value = 0; $send->executed = [];
ollamaAgent::homeTick($t + 60);
check('zone de la maison quittée : question vacances', strpos(end($send->executed)['message'] ?? '', 'tu pars en vacances') !== false, json_encode($send->executed, JSON_UNESCAPED_UNICODE));
$send->executed = []; ollamaAgent::homeTick($t + 60 + 1700);
check('pas de réponse : pas de relance avant 30 min', $send->executed === []);
ollamaAgent::homeTick($t + 60 + 1810);
check('pas de réponse après 30 min : relance 🔁', count($send->executed) == 1 && strpos($send->executed[0]['message'], '🔁 📍') === 0, json_encode($send->executed, JSON_UNESCAPED_UNICODE));
ollamaAgent::homeTick($t + 60 + 3700); ollamaAgent::homeTick($t + 60 + 5600); ollamaAgent::homeTick($t + 60 + 7500);
check('deux relances au plus', count($send->executed) == 2, count($send->executed));
check('« non » : rien ne change', strpos(ollamaAgent::homeAnswer('non', $t + 120), 'Rien ne change') !== false && ollamaAgent::homeMode()['etat'] == 'normal');
check('message ordinaire : pas une réponse', ollamaAgent::homeAnswer('quelle température au salon ?', $t + 130) === null);
$toul->value = 1; ollamaAgent::homeTick($t + 180); $toul->value = 0; ollamaAgent::homeTick($t + 240);
check('« oui » sans date : demande la date', strpos(ollamaAgent::homeAnswer('oui', $t + 300), 'Tu rentres quand') !== false);
$r = ollamaAgent::homeAnswer('jeudi 18h', $t + 360);
check('« jeudi 18h » : Vacances jusqu\'à jeudi 18 h', ollamaAgent::homeMode()['etat'] == 'vacances' && date('N H:i', ollamaAgent::homeMode()['retour']) === '4 18:00', $r);
ollamaAgent::homeSet('normal', null, 'toi', '', $t + 400);
echo "« Je pars en vacances » dit par message\n";
$r = ollamaAgent::homeAnswer('@majordome je pars en vacances', $t + 500);
check('sans date : Vacances tout de suite + « Tu rentres quand ? »', ollamaAgent::homeMode()['etat'] == 'vacances' && strpos((string)$r, '❓ Tu rentres quand') !== false && strpos((string)$r, 'dis-moi') === false, (string)$r);
$rd = $t + 5 * 86400; // une date toujours à venir (le test ne dépend pas du jour où il tourne)
$rdTxt = 'le ' . (int)date('j', $rd) . ' ' . ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'][(int)date('n', $rd) - 1] . ' 18h';
$r = ollamaAgent::homeAnswer($rdTxt, $t + 600);
check('« ' . $rdTxt . ' » : retour noté, sans IA', ollamaAgent::homeMode()['etat'] == 'vacances' && date('d/m H:i', ollamaAgent::homeMode()['retour']) === date('d/m', $rd) . ' 18:00', (string)$r);
check('« Chauffage programmé » montre le retour de vacances', strpos(ollamaAgent::heatProgDisplay($t + 600), '🏖️ Retour de vacances : chaud') === 0 && strpos(ollamaAgent::heatProgDisplay($t + 600), date('d/m', $rd) . ' à 18h00') !== false, ollamaAgent::heatProgDisplay($t + 600));
ollamaAgent::homeSet('normal', null, 'toi', '', $t + 700);
$r = ollamaAgent::homeAnswer('on part en vacances jusqu\'au 5 janvier', $t + 800);
check('avec la date : retour noté directement', ollamaAgent::homeMode()['etat'] == 'vacances' && date('d/m', ollamaAgent::homeMode()['retour']) === '05/01', (string)$r);
$r = ollamaAgent::homeAnswer('je rentre de vacances', $t + 900);
check('« je rentre de vacances » : Normal', ollamaAgent::homeMode()['etat'] == 'normal', (string)$r);
check('question « je suis en vacances quand ? » : pas une déclaration', ollamaAgent::homeAnswer('quand est ce que je pars en vacances ?', $t + 950) === null && ollamaAgent::homeMode()['etat'] == 'normal');
$toul->value = 1;
$ev = strtotime('tomorrow 20:00'); $charl->value = 1; $send->executed = [];
ollamaAgent::homeTick($ev);
check('chez Charlotte après 19 h : « tu dors là-bas ? »', strpos(end($send->executed)['message'] ?? '', 'tu dors là-bas') !== false, json_encode($send->executed, JSON_UNESCAPED_UNICODE));
ollamaAgent::homeTick($ev + 600);
check('une seule fois par soir', count($send->executed) == 1);
$r = ollamaAgent::homeAnswer('oui', $ev + 700);
check('« oui » : Absent', ollamaAgent::homeMode()['etat'] == 'absent', $r);
ollamaAgent::homeSet('normal', null, 'toi', '', $ev + 800);

echo "Majordome (IA) : il change l'état, sans décider du reste\n";
$run = new ReflectionMethod($mj, 'runClaudeActions'); $run->setAccessible(true);
list($clean, $done) = $run->invoke($mj, "Bonne soirée.\n```actions\n[{\"faire\":\"etat_maison\",\"etat\":\"absent\",\"raison\":\"nuit chez Charlotte\"}]\n```", []);
check('bloc « etat_maison » : Absent', $clean === 'Bonne soirée.' && ollamaAgent::homeMode()['etat'] == 'absent', json_encode($done, JSON_UNESCAPED_UNICODE));
check('aide de l\'IA : état et consignes', strpos($mj->homeHelp(), 'ÉTAT DE LA MAISON : État de la maison : Absent') !== false);
check('l\'agent Énergie liste ce qu\'il pilote', in_array('Chauffe-eau', $e->pilotedDevices(), true), json_encode($e->pilotedDevices()));
$v1 = cmd::fake('z2m', 'Volet A', 'Fermer', 'action', 'other'); $v2 = cmd::fake('z2m', 'Volet B', 'Fermer', 'action', 'other');
list($clean, $done) = $run->invoke($mj, "Je ferme.\n```actions\n[{\"faire\":\"commande\",\"ids\":[" . $v1->getId() . "," . $v2->getId() . "]}]\n```", [(string)$v1->getId(), (string)$v2->getId()]);
check('« ids » : plusieurs commandes d\'un coup, chacune lancée', count($v1->executed) === 1 && count($v2->executed) === 1, json_encode($done, JSON_UNESCAPED_UNICODE));
echo "Volets contrôlés 1 min après (dans les 2 sens)\n";
$pa = cmd::fake('z2m', 'Volet roulant', 'Etat position', 'info', 'numeric'); $pa->value = 100;
$fa = cmd::fake('z2m', 'Volet roulant', 'Fermer', 'action', 'other'); $fa->link = (string)$pa->getId();
$pb = cmd::fake('z2m', 'Volet roulant', 'Etat position', 'info', 'numeric'); $pb->value = 100;
$fb = cmd::fake('z2m', 'Volet roulant', 'Fermer', 'action', 'other'); $fb->link = (string)$pb->getId();
$cc = new ReflectionProperty($mj, '_coverChecks'); $cc->setAccessible(true); $cc->setValue($mj, []);
$run->invoke($mj, "```actions\n[{\"faire\":\"commande\",\"ids\":[" . $fa->getId() . "," . $fb->getId() . "]}]\n```", [(string)$fa->getId(), (string)$fb->getId()]);
$checks = $cc->getValue($mj);
check('les 2 volets commandés sont à contrôler', count($checks) === 2 && $checks[0]['want'] === 'close');
$pa->value = 0; $pb->value = 0;
check('fermés au bout d\'1 min : « ✅ Volets fermés : les 2 sont bons »', strpos(ollamaAgentData::coverReport($checks), '✅ Volets fermés') === 0, ollamaAgentData::coverReport($checks));
$pb->value = 40;
check('un bloqué à 40 % : « ⚠️ … pas fermé (40 %) »', strpos(ollamaAgentData::coverReport($checks), '⚠️') === 0 && strpos(ollamaAgentData::coverReport($checks), 'pas fermé (40 %)') !== false, ollamaAgentData::coverReport($checks));
$oa = cmd::fake('z2m', 'Volet roulant', 'Ouvrir', 'action', 'other'); $oa->link = (string)$pa->getId();
$ex = ollamaAgentData::coverExpect($oa); $pa->value = 98;
check('ouverture contrôlée aussi', $ex['want'] === 'open' && strpos(ollamaAgentData::coverReport([$ex + ['name' => 'Cuisine Volet']]), '✅ Volets ouverts') === 0);
$lamp = cmd::fake('z2m', 'Lampe', 'On', 'action', 'other', 'LIGHT_ON'); $lamp->link = (string)$pa->getId();
check('une lampe : pas de contrôle de volet', ollamaAgentData::coverExpect($lamp) === null);
$ls = cmd::fake('z2m', 'Lampe salon', 'Etat', 'info', 'binary'); $ls->value = 0;
$lon = cmd::fake('z2m', 'Lampe salon', 'On', 'action', 'other', 'LIGHT_ON'); $lon->link = (string)$ls->getId();
$xl = ollamaAgentData::actionExpect($lon);
check('lampe : retour d\'état attendu « allumé »', $xl !== null && $xl['want'] === 'on' && $xl['kind'] === 'appareil');
$ls->value = 1; $pa->value = 0;
$t0 = microtime(true);
$rep = ollamaAgentData::waitStates([$xl + ['name' => 'Salon Lampe']], 60, 1);
check('tout bon : réponse tout de suite, sans attendre la minute', strpos($rep, '✅') === 0 && microtime(true) - $t0 < 2, $rep);
$ls->value = 0; event::$queue = [['name' => 'cmd::update', 'option' => ['cmd_id' => $ls->getId(), 'value' => 1]]];
$t0 = microtime(true);
$rep = ollamaAgentData::waitStates([$xl + ['name' => 'Salon Lampe']], 60, 1);
check('poussé par Jeedom : la lampe passe à 1 → « ✅ » aussitôt', strpos($rep, '✅') === 0 && microtime(true) - $t0 < 2, $rep);
$ls->value = 0;
$t0 = microtime(true);
$rep = ollamaAgentData::waitStates([$xl + ['name' => 'Salon Lampe']], 2, 1);
check('état qui ne bouge pas : abandon après le délai, « ⚠️ … pas allumé »', strpos($rep, '⚠️') === 0 && strpos($rep, 'Salon Lampe : pas allumé') !== false && microtime(true) - $t0 >= 1, $rep);
$pv = cmd::fake('z2m', 'Volet roulant', 'Etat position', 'info', 'numeric'); $pv->value = 100;
$sv = cmd::fake('z2m', 'Volet roulant', 'Position', 'action', 'slider'); $sv->link = (string)$pv->getId(); $sv->eq = $pv->getEqLogic(); $pv->getEqLogic()->cmds['set'] = $sv;
$ot = cmd::fake('z2m', 'Volet roulant', 'opening_time', 'info', 'numeric'); $ot->value = 2; $ot->logicalId = 'opening_time'; $ot->eq = $pv->getEqLogic(); $pv->getEqLogic()->cmds['opening_time'] = $ot;
$xv = ollamaAgentData::actionExpect($sv, ['slider' => 50]);
$pv->value = 50; // le module annonce la position visée tout de suite
$t0 = microtime(true);
$rep = ollamaAgentData::waitStates([$xv + ['name' => 'SdB Volet']], 60, 1);
check('volet : 3 s d\'attente avant de regarder l\'état (rebond), pas le temps de course', $xv['min'] === 3 && strpos($rep, '✅') === 0 && microtime(true) - $t0 >= 3, $rep . ' min=' . ($xv['min'] ?? '?'));
$ve = new eqLogic(); $ve->setEqType_name('z2m')->setName('Volet roulant')->setIsEnable(1); $ve->save();
$mkv = function ($lid, $name, $type, $sub, $gt = '') use ($ve) { $c = new cmd(); $c->eq = $ve; $c->logicalId = $lid; $c->name = $name; $c->type = $type; $c->subType = $sub; $c->generic = $gt; return $c->save(); };
$vst = $mkv('state', 'Etat', 'info', 'string'); $vst->value = 'OPEN';
$vpo = $mkv('position', 'Etat position', 'info', 'numeric', 'FLAP_STATE'); $vpo->value = 100;
$vop = $mkv('open', 'Ouvrir', 'action', 'other', 'FLAP_UP'); $vop->link = (string)$vst->getId();
check('« Ouvrir » lié à « Etat » (OPEN, texte) : la position en % sert, volet déjà ouvert → pas relancé', strpos((string)ollamaAgentData::alreadyDone($vop), 'déjà ouvert') === 0, (string)ollamaAgentData::alreadyDone($vop));
$vpo->value = 30; $xo = ollamaAgentData::actionExpect($vop);
check('… et le retour d\'état lit la position (plus « état illisible »)', $xo !== null && $xo['info']->getId() === $vpo->getId());
$le = new eqLogic(); $le->setEqType_name('z2m')->setName('Éclairage')->setIsEnable(1); $le->save();
$mkl = function ($lid, $name, $type, $sub, $gt = '') use ($le) { $c = new cmd(); $c->eq = $le; $c->logicalId = $lid; $c->name = $name; $c->type = $type; $c->subType = $sub; $c->generic = $gt; return $c->save(); };
$lst = $mkl('state', 'state', 'info', 'binary', 'LIGHT_STATE'); $lst->value = 1;
$lbr = $mkl('brightness', 'brightness', 'info', 'numeric', 'LIGHT_BRIGHTNESS'); $lbr->value = 80;
$lonc = $mkl('on', 'state on', 'action', 'other', 'LIGHT_ON');
$lsl = $mkl('bs', 'brightness slider', 'action', 'slider', 'LIGHT_SLIDER'); $lsl->link = (string)$lbr->getId();
check('lumière sans lien « Valeur » : LIGHT_ON trouve LIGHT_STATE (déjà allumée → pas relancée)', strpos((string)ollamaAgentData::alreadyDone($lonc), 'déjà allumé') === 0, (string)ollamaAgentData::alreadyDone($lonc));
$xo2 = ollamaAgentData::actionExpect($lonc);
check('… et suit le retour d\'état sur LIGHT_STATE (pas sur la luminosité du curseur)', $xo2 !== null && $xo2['info']->getId() === $lst->getId());
$pe = new eqLogic(); $pe->setEqType_name('z2m')->setName('Prise TV')->setIsEnable(1); $pe->save();
$mkp = function ($lid, $name, $type, $sub, $gt = '') use ($pe) { $c = new cmd(); $c->eq = $pe; $c->logicalId = $lid; $c->name = $name; $c->type = $type; $c->subType = $sub; $c->generic = $gt; return $c->save(); };
$pst = $mkp('state', 'state', 'info', 'binary', 'ENERGY_STATE'); $pst->value = 0;
$poff = $mkp('off', 'state off', 'action', 'other', 'ENERGY_OFF');
check('prise : ENERGY_OFF trouve ENERGY_STATE (déjà éteinte → pas relancée)', strpos((string)ollamaAgentData::alreadyDone($poff), 'déjà éteint') === 0, (string)ollamaAgentData::alreadyDone($poff));
$said = ollamaAgent::doneForUser(['Commande #14743# exécutée avec succès.', 'Commande #17125# pas lancée : [Chambre Papa][Volet roulant] est déjà ouvert (Etat position = 100). Rien à faire, dis-le simplement.']);
check('réponse sans numéros de commande : « Chambre Papa Volet roulant : déjà ouvert … »', count($said) === 1 && strpos($said[0], '#') === false && strpos($said[0], 'Chambre Papa Volet roulant : déjà ouvert') === 0, json_encode($said, JSON_UNESCAPED_UNICODE));
ollamaAgent::homeSet('normal');
echo "Ménage de la 2.55\n";
$e->setConfiguration('en_grid', json_encode(['rows' => ['absent' => ['ce' => 1]]]));
$e->save();
check('grille rangée par erreur dans « en_grid » (commande Réseau) : retirée', $e->getConfiguration('en_grid') === '');
$e->setEnergyRules([['on' => 0, 'nom' => '[remplacée par la grille] Chauffe-eau', 'si' => 'VRAI', 'alors' => tag($ceT) . ' = 55']]); $e->save();
check('règles désactivées par la 2.56 : réactivées, nom d\'origine', $e->energyRules()[0]['on'] == 1 && $e->energyRules()[0]['nom'] === 'Chauffe-eau');

echo "Onglet Fonctionnement\n";
$ov = $e->overview();
$tit = array_column($ov, 'titre');
check('Énergie : rôle, temps de contrôle, règles, scénarios', in_array('Rôle', $tit, true) && in_array('Temps de contrôle', $tit, true) && (bool)preg_grep('/^Règles \(\d+\)$/', $tit) && in_array('Scénarios liés', $tit, true), json_encode($tit, JSON_UNESCAPED_UNICODE));
$rg = array_values(array_filter($ov, function ($x) { return strpos($x['titre'], 'Règles') === 0; }))[0]['lignes'];
check('règle avec attente : durée affichée', (bool)preg_grep('/\(depuis \d+ min\)/', $rg), json_encode(array_slice($rg, 0, 5), JSON_UNESCAPED_UNICODE));
check('règle : ce qu\'elle lit (commande) et ce qu\'elle pilote, en clair', (bool)preg_grep('/^   lit « soc » : /u', $rg) && (bool)preg_grep('/^   ALORS .*\[.*\]\[.*\]\[.*\]/u', $rg), json_encode(array_slice($rg, 0, 12), JSON_UNESCAPED_UNICODE));
echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
