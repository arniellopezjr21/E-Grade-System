<?php
/** Magdagdag o mag-edit ng learner sa isang section (lahat ng field ng SF1). */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf_students.php';
$section = require_section((int)($_GET['section'] ?? $_POST['section'] ?? 0));
$sid = (int)$section['id'];
$schoolId = (int)$section['school_id'];
$syInfo = sy_info($schoolId, $section['school_year']);
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$errors = [];
$student = null;
if ($id) {
    $student = q('SELECT st.* FROM students st JOIN enrolments e ON e.student_id = st.id WHERE st.id = ? AND e.section_id = ?', [$id, $sid])->fetch();
    if (!$student) { abort(404, 'Walang ganitong mag-aaral sa section na ito.'); }
}
$form = $student ?? array_fill_keys(array_keys(student_fields()), '');
$enrol = ['status' => 'enrolled', 'date_enrolled' => $syInfo['start'], 'enrol_remarks' => ''];

if (is_post()) {
    require_post_csrf();
    [$form, $errors] = validate_student($_POST, $schoolId, $id);
    if (!$id) {
        $enrol = ['status' => post_str('status'), 'date_enrolled' => post_str('date_enrolled'), 'enrol_remarks' => post_str('enrol_remarks')];
        if (!in_array($enrol['status'], ['enrolled', 'transferred_in', 'late_enrolee'], true)) { $errors['status'] = 'Pumili ng status.'; }
        $date = valid_date($enrol['date_enrolled']);
        if (!$date || $date < $syInfo['start'] || $date > $syInfo['end']) {
            $errors['date_enrolled'] = 'Dapat nasa loob ng school year (' . fmt_date($syInfo['start']) . ' hanggang ' . fmt_date($syInfo['end']) . ').';
        }
        // Dati nang learner ng paaralan (hal. noong nakaraang taon): gamitin ang dati niyang record
        $existing = preg_match('/^\d{12}$/', $form['lrn']) ? q('SELECT id FROM students WHERE school_id = ? AND lrn = ?', [$schoolId, $form['lrn']])->fetch() : null;
        if ($existing) {
            unset($errors['lrn']);
            if (q('SELECT 1 FROM enrolments WHERE student_id = ? AND school_year = ?', [$existing['id'], $section['school_year']])->fetch()) {
                $errors['lrn'] = 'Naka-enrol na ang LRN na ito sa isang section ngayong school year.';
            }
        }
    }
    if (!$errors) {
        db()->beginTransaction();
        if ($id) {
            save_student($form, $schoolId, $id);
        } else {
            $newId = !empty($existing) ? save_student($form, $schoolId, (int)$existing['id']) : save_student($form, $schoolId);
            $code = sf_config()['enrol_status'][$enrol['status']][1];
            q('INSERT INTO enrolments (student_id, section_id, school_year, status, entry_code, date_enrolled, effective_date, remarks) VALUES (?,?,?,?,?,?,?,?)',
                [$newId, $sid, $section['school_year'], $enrol['status'], $code, $date, $code !== '' ? $date : null, $enrol['enrol_remarks']]);
            sync_section_classes($sid);
        }
        db()->commit();
        flash($id ? 'Na-save ang datos ng mag-aaral.' : 'Naidagdag ang mag-aaral.');
        redirect('advisory_students.php?section=' . $sid);
    }
}

page_header($id ? 'I-edit ang Mag-aaral' : 'Magdagdag ng Mag-aaral');
echo '<h1>' . ($id ? 'I-edit ang Mag-aaral' : 'Magdagdag ng Mag-aaral') . '</h1><p class="muted">' . h(section_title($section)) . ' · SY ' . h($section['school_year']) . '</p>';
$in = function (string $k, string $label, string $type = 'text', string $extra = '') use (&$form, &$errors): string {
    $v = $k === 'birthdate' ? ($form[$k] ?? '') : ($form[$k] ?? '');
    return '<label>' . h($label) . '<input type="' . $type . '" name="' . $k . '" value="' . h($v) . '" ' . $extra . '>' . field_error($errors, $k) . '</label>';
};
?>
<form method="post" class="card" novalidate>
  <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="id" value="<?= $id ?>">
  <h2>Pagkakakilanlan</h2>
  <div class="row">
    <?= $in('lrn', 'LRN (12 numero)', 'text', 'inputmode="numeric" maxlength="12"') ?>
    <?= $in('last_name', 'Apelyido') ?><?= $in('first_name', 'Pangalan') ?><?= $in('middle_name', 'Gitnang pangalan') ?>
    <?= $in('name_ext', 'Ext. (Jr., III)') ?>
  </div>
  <div class="row" style="margin-top:.6rem">
    <label>Kasarian<select name="sex"><?= options(['M' => 'Lalaki', 'F' => 'Babae'], $form['sex'], true) ?></select><?= field_error($errors, 'sex') ?></label>
    <?= $in('birthdate', 'Petsa ng kapanganakan', 'date') ?><?= $in('birth_place', 'Lugar ng kapanganakan (probinsya)') ?>
    <?= $in('mother_tongue', 'Mother tongue') ?><?= $in('ip_group', 'IP (ethnic group)') ?><?= $in('religion', 'Relihiyon') ?>
  </div>
  <h2 style="margin-top:1rem">Tirahan</h2>
  <div class="row"><?= $in('addr_street', 'Bahay #/ Kalye/ Sitio/ Purok') ?><?= $in('addr_barangay', 'Barangay') ?><?= $in('addr_city', 'Munisipyo/Lungsod') ?><?= $in('addr_province', 'Probinsya') ?></div>
  <h2 style="margin-top:1rem">Magulang o tagapag-alaga</h2>
  <div class="row"><?= $in('father_name', 'Pangalan ng ama (Apelyido, Pangalan, Gitna)') ?><?= $in('mother_maiden_name', 'Pangalan ng ina sa pagkadalaga') ?></div>
  <div class="row" style="margin-top:.6rem"><?= $in('guardian_name', 'Guardian (kung hindi magulang)') ?><?= $in('guardian_relationship', 'Relasyon') ?><?= $in('contact_no', 'Contact number', 'text', 'inputmode="tel"') ?></div>
  <h2 style="margin-top:1rem">Iba pa</h2>
  <div class="row">
    <label>Learning modality<select name="learning_modality"><?= options(array_combine(sf_config()['modalities'], sf_config()['modalities']), $form['learning_modality'], true) ?></select></label>
    <?= $in('remarks', 'Remarks (hal. CCT, B/A, LWD)') ?>
  </div>
  <?php if (!$id): ?>
    <h2 style="margin-top:1rem">Enrolment</h2>
    <div class="row">
      <label>Status<select name="status"><?= options(['enrolled' => 'Naka-enrol (simula ng taon)', 'transferred_in' => 'Transferred In (T/I)', 'late_enrolee' => 'Late Enrolee (LE)'], $enrol['status']) ?></select><?= field_error($errors, 'status') ?></label>
      <label>Petsa ng pag-enrol<input type="date" name="date_enrolled" value="<?= h($enrol['date_enrolled']) ?>"><?= field_error($errors, 'date_enrolled') ?></label>
      <label style="flex:2 1 240px">Remarks (paaralang pinanggalingan o dahilan)<input type="text" name="enrol_remarks" value="<?= h($enrol['enrol_remarks']) ?>"></label>
    </div>
  <?php endif; ?>
  <p style="margin-top:1rem" class="actions"><button class="btn btn-gold">I-save</button><a class="btn btn-light" href="advisory_students.php?section=<?= $sid ?>">Kanselahin</a></p>
</form>
<?php page_footer();
