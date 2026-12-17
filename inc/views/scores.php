<?php
/** Tab: Mga Iskor. Isang grid kada term; ang mga binagong cell lang ang ipinapadala. */
$term = (int)($_GET['term'] ?? 1);
if (!isset($set['terms'][$term])) { $term = 1; }
$items = q('SELECT * FROM items WHERE class_id = ? AND term = ? ORDER BY component, item_date, id', [$cid, $term])->fetchAll();
$learners = q("SELECT * FROM learners WHERE class_id = ? ORDER BY sex = 'F', last_name, first_name", [$cid])->fetchAll();
$scores = [];
if ($items) {
    $ids = array_column($items, 'id');
    foreach (q('SELECT item_id, learner_id, score FROM scores WHERE item_id IN (' . in_marks($ids) . ')', $ids) as $s) {
        $scores[$s['item_id']][$s['learner_id']] = $s['score'];
    }
}
$termTabs = [];
foreach ($set['terms'] as $t => $label) { $termTabs['class.php?id=' . $cid . '&view=scores&term=' . $t] = $label; }
tabs($termTabs, 'class.php?id=' . $cid . '&view=scores&term=' . $term);
if (!$items || !$learners) {
    echo '<div class="card empty">' . (!$learners ? 'Wala pang mag-aaral sa klaseng ito.' : 'Wala pang gawain sa ' . h($set['terms'][$term]) . '. Magdagdag muna sa tab na "Mga Gawain".') . '</div>';
    return;
}
?>
<form method="post" id="scoreform">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="save_scores">
  <input type="hidden" name="term" value="<?= $term ?>"><input type="hidden" name="payload" id="payload">
  <div class="table-wrap"><table class="gridtable">
    <tr><th class="sticky-col">Mag-aaral</th>
      <?php foreach ($items as $it): ?><th class="ctr"><?= h($it['title']) ?><div class="muted small"><?= h(strtoupper($it['component'])) ?> · /<?= h(rtrim(rtrim($it['max_score'], '0'), '.')) ?></div></th><?php endforeach; ?></tr>
    <?php foreach ($learners as $l): ?>
      <tr><td class="sticky-col"><?= h($l['last_name'] . ', ' . $l['first_name']) ?></td>
        <?php foreach ($items as $it): $v = $scores[$it['id']][$l['id']] ?? ''; ?>
          <td><input type="number" step="any" min="0" max="<?= h($it['max_score']) ?>" inputmode="decimal" data-k="<?= (int)$it['id'] ?>:<?= (int)$l['id'] ?>"
                     value="<?= h($v === '' ? '' : rtrim(rtrim($v, '0'), '.')) ?>" aria-label="<?= h($it['title'] . ' - ' . $l['last_name']) ?>"></td>
        <?php endforeach; ?></tr>
    <?php endforeach; ?>
  </table></div>
  <p style="margin-top:.8rem" class="actions"><button class="btn btn-gold">I-save ang mga iskor</button><span class="muted small">Blangko = wala pang iskor (hindi zero).</span></p>
</form>
<script>
(function () {
  var form = document.getElementById('scoreform'), changed = {};
  form.addEventListener('input', function (e) { if (e.target.dataset.k) { changed[e.target.dataset.k] = e.target.value; } });
  form.addEventListener('submit', function () { document.getElementById('payload').value = JSON.stringify(changed); changed = {}; });
  window.addEventListener('beforeunload', function (e) { if (Object.keys(changed).length) { e.preventDefault(); e.returnValue = ''; } });
})();
</script>
