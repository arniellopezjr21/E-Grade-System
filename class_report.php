<?php
/** Mga ulat ng class record na ipi-print (A4 landscape): Grading Sheet kada term at Summary of Grades na may Ranking. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/class_lib.php';

$class = load_class_for_user((int)($_GET['id'] ?? 0));   // may-ari ng klase o SuperAdmin lang
$cid = (int)$class['id'];
$isK12 = $class['school_level'] === 'k12';
$set = class_grading(grading_settings($class['school_level'], $class['school_settings']), $class['weights'] ?? null);
$type = get_str('type') === 'summary' ? 'summary' : 'sheet';
$term = (int)($_GET['term'] ?? 1);
if (!isset($set['terms'][$term])) { $term = (int)array_key_first($set['terms']); }
$letters = isset($_GET['letters']);
$rec = class_record($class, $set);
$school = q('SELECT * FROM schools WHERE id = ?', [$class['school_id']])->fetch();
$teacher = $class['subject_teacher'] !== '' ? $class['subject_teacher'] : $class['teacher_name'];
$n = fn($v, int $d = 2) => $v === null ? '' : number_format((float)$v, $d);
$trim = fn($v) => strpos((string)$v, '.') === false ? (string)$v : rtrim(rtrim((string)$v, '0'), '.');
$pairs = ['School' => $school['name'], 'School ID' => $school['school_code'] ?? '', 'School Year' => $class['school_year'],
    'Grade & Section' => trim(grade_label((string)$class['grade_level']) . ' ' . $class['section_label']), 'Subject' => $class['subject'], 'Teacher' => $teacher];
if (!empty($school['region'])) { $pairs = ['Region' => $school['region'], 'Division' => $school['division'] ?? ''] + $pairs; }
$groups = ['MALE' => array_values(array_filter($rec['learners'], fn($l) => $l['sex'] !== 'F')), 'FEMALE' => array_values(array_filter($rec['learners'], fn($l) => $l['sex'] === 'F'))];

page_header(($type === 'summary' ? 'Summary of Grades' : 'Grading Sheet') . ' · ' . $class['subject'], ['print' => 'A4 landscape']);
$self = 'class_report.php?id=' . $cid . '&type=' . $type;
echo '<div class="print-bar no-print"><a class="btn btn-light" href="class.php?id=' . $cid . '&view=grades">&larr; Class Record</a>';
echo '<button class="btn" type="button" onclick="window.print()">' . icon('print') . ' I-print / I-save bilang PDF</button>';
if ($type === 'sheet') {
    foreach ($set['terms'] as $t => $label) { echo '<a class="btn ' . ($t == $term ? 'btn-gold' : 'btn-light') . '" href="' . h($self . '&term=' . $t) . '">' . h($label) . '</a>'; }
    echo '<a class="btn btn-light" href="class_report.php?id=' . $cid . '&type=summary">Summary na may Ranking</a>';
} else {
    echo '<a class="btn btn-light" href="' . h($self . ($letters ? '' : '&letters=1')) . '">' . ($letters ? 'Ipakita bilang numero' : 'Ipakita bilang letra') . '</a>';
    echo '<a class="btn btn-light" href="class_report.php?id=' . $cid . '&type=sheet&term=1">Grading Sheet</a>';
}
echo '<span class="muted small">Sa print dialog: piliin ang A4 at Landscape.</span></div>';
if (!$rec['learners']) {
    empty_state('inbox', 'Wala pang mag-aaral sa class record na ito', 'Magdagdag muna ng mga mag-aaral para may mailabas na ulat.', '<a class="btn" href="class.php?id=' . $cid . '&view=learners">Mga Mag-aaral</a>');
    page_footer();
    exit;
}
echo '<div class="sheet a4l">';
if ($type === 'sheet') {
    $items = array_values(array_filter($rec['items'], fn($i) => (int)$i['term'] === $term));
    $by = ['ww' => [], 'pt' => [], 'ex' => []];
    foreach ($items as $it) { $by[$it['component']][] = $it; }
    $names = ['ww' => 'WRITTEN WORK', 'pt' => 'PERFORMANCE TASK', 'ex' => $isK12 ? 'TERM ASSESSMENT' : 'EXAM'];
    print_letterhead((int)$class['school_id'], $class['school_name'], 'Class Record · SY ' . $class['school_year']);
    sf_title_block('GRADING SHEET', $set['terms'][$term] . ' · ' . weights_label($set), $pairs);
    echo '<table class="sf"><thead><tr><th rowspan="2" style="width:6mm">#</th><th rowspan="2" style="min-width:42mm">LEARNER\'S NAME</th>';
    foreach ($by as $c => $list) { echo '<th colspan="' . (count($list) + 3) . '">' . h($names[$c]) . ' (' . h($trim(number_format($set['weights'][$c], 2))) . '%)</th>'; }
    echo '<th rowspan="2">Initial Grade</th><th rowspan="2">' . ($isK12 ? 'Term Grade' : 'Grade') . '</th></tr><tr>';
    foreach ($by as $c => $list) {
        foreach ($list as $i => $it) { echo '<th title="' . h($it['title']) . '">' . ($i + 1) . '</th>'; }
        echo '<th>Total</th><th>PS</th><th>WS</th>';
    }
    echo '</tr><tr class="total"><td></td><td>HIGHEST POSSIBLE SCORE</td>';
    foreach ($by as $c => $list) {
        foreach ($list as $it) { echo '<td class="c">' . h($trim($it['max_score'])) . '</td>'; }
        echo '<td class="c">' . ($list ? h($trim(array_sum(array_column($list, 'max_score')))) : '') . '</td><td class="c">' . ($list ? '100.00' : '') . '</td><td class="c">' . ($list ? h($trim(number_format($set['weights'][$c], 2))) . '%' : '') . '</td>';
    }
    echo '<td></td><td></td></tr></thead><tbody>';
    $span = 4 + count($items) + 9;
    foreach ($groups as $gname => $list) {
        if (!$list) { continue; }
        echo '<tr class="grp"><td colspan="' . $span . '">' . $gname . '</td></tr>';
        foreach ($list as $i => $l) {
            $lid = (int)$l['id'];
            $g = $rec['grades'][$lid];
            $d = $g['detail'][$term] ?? [];
            echo '<tr><td class="c">' . ($i + 1) . '</td><td>' . h(person_name($l)) . '</td>';
            foreach ($by as $c => $citems) {
                $tot = 0.0; $has = false;
                foreach ($citems as $it) {
                    $v = $rec['scores'][$lid][(int)$it['id']] ?? '';
                    if ($v !== '') { $tot += (float)$v; $has = true; }
                    echo '<td class="c">' . h($v === '' ? '' : $trim($v)) . '</td>';
                }
                echo '<td class="c">' . ($has ? h($trim(number_format($tot, 2, '.', ''))) : '') . '</td><td class="c">' . ($has ? $n($d[$c] ?? null) : '') . '</td><td class="c">' . ($has ? $n($d['ws'][$c] ?? null) : '') . '</td>';
            }
            $man = in_array($term, $g['overridden'], true);
            echo '<td class="c">' . $n($d['initial'] ?? null) . '</td><td class="c"><b>' . ($g['terms'][$term] === null ? '' : (int)$g['terms'][$term]) . ($man ? '*' : '') . '</b></td></tr>';
        }
    }
    echo '</tbody></table>';
    echo '<div class="legend"><b>Mga gawain:</b> ';
    foreach ($by as $c => $list) { foreach ($list as $i => $it) { echo h(strtoupper($c === 'ex' ? 'QA' : $c) . ($i + 1) . ' = ' . $it['title']) . '; '; } }
    echo '<br>PS = Total ÷ HPS × 100 · WS = PS × weight · Initial Grade = sum of WS · * = manually entered grade</div>';
} else {
    $finals = [];
    foreach ($rec['learners'] as $l) { $finals[(int)$l['id']] = $rec['grades'][(int)$l['id']]['final']; }
    $tie = grading_rules()['rank_tie'];
    $rank = rank_grades($finals, $tie);
    $rankSex = rank_within($finals, array_column($rec['learners'], 'sex', 'id'), $tie);
    $show = function (?int $g) use ($letters): string { if ($g === null) { return ''; } return $letters ? descriptor_for($g, grading_rules())[1] : (string)$g; };
    print_letterhead((int)$class['school_id'], $class['school_name'], 'Class Record · SY ' . $class['school_year']);
    sf_title_block('SUMMARY OF GRADES PER TERM WITH RANKING', weights_label($set) . ($letters ? ' · letter grades' : ''), $pairs);
    echo '<table class="sf"><thead><tr><th style="width:8mm">#</th><th>LEARNER\'S NAME</th>';
    foreach ($set['terms'] as $label) { echo '<th style="width:24mm">' . h($label) . '</th>'; }
    echo '<th style="width:26mm">Final Average</th><th style="width:16mm">Rank</th><th style="width:20mm">Rank (by sex)</th><th style="width:40mm">Remarks</th></tr></thead><tbody>';
    foreach ($groups as $gname => $list) {
        if (!$list) { continue; }
        echo '<tr class="grp"><td colspan="' . (6 + count($set['terms'])) . '">' . $gname . '</td></tr>';
        foreach ($list as $i => $l) {
            $lid = (int)$l['id'];
            $g = $rec['grades'][$lid];
            echo '<tr><td class="c">' . ($i + 1) . '</td><td>' . h(person_name($l)) . '</td>';
            foreach ($g['terms'] as $t => $tg) { echo '<td class="c">' . h($show($tg)) . (in_array((int)$t, $g['overridden'], true) ? '*' : '') . '</td>'; }
            echo '<td class="c"><b>' . h($show($g['final'])) . '</b></td><td class="c">' . ($rank[$lid] ?? '') . '</td><td class="c">' . ($rankSex[$lid] ?? '') . '</td><td>' . h($g['final'] === null ? '' : $g['remarks'] . ($isK12 ? ' · ' . descriptor_for($g['final'], grading_rules())[0] : '')) . '</td></tr>';
        }
    }
    $done = array_filter($finals, fn($f) => $f !== null);
    echo '</tbody></table><div class="legend">Learners with complete grades: ' . count($done) . ' of ' . count($finals)
        . ($done ? ' · Class average: ' . number_format(array_sum($done) / count($done), 2) . ' · Passed: ' . count(array_filter($done, fn($f) => $f >= $set['passing'])) : '')
        . ' · Rank is based on the Final Average; tied learners share a rank (' . ($tie === 'dense' ? '1, 1, 2' : '1, 1, 3') . ') · * = manually entered grade'
        . ($letters ? '<br>' . h(implode(' · ', array_map(fn($d) => $d[3] . ' = ' . $d[2] . ' (' . $d[0] . '–' . $d[1] . ')', grading_rules()['descriptors']))) : '') . '</div>';
}
$sig = [];
foreach (class_signatories($class) as [$role, $name]) { $sig[] = [$role . ':', $name, 'Signature over Printed Name']; }
sf_signature($sig);
echo '</div>';
page_footer();
