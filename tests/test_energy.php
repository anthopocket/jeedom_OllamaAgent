<?php
/* Tests de la brique Énergie : calcul, puis chaque règle de pilotage avec de fausses commandes */
require_once getenv('JT_ROOT') . '/plugins/ollamaAgent/core/class/ollamaAgent.class.php';
$ok = 0; $ko = 0;
function check($label, $cond, $detail = '') { global $ok, $ko; if ($cond) { $ok++; echo "  ok   $label\n"; } else { $ko++; echo "  ÉCHEC $label" . ($detail !== '' ? " → $detail" : '') . "\n"; } }
function info($plugin, $eqName, $name, $value) { $c = cmd::fake($plugin, $eqName, $name, 'info', 'numeric'); $c->value = $value; return $c; }
function tag($c) { return '#' . $c->getId() . '#'; }

echo "Calcul de la journée\n";
$day = strtotime('today');
$pv = [];
foreach ([9 => 300, 10 => 900, 11 => 1500, 12 => 2000, 13 => 2000, 14 => 1500, 15 => 900, 16 => 300] as $h => $wh) { $pv[$day + $h * 3600] = $wh; }
$load = array_fill(0, 24, 400);
$sim = ollamaAgent::simulateEnergy(30, 10, 20, $pv, $load, $day + 8 * 3600);
check('la batterie se remplit au soleil', $sim['soc_sunset'] > 30, json_encode(array_slice($sim, 1)));
check('production du jour comptée', abs($sim['pv_today'] - 9.4) < 0.01, $sim['pv_today']);
check('jamais sous le minimum de la batterie', min(array_column($sim['rows'], 'soc')) >= 20 - 0.01);
$heavy = ollamaAgent::simulateEnergy(30, 10, 20, $pv, array_fill(0, 24, 700), $day + 8 * 3600);
check('achat réseau la nuit quand la batterie est au minimum', $heavy['import_night'] > 0 && $heavy['soc_min_night'] <= 20.01, json_encode(array_slice($heavy, 1)));
check('maison sobre : la batterie tient la nuit, pas d\'achat', $sim['import_night'] == 0);
$big = ollamaAgent::simulateEnergy(90, 10, 20, $pv, $load, $day + 8 * 3600);
check('batterie presque pleine : pleine vers midi, puis surplus vendu', $big['full_at'] !== null && $big['export_today'] > 2, json_encode(['full' => date('H:i', (int)$big['full_at']), 'exp' => $big['export_today']]));
$vb = implode(' ', ollamaAgent::energyVerdict($big, $day + 8 * 3600));
check('verdict : batterie pleine → vrai surplus, moment des machines', strpos($vb, 'VRAI SURPLUS AUJOURD\'HUI de ') !== false, $vb);
$vs = implode(' ', ollamaAgent::energyVerdict($heavy, $day + 8 * 3600));
check('verdict : batterie pas pleine → pas de machine pour le soleil', strpos($vs, 'PAS DE SURPLUS AUJOURD\'HUI') !== false && strpos($vs, 'Rien à conseiller pour les machines') !== false, $vs);
$slot = ollamaAgent::bestMachineSlot($big['rows'], 1.0, 2, $day + 18 * 3600, $day + 8 * 3600);
check('machine : premier créneau où le soleil couvre le cycle', $slot['ok'] && (int)date('G', $slot['start']) >= 11 && (int)date('G', $slot['start']) <= 13, date('H:i', (int)$slot['start']));
$slot2 = ollamaAgent::bestMachineSlot($sim['rows'], 3.0, 2, $day + 18 * 3600, $day + 8 * 3600);
check('machine : pas assez de soleil → pas de créneau', !$slot2['ok']);

echo "Agent Énergie\n";
$soc = info('victron', 'Batterie', 'Charge', 98);
$grid = info('victron', 'GX', 'Grid power', -1600); // 1600 W vendus
$loadC = info('victron', 'GX', 'AC loads', 600);
$heat = cmd::fake('virtual', 'PAC', 'Consigne', 'action', 'slider');
$presence = info('owntracks', 'GEO', 'Présence', 1);
$evStatus = cmd::fake('ocpp', 'Borne', 'Statut connecteur', 'info', 'string'); $evStatus->value = 'Preparing';
$evStart = cmd::fake('ocpp', 'Borne', 'Démarrer charge');
$battOff = cmd::fake('victron', 'MultiPlus-II', 'Mode Off');
$battOn = cmd::fake('victron', 'MultiPlus-II', 'Mode On');
$wh = cmd::fake('virtual', 'Chauffe-eau', 'Consigne', 'action', 'slider');
$poolOn = cmd::fake('virtual', 'Pompe piscine', 'On'); $poolOff = cmd::fake('virtual', 'Pompe piscine', 'Off');
$send = cmd::fake('jeewhatsapp', 'WhatsApp', 'Envoyer', 'action', 'message');
$evCur = cmd::fake('ocpp', 'Borne', 'Courant borne', 'action', 'slider');
$evStop = cmd::fake('ocpp', 'Borne', 'Arrêter charge');
$evPow = info('mymodbus', 'Compteur borne', 'Puissance', 0);
$a = new ollamaAgent(); $a->setEqType_name('ollamaAgent')->setName('Énergie')->setIsEnable(1);
foreach (['agent_type' => 'energie', 'en_enable' => 1, 'en_soc' => tag($soc), 'en_grid' => tag($grid), 'en_load' => tag($loadC), 'notify_cmd' => tag($send),
          'en_heat_enable' => 1, 'en_heat_cmd' => tag($heat), 'en_presence' => tag($presence) . ' ; =1', 'en_return_time' => '17:30',
          'en_ev_enable' => 1, 'en_ev_status' => tag($evStatus), 'en_ev_start' => tag($evStart), 'en_batt_off_cmd' => tag($battOff), 'en_batt_on_cmd' => tag($battOn),
          'en_ev_current' => tag($evCur), 'en_ev_stop' => tag($evStop), 'en_ev_power' => tag($evPow),
          'en_setpoints' => tag($wh) . ' ; 55 ; 65', 'en_loads' => tag($poolOn) . ' ; ' . tag($poolOff) . ' ; 800'] as $k => $v) { $a->setConfiguration($k, $v); }
$a->save();
$names = array_column($a->energyRules(), 'nom');
check('anciens réglages repris en règles (voiture comprise)', count(preg_grep('/^Voiture/', $names)) == 3 && in_array('Chauffage : normal', $names, true), json_encode($names, JSON_UNESCAPED_UNICODE));
config::save('en_test_now', strtotime('today 12:00'), 'ollamaAgent');
$a->energyTick();
check('préchauffage sur le surplus (21,5)', ($heat->executed[0]['slider'] ?? null) == 21.5, json_encode($heat->executed));
check('voiture lancée sur le surplus (midi)', count($evStart->executed) == 1);
check('courant de départ = surplus (1600 W → 6 A)', ($evCur->executed[0]['slider'] ?? null) == 6, json_encode($evCur->executed));
check('chauffe-eau monté sur le surplus (65)', ($wh->executed[0]['slider'] ?? null) == 65);
check('message pour la voiture (case prévenir)', (bool)preg_grep('/Voiture/', array_column($send->executed, 'message')), json_encode(array_column($send->executed, 'message'), JSON_UNESCAPED_UNICODE));
$battOnStart = count($battOn->executed);

$evStatus->value = 'Charging'; $evPow->value = 1400; $grid->value = -900;
$a->energyTick();
check('journée : la batterie reste en marche', count($battOff->executed) == 0);
check('journée : courant suit le surplus à chaque passage (2300 W → 10 A)', end($evCur->executed)['slider'] == 10, json_encode(end($evCur->executed)));
$grid->value = 600; // la maison a besoin de plus : on achète 600 W
$a->energyTick();
check('soleil en baisse : j\'attends 10 min avant la pause', count($evStop->executed) == 0);
$st = ollamaAgent::cfgJson('en_rules_state_' . $a->getId());
foreach ($st as $k => $x) { if ($x['s']) { $st[$k]['s'] = time() - 700; } }
config::save('en_rules_state_' . $a->getId(), json_encode($st), 'ollamaAgent');
$a->energyTick();
check('toujours pas assez après 10 min : charge en pause (maison et batterie d\'abord)', count($evStop->executed) == 1);

config::save('en_test_now', strtotime('today 21:00'), 'ollamaAgent');
config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false; }, ARRAY_FILTER_USE_KEY);
$evStatus->value = 'Preparing'; $grid->value = 300; $loadC->value = 600; $evPow->value = 0;
$a->energyTick();
check('soir, maison calme : charge lancée', count($evStart->executed) == 2);
check('soir : batterie au repos pendant la charge', count($battOff->executed) == 1);
check('soir : courant maximal (16 A)', end($evCur->executed)['slider'] == 16);
$evStatus->value = 'Charging'; $loadC->value = 7000;
$a->energyTick();
check('batterie au repos une seule fois, même quand la maison consomme', count($battOff->executed) == 1 && count($battOn->executed) == $battOnStart);
$evStatus->value = 'Available';
$a->energyTick();
check('fin de charge : batterie remise en marche', count($battOn->executed) == $battOnStart + 1);
config::save('en_test_now', 0, 'ollamaAgent');
$grid->value = -1600; $soc->value = 98;
config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false; }, ARRAY_FILTER_USE_KEY);
$a->energyTick();
check('pompe piscine lancée sur le surplus', count($poolOn->executed) >= 1);
$poolOffBefore = count($poolOff->executed);

$grid->value = 900; // 900 W achetés
config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false; }, ARRAY_FILTER_USE_KEY); // pas d'attente anti-va-et-vient pour le test
$a->energyTick();
check('achat réseau : la pompe piscine est coupée', count($poolOff->executed) == $poolOffBefore + 1);
check('plus de surplus : chauffe-eau remis à 55', end($wh->executed)['slider'] == 55);
check('plus de surplus : chauffage normal (20)', end($heat->executed)['slider'] == 20);

$presence->value = 0;
config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false; }, ARRAY_FILTER_USE_KEY);
$a->setConfiguration('en_return_time', date('H:i', time() + 5 * 3600));
$a->energyTick();
check('absent : chauffage en absence (17)', end($heat->executed)['slider'] == 17, json_encode(end($heat->executed)));
config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false; }, ARRAY_FILTER_USE_KEY);
$a->setConfiguration('en_return_time', date('H:i', time() + 30 * 60));
$a->setConfiguration('en_workday', tag($presence) . ' ; =0'); // force « jour de travail » pour le test
$a->setConfiguration('en_approach', tag($presence) . ' ; =0'); // retour proche : seulement la zone Approche (2.72.4)
$a->energyTick();
check('zone Approche juste après le départ (on la traverse en partant) : pas de préchauffage', end($heat->executed)['slider'] == 17, json_encode(end($heat->executed)));
$ps = config::byKey('en_pres_' . $a->getId(), 'ollamaAgent'); $ps = is_array($ps) ? $ps : json_decode($ps, true); $ps['depart'] -= 40 * 60; config::save('en_pres_' . $a->getId(), json_encode($ps), 'ollamaAgent');
config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false; }, ARRAY_FILTER_USE_KEY);
$a->energyTick();
check('approche du retour : chauffage remonté (20)', end($heat->executed)['slider'] == 20, json_encode(end($heat->executed)));

echo "Machines hOn\n";
$m = new eqLogic(); $m->setEqType_name('hon')->setName('Lave-linge')->setIsEnable(1); $m->save();
$mk = function ($eq, $lid, $type, $val = null) { $c = new cmd(); $c->eq = $eq; $c->logicalId = $lid; $c->name = $lid; $c->type = $type; $c->value = $val; $c->save(); return $c; };
$remote = $mk($m, 'remoteCtrValid', 'info', 1);
$start = $mk($m, 'start_selected', 'action');
$progC = $mk($m, 'prCodeTranslated', 'info', 'Coton 40');
$a->setEnergyRules(array_merge($a->energyRules(), array_map(function ($r) { $r['on'] = 1; return $r; }, $a->ruleTemplates('machines'))));
$a->setConfiguration('en_solcast_eq', 0); // pas de Solcast : pas de soleil prévu
$a->setConfiguration('en_winter_months', (string)date('n'));
$a->setConfiguration('en_deadline_work', '23:59'); $a->setConfiguration('en_deadline_off', '23:59');
$send->executed = [];
$a->energyTick();
check('hiver sans soleil : il te demande', count($start->executed) == 0 && (bool)preg_grep('/pas assez de soleil/', array_column($send->executed, 'message')), json_encode(array_column($send->executed, 'message')));
$ans = ollamaAgent::answerQuestion('non');
check('« non » : déplacée à demain', $ans !== null && strpos($ans[1], 'demain') !== false && count($start->executed) == 0, $ans[1] ?? '');
$a->energyTick();
check('demain pas encore arrivé : rien', count($start->executed) == 0);
config::save('en_mach_' . $a->getId() . '_' . $m->getId(), '{}', 'ollamaAgent');
$a->energyTick();
ollamaAgent::answerQuestion('oui');
check('« oui » : lancée quand même', count($start->executed) == 1);
$remote->value = 0; $a->energyTick();
check('machine plus en contrôle distant : état remis à zéro', ollamaAgent::cfgJson('en_mach_' . $a->getId() . '_' . $m->getId()) === []);

echo "Programmes hOn : même nom au choix et pendant le cycle\n";
if (!class_exists('hon')) { eval('class hon { public static function getProgramLabel($p) { $l = ["20_degrees" => "20°C", "delicate" => "Délicat", "sport" => "Sport"]; $iot = strpos($p, "iot_") === 0; $k = preg_replace("/^(hqd_|iot_wash_|iot_dry_|iot_)/", "", $p); return ($l[$k] ?? ucfirst(str_replace("_", " ", $k))) . ($iot ? " (hOn)" : ""); } }'); }
// machine « Prêt » comme hOn la publie : nom traduit vide, Température à 0, Réglage température à 20, Programme sélectionné = code
$progC->value = '';
$selC = $mk($m, 'selectedProgram', 'info', 'hqd_20_degrees');
$tempC = $mk($m, 'temp', 'info', 0);
$desT = $mk($m, 'desired_temp', 'info', 20);
check('au choix : « hqd_20_degrees » + Réglage température 20 → « 20°C · 20 °C »', $a->machineProgSel($m) === '20°C · 20 °C', $a->machineProgSel($m));
config::save('en_curves_' . $m->getId(), json_encode(['20°C · 20 °C' => ['kwh' => 0.16, 'min' => 56, 'peak' => 2054, 'curve' => []]]), 'ollamaAgent');
check('… reconnu comme le programme mesuré', $a->curveProfile($m->getId(), $a->machineProgSel($m)) !== null);
// pendant le cycle : hOn met le libellé dans « Nom du programme » et la vraie température
$progC->value = '20°C'; $tempC->value = 20;
check('pendant le cycle : même clé « 20°C · 20 °C »', $a->machineProgRun($m) === '20°C · 20 °C', $a->machineProgRun($m));
$selC->value = 'iot_delicate'; $progC->value = '';
check('programme téléchargé hOn : « Délicat (hOn) · 20 °C », comme appris', $a->machineProgSel($m) === 'Délicat (hOn) · 20 °C', $a->machineProgSel($m));
$tempC->value = '20 °C (fixe)'; $desT->value = '';
check('température « 20 °C (fixe) » ramenée à 20', $a->machineProgSel($m) === 'Délicat (hOn) · 20 °C', $a->machineProgSel($m));
check('même programme écrit autrement : reconnu', $a->curveProfile($m->getId(), '20 °C') !== null && $a->curveProfile($m->getId(), 'Sport · 20 °C') === null);
$selC->value = ''; $tempC->value = 0; $desT->value = 20;
check('rien de sélectionné : pas de programme (la température seule ne compte pas)', $a->machineProgSel($m) === '', $a->machineProgSel($m));
config::remove('en_curves_' . $m->getId(), 'ollamaAgent'); $desT->value = ''; $progC->value = 'Coton 40';

echo "Prévision pour l'IA\n";
$txt = $a->energyText();
check('texte de prévision lisible', strpos($txt, 'Batterie pleine vers') !== false && strpos($txt, 'NE PAS l\'annoncer') !== false && strpos($txt, 'cette nuit') === false);
check('l\'agent Énergie lit la prévision', $a->hasFeature('energy'));

echo "Réévaluation sur évènement\n";
$rv = function ($o) { $r = new ReflectionProperty($o, "_enVars"); $r->setAccessible(true); $r->setValue($o, null); };
$a->setConfiguration('en_adv_jump', 1500);
$evStatus->value = 'Available'; $presence->value = 1; $loadC->value = 400;
config::save('en_adv_prev_' . $a->getId(), '', 'ollamaAgent'); config::save('en_adv_last_' . $a->getId(), 0, 'ollamaAgent'); config::save('en_adv_jump_' . $a->getId(), 0, 'ollamaAgent');
$rv($a); $first = $a->adviceEvents(false);
check('premier passage : on retient l\'état, rien n\'est relancé', $first === []);
$evStatus->value = 'Preparing'; $rv($a);
$e1 = $a->adviceEvents(false);
check('voiture branchée → relance', count($e1) == 1 && strpos($e1[0], 'voiture vient d\'être branchée') !== false, json_encode($e1));
$rv($a);
check('rien de neuf → rien', $a->adviceEvents(false) === []);
$loadC->value = 2600; $rv($a);
check('gros appareil qui démarre : plus de relance de l\'IA', $a->adviceEvents(false) === []);
$loadC->value = 400; $rv($a); $a->adviceEvents(false);
check('consigne courte pour la relance', strpos(ollamaAgent::adviceEventInstruction('test'), '250 caractères') !== false);
$a->setConfiguration('en_adv_off', 1); $evStatus->value = 'Available'; $rv($a); $a->adviceEvents(false); $evStatus->value = 'Charging'; $rv($a);
check('désactivé → rien', $a->adviceEvents(false) === []);
$a->setConfiguration('en_adv_off', 0);
$short = $a->adviceShortDossier();
// machine prête : conseil seulement une fois le programme choisi, et de nouveau s'il change
config::save('en_mach_' . $a->getId() . '_' . $m->getId(), '{}', 'ollamaAgent');
$remote->value = 1; $progC->value = ''; $evStatus->value = 'Charging'; $loadC->value = 2600;
config::save('en_adv_prev_' . $a->getId(), '', 'ollamaAgent'); $rv($a); $a->adviceEvents(false);
config::save('en_adv_last_' . $a->getId(), 0, 'ollamaAgent'); $rv($a);
check('machine prête sans programme : on attend', !preg_grep('/machine/', $a->adviceEvents(false)));
check('machine sans programme : pas « prête » pour les règles ni pour l\'IA', $a->machineVars()['machine_prete'][0] === 0);
check('machine prête sans programme : rien sur la machine dans le conseil', stripos($a->adviceShortDossier(), 'Machine prête') === false && stripos($a->adviceDossier(), 'MACHINE PRÊTE') === false, $a->adviceShortDossier());
$progC->value = 'Synthétique'; $rv($a);
$em = $a->adviceEvents(false);
check('programme choisi → conseil', (bool)preg_grep('/machine est prête.*Synthétique/u', $em), json_encode($em, JSON_UNESCAPED_UNICODE));
$progC->value = 'Coton 60'; $rv($a); config::save('en_adv_last_' . $a->getId(), time() - 120, 'ollamaAgent'); $nl = count(log::$lines);
$em = $a->adviceEvents(false);
check('programme changé → nouveau conseil (1 min suffit)', (bool)preg_grep('/programme de la machine vient de changer.*Coton 60/u', $em) && !preg_grep('/sans relance/', array_slice(log::$lines, $nl)), json_encode($em, JSON_UNESCAPED_UNICODE));
$rv($a);
check('programme jamais mesuré : l\'IA te laisse choisir', strpos($a->adviceShortDossier(), 'PROGRAMME JAMAIS MESURÉ') !== false && strpos($a->adviceShortDossier(), 'tu le laisses choisir') !== false, $a->adviceShortDossier());
config::save('en_learn_' . $m->getId(), json_encode(['Coton 60' => 1.2]), 'ollamaAgent'); $rv($a);
check('programme connu : conseil normal', strpos($a->adviceShortDossier(), 'JAMAIS MESURÉ') === false && strpos($a->adviceShortDossier(), 'Machine prête') !== false);

check('situation courte sans historiques', strpos($short, 'Maintenant :') === 0 && strpos($short, 'HISTORIQUES') === false);

echo "Conseils calculés\n";
$pd = ollamaAgent::planDays(3000, 15000, 3000, [2 => 4000, 3 => 18000, 4 => 9000], 3000, 6000);
check('jour gris : batterie pas pleine, pas de surplus', $pd[2]['surplus'] == 0 && !$pd[2]['full'], json_encode($pd));
check('jour très ensoleillé : batterie pleine puis vrai surplus', $pd[3]['full'] && $pd[3]['surplus'] > 2000, json_encode($pd[3]));
check('le lendemain repart de la batterie de la veille moins la nuit', $pd[4]['surplus'] == 0 && $pd[4]['soc_end'] == 15000, json_encode($pd[4]));
$plan = $a->advicePlan();
check('analyse de la journée : soleil, batterie (maintenant → plus haut), surplus, puis un conseil', count($plan) == 4 && strpos($plan[0], 'soleil') !== false && strpos($plan[1], '🔋 Batterie : 98 % maintenant') === 0 && strpos($plan[2], '⚡') === 0 && strpos($plan[3], 'décale ce qui peut attendre') !== false, json_encode($plan, JSON_UNESCAPED_UNICODE));
$t0 = strtotime('today 08:00');
$rows = [];
foreach ([8 => [0, 30, 0], 10 => [1500, 45, 0], 12 => [3000, 60, 0], 14 => [2500, 62, 0], 16 => [300, 58, 0], 18 => [0, 50, 0]] as $hh => $x) {
    $rows[] = ['t' => strtotime("today $hh:00"), 'pv' => $x[0], 'load' => 500, 'soc' => $x[1], 'import' => 0, 'export' => $x[2]];
}
$socKeep = $soc->value; $soc->value = 30;
$dl = $a->dayForecastLines(['rows' => $rows, 'full_at' => null, 'pv_today' => 7.3]);
$soc->value = $socKeep;
check('journée de soleil sans surplus : « 7,3 kWh (10h-17h) », batterie jusqu\'à 62 % vers 15h, tout va dans la batterie', strpos($dl[0], '7,3 kWh (10h-17h)') !== false && strpos($dl[1], '→ environ 62 % vers 15h') !== false && strpos($dl[2], 'tout le soleil va dans la batterie') !== false, json_encode($dl, JSON_UNESCAPED_UNICODE));
$send->executed = [];
$txt2 = $a->adviceRequest('button');
check('conseil envoyé tel quel, sans IA, WhatsApp sans titre (groupe)', $txt2 === implode("\n", $plan) && count($send->executed) == 1 && $send->executed[0]['message'] === '[Énergie] ' . implode("\n", $plan) && $send->executed[0]['title'] === '');
$send->executed = []; $a->adviceRequest('advice_morning');
check('le matin, même conseil que le dernier : pas de message', $send->executed === []);
$a->adviceRequest('button');
check('demandé (bouton) : il répond toujours', count($send->executed) == 1);
config::save('en_advice_last_' . $a->getId(), 'autre chose', 'ollamaAgent'); $send->executed = []; $a->adviceRequest('advice_morning');
check('le matin, conseil différent : envoyé', count($send->executed) == 1);
check('dossier commence par les conseils calculés', strpos($a->adviceDossier(), "CONSEILS CALCULÉS PAR L'AGENT (seul le vrai surplus") !== false);
check('aucun prix dans les conseils', strpos(implode(' ', $a->advicePlan()), '€') === false);

echo "Jour de travail : zone de travail, plugin Réveil, jour de la semaine\n";
class reveilCalendar {
    public static $leave = false;
    public static function isPersonalLeave($d) { return self::$leave; }
    public static function isFerie($d) { return false; }
}
class reveil extends eqLogic {
    public static $day = ['time' => '06:30', 'source' => 'Semaine'];
    public function getPlanning() { return []; }
    public static function computeDay($p, $d) { return self::$day; }
}
$rv = new reveil(); $rv->setEqType_name('reveil')->setName('Réveil')->setIsEnable(1); $rv->save();
$wd = new ollamaAgent(); $wd->setEqType_name('ollamaAgent')->setName('Énergie jours')->setIsEnable(1); $wd->setConfiguration('agent_type', 'energie'); $wd->save();
config::save('en_test_now', strtotime('2026-12-21 10:00'), 'ollamaAgent'); // un lundi
check('lundi, réveil de semaine : jour de travail', $wd->isWorkday() === true);
reveil::$day = ['time' => null, 'source' => 'conges (Congés)'];
check('lundi en congé (Réveil) : jour de repos', $wd->isWorkday() === false);
reveil::$day = ['time' => null, 'source' => 'exception'];
check('lundi sans réveil : jour de repos', $wd->isWorkday() === false);
reveil::$day = ['time' => '07:00', 'source' => 'ferie (Noël)'];
check('férié : jour de repos', $wd->isWorkday() === false);
reveil::$day = ['time' => '08:00', 'source' => 'exception']; reveilCalendar::$leave = 'Congé';
check('congé avec un réveil posé (exception à 8 h) : jour de repos', $wd->isWorkday() === false);
reveilCalendar::$leave = false;
config::save('en_test_now', strtotime('2026-12-19 10:00'), 'ollamaAgent'); // un samedi
reveil::$day = ['time' => '06:30', 'source' => 'Semaine'];
check('samedi : jour de repos', $wd->isWorkday() === false);
$zc = new cmd(); $zc->setEqLogic_id($wd->getId())->setName('Zone test')->setType('info')->setSubType('string'); $zc->save(); $zc->value = 'travail Airbus';
$wd->setConfiguration('en_zone', '#' . $zc->getId() . '#'); $wd->save();
$zc->vdate = '2026-12-19 08:00:00';
check('samedi dans la zone « travail Airbus » : jour de travail', $wd->isWorkday() === true);
$zc->vdate = '2026-12-19 09:59:30';
check('zone « travail » traversée (30 s) : ne compte pas', $wd->isWorkday() === false);
$zc->vdate = '2026-12-19 08:00:00';
$mj = new ollamaAgent(); $mj->setEqType_name('ollamaAgent')->setName('Majordome jours')->setIsEnable(1); $mj->setConfiguration('agent_type', 'majordome'); $mj->save();
ollamaAgent::homeSet('vacances', null, 'toi', '');
check('en vacances, même dans la zone « travail » : jour de repos', $wd->isWorkday() === false);
ollamaAgent::homeSet('normal', null, 'toi', ''); $mj->setIsEnable(0); $mj->save();
config::save('en_test_now', strtotime('2026-12-25 10:00'), 'ollamaAgent'); // Noël, un vendredi
reveil::$day = ['time' => null, 'source' => 'ferie (Noël)']; $zc->vdate = '2026-12-25 09:00:00';
check('férié dans la zone « travail » : jour de repos', $wd->isWorkday() === false);
config::save('en_test_now', strtotime('2026-12-19 10:00'), 'ollamaAgent'); reveil::$day = ['time' => '06:30', 'source' => 'Semaine'];
$zc->value = 'Maison';
check('samedi à la maison : jour de repos', $wd->isWorkday() === false);
$wd->setConfiguration('en_zone', ''); $wd->save();
config::remove('en_test_now', 'ollamaAgent');
$rv->setIsEnable(0); $rv->save();

echo "Noms des prévisions\n";
$a->energyEnsureCmds();
$cn = $a->getCmd(null, 'en_soc_nuit');
$cn->setName('Batterie point bas cette nuit'); $cn->save();
$a->energyEnsureCmds();
check('ancien nom « … cette nuit » renommé « … la nuit prochaine »', $a->getCmd(null, 'en_soc_nuit')->getName() === 'Batterie au plus bas la nuit prochaine', $a->getCmd(null, 'en_soc_nuit')->getName());
$cn->setName('Mon nom à moi'); $cn->save(); $a->energyEnsureCmds();
check('nom changé à la main : gardé', $a->getCmd(null, 'en_soc_nuit')->getName() === 'Mon nom à moi');
echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
