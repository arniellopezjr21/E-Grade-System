<?php
/** Tab: Mga Mag-aaral ng subject class. */
$learners = q("SELECT l.*, (SELECT COUNT(*) FROM scores s WHERE s.learner_id = l.id) AS n_scores FROM learners l WHERE l.class_id = ? ORDER BY l.sex = 'F', l.last_name, l.first_name", [$cid])->fetchAll();
$nItems = (int)q('SELECT COUNT(*) FROM items WHERE class_id = ?', [$cid])->fetchColumn();
$classLabel = trim($class['subject'] . ' · ' . trim(grade_label($class['grade_level']) . ' ' . $class['section_label']), ' ·');
?>
<?php if ($locked): ?><div class="card" data-tone="warn"><?= icon('lock') ?> Naka-lock ang class record. I-unlock sa tab na "Ayos at Ulat" para makapagbago.</div><?php endif; ?>
<?php if ($class['section_id']): ?>
  <div class="flash flash-warn">Naka-link ang klaseng ito sa isang section. Ang mga may tatak na <span class="tag tag-gold">section</span> ay galing sa listahan ng adviser; doon pinapalitan ang pangalan nila.</div>
<?php endif; ?>
<div class="table-wrap"><table>
  <tr><th>#</th><th>Pangalan</th><th>Kasarian</th><th></th></tr>
  <?php foreach ($learners as $i => $l): ?>
    <tr><td><?= $i + 1 ?></td>
      <td><?= h(person_name($l)) ?> <?= $l['student_id'] ? '<span class="tag tag-gold">section</span>' : '' ?></td>
      <td><?= $l['sex'] === 'M' ? 'Lalaki' : 'Babae' ?></td>
      <td><form method="post" class="inline" data-confirm="Alisin si <?= h($l['last_name'] . ', ' . $l['first_name']) ?> (<?= (int)$l['n_scores'] ?> iskor) sa <?= h($class['subject']) ?>? Mapupunta ito sa Recycle Bin.">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="delete_learner">
        <input type="hidden" name="learner_id" value="<?= (int)$l['id'] ?>"><button class="btn btn-danger btn-sm">Alisin</button></form></td></tr>
  <?php endforeach; ?>
  <?php if (!$learners): ?><tr><td colspan="4" class="empty">Wala pang mag-aaral. Magdagdag sa ibaba<?= $isK12 ? ', o i-link ang klase sa isang section sa tab na "Section at Learning Area"' : '' ?>.</td></tr><?php endif; ?>
</table></div>

<div class="grid" style="margin-top:1rem">
  <form method="post" class="card" novalidate>
    <h2>Magdagdag ng isa</h2>
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="add_learner">
    <label>Apelyido<input type="text" name="last_name" value="<?= h($_POST['last_name'] ?? '') ?>"><?= field_error($errors, 'last_name') ?></label>
    <label style="margin-top:.5rem">Pangalan<input type="text" name="first_name" value="<?= h($_POST['first_name'] ?? '') ?>"><?= field_error($errors, 'first_name') ?></label>
    <label style="margin-top:.5rem">Gitnang pangalan<input type="text" name="middle_name" value="<?= h($_POST['middle_name'] ?? '') ?>"></label>
    <label style="margin-top:.5rem">Kasarian<select name="sex"><?= options(['M' => 'Lalaki', 'F' => 'Babae'], $_POST['sex'] ?? 'M') ?></select></label>
    <p style="margin-top:.8rem"><button class="btn btn-gold">Magdagdag</button></p>
  </form>
  <form method="post" class="card" novalidate>
    <h2>Mag-paste ng marami</h2>
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="bulk_learners">
    <label>Isang mag-aaral bawat linya: <span class="muted">Apelyido, Pangalan, Gitnang pangalan, M o F</span>
      <textarea name="bulk" placeholder="Dela Cruz, Juan, Santos, M"><?= h($_POST['bulk'] ?? '') ?></textarea><?= field_error($errors, 'bulk') ?></label>
    <p style="margin-top:.8rem"><button class="btn">I-save ang listahan</button></p>
  </form>
</div>
<form method="post" data-confirm="Burahin ang <?= h($classLabel) ?> (<?= count($learners) ?> learner, <?= $nItems ?> gawain)? Mapupunta ito sa Recycle Bin." style="margin-top:1rem">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="delete_class">
  <button class="btn btn-danger btn-sm">Burahin ang klaseng ito</button>
</form>
