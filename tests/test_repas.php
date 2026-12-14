<?php
/* Création de recettes dans le carnet du plugin repas (plugin repas simulé) */
class repas {
    public static $_proteines = ['volaille' => 'Volaille', 'oeufs' => 'Œufs', 'autre' => 'Autre'];
    public static $db = [];
    public static function slot() {}
    public static function norm($s) { return mb_strtolower(trim((string)$s)); }
    public static function recettes() { return array_values(self::$db); }
    public static function recette($id) { return self::$db[$id] ?? null; }
    public static function saveRecette($r) {
        $id = count(self::$db) + 1;
        self::$db[$id] = ['id' => $id, 'nom' => $r['nom'], 'moment' => $r['moment'], 'proteine' => $r['proteine'], 'ing' => $r['ingredients_txt'], 'etapes' => $r['etapes'], 'origine' => $r['origine'], 'alertes' => [], 'ecarts_midi' => [], 'ecarts_soir' => []];
        return $id;
    }
}
require_once getenv('JT_ROOT') . '/plugins/ollamaAgent/core/class/ollamaAgent.class.php';
$ok = 0; $ko = 0;
function check($label, $cond, $detail = '') { global $ok, $ko; if ($cond) { $ok++; echo "  ok   $label\n"; } else { $ko++; echo "  ÉCHEC $label" . ($detail !== '' ? " → $detail" : '') . "\n"; } }

$r = ollamaAgentRepas::creerRecette(['nom' => 'Poulet crémeux aux poireaux', 'moment' => 'soir', 'proteine' => 'volaille', 'temps' => 30,
    'ingredients' => ['150 g blanc de poulet', '200 g poireaux', '5 cl crème légère'], 'etapes' => ['Émincer les poireaux', 'Cuire le poulet', 'Ajouter la crème']]);
check('recette créée dans le carnet', strpos($r, 'ajoutée au carnet (#1, soir)') !== false, $r);
check('ingrédients une ligne chacun, étapes numérotées', repas::$db[1]['ing'] === "150 g blanc de poulet\n200 g poireaux\n5 cl crème légère" && strpos(repas::$db[1]['etapes'], '2. Cuire le poulet') !== false, json_encode(repas::$db[1], JSON_UNESCAPED_UNICODE));
check('marquée comme créée par l\'IA', repas::$db[1]['origine'] === 'claude');
check('même nom : refusé, rien créé', strpos(ollamaAgentRepas::creerRecette(['nom' => 'poulet crémeux aux poireaux', 'ingredients' => ['x'], 'etapes' => ['y']]), 'existe déjà') !== false && count(repas::$db) == 1);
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
echo "Plusieurs conversations en cours\n";
config::save('ollama_url', 'http://127.0.0.1:' . getenv('MOCK_PORT'), 'ollamaAgent');
$b = new ollamaAgent(); $b->setEqType_name('ollamaAgent')->setName('Majordome')->setIsEnable(1); $b->setConfiguration('agent_type', 'majordome'); $b->save();
$ag2 = [(string)$a->getId() => $a, (string)$b->getId() => $b];
$last = ['agent' => $b->getId(), 'ts' => time() - 30, 'recent' => [
    (string)$a->getId() => ['ts' => time() - 120, 'reply' => 'Voici une recette de poulet aux poireaux pour 2.'],
    (string)$b->getId() => ['ts' => time() - 30, 'reply' => 'Il fait 20,5 °C au salon.'],
]];
check('« enregistre la » : à l\'agent Repas qui a proposé la recette, pas au dernier (Majordome)', ollamaAgentMessaging::followUp('enregistre la', $ag2, $last) === $a);
check('nouvelle demande courte : pas une suite, tri normal', ollamaAgentMessaging::followUp('allume le garage', $ag2, $last) === null);
$last['recent'][(string)$a->getId()]['ts'] = time() - 1200;
check('une seule conversation récente : directement à cet agent', ollamaAgentMessaging::followUp('et demain ?', $ag2, $last) === $b);
config::save('msg_last', json_encode(['33611111111' => ['agent' => $a->getId(), 'ts' => time() - 30, 'recent' => [(string)$a->getId() => ['ts' => time() - 30, 'reply' => 'Voici une recette.']]]]), 'ollamaAgent');
ollamaAgentMessaging::sendReply('⏳ Agent Repas réfléchit…', '33611111111@s.whatsapp.net', 'Agent Repas');
$r = ollamaAgent::configArray('msg_last')['33611111111']['recent'][(string)$a->getId()]['reply'] ?? '';
check('« ⏳ réfléchit… » ne remplace pas la réponse retenue', $r === 'Voici une recette.', $r);
config::save('msg_followup_min', 30, 'ollamaAgent');
check('délai de suite = réglage « suite sans mot d\'appel » (30 min)', ollamaAgentMessaging::followUp('enregistre la', $ag, ['agent' => $a->getId(), 'ts' => time() - 1200]) === $a);
config::save('msg_followup_min', 0, 'ollamaAgent');

echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
