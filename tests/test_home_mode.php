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
$e = new ollamaAgent(); $e->setEqType_name('ollamaAgent')->setName('Agent Energie')->setIsEnable(1);
foreach (['agent_type' => 'energie', 'en_enable' => 1, 'en_presence' => tag($pres) . ' ; =1', 'en_zone' => tag($zone), 'en_work_zones' => 'Airbus, Agence'] as $k => $v) { $e->setConfiguration($k, $v); }
$e->setConfiguration('en_mode_table', json_encode(['relance' => 3, 'rows' => [
    ['nom' => 'Chauffe-eau', 'absent' => tag($off), 'vacances' => tag($off)],
    ['nom' => 'Chauffage', 'absent' => '', 'vacances' => tag($cons) . ' = 12'],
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
check('Normal : règles habituelles (chauffe-eau On, chauffage 20)', count($on->executed) == 1 && end($cons->executed)['slider'] == 20);
check('variables des règles : vacances, absent_nuit, heures_avant_retour', isset($e->ruleVars()['vacances'], $e->ruleVars()['absent_nuit'], $e->ruleVars()['heures_avant_retour']));

echo "Absent (nuit chez Charlotte)\n";
$now = strtotime('tomorrow 17:00');
$r = ollamaAgent::homeSet('absent', null, 'toi', 'nuit chez Charlotte', $now);
check('état Absent, repas du soir retiré', ollamaAgent::homeMode()['etat'] == 'absent' && (repas::$couverts[date('Y-m-d', $now) . ' soir'] ?? null) === 0 && strpos($r, 'Repas retirés') !== false, $r);
check('le Majordome affiche l\'état', $mj->getCmd('info', 'etat_maison')->value === 'Absent');
$st->value = 1; clearGap(); $e->energyTick();
check('tableau : chauffe-eau coupé, la règle normale ne le touche plus', count($off->executed) == 1);
check('tableau : chauffage vide en Absent → règle normale (20)', end($cons->executed)['slider'] == 20);
check('pas de retour proche en Absent', $e->returnSoon() === false);
$pres->value = 0; ollamaAgent::homeTick($now + 3600);
check('parti : toujours Absent', ollamaAgent::homeMode()['etat'] == 'absent' && !empty(ollamaAgent::homeMode()['parti']));
$zone->value = 'Airbus'; ollamaAgent::homeTick($now + 15 * 3600);
check('vu au travail le lendemain : retour en Normal', ollamaAgent::homeMode()['etat'] == 'normal' && (bool)preg_grep('/Normal \(tu es au travail\)/', array_column($send->executed, 'message')), json_encode(array_column($send->executed, 'message'), JSON_UNESCAPED_UNICODE));
$st->value = 0; clearGap(); $e->energyTick();
check('Normal : la règle normale rallume le chauffe-eau', count($on->executed) == 2);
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
check('Vacances : chauffage à 12 (tableau)', end($cons->executed)['slider'] == 12, json_encode(end($cons->executed)));
check('Vacances loin du retour : pas de retour proche', $e->returnSoon() === false);
check('loin du retour : les 2 appareils du tableau sont tenus', count($e->modeRules()) == 2);
$hm = ollamaAgent::homeMode(); $saved = $hm['retour']; $hm['retour'] = time() + 2 * 3600; config::save('home_mode', json_encode($hm), 'ollamaAgent');
check('2 h avant le retour (relance 3 h) : plus rien de tenu, retour proche = 1', count($e->modeRules()) == 0 && $e->returnSoon() === true);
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
check('l\'agent Énergie liste ce qu\'il pilote', $e->pilotedDevices() == ['Chauffe-eau', 'PAC'], json_encode($e->pilotedDevices()));
ollamaAgent::homeSet('normal');

echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
