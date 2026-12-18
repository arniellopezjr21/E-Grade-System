<?php
/** Tab: Mga Gawain (quiz, performance task, exam) kada term. */
$items = q('SELECT i.*, (SELECT COUNT(*) FROM scores s WHERE s.item_id = i.id) AS n FROM items i WHERE i.class_id = ? ORDER BY i.term, i.component, i.item_date, i.id', [$cid])->fetchAll();
$selTerm = (int)($_POST['term'] ?? ($_GET['term'] ?? 1));
?>
<?php if ($locked): ?><div class="card" style="background:#fffbeb;border-color:#ffd230"><?= icon('lock') ?> Naka-lock ang class record. I-unlock sa tab na "Ayos at Ulat" para makapagbago.</div><?php endif; ?>
<form method="post" class="card" novalidate>
  <h2>Magdagdag ng gawain</h2>
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="add_item">
  <div class="row">
    <label>Term<select name="term"><?= options($set['terms'], $selTerm) ?></select><?= field_error($errors, 'term') ?></label>
    <label>Uri<select name="component"><?= options($set['components'], $_POST['component'] ?? 'ww') ?></select><?= field_error($errors, 'component') ?></label>
    <label style="flex:2 1 200px">Pamagat<input type="text" name="title" value="<?= h($_POST['title'] ?? '') ?>" placeholder="hal. Quiz 1"><?= field_error($errors, 'title') ?></label>
    <label>Pinakamataas na iskor<input type="number" step="any" name="max_score" value="<?= h($_POST['max_score'] ?? '') ?>"><?= field_error($errors, 'max_score') ?></label>
    <label>Petsa<input type="date" name="item_date" value="<?= h($_POST['item_date'] ?? '') ?>"><?= field_error($errors, 'item_date') ?></label>
    <div class="fit"><button class="btn btn-gold">Magdagdag</button></div>
  </div>
</form>
<div class="table-wrap"><table>
  <tr><th>Term</th><th>Uri</th><th>Pamagat</th><th class="num">Pinakamataas</th><th>Petsa</th><th class="num">May iskor</th><th></th></tr>
  <?php foreach ($items as $it): ?>
    <tr><td><?= h($set['terms'][$it['term']] ?? $it['term']) ?></td><td><?= h($set['components'][$it['component']] ?? $it['component']) ?> <span class="muted small">(<?= h($set['weights'][$it['component']] ?? '') ?>%)</span></td>
      <td><?= h($it['title']) ?></td><td class="num"><?= h(rtrim(rtrim($it['max_score'], '0'), '.')) ?></td><td><?= h(fmt_date($it['item_date'])) ?></td><td class="num"><?= (int)$it['n'] ?></td>
      <td><form method="post" class="inline" data-confirm="Burahin ang gawaing ito at ang <?= (int)$it['n'] ?> na iskor nito?">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="delete_item"><input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
        <button class="btn btn-danger btn-sm">Burahin</button></form></td></tr>
  <?php endforeach; ?>
  <?php if (!$items): ?><tr><td colspan="7" class="empty">Wala pang gawain. Magdagdag sa itaas, tapos ilagay ang mga iskor sa tab na "Mga Iskor".</td></tr><?php endif; ?>
</table></div>
