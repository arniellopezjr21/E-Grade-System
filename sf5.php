<?php
/** SF5 Report on Promotion and Level of Proficiency (kada section). */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf_grades.php';
$section = require_section_for_form('sf5', (int)($_GET['section'] ?? 0));
$sid = (int)$section['id'];
$cfg = sf_config();
$set = grading_settings('k12', $section['school_settings']);
$g = sf_grades([$section], $set)[$sid];
$sum = sf_promotion_summary($g);
$active = array_filter($g['learners'], fn($l) => !enrol_exited($l));
$groups = ['M' => array_filter($active, fn($l) => $l['sex'] === 'M'), 'F' => array_filter($active, fn($l) => $l['sex'] === 'F')];
$line = function (array $l) use ($g, $cfg): array {
    $s = $g['students'][(int)$l['id']];
    $areas = array_merge($s['failed'], array_map(fn($a) => $a . ' (incomplete)', $s['incomplete']));
    return [$l['lrn'], person_name($l), show_grade($s['ga_round']), $s['action'] ? $cfg['actions'][$s['action']] : '', implode(', ', $areas)];
};
$title = 'School Form 5 (SF 5) Report on Promotion and Level of Proficiency';
$sub = 'Revised to conform with the instructions of ' . $cfg['policy'];
$pairs = sf_header_pairs($section, $section, ['Curriculum' => $section['curriculum']]);
$range = fn(array $d) => $d[0] === 0 ? ($d[1] . ' and below') : ($d[0] . '-' . $d[1]);
$actionList = implode(', ', array_slice($cfg['actions'], 0, -1)) . ', or ' . end($cfg['actions']);
$failHead = 'Incomplete/Failed Learning Area/s as of end of current School Year';

if (get_str('format') === 'xlsx') {
    require __DIR__ . '/inc/xlsx.php';
    $rows = xlsx_header_rows($title, $sub, $pairs);
    $rows[] = xrow(['LRN', "LEARNER'S NAME (Last Name, First Name, Middle Name)", 'GENERAL AVERAGE', 'ACTION TAKEN: ' . $actionList, $failHead], 'h');
    foreach (['M' => 'MALE', 'F' => 'FEMALE'] as $sx => $label) {
        foreach ($groups[$sx] as $l) { $v = $line($l); $rows[] = [xc($v[0]), xc($v[1]), xc($v[2], 'dc'), xc($v[3], 'dc'), xc($v[4], 'dw')]; }
        $rows[] = xrow(['', 'TOTAL ' . $label . ': ' . count($groups[$sx]), '', '', ''], 'db');
    }
    $rows[] = xrow(['', 'COMBINED: ' . count($active), '', '', ''], 'db');
    $rows[] = [];
    $rows[] = xrow(['SUMMARY TABLE', 'STATUS', 'MALE', 'FEMALE', 'TOTAL'], 'h');
    foreach ($cfg['actions'] as $k => $label) { $rows[] = xrow(['', $label, $sum['actions'][$k]['M'], $sum['actions'][$k]['F'], $sum['actions'][$k]['T']], 'dc'); }
    $rows[] = [];
    $rows[] = xrow(["LEVEL OF PROFICIENCY (Based on Learners' General Average)", 'Descriptors & Grading Scale', 'MALE', 'FEMALE', 'TOTAL'], 'h');
    foreach ($cfg['descriptors'] as $d) { $rows[] = xrow(['', $d[2] . ' (' . $range($d) . ')', $sum['levels'][$d[2]]['M'], $sum['levels'][$d[2]]['F'], $sum['levels'][$d[2]]['T']], 'dc'); }
    $rows[] = [];
    $rows[] = ['', xc('PREPARED BY: ' . ($section['adviser_name'] ?? '') . ' (Class Adviser)', ''), '', xc('CERTIFIED CORRECT & SUBMITTED: ' . $section['head_name'] . ' (School Head)', '')];
    $rows[] = ['', xc('REVIEWED BY: ______________________ (Division Representative)', '')];
    xlsx_send('SF5_' . $section['grade_level'] . '-' . $section['name'] . '_' . $section['school_year'] . '.xlsx', 'SF5', $rows, [1 => 26, 2 => 40, 3 => 12, 4 => 26, 5 => 50]);
}

page_header('SF5 · ' . section_title($section), ['print' => 'A4 landscape']);
sf_print_bar('sf5', ['section' => $sid], 'Papel: A4, landscape.');
sf_warnings($g['missing']);
echo '<div class="sheet a4l">';
sf_title_block($title, $sub, $pairs);
echo '<div class="cols"><div style="flex:3"><table class="sf"><thead><tr><th>LRN</th><th>LEARNER\'S NAME<br>(Last Name, First Name, Middle Name)</th><th>GENERAL AVERAGE</th><th>ACTION TAKEN:<br>' . h($actionList) . '</th><th>' . h($failHead) . '</th></tr></thead><tbody>';
foreach (['M' => 'MALE', 'F' => 'FEMALE'] as $sx => $label) {
    foreach ($groups[$sx] as $l) {
        $v = $line($l);
        echo '<tr><td class="c">' . h($v[0]) . '</td><td>' . h($v[1]) . '</td><td class="c">' . h($v[2]) . '</td><td class="c">' . h($v[3]) . '</td><td>' . h($v[4]) . '</td></tr>';
    }
    echo '<tr class="total"><td class="c">' . count($groups[$sx]) . '</td><td colspan="4">&lt;=== TOTAL ' . $label . '</td></tr>';
}
echo '<tr class="total"><td class="c">' . count($active) . '</td><td colspan="4">&lt;=== COMBINED</td></tr></tbody></table></div>';
echo '<div style="flex:2"><table class="sf"><tr><th colspan="4">SUMMARY TABLE</th></tr><tr><th>STATUS</th><th>MALE</th><th>FEMALE</th><th>TOTAL</th></tr>';
foreach ($cfg['actions'] as $k => $label) {
    echo '<tr><td><b>' . h($label) . '</b></td><td class="c">' . $sum['actions'][$k]['M'] . '</td><td class="c">' . $sum['actions'][$k]['F'] . '</td><td class="c">' . $sum['actions'][$k]['T'] . '</td></tr>';
}
echo '</table><table class="sf" style="margin-top:3mm"><tr><th colspan="4">LEVEL OF PROFICIENCY (Based on Learners\' General Average)</th></tr><tr><th>Descriptors &amp; Grading Scale</th><th>MALE</th><th>FEMALE</th><th>TOTAL</th></tr>';
foreach ($cfg['descriptors'] as $d) {
    echo '<tr><td><b>' . h($d[2]) . '</b> (' . h($range($d)) . ')</td><td class="c">' . $sum['levels'][$d[2]]['M'] . '</td><td class="c">' . $sum['levels'][$d[2]]['F'] . '</td><td class="c">' . $sum['levels'][$d[2]]['T'] . '</td></tr>';
}
echo '</table>';
echo '<div class="sig" style="flex-direction:column;gap:2mm"><div><div>PREPARED BY:</div><div class="line">' . h($section['adviser_name'] ?? '') . '</div><div class="cap">Class Adviser (Name and Signature)</div></div>'
    . '<div><div>CERTIFIED CORRECT &amp; SUBMITTED:</div><div class="line">' . h($section['head_name']) . '</div><div class="cap">School Head (Name and Signature)</div></div>'
    . '<div><div>REVIEWED BY:</div><div class="line"></div><div class="cap">Division Representative (Name and Signature)</div></div></div>';
echo '<div class="legend"><b>GUIDELINES:</b><br>1. Do not include Dropouts and Transferred Out (D.O. 4, s. 2014).<br>2. To be prepared by the Adviser. The Adviser should indicate the General Average based on the learner\'s SF9.<br>3. On the summary table, reflect the total number of learners PROMOTED (Final Grade of at least ' . (int)$cfg['passing'] . ' in ALL learning areas), for SUMMER REMEDIAL CLASS (failed in not more than ' . (int)$cfg['max_failed_for_remedial'] . ' learning areas), and RETAINED (failed in more than ' . (int)$cfg['max_failed_for_remedial'] . ' learning areas).<br>4. Protocols of validation &amp; submission are under the discretion of the Schools Division Superintendent.</div>';
echo '</div></div></div>';
page_footer();
