<?php
/* Surveillance de Jeedom : Zigbee, Z-Wave, Bluetooth, IP, serveurs, démons, piles */

trait ollamaAgentHealth {

    private static function typesFor($key, $default) {
        $raw = config::byKey($key, 'ollamaAgent', $default);
        if (trim((string)$raw) === '') {
            $raw = $default;
        }
        return array_filter(array_map(function ($t) {
            return strtolower(trim($t));
        }, explode(',', $raw)));
    }

    /** Famille d'un équipement + adresse IP éventuelle */
    private static function classify($eq, $zigbee, $zwave, $bt) {
        $type = strtolower($eq->getEqType_name());
        if (in_array($type, $zigbee)) {
            return ['zigbee', ''];
        }
        if (in_array($type, $zwave)) {
            return ['zwave', ''];
        }
        if (in_array($type, $bt)) {
            return ['bluetooth', ''];
        }
        $conf = $eq->getConfiguration();
        if (is_array($conf)) {
            foreach ($conf as $k => $v) {
                if (!is_string($v) || $v === '') {
                    continue;
                }
                if (!in_array(strtolower($k), ['ip', 'addr', 'address', 'adresse', 'host', 'hostname', 'ipaddress', 'ip_address', 'ipaddr', 'ip_addr', 'localip'])) {
                    continue;
                }
                $host = preg_replace('#^[a-z]+://#i', '', trim($v));
                $host = preg_replace('#[:/].*$#', '', $host);
                if ($host === '' || in_array($host, ['127.0.0.1', 'localhost'])) {
                    continue;
                }
                if (filter_var($host, FILTER_VALIDATE_IP) || preg_match('/^[a-z0-9][a-z0-9.\-]*\.[a-z0-9\-]+$/i', $host)) {
                    return ['ip', $host];
                }
            }
        }
        return ['autres', ''];
    }

    /** Ping parallèle : [clé => hôte] → [clé => bool] */
    /**
     * Ping parallèle en deux temps : un essai rapide pour tous, puis, pour ceux qui n'ont pas
     * répondu, plusieurs essais avec un délai plus long (équipements lents à répondre).
     */
    public static function pingMany(array $hosts) {
        $out = self::pingPass($hosts, 1, 2);
        $retry = array_intersect_key($hosts, array_filter($out, function ($ok) {
            return $ok === false;
        }));
        if (!empty($retry)) {
            $wait = max(1, min(20, (int)config::byKey('ping_timeout', 'ollamaAgent', 3)));
            $count = max(1, min(10, (int)config::byKey('ping_count', 'ollamaAgent', 3)));
            foreach (self::pingPass($retry, $count, $wait) as $k => $ok) {
                $out[$k] = $ok;
            }
        }
        return $out;
    }

    /** Un passage de ping : réussi si au moins une réponse sur $count essais */
    private static function pingPass(array $hosts, $count, $wait) {
        $out = [];
        if (empty($hosts) || !self::pingAvailable()) {
            return $out;
        }
        foreach (array_chunk($hosts, 40, true) as $chunk) {
            $parts = [];
            foreach ($chunk as $k => $h) {
                $parts[] = '(ping -c ' . (int)$count . ' -i 0.5 -W ' . (int)$wait . ' ' . escapeshellarg($h) . ' >/dev/null 2>&1 && echo ' . escapeshellarg($k . ' OK') . ' || echo ' . escapeshellarg($k . ' KO') . ') &';
            }
            $lines = [];
            exec('/bin/bash -c ' . escapeshellarg(implode(' ', $parts) . ' wait'), $lines);
            foreach ($lines as $l) {
                $p = explode(' ', trim($l));
                if (count($p) == 2) {
                    $out[$p[0]] = ($p[1] == 'OK');
                }
            }
        }
        return $out;
    }

    /** ping utilisable par l'utilisateur de Jeedom ? (testé une fois sur 127.0.0.1) */
    public static function pingAvailable() {
        static $pingOk = null; // pas de propriété de classe : Jeedom les enregistre comme colonnes de eqLogic
        if ($pingOk === null) {
            $rc = 1;
            $o = [];
            exec('ping -c 1 -W 1 127.0.0.1 >/dev/null 2>&1', $o, $rc);
            $pingOk = ($rc === 0);
            if (!$pingOk) {
                log::add('ollamaAgent', 'warning', '[Santé] La commande ping ne fonctionne pas pour l\'utilisateur Jeedom : les tests par ping sont ignorés.');
            }
        }
        return $pingOk;
    }

    /** Liste des serveurs de la configuration : « Nom;hôte[;port] » par ligne */
    /**
     * Échecs réseau consécutifs : un équipement IP ou un serveur n'est déclaré hors ligne
     * qu'après N contrôles ratés de suite (un ping perdu une fois ne suffit pas).
     */
    private static function netFailed($key, $failedNow, &$fails) {
        if (!$failedNow) {
            unset($fails[$key]);
            return false;
        }
        $fails[$key] = (int)($fails[$key] ?? 0) + 1;
        return $fails[$key] >= max(1, (int)config::byKey('net_fail_count', 'ollamaAgent', 1));
    }

    public static function parseServers() {
        $list = [];
        $raw = (string)config::byKey('health_servers', 'ollamaAgent', '');
        foreach (preg_split('/\r?\n/', $raw) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] == '#') {
                continue;
            }
            $p = array_map('trim', preg_split('/[;|]/', $line));
            if (count($p) < 2 || $p[1] === '') {
                continue;
            }
            $list[] = ['name' => $p[0], 'host' => $p[1], 'port' => (isset($p[2]) && ctype_digit($p[2])) ? (int)$p[2] : 0];
        }
        return $list;
    }

    private static function fmtDate($ts) {
        return $ts > 0 ? date('d/m H:i', $ts) : 'jamais';
    }

    /** Pourquoi cet équipement est muet ('' s'il répond) et sa dernière communication */
    /**
     * Ce que le réseau radio dit lui-même du module, plus fiable que « pas de nouvelles » :
     * Zigbee2MQTT « last_seen » (il interroge les routeurs toutes les 10 min ; les modules sur pile se signalent au moins une fois par jour),
     * Z-Wave JS « Statut nœud » (Dead = mort). null = pas d'info réseau, on garde l'ancienne règle.
     */
    private static function netSilence($eq, $now) {
        $c = $eq->getCmd('info', '0-0-nodeStatus');
        if (is_object($c)) {
            $v = mb_strtolower(trim((string)$c->execCmd()));
            if ($v === '' || preg_match('/asleep|endormi/', $v)) {
                return null; // sur pile endormi : Z-Wave JS ne le déclare jamais mort, même pile vide → délai depuis son dernier réveil (25 h)
            }
            return [preg_match('/dead|mort/', $v) ? 'le réseau Z-Wave le déclare mort' : '', 0];
        }
        $c = $eq->getCmd('info', 'last_seen');
        if (is_object($c)) {
            $v = trim((string)$c->execCmd());
            $ts = is_numeric($v) ? (int)((float)$v > 1e11 ? (float)$v / 1000 : (float)$v) : (int)strtotime($v);
            if ($ts <= 0) {
                return null;
            }
            $onBattery = is_object($eq->getCmd('info', 'battery')) || $eq->getStatus('battery', '') !== '';
            $limit = $onBattery ? (int)config::byKey('timeout_battery', 'ollamaAgent', 1500) : (int)config::byKey('timeout_router', 'ollamaAgent', 720);
            return [($now - $ts) > $limit * 60 ? 'plus vu par Zigbee2MQTT depuis ' . date('d/m H:i', $ts) : '', $ts];
        }
        return null;
    }

    private static function eqSilence($eq, $cat, $defTimeout, $now) {
        $net = self::netSilence($eq, $now);
        if ($net !== null) {
            return $net;
        }
        $last = $eq->getStatus('lastCommunication', '');
        $lastTs = $last ? (int)strtotime($last) : 0;
        $timeoutMin = (int)$eq->getTimeout();
        if ($timeoutMin <= 0) {
            $timeoutMin = $defTimeout[$cat] ?? 0;
            // sur pile (contacts de fenêtre…) : ils ne parlent qu'au changement d'état ou au réveil
            if ($timeoutMin > 0 && $eq->getStatus('battery', '') !== '') {
                $timeoutMin = max($timeoutMin, (int)config::byKey('timeout_battery', 'ollamaAgent', 1500));
            }
        }
        $reason = '';
        if ($eq->getStatus('timeout', 0) == 1) {
            $reason = 'délai de communication Jeedom dépassé';
        } elseif ($timeoutMin > 0 && $lastTs > 0 && ($now - $lastTs) > $timeoutMin * 60) {
            $reason = 'aucune communication depuis plus de ' . $timeoutMin . ' min';
        } elseif ($timeoutMin > 0 && $lastTs == 0 && in_array($cat, ['zigbee', 'zwave', 'bluetooth'])) {
            $reason = 'aucune communication enregistrée';
        }
        return [$reason, $lastTs];
    }

    private static function defTimeouts() {
        return [
            'zigbee' => (int)config::byKey('timeout_zigbee', 'ollamaAgent', 240),
            'zwave' => (int)config::byKey('timeout_zwave', 'ollamaAgent', 240),
            'bluetooth' => (int)config::byKey('timeout_bt', 'ollamaAgent', 60),
            'ip' => 0,
            'autres' => 0,
        ];
    }

    /**
     * Toutes les 10 min, sans ping : quels modules radio (Zigbee, Z-Wave, Bluetooth) sont muets maintenant.
     * Garde l'heure de chaque coupure (48 h) : un module qui coupe 3 fois ou plus est « instable ».
     */
    public static function radioTick($now = null) {
        $now = $now ?? time();
        $zigbee = self::typesFor('types_zigbee', self::DEFAULT_ZIGBEE_TYPES);
        $zwave = self::typesFor('types_zwave', self::DEFAULT_ZWAVE_TYPES);
        $bt = self::typesFor('types_bt', self::DEFAULT_BT_TYPES);
        $def = self::defTimeouts();
        $ignore = array_filter(array_map('trim', explode(',', (string)config::byKey('ignore_ids', 'ollamaAgent', ''))));
        $off = [];
        foreach (eqLogic::all() as $eq) {
            if (!$eq->getIsEnable() || $eq->getEqType_name() == 'ollamaAgent' || in_array((string)$eq->getId(), $ignore, true)) {
                continue;
            }
            list($cat) = self::classify($eq, $zigbee, $zwave, $bt);
            if (!in_array($cat, ['zigbee', 'zwave', 'bluetooth'], true)
                || preg_match('/contr[oô]leur|controller|z[\s\-‐]?stick|coordinat|coordinator|\bbridge\b|passerelle/iu', $eq->getName() . ' ' . $eq->getLogicalId())) {
                continue;
            }
            list($reason, $lastTs) = self::eqSilence($eq, $cat, $def, $now);
            if ($reason !== '') {
                $off[(int)$eq->getId()] = ['cat' => $cat, 'name' => $eq->getHumanName(), 'ts' => $lastTs];
            }
        }
        $prev = self::cfgJson('radio_off', '{}') ?: [];
        $pend = self::cfgJson('radio_pend', '{}') ?: [];
        $drops = self::cfgJson('radio_drops', '{}') ?: [];
        foreach ($off as $id => $e) {
            if (!isset($prev[$id]) && !isset($pend[$id])) {
                $drops[$id][] = $now; // vient de couper (compté même si ça revient vite : c'est ça, un module instable)
            }
        }
        self::cfgSave('radio_pend', json_encode($off, JSON_UNESCAPED_UNICODE));
        // hors ligne seulement s'il l'était déjà au contrôle précédent (10 min) : une absence passagère ne déclenche rien
        $off = array_filter($off, function ($id) use ($prev, $pend) {
            return isset($prev[$id]) || isset($pend[$id]);
        }, ARRAY_FILTER_USE_KEY);
        foreach ($drops as $id => $l) {
            $drops[$id] = array_values(array_filter($l, function ($t) use ($now) {
                return $now - $t < 48 * 3600;
            }));
            if (empty($drops[$id])) {
                unset($drops[$id]);
            }
        }
        self::cfgSave('radio_off', json_encode($off, JSON_UNESCAPED_UNICODE));
        self::cfgSave('radio_drops', json_encode($drops));
        return $off;
    }

    /** Modules qui coupent souvent : 3 coupures ou plus en 48 h → [id => nombre] */
    public static function radioUnstable() {
        $out = [];
        foreach (self::cfgJson('radio_drops', '{}') ?: [] as $id => $l) {
            if (count($l) >= 3) {
                $out[(int)$id] = count($l);
            }
        }
        return $out;
    }

    /** Calcule l'état complet de Jeedom */
    public static function computeHealth() {
        $now = time();
        $zigbee = self::typesFor('types_zigbee', self::DEFAULT_ZIGBEE_TYPES);
        $zwave = self::typesFor('types_zwave', self::DEFAULT_ZWAVE_TYPES);
        $bt = self::typesFor('types_bt', self::DEFAULT_BT_TYPES);
        $defTimeout = self::defTimeouts();
        $batThreshold = (int)config::byKey('battery_threshold', 'ollamaAgent', 20);
        $pingIp = config::byKey('ping_ip', 'ollamaAgent', 1) == 1;
        $ignore = array_filter(array_map('trim', explode(',', (string)config::byKey('ignore_ids', 'ollamaAgent', ''))));

        $h = [
            'date' => date('Y-m-d H:i:s'),
            'categories' => [],
            'piles' => [],
            'serveurs' => ['total' => 0, 'hs' => []],
            'demons' => [],
            'dependances' => [],
            'systeme' => self::systemInfo(),
            'ping' => $pingIp,
        ];
        foreach (array_keys(self::CAT_LABELS) as $c) {
            $h['categories'][$c] = ['total' => 0, 'hs' => []];
        }

        $toPing = [];
        $ipEntries = [];
        foreach (eqLogic::all() as $eq) {
            if (!$eq->getIsEnable() || $eq->getEqType_name() == 'ollamaAgent' || in_array((string)$eq->getId(), $ignore, true)) {
                continue;
            }
            list($cat, $ip) = self::classify($eq, $zigbee, $zwave, $bt);
            $name = $eq->getHumanName();
            // la clé / le contrôleur (Z-Stick, coordinateur Zigbee) n'émet pas comme un équipement
            if (in_array($cat, ['zigbee', 'zwave']) && preg_match('/contr[oô]leur|controller|z[\s\-‐]?stick|coordinat|coordinator|\bbridge\b|passerelle/iu', $eq->getName() . ' ' . $eq->getLogicalId())) {
                continue;
            }
            list($reason, $lastTs) = self::eqSilence($eq, $cat, $defTimeout, $now);
            $h['categories'][$cat]['total']++;
            $entry = ['id' => $eq->getId(), 'name' => $name, 'type' => $eq->getEqType_name(), 'last' => self::fmtDate($lastTs), 'ts' => $lastTs, 'reason' => $reason, 'ip' => $ip];
            if ($cat == 'ip' && $pingIp) {
                $toPing['e' . $eq->getId()] = $ip;
                $ipEntries['e' . $eq->getId()] = $entry;
            } elseif ($reason !== '') {
                $h['categories'][$cat]['hs'][] = $entry;
            }

            $bat = $eq->getStatus('battery', '');
            if ($bat !== '' && is_numeric($bat) && (int)$bat <= $batThreshold) {
                $h['piles'][] = ['id' => $eq->getId(), 'name' => $name, 'level' => (int)$bat];
            }

        }

        $fails = self::configArray('net_fails') ?? [];
        $h['verification'] = [];

        // Ping des équipements IP
        if (!empty($toPing)) {
            $results = self::pingMany($toPing);
            if (!self::pingAvailable()) {
                $h['ping'] = false;
            }
            foreach ($ipEntries as $k => $entry) {
                $noReply = isset($results[$k]) && $results[$k] === false;
                if (self::netFailed('ip_' . $k, $noReply, $fails)) {
                    $entry['reason'] = trim('ne répond pas au ping (' . $entry['ip'] . ', ' . $fails['ip_' . $k] . ' contrôles de suite)' . ($entry['reason'] !== '' ? ', ' . $entry['reason'] : ''));
                } elseif ($noReply) {
                    $h['verification'][] = $entry['name'] . ' (' . $entry['ip'] . ')';
                }
                if ($entry['reason'] !== '') {
                    $h['categories']['ip']['hs'][] = $entry;
                }
            }
        }

        // Serveurs déclarés dans la configuration
        $servers = self::parseServers();
        $h['serveurs']['total'] = count($servers);
        $pingServers = [];
        foreach ($servers as $i => $s) {
            if ($s['port'] > 0) {
                $tcpWait = max(1, min(30, (int)config::byKey('tcp_timeout', 'ollamaAgent', 5)));
                $errstr = '';
                $open = false;
                for ($try = 0; $try < 2 && !$open; $try++) {
                    $errno = 0;
                    $fp = @fsockopen($s['host'], $s['port'], $errno, $errstr, $tcpWait);
                    if ($fp) {
                        fclose($fp);
                        $open = true;
                    }
                }
                if (self::netFailed('srv_' . $s['name'], !$open, $fails)) {
                    $h['serveurs']['hs'][] = ['name' => $s['name'], 'reason' => 'port ' . $s['port'] . ' fermé sur ' . $s['host'] . ($errstr ? ' (' . $errstr . ')' : '') . ', ' . $fails['srv_' . $s['name']] . ' contrôles de suite'];
                } elseif (!$open) {
                    $h['verification'][] = 'Serveur ' . $s['name'];
                }
            } else {
                $pingServers['s' . $i] = $s['host'];
            }
        }
        if (!empty($pingServers)) {
            $r = self::pingMany($pingServers);
            foreach ($pingServers as $k => $host) {
                $s = $servers[(int)substr($k, 1)];
                $noReply = isset($r[$k]) && $r[$k] === false;
                if (self::netFailed('srv_' . $s['name'], $noReply, $fails)) {
                    $h['serveurs']['hs'][] = ['name' => $s['name'], 'reason' => 'ne répond pas au ping (' . $host . ', ' . $fails['srv_' . $s['name']] . ' contrôles de suite)'];
                } elseif ($noReply) {
                    $h['verification'][] = 'Serveur ' . $s['name'];
                }
            }
        }
        config::save('net_fails', json_encode($fails), 'ollamaAgent');

        // Démons et dépendances des plugins
        foreach (plugin::listPlugin(true) as $plugin) {
            try {
                if ($plugin->getHasOwnDeamon() == 1) {
                    $info = $plugin->deamon_info();
                    if (isset($info['state']) && $info['state'] != 'ok' && (!isset($info['auto']) || $info['auto'] == 1)) {
                        $h['demons'][] = $plugin->getName() . ' (' . $plugin->getId() . ')';
                    }
                }
                if ($plugin->getHasDependency() == 1) {
                    $dep = $plugin->dependancy_info();
                    if (isset($dep['state']) && $dep['state'] == 'nok') {
                        $h['dependances'][] = $plugin->getName() . ' (' . $plugin->getId() . ')';
                    }
                }
            } catch (Throwable $e) {
                log::add('ollamaAgent', 'debug', '[Santé] Plugin ' . $plugin->getId() . ' : ' . $e->getMessage());
            }
        }

        // Comparaison avec le passage précédent
        $current = [];
        foreach ($h['categories'] as $cat => $c) {
            foreach ($c['hs'] as $e) {
                $current['eq' . $e['id']] = $e['name'];
            }
        }
        foreach ($h['serveurs']['hs'] as $s) {
            $current['srv_' . $s['name']] = 'Serveur ' . $s['name'];
        }
        foreach ($h['demons'] as $d) {
            $current['dem_' . $d] = 'Démon ' . $d;
        }
        $prev = self::configArray('health_prev');
        if ($prev === null) {
            // tout premier contrôle : ce qui est déjà en panne n'est pas « nouveau »
            log::add('ollamaAgent', 'info', '[Santé] Premier contrôle : ' . count($current) . ' problème(s) déjà présent(s), pris comme point de départ.');
            $prev = $current;
        }
        $h['nouveaux'] = array_values(array_diff_key($current, $prev));
        $h['revenus'] = array_values(array_diff_key($prev, $current));
        config::save('health_prev', json_encode($current, JSON_UNESCAPED_UNICODE), 'ollamaAgent');
        return $h;
    }

    public static function systemInfo() {
        $s = [];
        try {
            $s['jeedom'] = jeedom::version();
        } catch (Throwable $e) {
        }
        $total = @disk_total_space('/');
        $free = @disk_free_space('/');
        if ($total > 0) {
            $s['disque'] = round(100 - $free * 100 / $total) . ' % utilisé (' . round($free / 1073741824, 1) . ' Go libres)';
        }
        $load = function_exists('sys_getloadavg') ? sys_getloadavg() : false;
        if (is_array($load)) {
            $s['charge'] = implode(' / ', array_map(function ($v) {
                return round($v, 2);
            }, $load));
        }
        $mem = @file_get_contents('/proc/meminfo');
        if ($mem && preg_match('/MemTotal:\s+(\d+)/', $mem, $t) && preg_match('/MemAvailable:\s+(\d+)/', $mem, $a)) {
            $s['memoire'] = round(100 - $a[1] * 100 / $t[1]) . ' % utilisée';
        }
        $up = @file_get_contents('/proc/uptime');
        if ($up) {
            $s['uptime'] = round(((float)$up) / 86400, 1) . ' jours';
        }
        return $s;
    }

    /** État en cache (moins de 5 min) ou recalculé */
    public static function getHealth($maxAge = 300) {
        $cached = json_decode((string)cache::byKey('ollamaAgent::health')->getValue(''), true);
        if (is_array($cached) && isset($cached['date']) && (time() - strtotime($cached['date'])) < $maxAge) {
            return $cached;
        }
        return self::refreshHealth();
    }

    /** Recalcule et met à jour les commandes des agents qui ont la surveillance */
    public static function refreshHealth() {
        $h = self::computeHealth();
        cache::set('ollamaAgent::health', json_encode($h, JSON_UNESCAPED_UNICODE));

        $hsNames = [];
        $totalHs = 0;
        foreach ($h['categories'] as $cat => $c) {
            $totalHs += count($c['hs']);
            foreach ($c['hs'] as $e) {
                $hsNames[] = $e['name'];
            }
        }
        foreach ($h['serveurs']['hs'] as $s) {
            $hsNames[] = 'Serveur ' . $s['name'];
        }
        foreach ($h['demons'] as $d) {
            $hsNames[] = 'Démon ' . $d;
        }
        $probleme = ($totalHs + count($h['serveurs']['hs']) + count($h['demons'])) > 0 ? 1 : 0;

        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if (!$eq->hasFeature('health')) {
                continue;
            }
            $eq->checkAndUpdateCmd('sante_resume', self::healthSummary($h));
            $eq->checkAndUpdateCmd('sante_liste', empty($hsNames) ? 'Aucun' : implode(', ', $hsNames));
            $eq->checkAndUpdateCmd('sante_nouveaux', implode(', ', $h['nouveaux']));
            $eq->checkAndUpdateCmd('sante_revenus', implode(', ', $h['revenus']));
            $eq->checkAndUpdateCmd('sante_probleme', $probleme);
            foreach (array_keys(self::CAT_LABELS) as $cat) {
                $eq->checkAndUpdateCmd('sante_hs_' . $cat, count($h['categories'][$cat]['hs']));
            }
            $eq->checkAndUpdateCmd('sante_hs_serveurs', count($h['serveurs']['hs']));
            $eq->checkAndUpdateCmd('sante_demons_ko', count($h['demons']));
            $eq->checkAndUpdateCmd('sante_piles', count($h['piles']));
        }
        if (!empty($h['nouveaux'])) {
            log::add('ollamaAgent', 'warning', '[Santé] Nouveaux hors ligne : ' . implode(', ', $h['nouveaux']));
        }
        return $h;
    }

    public static function healthSummary($h) {
        $parts = [];
        foreach (self::CAT_LABELS as $cat => $label) {
            $c = $h['categories'][$cat];
            if ($c['total'] > 0 && ($cat != 'autres' || count($c['hs']) > 0)) {
                $parts[] = $label . ' ' . count($c['hs']) . '/' . $c['total'] . ' HS';
            }
        }
        if ($h['serveurs']['total'] > 0) {
            $parts[] = 'Serveurs ' . count($h['serveurs']['hs']) . '/' . $h['serveurs']['total'] . ' HS';
        }
        $parts[] = 'Démons KO ' . count($h['demons']);
        $parts[] = 'Piles faibles ' . count($h['piles']);
        return implode(' · ', $parts);
    }

    /** Texte lisible de l'état (pour l'IA ou l'affichage) */
    public static function healthText($h, $detailed = true, $unused = false) {
        $l = ['État de Jeedom au ' . date('d/m/Y H:i', strtotime($h['date'])) . ' : ' . self::healthSummary($h)];
        $max = $detailed ? 40 : 10;
        foreach (self::CAT_LABELS as $cat => $label) {
            $c = $h['categories'][$cat];
            if (count($c['hs']) == 0) {
                continue;
            }
            $l[] = $label . ' hors ligne (' . count($c['hs']) . ') :';
            foreach (array_slice($c['hs'], 0, $max) as $e) {
                $l[] = '  - ' . $e['name'] . ' [' . $e['type'] . '] : ' . $e['reason'] . ', dernière communication ' . $e['last'];
            }
        }
        if (!empty($h['serveurs']['hs'])) {
            $l[] = 'Serveurs hors service :';
            foreach ($h['serveurs']['hs'] as $s) {
                $l[] = '  - ' . $s['name'] . ' : ' . $s['reason'];
            }
        }
        if (!empty($h['demons'])) {
            $l[] = 'Démons arrêtés : ' . implode(', ', $h['demons']);
        }
        if (!empty($h['dependances'])) {
            $l[] = 'Dépendances à réinstaller : ' . implode(', ', $h['dependances']);
        }
        if (!empty($h['piles'])) {
            $l[] = 'Piles faibles :';
            foreach (array_slice($h['piles'], 0, $max) as $p) {
                $l[] = '  - ' . $p['name'] . ' : ' . $p['level'] . ' %';
            }
        }
        if (!empty($h['verification'])) {
            $l[] = 'Sans réponse à ce contrôle, en vérification (pas encore hors ligne) : ' . implode(', ', $h['verification']);
        }
        if (!empty($h['nouveaux'])) {
            $l[] = 'Nouveaux problèmes depuis le dernier contrôle : ' . implode(', ', $h['nouveaux']);
        }
        if (!empty($h['revenus'])) {
            $l[] = 'Revenus en ligne depuis le dernier contrôle : ' . implode(', ', $h['revenus']);
        }
        if ($detailed && !empty($h['systeme'])) {
            $s = [];
            foreach ($h['systeme'] as $k => $v) {
                $s[] = $k . ' : ' . $v;
            }
            $l[] = 'Système : ' . implode(' · ', $s);
        }
        if (!$h['ping']) {
            $l[] = '(Ping des équipements IP désactivé ou indisponible)';
        }
        return implode("\n", $l);
    }
}
