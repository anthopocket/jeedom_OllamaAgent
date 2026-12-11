<?php
/* Agenda : lecture et ajout d'évènements */

trait ollamaAgentAgenda {

    /** Commande action « Ajouter » de l'agenda : celle choisie, sinon recherche dans le plugin agenda */
    public function agendaAddCmd() {
        $cmd = self::cmdFromConfig($this->getConfiguration('agenda_cmd', ''));
        if (is_object($cmd)) {
            return $cmd;
        }
        $eqs = [];
        if (class_exists('agenda') && method_exists('agenda', 'mainAgenda')) {
            $main = agenda::mainAgenda();
            if (is_object($main)) {
                $eqs[] = $main;
            }
        }
        if (empty($eqs)) {
            $eqs = eqLogic::byType('agenda', true);
        }
        foreach ($eqs as $eq) {
            foreach ($eq->getCmd('action') as $c) {
                if ($c->getSubType() == 'message' && (in_array(strtolower($c->getLogicalId()), ['ajouter', 'add', 'quickadd']) || stripos($c->getName(), 'ajout') !== false)) {
                    return $c;
                }
            }
        }
        return null;
    }

    public static function normalizeMoment($m) {
        $m = strtolower(trim((string)$m));
        $m = str_replace(['é', 'è', 'ê', 'à', ' ', '-', '_'], ['e', 'e', 'e', 'a', '', '', ''], $m);
        $map = [
            'matin' => 'matin', 'midi' => 'midi', 'dejeuner' => 'midi',
            'apresmidi' => 'après-midi', 'aprem' => 'après-midi',
            'soir' => 'soir', 'soiree' => 'soir', 'diner' => 'soir',
            'journee' => 'journée', 'jour' => 'journée', 'toutelajournee' => 'journée',
        ];
        return $map[$m] ?? 'journée';
    }

    /** Construit le message compris par la commande « Ajouter » de l'agenda */
    public static function agendaMessage($args) {
        $date = trim((string)($args['date'] ?? ''));
        $d = DateTime::createFromFormat('Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) {
            $d2 = DateTime::createFromFormat('d/m/Y', $date);
            $date = ($d2) ? $d2->format('Y-m-d') : $date;
        }
        $parts = [];
        if ($date !== '') {
            $parts[] = $date;
        }
        $parts[] = self::normalizeMoment($args['moment'] ?? 'journée');
        $effet = strtolower(trim((string)($args['effet'] ?? 'info')));
        if ($effet == 'absent' || $effet == 'maison_vide' || $effet == 'maisonvide') {
            $parts[] = 'absent';
        } elseif ($effet == 'dehors' || $effet == 'repas_dehors') {
            $parts[] = 'dehors';
        } elseif ($effet == 'couverts') {
            $delta = (int)($args['couverts'] ?? 0);
            if ($delta != 0) {
                $parts[] = sprintf('%+d', $delta);
            }
        }
        return implode(' ', $parts);
    }

    private function agendaAdd($args) {
        $cmd = $this->agendaAddCmd();
        if (!is_object($cmd)) {
            return "Erreur : commande « Ajouter » de l'agenda introuvable (à choisir dans l'onglet Plugins & outils de l'agent).";
        }
        $nom = trim((string)($args['nom'] ?? ''));
        if ($nom === '') {
            return 'Erreur : le nom de l\'évènement est obligatoire.';
        }
        $message = self::agendaMessage($args);
        log::add('ollamaAgent', 'info', "[Agenda] Ajout via #{$cmd->getId()}# : titre=« {$nom} » message=« {$message} »");
        $cmd->execCmd(['title' => $nom, 'message' => $message]);
        return "Ajouté dans l'agenda : « {$nom} » — {$message}";
    }

    public static function agendaRead($from, $to) {
        $start = strtotime((string)$from) ?: strtotime('today');
        $end = strtotime((string)$to) ?: $start + 6 * 86400;
        if ($end < $start) {
            $end = $start;
        }
        if ($end - $start > 31 * 86400) {
            $end = $start + 31 * 86400;
        }
        if (class_exists('agenda') && method_exists('agenda', 'dayInfoFor')) {
            $jours = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'];
            $lines = [];
            for ($t = $start; $t <= $end; $t += 86400) {
                $day = date('Y-m-d', $t);
                $info = agenda::dayInfoFor($day);
                if (!is_array($info)) {
                    return "Agenda : aucun agenda actif.";
                }
                $line = $jours[(int)date('w', $t)] . ' ' . date('d/m', $t) . ' : ' . (trim((string)($info['summary'] ?? '')) ?: 'rien');
                if (isset($info['moments']['midi']['couverts'], $info['moments']['soir']['couverts'])) {
                    $line .= ' | couverts midi ' . $info['moments']['midi']['couverts'] . ', soir ' . $info['moments']['soir']['couverts'];
                }
                if (!empty($info['emptyMoments'])) {
                    $line .= ' | maison vide : ' . implode(', ', $info['emptyMoments']);
                }
                $lines[] = $line;
            }
            return implode("\n", $lines);
        }
        return self::dumpPlugin('agenda');
    }
}
