<?php
/**
 * Marka ng mga section para sa SF5, SF6, SF9 at SF10.
 * Galing sa mga subject class na naka-link sa section (classes.section_id) at kinukuwenta ng
 * compute_deped() sa inc/grading.php. Walang hiwalay na formula rito: pinagsasama-sama lang
 * ang kabuuang iskor sa SQL at ipinapasa sa iisang computation.
 */
declare(strict_types=1);

/**
 * $sections: mga hanay ng sections (id, grade_level). $set: grading_settings() ng paaralan.
 * $semester: 1 o 2 para sa SF5A (mga klaseng walang semester ay kasama palagi). $onlyStudent: para sa SF10.
 * Ibinabalik: [section_id => ['areas' => [...], 'learners' => [...], 'students' => [id => [...]], 'missing' => [...]]]
 */
function sf_grades(array $sections, array $set, ?int $semester = null, ?int $onlyStudent = null): array
{
    $cfg = sf_config();
    $out = [];
    $secIds = array_map(fn($s) => (int)$s['id'], $sections);
    if (!$secIds) {
        return $out;
    }
    $in = in_marks($secIds);

    // 1. Mga learner ng lahat ng section (isang query)
    $learners = [];
    $sql = "SELECT st.id, st.lrn, st.last_name, st.first_name, st.middle_name, st.name_ext, st.sex, st.birthdate,
                   e.section_id, e.status, e.entry_code, e.date_enrolled, e.effective_date, e.remarks AS enrol_remarks
            FROM enrolments e JOIN students st ON st.id = e.student_id WHERE e.section_id IN ($in)";
    $p = $secIds;
    if ($onlyStudent) {
        $sql .= ' AND st.id = ?';
        $p[] = $onlyStudent;
    }
    foreach (q($sql . " ORDER BY st.sex = 'F', st.last_name, st.first_name, st.middle_name", $p) as $r) {
        $learners[(int)$r['section_id']][(int)$r['id']] = $r;
    }

    // 2. Mga naka-link na subject class
    $classes = [];
    $sql = "SELECT id, section_id, subject, learning_area, semester, weights FROM classes WHERE section_id IN ($in)";
    $p = $secIds;
    if ($semester) {
        $sql .= ' AND (semester IS NULL OR semester = ?)';
        $p[] = $semester;
    }
    foreach (q($sql . ' ORDER BY id', $p) as $r) {
        $classes[(int)$r['section_id']][] = $r;
    }
    $classIds = [];
    $classWeights = [];
    foreach ($classes as $list) {
        foreach ($list as $c) {
            $classIds[] = (int)$c['id'];
            $classWeights[(int)$c['id']] = $c['weights'];
        }
    }
    // Mga manual na marka (override) ng class record: iisa ang lumalabas sa class record at sa School Forms
    $ov = [];
    foreach (array_chunk($classIds, 500) as $chunk) {
        foreach (q('SELECT o.class_id, l.student_id, o.term, o.grade FROM grade_overrides o JOIN learners l ON l.id = o.learner_id
                    WHERE l.student_id IS NOT NULL AND o.class_id IN (' . in_marks($chunk) . ')', $chunk) as $r) {
            $ov[(int)$r['class_id']][(int)$r['student_id']][(int)$r['term']] = (int)$r['grade'];
        }
    }

    // 3. Kabuuang pinakamataas na iskor kada klase/term/uri, at 4. kabuuang iskor kada learner
    $max = [];
    $sum = [];
    foreach (array_chunk($classIds, 500) as $chunk) {
        $cin = in_marks($chunk);
        foreach (q("SELECT class_id, term, component, SUM(max_score) AS m FROM items WHERE class_id IN ($cin) GROUP BY class_id, term, component", $chunk) as $r) {
            $max[(int)$r['class_id']][(int)$r['term']][$r['component']] = (float)$r['m'];
        }
        $sql = "SELECT l.student_id, i.class_id, i.term, i.component, SUM(s.score) AS sc, COUNT(*) AS n
                FROM items i JOIN scores s ON s.item_id = i.id JOIN learners l ON l.id = s.learner_id
                WHERE i.class_id IN ($cin) AND l.student_id IS NOT NULL";
        $p = $chunk;
        if ($onlyStudent) {
            $sql .= ' AND l.student_id = ?';
            $p[] = $onlyStudent;
        }
        foreach (q($sql . ' GROUP BY l.student_id, i.class_id, i.term, i.component', $p) as $r) {
            $sum[(int)$r['class_id']][(int)$r['student_id']][(int)$r['term']][$r['component']] = [(float)$r['sc'], (int)$r['n']];
        }
    }

    // Marka ng isang learner sa isang klase, sa pamamagitan ng compute_deped()
    $gradeOf = function (int $classId, int $studentId) use (&$max, &$sum, $set, &$classWeights, &$ov): array {
        $tot = [];
        foreach ($max[$classId] ?? [] as $t => $comps) {
            foreach ($comps as $c => $m) {
                $x = $sum[$classId][$studentId][$t][$c] ?? [0.0, 0];
                $tot[$t][$c] = ['score' => $x[0], 'max' => $m, 'n' => $x[1]];
            }
        }
        $o = $ov[$classId][$studentId] ?? [];
        if (!$tot && $o) {   // may manual na marka kahit wala pang gawain
            foreach (array_keys($set['terms']) as $t) { $tot[$t] = []; }
        }
        $g = compute_deped($tot, class_grading($set, $classWeights[$classId] ?? null), $o);
        return ['terms' => $g['terms'], 'final' => $g['final']];
    };
    $blank = ['terms' => array_fill_keys(array_keys($set['terms']), null), 'final' => null];
    // Pinagsamang marka ng mga bahagi (hal. MAPEH): average ng mga bahagi, bilog sa buong numero
    $average = function (array $parts) use ($set): array {
        $r = ['terms' => [], 'final' => null];
        foreach (array_keys($set['terms']) as $t) {
            $vals = array_column(array_column($parts, 'terms'), $t);
            $r['terms'][$t] = ($vals && !in_array(null, $vals, true)) ? (int)round(array_sum($vals) / count($vals)) : null;
        }
        $finals = array_column($parts, 'final');
        $r['final'] = (count($finals) === count($parts) && $parts && !in_array(null, $finals, true)) ? (int)round(array_sum($finals) / count($finals)) : null;
        return $r;
    };

    foreach ($sections as $sec) {
        $sid = (int)$sec['id'];
        $missing = [];
        $byArea = [];
        foreach ($classes[$sid] ?? [] as $c) {
            if ($c['learning_area'] === '') {
                $missing[] = 'Walang learning area ang klaseng "' . $c['subject'] . '". Itakda ito sa tab na "Section at Learning Area".';
            } elseif (isset($byArea[$c['learning_area']])) {
                $missing[] = 'Dalawang klase ang naka-link para sa ' . $c['learning_area'] . '. Ang una lang ang ginamit.';
            } else {
                $byArea[$c['learning_area']] = (int)$c['id'];
            }
        }
        // Mga learning area: ayon sa config ng grade level, tapos ang iba pang naka-link na klase
        $areas = [];
        $used = [];
        foreach (learning_areas_for((string)$sec['grade_level']) as $a) {
            $area = ['name' => $a['name'], 'class' => $byArea[$a['name']] ?? null, 'components' => []];
            $used[$a['name']] = true;
            if ($area['class'] === null) {
                foreach ($a['components'] as $cn) {
                    $area['components'][$cn] = $byArea[$cn] ?? null;
                    $used[$cn] = true;
                    if (!isset($byArea[$cn])) {
                        $missing[] = 'Wala pang subject class para sa ' . $cn . ' (' . $a['name'] . ').';
                    }
                }
                if (!$a['components']) {
                    $missing[] = 'Wala pang subject class para sa ' . $a['name'] . '.';
                }
            }
            $areas[] = $area;
        }
        foreach ($byArea as $name => $cid) {
            if (!isset($used[$name])) {
                $areas[] = ['name' => $name, 'class' => $cid, 'components' => []];
            }
        }
        if (!$areas) {
            $missing[] = 'Wala pang subject class na naka-link sa section na ito.';
        }

        $students = [];
        $gaps = [];
        foreach ($learners[$sid] ?? [] as $stId => $l) {
            $row = ['areas' => [], 'ga' => null, 'ga_round' => null, 'failed' => [], 'incomplete' => [], 'action' => null,
                'descriptor' => '', 'excellence' => false, 'honor' => ''];
            foreach ($areas as $a) {
                if ($a['class'] !== null) {
                    $g = $gradeOf($a['class'], $stId) + ['components' => []];
                } elseif ($a['components']) {
                    $parts = [];
                    foreach ($a['components'] as $cn => $cid) {
                        $parts[$cn] = $cid === null ? $blank : $gradeOf($cid, $stId);
                    }
                    $g = $average($parts) + ['components' => $parts];
                } else {
                    $g = $blank + ['components' => []];
                }
                $row['areas'][$a['name']] = $g;
                if ($g['final'] === null) {
                    $row['incomplete'][] = $a['name'];
                } elseif ($g['final'] < $cfg['passing']) {
                    $row['failed'][] = $a['name'];
                }
                if (!enrol_exited($l)) {
                    foreach (($g['components'] ?: [$a['name'] => $g]) as $label => $part) {
                        foreach ($part['terms'] as $t => $v) {
                            if ($v === null) {
                                $gaps[$label][$t][] = $l['last_name'];
                            }
                        }
                    }
                }
            }
            if ($areas && !$row['incomplete']) {
                $finals = array_column($row['areas'], 'final');
                $row['ga'] = array_sum($finals) / count($finals);
                $row['ga_round'] = general_average($finals);                       // DO 8 s.2015
                $row['descriptor'] = descriptor_for((float)$row['ga_round'], $cfg['rules'])[0];
                $row['action'] = promotion_status($finals, $cfg['rules']);          // DO 8 s.2015
                $row['honor'] = honors_for($row['ga_round'], $finals, $cfg['rules']); // DO 36 s.2016
                $row['excellence'] = $row['honor'] !== '';
            }
            $students[$stId] = $row;
        }
        foreach ($gaps as $label => $terms) {
            foreach ($terms as $t => $names) {
                $n = count($names);
                $missing[] = $label . ', ' . $cfg['terms'][$t] . ': ' . $n . ' mag-aaral ang wala pang marka ('
                    . implode(', ', array_slice($names, 0, 3)) . ($n > 3 ? ', at ' . ($n - 3) . ' pa' : '') . ').';
            }
        }
        $out[$sid] = ['areas' => $areas, 'learners' => $learners[$sid] ?? [], 'students' => $students, 'missing' => $missing];
    }
    return $out;
}

/** Bilang kada action at kada antas ng kahusayan (M/F/T) para sa SF5 at SF6. Hindi kasama ang T/O at DRP. */
function sf_promotion_summary(array $sectionGrades): array
{
    $cfg = sf_config();
    $zero = ['M' => 0, 'F' => 0, 'T' => 0];
    $sum = ['actions' => array_fill_keys(array_keys($cfg['actions']), $zero), 'levels' => [], 'incomplete' => $zero, 'total' => $zero];
    foreach ($cfg['descriptors'] as $d) {
        $sum['levels'][$d[2]] = $zero;
    }
    foreach ($sectionGrades['learners'] as $id => $l) {
        if (enrol_exited($l)) {
            continue;
        }
        $g = $sectionGrades['students'][$id];
        $bump = function (array &$slot) use ($l): void {
            $slot[$l['sex']]++;
            $slot['T']++;
        };
        $bump($sum['total']);
        if ($g['action'] === null) {
            $bump($sum['incomplete']);
            continue;
        }
        $bump($sum['actions'][$g['action']]);
        $bump($sum['levels'][$g['descriptor']]);
    }
    return $sum;
}

function show_grade(?int $g): string
{
    return $g === null ? '' : (string)$g;
}
