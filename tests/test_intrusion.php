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
          'intr_follow_every' => 5, 'intr_follow_max' => 60, 'intr_clip' => 0, 'model' => 'qwen2.5vl:7b', 'image_max_width' => 0] as $k => $val) { $v->setConfiguration($k, $val); }
$v->save();

echo "Caméras et écoute\n";
$cams = ollamaAgent::frigateCameras();
check('caméra Frigate trouvée (nom GARAGE, serveur lu dans SNAPSHOT LIVE)', isset($cams[$cam->getId()]) && $cams[$cam->getId()]['name'] == 'GARAGE');
$l = listener::byClassAndFunction('ollamaAgent', 'onIntrusion', ['agent' => (int)$v->getId()]);
check('plus d\'écoute des détections Frigate', !is_object(listener::byClassAndFunction('ollamaAgent', 'onIntrusion', ['agent' => (int)$v->getId()])));
check('aucune caméra « Détections Frigate » analysée', $v->intrusionCameras() === []);
$v->setConfiguration('intr_frigate_url', '127.0.0.1:' . $port);
check('serveur Frigate réglé dans l\'agent, http ajouté', $v->frigateBase('http://autre:5000') === 'http://127.0.0.1:' . $port);
$v->setConfiguration('intr_frigate_url', '');
$c = $cams[$cam->getId()];

echo "Contre-vérification des détections Frigate\n";
$v->setConfiguration('intr_frigate', 1); $v->setConfiguration('intr_follow', 0); $v->save();
check('case cochée sans caméra choisie : rien d\'écouté', $v->intrusionCameras() === []);
$v->setConfiguration('intr_cams_sel', json_encode([['id' => (string)$cam->getId(), 'n' => '[Garage][Caméra garage]']])); $v->save();
$fc = $v->intrusionCameras();
check('caméra choisie : écoutée', isset($fc[$cam->getId()]) && is_object(listener::byClassAndFunction('ollamaAgent', 'onIntrusion', ['agent' => (int)$v->getId()])));
file_put_contents($vf, 'RAS;person'); $send->executed = []; $light->executed = [];
$v->handleDetection($fc[$cam->getId()]);
check('Vision dit RAS : pas de notification', $send->executed === []);
check('Frigate interrogé sur les personnes des 2 dernières minutes', (bool)preg_match('#/api/events\?cameras=GARAGE&limit=1&labels=person&after=\d+#', file_get_contents(getenv('MOCK_LOG'))));
file_put_contents($vf, 'DOUTE;person');
$v->handleDetection($fc[$cam->getId()]);
check('Vision doute (même après le zoom) : pas de notification', $send->executed === [] && strpos(file_get_contents(getenv('MOCK_LOG')), '/api/events/1765.abc/snapshot.jpg?crop=1') !== false);
file_put_contents($vf, 'INTRUSION;person');
$v->handleDetection($fc[$cam->getId()]);
check('Vision confirme : juste la photo « 👤 Personne vue par… », ni lumières ni commande Intrusion', count($send->executed) == 1 && strpos($send->executed[0]['message'], '👤 Personne vue par Caméra garage à') === 0 && is_file($send->executed[0]['files'][0] ?? '') && count($light->executed) == 0 && $v->getCmd(null, 'intrusion')->value != 1, json_encode($send->executed, JSON_UNESCAPED_UNICODE));
file_put_contents($vf, 'RAS;car'); $send->executed = [];
$v->handleDetection($fc[$cam->getId()]);
check('une voiture : ignorée (personnes seulement)', $send->executed === []);
$send->executed = []; $light->executed = [];
ollamaAgent::runIntrusion($v->getId(), $cam->getId(), true);
check('bouton Tester : photo envoyée, avec la source de l\'image et le verdict, sans lumières', count($send->executed) == 1 && strpos($send->executed[0]['message'], '🧪 Test — Caméra garage : Vision → ✅ pas de personne : un chat passe. Image : image de la dernière détection (car, 87 %') === 0 && count($light->executed) == 0, json_encode($send->executed, JSON_UNESCAPED_UNICODE));
$v->checkAndUpdateCmd('intrusion', 0); $v->checkAndUpdateCmd('verdict', ''); $send->executed = []; $light->executed = [];
$v->setConfiguration('intr_frigate', 0); $v->setConfiguration('intr_follow', 1); $v->save();
check('case décochée : plus d\'écoute', !is_object(listener::byClassAndFunction('ollamaAgent', 'onIntrusion', ['agent' => (int)$v->getId()])));

echo "Détecteur associé à une caméra\n";
$keep = $send->executed;
$zone = cmd::fake('risco', 'Centrale', 'Z3 Ouvert', 'info', 'binary');
$v->setConfiguration('intr_detectors', json_encode([['cmd' => '#' . $zone->getId() . '#', 'cams' => [['id' => (string)$cam->getId(), 'n' => '[Garage][Caméra garage]']]], ['cmd' => '#999999#', 'cams' => [(string)$cam->getId()]]])); $v->save();
$dets = $v->intrusionDetectors();
check('détecteur lu (inconnu écarté)', array_keys($dets) == [(int)$zone->getId()] && $dets[(int)$zone->getId()]['cams'] == [(string)$cam->getId()]);
$l = listener::byClassAndFunction('ollamaAgent', 'onDetector', ['agent' => (int)$v->getId()]);
check('écoute posée sur le détecteur', is_object($l) && $l->getEvent() == ['#' . $zone->getId() . '#']);
file_put_contents($armedFile, '0'); log::$lines = [];
ollamaAgent::onDetector(['agent' => $v->getId(), 'event_id' => $zone->getId(), 'value' => 1]);
check('alarme désarmée : ignoré', (bool)preg_grep('/Détecteur .* ignoré : alarme désarmée/', log::$lines));
file_put_contents($armedFile, '1');
$before = substr_count(file_get_contents(getenv('MOCK_LOG')), 'latest.jpg?bbox=1&quality=95');
file_put_contents($vf, 'RAS;person'); $send->executed = [];
$t = microtime(true);
$v->handleDetector($dets[(int)$zone->getId()]);
check('3 photos prises à 1 s d\'écart', substr_count(file_get_contents(getenv('MOCK_LOG')), 'latest.jpg?bbox=1&quality=95') - $before == 3 && microtime(true) - $t >= 2);
$m0 = array_column($send->executed, 'message');
check('déclenchement : message tout de suite, avant l\'analyse', strpos($m0[0] ?? '', '🚨 Alarme armée : Centrale › Z3 Ouvert déclenché') === 0 && strpos($m0[0], 'Analyse des caméras en cours') !== false, json_encode($m0, JSON_UNESCAPED_UNICODE));
check('RAS : seulement « rien d\'anormal » ensuite', count($m0) == 2 && strpos($m0[1], '✅ Analyse terminée : rien d\'anormal sur Caméra garage') === 0 && (bool)preg_grep('/Z3 Ouvert \/ Caméra garage → RAS/', log::$lines), json_encode($m0, JSON_UNESCAPED_UNICODE));
$drop = function () use ($send) { $send->executed = array_values(array_filter($send->executed, function ($m) { return strpos($m['message'] ?? '', 'Analyse des caméras en cours') === false && strpos($m['message'] ?? '', 'Analyse terminée') === false; })); };
file_put_contents($vf, 'DOUTE;person'); $send->executed = [];
$v->handleDetector($dets[(int)$zone->getId()]); $drop();
$f = $send->executed[0]['files'][0] ?? '';
check('doute : photo envoyée avec le nom du détecteur, puis le zoom recadré par Frigate', count($send->executed) == 2 && strpos($send->executed[1]['message'], '🔍 Zoom — Caméra garage') !== false && strpos(file_get_contents(getenv('MOCK_LOG')), 'crop=1') !== false && strpos($send->executed[0]['message'], 'Z3 Ouvert, caméra Caméra garage') !== false, json_encode($send->executed));
$sz = is_file($f) ? getimagesize($f) : [0, 0];
check('analyse sur les 3 photos côte à côte, mais une seule photo envoyée', strpos($f, '_x3_') === false && $sz[0] < 2 * $sz[1] && (bool)glob(dirname($f) . '/GARAGE_x3_*') && strpos(file_get_contents(getenv('MOCK_LOG')), 'images=1') !== false, $f . ' ' . json_encode($sz));
check('aucune lumière sur un doute', count($light->executed) == 0);
echo "Capture Jeedom (commande info = URL de l'image)\n";
$capCmd = cmd::fake('frigate', 'Caméra cour', 'SNAPSHOT LIVE', 'info', 'string');
$capCmd->value = '/plugins/frigate/core/ajax/frigate.proxy.php?url=' . rawurlencode('http://127.0.0.1:' . $port . '/api/GARAGE/latest.jpg?h=480');
$v->setConfiguration('intr_detectors', json_encode([['cmd' => '#' . $zone->getId() . '#', 'cams' => [], 'caps' => '#' . $capCmd->getId() . '#']])); $v->save();
$dets = $v->intrusionDetectors();
check('détecteur avec seulement une capture Jeedom', isset($dets[(int)$zone->getId()]) && $dets[(int)$zone->getId()]['caps'] == ['#' . $capCmd->getId() . '#'], json_encode(array_map(function ($d) { return $d['caps']; }, $dets)));
file_put_contents($vf, 'DOUTE;person'); $send->executed = [];
$v->handleDetector($dets[(int)$zone->getId()]); $drop();
check('capture lue par le lien du proxy, photo envoyée', count($send->executed) == 1 && strpos($send->executed[0]['message'], 'Caméra cour') !== false && strpos($send->executed[0]['files'][0] ?? '', '/capture1_2') !== false, json_encode($send->executed));
$v->setConfiguration('intr_detectors', ''); $v->save();
check('détecteur retiré : plus écouté', !is_object(listener::byClassAndFunction('ollamaAgent', 'onDetector', ['agent' => (int)$v->getId()])));
$send->executed = $keep;

echo "Bouton Tester\n";
file_put_contents($armedFile, '0');
file_put_contents($vf, 'RAS;person');
$send->executed = []; $light->executed = [];
$td = $v->intrusionDetectors([['cmd' => '#' . $zone->getId() . '#', 'cams' => [['id' => (string)$cam->getId(), 'n' => 'x']]]]);
$v->handleDetector(reset($td), true);
check('test : message même sur RAS, alarme désarmée', count($send->executed) == 1 && strpos($send->executed[0]['message'], '🧪 Test — Centrale › Z3 Ouvert, caméra Caméra garage : RAS') !== false && is_file($send->executed[0]['files'][0] ?? ''), json_encode($send->executed));
file_put_contents($vf, 'INTRUSION;person');
$v->handleDetector(reset($td), true);
check('test : intrusion → messages seulement (photo + zoom), ni lumières ni suivi', count($send->executed) == 3 && count($light->executed) == 0 && !$v->followActive());
check('test : la commande Intrusion de l\'agent n\'est pas touchée (pas de scénario déclenché)', $v->getCmd(null, 'intrusion')->value != 1);
$send->executed = []; file_put_contents($vf, 'DOUTE;person');
$t2 = $v->intrusionDetectors([['cmd' => '#' . $zone->getId() . '#', 'cams' => [['id' => (string)$cam->getId(), 'n' => 'x']], 'caps' => '#' . $capCmd->getId() . '#']]);
$v->handleDetector(reset($t2), true);
check('2 caméras sur un radar : 2 analyses, un message avec photo par caméra (+ zoom Frigate pour la caméra Frigate)', count($send->executed) == 3 && strpos($send->executed[0]['message'], 'Caméra garage') !== false && strpos($send->executed[2]['message'], 'Caméra cour') !== false && isset($send->executed[2]['files']), json_encode(array_column($send->executed, 'message'), JSON_UNESCAPED_UNICODE));

echo "Longue description\n";
$send->executed = [];
$fx = glob(sys_get_temp_dir() . '/*') ?: [];
$img = tempnam(sys_get_temp_dir(), 'img'); file_put_contents($img, 'x');
$m = new ReflectionMethod($v, 'sendPhoto'); $m->setAccessible(true);
$m->invoke($v, '**Ce que je vois** : ' . str_repeat('deux personnes sur le canapé. ', 40), $img);
check('message court (300 caractères au plus), sans astérisques, avec la photo', count($send->executed) == 1 && isset($send->executed[0]['files']) && mb_strlen($send->executed[0]['message']) <= 301 && strpos($send->executed[0]['message'], '*') === false, json_encode(array_map(function ($x) { return mb_strlen($x['message']); }, $send->executed)));
// jeeWhatsapp : photo par « Envoyer un média » (titre = chemin)
$wa = new eqLogic(); $wa->setEqType_name('jeewhatsapp')->setName('WhatsApp')->setIsEnable(1); $wa->save();
$waMsg = $mk($wa, 'send_message', 'action', 'message'); $waMedia = $mk($wa, 'send_media', 'action', 'message');
$v->setConfiguration('notify_cmd', '#' . $waMsg->getId() . '#');
$m->invoke($v, 'photo test', $img);
check('jeeWhatsapp : photo par « Envoyer un média », copiée dans le dossier temporaire de Jeedom (autorisé)', count($waMedia->executed) == 1 && strpos($waMedia->executed[0]['title'], jeedom::getTmpFolder('ollamaAgent') . '/media/') === 0 && is_file($waMedia->executed[0]['title']) && $waMedia->executed[0]['message'] === 'photo test' && count($waMsg->executed) == 0, json_encode([$waMedia->executed, $waMsg->executed]));
$v->setConfiguration('notify_cmd', '#' . $send->getId() . '#');
@unlink($img);

echo "Zoom par le cadre de l'IA (sans Frigate)\n";
$gd = imagecreatetruecolor(1600, 900); ob_start(); imagejpeg($gd, null, 90); $frame = ob_get_clean(); imagedestroy($gd);
$zm = new ReflectionMethod($v, 'zoomPerson'); $zm->setAccessible(true);
$zf = $zm->invoke($v, null, 'TEST', $frame, [40, 30, 55, 90], time());
$zs = $zf !== '' ? getimagesize($zf) : [0, 0];
check('zoom découpé dans la pleine résolution, avec marge', $zf !== '' && $zs[0] >= 400 && $zs[0] < 1600 && $zs[1] < 900, json_encode($zs));
check('pas de zoom si le cadre couvre toute l\'image', $zm->invoke($v, null, 'TEST', $frame, [0, 0, 100, 100], time()) === '');

$mzr = ollamaAgent::mosaicZone([$frame, $frame, $frame], [70, 30, 80, 90]);
check('cadre sur la mosaïque → 3e photo, cadre recalculé sur cette photo', is_array($mzr) && $mzr[0] === 2 && $mzr[1][0] >= 5 && $mzr[1][0] <= 15 && $mzr[1][2] >= 35 && $mzr[1][2] <= 45 && $mzr[1][1] == 30, json_encode($mzr));
$mzr = ollamaAgent::mosaicZone([$frame, $frame, $frame], [40, 20, 60, 80]);
check('cadre au milieu de la mosaïque → 2e photo', is_array($mzr) && $mzr[0] === 1, json_encode($mzr));
check('une seule photo : pas de conversion', ollamaAgent::mosaicZone([$frame], [10, 10, 20, 20]) === null);

echo "Sonnette (interphone)\n";
$ring = cmd::fake('hikinterphone', 'Interphone Hikvision', 'Sonnerie', 'info', 'binary');
$v->setConfiguration('intr_bells', json_encode([['cmd' => '#' . $ring->getId() . '#', 'cams' => [['id' => (string)$cam->getId(), 'n' => 'x']]]])); $v->save();
check('sonnette écoutée (alarme armée ou non)', is_object(listener::byClassAndFunction('ollamaAgent', 'onBell', ['agent' => (int)$v->getId()])));
file_put_contents($armedFile, '0'); file_put_contents($vf, 'RAS;person');
$pres = cmd::fake('owntracks', 'GEO', 'Présence', 'info', 'binary'); $pres->value = 0;
$spk = cmd::fake('alexaapiv2', 'Echo cuisine', 'Parler', 'action', 'message');
$v->setConfiguration('bell_presence', '#' . $pres->getId() . '# ; =1'); $v->setConfiguration('bell_speaker_cmd', '#' . $spk->getId() . '#'); $v->setConfiguration('bell_speaker_volume', '45');
$send->executed = []; $before = $v->getCmd(null, 'intrusion')->value;
$rows = $v->bellRows();
$mlBefore = substr_count(file_get_contents(getenv('MOCK_LOG')), 'latest.jpg');
$v->handleBell($rows[(int)$ring->getId()]);
check('absent : une seule photo prise, photo + qui c\'est sur WhatsApp, pas d\'annonce', substr_count(file_get_contents(getenv('MOCK_LOG')), 'latest.jpg') - $mlBefore == 1 && count($send->executed) == 1 && strpos($send->executed[0]['message'], '🔔 On sonne — Caméra garage') !== false && isset($send->executed[0]['files']) && count($spk->executed) == 0, json_encode($send->executed, JSON_UNESCAPED_UNICODE));
check('sonnette : la commande Intrusion n\'est pas touchée', $v->getCmd(null, 'intrusion')->value == $before);
$pres->value = 1; $send->executed = [];
$v->handleBell($rows[(int)$ring->getId()]);
check('présent : annonce sur l\'enceinte au volume choisi, rien sur WhatsApp', count($spk->executed) == 1 && strpos($spk->executed[0]['message'], 'On sonne : ') === 0 && ($spk->executed[0]['title'] ?? '') === '45' && count($send->executed) == 0, json_encode([$spk->executed, $send->executed], JSON_UNESCAPED_UNICODE));
$send->executed = []; $spk->executed = [];
$v->handleBell($rows[(int)$ring->getId()], true);
check('test présent : annonce + WhatsApp pour voir le résultat', count($spk->executed) == 1 && count($send->executed) == 1 && strpos($send->executed[0]['message'], 'tu es là : annonce sur l\'enceinte') !== false);
$v->setConfiguration('intr_bells', ''); $v->save();
check('sonnette retirée : plus écoutée', !is_object(listener::byClassAndFunction('ollamaAgent', 'onBell', ['agent' => (int)$v->getId()])));

echo "Vidéo de l'intrusion (enregistrements Frigate)\n";
$send->executed = [];
$ts = time() - 100;
ollamaAgent::runClip(['agent' => $v->getId(), 'base' => 'http://127.0.0.1:' . $port, 'name' => 'GARAGE', 'label' => 'Caméra garage', 'ts' => $ts], false);
check('extrait 30 s avant → 30 s après demandé à Frigate', strpos(file_get_contents(getenv('MOCK_LOG')), '/api/GARAGE/start/' . ($ts - 30) . '/end/' . ($ts + 30) . '/clip.mp4') !== false);
check('vidéo envoyée avec la photo/vidéo', count($send->executed) == 1 && strpos($send->executed[0]['message'], '🎥 Caméra garage : 30 s avant → 30 s après') !== false && substr($send->executed[0]['files'][0] ?? '', -4) === '.mp4', json_encode($send->executed, JSON_UNESCAPED_UNICODE));
$send->executed = [];
ollamaAgent::runClip(['agent' => $v->getId(), 'base' => 'http://127.0.0.1:9', 'name' => 'INCONNUE', 'label' => 'Caméra x', 'ts' => $ts], false);
check('pas d\'enregistrement : message clair', count($send->executed) == 1 && strpos($send->executed[0]['message'], 'indisponible') !== false);

echo "Photo à la demande (messagerie)\n";
$v->setConfiguration('intr_detectors', json_encode([['cmd' => '#' . $zone->getId() . '#', 'cams' => [['id' => (string)$cam->getId(), 'n' => 'x']]]]));
$v->setConfiguration('intr_bells', json_encode([['cmd' => '#' . $zone->getId() . '#', 'cams' => [['id' => (string)$cam->getId(), 'n' => 'x']]]]));
$send->executed = []; file_put_contents($vf, 'RAS;person');
$v->photosNow('envoie une photo de devant la maison');
check('photo de chaque caméra (sans doublon) analysée et envoyée', count($send->executed) == 1 && strpos($send->executed[0]['message'], '📷 Caméra garage à') === 0 && isset($send->executed[0]['files']), json_encode($send->executed, JSON_UNESCAPED_UNICODE));
$v->setConfiguration('cam_context', "Caméra garage : garage fermé, la voiture blanche est la mienne\nSalon sud : reflets au sol la nuit"); $v->save();
check('contexte : retrouvé par le nom de la caméra (sans accents ni casse)', $v->camContext('caméra GARAGE') === 'garage fermé, la voiture blanche est la mienne' && $v->camContext('Caméra salon sud') === 'reflets au sol la nuit' && $v->camContext('Cuisine') === '');
check('contexte : ajouté à la consigne d\'analyse', strpos($v->camContextText('Caméra garage'), 'la voiture blanche est la mienne') !== false && $v->camContextText('Cuisine') === '');
file_put_contents($vf, 'NONZ');
$sl = $v->secondLook(__FILE__, 'Caméra garage', 'forme couleur chair', true);
check('deuxième regard NON → RAS, doute levé', $sl[0] === 'RAS' && strpos($sl[1], 'doute levé au zoom : un siège rose') === 0, json_encode($sl, JSON_UNESCAPED_UNICODE));
file_put_contents($vf, 'OUIZ');
$sl = $v->secondLook(__FILE__, 'Caméra garage', 'forme couleur chair', true);
check('deuxième regard OUI → INTRUSION confirmée', $sl[0] === 'INTRUSION' && strpos($sl[1], 'confirmé au zoom') !== false, json_encode($sl, JSON_UNESCAPED_UNICODE));
file_put_contents($vf, 'PEUT');
check('deuxième regard illisible → reste DOUTE', $v->secondLook(__FILE__, 'Caméra garage', 'x', true)[0] === 'DOUTE');
$pd = sys_get_temp_dir() . '/oa_prune_' . getmypid(); @mkdir($pd);
foreach (['chien_a', 'salon_b', 'zz_c'] as $i => $n) { file_put_contents("$pd/$n.jpg", 'x'); touch("$pd/$n.jpg", 1000 + $i); }
file_put_contents("$pd/GARAGE_new.jpg", 'x'); touch("$pd/GARAGE_new.jpg", 5000);
ollamaAgent::pruneImages($pd, 2, "$pd/GARAGE_new.jpg");
check('nettoyage : les plus anciennes effacées, la photo qu\'on vient de prendre gardée (même nommée en majuscules)', file_exists("$pd/GARAGE_new.jpg") && file_exists("$pd/zz_c.jpg") && !file_exists("$pd/chien_a.jpg") && !file_exists("$pd/salon_b.jpg"), json_encode(array_map('basename', glob("$pd/*.jpg"))));
array_map('unlink', glob("$pd/*.jpg")); @rmdir($pd);
check('texte caméra nettoyé', ollamaAgent::cleanCamText('. Un homme assis travaille. Le coussin est vide. Seule cette caméra m\'est accessible.', 'chien') === 'Un homme assis travaille. Le coussin est vide.' && ollamaAgent::cleanCamText('. Caméra interphone : une voiture noire. Je n\'ai accès qu\'à cette caméra.', 'Caméra interphone') === 'une voiture noire.', ollamaAgent::cleanCamText('. Caméra interphone : une voiture noire. Je n\'ai accès qu\'à cette caméra.', 'Caméra interphone'));
check('« où est le chien sur les caméras » = question, pas photos', !ollamaAgent::isPhotoRequest('où est le chien sur les caméras'));
check('photo demandée ≠ question', ollamaAgent::isPhotoRequest('envoie une photo') && ollamaAgent::isPhotoRequest('montre les caméras') && !ollamaAgent::isPhotoRequest('où est le chien ?') && !ollamaAgent::isPhotoRequest('le portail est ouvert ?'));
$send->executed = []; file_put_contents($vf, 'UTILE');
$v->photosNow('où est le chien ?');
check('question : une réponse avec la photo de la caméra utile', count($send->executed) == 1 && strpos($send->executed[0]['message'], '🔍 ') === 0 && strpos($send->executed[0]['message'], '(Caméra garage)') !== false && isset($send->executed[0]['files']), json_encode($send->executed, JSON_UNESCAPED_UNICODE));
$send->executed = []; file_put_contents($vf, 'PEUT');
$r = $v->cameraAnswer('où est le chien ?');
check('pas certain : gardé, marqué « pas certain »', count($r['hits']) == 1 && $r['hits'][0][3] === false && strpos($r['notes'], '(pas certain)') !== false, json_encode($r, JSON_UNESCAPED_UNICODE));
$send->executed = []; file_put_contents($vf, 'RIEN');
$r = $v->cameraAnswer('où est le chien ?');
check('question : rien d\'utile → pas de photo, constats gardés pour la réponse', empty($r['hits']) && $r['looked'] == ['Caméra garage'] && strpos($r['notes'], 'Caméra garage : (rien d\'utile)') === 0, json_encode($r, JSON_UNESCAPED_UNICODE));
file_put_contents($vf, 'RAS;person');
$v->setConfiguration('msg_enable', 1); $v->save();
check('l\'agent Vision peut répondre sur la messagerie', isset(ollamaAgentMessaging::agents()[(string)$v->getId()]));
$v->setConfiguration('msg_enable', 0); $v->setConfiguration('intr_bells', ''); $v->save();

echo "Radar → intrusion + suivi jusqu'au désarmement\n";
$v->setConfiguration('intr_detectors', json_encode([['cmd' => '#' . $zone->getId() . '#', 'cams' => [['id' => (string)$cam->getId(), 'n' => '[Garage][Caméra garage]']]]])); $v->save();
$dets = $v->intrusionDetectors();
file_put_contents($armedFile, '1');
file_put_contents($vf, 'INTRUSION;person');
$send->executed = []; $light->executed = []; $alexa->executed = [];
exec('(sleep 14; echo 0 > ' . escapeshellarg($armedFile) . ') > /dev/null 2>&1 &');
$t = time();
$v->handleDetector($dets[(int)$zone->getId()]); $drop();
$msgs = array_column($send->executed, 'message');
check('alerte avec photo', strpos($msgs[0] ?? '', '🚨 INTRUSION — Centrale › Z3 Ouvert, caméra Caméra garage') !== false, $msgs[0] ?? '');
check('projecteur allumé', count($light->executed) == 1);
check('sirène NON touchée (sûreté)', count($siren->executed) == 0);
check('annonce Alexa', count($alexa->executed) == 1);
check('suivi : photo en direct analysée à chaque tour', count(preg_grep('/Suivi — Caméra garage/', $msgs)) >= 1, implode(' | ', $msgs));
check('suivi arrêté au désarmement', (bool)preg_grep('/alarme désarmée, fin du suivi/', $msgs) && time() - $t < 45, (time() - $t) . ' s');
check('l\'image a bien été envoyée au modèle', strpos(file_get_contents(getenv('MOCK_LOG')), 'images=1') !== false);
check('verdict rempli dans l\'agent', $v->getCmd(null, 'verdict')->value == 'INTRUSION' && $v->getCmd(null, 'intrusion')->value == 1);

echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
