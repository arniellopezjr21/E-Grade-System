<?php
/** Aking Advisory: timbang at tangkad ng mga learner (para sa SF8). Kusang kinukuwenta ang BMI at kategorya. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/who.php';
$section = require_section((int)($_GET['section'] ?? $_POST['section'] ?? 0));
$sid = (int)$section['id'];
$learners = array_values(array_filter(section_learners($sid), fn($l) => !enrol_exited($l)));
$rowErrors = [];
$date = valid_date((string)($_POST['measured_on'] ?? $_GET['date'] ?? '')) ?? date('Y-m-d');
$input = [];

if (is_post()) {
    require_post_csrf();
    if (!valid_date(post_str('measured_on')) || $date > date('Y-m-d')) { $rowErrors[0] = 'Ilagay ang wastong petsa ng pagsukat (hindi sa hinaharap).'; }
    $byId = array_column($learners, null, 'id');
    $save = [];
    foreach ((array)($_POST['w'] ?? []) as $id => $w) {
        $id = (int)$id;
        $w = trim((string)$w);
        $h = trim((string)($_POST['h'][$id] ?? ''));
        $rem = mb_substr(trim((string)($_POST['r'][$id] ?? '')), 0, 255);
        $input[$id] = ['w' => $w, 'h' => $h, 'r' => $rem];
        if (!isset($byId[$id]) || ($w === '' && $h === '')) { continue; }
        if (!is_numeric($w) || $w < 5 || $w > 250) { $rowErrors[$id] = 'Timbang: numero sa kilo (5 hanggang 250).'; continue; }
        if (!is_numeric($h) || $h < 0.5 || $h > 2.5) { $rowErrors[$id] = 'Tangkad: sa metro, hal. 1.45 (0.50 hanggang 2.50).'; continue; }
        $save[$id] = [(float)$w, (float)$h, $rem];
    }
    if (!$rowErrors) {
        db()->beginTransaction();
        foreach ($save as $id => [$w, $h, $rem]) {
            $z = who_assess($byId[$id]['sex'], $byId[$id]['birthdate'], $date, $w, $h);
            q('INSERT INTO health_records (student_id, section_id, measured_on, weight_kg, height_m, bmi, bmi_category, hfa_category, remarks) VALUES (?,?,?,?,?,?,?,?,?)
               ON DUPLICATE KEY UPDATE weight_kg = VALUES(weight_kg), height_m = VALUES(height_m), bmi = VALUES(bmi), bmi_category = VALUES(bmi_category), hfa_category = VALUES(hfa_category), remarks = VALUES(remarks)',
                [$id, $sid, $date, $w, $h, $z['bmi'], $z['bmi_category'], $z['hfa_category'], $rem]);
        }
        db()->commit();
        flash(count($save) . ' na record ang na-save para sa ' . fmt_date($date) . '.');
        redirect('advisory_health.php?section=' . $sid . '&date=' . $date);
    }
}
$existing = q('SELECT * FROM health_records WHERE section_id = ? AND measured_on = ?', [$sid, $date])->fetchAll();
$existing = array_column($existing, null, 'student_id');
$dates = q('SELECT DISTINCT measured_on FROM health_records WHERE section_id = ? ORDER BY measured_on DESC', [$sid])->fetchAll(PDO::FETCH_COLUMN);

page_header('Health · ' . section_title($section), ['wide' => true]);
advisory_nav($section, 'advisory_health.php');
if ($rowErrors) { echo '<div class="flash flash-err">Walang na-save. ' . h($rowErrors[0] ?? 'Ayusin ang mga hanay na may pulang mensahe.') . '</div>'; }
?>
<form method="post" novalidate>
  <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>">
  <div class="head-row">
    <label class="fit">Petsa ng pagsukat<input type="date" name="measured_on" value="<?= h($date) ?>" max="<?= date('Y-m-d') ?>"></label>
    <div class="actions">
      <?php foreach (array_slice($dates, 0, 4) as $d) { echo '<a class="btn btn-light btn-sm" href="advisory_health.php?section=' . $sid . '&date=' . h($d) . '">' . h(fmt_date($d)) . '</a>'; } ?>
      <a class="btn btn-light" href="sf8.php?section=<?= $sid ?>">Tingnan ang SF8</a>
    </div>
  </div>
  <div class="table-wrap"><table class="gridtable">
    <tr><th class="sticky-col">Mag-aaral</th><th>Edad</th><th>Timbang (kg)</th><th>Tangkad (m)</th><th>BMI</th><th>BMI Category</th><th>Height-for-Age</th><th>Remarks</th></tr>
    <?php foreach ($learners as $l): $id = (int)$l['id']; $e = $existing[$id] ?? null;
        $v = $input[$id] ?? ['w' => $e ? rtrim(rtrim($e['weight_kg'], '0'), '.') : '', 'h' => $e['height_m'] ?? '', 'r' => $e['remarks'] ?? '']; ?>
      <tr><td class="sticky-col"><?= h($l['last_name'] . ', ' . $l['first_name']) ?><?= isset($rowErrors[$id]) ? '<div class="field-error">' . h($rowErrors[$id]) . '</div>' : '' ?><?= !$l['birthdate'] ? '<div class="muted small">walang birthdate</div>' : '' ?></td>
        <td class="ctr"><?= h(age_on($l['birthdate'], $date) ?? '') ?></td>
        <td><input type="number" step="0.01" inputmode="decimal" name="w[<?= $id ?>]" value="<?= h($v['w']) ?>" aria-label="Timbang ni <?= h($l['last_name']) ?>"></td>
        <td><input type="number" step="0.01" inputmode="decimal" name="h[<?= $id ?>]" value="<?= h($v['h']) ?>" aria-label="Tangkad ni <?= h($l['last_name']) ?>"></td>
        <td class="ctr"><?= h($e['bmi'] ?? '') ?></td><td><?= h($e['bmi_category'] ?? '') ?></td><td><?= h($e['hfa_category'] ?? '') ?></td>
        <td><input type="text" name="r[<?= $id ?>]" value="<?= h($v['r']) ?>" style="width:12rem;text-align:left" aria-label="Remarks"></td></tr>
    <?php endforeach; ?>
    <?php if (!$learners): ?><tr><td colspan="8" class="empty">Wala pang mag-aaral sa section na ito.</td></tr><?php endif; ?>
  </table></div>
  <p style="margin-top:.8rem" class="actions"><button class="btn btn-gold">I-save</button><span class="muted small">Tangkad sa metro (hal. 1.45). Ang kategorya ay ayon sa WHO Growth Reference (5 hanggang 19 taong gulang) at nangangailangan ng birthdate.</span></p>
</form>
<?php page_footer();
