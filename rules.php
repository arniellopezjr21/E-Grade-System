<?php
/**
 * Mga Patakaran sa Grading (SuperAdmin lang). Iisang settings table (grading_rules) ang pinagkukunan ng lahat ng threshold:
 * passing, descriptor, promotion, honors, ranggo, SF2, MPS at Phil-IRI. Ang default ay nasa rule_defaults() ng inc/grading.php.
 */
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/grading.php';
require_once __DIR__ . '/inc/trash.php';
$u = require_admin();
if (!table_exists('grading_rules')) { redirect('migrate.php'); }

$def = rule_defaults();
$errors = [];
$in = null;

/** Mga handang set ng descriptor na puwedeng ilagay sa form (hindi pa nase-save hangga't hindi pinipindot ang I-save). */
$presets = [
    'do8' => ['DepEd Order No. 8, s. 2015 (default)', $def['descriptors'], $def['policy'], $def['actions']['remedial']],
    'adv' => ['Advancing / Benchmarking / Connecting / Developing / Emerging (dating gamit ng system)',
        [[90, 100, 'Advancing', 'A'], [80, 89, 'Benchmarking', 'B'], [75, 79, 'Connecting', 'C'], [65, 74, 'Developing', 'D'], [0, 64, 'Emerging', 'E']],
        'DepEd Order No. 015, s. 2026', 'SUMMER REMEDIAL CLASS'],
];

if (is_post()) {
    require_post_csrf();
    $action = post_str('action');
    if ($action === 'reset') {
        q('DELETE FROM grading_rules');
        flash('Ibinalik sa default ang lahat ng patakaran (DepEd Order No. 8, s. 2015 at No. 36, s. 2016).');
        redirect('rules.php');
    }
    if ($action === 'save') {
        $num = function (string $k, string $label, int $min, int $max) use (&$errors) {
            $v = trim((string)($_POST[$k] ?? ''));
            if ($v === '' || !ctype_digit($v) || (int)$v < $min || (int)$v > $max) { $errors[$k] = "$label: buong numero mula $min hanggang $max."; return null; }
            return (int)$v;
        };
        $bands = function (string $prefix, bool $withAbbr) {
            $rows = [];
            $lo = (array)($_POST[$prefix . '_lo'] ?? []); $hi = (array)($_POST[$prefix . '_hi'] ?? []);
            $lb = (array)($_POST[$prefix . '_label'] ?? []); $ab = (array)($_POST[$prefix . '_abbr'] ?? []);
            foreach ($lb as $i => $label) {
                $label = mb_substr(trim((string)$label), 0, 60);
                $a = trim((string)($lo[$i] ?? '')); $b = trim((string)($hi[$i] ?? ''));
                if ($label === '' && $a === '' && $b === '') { continue; }
                $rows[] = [$a, $b, $label, $withAbbr ? mb_substr(trim((string)($ab[$i] ?? '')), 0, 8) : ''];
            }
            return $rows;
        };
        $checkBands = function (array $rows, string $key, string $what, bool $mustCover) use (&$errors) {
            foreach ($rows as $r) {
                if ($r[2] === '' || !ctype_digit($r[0]) || !ctype_digit($r[1]) || (int)$r[0] > (int)$r[1] || (int)$r[1] > 100) {
                    $errors[$key] = "$what: bawat hanay ay kailangan ng pangalan at ng \"mula\" at \"hanggang\" na buong numero (0-100), at hindi mas mataas ang \"mula\"."; return [];
                }
            }
            $rows = array_map(fn($r) => [(int)$r[0], (int)$r[1], $r[2], $r[3]], $rows);
            usort($rows, fn($a, $b) => $b[0] <=> $a[0]);
            if (!$rows) { $errors[$key] = "$what: maglagay ng kahit isang hanay."; return []; }
            for ($i = 1; $i < count($rows); $i++) {
                if ($rows[$i][1] >= $rows[$i - 1][0]) { $errors[$key] = "$what: nagsasapawan ang {$rows[$i][2]} at {$rows[$i - 1][2]}."; return []; }
                if ($mustCover && $rows[$i][1] !== $rows[$i - 1][0] - 1) { $errors[$key] = "$what: may puwang sa pagitan ng {$rows[$i][1]} at {$rows[$i - 1][0]}. Dapat sakop ang lahat ng marka."; return []; }
            }
            if ($mustCover && ($rows[0][1] !== 100 || $rows[count($rows) - 1][0] !== 0)) { $errors[$key] = "$what: dapat magsimula sa 0 ang pinakamababa at umabot sa 100 ang pinakamataas."; return []; }
            return $rows;
        };

        $new = [];
        $new['policy'] = mb_substr(trim((string)($_POST['policy'] ?? '')), 0, 80);
        if ($new['policy'] === '') { $errors['policy'] = 'Ilagay ang pangalan ng patakaran (hal. DepEd Order No. 8, s. 2015).'; }
        $new['passing'] = $num('passing', 'Passing grade', 1, 100);
        $new['descriptors'] = $checkBands($bands('d', true), 'descriptors', 'Descriptor', true);
        $new['max_failed_for_remedial'] = $num('max_failed_for_remedial', 'Bilang ng bagsak para sa remedial', 0, 20);
        $new['actions'] = [];
        foreach (array_keys($def['actions']) as $k) {
            $v = mb_substr(trim((string)($_POST['action_' . $k] ?? '')), 0, 40);
            if ($v === '') { $errors['actions'] = 'Ilagay ang tatlong label ng Action Taken.'; }
            $new['actions'][$k] = $v;
        }
        $new['honors'] = array_map(fn($r) => array_slice($r, 0, 3), $checkBands($bands('h', false), 'honors', 'Honors', false));
        $new['honors_min_subject'] = $num('honors_min_subject', 'Pinakamababang marka kada subject para sa honors', 0, 100);
        $new['rank_tie'] = in_array($_POST['rank_tie'] ?? '', ['skip', 'dense'], true) ? $_POST['rank_tie'] : null;
        if ($new['rank_tie'] === null) { $errors['rank_tie'] = 'Pumili ng paraan sa tabla.'; }
        $new['sf2_consecutive_absences'] = $num('sf2_consecutive_absences', 'Magkakasunod na absent', 2, 30);
        $new['mps_pass'] = $num('mps_pass', 'MPS passing %', 1, 100);
        $new['philiri'] = [];
        foreach (array_keys($def['philiri']) as $k) {
            $v = trim((string)($_POST['p_' . $k] ?? ''));
            if (!is_numeric($v) || $v < 0 || $v > 100) { $errors['philiri'] = 'Phil-IRI: numero mula 0 hanggang 100 ang bawat kahon.'; }
            $new['philiri'][$k] = (float)$v;
        }
        if (!isset($errors['philiri']) && ($new['philiri']['word_instructional'] > $new['philiri']['word_independent'] || $new['philiri']['comp_instructional'] > $new['philiri']['comp_independent'])) {
            $errors['philiri'] = 'Phil-IRI: hindi puwedeng mas mataas ang Instructional kaysa Independent.';
        }

        if (!$errors) {
            foreach ($new as $name => $value) {
                q('INSERT INTO grading_rules (name, value, updated_by_name, updated_at) VALUES (?, ?, ?, NOW())
                   ON DUPLICATE KEY UPDATE value = VALUES(value), updated_by_name = VALUES(updated_by_name), updated_at = NOW()',
                    [$name, json_encode($value, JSON_UNESCAPED_UNICODE), $u['full_name']]);
            }
            flash('Na-save ang mga patakaran. Gagamitin na ito ng Class Record, Consolidator at mga School Form.');
            redirect('rules.php');
        }
        $in = $_POST;
    }
}

$r = grading_rules(true);
$p = (string)($_GET['preset'] ?? '');
if (!$in && isset($presets[$p])) { $r['descriptors'] = $presets[$p][1]; $r['policy'] = $presets[$p][2]; $r['actions']['remedial'] = $presets[$p][3]; }
$val = fn(string $k, $cur) => h((string)($in[$k] ?? $cur));
$last = q('SELECT updated_by_name, updated_at FROM grading_rules ORDER BY updated_at DESC LIMIT 1')->fetch();

page_header('Mga Patakaran sa Grading');
hero('SuperAdmin', 'Mga Patakaran sa Grading', 'Dito binabago ang mga threshold kapag may bagong DepEd Order. Iisa ang pinagkukunan ng Class Record, Consolidator at School Forms.', '',
    [['Passing', $r['passing'], 'green'], ['Descriptor', count($r['descriptors']), 'slate'], ['Huling binago', $last ? date('m/d/Y', strtotime($last['updated_at'])) : 'Default', 'gold']], true);
if ($errors) { echo '<div class="flash err">May kailangang ayusin: <ul style="margin:.3rem 0 0 1.1rem">'; foreach ($errors as $e) { echo '<li>' . h($e) . '</li>'; } echo '</ul></div>'; }
if (!$in && isset($presets[$p])) { echo '<div class="flash">Inilagay sa form ang preset na "' . h($presets[$p][0]) . '". <strong>Hindi pa ito naka-save</strong>: pindutin ang "I-save ang mga patakaran" sa ibaba.</div>'; }

$bandRows = function (string $prefix, array $rows, int $n, bool $withAbbr) use ($in) {
    if ($in) {
        $rows = [];
        foreach ((array)($in[$prefix . '_label'] ?? []) as $i => $l) { $rows[] = [$in[$prefix . '_lo'][$i] ?? '', $in[$prefix . '_hi'][$i] ?? '', $l, $in[$prefix . '_abbr'][$i] ?? '']; }
    }
    $out = '<div class="table-wrap"><table><tr><th>Mula</th><th>Hanggang</th><th>Pangalan</th>' . ($withAbbr ? '<th>Daglat</th>' : '') . '</tr>';
    for ($i = 0; $i < max($n, count($rows)); $i++) {
        $x = $rows[$i] ?? ['', '', '', ''];
        $out .= '<tr><td><input type="number" min="0" max="100" name="' . $prefix . '_lo[]" value="' . h((string)$x[0]) . '" style="width:5.5rem" aria-label="Mula"></td>'
            . '<td><input type="number" min="0" max="100" name="' . $prefix . '_hi[]" value="' . h((string)$x[1]) . '" style="width:5.5rem" aria-label="Hanggang"></td>'
            . '<td><input type="text" maxlength="60" name="' . $prefix . '_label[]" value="' . h((string)$x[2]) . '" style="min-width:12rem" aria-label="Pangalan"></td>'
            . ($withAbbr ? '<td><input type="text" maxlength="8" name="' . $prefix . '_abbr[]" value="' . h((string)($x[3] ?? '')) . '" style="width:5.5rem" aria-label="Daglat"></td>' : '') . '</tr>';
    }
    return $out . '</table></div><p class="muted small">Iwanang blangko ang buong hanay kung hindi kailangan.</p>';
};
?>
<div class="card">
  <h2>Mga handang preset ng descriptor</h2>
  <p class="muted small">Pindutin para mailagay sa form sa ibaba. Walang mababago hangga't hindi mo sine-save.</p>
  <p class="actions">
    <?php foreach ($presets as $k => $ps): ?><a class="btn btn-light btn-sm" style="white-space:normal;height:auto;text-align:left" href="rules.php?preset=<?= h($k) ?>"><?= h($ps[0]) ?></a><?php endforeach; ?>
  </p>
</div>

<form method="post" novalidate>
  <?= csrf_field() ?><input type="hidden" name="action" value="save">
  <div class="card">
    <h2>Marka at descriptor</h2>
    <p class="muted small">Batayan ng default: DepEd Order No. 8, s. 2015.</p>
    <div class="row">
      <label style="flex:2 1 260px">Pangalan ng patakaran (nakalimbag sa mga School Form)<input type="text" name="policy" maxlength="80" value="<?= $val('policy', $r['policy']) ?>"></label>
      <label style="flex:0 1 160px">Passing grade<input type="number" min="1" max="100" name="passing" value="<?= $val('passing', $r['passing']) ?>"></label>
    </div>
    <h3 style="margin:1rem 0 .4rem">Descriptor ng marka</h3>
    <?= $bandRows('d', $r['descriptors'], 6, true) ?>
  </div>

  <div class="card">
    <h2>Promotion at retention</h2>
    <p class="muted small">Pasado lahat = promoted. Bagsak sa hanggang sa bilang sa ibaba = remedial. Higit pa roon = retained. (Default: DepEd Order No. 8, s. 2015.)</p>
    <div class="row">
      <label>Pinakamaraming bagsak na subject para sa remedial<input type="number" min="0" max="20" name="max_failed_for_remedial" value="<?= $val('max_failed_for_remedial', $r['max_failed_for_remedial']) ?>"></label>
      <label>Label: pasado lahat<input type="text" maxlength="40" name="action_promoted" value="<?= $val('action_promoted', $r['actions']['promoted']) ?>"></label>
      <label>Label: para sa remedial<input type="text" maxlength="40" name="action_remedial" value="<?= $val('action_remedial', $r['actions']['remedial']) ?>"></label>
      <label>Label: retained<input type="text" maxlength="40" name="action_retained" value="<?= $val('action_retained', $r['actions']['retained']) ?>"></label>
    </div>
  </div>

  <div class="card">
    <h2>Honors at ranggo</h2>
    <p class="muted small">Honors mula sa General Average (default: DepEd Order No. 36, s. 2016). Ang pinakamababang marka kada subject ay patakaran ng paaralan; ilagay ang 0 kung ayaw gamitin.</p>
    <?= $bandRows('h', $r['honors'], 4, false) ?>
    <div class="row">
      <label>Pinakamababang Final Grade sa bawat subject<input type="number" min="0" max="100" name="honors_min_subject" value="<?= $val('honors_min_subject', $r['honors_min_subject']) ?>"></label>
      <label>Kapag tabla sa ranggo<select name="rank_tie"><?= options(['skip' => 'Parehong ranggo, lalaktawan ang susunod (1, 1, 3)', 'dense' => 'Parehong ranggo, tuloy ang bilang (1, 1, 2)'], (string)($in['rank_tie'] ?? $r['rank_tie'])) ?></select></label>
    </div>
  </div>

  <div class="card">
    <h2>SF2, MPS at Phil-IRI</h2>
    <div class="row">
      <label>SF2: ilang magkakasunod na araw na absent bago i-flag<input type="number" min="2" max="30" name="sf2_consecutive_absences" value="<?= $val('sf2_consecutive_absences', $r['sf2_consecutive_absences']) ?>"></label>
      <label>MPS: % ng aytem para masabing pumasa<input type="number" min="1" max="100" name="mps_pass" value="<?= $val('mps_pass', $r['mps_pass']) ?>"></label>
    </div>
    <h3 style="margin:1rem 0 .4rem">Phil-IRI: pinakamababang % para sa bawat antas</h3>
    <p class="muted small">Mas mababa sa Instructional = Frustration. Ang mas mababang antas sa dalawa (word reading at comprehension) ang kinukuha.</p>
    <div class="row">
      <label>Word reading: Independent<input type="number" step="any" min="0" max="100" name="p_word_independent" value="<?= $val('p_word_independent', $r['philiri']['word_independent']) ?>"></label>
      <label>Word reading: Instructional<input type="number" step="any" min="0" max="100" name="p_word_instructional" value="<?= $val('p_word_instructional', $r['philiri']['word_instructional']) ?>"></label>
      <label>Comprehension: Independent<input type="number" step="any" min="0" max="100" name="p_comp_independent" value="<?= $val('p_comp_independent', $r['philiri']['comp_independent']) ?>"></label>
      <label>Comprehension: Instructional<input type="number" step="any" min="0" max="100" name="p_comp_instructional" value="<?= $val('p_comp_instructional', $r['philiri']['comp_instructional']) ?>"></label>
    </div>
  </div>
  <p class="actions"><button class="btn btn-gold"><?= icon('check') ?> I-save ang mga patakaran</button></p>
</form>

<div class="card" style="margin-top:1.2rem">
  <h2>Ibalik sa default</h2>
  <p class="muted small">Buburahin ang lahat ng binago rito at babalik sa default (DO 8 s. 2015, DO 36 s. 2016). Hindi nito ginagalaw ang mga iskor at marka ng mag-aaral.</p>
  <form method="post" data-confirm="Ibalik sa default ang lahat ng patakaran?"><?= csrf_field() ?><input type="hidden" name="action" value="reset">
    <button class="btn btn-danger"><?= icon('arrow') ?> Ibalik sa default</button></form>
</div>
<?php
page_footer();
