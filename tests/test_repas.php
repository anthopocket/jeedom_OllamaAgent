<?php
/* Création de recettes dans le carnet du plugin repas (plugin repas simulé) */
class repas {
    public static $_proteines = ['volaille' => 'Volaille', 'oeufs' => 'Œufs', 'autre' => 'Autre'];
    public static $db = [];
    public static function slot() {}
    public static $couverts = [];
    public static function setCouverts($j, $m, $v) { self::$couverts[$j . ' ' . $m] = $v; }
    public static $menu = [];
    public static function menuRow($j, $m) { return self::$menu[$j . ' ' . $m] ?? null; }
    public static function delierMidi($j, $vider = true) { self::$menu[$j . ' midi']['reste'] = 0; }
    public static function semaine($o = 0) { $d = date('Y-m-d', strtotime('+' . (7 * $o) . ' days')); return ['debut' => $d, 'fin' => date('Y-m-d', strtotime($d . ' +7 days'))]; }
    public static $compat = null;
    public static function recettesCompatibles($m, $all, $b, $j) { return self::$compat === null ? $all : array_values(array_filter($all, function ($r) { return in_array($r['id'], self::$compat); })); }
    public static $set = [];
    public static function setMenu($j, $m, $id, $t = null) { self::$set[$j . ' ' . $m] = $id; }
    public static function changerRepas($j, $m) { self::$set[$j . ' ' . $m] = 2; return self::$db[2]; }
    public static function norm($s) { return mb_strtolower(trim((string)$s)); }
    public static function recettes() { return array_values(self::$db); }
    public static function recette($id) { return self::$db[$id] ?? null; }
    public static function saveRecette($r) {
        $id = count(self::$db) + 1;
        self::$db[$id] = ['id' => $id, 'nom' => $r['nom'], 'moment' => $r['moment'], 'proteine' => $r['proteine'], 'ing' => $r['ingredients_txt'], 'etapes' => $r['etapes'], 'origine' => $r['origine'], 'alertes' => [], 'ecarts_midi' => [], 'ecarts_soir' => []];
        return $id;
    }
}
class repasCourses { public static $gen = []; public static function generer($d) { self::$gen[] = $d; } }
require_once getenv('JT_ROOT') . '/plugins/ollamaAgent/core/class/ollamaAgent.class.php';
$ok = 0; $ko = 0;
function check($label, $cond, $detail = '') { global $ok, $ko; if ($cond) { $ok++; echo "  ok   $label\n"; } else { $ko++; echo "  ÉCHEC $label" . ($detail !== '' ? " → $detail" : '') . "\n"; } }

$r = ollamaAgentRepas::creerRecette(['nom' => 'Poulet crémeux aux poireaux', 'moment' => 'soir', 'proteine' => 'volaille', 'temps' => 30,
    'ingredients' => ['150 g blanc de poulet', '200 g poireaux', '5 cl crème légère'], 'etapes' => ['Émincer les poireaux', 'Cuire le poulet', 'Ajouter la crème']]);
check('recette créée dans le carnet', strpos($r, 'ajoutée au carnet (#1, soir)') !== false, $r);
check('ingrédients une ligne chacun, étapes numérotées', repas::$db[1]['ing'] === "150 g blanc de poulet\n200 g poireaux\n5 cl crème légère" && strpos(repas::$db[1]['etapes'], '2. Cuire le poulet') !== false, json_encode(repas::$db[1], JSON_UNESCAPED_UNICODE));
check('marquée comme créée par l\'IA', repas::$db[1]['origine'] === 'claude');
check('même nom : rien créé, « déjà au carnet »', strpos(ollamaAgentRepas::creerRecette(['nom' => 'poulet crémeux aux poireaux', 'ingredients' => ['x'], 'etapes' => ['y']]), 'déjà au carnet (#1)') !== false && count(repas::$db) == 1);
check('protéine inconnue → autre', strpos(ollamaAgentRepas::creerRecette(['nom' => 'Omelette', 'proteine' => 'dragon', 'ingredients' => ['2 oeufs'], 'etapes' => ['Battre']]), '#2') !== false && repas::$db[2]['proteine'] === 'autre');
check('sans ingrédients : refusé', strpos(ollamaAgentRepas::creerRecette(['nom' => 'Vide', 'etapes' => ['x']]), 'ingrédients') !== false);

// bloc d'actions de Claude
$a = new ollamaAgent(); $a->setEqType_name('ollamaAgent')->setName('Agent Repas')->setIsEnable(1);
$a->setConfiguration('agent_type', 'repas'); $a->setConfiguration('repas_enable', 1); $a->save();
$run = new ReflectionMethod($a, 'runClaudeActions'); $run->setAccessible(true);
list($clean, $done) = $run->invoke($a, "Voici ta recette.\n```actions\n[{\"faire\":\"recette\",\"nom\":\"Curry de pois chiches\",\"moment\":\"midi\",\"proteine\":\"autre\",\"ingredients\":[\"150 g pois chiches\"],\"etapes\":[\"Cuire\"]}]\n```", []);
check('Claude : le bloc « recette » crée la recette (si le plugin repas est autorisé)', $clean === 'Voici ta recette.' && (count(repas::$db) == 3 || strpos(implode(' ', $done), 'non autorisé') !== false), json_encode([$done, count(repas::$db)], JSON_UNESCAPED_UNICODE));

// « @agent enregistre-la » juste après : même agent
$ag = [(string)$a->getId() => $a];
check('suite courte juste après : même agent', ollamaAgentMessaging::followUp('enregistre la', $ag, ['agent' => $a->getId(), 'ts' => time() - 60]) === $a);
check('trop tard (20 min) : pas de suite', ollamaAgentMessaging::followUp('enregistre la', $ag, ['agent' => $a->getId(), 'ts' => time() - 1200]) === null);
check('message long : l\'IA choisit', ollamaAgentMessaging::followUp('quelle est la température du salon et de la chambre ce soir', $ag, ['agent' => $a->getId(), 'ts' => time() - 60]) === null);
config::save('msg_followup_min', 15, 'ollamaAgent');
config::save('msg_last', json_encode(['33600000000' => ['agent' => $a->getId(), 'ts' => time() - 3600]]), 'ollamaAgent');
check('sans mot d\'appel, 1 h après : ignoré', ollamaAgentMessaging::isCalled('enregistre la', '33600000000@s.whatsapp.net', $ag)[0] === false);
ollamaAgentMessaging::sendReply('Voici ta recette.', '33600000000@s.whatsapp.net', 'Repas');
check('sans mot d\'appel juste après la réponse (même si la recette a mis longtemps) : pris', ollamaAgentMessaging::isCalled('enregistre la', '33600000000@s.whatsapp.net', $ag)[0] === true);
config::save('msg_followup_min', 0, 'ollamaAgent');
config::save('msg_followup_min', 30, 'ollamaAgent');
check('délai de suite = réglage « suite sans mot d\'appel » (30 min)', ollamaAgentMessaging::followUp('enregistre la', $ag, ['agent' => $a->getId(), 'ts' => time() - 1200]) === $a);
config::save('msg_followup_min', 0, 'ollamaAgent');
$mj = new ollamaAgent(); $mj->setEqType_name('ollamaAgent')->setName('Majordone')->setIsEnable(1); $mj->setConfiguration('agent_type', 'majordome'); $mj->setConfiguration('msg_enable', 0); $mj->save();
check('« @majordome » vers un agent sans messagerie : repéré (pas envoyé à un autre)', ollamaAgentMessaging::namedButClosed('@majordome je pars', $ag) === $mj && ollamaAgentMessaging::namedButClosed('@majordone je pars', $ag) === $mj && ollamaAgentMessaging::namedButClosed('je pars', $ag) === null);
$mj3 = new ollamaAgent(); $mj3->setEqType_name('ollamaAgent')->setName('Majordome 2')->setIsEnable(1); $mj3->setConfiguration('agent_type', 'majordome'); $mj3->save();
check('nouveau majordome : messagerie cochée d\'office', $mj3->getConfiguration('msg_enable') == 1);
echo "Changer le plat d'un repas\n";
$jeudi = date('Y-m-d', strtotime('+2 day'));
$r = ollamaAgentRepas::changer($jeudi, 'soir', 'poulet crémeux');
check('après le changement : liste de courses de la semaine régénérée', repasCourses::$gen === [date('Y-m-d')], json_encode(repasCourses::$gen));
check('par le nom (partiel) : recette mise au menu', repas::$set[$jeudi . ' soir'] === 1 && strpos($r, 'Poulet crémeux aux poireaux') !== false, $r);
$r = ollamaAgentRepas::changer($jeudi, 'midi', '#2');
check('par le numéro', repas::$set[$jeudi . ' midi'] === 2, $r);
$r = ollamaAgentRepas::changer($jeudi, 'midi', '');
check('vide : une autre au hasard', strpos($r, 'changé : Omelette') !== false, $r);
check('introuvable : rien changé', strpos(ollamaAgentRepas::changer($jeudi, 'soir', 'Moules frites'), 'introuvable') !== false);
check('date passée : rien changé', strpos(ollamaAgentRepas::changer('2020-01-01', 'soir', '#1'), 'passée') !== false);
repas::$db[10] = ['id' => 10, 'nom' => 'Moules à la crème', 'moment' => 'soir', 'avis' => 0, 'derniere_date' => '2026-11-02', 'ingredients' => [['n' => 'moules']]];
repas::$db[11] = ['id' => 11, 'nom' => 'Moules au curry', 'moment' => 'tous', 'avis' => 1, 'temps' => 25, 'ingredients' => [['n' => 'moules']]];
repas::$db[12] = ['id' => 12, 'nom' => 'Paella', 'moment' => 'soir', 'avis' => 0, 'ingredients' => [['n' => 'moules'], ['n' => 'riz']]];
repas::$db[13] = ['id' => 13, 'nom' => 'Moules du midi', 'moment' => 'midi', 'ingredients' => [['n' => 'moules']]];
repas::$set = [];
$r = ollamaAgentRepas::changer($jeudi, 'soir', 'moules');
check('plusieurs recettes avec l\'ingrédient : rien changé, liste pour choisir', empty(repas::$set) && strpos($r, '🍽️ 3 recettes') === 0 && strpos($r, 'Réponds par le numéro') !== false, $r);
check('liste : aimée d\'abord, nom ou ingrédient, pas celles du midi seulement', strpos($r, "1. Moules au curry (25 min, aimée") !== false && strpos($r, 'Paella') !== false && strpos($r, 'Moules du midi') === false && strpos($r, 'Moules à la crème (mangée le 02/11)') !== false, $r);
check('réponse « 9 » : hors liste', strpos(ollamaAgentRepas::choisir('9'), 'entre 1 et 3') !== false && empty(repas::$set));
check('réponse sans rapport : pas une réponse à la liste', ollamaAgentRepas::choisir('quel temps demain') === null);
$r = ollamaAgentRepas::choisir('1');
check('réponse « 1 » : la 1re au menu', repas::$set[$jeudi . ' soir'] === 11 && strpos($r, '✅') === 0, $r);
check('liste utilisée : « 1 » ne compte plus', ollamaAgentRepas::choisir('1') === null);
repas::$compat = [10, 13]; repas::$set = [];
$r = ollamaAgentRepas::changer($jeudi, 'soir', 'moules');
check('une seule compatible avec le plan et les goûts : mise au menu sans liste', repas::$set[$jeudi . ' soir'] === 10, $r);
repas::$compat = [99]; repas::$set = [];
check('aucune compatible : la liste de toutes', strpos(ollamaAgentRepas::changer($jeudi, 'soir', 'moules'), '🍽️ 3 recettes') === 0);
repas::$compat = null;
check('nom exact : pas de liste', strpos(ollamaAgentRepas::changer($jeudi, 'soir', 'Paella'), 'Repas du') === 0 && repas::$set[$jeudi . ' soir'] === 12);
foreach ([10, 11, 12, 13] as $i) unset(repas::$db[$i]);
repas::$set = [];
list($clean, $done) = $run->invoke($a, "C'est fait.\n```actions\n[{\"faire\":\"recette\",\"nom\":\"Moules marinières\",\"moment\":\"soir\",\"proteine\":\"autre\",\"ingredients\":[\"500 g moules\"],\"etapes\":[\"Cuire\"]},{\"faire\":\"changer_repas\",\"date\":\"$jeudi\",\"moment\":\"soir\",\"recette\":\"Moules marinières\"}]\n```", []);
check('Claude : recette créée puis mise au menu du jeudi soir, dans la même réponse', isset(repas::$set[$jeudi . ' soir']) && repas::$db[repas::$set[$jeudi . ' soir']]['nom'] === 'Moules marinières', json_encode([$done, repas::$set], JSON_UNESCAPED_UNICODE));
echo "Claude : le détail des jours cités\n";
$jc = ollamaAgent::joursCites('Donne-moi la recette des moules de jeudi soir');
$dj = (4 - (int)date('N') + 7) % 7;
check('« jeudi » → la date du prochain jeudi', $jc === [date('Y-m-d', strtotime('+' . ($dj == 0 ? 7 : $dj) . ' days'))], json_encode($jc));
check('« demain midi » et « après-demain »', ollamaAgent::joursCites('demain midi') === [date('Y-m-d', strtotime('+1 day'))] && ollamaAgent::joursCites('et après-demain ?') === [date('Y-m-d', strtotime('+2 days'))]);
check('« le 25/12 » passé → l\'an prochain ; rien de cité → rien', count(ollamaAgent::joursCites('menu du 15/01')) == 1 && ollamaAgent::joursCites('qu\'est-ce qu\'on mange ce soir') === []);
echo "Départ : repas pas pris à la maison\n";
$demain = date('Y-m-d', strtotime('+1 day'));
$r = ollamaAgentRepas::absence($demain, 'journée');
check('journée : midi et soir à 0 couvert', (repas::$couverts[$demain . ' midi'] ?? null) === 0 && (repas::$couverts[$demain . ' soir'] ?? null) === 0 && strpos($r, 'retiré') !== false, $r);
$apres = date('Y-m-d', strtotime('+2 day'));
repas::$menu[$apres . ' midi'] = ['reste' => 1, 'source_jour' => $demain];
$r = ollamaAgentRepas::absence($apres, 'midi');
check('midi en gamelle retiré : la gamelle du soir d\'avant est annulée', repas::$menu[$apres . ' midi']['reste'] === 0 && strpos($r, 'gamelle du ' . date('d/m', strtotime($demain)) . ' soir annulée') !== false, $r);
$r = ollamaAgentRepas::absence($demain, 'soir', true);
check('annuler : couverts automatiques', (repas::$couverts[$demain . ' soir'] ?? null) === 'auto', $r);
check('date passée : rien changé', strpos(ollamaAgentRepas::absence('2020-01-01', 'soir'), 'passée') !== false);
$mjr = new ollamaAgent(); $mjr->setEqType_name('ollamaAgent')->setName('Majordome repas')->setIsEnable(1); $mjr->setConfiguration('agent_type', 'majordome'); $mjr->save();
check('le Majordome peut retirer un repas sans la case repas', $mjr->canSetMeals() && !$mjr->repasEnabled());
list($clean, $done) = $run->invoke($mjr, "Bon voyage.\n```actions\n[{\"faire\":\"absence_repas\",\"date\":\"$demain\",\"moment\":\"midi\"}]\n```", []);
check('Claude : le bloc « absence_repas » retire le repas', $clean === 'Bon voyage.' && (repas::$couverts[$demain . ' midi'] ?? null) === 0, json_encode($done, JSON_UNESCAPED_UNICODE));
check('« merci », « ok super », « 👍 » : pas une demande', ollamaAgentMessaging::isThanks('Merci') && ollamaAgentMessaging::isThanks('ok super !') && ollamaAgentMessaging::isThanks('👍') && ollamaAgentMessaging::isThanks('@majordome merci'));
check('une vraie demande n\'est pas un merci', !ollamaAgentMessaging::isThanks('merci de lancer la machine') && !ollamaAgentMessaging::isThanks('ok lance la machine'));

echo "« Enregistre la recette » reconnu\n";
check('« enregistre-la »', ollamaAgent::asksToSaveRecipe('@repas enregistre-la'));
check('« sauvegarde les 2 recettes »', ollamaAgent::asksToSaveRecipe('sauvegarde les 2 recettes'));
check('« ajoute-la au carnet »', ollamaAgent::asksToSaveRecipe('ajoute la au carnet stp'));
check('« c\'est quoi ce soir ? » : non', !ollamaAgent::asksToSaveRecipe('c\'est quoi ce soir ?'));
check('« met une recette de moules pour jeudi soir » : pas « enregistrer », mais un repas à mettre au menu', !ollamaAgent::asksToSaveRecipe('@majordome met une recette de moules pour jeudi soir') && ollamaAgent::asksToPlaceMeal('@majordome met une recette de moules pour jeudi soir'));
check('« change le repas de demain midi » : repas à changer', ollamaAgent::asksToPlaceMeal('change le repas de demain midi'));
check('« enregistre la recette des moules » : enregistrer', ollamaAgent::asksToSaveRecipe('enregistre la recette des moules'));
check('« quelles recettes j\'ai au carnet avec du poulet ? » : une question, rien à enregistrer', !ollamaAgent::asksToSaveRecipe('Quelles recettes j\'ai au carnet avec du poulet pour le soir ?'));
check('« tu peux enregistrer celle-là ? » : enregistrer', ollamaAgent::asksToSaveRecipe('tu peux enregistrer celle-là ?'));
check('« qu\'est-ce qu\'on mange jeudi soir ? » : rien à changer', !ollamaAgent::asksToPlaceMeal('qu\'est-ce qu\'on mange jeudi soir ?'));
check('« mets 2 couverts jeudi soir » / « je mange dehors demain midi » : pas un plat à changer', !ollamaAgent::asksToPlaceMeal('mets 2 couverts jeudi soir') && !ollamaAgent::asksToPlaceMeal('mets moi absent demain midi'));

echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
