<?php
/** Tulong: maikling gabay sa daloy ng trabaho. */
require __DIR__ . '/inc/bootstrap.php';
$u = require_login();
page_header('Tulong');
hero('Gabay', 'Paano gamitin ang E-Grade System', 'Sundan ang mga hakbang mula itaas pababa.', '', [], true);
$steps = [
    ['Paaralan', 'Ang SuperAdmin ang naglalagay ng School ID, pangalan, region, division, School Head, contact at motto sa "Mga Paaralan".'],
    ['Section', 'Sa "Aking Advisory", pindutin ang "Bagong Section". Piliin kung Adviser ka o Subject Teacher. Ang School Head ang nagtatalaga ng adviser.'],
    ['Learners', 'Sa tab na "Learners": magdagdag isa-isa, mag-type sa SF1 Sheet, o pindutin ang "Import mula sa SF1 Excel" (may preview muna bago mailagay).'],
    ['Subjects', 'Sa tab na "Subjects": idagdag ang bawat subject. Kusang nilalagyan ng bigat ng DepEd at ng mga learner ng section.'],
    ['Class record', 'Sa "Class Record": idagdag ang mga gawain, saka i-type, i-paste mula sa Excel, o i-upload ang mga iskor kada term.'],
    ['Mga marka at ulat', 'Kusang kinukuwenta ang marka. Sa "Ayos at Ulat": i-print ang Grading Sheet at Summary of Grades na may Ranking, at i-lock kapag tapos.'],
    ['School Forms', 'Ang SF1 hanggang SF10 ay kumukuha sa parehong datos. Ang School Head ay may Consolidator para sa buod ng buong paaralan.'],
    ['Kaligtasan ng datos', 'Ang binura ay napupunta sa Recycle Bin at puwedeng ibalik. May export/import ng section (JSON) at backup ng database.'],
];
echo '<div class="grid">';
foreach ($steps as $i => [$t, $d]) { echo '<div class="card"><p><span class="tag tag-gold">Hakbang ' . ($i + 1) . '</span></p><h2>' . h($t) . '</h2><p class="muted">' . h($d) . '</p></div>'; }
echo '</div>';
page_footer();
