<?php
try {
    require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
    include_file('core', 'authentification', 'php');
    require_once dirname(__FILE__) . '/../class/ollamaAgent.class.php';

    if (!isConnect('admin')) {
        throw new Exception(__('401 - Accès non autorisé', __FILE__));
    }

    ajax::init();

    if (init('action') == 'curveDelete') {
        // oublier la courbe apprise d'un programme (et son kWh appris)
        $mid = (int)init('machine');
        $prog = (string)init('prog');
        $all = ollamaAgent::cfgJson('en_curves_' . $mid, '{}') ?: [];
        unset($all[$prog]);
        config::save('en_curves_' . $mid, json_encode($all, JSON_UNESCAPED_UNICODE), 'ollamaAgent');
        $learn = ollamaAgent::cfgJson('en_learn_' . $mid, '{}') ?: [];
        unset($learn[$prog]);
        config::save('en_learn_' . $mid, json_encode($learn, JSON_UNESCAPED_UNICODE), 'ollamaAgent');
        log::add('ollamaAgent', 'info', '[Courbes] Courbe oubliée : machine ' . $mid . ' « ' . $prog . ' »');
        ajax::success(true);
    }

    if (init('action') == 'homeState') {
        // état de la maison ; « normal » ramène la maison en Normal
        if (init('set') === 'normal') {
            $txt = ollamaAgent::homeSet('normal', null, 'la page du plugin');
            if ($txt !== '') {
                ollamaAgent::homeTell($txt);
            }
        }
        ajax::success(['texte' => ollamaAgent::homeText(), 'etat' => ollamaAgent::homeMode()['etat']]);
    }

    if (init('action') == 'testConnection') {
        $url = init('url');
        if (empty($url)) {
            $url = config::byKey('ollama_url', 'ollamaAgent', 'http://127.0.0.1:11434');
        }
        $url = rtrim($url, '/');

        log::add('ollamaAgent', 'debug', 'Test de connexion vers ' . $url . '/api/tags');

        $ch = curl_init($url . '/api/tags');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            log::add('ollamaAgent', 'error', 'Test connexion échoué : ' . $curlError);
            ajax::error('Erreur de connexion : ' . $curlError);
        }
        if ($httpCode !== 200) {
            log::add('ollamaAgent', 'error', 'Test connexion code HTTP ' . $httpCode);
            ajax::error('Ollama a répondu avec le code HTTP ' . $httpCode);
        }

        $data = json_decode($response, true);
        $models = [];
        if (isset($data['models']) && is_array($data['models'])) {
            foreach ($data['models'] as $m) {
                $models[] = $m['name'];
            }
        }
        $modelsList = empty($models) ? 'Aucun modèle installé' : implode(', ', $models);
        log::add('ollamaAgent', 'info', 'Test connexion OK. Modèles : ' . $modelsList);
        ajax::success('Connexion réussie ! Modèles disponibles : <b>' . htmlspecialchars($modelsList) . '</b>');
    }

    if (init('action') == 'stopAll') {
        ajax::success(ollamaAgent::stopAll());
    }

    if (init('action') == 'unloadAll') {
        $m = ollamaAgent::unloadAll();
        ajax::success('Modèles déchargés : ' . (empty($m) ? 'aucun (rien n\'était chargé)' : implode(', ', $m)) . '.');
    }

    if (init('action') == 'claudeLoginStart') {
        ajax::success(['url' => ollamaAgentClaude::loginStart()]);
    }

    if (init('action') == 'claudeLoginCode') {
        ajax::success(ollamaAgentClaude::loginCode(init('code')));
    }

    if (init('action') == 'testClaude') {
        ajax::success(ollamaAgentClaude::test((string)init('token'), (string)init('model')));
    }

    if (init('action') == 'watchTest') {
        $eqLogic = ollamaAgent::byId(init('id'));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'ollamaAgent') {
            throw new Exception(__('Agent introuvable (sauvegarde-le d\'abord)', __FILE__));
        }
        $row = json_decode((string)init('watch'), true);
        if (!is_array($row) || !isset(ollamaAgent::WATCH_TYPES[$row['type'] ?? ''])) {
            throw new Exception('Veille inconnue');
        }
        if (!in_array($row['type'] ?? '', ['equation', 'demon'], true)) {
            $row['cmd'] = jeedom::fromHumanReadable((string)($row['cmd'] ?? ''));
        }
        $w = ollamaAgent::watchFromRow($row);
        ajax::success($eqLogic->watchTest($w));
    }

    if (init('action') == 'watchGeneric') {
        // veille : remplir avec les commandes typées (portes et fenêtres, fuites, fumée)
        ajax::success(ollamaAgent::watchGenericCmds((string)init('kind')));
    }

    if (init('action') == 'intrusionTestFrigate') {
        $eqLogic = ollamaAgent::byId(init('id'));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'ollamaAgent') {
            throw new Exception(__('Agent introuvable (sauvegarde-le d\'abord)', __FILE__));
        }
        $eqLogic->testFrigateCam((int)init('cam'));
        ajax::success();
    }

    if (init('action') == 'intrusionTestDetector') {
        $eqLogic = ollamaAgent::byId(init('id'));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'ollamaAgent') {
            throw new Exception(__('Agent introuvable (sauvegarde-le d\'abord)', __FILE__));
        }
        $raw = json_decode((string)init('det'), true);
        if (!is_array($raw) || trim((string)($raw['cmd'] ?? '')) === '') {
            throw new Exception(__('Choisis d\'abord le détecteur', __FILE__));
        }
        $raw['cmd'] = jeedom::fromHumanReadable((string)$raw['cmd']);
        $raw['caps'] = jeedom::fromHumanReadable((string)($raw['caps'] ?? ''));
        $eqLogic->testDetector($raw, init('kind') === 'bell' ? 'bell' : 'det');
        ajax::success();
    }

    if (in_array(init('action'), ['getMemory', 'saveNotes', 'clearConversation'])) {
        $eqLogic = ollamaAgent::byId(init('id'));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'ollamaAgent') {
            throw new Exception(__('Agent introuvable (sauvegarde-le d\'abord)', __FILE__));
        }
        if (init('action') == 'saveNotes') {
            $eqLogic->setNotes(init('notes'));
        } elseif (init('action') == 'clearConversation') {
            $eqLogic->clearHistory();
        }
        $lines = [];
        foreach ($eqLogic->getHistory() as $ex) {
            $lines[] = '[' . date('d/m H:i', $ex['ts']) . '] Toi : ' . $ex['user'] . "\n" . 'Agent : ' . $ex['assistant'];
        }
        ajax::success([
            'notes' => implode("\n", $eqLogic->getNotes()),
            'conversation' => empty($lines) ? 'Aucune conversation en cours.' : implode("\n\n", $lines),
        ]);
    }

    if (in_array(init('action'), ['energyVars', 'energyTestRule', 'energyRuleFromText', 'energyLearn', 'energyHabits', 'energyHabitDrop', 'energyDetect', 'energyTemplates', 'energyPreview', 'energyAdviceNow', 'energyAdviceDossier', 'energyAdviceResult'])) {
        $eqLogic = ollamaAgent::byId(init('id'));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'ollamaAgent' || !in_array($eqLogic->agentType(), ['energie', 'majordome'])) {
            throw new Exception(__('Agent Énergie ou Majordome introuvable (sauvegarde-le d\'abord)', __FILE__));
        }
        if (init('action') == 'energyVars') {
            $out = [];
            foreach ($eqLogic->ruleVars() as $k => $v) {
                $out[] = ['nom' => $k, 'valeur' => is_float($v['v']) ? round($v['v'], 2) : $v['v'], 'unite' => $v['u'], 'description' => $v['d']];
            }
            ajax::success(['vars' => $out, 'aide' => ollamaAgentRules::syntaxHelp()]);
        }
        if (in_array(init('action'), ['energyLearn', 'energyHabits', 'energyHabitDrop'])) {
            $texte = '';
            if (init('action') == 'energyLearn') {
                $texte = $eqLogic->energyLearn();
            }
            $list = init('action') == 'energyHabitDrop' ? $eqLogic->dropHabit((string)init('key'), init('ignore') == 1) : $eqLogic->habitProposals();
            foreach ($list as &$p) {
                foreach (['si', 'alors'] as $f) {
                    $p['rule'][$f] = jeedom::toHumanReadable($p['rule'][$f]);
                }
            }
            unset($p);
            $m = $eqLogic->thermalModel();
            ajax::success(['texte' => $texte, 'habitudes' => $list, 'maison' => $m['source'] == 'rien encore' ? 'Rien appris pour l\'instant.' :
                'Perte : ' . ($m['k'] !== null ? round($m['k'] * 10, 2) . ' °C/h pour 10 °C d\'écart' : '?') . ' · ' . ($m['kwh_degre'] !== null ? $m['kwh_degre'] . ' kWh pour +1 °C' : 'kWh/°C ?')
                . ' · chauffage ' . ($m['pmax'] ? round($m['pmax']) . ' W' : '?') . ' (' . $m['source'] . (isset($m['appris']['date']) ? ', appris le ' . $m['appris']['date'] : '') . ')']);
        }
        if (init('action') == 'energyAdviceNow') {
            $since = date('Y-m-d H:i:s');
            $eqLogic->adviceRequest('button');
            $n = ollamaAgent::cmdFromConfig($eqLogic->getConfiguration('notify_cmd', ''));
            ajax::success(['since' => $since, 'notify' => is_object($n) && $n->getType() == 'action' ? $n->getHumanName() : '']);
        }
        if (init('action') == 'energyAdviceResult') {
            $r = $eqLogic->getCmd('info', 'reponse');
            $s = $eqLogic->getCmd('info', 'statut');
            $date = is_object($r) ? (string)$r->getCollectDate() : '';
            $done = $date !== '' && $date >= (string)init('since');
            ajax::success(['done' => $done, 'statut' => is_object($s) ? (string)$s->execCmd() : '', 'reponse' => $done ? (string)$r->execCmd() : '']);
        }
        if (init('action') == 'energyAdviceDossier') {
            ajax::success($eqLogic->adviceDossier());
        }
        if (init('action') == 'energyPreview') {
            ajax::success($eqLogic->preview());
        }
        if (init('action') == 'energyDetect') {
            ajax::success($eqLogic->detectSetup());
        }
        if (init('action') == 'energyTemplates') {
            ajax::success($eqLogic->ruleTemplates((string)init('kind')));
        }
        if (init('action') == 'energyTestRule') {
            $rule = json_decode((string)init('rule'), true);
            ajax::success($eqLogic->testEnergyRule(is_array($rule) ? $rule : []));
        }
        ajax::success($eqLogic->ruleFromText((string)init('text')));
    }

    if (init('action') == 'listCmds') {
        $plugins = json_decode((string)init('plugins', '[]'), true);
        $ids = json_decode((string)init('ids', '[]'), true);
        ajax::success(ollamaAgent::listCmdsForUi(is_array($plugins) ? $plugins : [], is_array($ids) ? $ids : []));
    }

    if (init('action') == 'overview') {
        $eq = eqLogic::byId((int)init('id'));
        if (!is_object($eq) || $eq->getEqType_name() != 'ollamaAgent') {
            throw new Exception(__('Agent introuvable', __FILE__));
        }
        ajax::success($eq->overview());
    }

    if (init('action') == 'healthNow') {
        $health = ollamaAgent::refreshHealth();
        ajax::success(ollamaAgent::healthText($health, true, true));
    }

    throw new Exception(__('Aucune méthode correspondante à : ', __FILE__) . init('action'));
} catch (Exception $e) {
    log::add('ollamaAgent', 'error', 'Erreur AJAX : ' . $e->getMessage());
    ajax::error(displayException($e), $e->getCode());
}
