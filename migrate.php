<?php
/** Pag-upgrade ng database (SuperAdmin lang). Ligtas buksan nang paulit-ulit. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/migrate_lib.php';
require_admin();

ensure_migrations_table(db());
$ran = null;
$error = '';
if (is_post()) {
    require_post_csrf();
    try {
        $ran = run_pending_migrations(db());
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
$applied = applied_migrations(db());
$hasBase = (bool)db()->query("SHOW TABLES LIKE 'schools'")->fetch();

page_header('I-upgrade ang Database');
echo '<h1>I-upgrade ang Database</h1>';
if ($error !== '') {
    echo '<div class="flash flash-err">Nagka-error: ' . h($error) . '<br>Walang nabura. Ayusin ang sanhi at pindutin muli ang button.</div>';
}
if (is_array($ran)) {
    echo '<div class="flash flash-ok">' . ($ran ? 'Tapos na ang upgrade: ' . h(implode(', ', array_keys($ran))) . '.' : 'Wala nang kailangang i-upgrade.') . '</div>';
}
echo '<div class="card"><p>Dinadagdag nito ang mga bagong table at column. <strong>Walang binuburang datos.</strong> Mag-backup muna sa phpMyAdmin bago pindutin.</p>';
echo '<div class="table-wrap"><table><tr><th>Migration</th><th>Kalagayan</th></tr>';
$pending = 0;
foreach (migration_files() as $name => $file) {
    $isDone = in_array($name, $applied, true) || ($name === '001_base' && $hasBase && !$applied);
    $pending += $isDone ? 0 : 1;
    echo '<tr><td>' . h($name) . '</td><td>' . ($isDone ? '<span class="tag tag-ok">Tapos na</span>' : '<span class="tag tag-gold">Hindi pa</span>') . '</td></tr>';
}
echo '</table></div>';
if ($pending > 0) {
    echo '<form method="post" style="margin-top:1rem">' . csrf_field() . '<button class="btn btn-gold">Patakbuhin ang ' . $pending . ' na migration</button></form>';
} else {
    echo '<p style="margin-top:1rem" class="muted">Updated na ang database.</p>';
}
echo '</div>';
page_footer();
