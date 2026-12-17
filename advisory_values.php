<?php
/** Aking Advisory: Core Values (observed values) kada term para sa SF9. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
$section = require_section((int)($_GET['section'] ?? $_POST['section'] ?? 0));
$sid = (int)$section['id'];
$cfg = sf_config();
$term = (int)($_GET['term'] ?? $_POST['term'] ?? 1);
if (!isset($cfg['terms'][$term])) { $term = 1; }
$behaviors = [];
foreach ($cfg['core_values'] as $core => $list) { foreach ($list as $k => $text) { $behaviors[$k] = [$core, $text]; } }
$learners = array_values(array_filter(section_learners($sid), fn($l) => !enrol_exited($l)));

if (is_post()) {
    require_post_csrf();
    $ids = array_flip(array_column($learners, 'id'));
    db()->beginTransaction();
    $n = 0;
    foreach ((array)($_POST['v'] ?? []) as $id => $marks) {
        if (!isset($ids[(int)$id]) || !is_array($marks)) { continue; }
        foreach ($marks as $b => $mark) {
            if (!isset($behaviors[$b])) { continue; }
            if ($mark === '') {
                q('DELETE FROM sf9_values WHERE section_id = ? AND student_id = ? AND term = ? AND behavior = ?', [$sid, (int)$id, $term, $b]);
            } elseif (isset($cfg['value_marks'][$mark])) {
                q('INSERT INTO sf9_values (section_id, student_id, term, behavior, mark) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE mark = VALUES(mark)', [$sid, (int)$id, $term, $b, $mark]);
                $n++;
            }
        }
    }
    db()->commit();
    flash('Na-save ang ' . $n . ' na marka para sa ' . $cfg['terms'][$term] . '.');
    redirect('advisory_values.php?section=' . $sid . '&term=' . $term);
}
$vals = [];
foreach (q('SELECT student_id, behavior, mark FROM sf9_values WHERE section_id = ? AND term = ?', [$sid, $term]) as $v) { $vals[(int)$v['student_id']][$v['behavior']] = $v['mark']; }
$markOpts = array_combine(array_keys($cfg['value_marks']), array_keys($cfg['value_marks']));

page_header('Core Values · ' . section_title($section), ['wide' => true]);
advisory_nav($section, 'advisory_values.php');
$termTabs = [];
foreach ($cfg['terms'] as $t => $label) { $termTabs['advisory_values.php?section=' . $sid . '&term=' . $t] = $label; }
tabs($termTabs, 'advisory_values.php?section=' . $sid . '&term=' . $term);
?>
<p class="muted small"><?php foreach ($cfg['value_marks'] as $k => $label) { echo '<strong>' . h($k) . '</strong> = ' . h($label) . ' · '; } ?>Blangko = wala pang marka.</p>
<form method="post" id="valform">
  <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="term" value="<?= $term ?>">
  <p class="actions"><button type="button" class="btn btn-light" id="fillao">Gawing AO ang lahat ng blangko</button><a class="btn btn-light" href="sf9.php?section=<?= $sid ?>">Tingnan ang SF9</a></p>
  <div class="table-wrap"><table class="gridtable">
    <tr><th class="sticky-col" rowspan="2">Mag-aaral</th><?php foreach ($cfg['core_values'] as $core => $list) { echo '<th class="ctr" colspan="' . count($list) . '">' . h($core) . '</th>'; } ?></tr>
    <tr><?php foreach ($behaviors as $k => [$core, $text]) { echo '<th class="ctr" title="' . h($text) . '"><abbr title="' . h($text) . '">' . h(strtoupper($k)) . '</abbr></th>'; } ?></tr>
    <?php foreach ($learners as $l): $id = (int)$l['id']; ?>
      <tr><td class="sticky-col"><?= h($l['last_name'] . ', ' . $l['first_name']) ?></td>
        <?php foreach ($behaviors as $k => $x): ?><td><select name="v[<?= $id ?>][<?= $k ?>]" style="min-height:32px;padding:.15rem;width:4.2rem" aria-label="<?= h($l['last_name'] . ': ' . $x[1]) ?>"><?= options($markOpts, $vals[$id][$k] ?? '', true) ?></select></td><?php endforeach; ?></tr>
    <?php endforeach; ?>
    <?php if (!$learners): ?><tr><td colspan="8" class="empty">Wala pang mag-aaral sa section na ito.</td></tr><?php endif; ?>
  </table></div>
  <p style="margin-top:.8rem"><button class="btn btn-gold">I-save</button></p>
</form>
<div class="card" style="margin-top:1rem"><h2>Mga behavior statement</h2>
  <?php foreach ($behaviors as $k => [$core, $text]) { echo '<p class="small" style="margin:0 0 .2rem"><strong>' . h(strtoupper($k)) . '</strong> (' . h($core) . '): ' . h($text) . '</p>'; } ?></div>
<script>
document.getElementById('fillao').addEventListener('click', function () {
  document.querySelectorAll('#valform select').forEach(function (s) { if (!s.value) { s.value = 'AO'; } });
});
</script>
<?php page_footer();
