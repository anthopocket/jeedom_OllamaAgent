<?php
/* Sorties structurées : champs déclarés, extraction JSON, écriture dans les commandes */

trait ollamaAgentOutputs {

    /**
     * Lit une valeur JSON de la configuration du plugin.
     * Jeedom décode déjà lui-même le JSON enregistré : config::byKey renvoie un tableau.
     * Retourne null si la clé n'a jamais été enregistrée.
     */
    public static function configArray($key) {
        $v = config::byKey($key, 'ollamaAgent', null);
        if (is_array($v)) {
            return $v;
        }
        if ($v === null || $v === '') {
            return null;
        }
        $j = json_decode((string)$v, true);
        return is_array($j) ? $j : null;
    }

    public static function slug($txt) {
        $t = mb_strtolower(trim((string)$txt));
        $t = strtr($t, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'œ' => 'oe']);
        return trim(preg_replace('/[^a-z0-9]+/', '_', $t), '_');
    }

    /**
     * Champs déclarés, une ligne par champ : « nom;type;description »
     * type : binaire, nombre, texte, ou liste(valeur1|valeur2|…)
     */
    public function parseOutputs() {
        if ($this->agentType() == 'vision') {
            return [];
        }
        $out = [];
        foreach (preg_split('/\R/', (string)$this->getConfiguration('outputs', '')) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] == '#') {
                continue;
            }
            $p = array_map('trim', explode(';', $line, 3));
            $slug = self::slug($p[0] ?? '');
            if ($slug === '' || isset($out[$slug])) {
                continue;
            }
            $typeRaw = mb_strtolower($p[1] ?? 'texte');
            $values = [];
            if (preg_match('/^liste\s*\((.*)\)$/u', $typeRaw, $m)) {
                $type = 'liste';
                $values = array_values(array_filter(array_map('trim', explode('|', $m[1])), 'strlen'));
            } else {
                $type = isset(self::OUTPUT_TYPES[$typeRaw]) ? $typeRaw : 'texte';
            }
            $out[$slug] = ['name' => $p[0], 'type' => $type, 'values' => $values, 'description' => $p[2] ?? ''];
        }
        return array_slice($out, 0, 20, true);
    }

    /** Schéma JSON envoyé à Ollama (format) */
    public static function outputsSchema($fields) {
        $props = [];
        foreach ($fields as $slug => $f) {
            switch ($f['type']) {
                case 'binaire':
                    $props[$slug] = ['type' => ['integer', 'null'], 'enum' => [0, 1, null]];
                    break;
                case 'nombre':
                    $props[$slug] = ['type' => ['number', 'null']];
                    break;
                case 'liste':
                    $props[$slug] = ['type' => ['string', 'null'], 'enum' => array_merge($f['values'], [null])];
                    break;
                default:
                    $props[$slug] = ['type' => ['string', 'null']];
            }
            if ($f['description'] !== '') {
                $props[$slug]['description'] = $f['description'];
            }
        }
        return ['type' => 'object', 'properties' => $props, 'required' => array_keys($fields)];
    }

    /** Ligne ajoutée au contexte de l'agent pour que sa réponse contienne ces informations */
    private function outputsContext($fields) {
        $l = ["\n--- INFORMATIONS À DONNER CLAIREMENT DANS TA RÉPONSE ---"];
        foreach ($fields as $f) {
            $l[] = '- ' . $f['name'] . ($f['description'] !== '' ? ' : ' . $f['description'] : '') . ($f['type'] == 'liste' ? ' (' . implode(', ', $f['values']) . ')' : '');
        }
        return implode("\n", $l);
    }

    /** 2e demande, sans outils et au format imposé : remplit les champs à partir de la réponse */
    private function extractOutputs($fields, $prompt, $reply, $model, $timeout, $useClaude = false, &$usedFallback = false) {
        $desc = [];
        foreach ($fields as $slug => $f) {
            $t = $f['type'] == 'liste' ? 'une valeur parmi : ' . implode(', ', $f['values']) : ($f['type'] == 'binaire' ? '1 = oui, 0 = non' : $f['type']);
            $desc[] = '- ' . $slug . ' (' . $t . ')' . ($f['description'] !== '' ? ' : ' . $f['description'] : '');
        }
        $payload = [
            'model' => $model,
            'stream' => false,
            'think' => false,
            'format' => self::outputsSchema($fields),
            'messages' => [
                ['role' => 'system', 'content' => "Tu remplis des champs à partir de la réponse d'un assistant. Réponds uniquement avec l'objet JSON demandé. Si la réponse ne contient pas l'information, mets null. N'invente rien."],
                ['role' => 'user', 'content' => "Question posée :\n" . $prompt . "\n\nRéponse de l'assistant :\n" . $reply . "\n\nChamps à remplir :\n" . implode("\n", $desc)],
            ],
            'options' => ['temperature' => 0],
        ];
        if ($this->getConfiguration('cpu_only', 0) == 1) {
            $payload['options']['num_gpu'] = 0;
        }
        $keepAlive = $this->keepAliveDuring();
        if ($keepAlive !== null) {
            $payload['keep_alive'] = $keepAlive;
        }
        if ($useClaude) {
            $res = ollamaAgentClaude::chat($payload, $timeout);
            if (ollamaAgentClaude::isFallbackError($res) && ollamaAgentClaude::fallbackToOllama()) {
                $useClaude = false;
                if (!$usedFallback) {
                    $usedFallback = true;
                    $this->prepareFallback($model);
                }
            }
        }
        for ($try = 0; !$useClaude && $try < 5; $try++) {
            $res = self::chatOllama($payload, $timeout, $this->interruptible());
            if (!empty($res['interrupted'])) {
                self::waitPriority();
                continue;
            }
            break;
        }
        if (!$res['ok']) {
            log::add('ollamaAgent', 'warning', '[Sorties] ' . $res['error']);
            return null;
        }
        $content = trim((string)($res['data']['message']['content'] ?? ''));
        $content = preg_replace('/^```(?:json)?\s*|\s*```$/', '', $content);
        $data = json_decode($content, true);
        if (!is_array($data)) {
            log::add('ollamaAgent', 'warning', '[Sorties] JSON illisible : ' . mb_substr($content, 0, 300));
            return null;
        }
        return $data;
    }

    /** Écrit les valeurs dans les commandes (null = commande inchangée) */
    private function applyOutputs($fields, $data) {
        $clean = [];
        foreach ($fields as $slug => $f) {
            $v = $data[$slug] ?? null;
            if ($v === null || $v === '') {
                continue;
            }
            switch ($f['type']) {
                case 'binaire':
                    $v = (in_array($v, [1, '1', true, 'true', 'oui'], true) || $v === 1.0) ? 1 : 0;
                    break;
                case 'nombre':
                    if (!is_numeric(str_replace(',', '.', (string)$v))) {
                        continue 2;
                    }
                    $v = 0 + str_replace(',', '.', (string)$v);
                    break;
                case 'liste':
                    if (!in_array((string)$v, $f['values'], true)) {
                        continue 2;
                    }
                    break;
                default:
                    $v = self::shortValue($v, 1000);
            }
            $clean[$slug] = $v;
            $this->checkAndUpdateCmd('out_' . $slug, $v);
        }
        $this->checkAndUpdateCmd('sorties_json', json_encode($clean, JSON_UNESCAPED_UNICODE));
        log::add('ollamaAgent', 'info', '[Sorties] ' . $this->getName() . ' : ' . json_encode($clean, JSON_UNESCAPED_UNICODE));
        return $clean;
    }
}
