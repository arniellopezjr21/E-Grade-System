<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login();
require __DIR__ . '/inc/sf.php';

$classCount = is_admin($u)
    ? (int)q('SELECT COUNT(*) FROM classes')->fetchColumn()
    : (int)q('SELECT COUNT(*) FROM classes WHERE teacher_id = ?', [$u['id']])->fetchColumn();
$sections = user_has_k12($u) ? sections_for_user($u) : [];

page_header('Dashboard');
echo '<h1>Magandang araw, ' . h($u['full_name']) . '</h1>';
$roleLabel = ['superadmin' => 'SuperAdmin', 'school_head' => 'School Head', 'teacher' => 'Teacher'][$u['role']];
echo '<p class="muted">' . h($roleLabel) . ($u['school_name'] ? ' · ' . h($u['school_name']) : '') . '</p>';
echo '<div class="grid">';
echo '<div class="card"><h2>Mga Klase</h2><p>' . $classCount . ' na subject class' . (is_admin($u) ? ' sa lahat ng paaralan' : ' mo') . '.</p><a class="btn" href="classes.php">Buksan</a></div>';
if (user_has_k12($u)) {
    echo '<div class="card"><h2>' . (is_admin($u) || is_school_head($u) ? 'Mga Advisory' : 'Aking Advisory') . '</h2><p>' . count($sections) . ' na section.</p><a class="btn" href="advisory.php">Buksan</a></div>';
    echo '<div class="card"><h2>School Forms</h2><p>SF1 hanggang SF10: tingnan, i-print, o i-download.</p><a class="btn btn-gold" href="school_forms.php">Buksan</a></div>';
}
if (is_admin($u)) {
    echo '<div class="card"><h2>Mga Paaralan at User</h2><p>Magdagdag ng paaralan, teacher at school head.</p><div class="actions"><a class="btn btn-light" href="schools.php">Mga Paaralan</a><a class="btn btn-light" href="users.php">Mga User</a></div></div>';
    echo '<div class="card"><h2>Database</h2><p>Para sa upgrade pagkatapos mag-upload ng bagong files.</p><a class="btn btn-light" href="migrate.php">I-upgrade ang Database</a></div>';
}
echo '</div>';
page_footer();
