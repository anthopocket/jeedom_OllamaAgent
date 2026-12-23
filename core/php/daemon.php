<?php
/* Démon temps réel de Majord'IA : écoute les changements de Jeedom et réévalue les règles des agents
 * Énergie et Majordome concernés, au plus toutes les « Réagir au plus toutes les » secondes (60 par défaut), et seulement sur un vrai changement. */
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
$state = ['dirty' => [], 'last' => [], 'val' => [], 'skipped' => 0];
$map = [];
$delays = [];
$prio = [];
$periods = [];
$agents = [];
$rev = null;
$loadedAt = 0;
$beatAt = 0;
$curveAt = 0;
$stats = ['since' => time(), 'passes' => 0, 'time' => 0.0, 'events' => 0];
while ($running) {
    $loopStart = microtime(true);
    try {
        // qui écouter : rechargé seulement quand un agent est sauvegardé (fichier touché par postSave),
        // avec un rechargement de secours toutes les 30 min
        clearstatcache(true, ollamaAgent::realtimeRevFile());
        $mtime = @filemtime(ollamaAgent::realtimeRevFile()) ?: 0;
        if ($mtime !== $rev || time() - $loadedAt >= 1800) {
            $map = ollamaAgent::realtimeMap();
            $prio = ollamaAgent::realtimePriority($map);
            $delays = [];
            $periods = [];
            $agents = [];
            foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
                if (!in_array($eq->agentType(), ['energie', 'majordome', 'surveillance'], true)) {
                    continue;
                }
                $id = (int)$eq->getId();
                $delays[$id] = max(30, (int)$eq->getConfiguration('en_rt_delay', 60) ?: 60);
                $periods[$id] = $eq->realtimePeriod();
                $agents[] = $id;
            }
            $rev = $mtime;
            $loadedAt = time();
            $state['val'] = [];
            log::add('ollamaAgent', 'info', '[Démon] ' . count($map) . ' commande(s) écoutée(s), passages réguliers : ' . json_encode($periods));
        }
        $events = [];
        if (class_exists('event') && method_exists('event', 'changes')) {
            $ch = event::changes($datetime, 10);
            $datetime = $ch['datetime'] ?? microtime(true);
            $events = $ch['result'] ?? [];
        } else {
            sleep(10);
        }
        $stats['events'] += count($events);
        // courbes des machines : un relevé de puissance toutes les 10 s
        if (time() - $curveAt >= 10) {
            $curveAt = time();
            ollamaAgent::curveSampleAll($curveAt);
        }
        if (time() - $beatAt >= 30) {
            config::save('deamon_beat', time(), 'ollamaAgent');
            $beatAt = time();
        }
        foreach (ollamaAgent::realtimeDispatch($events, $map, $state, time(), $delays, $periods, $agents, $prio) as $id) {
            $eq = ollamaAgent::byId($id);
            if (!is_object($eq) || !$eq->getIsEnable()) {
                continue;
            }
            $t = microtime(true);
            $eq->energyTick();
            $stats['passes']++;
            $stats['time'] += microtime(true) - $t;
        }
        // bilan toutes les heures : ce que Majord'IA a coûté
        if (time() - $stats['since'] >= 3600) {
            log::add('ollamaAgent', 'info', '[Démon] Bilan 1 h : ' . $stats['passes'] . ' passage(s), ' . round($stats['time'], 1) . ' s de calcul, '
                . $stats['events'] . ' évènement(s) Jeedom reçus, ' . (int)$state['skipped'] . ' petite(s) variation(s) ignorée(s)');
            $stats = ['since' => time(), 'passes' => 0, 'time' => 0.0, 'events' => 0];
            $state['skipped'] = 0;
        }
    } catch (Throwable $e) {
        log::add('ollamaAgent', 'warning', '[Démon] ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
        sleep(5);
    }
    // au moins 1 s par tour : event::changes rend la main tout de suite dès qu'une commande bouge
    $rest = 1 - (microtime(true) - $loopStart);
    if ($running && $rest > 0) {
        usleep((int)($rest * 1000000));
    }
}
@unlink($pidFile);
log::add('ollamaAgent', 'info', '[Démon] Arrêté');
