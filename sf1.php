<?php
/** SF1 School Register: listahan ng mga learner na may master data, hiwalay ang lalaki at babae. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
$section = require_section_for_form('sf1', (int)($_GET['section'] ?? 0));
$sid = (int)$section['id'];
$syInfo = sy_info((int)$section['school_id'], $section['school_year']);
$learners = section_learners($sid);
$title = 'School Form 1 (SF 1) School Register';
$sub = '(This replaces Form 1, Master List & STS Form 2-Family Background and Profile)';
$pairs = sf_header_pairs($section, $section);
$cols = ['LRN', 'NAME (Last Name, First Name, Middle Name)', 'Sex (M/F)', 'BIRTH DATE (mm/dd/yyyy)', 'AGE as of 1st Friday of the School Year',
    'BIRTH PLACE (Province)', 'MOTHER TONGUE', 'IP (Ethnic Group)', 'RELIGION', 'House #/ Street/ Sitio/ Purok', 'Barangay', 'Municipality/ City', 'Province',
    "Father's Name (Last Name, First Name, Middle Name)", "Mother's Maiden Name (Last Name, First Name, Middle Name)", 'Guardian Name', 'Relationship',
    'Contact Number of Parent or Guardian', 'Learning Modality', 'REMARKS'];
$line = function (array $l) use ($syInfo): array {
    $rem = trim(enrol_remark($l) . ($l['remarks'] !== '' ? '; ' . $l['remarks'] : ''), '; ');
    return [$l['lrn'], person_name($l), $l['sex'], fmt_date($l['birthdate']), age_on($l['birthdate'], $syInfo['first_friday']) ?? '', $l['birth_place'],
        $l['mother_tongue'], $l['ip_group'], $l['religion'], $l['addr_street'], $l['addr_barangay'], $l['addr_city'], $l['addr_province'],
        $l['father_name'], $l['mother_maiden_name'], $l['guardian_name'], $l['guardian_relationship'], $l['contact_no'], $l['learning_modality'], $rem];
};
$groups = ['M' => array_values(array_filter($learners, fn($l) => $l['sex'] === 'M')), 'F' => array_values(array_filter($learners, fn($l) => $l['sex'] === 'F'))];
$bosy = count_mf($learners, fn($l) => enrol_active_on($l, $syInfo['first_friday']));
$eosy = count_mf($learners, fn($l) => !enrol_exited($l));
$legend = [['Transferred Out', 'T/O', 'Name of Public (P) Private (PR) School & Effectivity Date'], ['Transferred In', 'T/I', 'Name of Public (P) Private (PR) School & Effectivity Date'],
    ['Dropped', 'DRP', 'Reason and Effectivity Date'], ['Late Enrollment', 'LE', 'Reason (Enrollment beyond 1st Friday of the School Year)'],
    ['CCT Recipient', 'CCT', 'CCT Control/reference number & Effectivity Date'], ['Balik-Aral', 'B/A', 'Name of school last attended & Year'],
    ['Learner With Disability', 'LWD', 'Specify'], ['Accelerated', 'ACL', 'Specify Level & Effectivity Date']];

if (get_str('format') === 'xlsx') {
    require __DIR__ . '/inc/xlsx.php';
    $rows = xlsx_header_rows($title, $sub, $pairs);
    $h1 = count($rows) + 1;
    $rows[] = xrow(['No.', 'LRN', "NAME\n(Last Name, First Name, Middle Name)", 'Sex (M/F)', "BIRTH DATE\n(mm/dd/yyyy)", 'AGE as of 1st Friday of the School Year', 'BIRTH PLACE (Province)', 'MOTHER TONGUE', "IP\n(Ethnic Group)", 'RELIGION',
        'ADDRESS', '', '', '', 'PARENTS', '', "GUARDIAN\n(If not Parent)", '', 'Contact Number of Parent or Guardian', 'Learning Modality', 'REMARKS'], 'hH20');
    $rows[] = xrow(['', '', '', '', '', '', '', '', '', '', "House #/ Street/ Sitio/\nPurok", 'Barangay', 'Municipality/ City', 'Province', "Father's Name (Last Name, First Name, Middle Name)",
        "Mother's Maiden Name (Last Name, First Name, Middle Name)", 'Name', 'Relation-ship', '', '', '(Please refer to the legend on last page)'], 'hH42');
    $h2 = $h1 + 1;
    $mer = ["K$h1:N$h1", "O$h1:P$h1", "Q$h1:R$h1"];
    foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'S', 'T'] as $c) { $mer[] = "$c$h1:$c$h2"; }
    foreach (['M' => 'MALE', 'F' => 'FEMALE'] as $sx => $label) {
        foreach ($groups[$sx] as $i => $l) { $rows[] = xrow(array_merge([$i + 1], $line($l)), 'dw'); }
        $rows[] = xrow(array_merge(['', '', '<=== TOTAL ' . $label . ': ' . count($groups[$sx])], array_fill(0, count($cols) - 2, '')), 'db');
    }
    $rows[] = xrow(array_merge(['', '', '<=== COMBINED: ' . count($learners)], array_fill(0, count($cols) - 2, '')), 'db');
    $rows[] = [];
    $rows[] = xrow(['', 'REGISTERED', 'BoSY', 'EoSY'], 'h');
    foreach (['M' => 'MALE', 'F' => 'FEMALE', 'T' => 'TOTAL'] as $k => $label) { $rows[] = xrow(['', $label, $bosy[$k], $eosy[$k]], 'dc'); }
    $rows[] = [];
    $rows[] = [xc('List and Code of Indicators under REMARKS column', 'b')];
    foreach ($legend as $lg) { $rows[] = ['', xc($lg[0], ''), xc($lg[1], 'b'), xc($lg[2], '')]; }
    $rows[] = [];
    $rows[] = ['', xc('Prepared by: ' . ($section['adviser_name'] ?? ''), ''), '', '', '', xc('Certified Correct: ' . $section['head_name'], '')];
    $rows[] = ['', xc('(Signature of Adviser over Printed Name)', ''), '', '', '', xc('(Signature of School Head over Printed Name)', '')];
    xlsx_send('SF1_' . $section['grade_level'] . '-' . $section['name'] . '_' . $section['school_year'] . '.xlsx', 'SF1', $rows,
        [1 => 5, 2 => 15, 3 => 32, 4 => 6, 5 => 12, 6 => 8] + array_fill(7, 15, 16), $mer);
}

page_header('SF1 · ' . section_title($section), ['print' => 'legal landscape', 'margin' => '7mm']);
sf_print_bar('sf1', ['section' => $sid], 'Papel: Legal, landscape.');
$warn = [];
if (!$syInfo['is_set']) { $warn[] = 'Hindi pa nakatakda ang unang araw ng klase; ginamit ang ' . fmt_date($syInfo['start']) . ' para sa edad at BoSY.'; }
$noBd = count(array_filter($learners, fn($l) => !$l['birthdate']));
if ($noBd) { $warn[] = $noBd . ' mag-aaral ang walang petsa ng kapanganakan.'; }
sf_warnings($warn);
echo '<div class="sheet legl">';
sf_title_block($title, $sub, $pairs);
echo '<table class="sf"><thead><tr><th rowspan="2">No.</th><th rowspan="2">LRN</th><th rowspan="2">NAME<br>(Last Name, First Name, Middle Name)</th><th rowspan="2">Sex<br>(M/F)</th><th rowspan="2">BIRTH DATE<br>(mm/dd/yyyy)</th><th rowspan="2">AGE as of 1st Friday of the School Year</th><th rowspan="2">BIRTH PLACE<br>(Province)</th><th rowspan="2">MOTHER TONGUE</th><th rowspan="2">IP<br>(Ethnic Group)</th><th rowspan="2">RELIGION</th><th colspan="4">ADDRESS</th><th colspan="2">PARENTS</th><th colspan="2">GUARDIAN<br>(If not Parent)</th><th rowspan="2">Contact Number of Parent or Guardian</th><th rowspan="2">Learning Modality</th><th rowspan="2">REMARKS<br><span style="font-weight:400">(Please refer to the legend)</span></th></tr>';
echo '<tr><th>House #/ Street/ Sitio/ Purok</th><th>Barangay</th><th>Municipality/ City</th><th>Province</th><th>Father\'s Name (Last Name, First Name, Middle Name)</th><th>Mother\'s Maiden Name (Last Name, First Name, Middle Name)</th><th>Name</th><th>Relation-ship</th></tr></thead><tbody>';
foreach (['M' => 'MALE', 'F' => 'FEMALE'] as $sx => $label) {
    foreach ($groups[$sx] as $i => $l) {
        echo '<tr><td class="c">' . ($i + 1) . '</td>';
        foreach ($line($l) as $n => $v) { echo '<td' . (in_array($n, [2, 3, 4], true) ? ' class="c"' : '') . '>' . h($v) . '</td>'; }
        echo '</tr>';
    }
    echo '<tr class="total"><td></td><td class="c">' . count($groups[$sx]) . '</td><td colspan="19">&lt;=== TOTAL ' . $label . '</td></tr>';
}
echo '<tr class="total"><td></td><td class="c">' . count($learners) . '</td><td colspan="19">&lt;=== COMBINED</td></tr></tbody></table>';
echo '<div class="cols" style="margin-top:3mm"><div style="flex:3"><div class="legend"><strong>List and Code of Indicators under REMARKS column</strong></div><table class="sf"><tr><th>Indicator</th><th>Code</th><th>Required Information</th><th>Indicator</th><th>Code</th><th>Required Information</th></tr>';
for ($i = 0; $i < 4; $i++) {
    echo '<tr><td>' . h($legend[$i][0]) . '</td><td class="c"><b>' . h($legend[$i][1]) . '</b></td><td>' . h($legend[$i][2]) . '</td><td>' . h($legend[$i + 4][0]) . '</td><td class="c"><b>' . h($legend[$i + 4][1]) . '</b></td><td>' . h($legend[$i + 4][2]) . '</td></tr>';
}
echo '</table></div><div style="flex:1"><table class="sf"><tr><th>REGISTERED</th><th>BoSY</th><th>EoSY</th></tr>';
foreach (['M' => 'MALE', 'F' => 'FEMALE', 'T' => 'TOTAL'] as $k => $label) { echo '<tr><td><b>' . $label . '</b></td><td class="c">' . $bosy[$k] . '</td><td class="c">' . $eosy[$k] . '</td></tr>'; }
echo '</table></div><div style="flex:2">';
sf_signature([['Prepared by:', $section['adviser_name'] ?? '', '(Signature of Adviser over Printed Name)'], ['Certified Correct:', $section['head_name'], '(Signature of School Head over Printed Name)']]);
echo '<div class="legend">BoSY Date: ' . h(fmt_date($syInfo['first_friday'])) . ' &nbsp; EoSY Date: ' . h(fmt_date($syInfo['end'])) . '</div></div></div>';
echo '</div>';
page_footer();
