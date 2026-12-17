<?php
/** SF5B List of Learners with Complete SHS Requirements. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf_grades.php';
require __DIR__ . '/inc/sf_shs.php';
$section = require_shs_section('sf5b');
$sid = (int)$section['id'];
$g = sf_grades([$section], grading_settings('k12', $section['school_settings']))[$sid];
$active = array_filter($g['learners'], fn($l) => !enrol_exited($l));
$done = array_filter($active, fn($l) => shs_is_complete($g['students'][(int)$l['id']]));
$groups = ['M' => array_filter($done, fn($l) => $l['sex'] === 'M'), 'F' => array_filter($done, fn($l) => $l['sex'] === 'F')];
$title = 'School Form 5B (SF5B) List of Learners with Complete SHS Requirements';
$sub = '(This replaces Form 18-B) · ' . sf_config()['policy'];
$pairs = sf_header_pairs($section, $section, ['Track and Strand' => trim($section['track'] . ' - ' . $section['strand'], ' -')]);
$heads = ['LRN', "LEARNER'S NAME (Last Name, First Name, Middle Name)", 'Completed SHS in 2 SYs? (Y/N)', 'National Certification Level Attained (only if applicable)', 'Name of Specialization'];

if (get_str('format') === 'xlsx') {
    require __DIR__ . '/inc/xlsx.php';
    $rows = xlsx_header_rows($title, $sub, $pairs);
    $rows[] = xrow($heads, 'h');
    foreach (['M' => 'MALE', 'F' => 'FEMALE'] as $sx => $label) {
        foreach ($groups[$sx] as $l) { $rows[] = xrow([$l['lrn'], person_name($l), '', '', $section['strand']]); }
        $rows[] = xrow(['', 'TOTAL ' . $label . ': ' . count($groups[$sx]), '', '', ''], 'db');
    }
    $rows[] = xrow(['', 'COMBINED: ' . count($done), '', '', ''], 'db');
    $rows[] = [];
    $rows[] = ['', xc('Prepared by: ' . ($section['adviser_name'] ?? '') . ' (Class Adviser)', ''), '', xc('Certified Correct by: ' . $section['head_name'] . ' (School Head)', '')];
    xlsx_send('SF5B_' . $section['grade_level'] . '-' . $section['name'] . '_' . $section['school_year'] . '.xlsx', 'SF5B', $rows, [1 => 26, 2 => 40, 3 => 18, 4 => 30, 5 => 26]);
}

page_header('SF5B · ' . section_title($section), ['print' => 'A4 landscape']);
sf_print_bar('sf5b', ['section' => $sid], 'Papel: A4, landscape.');
$warn = $g['missing'];
if ($section['grade_level'] !== '12') { array_unshift($warn, 'Para sa Grade 12 (magtatapos) ang SF5B. Grade 11 ang section na ito, kaya listahan lang ito ng mga pasado sa lahat ng subject ngayong taon.'); }
$notDone = count($active) - count($done);
if ($notDone > 0) { $warn[] = $notDone . ' mag-aaral ang hindi kasama dahil may bagsak o kulang na marka.'; }
sf_warnings($warn);
echo '<div class="sheet a4l">';
sf_title_block($title, $sub, $pairs);
echo '<table class="sf"><thead><tr><th>No.</th><th>LRN</th><th>LEARNER\'S NAME<br>(Last Name, First Name, Middle Name)</th><th>Completed SHS in 2 SYs?<br>(Y/N)</th><th>National Certification Level Attained<br>(only if applicable)</th><th>Name of Specialization</th></tr></thead><tbody>';
foreach (['M' => 'MALE', 'F' => 'FEMALE'] as $sx => $label) {
    $n = 0;
    foreach ($groups[$sx] as $l) {
        echo '<tr><td class="c">' . (++$n) . '</td><td class="c">' . h($l['lrn']) . '</td><td>' . h(person_name($l)) . '</td><td></td><td></td><td>' . h($section['strand']) . '</td></tr>';
    }
    echo '<tr class="total"><td></td><td class="c">' . count($groups[$sx]) . '</td><td colspan="4">&lt;=== TOTAL ' . $label . '</td></tr>';
}
echo '<tr class="total"><td></td><td class="c">' . count($done) . '</td><td colspan="4">&lt;=== COMBINED</td></tr></tbody></table>';
echo '<div class="legend"><b>GUIDELINES:</b> This form should be accomplished by the Class Adviser at End of School Year. It lists the learners who have completed all Senior High School requirements. The columns "Completed SHS in 2 SYs" and "National Certification Level Attained" are filled in by the adviser.</div>';
sf_signature([['Prepared by:', $section['adviser_name'] ?? '', 'Signature of Class Adviser over Printed Name'], ['Certified Correct by:', $section['head_name'], 'Signature of School Head over Printed Name'], ['Reviewed by:', '', 'Signature of Division Representative over Printed Name']]);
echo '</div>';
page_footer();
