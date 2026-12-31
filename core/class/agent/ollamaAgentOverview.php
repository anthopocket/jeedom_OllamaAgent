<?php

/**
 * Onglet « Fonctionnement » : ce que fait l'agent, ses règles, veilles, rendez-vous, temps de contrôle et scénarios liés.
 * Tout est lu dans la configuration du moment (rien d'écrit en dur sauf le rôle de chaque type d'agent).
 */
trait ollamaAgentOverview {

    const OVERVIEW_ROLE = [
        'majordome' => [
            'Seul interlocuteur : tu lui parles (« @majordome … »), il garde la main ou passe le message à l\'agent qui sait (mots-clés).',
            'État de la maison : Normal / Absent / Vacances, avec date de retour (repas retirés, chauffage, chauffe-eau).',
            'Pilote les commandes cochées dans « Infos pour l\'IA » ; vérifie l\'état avant d\'agir (pas de commande inutile).',
            'Après une action : contrôle du retour d\'état par le démon (volets : 3 s avant de lire, fin quand tout est bon, 60 s sans changement ou 180 s au plus), puis un message court.',
            'Une question n\'est jamais prise pour un ordre ; s\'il manque une info, il pose une question et note ta réponse.',
            'Jamais l\'alarme, les portes ni le portail.',
        ],
        'energie' => [
            'Chauffage : marche quand tu es là ou que tu rentres bientôt, arrêt quand tu es parti depuis 10 min ; heure de démarrage du préchauffage recalculée chaque minute (apprise la nuit).',
            'Un appareil changé à la main n\'est plus piloté jusqu\'au prochain changement (départ, retour, état de la maison, surplus).',
            'Chauffe-eau : consigne normale, surplus (après 20 min de batterie pleine), mode vacances avec contrôle de l\'état 1 min après.',
            'Batterie : chargeur seul quand elle est basse, onduleur remis en marche quand elle est remontée.',
            'Machines : cycles mémorisés (durée, kWh, pic) ; jour de travail / repos (Réveil, zone travail après 10 min, vacances, fériés).',
            'Chaque nuit à 3 h : apprentissage de la maison (pertes, kWh par °C) ; conseil du matin à 7 h.',
        ],
        'surveillance' => [
            'Veilles : fuites, frigo, ouvertures, départ avec quelque chose d\'ouvert, soir, démons, équipements hors ligne…',
            'Hors ligne : Zigbee par dernière communication (routeurs 12 h, piles 25 h), Z-Wave par état du nœud ; confirmé sur 2 passages pour éviter les fausses alertes.',
            'Démons des plugins : contrôle toutes les heures, un message à l\'arrêt et un au redémarrage.',
        ],
        'vision' => ['Photos des caméras à la demande et analyse par l\'IA ; détection d\'intrusion.'],
        'robot' => ['Robot ménage : lancement (aspiration, lavage, pièces), pause, retour à la base, réglages ; créneaux du jour et alertes (bac, entretien).'],
        'piscine' => ['Filtration du jour selon la température, alertes ; une filtration changée à la main est respectée jusqu\'au lendemain.'],
        'repas' => ['Menus et repas : lit le plugin Repas, retire des repas, change un plat (recette du carnet ou une autre au hasard) et crée des recettes par message.'],
        'agenda' => ['Agenda : lit les évènements, en ajoute par message.'],
        'general' => ['Agent généraliste : répond selon les outils cochés et les infos exposées.'],
    ];

    /** Sections de l'onglet : [['titre' => …, 'icone' => …, 'lignes' => [texte, …]], …] */
    public function overview() {
        $t = $this->agentType();
        $s = [];
        $s[] = ['titre' => 'Rôle', 'icone' => 'fas fa-info-circle', 'lignes' => self::OVERVIEW_ROLE[$t] ?? self::OVERVIEW_ROLE['general']];

        $l = [];
        try {
            $eng = ollamaAgentClaude::engineFor($this, '', false);
            $l[] = 'Moteur IA : ' . ($eng['engine'] == 'claude' ? 'Claude' : 'Ollama (local)') . ' — ' . $eng['why'];
        } catch (Throwable $e) {
        }
        $l[] = count($this->exposedInfoIds()) . ' info(s) lue(s), ' . count($this->exposedActionIds()) . ' commande(s) qu\'il peut lancer.';
        $s[] = ['titre' => 'Moteur et accès', 'icone' => 'fas fa-microchip', 'lignes' => $l];

        // temps de contrôle
        $l = [];
        if (in_array($t, ['energie', 'majordome', 'surveillance'], true)) {
            $p = $this->realtimePeriod();
            $l[] = $p > 0 ? 'Passage régulier du démon : toutes les ' . ($p >= 60 ? ($p / 60) . ' min' : $p . ' s') . ', et tout de suite quand une commande suivie change.' : 'Pas de passage régulier (rien à suivre).';
            if ($t != 'surveillance') {
                $l[] = 'Après un changement : ' . max(30, (int)$this->getConfiguration('en_rt_delay', 60) ?: 60) . ' s au moins entre deux réévaluations.';
            }
        }
        if ($t == 'surveillance') {
            $l[] = 'Équipements hors ligne : routeurs Zigbee après ' . (int)(config::byKey('timeout_router', 'ollamaAgent', 720) ?: 720) . ' min sans nouvelles, piles après 1500 min.';
        }
        if ($t == 'energie' && $this->getConfiguration('en_has_wh', 0) == 1 && trim((string)$this->getConfiguration('en_wh_state_off', '')) !== '') {
            $l[] = 'Chauffe-eau : état relu 1 min après « Mode vacances » / « Mode normal », message si ce n\'est pas passé.';
        }
        if (in_array($t, ['robot', 'piscine'], true)) {
            $l[] = 'Contrôle toutes les minutes (tâche planifiée du plugin).';
        }
        if (!empty($l)) {
            $s[] = ['titre' => 'Temps de contrôle', 'icone' => 'fas fa-stopwatch', 'lignes' => $l];
        }

        // règles (Énergie, Majordome) : chacune en clair, avec ce qu'elle lit et ce qu'elle pilote
        if (in_array($t, ['energie', 'majordome'], true)) {
            try {
                $blocs = $this->rulesReport();
                $l = [];
                foreach ($blocs as $bl) {
                    foreach ($bl as $x) {
                        $l[] = $x;
                    }
                }
                $nb = count(array_filter($blocs, function ($bl) {
                    return preg_match('/^\d+\./', $bl[0]);
                }));
            } catch (Throwable $e) {
                $l = ['Règles illisibles : ' . $e->getMessage()];
                $nb = 0;
            }
            $s[] = ['titre' => 'Règles (' . $nb . ')', 'icone' => 'fas fa-cogs', 'lignes' => empty($l) ? ['Aucune règle.'] : $l];
        }

        // veilles (Surveillance)
        if ($t == 'surveillance') {
            $l = [];
            foreach ($this->watchList() as $w) {
                $x = $w['nom'];
                if ($w['seuil'] !== '' && $w['op'] !== '') {
                    $x .= ' (' . $w['op'] . ' ' . $w['seuil'] . ')';
                }
                if ((int)$w['duree'] > 0) {
                    $x .= ' — depuis ' . (int)$w['duree'] . ' min';
                }
                if ((int)$w['repeter'] > 0) {
                    $x .= ', rappel toutes les ' . (int)$w['repeter'] . ' min';
                }
                $l[] = $x;
            }
            $s[] = ['titre' => 'Veilles (' . count($l) . ')', 'icone' => 'fas fa-eye', 'lignes' => empty($l) ? ['Aucune veille active.'] : $l];
        }

        // questions de position (Majordome)
        if ($t == 'majordome') {
            $lz = self::cmdFromConfig($this->getConfiguration('hm_leave_zone', ''));
            $l = [is_object($lz) ? 'En quittant la zone ' . $lz->getName() . ' : « tu pars en vacances ? » (relancée à 30 min et 1 h sans réponse).' : '⚠️ Zone de la maison non choisie : pas de question « tu pars en vacances ? » en partant.'];
            $nz = array_filter(array_map(function ($r) {
                $c = self::cmdFromConfig(trim($r));
                return is_object($c) ? $c->getName() : null;
            }, preg_split('/[\n,;]+/', (string)$this->getConfiguration('hm_night_zones', ''))));
            $l[] = !empty($nz) ? 'Le soir chez ' . implode(', ', $nz) . ' : « tu dors là-bas ? ».' : 'Pas de zone de nuit dehors choisie.';
            $s[] = ['titre' => 'Questions selon ta position', 'icone' => 'fas fa-map-marker-alt', 'lignes' => $l];
        }

        // rendez-vous programmés
        $jours = [1 => 'lun', 'mar', 'mer', 'jeu', 'ven', 'sam', 'dim'];
        $l = [];
        foreach ($this->parseSchedules() as $sch) {
            $d = count($sch['days']) == 7 ? 'tous les jours' : implode(' ', array_map(function ($n) use ($jours) {
                return $jours[$n] ?? $n;
            }, $sch['days']));
            $l[] = $sch['time'] . ' (' . $d . ') : ' . $sch['prompt'];
        }
        if (!empty($l)) {
            $s[] = ['titre' => 'Rendez-vous programmés', 'icone' => 'fas fa-clock', 'lignes' => $l];
        }

        $s[] = ['titre' => 'Scénarios liés', 'icone' => 'fas fa-cubes', 'lignes' => $this->overviewScenarios() ?: ['Aucun scénario n\'utilise cet agent.']];
        return $s;
    }

    /** D'où vient chaque variable des règles : réglage de l'agent (commande) ou calcul */
    const RULE_VAR_SOURCES = [
        'surplus' => ['en_grid', 'réseau, part vendue'], 'achat' => ['en_grid', 'réseau, part achetée'], 'reseau' => ['en_grid', ''], 'conso' => ['en_load', ''],
        'soc' => ['en_soc', ''], 'batterie_pleine' => ['en_soc', 'pleine au-dessus du seuil « pleine »'], 'soc_mini' => ['en_soc_min', ''],
        'present' => ['en_presence', ''], 'depuis_depart' => ['en_presence', 'minutes depuis le départ'], 'depuis_retour' => ['en_presence', 'minutes depuis le retour'],
        'retour_proche' => ['en_approach', 'zone Approche (30 min après le départ) ; aussi « je rentre à … » par message et la date de retour des vacances'],
        'jour_travail' => ['en_workday', 'sinon : zone « travail » depuis 10 min, Réveil (congés, fériés), vacances'],
        'alarme' => ['en_alarm', ''], 'temp_maison' => ['en_th_temp', ''], 'temp_ext' => ['en_th_ext', ''],
        'fenetre_ouverte' => ['en_heat_win_cmds', ''], 'fenetres' => ['en_heat_win_cmds', ''],
        'voiture_branchee' => ['en_ev_status', ''], 'voiture_charge' => ['en_ev_status', ''], 'puissance_voiture' => ['en_ev_power', ''],
        'heure_prechauffage' => ['en_th_temp', 'calculé : température maison et extérieure, consigne, heure de retour, appris la nuit'],
    ];

    /** Une commande ou une liste de commandes d'un réglage, en clair (« [Pièce][Équipement][Commande] ») */
    private function refsText($v) {
        $out = [];
        if (preg_match_all('/#\d+#|#\[[^\]]*\]\[[^\]]*\]\[[^\]]*\]#/u', (string)$v, $m)) {
            foreach ($m[0] as $ref) {
                $c = self::cmdFromConfig($ref);
                $out[] = is_object($c) ? $c->getHumanName() : $ref . ' (introuvable)';
            }
        }
        return $out;
    }

    /** Un texte de règle avec ses #commandes# remplacées par leur nom en clair */
    private function humanRefs($txt) {
        return preg_replace_callback('/#\d+#|#\[[^\]]*\]\[[^\]]*\]\[[^\]]*\]#/u', function ($m) {
            $c = self::cmdFromConfig($m[0]);
            return is_object($c) ? $c->getHumanName() : $m[0];
        }, $txt);
    }

    /** Toutes les règles d'énergie en clair : ce qu'elles font, ce qu'elles lisent (et dans quelle commande), ce qu'elles pilotent */
    public function rulesReport() {
        $miss = [];
        $this->deviceRules($miss);
        $out = [];
        $n = 0;
        foreach ($this->allRules() as $r) {
            $n++;
            $b = [];
            $b[] = $n . '. ' . (isset($r['groupe']) ? '[' . $r['groupe'] . '] ' : '[Ma règle] ') . ($r['on'] ? '' : '⏸️ désactivée — ') . (string)($r['phrase'] ?? $r['nom'] ?? '');
            $b[] = '   SI ' . $this->humanRefs((string)$r['si']) . ((int)($r['duree'] ?? 0) > 0 ? '  (depuis ' . (int)$r['duree'] . ' min)' : '');
            $vars = [];
            $cmds = [];
            try {
                ollamaAgentRules::refs(ollamaAgentRules::parse($r['si']), $cmds, $vars);
            } catch (Throwable $e) {
            }
            foreach (array_unique($vars) as $v) {
                if (in_array($v, ['heure', 'jour', 'mois', 'ete', 'hiver'], true)) {
                    continue; // l'horloge
                }
                $src = self::RULE_VAR_SOURCES[$v] ?? null;
                if ($src === null) {
                    $b[] = '   lit « ' . $v . ' » : calculé par le plugin' . (strpos($v, 'prod') === 0 || strpos($v, 'soc_') === 0 || strpos($v, 'pleine') === 0 ? ' (Solcast + batterie)' : '');
                    continue;
                }
                $txt = implode(', ', $this->refsText($this->getConfiguration($src[0], '')));
                $b[] = '   lit « ' . $v . ' » : ' . ($txt !== '' ? $txt : '(réglage vide)') . ($src[1] !== '' ? ' — ' . $src[1] : '');
            }
            foreach (array_unique($cmds) as $c) {
                $t = $this->refsText($c);
                $b[] = '   lit ' . ($t[0] ?? $c);
            }
            foreach (['alors' => 'ALORS', 'sinon' => 'SINON'] as $k => $lab) {
                if (trim((string)$r[$k]) === '') {
                    continue;
                }
                $acts = [$this->humanRefs((string)$r[$k])];
                $b[] = '   ' . $lab . ' ' . implode(' ; ', $acts);
            }
            $out[] = $b;
        }
        foreach ($miss as $m) {
            $out[] = ['⚠️ ' . $m];
        }
        return $out;
    }

    /** Scénarios qui utilisent une commande de l'agent (ou l'agent lui-même) */
    private function overviewScenarios() {
        $out = [];
        $add = function ($sc) use (&$out) {
            if (is_object($sc)) {
                $out[$sc->getId()] = $sc->getHumanName() . ($sc->getIsActive() ? '' : ' (inactif)');
            }
        };
        $collect = function ($used) use ($add) {
            foreach ((array)($used['scenario'] ?? []) as $sc) {
                $add($sc);
            }
        };
        try {
            if (method_exists($this, 'getUsedBy')) {
                $collect($this->getUsedBy());
            }
            foreach ($this->getCmd() as $c) {
                if (method_exists($c, 'getUsedBy')) {
                    $collect($c->getUsedBy());
                }
            }
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'debug', '[Fonctionnement] Scénarios : ' . $e->getMessage());
        }
        asort($out);
        return array_values($out);
    }
}
