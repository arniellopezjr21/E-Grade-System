<?php
/** Tab: Mga Marka. Kinukuwenta ng compute_learner() mula sa mga gawain at iskor. */
$items = q('SELECT id, term, component, max_score FROM items WHERE class_id = ?', [$cid])->fetchAll();
$learners = q("SELECT * FROM learners WHERE class_id = ? ORDER BY sex = 'F', last_name, first_name", [$cid])->fetchAll();
$scores = [];
foreach (q('SELECT s.item_id, s.learner_id, s.score FROM scores s JOIN items i ON i.id = s.item_id WHERE i.class_id = ?', [$cid]) as $s) {
    $scores[$s['learner_id']][$s['item_id']] = $s['score'];
}
?>
<p class="muted small">Bigat: <?php foreach ($set['components'] as $k => $label) { echo h($label) . ' ' . h($set['weights'][$k]) . '% · '; } ?>
  Pasado: <?= (int)$set['passing'] ?> · <?= $set['transmute'] ? 'May transmutation' : 'Walang transmutation' ?>.
  Lumalabas lang ang Final Grade kapag kumpleto ang lahat ng term.</p>
<div class="table-wrap"><table>
  <tr><th>#</th><th>Mag-aaral</th><?php foreach ($set['terms'] as $label): ?><th class="ctr"><?= h($label) ?></th><?php endforeach; ?><th class="ctr">Final Grade</th><th>Remarks</th></tr>
  <?php foreach ($learners as $i => $l):
      $g = compute_learner($class['school_level'], $items, $scores[$l['id']] ?? [], $set); ?>
    <tr><td><?= $i + 1 ?></td><td><?= h(person_name($l)) ?></td>
      <?php foreach ($g['terms'] as $tg): ?><td class="ctr"><?= $tg === null ? '' : (int)$tg ?></td><?php endforeach; ?>
      <td class="ctr"><strong><?= $g['final'] === null ? '' : (int)$g['final'] ?></strong></td>
      <td><?php if ($g['final'] !== null): ?><span class="tag <?= $g['remarks'] === 'Passed' ? 'tag-ok' : 'tag-err' ?>"><?= h($g['remarks']) ?></span>
        <?= $isK12 ? '<span class="muted small">' . h(sf_descriptor($g['final'])) . '</span>' : '' ?><?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$learners): ?><tr><td colspan="<?= 4 + count($set['terms']) ?>" class="empty">Wala pang mag-aaral.</td></tr><?php endif; ?>
</table></div>
