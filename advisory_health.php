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
  <div class="sheet entry">
  <?php sf_title_block("School Form 8 (SF8) Learner's Basic Health and Nutrition Report", '(For All Grade Levels)', sf_header_pairs($section, $section, ['Date of Assessment' => fmt_date($date)])); ?>
  <div class="sfgrid"><table class="sf">
    <thead><tr><th rowspan="2">No.</th><th rowspan="2">LRN</th><th rowspan="2">Learner's Name<br>(Last Name, First Name, Name Extension, Middle Name)</th><th rowspan="2">Birthdate<br>(MM/DD/YYYY)</th><th rowspan="2">Age</th><th rowspan="2">Weight<br>(kg)</th><th rowspan="2">Height<br>(m)</th><th rowspan="2">Height²<br>(m²)</th><th colspan="2">Nutritional Status</th><th rowspan="2">Height-for-Age<br>(HFA)</th><th rowspan="2">Remarks</th></tr>
      <tr><th>BMI<br>(kg/m²)</th><th>BMI Category</th></tr></thead>
    <?php foreach (['M' => 'MALE', 'F' => 'FEMALE'] as $sx => $sxLabel): $n = 0; foreach ($learners as $l): if ($l['sex'] !== $sx) { continue; } $n++; $id = (int)$l['id']; $e = $existing[$id] ?? null;
        $v = $input[$id] ?? ['w' => $e ? rtrim(rtrim($e['weight_kg'], '0'), '.') : '', 'h' => $e['height_m'] ?? '', 'r' => $e['remarks'] ?? '']; ?>
      <tr><td class="c"><?= $n ?></td><td class="c"><?= h($l['lrn']) ?></td>
        <td class="name"><?= h(person_name($l)) ?><?= isset($rowErrors[$id]) ? '<div class="field-error">' . h($rowErrors[$id]) . '</div>' : '' ?><?= !$l['birthdate'] ? '<div class="muted small">walang birthdate</div>' : '' ?></td>
        <td class="c"><?= h(fmt_date($l['birthdate'])) ?></td>
        <td class="c"><?= h(age_on($l['birthdate'], $date) ?? '') ?></td>
        <td class="in"><input type="number" step="0.01" inputmode="decimal" name="w[<?= $id ?>]" value="<?= h($v['w']) ?>" aria-label="Timbang ni <?= h($l['last_name']) ?>"></td>
        <td class="in"><input type="number" step="0.01" inputmode="decimal" name="h[<?= $id ?>]" value="<?= h($v['h']) ?>" aria-label="Tangkad ni <?= h($l['last_name']) ?>"></td>
        <td class="c"><?= $e ? h(number_format((float)$e['height_m'] ** 2, 4)) : '' ?></td>
        <td class="c"><?= h($e['bmi'] ?? '') ?></td><td class="c"><?= h($e['bmi_category'] ?? '') ?></td><td class="c"><?= h($e['hfa_category'] ?? '') ?></td>
        <td class="in"><input type="text" name="r[<?= $id ?>]" value="<?= h($v['r']) ?>" style="min-width:10rem" aria-label="Remarks"></td></tr>
    <?php endforeach; ?>
      <tr class="total"><td></td><td class="c"><?= $n ?></td><td colspan="10">&lt;=== TOTAL <?= $sxLabel ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$learners): ?><tr><td colspan="12" class="empty">Wala pang mag-aaral sa section na ito.</td></tr><?php endif; ?>
  </table></div>
  <div class="legend">BMI = weight (kg) ÷ height² (m²). Kusang kinukuwenta ang Height², BMI, BMI Category at Height-for-Age pagka-save.</div>
  </div>
  <p style="margin-top:.8rem" class="actions"><button class="btn btn-gold">I-save</button><span class="muted small">Tangkad sa metro (hal. 1.45). Ang kategorya ay ayon sa WHO Growth Reference (5 hanggang 19 taong gulang) at nangangailangan ng birthdate.</span></p>
</form>
<?php page_footer();
