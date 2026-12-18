<?php
/** Mga Section (SuperAdmin; School Head para sa sariling paaralan): paggawa ng section at pagtatalaga ng adviser. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
$u = require_login();
if (!is_admin($u) && !(is_school_head($u) && user_has_k12($u))) {
    abort(403, 'Para lang ito sa SuperAdmin at School Head.');
}
$schools = schools_for_user($u, 'k12');
$schoolOpts = array_column($schools, 'name', 'id');
$errors = [];
$form = null;
$editId = (int)($_GET['edit'] ?? 0);

$loadOwned = function (int $id) use ($schoolOpts): array {
    $s = q('SELECT * FROM sections WHERE id = ?', [$id])->fetch();
    if (!$s) { abort(404, 'Walang ganitong section.'); }
    if (!isset($schoolOpts[$s['school_id']])) { abort(403, 'Hindi sa paaralan mo ang section na ito.'); }
    return $s;
};

if (is_post()) {
    require_post_csrf();
    $editId = (int)($_POST['id'] ?? 0);
    if ($editId) { $loadOwned($editId); }
    if (post_str('action') === 'delete') {
        require __DIR__ . '/inc/trash.php';
        trash_section(load_section($editId));   // kasama ang mga learner, attendance at iba pa; puwedeng ibalik mula sa Recycle Bin
        flash('Binura ang section. Nasa Recycle Bin ito kung kailangang ibalik.');
        redirect('sections.php');
    }
    $form = ['school_id' => (int)($_POST['school_id'] ?? 0), 'school_year' => post_str('school_year', 9), 'grade_level' => post_str('grade_level', 4),
        'name' => post_str('name', 60), 'adviser_id' => (int)($_POST['adviser_id'] ?? 0), 'track' => post_str('track', 80),
        'strand' => post_str('strand', 80), 'curriculum' => post_str('curriculum', 80)];
    if (!isset($schoolOpts[$form['school_id']])) { $errors['school_id'] = 'Pumili ng K-12 na paaralan.'; }
    if (!valid_sy($form['school_year'])) { $errors['school_year'] = 'Ganito ang anyo: 2026-2027.'; }
    if (!isset(grade_levels()[$form['grade_level']])) { $errors['grade_level'] = 'Pumili ng grade level.'; }
    if ($form['name'] === '') { $errors['name'] = 'Ilagay ang pangalan ng section.'; }
    if ($form['adviser_id'] && !q("SELECT 1 FROM users WHERE id = ? AND school_id = ? AND active = 1 AND role <> 'superadmin'", [$form['adviser_id'], $form['school_id']])->fetch()) {
        $errors['adviser_id'] = 'Dapat aktibong teacher ng paaralang ito ang adviser.';
    }
    if (!$errors && q('SELECT 1 FROM sections WHERE school_id = ? AND school_year = ? AND grade_level = ? AND name = ? AND id <> ?',
            [$form['school_id'], $form['school_year'], $form['grade_level'], $form['name'], $editId])->fetch()) {
        $errors['name'] = 'May ganito nang section sa grade level at school year na ito.';
    }
    if (!$errors) {
        $vals = [$form['school_id'], $form['school_year'], $form['grade_level'], $form['name'], $form['adviser_id'] ?: null, $form['track'], $form['strand'], $form['curriculum']];
        if ($editId) {
            q('UPDATE sections SET school_id=?, school_year=?, grade_level=?, name=?, adviser_id=?, track=?, strand=?, curriculum=? WHERE id=?', [...$vals, $editId]);
        } else {
            q('INSERT INTO sections (school_id, school_year, grade_level, name, adviser_id, track, strand, curriculum) VALUES (?,?,?,?,?,?,?,?)', $vals);
        }
        flash('Na-save ang section.');
        redirect('sections.php');
    }
}
if ($form === null && $editId) {
    $form = $loadOwned($editId);
}
if ($form === null && isset($_GET['add'])) {
    $first = $schools[0] ?? null;
    $form = ['school_id' => count($schools) === 1 ? (int)$first['id'] : 0, 'school_year' => $first['current_sy'] ?? default_sy(), 'grade_level' => '',
        'name' => '', 'adviser_id' => 0, 'track' => '', 'strand' => '', 'curriculum' => ''];
}

page_header('Mga Section');
if ($form !== null) {
    $ids = array_keys($schoolOpts);
    $teachers = $ids ? q("SELECT u.id, u.full_name, u.school_id FROM users u WHERE u.active = 1 AND u.role <> 'superadmin' AND u.school_id IN (" . in_marks($ids) . ') ORDER BY u.full_name', $ids)->fetchAll() : [];
    echo '<h1>' . ($editId ? 'I-edit ang Section' : 'Magdagdag ng Section') . '</h1>';
    ?>
    <form method="post" class="card" novalidate>
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$editId ?>">
      <div class="row">
        <label style="flex:2 1 240px">Paaralan<select name="school_id"><?= options($schoolOpts, $form['school_id'], count($schoolOpts) !== 1) ?></select><?= field_error($errors, 'school_id') ?></label>
        <label>School year<input type="text" name="school_year" value="<?= h($form['school_year']) ?>"><?= field_error($errors, 'school_year') ?></label>
      </div>
      <div class="row" style="margin-top:.6rem">
        <label>Grade level<select name="grade_level"><?= options(grade_levels(), $form['grade_level'], true) ?></select><?= field_error($errors, 'grade_level') ?></label>
        <label>Pangalan ng section<input type="text" name="name" value="<?= h($form['name']) ?>" placeholder="hal. Sampaguita"><?= field_error($errors, 'name') ?></label>
        <label style="flex:2 1 240px">Adviser<select name="adviser_id"><option value="0">— Wala pa —</option>
          <?php foreach ($teachers as $t) { echo '<option value="' . (int)$t['id'] . '"' . selected($t['id'], $form['adviser_id']) . '>' . h($t['full_name'] . (count($schoolOpts) > 1 ? ' — ' . $schoolOpts[$t['school_id']] : '')) . '</option>'; } ?>
        </select><?= field_error($errors, 'adviser_id') ?></label>
      </div>
      <div class="row" style="margin-top:.6rem">
        <label>Track (SHS)<input type="text" name="track" value="<?= h($form['track']) ?>" placeholder="hal. Academic"></label>
        <label>Strand (SHS)<input type="text" name="strand" value="<?= h($form['strand']) ?>" placeholder="hal. STEM"></label>
        <label>Curriculum<input type="text" name="curriculum" value="<?= h($form['curriculum']) ?>" placeholder="hal. MATATAG"></label>
      </div>
      <p style="margin-top:1rem" class="actions"><button class="btn btn-gold">I-save</button><a class="btn btn-light" href="sections.php">Kanselahin</a></p>
    </form>
    <?php
} else {
    $rows = sections_for_user($u);
    echo '<div class="head-row"><h1>Mga Section</h1><a class="btn btn-gold" href="sections.php?add=1">Magdagdag</a></div>';
    if (!$schools) { echo '<div class="flash flash-warn">Wala pang K-12 na paaralan. Magdagdag muna sa "Mga Paaralan".</div>'; }
    echo '<div class="table-wrap"><table><tr><th>Section</th><th>School year</th>' . (is_admin($u) ? '<th>Paaralan</th>' : '') . '<th>Adviser</th><th class="num">Mga Mag-aaral</th><th></th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td><a href="advisory_students.php?section=' . (int)$r['id'] . '"><strong>' . h(section_title($r)) . '</strong></a>' . ($r['strand'] !== '' ? '<div class="muted small">' . h(trim($r['track'] . ' · ' . $r['strand'], ' ·')) . '</div>' : '') . '</td><td>' . h($r['school_year']) . '</td>';
        if (is_admin($u)) { echo '<td>' . h($r['school_name']) . '</td>'; }
        echo '<td>' . ($r['adviser_name'] ? h($r['adviser_name']) : '<span class="tag tag-err">Wala pang adviser</span>') . '</td><td class="num">' . (int)$r['learner_count'] . '</td><td class="actions"><a class="btn btn-light btn-sm" href="sections.php?edit=' . (int)$r['id'] . '">I-edit</a>';
        if ((int)$r['learner_count'] === 0) {
            echo '<form method="post" class="inline" data-confirm="Burahin ang section na ' . h(section_title($r)) . '? Mapupunta ito sa Recycle Bin kasama ang mga learner at attendance nito.">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$r['id'] . '"><input type="hidden" name="action" value="delete"><button class="btn btn-danger btn-sm">Burahin</button></form>';
        }
        echo '</td></tr>';
    }
    if (!$rows) { echo '<tr><td colspan="6" class="empty">Wala pang section. Pindutin ang "Magdagdag".</td></tr>'; }
    echo '</table></div>';
}
page_footer();
