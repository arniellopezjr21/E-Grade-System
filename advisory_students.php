<?php
/** Aking Advisory: listahan ng mga mag-aaral ng section at pagpapalit ng enrolment status. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf_students.php';
$section = require_section((int)($_GET['section'] ?? $_POST['section'] ?? 0));
$sid = (int)$section['id'];
$syInfo = sy_info((int)$section['school_id'], $section['school_year']);
$codes = sf_config()['enrol_status'];
$errors = [];
$statusFor = (int)($_GET['status'] ?? 0);

if (is_post()) {
    require_post_csrf();
    $enrolId = (int)($_POST['enrol_id'] ?? 0);
    $e = q('SELECT * FROM enrolments WHERE id = ? AND section_id = ?', [$enrolId, $sid])->fetch();
    if (!$e) { abort(404, 'Walang ganitong mag-aaral sa section na ito.'); }
    if (post_str('action') === 'remove') {
        require_once __DIR__ . '/inc/trash.php';
        trash_enrolment($section, $e);   // kinokopya muna sa Recycle Bin
        flash('Inalis ang mag-aaral sa section. Nananatili ang kanyang record bilang learner ng paaralan, at puwede siyang ibalik mula sa Recycle Bin.');
        redirect('advisory_students.php?section=' . $sid);
    }
    $statusFor = $enrolId;
    [$d, $errors] = validate_enrolment(post_str('status'), post_str('effective_date'), post_str('remarks'), $syInfo, $e['date_enrolled']);
    if (!$errors) {
        if ($d['entry_code'] !== null) {           // T/I o LE: petsa ng pagpasok
            q('UPDATE enrolments SET status = ?, entry_code = ?, date_enrolled = ?, effective_date = ?, remarks = ? WHERE id = ?',
                [$d['status'], $d['entry_code'], $d['date'], $d['date'], $d['remarks'], $enrolId]);
        } elseif ($d['status'] === 'enrolled') {   // ibinalik sa karaniwan
            q("UPDATE enrolments SET status = 'enrolled', entry_code = '', effective_date = NULL, remarks = ? WHERE id = ?", [$d['remarks'], $enrolId]);
        } else {                                   // T/O o DRP: petsa ng pag-alis; nananatili ang entry code
            q('UPDATE enrolments SET status = ?, effective_date = ?, remarks = ? WHERE id = ?', [$d['status'], $d['date'], $d['remarks'], $enrolId]);
        }
        flash('Na-update ang status.');
        redirect('advisory_students.php?section=' . $sid);
    }
}

$rows = section_learners($sid);
page_header(section_title($section));
advisory_nav($section, 'advisory_students.php');
$c = count_mf($rows, fn($r) => !enrol_exited($r));
echo '<div class="head-row"><p style="margin:0">Kasalukuyang naka-enrol: <strong>' . $c['M'] . '</strong> lalaki, <strong>' . $c['F'] . '</strong> babae, <strong>' . $c['T'] . '</strong> lahat.</p>'
    . '<div class="actions"><a class="btn btn-gold" href="advisory_sheet.php?section=' . $sid . '">SF1 Sheet (mag-type sa form)</a><a class="btn" href="student.php?section=' . $sid . '">Magdagdag</a><a class="btn" href="advisory_import.php?section=' . $sid . '">Mag-paste / Mag-import</a><a class="btn btn-green" href="advisory_sf1.php?section=' . $sid . '">' . icon('upload') . ' Import mula sa SF1 Excel</a></div></div>';
if (!$syInfo['is_set']) {
    echo '<div class="flash flash-warn">Hindi pa nakatakda ang unang araw ng klase para sa SY ' . h($section['school_year']) . '. Ginagamit muna ang ' . h(fmt_date($syInfo['start'])) . '. Ipatakda ito sa SuperAdmin (Mga Paaralan).</div>';
}
echo '<div class="table-wrap"><table><tr><th>#</th><th>LRN</th><th>Pangalan</th><th>Kasarian</th><th>Kapanganakan</th><th>Status</th><th></th></tr>';
foreach ($rows as $i => $r) {
    $tag = enrol_exited($r) ? 'tag-err' : ($r['entry_code'] !== '' ? 'tag-gold' : 'tag-ok');
    echo '<tr><td>' . ($i + 1) . '</td><td>' . h($r['lrn']) . '</td><td>' . h(person_name($r)) . '</td><td>' . ($r['sex'] === 'M' ? 'Lalaki' : 'Babae') . '</td><td>' . h(fmt_date($r['birthdate'])) . '</td>';
    echo '<td><span class="tag ' . $tag . '">' . h($codes[$r['status']][0]) . '</span><div class="muted small">' . h(enrol_remark($r)) . '</div></td>';
    echo '<td class="actions"><a class="btn btn-light btn-sm" href="student.php?section=' . $sid . '&id=' . (int)$r['id'] . '">I-edit</a>'
        . '<a class="btn btn-light btn-sm" href="advisory_students.php?section=' . $sid . '&status=' . (int)$r['enrol_id'] . '#status">Status</a>'
        . '<a class="btn btn-light btn-sm" href="learner_record.php?section=' . $sid . '&student=' . (int)$r['id'] . '">Record</a><a class="btn btn-light btn-sm" href="sf10.php?section=' . $sid . '&student=' . (int)$r['id'] . '">SF10</a></td></tr>';
    if ($statusFor === (int)$r['enrol_id']) {
        $cur = ['status' => $_POST['status'] ?? $r['status'], 'effective_date' => $_POST['effective_date'] ?? ($r['effective_date'] ?? ''), 'remarks' => $_POST['remarks'] ?? $r['enrol_remarks']];
        echo '<tr id="status"><td colspan="7"><form method="post" novalidate>' . csrf_field() . '<input type="hidden" name="section" value="' . $sid . '"><input type="hidden" name="enrol_id" value="' . (int)$r['enrol_id'] . '">';
        echo '<div class="row"><label>Status ni ' . h($r['first_name']) . '<select name="status">' . options(array_map(fn($x) => $x[0] . ($x[1] ? ' (' . $x[1] . ')' : ''), $codes), $cur['status']) . '</select>' . field_error($errors, 'status') . '</label>';
        echo '<label>Petsa ng bisa<input type="date" name="effective_date" value="' . h($cur['effective_date']) . '">' . field_error($errors, 'effective_date') . '</label>';
        echo '<label style="flex:2 1 240px">Remarks (paaralang pinanggalingan/lilipatan, o dahilan)<input type="text" name="remarks" value="' . h($cur['remarks']) . '">' . field_error($errors, 'remarks') . '</label>';
        echo '<div class="fit actions"><button class="btn btn-gold">I-save</button><a class="btn btn-light" href="advisory_students.php?section=' . $sid . '">Kanselahin</a></div></div></form>';
        echo '<form method="post" style="margin-top:.6rem" data-confirm="Alisin si ' . h($r['last_name'] . ', ' . $r['first_name']) . ' sa ' . h(section_title($section)) . '? Gamitin lang ito kapag mali ang pagkakalagay. Para sa lumipat o nag-drop, palitan ang status.">' . csrf_field()
            . '<input type="hidden" name="section" value="' . $sid . '"><input type="hidden" name="enrol_id" value="' . (int)$r['enrol_id'] . '"><input type="hidden" name="action" value="remove"><button class="btn btn-danger btn-sm">Alisin sa section (maling lagay)</button></form></td></tr>';
    }
}
if (!$rows) { echo '<tr><td colspan="7" class="empty">Wala pang mag-aaral. Pindutin ang "Magdagdag" o "Mag-paste / Mag-import".</td></tr>'; }
echo '</table></div>';
page_footer();
