<?php
/* Fiabilité : l'agent se surveille lui-même (demande bloquée, Claude, Ollama) */

trait ollamaAgentReliability {

    /** Alerte (message Jeedom + envoi du majordome), une fois par jour et par sujet */
    public static function selfAlert($key, $text) {
        $k = 'alert_' . $key;
        if (config::byKey($k, 'ollamaAgent', '') == date('Y-m-d')) {
            return;
        }
        config::save($k, date('Y-m-d'), 'ollamaAgent');
        log::add('ollamaAgent', 'warning', '[Surveillance de l\'agent] ' . $text);
        message::add('ollamaAgent', "Majord'IA : " . $text);
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            if ($eq->agentType() != 'majordome') {
                continue;
            }
            $cmd = self::cmdFromConfig($eq->getConfiguration('notify_cmd', ''));
            if (is_object($cmd) && $cmd->getType() == 'action') {
                try {
                    $cmd->execCmd(['message' => "Majord'IA : " . $text]);
                } catch (Throwable $e) {
                }
                break;
            }
        }
    }

    /** Une demande bloquée (processus disparu) ne doit jamais laisser l'agent muet */
    public static function watchdog() {
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            $st = $eq->getCmd(null, 'statut');
            if (!is_object($st)) {
                continue;
            }
            $val = (string)$st->execCmd();
            if (!preg_match('/^(Analyse en cours|En attente|En pause|Lecture des sorties)/u', $val)) {
                continue;
            }
            $since = strtotime((string)$st->getValueDate());
            $max = max(900, 3 * (int)$eq->getConfiguration('timeout', 300));
            if (!$since || time() - $since < $max) {
                continue;
            }
            $out = [];
            exec('pgrep -f ' . escapeshellarg('worker.php ' . $eq->getId() . ' ') . ' 2>/dev/null', $out);
            if (!empty($out)) {
                continue; // la demande tourne encore
            }
            $msg = 'Erreur : la demande est restée bloquée plus de ' . round($max / 60) . ' min sans réponse, elle a été abandonnée.';
            $eq->checkAndUpdateCmd('reponse', $msg);
            $eq->checkAndUpdateCmd('statut', 'Erreur');
            self::selfAlert('bloque_' . $eq->getId(), 'agent ' . $eq->getName() . ' bloqué, demande abandonnée.');
        }
    }

    /** Contrôles toutes les heures : Claude (jeton, erreurs) et Ollama (joignable) */
    public static function selfCheck() {
        if ((int)date('i') >= 5) {
            return;
        }
        $useClaude = false;
        $useOllama = false;
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            $e = (string)$eq->getConfiguration('engine', 'ollama');
            if ($e == 'claude' || $e == 'auto') {
                $useClaude = true;
            }
            if ($e != 'claude' || in_array($eq->agentType(), ['vision', 'surveillance'], true) || ollamaAgentClaude::fallbackToOllama()) {
                $useOllama = true;
            }
        }
        if ($useClaude) {
            if (!ollamaAgentClaude::installed()) {
                self::selfAlert('claude_install', 'Claude Code n\'est pas installé : relance les dépendances du plugin.');
            } elseif (ollamaAgentClaude::token() === '') {
                self::selfAlert('claude_token', 'pas de jeton Claude : clique sur « Connecter mon abonnement Claude » dans la configuration.');
            }
            $d = (string)config::byKey('claude_token_date', 'ollamaAgent', '');
            if ($d !== '' && time() - strtotime($d) > 330 * 86400) {
                self::selfAlert('claude_expire', 'le jeton Claude a été créé le ' . date('d/m/Y', strtotime($d)) . ' et expire bientôt (1 an) : reconnecte ton abonnement.');
            }
            if ((int)config::byKey('claude_fail_count', 'ollamaAgent', 0) >= 3) {
                self::selfAlert('claude_erreurs', 'Claude échoue depuis plusieurs demandes (dernière erreur ' . config::byKey('claude_last_error', 'ollamaAgent', '?') . ').');
            }
        }
        if ($useOllama) {
            $n = self::loadedModels() === null ? (int)config::byKey('ollama_down', 'ollamaAgent', 0) + 1 : 0;
            config::save('ollama_down', $n, 'ollamaAgent');
            if ($n >= 2) {
                self::selfAlert('ollama', 'Ollama ne répond plus (' . config::byKey('ollama_url', 'ollamaAgent', '') . ') depuis au moins 1 h.');
            }
        }
    }
}
