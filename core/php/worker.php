<?php
if (php_sapi_name() !== 'cli') {
    die('Accès interdit');
}

require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
require_once dirname(__FILE__) . '/../class/ollamaAgent.class.php';

$eqLogicId = $argv[1] ?? null;
$prompt = isset($argv[2]) ? base64_decode($argv[2]) : '';
$imagePath = isset($argv[3]) ? base64_decode($argv[3]) : '';
$memoryPrompt = isset($argv[4]) ? base64_decode($argv[4]) : null;

if ($eqLogicId !== 'maintenance') { // la tâche des 5 minutes ne remplit plus le log
    log::add('ollamaAgent', 'debug', '[Worker] Démarrage eqLogicId=' . var_export($eqLogicId, true) . ' | prompt=' . mb_substr($prompt, 0, 120) . ' | img=' . $imagePath);
}

$context = isset($argv[5]) ? json_decode(base64_decode($argv[5]), true) : [];
if (!is_array($context)) {
    $context = [];
}

// Tâche de fond des 5 minutes (surveillance, modèles permanents)
if ($eqLogicId === 'maintenance') {
    try {
        ollamaAgent::maintenance();
    } catch (Throwable $e) {
        log::add('ollamaAgent', 'error', '[Worker] Maintenance : ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')');
    }
    exit(0);
}

// Détection Frigate pendant que l'alarme est armée : analyse, alerte, suivi
if ($eqLogicId === 'intrusion') {
    try {
        ollamaAgent::runIntrusion($context['agent'] ?? 0, $context['cam'] ?? 0, !empty($context['test']));
    } catch (Throwable $e) {
        log::add('ollamaAgent', 'error', '[Worker] Intrusion : ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')');
    }
    exit(0);
}

// Détecteur associé à des caméras pendant que l'alarme est armée : 3 photos par caméra, analyse, alerte
// Vidéo d'une intrusion (extrait des enregistrements Frigate), attendue puis envoyée
if ($eqLogicId === 'clip') {
    try {
        ollamaAgent::runClip($context);
    } catch (Throwable $e) {
        log::add('ollamaAgent', 'error', '[Worker] Vidéo : ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')');
    }
    exit(0);
}

if ($eqLogicId === 'detector') {
    try {
        ollamaAgent::runDetector($context['agent'] ?? 0, (int)($context['det'] ?? 0), isset($context['test']) && is_array($context['test']) ? $context['test'] : null, (string)($context['kind'] ?? 'det'));
    } catch (Throwable $e) {
        log::add('ollamaAgent', 'error', '[Worker] Détecteur : ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')');
    }
    exit(0);
}

// Message reçu par la messagerie : tri vers le bon agent puis réponse à l'expéditeur
if ($eqLogicId === 'route') {
    try {
        ollamaAgentMessaging::handleIncoming($prompt, $context);
    } catch (Throwable $e) {
        log::add('ollamaAgent', 'error', '[Worker] Messagerie : ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')');
    }
    exit(0);
}

if (!$eqLogicId) {
    log::add('ollamaAgent', 'error', '[Worker] eqLogicId manquant, arrêt.');
    exit(1);
}

$eqLogic = ollamaAgent::byId($eqLogicId);
if (!is_object($eqLogic)) {
    log::add('ollamaAgent', 'error', '[Worker] Équipement introuvable pour ID=' . $eqLogicId);
    exit(1);
}

try {
    $eqLogic->processOllamaRequest($prompt, $imagePath, $memoryPrompt, $context);
    log::add('ollamaAgent', 'debug', '[Worker] Terminé pour eqLogicId=' . $eqLogicId);
} catch (Throwable $e) {
    log::add('ollamaAgent', 'error', '[Worker] Exception : ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')');
    $eqLogic->checkAndUpdateCmd('reponse', 'Erreur Worker : ' . $e->getMessage());
    $eqLogic->checkAndUpdateCmd('statut', 'Erreur');
}
