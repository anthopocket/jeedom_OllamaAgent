<?php
/* Démon temps réel de Majord'IA : écoute les changements de Jeedom et réévalue les règles des agents
 * Énergie et Majordome concernés, au plus toutes les « Réagir au plus toutes les » secondes (20 par défaut). */
if (php_sapi_name() !== 'cli') {
    die('Accès interdit');
}

require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
require_once dirname(__FILE__) . '/../class/ollamaAgent.class.php';

$pidFile = ollamaAgent::deamonPidFile();
file_put_contents($pidFile, getmypid());
$running = true;
if (function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGTERM, function () use (&$running) {
        $running = false;
    });
}
log::add('ollamaAgent', 'info', '[Démon] Démarré (pid ' . getmypid() . ')');

$datetime = microtime(true);
$state = ['dirty' => [], 'last' => []];
$map = [];
$delays = [];
$mapAt = 0;
$agents = [];
$beatAt = 0;
while ($running) {
    $loopStart = microtime(true);
    try {
        // qui écouter : relu toutes les minutes (réglages et règles peuvent changer)
        if (time() - $mapAt >= 60) {
            $map = ollamaAgent::realtimeMap();
            $delays = [];
            $agents = [];
            foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
                $delays[(int)$eq->getId()] = max(5, (int)$eq->getConfiguration('en_rt_delay', 20) ?: 20);
                if (in_array($eq->agentType(), ['energie', 'majordome', 'surveillance'], true)) {
                    $agents[] = (int)$eq->getId();
                }
            }
            $mapAt = time();
            config::save('deamon_watch', count($map), 'ollamaAgent');
        }
        $events = [];
        if (class_exists('event') && method_exists('event', 'changes')) {
            $ch = event::changes($datetime, 10);
            $datetime = $ch['datetime'] ?? microtime(true);
            $events = $ch['result'] ?? [];
        } else {
            sleep(10);
        }
        // battement toutes les 30 s (pas à chaque tour : ça écrivait en base plusieurs fois par seconde)
        if (time() - $beatAt >= 30) {
            config::save('deamon_beat', time(), 'ollamaAgent');
            $beatAt = time();
        }
        // changements + passage régulier chaque minute (heure, « depuis N min », machines, apprentissage de la nuit)
        foreach (ollamaAgent::realtimeDispatch($events, $map, $state, time(), $delays, 60, $agents) as $id) {
            $eq = ollamaAgent::byId($id);
            if (!is_object($eq) || !$eq->getIsEnable()) {
                continue;
            }
            $t = microtime(true);
            $eq->energyTick();
            log::add('ollamaAgent', 'debug', '[Démon] ' . $eq->getName() . ' réévalué en ' . round(microtime(true) - $t, 2) . ' s');
        }
    } catch (Throwable $e) {
        log::add('ollamaAgent', 'warning', '[Démon] ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
        sleep(5);
    }
    // au moins 1 s par tour : event::changes rend la main tout de suite dès qu'une commande bouge
    // (Victron, MQTT, Zigbee…), la boucle tournait donc sans pause et ralentissait tout Jeedom
    $rest = 1 - (microtime(true) - $loopStart);
    if ($running && $rest > 0) {
        usleep((int)($rest * 1000000));
    }
}
@unlink($pidFile);
log::add('ollamaAgent', 'info', '[Démon] Arrêté');
