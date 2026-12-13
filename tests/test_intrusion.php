<?php
/* Test de bout en bout de l'intrusion : faux Frigate + faux Ollama (tests/mock_frigate_ollama.py) */
require_once getenv('JT_ROOT') . '/plugins/ollamaAgent/core/class/ollamaAgent.class.php';
$ok = 0; $ko = 0;
function check($label, $cond, $detail = '') { global $ok, $ko; if ($cond) { $ok++; echo "  ok   $label\n"; } else { $ko++; echo "  ÉCHEC $label" . ($detail !== '' ? " → $detail" : '') . "\n"; } }
$port = getenv('MOCK_PORT'); $vf = getenv('VERDICT_FILE'); $armedFile = getenv('ARMED_FILE');

/** Commande dont la valeur est lue dans un fichier (pour désarmer l'alarme pendant le suivi) */
class fileCmd extends cmd { public $file; public function execCmd($o = []) { return (int)trim((string)@file_get_contents($this->file)); } }

config::save('ollama_url', 'http://127.0.0.1:' . $port, 'ollamaAgent');
// caméra Frigate
$cam = new eqLogic(); $cam->setEqType_name('frigate')->setName('Caméra garage')->setIsEnable(1); $cam->save();
$mk = function ($eq, $lid, $type, $sub, $val = null) { $c = new cmd(); $c->eq = $eq; $c->logicalId = $lid; $c->name = $lid; $c->type = $type; $c->subType = $sub; $c->value = $val; $c->save(); return $c; };
$all = $mk($cam, 'info_detect_all', 'info', 'binary', 1);
$person = $mk($cam, 'info_detect_person', 'info', 'binary', 1);
$mk($cam, 'link_snapshot', 'info', 'string', 'https://x.jeedom.link/plugins/frigate/core/ajax/frigate.proxy.php?url=' . urlencode('http://127.0.0.1:' . $port . '/api/GARAGE/latest.jpg?timestamp=0&bbox=0') . '&key=k');
// alarme, envoi, lumière, Alexa, et une commande de sûreté glissée dans les lumières
$armed = new fileCmd(); $armed->file = $armedFile; $armed->name = 'P1 Armé'; $armed->type = 'info'; $armed->eq = cmd::fake('risco', 'Centrale', 'x')->getEqLogic(); $armed->save();
$send = cmd::fake('jeewhatsapp', 'WhatsApp', 'Envoyer un média', 'action', 'message');
$light = cmd::fake('virtual', 'Projecteur', 'On');
$siren = cmd::fake('virtual', 'Sirène', 'On');
$alexa = cmd::fake('alexaapiv2', 'Echo salon', 'Parler', 'action', 'message');

$v = new ollamaAgent(); $v->setEqType_name('ollamaAgent')->setName('Levée de doute')->setIsEnable(1);
foreach (['agent_type' => 'vision', 'intr_enable' => 1, 'intr_armed' => '#' . $armed->getId() . '#', 'notify_cmd' => '#' . $send->getId() . '#',
          'intr_lights' => '#' . $light->getId() . "#\n#" . $siren->getId() . '#', 'intr_alexa_cmd' => '#' . $alexa->getId() . '#', 'intr_wait' => 0,
          'intr_follow_every' => 5, 'intr_follow_max' => 60, 'model' => 'qwen2.5vl:7b', 'image_max_width' => 0] as $k => $val) { $v->setConfiguration($k, $val); }
$v->save();

echo "Caméras et écoute\n";
$cams = ollamaAgent::frigateCameras();
check('caméra Frigate trouvée (nom GARAGE, serveur lu dans SNAPSHOT LIVE)', isset($cams[$cam->getId()]) && $cams[$cam->getId()]['name'] == 'GARAGE');
$l = listener::byClassAndFunction('ollamaAgent', 'onIntrusion', ['agent' => (int)$v->getId()]);
check('écoute posée sur « Détection tout »', is_object($l) && $l->getEvent() == ['#' . $all->getId() . '#']);
$v->setConfiguration('intr_cams_off', (string)$cam->getId()); $v->save();
check('caméra décochée : plus écoutée', !is_object(listener::byClassAndFunction('ollamaAgent', 'onIntrusion', ['agent' => (int)$v->getId()])));
$v->setConfiguration('intr_cams_off', ''); $v->save();

echo "Alarme désarmée\n";
file_put_contents($armedFile, '0');
log::$lines = [];
ollamaAgent::onIntrusion(['agent' => $v->getId(), 'event_id' => $all->getId(), 'value' => 1]);
check('détection ignorée', (bool)preg_grep('/alarme désarmée/', log::$lines));

echo "Fausse alerte (RAS)\n";
file_put_contents($armedFile, '1');
file_put_contents($vf, 'RAS;person');
$c = $cams[$cam->getId()];
$v->handleDetection($c);
check('rien n\'est envoyé', count($send->executed) == 0);
check('noté dans le journal', (bool)preg_grep('/Intrusion : Caméra garage → RAS/', log::$lines));

echo "Objet ignoré (chien)\n";
file_put_contents($vf, 'INTRUSION;dog');
$v->handleDetection($c);
check('chien ignoré, rien envoyé', count($send->executed) == 0 && (bool)preg_grep('/« dog », ignoré/', log::$lines));

echo "Doute\n";
file_put_contents($vf, 'DOUTE;person');
$v->handleDetection($c);
check('photo + verdict envoyés', count($send->executed) == 1 && strpos($send->executed[0]['message'], 'Doute') !== false && is_file($send->executed[0]['files'][0] ?? ''), json_encode($send->executed));
check('ni lumières ni annonce sur un doute', count($light->executed) == 0 && count($alexa->executed) == 0);

echo "Détecteur associé à une caméra\n";
$keep = $send->executed;
$zone = cmd::fake('risco', 'Centrale', 'Z3 Ouvert', 'info', 'binary');
$v->setConfiguration('intr_detectors', json_encode([['cmd' => '#' . $zone->getId() . '#', 'cams' => [(string)$cam->getId()]], ['cmd' => '#999999#', 'cams' => [(string)$cam->getId()]]])); $v->save();
$dets = $v->intrusionDetectors();
check('détecteur lu (inconnu écarté)', array_keys($dets) == [(int)$zone->getId()] && $dets[(int)$zone->getId()]['cams'] == [(string)$cam->getId()]);
$l = listener::byClassAndFunction('ollamaAgent', 'onDetector', ['agent' => (int)$v->getId()]);
check('écoute posée sur le détecteur', is_object($l) && $l->getEvent() == ['#' . $zone->getId() . '#']);
file_put_contents($armedFile, '0'); log::$lines = [];
ollamaAgent::onDetector(['agent' => $v->getId(), 'event_id' => $zone->getId(), 'value' => 1]);
check('alarme désarmée : ignoré', (bool)preg_grep('/Détecteur .* ignoré : alarme désarmée/', log::$lines));
file_put_contents($armedFile, '1');
$before = substr_count(file_get_contents(getenv('MOCK_LOG')), 'latest.jpg?bbox=1&h=480');
file_put_contents($vf, 'RAS;person'); $send->executed = [];
$t = microtime(true);
$v->handleDetector($dets[(int)$zone->getId()]);
check('3 photos prises à 1 s d\'écart', substr_count(file_get_contents(getenv('MOCK_LOG')), 'latest.jpg?bbox=1&h=480') - $before == 3 && microtime(true) - $t >= 2);
check('RAS : journal seulement', count($send->executed) == 0 && (bool)preg_grep('/Z3 Ouvert \/ Caméra garage → RAS/', log::$lines));
file_put_contents($vf, 'DOUTE;person');
$v->handleDetector($dets[(int)$zone->getId()]);
$f = $send->executed[0]['files'][0] ?? '';
check('doute : photo envoyée avec le nom du détecteur', count($send->executed) == 1 && strpos($send->executed[0]['message'], 'Z3 Ouvert, caméra Caméra garage') !== false, json_encode($send->executed));
$sz = is_file($f) ? getimagesize($f) : [0, 0];
check('3 photos côte à côte, non réduites (640 par photo)', strpos($f, '_x3_') !== false && $sz[0] > 2 * $sz[1] && strpos(file_get_contents(getenv('MOCK_LOG')), 'images=1') !== false, $f . ' ' . json_encode($sz));
check('aucune lumière sur un doute', count($light->executed) == 0);
echo "Capture Jeedom (commande info = URL de l'image)\n";
$capCmd = cmd::fake('frigate', 'Caméra cour', 'SNAPSHOT LIVE', 'info', 'string');
$capCmd->value = '/plugins/frigate/core/ajax/frigate.proxy.php?url=' . rawurlencode('http://127.0.0.1:' . $port . '/api/GARAGE/latest.jpg?h=480');
$v->setConfiguration('intr_detectors', json_encode([['cmd' => '#' . $zone->getId() . '#', 'cams' => [], 'caps' => '#' . $capCmd->getId() . '#']])); $v->save();
$dets = $v->intrusionDetectors();
check('détecteur avec seulement une capture Jeedom', isset($dets[(int)$zone->getId()]) && $dets[(int)$zone->getId()]['caps'] == ['#' . $capCmd->getId() . '#'], json_encode(array_map(function ($d) { return $d['caps']; }, $dets)));
file_put_contents($vf, 'DOUTE;person'); $send->executed = [];
$v->handleDetector($dets[(int)$zone->getId()]);
check('capture lue par le lien du proxy, photo envoyée', count($send->executed) == 1 && strpos($send->executed[0]['message'], 'Caméra cour') !== false && strpos($send->executed[0]['files'][0] ?? '', 'capture1_x3_') !== false, json_encode($send->executed));
$v->setConfiguration('intr_detectors', ''); $v->save();
check('détecteur retiré : plus écouté', !is_object(listener::byClassAndFunction('ollamaAgent', 'onDetector', ['agent' => (int)$v->getId()])));
$send->executed = $keep;

echo "Intrusion + suivi jusqu'au désarmement\n";
file_put_contents($vf, 'INTRUSION;person');
exec('(sleep 12; echo 0 > ' . escapeshellarg($armedFile) . ') > /dev/null 2>&1 &');
$t = time();
$v->handleDetection($c);
$msgs = array_column($send->executed, 'message');
check('alerte avec photo encadrée', strpos($msgs[1] ?? '', '🚨 INTRUSION — Caméra garage') !== false && strpos($msgs[1], 'capuche') !== false, $msgs[1] ?? '');
check('projecteur allumé', count($light->executed) == 1);
check('sirène NON touchée (sûreté)', count($siren->executed) == 0);
check('annonce Alexa', count($alexa->executed) == 1 && strpos($alexa->executed[0]['message'], 'filmé') !== false);
check('suivi : au moins une photo de suivi', count(preg_grep('/Suivi — Caméra garage/', $msgs)) >= 1, implode(' | ', $msgs));
check('suivi arrêté au désarmement', (bool)preg_grep('/alarme désarmée, fin du suivi/', $msgs) && time() - $t < 40, (time() - $t) . ' s');
check('image demandée avec le cadre (bbox=1)', strpos(file_get_contents(getenv('MOCK_LOG')), 'bbox=1') !== false);
check('l\'image a bien été envoyée au modèle', strpos(file_get_contents(getenv('MOCK_LOG')), 'images=1') !== false);
check('verdict rempli dans l\'agent', $v->getCmd(null, 'verdict')->value == 'INTRUSION' && $v->getCmd(null, 'intrusion')->value == 1);

echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
