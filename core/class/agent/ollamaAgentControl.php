<?php
/* Priorité de la vision, verrous et bouton « Arrêter » */

trait ollamaAgentControl {

    /** config::save seulement si la valeur change (les passages des règles écrivaient en base à chaque fois) */
    public static function cfgSave($key, $value) {
        $cur = config::byKey($key, 'ollamaAgent', '');
        if ((is_array($cur) ? json_encode($cur) : (string)$cur) === (is_array($value) ? json_encode($value) : (string)$value)) {
            return;
        }
        config::save($key, $value, 'ollamaAgent');
    }

    /**
     * Valeur JSON gardée dans la configuration du plugin. Jeedom décode lui-même le JSON à la lecture (config::byKey
     * rend un tableau) : sans ça, l'état relu était perdu à chaque passage (veilles répétées chaque minute…).
     */
    public static function cfgJson($key, $default = '') {
        // lu frais en base : le démon tourne longtemps et le cache de Jeedom garderait une valeur écrite par un autre processus
        // (« chauffage programmé » ajouté par un message, présence, état de la maison…)
        $v = config::byKey($key, 'ollamaAgent', $default, true);
        if (is_array($v)) {
            return $v;
        }
        return json_decode((string)$v, true);
    }

    public static function tmpDir() {
        $dir = sys_get_temp_dir();
        try {
            if (method_exists('jeedom', 'getTmpFolder')) {
                $dir = jeedom::getTmpFolder('ollamaAgent');
            }
        } catch (Throwable $e) {
        }
        return rtrim($dir, '/');
    }

    /** Une seule demande à la fois par agent : la suivante attend et voit l'échange précédent */
    private function lockFile() {
        return self::tmpDir() . '/agent_' . $this->getId() . '.lock';
    }

    public function isPriority() {
        return $this->agentType() == 'vision' || $this->getConfiguration('priority', 0) == 1;
    }

    /** Un agent prioritaire est-il en train de travailler ? (marqueurs de plus de 5 min ignorés) */
    /* Bouton « Arrêter les demandes en cours » : les demandes commencées avant l'appui s'arrêtent */
    public static function stopFile() {
        return self::tmpDir() . '/stop.flag';
    }

    public static function stopRequested($since) {
        $f = self::stopFile();
        if (!is_file($f)) {
            return false;
        }
        return (float)trim((string)@file_get_contents($f)) >= (float)$since;
    }

    /** Arrête tout : demandes Ollama et Claude en cours (agents et autres plugins), modèles déchargés */
    public static function stopAll() {
        @file_put_contents(self::stopFile(), (string)microtime(true));
        $killed = 0;
        foreach (['plugins/ollamaAgent/core/php/worker.php', 'ollamaAgent/data/claude/home/.local'] as $pattern) {
            $out = [];
            exec('pgrep -f ' . escapeshellarg($pattern) . ' 2>/dev/null', $out);
            foreach ($out as $pid) {
                $pid = (int)$pid;
                if ($pid > 1 && $pid != getmypid()) {
                    if (function_exists('posix_kill')) {
                        @posix_kill($pid, 9);
                    } else {
                        exec('kill -9 ' . $pid . ' 2>/dev/null');
                    }
                    $killed++;
                }
            }
        }
        foreach (glob(self::tmpDir() . '/priority_*.flag') ?: [] as $f) {
            @unlink($f);
        }
        sleep(1); // laisse les demandes des autres plugins (repas…) voir l'arrêt et couper Ollama
        try {
            $unloaded = self::unloadAll();
        } catch (Exception $e) {
            $unloaded = ['(Ollama injoignable)'];
        }
        foreach (eqLogic::byType('ollamaAgent') as $eq) {
            $eq->checkAndUpdateCmd('statut', 'Arrêté');
        }
        log::add('ollamaAgent', 'info', '[Arrêt] Bouton Arrêter : ' . $killed . ' processus arrêté(s), modèles déchargés : ' . (empty($unloaded) ? 'aucun' : implode(', ', $unloaded)));
        return 'Demandes arrêtées (' . $killed . ' processus). Modèles déchargés : ' . (empty($unloaded) ? 'aucun' : implode(', ', $unloaded)) . '.';
    }

    public static function priorityActive() {
        foreach (glob(self::tmpDir() . '/priority_*.flag') ?: [] as $f) {
            $mt = @filemtime($f);
            if ($mt !== false && time() - $mt < 300) {
                return true;
            }
            @unlink($f);
        }
        return false;
    }

    /** Attend la fin des agents prioritaires (5 min max) */
    public static function waitPriority($max = 300) {
        $start = time();
        while (self::priorityActive() && time() - $start < $max) {
            usleep(300000);
        }
    }

    /** Les demandes de cet agent peuvent-elles être coupées par un agent prioritaire ? */
    private function interruptible() {
        return !$this->isPriority() && $this->getConfiguration('cpu_only', 0) != 1;
    }
}
