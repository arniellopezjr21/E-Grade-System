<?php
/** Mga Paaralan (SuperAdmin): datos ng paaralan, patakaran sa marka, at petsa ng school year. */
require __DIR__ . '/inc/bootstrap.php';
require_admin();
require_once __DIR__ . '/inc/branding.php';
$hasLogos = true;
try { q('SELECT 1 FROM school_logos LIMIT 1'); } catch (Throwable $e) { $hasLogos = false; }

$errors = [];
$editId = (int)($_GET['edit'] ?? 0);
$form = null;

if (is_post()) {
    require_post_csrf();
    $editId = (int)($_POST['id'] ?? 0);
    $form = [
        'name' => post_str('name', 150), 'school_code' => post_str('school_code', 20),
        'level' => post_str('level') === 'college' ? 'college' : 'k12',
        'region' => post_str('region', 60), 'division' => post_str('division', 80), 'district' => post_str('district', 80),
        'address' => post_str('address', 200), 'contact' => post_str('contact', 120), 'motto' => post_str('motto', 200), 'head_name' => post_str('head_name', 150), 'current_sy' => post_str('current_sy', 9),
        'ww' => post_str('ww'), 'pt' => post_str('pt'), 'ex' => post_str('ex'), 'passing' => post_str('passing'),
        'transmute' => isset($_POST['transmute']) ? 1 : 0,
        'start_date' => post_str('start_date'), 'end_date' => post_str('end_date'),
    ];
    if ($form['name'] === '') { $errors['name'] = 'Ilagay ang pangalan ng paaralan.'; }
    if (!valid_sy($form['current_sy'])) { $errors['current_sy'] = 'Ganito ang anyo: 2026-2027.'; }
    foreach (['ww', 'pt', 'ex'] as $c) {
        if (!is_numeric($form[$c]) || $form[$c] < 0 || $form[$c] > 100) { $errors['weights'] = 'Numero mula 0 hanggang 100 ang bawat bigat.'; }
    }
    if (!isset($errors['weights']) && abs($form['ww'] + $form['pt'] + $form['ex'] - 100) > 0.001) {
        $errors['weights'] = 'Dapat 100 ang kabuuan ng tatlong bigat.';
    }
    if (!ctype_digit($form['passing']) || $form['passing'] < 50 || $form['passing'] > 100) { $errors['passing'] = 'Numero mula 50 hanggang 100.'; }
    $start = valid_date($form['start_date']);
    $end = valid_date($form['end_date']);
    if ($form['start_date'] !== '' && !$start) { $errors['start_date'] = 'Hindi wastong petsa.'; }
    if ($form['end_date'] !== '' && !$end) { $errors['end_date'] = 'Hindi wastong petsa.'; }
    if ($start && $end && $end <= $start) { $errors['end_date'] = 'Dapat mas huli ito sa simula ng klase.'; }
    $logo = null;
    if ($hasLogos && isset($_FILES['logo']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $logo = read_logo_upload($_FILES['logo']);
        if (is_string($logo)) { $errors['logo'] = $logo; }
    }
    if (!$errors) {
        $settings = json_encode(['weights' => ['ww' => (float)$form['ww'], 'pt' => (float)$form['pt'], 'ex' => (float)$form['ex']],
            'transmute' => (bool)$form['transmute'], 'passing' => (int)$form['passing']]);
        $vals = [$form['name'], $form['school_code'], $form['level'], $form['region'], $form['division'], $form['district'],
            $form['address'], $form['head_name'], $form['current_sy'], $settings, $form['contact'], $form['motto']];
        if ($editId) {
            q('UPDATE schools SET name=?, school_code=?, level=?, region=?, division=?, district=?, address=?, head_name=?, current_sy=?, settings=?, contact=?, motto=? WHERE id=?', [...$vals, $editId]);
        } else {
            q('INSERT INTO schools (name, school_code, level, region, division, district, address, head_name, current_sy, settings, contact, motto) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', $vals);
            $editId = (int)db()->lastInsertId();
        }
        if ($start && $form['level'] === 'k12') {
            q('INSERT INTO school_years (school_id, school_year, start_date, end_date) VALUES (?,?,?,?)
               ON DUPLICATE KEY UPDATE start_date = VALUES(start_date), end_date = VALUES(end_date)', [$editId, $form['current_sy'], $start, $end]);
        }
        if ($hasLogos && is_array($logo)) {
            q('INSERT INTO school_logos (school_id, mime, data, updated_at) VALUES (?,?,?,NOW()) ON DUPLICATE KEY UPDATE mime = VALUES(mime), data = VALUES(data), updated_at = NOW()', [$editId, $logo[0], $logo[1]]);
        } elseif ($hasLogos && isset($_POST['remove_logo'])) {
            q('DELETE FROM school_logos WHERE school_id = ?', [$editId]);
        }
        flash('Na-save ang paaralan.');
        redirect('schools.php');
    }
}

if ($form === null && $editId) {
    $s = q('SELECT * FROM schools WHERE id = ?', [$editId])->fetch();
    if (!$s) { abort(404, 'Walang ganitong paaralan.'); }
    $set = grading_settings($s['level'], $s['settings']);
    $sy = q('SELECT start_date, end_date FROM school_years WHERE school_id = ? AND school_year = ?', [$editId, $s['current_sy']])->fetch() ?: [];
    $form = $s + ['ww' => $set['weights']['ww'], 'pt' => $set['weights']['pt'], 'ex' => $set['weights']['ex'],
        'passing' => $set['passing'], 'transmute' => $set['transmute'] ? 1 : 0,
        'start_date' => $sy['start_date'] ?? '', 'end_date' => $sy['end_date'] ?? ''];
}
$adding = isset($_GET['add']) || ($form !== null && !$editId);
if ($adding && $form === null) {
    $d = grading_defaults('k12');
    $form = ['name' => '', 'school_code' => '', 'level' => 'k12', 'region' => '', 'division' => '', 'district' => '', 'address' => '', 'contact' => '', 'motto' => '',
        'head_name' => '', 'current_sy' => default_sy(), 'ww' => 40, 'pt' => 40, 'ex' => 20, 'passing' => 75, 'transmute' => 1,
        'start_date' => '', 'end_date' => ''];
    // Kusang punan mula sa huling paaralang nailagay (karaniwang pareho ang region, division at district).
    $last = q('SELECT region, division, district FROM schools ORDER BY id DESC LIMIT 1')->fetch();
    if ($last) { $form = array_merge($form, $last); }
}

page_header('Mga Paaralan');
if ($form !== null) {
    echo '<h1>' . ($editId ? 'I-edit ang Paaralan' : 'Magdagdag ng Paaralan') . '</h1>';
    ?>
    <form method="post" class="card" novalidate enctype="multipart/form-data">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$editId ?>">
      <div class="row">
        <label style="flex:3 1 260px">Pangalan ng paaralan<input type="text" name="name" value="<?= h($form['name']) ?>"><?= field_error($errors, 'name') ?></label>
        <label>School ID (DepEd)<input type="text" name="school_code" value="<?= h($form['school_code']) ?>"></label>
        <label>Antas<select name="level"><?= options(['k12' => 'K-12', 'college' => 'College'], $form['level']) ?></select></label>
      </div>
      <div class="row" style="margin-top:.6rem">
        <?php
        // Mga mungkahi: region at division mula sa listahan ng DepEd; district mula sa mga paaralang nailagay na.
        $phDiv = require __DIR__ . '/inc/ph_divisions.php';
        $regionOpts = ['' => '— Pumili —'] + array_combine(array_keys($phDiv), array_keys($phDiv));
        if ($form['region'] !== '' && !isset($regionOpts[$form['region']])) { $regionOpts[$form['region']] = $form['region']; }
        $knownDistricts = q("SELECT DISTINCT district FROM schools WHERE district <> '' ORDER BY district")->fetchAll(PDO::FETCH_COLUMN);
        ?>
        <label>Region<select name="region" id="f-region"><?= options($regionOpts, $form['region']) ?></select></label>
        <label>Division<input type="text" name="division" id="f-division" list="dl-division" autocomplete="off" placeholder="Mag-type o pumili" value="<?= h($form['division']) ?>"></label>
        <label>District<input type="text" name="district" list="dl-district" autocomplete="off" value="<?= h($form['district']) ?>"></label>
        <datalist id="dl-division"></datalist>
        <datalist id="dl-district"><?php foreach ($knownDistricts as $d) { echo '<option value="' . h($d) . '">'; } ?></datalist>
        <script>
        (function () {
          var map = <?= json_encode($phDiv, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
          var region = document.getElementById('f-region'), division = document.getElementById('f-division'), list = document.getElementById('dl-division');
          function fill() {
            list.textContent = '';
            (region.value && map[region.value] ? [region.value] : Object.keys(map)).forEach(function (r) {
              map[r].forEach(function (d) { var o = document.createElement('option'); o.value = d; if (!region.value) { o.label = d + ' (' + r + ')'; } list.appendChild(o); });
            });
          }
          region.addEventListener('change', function () {
            if (map[region.value] && division.value && map[region.value].indexOf(division.value) < 0) { division.value = ''; }
            fill();
          });
          // Kapag division ang unang pinili at iisa lang ang region nito, kusang pipiliin ang region.
          division.addEventListener('change', function () {
            if (region.value) { return; }
            var hits = Object.keys(map).filter(function (r) { return map[r].indexOf(division.value) >= 0; });
            if (hits.length === 1) { region.value = hits[0]; fill(); }
          });
          fill();
        })();
        </script>
      </div>
      <div class="row" style="margin-top:.6rem">
        <label style="flex:2 1 260px">Address<input type="text" name="address" value="<?= h($form['address']) ?>"></label>
        <?php
        // Mga mungkahi: mga School Head at personnel ng paaralang ito (o lahat ng School Head kapag bagong paaralan).
        $sug = [];
        // Una ang School Head ng paaralang ito, tapos lahat ng iba pang aktibong user (kasama ang SuperAdmin).
        $roleNames = ['superadmin' => 'SuperAdmin', 'school_head' => 'School Head', 'teacher' => 'Teacher'];
        $headRows = q("SELECT u.full_name, u.role, s.name AS school_name FROM users u LEFT JOIN schools s ON s.id = u.school_id WHERE u.active = 1
                       ORDER BY (u.school_id <=> ?) DESC, (u.role = 'school_head') DESC, u.full_name", [$editId ?: null])->fetchAll();
        foreach ($headRows as &$x) { $x['note'] = trim($roleNames[$x['role']] . ' · ' . ($x['school_name'] ?? ''), ' ·'); }
        unset($x);
        foreach ($headRows as $x) { $sug[$x['full_name']] = ['value' => $x['full_name'], 'label' => (string)$x['note']]; }
        if ($editId) {
            foreach (q('SELECT full_name, position FROM personnel WHERE school_id = ? ORDER BY full_name', [$editId])->fetchAll() as $x) {
                $n = name_from_listing($x['full_name']);
                $sug[$n] = $sug[$n] ?? ['value' => $n, 'label' => $x['position']];
            }
        }
        ?>
        <label>School Head (pangalan sa mga form)<input type="text" name="head_name" list="dl-head" autocomplete="off" placeholder="Mag-type o pumili" value="<?= h($form['head_name']) ?>"></label>
        <?= name_datalist('dl-head', array_values($sug)) ?>
      </div>
      <div class="row" style="margin-top:.6rem">
        <label>Contact (telepono o email ng paaralan)<input type="text" name="contact" maxlength="120" value="<?= h($form['contact'] ?? '') ?>"></label>
        <label style="flex:2 1 260px">Motto<input type="text" name="motto" maxlength="200" value="<?= h($form['motto'] ?? '') ?>"></label>
      </div>
      <div class="row" style="margin-top:.6rem;align-items:center">
        <?php if ($hasLogos): $curLogo = $editId ? school_logo_img($editId, 'Kasalukuyang logo') : ''; ?>
        <?php if ($curLogo !== ''): ?><div class="fit"><?= $curLogo ?></div><?php endif; ?>
        <label style="flex:2 1 260px">Logo ng paaralan (PNG o JPG, hanggang 300 KB)<input type="file" name="logo" accept="image/png,image/jpeg"><?= field_error($errors, 'logo') ?>
          <span class="muted small" style="font-weight:400">Lalabas sa login page at sa header ng mga ulat (Grading Sheet, Summary, Consolidator, Learner's Record).</span></label>
        <?php if ($curLogo !== ''): ?><label class="check fit"><input type="checkbox" name="remove_logo" value="1"> Alisin ang logo</label><?php endif; ?>
        <?php endif; ?>
      </div>
      <h2 style="margin-top:1rem">School year</h2>
      <div class="row">
        <label>Kasalukuyang school year<input type="text" name="current_sy" value="<?= h($form['current_sy']) ?>" placeholder="2026-2027"><?= field_error($errors, 'current_sy') ?></label>
        <label>Unang araw ng klase (K-12)<input type="date" name="start_date" value="<?= h($form['start_date']) ?>"><?= field_error($errors, 'start_date') ?></label>
        <label>Huling araw ng klase (K-12)<input type="date" name="end_date" value="<?= h($form['end_date']) ?>"><?= field_error($errors, 'end_date') ?></label>
      </div>
      <p class="muted small">Ginagamit ang unang araw ng klase para sa "1st Friday" ng SF1, SF2 at SF4. Kapag blangko, unang Lunes ng Hunyo ang gagamitin.</p>
      <h2 style="margin-top:1rem">Patakaran sa marka</h2>
      <div class="row">
        <label>Written/Oral Work o Class Standing (%)<input type="number" step="any" name="ww" value="<?= h($form['ww']) ?>"></label>
        <label>Performance Tasks (%)<input type="number" step="any" name="pt" value="<?= h($form['pt']) ?>"></label>
        <label>Examinations (%)<input type="number" step="any" name="ex" value="<?= h($form['ex']) ?>"></label>
        <label>Pasadong marka<input type="number" name="passing" value="<?= h($form['passing']) ?>"><?= field_error($errors, 'passing') ?></label>
      </div>
      <?= field_error($errors, 'weights') ?>
      <label class="check" style="margin-top:.6rem"><input type="checkbox" name="transmute" value="1"<?= $form['transmute'] ? ' checked' : '' ?>> Gamitin ang transmutation table ng DepEd (initial grade na 60 = 75)</label>
      <p style="margin-top:1rem" class="actions"><button class="btn btn-gold">I-save</button><a class="btn btn-light" href="schools.php">Kanselahin</a></p>
    </form>
    <?php
} else {
    $rows = q('SELECT s.*, (SELECT COUNT(*) FROM users u WHERE u.school_id = s.id) AS user_count FROM schools s ORDER BY s.name')->fetchAll();
    $allSchools = q('SELECT level, COUNT(*) AS n FROM schools GROUP BY level')->fetchAll(PDO::FETCH_KEY_PAIR);
    page_hero('Mga Paaralan', 'Profile ng bawat paaralan: School ID, Region, Division, School Head at kasalukuyang school year. Kusang lumalabas ang mga ito sa mga form.',
        '<a class="btn btn-hero" href="schools.php?add=1">' . icon('plus') . 'Magdagdag ng Paaralan</a>',
        [stat_card('Lahat ng paaralan', array_sum($allSchools), 'slate', 'building'), stat_card('K-12', (int)($allSchools['k12'] ?? 0), 'green'), stat_card('College', (int)($allSchools['college'] ?? 0), 'blue')], 'SuperAdmin');
    echo '<div class="table-wrap"><table><tr><th>Paaralan</th><th>School ID</th><th>Antas</th><th>School year</th><th>Mga user</th><th></th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td>' . h($r['name']) . '<div class="muted small">' . h($r['division']) . '</div></td><td>' . h($r['school_code']) . '</td><td><span class="tag' . ($r['level'] === 'k12' ? ' tag-gold' : '') . '">' . ($r['level'] === 'k12' ? 'K-12' : 'College') . '</span></td><td>' . h($r['current_sy']) . '</td><td>' . (int)$r['user_count'] . '</td><td><a class="btn btn-light btn-sm" href="schools.php?edit=' . (int)$r['id'] . '">I-edit</a></td></tr>';
    }
    if (!$rows) { echo '<tr><td colspan="6" class="empty">Wala pang paaralan. Pindutin ang "Magdagdag".</td></tr>'; }
    echo '</table></div>';
}
page_footer();
