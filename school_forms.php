<?php
/** School Forms: isang card kada form, may filter at mga button na "Tingnan / I-print" at "I-download (Excel)". */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
$u = require_login();
if (!user_has_k12($u)) {
    abort(403, 'Para lang sa mga K-12 na paaralan ang School Forms.');
}
$cfg = sf_config();
$schools = schools_for_user($u, 'k12');
$schoolOpts = array_column($schools, 'name', 'id');
$section = null;
if (!empty($_GET['section'])) {
    $section = require_section((int)$_GET['section']);      // 403 kapag hindi sa iyo ang section
}
$schoolId = $section ? (int)$section['school_id'] : (int)($_GET['school'] ?? 0);
if (!isset($schoolOpts[$schoolId])) { $schoolId = count($schools) >= 1 ? (int)$schools[0]['id'] : 0; }
$school = null;
foreach ($schools as $s) { if ((int)$s['id'] === $schoolId) { $school = $s; } }
if (!$school) { abort(404, 'Wala pang K-12 na paaralan.'); }
$sy = $section ? $section['school_year'] : (valid_sy(get_str('sy', 9)) ? get_str('sy', 9) : ($school['current_sy'] ?: default_sy()));
$sections = sections_for_user($u, $sy, $schoolId);
if (!$section && count($sections) === 1) { $section = require_section((int)$sections[0]['id']); }
$syInfo = sy_info($schoolId, $sy);
$months = sy_months($syInfo);
$ym = get_str('month');
if (!isset($months[$ym])) { $ym = isset($months[date('Y-m')]) ? date('Y-m') : (string)array_key_first($months); }
$sem = (int)($_GET['semester'] ?? 1) === 2 ? 2 : 1;
$myRole = is_admin($u) ? 'admin' : (is_school_head($u) ? 'head' : 'adviser');
$syList = array_unique(array_merge([$sy], q('SELECT DISTINCT school_year FROM sections WHERE school_id = ? ORDER BY school_year DESC', [$schoolId])->fetchAll(PDO::FETCH_COLUMN)));

page_header('School Forms');
if ($section) { breadcrumb([[$school['name'], 'advisory.php?list=1'], [section_title($section), 'advisory_students.php?section=' . (int)$section['id']], ['School Forms', null]]); }
page_hero('School Forms', 'SF1 hanggang SF10: tingnan, i-print, o i-download bilang Excel. Pumili muna ng section para sa mga form na pang-section.',
    $section ? '<a class="btn btn-hero" href="advisory_students.php?section=' . (int)$section['id'] . '">' . icon('users') . 'Buksan ang section</a>' : '',
    [stat_card('Paaralan', $school['name'], 'slate', 'building'), stat_card('School year', $sy, 'blue', 'calendar'), stat_card('Mga section', count($sections), 'green', 'grid')], 'DepEd School Forms');
?>
<form method="get" class="card">
  <div class="row">
    <?php if (count($schools) > 1): ?><label style="flex:2 1 220px">Paaralan<select name="school" onchange="this.form.section.value='';this.form.submit()"><?= options($schoolOpts, $schoolId) ?></select></label><?php endif; ?>
    <label>School year<select name="sy" onchange="this.form.section.value='';this.form.submit()"><?= options(array_combine($syList, $syList), $sy) ?></select></label>
    <label style="flex:2 1 200px">Section<select name="section" onchange="this.form.submit()"><option value="">— Pumili ng section —</option>
      <?php foreach ($sections as $s) { echo '<option value="' . (int)$s['id'] . '"' . selected($s['id'], $section['id'] ?? 0) . '>' . h(section_title($s)) . '</option>'; } ?></select></label>
    <label>Buwan (SF2, SF4)<select name="month"><?= options($months, $ym) ?></select></label>
    <label>Semester (SF5A)<select name="semester"><?= options([1 => '1st Semester', 2 => '2nd Semester'], $sem) ?></select></label>
    <div class="fit"><button class="btn">Ipakita</button></div>
  </div>
</form>
<?php
if (!$sections && $myRole === 'adviser') {
    echo '<div class="flash flash-warn">Wala kang advisory section sa SY ' . h($sy) . '. Ang adviser ng section, School Head, at SuperAdmin lang ang nakakakita ng School Forms.</div>';
}
echo '<div class="grid">';
$shown = 0;
foreach ($cfg['forms'] as $key => [$code, $name, $scope, $needs]) {
    if (!in_array($myRole, $cfg['access'][$key], true)) { continue; }
    if ($scope === 'section' && $myRole === 'adviser' && !$sections) { continue; }
    $shsOnly = in_array($key, ['sf5a', 'sf5b'], true);
    $params = null;
    $note = '';
    if ($scope === 'school') {
        $params = ['school' => $schoolId, 'sy' => $sy];
        $note = $school['name'] . ' · SY ' . $sy;
    } elseif ($section) {
        if ($shsOnly && !is_shs($section['grade_level'])) { $note = 'Para lang sa Grade 11 at 12.'; }
        else { $params = ['section' => (int)$section['id']]; $note = section_title($section) . ' · SY ' . $sy; }
    } else {
        $note = 'Pumili muna ng section sa itaas.';
    }
    if ($params !== null && in_array('month', $needs, true)) { $params['month'] = $ym; $note .= ' · ' . $months[$ym]; }
    if ($params !== null && in_array('semester', $needs, true)) { $params['semester'] = $sem; $note .= ' · Sem ' . $sem; }
    $shown++;
    echo '<div class="card' . ($params === null ? ' off' : '') . '"><h2><span class="tag tag-gold">' . h($code) . '</span> ' . h($name) . '</h2><p class="muted small">' . h($note) . '</p>';
    if ($params !== null) {
        $qs = h(http_build_query($params));
        $xl = in_array($key, ['sf9'], true) ? $qs . '&amp;all=1' : $qs;
        echo '<div class="actions"><a class="btn" href="' . $key . '.php?' . $qs . '">Tingnan / I-print</a>';
        if ($key !== 'sf10') { echo '<a class="btn btn-gold" href="' . $key . '.php?' . $xl . '&amp;format=xlsx">Excel</a>'; }
        echo '</div>';
        if ($key === 'sf9') { echo '<p class="small" style="margin:.5rem 0 0"><a href="sf9.php?' . $qs . '&amp;all=1">I-print lahat</a> · <a href="advisory_values.php?' . $qs . '">Core Values</a></p>'; }
        if ($key === 'sf10') { echo '<p class="small muted" style="margin:.5rem 0 0">Kada mag-aaral ang Excel; nasa listahan.</p>'; }
    }
    echo '</div>';
}
echo '</div>';
if ($shown === 0) { echo '<div class="card empty">Walang form na maipapakita.</div>'; }
page_footer();
