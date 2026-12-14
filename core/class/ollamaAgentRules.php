<?php
/* Règles « SI condition ALORS action SINON action » écrites par l'utilisateur.
 * Calcul pur (sans Jeedom) : découpage, lecture, évaluation. Jamais d'eval PHP.
 *
 * Condition : surplus >= 800 ET batterie_pleine
 *             heure entre 11h et 15h OU NON present
 *             #[Maison][PAC][Mode]# = "Confort"
 *             (surplus + puissance_voiture) / 230 > 6
 * Actions (séparées par « ; ») :
 *             #[Salle de bain][Chauffe-eau][Consigne]# = 65     → consigne (envoyée seulement si elle change)
 *             #[Piscine][Pompe][On]#                            → commande lancée quand la condition change
 *             message "Batterie pleine, chauffe-eau à 65"       → message (quand la condition change), {surplus} remplacé
 *             journal "texte"                                   → journal seulement
 *             rien
 */

class ollamaAgentRulesError extends Exception {
}

class ollamaAgentRules {

    const KEYWORDS = ['et' => 'and', 'and' => 'and', 'ou' => 'or', 'or' => 'or', 'non' => 'not', 'not' => 'not', 'pas' => 'not',
        'vrai' => 'true', 'true' => 'true', 'oui' => 'true', 'faux' => 'false', 'false' => 'false', 'entre' => 'between'];
    const FUNCS = ['min', 'max', 'arrondi', 'abs'];

    /* ---------- Découpage ---------- */

    public static function fold($s) {
        $s = mb_strtolower(trim((string)$s));
        return strtr($s, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'à' => 'a', 'â' => 'a', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c']);
    }

    /** Liste de jetons [type, valeur, texte d'origine] */
    public static function tokenize($s) {
        $s = (string)$s;
        $out = [];
        $i = 0;
        $n = strlen($s);
        while ($i < $n) {
            $ch = $s[$i];
            if (ctype_space($ch)) {
                $i++;
                continue;
            }
            $rest = substr($s, $i);
            if ($ch === '#') {
                $j = strpos($s, '#', $i + 1);
                if ($j === false) {
                    throw new ollamaAgentRulesError('commande non fermée : il manque un # après ' . mb_substr($rest, 0, 30));
                }
                $out[] = ['cmd', substr($s, $i, $j - $i + 1), substr($s, $i, $j - $i + 1)];
                $i = $j + 1;
                continue;
            }
            if ($ch === '"' || strncmp($rest, '«', 2) === 0 || strncmp($rest, '“', 3) === 0) {
                $close = $ch === '"' ? '"' : (strncmp($rest, '«', 2) === 0 ? '»' : '”');
                $start = $i + ($ch === '"' ? 1 : strlen(strncmp($rest, '«', 2) === 0 ? '«' : '“'));
                $j = strpos($s, $close, $start);
                if ($j === false) {
                    throw new ollamaAgentRulesError('texte non fermé : il manque ' . $close);
                }
                $out[] = ['str', trim(substr($s, $start, $j - $start)), substr($s, $i, $j + strlen($close) - $i)];
                $i = $j + strlen($close);
                continue;
            }
            // heure : 14h30, 6h, 14:30
            if (preg_match('/^(\d{1,2})(?:h(\d{2})?|:(\d{2}))(?![\p{L}\d])/u', $rest, $m)) {
                $out[] = ['num', (int)$m[1] * 100 + (int)(($m[2] ?? '') !== '' ? $m[2] : ($m[3] ?? 0)), $m[0]];
                $i += strlen($m[0]);
                continue;
            }
            if (preg_match('/^\d+(?:[.,]\d+)?/', $rest, $m)) {
                $v = (float)str_replace(',', '.', $m[0]);
                $i += strlen($m[0]);
                // unité facultative (ignorée), kW → W
                if (preg_match('/^\s*(kwh|kw|wh|w|%|°c|°|a|v|min)(?![\p{L}\d_])/iu', substr($s, $i), $u)) {
                    if (strtolower($u[1]) === 'kw') {
                        $v *= 1000;
                    }
                    $i += strlen($u[0]);
                }
                $out[] = ['num', $v, $m[0]];
                continue;
            }
            if (preg_match('/^[\p{L}_][\p{L}\p{N}_]*/u', $rest, $m)) {
                $w = self::fold($m[0]);
                if (isset(self::KEYWORDS[$w])) {
                    $out[] = ['kw', self::KEYWORDS[$w], $m[0]];
                } else {
                    $out[] = ['id', $w, $m[0]];
                }
                $i += strlen($m[0]);
                continue;
            }
            foreach (['>=', '<=', '!=', '<>', '==', '≥', '≤', '≠', '&&', '||', '=', '>', '<', '+', '-', '*', '/', '(', ')', ',', '!'] as $op) {
                if (strncmp($rest, $op, strlen($op)) === 0) {
                    $norm = ['≥' => '>=', '≤' => '<=', '≠' => '!=', '<>' => '!=', '==' => '=', '&&' => 'and', '||' => 'or', '!' => 'not'][$op] ?? $op;
                    $out[] = in_array($norm, ['and', 'or', 'not'], true) ? ['kw', $norm, $op] : ['op', $norm, $op];
                    $i += strlen($op);
                    continue 2;
                }
            }
            throw new ollamaAgentRulesError('caractère incompris : « ' . mb_substr($rest, 0, 1) . ' »');
        }
        return $out;
    }

    /* ---------- Lecture (arbre) ---------- */

    private $t = [];
    private $p = 0;

    public static function parse($s) {
        $s = trim((string)$s);
        if ($s === '') {
            throw new ollamaAgentRulesError('condition vide (écris VRAI pour « toujours »)');
        }
        $r = new self();
        $r->t = self::tokenize($s);
        $r->p = 0;
        $ast = $r->pOr();
        if ($r->p < count($r->t)) {
            throw new ollamaAgentRulesError('je ne comprends pas la suite : « ' . $r->t[$r->p][2] . ' »');
        }
        return $ast;
    }

    private function peek($type = null, $val = null) {
        $tk = $this->t[$this->p] ?? null;
        if ($tk === null || ($type !== null && $tk[0] !== $type) || ($val !== null && $tk[1] !== $val)) {
            return null;
        }
        return $tk;
    }

    private function eat($type, $val = null) {
        $tk = $this->peek($type, $val);
        if ($tk !== null) {
            $this->p++;
        }
        return $tk;
    }

    private function pOr() {
        $a = $this->pAnd();
        while ($this->eat('kw', 'or')) {
            $a = ['or', $a, $this->pAnd()];
        }
        return $a;
    }

    private function pAnd() {
        $a = $this->pNot();
        while ($this->eat('kw', 'and')) {
            $a = ['and', $a, $this->pNot()];
        }
        return $a;
    }

    private function pNot() {
        if ($this->eat('kw', 'not')) {
            return ['not', $this->pNot()];
        }
        return $this->pCmp();
    }

    private function pCmp() {
        $a = $this->pSum();
        if ($this->eat('kw', 'between')) {
            $lo = $this->pSum();
            if (!$this->eat('kw', 'and')) {
                throw new ollamaAgentRulesError('« entre » s\'écrit : x entre A et B');
            }
            return ['between', $a, $lo, $this->pSum()];
        }
        foreach (['>=', '<=', '!=', '=', '>', '<'] as $op) {
            if ($this->eat('op', $op)) {
                return ['cmp', $op, $a, $this->pSum()];
            }
        }
        return $a;
    }

    private function pSum() {
        $a = $this->pMul();
        while (($tk = $this->peek('op')) !== null && in_array($tk[1], ['+', '-'], true)) {
            $this->p++;
            $a = ['bin', $tk[1], $a, $this->pMul()];
        }
        return $a;
    }

    private function pMul() {
        $a = $this->pAtom();
        while (($tk = $this->peek('op')) !== null && in_array($tk[1], ['*', '/'], true)) {
            $this->p++;
            $a = ['bin', $tk[1], $a, $this->pAtom()];
        }
        return $a;
    }

    private function pAtom() {
        $tk = $this->t[$this->p] ?? null;
        if ($tk === null) {
            throw new ollamaAgentRulesError('la condition s\'arrête trop tôt');
        }
        $this->p++;
        switch ($tk[0]) {
            case 'num':
                return ['n', $tk[1]];
            case 'str':
                return ['s', $tk[1]];
            case 'cmd':
                return ['c', $tk[1]];
            case 'kw':
                if ($tk[1] === 'true' || $tk[1] === 'false') {
                    return ['n', $tk[1] === 'true' ? 1 : 0];
                }
                break;
            case 'id':
                if (in_array($tk[1], self::FUNCS, true) && $this->eat('op', '(')) {
                    $args = [$this->pSum()];
                    while ($this->eat('op', ',')) {
                        $args[] = $this->pSum();
                    }
                    if (!$this->eat('op', ')')) {
                        throw new ollamaAgentRulesError('parenthèse non fermée après ' . $tk[2]);
                    }
                    return ['f', $tk[1], $args];
                }
                return ['v', $tk[1], $tk[2]];
            case 'op':
                if ($tk[1] === '(') {
                    $e = $this->pOr();
                    if (!$this->eat('op', ')')) {
                        throw new ollamaAgentRulesError('parenthèse non fermée');
                    }
                    return $e;
                }
                if ($tk[1] === '-') {
                    return ['bin', '-', ['n', 0], $this->pAtom()];
                }
                break;
        }
        throw new ollamaAgentRulesError('« ' . $tk[2] . ' » mal placé');
    }

    /* ---------- Évaluation ---------- */

    /**
     * $ctx = ['var' => fn(nom) → valeur|null (null = inconnue), 'cmd' => fn('#…#') → valeur (lève une erreur si introuvable)]
     * $trace reçoit les valeurs lues (pour « Tester »).
     */
    public static function evaluate($ast, $ctx, &$trace = []) {
        switch ($ast[0]) {
            case 'n':
            case 's':
                return $ast[1];
            case 'v':
                $v = ($ctx['var'])($ast[1]);
                if ($v === null) {
                    return $ast[2]; // mot inconnu : lu comme du texte (ex. = Charging)
                }
                $trace[$ast[1]] = $v;
                return $v;
            case 'c':
                $v = ($ctx['cmd'])($ast[1]);
                $trace[$ast[1]] = $v;
                return $v;
            case 'f':
                $a = array_map(function ($x) use ($ctx, &$trace) {
                    return self::num(self::evaluate($x, $ctx, $trace));
                }, $ast[2]);
                switch ($ast[1]) {
                    case 'min':
                        return min($a);
                    case 'max':
                        return max($a);
                    case 'abs':
                        return abs($a[0]);
                    case 'arrondi':
                        return round($a[0], (int)($a[1] ?? 0));
                }
                return 0;
            case 'not':
                return self::truthy(self::evaluate($ast[1], $ctx, $trace)) ? 0 : 1;
            case 'and':
                // les deux côtés sont lus (trace complète pour « Tester »)
                $l = self::truthy(self::evaluate($ast[1], $ctx, $trace));
                $r = self::truthy(self::evaluate($ast[2], $ctx, $trace));
                return $l && $r ? 1 : 0;
            case 'or':
                $l = self::truthy(self::evaluate($ast[1], $ctx, $trace));
                $r = self::truthy(self::evaluate($ast[2], $ctx, $trace));
                return $l || $r ? 1 : 0;
            case 'bin':
                $l = self::num(self::evaluate($ast[2], $ctx, $trace));
                $r = self::num(self::evaluate($ast[3], $ctx, $trace));
                switch ($ast[1]) {
                    case '+':
                        return $l + $r;
                    case '-':
                        return $l - $r;
                    case '*':
                        return $l * $r;
                    case '/':
                        return $r == 0 ? 0 : $l / $r;
                }
                return 0;
            case 'cmp':
                return self::compare($ast[1], self::evaluate($ast[2], $ctx, $trace), self::evaluate($ast[3], $ctx, $trace)) ? 1 : 0;
            case 'between':
                $x = self::evaluate($ast[1], $ctx, $trace);
                $lo = self::num(self::evaluate($ast[2], $ctx, $trace));
                $hi = self::num(self::evaluate($ast[3], $ctx, $trace));
                $x = self::num($x);
                // « heure entre 22h et 6h » passe minuit
                return ($lo <= $hi ? ($x >= $lo && $x <= $hi) : ($x >= $lo || $x <= $hi)) ? 1 : 0;
        }
        return 0;
    }

    public static function isNum($v) {
        return is_bool($v) || is_int($v) || is_float($v) || (is_string($v) && is_numeric(str_replace(',', '.', trim($v))));
    }

    public static function num($v) {
        if (is_bool($v)) {
            return $v ? 1 : 0;
        }
        return self::isNum($v) ? (float)str_replace(',', '.', trim((string)$v)) : 0;
    }

    public static function truthy($v) {
        if (self::isNum($v)) {
            return self::num($v) != 0;
        }
        $f = self::fold($v);
        return $f !== '' && !in_array($f, ['non', 'faux', 'false', 'off', 'aucun', 'aucune'], true);
    }

    public static function compare($op, $a, $b) {
        if (self::isNum($a) && self::isNum($b)) {
            $a = self::num($a);
            $b = self::num($b);
        } else {
            $a = self::fold($a);
            $b = self::fold($b);
        }
        switch ($op) {
            case '=':
                return $a == $b;
            case '!=':
                return $a != $b;
            case '>':
                return $a > $b;
            case '<':
                return $a < $b;
            case '>=':
                return $a >= $b;
            case '<=':
                return $a <= $b;
        }
        return false;
    }

    /* ---------- Actions ---------- */

    /** Coupe sur « ; » et les retours à la ligne, hors textes et commandes */
    public static function splitActions($s) {
        $parts = [];
        $cur = '';
        $in = null;
        foreach (preg_split('//u', (string)$s, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
            if ($in !== null) {
                $cur .= $ch;
                if ($ch === $in) {
                    $in = null;
                }
                continue;
            }
            if ($ch === '"' || $ch === '#') {
                $in = $ch;
            } elseif ($ch === '«') {
                $in = '»';
            }
            if ($ch === ';' || $ch === "\n") {
                $parts[] = trim($cur);
                $cur = '';
                continue;
            }
            $cur .= $ch;
        }
        $parts[] = trim($cur);
        return array_values(array_filter($parts, function ($p) {
            return $p !== '';
        }));
    }

    /**
     * Liste d'actions : ['set', '#cmd#', arbre] | ['run', '#cmd#'] | ['message', texte] | ['journal', texte]
     */
    public static function parseActions($s) {
        $out = [];
        foreach (self::splitActions($s) as $a) {
            $f = self::fold($a);
            if ($f === 'rien') {
                continue;
            }
            if (preg_match('/^(message|journal)\s*:?\s*(.+)$/isu', $a, $m)) {
                $txt = trim($m[2]);
                if (preg_match('/^(?:"(.*)"|«(.*)»|“(.*)”)$/su', $txt, $q)) {
                    $txt = trim(implode('', array_slice($q, 1)));
                }
                if ($txt === '') {
                    throw new ollamaAgentRulesError(self::fold($m[1]) . ' vide');
                }
                $out[] = [self::fold($m[1]), $txt];
                continue;
            }
            if (preg_match('/^(#[^#]+#)\s+au\s+(moins|plus)\s+(.+)$/isu', $a, $m)) {
                $out[] = [self::fold($m[2]) === 'moins' ? 'min' : 'max', $m[1], self::parse($m[3])];
                continue;
            }
            if (preg_match('/^(#[^#]+#)\s*(?:=|:=|←|->)\s*(.+)$/su', $a, $m)) {
                try {
                    $ast = self::parse($m[2]);
                } catch (ollamaAgentRulesError $e) {
                    // plusieurs mots sans calcul (ex. Charger only) : un texte, pour une commande à choix
                    if (!preg_match('/^[\p{L}\p{N} _\'.-]+$/u', trim($m[2]))) {
                        throw $e;
                    }
                    $ast = ['s', trim($m[2])];
                }
                $out[] = ['set', $m[1], $ast];
                continue;
            }
            if (preg_match('/^#[^#]+#$/', $a)) {
                $out[] = ['run', $a];
                continue;
            }
            if (preg_match('/^[\p{L}_][\p{L}\p{N}_]*$/u', $a)) {
                $out[] = ['do', self::fold($a)];
                continue;
            }
            throw new ollamaAgentRulesError('action incomprise : « ' . mb_substr($a, 0, 60) . ' » (attendu : #commande#, #commande# = valeur, #commande# au moins valeur, message "…", une action nommée ou rien)');
        }
        return $out;
    }

    /** Variables qui sont des heures (1430 → 14h30 dans les messages) */
    const HOUR_VARS = ['heure', 'pleine_a', 'heure_prechauffage', 'machine_creneau', 'machine_meilleur', 'machine_limite'];

    /** Remplace {variable} dans un message */
    public static function fill($text, $ctx) {
        return preg_replace_callback('/\{([\p{L}_][\p{L}\p{N}_]*)\}/u', function ($m) use ($ctx) {
            $name = self::fold($m[1]);
            $v = ($ctx['var'])($name);
            if ($v === null) {
                return $m[0];
            }
            if (in_array($name, self::HOUR_VARS, true) && self::isNum($v)) {
                $n = (int)self::num($v);
                return sprintf('%dh%02d', intdiv($n, 100), $n % 100);
            }
            return self::isNum($v) ? (string)round(self::num($v), 1) : (string)$v;
        }, (string)$text);
    }

    /** Commandes et variables citées (pour la vérification) */
    public static function refs($ast, &$cmds = [], &$vars = []) {
        if (!is_array($ast)) {
            return;
        }
        if ($ast[0] === 'c') {
            $cmds[] = $ast[1];
            return;
        }
        if ($ast[0] === 'v') {
            $vars[] = $ast[1];
            return;
        }
        foreach (array_slice($ast, 1) as $x) {
            if (is_array($x)) {
                if (isset($x[0]) && is_string($x[0])) {
                    self::refs($x, $cmds, $vars);
                } else {
                    foreach ($x as $y) {
                        self::refs($y, $cmds, $vars);
                    }
                }
            }
        }
    }

    /** Règle propre (tableau) à partir de ce qui arrive (UI, IA) */
    public static function normalize($r) {
        $r = is_array($r) ? $r : [];
        return [
            'on' => !empty($r['on']) && $r['on'] !== '0' ? 1 : 0,
            'nom' => trim((string)($r['nom'] ?? '')),
            'si' => trim((string)($r['si'] ?? '')),
            'alors' => trim((string)($r['alors'] ?? '')),
            'sinon' => trim((string)($r['sinon'] ?? '')),
            'duree' => max(0, (int)($r['duree'] ?? 0)),
            'prevenir' => !empty($r['prevenir']) && $r['prevenir'] !== '0' ? 1 : 0,
            'pause' => isset($r['pause']) && is_numeric($r['pause']) ? max(0, (int)$r['pause']) : '',
        ];
    }

    /** Texte d'une règle sur une ligne */
    public static function text($r) {
        $r = self::normalize($r);
        return 'SI ' . $r['si'] . ($r['duree'] > 0 ? ' (depuis ' . $r['duree'] . ' min)' : '') . ' ALORS ' . $r['alors'] . ($r['sinon'] !== '' ? ' SINON ' . $r['sinon'] : '');
    }

    /**
     * Vérifie une règle. $knownVars = liste des variables ; $cmdCheck = fn('#…#', 'info'|'action') → null si ok, sinon le problème.
     * Retourne ['errors' => [...], 'warnings' => [...]]
     */
    public static function check($r, $knownVars, $cmdCheck) {
        $r = self::normalize($r);
        $errors = [];
        $warnings = [];
        $cmds = [];
        $vars = [];
        try {
            self::refs(self::parse($r['si']), $cmds, $vars);
        } catch (ollamaAgentRulesError $e) {
            $errors[] = 'SI : ' . $e->getMessage();
        }
        if ($r['alors'] === '') {
            $errors[] = 'ALORS vide';
        }
        foreach (['alors' => 'ALORS', 'sinon' => 'SINON'] as $k => $label) {
            try {
                foreach (self::parseActions($r[$k]) as $a) {
                    if (in_array($a[0], ['set', 'run', 'min', 'max', 'do'], true)) {
                        $p = $cmdCheck($a[1], $a[0] === 'min' || $a[0] === 'max' ? 'set' : $a[0]);
                        if ($p !== null) {
                            $errors[] = $label . ' : ' . $p;
                        }
                    }
                    if (in_array($a[0], ['set', 'min', 'max'], true) && $a[2][0] !== 'v') {
                        // un mot seul (« = On ») est un choix, pas une variable
                        self::refs($a[2], $cmds, $vars);
                    }
                    if ($a[0] === 'message') {
                        preg_match_all('/\{([\p{L}_][\p{L}\p{N}_]*)\}/u', $a[1], $mm);
                        foreach ($mm[1] as $v) {
                            if (!in_array(self::fold($v), $knownVars, true)) {
                                $warnings[] = '{' . $v . '} n\'est pas une variable connue';
                            }
                        }
                    }
                }
            } catch (ollamaAgentRulesError $e) {
                $errors[] = $label . ' : ' . $e->getMessage();
            }
        }
        foreach (array_unique($cmds) as $c) {
            $p = $cmdCheck($c, 'info');
            if ($p !== null) {
                $errors[] = $p;
            }
        }
        foreach (array_unique($vars) as $v) {
            if (!in_array($v, $knownVars, true)) {
                $warnings[] = '« ' . $v . ' » n\'est pas une variable connue : lu comme du texte';
            }
        }
        return ['errors' => array_values(array_unique($errors)), 'warnings' => array_values(array_unique($warnings))];
    }

    /** Aide de syntaxe (UI et IA) */
    public static function syntaxHelp() {
        return "Une règle = SI condition ALORS actions [SINON actions], vérifiée à chaque vrai changement des infos utilisées (et chaque minute si elle dépend de l'heure ou d'une durée, sinon toutes les 5 min), de haut en bas.\n"
            . "Condition : variables (surplus, soc, heure…) ou commandes Jeedom #[Objet][Équipement][Commande]#, comparées avec = != > < >= <=, "
            . "reliées par ET, OU, NON, parenthèses ; « heure entre 11h et 15h » ; calculs + - * / et min(a, b), max(a, b), arrondi(x) ; VRAI pour toujours. "
            . "Heures en 14h30 ; textes entre guillemets.\n"
            . "Actions séparées par « ; » : #commande# = valeur (consigne, envoyée seulement si elle change ; la valeur peut être un calcul), "
            . "#commande# au moins valeur / au plus valeur (limite que les autres règles ne peuvent pas franchir), "
            . "#commande# (lancée quand la condition change), message \"texte avec {variable}\", journal \"texte\", "
            . "actions nommées lancer_machine, demander_machine, machine_demain (agent Énergie), eteindre_lumieres, rien.\n"
            . "« depuis N min » : la condition doit rester vraie N minutes avant d'agir. Si deux règles pilotent la même commande, celle du dessus gagne.";
    }
}
