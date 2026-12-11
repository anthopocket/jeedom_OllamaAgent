<?php
/* Mémoire : conversation (en base) et notes permanentes */

trait ollamaAgentMemory {

    public function memoryEnabled() {
        if ($this->agentType() == 'vision') {
            return false; // chaque image est analysée seule
        }
        return $this->getConfiguration('memory_disable', 0) != 1;
    }

    public function memoryTurns() {
        $n = (int)$this->getConfiguration('memory_turns', 5);
        return $n > 0 ? min($n, 20) : 5;
    }

    /** Minutes sans échange avant d'oublier la conversation (0 = jamais) */
    public function memoryMinutes() {
        $v = $this->getConfiguration('memory_minutes', '');
        return ($v === '' || !is_numeric($v)) ? 30 : max(0, (int)$v);
    }

    public function notesWritable() {
        return $this->getConfiguration('notes_agent_disable', 0) != 1;
    }

    /** Table de la conversation (créée à l'installation, ou au premier usage si les fichiers ont été copiés à la main) */
    public static function ensureTable() {
        static $tableOk = false; // pas de propriété de classe (voir pingAvailable)
        if ($tableOk) {
            return;
        }
        DB::Prepare("CREATE TABLE IF NOT EXISTS `ollamaAgent_message` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `eqLogic_id` INT NOT NULL,
            `datetime` DATETIME NOT NULL,
            `user` MEDIUMTEXT NULL,
            `assistant` MEDIUMTEXT NULL,
            PRIMARY KEY (`id`),
            KEY `eqLogic_id` (`eqLogic_id`, `id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", [], DB::FETCH_TYPE_ROW);
        $tableOk = true;
    }

    /** Échanges encore valides de la conversation en cours : [['user' => …, 'assistant' => …, 'ts' => …], …] */
    public function getHistory() {
        self::ensureTable();
        $rows = DB::Prepare('SELECT `user`, `assistant`, `datetime` FROM `ollamaAgent_message` WHERE `eqLogic_id` = :id ORDER BY `id` DESC LIMIT ' . (int)$this->memoryTurns(),
            ['id' => $this->getId()], DB::FETCH_TYPE_ALL);
        if (!is_array($rows) || empty($rows)) {
            return [];
        }
        // du plus récent au plus ancien : on s'arrête au premier trou de plus de N minutes (= conversation précédente)
        $minutes = $this->memoryMinutes();
        $out = [];
        $ref = time();
        foreach ($rows as $r) {
            $ts = (int)strtotime($r['datetime']);
            if ($minutes > 0 && $ref - $ts > $minutes * 60) {
                break;
            }
            $out[] = ['user' => (string)$r['user'], 'assistant' => (string)$r['assistant'], 'ts' => $ts];
            $ref = $ts;
        }
        return array_reverse($out);
    }

    public function saveExchange($user, $assistant) {
        self::ensureTable();
        DB::Prepare('INSERT INTO `ollamaAgent_message` (`eqLogic_id`, `datetime`, `user`, `assistant`) VALUES (:id, :dt, :u, :a)', [
            'id' => $this->getId(),
            'dt' => date('Y-m-d H:i:s'),
            'u' => self::shortValue($user, 2000),
            'a' => mb_substr(trim((string)$assistant), 0, 3000),
        ], DB::FETCH_TYPE_ROW);
        // on garde les 200 derniers échanges de l'agent
        $row = DB::Prepare('SELECT `id` FROM `ollamaAgent_message` WHERE `eqLogic_id` = :id ORDER BY `id` DESC LIMIT 1 OFFSET ' . (self::KEEP_EXCHANGES - 1),
            ['id' => $this->getId()], DB::FETCH_TYPE_ROW);
        if (is_array($row) && !empty($row['id'])) {
            DB::Prepare('DELETE FROM `ollamaAgent_message` WHERE `eqLogic_id` = :id AND `id` < :min', ['id' => $this->getId(), 'min' => (int)$row['id']], DB::FETCH_TYPE_ROW);
        }
        $this->checkAndUpdateCmd('memoire_echanges', count($this->getHistory()));
    }

    /** Nouvelle conversation : les échanges en base sont effacés */
    public function clearHistory() {
        self::ensureTable();
        DB::Prepare('DELETE FROM `ollamaAgent_message` WHERE `eqLogic_id` = :id', ['id' => $this->getId()], DB::FETCH_TYPE_ROW);
        $this->checkAndUpdateCmd('memoire_echanges', 0);
        log::add('ollamaAgent', 'info', '[Mémoire] Conversation effacée pour l\'agent ' . $this->getName());
    }

    private function notesKey() {
        return 'notes_' . $this->getId();
    }

    /** Notes permanentes (une par ligne), modifiables dans la page de l'agent */
    public function getNotes() {
        $raw = (string)config::byKey($this->notesKey(), 'ollamaAgent', '');
        return array_values(array_filter(array_map('trim', preg_split('/\R/', $raw)), 'strlen'));
    }

    public function setNotes($notes) {
        if (!is_array($notes)) {
            $notes = preg_split('/\R/', (string)$notes);
        }
        $clean = [];
        foreach ($notes as $n) {
            $n = trim(preg_replace('/\s+/', ' ', (string)$n));
            if ($n !== '') {
                $clean[] = mb_substr($n, 0, self::NOTE_MAX_LEN);
            }
        }
        config::save($this->notesKey(), implode("\n", array_slice($clean, 0, self::MAX_NOTES)), 'ollamaAgent');
    }

    private function addNote($texte) {
        $texte = trim(preg_replace('/\s+/', ' ', (string)$texte));
        if ($texte === '') {
            return 'Note vide : rien retenu.';
        }
        $notes = $this->getNotes();
        foreach ($notes as $n) {
            if (mb_strtolower($n) == mb_strtolower($texte)) {
                return 'Déjà retenu.';
            }
        }
        if (count($notes) >= self::MAX_NOTES) {
            return 'Mémoire pleine (' . self::MAX_NOTES . ' notes) : demande d\'abord d\'oublier une note.';
        }
        $notes[] = $texte;
        $this->setNotes($notes);
        log::add('ollamaAgent', 'info', '[Mémoire] ' . $this->getName() . ' retient : ' . $texte);
        return 'Retenu (note ' . count($notes) . ') : ' . $texte;
    }

    private function delNote($numero) {
        $notes = $this->getNotes();
        $i = (int)$numero - 1;
        if (!isset($notes[$i])) {
            return "Note {$numero} introuvable.";
        }
        $old = $notes[$i];
        unset($notes[$i]);
        $this->setNotes(array_values($notes));
        log::add('ollamaAgent', 'info', '[Mémoire] ' . $this->getName() . ' oublie : ' . $old);
        return 'Oublié : ' . $old;
    }

    private function notesContext() {
        $notes = $this->getNotes();
        if (empty($notes)) {
            return '';
        }
        $l = ["\n--- CE QUE TU AS RETENU (notes permanentes) ---"];
        foreach ($notes as $i => $n) {
            $l[] = ($i + 1) . '. ' . $n;
        }
        return implode("\n", $l);
    }
}
