<?php
/* Questions : l'agent demande avant d'agir (« Je propose… »), la réponse arrive par la messagerie :
 * oui, non, ou une heure (« 18h ») pour le faire plus tard. Une question en attente par agent. */

trait ollamaAgentQuestions {

    private function questionKey() {
        return 'question_' . $this->getId();
    }

    /** Pose une question (le texte part avec la réponse de l'agent) ; $actions = actions mises de côté */
    public function askQuestion($text, $actions, $onNo = []) {
        $minutes = max(5, (int)$this->getConfiguration('question_timeout', 120));
        $q = ['text' => $text, 'actions' => array_values($actions), 'on_no' => array_values($onNo), 'created' => time(), 'expires' => time() + $minutes * 60, 'run_at' => 0];
        config::save($this->questionKey(), json_encode($q, JSON_UNESCAPED_UNICODE), 'ollamaAgent');
        $this->journal('Question posée (valable ' . $minutes . ' min) : ' . str_replace("\n", ' ', $text));
    }

    public function pendingQuestion() {
        $q = json_decode((string)config::byKey($this->questionKey(), 'ollamaAgent', ''), true);
        if (!is_array($q) || empty($q['actions'])) {
            return null;
        }
        if (empty($q['run_at']) && time() > (int)$q['expires']) {
            config::remove($this->questionKey(), 'ollamaAgent');
            $this->journal('Question expirée sans réponse, rien n\'a été fait : ' . str_replace("\n", ' ', $q['text']));
            return null;
        }
        return $q;
    }

    /**
     * Lit une réponse courte : ['oui'] | ['non'] | ['heure', timestamp] | null (ce n'est pas une réponse).
     */
    public static function parseAnswer($text) {
        $t = trim(mb_strtolower((string)$text));
        $t = trim(preg_replace('/[!.?…]+$/u', '', $t));
        if ($t === '' || mb_strlen($t) > 40) {
            return null;
        }
        if (preg_match('/^(?:à |a |vers )?(\d{1,2})\s*(?:h|:)\s*(\d{2})?$/u', $t, $m) && (int)$m[1] < 24) {
            $ts = mktime((int)$m[1], (int)($m[2] ?? 0), 0);
            if ($ts <= time()) {
                $ts += 86400;
            }
            return ['heure', $ts];
        }
        if (preg_match('/^(oui|ok|okay|d\'accord|daccord|vas-y|vas y|go|lance|lance-la|valide|yes|ouais|oui merci|c\'est bon|parfait)\b/u', $t)) {
            return ['oui'];
        }
        if (preg_match('/^(non|no|nan|pas maintenant|annule|stop|laisse|surtout pas|non merci)\b/u', $t)) {
            return ['non'];
        }
        return null;
    }

    /**
     * Message reçu : si c'est la réponse à une question en attente, on la traite et on renvoie le texte
     * à répondre ; sinon null (le message suit son chemin normal vers les agents).
     */
    public static function answerQuestion($text) {
        $parsed = self::parseAnswer($text);
        if ($parsed === null) {
            return null;
        }
        $best = null;
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            $q = $eq->pendingQuestion();
            if ($q !== null && empty($q['run_at']) && ($best === null || $q['created'] > $best[1]['created'])) {
                $best = [$eq, $q];
            }
        }
        if ($best === null) {
            return null;
        }
        list($eq, $q) = $best;
        if ($parsed[0] === 'non') {
            config::remove($eq->questionKey(), 'ollamaAgent');
            if (!empty($q['on_no'])) {
                $eq->journal('Réponse non.');
                return [$eq, $eq->runApprovedActions($q['on_no'])];
            }
            $eq->journal('Réponse non : rien n\'a été fait.');
            return [$eq, 'D\'accord, je ne fais rien.'];
        }
        if ($parsed[0] === 'heure') {
            $q['run_at'] = $parsed[1];
            config::save($eq->questionKey(), json_encode($q, JSON_UNESCAPED_UNICODE), 'ollamaAgent');
            $eq->journal('Réponse : à ' . date('H:i', $parsed[1]));
            return [$eq, 'D\'accord, je le ferai à ' . date('H\hi', $parsed[1]) . '.'];
        }
        config::remove($eq->questionKey(), 'ollamaAgent');
        $eq->journal('Réponse oui.');
        return [$eq, $eq->runApprovedActions($q['actions'])];
    }

    /** Exécute des actions validées (toujours revérifiées : liste cochée, sûreté) */
    public function runApprovedActions($actions) {
        $allowed = $this->getConfiguration('device_control', 0) == 1 ? $this->exposedActionIds() : [];
        $this->_actionMode = 'agir';
        $this->_autonomous = false;
        $this->_approving = true;
        $done = [];
        foreach ($actions as $a) {
            $r = $this->executeToolCall((string)($a['tool'] ?? ''), (array)($a['args'] ?? []), $allowed);
            $this->journal('Validé : ' . ($a['desc'] ?? '') . ' → ' . $r);
            $done[] = ($a['desc'] ?? '') . ' : ' . self::shortValue($r, 120);
        }
        $this->_approving = false;
        return 'C\'est fait :' . "\n- " . implode("\n- ", $done);
    }

    /** Chaque minute : actions repoussées à une heure donnée (« 18h ») */
    public static function runDueQuestions() {
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            $q = $eq->pendingQuestion();
            if ($q === null || empty($q['run_at']) || time() < (int)$q['run_at']) {
                continue;
            }
            config::remove($eq->questionKey(), 'ollamaAgent');
            $msg = $eq->runApprovedActions($q['actions']);
            $eq->checkAndUpdateCmd('reponse', $msg);
            $eq->sendToUser($msg);
        }
    }

    /** Envoie un message à l'utilisateur : commande d'envoi de l'agent, sinon la messagerie */
    public function sendToUser($msg) {
        $cmd = self::cmdFromConfig($this->getConfiguration('notify_cmd', ''));
        if (is_object($cmd) && $cmd->getType() == 'action') {
            try {
                $cmd->execCmd(['message' => $msg]);
                return;
            } catch (Throwable $e) {
                log::add('ollamaAgent', 'warning', '[Questions] Envoi : ' . $e->getMessage());
            }
        }
        if (class_exists('ollamaAgentMessaging') && ollamaAgentMessaging::enabled()) {
            ollamaAgentMessaging::sendReply($msg, '', $this->getName());
        }
    }
}
