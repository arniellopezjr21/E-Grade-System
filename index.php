<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login();
require __DIR__ . '/inc/sf.php';

$classCount = is_admin($u)
    ? (int)q('SELECT COUNT(*) FROM classes')->fetchColumn()
    : (int)q('SELECT COUNT(*) FROM classes WHERE teacher_id = ?', [$u['id']])->fetchColumn();
$sections = user_has_k12($u) ? sections_for_user($u) : [];

page_header('Dashboard');
$roleLabel = ['superadmin' => 'SuperAdmin', 'school_head' => 'School Head', 'teacher' => 'Teacher'][$u['role']];
// Kabuuang naka-enrol sa mga section na nakikita ng user (hindi kasama ang lumipat at nag-drop)
$enr = ['M' => 0, 'F' => 0];
if ($sections) {
    $ids = array_map(fn($s) => (int)$s['id'], $sections);
    foreach (q("SELECT st.sex, COUNT(*) AS n FROM enrolments e JOIN students st ON st.id = e.student_id
                WHERE e.section_id IN (" . in_marks($ids) . ") AND e.status NOT IN ('transferred_out','dropped','nls') GROUP BY st.sex", $ids) as $r) { $enr[$r['sex']] = (int)$r['n']; }
}
$stats = user_has_k12($u) ? [['Kabuuang naka-enrol', $enr['M'] + $enr['F'], 'green'], ['Lalaki', $enr['M'], 'blue'], ['Babae', $enr['F'], 'pink']] : [];
hero($roleLabel, 'Magandang araw, ' . $u['full_name'], $u['school_name'] ?: 'Lahat ng paaralan',
    '<a class="btn btn-hero" href="' . (user_has_k12($u) ? 'advisory.php' : 'classes.php') . '">' . icon('arrow') . (user_has_k12($u) ? 'Buksan ang mga section' : 'Buksan ang mga klase') . '</a>', $stats);
echo '<div class="grid">';
echo '<div class="card"><h2>Mga Klase</h2><p>' . $classCount . ' na subject class' . (is_admin($u) ? ' sa lahat ng paaralan' : ' mo') . '.</p><a class="btn" href="classes.php">Buksan</a></div>';
if (user_has_k12($u)) {
    echo '<div class="card"><h2>' . (is_admin($u) || is_school_head($u) ? 'Mga Advisory' : 'Aking Advisory') . '</h2><p>' . count($sections) . ' na section.</p><a class="btn" href="advisory.php">Buksan</a></div>';
    echo '<div class="card"><h2>School Forms</h2><p>SF1 hanggang SF10: tingnan, i-print, o i-download.</p><a class="btn btn-gold" href="school_forms.php">Buksan</a></div>';
}
if (is_admin($u)) {
    echo '<div class="card"><h2>Mga Paaralan at User</h2><p>Magdagdag ng paaralan, teacher at school head.</p><div class="actions"><a class="btn btn-light" href="schools.php">Mga Paaralan</a><a class="btn btn-light" href="users.php">Mga User</a></div></div>';
    echo '<div class="card"><h2>Database</h2><p>Para sa upgrade pagkatapos mag-upload ng bagong files.</p><div class="actions"><a class="btn btn-light" href="migrate.php">I-upgrade ang Database</a><a class="btn btn-light" href="backup.php">Backup</a><a class="btn btn-light" href="recycle.php">Recycle Bin</a></div></div>';
}
echo '</div>';
page_footer();
// Isang kusang backup kada araw, pagkatapos maipakita ang page
if (is_admin($u) || is_school_head($u)) {
    require_once __DIR__ . '/inc/trash.php';
    session_write_close();   // huwag harangan ang susunod na page habang nagba-backup
    if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); } elseif (function_exists('litespeed_finish_request')) { litespeed_finish_request(); }
    backup_daily_if_due($u);
}
