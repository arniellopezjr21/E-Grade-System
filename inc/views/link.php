<?php
/** Tab (K-12): I-link ang subject class sa section ng adviser at piliin ang learning area. */
$sections = q('SELECT * FROM sections WHERE school_id = ? AND school_year = ? ORDER BY name', [$class['school_id'], $class['school_year']])->fetchAll();
usort($sections, fn($a, $b) => [grade_sort($a['grade_level']), $a['name']] <=> [grade_sort($b['grade_level']), $b['name']]);
$curSection = (int)($_POST['section_id'] ?? $class['section_id']);
$curArea = (string)($_POST['learning_area'] ?? $class['learning_area']);
$grade = $class['grade_level'];
foreach ($sections as $s) { if ((int)$s['id'] === $curSection) { $grade = $s['grade_level']; } }
$areaOpts = learning_area_options($grade);
?>
<?php if ($locked): ?><div class="card" style="background:#fffbeb;border-color:#ffd230"><?= icon('lock') ?> Naka-lock ang class record. I-unlock sa tab na "Ayos at Ulat" para makapagbago.</div><?php endif; ?>
<form method="post" class="card" novalidate>
  <h2>I-link sa section</h2>
  <p class="muted">Kapag naka-link, hinihila ang mga mag-aaral ng section papunta sa klaseng ito (hindi na ita-type muli), at ang mga marka rito ang lalabas sa SF9, SF10, SF5 at SF6. Hindi nabubura ang mga dati nang mag-aaral at iskor.</p>
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="save_link">
  <div class="row">
    <label>Section (SY <?= h($class['school_year']) ?>)
      <select name="section_id"><option value="0">— Hindi naka-link —</option>
        <?php foreach ($sections as $s) { echo '<option value="' . (int)$s['id'] . '"' . selected($s['id'], $curSection) . '>' . h(section_title($s)) . '</option>'; } ?>
      </select><?= field_error($errors, 'section_id') ?></label>
    <label>Learning area
      <?php if (is_shs($grade) || !$areaOpts): ?>
        <input type="text" name="learning_area" value="<?= h($curArea) ?>" list="areas" placeholder="Pangalan ng subject sa report card">
        <datalist id="areas"><?php foreach ($areaOpts as $a) { echo '<option value="' . h($a) . '">'; } ?></datalist>
      <?php else: ?>
        <select name="learning_area"><?= options(array_combine($areaOpts, $areaOpts), $curArea, true) ?></select>
      <?php endif; ?>
      <?= field_error($errors, 'learning_area') ?></label>
    <div class="fit"><button class="btn btn-gold">I-link sa section</button></div>
  </div>
  <p class="muted small" style="margin-top:.6rem">Nakabatay ang listahan ng learning area sa grade level ng section (<?= h(grade_label($grade)) ?>). Para sa MAPEH, gumawa ng hiwalay na klase sa bawat bahagi; ina-average ang mga ito.
    <?= $class['section_id'] ? 'Pindutin muli ang button para hilahin ang mga bagong mag-aaral ng section.' : '' ?></p>
  <?php if (!$sections): ?><p class="field-error">Wala pang section sa school year na ito. Ang SuperAdmin o School Head ang gumagawa nito sa "Mga Section".</p><?php endif; ?>
</form>
