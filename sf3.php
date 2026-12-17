<?php
/** SF3 Books Issued and Returned (kada section). */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
$section = require_section_for_form('sf3', (int)($_GET['section'] ?? 0));
$sid = (int)$section['id'];
$codes = sf_config()['book_codes'];
$learners = section_learners($sid);
$books = q('SELECT * FROM books WHERE school_id = ? AND grade_level = ? ORDER BY learning_area, title', [$section['school_id'], $section['grade_level']])->fetchAll();
$iss = [];
foreach (q('SELECT * FROM book_issuances WHERE section_id = ?', [$sid]) as $r) { $iss[(int)$r['student_id']][(int)$r['book_id']] = $r; }
$groups = ['M' => array_values(array_filter($learners, fn($l) => $l['sex'] === 'M')), 'F' => array_values(array_filter($learners, fn($l) => $l['sex'] === 'F'))];
$line = function (array $l) use ($books, $iss): array {
    $cells = [];
    $rem = [];
    foreach ($books as $b) {
        $x = $iss[(int)$l['id']][(int)$b['id']] ?? null;
        $cells[] = fmt_date($x['date_issued'] ?? null);
        $cells[] = $x && $x['code'] !== '' && !$x['date_returned'] ? $x['code'] : fmt_date($x['date_returned'] ?? null);
        if ($x && $x['code'] !== '') { $rem[] = $b['learning_area'] . ': ' . $x['code']; }
    }
    return [$cells, implode('; ', $rem)];
};
$totals = function (array $list) use ($books, $iss): array {
    $out = [];
    foreach ($books as $b) {
        $i = 0; $r = 0;
        foreach ($list as $l) { $x = $iss[(int)$l['id']][(int)$b['id']] ?? null; $i += $x && $x['date_issued'] ? 1 : 0; $r += $x && $x['date_returned'] ? 1 : 0; }
        array_push($out, $i, $r);
    }
    return $out;
};
$title = 'School Form 3 (SF3) Books Issued and Returned';
$sub = '(This replaces Form 3 & STS Form 5 - Books Issued and Returned)';
$pairs = sf_header_pairs($section, $section);

if (get_str('format') === 'xlsx') {
    require __DIR__ . '/inc/xlsx.php';
    $rows = xlsx_header_rows($title, $sub, $pairs);
    $hdrRow = count($rows) + 1;
    $top = ['NO.', "LEARNER'S NAME (Last Name, First Name, Middle Name)"];
    foreach ($books as $b) { array_push($top, $b['learning_area'] . ' - ' . $b['title'], ''); }
    $top[] = 'REMARK/ACTION TAKEN (Please refer to the legend)';
    $rows[] = xrow($top, 'h');
    $rows[] = xrow(array_merge(['', ''], $books ? array_merge(...array_fill(0, count($books), ['Date Issued', 'Date Returned'])) : [], ['']), 'h');
    foreach (['M' => 'MALE', 'F' => 'FEMALE'] as $sx => $label) {
        foreach ($groups[$sx] as $i => $l) { [$cells, $rem] = $line($l); $rows[] = array_merge([xc($i + 1, 'dc'), xc(person_name($l))], xrow($cells, 'dc'), [xc($rem, 'dw')]); }
        $rows[] = xrow(array_merge(['', 'TOTAL FOR ' . $label . ' | TOTAL COPIES'], $totals($groups[$sx]), ['']), 'dbc');
    }
    $rows[] = xrow(array_merge(['', 'TOTAL LEARNERS | TOTAL COPIES'], $totals($learners), ['']), 'dbc');
    $rows[] = [];
    foreach ($codes as $k => $label) { $rows[] = ['', xc($k . ' = ' . $label, '')]; }
    $rows[] = [];
    $rows[] = ['', xc('Prepared By: ' . ($section['adviser_name'] ?? '') . ' (Signature of Adviser over Printed Name)', '')];
    xlsx_send('SF3_' . $section['grade_level'] . '-' . $section['name'] . '_' . $section['school_year'] . '.xlsx', 'SF3', $rows,
        [1 => 5, 2 => 36] + array_fill(3, count($books) * 2, 13) + [count($books) * 2 + 3 => 34], xmerges($hdrRow, 3, count($books), 2));
}

page_header('SF3 · ' . section_title($section), ['print' => 'legal landscape']);
sf_print_bar('sf3', ['section' => $sid], 'Papel: Legal, landscape.');
sf_warnings($books ? [] : ['Wala pang aklat para sa ' . grade_label($section['grade_level']) . '. Idagdag sa "Mga Aklat" ng section.']);
echo '<div class="sheet legl">';
sf_title_block($title, $sub, $pairs);
echo '<table class="sf"><thead><tr><th rowspan="3">NO.</th><th rowspan="3">LEARNER\'S NAME<br>(Last Name, First Name, Middle Name)</th>';
foreach ($books as $b) { echo '<th colspan="2">Subject Area &amp; Title<br>' . h($b['learning_area']) . '<br><span style="font-weight:400">' . h($b['title']) . '</span></th>'; }
echo '<th rowspan="3">REMARK/ACTION TAKEN<br><span style="font-weight:400">(Please refer to the legend)</span></th></tr><tr>' . str_repeat('<th colspan="2">Date</th>', count($books)) . '</tr><tr>' . str_repeat('<th>Issued</th><th>Returned</th>', count($books)) . '</tr></thead><tbody>';
$span = count($books) * 2;
foreach (['M' => 'MALE', 'F' => 'FEMALE'] as $sx => $label) {
    foreach ($groups[$sx] as $i => $l) {
        [$cells, $rem] = $line($l);
        echo '<tr><td class="c">' . ($i + 1) . '</td><td>' . h(person_name($l)) . '</td>';
        foreach ($cells as $v) { echo '<td class="c">' . h($v) . '</td>'; }
        echo '<td>' . h($rem) . '</td></tr>';
    }
    echo '<tr class="total"><td></td><td>TOTAL FOR ' . $label . ' | TOTAL COPIES</td>';
    foreach ($totals($groups[$sx]) as $v) { echo '<td class="c">' . (int)$v . '</td>'; }
    echo '<td></td></tr>';
}
echo '<tr class="total"><td></td><td>TOTAL LEARNERS | TOTAL COPIES</td>';
foreach ($totals($learners) as $v) { echo '<td class="c">' . (int)$v . '</td>'; }
echo '<td></td></tr></tbody></table>';
echo '<div class="cols" style="margin-top:3mm"><div style="flex:3" class="legend"><b>GUIDELINES:</b><br>1. Title of Books Issued to each learner must be recorded by the class adviser.<br>2. The Date of Issuance and the Date of Return shall be reflected in the form.<br>3. The Total Number of Copies issued at BoSY shall be reflected in the form.<br>4. The Total Number of Copies of Books Returned at EoSY shall be reflected in the form.<br>5. All textbooks being used must be included. Additional copies of this form may be used if needed.<br><b>In case of lost/unreturned books, write one of the following codes in the Date Returned column:</b><br>';
foreach ($codes as $k => $label) { echo '<b>' . h($k) . '</b> = ' . h($label) . ' &nbsp; '; }
echo '<br>FM: Letter from learner\'s parent/guardian (stating reasons, results of investigation by the adviser and endorsed by the School Head) is required. TDO: Certification/Receipt from former adviser. NEG: Payment of the book cost is required.</div><div style="flex:2">';
sf_signature([['Prepared By:', $section['adviser_name'] ?? '', '(Signature of Adviser over Printed Name)'], ['Date BoSY / Date EoSY:', '', '']]);
echo '</div></div></div>';
page_footer();
