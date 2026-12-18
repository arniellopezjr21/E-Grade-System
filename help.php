<?php
/** Tulong: maikling gabay sa daloy ng trabaho. */
require __DIR__ . '/inc/bootstrap.php';
$u = require_login();
page_header('Tulong');
hero('Gabay', 'Paano gamitin ang E-Grade System', 'Sundan ang mga hakbang mula itaas pababa.', '', [], true);
$steps = [
    ['Paaralan', 'Ang SuperAdmin ang naglalagay ng School ID, pangalan, region, division at School Head sa "Mga Paaralan".'],
    ['Section', 'Ang School Head o SuperAdmin ang gumagawa ng section at nagtatalaga ng adviser sa "Mga Section".'],
    ['Mga mag-aaral', 'Sa "Aking Advisory", idagdag ang mga mag-aaral: isa-isa, sa SF1 Sheet, o mag-import mula sa SF1 Excel.'],
    ['Mga subject', 'Bawat subject ay isang klase na naka-link sa section. Dito itinatakda ang bigat (Written Works, Performance Tasks, Assessment).'],
    ['Class record', 'Sa klase: idagdag ang mga gawain (may pinakamataas na iskor), saka i-type o i-paste ang mga iskor kada term.'],
    ['Mga marka at ulat', 'Kusang kinukuwenta ang marka. I-print ang Grading Sheet, Summary of Grades, at ang School Forms (SF1 hanggang SF10).'],
];
echo '<div class="grid">';
foreach ($steps as $i => [$t, $d]) { echo '<div class="card"><p><span class="tag tag-gold">Hakbang ' . ($i + 1) . '</span></p><h2>' . h($t) . '</h2><p class="muted">' . h($d) . '</p></div>'; }
echo '</div>';
page_footer();
