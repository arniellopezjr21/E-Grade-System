<?php
/** Tab: Ayos at Ulat. Bigat ng WW/PT/QA ng subject na ito, mga pumipirma, lock, at mga ulat na ipi-print. */
$w = $_POST ? ['ww' => $_POST['w_ww'] ?? '', 'pt' => $_POST['w_pt'] ?? '', 'ex' => $_POST['w_ex'] ?? ''] : $set['weights'];
$custom = $_POST ? (($_POST['weights_mode'] ?? '') === 'custom') : !empty($set['weights_custom']);
$sigs = json_decode((string)($class['signatories'] ?? ''), true) ?: class_signatories($class);
$sug = $isK12 ? preset_for_subject($class['learning_area'] ?: $class['subject'], (string)$class['grade_level']) : null;
$dis = $locked ? ' disabled' : '';
$fmt = fn($n) => is_numeric($n) ? rtrim(rtrim(number_format((float)$n, 2, '.', ''), '0'), '.') : (string)$n;
?>
<div class="card">
  <div class="head-row" style="margin:0">
    <div><h2 style="margin:0"><?= icon($locked ? 'lock' : 'unlock') ?> <?= $locked ? 'Naka-lock ang class record' : 'Bukas sa pag-edit ang class record' ?></h2>
      <p class="muted small" style="margin:.2rem 0 0"><?= $locked ? 'Walang mababago sa mga mag-aaral, gawain, iskor at marka hangga\'t hindi ina-unlock.' : 'I-lock kapag tapos na ang pag-encode para hindi aksidenteng mabago.' ?></p></div>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="toggle_lock">
      <button class="btn <?= $locked ? 'btn-green' : 'btn-yellow' ?>"><?= icon($locked ? 'unlock' : 'lock') ?> <?= $locked ? 'I-unlock ang Editing' : 'I-lock ang Editing' ?></button></form>
  </div>
</div>

<div class="card">
  <h2>Mga ulat na ipi-print</h2>
  <p class="muted small">A4 landscape. Pareho ang pinagkukunan ng mga ito at ng School Forms.</p>
  <p class="actions">
    <?php foreach ($set['terms'] as $t => $label): ?><a class="btn btn-light" href="class_report.php?id=<?= $cid ?>&type=sheet&term=<?= (int)$t ?>"><?= icon('print') ?> Grading Sheet · <?= h($label) ?></a><?php endforeach; ?>
    <a class="btn" href="class_report.php?id=<?= $cid ?>&type=summary"><?= icon('chart') ?> Summary of Grades na may Ranking</a>
  </p>
</div>

<form method="post" class="card" novalidate>
  <h2>Bigat ng mga bahagi (Weights)</h2>
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="save_settings">
  <p class="muted small">PS = kabuuang iskor ÷ kabuuang HPS × 100. WS = PS × bigat. Initial Grade = kabuuan ng WS, tapos tina-transmute.
    Default ng paaralan: <?= h(weights_label($schoolSet)) ?>.</p>
  <label class="check"><input type="radio" name="weights_mode" value="default"<?= $custom ? '' : ' checked' ?><?= $dis ?>> Gamitin ang default ng paaralan</label>
  <label class="check"><input type="radio" name="weights_mode" value="custom"<?= $custom ? ' checked' : '' ?><?= $dis ?>> Sariling bigat ng subject na ito</label>
  <div class="row" style="margin-top:.6rem">
    <label>Written Work %<input type="number" step="any" min="0" max="100" name="w_ww" value="<?= h($fmt($w['ww'])) ?>"<?= $dis ?>></label>
    <label>Performance Task %<input type="number" step="any" min="0" max="100" name="w_pt" value="<?= h($fmt($w['pt'])) ?>"<?= $dis ?>></label>
    <label><?= $isK12 ? 'Quarterly / Term Assessment' : 'Exam' ?> %<input type="number" step="any" min="0" max="100" name="w_ex" value="<?= h($fmt($w['ex'])) ?>"<?= $dis ?>></label>
  </div>
  <?= field_error($errors, 'weights') ?>
  <?php if ($isK12): ?>
  <p class="small" style="margin:.8rem 0 .3rem"><strong>Mga preset ng DepEd</strong> (pindutin para mailagay sa itaas):</p>
  <p class="actions">
    <?php foreach (weight_presets() as $k => [$label, $a, $b, $c]): ?>
      <button type="button" class="btn btn-sm <?= $k === $sug ? 'btn-green' : 'btn-light' ?>" style="white-space:normal;height:auto;text-align:left" data-preset="<?= "$a,$b,$c" ?>"<?= $dis ?>><?= h($label) ?> · <?= "$a/$b/$c" ?><?= $k === $sug ? ' (mungkahi)' : '' ?></button>
    <?php endforeach; ?>
  </p>
  <?php endif; ?>

  <h2 style="margin-top:1.2rem">Subject teacher at mga pumipirma</h2>
  <label>Pangalan ng subject teacher (iwanang blangko = <?= h($class['teacher_name']) ?>)
    <input type="text" name="subject_teacher" maxlength="150" value="<?= h($_POST['subject_teacher'] ?? $class['subject_teacher']) ?>"<?= $dis ?>></label>
  <p class="muted small" style="margin:.8rem 0 .3rem">Hanggang 3 pumipirma sa ibaba ng mga ulat.</p>
  <?php for ($i = 0; $i < 3; $i++): $role = $_POST['sig_role'][$i] ?? ($sigs[$i][0] ?? ['Prepared by', 'Checked by', 'Approved by'][$i]); ?>
    <div class="row" style="margin-top:.4rem">
      <label style="flex:0 1 180px">Tungkulin<select name="sig_role[]"<?= $dis ?>><?= options(['Prepared by' => 'Prepared by', 'Checked by' => 'Checked by', 'Approved by' => 'Approved by'], $role) ?></select></label>
      <label style="flex:2 1 220px">Pangalan<input type="text" name="sig_name[]" maxlength="150" value="<?= h($_POST['sig_name'][$i] ?? ($sigs[$i][1] ?? '')) ?>"<?= $dis ?>></label>
    </div>
  <?php endfor; ?>
  <?php if (!$locked): ?><p style="margin-top:1rem" class="actions"><button class="btn btn-gold"><?= icon('check') ?> I-save ang ayos</button></p><?php endif; ?>
</form>

<script>
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-preset]'); if (!b) { return; }
  var p = b.getAttribute('data-preset').split(','), f = b.form;
  f.w_ww.value = p[0]; f.w_pt.value = p[1]; f.w_ex.value = p[2];
  f.querySelector('input[value=custom]').checked = true;
});
</script>
