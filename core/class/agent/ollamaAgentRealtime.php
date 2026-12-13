<?php
/* Temps réel : le démon écoute les changements de Jeedom (event::changes) et réévalue les règles
 * d'un agent Énergie ou Majordome dans les secondes qui suivent, quand une info importante bouge
 * (commandes de ses réglages et de ses conditions). Le passage des 5 minutes reste en secours. */

trait ollamaAgentRealtime {

    /** Commandes info à écouter pour cet agent */
    public function realtimeWatch() {
        if ($this->agentType() == 'surveillance') {
            return $this->watchCmdIds();
        }
        $ids = [];
        $add = function ($text) use (&$ids) {
            preg_match_all('/#(\d+)#/', (string)$text, $m);
            foreach ($m[1] as $id) {
                $ids[(int)$id] = 1;
            }
            preg_match_all('/#(\[[^#]+\])#/', (string)$text, $m);
            foreach ($m[0] as $ref) {
                $c = self::cmdFromConfig($ref);
                if (is_object($c)) {
                    $ids[(int)$c->getId()] = 1;
                }
            }
        };
        foreach ((array)$this->getConfiguration() as $k => $v) {
            // pas Solcast (prévision horaire) ni les commandes action des anciens réglages
            if (strpos((string)$k, 'en_') === 0 && is_string($v) && !in_array($k, ['en_rules', 'en_lights_keep', 'en_batt_off_cmd', 'en_batt_on_cmd', 'en_ev_start', 'en_ev_stop', 'en_ev_current', 'en_heat_cmd', 'en_heat_guard'], true)) {
                $add($v);
            }
        }
        foreach ($this->allRules() as $r) {
            if ($r['on']) {
                $add($r['si']);
            }
        }
        if ($this->agentType() == 'energie') {
            foreach (self::honMachines() as $eq) {
                $c = $eq->getCmd('info', 'remoteCtrValid');
                if (is_object($c)) {
                    $ids[(int)$c->getId()] = 1;
                }
            }
        }
        // seulement des commandes info, et pas celles publiées par Majord'IA lui-même : chaque passage
        // les met à jour, ce qui relançait un passage 20 s plus tard, sans fin
        return array_values(array_filter(array_keys($ids), function ($id) {
            $c = cmd::byId($id);
            if (!is_object($c) || $c->getType() != 'info') {
                return false;
            }
            $eq = $c->getEqLogic();
            return !(is_object($eq) && $eq->getEqType_name() == 'ollamaAgent');
        }));
    }

    /** [cmdId => [agentId, …]] pour les agents Énergie et Majordome actifs */
    public static function realtimeMap() {
        $map = [];
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if (!in_array($eq->agentType(), ['energie', 'majordome', 'surveillance'], true)) {
                continue;
            }
            foreach ($eq->realtimeWatch() as $id) {
                $map[$id][] = (int)$eq->getId();
            }
        }
        return $map;
    }

    /**
     * Calcul pur : à partir des évènements Jeedom, quels agents réévaluer maintenant.
     * $state = ['dirty' => [agentId => 1], 'last' => [agentId => ts]] (gardé entre deux appels)
     * $delays = [agentId => secondes minimum entre deux passages]
     * $period : passage régulier même sans changement (règles qui dépendent de l'heure, « depuis N min »), pour $agents
     */
    public static function realtimeDispatch($events, $map, &$state, $now, $delays = [], $period = 0, $agents = []) {
        if ($period > 0) {
            foreach ($agents as $agent) {
                if ($now - ($state['last'][$agent] ?? 0) >= $period) {
                    $state['dirty'][$agent] = 1;
                }
            }
        }
        foreach ((array)$events as $ev) {
            if (($ev['name'] ?? '') !== 'cmd::update') {
                continue;
            }
            $id = (int)($ev['option']['cmd_id'] ?? 0);
            foreach ($map[$id] ?? [] as $agent) {
                $state['dirty'][$agent] = 1;
            }
        }
        $due = [];
        foreach (array_keys($state['dirty'] ?? []) as $agent) {
            $delay = $delays[$agent] ?? 20;
            if ($now - ($state['last'][$agent] ?? 0) >= $delay) {
                $due[] = $agent;
                $state['last'][$agent] = $now;
                unset($state['dirty'][$agent]);
            }
        }
        return $due;
    }

    /** Le démon tourne et répond (battement de moins de 2 minutes) */
    public static function deamonAlive() {
        return self::deamon_info()['state'] == 'ok' && time() - (int)config::byKey('deamon_beat', 'ollamaAgent', 0) < 120;
    }

    /** Un seul passage à la fois par agent (démon et cron) : true si on peut y aller */
    public function tickLock() {
        $k = 'en_tick_' . $this->getId();
        $t = (int)config::byKey($k, 'ollamaAgent', 0);
        if ($t > 0 && time() - $t < 120) {
            return false;
        }
        config::save($k, time(), 'ollamaAgent');
        return true;
    }

    public function tickUnlock() {
        config::remove('en_tick_' . $this->getId(), 'ollamaAgent');
    }
}
