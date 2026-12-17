<?php
/** SF5A End of Semester and School Year Status of Learners for Senior High School. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf_grades.php';
require __DIR__ . '/inc/sf_shs.php';
$section = require_shs_section('sf5a');
$sid = (int)$section['id'];
$sem = (int)($_GET['semester'] ?? 1) === 2 ? 2 : 1;
$set = grading_settings('k12', $section['school_settings']);
$g = sf_grades([$section], $set, $sem)[$sid];
$year = $sem === 2 ? sf_grades([$section], $set)[$sid] : null;   // buong taon, para sa End of School Year Status
$active = array_filter($g['learners'], fn($l) => !enrol_exited($l));
$groups = ['M' => array_filter($active, fn($l) => $l['sex'] === 'M'), 'F' => array_filter($active, fn($l) => $l['sex'] === 'F')];
$zero = ['M' => 0, 'F' => 0, 'T' => 0];
$sum = ['COMPLETE' => $zero, 'INCOMPLETE' => $zero, 'REGULAR' => $zero, 'IRREGULAR' => $zero];
$lines = [];
foreach ($active as $id => $l) {
    $semStatus = shs_is_complete($g['students'][$id]) ? 'COMPLETE' : 'INCOMPLETE';
    $syStatus = $year ? (shs_is_complete($year['students'][$id]) ? 'REGULAR' : 'IRREGULAR') : '';
    foreach (array_filter([$semStatus, $syStatus]) as $k) { $sum[$k][$l['sex']]++; $sum[$k]['T']++; }
    $lines[$id] = [$l['lrn'], person_name($l), shs_back_subjects($g['students'][$id]), $semStatus, $syStatus];
}
$title = 'School Form 5A (SF5A) End of Semester and School Year Status of Learners for Senior High School';
$sub = '(This replaces Form 18-A) · ' . sf_config()['policy'];
$pairs = sf_header_pairs($section, $section, ['Semester' => $sem === 1 ? '1st' : '2nd', 'Track and Strand' => trim($section['track'] . ' - ' . $section['strand'], ' -')]);
$heads = ['LRN', "LEARNER'S NAME (Last Name, First Name, Middle Name)", 'BACK SUBJECT/S (List down subjects where learner obtained a failed mark)',
    'END OF SEMESTER STATUS (Complete/Incomplete)', 'END OF SCHOOL YEAR STATUS (Regular/Irregular)'];
$sumRows = $sem === 2 ? ['COMPLETE', 'INCOMPLETE', 'REGULAR', 'IRREGULAR'] : ['COMPLETE', 'INCOMPLETE'];

if (get_str('format') === 'xlsx') {
    require __DIR__ . '/inc/xlsx.php';
    $rows = xlsx_header_rows($title, $sub, $pairs);
    $rows[] = xrow($heads, 'h');
    foreach (['M' => 'MALE', 'F' => 'FEMALE'] as $sx => $label) {
        foreach ($groups[$sx] as $id => $l) { $v = $lines[$id]; $rows[] = [xc($v[0]), xc($v[1]), xc($v[2], 'dw'), xc($v[3], 'dc'), xc($v[4], 'dc')]; }
        $rows[] = xrow(['', 'TOTAL ' . $label . ': ' . count($groups[$sx]), '', '', ''], 'db');
    }
    $rows[] = xrow(['', 'COMBINED: ' . count($active), '', '', ''], 'db');
    $rows[] = [];
    $rows[] = xrow(['SUMMARY TABLE ' . ($sem === 1 ? '1ST' : '2ND') . ' SEM', 'STATUS', 'MALE', 'FEMALE', 'TOTAL'], 'h');
    foreach ($sumRows as $k) { $rows[] = xrow(['', $k, $sum[$k]['M'], $sum[$k]['F'], $sum[$k]['T']], 'dc'); }
    $rows[] = [];
    $rows[] = ['', xc('Prepared by: ' . ($section['adviser_name'] ?? '') . ' (Class Adviser)', ''), '', xc('Certified Correct by: ' . $section['head_name'] . ' (School Head)', '')];
    xlsx_send('SF5A_' . $section['grade_level'] . '-' . $section['name'] . '_Sem' . $sem . '.xlsx', 'SF5A', $rows, [1 => 26, 2 => 40, 3 => 50, 4 => 22, 5 => 22]);
}

page_header('SF5A · ' . section_title($section), ['print' => 'A4 landscape']);
sf_print_bar('sf5a', ['section' => $sid, 'semester' => $sem], 'Papel: A4, landscape.');
echo '<form method="get" class="row no-print" style="margin-bottom:1rem"><input type="hidden" name="section" value="' . $sid . '"><label class="fit">Semester<select name="semester" onchange="this.form.submit()">' . options([1 => '1st Semester', 2 => '2nd Semester'], $sem) . '</select></label></form>';
sf_warnings($g['missing']);
echo '<div class="sheet a4l">';
sf_title_block($title, $sub, $pairs);
echo '<div class="cols"><div style="flex:3"><table class="sf"><thead><tr><th>LRN</th><th>LEARNER\'S NAME<br>(Last Name, First Name, Middle Name)</th><th>BACK SUBJECT/S<br><span style="font-weight:400">List down subjects where learner obtained a failed mark</span></th><th>END OF SEMESTER STATUS<br>(Complete/Incomplete)</th><th>END OF SCHOOL YEAR STATUS<br>(Regular/Irregular)</th></tr></thead><tbody>';
foreach (['M' => 'MALE', 'F' => 'FEMALE'] as $sx => $label) {
    foreach ($groups[$sx] as $id => $l) {
        $v = $lines[$id];
        echo '<tr><td class="c">' . h($v[0]) . '</td><td>' . h($v[1]) . '</td><td>' . h($v[2]) . '</td><td class="c">' . h($v[3]) . '</td><td class="c">' . h($v[4]) . '</td></tr>';
    }
    echo '<tr class="total"><td class="c">' . count($groups[$sx]) . '</td><td colspan="4">&lt;=== TOTAL ' . $label . '</td></tr>';
}
echo '<tr class="total"><td class="c">' . count($active) . '</td><td colspan="4">&lt;=== COMBINED</td></tr></tbody></table></div>';
echo '<div style="flex:1.3"><table class="sf"><tr><th colspan="4">SUMMARY TABLE ' . ($sem === 1 ? '1ST' : '2ND') . ' SEM</th></tr><tr><th>STATUS</th><th>MALE</th><th>FEMALE</th><th>TOTAL</th></tr>';
foreach ($sumRows as $k) { echo '<tr><td><b>' . $k . '</b></td><td class="c">' . $sum[$k]['M'] . '</td><td class="c">' . $sum[$k]['F'] . '</td><td class="c">' . $sum[$k]['T'] . '</td></tr>'; }
echo '<tr class="total"><td>TOTAL</td><td class="c">' . count($groups['M']) . '</td><td class="c">' . count($groups['F']) . '</td><td class="c">' . count($active) . '</td></tr></table>';
echo '<div class="sig" style="flex-direction:column;gap:2mm"><div><div>Prepared by:</div><div class="line">' . h($section['adviser_name'] ?? '') . '</div><div class="cap">Signature of Class Adviser over Printed Name</div></div><div><div>Certified Correct by:</div><div class="line">' . h($section['head_name']) . '</div><div class="cap">Signature of School Head over Printed Name</div></div><div><div>Reviewed by:</div><div class="line"></div><div class="cap">Signature of Division Representative over Printed Name</div></div></div>';
echo '<div class="legend"><b>GUIDELINES:</b> This form shall be accomplished after each semester. End of Semester Status: Complete - passed all subjects for the semester; Incomplete - with back subject/s. End of School Year Status (2nd semester only): Regular - no back subjects for the whole school year; Irregular - with back subject/s.</div></div></div></div>';
page_footer();
