<?php
/** Datos ng isang class record: mga learner, gawain, iskor, manual na marka at kinuwentang marka. Iisa ang pinagkukunan ng lahat ng tab at ulat. */
declare(strict_types=1);

function class_record(array $class, array $set): array
{
    $cid = (int)$class['id'];
    $items = q("SELECT * FROM items WHERE class_id = ? ORDER BY term, FIELD(component, 'ww', 'pt', 'ex'), item_date, id", [$cid])->fetchAll();
    $learners = q("SELECT * FROM learners WHERE class_id = ? ORDER BY sex = 'F', last_name, first_name", [$cid])->fetchAll();
    $scores = [];
    foreach (q('SELECT s.item_id, s.learner_id, s.score FROM scores s JOIN items i ON i.id = s.item_id WHERE i.class_id = ?', [$cid]) as $s) {
        $scores[(int)$s['learner_id']][(int)$s['item_id']] = $s['score'];
    }
    $ov = [];
    foreach (q('SELECT learner_id, term, grade FROM grade_overrides WHERE class_id = ?', [$cid]) as $o) { $ov[(int)$o['learner_id']][(int)$o['term']] = (int)$o['grade']; }
    $grades = [];
    foreach ($learners as $l) {
        $grades[(int)$l['id']] = compute_learner($class['school_level'], $items, $scores[(int)$l['id']] ?? [], $set, $ov[(int)$l['id']] ?? []);
    }
    return ['items' => $items, 'learners' => $learners, 'scores' => $scores, 'overrides' => $ov, 'grades' => $grades];
}

/** Mga pumipirma sa printout: [[tungkulin, pangalan], ...] (hanggang 3). */
function class_signatories(array $class): array
{
    $s = json_decode((string)($class['signatories'] ?? ''), true);
    if (is_array($s) && $s) {
        return array_slice(array_values(array_filter($s, fn($x) => is_array($x) && trim((string)($x[1] ?? '')) !== '')), 0, 3);
    }
    $head = (string)q('SELECT head_name FROM schools WHERE id = ?', [$class['school_id']])->fetchColumn();
    $out = [['Prepared by', $class['subject_teacher'] !== '' ? $class['subject_teacher'] : $class['teacher_name']]];
    if ($head !== '') { $out[] = ['Approved by', $head]; }
    return $out;
}

/** Pamagat ng mga bigat, hal. "WW 30% · PT 50% · QA 20%". */
function weights_label(array $set): string
{
    $short = ['ww' => 'WW', 'pt' => 'PT', 'ex' => 'QA'];
    $p = [];
    foreach ($set['weights'] as $k => $w) { $p[] = $short[$k] . ' ' . rtrim(rtrim(number_format((float)$w, 2), '0'), '.') . '%'; }
    return implode(' · ', $p);
}

/**
 * Gaano na karami ang naipasok na iskor ng maraming klase, sa tatlong query lang (walang N+1).
 * Ibinabalik: [class_id => ['learners' => n, 'items' => n, 'filled' => n, 'cells' => n, 'pct' => 0-100, 'terms' => [term => ['items','filled','cells','pct']]]].
 * Ang "cell" ay isang gawain x isang mag-aaral. Ang klaseng walang gawain o walang mag-aaral ay 0%.
 */
function class_progress(array $classIds): array
{
    $classIds = array_values(array_unique(array_map('intval', $classIds)));
    $out = [];
    foreach ($classIds as $id) { $out[$id] = ['learners' => 0, 'items' => 0, 'filled' => 0, 'cells' => 0, 'pct' => 0, 'terms' => []]; }
    if (!$classIds) { return $out; }
    $in = in_marks($classIds);
    foreach (q("SELECT class_id, COUNT(*) AS n FROM learners WHERE class_id IN ($in) GROUP BY class_id", $classIds) as $r) { $out[(int)$r['class_id']]['learners'] = (int)$r['n']; }
    foreach (q("SELECT class_id, term, COUNT(*) AS n FROM items WHERE class_id IN ($in) GROUP BY class_id, term", $classIds) as $r) {
        $out[(int)$r['class_id']]['terms'][(int)$r['term']] = ['items' => (int)$r['n'], 'filled' => 0, 'cells' => 0, 'pct' => 0];
    }
    foreach (q("SELECT i.class_id, i.term, COUNT(*) AS n FROM scores s JOIN items i ON i.id = s.item_id JOIN learners l ON l.id = s.learner_id AND l.class_id = i.class_id
                WHERE i.class_id IN ($in) GROUP BY i.class_id, i.term", $classIds) as $r) {
        $out[(int)$r['class_id']]['terms'][(int)$r['term']]['filled'] = (int)$r['n'];
    }
    foreach ($out as &$c) {
        foreach ($c['terms'] as &$t) {
            $t['cells'] = $t['items'] * $c['learners'];
            $t['pct'] = $t['cells'] > 0 ? (int)floor($t['filled'] / $t['cells'] * 100) : 0;
            $c['items'] += $t['items']; $c['filled'] += $t['filled']; $c['cells'] += $t['cells'];
        }
        unset($t);
        ksort($c['terms']);
        $c['pct'] = $c['cells'] > 0 ? (int)floor($c['filled'] / $c['cells'] * 100) : 0;
    }
    unset($c);
    return $out;
}
