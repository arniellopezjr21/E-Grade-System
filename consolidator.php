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
breadcrumb($detailId ? [[$school['name'], $base], ['Consolidator', $base . '&term=' . $col], [section_title($secById[$detailId]), null]] : [[$school['name'], null], ['Consolidator', null]]);
page_hero('Consolidator', 'Buod ng bawat subject at section: MPS, mean, pumasa, General Average at kalagayan ng mga learner. ' . $school['name'] . ' · SY ' . $sy . '.', '',
    [stat_card('Mga section', count($sections), 'slate', 'grid'), stat_card('Ipinapakita', $detailId ? 'Final Grade' : $colLabel, 'blue', 'chart')], 'School Head at SuperAdmin');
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
    empty_state('chart', 'Wala pang section sa SY ' . $sy, 'Gumawa muna ng mga section at subject para may ma-consolidate.', '<a class="btn" href="advisory.php?list=1">Mga Advisory</a>');
    page_footer();
    exit;
}
$pairs = ['School' => $school['name'], 'School ID' => $school['school_code'], 'Region' => $school['region'], 'Division' => $school['division'], 'School Year' => $sy];
echo '<div class="sheet a4l">';

if ($detailId) {
    /* ---- Isang section: General Average at kalagayan ng bawat learner ---- */
    $sec = $secById[$detailId];
    $g = $grades[$detailId];
    print_letterhead($schoolId, $school['name'], 'SY ' . $sy);
    sf_title_block('GENERAL AVERAGE AND STATUS OF LEARNERS', section_title($sec) . ' · Adviser: ' . ($sec['adviser_name'] ?? ''), $pairs);
    $gas = [];
    foreach ($g['learners'] as $id => $l) { $gas[$id] = enrol_exited($l) ? null : $g['students'][$id]['ga']; }
    $tie = $cfg['rules']['rank_tie'];
    $rank = rank_grades($gas, $tie);
    $rankSex = rank_within($gas, array_column($g['learners'], 'sex', 'id'), $tie);
    echo '<table class="sf"><thead><tr><th style="width:8mm">#</th><th style="width:28mm">LRN</th><th>LEARNER\'S NAME</th><th style="width:12mm">Sex</th><th style="width:24mm">General Average</th><th style="width:14mm">Rank</th><th style="width:18mm">Rank (by sex)</th><th style="width:44mm">Status</th><th>Failed / incomplete learning areas</th></tr></thead><tbody>';
    $i = 0;
    foreach ($g['learners'] as $id => $l) {
        $s = $g['students'][$id];
        if ($l['status'] === 'transferred_out') { $status = 'TRANSFERRED OUT'; }
        elseif ($l['status'] === 'dropped') { $status = 'DROPPED'; }
        elseif ($l['status'] === 'nls') { $status = 'NO LONGER IN SCHOOL'; }
        elseif ($s['action'] === 'promoted') { $status = 'PROMOTED'; }
        elseif ($s['action'] === 'retained') { $status = 'RETAINED'; }
        elseif ($s['action'] === 'remedial') { $status = h($cfg['actions']['remedial']); }
        else { $status = 'Incomplete grades'; }
        echo '<tr><td class="c">' . (++$i) . '</td><td class="c">' . h($l['lrn']) . '</td><td>' . h(person_name($l)) . '</td><td class="c">' . h($l['sex']) . '</td><td class="c"><b>' . h(enrol_exited($l) ? '' : show_grade($s['ga_round'])) . '</b></td><td class="c">' . ($rank[$id] ?? '') . '</td><td class="c">' . ($rankSex[$id] ?? '') . '</td><td class="c">' . $status . ($s['honor'] !== '' && !enrol_exited($l) ? '<br><b>' . h($s['honor']) . '</b>' : '') . '</td><td>'
            . h(implode(', ', array_merge($s['failed'], array_map(fn($a) => $a . ' (incomplete)', $s['incomplete'])))) . '</td></tr>';
    }
    echo '</tbody></table><div class="legend">Promoted = no failed learning area · ' . h($cfg['actions']['remedial']) . ' = up to ' . (int)$cfg['max_failed_for_remedial'] . ' failed · Retained = more failed (DepEd Order No. 8, s. 2015). Honors: DepEd Order No. 36, s. 2016. Rank is based on the unrounded General Average; ties share a rank.</div>';
    sf_signature([['Prepared by:', $sec['adviser_name'] ?? '', 'Class Adviser'], ['Approved by:', $school['head_name'], 'School Head']]);
} else {
    /* ---- A. Bawat subject ng bawat section ---- */
    print_letterhead($schoolId, $school['name'], 'SY ' . $sy);
    sf_title_block('CONSOLIDATED REPORT ON LEARNING OUTCOMES', $colLabel . ' · per learning area and section', $pairs);
    $classes = q('SELECT c.*, t.full_name AS teacher_name, s.name AS school_name, s.level AS school_level, s.settings AS school_settings
                  FROM classes c JOIN users t ON t.id = c.teacher_id JOIN schools s ON s.id = c.school_id
                  WHERE c.school_id = ? AND c.school_year = ? AND c.section_id IS NOT NULL ORDER BY c.learning_area, c.subject', [$schoolId, $sy])->fetchAll();
    usort($classes, fn($a, $b) => [grade_sort((string)$a['grade_level']), $a['section_label'], $a['learning_area']] <=> [grade_sort((string)$b['grade_level']), $b['section_label'], $b['learning_area']]);
    $mpsPass = (float)$cfg['rules']['mps_pass'];
    echo '<table class="sf"><thead><tr><th rowspan="2">Grade &amp; Section</th><th rowspan="2">Learning Area</th><th rowspan="2">Teacher</th><th rowspan="2">Learners</th><th rowspan="2">With grade</th>'
        . '<th colspan="6">RAW SCORES</th><th colspan="4">GRADES</th></tr><tr><th>Total items</th><th>Mean</th><th>Median</th><th>SD</th><th>MPS</th><th>≥' . (int)$mpsPass . '% of items</th>'
        . '<th>Mean grade</th><th>Passed (≥' . (int)$set['passing'] . ')</th><th>% Passed</th><th>Level of Proficiency</th></tr></thead><tbody>';
    $allGrades = [];
    $sumRaw = 0.0;
    $sumItems = 0.0;
    $sumHit = 0;
    foreach ($classes as $c) {
        if (!isset($secById[(int)$c['section_id']])) { continue; }
        $cset = class_grading($set, $c['weights']);
        $rec = class_record($c, $cset);
        $items = array_filter($rec['items'], fn($i) => $col === 'final' || (int)$i['term'] === $col);
        $totalItems = (float)array_sum(array_column($items, 'max_score'));
        $vals = [];
        $raw = [];
        foreach ($rec['grades'] as $lid => $g) {
            $grade = $col === 'final' ? $g['final'] : ($g['terms'][$col] ?? null);
            $vals[] = $grade;
            if ($grade === null) { continue; }   // mga may kumpletong marka lang ang kasama sa MPS
            $sum = 0.0;
            foreach ($items as $i) { $sum += (float)($rec['scores'][$lid][(int)$i['id']] ?? 0); }
            $raw[] = $sum;
        }
        $st = grade_stats($vals, (float)$set['passing']);
        $mp = mps_stats($raw, $totalItems, $mpsPass);   // MPS = mean / kabuuang aytem x 100
        $allGrades = array_merge($allGrades, array_filter($vals, fn($v) => $v !== null));
        $sumRaw += array_sum($raw);
        $sumItems += $totalItems * count($raw);
        $sumHit += $mp['passed'];
        echo '<tr><td>' . h(trim(grade_label((string)$c['grade_level']) . ' - ' . $c['section_label'])) . '</td><td>' . h($c['learning_area'] ?: $c['subject']) . '</td><td>' . h($c['subject_teacher'] !== '' ? $c['subject_teacher'] : $c['teacher_name']) . '</td>'
            . '<td class="c">' . count($vals) . '</td><td class="c">' . $st['n'] . '</td><td class="c">' . ($mp['n'] ? rtrim(rtrim(number_format($totalItems, 2, '.', ''), '0'), '.') : '') . '</td><td class="c">' . $f2($mp['mean']) . '</td><td class="c">' . $f2($mp['median']) . '</td><td class="c">' . $f2($mp['sd']) . '</td>'
            . '<td class="c"><b>' . $f2($mp['mps']) . '</b></td><td class="c">' . ($mp['n'] ? $mp['passed'] : '') . '</td><td class="c">' . $f2($st['mean']) . '</td>'
            . '<td class="c">' . ($st['n'] ? $st['passed'] : '') . '</td><td class="c">' . ($st['n'] ? $f2($st['pass_pct']) . '%' : '') . '</td><td class="c">' . h($st['n'] ? descriptor_for(round($st['mean']), $cfg['rules'])[0] : 'No grades yet') . '</td></tr>';
    }
    if (!$classes) { echo '<tr><td colspan="15" class="c">No subjects are linked to sections yet.</td></tr>'; }
    $st = grade_stats($allGrades, (float)$set['passing']);
    echo '<tr class="total"><td colspan="4">SCHOOL TOTAL</td><td class="c">' . $st['n'] . '</td><td colspan="4"></td><td class="c">' . ($sumItems > 0 ? $f2($sumRaw / $sumItems * 100) : '') . '</td><td class="c">' . ($sumItems > 0 ? $sumHit : '') . '</td><td class="c">' . $f2($st['mean']) . '</td><td class="c">' . ($st['n'] ? $st['passed'] : '')
        . '</td><td class="c">' . ($st['n'] ? $f2($st['pass_pct']) . '%' : '') . '</td><td class="c">' . h($st['n'] ? descriptor_for(round($st['mean']), $cfg['rules'])[0] : '') . '</td></tr>';
    echo '</tbody></table>';
    echo '<div class="legend">MPS = mean raw score ÷ total number of items × 100 · Mean, Median, SD = of raw scores · Level of Proficiency: ' . h(implode(', ', array_map(fn($d) => $d[2] . ' ' . $d[0] . '–' . $d[1], $cfg['rules']['descriptors']))) . '.</div>';

    /* ---- B. Kalagayan ng bawat section ---- */
    echo '<h1 class="sf-title" style="margin-top:6mm">GENERAL AVERAGE AND STATUS PER SECTION</h1><p class="sf-sub">End of school year status based on final grades</p>';
    echo '<table class="sf"><thead><tr><th>Grade &amp; Section</th><th>Adviser</th><th>Male</th><th>Female</th><th>Total</th><th>Mean General Average</th><th>Promoted</th><th>' . h(ucwords(strtolower($cfg['actions']['remedial']))) . '</th><th>Retained</th><th>Transferred Out / Dropped</th><th>Incomplete grades</th><th class="no-print"></th></tr></thead><tbody>';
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
