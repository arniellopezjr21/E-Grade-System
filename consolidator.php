<?php
/**
 * Consolidator (School Head at SuperAdmin): buod ng bawat subject ng bawat section (MPS, mean, median, SD, pumasa, antas)
 * at kalagayan ng bawat section (General Average, Promoted / Retained / Transferred Out). Galing sa parehong computation ng class record.
 */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf_grades.php';
require __DIR__ . '/inc/class_lib.php';
$u = require_login();
if (!is_admin($u) && !(is_school_head($u) && user_has_k12($u))) {
    abort(403, 'Para lang ito sa School Head at SuperAdmin.');
}
$schools = schools_for_user($u, 'k12');
if (!$schools) { abort(404, 'Walang K-12 na paaralan.'); }
$byId = array_column($schools, null, 'id');
$schoolId = (int)($_GET['school'] ?? $schools[0]['id']);
if (!isset($byId[$schoolId])) { abort(403, 'Hindi mo paaralan ito.'); }   // sariling paaralan lang ang School Head
$school = $byId[$schoolId];
$sy = get_str('sy', 9);
if (!valid_sy($sy)) { $sy = $school['current_sy'] ?: default_sy(); }
$set = grading_settings('k12', $school['settings']);
$col = get_str('term');
$col = in_array($col, ['1', '2', '3'], true) ? (int)$col : 'final';
$colLabel = $col === 'final' ? 'Final Grade' : ($set['terms'][$col] ?? 'Term ' . $col);
$cfg = sf_config();
$sections = school_sections($schoolId, $sy);
$secById = array_column($sections, null, 'id');
$detailId = (int)($_GET['section'] ?? 0);
if ($detailId && !isset($secById[$detailId])) { abort(404, 'Walang ganitong section sa paaralan at school year na ito.'); }

$grades = $sections ? sf_grades($sections, $set) : [];
$f2 = fn($v) => $v === null ? '' : number_format((float)$v, 2);
$base = 'consolidator.php?school=' . $schoolId . '&sy=' . urlencode($sy);

page_header('Consolidator', ['print' => 'A4 landscape']);
echo '<div class="print-bar no-print">';
if ($detailId) { echo '<a class="btn btn-light" href="' . h($base . '&term=' . $col) . '">&larr; Consolidator</a>'; }
echo '<button class="btn" type="button" onclick="window.print()">' . icon('print') . ' I-print / I-save bilang PDF</button>';
echo '<form method="get" class="inline actions">';
if (count($schools) > 1) { echo '<select style="width:auto" name="school" onchange="this.form.submit()" aria-label="Paaralan">' . options(array_column($schools, 'name', 'id'), $schoolId) . '</select>'; }
else { echo '<input type="hidden" name="school" value="' . $schoolId . '">'; }
echo '<select style="width:auto" name="sy" onchange="this.form.submit()" aria-label="School year">' . options(array_combine(sy_options(), sy_options()) + [$sy => $sy], $sy) . '</select>';
if (!$detailId) { echo '<select style="width:auto" name="term" onchange="this.form.submit()" aria-label="Term">' . options($set['terms'] + ['final' => 'Final Grade'], $col) . '</select>'; }
else { echo '<input type="hidden" name="section" value="' . $detailId . '">'; }
echo '<noscript><button class="btn btn-light">Ipakita</button></noscript></form><span class="muted small">A4, landscape.</span></div>';

if (!$sections) {
    empty_state('Wala pang section sa SY ' . $sy, 'Gumawa muna ng mga section at subject para may ma-consolidate.', '<a class="btn" href="advisory.php?list=1">Mga Advisory</a>', 'chart');
    page_footer();
    exit;
}
$pairs = ['School' => $school['name'], 'School ID' => $school['school_code'], 'Region' => $school['region'], 'Division' => $school['division'], 'School Year' => $sy];
echo '<div class="sheet a4l">';

if ($detailId) {
    /* ---- Isang section: General Average at kalagayan ng bawat learner ---- */
    $sec = $secById[$detailId];
    $g = $grades[$detailId];
    sf_title_block('GENERAL AVERAGE AND STATUS OF LEARNERS', section_title($sec) . ' · Adviser: ' . ($sec['adviser_name'] ?? ''), $pairs);
    $gas = [];
    foreach ($g['learners'] as $id => $l) { $gas[$id] = enrol_exited($l) ? null : $g['students'][$id]['ga']; }
    $rank = rank_grades($gas);
    echo '<table class="sf"><thead><tr><th style="width:8mm">#</th><th style="width:28mm">LRN</th><th>LEARNER\'S NAME</th><th style="width:12mm">Sex</th><th style="width:24mm">General Average</th><th style="width:14mm">Rank</th><th style="width:44mm">Status</th><th>Failed / incomplete learning areas</th></tr></thead><tbody>';
    $i = 0;
    foreach ($g['learners'] as $id => $l) {
        $s = $g['students'][$id];
        if ($l['status'] === 'transferred_out') { $status = 'TRANSFERRED OUT'; }
        elseif ($l['status'] === 'dropped') { $status = 'DROPPED'; }
        elseif ($s['action'] === 'promoted') { $status = 'PROMOTED'; }
        elseif ($s['action'] === 'retained') { $status = 'RETAINED'; }
        elseif ($s['action'] === 'remedial') { $status = 'SUMMER REMEDIAL CLASS'; }
        else { $status = 'Incomplete grades'; }
        echo '<tr><td class="c">' . (++$i) . '</td><td class="c">' . h($l['lrn']) . '</td><td>' . h(person_name($l)) . '</td><td class="c">' . h($l['sex']) . '</td><td class="c"><b>' . h(enrol_exited($l) ? '' : show_grade($s['ga_round'])) . '</b></td><td class="c">' . ($rank[$id] ?? '') . '</td><td class="c">' . $status . '</td><td>'
            . h(implode(', ', array_merge($s['failed'], array_map(fn($a) => $a . ' (incomplete)', $s['incomplete'])))) . '</td></tr>';
    }
    echo '</tbody></table><div class="legend">Promoted = no failed learning area · Summer Remedial Class = 1–2 failed · Retained = more than 2 failed (' . h($cfg['policy']) . '). Rank is based on the unrounded General Average.</div>';
    sf_signature([['Prepared by:', $sec['adviser_name'] ?? '', 'Class Adviser'], ['Approved by:', $school['head_name'], 'School Head']]);
} else {
    /* ---- A. Bawat subject ng bawat section ---- */
    sf_title_block('CONSOLIDATED REPORT ON LEARNING OUTCOMES', $colLabel . ' · per learning area and section', $pairs);
    $classes = q('SELECT c.*, t.full_name AS teacher_name, s.name AS school_name, s.level AS school_level, s.settings AS school_settings
                  FROM classes c JOIN users t ON t.id = c.teacher_id JOIN schools s ON s.id = c.school_id
                  WHERE c.school_id = ? AND c.school_year = ? AND c.section_id IS NOT NULL ORDER BY c.learning_area, c.subject', [$schoolId, $sy])->fetchAll();
    usort($classes, fn($a, $b) => [grade_sort((string)$a['grade_level']), $a['section_label'], $a['learning_area']] <=> [grade_sort((string)$b['grade_level']), $b['section_label'], $b['learning_area']]);
    echo '<table class="sf"><thead><tr><th>Grade &amp; Section</th><th>Learning Area</th><th>Teacher</th><th>Learners</th><th>With grade</th><th>MPS</th><th>Mean</th><th>Median</th><th>SD</th><th>Passed (≥' . (int)$set['passing'] . ')</th><th>% Passed</th><th>Level of Proficiency</th></tr></thead><tbody>';
    $allGrades = [];
    $allMps = [];
    foreach ($classes as $c) {
        if (!isset($secById[(int)$c['section_id']])) { continue; }
        $cset = class_grading($set, $c['weights']);
        $rec = class_record($c, $cset);
        $vals = [];
        $mps = [];
        foreach ($rec['grades'] as $g) {
            $vals[] = $col === 'final' ? $g['final'] : ($g['terms'][$col] ?? null);
            // MPS: mean ng porsiyentong iskor bago i-transmute
            $init = $col === 'final' ? (in_array(null, array_column($g['detail'], 'initial'), true) ? null : array_sum(array_column($g['detail'], 'initial')) / max(1, count($g['detail']))) : ($g['detail'][$col]['initial'] ?? null);
            if ($init !== null) { $mps[] = $init; }
        }
        $st = grade_stats($vals, (float)$set['passing']);
        $allGrades = array_merge($allGrades, array_filter($vals, fn($v) => $v !== null));
        $allMps = array_merge($allMps, $mps);
        echo '<tr><td>' . h(trim(grade_label((string)$c['grade_level']) . ' - ' . $c['section_label'])) . '</td><td>' . h($c['learning_area'] ?: $c['subject']) . '</td><td>' . h($c['subject_teacher'] !== '' ? $c['subject_teacher'] : $c['teacher_name']) . '</td>'
            . '<td class="c">' . count($vals) . '</td><td class="c">' . $st['n'] . '</td><td class="c">' . ($mps ? $f2(array_sum($mps) / count($mps)) : '') . '</td><td class="c">' . $f2($st['mean']) . '</td><td class="c">' . $f2($st['median']) . '</td><td class="c">' . $f2($st['sd']) . '</td>'
            . '<td class="c">' . ($st['n'] ? $st['passed'] : '') . '</td><td class="c">' . ($st['n'] ? $f2($st['pass_pct']) . '%' : '') . '</td><td class="c">' . h($st['n'] ? do8_descriptor(round($st['mean']))[0] : 'No grades yet') . '</td></tr>';
    }
    if (!$classes) { echo '<tr><td colspan="12" class="c">No subjects are linked to sections yet.</td></tr>'; }
    $st = grade_stats($allGrades, (float)$set['passing']);
    echo '<tr class="total"><td colspan="3">SCHOOL TOTAL</td><td class="c"></td><td class="c">' . $st['n'] . '</td><td class="c">' . ($allMps ? $f2(array_sum($allMps) / count($allMps)) : '') . '</td><td class="c">' . $f2($st['mean']) . '</td><td class="c">' . $f2($st['median']) . '</td><td class="c">' . $f2($st['sd']) . '</td><td class="c">' . ($st['n'] ? $st['passed'] : '')
        . '</td><td class="c">' . ($st['n'] ? $f2($st['pass_pct']) . '%' : '') . '</td><td class="c">' . h($st['n'] ? do8_descriptor(round($st['mean']))[0] : '') . '</td></tr>';
    echo '</tbody></table>';
    echo '<div class="legend">MPS = mean percentage score (initial grade before transmutation) · Mean, Median, SD = based on transmuted grades · Level of Proficiency (DepEd Order 8, s. 2015): Outstanding 90–100, Very Satisfactory 85–89, Satisfactory 80–84, Fairly Satisfactory 75–79, Did Not Meet Expectations below 75.</div>';

    /* ---- B. Kalagayan ng bawat section ---- */
    echo '<h1 class="sf-title" style="margin-top:6mm">GENERAL AVERAGE AND STATUS PER SECTION</h1><p class="sf-sub">End of school year status based on final grades</p>';
    echo '<table class="sf"><thead><tr><th>Grade &amp; Section</th><th>Adviser</th><th>Male</th><th>Female</th><th>Total</th><th>Mean General Average</th><th>Promoted</th><th>Summer Remedial</th><th>Retained</th><th>Transferred Out / Dropped</th><th>Incomplete grades</th><th class="no-print"></th></tr></thead><tbody>';
    $tot = array_fill(0, 9, 0);
    $allGa = [];
    foreach ($sections as $sec) {
        $g = $grades[(int)$sec['id']];
        $sum = sf_promotion_summary($g);
        $out = count(array_filter($g['learners'], fn($l) => enrol_exited($l)));
        $gas = [];
        foreach ($g['learners'] as $id => $l) { if (!enrol_exited($l) && $g['students'][$id]['ga'] !== null) { $gas[] = $g['students'][$id]['ga']; } }
        $allGa = array_merge($allGa, $gas);
        $row = [$sum['total']['M'], $sum['total']['F'], $sum['total']['T'], null, $sum['actions']['promoted']['T'], $sum['actions']['remedial']['T'], $sum['actions']['retained']['T'], $out, $sum['incomplete']['T']];
        foreach ($row as $k => $v) { $tot[$k] += (int)$v; }
        echo '<tr><td>' . h(section_title($sec)) . '</td><td>' . h($sec['adviser_name'] ?? '') . '</td>';
        foreach ($row as $k => $v) { echo '<td class="c">' . ($k === 3 ? ($gas ? $f2(array_sum($gas) / count($gas)) : '') : (int)$v) . '</td>'; }
        echo '<td class="no-print c"><a href="' . h($base . '&section=' . (int)$sec['id']) . '">Bawat learner</a></td></tr>';
    }
    echo '<tr class="total"><td colspan="2">SCHOOL TOTAL</td>';
    foreach ($tot as $k => $v) { echo '<td class="c">' . ($k === 3 ? ($allGa ? $f2(array_sum($allGa) / count($allGa)) : '') : (int)$v) . '</td>'; }
    echo '<td class="no-print"></td></tr></tbody></table>';
    sf_signature([['Prepared by:', $u['full_name'], ''], ['Approved by:', $school['head_name'], 'School Head']]);
}
echo '</div>';
page_footer();
