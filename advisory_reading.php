<?php
/** Antas ng pagbasa (Phil-IRI) ng bawat learner: Pre-test at Post-test, English at Filipino. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
$section = require_section((int)($_GET['section'] ?? $_POST['section'] ?? 0));
$sid = (int)$section['id'];
$langs = ['english' => 'English', 'filipino' => 'Filipino'];
$periods = ['pre' => 'Pre-test', 'post' => 'Post-test'];
$levels = ['Independent' => 'Independent', 'Instructional' => 'Instructional', 'Frustration' => 'Frustration', 'Non-reader' => 'Non-reader'];
$lang = isset($langs[$_GET['lang'] ?? $_POST['lang'] ?? '']) ? (string)($_GET['lang'] ?? $_POST['lang']) : 'english';
$learners = array_values(array_filter(section_learners($sid), fn($l) => !enrol_exited($l)));
$byId = array_column($learners, null, 'id');
$rowErrors = [];

if (is_post()) {
    require_post_csrf();
    $save = [];
    foreach ($periods as $p => $_) {
        foreach ((array)($_POST['level'][$p] ?? []) as $id => $lv) {
            $id = (int)$id;
            if (!isset($byId[$id])) { continue; }   // learner ng section na ito lang
            $lv = isset($levels[$lv]) ? $lv : '';
            $w = trim((string)($_POST['word'][$p][$id] ?? ''));
            $c = trim((string)($_POST['comp'][$p][$id] ?? ''));
            foreach ([$w, $c] as $n) { if ($n !== '' && (!is_numeric($n) || $n < 0 || $n > 100)) { $rowErrors[$id] = 'Porsiyento mula 0 hanggang 100 ang Word Reading at Comprehension.'; } }
            // Phil-IRI (DO 14 s.2018): kapag walang piniling antas pero may dalawang porsiyento, kusang kinukuwenta
            if ($lv === '' && is_numeric($w) && is_numeric($c)) { $lv = philiri_level((float)$w, (float)$c, grading_rules()); }
            $save[] = [$id, $p, $lv, $w === '' ? null : (float)$w, $c === '' ? null : (float)$c];
        }
    }
    $date = valid_date(post_str('test_date'));
    if (!$rowErrors) {
        db()->beginTransaction();
        $n = 0;
        foreach ($save as [$id, $p, $lv, $w, $c]) {
            if ($lv === '' && $w === null && $c === null) {
                q('DELETE FROM reading_records WHERE section_id = ? AND student_id = ? AND language = ? AND period = ?', [$sid, $id, $lang, $p]);
                continue;
            }
            q('INSERT INTO reading_records (section_id, student_id, language, period, level, word_pct, comp_pct, test_date) VALUES (?,?,?,?,?,?,?,?)
               ON DUPLICATE KEY UPDATE level = VALUES(level), word_pct = VALUES(word_pct), comp_pct = VALUES(comp_pct), test_date = COALESCE(VALUES(test_date), test_date)', [$sid, $id, $lang, $p, $lv, $w, $c, $date]);
            $n++;
        }
        db()->commit();
        flash($n . ' na tala ng pagbasa ang na-save (' . $langs[$lang] . ').');
        redirect('advisory_reading.php?section=' . $sid . '&lang=' . $lang);
    }
}
$rec = [];
foreach (q('SELECT * FROM reading_records WHERE section_id = ? AND language = ?', [$sid, $lang]) as $r) { $rec[(int)$r['student_id']][$r['period']] = $r; }
$num = fn($v) => $v === null || $v === '' ? '' : rtrim(rtrim((string)$v, '0'), '.');

page_header('Reading · ' . section_title($section), ['print' => 'A4 landscape']);
advisory_nav($section, 'advisory_reading.php');
$lt = [];
foreach ($langs as $k => $label) { $lt['advisory_reading.php?section=' . $sid . '&lang=' . $k] = $label; }
tabs($lt, 'advisory_reading.php?section=' . $sid . '&lang=' . $lang);
if ($rowErrors) { echo '<div class="flash flash-err">Walang na-save. ' . h(reset($rowErrors)) . '</div>'; }
if (!$learners) {
    empty_state('users', 'Wala pang learner sa section na ito', 'Magdagdag muna ng learners.', '<a class="btn" href="advisory_students.php?section=' . $sid . '">Learners</a>');
    page_footer();
    exit;
}
echo '<form method="post"><div class="sheet entry">' . csrf_field() . '<input type="hidden" name="section" value="' . $sid . '"><input type="hidden" name="lang" value="' . h($lang) . '">';
print_letterhead((int)$section['school_id'], $section['school_name'], 'SY ' . $section['school_year']);
sf_title_block('READING PROFILE (Phil-IRI) – ' . strtoupper($langs[$lang]), 'Pre-test and Post-test reading levels', sf_header_pairs($section, $section));
echo '<div class="sfgrid"><table class="sf"><thead><tr><th rowspan="2" style="width:8mm">#</th><th rowspan="2">LEARNER\'S NAME</th>';
foreach ($periods as $label) { echo '<th colspan="3">' . strtoupper($label) . '</th>'; }
echo '</tr><tr>';
foreach ($periods as $_) { echo '<th>Word Reading %</th><th>Comprehension %</th><th>Reading Level</th>'; }
echo '</tr></thead><tbody>';
$count = [];
foreach (['M' => 'MALE', 'F' => 'FEMALE'] as $sx => $glabel) {
    $list = array_values(array_filter($learners, fn($l) => $l['sex'] === $sx));
    if (!$list) { continue; }
    echo '<tr class="grp"><td colspan="8">' . $glabel . '</td></tr>';
    foreach ($list as $i => $l) {
        $id = (int)$l['id'];
        echo '<tr' . (isset($rowErrors[$id]) ? ' data-tone="err"' : '') . '><td class="c">' . ($i + 1) . '</td><td><a href="learner_record.php?section=' . $sid . '&student=' . $id . '">' . h(person_name($l)) . '</a></td>';
        foreach ($periods as $p => $_) {
            $r = $rec[$id][$p] ?? [];
            $lv = $_POST['level'][$p][$id] ?? ($r['level'] ?? '');
            if ($lv !== '') { $count[$p][$lv] = ($count[$p][$lv] ?? 0) + 1; }
            echo '<td class="in"><input type="number" min="0" max="100" step="any" name="word[' . $p . '][' . $id . ']" value="' . h($_POST['word'][$p][$id] ?? $num($r['word_pct'] ?? null)) . '" aria-label="Word reading ' . $p . '"></td>'
                . '<td class="in"><input type="number" min="0" max="100" step="any" name="comp[' . $p . '][' . $id . ']" value="' . h($_POST['comp'][$p][$id] ?? $num($r['comp_pct'] ?? null)) . '" aria-label="Comprehension ' . $p . '"></td>'
                . '<td class="in"><select name="level[' . $p . '][' . $id . ']" aria-label="Reading level ' . $p . '">' . options($levels, $lv, true) . '</select></td>';
        }
        echo '</tr>';
    }
}
echo '</tbody></table></div><div class="legend"><b>Summary:</b> ';
foreach ($periods as $p => $label) { echo h($label) . ' – '; foreach ($levels as $lv) { echo h($lv) . ': ' . (int)($count[$p][$lv] ?? 0) . '; '; } echo ' &nbsp; '; }
echo '<br>Iwanang blangko ang Reading Level para kusa itong makuwenta mula sa dalawang porsiyento (Phil-IRI Manual 2018).<br>Independent = reads on own with ease · Instructional = reads with teacher guidance · Frustration = finds the text too difficult · Non-reader = cannot yet read the passage</div></div>';
echo '<p class="actions no-print" style="margin-top:.8rem"><label class="fit" style="margin:0">Petsa ng test (opsyonal) <input type="date" name="test_date" style="width:auto"></label><button class="btn btn-gold">' . icon('check') . ' I-save</button>'
    . '<button type="button" class="btn btn-light" onclick="window.print()">' . icon('print') . ' I-print</button></p></form>';
page_footer();
