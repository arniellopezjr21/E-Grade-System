<?php
/** Aking Advisory: mga section na hawak ng user (adviser), o lahat ng section ng paaralan (School Head, SuperAdmin). */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
$u = require_login();
if (!user_has_k12($u)) {
    abort(403, 'Para lang sa mga K-12 na paaralan ang Advisory.');
}
$canManage = is_admin($u) || is_school_head($u);
$isK12Teacher = !$canManage && ($u['school_level'] ?? '') === 'k12' && $u['school_id'];
$schools = schools_for_user($u, 'k12');
$schoolOpts = array_column($schools, 'name', 'id');
$errors = [];
$form = null;

if (is_post() && post_str('action') === 'save_section') {
    require_post_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $old = $id ? require_section($id) : null;   // admin, head, o adviser/gumawa ng section lang
    $form = ['id' => $id, 'school_id' => $canManage ? (int)($_POST['school_id'] ?? 0) : (int)$u['school_id'], 'school_year' => post_str('school_year', 9),
        'grade_level' => post_str('grade_level', 4), 'name' => post_str('name', 60), 'adviser_id' => (int)($_POST['adviser_id'] ?? 0), 'role' => post_str('role') === 'subject' ? 'subject' : 'adviser'];
    if (!$canManage && !$isK12Teacher) { abort(403, 'Wala kang pahintulot gumawa ng section.'); }
    if ($old && !$canManage) { $form['school_id'] = (int)$old['school_id']; }
    if (!isset($schoolOpts[$form['school_id']])) { $errors['school_id'] = 'Pumili ng K-12 na paaralan.'; }
    if (!valid_sy($form['school_year'])) { $errors['school_year'] = 'Ganito ang anyo: 2026-2027.'; }
    if (!isset(grade_levels()[$form['grade_level']])) { $errors['grade_level'] = 'Pumili ng grade level.'; }
    if ($form['name'] === '') { $errors['name'] = 'Ilagay ang pangalan ng section.'; }
    if ($canManage) {
        if ($form['adviser_id'] && !q("SELECT 1 FROM users WHERE id = ? AND school_id = ? AND active = 1 AND role <> 'superadmin'", [$form['adviser_id'], $form['school_id']])->fetch()) {
            $errors['adviser_id'] = 'Dapat aktibong teacher ng paaralang ito ang adviser.';
        }
        $adviser = $form['adviser_id'] ?: null;
    } else {
        // Teacher: siya ang adviser, o subject teacher lang (walang adviser hangga't hindi itinatalaga ng School Head)
        $adviser = $old ? ($old['adviser_id'] ? (int)$old['adviser_id'] : null) : ($form['role'] === 'adviser' ? (int)$u['id'] : null);
    }
    if (!$errors && q('SELECT 1 FROM sections WHERE school_id = ? AND school_year = ? AND grade_level = ? AND name = ? AND id <> ?',
            [$form['school_id'], $form['school_year'], $form['grade_level'], $form['name'], $id])->fetch()) {
        $errors['name'] = 'May ganito nang section sa grade level at school year na ito.';
    }
    if (!$errors) {
        if ($id) {
            q('UPDATE sections SET school_id = ?, school_year = ?, grade_level = ?, name = ?, adviser_id = ? WHERE id = ?', [$form['school_id'], $form['school_year'], $form['grade_level'], $form['name'], $adviser, $id]);
            q('UPDATE classes SET grade_level = ?, section_label = ? WHERE section_id = ?', [$form['grade_level'], $form['name'], $id]);
            flash('Na-save ang section.');
            redirect('advisory.php?list=1');
        }
        q('INSERT INTO sections (school_id, school_year, grade_level, name, adviser_id, created_by) VALUES (?,?,?,?,?,?)', [$form['school_id'], $form['school_year'], $form['grade_level'], $form['name'], $adviser, $u['id']]);
        $newId = (int)db()->lastInsertId();
        flash('Nagawa ang section. Sunod: idagdag ang mga learner, tapos ang mga subject.');
        redirect('advisory_students.php?section=' . $newId);
    }
}

$rows = sections_for_user($u);
if (count($rows) === 1 && !$canManage && !isset($_GET['list']) && $form === null) {
    redirect('advisory_students.php?section=' . (int)$rows[0]['id']);
}
$title = $canManage ? 'Mga Advisory' : 'Aking Advisory';
page_header($title);
$canCreate = $canManage || $isK12Teacher;
$newBtn = fn(string $cls) => '<button type="button" class="btn ' . $cls . '" data-modal="secmodal" data-sec="">' . icon('plus') . 'Bagong Section</button>';
$tot = array_sum(array_map(fn($r) => (int)$r['learner_count'], $rows));
hero('School Year ' . ($rows[0]['school_year'] ?? default_sy()), $title, $canManage ? 'Lahat ng section ng paaralan. Buksan ang isang section para sa mga learner, subject at class record.' : 'Mga section na hawak mo. Buksan ang isa para sa mga learner, subject at class record.',
    $canCreate ? $newBtn('btn-hero') : '',
    [['Mga section', count($rows), 'slate'], ['Mga mag-aaral', $tot, 'green']], true);
if (!$rows) {
    empty_state('users', 'Wala pang section', $canCreate ? 'Gumawa muna ng section, saka idagdag ang mga learner at subject.' : 'Wala ka pang advisory section. Ang SuperAdmin o School Head ang nagtatalaga ng adviser.', $canCreate ? $newBtn('') : '');
} else {
    // Kabuuang % ng iskor na naipasok ng mga subject ng bawat section (pinagsama-sama, walang query kada section)
    require_once __DIR__ . '/inc/class_lib.php';
    $secIds = array_map(fn($r) => (int)$r['id'], $rows);
    $secCls = q('SELECT id, section_id FROM classes WHERE section_id IN (' . in_marks($secIds) . ')', $secIds)->fetchAll(PDO::FETCH_KEY_PAIR);
    $clsProg = class_progress(array_keys($secCls));
    $secProg = [];
    foreach ($secCls as $cid => $sid) {
        $secProg[$sid] = $secProg[$sid] ?? ['n' => 0, 'filled' => 0, 'cells' => 0];
        $secProg[$sid]['n']++; $secProg[$sid]['filled'] += $clsProg[$cid]['filled']; $secProg[$sid]['cells'] += $clsProg[$cid]['cells'];
    }
    echo '<div class="grid">';
    foreach ($rows as $r) {
        $id = (int)$r['id'];
        $sp = $secProg[$id] ?? ['n' => 0, 'filled' => 0, 'cells' => 0];
        $pct = $sp['cells'] > 0 ? (int)floor($sp['filled'] / $sp['cells'] * 100) : 0;
        $data = h(json_encode(['id' => $id, 'school_id' => (int)$r['school_id'], 'school_year' => $r['school_year'], 'grade_level' => $r['grade_level'], 'name' => $r['name'], 'adviser_id' => (int)$r['adviser_id']]));
        echo '<div class="card"><h2>' . h(section_title($r)) . '</h2><p class="muted small">SY ' . h($r['school_year']) . (is_admin($u) ? ' · ' . h($r['school_name']) : '')
            . '<br>Adviser: ' . h($r['adviser_name'] ?? 'wala pa') . '</p><p><span class="tag tag-ok">' . (int)$r['learner_count'] . ' na mag-aaral</span> <span class="tag">' . $sp['n'] . ' na subject</span></p>'
            . '<div class="progress-row" title="' . $sp['filled'] . ' sa ' . $sp['cells'] . ' na cell ng iskor">' . progress_bar($pct, 'Iskor na naipasok') . '<b>' . $pct . '%</b></div>'
            . '<p class="muted small" style="margin:.25rem 0 .8rem">' . ($sp['n'] === 0 ? 'Wala pang subject.' : ($sp['cells'] === 0 ? 'Wala pang gawain sa mga subject.' : ($pct >= 100 ? 'Kumpleto ang iskor.' : $sp['filled'] . ' sa ' . $sp['cells'] . ' na iskor ang naipasok'))) . '</p>'
            . '<div class="card-foot"><a class="btn btn-sm" href="advisory_students.php?section=' . $id . '">Buksan ' . icon('arrow') . '</a>'
            . '<a class="btn btn-light btn-sm" href="advisory_subjects.php?section=' . $id . '">Class Record</a>'
            . '<a class="btn btn-light btn-sm" href="school_forms.php?section=' . $id . '">School Forms</a>'
            . '<button type="button" class="btn btn-light btn-sm push" data-modal="secmodal" data-sec="' . $data . '" aria-label="I-edit ang section">' . icon('edit') . '</button></div></div>';
    }
    echo '</div>';
}
if ($canCreate || $rows) {
    $ids = array_keys($schoolOpts);
    $teachers = $canManage && $ids ? q("SELECT u.id, u.full_name, u.school_id FROM users u WHERE u.active = 1 AND u.role <> 'superadmin' AND u.school_id IN (" . in_marks($ids) . ') ORDER BY u.full_name', $ids)->fetchAll() : [];
    $first = $schools[0] ?? null;
    $f = $form ?? ['id' => 0, 'school_id' => count($schools) === 1 ? (int)$first['id'] : 0, 'school_year' => $first['current_sy'] ?? default_sy(), 'grade_level' => '', 'name' => '', 'adviser_id' => 0, 'role' => 'adviser'];
    $prof = [];
    foreach ($schools as $sc) { $prof[(int)$sc['id']] = ['head' => $sc['head_name'], 'region' => $sc['region'], 'division' => $sc['division'], 'sy' => $sc['current_sy']]; }
    ?>
    <dialog class="modal" id="secmodal"<?= $errors ? ' data-open' : '' ?>>
      <div class="modal-head"><h2 id="sec-title"><?= $f['id'] ? 'I-edit ang Section' : 'Bagong Section' ?></h2><button type="button" data-modal-close aria-label="Isara"><?= icon('x') ?></button></div>
      <form method="post" action="advisory.php?list=1" novalidate>
        <div class="modal-body">
          <?= csrf_field() ?><input type="hidden" name="action" value="save_section"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
          <?php if ($canManage && count($schoolOpts) !== 1): ?>
            <label>Paaralan<select name="school_id"><?= options($schoolOpts, $f['school_id'], true) ?></select><?= field_error($errors, 'school_id') ?></label>
          <?php else: ?><input type="hidden" name="school_id" value="<?= (int)$f['school_id'] ?>"><?php endif; ?>
          <label>Section Name<input type="text" name="name" maxlength="60" value="<?= h($f['name']) ?>" placeholder="hal. Sampaguita"><?= field_error($errors, 'name') ?></label>
          <div class="row" style="margin-top:.6rem">
            <label>Grade Level<select name="grade_level"><?= options(grade_levels(), $f['grade_level'], true) ?></select><?= field_error($errors, 'grade_level') ?></label>
            <label>School Year<input type="text" name="school_year" value="<?= h($f['school_year']) ?>" placeholder="2026-2027"><?= field_error($errors, 'school_year') ?></label>
          </div>
          <?php if ($canManage): ?>
            <label style="margin-top:.6rem">Adviser<select name="adviser_id"><option value="0">— Wala pa —</option>
              <?php foreach ($teachers as $t) { echo '<option value="' . (int)$t['id'] . '"' . selected($t['id'], $f['adviser_id']) . '>' . h($t['full_name'] . (count($schoolOpts) > 1 ? ' — ' . $schoolOpts[$t['school_id']] : '')) . '</option>'; } ?>
            </select><?= field_error($errors, 'adviser_id') ?></label>
          <?php else: ?>
            <div id="sec-role" style="margin-top:.6rem"><strong class="small">Tungkulin mo sa section na ito</strong>
              <label class="check"><input type="radio" name="role" value="adviser"<?= $f['role'] === 'adviser' ? ' checked' : '' ?>> Adviser (ikaw ang adviser: <?= h($u['full_name']) ?>)</label>
              <label class="check"><input type="radio" name="role" value="subject"<?= $f['role'] === 'subject' ? ' checked' : '' ?>> Subject Teacher (ang School Head ang magtatalaga ng adviser)</label></div>
          <?php endif; ?>
          <p class="muted small" id="sec-prof" class="subtle-box"></p>
        </div>
        <div class="modal-foot"><button type="button" class="btn btn-light" data-modal-close>Kanselahin</button><button class="btn"><?= icon('check') ?> I-save</button></div>
      </form>
    </dialog>
    <script>
    (function () {
      var d = document.getElementById('secmodal'), f = d.querySelector('form'), prof = <?= json_encode($prof, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
      var blank = <?= json_encode(['id' => 0, 'school_id' => count($schools) === 1 ? (int)$first['id'] : 0, 'school_year' => $first['current_sy'] ?? default_sy(), 'grade_level' => '', 'name' => '', 'adviser_id' => 0]) ?>;
      function showProf() {
        var p = prof[f.school_id.value], el = document.getElementById('sec-prof');
        el.textContent = p ? 'School Head: ' + (p.head || 'wala pa') + ' · Region: ' + (p.region || 'wala pa') + ' · Division: ' + (p.division || 'wala pa') + '. Galing ito sa profile ng paaralan at kusang lumalabas sa mga form.' : 'Pumili ng paaralan para makita ang School Head, Region at Division.';
      }
      document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-sec]'); if (!b) { return; }
        var v = b.dataset.sec ? JSON.parse(b.dataset.sec) : blank;
        f.id.value = v.id; f.name.value = v.name; f.grade_level.value = v.grade_level; f.school_year.value = v.school_year; f.school_id.value = v.school_id;
        if (f.adviser_id) { f.adviser_id.value = v.adviser_id || 0; }
        var r = document.getElementById('sec-role'); if (r) { r.style.display = v.id ? 'none' : ''; }
        document.getElementById('sec-title').textContent = v.id ? 'I-edit ang Section' : 'Bagong Section';
        Array.prototype.forEach.call(d.querySelectorAll('.field-error'), function (x) { x.remove(); });
        showProf();
      });
      if (f.school_id.addEventListener) { f.school_id.addEventListener('change', showProf); }
      showProf();
      if (d.hasAttribute('data-open') && d.showModal) { d.showModal(); }
    })();
    </script>
    <?php
}
page_footer();
