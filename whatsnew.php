<?php
/** Ano ang bago: listahan ng mga pagbabago kada bersyon, mula sa inc/changelog.php. */
require __DIR__ . '/inc/bootstrap.php';
require_login();
$log = require __DIR__ . '/inc/changelog.php';
page_header('Ano ang bago');
page_hero('Ano ang bago', 'Mga pagbabago sa E-Grade System, pinakabago sa itaas. Kasalukuyang bersyon: v' . APP_VERSION . '.',
    '<a class="btn btn-hero" href="help.php">' . icon('help') . 'Gabay sa paggamit</a>', [], 'Changelog', true);
foreach ($log as $ver => $e) {
    echo '<div class="card changelog"><h2>v' . h($ver) . ' · ' . h($e['title']) . ' ' . ($ver === APP_VERSION ? status_badge('Kasalukuyan', 'green') : '') . '</h2><p class="muted small">' . h(fmt_date($e['date'])) . '</p><ul>';
    foreach ($e['items'] as $it) { echo '<li>' . h($it) . '</li>'; }
    echo '</ul></div>';
}
page_footer();
