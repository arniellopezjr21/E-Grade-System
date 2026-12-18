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
    require_once __DIR__ . '/inc/class_lib.php';
    $sql = 'SELECT c.*, s.name AS school_name, s.level AS school_level, t.full_name AS teacher_name, se.name AS section_name, se.adviser_id AS sec_adviser, se.created_by AS sec_creator
            FROM classes c JOIN schools s ON s.id = c.school_id JOIN users t ON t.id = c.teacher_id
            LEFT JOIN sections se ON se.id = c.section_id';
    $rows = is_admin($u) ? q($sql . ' ORDER BY c.school_year DESC, s.name, c.subject')->fetchAll()
        : q($sql . ' WHERE c.teacher_id = ? ORDER BY c.school_year DESC, c.subject', [$u['id']])->fetchAll();
    $prog = class_progress(array_column($rows, 'id'));
    $nLearners = 0; $kulang = 0;
    foreach ($rows as $r) { $p = $prog[(int)$r['id']]; $nLearners += $p['learners']; if ($p['pct'] < 100) { $kulang++; } }
    page_hero('Mga Klase', is_admin($u) ? 'Lahat ng subject class sa lahat ng paaralan. Bawat klase ay may sariling class record.' : 'Mga subject class mo. Buksan ang isa para sa mga gawain, iskor at marka.',
        '<a class="btn btn-hero" href="classes.php?add=1">' . icon('plus') . 'Magdagdag ng Klase</a>',
        [stat_card('Mga klase', count($rows), 'slate', 'book'), stat_card('Mga mag-aaral', $nLearners, 'green', 'users'), stat_card('Kulang pa ang iskor', $kulang, $kulang ? 'yellow' : 'green', 'alert', $kulang ? 'May cell na wala pang iskor' : 'Kumpleto lahat')],
        'Class Record');
    if (!$rows) {
        empty_state('book', 'Wala pang klase', 'Gumawa ng klase para sa bawat subject na hawak mo. Sa K-12, mas madali kung gagawin ito sa tab na "Subjects" ng section.',
            '<a class="btn" href="classes.php?add=1">' . icon('plus') . 'Magdagdag ng Klase</a>' . (user_has_k12($u) ? '<a class="btn btn-light" href="advisory.php?list=1">Mga Advisory</a>' : ''));
    } else {
        echo '<div class="grid" id="classgrid">';
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $p = $prog[$id];
            $place = trim(grade_label($r['grade_level']) . ' ' . ($r['section_name'] ?? $r['section_label']));
            $mySection = $r['section_id'] && $r['school_level'] === 'k12' && (is_admin($u) || (int)$r['sec_adviser'] === (int)$u['id'] || (!$r['sec_adviser'] && (int)$r['sec_creator'] === (int)$u['id']));
            echo '<div class="card"><h2><a href="class.php?id=' . $id . '">' . h($r['subject']) . '</a></h2>'
                . '<p class="muted small">' . h($place !== '' ? $place : 'Walang grade/section') . ' · SY ' . h($r['school_year']) . ($r['semester'] ? ' · Sem ' . (int)$r['semester'] : '')
                . '<br>' . icon('user') . ' ' . h($r['subject_teacher'] !== '' ? $r['subject_teacher'] : $r['teacher_name']) . (is_admin($u) ? ' · ' . h($r['school_name']) : '') . '</p>'
                . '<p><span class="tag tag-ok">' . $p['learners'] . ' na mag-aaral</span> ' . ($r['section_id'] ? '<span class="tag tag-gold">naka-link sa section</span> ' : '')
                . (!empty($r['locked']) ? '<span class="tag tag-err">' . icon('lock') . ' Naka-lock</span>' : '') . '</p>'
                . '<div class="progress-row" title="' . $p['filled'] . ' sa ' . $p['cells'] . ' na cell ng iskor">' . progress_bar($p['pct'], 'Iskor na naipasok') . '<b>' . $p['pct'] . '%</b></div>'
                . '<p class="muted small" style="margin:.25rem 0 .8rem">' . ($p['cells'] === 0 ? ($p['learners'] === 0 ? 'Wala pang mag-aaral.' : 'Wala pang gawain.') : ($p['pct'] >= 100 ? 'Kumpleto ang iskor.' : $p['filled'] . ' sa ' . $p['cells'] . ' na iskor ang naipasok')) . '</p>'
                . '<div class="card-foot"><a class="btn btn-sm" href="class.php?id=' . $id . '">Buksan ' . icon('arrow') . '</a>'
                . '<a class="btn btn-light btn-sm" href="class.php?id=' . $id . '&amp;view=scores">Class Record</a>'
                . ($mySection ? '<a class="btn btn-light btn-sm" href="school_forms.php?section=' . (int)$r['section_id'] . '">School Forms</a>' : '') . '</div></div>';
        }
        echo '</div>';
    }
}
page_footer();
