<?php
/* Déroulement d'une demande : appel direct (autres plugins), file d'attente, choix du moteur, boucle d'outils, réponse et envoi */

trait ollamaAgentRunner {

    /**
     * Appel direct (équivalent AI Task / appel programmatique depuis un autre plugin ou scénario).
     * Supporte prompt, instruction système, modèle, image locale, format JSON structuré et options Ollama (num_ctx, think, etc.).
     */

    public static function askDirect($prompt, $customSystemPrompt = '', $model = '', $imagePath = '', $options = []) {
        if (empty($model)) {
            $model = 'qwen2.5vl:7b';
        }
        // Appel d'un autre plugin (ex. repas) pour un agent précis : on respecte son « Moteur IA »
        $caller = '';
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3) as $f) {
            if (!empty($f['class']) && $f['class'] !== __CLASS__) {
                $caller = $f['class'] . '::' . ($f['function'] ?? '?');
                break;
            }
        }
        log::add('ollamaAgent', 'info', '[askDirect] Appel' . ($caller !== '' ? ' de ' . $caller : '') . ' | agent=' . (!empty($options['agent']) ? '#' . (int)$options['agent'] : 'aucun') . ' | modèle Ollama=' . $model . ' | demande ' . round(strlen((string)$prompt) / 1024, 1) . ' Ko' . (trim((string)$imagePath) !== '' ? ' + image' : '') . (!empty($options['format']) ? ' | format JSON' : ''));
        $agent = !empty($options['agent']) ? self::byId((int)$options['agent']) : null;
        if (!empty($options['agent']) && !is_object($agent)) {
            log::add('ollamaAgent', 'warning', '[askDirect] Agent #' . (int)$options['agent'] . ' introuvable : réponse par Ollama');
        } elseif (empty($options['agent'])) {
            log::add('ollamaAgent', 'info', '[askDirect] Pas d\'agent indiqué par le plugin appelant : réponse par Ollama (le Moteur IA d\'un agent ne s\'applique pas)');
        } elseif ($agent->getIsEnable() != 1) {
            log::add('ollamaAgent', 'info', '[askDirect] Agent ' . $agent->getName() . ' désactivé : son Moteur IA s\'applique quand même');
        }
        if (is_object($agent) && $agent->getEqType_name() == 'ollamaAgent') {
            $eng = ollamaAgentClaude::engineFor($agent, $prompt, trim((string)$imagePath) !== '');
            log::add('ollamaAgent', 'info', '[askDirect] Agent ' . $agent->getName() . ' : ' . ($eng['engine'] == 'claude' ? 'Claude (' . ollamaAgentClaude::model() . ')' : 'Ollama (' . $model . ')') . ' — ' . $eng['why']);
            if ($eng['engine'] == 'claude') {
                $msgs = [];
                $sys = trim((string)$customSystemPrompt);
                if ($sys === '') {
                    $sys = trim((string)$agent->getConfiguration('system_prompt', ''));
                }
                if ($sys !== '') {
                    $msgs[] = ['role' => 'system', 'content' => ollamaAgentData::maskSecrets($sys)];
                }
                $um = ['role' => 'user', 'content' => ollamaAgentData::maskSecrets((string)$prompt)];
                if (trim((string)$imagePath) !== '' && ollamaAgentClaude::imagesAllowed()) {
                    $img = $agent->loadImage($imagePath);
                    if ($img !== null) {
                        $um['images'] = [base64_encode($img)];
                    }
                }
                $msgs[] = $um;
                $payload = ['messages' => $msgs];
                if (!empty($options['format'])) {
                    $payload['format'] = $options['format'];
                }
                $timeout = (!empty($options['timeout']) && (int)$options['timeout'] > 0) ? (int)$options['timeout'] : 300;
                $agent->checkAndUpdateCmd('moteur', 'Claude');
                $res = ollamaAgentClaude::chat($payload, $timeout);
                if ($res['ok']) {
                    $content = trim((string)$res['data']['message']['content']);
                    log::add('ollamaAgent', 'info', '[askDirect] Réponse Claude (' . mb_strlen($content) . ' caractères)');
                    return $content;
                }
                if (!empty($res['stopped']) || !ollamaAgentClaude::fallbackToOllama()) {
                    return 'Erreur Claude : ' . $res['error'];
                }
                log::add('ollamaAgent', 'warning', '[askDirect] ' . $res['error'] . ' — secours Ollama (' . $model . ')');
                $agent->checkAndUpdateCmd('moteur', 'Ollama (secours)');
            } else {
                $agent->checkAndUpdateCmd('moteur', 'Ollama');
            }
        }

        $messages = [];
        if (!empty($customSystemPrompt)) {
            $messages[] = ['role' => 'system', 'content' => $customSystemPrompt];
        }

        $userMessage = ['role' => 'user', 'content' => $prompt];
        if (!empty($imagePath)) {
            if (file_exists($imagePath)) {
                $imageData = file_get_contents($imagePath);
                if ($imageData !== false) {
                    $userMessage['images'] = [base64_encode($imageData)];
                    log::add('ollamaAgent', 'debug', '[askDirect] Image encodée en Base64 : ' . $imagePath . ' (' . strlen($imageData) . ' octets)');
                } else {
                    log::add('ollamaAgent', 'error', '[askDirect] Impossible de lire le fichier image : ' . $imagePath);
                }
            } else {
                log::add('ollamaAgent', 'warning', '[askDirect] Fichier image introuvable : ' . $imagePath);
            }
        }
        $messages[] = $userMessage;

        $payload = [
            'model' => $model,
            'messages' => $messages,
            'stream' => false
        ];
        if (!empty($options['format'])) {
            $payload['format'] = $options['format'];
        }
        if (isset($options['think']) && $options['think'] !== '') {
            $payload['think'] = (bool)$options['think'];
        }
        if (!empty($options['num_ctx']) && (int)$options['num_ctx'] > 0) {
            $payload['options'] = ['num_ctx' => (int)$options['num_ctx']];
        }
        $timeout = (!empty($options['timeout']) && (int)$options['timeout'] > 0) ? (int)$options['timeout'] : 300;

        log::add('ollamaAgent', 'info', '[askDirect] Envoi à Ollama (' . $model . ')');
        $res = self::chatOllama($payload, $timeout);
        if (!$res['ok']) {
            log::add('ollamaAgent', 'warning', '[askDirect] ' . $res['error']);
            return $res['error'];
        }
        if (!isset($res['data']['message']['content'])) {
            return "Aucune réponse reçue d'Ollama.";
        }
        $content = trim($res['data']['message']['content']);
        log::add('ollamaAgent', 'info', '[askDirect] Réponse générée (' . mb_strlen($content) . ' caractères)');
        return $content;
    }

    public function triggerAsyncRequest($prompt, $imagePath = '', $memoryPrompt = null, $context = []) {
        log::add('ollamaAgent', 'info', '[Agent ' . $this->getName() . ' #' . $this->getId() . '] Nouvelle demande reçue : ' . mb_substr($prompt, 0, 120));
        $this->checkAndUpdateCmd('statut', 'Analyse en cours...');

        $worker = dirname(__FILE__) . '/../../php/worker.php';
        $phpBin = defined('PHP_BINARY') && !empty(PHP_BINARY) ? PHP_BINARY : 'php';
        $cmd = escapeshellcmd($phpBin) . ' ' . escapeshellarg($worker) . ' ' . escapeshellarg($this->getId()) . ' ' . escapeshellarg(base64_encode($prompt)) . ' ' . escapeshellarg(base64_encode((string)$imagePath)) . ' ' . escapeshellarg(base64_encode($memoryPrompt === null ? $prompt : (string)$memoryPrompt)) . ' ' . escapeshellarg(base64_encode(json_encode(is_array($context) ? $context : []))) . ' >> ' . escapeshellarg(log::getPathToLog('ollamaAgent')) . ' 2>&1 &';

        log::add('ollamaAgent', 'debug', '[triggerAsyncRequest] Lancement commande : ' . $cmd);
        $output = [];
        $retVar = 0;
        exec($cmd, $output, $retVar);
        if ($retVar !== 0) {
            log::add('ollamaAgent', 'error', '[triggerAsyncRequest] Code retour exec non nul : ' . $retVar);
        }
    }

    /** Cocher des commandes actions suffit à autoriser l'agent à les lancer (l'ancienne case « Contrôle des équipements » n'est plus nécessaire) */
    public function canControl() {
        return $this->getConfiguration('device_control', 0) == 1 || !empty($this->exposedActionIds());
    }

    public function processOllamaRequest($prompt, $imagePath = '', $memoryPrompt = null, $context = []) {
        $this->_coverChecks = [];
        $this->_askOnly = in_array($context['source'] ?? '', ['', 'message', 'demande'], true) && self::isQuestion($prompt);
        $flag = null;
        if ($this->isPriority()) {
            // posé AVANT d'attendre le verrou : les autres agents s'arrêtent tout de suite
            $flag = self::tmpDir() . '/priority_' . $this->getId() . '_' . getmypid() . '.flag';
            @touch($flag);
        }
        $lock = @fopen($this->lockFile(), 'c');
        if ($lock) {
            flock($lock, LOCK_EX);
        }
        try {
            $this->runOllamaRequest($prompt, $imagePath, $memoryPrompt === null ? $prompt : $memoryPrompt, is_array($context) ? $context : []);
        } finally {
            if ($lock) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
            if ($flag) {
                @unlink($flag);
            }
        }
    }

    private function runOllamaRequest($prompt, $imagePath, $memoryPrompt, $context = []) {
        $this->startActionMode($context);
        $tStart = microtime(true);
        $model = $this->getConfiguration('model', 'qwen2.5vl:7b');
        if (trim($model) === '') {
            $model = 'qwen2.5vl:7b';
        }
        $systemPrompt = $this->getConfiguration('system_prompt', '');
        $deviceControl = $this->canControl() ? 1 : 0;
        $jsonFormat = $this->getConfiguration('json_format', 0);
        $disableThink = $this->getConfiguration('disable_think', 0);
        $numCtx = (int)$this->getConfiguration('num_ctx', 0);
        $timeout = (int)$this->getConfiguration('timeout', 300);
        if ($timeout <= 0) {
            $timeout = 300;
        }

        log::add('ollamaAgent', 'debug', '[processOllamaRequest] Agent=' . $this->getName() . ' | modèle=' . $model . ' | deviceControl=' . $deviceControl);

        $contextParts = [];
        if ($this->agentType() == 'majordome') {
            $contextParts[] = self::MAJORDOME_ROLE;
        }
        if (!empty($systemPrompt)) {
            $contextParts[] = $systemPrompt;
        }
        $contextParts[] = self::dateContext();
        // ne pas transformer ce qu'on lit : une prévision reste une prévision, une décision garde son heure
        $contextParts[] = "Exactitude : une prévision (« prévu », « point bas de la nuit prochaine ») n'est pas une mesure ; une décision ou un message passés gardent leur heure exacte (« hier à 17:59 », pas « cette nuit ») ; "
            . "l'état d'un appareil vient seulement de ses valeurs actuelles. Si une valeur est illisible ou absente, dis-le plutôt que de deviner. Dans ta réponse, jamais de numéro de commande (#1234#) : nomme la pièce et l'appareil.";
        $contextParts[] = "S'il te manque une information pour bien faire (quelle pièce, quels appareils, quelle heure, quelle préférence), ne devine pas : pose UNE question courte qui finit par « ? ». La réponse de l'utilisateur sera retenue dans tes notes pour la prochaine fois : vérifie d'abord tes notes et le lieu des commandes (« lieu : Maison › Étage › Chambre Papa ») avant de demander : ce qui est sous « Étage » est à l'étage, sous « Rez-de-chaussée » au RDC.";
        if (($context['source'] ?? '') !== 'schedule') {
            // répondre à la question, rien de plus : les détails seulement s'ils sont demandés
            $contextParts[] = "Réponds seulement à la question posée, en une ou deux phrases. N'ajoute pas ce qui n'est pas demandé (détails, explications, conseils, propositions). "
                . "Les détails seulement si on te les demande (« comment », « pourquoi », « détaille », « la recette »)."
                . ($this->agentType() == 'repas' ? " Repas : « c'est quoi ce soir ? » → le nom du plat seulement ; la recette, les quantités ou la liste de courses seulement si on les demande." : '');
        }
        if (($context['source'] ?? '') === 'schedule') {
            $contextParts[] = "Demande programmée : fais ce qui est prévu. Ne donne que des faits précis et utiles maintenant (une heure, un nom, une action à faire) ; "
                . "pas de généralités (« à surveiller », « rien de spécial »), pas de cause inventée, rien que l'utilisateur sait déjà. "
                . "S'il n'y a rien de concret à dire, réponds exactement « RIEN » : aucun message ne sera envoyé.";
        }
        if ($this->agentType() == 'majordome') {
            $contextParts[] = "\n" . $this->homeHelp();
        }
        if ($this->agentType() == 'majordome') {
            $dg = $this->agentsDigest();
            if ($dg !== '') {
                $contextParts[] = "\n--- LES AUTRES AGENTS (leurs derniers résultats) ---\n" . $dg;
            }
        }
        if (!empty($this->allowedPlugins()) || $this->isFullRead() || !empty($this->exposedInfoIds())) {
            $contextParts[] = 'Outils : pour plusieurs commandes, mets tous les IDs dans un seul appel (ids). « Depuis quand » → duree_etat.' . ($this->hasFeature('history') ? ' Une période (hier, cette semaine, ce mois) → lire_historique avec du/au, et regroupement par jour pour comparer les jours.' : '');
        }
        $outputFields = $this->parseOutputs();
        if (!empty($outputFields)) {
            $contextParts[] = $this->outputsContext($outputFields);
        }
        if ($this->memoryEnabled()) {
            $nc = $this->notesContext();
            if ($nc !== '') {
                $contextParts[] = $nc;
            }
        }

        $selectedInfoIds = $this->exposedInfoIds();
        if (!empty($selectedInfoIds)) {
            $contextParts[] = "\n--- ÉTAT ACTUEL DES ÉQUIPEMENTS JEEDOM ---";
            $seen = [];
            foreach ($selectedInfoIds as $id) {
                $cmd = cmd::byId(trim($id));
                if (is_object($cmd) && $cmd->getType() == 'info') {
                    $why = ollamaAgentData::unusableReason($cmd);
                    $contextParts[] = self::cmdLine($cmd) . ($why !== null ? ' [' . $why . ', valeur peut-être périmée]' : '');
                    $cl = self::eqCommentLine($cmd->getEqLogic(), $seen);
                    if ($cl !== null) {
                        $contextParts[] = $cl;
                    }
                }
            }
        }

        $injected = false;
        if ($this->getConfiguration('inject_plugins', 0) == 1) {
            $ctx = $this->injectedContext();
            if ($ctx !== '') {
                $contextParts[] = "\n--- ÉTAT DES PLUGINS ---\n" . $ctx;
            }
            $injected = true;
        }

        $selectedActionIds = $deviceControl == 1 ? $this->exposedActionIds() : [];

        $tools = $this->buildReadTools();
        if ($deviceControl == 1) {
            $tools = array_merge($tools, $this->buildActionTools($selectedActionIds));
        }

        $messages = [['role' => 'system', 'content' => ollamaAgentData::maskSecrets(implode("\n", $contextParts))]];
        $hist = [];
        if ($this->memoryEnabled()) {
            $hist = $this->getHistory();
            foreach ($hist as $ex) {
                // l'heure de chaque échange : « dans 5 min » dit à 16h03 était juste, ce n'est pas à corriger à 16h21
                $messages[] = ['role' => 'user', 'content' => '[' . date('H:i', (int)$ex['ts']) . '] ' . (string)$ex['user']];
                $messages[] = ['role' => 'assistant', 'content' => (string)$ex['assistant']];
            }
            if (!empty($hist)) {
                $messages[0]['content'] .= "\nLes messages précédents portent leur heure entre crochets. Tes réponses passées étaient justes à leur heure : ne les corrige pas parce que l'heure a avancé (ex. « dans 5 min » dit à 16:03 = 16:08).";
            }
        }
        $userMessage = ['role' => 'user', 'content' => (!empty($hist) ? '[' . date('H:i') . '] ' : '') . $prompt];
        $imageFile = '';
        if (trim((string)$imagePath) === '' && $this->agentType() == 'vision') {
            $imagePath = $this->getConfiguration('image_source', '');
        }
        if (trim((string)$imagePath) !== '') {
            $imageData = $this->loadImage($imagePath);
            if ($imageData !== null) {
                $userMessage['images'] = [base64_encode($imageData)];
                $imageFile = self::tmpDir() . '/image_' . $this->getId() . '.jpg';
                @file_put_contents($imageFile, $imageData);
            } elseif ($this->agentType() == 'vision') {
                $this->finishRequest('Erreur : image introuvable ou illisible (' . $imagePath . ')', true, $imageFile, $tStart, $context);
                return;
            }
        }
        $messages[] = $userMessage;

        // Moteur : Claude (cloud) pour le non sensible, Ollama (local) pour les images et le sensible
        $eng = ollamaAgentClaude::engineFor($this, $prompt, isset($userMessage['images']));
        $useClaude = $eng['engine'] === 'claude';
        log::add('ollamaAgent', 'info', '[Agent ' . $this->getName() . '] Moteur : ' . ($useClaude ? 'Claude (' . ollamaAgentClaude::model() . ')' : 'Ollama (' . $model . ')') . ' — ' . $eng['why']);
        $this->checkAndUpdateCmd('moteur', $useClaude ? 'Claude' : 'Ollama');
        $allTools = $tools;
        $usedFallback = false; // secours Ollama : la vision finit, est déchargée, puis rechargée à la fin
        if ($useClaude) {
            // Claude ne lit rien et n'agit sur rien : l'agent lui donne les infos, Claude répond
            $tools = [];
            $dossier = $this->claudeDossier($injected, (string)$prompt);
            $dossier .= $this->claudeActionsCatalog($selectedActionIds);
            if ($dossier !== '') {
                $messages[0]['content'] .= "\n\n--- DONNÉES FOURNIES PAR JEEDOM (tu n'as pas d'autre accès) ---\n" . ollamaAgentData::maskSecrets($dossier);
            }
            log::add('ollamaAgent', 'debug', '[Agent ' . $this->getName() . '] Dossier pour Claude : ' . round(strlen($dossier) / 1024, 1) . ' Ko');
        }

        // Boucle d'outils
        $maxTurns = (int)$this->getConfiguration('max_turns', 8);
        if ($maxTurns <= 0) {
            $maxTurns = 8;
        }
        $reply = '';
        $isError = false;
        $retriedWithoutTools = false;
        $actions = [];
        $this->_heatReply = null;
        $this->_recipeTried = false;
        $recipeRetried = false;
        $this->_mealTried = false;
        $mealRetried = false;
        $interruptible = $this->interruptible();
        $interruptions = 0;

        for ($turn = 0; $turn < $maxTurns; $turn++) {
            if (!$useClaude && $interruptible && self::priorityActive()) {
                $this->checkAndUpdateCmd('statut', 'En attente (agent prioritaire)');
                self::waitPriority();
                $this->checkAndUpdateCmd('statut', 'Analyse en cours...');
            }
            $payload = ['model' => $model, 'messages' => $messages, 'stream' => false];
            if (!empty($tools)) {
                $payload['tools'] = $tools;
            }
            if ($jsonFormat == 1) {
                $payload['format'] = 'json';
            }
            if ($disableThink == 1) {
                $payload['think'] = false;
            }
            if ($numCtx > 0) {
                $payload['options'] = ['num_ctx' => $numCtx];
            }
            if ($this->getConfiguration('cpu_only', 0) == 1) {
                $payload['options']['num_gpu'] = 0;
            }
            $keepAlive = $this->keepAliveDuring();
            if ($keepAlive !== null) {
                $payload['keep_alive'] = $keepAlive;
            }

            $ctxChars = strlen(json_encode($payload['messages'], JSON_UNESCAPED_UNICODE)) + (isset($payload['tools']) ? strlen(json_encode($payload['tools'], JSON_UNESCAPED_UNICODE)) : 0);
            $ctxTokens = (int)round($ctxChars / 3.2);
            $ctxMax = $numCtx > 0 ? $numCtx : 4096;
            if (!$useClaude && $ctxTokens > $ctxMax * 0.85) {
                log::add('ollamaAgent', 'warning', '[Agent ' . $this->getName() . '] Contexte d\'environ ' . $ctxTokens . ' tokens pour num_ctx=' . ($numCtx > 0 ? $numCtx : 'défaut Ollama (4096)') . ' : le début risque d\'être coupé. Augmente num_ctx ou réduis les plugins/infos exposés.');
            }

            if ($useClaude) {
                $res = ollamaAgentClaude::chat($payload, $timeout);
                if (ollamaAgentClaude::isFallbackError($res) && ollamaAgentClaude::fallbackToOllama()) {
                    log::add('ollamaAgent', 'warning', '[Agent ' . $this->getName() . '] ' . $res['error'] . ' — bascule sur Ollama (' . $model . ')');
                    $useClaude = false;
                    $usedFallback = true;
                    $tools = $allTools;
                    $this->checkAndUpdateCmd('moteur', 'Ollama (secours)');
                    $this->prepareFallback($model);
                    $turn--;
                    continue;
                }
            } else {
                $res = self::chatOllama($payload, $timeout, $interruptible);
            }

            if (!empty($res['interrupted']) && $interruptions < 10) {
                $interruptions++;
                $this->checkAndUpdateCmd('statut', 'En pause (agent prioritaire)');
                self::waitPriority();
                log::add('ollamaAgent', 'info', '[Agent ' . $this->getName() . '] Reprise après l\'agent prioritaire (' . $interruptions . ')');
                $this->checkAndUpdateCmd('statut', 'Analyse en cours...');
                $turn--;
                continue;
            }

            // Modèle sans support des outils (ex. qwen2.5vl) : on relance sans outils, avec l'état des plugins injecté
            if (!$res['ok'] && $res['http'] == 400 && !empty($tools) && !$retriedWithoutTools && stripos($res['raw'], 'support') !== false && stripos($res['raw'], 'tool') !== false) {
                log::add('ollamaAgent', 'warning', '[processOllamaRequest] Le modèle ' . $model . ' ne gère pas les outils : relance sans outils (lecture seule par contexte, pas d\'agenda ni d\'actions).');
                $tools = [];
                $retriedWithoutTools = true;
                if (!$injected) {
                    $ctx = $this->injectedContext();
                    if ($ctx !== '') {
                        $messages[0]['content'] .= "\n\n--- ÉTAT DES PLUGINS ---\n" . $ctx;
                    }
                    $injected = true;
                }
                $turn--;
                continue;
            }
            if (!$res['ok']) {
                $reply = $res['error'];
                $isError = true;
                break;
            }
            $data = $res['data'];
            if (!isset($data['message'])) {
                $reply = "Aucune réponse reçue d'Ollama.";
                $isError = true;
                break;
            }

            $assistantMsg = $data['message'];
            unset($assistantMsg['thinking']);
            $messages[] = $assistantMsg;

            if (!empty($assistantMsg['tool_calls']) && is_array($assistantMsg['tool_calls'])) {
                foreach ($assistantMsg['tool_calls'] as $call) {
                    $fnName = $call['function']['name'] ?? '';
                    $fnArgs = $call['function']['arguments'] ?? [];
                    if (is_string($fnArgs)) {
                        $decodedArgs = json_decode($fnArgs, true);
                        $fnArgs = is_array($decodedArgs) ? $decodedArgs : [];
                    }
                    $toolResult = ollamaAgentData::maskSecrets((string)$this->executeToolCall($fnName, $fnArgs, $selectedActionIds));
                    if (in_array($fnName, ['ajouter_agenda', 'retenir', 'oublier_note'], true) || strpos($fnName, 'exec_cmd_') === 0) {
                        $actions[] = self::shortValue($toolResult, 200);
                    }
                    $toolMsg = ['role' => 'tool', 'tool_name' => $fnName, 'content' => $toolResult];
                    if (!empty($call['id'])) {
                        $toolMsg['tool_call_id'] = (string)$call['id'];
                    }
                    $messages[] = $toolMsg;
                }
                if ($turn == $maxTurns - 1) {
                    $reply = 'Trop d\'appels d\'outils sans réponse finale (limite ' . $maxTurns . ').';
                    $isError = true;
                }
                continue;
            }

            $reply = trim($assistantMsg['content'] ?? '');
            if ($useClaude && $reply !== '') {
                list($reply, $done) = $this->runClaudeActions($reply, $selectedActionIds);
                $actions = array_merge($actions, $done);
                $failed = self::failedActions($done, empty($selectedActionIds));
                if (!empty($failed)) {
                    // la réponse a été écrite avant de faire les actions : si une action a échoué, elle dirait l'inverse de ce qui s'est passé
                    $reply = '❌ Pas fait : ' . implode(' ; ', $failed);
                } elseif (($list = preg_grep('/^🍽️/u', array_map('strval', $done))) !== []) {
                    $reply = reset($list); // plusieurs recettes : la liste à choisir, pas le texte écrit avant de chercher
                } elseif (!empty($done) && ($said = self::doneForUser($done)) !== []) {
                    $reply .= "\n(" . implode(' ; ', $said) . ')';
                }
            }
            if ($this->_heatReply !== null) {
                $reply = $this->_heatReply; // chauffage : la réponse du plugin, courte et juste, pas le texte de l'IA
            }
            // « enregistre la recette » : l'IA dit souvent « c'est enregistré » sans rien faire. On vérifie, on relance une fois,
            // puis on dit la vérité
            if ($this->agentType() == 'repas' && $this->repasEnabled() && self::asksToSaveRecipe($prompt) && !$this->_recipeTried) {
                if (!$recipeRetried && $turn < $maxTurns - 1) {
                    $recipeRetried = true;
                    log::add('ollamaAgent', 'info', '[Agent ' . $this->getName() . '] « Enregistre » demandé mais aucune recette créée : relance');
                    $messages[] = ['role' => 'assistant', 'content' => (string)($assistantMsg['content'] ?? '')];
                    $messages[] = ['role' => 'user', 'content' => "Tu n'as rien enregistré : aucune recette n'a été créée dans le carnet. "
                        . ($useClaude ? 'Écris maintenant l\'action {"faire":"recette",…} (dans un bloc ```actions) pour chaque recette dont on parle'
                            : 'Appelle maintenant l\'outil repas_creer_recette pour chaque recette dont on parle')
                        . ", avec ses ingrédients et ses étapes, puis dis seulement en une phrase ce qui a été enregistré."];
                    continue;
                }
                $reply = "❌ Je n'ai pas réussi à enregistrer la recette dans le carnet. Redis-moi laquelle (son nom), je réessaie.";
            }
            // « mets des moules jeudi soir » : l'IA répond sans mettre le plat au menu. On relance une fois, puis on dit la vérité
            if ($this->agentType() == 'repas' && $this->canSetMeals() && self::asksToPlaceMeal($prompt) && !$this->_mealTried) {
                if (!$mealRetried && $turn < $maxTurns - 1) {
                    $mealRetried = true;
                    log::add('ollamaAgent', 'info', '[Agent ' . $this->getName() . '] Repas à changer mais rien mis au menu : relance');
                    $messages[] = ['role' => 'assistant', 'content' => (string)($assistantMsg['content'] ?? '')];
                    $messages[] = ['role' => 'user', 'content' => "Rien n'a été mis au menu. Nous sommes le " . date('Y-m-d') . '. '
                        . ($useClaude ? 'Écris maintenant l\'action {"faire":"changer_repas","date":"AAAA-MM-JJ","moment":"midi|soir","recette":"…"} (dans un bloc ```actions)'
                            : 'Appelle maintenant l\'outil changer_repas')
                        . ' avec le plat ou l\'ingrédient demandé (le carnet est cherché par nom et ingrédients ; s\'il y en a plusieurs, l\'utilisateur reçoit la liste), puis dis seulement « Je regarde le carnet. ».'];
                    continue;
                }
                $reply = "❌ Je n'ai pas réussi à changer ce repas. Redis-moi le jour, midi ou soir, et le plat.";
            }
            if ($reply === '') {
                $reply = "Aucune réponse reçue d'Ollama.";
                $isError = true;
            }
            break;
        }

        if (!$isError) {
            $reply = $this->finishActionMode($reply);
        }
        if (!$isError && $this->memoryEnabled()) {
            $this->saveExchange($memoryPrompt, $reply . (empty($actions) || $useClaude ? '' : "\n(Fait : " . implode(' ; ', $actions) . ')'));
        }
        if (!$isError && !empty($outputFields)) {
            $this->checkAndUpdateCmd('statut', 'Lecture des sorties...');
            $data = $this->extractOutputs($outputFields, $prompt, $reply, $model, $timeout, $useClaude, $usedFallback);
            if (is_array($data)) {
                $this->applyOutputs($outputFields, $data);
            }
        }
        $this->finishRequest($reply, $isError, $imageFile, $tStart, $context);
        // « Décharger juste après » : une seule fois, quand toute la demande est finie
        if ($usedFallback || (!$useClaude && $this->keepAlive() === 0)) {
            self::unloadModel($model);
        }
        // cet agent a pu faire sortir un modèle permanent (ex. vision) de la carte graphique : on le recharge
        if ($this->keepAlive() !== -1) {
            self::warmPermanentModels();
        }
        log::add('ollamaAgent', 'info', '[processOllamaRequest] Commandes Réponse & Statut mises à jour (statut=' . ($isError ? 'Erreur' : 'Prêt') . ')');
    }

    private function finishRequest($reply, $isError, $imageFile, $tStart, $context = []) {
        $verdict = null;
        if ($this->agentType() == 'vision') {
            $v = self::parseVerdict($reply, $isError);
            $verdict = $v['verdict'];
            $this->_lastVerdict = [$verdict, $v['description'], (string)$reply];
        }
        if ($this->agentType() == 'vision' && empty($context['test'])) {
            // description et binaires d'abord, Verdict en dernier (déclencheur conseillé) : le scénario lit des valeurs à jour
            // (pas pendant un test : les scénarios branchés sur Intrusion ne doivent pas se déclencher)
            $this->checkAndUpdateCmd('description', $v['description']);
            $this->checkAndUpdateCmd('intrusion', $verdict == 'INTRUSION' ? 1 : 0);
            $this->checkAndUpdateCmd('fausse_alarme', $verdict == 'RAS' ? 1 : 0);
            $this->checkAndUpdateCmd('verdict', $verdict);
            log::add('ollamaAgent', 'info', '[Vision] Verdict ' . $verdict . ' : ' . $v['description']);
        }
        if (!$isError && in_array($context['source'] ?? '', ['schedule', 'event'], true) && preg_match('/^\W*RIEN\W*$/u', trim((string)$reply))) {
            // rendez-vous programmé ou réévaluation sans rien à dire : pas de message
            $this->checkAndUpdateCmd('statut', 'Prêt');
            $this->journal('Rendez-vous : rien à signaler, pas de message');
            return;
        }
        $duree = round(microtime(true) - $tStart, 1);
        $this->checkAndUpdateCmd('duree', $duree);
        $this->checkAndUpdateCmd('reponse', $reply);
        $this->checkAndUpdateCmd('statut', $isError ? 'Erreur' : 'Prêt');
        log::add('ollamaAgent', 'info', '[Agent ' . $this->getName() . '] Réponse en ' . $duree . ' s (statut=' . ($isError ? 'Erreur' : 'Prêt') . ')');
        $viaMessaging = isset($context['reply_to']);
        if ($viaMessaging) {
            $msgText = $isError ? 'Désolé, je n\'ai pas pu répondre. ' . preg_replace('/^Erreur Ollama\s*:\s*/u', '', $reply) : $reply;
            ollamaAgentMessaging::sendReply($msgText, (string)$context['reply_to'], $this->getName());
            if (!empty($this->_coverChecks)) {
                // retour d'état : on attend que tout soit bon (ouvert, fermé, allumé, éteint, à la position), dans les 2 sens ;
                // abandon si l'état d'un appareil n'a pas bougé depuis 1 min
                $checks = $this->_coverChecks;
                $this->_coverChecks = [];
                $rep = ollamaAgentData::waitStates($checks, (int)config::byKey('state_check_idle', 'ollamaAgent', 60));
                log::add('ollamaAgent', 'info', '[Retour d\'état] ' . $rep);
                ollamaAgentMessaging::sendReply($rep, (string)$context['reply_to'], $this->getName());
            }
        }
        if (!empty($context['no_notify'])) {
            return; // l'appelant (intrusion) envoie lui-même
        }
        // pas de double envoi si la commande d'envoi de l'agent est celle de la messagerie
        $notifyCmd = self::cmdFromConfig($this->getConfiguration('notify_cmd', ''));
        if (!$viaMessaging || !is_object($notifyCmd) || (string)$notifyCmd->getId() !== ollamaAgentMessaging::replyCmdId()) {
            $this->notify($reply, $isError, $verdict, $imageFile);
        }
    }

    /** Envoie la réponse à la commande de notification choisie (Telegram, Pushover, Alexa…) */
    private function notify($reply, $isError, $verdict, $imageFile) {
        $cmd = self::cmdFromConfig($this->getConfiguration('notify_cmd', ''));
        if (!is_object($cmd) || $cmd->getType() != 'action') {
            return;
        }
        if ($isError && $this->getConfiguration('notify_no_errors', 0) == 1) {
            return;
        }
        if ($verdict == 'RAS' && $this->getConfiguration('notify_ras', 0) != 1) {
            return;
        }
        $head = $this->getName() . ($verdict !== null ? ' : ' . $verdict : '');
        if ($cmd->getEqLogic()->getEqType_name() == 'jeewhatsapp') {
            // jeeWhatsapp lit le titre comme un numéro : sans titre = groupe canal, le nom de l'agent va dans le message
            $options = ['title' => '', 'message' => '[' . $head . '] ' . $reply];
        } else {
            $options = ['title' => $head, 'message' => $reply];
        }
        $withImage = $imageFile !== '' && is_file($imageFile) && $this->getConfiguration('notify_no_image', 0) != 1;
        if ($withImage && $cmd->getEqLogic()->getEqType_name() == 'jeewhatsapp' && is_object($m = $cmd->getEqLogic()->getCmd('action', 'send_media'))) {
            // jeeWhatsapp : la photo part par « Envoyer un média » (titre = chemin du fichier, message = légende)
            $cmd = $m;
            $options = ['title' => self::mediaPath($imageFile), 'message' => $options['message']];
        } elseif ($withImage) {
            $options['files'] = [$imageFile];
        }
        try {
            $cmd->execCmd($options);
            log::add('ollamaAgent', 'debug', '[Notification] Envoyée via #' . $cmd->getId() . '#');
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'warning', '[Notification] ' . $e->getMessage());
        }
    }

    /** Lignes « HH:MM;jours;demande » — jours : * (tous), 1-5 (lun→ven), 6,7 (week-end) */
    public function parseSchedules() {
        $out = [];
        foreach (preg_split('/\R/', (string)$this->getConfiguration('schedules', '')) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] == '#') {
                continue;
            }
            $p = explode(';', $line, 3);
            if (count($p) < 3 || !preg_match('/^(\d{1,2}):(\d{2})$/', trim($p[0]), $t) || trim($p[2]) === '') {
                continue;
            }
            $days = [];
            $spec = str_replace(' ', '', trim($p[1]));
            foreach (explode(',', $spec === '' ? '*' : $spec) as $part) {
                if ($part == '*') {
                    $days = range(1, 7);
                } elseif (preg_match('/^([1-7])-([1-7])$/', $part, $r)) {
                    $days = array_merge($days, range((int)$r[1], (int)$r[2]));
                } elseif (preg_match('/^[1-7]$/', $part)) {
                    $days[] = (int)$part;
                }
            }
            $out[] = ['time' => sprintf('%02d:%02d', $t[1], $t[2]), 'days' => array_values(array_unique($days)), 'prompt' => trim($p[2])];
        }
        return $out;
    }
}
