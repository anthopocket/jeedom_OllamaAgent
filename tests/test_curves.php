<?php
/* Courbes de consommation des machines : relevés toutes les 10 s, fin de cycle, profil par programme */
require_once getenv('JT_ROOT') . '/plugins/ollamaAgent/core/class/ollamaAgent.class.php';
$ok = 0; $ko = 0;
function check($label, $cond, $detail = '') { global $ok, $ko; if ($cond) { $ok++; echo "  ok   $label\n"; } else { $ko++; echo "  ÉCHEC $label" . ($detail !== '' ? " → $detail" : '') . "\n"; } }

class fakeMachine {
    public $prog = 'Coton 40';
    public $state = 'Lavage';
    public function getId() { return 900; }
    public function getName() { return 'Lave-linge'; }
    public function getCmd($t, $lid) {
        $self = $this;
        if ($lid == 'prCodeTranslated') { return new class($self) { public $m; function __construct($m) { $this->m = $m; } function execCmd() { return $this->m->prog; } function getLogicalId() { return 'prCodeTranslated'; } }; }
        if ($lid == 'machine_state') { return new class($self) { public $m; function __construct($m) { $this->m = $m; } function execCmd() { return $this->m->state; } function getLogicalId() { return 'machine_state'; } }; }
        return null;
    }
}
$a = new ollamaAgent(); $a->setEqType_name('ollamaAgent')->setName('Agent Energie')->setIsEnable(1);
$a->setConfiguration('agent_type', 'energie'); $a->save();
$m = new fakeMachine();
$t = 1700000000;
// cycle : 15 min de chauffe à 2000 W, 30 min à 150 W, puis arrêt
for ($s = 0; $s < 45 * 60; $s += 10) {
    $a->curveSample($m, $s < 15 * 60 ? 2000 + ($s == 300 ? 300 : 0) : 150, $t + $s);
}
check('cycle en cours : pas encore mémorisé', ollamaAgent::cfgJson('en_curves_900', '{}') == []);
$m->state = 'Terminé';
for ($s = 45 * 60; $s < 47 * 60; $s += 10) {
    $a->curveSample($m, 1, $t + $s);
}
$all = ollamaAgent::cfgJson('en_curves_900', '{}');
$p = $all['Coton 40'] ?? null;
check('fin de cycle (puissance retombée + hOn « Terminé ») : profil gardé', is_array($p), json_encode($all));
check('durée réelle ~45 min', $p && abs($p['min'] - 45) <= 1, json_encode($p['min'] ?? null));
check('kWh intégrés ~0,57 (15 min à 2 kW + 30 min à 150 W)', $p && abs($p['kwh'] - 0.575) < 0.02, json_encode($p['kwh'] ?? null));
check('pic retenu (2 300 W)', $p && $p['peak'] == 2300);
check('courbe minute par minute (moyenne et pic)', $p && count($p['curve']) == 45 && $p['curve'][0][0] == 2000 && $p['curve'][5][1] == 2300 && $p['curve'][20][0] == 150, json_encode(array_slice($p['curve'] ?? [], 0, 6)));
$hw = ollamaAgent::curveHourly($p['curve']);
check('énergie heure par heure (Wh) : 1re heure ~575 Wh', count($hw) == 1 && abs($hw[0] - 575) < 15, json_encode($hw));
check('graphique SVG de la courbe', strpos(ollamaAgent::curveSvg($p['curve']), '<polyline') !== false);
// créneau : avec la courbe, le surplus de chaque heure ne couvre que la conso de cette heure
$rows = [['t' => 0, 'export' => 3000], ['t' => 3600, 'export' => 0]];
$flat = ollamaAgent::bestMachineSlot($rows, 2.0, 2, 7200, 0, 80);
$real = ollamaAgent::bestMachineSlot($rows, 2.0, 2, 7200, 0, 80, [500, 1500]);
check('courbe réelle : 1re heure 500 Wh, 2e 1500 Wh → le gros surplus de la 1re heure ne suffit plus', $flat['ok'] === true && $real['ok'] === false && $real['cover'] == 500, json_encode([$flat, $real]));
check('kWh appris aussi pour le choix du créneau', abs((ollamaAgent::cfgJson('en_learn_900', '{}')['Coton 40'] ?? 0) - 0.575) < 0.02);
// programme déjà connu : pas réenregistré
$m->state = 'Lavage';
for ($s = 0; $s < 30 * 60; $s += 10) { $a->curveSample($m, 900, $t + 5000 + $s); }
$m->state = 'Terminé'; $a->curveSample($m, 1, $t + 5000 + 30 * 60);
$p2 = ollamaAgent::cfgJson('en_curves_900', '{}')['Coton 40'] ?? null;
check('programme déjà connu : courbe et kWh inchangés', $p2 && $p2['n'] == 1 && $p2['min'] == $p['min'] && $p2['kwh'] == $p['kwh'] && (bool)preg_grep('/déjà connu : cycle non réenregistré/', log::$lines), json_encode($p2 ? [$p2['n'], $p2['min']] : null));
// cycle trop court ignoré
$m->prog = 'Essorage'; $m->state = 'Lavage';
$a->curveSample($m, 500, $t + 10000); $a->curveSample($m, 500, $t + 10060);
for ($s = 10070; $s < 10800; $s += 10) { $a->curveSample($m, 0, $t + $s); }
check('cycle trop court (< 5 min) : ignoré', !isset(ollamaAgent::cfgJson('en_curves_900', '{}')['Essorage']));
// pause en cours de cycle (trempage) : pas une fin
$m->prog = 'Laine'; $m->state = 'Lavage';
for ($s = 0; $s < 600; $s += 10) { $a->curveSample($m, 800, $t + 20000 + $s); }
for ($s = 600; $s < 1000; $s += 10) { $a->curveSample($m, 2, $t + 20000 + $s); }
for ($s = 1000; $s < 1600; $s += 10) { $a->curveSample($m, 800, $t + 20000 + $s); }
check('pause de 6 min (trempage) : le cycle continue', !isset(ollamaAgent::cfgJson('en_curves_900', '{}')['Laine']));

// sèche-linge : anti-froissage à 3 W pendant 40 min avant « Terminé » → gardé dans le cycle entier
$m->prog = 'Séchage'; $m->state = 'Séchage';
$t2 = $t + 50000;
for ($s = 0; $s < 60 * 60; $s += 10) { $a->curveSample($m, 900, $t2 + $s); }
for ($s = 3600; $s < 100 * 60; $s += 10) { $a->curveSample($m, 3, $t2 + $s); }
check('anti-froissage (40 min à 3 W) : le cycle continue tant que la machine est en marche', !isset(ollamaAgent::cfgJson('en_curves_900', '{}')['Séchage']));
$m->state = 'Terminé';
$a->curveSample($m, 3, $t2 + 100 * 60);
$sp = ollamaAgent::cfgJson('en_curves_900', '{}')['Séchage'] ?? null;
check('« Terminé » : cycle entier gardé (100 min, anti-froissage compris)', $sp && $sp['min'] == 100 && count($sp['curve']) == 100, json_encode($sp ? [$sp['min'], count($sp['curve'])] : null));
// démarrage par l'état, même à faible puissance (prise d'eau)
$m->prog = 'Rapide'; $m->state = 'Lavage';
$a->curveSample($m, 4, $t + 90000);
check('départ par l\'état « en marche » même à 4 W', ollamaAgent::cfgJson('en_cycle_' . $a->getId() . '_900', '') !== '');

check('programme + température : « Coton · 40 °C »', ollamaAgent::progWithTemp('Coton', '40') === 'Coton · 40 °C' && ollamaAgent::progWithTemp('Séchage', '') === 'Séchage' && ollamaAgent::progWithTemp('Coton', 'Froid') === 'Coton · Froid');

echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
