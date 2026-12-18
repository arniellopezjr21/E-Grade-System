<?php
/** Mga test ng computation ng marka (walang database). Patakbuhin: php tests/grading_test.php */
require __DIR__ . '/../inc/grading.php';
$pass = 0; $fail = 0;
function eq(string $name, $got, $want): void
{
    global $pass, $fail;
    if ((is_float($got) || is_float($want)) ? abs($got - $want) < 0.001 : $got === $want) { $pass++; return; }
    $fail++;
    echo "BAGSAK: $name - inaasahan " . var_export($want, true) . ', lumabas ' . var_export($got, true) . "\n";
}
$set = grading_defaults('k12');
$set = class_grading($set, '{"ww":30,"pt":50,"ex":20}');
eq('bigat ng klase', $set['weights'], ['ww' => 30.0, 'pt' => 50.0, 'ex' => 20.0]);
eq('hindi 100 ang kabuuan: hindi ginagamit', class_grading(grading_defaults('k12'), '{"ww":30,"pt":50,"ex":30}')['weights']['ww'], 40);

// PS, WS, Initial, Transmuted (halimbawa: WW 145/160, PT 100/120, QA 40/50; 30/50/20)
$tot = [1 => ['ww' => ['score' => 145, 'max' => 160, 'n' => 4], 'pt' => ['score' => 100, 'max' => 120, 'n' => 3], 'ex' => ['score' => 40, 'max' => 50, 'n' => 1]]];
$g = compute_deped($tot, $set);
eq('PS WW', $g['detail'][1]['ww'], 90.625);
eq('PS PT', $g['detail'][1]['pt'], 83.3333);
eq('PS QA', $g['detail'][1]['ex'], 80.0);
eq('WS WW', $g['detail'][1]['ws']['ww'], 27.1875);
eq('WS PT', $g['detail'][1]['ws']['pt'], 41.6667);
eq('WS QA', $g['detail'][1]['ws']['ex'], 16.0);
eq('Initial', $g['detail'][1]['initial'], 84.8542);
eq('Transmuted', $g['terms'][1], 90);
eq('Final ay wala kapag kulang ang term', $g['final'], null);

// Transmutation table ng DepEd
foreach ([[100, 100], [98.40, 99], [98.39, 98], [84.00, 90], [83.99, 89], [68.00, 80], [61.60, 76], [60.00, 75], [59.99, 74], [56.00, 74], [55.99, 73], [40.00, 70], [20.00, 65], [4.00, 61], [3.99, 60], [0, 60]] as [$in, $out]) {
    eq("transmute($in)", transmute($in), $out);
}

// Tatlong term at Final; manual override at pagbabalik sa auto
$t3 = [];
foreach ([1 => 80, 2 => 60, 3 => 100] as $t => $pct) { $t3[$t] = ['ww' => ['score' => $pct, 'max' => 100, 'n' => 1], 'pt' => ['score' => $pct, 'max' => 100, 'n' => 1], 'ex' => ['score' => $pct, 'max' => 100, 'n' => 1]]; }
$g = compute_deped($t3, $set);
eq('mga term', $g['terms'], [1 => 87, 2 => 75, 3 => 100]);
eq('Final', $g['final'], 87);
eq('Remarks', $g['remarks'], 'Passed');
$o = compute_deped($t3, $set, [2 => 80]);
eq('override sa Term 2', $o['terms'][2], 80);
eq('kinuwentang marka ay nakatabi', $o['auto'][2], 75);
eq('tanda ng override', $o['overridden'], [2]);
eq('Final na may override', $o['final'], 89);
eq('walang override = auto ulit', compute_deped($t3, $set, [])['terms'][2], 75);

// Blangko ay hindi zero
$b = compute_deped([1 => ['ww' => ['score' => 0, 'max' => 50, 'n' => 0]]], $set);
eq('walang iskor = walang marka', $b['terms'][1], null);

// MAPEH = average ng mga bahagi
eq('MAPEH average', average_grade([88, 91]), 90);
eq('MAPEH average 4 na bahagi', average_grade([85, 86, 90, 92]), 88);
eq('MAPEH na may kulang', average_grade([88, null]), null);

// Ranggo
eq('ranggo', rank_grades(['a' => 95, 'b' => 90, 'c' => 95, 'd' => null, 'e' => 80]), ['a' => 1, 'c' => 1, 'b' => 3, 'e' => 4]);

// Preset
eq('preset Math', preset_for_subject('Mathematics 7'), 'mathsci');
eq('preset Filipino', preset_for_subject('Filipino'), 'lang');
eq('preset MAPEH', preset_for_subject('Music and Arts'), 'mapeh');
eq('preset SHS', preset_for_subject('Oral Communication', '11'), 'shs_core');
foreach (weight_presets() as $k => $p) { eq("preset $k = 100", $p[1] + $p[2] + $p[3], 100); }
eq('DO 8 descriptor', do8_descriptor(84)[0], 'Satisfactory');
eq('DO 8 descriptor bagsak', do8_descriptor(74)[1], 'DNME');

// Buod para sa Consolidator
$st = grade_stats([70, 80, 90, 100, null]);
eq('stats n', $st['n'], 4);
eq('stats mean', $st['mean'], 85.0);
eq('stats median (even)', $st['median'], 85.0);
eq('stats sd', round($st['sd'], 4), 11.1803);
eq('stats pumasa', $st['passed'], 3);
eq('stats % pumasa', $st['pass_pct'], 75.0);
eq('stats median (odd)', grade_stats([60, 75, 99])['median'], 75.0);
eq('stats walang laman', grade_stats([null])['mean'], null);

echo $fail ? "$fail ANG BUMAGSAK, $pass ang pumasa.\n" : "$pass ang pumasa.\n";
exit($fail ? 1 : 0);
