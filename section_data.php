<?php
/**
 * Export at import ng isang section bilang JSON (learners, subjects, gawain, iskor, manual na marka).
 * Ang import ay pagsasanib na hindi nakakasira: nagdaragdag lang ng wala pa; hindi binubura o pinapalitan ang anumang iskor na nasa system na.
 */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf_students.php';
$section = require_section((int)($_GET['section'] ?? $_POST['section'] ?? 0));   // admin, head, o adviser ng section
$u = current_user();
$sid = (int)$section['id'];
$schoolId = (int)$section['school_id'];
$sFields = array_keys(student_fields());

if (isset($_GET['export'])) {
    $students = [];
    $lrnOf = [];
    foreach (section_learners($sid) as $r) {
        $lrnOf[(int)$r['id']] = $r['lrn'];
        $students[] = array_intersect_key($r, array_flip($sFields)) + ['enrolment' => ['status' => $r['status'], 'entry_code' => $r['entry_code'], 'date_enrolled' => $r['date_enrolled'], 'effective_date' => $r['effective_date'], 'remarks' => $r['enrol_remarks']]];
    }
    $classes = [];
    foreach (q('SELECT * FROM classes WHERE section_id = ? ORDER BY id', [$sid])->fetchAll() as $c) {
        $cid = (int)$c['id'];
        $items = q('SELECT id, term, component, title, max_score, item_date FROM items WHERE class_id = ? ORDER BY id', [$cid])->fetchAll();
        $scores = [];
        foreach (q('SELECT s.item_id, s.learner_id, s.score FROM scores s JOIN items i ON i.id = s.item_id WHERE i.class_id = ?', [$cid]) as $s) { $scores[(int)$s['learner_id']]['i' . $s['item_id']] = $s['score']; }
        $ov = [];
        foreach (q('SELECT learner_id, term, grade FROM grade_overrides WHERE class_id = ?', [$cid]) as $o) { $ov[(int)$o['learner_id']][(int)$o['term']] = (int)$o['grade']; }
        $learners = [];
        foreach (q('SELECT * FROM learners WHERE class_id = ? ORDER BY id', [$cid])->fetchAll() as $l) {
            $learners[] = ['lrn' => $l['student_id'] ? ($lrnOf[(int)$l['student_id']] ?? '') : '', 'last_name' => $l['last_name'], 'first_name' => $l['first_name'], 'middle_name' => $l['middle_name'], 'sex' => $l['sex'],
                'scores' => $scores[(int)$l['id']] ?? new stdClass(), 'overrides' => $ov[(int)$l['id']] ?? new stdClass()];
        }
        $classes[] = ['subject' => $c['subject'], 'learning_area' => $c['learning_area'], 'semester' => $c['semester'], 'weights' => $c['weights'], 'subject_teacher' => $c['subject_teacher'], 'signatories' => $c['signatories'],
            'items' => array_map(fn($i) => ['key' => 'i' . $i['id'], 'term' => (int)$i['term'], 'component' => $i['component'], 'title' => $i['title'], 'max_score' => $i['max_score'], 'item_date' => $i['item_date']], $items), 'learners' => $learners];
    }
    $out = ['app' => 'egrade-section', 'format' => 1, 'version' => APP_VERSION, 'exported_at' => date('c'),
        'section' => array_intersect_key($section, array_flip(['name', 'grade_level', 'school_year', 'track', 'strand', 'curriculum'])), 'students' => $students, 'classes' => $classes];
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '_', 'section_' . $section['grade_level'] . '-' . $section['name'] . '_' . $section['school_year']) . '.json"');
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$report = null;
$error = '';
if (is_post()) {
    require_post_csrf();
    $f = $_FILES['file'] ?? null;
    $data = $f && ($f['error'] ?? 1) === UPLOAD_ERR_OK && $f['size'] <= 8000000 ? json_decode((string)file_get_contents($f['tmp_name']), true) : null;
    if (!is_array($data) || ($data['app'] ?? '') !== 'egrade-section' || !is_array($data['students'] ?? null) || !is_array($data['classes'] ?? null)) {
        $error = 'Hindi ito wastong export ng section (JSON na galing sa "I-export ang section"), o lampas ito sa 8 MB.';
    } else {
        $str = fn($v, int $max = 150) => mb_substr(trim(is_scalar($v) ? (string)$v : ''), 0, $max);
        $syInfo = sy_info($schoolId, $section['school_year']);
        $rep = ['students' => 0, 'enrolled' => 0, 'classes' => 0, 'items' => 0, 'learners' => 0, 'scores' => 0, 'kept' => 0, 'overrides' => 0, 'notes' => []];
        // Sino ang hahawak ng mga bagong class record
        $owner = !is_admin($u) && !is_school_head($u) ? (int)$u['id'] : (int)($section['adviser_id'] ?? 0);
        db()->beginTransaction();
        try {
            /* 1. Learners ng paaralan at enrolment */
            $stuByLrn = [];
            foreach (array_slice($data['students'], 0, 500) as $s) {
                if (!is_array($s)) { continue; }
                [$d, $err] = validate_student($s, $schoolId);
                if (!preg_match('/^\d{12}$/', $d['lrn'])) { $rep['notes'][] = 'Nilaktawan (maling LRN): ' . $str($s['last_name'] ?? '') . ', ' . $str($s['first_name'] ?? ''); continue; }
                $ex = q('SELECT id FROM students WHERE school_id = ? AND lrn = ?', [$schoolId, $d['lrn']])->fetchColumn();
                if ($ex) { $stId = (int)$ex; }   // mayroon na: hindi ginagalaw ang datos niya
                else {
                    unset($err['lrn']);
                    if ($err) { $rep['notes'][] = 'Nilaktawan (' . implode(' ', $err) . '): ' . $d['last_name'] . ', ' . $d['first_name']; continue; }
                    $stId = save_student($d, $schoolId);
                    $rep['students']++;
                }
                $stuByLrn[$d['lrn']] = $stId;
                $en = q('SELECT section_id FROM enrolments WHERE student_id = ? AND school_year = ?', [$stId, $section['school_year']])->fetchColumn();
                if ($en === false) {
                    $e = is_array($s['enrolment'] ?? null) ? $s['enrolment'] : [];
                    $status = in_array($e['status'] ?? '', ['enrolled', 'transferred_in', 'late_enrolee', 'transferred_out', 'dropped', 'nls'], true) ? $e['status'] : 'enrolled';
                    q('INSERT INTO enrolments (student_id, section_id, school_year, status, entry_code, date_enrolled, effective_date, remarks) VALUES (?,?,?,?,?,?,?,?)',
                        [$stId, $sid, $section['school_year'], $status, $str($e['entry_code'] ?? '', 10), valid_date($str($e['date_enrolled'] ?? '')) ?: $syInfo['start'], valid_date($str($e['effective_date'] ?? '')), $str($e['remarks'] ?? '', 255)]);
                    $rep['enrolled']++;
                } elseif ((int)$en !== $sid) {
                    $rep['notes'][] = 'Naka-enrol na sa ibang section ngayong school year: ' . $d['last_name'] . ', ' . $d['first_name'];
                }
            }
            /* 2. Mga subject, gawain, iskor */
            foreach (array_slice($data['classes'], 0, 60) as $c) {
                if (!is_array($c)) { continue; }
                $area = $str($c['learning_area'] ?? '', 80);
                $subject = $str($c['subject'] ?? '', 120) ?: $area;
                if ($subject === '') { continue; }
                $sem = in_array($c['semester'] ?? null, [1, 2, '1', '2'], true) ? (int)$c['semester'] : null;
                $cls = q('SELECT * FROM classes WHERE section_id = ? AND ((learning_area <> \'\' AND learning_area = ?) OR subject = ?) AND (semester <=> ?) ORDER BY id LIMIT 1', [$sid, $area, $subject, $sem])->fetch();
                if ($cls && $cls['locked']) { $rep['notes'][] = 'Naka-lock ang class record ng ' . $subject . ': walang idinagdag dito.'; continue; }
                if (!$cls) {
                    if (!$owner) { $rep['notes'][] = 'Hindi nagawa ang ' . $subject . ': magtalaga muna ng adviser sa section para may hahawak ng class record.'; continue; }
                    $w = json_decode((string)($c['weights'] ?? ''), true);
                    $weights = is_array($w) && isset($w['ww'], $w['pt'], $w['ex']) && abs($w['ww'] + $w['pt'] + $w['ex'] - 100) < 0.01 ? json_encode(['ww' => (float)$w['ww'], 'pt' => (float)$w['pt'], 'ex' => (float)$w['ex']]) : null;
                    q('INSERT INTO classes (school_id, teacher_id, school_year, subject, grade_level, section_label, semester, section_id, learning_area, weights, subject_teacher) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                        [$schoolId, $owner, $section['school_year'], $subject, $section['grade_level'], $section['name'], $sem, $sid, $area, $weights, $str($c['subject_teacher'] ?? '')]);
                    $cls = ['id' => (int)db()->lastInsertId()];
                    $rep['classes']++;
                }
                $cid = (int)$cls['id'];
                sync_class_with_section($cid, $sid);
                // Mga gawain: itinutugma sa term + uri + pamagat
                $itemId = [];
                $itemMax = [];
                $have = [];
                foreach (q('SELECT id, term, component, title, max_score FROM items WHERE class_id = ?', [$cid]) as $i) { $have[$i['term'] . '|' . $i['component'] . '|' . mb_strtolower($i['title'])] = [(int)$i['id'], (float)$i['max_score']]; }
                foreach (array_slice((array)($c['items'] ?? []), 0, 400) as $i) {
                    $term = (int)($i['term'] ?? 0);
                    $comp = $str($i['component'] ?? '', 4);
                    $title = $str($i['title'] ?? '', 100);
                    $max = $i['max_score'] ?? 0;
                    if ($term < 1 || $term > 4 || !in_array($comp, COMPONENTS, true) || $title === '' || !is_numeric($max) || $max <= 0 || $max > 1000) { continue; }
                    $k = $term . '|' . $comp . '|' . mb_strtolower($title);
                    if (!isset($have[$k])) {
                        q('INSERT INTO items (class_id, term, component, title, max_score, item_date) VALUES (?,?,?,?,?,?)', [$cid, $term, $comp, $title, $max, valid_date($str($i['item_date'] ?? ''))]);
                        $have[$k] = [(int)db()->lastInsertId(), (float)$max];
                        $rep['items']++;
                    }
                    $itemId[$str($i['key'] ?? '', 20)] = $have[$k][0];
                    $itemMax[$have[$k][0]] = $have[$k][1];
                }
                // Mga learner ng klase: itinutugma sa LRN, kung wala ay sa pangalan
                $byStudent = [];
                $byName = [];
                foreach (q('SELECT id, student_id, last_name, first_name FROM learners WHERE class_id = ?', [$cid]) as $l) {
                    if ($l['student_id']) { $byStudent[(int)$l['student_id']] = (int)$l['id']; }
                    $byName[mb_strtolower($l['last_name'] . '|' . $l['first_name'])] = (int)$l['id'];
                }
                foreach (array_slice((array)($c['learners'] ?? []), 0, 500) as $l) {
                    if (!is_array($l)) { continue; }
                    $ln = $str($l['last_name'] ?? '', 80);
                    $fn = $str($l['first_name'] ?? '', 80);
                    $stId = $stuByLrn[$str($l['lrn'] ?? '', 12)] ?? 0;
                    $lid = ($stId ? ($byStudent[$stId] ?? 0) : 0) ?: ($byName[mb_strtolower($ln . '|' . $fn)] ?? 0);
                    if (!$lid) {
                        if ($ln === '' || $fn === '') { continue; }
                        q('INSERT INTO learners (class_id, student_id, last_name, first_name, middle_name, sex) VALUES (?,?,?,?,?,?)', [$cid, $stId ?: null, $ln, $fn, $str($l['middle_name'] ?? '', 80), ($l['sex'] ?? '') === 'F' ? 'F' : 'M']);
                        $lid = (int)db()->lastInsertId();
                        $byName[mb_strtolower($ln . '|' . $fn)] = $lid;
                        $rep['learners']++;
                    }
                    foreach ((array)($l['scores'] ?? []) as $key => $val) {
                        $iid = $itemId[(string)$key] ?? 0;
                        if (!$iid || !is_numeric($val) || $val < 0 || $val > $itemMax[$iid]) { continue; }   // blangko o mali: walang ginagawa
                        if (q('SELECT 1 FROM scores WHERE item_id = ? AND learner_id = ?', [$iid, $lid])->fetch()) { $rep['kept']++; continue; }   // may iskor na: pinapanatili
                        q('INSERT INTO scores (item_id, learner_id, score) VALUES (?,?,?)', [$iid, $lid, $val]);
                        $rep['scores']++;
                    }
                    foreach ((array)($l['overrides'] ?? []) as $term => $g) {
                        if (!ctype_digit((string)$term) || (int)$term < 1 || (int)$term > 4 || !is_numeric($g) || $g < 60 || $g > 100) { continue; }
                        if (q('SELECT 1 FROM grade_overrides WHERE class_id = ? AND learner_id = ? AND term = ?', [$cid, $lid, (int)$term])->fetch()) { continue; }
                        q('INSERT INTO grade_overrides (class_id, learner_id, term, grade, set_by) VALUES (?,?,?,?,?)', [$cid, $lid, (int)$term, (int)$g, $u['id']]);
                        $rep['overrides']++;
                    }
                }
            }
            db()->commit();
            $report = $rep;
        } catch (Throwable $e) {
            db()->rollBack();
            error_log('E-Grade section import: ' . $e->getMessage());
            $error = 'Nagka-error habang nagsasanib. Walang nabago sa datos.';
        }
    }
}

page_header('Export / Import · ' . section_title($section));
advisory_nav($section, 'advisory_subjects.php');
if ($error !== '') { echo '<div class="flash flash-err">' . h($error) . '</div>'; }
if ($report) {
    echo '<div class="card" style="background:#ecfdf5;border-color:#5ee9b5"><h2>Tapos ang pagsasanib</h2><p>Naidagdag: ' . (int)$report['students'] . ' bagong learner ng paaralan · ' . (int)$report['enrolled'] . ' na in-enrol sa section · ' . (int)$report['classes'] . ' subject · '
        . (int)$report['items'] . ' gawain · ' . (int)$report['learners'] . ' learner sa class record · ' . (int)$report['scores'] . ' iskor · ' . (int)$report['overrides'] . ' manual na marka.</p>'
        . '<p><strong>' . (int)$report['kept'] . '</strong> na iskor ang may laman na sa system kaya pinanatili (hindi pinalitan).</p>';
    if ($report['notes']) { echo '<ul class="small">'; foreach (array_slice($report['notes'], 0, 30) as $n) { echo '<li>' . h($n) . '</li>'; } echo '</ul>'; }
    echo '</div>';
}
?>
<div class="grid">
  <div class="card"><h2><?= icon('download') ?> I-export ang section</h2>
    <p class="muted">Isang JSON file na may mga learner, subject, gawain, iskor at manual na marka ng section na ito. Magandang kopya bago gumawa ng malaking pagbabago, o para mailipat sa ibang computer.</p>
    <p class="muted small">May personal na datos ng mga learner ang file. Itago ito nang ligtas.</p>
    <div class="card-foot"><a class="btn" href="section_data.php?section=<?= $sid ?>&export=1"><?= icon('download') ?> I-download ang JSON</a></div></div>
  <form method="post" enctype="multipart/form-data" class="card"><h2><?= icon('upload') ?> I-import (isanib)</h2>
    <p class="muted">Isinasanib ang laman ng JSON sa section na ito. <strong>Nagdaragdag lang ito ng wala pa.</strong> Hindi nito binubura o pinapalitan ang anumang iskor, learner o gawain na nasa system na, at hindi ginagalaw ang mga naka-lock na class record.</p>
    <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>">
    <input type="file" name="file" accept=".json,application/json" required>
    <div class="card-foot"><button class="btn btn-green"><?= icon('upload') ?> Isanib sa section na ito</button></div></form>
</div>
<?php
page_footer();
