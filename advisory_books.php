<?php
/** Aking Advisory: mga aklat at kung kailan ibinigay at isinauli (para sa SF3). */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
$section = require_section((int)($_GET['section'] ?? $_POST['section'] ?? 0));
$sid = (int)$section['id'];
$schoolId = (int)$section['school_id'];
$codes = sf_config()['book_codes'];
$codeOpts = [];
foreach ($codes as $k => $label) { $codeOpts[$k] = $k . ' - ' . $label; }
$errors = [];
$rowErrors = [];
$loadBook = fn(int $id) => q('SELECT * FROM books WHERE id = ? AND school_id = ? AND grade_level = ?', [$id, $schoolId, $section['grade_level']])->fetch();
$bookId = (int)($_GET['book'] ?? $_POST['book'] ?? 0);
$learners = section_learners($sid);

if (is_post()) {
    require_post_csrf();
    $action = post_str('action');
    if ($action === 'add_book') {
        $title = post_str('title', 150);
        $area = post_str('learning_area', 80);
        if ($title === '') { $errors['title'] = 'Ilagay ang pamagat ng aklat.'; }
        if ($area === '') { $errors['learning_area'] = 'Ilagay ang learning area.'; }
        if (!$errors) {
            q('INSERT INTO books (school_id, grade_level, learning_area, title) VALUES (?,?,?,?)', [$schoolId, $section['grade_level'], $area, $title]);
            flash('Naidagdag ang aklat.');
            redirect('advisory_books.php?section=' . $sid . '&book=' . (int)db()->lastInsertId());
        }
    } elseif ($action === 'delete_book') {
        if ($loadBook($bookId)) {
            q('DELETE FROM books WHERE id = ?', [$bookId]);
            flash('Binura ang aklat at ang talaan nito.');
        }
        redirect('advisory_books.php?section=' . $sid);
    } elseif ($action === 'save' && $loadBook($bookId)) {
        $ids = array_flip(array_column($learners, 'id'));
        $save = [];
        foreach ((array)($_POST['i'] ?? []) as $id => $issued) {
            $id = (int)$id;
            if (!isset($ids[$id])) { continue; }
            $rawI = trim((string)$issued);
            $rawR = trim((string)($_POST['r'][$id] ?? ''));
            $code = (string)($_POST['c'][$id] ?? '');
            $di = valid_date($rawI);
            $dr = valid_date($rawR);
            if (($rawI !== '' && !$di) || ($rawR !== '' && !$dr)) { $rowErrors[$id] = 'Hindi wastong petsa.'; }
            elseif ($dr && !$di) { $rowErrors[$id] = 'May petsa ng pagsauli pero walang petsa ng pagbigay.'; }
            elseif ($dr && $dr < $di) { $rowErrors[$id] = 'Mas maaga ang pagsauli kaysa pagbigay.'; }
            elseif ($code !== '' && !isset($codes[$code])) { $rowErrors[$id] = 'Hindi kilalang code.'; }
            elseif ($code !== '' && $dr) { $rowErrors[$id] = 'Kapag isinauli na, alisin ang code ng nawala/nasira.'; }
            $save[$id] = [$di, $dr, $code];
        }
        if (!$rowErrors) {
            db()->beginTransaction();
            foreach ($save as $id => [$di, $dr, $code]) {
                if (!$di && !$dr && $code === '') {
                    q('DELETE FROM book_issuances WHERE section_id = ? AND book_id = ? AND student_id = ?', [$sid, $bookId, $id]);
                } else {
                    q('INSERT INTO book_issuances (book_id, student_id, section_id, date_issued, date_returned, code) VALUES (?,?,?,?,?,?)
                       ON DUPLICATE KEY UPDATE date_issued = VALUES(date_issued), date_returned = VALUES(date_returned), code = VALUES(code)', [$bookId, $id, $sid, $di, $dr, $code]);
                }
            }
            db()->commit();
            flash('Na-save ang talaan ng aklat.');
            redirect('advisory_books.php?section=' . $sid . '&book=' . $bookId);
        }
    }
}
$books = q('SELECT * FROM books WHERE school_id = ? AND grade_level = ? ORDER BY learning_area, title', [$schoolId, $section['grade_level']])->fetchAll();
if (!$bookId && $books) { $bookId = (int)$books[0]['id']; }
$book = $bookId ? $loadBook($bookId) : null;
$iss = $book ? array_column(q('SELECT * FROM book_issuances WHERE section_id = ? AND book_id = ?', [$sid, $bookId])->fetchAll(), null, 'student_id') : [];

page_header('Mga Aklat · ' . section_title($section), ['wide' => true]);
advisory_nav($section, 'advisory_books.php');
?>
<div class="head-row"><div class="actions">
  <?php foreach ($books as $b) { echo '<a class="btn btn-sm ' . ((int)$b['id'] === $bookId ? '' : 'btn-light') . '" href="advisory_books.php?section=' . $sid . '&book=' . (int)$b['id'] . '">' . h($b['learning_area']) . '</a>'; } ?>
  </div><a class="btn btn-light" href="sf3.php?section=<?= $sid ?>">Tingnan ang SF3</a></div>
<?php if ($book): ?>
<form method="post" novalidate>
  <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="book" value="<?= $bookId ?>"><input type="hidden" name="action" value="save">
  <?php if ($rowErrors): ?><div class="flash flash-err">Walang na-save. Ayusin ang mga hanay na may pulang mensahe.</div><?php endif; ?>
  <p class="actions no-print"><label class="fit">Petsa ng pagbigay para sa lahat ng blangko<input type="date" id="fillall"></label><button type="button" class="btn btn-light" id="fillbtn">Ilagay</button></p>
  <div class="sheet entry">
  <?php sf_title_block('School Form 3 (SF3) Books Issued and Returned', '(This replaces Form 3 & STS Form 5)', sf_header_pairs($section, $section)); ?>
  <div class="sfgrid"><table class="sf">
    <thead><tr><th rowspan="3">NO.</th><th rowspan="3">LEARNER'S NAME<br>(Last Name, First Name, Middle Name)</th><th colspan="2">Subject Area &amp; Title<br><?= h($book['learning_area']) ?><br><span style="font-weight:400"><?= h($book['title']) ?></span></th><th rowspan="3">REMARK/ACTION TAKEN<br><span style="font-weight:400">(code kung nawala/nasira)</span></th></tr>
      <tr><th colspan="2">Date</th></tr><tr><th>Issued</th><th>Returned</th></tr></thead>
    <?php foreach (['M' => 'MALE', 'F' => 'FEMALE'] as $sx => $sxLabel): $n = 0; foreach ($learners as $l): if ($l['sex'] !== $sx) { continue; } $n++; $id = (int)$l['id']; $e = $iss[$id] ?? [];
        $v = ['i' => $_POST['i'][$id] ?? ($e['date_issued'] ?? ''), 'r' => $_POST['r'][$id] ?? ($e['date_returned'] ?? ''), 'c' => $_POST['c'][$id] ?? ($e['code'] ?? '')]; ?>
      <tr><td class="c"><?= $n ?></td><td class="name"><?= h(person_name($l)) ?><?= isset($rowErrors[$id]) ? '<div class="field-error">' . h($rowErrors[$id]) . '</div>' : '' ?></td>
        <td class="in"><input type="date" class="issued" name="i[<?= $id ?>]" value="<?= h($v['i']) ?>" aria-label="Date Issued"></td>
        <td class="in"><input type="date" name="r[<?= $id ?>]" value="<?= h($v['r']) ?>" aria-label="Date Returned"></td>
        <td class="in"><select name="c[<?= $id ?>]" aria-label="Code"><?= options($codeOpts, $v['c'], true) ?></select></td></tr>
    <?php endforeach; ?>
      <tr class="total"><td></td><td colspan="4">TOTAL FOR <?= $sxLabel ?>: <?= $n ?></td></tr>
    <?php endforeach; ?>
  </table></div>
  <div class="legend"><?php foreach ($codes as $k => $label) { echo '<b>' . h($k) . '</b> = ' . h($label) . ' &nbsp; '; } ?></div>
  </div>
  <p style="margin-top:.8rem"><button class="btn btn-gold">I-save</button></p>
</form>
<form method="post" data-confirm="Burahin ang aklat na ito at ang buong talaan nito sa lahat ng section?" style="margin-top:.5rem">
  <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="book" value="<?= $bookId ?>"><input type="hidden" name="action" value="delete_book"><button class="btn btn-danger btn-sm">Burahin ang aklat na ito</button></form>
<script>
document.getElementById('fillbtn').addEventListener('click', function () {
  var d = document.getElementById('fillall').value; if (!d) { return; }
  document.querySelectorAll('input.issued').forEach(function (i) { if (!i.value) { i.value = d; } });
});
</script>
<?php else: ?><div class="card empty">Wala pang aklat para sa <?= h(grade_label($section['grade_level'])) ?>. Magdagdag sa ibaba.</div><?php endif; ?>
<form method="post" class="card" style="margin-top:1rem" novalidate>
  <h2>Magdagdag ng aklat (<?= h(grade_label($section['grade_level'])) ?>)</h2>
  <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="action" value="add_book">
  <div class="row">
    <label>Learning area<input type="text" name="learning_area" list="areas" value="<?= h($_POST['learning_area'] ?? '') ?>"><datalist id="areas"><?php foreach (learning_area_options($section['grade_level']) as $a) { echo '<option value="' . h($a) . '">'; } ?></datalist><?= field_error($errors, 'learning_area') ?></label>
    <label style="flex:2 1 260px">Pamagat<input type="text" name="title" value="<?= h($_POST['title'] ?? '') ?>"><?= field_error($errors, 'title') ?></label>
    <div class="fit"><button class="btn">Magdagdag</button></div>
  </div>
</form>
<?php page_footer();
