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
$st = mk($ce, 'Etat', 'info', 'binary', 'etat'); $st->value = 0;
$on = mk($ce, 'On', 'action', 'other', 'on'); $on->link = $st->getId();
$off = mk($ce, 'Off', 'action', 'other', 'off'); $off->link = $st->getId();
$cons = mk(eqn('virtual', 'PAC'), 'Consigne', 'action', 'slider', 'consigne');
$ceT = mk($ce, 'Température', 'action', 'slider', 'temp');
$e = new ollamaAgent(); $e->setEqType_name('ollamaAgent')->setName('Agent Energie')->setIsEnable(1);
foreach (['agent_type' => 'energie', 'en_enable' => 1, 'en_presence' => tag($pres) . ' ; =1', 'en_zone' => tag($zone), 'en_work_zones' => 'Airbus, Agence'] as $k => $v) { $e->setConfiguration($k, $v); }
foreach (['en_has_heat' => 1, 'en_heat_cons' => tag($cons), 'en_heat_frost' => 8, 'en_heat_surplus' => 1500,
          'en_has_wh' => 1, 'en_wh_cmd' => tag($ceT), 'en_wh_on' => tag($on), 'en_wh_off' => tag($off), 'en_wh_normal' => 55, 'en_wh_boost' => 65, 'en_wh_surplus' => 600] as $k => $v) { $e->setConfiguration($k, $v); }
$e->setConfiguration('house_grid', json_encode(['relance' => 3, 'rows' => [
    'travail' => ['ch' => 1, 'temp' => 20, 'ce' => 1, 'sol' => 0],
    'repos' => ['ch' => 1, 'temp' => 20, 'ce' => 1, 'sol' => 0],
    'absent' => ['ch' => 1, 'temp' => 17, 'ce' => 0, 'sol' => 0],
    'vacances' => ['ch' => 0, 'ce' => 0, 'sol' => 1],
]]));
$e->save();
$e->setEnergyRules([
    ['on' => 1, 'nom' => 'Chauffe-eau normal', 'si' => 'VRAI', 'alors' => tag($on)],
    ['on' => 1, 'nom' => 'Chauffage normal', 'si' => 'VRAI', 'alors' => tag($cons) . ' = 20'],
]);
$send = mk(eqn('jeewhatsapp', 'WA'), 'Envoyer', 'action', 'message', 'send');
$mj = new ollamaAgent(); $mj->setEqType_name('ollamaAgent')->setName('Majordome')->setIsEnable(1);
foreach (['agent_type' => 'majordome', 'notify_cmd' => tag($send), 'hm_leave_zone' => tag($toul), 'hm_night_zones' => tag($charl), 'hm_night_after' => '19:00'] as $k => $v) { $mj->setConfiguration($k, $v); }
$mj->save();
check('Majordome : commandes « État de la maison » et « Retour prévu »', is_object($mj->getCmd('info', 'etat_maison')) && is_object($mj->getCmd('info', 'retour_prevu')));
$e->energyTick();
check('Normal (travail ou repos) : chauffe-eau en marche, chauffage 20 (présent)', count($on->executed) == 1 && end($cons->executed)['slider'] == 20, json_encode([$on->executed, $cons->executed]));
check('chauffe-eau à sa température normale (55)', end($ceT->executed)['slider'] == 55, json_encode($ceT->executed));
$e->setConfiguration('house_grid', json_encode(['rows' => ['travail' => ['ch' => 1, 'ce' => 1, 'sol' => 1], 'repos' => ['ch' => 1, 'ce' => 1, 'sol' => 1]]]));
$m0 = []; $rs = []; $e->gridRules(function ($g, $p, $si, $al, $sn = '', $x = []) use (&$rs) { $rs[] = compact('g', 'p', 'si', 'al', 'sn'); }, $m0);
$ceR = array_values(array_filter($rs, function ($r) { return $r['g'] === 'Chauffe-eau'; }));
check('surplus coché : chauffe-eau à 65 °C sur le surplus, retour à 55 °C à l\'achat', count($ceR) == 2 && strpos($ceR[0]['al'], '= 65') !== false && strpos($ceR[0]['si'], 'surplus >= 600') !== false && strpos($ceR[1]['al'], '= 55') !== false, json_encode($ceR, JSON_UNESCAPED_UNICODE));
$e->setConfiguration('house_grid', json_encode(['relance' => 3, 'rows' => [
    'travail' => ['ch' => 1, 'temp' => 20, 'ce' => 1, 'sol' => 0], 'repos' => ['ch' => 1, 'temp' => 20, 'ce' => 1, 'sol' => 0],
    'absent' => ['ch' => 1, 'temp' => 17, 'ce' => 0, 'sol' => 0], 'vacances' => ['ch' => 0, 'ce' => 0, 'sol' => 1]]]));
$e->save();
$names = array_column($e->energyRules(), 'nom');
check('règles libres sur le chauffage / chauffe-eau désactivées (la grille est seule maître)', count(array_filter($e->energyRules(), function ($r) { return $r['on']; })) == 0 && strpos($names[0], '[remplacée par la grille]') === 0, json_encode($names, JSON_UNESCAPED_UNICODE));
check('variables des règles : vacances, absent_nuit, heures_avant_retour', isset($e->ruleVars()['vacances'], $e->ruleVars()['absent_nuit'], $e->ruleVars()['heures_avant_retour']));

echo "Absent (nuit chez Charlotte)\n";
$now = strtotime('tomorrow 17:00');
$r = ollamaAgent::homeSet('absent', null, 'toi', 'nuit chez Charlotte', $now);
check('état Absent, repas du soir retiré', ollamaAgent::homeMode()['etat'] == 'absent' && (repas::$couverts[date('Y-m-d', $now) . ' soir'] ?? null) === 0 && strpos($r, 'Repas retirés') !== false, $r);
check('le Majordome affiche l\'état', $mj->getCmd('info', 'etat_maison')->value === 'Absent');
$st->value = 1; clearGap(); $e->energyTick();
check('Absent : chauffe-eau coupé (pas de surplus)', count($off->executed) == 1, json_encode($off->executed));
check('Absent : chauffage coché à 17 tant que je suis là', end($cons->executed)['slider'] == 17, json_encode(end($cons->executed)));
check('pas de retour proche en Absent', $e->returnSoon() === false);
$pres->value = 0; ollamaAgent::homeTick($now + 3600);
check('parti : toujours Absent', ollamaAgent::homeMode()['etat'] == 'absent' && !empty(ollamaAgent::homeMode()['parti']));
$zone->value = 'Airbus'; ollamaAgent::homeTick($now + 15 * 3600);
check('vu au travail le lendemain : retour en Normal', ollamaAgent::homeMode()['etat'] == 'normal' && (bool)preg_grep('/Normal \(tu es au travail\)/', array_column($send->executed, 'message')), json_encode(array_column($send->executed, 'message'), JSON_UNESCAPED_UNICODE));
$st->value = 0; clearGap(); $e->energyTick();
check('Normal : la grille rallume le chauffe-eau', count($on->executed) == 2);
$zone->value = 'Maison'; $pres->value = 1;

echo "Vacances\n";
$now = strtotime('tomorrow 08:00');
$r = ollamaAgent::homeSet('vacances', 'dans 2 jours', 'toi', '', $now);
check('date incomprise : refusée', strpos($r, 'pas compris') !== false && ollamaAgent::homeMode()['etat'] == 'normal', $r);
$ret = strtotime('+3 days 18:00', strtotime(date('Y-m-d', $now)));
$r = ollamaAgent::homeSet('vacances', $ret, 'toi', '', $now);
$d1 = date('Y-m-d', $now + 86400);
check('Vacances : repas retirés jusqu\'au retour', ollamaAgent::homeMode()['etat'] == 'vacances' && (repas::$couverts[$d1 . ' midi'] ?? null) === 0 && (repas::$couverts[date('Y-m-d', $ret) . ' midi'] ?? null) === 0 && !isset(repas::$couverts[date('Y-m-d', $ret) . ' soir']), $r);
clearGap(); $e->energyTick();
check('Vacances : chauffage décoché → hors-gel 8 °C', end($cons->executed)['slider'] == 8, json_encode(end($cons->executed)));
check('Vacances : chauffe-eau seulement sur le surplus', count($off->executed) >= 1);
check('Vacances loin du retour : pas de retour proche', $e->returnSoon() === false);
check('loin du retour : ligne Vacances', $e->gridRow() === 'vacances');
$hm = ollamaAgent::homeMode(); $saved = $hm['retour']; $hm['retour'] = time() + 2 * 3600; config::save('home_mode', json_encode($hm), 'ollamaAgent');
check('2 h avant le retour (relance 3 h) : ligne du jour du retour, retour proche = 1', in_array($e->gridRow(), ['travail', 'repos'], true) && $e->returnSoon() === true);
$hm['retour'] = $saved; config::save('home_mode', json_encode($hm), 'ollamaAgent');
$pres->value = 0; ollamaAgent::homeTick($now + 3600);
$pres->value = 1;
$r2 = ollamaAgent::homeTick($now + 2 * 86400);
check('rentré plus tôt : Normal, repas à venir remis', ollamaAgent::homeMode()['etat'] == 'normal' && (repas::$couverts[date('Y-m-d', $ret) . ' midi'] ?? null) === 'auto', json_encode(repas::$couverts));

echo "Questions de position\n";
config::save('home_ask', '', 'ollamaAgent'); config::save('home_seen', '', 'ollamaAgent');
$t = strtotime('tomorrow 10:00');
ollamaAgent::homeTick($t);
$toul->value = 0; $send->executed = [];
ollamaAgent::homeTick($t + 60);
check('zone de la maison quittée : question vacances', strpos(end($send->executed)['message'] ?? '', 'tu pars en vacances') !== false, json_encode($send->executed, JSON_UNESCAPED_UNICODE));
check('« non » : rien ne change', strpos(ollamaAgent::homeAnswer('non', $t + 120), 'Rien ne change') !== false && ollamaAgent::homeMode()['etat'] == 'normal');
check('message ordinaire : pas une réponse', ollamaAgent::homeAnswer('quelle température au salon ?', $t + 130) === null);
$toul->value = 1; ollamaAgent::homeTick($t + 180); $toul->value = 0; ollamaAgent::homeTick($t + 240);
check('« oui » sans date : demande la date', strpos(ollamaAgent::homeAnswer('oui', $t + 300), 'Tu rentres quand') !== false);
$r = ollamaAgent::homeAnswer('jeudi 18h', $t + 360);
check('« jeudi 18h » : Vacances jusqu\'à jeudi 18 h', ollamaAgent::homeMode()['etat'] == 'vacances' && date('N H:i', ollamaAgent::homeMode()['retour']) === '4 18:00', $r);
ollamaAgent::homeSet('normal', null, 'toi', '', $t + 400);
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
check('l\'agent Énergie liste ce qu\'il pilote', count(array_intersect($e->pilotedDevices(), ['Chauffe-eau', 'PAC'])) == 2, json_encode($e->pilotedDevices()));
ollamaAgent::homeSet('normal');
echo "Ménage de la 2.55\n";
$e->setConfiguration('house_grid', '');
$e->setConfiguration('en_grid', json_encode(['chauffage' => '#1#', 'rows' => ['absent' => ['ch' => 0, 'ce' => 1, 'sol' => 0]]]));
$e->save();
check('grille rangée par erreur dans « en_grid » (commande Réseau) : déplacée, Réseau vidé', $e->getConfiguration('en_grid') === '' && $e->modeGrid()['rows']['absent']['ce'] == 1);

echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
