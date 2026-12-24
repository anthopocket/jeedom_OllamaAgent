<?php
/* Faux cœur Jeedom, juste ce qu'il faut pour charger et tester le plugin hors Jeedom (tests/run.sh). */

class config {
    public static $c = [];
    // comme Jeedom : les tableaux sont enregistrés en JSON, et le JSON est décodé à la lecture
    public static function byKey($k, $p = 'core', $d = '') {
        if (!array_key_exists($p . '::' . $k, self::$c)) { return $d; }
        $v = self::$c[$p . '::' . $k];
        if (is_string($v) && $v !== '' && ($v[0] == '{' || $v[0] == '[')) { $j = json_decode($v, true); if (is_array($j)) { return $j; } }
        return $v;
    }
    public static function save($k, $v, $p = 'core') { self::$c[$p . '::' . $k] = is_array($v) || is_object($v) ? json_encode($v) : $v; }
    public static function remove($k, $p = 'core') { unset(self::$c[$p . '::' . $k]); }
}
class log {
    public static $lines = [];
    public static function add($p, $l, $m) { self::$lines[] = "[$l] $m"; }
    public static function getPathToLog($n) { return '/tmp/jt_' . $n . '.log'; }
    public static function remove($n) {}
}
class message { public static $list = []; public static function add($p, $m) { self::$list[] = $m; } }
class cache { public static $c = []; public static function set($k, $v) { self::$c[$k] = $v; } public static function byKey($k) { return new class(self::$c[$k] ?? null) { function __construct(public $v) {} function getValue($d = '') { return $this->v ?? $d; } }; } }
class jeedom { public static function getTmpFolder($p) { $d = '/tmp/jt_tmp_' . $p; @mkdir($d, 0777, true); return $d; } public static function version() { return '4.6.2'; }
    public static function fromHumanReadable($s) { return $s; }
    // évaluation simplifiée pour les tests (le vrai Jeedom a son propre évaluateur)
    public static function evaluateExpression($e) {
        $e = preg_replace_callback('/#(\d+)#/', function ($m) { $c = cmd::byId((int)$m[1]); return var_export(is_object($c) ? $c->value : '', true); }, $e);
        if (strpos($e, '#') !== false || preg_match('/[;`$]/', $e)) { throw new Exception('Expression invalide'); }
        return eval('return (' . $e . ');');
    }
}
class plugin { public static function byId($id) { return new class { function isActive() { return 1; } }; } public static function listPlugin() { return []; } }
class DB { const FETCH_TYPE_ROW = 0; const FETCH_TYPE_ALL = 1; public static $rows = []; public static function Prepare($q, $p = [], $t = 0) { return $t ? [] : null; } }
class history {
    public static $data = [];
    public static function all($id = null, $from = null, $to = null) {
        $out = [];
        foreach (self::$data[$id] ?? [] as $p) {
            if ($from !== null && $p[0] < strtotime($from)) { continue; }
            if ($to !== null && $p[0] > strtotime($to)) { continue; }
            $out[] = new class($p) { function __construct(public $p) {} function getDatetime() { return date('Y-m-d H:i:s', $this->p[0]); } function getValue() { return $this->p[1]; } };
        }
        return $out;
    }
}
class jeeObject { public $name = ''; public $father = null; public static function all() { return []; } public static function getGlobalSummary() { return []; }
    public function getName() { return $this->name; } public function getFather() { return $this->father; } }
class ajax {}
class event { public static $queue = []; public static function changes($d, $l = null) { usleep(200000); $r = self::$queue; self::$queue = []; return ['datetime' => microtime(true), 'result' => $r]; } }
function __($t, $f = '') { return $t; }

class eqLogic {
    public static $all = [];
    public $status = [];
    public function getStatus($k, $d = '') { return $this->status[$k] ?? $d; }
    public function setStatus($k, $v = null) { $this->status[$k] = $v; return $this; }
    public function getTimeout() { return 0; }
    public function getLogicalId() { return ''; }
    protected $id; protected $name = ''; protected $eqType_name = ''; protected $isEnable = 1; protected $configuration = [];
    public $cmds = [];
    public function getId() { return $this->id; }
    public function setId($v) { $this->id = $v; return $this; }
    public function getName() { return $this->name; }
    public function setName($v) { $this->name = $v; return $this; }
    public $object = null; public function getObject() { return $this->object; }
    public function getHumanName() { return '[Test][' . $this->name . ']'; }
    public function getEqType_name() { return $this->eqType_name; }
    public function setEqType_name($v) { $this->eqType_name = $v; return $this; }
    public function getIsEnable() { return $this->isEnable; }
    public function setIsEnable($v) { $this->isEnable = $v; return $this; }
    public function getConfiguration($k = '', $d = '') { if ($k === '') { return $this->configuration; } return array_key_exists($k, $this->configuration) ? $this->configuration[$k] : $d; }
    public function setConfiguration($k, $v) { $this->configuration[$k] = $v; return $this; }
    public function getCmd($type = null, $lid = null) {
        if ($lid !== null) { return $this->cmds[$lid] ?? null; }
        return array_values(array_filter($this->cmds, function ($c) use ($type) { return $type === null || $c->getType() == $type; }));
    }
    public function checkAndUpdateCmd($lid, $v) { if (isset($this->cmds[$lid])) { $this->cmds[$lid]->value = $v; return true; } return false; }
    public function save($direct = false) { if (method_exists($this, 'preSave')) { $this->preSave(); } if (!$this->id) { $this->id = count(self::$all) + 100; } self::$all[$this->id] = $this; if (method_exists($this, 'postSave')) { $this->postSave(); } return $this; }
    public static function byId($id, $t = '') { return self::$all[(int)$id] ?? null; }
    public static function all() { return array_values(self::$all); }
    public static function byType($t, $onlyEnable = false) { return array_values(array_filter(self::$all, function ($e) use ($t, $onlyEnable) { return $e->getEqType_name() == $t && (!$onlyEnable || $e->getIsEnable()); })); }
}
class cmd {
    public static $all = [];
    public $id; public $name = ''; public $logicalId = ''; public $type = 'info'; public $subType = 'string'; public $generic = ''; public $configuration = []; public $display = []; public $value = null; public $eq = null; public $executed = []; public $unite = ''; public $link = '';
    public function getId() { return $this->id; }
    public function getName() { return $this->name; }
    public function setName($v) { $this->name = $v; return $this; }
    public function getLogicalId() { return $this->logicalId; }
    public function setLogicalId($v) { $this->logicalId = $v; return $this; }
    public function getType() { return $this->type; }
    public function setType($v) { $this->type = $v; return $this; }
    public function getSubType() { return $this->subType; }
    public function setSubType($v) { $this->subType = $v; return $this; }
    public function getGeneric_type() { return $this->generic; }
    public function setGeneric_type($v) { $this->generic = $v; return $this; }
    public function getValue() { return $this->link; }
    public function getConfiguration($k = '', $d = '') { return $this->configuration[$k] ?? $d; }
    public function setConfiguration($k, $v) { $this->configuration[$k] = $v; return $this; }
    public function setDisplay($k, $v) { $this->display[$k] = $v; return $this; }
    public function setIsVisible($v) { return $this; }
    public function setEqLogic_id($id) { $this->eq = eqLogic::byId($id); return $this; }
    public function getEqLogic() { return $this->eq; }
    public function getHumanName() { return (is_object($this->eq) ? $this->eq->getHumanName() : '') . '[' . $this->name . ']'; }
    public function getUnite() { return $this->unite; }
    public function setUnite($u) { $this->unite = $u; return $this; }
    public function execCmd($o = []) { if ($this->type == 'action') { $this->executed[] = $o; return null; } return $this->value; }
    public $vdate = null;
    public function getValueDate() { return $this->vdate ?? date('Y-m-d H:i:s', time() - 3600); }
    public function getCollectDate() { return date('Y-m-d H:i:s'); }
    public function remove() { if ($this->eq) { unset($this->eq->cmds[$this->logicalId]); } }
    public function save() {
        if (!$this->id) { $this->id = count(self::$all) + 1000; }
        self::$all[$this->id] = $this;
        if ($this->eq && $this->logicalId !== '') { $this->eq->cmds[$this->logicalId] = $this; }
        return $this;
    }
    public static function byId($id) { return self::$all[(int)$id] ?? null; }
    public static function all() { return array_values(self::$all); }
    public static function byGenericType($g, $eq = null, $one = false) { $r = array_values(array_filter(self::$all, function ($c) use ($g) { return $c->generic === $g; })); return $one ? ($r[0] ?? null) : $r; }
    public static function humanReadableToCmd($s) {
        return preg_replace_callback('/#(\[[^#]+\])#/', function ($m) { foreach (self::$all as $c) { if ($c->getHumanName() === $m[1]) { return '#' . $c->id . '#'; } } return $m[0]; }, $s);
    }

    /** Aide pour les tests : une commande d'un faux équipement */
    public static function fake($plugin, $eqName, $name, $type = 'action', $subType = 'other', $generic = '') {
        $eq = new eqLogic();
        $eq->setEqType_name($plugin)->setName($eqName)->setIsEnable(1);
        $eq->save();
        $c = new cmd();
        $c->eq = $eq; $c->name = $name; $c->type = $type; $c->subType = $subType; $c->generic = $generic;
        $c->save();
        return $c;
    }
}
class listener {
    public static $all = [];
    private $class; private $function; private $option = []; private $events = [];
    public static function byClassAndFunction($c, $f, $o = '') { foreach (self::$all as $l) { if ($l->class == $c && $l->function == $f && ($o === '' || $l->option == $o)) { return $l; } } return null; }
    public function setClass($c) { $this->class = $c; } public function setFunction($f) { $this->function = $f; } public function setOption($o) { $this->option = $o; }
    public function getEvent() { return $this->events; } public function emptyEvent() { $this->events = []; } public function addEvent($id) { $this->events[] = '#' . $id . '#'; }
    public function save() { if (!in_array($this, self::$all, true)) { self::$all[] = $this; } } public function remove() { self::$all = array_values(array_filter(self::$all, function ($l) { return $l !== $this; })); }
}
