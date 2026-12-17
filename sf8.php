<?php
/** SF8 Learner's Basic Health and Nutrition Report (kada section). Pinakahuling sukat ng bawat learner, o isang piniling petsa. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
$section = require_section_for_form('sf8', (int)($_GET['section'] ?? 0));
$sid = (int)$section['id'];
$cfg = sf_config();
$learners = array_values(array_filter(section_learners($sid), fn($l) => !enrol_exited($l)));
$dates = q('SELECT DISTINCT measured_on FROM health_records WHERE section_id = ? ORDER BY measured_on DESC', [$sid])->fetchAll(PDO::FETCH_COLUMN);
$date = valid_date(get_str('date'));
if ($date && !in_array($date, $dates, true)) { $date = null; }
$rec = [];
foreach (q('SELECT * FROM health_records WHERE section_id = ? ORDER BY measured_on', [$sid]) as $r) {
    if ($date === null || $r['measured_on'] === $date) { $rec[(int)$r['student_id']] = $r; }   // ang huli ang nananaig
}
$zero = ['M' => 0, 'F' => 0, 'T' => 0];
$sum = ['bmi' => array_fill_keys($cfg['bmi_categories'], $zero), 'hfa' => array_fill_keys($cfg['hfa_categories'], $zero), 'assessed' => $zero];
$missing = [];
$line = function (array $l) use ($rec): array {
    $r = $rec[(int)$l['id']] ?? null;
    return [$l['lrn'], person_name($l), fmt_date($l['birthdate']), $r ? (string)(age_on($l['birthdate'], $r['measured_on']) ?? '') : '',
        $r ? num2((float)$r['weight_kg']) : '', $r ? num2((float)$r['height_m']) : '', $r ? number_format((float)$r['height_m'] ** 2, 4) : '',
        $r ? num2((float)$r['bmi']) : '', $r['bmi_category'] ?? '', $r['hfa_category'] ?? '', $r['remarks'] ?? ''];
};
foreach ($learners as $l) {
    $r = $rec[(int)$l['id']] ?? null;
    if (!$r) { $missing[] = $l['last_name']; continue; }
    $sum['assessed'][$l['sex']]++; $sum['assessed']['T']++;
    if (isset($sum['bmi'][$r['bmi_category']])) { $sum['bmi'][$r['bmi_category']][$l['sex']]++; $sum['bmi'][$r['bmi_category']]['T']++; }
    if (isset($sum['hfa'][$r['hfa_category']])) { $sum['hfa'][$r['hfa_category']][$l['sex']]++; $sum['hfa'][$r['hfa_category']]['T']++; }
}
$groups = ['M' => array_values(array_filter($learners, fn($l) => $l['sex'] === 'M')), 'F' => array_values(array_filter($learners, fn($l) => $l['sex'] === 'F'))];
$title = "School Form 8 (SF8) Learner's Basic Health and Nutrition Report";
$sub = '(For All Grade Levels)';
$pairs = sf_header_pairs($section, $section, ['Track/Strand (SHS)' => trim($section['track'] . ' ' . $section['strand']), 'Date of Assessment' => $date ? fmt_date($date) : ($dates ? 'Pinakahuli (' . fmt_date($dates[0]) . ')' : '')]);
$heads = ['LRN', "Learner's Name (Last Name, First Name, Name Extension, Middle Name)", 'Birthdate (MM/DD/YYYY)', 'Age', 'Weight (kg)', 'Height (m)', 'Height² (m²)', 'BMI (kg/m²)', 'BMI Category', 'Height-for-Age (HFA)', 'Remarks'];

if (get_str('format') === 'xlsx') {
    require __DIR__ . '/inc/xlsx.php';
    $rows = xlsx_header_rows($title, $sub, $pairs);
    $rows[] = xrow(array_merge(['No.'], $heads), 'h');
    foreach (['M' => 'MALE', 'F' => 'FEMALE'] as $sx => $label) {
        foreach ($groups[$sx] as $i => $l) { $rows[] = array_merge([xc($i + 1, 'dc'), xc($l['lrn']), xc(person_name($l))], xrow(array_slice($line($l), 2), 'dc')); }
        $rows[] = xrow(array_merge(['', '', 'TOTAL ' . $label . ': ' . count($groups[$sx])], array_fill(0, 9, '')), 'db');
    }
    $rows[] = [];
    $rows[] = xrow(['', 'SUMMARY TABLE', 'Nutritional Status (BMI)', 'MALE', 'FEMALE', 'TOTAL'], 'h');
    foreach ($sum['bmi'] as $k => $v) { $rows[] = xrow(['', '', $k, $v['M'], $v['F'], $v['T']], 'dc'); }
    $rows[] = xrow(['', '', 'Height-for-Age (HFA)', 'MALE', 'FEMALE', 'TOTAL'], 'h');
    foreach ($sum['hfa'] as $k => $v) { $rows[] = xrow(['', '', $k, $v['M'], $v['F'], $v['T']], 'dc'); }
    $rows[] = xrow(['', '', 'TOTAL ASSESSED', $sum['assessed']['M'], $sum['assessed']['F'], $sum['assessed']['T']], 'dbc');
    $rows[] = [];
    $rows[] = ['', xc('Conducted/Assessed By: ' . ($section['adviser_name'] ?? ''), ''), '', '', xc('Certified Correct By: ' . $section['head_name'], '')];
    xlsx_send('SF8_' . $section['grade_level'] . '-' . $section['name'] . '_' . $section['school_year'] . '.xlsx', 'SF8', $rows, [1 => 5, 2 => 15, 3 => 36, 4 => 13, 5 => 6, 6 => 9, 7 => 9, 8 => 10, 9 => 9, 10 => 17, 11 => 17, 12 => 24]);
}

page_header('SF8 · ' . section_title($section), ['print' => 'A4 landscape']);
sf_print_bar('sf8', ['section' => $sid] + ($date ? ['date' => $date] : []), 'Papel: A4, landscape.');
if ($dates) {
    echo '<form method="get" class="row no-print" style="margin-bottom:1rem"><input type="hidden" name="section" value="' . $sid . '"><label class="fit">Petsa ng pagsukat<select name="date" onchange="this.form.submit()"><option value="">Pinakahuli ng bawat mag-aaral</option>' . options(array_combine($dates, array_map('fmt_date', $dates)), $date ?? '') . '</select></label></form>';
}
$warn = [];
if ($missing) { $warn[] = count($missing) . ' mag-aaral ang wala pang sukat: ' . implode(', ', array_slice($missing, 0, 8)) . (count($missing) > 8 ? ', ...' : '') . '.'; }
$noCat = count(array_filter($learners, fn($l) => isset($rec[(int)$l['id']]) && $rec[(int)$l['id']]['bmi_category'] === ''));
if ($noCat) { $warn[] = $noCat . ' mag-aaral ang walang kategorya dahil walang birthdate o wala sa saklaw ng WHO reference (5 taon at 1 buwan hanggang 19 taon).'; }
sf_warnings($warn);
echo '<div class="sheet a4l">';
sf_title_block($title, $sub, $pairs);
echo '<div class="cols"><div style="flex:4"><table class="sf"><thead><tr><th rowspan="2">No.</th><th rowspan="2">LRN</th><th rowspan="2">Learner\'s Name<br>(Last Name, First Name, Name Extension, Middle Name)</th><th rowspan="2">Birthdate<br>(MM/DD/YYYY)</th><th rowspan="2">Age</th><th rowspan="2">Weight<br>(kg)</th><th rowspan="2">Height<br>(m)</th><th rowspan="2">Height²<br>(m²)</th><th colspan="2">Nutritional Status</th><th rowspan="2">Height-for-Age<br>(HFA)</th><th rowspan="2">Remarks</th></tr><tr><th>BMI<br>(kg/m²)</th><th>BMI Category</th></tr></thead><tbody>';
foreach (['M' => 'MALE', 'F' => 'FEMALE'] as $sx => $label) {
    foreach ($groups[$sx] as $i => $l) {
        echo '<tr><td class="c">' . ($i + 1) . '</td>';
        foreach ($line($l) as $n => $v) { echo '<td' . ($n === 1 || $n === 10 ? '' : ' class="c"') . '>' . h($v) . '</td>'; }
        echo '</tr>';
    }
    echo '<tr class="total"><td></td><td class="c">' . count($groups[$sx]) . '</td><td colspan="10">&lt;=== TOTAL ' . $label . '</td></tr>';
}
echo '</tbody></table></div><div style="flex:1.4"><table class="sf"><tr><th colspan="4">SUMMARY TABLE</th></tr><tr><th>Nutritional Status</th><th>M</th><th>F</th><th>TOTAL</th></tr>';
foreach ($sum['bmi'] as $k => $v) { echo '<tr><td>' . h($k) . '</td><td class="c">' . $v['M'] . '</td><td class="c">' . $v['F'] . '</td><td class="c">' . $v['T'] . '</td></tr>'; }
echo '<tr><th>Height-for-Age (HFA)</th><th>M</th><th>F</th><th>TOTAL</th></tr>';
foreach ($sum['hfa'] as $k => $v) { echo '<tr><td>' . h($k) . '</td><td class="c">' . $v['M'] . '</td><td class="c">' . $v['F'] . '</td><td class="c">' . $v['T'] . '</td></tr>'; }
echo '<tr class="total"><td>TOTAL ASSESSED</td><td class="c">' . $sum['assessed']['M'] . '</td><td class="c">' . $sum['assessed']['F'] . '</td><td class="c">' . $sum['assessed']['T'] . '</td></tr></table>';
echo '<div class="sig" style="flex-direction:column;gap:2mm"><div><div>Conducted/Assessed By:</div><div class="line">' . h($section['adviser_name'] ?? '') . '</div><div class="cap">(Signature over Printed Name)</div></div><div><div>Certified Correct By:</div><div class="line">' . h($section['head_name']) . '</div><div class="cap">(Signature of School Head over Printed Name)</div></div></div>';
echo '<div class="legend">BMI = weight (kg) ÷ height² (m²). BMI Category and Height-for-Age follow the WHO Growth Reference for 5-19 years (z-scores).</div></div></div></div>';
page_footer();
