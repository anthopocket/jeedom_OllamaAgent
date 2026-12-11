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

echo "Majordome\n";
$m = agent('majordome');
check('rythme de base posé à la création', count($m->parseSchedules()) == 4, json_encode($m->parseSchedules()));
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

echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
