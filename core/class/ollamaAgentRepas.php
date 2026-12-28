<?php
/* Outils « repas » de l'agent : lecture du plugin repas (menu, calories, courses, frigo, recettes, goûts)
 * et création de recettes dans son carnet (enregistrées par le plugin repas lui-même, qui les adapte au plan).
 * Les règles restent dans le plugin repas : ici on ne fait que lire, mettre en forme et transmettre. */

class ollamaAgentRepas {

    const JOURS = [1 => 'lun.', 2 => 'mar.', 3 => 'mer.', 4 => 'jeu.', 5 => 'ven.', 6 => 'sam.', 7 => 'dim.'];

    public static function disponible() {
        return class_exists('repas') && method_exists('repas', 'slot');
    }

    private static function court($txt, $max) {
        $txt = trim(preg_replace('/\s*\R\s*/', ' / ', trim((string)$txt)));
        $txt = preg_replace('/[ \t]+/', ' ', $txt);
        return mb_strlen($txt) > $max ? mb_substr($txt, 0, $max) . '…' : $txt;
    }

    private static function byId() {
        $out = [];
        foreach (repas::recettes() as $r) {
            $out[$r['id']] = $r;
        }
        return $out;
    }

    private static function date($d) {
        $d = trim((string)$d);
        if ($d === '' || $d == 'aujourdhui' || $d == "aujourd'hui") {
            return date('Y-m-d');
        }
        $ts = strtotime($d);
        return $ts ? date('Y-m-d', $ts) : date('Y-m-d');
    }

    /**
     * Régime et plan diététique, lus à chaque fois dans le plugin repas (jamais recopiés ici) :
     * le même texte que repas envoie à l'IA pour ses propositions (régime, plan, sauces maison, ce qu'il a retenu).
     */
    public static function regime() {
        if (class_exists('repasClaude') && method_exists('repasClaude', 'consignes')) {
            return trim((string)repasClaude::consignes(true));
        }
        if (class_exists('repasClaude') && method_exists('repasClaude', 'regime') && method_exists('repasClaude', 'planTexte')) {
            return trim("RÉGIME ALIMENTAIRE À RESPECTER\n" . repasClaude::regime() . "\n\n" . repasClaude::planTexte());
        }
        return 'Régime et plan non disponibles (plugin repas trop ancien).';
    }

    public static function label($jour) {
        $ts = strtotime($jour . ' 12:00:00');
        return self::JOURS[(int)date('N', $ts)] . ' ' . date('d/m', $ts);
    }

    private static function nombre($v) {
        return str_replace('.', ',', (string)round((float)$v, 1));
    }

    /** Une ligne par repas : nom, couverts, mangé, calories */
    private static function ligneSlot($s, $avecMoment = true) {
        $txt = ($avecMoment ? ucfirst($s['moment']) . ' : ' : '') . repas::slotNom($s);
        $info = [];
        if ((float)$s['couverts'] <= 0) {
            $info[] = 'personne à la maison';
        } else {
            $info[] = self::nombre($s['couverts']) . ' couvert(s)';
        }
        if (!empty($s['enfant'])) {
            $info[] = 'avec l\'enfant';
        }
        if (method_exists('repas', 'invites') && repas::invites($s)) {
            $info[] = 'invités';
        }
        if (!empty($s['mange'])) {
            $info[] = 'mangé';
        }
        if (!empty($s['pour_demain'])) {
            $info[] = '+' . $s['pour_demain'] . ' portion(s) pour les gamelles';
        }
        if (!empty($s['nutri']['kcal'])) {
            $info[] = $s['nutri']['kcal'] . ' kcal';
        }
        return $txt . ' (' . implode(', ', $info) . ')';
    }

    /** Repas d'un jour, avec ingrédients et préparation */
    public static function jour($date, $details = true) {
        $jour = self::date($date);
        $byId = self::byId();
        $jn = repas::jourNutri($jour, $byId);
        $plan = repas::getPlan();
        $l = ['Repas du ' . self::label($jour) . ' (' . $jour . ') :'];
        $l[] = '- Collation matin : ' . self::court($plan['collation_matin'] ?? '', 200);
        $l[] = '- Collation après-midi : ' . self::court($plan['collation_am'] ?? '', 200);
        foreach (['midi', 'soir'] as $m) {
            $s = $jn[$m];
            $l[] = '- ' . self::ligneSlot($s);
            if ($details && $s['recette'] && empty($s['reste'])) {
                $ings = repas::lignesTexteCmd($s['lignes']);
                if ($ings !== '') {
                    $l[] = '    Ingrédients (pour ' . self::nombre($s['couverts']) . ' couvert(s)) : ' . self::court($ings, 2000);
                }
                $etapes = trim((string)($s['recette']['etapes_adaptees'] ?? $s['recette']['etapes'] ?? ''));
                if ($etapes !== '') {
                    $l[] = '    Préparation : ' . self::court($etapes, 4000);
                }
            }
            if (!empty($s['reste']) && !empty($s['source_jour'])) {
                $l[] = '    Gamelle préparée le ' . self::label($s['source_jour']) . ' au soir';
            }
            if ($m == 'soir' && !empty($s['gamelles_pour'])) {
                $l[] = '    Ce soir, préparer aussi les gamelles de : ' . implode(', ', array_map([__CLASS__, 'label'], $s['gamelles_pour']));
            }
        }
        if (!empty($jn['nutri'])) {
            $l[] = 'Total de la journée (collations comprises) : ' . repasNutri::texte($jn['nutri']);
        }
        return implode("\n", $l);
    }

    /** Menu de la semaine (vendredi soir → vendredi midi) */
    public static function semaine($decalage = 0) {
        $sem = repas::semaine((int)$decalage, self::byId());
        $l = ['Menu de la semaine du ' . self::label($sem['debut']) . ' soir au ' . self::label($sem['fin']) . ' midi :'];
        foreach ($sem['slots'] as $s) {
            $l[] = '- ' . $s['label'] . ' ' . self::ligneSlot($s);
        }
        if (!empty($sem['nutri']['moyenne_kcal'])) {
            $l[] = 'Moyenne : ' . $sem['nutri']['moyenne_kcal'] . ' kcal par jour (' . $sem['nutri']['jours_complets'] . ' jours complets)';
        }
        $l[] = 'Œufs : ' . $sem['oeufs'] . ' repas · protéines riches le midi : ' . $sem['riches'] . ' · repas non planifiés : ' . $sem['vides'];
        if (!empty($sem['alertes'])) {
            $l[] = 'Alertes du plugin : ' . implode(' ; ', $sem['alertes']);
        }
        return implode("\n", $l);
    }

    public static function courses($decalage = 0) {
        $sem = repas::semaine((int)$decalage);
        $liste = repasCourses::liste($sem['debut']);
        $total = count($liste['items']);
        if ($total == 0) {
            return 'Aucune liste de courses pour la semaine du ' . self::label($sem['debut']) . ' (pas encore générée).';
        }
        return 'Liste de courses de la semaine du ' . self::label($sem['debut']) . ' : ' . $liste['restants'] . ' article(s) restant(s) sur ' . $total . "\n"
            . str_replace(' | ', "\n", repasCourses::texte($liste));
    }

    public static function frigo() {
        $stock = repas::stock();
        if (empty($stock)) {
            return 'Le frigo, le congélateur et le placard sont vides dans le plugin repas.';
        }
        $par = [];
        $limite = date('Y-m-d', strtotime('+2 days'));
        foreach ($stock as $p) {
            $q = ($p['quantite'] !== null && $p['quantite'] !== '') ? ' ' . (0 + $p['quantite']) . (($p['unite'] ?? '') !== '' && $p['unite'] != 'u' ? ' ' . $p['unite'] : '') : '';
            $dlc = !empty($p['dlc']) ? ' (DLC ' . date('d/m', strtotime($p['dlc'])) . ($p['dlc'] <= $limite ? ', à finir' : '') . ')' : '';
            $par[$p['lieu'] ?: 'frigo'][] = $p['nom'] . $q . $dlc . (!empty($p['reste']) ? ' [reste de repas]' : '');
        }
        $l = [];
        foreach ($par as $lieu => $items) {
            $l[] = ucfirst($lieu) . ' : ' . implode(', ', $items);
        }
        $af = repas::aFinir(2);
        if (!empty($af)) {
            $l[] = 'À finir dans les 2 jours : ' . implode(', ', array_column($af, 'nom'));
        }
        return implode("\n", $l);
    }

    public static function recettes($texte = '', $moment = '') {
        $texte = repas::norm((string)$texte);
        $moment = strtolower(trim((string)$moment));
        $out = [];
        $n = 0;
        foreach (repas::recettes() as $r) {
            if (($r['type'] ?? 'plat') != 'plat') {
                continue;
            }
            if ($moment == 'midi' || $moment == 'soir') {
                if ($r['moment'] != $moment && $r['moment'] != 'tous') {
                    continue;
                }
            }
            if ($texte !== '') {
                $hay = repas::norm($r['nom'] . ' ' . ($r['proteine'] ?? '') . ' ' . implode(' ', array_column($r['ingredients'], 'n')));
                $ok = true;
                foreach (preg_split('/\s+/', $texte) as $w) {
                    if ($w !== '' && strpos($hay, $w) === false) {
                        $ok = false;
                        break;
                    }
                }
                if (!$ok) {
                    continue;
                }
            }
            $n++;
            if (count($out) < 30) {
                $info = [$r['moment'] == 'tous' ? 'midi et soir' : $r['moment']];
                if (!empty($r['proteine'])) {
                    $info[] = $r['proteine'];
                }
                if (!empty($r['temps'])) {
                    $info[] = $r['temps'] . ' min';
                }
                if ((int)$r['avis'] == 1) {
                    $info[] = 'aimée';
                } elseif ((int)$r['avis'] == -1) {
                    $info[] = 'pas aimée';
                }
                if (!empty($r['note'])) {
                    $info[] = 'note ' . $r['note'];
                }
                if (!empty($r['plaisir'])) {
                    $info[] = 'soir plaisir';
                }
                $out[] = '- #' . $r['id'] . ' ' . ($r['nom_adapte'] ?? $r['nom']) . ' (' . implode(', ', $info) . ')';
            }
        }
        if ($n == 0) {
            return 'Aucune recette trouvée dans le carnet.';
        }
        return $n . ' recette(s) dans le carnet' . ($n > 30 ? ' (30 premières, les aimées d\'abord)' : '') . " :\n" . implode("\n", $out);
    }

    public static function recette($id, $moment = '') {
        $r = repas::recette((int)$id);
        if ($r === null) {
            return "Recette #{$id} introuvable.";
        }
        $moment = in_array($moment, ['midi', 'soir'], true) ? $moment : ($r['moment'] == 'soir' ? 'soir' : 'midi');
        $l = ['Recette #' . $r['id'] . ' : ' . ($r['nom_adapte'] ?? $r['nom']) . ' (' . ($r['moment'] == 'tous' ? 'midi et soir' : $r['moment']) . (!empty($r['temps']) ? ', ' . $r['temps'] . ' min' : '') . ')'];
        $l[] = 'Pour 1 portion au plan du ' . $moment . ' : ' . repas::lignesTexteCmd(repas::lignesRepas($r, $moment, 1));
        try {
            $l[] = 'Apports : ' . repasNutri::texte(repasNutri::recette($r, $moment));
        } catch (Throwable $e) {
        }
        $etapes = trim((string)($r['etapes_adaptees'] ?? $r['etapes'] ?? ''));
        if ($etapes !== '') {
            $l[] = 'Préparation : ' . self::court($etapes, 2500);
        }
        if (!empty($r['alertes'])) {
            $l[] = 'Remarques du plugin : ' . implode(' ; ', $r['alertes']);
        }
        if (!empty($r['source'])) {
            $l[] = 'Source : ' . $r['source'];
        }
        return implode("\n", $l);
    }

    public static function gouts() {
        $naime = [];
        $adore = [];
        foreach (repas::gouts() as $g) {
            if ($g['type'] == 'adore') {
                $adore[] = $g['nom'];
            } else {
                $naime[] = $g['nom'] . (!empty($g['remplace']) ? ' (remplacé par ' . $g['remplace'] . ')' : '');
            }
        }
        $l = ["N'aime pas : " . (empty($naime) ? 'rien' : implode(', ', $naime)), 'Adore : ' . (empty($adore) ? 'rien' : implode(', ', $adore))];
        if (class_exists('repasMemoire')) {
            $mem = trim(repasMemoire::texte());
            if ($mem !== '') {
                $l[] = $mem;
            }
        }
        return implode("\n", $l);
    }

    /** Résumé court pour le contexte (modèle sans outils) */
    public static function resume() {
        return self::jour('today', false) . "\n" . self::jour('tomorrow', false);
    }

    /**
     * Personne ne mange à la maison pour ce repas (couverts à 0 dans le plugin repas : plus compté dans les courses).
     * $moment : midi, soir ou journée ; $annuler = true remet les couverts automatiques.
     */
    public static function absence($date, $moment, $annuler = false) {
        if (!self::disponible()) {
            return 'Plugin repas absent.';
        }
        $date = trim((string)$date);
        $d = DateTime::createFromFormat('Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) {
            $t = strtotime($date !== '' ? $date : 'today');
            if ($t === false) {
                return 'Date illisible : ' . $date . ' (AAAA-MM-JJ).';
            }
            $date = date('Y-m-d', $t);
        }
        if ($date < date('Y-m-d')) {
            return 'Date passée : rien changé.';
        }
        $m = mb_strtolower(trim((string)$moment));
        $moments = in_array($m, ['journee', 'journée', 'jour', 'tous', ''], true) ? ['midi', 'soir'] : [$m];
        $done = [];
        $gam = '';
        foreach ($moments as $mo) {
            if (!in_array($mo, ['midi', 'soir'], true)) {
                return 'Moment invalide : ' . $moment . ' (midi, soir ou journée).';
            }
            repas::setCouverts($date, $mo, $annuler ? 'auto' : 0);
            $done[] = $mo;
            // un midi pris en gamelle (restes du soir d'avant) : la gamelle n'a plus lieu d'être
            if (!$annuler && $mo == 'midi' && method_exists('repas', 'menuRow') && method_exists('repas', 'delierMidi')) {
                $row = repas::menuRow($date, 'midi');
                if (is_array($row) && (int)($row['reste'] ?? 0) == 1 && !empty($row['source_jour'])) {
                    repas::delierMidi($date, true);
                    $gam = ', gamelle du ' . date('d/m', strtotime($row['source_jour'])) . ' soir annulée';
                }
            }
        }
        self::apresChangement($date, end($done));
        $quand = date('d/m', strtotime($date)) . ' ' . implode(' et ', $done);
        return $annuler
            ? 'Repas du ' . $quand . ' : couverts remis en automatique'
            : 'Repas du ' . $quand . ' retiré' . $gam;
    }

    /** Après un changement de menu ou de couverts : liste de courses de la semaine régénérée (articles cochés et ajoutés à la main gardés) et tuile à jour */
    private static function apresChangement($date, $moment) {
        try {
            if (class_exists('repasCourses') && method_exists('repasCourses', 'generer')) {
                $s0 = repas::semaine(0);
                $off = ($date > $s0['fin'] || ($date == $s0['fin'] && $moment == 'soir')) ? 1 : 0;
                repasCourses::generer($off ? repas::semaine(1)['debut'] : $s0['debut']);
            }
            if (method_exists('repas', 'refreshInfos')) {
                repas::refreshInfos();
            }
        } catch (Throwable $e) {
            log::add('ollamaAgent', 'warning', '[Repas] Courses non mises à jour : ' . $e->getMessage());
        }
    }

    /** Change le plat d'un repas : recette du carnet (nom ou numéro), ou une autre au hasard si $recette est vide */
    public static function changer($date, $moment, $recette = '') {
        if (!self::disponible() || !method_exists('repas', 'setMenu')) {
            return 'Plugin repas absent.';
        }
        $date = trim((string)$date);
        $d = DateTime::createFromFormat('Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) {
            $t = strtotime($date !== '' ? $date : 'today');
            if ($t === false) {
                return 'Date illisible : ' . $date . ' (AAAA-MM-JJ).';
            }
            $date = date('Y-m-d', $t);
        }
        if ($date < date('Y-m-d')) {
            return 'Date passée : rien changé.';
        }
        $m = mb_strtolower(trim((string)$moment));
        if (!in_array($m, ['midi', 'soir'], true)) {
            return 'Moment invalide : ' . $moment . ' (midi ou soir).';
        }
        $quand = date('d/m', strtotime($date)) . ' ' . $m;
        $recette = trim((string)$recette);
        try {
            if ($recette === '') {
                $c = repas::changerRepas($date, $m);
                self::apresChangement($date, $m);
                return 'Repas du ' . $quand . ' changé : ' . $c['nom'];
            }
            $r = null;
            if (ctype_digit(ltrim($recette, '#'))) {
                $r = repas::recette((int)ltrim($recette, '#'));
            } else { // nom exact d'abord ; sinon les recettes dont le nom ou les ingrédients contiennent tous les mots
                $n = repas::norm($recette);
                $cands = [];
                $all = repas::recettes();
                // pour choisir : celles que le plugin repas propose pour ce repas (plan, goûts, saison) ; s'il n'y en a aucune, toutes
                $compat = method_exists('repas', 'recettesCompatibles') ? array_column(repas::recettesCompatibles($m, $all, true, $date), 'id') : null;
                foreach ($all as $x) {
                    if (($x['type'] ?? 'plat') != 'plat') {
                        continue;
                    }
                    if (repas::norm($x['nom']) === $n) {
                        $r = $x;
                        $cands = [];
                        break;
                    }
                    if (($x['moment'] ?? 'tous') != $m && ($x['moment'] ?? 'tous') != 'tous') {
                        continue;
                    }
                    $hay = repas::norm($x['nom'] . ' ' . ($x['proteine'] ?? '') . ' ' . implode(' ', array_column($x['ingredients'] ?? [], 'n')));
                    $ok = $n !== '';
                    foreach (preg_split('/\s+/', $n) as $w) {
                        if ($w !== '' && (!method_exists('repas', 'singulier') || strpos($hay, repas::singulier($w)) === false) && strpos($hay, $w) === false) {
                            $ok = false;
                            break;
                        }
                    }
                    if ($ok) {
                        $cands[] = $x;
                    }
                }
                if ($r === null && $compat !== null) {
                    $bons = array_values(array_filter($cands, function ($x) use ($compat) {
                        return in_array($x['id'], $compat);
                    }));
                    if (!empty($bons)) {
                        $cands = $bons;
                    }
                }
                if ($r === null && count($cands) == 1) {
                    $r = $cands[0];
                } elseif ($r === null && count($cands) > 1) {
                    // plusieurs : les aimées d'abord, puis celles pas mangées depuis longtemps, les « pas aimée » à la fin
                    usort($cands, function ($p, $q) {
                        $ap = (int)($p['avis'] ?? 0);
                        $aq = (int)($q['avis'] ?? 0);
                        if ($ap !== $aq) {
                            return $aq <=> $ap;
                        }
                        return strcmp((string)($p['derniere_date'] ?? ''), (string)($q['derniere_date'] ?? ''));
                    });
                    $l = [];
                    $ids = [];
                    foreach (array_slice($cands, 0, 6) as $i => $x) {
                        $info = [];
                        if (!empty($x['temps'])) {
                            $info[] = $x['temps'] . ' min';
                        }
                        if ((int)($x['avis'] ?? 0) == 1) {
                            $info[] = 'aimée';
                        } elseif ((int)($x['avis'] ?? 0) == -1) {
                            $info[] = 'pas aimée';
                        }
                        $info[] = !empty($x['derniere_date']) ? 'mangée le ' . date('d/m', strtotime($x['derniere_date'])) : 'jamais mangée';
                        $l[] = ($i + 1) . '. ' . ($x['nom_adapte'] ?? $x['nom']) . ' (' . implode(', ', $info) . ')';
                        $ids[] = (int)$x['id'];
                    }
                    // ta réponse « 2 » (dans les 15 min) met la 2e au menu, sans repasser par l'IA
                    config::save('repas_choix', json_encode(['date' => $date, 'moment' => $m, 'ids' => $ids, 'ts' => time()]), 'ollamaAgent');
                    return '🍽️ ' . count($cands) . ' recettes avec « ' . $recette . ' » pour le ' . $quand . " :\n" . implode("\n", $l)
                        . (count($cands) > 6 ? "\n(et " . (count($cands) - 6) . ' autre(s))' : '') . "\nRéponds par le numéro.";
                }
            }
            if (!is_array($r) || empty($r['id'])) {
                return 'Recette introuvable dans le carnet : « ' . $recette . ' » (crée-la d\'abord, ou cherche avec repas_recettes).';
            }
            repas::setMenu($date, $m, (int)$r['id']);
            self::apresChangement($date, $m);
            return 'Repas du ' . $quand . ' : ' . $r['nom'];
        } catch (Throwable $e) {
            return 'Repas du ' . $quand . ' non changé : ' . $e->getMessage();
        }
    }

    /** Ta réponse « 2 » à la liste des recettes : met la 2e au menu. Texte de réponse, ou null si ce n'est pas une réponse à la liste */
    public static function choisir($text) {
        $p = ollamaAgent::configArray('repas_choix');
        if (!is_array($p) || time() - (int)($p['ts'] ?? 0) > 900 || !preg_match('/^\s*(?:la\s+|le\s+|n°\s*)?(\d)\s*[.!]?\s*$/iu', (string)$text, $mm)) {
            return null;
        }
        $n = (int)$mm[1];
        if ($n < 1 || $n > count($p['ids'])) {
            return 'Choisis un numéro entre 1 et ' . count($p['ids']) . '.';
        }
        config::remove('repas_choix', 'ollamaAgent');
        return '✅ ' . self::changer($p['date'], $p['moment'], '#' . $p['ids'][$n - 1]);
    }

    /**
     * Crée une recette dans le carnet du plugin repas (repas::saveRecette : le plugin vérifie et adapte au plan).
     * $a : nom, moment (midi|soir|tous), proteine, temps (min), ingredients (liste « 200 g blanc de poulet » ou texte), etapes, famille.
     */
    public static function creerRecette($a) {
        if (!method_exists('repas', 'saveRecette')) {
            return 'Le plugin repas ne permet pas encore de créer une recette (mets-le à jour).';
        }
        $nom = trim((string)($a['nom'] ?? ''));
        if ($nom === '') {
            return 'Il faut un nom de recette.';
        }
        foreach (repas::recettes() as $r) {
            if (repas::norm($r['nom']) === repas::norm($nom) && empty($a['remplacer'])) {
                return 'Recette « ' . $r['nom'] . ' » déjà au carnet (#' . $r['id'] . ').';
            }
        }
        $ings = $a['ingredients'] ?? '';
        if (is_array($ings)) {
            $ings = implode("\n", array_map(function ($x) {
                return is_array($x) ? trim(($x['q'] ?? '') . ' ' . ($x['u'] ?? '') . ' ' . ($x['n'] ?? '')) : trim((string)$x);
            }, $ings));
        }
        if (trim((string)$ings) === '') {
            return 'Il faut la liste des ingrédients.';
        }
        $etapes = $a['etapes'] ?? '';
        if (is_array($etapes)) {
            $n = 0;
            $etapes = implode("\n", array_map(function ($e) use (&$n) {
                $n++;
                return preg_match('/^\d+[.)]/', trim((string)$e)) ? trim((string)$e) : $n . '. ' . trim((string)$e);
            }, $etapes));
        }
        $proteine = (string)($a['proteine'] ?? 'autre');
        $id = repas::saveRecette([
            'nom' => $nom,
            'moment' => (string)($a['moment'] ?? 'tous'),
            'proteine' => isset(repas::$_proteines[$proteine]) ? $proteine : 'autre',
            'temps' => (string)($a['temps'] ?? ''),
            'ingredients_txt' => (string)$ings,
            'etapes' => (string)$etapes,
            'famille' => (string)($a['famille'] ?? ''),
            'source' => trim((string)($a['source'] ?? '')),
            'commentaire' => 'Créée par Majord\'IA à ta demande',
            'origine' => 'claude',
            'gamelle' => isset($a['gamelle']) ? (int)!empty($a['gamelle']) : 1,
        ]);
        $r = repas::recette($id);
        $out = 'Recette « ' . $nom . ' » ajoutée au carnet (#' . $id . ', ' . (is_array($r) ? ($r['moment'] == 'tous' ? 'midi ou soir' : $r['moment']) : '') . ').';
        if (is_array($r) && !empty($r['alertes'])) {
            $out .= ' Remarques du plugin repas : ' . implode(' ; ', array_map('strval', array_slice((array)$r['alertes'], 0, 5))) . '.';
        }
        if (is_array($r) && (!empty($r['ecarts_midi']) && !empty($r['ecarts_soir']))) {
            $out .= ' Hors plan : quantités adaptées par le plugin.';
        }
        return $out;
    }
}
