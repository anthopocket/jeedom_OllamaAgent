<?php
/* Apprentissage (calcul pur, sans Jeedom) :
 * - la maison : perte de chaleur selon l'écart avec l'extérieur, °C gagnés par kWh de chauffage ;
 * - tes habitudes : mêmes gestes aux mêmes heures, gestes faits en partant ou en rentrant, machines lancées.
 * Les séries sont des listes [timestamp, valeur] triées. */

class ollamaAgentLearn {

    /** Valeur à chaque heure pleine (dernière valeur connue) : [ts_heure => valeur] */
    public static function hourlyLast($series, $from, $to) {
        $out = [];
        $i = 0;
        $n = count($series);
        $last = null;
        for ($t = $from - ($from % 3600) + 3600; $t <= $to; $t += 3600) {
            while ($i < $n && $series[$i][0] <= $t) {
                $last = (float)$series[$i][1];
                $i++;
            }
            if ($last !== null) {
                $out[$t] = $last;
            }
        }
        return $out;
    }

    /** Moyenne de l'heure qui commence à chaque heure pleine (sinon dernière valeur connue) : [ts_heure => valeur] */
    public static function hourlyMean($series, $from, $to) {
        $sum = [];
        $cnt = [];
        foreach ($series as $p) {
            $h = $p[0] - ($p[0] % 3600);
            $sum[$h] = ($sum[$h] ?? 0) + (float)$p[1];
            $cnt[$h] = ($cnt[$h] ?? 0) + 1;
        }
        $out = [];
        $last = null;
        $j = 0;
        $n = count($series);
        for ($t = $from - ($from % 3600); $t <= $to; $t += 3600) {
            while ($j < $n && $series[$j][0] < $t) {
                $last = (float)$series[$j][1];
                $j++;
            }
            if (isset($cnt[$t])) {
                $out[$t] = $sum[$t] / $cnt[$t];
            } elseif ($last !== null) {
                $out[$t] = $last;
            }
        }
        return $out;
    }

    /** Part du temps « en marche » dans chaque heure (série 0/1 par changements) : [ts_heure => 0..1] */
    public static function hourlyOnFraction($series, $from, $to) {
        $out = [];
        $n = count($series);
        $i = 0;
        $state = null;
        for ($h = $from - ($from % 3600); $h <= $to; $h += 3600) {
            $on = 0;
            $t = $h;
            while ($i < $n && $series[$i][0] <= $h) {
                $state = (float)$series[$i][1] != 0;
                $i++;
            }
            $j = $i;
            $cur = $state;
            while ($j < $n && $series[$j][0] < $h + 3600) {
                if ($cur) {
                    $on += $series[$j][0] - $t;
                }
                $t = $series[$j][0];
                $cur = (float)$series[$j][1] != 0;
                $j++;
            }
            if ($cur) {
                $on += $h + 3600 - $t;
            }
            if ($state !== null || $j > $i) {
                $out[$h] = $on / 3600;
            }
        }
        return $out;
    }

    public static function median($a) {
        if (empty($a)) {
            return null;
        }
        sort($a);
        $n = count($a);
        return $n % 2 ? $a[intdiv($n, 2)] : ($a[$n / 2 - 1] + $a[$n / 2]) / 2;
    }

    public static function percentile($a, $p) {
        if (empty($a)) {
            return null;
        }
        sort($a);
        return $a[(int)min(count($a) - 1, max(0, round(($p / 100) * (count($a) - 1))))];
    }

    /**
     * Modèle simple de la maison, heure par heure : ΔT = a × kWh − k × (Tint − Text)
     * k : part de l'écart perdue par heure (heures sans chauffage), a : °C gagnés par kWh (heures de chauffage).
     * Retourne ['k', 'a', 'kwh_degre', 'pmax' (W), 'n_froid', 'n_chauffe'] ; k ou a à null si pas assez d'heures.
     */
    public static function thermalFit($tin, $text, $power, $from, $to) {
        $Ti = self::hourlyLast($tin, $from, $to);
        $Te = self::hourlyMean($text, $from, $to);
        $P = self::hourlyMean($power, $from, $to);
        $ks = [];
        foreach ($Ti as $t => $v) {
            if (!isset($Ti[$t + 3600], $Te[$t], $P[$t])) {
                continue;
            }
            $gap = $v - $Te[$t];
            if ($P[$t] < 150 && $gap > 3) {
                $k = ($v - $Ti[$t + 3600]) / $gap;
                if ($k >= 0 && $k < 0.3) {
                    $ks[] = $k;
                }
            }
        }
        $k = count($ks) >= 6 ? self::median($ks) : null;
        $as = [];
        $heat = [];
        foreach ($Ti as $t => $v) {
            if (!isset($Ti[$t + 3600], $Te[$t], $P[$t]) || $P[$t] < 300) {
                continue;
            }
            $heat[] = $P[$t];
            $gain = ($Ti[$t + 3600] - $v) + ($k ?? 0.02) * ($v - $Te[$t]);
            $kwh = $P[$t] / 1000;
            if ($gain > 0 && $kwh > 0) {
                $as[] = $gain / $kwh;
            }
        }
        $a = count($as) >= 6 ? self::median($as) : null;
        return [
            'k' => $k === null ? null : round($k, 4),
            'a' => $a === null ? null : round($a, 4),
            'kwh_degre' => $a ? round(1 / $a, 2) : null,
            'pmax' => count($heat) >= 6 ? round(self::percentile($heat, 90)) : null,
            'n_froid' => count($ks),
            'n_chauffe' => count($as),
        ];
    }

    /** Température prévue après $h heures sans chauffage */
    public static function coolTo($tin, $text, $k, $h) {
        return $text + ($tin - $text) * exp(-$k * max(0, $h));
    }

    /**
     * Minutes de chauffe pour passer de $from à $target (°C), avec $pmaxW de chauffage.
     * null si le chauffage ne suffit pas.
     */
    public static function heatMinutes($from, $target, $text, $k, $a, $pmaxW) {
        $deficit = $target - $from;
        if ($deficit <= 0) {
            return 0;
        }
        $rate = $a * $pmaxW / 1000 - $k * (($from + $target) / 2 - $text);
        if ($rate <= 0.05) {
            return null;
        }
        return (int)min(720, ceil($deficit / $rate * 60));
    }

    /* ---------- Habitudes ---------- */

    /** Classe d'un jour : 'semaine' (lundi-vendredi) ou 'weekend' */
    public static function dayClass($ts) {
        return (int)date('N', $ts) <= 5 ? 'semaine' : 'weekend';
    }

    /**
     * Mêmes gestes aux mêmes heures. $changes = [[ts, valeur]] (changements seulement).
     * Retourne [['valeur', 'minute' (de la journée), 'jours' (nombre), 'quand' => 'tous'|'semaine'|'weekend']]
     * Une habitude = même valeur dans une fenêtre d'1 h, au moins $minDays jours différents,
     * et au moins 40 % des jours concernés.
     */
    public static function timeHabits($changes, $from, $to, $minDays = 4, $window = 60, $ratio = 0.4) {
        $byVal = [];
        foreach ($changes as $c) {
            if ($c[0] < $from || $c[0] > $to) {
                continue;
            }
            $byVal[(string)$c[1]][] = $c[0];
        }
        $daysIn = ['tous' => 0, 'semaine' => 0, 'weekend' => 0];
        for ($d = strtotime(date('Y-m-d', $from)); $d <= $to; $d += 86400) {
            $daysIn['tous']++;
            $daysIn[self::dayClass($d)]++;
        }
        $out = [];
        foreach ($byVal as $val => $times) {
            $pts = [];
            foreach ($times as $t) {
                $pts[] = ['m' => (int)date('G', $t) * 60 + (int)date('i', $t), 'd' => date('Y-m-d', $t), 'c' => self::dayClass($t)];
            }
            usort($pts, function ($x, $y) {
                return $x['m'] <=> $y['m'];
            });
            $used = [];
            foreach ($pts as $i => $p) {
                if (isset($used[$i])) {
                    continue;
                }
                $win = [];
                foreach ($pts as $j => $q) {
                    if (!isset($used[$j]) && $q['m'] >= $p['m'] && $q['m'] <= $p['m'] + $window) {
                        $win[$j] = $q;
                    }
                }
                $days = [];
                $cls = ['semaine' => 0, 'weekend' => 0];
                foreach ($win as $q) {
                    if (!isset($days[$q['d']])) {
                        $days[$q['d']] = 1;
                        $cls[$q['c']]++;
                    }
                }
                $nd = count($days);
                if ($nd < $minDays) {
                    continue;
                }
                $quand = $cls['semaine'] >= 0.8 * $nd ? 'semaine' : ($cls['weekend'] >= 0.8 * $nd ? 'weekend' : 'tous');
                if ($nd < $ratio * max(1, $daysIn[$quand])) {
                    continue;
                }
                foreach (array_keys($win) as $j) {
                    $used[$j] = 1;
                }
                $out[] = ['valeur' => (string)$val, 'minute' => (int)self::median(array_column($win, 'm')), 'jours' => $nd, 'quand' => $quand];
            }
        }
        return $out;
    }

    /**
     * Gestes faits juste après un évènement (départ, retour) : $events = [ts], $changes = [[ts, valeur]].
     * Retourne [['valeur', 'fois', 'sur']] quand la valeur suit l'évènement dans les $within s,
     * au moins 3 fois et 60 % des évènements.
     */
    public static function eventHabits($events, $changes, $within = 900) {
        $count = [];
        foreach ($events as $e) {
            $seen = [];
            foreach ($changes as $c) {
                if ($c[0] >= $e && $c[0] <= $e + $within) {
                    $seen[(string)$c[1]] = 1;
                }
            }
            foreach (array_keys($seen) as $v) {
                $count[$v] = ($count[$v] ?? 0) + 1;
            }
        }
        $out = [];
        $n = count($events);
        foreach ($count as $v => $c) {
            if ($c >= 3 && $c >= 0.6 * $n) {
                $out[] = ['valeur' => (string)$v, 'fois' => $c, 'sur' => $n];
            }
        }
        return $out;
    }

    /** Passages d'une série binaire : ['departs' => [ts], 'retours' => [ts]] (1 → 0 = départ) */
    public static function transitions($series) {
        $out = ['departs' => [], 'retours' => []];
        $prev = null;
        foreach ($series as $p) {
            $v = (float)$p[1] != 0;
            if ($prev !== null && $v !== $prev) {
                $out[$v ? 'retours' : 'departs'][] = $p[0];
            }
            $prev = $v;
        }
        return $out;
    }

    /** Ne garde que les changements de valeur */
    public static function changes($series) {
        $out = [];
        $prev = null;
        foreach ($series as $p) {
            $v = is_numeric($p[1]) ? (string)round((float)$p[1], 1) : (string)$p[1];
            if ($v !== $prev) {
                if ($prev !== null) {
                    $out[] = [$p[0], $v];
                }
                $prev = $v;
            }
        }
        return $out;
    }

    public static function hhmm($minute) {
        return sprintf('%dh%02d', intdiv($minute, 60), $minute % 60);
    }
}
