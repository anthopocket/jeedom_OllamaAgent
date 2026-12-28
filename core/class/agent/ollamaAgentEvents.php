<?php
/* Événements et autonomie : l'agent se réveille quand une commande change, puis observe, propose ou agit,
 * dans des limites fixées en code (nombre d'actions par heure, anti-répétition, temps de repos). */

trait ollamaAgentEvents {

    /** Mode d'action de la demande en cours : agir | proposer | observer (propriétés « _ » : jamais enregistrées en base) */
    private $_actionMode = 'agir';
    private $_pendingActions = [];
    private $_autonomous = false;
    private $_coverChecks = []; // volets commandés pendant la demande : contrôlés 1 min après
    private $_askOnly = false; // le message est une question : on répond, on n'agit pas
    private $_heatReply = null; // réponse de l'outil chauffage : elle remplace celle de l'IA
    private $_recipeTried = false; // une recette a été envoyée au carnet pendant cette demande
    private $_mealTried = false; // un plat a été mis (ou cherché) pour un repas pendant cette demande

    /* ---------- Réglages ---------- */

    /** Niveau d'autonomie pour les demandes que personne n'a tapées (événements, programmation) */
    public function autonomy() {
        $a = (string)$this->getConfiguration('autonomy', 'proposer');
        return in_array($a, ['observer', 'proposer', 'agir'], true) ? $a : 'proposer';
    }

    /**
     * Événements surveillés, une ligne par événement : commande ; condition ; consigne
     * Condition : vide (tout changement), =1, !=0, >20, <15, ou un texte (=Absent).
     */
    public function parseTriggers() {
        $out = [];
        foreach (preg_split('/\R/', (string)$this->getConfiguration('triggers', '')) as $i => $line) {
            $line = trim($line);
            if ($line === '' || $line[0] == '/' || strpos($line, '//') === 0) {
                continue;
            }
            $p = array_map('trim', explode(';', $line, 3));
            $cmd = self::cmdFromConfig($p[0]);
            if (!is_object($cmd) || $cmd->getType() != 'info') {
                continue;
            }
            $out[] = ['index' => $i, 'cmd' => $cmd, 'cond' => $p[1] ?? '', 'consigne' => $p[2] ?? ''];
        }
        return $out;
    }

    /** La valeur remplit-elle la condition ? */
    public static function conditionMet($cond, $value) {
        $cond = trim((string)$cond);
        if ($cond === '') {
            return true;
        }
        if (!preg_match('/^(!=|>=|<=|=|>|<)\s*(.*)$/u', $cond, $m)) {
            return false;
        }
        $a = trim((string)$value);
        $b = trim($m[2]);
        $num = is_numeric($a) && is_numeric($b);
        switch ($m[1]) {
            case '=':
                return $num ? (float)$a == (float)$b : mb_strtolower($a) === mb_strtolower($b);
            case '!=':
                return $num ? (float)$a != (float)$b : mb_strtolower($a) !== mb_strtolower($b);
            case '>':
                return $num && (float)$a > (float)$b;
            case '<':
                return $num && (float)$a < (float)$b;
            case '>=':
                return $num && (float)$a >= (float)$b;
            case '<=':
                return $num && (float)$a <= (float)$b;
        }
        return false;
    }

    /* ---------- Écoute des commandes (listener Jeedom) ---------- */

    /** Met l'écoute Jeedom en accord avec les événements de l'agent */
    public function syncEventListener() {
        $listener = listener::byClassAndFunction('ollamaAgent', 'onEvent', ['agent' => (int)$this->getId()]);
        $ids = [];
        if ($this->getIsEnable()) {
            foreach ($this->parseTriggers() as $t) {
                $ids[(string)$t['cmd']->getId()] = true;
            }
        }
        if (empty($ids)) {
            if (is_object($listener)) {
                $listener->remove();
            }
            return;
        }
        $want = array_map(function ($id) {
            return '#' . $id . '#';
        }, array_keys($ids));
        if (is_object($listener)) {
            $have = (array)$listener->getEvent();
            sort($have);
            $w = $want;
            sort($w);
            if ($have == $w) {
                return;
            }
        } else {
            $listener = new listener();
            $listener->setClass('ollamaAgent');
            $listener->setFunction('onEvent');
            $listener->setOption(['agent' => (int)$this->getId()]);
        }
        $listener->emptyEvent();
        foreach (array_keys($ids) as $id) {
            $listener->addEvent($id);
        }
        $listener->save();
        log::add('ollamaAgent', 'info', '[Événements] ' . $this->getName() . ' écoute ' . count($ids) . ' commande(s)');
    }

    /** Appelée par Jeedom quand une commande écoutée change */
    public static function onEvent($_option) {
        $eq = self::byId((int)($_option['agent'] ?? 0));
        if (!is_object($eq) || !$eq->getIsEnable()) {
            return;
        }
        $cmdId = (string)($_option['event_id'] ?? '');
        $value = $_option['value'] ?? null;
        foreach ($eq->parseTriggers() as $t) {
            if ((string)$t['cmd']->getId() !== $cmdId) {
                continue;
            }
            if ($value === null) {
                $value = $t['cmd']->execCmd();
            }
            if (!self::conditionMet($t['cond'], $value)) {
                continue;
            }
            $key = 'trig_' . $eq->getId() . '_' . $t['index'];
            $cool = max(0, (int)$eq->getConfiguration('trigger_cooldown', 10)) * 60;
            $last = (int)config::byKey($key, 'ollamaAgent', 0);
            $name = $t['cmd']->getHumanName();
            if (time() - $last < $cool) {
                $eq->journal('Événement ignoré (repos de ' . ($cool / 60) . ' min) : ' . $name . ' = ' . $value);
                continue;
            }
            config::save($key, time(), 'ollamaAgent');
            $eq->journal('Événement : ' . $name . ' = ' . $value . ($t['consigne'] !== '' ? ' → ' . $t['consigne'] : ''));
            $prompt = 'Événement à ' . date('H:i') . ' : ' . $name . ' vaut maintenant « ' . $value . ' ».'
                . "\n" . ($t['consigne'] !== '' ? 'Consigne : ' . $t['consigne'] : 'Regarde l\'état de la maison et fais ce qu\'il faut.')
                . "\nAgis seulement si c'est utile, puis dis en une ou deux phrases ce que tu as fait ou proposé.";
            $eq->triggerAsyncRequest($prompt, '', 'Événement : ' . $name . ' = ' . $value, ['source' => 'event']);
        }
    }

    /* ---------- Mode d'action et limites ---------- */

    /** Début de demande : agir si quelqu'un l'a tapée, sinon selon le niveau d'autonomie */
    private function startActionMode($context) {
        $source = (string)($context['source'] ?? '');
        $this->_autonomous = in_array($source, ['event', 'schedule'], true);
        $this->_actionMode = $this->_autonomous ? $this->autonomy() : 'agir';
        $this->_pendingActions = [];
    }

    private static function isActionTool($toolName) {
        return $toolName === 'ajouter_agenda' || $toolName === 'absence_repas' || $toolName === 'changer_repas' || $toolName === 'etat_maison' || $toolName === 'chauffage' || strpos($toolName, 'exec_cmd_') === 0;
    }

    /** Texte court d'une action, pour la question et le journal */
    private function describeAction($toolName, $args) {
        if ($toolName === 'chauffage') {
            return 'chauffage ' . (($args['etat'] ?? '') === 'marche' ? 'en marche' : 'arrêté');
        }
        if ($toolName === 'etat_maison') {
            return 'état de la maison : ' . ($args['etat'] ?? '?') . (!empty($args['retour']) ? ', retour ' . $args['retour'] : '');
        }
        if ($toolName === 'absence_repas') {
            return 'repas ' . ($args['moment'] ?? 'journée') . ' du ' . ($args['date'] ?? '?') . (!empty($args['annuler']) ? ' : couverts automatiques' : ' : personne ne mange à la maison');
        }
        if ($toolName === 'changer_repas') {
            return 'repas ' . ($args['moment'] ?? '?') . ' du ' . ($args['date'] ?? '?') . ' : ' . (trim((string)($args['recette'] ?? '')) !== '' ? $args['recette'] : 'une autre recette au hasard');
        }
        if ($toolName === 'ajouter_agenda') {
            $effet = (string)($args['effet'] ?? '');
            return 'agenda : ' . ($args['nom'] ?? '?') . ' le ' . ($args['date'] ?? '?') . ' ' . ($args['moment'] ?? '') . ($effet !== '' && $effet !== 'info' ? ' (' . $effet . ')' : '');
        }
        $cmd = cmd::byId((int)substr($toolName, 9));
        $v = '';
        foreach (['slider', 'select', 'message', 'color'] as $k) {
            if (isset($args[$k])) {
                $v = ' → ' . self::shortValue($args[$k], 60);
            }
        }
        return (is_object($cmd) ? $cmd->getHumanName() : $toolName) . $v;
    }

    /**
     * Avant une action : en mode proposer ou observer, elle est mise de côté au lieu d'être faite.
     * En mode agir (demande autonome), limites : nombre par heure et pas deux fois la même de suite.
     * Retourne null si l'action peut se faire, sinon le texte à renvoyer au modèle.
     */
    private function gateAction($toolName, $args) {
        if (!self::isActionTool($toolName)) {
            return null;
        }
        $desc = $this->describeAction($toolName, $args);
        if ($this->_askOnly) {
            $this->journal('Refusé (c\'était une question, pas une demande) : ' . $desc);
            return 'Pas fait : l\'utilisateur pose une question, il ne demande pas d\'agir. Réponds à sa question avec les données, sans rien lancer.';
        }
        if ($this->_actionMode === 'proposer' || $this->_actionMode === 'observer') {
            $this->_pendingActions[] = ['tool' => $toolName, 'args' => $args, 'desc' => $desc];
            $this->journal(($this->_actionMode === 'proposer' ? 'Proposé : ' : 'Aurait fait : ') . $desc);
            return $this->_actionMode === 'proposer'
                ? 'Action notée, elle sera proposée à l\'utilisateur pour validation : ' . $desc
                : 'Mode observation : action notée, pas exécutée : ' . $desc;
        }
        if (!$this->_autonomous) {
            return null;
        }
        $now = time();
        $key = md5($toolName . json_encode($args));
        $last = self::cfgJson('act_last_' . $this->getId(), '{}') ?: [];
        if (isset($last[$key]) && $now - $last[$key] < 900) {
            $this->journal('Refusé (déjà fait il y a moins de 15 min) : ' . $desc);
            return 'Action déjà faite il y a moins de 15 minutes, pas refaite : ' . $desc;
        }
        $count = self::cfgJson('act_count_' . $this->getId(), '{}') ?: [];
        if (($count['h'] ?? '') !== date('YmdH')) {
            $count = ['h' => date('YmdH'), 'n' => 0];
        }
        $max = max(1, (int)$this->getConfiguration('max_actions_hour', 10));
        if ($count['n'] >= $max) {
            $this->journal('Refusé (limite de ' . $max . ' actions par heure) : ' . $desc);
            return 'Limite de ' . $max . ' actions par heure atteinte, action non faite : ' . $desc;
        }
        $count['n']++;
        config::save('act_count_' . $this->getId(), json_encode($count), 'ollamaAgent');
        $last = array_filter($last, function ($t) use ($now) {
            return $now - $t < 900;
        });
        $last[$key] = $now;
        config::save('act_last_' . $this->getId(), json_encode($last), 'ollamaAgent');
        $this->journal('Fait : ' . $desc);
        return null;
    }

    /** Fin de demande : en mode proposer, la question part avec la réponse */
    /** Le message demande d'enregistrer une recette (« enregistre-la », « sauvegarde les recettes », « ajoute-la au carnet ») */
    public static function asksToSaveRecipe($text) {
        $t = mb_strtolower((string)$text);
        if (self::isQuestion($text) && !preg_match('/\b(enregistr\w*|sauvegard\w*)\b/u', $t)) {
            return false; // « quelles recettes j'ai au carnet ? » : une question, rien à enregistrer
        }
        if (preg_match('/\b(enregistr\w*|sauvegard\w*)\b|\b(ajoute|mets?|garde)\b.{0,30}\bcarnet\b/u', $t)) {
            return true;
        }
        // « mets une recette de moules jeudi soir » : c'est un repas à mettre au menu, pas une recette à enregistrer
        return !self::asksToPlaceMeal($t) && (bool)preg_match('/\b(ajoute|mets?|garde)\b.{0,30}\b(plugin|recettes?)\b/u', $t);
    }

    /** « mets des moules jeudi soir », « change le repas de demain midi » : un plat à mettre au menu d'un repas précis */
    public static function asksToPlaceMeal($text) {
        $t = mb_strtolower((string)$text);
        if (preg_match('/\b(couverts?|invit\w*|absent\w*|personne|dehors|courses?|gamelles?|frigo)\b/u', $t)) {
            return false; // couverts, absence, courses : pas un plat à changer
        }
        return (bool)preg_match('/\b(mets?|change[rz]?|remplace[rz]?|prévois|prevois)\b/u', $t)
            && (bool)preg_match('/\b(midi|soir|déjeuner|dejeuner|dîner|diner)\b/u', $t)
            && (bool)preg_match('/\b(lundi|mardi|mercredi|jeudi|vendredi|samedi|dimanche|demain|aujourd|ce soir|ce midi|\d{1,2}\/\d{1,2}|le \d{1,2})\b/u', $t);
    }

    /** Actions refusées ou ratées, dites simplement */
    /** Ce que l'utilisateur doit lire des actions faites : pas les « Commande #123# exécutée » (le retour d'état suit), ni de numéros */
    public static function doneForUser($done) {
        $out = [];
        foreach ((array)$done as $d) {
            $d = (string)$d;
            if (preg_match('/exécutée avec succès/u', $d)) {
                continue;
            }
            if (preg_match('/pas lancée : (.+?) est (déjà [^.]+)/u', $d, $m)) {
                $name = trim(preg_replace('/\]\[/u', ' ', trim($m[1], '[]')));
                $out[] = $name . ' : ' . $m[2];
                continue;
            }
            $d = trim(preg_replace('/\s*(commande\s*)?#\d+#\s*/iu', ' ', $d));
            if ($d !== '') {
                $out[] = $d;
            }
        }
        return array_values(array_unique($out));
    }

    public static function failedActions($done, $noneChecked = false) {
        $out = [];
        foreach ((array)$done as $d) {
            if (preg_match('/non autoris/iu', $d) && $noneChecked) {
                $out[] = 'aucune commande à piloter n\'est cochée pour moi (onglet « Infos pour l\'IA », « Actions exposées »)';
            } elseif (preg_match('/non autoris/iu', $d)) {
                $out[] = 'je n\'ai pas le droit de piloter cet appareil (il n\'est pas dans les « Commandes autorisées » de l\'agent)';
            } elseif (preg_match('/refus|non exécut|illisible|introuvable|erreur|impossible/iu', $d)) {
                $out[] = trim(preg_replace('/\s*#\d+#\s*/u', ' ', $d));
            }
        }
        return array_values(array_unique($out));
    }

    private function finishActionMode($reply) {
        if (empty($this->_pendingActions)) {
            return $reply;
        }
        $lines = array_map(function ($a) {
            return '- ' . $a['desc'];
        }, $this->_pendingActions);
        if ($this->_actionMode === 'observer') {
            return $reply . "\n\n(Mode observation, je n'ai rien fait. J'aurais fait :\n" . implode("\n", $lines) . ')';
        }
        $this->askQuestion("Je propose :\n" . implode("\n", $lines), $this->_pendingActions);
        return $reply . "\n\nJe propose :\n" . implode("\n", $lines) . "\nRéponds « oui » pour valider, « non » pour annuler, ou une heure (ex. « 18h ») pour le faire plus tard.";
    }

    /* ---------- Journal des décisions ---------- */

    /** Journal lisible dans Analyse → Logs → ollamaAgent_journal */
    public function journal($text) {
        log::add('ollamaAgent_journal', 'info', '[' . $this->getName() . '] ' . $text);
        if ($this->testNotify() && empty($this->_oaQuiet) && !preg_match('/^(Réévaluation|Évènement sans relance|Conseil|Question|Règle proposée|Apprentissage|Proposé|Aurait fait)/u', $text)) { // rien que les actions et infos : pas les conseils (déjà envoyés), questions, propositions, apprentissage
            $this->sendToUser('🧪 ' . preg_replace('/^Énergie : /u', '', $text)); // mode test : chaque info du journal (cycles, observation…)
        }
    }

    /** Pendant le passage des règles : pas de message par commande (un message court par règle) */
    public $_oaQuiet = false;

    /** Mode test de l'agent Énergie : me prévenir de chaque action et de chaque info */
    public function testNotify() {
        return $this->agentType() == 'energie' && $this->getConfiguration('en_test_notify', 0) == 1;
    }

    /** « à quelle heure la maison sera chaude ? » = question ; « tu peux allumer le chauffage ? » = demande */
    public static function isQuestion($text) {
        $s = ' ' . self::homeFold(preg_replace('/^\s*@\S+\s*/u', '', (string)$text)) . ' ';
        if (preg_match('/^ (tu peux|peux tu|pourrais tu|tu pourrais|tu veux bien|veux tu|est ce que tu peux|est ce que tu pourrais|tu me) /', $s)) {
            return false;
        }
        return (bool)preg_match('/^ (quand|quel\w*|a quel\w*|vers quel\w*|combien|pourquoi|comment|ou |est ce|c est quoi|qu est ce|qui |dans combien) /', $s)
            || (substr(rtrim((string)$text), -1) === '?'
                && !preg_match('/^ (r?allum\w*|etein\w*|ouvr\w*|ferm\w*|lance\w*|mets?|arret\w*|mont\w*|descend\w*|activ\w*|desactiv\w*|coup\w*|demarr\w*|relanc\w*|programm\w*|baiss\w*|augment\w*) /', $s));
    }
}
