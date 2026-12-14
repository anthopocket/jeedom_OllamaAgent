<?php
/* Tests des règles d'énergie : lecture des conditions et actions, puis exécution dans un agent Énergie */
require_once getenv('JT_ROOT') . '/plugins/ollamaAgent/core/class/ollamaAgent.class.php';
$ok = 0; $ko = 0;
function check($label, $cond, $detail = '') { global $ok, $ko; if ($cond) { $ok++; echo "  ok   $label\n"; } else { $ko++; echo "  ÉCHEC $label" . ($detail !== '' ? " → $detail" : '') . "\n"; } }
function info($plugin, $eqName, $name, $value, $sub = 'numeric') { $c = cmd::fake($plugin, $eqName, $name, 'info', $sub); $c->value = $value; return $c; }
function tag($c) { return '#' . $c->getId() . '#'; }
function ev($expr, $vars, $cmds = []) {
    $ctx = ['var' => function ($n) use ($vars) { return $vars[$n] ?? null; },
            'cmd' => function ($r) use ($cmds) { if (!array_key_exists($r, $cmds)) { throw new ollamaAgentRulesError('commande introuvable : ' . $r); } return $cmds[$r]; }];
    return ollamaAgentRules::evaluate(ollamaAgentRules::parse($expr), $ctx);
}
function err($fn) { try { $fn(); return ''; } catch (ollamaAgentRulesError $e) { return $e->getMessage(); } }

echo "Conditions\n";
$v = ['surplus' => 1600, 'batterie_pleine' => 1, 'soc' => 98, 'present' => 0, 'heure' => 2300, 'statut' => 'Charging'];
check('ET / comparaison', ev('surplus >= 800 ET batterie_pleine', $v) == 1);
check('OU / NON', ev('NON present OU soc < 30', $v) == 1 && ev('present OU soc < 30', $v) == 0);
check('« entre » qui passe minuit', ev('heure entre 22h et 6h', $v) == 1 && ev('heure entre 22h et 6h', ['heure' => 1200]) == 0);
check('heure 14h30 = 1430', ev('heure >= 14h30', ['heure' => 1431]) == 1 && ev('heure >= 14h30', ['heure' => 1429]) == 0);
check('calcul et parenthèses', ev('(surplus + 700) / 230 >= 10', $v) == 1);
check('fonctions min / arrondi', ev('min(surplus, 1000) = 1000', $v) == 1 && ev('arrondi(soc / 10) = 10', $v) == 1);
check('unités : 1,5 kW = 1500 W', ev('surplus > 1,5 kW', $v) == 1 && ev('surplus > 2 kW', $v) == 0);
check('texte sans guillemets et sans casse', ev('statut = charging', $v) == 1);
check('commande Jeedom et texte', ev('#[Maison][PAC][Mode]# = "Confort"', $v, ['#[Maison][PAC][Mode]#' => 'confort']) == 1);
check('symboles ≥ && !', ev('surplus ≥ 800 && !present', $v) == 1);
check('VRAI', ev('VRAI', []) == 1);
check('erreur : comparaison coupée', strpos(err(function () { ollamaAgentRules::parse('surplus >'); }), 'trop tôt') !== false);
check('erreur : parenthèse', strpos(err(function () { ollamaAgentRules::parse('(surplus > 1'); }), 'parenthèse') !== false);
check('erreur : condition vide', strpos(err(function () { ollamaAgentRules::parse(''); }), 'vide') !== false);
check('erreur : commande introuvable', strpos(err(function () use ($v) { ev('#[X][Y][Z]# > 1', $v); }), 'introuvable') !== false);

echo "Actions\n";
$acts = ollamaAgentRules::parseActions('#[A][B][Consigne]# = soc - 10 ; #[A][B][On]# ; message "Batterie {soc} % ; c\'est bon" ; rien');
check('consigne, commande, message', count($acts) == 3 && $acts[0][0] == 'set' && $acts[1][0] == 'run' && $acts[2][0] == 'message', json_encode($acts));
check('« ; » dans un texte gardé', strpos($acts[2][1], 'c\'est bon') !== false);
$ctx = ['var' => function ($n) use ($v) { return $v[$n] ?? null; }];
check('{variable} remplacée', ollamaAgentRules::fill($acts[2][1], $ctx) === 'Batterie 98 % ; c\'est bon');
check('action incomprise signalée', strpos(err(function () { ollamaAgentRules::parseActions('allume la lumière'); }), 'incomprise') !== false);

echo "Agent Énergie avec règles\n";
$soc = info('victron', 'Batterie', 'Charge', 98);
$grid = info('victron', 'GX', 'Grid power', -1600);
$wh = cmd::fake('virtual', 'Chauffe-eau', 'Consigne', 'action', 'slider'); $wh->setConfiguration('maxValue', 70);
$pump = cmd::fake('virtual', 'Piscine', 'On');
$send = cmd::fake('jeewhatsapp', 'WhatsApp', 'Envoyer', 'action', 'message');
$siren = cmd::fake('risco', 'Alarme', 'Sirène On');
$a = new ollamaAgent(); $a->setEqType_name('ollamaAgent')->setName('Énergie')->setIsEnable(1);
foreach (['agent_type' => 'energie', 'en_soc' => tag($soc), 'en_grid' => tag($grid), 'notify_cmd' => tag($send)] as $k => $x) { $a->setConfiguration($k, $x); }
$a->save();
$seed = $a->energyRules();
check('nouvel agent : aucune règle libre, seulement le message de la nuit (carte)', count($seed) == 0 && count($a->deviceRules()) == 1, json_encode(array_column($a->deviceRules(), 'phrase'), JSON_UNESCAPED_UNICODE));
check('commandes info créées', is_object($a->getCmd(null, 'en_surplus')) && is_object($a->getCmd(null, 'en_pleine_a')));
$a->energyTick();
check('calculs publiés sans pilotage', $a->getCmd(null, 'en_surplus')->value == 1600, (string)$a->getCmd(null, 'en_surplus')->value);
check('sans pilotage : rien n\'est fait', count($wh->executed) == 0);

$a->setConfiguration('en_enable', 1);
$a->setEnergyRules([
    ['on' => 1, 'nom' => 'Batterie basse', 'si' => 'soc < 30', 'alors' => tag($wh) . ' = 45'],
    ['on' => 1, 'nom' => 'Surplus', 'si' => 'batterie_pleine ET surplus >= 600', 'alors' => tag($wh) . ' = 65 ; ' . tag($pump) . ' ; message "Surplus {surplus} W"', 'sinon' => tag($wh) . ' = 55'],
    ['on' => 1, 'nom' => 'Toujours', 'si' => 'VRAI', 'alors' => tag($wh) . ' = 50'],
    ['on' => 0, 'nom' => 'Désactivée', 'si' => 'VRAI', 'alors' => tag($pump)],
]);
$a->energyTick();
check('la règle du dessus gagne (65, pas 50)', count($wh->executed) == 1 && $wh->executed[0]['slider'] == 65, json_encode($wh->executed));
check('commande sans valeur lancée', count($pump->executed) == 1);
check('message avec la valeur', (bool)preg_grep('/Surplus 1600 W/', array_column($send->executed, 'message')), json_encode($send->executed));
$a->energyTick();
check('2e passage : consigne pas renvoyée', count($wh->executed) == 1);
check('2e passage : commande pas relancée (seulement au changement)', count($pump->executed) == 1);
check('2e passage : pas de second message', count(preg_grep('/Surplus/', array_column($send->executed, 'message'))) == 1);
check('commande info Dernière décision', strpos((string)$a->getCmd(null, 'en_decision')->value, 'Surplus') !== false);

$grid->value = 300;
config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false; }, ARRAY_FILTER_USE_KEY);
$a->energyTick();
check('condition fausse : SINON (55)', end($wh->executed)['slider'] == 55);
$soc->value = 20;
config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false; }, ARRAY_FILTER_USE_KEY);
$a->energyTick();
check('batterie basse : règle du dessus (45)', end($wh->executed)['slider'] == 45);
$soc->value = 98; $grid->value = -1600;
config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false; }, ARRAY_FILTER_USE_KEY);
$a->energyTick();
check('le surplus revient : commande relancée', count($pump->executed) == 2);

echo "Durée, bornes, garde-fous\n";
$a->setEnergyRules([['on' => 1, 'nom' => 'Attente', 'si' => 'surplus >= 600', 'duree' => 10, 'alors' => tag($wh) . ' = 99', 'sinon' => tag($wh) . ' = 40']]);
config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false; }, ARRAY_FILTER_USE_KEY);
$a->energyTick();
check('« depuis 10 min » : on attend (SINON)', end($wh->executed)['slider'] == 40);
$st = ollamaAgent::cfgJson('en_rules_state_' . $a->getId());
foreach ($st as $k => $x) { $st[$k]['s'] = time() - 700; }
config::save('en_rules_state_' . $a->getId(), json_encode($st), 'ollamaAgent');
config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false; }, ARRAY_FILTER_USE_KEY);
$a->energyTick();
check('après 10 min : ALORS, borné au maxi de la commande (70)', end($wh->executed)['slider'] == 70, json_encode(end($wh->executed)));

$heatC = cmd::fake('virtual', 'PAC', 'Consigne salon', 'action', 'slider');
$pres = info('owntracks', 'GEO', 'Présence', 1, 'binary');
$a->setConfiguration('en_presence', tag($pres) . ' ; =1');
$guard = ['on' => 1, 'nom' => 'Confort garanti', 'si' => 'present OU retour_proche', 'alors' => tag($heatC) . ' au moins 19'];
$a->setEnergyRules([['on' => 1, 'nom' => 'Mauvaise règle au-dessus', 'si' => 'soc < 30', 'alors' => tag($heatC) . ' = 16'], $guard]);
$soc->value = 20;
$a->energyTick();
check('« au moins 19 » : la règle du dessus ne descend pas sous 19 quand je suis là', end($heatC->executed)['slider'] == 19, json_encode($heatC->executed));
check('« Tester » explique la limite', strpos($a->testEnergyRule(['si' => 'VRAI', 'alors' => tag($heatC) . ' au moins 19']), 'au moins 19') !== false);
config::save('en_sp_' . $a->getId() . '_' . $heatC->getId(), '15', 'ollamaAgent');
config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false; }, ARRAY_FILTER_USE_KEY);
$a->setEnergyRules([$guard]);
$a->energyTick();
check('« au moins » corrige une consigne restée trop basse', end($heatC->executed)['slider'] == 19, json_encode($heatC->executed));
$pres->value = 0; $heatC->executed = [];
$a->setConfiguration('en_return_time', date('H:i', time() + 8 * 3600)); // pas de « retour proche » à l'heure du test
config::$c = array_filter(config::$c, function ($k) { return strpos($k, 'en_act_') === false && strpos($k, 'en_sp_') === false; }, ARRAY_FILTER_USE_KEY);
$a->setEnergyRules([$guard, ['on' => 1, 'nom' => 'Absence', 'si' => 'NON present', 'alors' => tag($heatC) . ' = 17']]);
$a->energyTick();
check('absent : consigne d\'absence permise (17)', end($heatC->executed)['slider'] == 17, json_encode($heatC->executed));
$a->setConfiguration('en_presence', ''); $soc->value = 98;

$bad = $a->checkRule(['si' => 'VRAI', 'alors' => tag($siren)]);
check('sûreté : sirène refusée à la vérification', !empty($bad['errors']) && strpos(implode(' ', $bad['errors']), 'sûreté') !== false, json_encode($bad));
$a->setEnergyRules([['on' => 1, 'si' => 'VRAI', 'alors' => tag($siren)]]);
$a->energyTick();
check('sûreté : sirène jamais lancée', count($siren->executed) == 0);
$bad = $a->checkRule(['si' => 'VRAI', 'alors' => tag($pump) . ' = 3']);
check('valeur sur une commande sans valeur : signalé', !empty($bad['errors']));
$bad = $a->checkRule(['si' => 'surplsu > 3', 'alors' => tag($pump)]);
check('faute de frappe : avertissement', !empty($bad['warnings']) && empty($bad['errors']), json_encode($bad));
$human = '#' . $wh->getHumanName() . '#';
$bad = $a->checkRule(['si' => 'VRAI', 'alors' => $human . ' = 50']);
check('commande en nom lisible #[…]# acceptée', empty($bad['errors']), json_encode($bad));

$a->setEnergyRules([['on' => 1, 'pause' => 0, 'si' => 'VRAI', 'alors' => tag($wh) . ' = 41'], ['on' => 1, 'si' => 'VRAI', 'alors' => tag($wh) . ' = 42']]);
$a->energyTick(); $a->setEnergyRules([['on' => 1, 'pause' => 0, 'si' => 'VRAI', 'alors' => tag($wh) . ' = 43']]); $a->energyTick();
check('« pause 0 » : la consigne peut changer à chaque passage', end($wh->executed)['slider'] == 43, json_encode(array_slice($wh->executed, -2)));
check('actions nommées vérifiées', empty($a->checkRule(['si' => 'VRAI', 'alors' => 'lancer_machine'])['errors']) && !empty($a->checkRule(['si' => 'VRAI', 'alors' => 'lancer_fusee'])['errors']));

$before = count($wh->executed);
$t = $a->testEnergyRule(['si' => 'surplus >= 600', 'alors' => tag($wh) . ' = 61']);
check('« Tester » : explique sans rien faire', strpos($t, 'VRAIE') !== false && strpos($t, 'Mettrait') !== false && count($wh->executed) == $before, $t);

$mode = cmd::fake('victron', 'Victron MultiPlus-II', 'Choisir Mode', 'action', 'select');
$a->setEnergyRules([['on' => 1, 'si' => 'VRAI', 'alors' => tag($mode) . ' = Charger only']]);
$a->energyTick();
check('choix d\'une commande select (MultiPlus-II Charger only)', ($mode->executed[0]['select'] ?? '') === 'Charger only', json_encode($mode->executed));

echo "L'IA propose une règle\n";
$r = $a->energyRulePropose(['nom' => 'Été', 'si' => 'ete ET soc_nuit < 30', 'alors' => tag($wh) . ' = 50']);
check('règle valide acceptée', strpos($r, 'valide') !== false, $r);
$fin = new ReflectionMethod('ollamaAgent', 'finishActionMode'); $fin->setAccessible(true);
$reply = $fin->invoke($a, 'Bonne idée.');
check('question posée avec la règle', strpos($reply, 'ajouter la règle « Été »') !== false && strpos($reply, 'oui') !== false, $reply);
$n = count($a->energyRules());
$ans = ollamaAgent::answerQuestion('oui');
check('« oui » : règle ajoutée en bas', count($a->energyRules()) == $n + 1 && array_slice($a->energyRules(), -1)[0]["nom"] == "Été", $ans[1] ?? '');
$r = $a->energyRulePropose(['si' => 'VRAI', 'alors' => tag($siren)]);
check('règle sur la sûreté refusée à la proposition', strpos($r, 'refusée') !== false);
check('ajout direct sans accord refusé', strpos($a->energyRuleAdd(['si' => 'VRAI', 'alors' => tag($wh) . ' = 1']), 'accord') !== false);
check('aide pour l\'IA : variables et syntaxe', strpos($a->rulesAiHelp(), 'soc_nuit') !== false && strpos($a->rulesAiHelp(), 'ALORS') !== false);

echo "Écrire avec l'IA (faux Ollama)\n";
config::save('ollama_url', 'http://127.0.0.1:' . getenv('MOCK_PORT'), 'ollamaAgent');
$wh2 = cmd::fake('virtual', 'Chauffe-eau', 'Consigne', 'action', 'slider');
try { $res = $a->ruleFromText('l\'été garde 30 % de batterie pour la nuit'); } catch (Throwable $e) { $res = ['errors' => [$e->getMessage()], 'rule' => []]; }
check('consigne en français → règle', ($res['rule']['si'] ?? '') === 'ete ET soc_nuit < 30' && ($res['rule']['on'] ?? 0) == 1, json_encode($res, JSON_UNESCAPED_UNICODE));
check('règle vérifiée (commande lisible trouvée)', empty($res['errors']), json_encode($res['errors'] ?? []));
check('explication donnée', ($res['explication'] ?? '') !== '');

echo "Reprise des anciens réglages\n";
$heat = cmd::fake('virtual', 'PAC', 'Consigne', 'action', 'slider');
$b = new ollamaAgent(); $b->setEqType_name('ollamaAgent')->setName('Énergie 2')->setIsEnable(1);
foreach (['agent_type' => 'energie', 'en_heat_enable' => 1, 'en_heat_cmd' => tag($heat), 'en_heat_absent' => 16, 'en_setpoints' => tag($wh) . ' ; 55 ; 65'] as $k => $x) { $b->setConfiguration($k, $x); }
$b->save();
$names = array_column($b->energyRules(), 'nom');
check('chauffage et consignes repris en règles', count($names) == 5 && $names[0] === 'Confort garanti : jamais sous 19 °C quand je suis là' && in_array('Chauffage : baissé en ton absence', $names, true) && in_array('Consigne montée sur le surplus', $names, true), json_encode($names));
check('valeur reprise (16 °C en absence)', strpos($b->energyRules()[1]['alors'], '= 16') !== false);

echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
