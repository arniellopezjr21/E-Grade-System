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
<form method="post" id="valform">
  <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="term" value="<?= $term ?>">
  <p class="actions"><button type="button" class="btn btn-light" id="fillao">Gawing AO ang lahat ng blangko</button><a class="btn btn-light" href="sf9.php?section=<?= $sid ?>">Tingnan ang SF9</a></p>
  <div class="sheet entry">
  <?php sf_title_block("School Form 9 (SF9) Learner's Progress Report Card", "REPORT ON LEARNER'S OBSERVED VALUES", sf_header_pairs($section, $section, ['Term' => $cfg['terms'][$term]])); ?>
  <div class="sfgrid"><table class="sf">
    <thead><tr><th rowspan="2">No.</th><th rowspan="2">LEARNER'S NAME<br>(Last Name, First Name, Middle Name)</th><?php foreach ($cfg['core_values'] as $core => $list) { echo '<th colspan="' . count($list) . '">' . h($core) . '</th>'; } ?></tr>
    <tr><?php foreach ($behaviors as $k => [$core, $text]) { echo '<th style="font-weight:400;min-width:5.5rem;max-width:9rem;font-size:6.5pt">' . h($text) . '</th>'; } ?></tr></thead>
    <?php foreach ($learners as $i => $l): $id = (int)$l['id']; ?>
      <tr><td class="c"><?= $i + 1 ?></td><td class="name"><?= h(person_name($l)) ?></td>
        <?php foreach ($behaviors as $k => $x): ?><td class="in"><select name="v[<?= $id ?>][<?= $k ?>]" style="text-align:center" aria-label="<?= h($l['last_name'] . ': ' . $x[1]) ?>"><?= options($markOpts, $vals[$id][$k] ?? '', true) ?></select></td><?php endforeach; ?></tr>
    <?php endforeach; ?>
    <?php if (!$learners): ?><tr><td colspan="<?= count($behaviors) + 2 ?>" class="empty">Wala pang mag-aaral sa section na ito.</td></tr><?php endif; ?>
  </table></div>
  <div class="legend"><b>Marking:</b> <?php foreach ($cfg['value_marks'] as $k => $label) { echo '<b>' . h($k) . '</b> - ' . h($label) . ' &nbsp; '; } ?></div>
  </div>
  <p style="margin-top:.8rem"><button class="btn btn-gold">I-save</button></p>
</form>
<script>
document.getElementById('fillao').addEventListener('click', function () {
  document.querySelectorAll('#valform select').forEach(function (s) { if (!s.value) { s.value = 'AO'; } });
});
</script>
<?php page_footer();
