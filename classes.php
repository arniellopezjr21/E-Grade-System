<?php
/** Mga Klase: listahan ng subject class ng teacher (lahat para sa SuperAdmin) at paggawa ng bago. */
require __DIR__ . '/inc/bootstrap.php';
$u = require_login();

$errors = [];
$form = null;
$teachers = is_admin($u)
    ? q("SELECT u.id, u.full_name, s.name AS school_name FROM users u JOIN schools s ON s.id = u.school_id WHERE u.active = 1 AND u.role <> 'superadmin' ORDER BY s.name, u.full_name")->fetchAll()
    : [];

if (is_post()) {
    require_post_csrf();
    $teacherId = is_admin($u) ? (int)($_POST['teacher_id'] ?? 0) : (int)$u['id'];
    $t = q('SELECT u.id, u.school_id, s.level FROM users u JOIN schools s ON s.id = u.school_id WHERE u.id = ? AND u.active = 1', [$teacherId])->fetch();
    $form = ['teacher_id' => $teacherId, 'subject' => post_str('subject', 120), 'school_year' => post_str('school_year', 9),
        'grade_level' => post_str('grade_level', 20), 'section_label' => post_str('section_label', 60), 'semester' => post_str('semester')];
    if (!$t) { $errors['teacher_id'] = 'Pumili ng teacher na may paaralan.'; }
    if ($form['subject'] === '') { $errors['subject'] = 'Ilagay ang subject.'; }
    if (!valid_sy($form['school_year'])) { $errors['school_year'] = 'Ganito ang anyo: 2026-2027.'; }
    if ($t && $t['level'] === 'k12' && !isset(grade_levels()[$form['grade_level']])) { $errors['grade_level'] = 'Pumili ng grade level.'; }
    if (!in_array($form['semester'], ['', '1', '2'], true)) { $errors['semester'] = 'Pumili ng 1 o 2, o iwanang blangko.'; }
    if (!$errors) {
        q('INSERT INTO classes (school_id, teacher_id, school_year, subject, grade_level, section_label, semester) VALUES (?,?,?,?,?,?,?)',
            [$t['school_id'], $teacherId, $form['school_year'], $form['subject'], $form['grade_level'], $form['section_label'], $form['semester'] === '' ? null : (int)$form['semester']]);
        flash('Nagawa ang klase. Idagdag na ang mga mag-aaral.');
        redirect('class.php?id=' . (int)db()->lastInsertId());
    }
}

page_header('Mga Klase');
if ($form !== null || isset($_GET['add'])) {
    if (!is_admin($u) && !$u['school_id']) { abort(403, 'Wala kang nakatalagang paaralan.'); }
    $mySy = $u['school_id'] ? (string)q('SELECT current_sy FROM schools WHERE id = ?', [$u['school_id']])->fetchColumn() : default_sy();
    $form = $form ?? ['teacher_id' => 0, 'subject' => '', 'school_year' => $mySy ?: default_sy(), 'grade_level' => '', 'section_label' => '', 'semester' => ''];
    $k12 = is_admin($u) || $u['school_level'] === 'k12';
    echo '<h1>Magdagdag ng Klase</h1>';
    ?>
    <form method="post" class="card" novalidate>
      <?= csrf_field() ?>
      <?php if (is_admin($u)): ?>
        <label>Teacher<select name="teacher_id"><option value=""></option><?php foreach ($teachers as $t) { echo '<option value="' . (int)$t['id'] . '"' . selected($t['id'], $form['teacher_id']) . '>' . h($t['full_name'] . ' — ' . $t['school_name']) . '</option>'; } ?></select><?= field_error($errors, 'teacher_id') ?></label>
      <?php endif; ?>
      <div class="row" style="margin-top:.6rem">
        <label style="flex:2 1 220px">Subject<input type="text" name="subject" value="<?= h($form['subject']) ?>" placeholder="hal. Mathematics 7"><?= field_error($errors, 'subject') ?></label>
        <label>School year<input type="text" name="school_year" value="<?= h($form['school_year']) ?>"><?= field_error($errors, 'school_year') ?></label>
      </div>
      <div class="row" style="margin-top:.6rem">
        <?php if ($k12 && !is_admin($u)): ?>
          <label>Grade level<select name="grade_level"><?= options(grade_levels(), $form['grade_level'], true) ?></select><?= field_error($errors, 'grade_level') ?></label>
        <?php else: ?>
          <label>Grade / Year level<input type="text" name="grade_level" value="<?= h($form['grade_level']) ?>" placeholder="K-12: K, 1 ... 12 · College: hal. BSEd 1"><?= field_error($errors, 'grade_level') ?></label>
        <?php endif; ?>
        <label>Section<input type="text" name="section_label" value="<?= h($form['section_label']) ?>"></label>
        <label>Semester (College/SHS)<select name="semester"><?= options(['1' => '1st Semester', '2' => '2nd Semester'], $form['semester'], true) ?></select><?= field_error($errors, 'semester') ?></label>
      </div>
      <p style="margin-top:1rem" class="actions"><button class="btn btn-gold">I-save</button><a class="btn btn-light" href="classes.php">Kanselahin</a></p>
    </form>
    <?php
} else {
    $sql = 'SELECT c.*, s.name AS school_name, t.full_name AS teacher_name, se.name AS section_name,
                   (SELECT COUNT(*) FROM learners l WHERE l.class_id = c.id) AS learner_count
            FROM classes c JOIN schools s ON s.id = c.school_id JOIN users t ON t.id = c.teacher_id
            LEFT JOIN sections se ON se.id = c.section_id';
    $rows = is_admin($u) ? q($sql . ' ORDER BY c.school_year DESC, s.name, c.subject')->fetchAll()
        : q($sql . ' WHERE c.teacher_id = ? ORDER BY c.school_year DESC, c.subject', [$u['id']])->fetchAll();
    echo '<div class="head-row"><h1>Mga Klase</h1><a class="btn btn-gold" href="classes.php?add=1">Magdagdag</a></div>';
    echo '<div class="table-wrap"><table><tr><th>Subject</th><th>Grade at Section</th><th>School year</th>' . (is_admin($u) ? '<th>Teacher</th>' : '') . '<th class="num">Mga Mag-aaral</th><th></th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td><a href="class.php?id=' . (int)$r['id'] . '"><strong>' . h($r['subject']) . '</strong></a>' . ($r['learning_area'] !== '' ? '<div class="muted small">' . h($r['learning_area']) . '</div>' : '') . '</td>';
        echo '<td>' . h(trim(grade_label($r['grade_level']) . ' ' . ($r['section_name'] ?? $r['section_label']))) . ($r['section_id'] ? ' <span class="tag tag-gold">naka-link</span>' : '') . '</td>';
        echo '<td>' . h($r['school_year']) . ($r['semester'] ? ' · Sem ' . (int)$r['semester'] : '') . '</td>';
        if (is_admin($u)) { echo '<td>' . h($r['teacher_name']) . '<div class="muted small">' . h($r['school_name']) . '</div></td>'; }
        echo '<td class="num">' . (int)$r['learner_count'] . '</td><td><a class="btn btn-light btn-sm" href="class.php?id=' . (int)$r['id'] . '">Buksan</a></td></tr>';
    }
    if (!$rows) { echo '<tr><td colspan="6" class="empty">Wala pang klase. Pindutin ang "Magdagdag".</td></tr>'; }
    echo '</table></div>';
}
page_footer();
