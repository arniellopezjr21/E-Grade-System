<?php
/** SF6 Summarized Report on Promotion and Level of Proficiency (buong paaralan, kada grade). */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf_grades.php';
$school = require_school_for_form('sf6', (int)($_GET['school'] ?? (current_user()['school_id'] ?? 0)));
$schoolId = (int)$school['id'];
$sy = sf_school_year($school);
$cfg = sf_config();
$sections = school_sections($schoolId, $sy);
$all = sf_grades($sections, grading_settings('k12', $school['settings']));
$zero = ['M' => 0, 'F' => 0, 'T' => 0];
$rowKeys = [];
foreach ($cfg['actions'] as $k => $label) { $rowKeys['a:' . $k] = $label; }
foreach ($cfg['descriptors'] as $d) { $rowKeys['l:' . $d[2]] = $d[2] . ' (' . ($d[0] === 0 ? $d[1] . ' and below' : $d[0] . '-' . $d[1]) . ')'; }
$grades = [];
$incomplete = [];
foreach ($sections as $sec) {
    $g = $sec['grade_level'];
    $grades[$g] ??= array_fill_keys(array_keys($rowKeys), $zero) + ['total' => $zero];
    $s = sf_promotion_summary($all[(int)$sec['id']]);
    foreach (['M', 'F', 'T'] as $k) {
        foreach ($cfg['actions'] as $a => $x) { $grades[$g]['a:' . $a][$k] += $s['actions'][$a][$k]; }
        foreach ($cfg['descriptors'] as $d) { $grades[$g]['l:' . $d[2]][$k] += $s['levels'][$d[2]][$k]; }
        $grades[$g]['total'][$k] += $s['total'][$k] - $s['incomplete'][$k];
    }
    if ($s['incomplete']['T'] > 0) { $incomplete[] = section_title($sec) . ': ' . $s['incomplete']['T'] . ' mag-aaral ang hindi pa kumpleto ang marka (hindi kasama sa bilang).'; }
}
$grand = array_fill_keys(array_keys($rowKeys), $zero) + ['total' => $zero];
foreach ($grades as $vals) { foreach ($vals as $key => $mf) { foreach ($mf as $k => $n) { $grand[$key][$k] += $n; } } }
$title = 'School Form 6 (SF6) Summarized Report on Promotion and Level of Proficiency';
$sub = '(This replaces Form 20) · ' . $cfg['policy'];
$pairs = sf_header_pairs($school, null, ['School Year' => $sy]);
$table = [];   // mga hanay bilang listahan ng cell, para sa print at Excel
foreach ($rowKeys + ['total' => 'TOTAL'] as $key => $label) {
    $line = [$label];
    foreach ($grades as $vals) { array_push($line, $vals[$key]['M'], $vals[$key]['F'], $vals[$key]['T']); }
    array_push($line, $grand[$key]['M'], $grand[$key]['F'], $grand[$key]['T']);
    $table[$key] = $line;
}

if (get_str('format') === 'xlsx') {
    require __DIR__ . '/inc/xlsx.php';
    $rows = xlsx_header_rows($title, $sub, $pairs);
    $hdrRow = count($rows) + 1;
    $top = ['SUMMARY TABLE'];
    foreach (array_keys($grades) as $g) { array_push($top, strtoupper(grade_label((string)$g)), '', ''); }
    array_push($top, 'TOTAL', '', '');
    $rows[] = xrow($top, 'h');
    $rows[] = xrow(array_merge([''], array_merge(...array_fill(0, count($grades) + 1, ['MALE', 'FEMALE', 'TOTAL']))), 'h');
    foreach ($table as $key => $line) {
        if ($key === 'l:' . $cfg['descriptors'][0][2]) { $rows[] = xrow(array_merge(["LEVEL OF PROFICIENCY (Based on Learners' General Average)"], array_fill(0, count($line) - 1, '')), 'db'); }
        $rows[] = array_merge([xc($line[0], $key === 'total' ? 'db' : 'd')], xrow(array_slice($line, 1), $key === 'total' ? 'dbc' : 'dc'));
    }
    $rows[] = [];
    $rows[] = [xc('Prepared and Submitted by: ' . $school['head_name'] . ' (School Head)', 'b')];
    $rows[] = [xc('Reviewed & Validated by: ______________________ (Division Representative)', '')];
    $rows[] = [xc('Noted by: ______________________ (Schools Division Superintendent)', '')];
    xlsx_send('SF6_' . $school['school_code'] . '_' . $sy . '.xlsx', 'SF6', $rows, [1 => 44] + array_fill(2, (count($grades) + 1) * 3, 9), xmerges($hdrRow, 2, count($grades) + 1, 3));
}

page_header('SF6 · ' . $school['name'], ['print' => 'legal landscape']);
sf_print_bar('sf6', ['school' => $schoolId, 'sy' => $sy], 'Papel: Legal, landscape.');
$warn = $incomplete;
if (!$sections) { $warn[] = 'Walang section sa SY ' . $sy . '.'; }
sf_warnings($warn);
echo '<div class="sheet legl">';
sf_title_block($title, $sub, $pairs);
echo '<table class="sf"><thead><tr><th rowspan="2">SUMMARY TABLE</th>';
foreach (array_keys($grades) as $g) { echo '<th colspan="3">' . h(strtoupper(grade_label((string)$g))) . '</th>'; }
echo '<th colspan="3">TOTAL</th></tr><tr>' . str_repeat('<th>MALE</th><th>FEMALE</th><th>TOTAL</th>', count($grades) + 1) . '</tr></thead><tbody>';
foreach ($table as $key => $line) {
    if ($key === 'l:' . $cfg['descriptors'][0][2]) { echo '<tr class="grp"><td colspan="' . count($line) . '">LEVEL OF PROFICIENCY (Based on Learners\' General Average)</td></tr>'; }
    echo '<tr' . ($key === 'total' ? ' class="total"' : '') . '><td><b>' . h($line[0]) . '</b></td>';
    foreach (array_slice($line, 1) as $v) { echo '<td class="c">' . (int)$v . '</td>'; }
    echo '</tr>';
}
echo '</tbody></table>';
echo '<div class="legend"><b>GUIDELINES:</b> 1. After receiving and validating the Report for Promotion submitted by the class adviser, the School Head shall compute the grade level total and school total. 2. This report together with the copy of Report for Promotion submitted by the class adviser shall be forwarded to the Division Office by the end of the school year. 3. The Report on Promotion per grade level is reflected in the End of School Year Report of GESP/GSSP. 4. Protocols of validation &amp; submission are under the discretion of the Schools Division Superintendent.</div>';
sf_signature([['Prepared and Submitted by:', $school['head_name'], 'SCHOOL HEAD'], ['Reviewed & Validated by:', '', 'DIVISION REPRESENTATIVE'], ['Noted by:', '', 'SCHOOLS DIVISION SUPERINTENDENT']]);
echo '</div>';
page_footer();
