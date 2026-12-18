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
