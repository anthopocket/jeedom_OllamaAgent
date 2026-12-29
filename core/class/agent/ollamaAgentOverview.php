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

        // règles (Énergie, Majordome)
        if (in_array($t, ['energie', 'majordome'], true)) {
            $l = [];
            try {
                $miss = [];
                $this->deviceRules($miss);
                foreach ($this->allRules() as $r) {
                    $txt = ($r['on'] ? '' : '⏸️ (désactivée) ') . (string)($r['phrase'] ?? $r['nom'] ?? '');
                    if ((int)($r['duree'] ?? 0) > 0) {
                        $txt .= ' — attente ' . (int)$r['duree'] . ' min';
                    }
                    $l[] = (isset($r['groupe']) ? $r['groupe'] . ' : ' : '') . $txt;
                }
                foreach ($miss as $m) {
                    $l[] = '⚠️ ' . $m;
                }
            } catch (Throwable $e) {
                $l[] = 'Règles illisibles : ' . $e->getMessage();
            }
            $s[] = ['titre' => 'Règles (' . count($l) . ')', 'icone' => 'fas fa-cogs', 'lignes' => empty($l) ? ['Aucune règle.'] : $l];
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
