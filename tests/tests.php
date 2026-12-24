<?php
/* Tests hors Jeedom : php tests/tests.php (lancé par tests/run.sh) */
require_once getenv('JT_ROOT') . '/plugins/ollamaAgent/core/class/ollamaAgent.class.php';

$ok = 0; $ko = 0;
function check($label, $cond, $detail = '') {
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok   $label\n"; } else { $ko++; echo "  ÉCHEC $label" . ($detail !== '' ? " → $detail" : '') . "\n"; }
}
function agent($type, $conf = []) {
    $a = new ollamaAgent();
    $a->setEqType_name('ollamaAgent')->setName(ucfirst($type))->setIsEnable(1);
    $a->setConfiguration('agent_type', $type);
    foreach ($conf as $k => $v) { $a->setConfiguration($k, $v); }
    $a->save();
    return $a;
}
function call($obj, $method, ...$args) {
    $m = new ReflectionMethod($obj, $method);
    $m->setAccessible(true);
    return $m->invoke(is_object($obj) ? $obj : null, ...$args);
}

echo "Chargement\n";
$expected = array_filter(array_map('trim', file(__DIR__ . '/methods.txt')));
$have = array_map(function ($m) { return $m->getName(); }, (new ReflectionClass('ollamaAgent'))->getMethods());
$missing = array_diff($expected, $have);
check('toutes les méthodes de la classe sont présentes (' . count($expected) . ')', empty($missing), implode(', ', $missing));

echo "Sûreté de la maison\n";
$cases = [
    ['risco', 'Alarme', 'Armer', '', true], ['virtual', 'Lampe salon', 'On', '', false], ['z2m', 'Porte de garage', 'Ouvrir', '', true],
    ['virtual', 'Mode maison', 'Absent', '', true], ['z2m', 'Serrure entrée', 'Déverrouiller', '', true], ['frigate', 'Entrée', 'Détection off', '', true],
    ['jeewhatsapp', 'WhatsApp', 'Envoyer un message', '', false], ['z2m', 'Volet salon', 'Monter', 'FLAP_UP', false], ['virtual', 'Sirène', 'On', '', true],
];
foreach ($cases as $c) {
    $cmd = cmd::fake($c[0], $c[1], $c[2], 'action', 'other', $c[3]);
    check(($c[4] ? 'refusé : ' : 'permis : ') . $c[1] . ' ' . $c[2], (ollamaAgentData::safetyReason($cmd) !== null) === $c[4]);
}

echo "Choix du moteur\n";
config::save('claude_token', 'sk-ant-oat01-test', 'ollamaAgent');
$hasClaude = ollamaAgentClaude::installed();
$r = agent('repas', ['engine' => 'claude']);
$e = ollamaAgentClaude::engineFor($r, 'menu', true);
check('image → Ollama', $e['engine'] == 'ollama');
$e = ollamaAgentClaude::engineFor(agent('vision', ['engine' => 'claude']), 'x', false);
check('vision → Ollama', $e['engine'] == 'ollama');
$e = ollamaAgentClaude::engineFor(agent('repas', ['engine' => 'auto']), "l'alarme est mise ?", false);
check('auto + mot sensible → Ollama', $e['engine'] == 'ollama' && strpos($e['why'], 'sensible') !== false || !$hasClaude, $e['why']);
$e = ollamaAgentClaude::engineFor(agent('repas'), 'x', false);
check('moteur par défaut → Ollama', $e['engine'] == 'ollama');

echo "Images vers Claude (option d'essai)\n";
config::save('claude_images', 1, 'ollamaAgent');
$e = ollamaAgentClaude::engineFor(agent('vision', ['engine' => 'claude']), 'x', true);
check('option cochée : vision + image ne sont plus forcées en local', strpos($e['why'], 'local') === false, $e['why']);
// faux Claude Code : vérifie qu'il reçoit l'image en JSON et répond en stream-json
$bin = ollamaAgentClaude::binary();
@mkdir(dirname($bin), 0775, true);
file_put_contents($bin, "#!/bin/bash\nin=\$(cat)\nif echo \"\$*\" | grep -q 'input-format stream-json' && echo \"\$in\" | grep -q '\"type\":\"image\"'; then\n echo '{\"type\":\"system\"}'\n echo '{\"type\":\"result\",\"subtype\":\"success\",\"is_error\":false,\"result\":\"VERDICT: RAS\",\"total_cost_usd\":0.01}'\nelse\n echo '{\"type\":\"result\",\"subtype\":\"success\",\"is_error\":false,\"result\":\"PAS D IMAGE\"}'\nfi\n");
chmod($bin, 0755);
$res = ollamaAgentClaude::chat(['messages' => [['role' => 'user', 'content' => 'regarde', 'images' => [base64_encode(str_repeat('x', 50))]]]], 30);
check('image envoyée à Claude et réponse lue', $res['ok'] && $res['data']['message']['content'] === 'VERDICT: RAS', json_encode($res));
config::save('claude_images', 0, 'ollamaAgent');
$res = ollamaAgentClaude::chat(['messages' => [['role' => 'user', 'content' => 'regarde', 'images' => [base64_encode('x')]]]], 30);
check('option décochée : aucune image ne part', $res['ok'] && $res['data']['message']['content'] === 'PAS D IMAGE', json_encode($res));
$e = ollamaAgentClaude::engineFor(agent('vision', ['engine' => 'claude']), 'x', true);
check('option décochée : image → Ollama', $e['engine'] == 'ollama');
@unlink($bin);

echo "Majordome patron : il passe la main sur les mots du sujet, sans IA\n";
$mj = agent('majordome'); $en = agent('energie'); agent('surveillance');
$d = ollamaAgentMessaging::delegate('quelle est la charge de la batterie', $mj, false);
check('« charge de la batterie » : passé à Énergie', $d !== null && $d->agentType() == 'energie');
$rpx = agent('repas');
check('« @majordome allume la lumière de la cuisine » : il garde (pas l\'agent Repas à cause de « cuisine »)', ollamaAgentMessaging::delegate('@majordome allume la lumiere de la cuisine', $mj, false) === null);
check('« @majordome quelle est la charge de la batterie » : passé à Énergie', ($x = ollamaAgentMessaging::delegate('@majordome quelle est la charge de la batterie', $mj, false)) !== null && $x->agentType() == 'energie');
check('« ferme les volets » : il garde (pas d\'IA qui devine Surveillance)', ollamaAgentMessaging::delegate('ferme les volets de l\'étage', $mj, false) === null);
check('consigne du Majordome : jamais « écris à @agent »', strpos(ollamaAgent::MAJORDOME_ROLE, 'Ne renvoie jamais') !== false && strpos(ollamaAgent::MAJORDOME_ROLE, "propose d'écrire") === false);

echo "Façons de dire courantes : envoyées au bon agent\n";
$byType = [];
foreach (['majordome', 'energie', 'repas', 'piscine', 'surveillance', 'vision', 'robot'] as $ty) { $byType[$ty] = agent($ty); }
$all = []; foreach ($byType as $x) { $all[(string)$x->getId()] = $x; }
foreach (ollamaAgentMessaging::phrases() as $p) {
    if (!isset($byType[$p[2]]) || $p[2] === 'robot') { continue; } // robot : compris avant le tri (test_robot)
    $g = ollamaAgentMessaging::routeByKeywords($p[1], $all);
    check('« ' . $p[1] . ' » → ' . $p[2], $g !== null && $g->agentType() === $p[2], $g ? $g->agentType() : 'aucun');
}

echo "Lieu des équipements donné à l'IA (pour savoir ce qui est à l'étage)\n";
$om = new jeeObject(); $om->name = 'Maison'; $oe = new jeeObject(); $oe->name = 'Étage'; $oe->father = $om; $oc = new jeeObject(); $oc->name = 'Chambre Papa'; $oc->father = $oe;
$vp = cmd::fake('z2m', 'Volet roulant', 'Fermer', 'action', 'other'); $vp->getEqLogic()->object = $oc;
check('« Maison › Étage › Chambre Papa »', ollamaAgent::eqPlace($vp->getEqLogic()) === 'Maison › Étage › Chambre Papa', ollamaAgent::eqPlace($vp->getEqLogic()));

echo "Commandes données à l'IA par famille (types génériques)\n";
$fl = cmd::fake('z2m', 'Lampe salon fam', 'state on', 'action', 'other', 'LIGHT_ON');
$fls = cmd::fake('z2m', 'Lampe salon fam', 'state', 'info', 'binary', 'LIGHT_STATE');
$fp = cmd::fake('z2m', 'Prise lave-linge fam', 'state on', 'action', 'other', 'ENERGY_ON');
$fr = cmd::fake('z2m', 'Arrêt PAC fam', 'state on', 'action', 'other', 'ENERGY_ON');
$fv = cmd::fake('z2m', 'Volet fam', 'Ouvrir', 'action', 'other', 'FLAP_UP');
foreach ([$fl, $fls, $fp, $fr, $fv] as $x) { $x->getEqLogic()->setIsEnable(1); }
$en2 = agent('energie', ['en_heat_run' => '#' . $fr->getId() . '#']);
$mjf = agent('majordome', ['expose_families' => ['light' => 1, 'energy' => 1], 'expose_except' => '#' . $fp->getId() . '#']);
$acts = $mjf->exposedActionIds();
check('Lumières cochées : l\'action et l\'état de la lampe sont donnés', in_array((string)$fl->getId(), $acts, true) && in_array((string)$fls->getId(), $mjf->exposedInfoIds(), true));
check('Volets pas cochés : pas de volet', !in_array((string)$fv->getId(), $acts, true));
check('« Sauf » : la prise du lave-linge retirée', !in_array((string)$fp->getId(), $acts, true));
check('piloté par l\'agent Énergie (Arrêt PAC) : retiré d\'office', !in_array((string)$fr->getId(), $acts, true));
$mjf->setConfiguration('exposed_action_list', (string)$fr->getId()); $mjf->save();
check('… mais coché à la main : donné quand même', in_array((string)$fr->getId(), $mjf->exposedActionIds(), true));
$fpw = cmd::fake('mymodbus', 'Compteur PAC fam', 'Puissance', 'info', 'numeric', 'POWER'); $fpw->getEqLogic()->setIsEnable(1);
$frs = cmd::fake('z2m', 'Arrêt PAC fam', 'state', 'info', 'binary', 'ENERGY_STATE'); $frs->eq = $fr->getEqLogic(); $frs->getEqLogic()->setIsEnable(1);
$enf = agent('energie', ['expose_families' => ['power' => 1, 'energy' => 1]]);
check('Énergie, « Puissances » : les compteurs sont lus', in_array((string)$fpw->getId(), $enf->exposedInfoIds(), true));
check('appareil piloté par un autre agent : lisible, mais pas pilotable', in_array((string)$frs->getId(), $mjf->exposedInfoIds(), true) && !in_array((string)$fr->getId(), agent('majordome', ['expose_families' => ['energy' => 1]])->exposedActionIds(), true));
check('familles seules suffisent pour piloter', agent('majordome', ['expose_families' => ['light' => 1]])->canControl());

echo "Types génériques des commandes des agents\n";
$ag = agent('energie'); $ag->postSave();
$gen = []; foreach ($ag->getCmd() as $c) { $gen[$c->getLogicalId()] = $c->getGeneric_type(); }
check('Surplus disponible = POWER, Présent = PRESENCE, Demande = action générique, Réponse = info générique',
    ($gen['en_surplus'] ?? '') === 'POWER' && ($gen['en_present'] ?? '') === 'PRESENCE' && ($gen['demande'] ?? '') === 'GENERIC_ACTION' && ($gen['reponse'] ?? '') === 'GENERIC_INFO', json_encode($gen));
check('aucune commande d\'agent typée lumière / prise / volet', count(array_filter($gen, function ($g) { return preg_match('/^(LIGHT|ENERGY|FLAP)_/', (string)$g); })) === 0 && !in_array('', $gen, true));

echo "Tri des messages par mots-clés\n";
$ags = ['1' => agent('repas'), '2' => agent('energie'), '3' => agent('vision'), '4' => agent('agenda'), '5' => agent('surveillance'), '6' => agent('majordome')];
$who = function ($t) use ($ags) { $a = ollamaAgentMessaging::routeByKeywords($t, $ags); return $a ? $a->agentType() : null; };
foreach ([
    ["qu'est-ce qu'on mange ce midi ?", 'repas'], ['fais moi la liste de courses', 'repas'], ['je peux lancer les machines ?', 'energie'], ['la batterie est à combien', 'energie'],
    ['le chauffe-eau chauffe ?', 'energie'], ['fais une analyse d\'image', 'vision'], ['qui est devant le portail', 'vision'], ['envoie une photo de la caméra', 'vision'],
    ['ajoute rugby samedi à l\'agenda', 'agenda'], ['quels équipements sont hors ligne', 'surveillance'], ['les piles des capteurs', 'surveillance'], ['éteins les lumières du salon', 'majordome'],
    ['allume l\'éclairage de la cuisine', 'majordome'], ['ouvre les volets de l\'étage', 'majordome'], ['ferme le store', 'majordome'], ['éteins la prise du salon', 'majordome'],
    ['allume les spots', 'majordome'],
] as $c) {
    check('« ' . $c[0] . ' » → ' . $c[1], $who($c[0]) === $c[1], (string)$who($c[0]));
}
check('aucun mot-clé → l\'IA choisit', $who('bof') === null);

echo "Dossier Claude : santé et maison\n";
$hh = ['date' => date('Y-m-d H:i:s'), 'categories' => [], 'serveurs' => ['total' => 1, 'hs' => [['name' => 'Frigate', 'reason' => 'injoignable 192.168.1.20:5000']]], 'demons' => [], 'piles' => [], 'dependances' => [], 'verification' => [], 'nouveaux' => [], 'revenus' => [], 'systeme' => [], 'ping' => true];
foreach (['zigbee', 'zwave', 'bluetooth', 'ip', 'autres'] as $cc) { $hh['categories'][$cc] = ['total' => 3, 'hs' => []]; }
$hh['categories']['zigbee']['hs'][] = ['name' => 'Prise salon', 'type' => 'zigbee', 'reason' => 'pas de communication', 'last' => 'hier']; cache::set('ollamaAgent::health', json_encode($hh));
$mj = agent('majordome');
$dos = call($mj, 'claudeDossier', false);
check('majordome : la santé de Jeedom est dans le dossier Claude', strpos($dos, 'SANTÉ DE JEEDOM') !== false && strpos($dos, 'MAISON MAINTENANT') !== false, mb_substr($dos, 0, 300));
check('aucune adresse IP envoyée à Claude', !preg_match('/\d+\.\d+\.\d+\.\d+/', $dos), $dos);

echo "Aucune clé d'API vers l'extérieur\n";
config::save('api', 'JeedomCoreKey0123456789abcdefXYZ', 'core');
$ms = ollamaAgentData::maskSecrets('url http://x/core/api/jeeApi.php?apikey=AAA111&type=cmd https://x.jeedom.link/plugins/frigate/core/ajax/frigate.proxy.php?url=abc&key=k0123 sk-ant-oat01-abcdefghijklmnopqrstuvwx Bearer abcdefghijkl ghp_abcdefghijklmnopqrstuvwxyz12 clé du core JeedomCoreKey0123456789abcdefXYZ key: s3cr3t token=abc');
check('apikey=, key=, sk-…, Bearer, ghp_, clé du core, key:, token= masqués', strpos($ms, 'AAA111') === false && strpos($ms, 'k0123') === false && strpos($ms, 'oat01') === false && strpos($ms, 'abcdefghijkl') === false && strpos($ms, 'ghp_') === false && strpos($ms, 'JeedomCoreKey') === false && strpos($ms, 's3cr3t') === false && strpos($ms, 'token=abc') === false, $ms);
check('le texte normal reste lisible', ollamaAgentData::maskSecrets('La batterie est à 25 %, passage du facteur à 10h') === 'La batterie est à 25 %, passage du facteur à 10h');

echo "Action inutile : l'état est vérifié avant\n";
$st = cmd::fake('z2m', 'Lampe salon', 'Etat', 'info', 'binary'); $st->value = 1;
$on = cmd::fake('z2m', 'Lampe salon', 'On', 'action', 'other', 'LIGHT_ON'); $on->link = (string)$st->id;
$off = cmd::fake('z2m', 'Lampe salon', 'Off', 'action', 'other', 'LIGHT_OFF'); $off->link = (string)$st->id;
check('lampe allumée : « On » inutile', strpos((string)ollamaAgentData::alreadyDone($on), 'déjà allumé') === 0, (string)ollamaAgentData::alreadyDone($on));
check('lampe allumée : « Off » lancé', ollamaAgentData::alreadyDone($off) === null);
$pos = cmd::fake('z2m', 'Volet Papa', 'Etat position', 'info', 'numeric'); $pos->value = 100;
$up = cmd::fake('z2m', 'Volet Papa', 'Ouvrir', 'action', 'other'); $up->link = '#' . $pos->id . '#';
$dn = cmd::fake('z2m', 'Volet Papa', 'Fermer', 'action', 'other'); $dn->link = (string)$pos->id;
$sl = cmd::fake('z2m', 'Volet Papa', 'Position', 'action', 'slider'); $sl->link = (string)$pos->id;
check('volet à 100 % : « Ouvrir » inutile', strpos((string)ollamaAgentData::alreadyDone($up), 'déjà ouvert') === 0);
check('volet à 100 % : « Fermer » lancé', ollamaAgentData::alreadyDone($dn) === null);
check('volet à 100 % : position 50 lancée, 100 inutile', ollamaAgentData::alreadyDone($sl, ['slider' => 50]) === null && ollamaAgentData::alreadyDone($sl, ['slider' => 100]) !== null);
$pos->value = '';
check('état illisible : on lance', ollamaAgentData::alreadyDone($up) === null);
$vo = new eqLogic(); $vo->setEqType_name('zwavejs')->setName('Volet ouest')->setIsEnable(1); $vo->save();
$mk = function ($lid, $name, $type, $sub) use ($vo) { $c = new cmd(); $c->eq = $vo; $c->logicalId = $lid; $c->name = $name; $c->type = $type; $c->subType = $sub; return $c->save(); };
$vp = $mk('pos', 'Position', 'info', 'numeric'); $vp->value = 0; $vs = $mk('set', 'Positionnement', 'action', 'slider'); $vs->link = (string)$vp->id;
$vb = $mk('bas', 'Bas', 'action', 'other'); $vh = $mk('haut', 'Haut', 'action', 'other');
check('« Bas » sans info liée : position du curseur, volet fermé → inutile', strpos((string)ollamaAgentData::alreadyDone($vb), 'déjà fermé') === 0 && ollamaAgentData::alreadyDone($vh) === null);
$nolink = cmd::fake('z2m', 'Prise', 'On', 'action', 'other', 'ENERGY_ON');
check('sans info liée : on lance', ollamaAgentData::alreadyDone($nolink) === null);

echo "Commandes cochées = pilotage autorisé\n";
$lp = cmd::fake('z2m', 'Lampe test', 'On', 'action', 'other', 'LIGHT_ON');
check('actions cochées sans la vieille case : pilotage autorisé', agent('majordome', ['exposed_action_list' => (string)$lp->id])->canControl());
check('rien de coché : pas de pilotage', !agent('majordome', ['exposed_action_list' => ''])->canControl());
check('rien de coché : message clair', strpos(implode(' ', ollamaAgent::failedActions(['Commande #5# non autorisée.'], true)), 'aucune commande à piloter') === 0);

echo "Majordome\n";
$m = agent('majordome');
check('rythme de base posé à la création (matin, week-end ; plus de bilan du soir ; courses à l\'agent Repas)', count($m->parseSchedules()) == 2, json_encode($m->parseSchedules()));
check('le majordome lit comme Général (repas coché)', (function () use ($m) { $m->setConfiguration('repas_enable', 1); return $m->hasFeature('repas'); })());
check('boutons repas créés', is_object(agent('repas')->getCmd(null, 'preset_menu_jour')));
check('vision : pas de commande Mémoire', !is_object(agent('vision')->getCmd(null, 'memoire_echanges')));

echo "Actions demandées par Claude\n";
$lamp = cmd::fake('virtual', 'Lampe salon', 'Off');
$alarm = cmd::fake('risco', 'Alarme', 'Désarmer');
$a = agent('majordome', ['device_control' => 1, 'exposed_action_list' => $lamp->getId() . ',' . $alarm->getId()]);
$reply = "J'éteins la lampe.\n```actions\n[{\"faire\":\"commande\",\"id\":" . $lamp->getId() . "},{\"faire\":\"commande\",\"id\":" . $alarm->getId() . "}]\n```";
list($clean, $done) = call($a, 'runClaudeActions', $reply, [(string)$lamp->getId(), (string)$alarm->getId()]);
check('bloc actions retiré de la réponse', strpos($clean, '```') === false && trim($clean) === "J'éteins la lampe.");
check('lampe éteinte', count($lamp->executed) == 1);
check('alarme refusée (sûreté)', count($alarm->executed) == 0 && strpos(implode(' ', $done), 'sûreté') !== false, implode(' | ', $done));
$cat = call($a, 'claudeActionsCatalog', [(string)$lamp->getId(), (string)$alarm->getId()]);
check("l'alarme n'est jamais proposée à Claude", strpos($cat, 'Désarmer') === false && strpos($cat, 'Off') !== false);

echo "Commandes de l'agent\n";
check('commande Demande présente', is_object(agent('vision')->getCmd(null, 'demande')));
check('commande execute (ollamaAgentCmd) présente', method_exists('ollamaAgentCmd', 'execute'));

echo "Événements\n";
check('condition vide = tout changement', ollamaAgent::conditionMet('', 'x'));
check('condition =1', ollamaAgent::conditionMet('=1', '1') && !ollamaAgent::conditionMet('=1', '0'));
check('condition >20', ollamaAgent::conditionMet('>20', '21.5') && !ollamaAgent::conditionMet('>20', '19'));
check('condition =Absent (texte, sans casse)', ollamaAgent::conditionMet('=Absent', 'absent'));
$alarmState = cmd::fake('risco', 'Alarme', 'État', 'info', 'binary');
$mj = agent('majordome', ['triggers' => '#' . $alarmState->getId() . '# ; =1 ; Je pars']);
check('écoute Jeedom posée sur la commande', is_object(listener::byClassAndFunction('ollamaAgent', 'onEvent', ['agent' => (int)$mj->getId()])) && listener::byClassAndFunction('ollamaAgent', 'onEvent', ['agent' => (int)$mj->getId()])->getEvent() == ['#' . $alarmState->getId() . '#']);
config::save('ollama_url', 'http://127.0.0.1:9', 'ollamaAgent');
log::$lines = [];
ollamaAgent::onEvent(['agent' => $mj->getId(), 'event_id' => $alarmState->getId(), 'value' => 0]);
check('condition non remplie : pas de réveil', !preg_grep('/Événement : /', log::$lines));
ollamaAgent::onEvent(['agent' => $mj->getId(), 'event_id' => $alarmState->getId(), 'value' => 1]);
check('condition remplie : réveil', (bool)preg_grep('/Événement : .*= 1/', log::$lines));
ollamaAgent::onEvent(['agent' => $mj->getId(), 'event_id' => $alarmState->getId(), 'value' => 1]);
check('temps de repos : pas deux réveils de suite', (bool)preg_grep('/ignoré \(repos/', log::$lines));

echo "Autonomie, questions et limites\n";
$light = cmd::fake('virtual', 'Lampe cuisine', 'Off');
$ag = agent('majordome', ['device_control' => 1, 'exposed_action_list' => (string)$light->getId(), 'autonomy' => 'proposer']);
$allowed = [(string)$light->getId()];
call($ag, 'startActionMode', ['source' => 'event']);
$r = call($ag, 'executeToolCall', 'exec_cmd_' . $light->getId(), [], $allowed);
check('proposer : rien n\'est fait tout de suite', count($light->executed) == 0 && strpos($r, 'proposée') !== false, $r);
$rep = call($ag, 'finishActionMode', 'Tu pars.');
check('proposer : la question part avec la réponse', strpos($rep, 'Réponds « oui »') !== false && $ag->pendingQuestion() !== null);
check('« bonjour » n\'est pas une réponse', ollamaAgent::answerQuestion('bonjour tout le monde') === null);
$ans = ollamaAgent::answerQuestion('Oui !');
check('« oui » : la lampe est éteinte', $ans !== null && count($light->executed) == 1 && $ag->pendingQuestion() === null, $ans[1] ?? '');
call($ag, 'startActionMode', ['source' => 'event']);
call($ag, 'executeToolCall', 'exec_cmd_' . $light->getId(), [], $allowed);
call($ag, 'finishActionMode', 'x');
$ans = ollamaAgent::answerQuestion('non');
check('« non » : rien n\'est fait', $ans !== null && count($light->executed) == 1 && $ag->pendingQuestion() === null);
call($ag, 'startActionMode', ['source' => 'event']);
call($ag, 'executeToolCall', 'exec_cmd_' . $light->getId(), [], $allowed);
call($ag, 'finishActionMode', 'x');
$ans = ollamaAgent::answerQuestion('à 18h');
check('« à 18h » : repoussé', $ans !== null && strpos($ans[1], '18h00') !== false && count($light->executed) == 1);
$q = ollamaAgent::cfgJson('question_' . $ag->getId()); $q['run_at'] = time() - 1; config::save('question_' . $ag->getId(), json_encode($q), 'ollamaAgent');
ollamaAgent::runDueQuestions();
check('à l\'heure dite : fait', count($light->executed) == 2);
$ag->setConfiguration('autonomy', 'observer');
call($ag, 'startActionMode', ['source' => 'event']);
call($ag, 'executeToolCall', 'exec_cmd_' . $light->getId(), [], $allowed);
$rep = call($ag, 'finishActionMode', 'x');
check('observer : rien n\'est fait, rien n\'est demandé', count($light->executed) == 2 && strpos($rep, 'Mode observation') !== false && $ag->pendingQuestion() === null);
$ag->setConfiguration('autonomy', 'agir');
call($ag, 'startActionMode', ['source' => 'event']);
call($ag, 'executeToolCall', 'exec_cmd_' . $light->getId(), [], $allowed);
$r = call($ag, 'executeToolCall', 'exec_cmd_' . $light->getId(), [], $allowed);
check('agir : fait, mais pas deux fois en 15 min', count($light->executed) == 3 && strpos($r, 'moins de 15 minutes') !== false, $r);
call($ag, 'startActionMode', []);
call($ag, 'executeToolCall', 'exec_cmd_' . $light->getId(), [], $allowed);
check('demande tapée par toi : il agit sans limite', count($light->executed) == 4);
$alarmCmd = cmd::fake('risco', 'Alarme', 'Désarmer');
$ag->setConfiguration('autonomy', 'proposer');
call($ag, 'startActionMode', ['source' => 'event']);
$r = call($ag, 'executeToolCall', 'exec_cmd_' . $alarmCmd->getId(), [], [(string)$alarmCmd->getId()]);
check('sûreté : jamais proposée non plus', strpos($r, 'sûreté') !== false && count(call($ag, 'finishActionMode', 'x') !== '' ? [] : [1]) == 0 && empty(ollamaAgent::cfgJson('question_' . $ag->getId(), '{}')['actions'] ?? []));
check('journal écrit', (bool)preg_grep('/\[Majordome\] (Proposé|Fait|Réponse)/', log::$lines));

echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
