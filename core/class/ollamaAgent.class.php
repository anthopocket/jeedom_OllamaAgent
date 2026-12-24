<?php
require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
require_once dirname(__FILE__) . '/ollamaAgentRepas.php';
require_once dirname(__FILE__) . '/ollamaAgentMessaging.php';
require_once dirname(__FILE__) . '/ollamaAgentData.php';
require_once dirname(__FILE__) . '/ollamaAgentClaude.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentEngineOllama.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentControl.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentReliability.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentHealth.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentContext.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentAgenda.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentTools.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentMemory.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentVision.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentOutputs.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentRunner.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentEvents.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentQuestions.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentIntrusion.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentWatch.php';
require_once dirname(__FILE__) . '/ollamaAgentRules.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentEnergy.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentCurves.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentHomeMode.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentEnergyRules.php';
require_once dirname(__FILE__) . '/ollamaAgentLearn.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentEnergyLearn.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentSetup.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentRealtime.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentDevices.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentAdvice.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentRobot.php';
require_once dirname(__FILE__) . '/agent/ollamaAgentPool.php';

class ollamaAgent extends eqLogic {

    /* Le code est rangé par domaine dans core/class/agent/ (un fichier par brique). */
    use ollamaAgentEngineOllama;
    use ollamaAgentControl;
    use ollamaAgentReliability;
    use ollamaAgentHealth;
    use ollamaAgentContext;
    use ollamaAgentAgenda;
    use ollamaAgentTools;
    use ollamaAgentMemory;
    use ollamaAgentVision;
    use ollamaAgentOutputs;
    use ollamaAgentRunner;
    use ollamaAgentEvents;
    use ollamaAgentQuestions;
    use ollamaAgentIntrusion;
    use ollamaAgentWatch;
    use ollamaAgentEnergy;
    use ollamaAgentCurves;
    use ollamaAgentHomeMode;
    use ollamaAgentEnergyRules;
    use ollamaAgentEnergyLearn;
    use ollamaAgentSetup;
    use ollamaAgentRealtime;
    use ollamaAgentDevices;
    use ollamaAgentAdvice;
    use ollamaAgentRobot;
    use ollamaAgentPool;

    /* ---------- Constantes ---------- */

    /* Types d'équipements (eqType_name) par famille radio — modifiables dans la configuration du plugin */
    const DEFAULT_ZIGBEE_TYPES = 'zigbee,z2m,zigbee2mqtt,deconz,zigate,zhaJeedom';

    const DEFAULT_ZWAVE_TYPES = 'zwavejs,openzwave,zwave';

    const DEFAULT_BT_TYPES = 'blea,ble,theengs';

    /* Commandes info de la surveillance : logicalId => [nom, sous-type] */
    const HEALTH_CMDS = [
        'sante_resume'       => ['Santé - Résumé', 'string'],
        'sante_liste'        => ['Santé - Hors ligne', 'string'],
        'sante_nouveaux'     => ['Santé - Nouveaux hors ligne', 'string'],
        'sante_revenus'      => ['Santé - Revenus en ligne', 'string'],
        'sante_probleme'     => ['Santé - Problème', 'binary'],
        'sante_hs_zigbee'    => ['Santé - HS Zigbee', 'numeric'],
        'sante_hs_zwave'     => ['Santé - HS Z-Wave', 'numeric'],
        'sante_hs_bluetooth' => ['Santé - HS Bluetooth', 'numeric'],
        'sante_hs_ip'        => ['Santé - HS IP', 'numeric'],
        'sante_hs_autres'    => ['Santé - HS autres', 'numeric'],
        'sante_hs_serveurs'  => ['Santé - Serveurs HS', 'numeric'],
        'sante_demons_ko'    => ['Santé - Démons KO', 'numeric'],
        'sante_piles'        => ['Santé - Piles faibles', 'numeric'],
    ];

    /* Types d'agent : un agent par type de plugin ou pour la surveillance */
    const AGENT_TYPES = [
        'general' => ['Général', 'fas fa-brain'],
        'majordome' => ['Majordome (chef d\'orchestre)', 'fas fa-user-tie'],
        'repas' => ['Repas', 'fas fa-utensils'],
        'energie' => ['Énergie', 'fas fa-solar-panel'],
        'agenda' => ['Agenda', 'fas fa-calendar-alt'],
        'surveillance' => ['Surveillance', 'fas fa-heartbeat'],
        'vision' => ['Vision', 'fas fa-eye'],
        'robot' => ['Robot ménage', 'fas fa-broom'],
        'piscine' => ['Piscine', 'fas fa-swimming-pool'],
    ];

    /* Outils de chaque type (general = selon les cases cochées) */
    const TYPE_FEATURES = [
        'repas' => ['repas'],
        'energie' => ['plugins', 'history', 'energy'],
        'agenda' => ['agenda'],
        'surveillance' => ['health'],
        'vision' => [],
        'robot' => [],
        'piscine' => [],
    ];

    /* Boutons prêts à l'emploi par type d'agent : logicalId => [nom, question par défaut] (question modifiable dans l'agent) */
    const TYPE_PRESETS = [
        'repas' => [
            'preset_menu_jour' => ['Menu du jour', 'Quel est le menu d\'aujourd\'hui (midi et soir), avec les calories de la journée ?'],
            'preset_courses' => ['Liste de courses', 'Donne la liste de courses de la semaine, rangée par rayon, seulement ce qu\'il reste à acheter.'],
            'preset_ce_soir' => ['Idée pour ce soir', 'Propose une idée pour ce soir avec ce qu\'il reste au frigo, en respectant le régime et le plan.'],
        ],
        'energie' => [
            'preset_conseil' => ['Conseil du jour', 'Donne un conseil court pour l\'énergie aujourd\'hui : production solaire prévue, batterie, quand lancer les machines.'],
            'preset_bilan_hier' => ['Bilan d\'hier', 'Fais un bilan court de l\'énergie d\'hier : production, consommation, achat au réseau, batterie.'],
        ],
        'agenda' => [
            'preset_semaine' => ['Ma semaine', 'Qu\'est-ce qui est prévu dans l\'agenda cette semaine ?'],
        ],
    ];

    /** Commandes inutiles selon le type d'agent (retirées à la sauvegarde) */
    const TYPE_NO_CMDS = [
        'vision' => ['moteur', 'nouvelle_conversation', 'memoire_echanges'],
        'surveillance' => ['moteur'],
    ];

    const CAT_LABELS = [
        'zigbee' => 'Zigbee',
        'zwave' => 'Z-Wave',
        'bluetooth' => 'Bluetooth',
        'ip' => 'IP',
        'autres' => 'Autres',
    ];

    /** Toutes les commandes info des équipements actifs d'un plugin */
    /* Équivalents pour le filtre de lire_plugin (les plugins mélangent noms français et anglais) */
    const FILTER_SYNONYMS = [
        'batterie' => ['batterie', 'battery', 'batt', 'soc', 'charge'],
        'charge' => ['charge', 'soc', 'state of charge', 'charging'],
        'soc' => ['soc', 'charge', 'state of charge'],
        'production' => ['production', 'pv', 'solaire', 'solar', 'yield', 'mppt', 'onduleur', 'inverter'],
        'solaire' => ['solaire', 'solar', 'pv', 'production', 'mppt', 'yield'],
        'consommation' => ['consommation', 'consumption', 'conso', 'load', 'charge ac', 'ac out', 'critical'],
        'puissance' => ['puissance', 'power', 'watt', ' w'],
        'reseau' => ['reseau', 'grid', 'edf', 'linky', 'ac in', 'import', 'export'],
        'tension' => ['tension', 'voltage', 'volt'],
        'courant' => ['courant', 'current', 'ampere'],
        'temperature' => ['temperature', 'temp'],
        'prevision' => ['prevision', 'forecast', 'estimate', 'estimation'],
    ];

    /** Rendez-vous du majordome proposés à la création (modifiables ou supprimables ensuite) */
    const MAJORDOME_ROUTINES = "07:00;1-5;Résumé du matin à partir des autres agents : ce qui t'attend aujourd'hui (agenda, repas, énergie et machines). Court.\n"
        . "08:30;6,7;Résumé du week-end à partir des autres agents : ce qui t'attend aujourd'hui (agenda, repas, énergie). Court.";

    /** Anciens rendez-vous par défaut (avant 2.49) : remplacés s'ils n'ont pas été modifiés ; la liste de courses revient à l'agent Repas */
    const MAJORDOME_ROUTINES_OLD = [
        "07:00;1-5;Résumé du matin à partir des autres agents : agenda et repas du jour, conseil énergie (solaire, machines), alertes de la nuit. Court." => "07:00;1-5;Résumé du matin à partir des autres agents : ce qui t'attend aujourd'hui (agenda, repas, énergie et machines). Court.",
        "08:30;6,7;Résumé du week-end à partir des autres agents : agenda, repas, énergie, alertes. Court." => "08:30;6,7;Résumé du week-end à partir des autres agents : ce qui t'attend aujourd'hui (agenda, repas, énergie). Court.",
        "20:30;*;Bilan du soir à partir des autres agents : ce qu'ils ont signalé aujourd'hui (alertes, machines, caméras, santé de Jeedom) et ce qui est prévu demain. Court." => "20:30;*;Bilan du soir à partir des autres agents : ce qui est prévu demain (agenda, repas, énergie) et ce qui reste à régler maintenant (appareil hors ligne, pile vide…). Court.",
        "07:00;1-5;Briefing du matin : agenda du jour et repas du jour. Court." => "07:00;1-5;Résumé du matin à partir des autres agents : ce qui t'attend aujourd'hui (agenda, repas, énergie et machines). Court.",
        "08:30;6,7;Briefing du week-end : agenda et repas. Court." => "08:30;6,7;Résumé du week-end à partir des autres agents : ce qui t'attend aujourd'hui (agenda, repas, énergie). Court.",
        "12:00;5;Liste de courses de la semaine, rangée par rayon, avant les courses de cet après-midi." => null,
        "20:30;*;Bilan du soir : ce qui est prévu demain (agenda, repas), alertes de Jeedom à traiter. Court." => "20:30;*;Bilan du soir à partir des autres agents : ce qui est prévu demain (agenda, repas, énergie) et ce qui reste à régler maintenant (appareil hors ligne, pile vide…). Court.",
    ];

    const MAX_NOTES = 40;

    const NOTE_MAX_LEN = 250;

    /** Nombre d'échanges conservés en base par agent (pour l'historique) */
    const KEEP_EXCHANGES = 200;

    const OUTPUT_TYPES = ['binaire' => 'binary', 'nombre' => 'numeric', 'texte' => 'string', 'liste' => 'string'];

    /* ---------- Équipement Jeedom : type, outils permis, commandes, cron ---------- */

    public function presetQuestion($lid) {
        $def = self::TYPE_PRESETS[$this->agentType()][$lid] ?? null;
        if ($def === null) {
            return '';
        }
        $q = trim((string)$this->getConfiguration($lid, ''));
        return $q !== '' ? $q : $def[1];
    }

    public function agentType() {
        $t = (string)$this->getConfiguration('agent_type', 'general');
        return isset(self::AGENT_TYPES[$t]) ? $t : 'general';
    }

    /**
     * L'agent a-t-il cette fonction ? (repas, agenda, health, plugins, history, full_read)
     * Type spécialisé : uniquement ses fonctions. Type général : selon les cases cochées.
     */
    public function hasFeature($f) {
        $type = $this->agentType();
        if ($type != 'general' && $type != 'majordome') {
            return in_array($f, self::TYPE_FEATURES[$type], true);
        }
        switch ($f) {
            case 'repas':
                return $this->getConfiguration('repas_enable', 0) == 1;
            case 'agenda':
                return $this->getConfiguration('agenda_enable', 0) == 1;
            case 'health':
                return $this->getConfiguration('health_enable', 0) == 1;
            case 'history':
                return $this->getConfiguration('history_tool', 1) == 1;
            case 'energy':
                return $this->getConfiguration('energy_enable', 0) == 1;
            case 'full_read':
                return $this->getConfiguration('full_read', 0) == 1;
            case 'plugins':
                return true;
        }
        return false;
    }

    /** Liste des plugins que cet agent a le droit de lire */
    public function allowedPlugins() {
        $out = [];
        if (!$this->hasFeature('plugins')) {
            return $out;
        }
        $conf = $this->getConfiguration('readable_plugins', []);
        if (is_array($conf)) {
            foreach ($conf as $id => $checked) {
                if ($checked == 1) {
                    $out[] = (string)$id;
                }
            }
        }
        return $out;
    }

    /** Outils repas : case cochée et plugin repas installé */
    /** Peut dire au plugin repas qu'on ne mange pas à la maison : l'agent Repas, ou le Majordome (départ), si le plugin repas est là */
    public function canSetMeals() {
        return ($this->repasEnabled() || $this->agentType() == 'majordome') && ollamaAgentRepas::disponible();
    }

    /** Pour l'IA du Majordome : état de la maison et comment le changer */
    public function homeHelp() {
        return "ÉTAT DE LA MAISON : " . self::homeText() . ".\n"
            . "États : normal ; absent (une soirée ou une nuit dehors : retour en Normal dès qu'il est vu au travail ou qu'il rentre) ; vacances (plusieurs jours, avec une date de retour). "
            . "Quand l'utilisateur dit qu'il dort ailleurs, part en vacances, ou qu'il est rentré, change l'état (etat_maison) : les repas suivent tout seuls, ne les change pas toi-même. "
            . "Pour des vacances sans date de retour, demande-la d'abord.";
    }

    public function repasEnabled() {
        return $this->hasFeature('repas') && ollamaAgentRepas::disponible();
    }

    private function isFullRead() {
        return $this->hasFeature('full_read');
    }

    /**
     * Commandes cochées : liste « id,id,… » dans un seul champ (exposed_list / exposed_action_list).
     * Si ce champ n'a jamais été enregistré, on relit l'ancien format (une case par commande).
     */
    private function exposedIds($listKey, $legacyKey) {
        $list = $this->getConfiguration($listKey, null);
        if ($list !== null && !is_array($list)) {
            return array_values(array_filter(array_map('trim', explode(',', (string)$list)), 'ctype_digit'));
        }
        $ids = [];
        $legacy = $this->getConfiguration($legacyKey, []);
        if (is_array($legacy)) {
            foreach ($legacy as $cmdId => $checked) {
                if ($checked == 1) {
                    $ids[] = (string)$cmdId;
                }
            }
        }
        return $ids;
    }

    public function exposedInfoIds() {
        return array_values(array_unique(array_merge($this->exposedIds('exposed_list', 'exposed_cmds'), $this->familyCmdIds('info'))));
    }

    public function exposedActionIds() {
        return array_values(array_unique(array_merge($this->exposedIds('exposed_action_list', 'exposed_action_cmds'), $this->familyCmdIds('action'))));
    }

    /** Familles cochables dans « Infos pour l'IA » : tous les équipements typés ainsi (types génériques), actions et états */
    const EXPOSE_FAMILIES = [
        'light' => ['LIGHT_ON', 'LIGHT_OFF', 'LIGHT_TOGGLE', 'LIGHT_SLIDER', 'LIGHT_STATE', 'LIGHT_BRIGHTNESS'],
        'flap' => ['FLAP_UP', 'FLAP_DOWN', 'FLAP_STOP', 'FLAP_SLIDER', 'FLAP_STATE'],
        'energy' => ['ENERGY_ON', 'ENERGY_OFF', 'ENERGY_STATE'],
        // lecture seulement (mesures)
        'power' => ['POWER', 'CONSUMPTION'],
        'temperature' => ['TEMPERATURE', 'HUMIDITY'],
        'opening' => ['OPENING', 'OPENING_WINDOW', 'GARAGE_STATE', 'BARRIER_STATE'],
        'presence' => ['PRESENCE'],
        'battery' => ['BATTERY'],
    ];

    /**
     * Commandes apportées par les familles cochées, sauf : les équipements de la liste « sauf », ceux pilotés par un autre agent
     * (Énergie, Piscine, Robot : chauffage, chauffe-eau, pompe…), et la sûreté (refusée de toute façon). Une commande cochée à la main
     * passe toujours (elle est ajoutée à part, dans exposedInfoIds / exposedActionIds).
     */
    public function familyCmdIds($type) {
        $fams = $this->getConfiguration('expose_families', []);
        if (!is_array($fams)) {
            return [];
        }
        $except = self::exceptEqIds((string)$this->getConfiguration('expose_except', ''));
        $piloted = self::pilotedEqIds((int)$this->getId());
        $ids = [];
        foreach (self::EXPOSE_FAMILIES as $fam => $generics) {
            if (empty($fams[$fam])) {
                continue;
            }
            foreach ($generics as $g) {
                foreach ((array)cmd::byGenericType($g) as $c) {
                    if (!is_object($c) || $c->getType() != $type) {
                        continue;
                    }
                    $eq = $c->getEqLogic();
                    // un appareil piloté par un autre agent reste lisible (mesures) ; seules ses actions sont retirées
                    $skip = isset($except[(int)$eq->getId()]) || ($type == 'action' && isset($piloted[(int)$eq->getId()]));
                    if (!is_object($eq) || !$eq->getIsEnable() || $skip || ollamaAgentData::safetyReason($c) !== null) {
                        continue;
                    }
                    $ids[] = (string)$c->getId();
                }
            }
        }
        return $ids;
    }

    /** « Sauf ces équipements » : commandes ou équipements choisis (#123#, #[Pièce][Équipement][Commande]#) → leurs équipements */
    private static function exceptEqIds($raw) {
        $out = [];
        if (preg_match_all('/#(\d+)#|#(\[[^#]+\])#/u', $raw, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $m) {
                $c = $m[1] !== '' ? cmd::byId((int)$m[1]) : (method_exists('cmd', 'byString') ? @cmd::byString('#' . $m[2] . '#') : null);
                if (is_object($c) && is_object($c->getEqLogic())) {
                    $out[(int)$c->getEqLogic()->getId()] = 1;
                }
            }
        }
        return $out;
    }

    /** Équipements pilotés par les agents Énergie, Piscine et Robot (commandes de leur configuration), sauf l'agent $self */
    public static function pilotedEqIds($self = 0) {
        static $cache = [];
        if (isset($cache[$self])) {
            return $cache[$self];
        }
        $out = [];
        foreach (eqLogic::byType('ollamaAgent', true) as $a) {
            if ((int)$a->getId() === $self || !in_array($a->agentType(), ['energie', 'piscine', 'robot'], true)) {
                continue;
            }
            $conf = json_encode($a->getConfiguration());
            if (preg_match_all('/#(\d+)#/', (string)$conf, $mm)) {
                foreach (array_unique($mm[1]) as $id) {
                    $c = cmd::byId((int)$id);
                    if (is_object($c) && is_object($c->getEqLogic())) {
                        $out[(int)$c->getEqLogic()->getId()] = 1;
                    }
                }
            }
            if ($a->agentType() == 'robot' && method_exists($a, 'robotEq') && is_object($r = $a->robotEq())) {
                $out[(int)$r->getId()] = 1;
            }
        }
        return $cache[$self] = $out;
    }

    /* Démon temps réel : écoute les changements de Jeedom pour les règles (voir ollamaAgentRealtime) */
    public static function deamonPidFile() {
        return self::tmpDir() . '/deamon.pid';
    }

    public static function deamon_info() {
        $state = 'nok';
        $pid = (int)@file_get_contents(self::deamonPidFile());
        if ($pid > 0 && (function_exists('posix_getsid') ? posix_getsid($pid) !== false : file_exists('/proc/' . $pid))) {
            $state = 'ok';
        }
        return ['log' => 'ollamaAgent', 'state' => $state, 'launchable' => 'ok', 'launchable_message' => '', 'auto' => 1];
    }

    public static function deamon_start() {
        self::deamon_stop();
        $daemon = dirname(__FILE__) . '/../php/daemon.php';
        $phpBin = defined('PHP_BINARY') && !empty(PHP_BINARY) ? PHP_BINARY : 'php';
        exec('nohup ' . escapeshellcmd($phpBin) . ' ' . escapeshellarg($daemon) . ' >> ' . escapeshellarg(log::getPathToLog('ollamaAgent')) . ' 2>&1 &');
        for ($i = 0; $i < 20; $i++) {
            if (self::deamon_info()['state'] == 'ok') {
                return true;
            }
            usleep(250000);
        }
        log::add('ollamaAgent', 'error', '[Démon] Impossible de démarrer, voir le log ollamaAgent');
        return false;
    }

    public static function deamon_stop() {
        $pid = (int)@file_get_contents(self::deamonPidFile());
        if ($pid > 0 && function_exists('posix_kill')) {
            posix_kill($pid, 15);
            for ($i = 0; $i < 20 && self::deamon_info()['state'] == 'ok'; $i++) {
                usleep(250000);
            }
            if (self::deamon_info()['state'] == 'ok') {
                posix_kill($pid, 9);
            }
        }
        if (class_exists('system') && method_exists('system', 'kill')) {
            system::kill('ollamaAgent/core/php/daemon.php');
        }
        @unlink(self::deamonPidFile());
    }

    /* Dépendances : Claude Code (seulement si un agent utilise Claude) */
    public static function dependancy_info() {
        return ollamaAgentClaude::dependancyInfo();
    }

    public static function dependancy_install() {
        return ollamaAgentClaude::dependancyInstall();
    }

    /** Appelé par l'écouteur Jeedom sur la commande « message reçu » */
    public static function onMessage($_option) {
        ollamaAgentMessaging::onMessage($_option);
    }

    public static function postConfig_msg_enable($_value) {
        ollamaAgentMessaging::syncListener();
    }

    public static function postConfig_msg_in_cmd($_value) {
        ollamaAgentMessaging::syncListener();
    }

    public static function postConfig_msg_jw_eq($_value) {
        ollamaAgentMessaging::syncListener();
    }

    public static function cron5() {
        try {
            ollamaAgentMessaging::syncListener();
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'warning', '[Messagerie] ' . $e->getMessage());
        }
        foreach (eqLogic::byType('ollamaAgent') as $eq) {
            try {
                $eq->syncEventListener();
                $eq->syncIntrusionListener();
                $eq->syncDetectorListener();

            } catch (Throwable $e) {
                log::add('ollamaAgent', 'warning', '[Événements] ' . $e->getMessage());
            }
        }
        // pings, tests de ports et préchargement des modèles peuvent être longs :
        // en arrière-plan, pour ne pas retarder les tâches des autres plugins
        $worker = dirname(__FILE__) . '/../php/worker.php';
        $phpBin = defined('PHP_BINARY') && !empty(PHP_BINARY) ? PHP_BINARY : 'php';
        exec(escapeshellcmd($phpBin) . ' ' . escapeshellarg($worker) . ' maintenance >> ' . escapeshellarg(log::getPathToLog('ollamaAgent')) . ' 2>&1 &');
    }

    public static function maintenance() {
        $lock = @fopen(self::tmpDir() . '/maintenance.lock', 'c');
        if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
            log::add('ollamaAgent', 'debug', '[Maintenance] Le contrôle précédent tourne encore : passage ignoré.');
            fclose($lock);
            return;
        }
        try {
            self::watchdog();
            self::selfCheck();
            // le démon fait les passages (changements + chaque minute) ; le cron seulement s'il est arrêté
            $byDeamon = self::deamonAlive();
            foreach ($byDeamon ? [] : eqLogic::byType('ollamaAgent', true) as $eq) {
                if (in_array($eq->agentType(), ['energie', 'majordome', 'surveillance'], true)) {
                    try {
                        $eq->energyTick();
                    } catch (Throwable $e) {
                        log::add('ollamaAgent', 'warning', '[Énergie] ' . $e->getMessage());
                    }
                }
            }
            self::warmPermanentModels();
            $hasHealth = false;
            foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
                if ($eq->hasFeature('health')) {
                    $hasHealth = true;
                    break;
                }
            }
            // modules radio muets ou instables : toutes les 10 min, sans ping (léger)
            if ($hasHealth && (int)date('i') % 10 == 0) {
                try {
                    self::radioTick();
                } catch (Throwable $e) {
                    log::add('ollamaAgent', 'warning', '[Santé] ' . $e->getMessage());
                }
            }
            // contrôle de santé (pings, ports, tous les équipements) : une fois par jour, à partir de 3 h
            if ($hasHealth && (int)date('G') >= 3 && config::byKey('health_daily', 'ollamaAgent', '') !== date('Y-m-d')) {
                config::save('health_daily', date('Y-m-d'), 'ollamaAgent');
                $t = microtime(true);
                self::refreshHealth();
                log::add('ollamaAgent', 'debug', '[Santé] Contrôle fait en ' . round(microtime(true) - $t, 1) . ' s');
            }
        } finally {
            if ($lock) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /**
     * Types génériques des commandes des agents : rien n'y ressemble à une lumière, une prise ou un volet (pour que les applis et
     * les familles « Infos pour l'IA » ne les prennent pas pour des appareils). Puissances en W = POWER, présence = PRESENCE,
     * rafraîchir = REFRESH ; tout le reste (prévisions, réponses, états) = Générique.
     */
    public static function agentCmdGeneric($cmd) {
        $lid = (string)$cmd->getLogicalId();
        if ($cmd->getType() == 'action') {
            return strpos($lid, 'rafraichir') === 0 ? 'REFRESH' : 'GENERIC_ACTION';
        }
        if ($lid === 'en_present') {
            return 'PRESENCE';
        }
        if (in_array($lid, ['en_surplus', 'en_achat'], true) && $cmd->getSubType() == 'numeric') {
            return 'POWER';
        }
        return 'GENERIC_INFO';
    }

    /** Pose les types génériques sur les commandes de l'agent qui n'en ont pas (un type choisi à la main est gardé) */
    public function applyCmdGenerics() {
        foreach ($this->getCmd() as $c) {
            if ((string)$c->getGeneric_type() === '') {
                $c->setGeneric_type(self::agentCmdGeneric($c));
                $c->save();
            }
        }
    }

    private function ensureCmd($logicalId, $name, $type, $subType, $visible = 1) {
        $cmd = $this->getCmd(null, $logicalId);
        if (!is_object($cmd)) {
            $cmd = new ollamaAgentCmd();
            $cmd->setName(__($name, __FILE__));
            $cmd->setLogicalId($logicalId);
            $cmd->setEqLogic_id($this->getId());
            $cmd->setType($type);
            $cmd->setSubType($subType);
            $cmd->setIsVisible($visible);
            $cmd->save();
        }
        return $cmd;
    }

    public function preSave() {
        if ($this->agentType() == 'energie') {
            $this->gridCleanup();
        }
        // un nouveau majordome reçoit son rythme de base (une seule fois)
        if ($this->agentType() == 'majordome' && trim((string)$this->getConfiguration('schedules', '')) === '' && $this->getConfiguration('routines_init', 0) != 1) {
            $this->setConfiguration('schedules', self::MAJORDOME_ROUTINES);
            $this->setConfiguration('routines_init', 1);
            if ($this->getConfiguration('msg_enable', '') === '') {
                $this->setConfiguration('msg_enable', 1); // la porte d'entrée de la messagerie
            }
            $this->setConfiguration('routines_v3', 1);
        }
        if ($this->agentType() == 'majordome' && $this->getConfiguration('routines_v3', 0) != 1) {
            $this->setConfiguration('schedules', self::migrateRoutines((string)$this->getConfiguration('schedules', '')));
            $this->setConfiguration('routines_v3', 1);
        }
        // un agent Énergie reçoit ses premières règles (reprises des anciens réglages, sinon des exemples)
        if ($this->agentType() == 'energie' && $this->getConfiguration('en_rules_init', 0) != 1) {
            $this->seedEnergyRules();
        } elseif ($this->agentType() == 'energie' && $this->getConfiguration('en_rules_v2', 0) != 1) {
            $this->migrateRulesV2();
        } elseif ($this->agentType() == 'majordome' && $this->getConfiguration('en_rules_init', 0) != 1) {
            $this->seedHomeRules();
        }
    }

    /** Rendez-vous du majordome : les lignes par défaut non modifiées passent à la version « à partir des autres agents » */
    public static function migrateRoutines($txt) {
        $out = [];
        foreach (preg_split('/\r?\n/', (string)$txt) as $line) {
            $k = trim($line);
            if (array_key_exists($k, self::MAJORDOME_ROUTINES_OLD)) {
                if (self::MAJORDOME_ROUTINES_OLD[$k] !== null) {
                    $out[] = self::MAJORDOME_ROUTINES_OLD[$k];
                }
                continue;
            }
            $out[] = $line;
        }
        return implode("\n", $out);
    }

    public function postSave() {
        self::realtimeTouch(); // le démon recharge les commandes à écouter
        $rep = $this->ensureCmd('reponse', 'Réponse', 'info', 'string');
        // « toujours répéter » : deux réponses identiques déclenchent quand même les scénarios
        if ($rep->getConfiguration('repeatEventManagement', '') != 'always') {
            $rep->setConfiguration('repeatEventManagement', 'always');
            $rep->save();
        }
        $this->ensureCmd('statut', 'Statut', 'info', 'string');
        if ($this->agentType() == 'majordome') {
            $this->ensureCmd('etat_maison', 'État de la maison', 'info', 'string');
            $this->ensureCmd('retour_prevu', 'Retour prévu', 'info', 'string');
        }
        $noCmds = self::TYPE_NO_CMDS[$this->agentType()] ?? [];
        if (!in_array('moteur', $noCmds, true)) {
            $this->ensureCmd('moteur', 'Moteur utilisé', 'info', 'string', 0);
        }
        $duree = $this->ensureCmd('duree', 'Durée dernière réponse', 'info', 'numeric', 0);
        if ($duree->getUnite() != 's') {
            $duree->setUnite('s');
            $duree->save();
        }

        // Sorties structurées : une commande info par champ déclaré
        $fields = $this->parseOutputs();
        foreach ($fields as $slug => $f) {
            $sub = self::OUTPUT_TYPES[$f['type']];
            $c = $this->getCmd(null, 'out_' . $slug);
            if (!is_object($c)) {
                $c = $this->ensureCmd('out_' . $slug, $f['name'], 'info', $sub, 1);
            }
            $changed = false;
            if ($c->getSubType() != $sub) {
                $c->setSubType($sub);
                $changed = true;
            }
            if ($c->getConfiguration('repeatEventManagement', '') != 'always') {
                $c->setConfiguration('repeatEventManagement', 'always');
                $changed = true;
            }
            if ($changed) {
                $c->save();
            }
        }
        foreach ($this->getCmd('info') as $c) {
            if (strpos($c->getLogicalId(), 'out_') === 0 && !isset($fields[substr($c->getLogicalId(), 4)])) {
                $c->remove();
            }
        }
        if (!empty($fields)) {
            $this->ensureCmd('sorties_json', 'Sorties (JSON)', 'info', 'string', 0);
        } else {
            $c = $this->getCmd(null, 'sorties_json');
            if (is_object($c)) {
                $c->remove();
            }
        }

        $visionCmds = [
            'description' => ['Description', 'string', 1],
            'intrusion' => ['Intrusion', 'binary', 1],
            'fausse_alarme' => ['Fausse alarme', 'binary', 0],
            'verdict' => ['Verdict', 'string', 1],
        ];
        if ($this->agentType() == 'vision') {
            foreach ($visionCmds as $lid => $d) {
                $c = $this->ensureCmd($lid, $d[0], 'info', $d[1], $d[2]);
                if ($c->getConfiguration('repeatEventManagement', '') != 'always') {
                    $c->setConfiguration('repeatEventManagement', 'always');
                    $c->save();
                }
            }
            $this->ensureCmd('analyser', 'Analyser', 'action', 'other');
        } else {
            foreach (array_merge(array_keys($visionCmds), ['analyser']) as $lid) {
                $c = $this->getCmd(null, $lid);
                if (is_object($c)) {
                    $c->remove();
                }
            }
        }
        if (!in_array('nouvelle_conversation', $noCmds, true)) {
            $this->ensureCmd('nouvelle_conversation', 'Nouvelle conversation', 'action', 'other');
        }
        if (!in_array('memoire_echanges', $noCmds, true)) {
            $this->ensureCmd('memoire_echanges', 'Mémoire - échanges', 'info', 'numeric', 0);
        }
        foreach ($noCmds as $lid) {
            $c = $this->getCmd(null, $lid);
            if (is_object($c)) {
                $c->remove();
            }
        }
        // boutons prêts à l'emploi du type ; ceux d'un autre type sont retirés
        $presets = self::TYPE_PRESETS[$this->agentType()] ?? [];
        foreach ($presets as $lid => $def) {
            $this->ensureCmd($lid, $def[0], 'action', 'other');
        }
        foreach ($this->getCmd('action') as $c) {
            if (strpos($c->getLogicalId(), 'preset_') === 0 && !isset($presets[$c->getLogicalId()])) {
                $c->remove();
            }
        }
        $demande = $this->getCmd(null, 'demande');
        if (!is_object($demande)) {
            $demande = $this->ensureCmd('demande', 'Demande', 'action', 'message');
            $demande->setDisplay('title_placeholder', __('Chemin image (optionnel)', __FILE__));
            $demande->setDisplay('message_placeholder', __('Votre question ou consigne...', __FILE__));
            $demande->save();
        }

        if ($this->hasFeature('health')) {
            foreach (self::HEALTH_CMDS as $lid => $def) {
                $visible = in_array($lid, ['sante_resume', 'sante_liste', 'sante_probleme']) ? 1 : 0;
                $this->ensureCmd($lid, $def[0], 'info', $def[1], $visible);
            }
            $analyse = $this->getCmd(null, 'analyser_sante');
            if (!is_object($analyse)) {
                $analyse = $this->ensureCmd('analyser_sante', 'Bilan santé', 'action', 'message');
                $analyse->setDisplay('title_disable', 1);
                $analyse->setDisplay('message_placeholder', __('Consigne (vide = consigne de l\'agent)', __FILE__));
                $analyse->save();
            }
            $refresh = $this->ensureCmd('rafraichir_sante', 'Rafraîchir santé', 'action', 'other');
        } else {
            foreach (array_merge(array_keys(self::HEALTH_CMDS), ['analyser_sante', 'rafraichir_sante']) as $lid) {
                $cmd = $this->getCmd(null, $lid);
                if (is_object($cmd)) {
                    $cmd->remove();
                }
            }
        }
        if ($this->agentType() == 'energie') {
            $this->energyEnsureCmds();
        } else {
            foreach (array_keys(self::energyInfoCmds()) as $var) {
                $c = $this->getCmd(null, 'en_' . $var);
                if (is_object($c)) {
                    $c->remove();
                }
            }
        }
        try {
            $this->syncEventListener();
            $this->syncIntrusionListener();
            $this->syncDetectorListener();

        } catch (Throwable $e) {
            log::add('ollamaAgent', 'warning', '[Événements] ' . $e->getMessage());
        }
        $this->applyCmdGenerics();
    }

    /** Suppression de l'agent : sa conversation et ses notes partent avec lui */
    public function preRemove() {
        try {
            self::ensureTable();
            DB::Prepare('DELETE FROM `ollamaAgent_message` WHERE `eqLogic_id` = :id', ['id' => $this->getId()], DB::FETCH_TYPE_ROW);
            config::remove($this->notesKey(), 'ollamaAgent');
            config::remove($this->questionKey(), 'ollamaAgent');
            foreach (['en_rules_state_', 'en_th_model_', 'en_habits_', 'en_learn_date_', 'en_pres_', 'sv_state_', 'sv_absent_'] as $k) {
                config::remove($k . $this->getId(), 'ollamaAgent');
            }
            foreach (['onEvent', 'onIntrusion', 'onDetector', 'onBell'] as $fn) {
                $l = listener::byClassAndFunction('ollamaAgent', $fn, ['agent' => (int)$this->getId()]);
                if (is_object($l)) {
                    $l->remove();
                }
            }
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'warning', '[Mémoire] Nettoyage à la suppression : ' . $e->getMessage());
        }
    }

    public static function cron() {
        try {
            self::heatTick(); // chauffage programmé par message
            self::homeTick(); // état de la maison : fin des absences, questions selon la position
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'warning', '[Maison] ' . $e->getMessage());
        }
        try {
            self::robotTick(); // robot ménage : créneaux du jour et alertes
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'warning', '[Robot] ' . $e->getMessage());
        }
        try {
            self::poolTick(); // piscine : filtration du jour et alertes
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'warning', '[Piscine] ' . $e->getMessage());
        }
        $now = date('H:i');
        $day = (int)date('N');
        foreach (eqLogic::byType('ollamaAgent', true) as $eq) {
            foreach ($eq->parseSchedules() as $sch) {
                if ($sch['time'] == $now && in_array($day, $sch['days'], true)) {
                    log::add('ollamaAgent', 'info', '[Programmation] ' . $eq->getName() . ' à ' . $now . ' : ' . $sch['prompt']);
                    $eq->journal('Rendez-vous de ' . $now . ' : ' . $sch['prompt']);
                    $eq->triggerAsyncRequest($sch['prompt'], '', null, ['source' => 'schedule']);
                }
            }
            try {
                $eq->adviceTick();
            } catch (Throwable $e) {
                log::add('ollamaAgent', 'warning', '[Conseil] ' . $e->getMessage());
            }
        }
        try {
            self::runDueQuestions();
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'warning', '[Questions] ' . $e->getMessage());
        }
    }
}

class ollamaAgentCmd extends cmd {
    public function execute($_options = array()) {
        log::add('ollamaAgent', 'debug', '[ollamaAgentCmd::execute] logicalId=' . $this->getLogicalId() . ' | options=' . json_encode($_options));
        $eqLogic = $this->getEqLogic();
        switch ($this->getLogicalId()) {
            case 'demande':
                $prompt = $_options['message'] ?? '';
                // image : option « files » (scénarios, comme pour WhatsApp), sinon le titre s'il ressemble à une image
                $imagePath = '';
                $files = $_options['files'] ?? [];
                if (is_string($files)) {
                    $files = [$files];
                }
                foreach ((array)$files as $f) {
                    if (trim((string)$f) !== '') {
                        $imagePath = trim((string)$f);
                        break;
                    }
                }
                $title = trim((string)($_options['title'] ?? ''));
                if ($imagePath === '' && $title !== '' && preg_match('~^(https?://|/|#.+#$)|\.(jpe?g|png|webp|gif)$~i', $title)) {
                    $imagePath = $title;
                } elseif ($title !== '' && $imagePath === '') {
                    log::add('ollamaAgent', 'debug', '[ollamaAgentCmd::execute] Titre « ' . $title . ' » ignoré (ce n\'est pas une image)');
                }
                if (empty($prompt) && empty($imagePath)) {
                    log::add('ollamaAgent', 'warning', '[ollamaAgentCmd::execute] Demande vide ignorée.');
                    return;
                }
                if (preg_match('#^\s*/(oublie|nouveau|nouvelle|reset)\b#iu', $prompt)) {
                    $eqLogic->clearHistory();
                    $eqLogic->checkAndUpdateCmd('reponse', 'Nouvelle conversation : j\'ai oublié l\'échange en cours (les notes permanentes restent).');
                    $eqLogic->checkAndUpdateCmd('statut', 'Prêt');
                    return;
                }
                $eqLogic->triggerAsyncRequest($prompt, $imagePath);
                break;
            case 'analyser':
                $eqLogic->triggerAsyncRequest('Analyse cette image.', (string)$eqLogic->getConfiguration('image_source', ''));
                break;
            case 'nouvelle_conversation':
                $eqLogic->clearHistory();
                break;
            default:
                if ($this->getLogicalId() === 'preset_conseil' && $eqLogic->agentType() == 'energie') {
                    $eqLogic->adviceRequest('preset');
                    break;
                }
                if (strpos($this->getLogicalId(), 'preset_') === 0) {
                    $q = $eqLogic->presetQuestion($this->getLogicalId());
                    if ($q !== '') {
                        $eqLogic->triggerAsyncRequest($q);
                    }
                }
                break;
            case 'rafraichir_sante':
                ollamaAgent::refreshHealth();
                break;
            case 'analyser_sante':
                $consigne = trim((string)($_options['message'] ?? ''));
                if ($consigne === '') {
                    $consigne = trim((string)$eqLogic->getConfiguration('health_prompt', ''));
                }
                if ($consigne === '') {
                    $consigne = 'Fais un bilan court de la santé de Jeedom à partir de cet état.';
                }
                $health = ollamaAgent::refreshHealth();
                $eqLogic->triggerAsyncRequest($consigne . "\n\n" . ollamaAgent::healthText($health, true, true), '', 'Bilan santé : ' . $consigne);
                break;
        }
    }
}
