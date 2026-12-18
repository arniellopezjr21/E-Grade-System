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

/* ---------- Mga patakaran: hand-computed na halimbawa ---------- */
$R = rule_defaults();
// PS, WS, Initial (DO 8 s.2015). WW 145/160, PT 100/120, QA 40/50; bigat 30/50/20
eq('PS WW 145/160', round(percentage_score(145, 160), 4), 90.625);
eq('PS PT 100/120', round(percentage_score(100, 120), 4), 83.3333);
eq('PS QA 40/50', percentage_score(40, 50), 80.0);
eq('PS walang HPS', percentage_score(5, 0), null);
eq('WS WW 90.625 x 30%', round(weighted_score(90.625, 30), 4), 27.1875);
eq('WS PT 83.3333 x 50%', round(weighted_score(100 / 120 * 100, 50), 4), 41.6667);
eq('WS QA 80 x 20%', weighted_score(80, 20), 16.0);
eq('Initial = 27.1875 + 41.6667 + 16', round(initial_grade([27.1875, 41.666667, 16.0]), 2), 84.85);
// Transmutation: 75 + floor((IG-60)/1.6); 60 + floor(IG/4)
eq('transmute 84.85 -> 75+floor(15.53)=90', transmute(84.85), 90);
eq('transmute 100', transmute(100), 100);
eq('transmute 99.99 -> 99', transmute(99.99), 99);
eq('transmute 98.40 -> 75+24=99', transmute(98.40), 99);
eq('transmute 98.39 -> 98', transmute(98.39), 98);
eq('transmute 61.59 -> 75', transmute(61.59), 75);
eq('transmute 61.60 -> 76', transmute(61.60), 76);
eq('transmute 60 -> 75', transmute(60), 75);
eq('transmute 59.99 -> 60+14=74', transmute(59.99), 74);
eq('transmute 56 -> 74', transmute(56), 74);
eq('transmute 55.99 -> 73', transmute(55.99), 73);
eq('transmute 4 -> 61', transmute(4), 61);
eq('transmute 0 -> 60', transmute(0), 60);
// Final at General Average
eq('final (85+86+88)/3=86.33 -> 86', final_grade([85, 86, 88]), 86);
eq('final (89+90+90)/3=89.67 -> 90', final_grade([89, 90, 90]), 90);
eq('final x.5 pataas: (84+85)/2=84.5 -> 85', final_grade([84, 85]), 85);
eq('final kulang ang term', final_grade([85, null, 88]), null);
eq('GA (90+85+88+92+79+84+91+87)/8=87 -> 87', general_average([90, 85, 88, 92, 79, 84, 91, 87]), 87);
eq('GA kulang', general_average([90, null]), null);
// MAPEH: (88+90+85+92)/4 = 88.75 -> 89; iisang learning area sa GA
$mapeh = average_grade([88, 90, 85, 92]);
eq('MAPEH 88.75 -> 89', $mapeh, 89);
eq('GA na may MAPEH bilang isa: (90+86+89)/3=88.33 -> 88', general_average([90, 86, $mapeh]), 88);
// Descriptor (DO 8 s.2015)
foreach ([[100, 'Outstanding'], [90, 'Outstanding'], [89, 'Very Satisfactory'], [85, 'Very Satisfactory'], [84, 'Satisfactory'], [80, 'Satisfactory'], [79, 'Fairly Satisfactory'], [75, 'Fairly Satisfactory'], [74, 'Did Not Meet Expectations'], [60, 'Did Not Meet Expectations']] as [$g, $d]) {
    eq("descriptor $g", descriptor_for($g, $R)[0], $d);
}
eq('descriptor null', descriptor_for(null, $R)[0], '');
// Promotion
eq('promotion: lahat pasado', promotion_status([75, 80, 90], $R), 'promoted');
eq('promotion: 1 bagsak', promotion_status([74, 80, 90], $R), 'remedial');
eq('promotion: 2 bagsak', promotion_status([74, 70, 90, 88], $R), 'remedial');
eq('promotion: 3 bagsak', promotion_status([74, 70, 65, 88], $R), 'retained');
eq('promotion: kulang', promotion_status([74, null], $R), null);
eq('promotion: ibang threshold (hanggang 1 lang)', promotion_status([74, 70, 90], ['max_failed_for_remedial' => 1] + $R), 'retained');
// Honors (DO 36 s.2016) na may pinakamababang marka kada subject (default 85)
eq('honors 89', honors_for(89, [89, 89], $R), '');
eq('honors 90', honors_for(90, [90, 90], $R), 'With Honors');
eq('honors 94', honors_for(94, [94, 94], $R), 'With Honors');
eq('honors 95', honors_for(95, [95, 95], $R), 'With High Honors');
eq('honors 97', honors_for(97, [97, 97], $R), 'With High Honors');
eq('honors 98', honors_for(98, [98, 98], $R), 'With Highest Honors');
eq('honors 100', honors_for(100, [100, 100], $R), 'With Highest Honors');
eq('honors: may 84 na subject', honors_for(93, [98, 97, 84], $R), '');
eq('honors: eksaktong 85 ang pinakamababa', honors_for(93, [98, 96, 85], $R), 'With Honors');
eq('honors: walang kondisyon kapag 0', honors_for(93, [98, 97, 84], ['honors_min_subject' => 0] + $R), 'With Honors');
eq('honors: kulang ang marka', honors_for(93, [98, null], $R), '');
// Ranggo: tabla
eq('ranggo skip 1,1,3', rank_grades(['a' => 95, 'b' => 95, 'c' => 90], 'skip'), ['a' => 1, 'b' => 1, 'c' => 3]);
eq('ranggo dense 1,1,2', rank_grades(['a' => 95, 'b' => 95, 'c' => 90], 'dense'), ['a' => 1, 'b' => 1, 'c' => 2]);
eq('ranggo kada kasarian', rank_within(['a' => 95, 'b' => 90, 'c' => 97, 'd' => 90, 'e' => null], ['a' => 'M', 'b' => 'M', 'c' => 'F', 'd' => 'F', 'e' => 'F']), ['a' => 1, 'b' => 2, 'c' => 1, 'd' => 2]);
// SF2: 3 school days, pumasok 28, 30, 29; registered 30; enrolment sa 1st Friday 32
$ada = sf2_ada([28, 30, 29], 3);
eq('SF2 ADA 87/3 = 29', $ada, 29.0);
eq('SF2 % enrolment 30/32 = 93.75', sf2_pct_enrolment(30, 32), 93.75);
eq('SF2 % attendance 29/30 = 96.67', round(sf2_pct_attendance($ada, 30), 2), 96.67);
eq('SF2 walang school day', sf2_ada([], 0), null);
eq('SF2 walang registered', sf2_pct_attendance(29.0, 0), null);
eq('SF2 sunod-sunod na absent: 5', longest_absence_run([false, true, true, true, true, true, false]), 5);
eq('SF2 naputol sa ika-4', longest_absence_run([true, true, true, true, false, true]), 4);
eq('SF2 default na bilang', $R['sf2_consecutive_absences'], 5);
// SF8: BMI 34 kg, 1.43 m -> 34 / 2.0449 = 16.63
eq('BMI 34/1.43^2', round(bmi_value(34, 1.43), 2), 16.63);
eq('BMI walang tangkad', bmi_value(34, 0), null);
require __DIR__ . '/../inc/who.php';
$t = who_table();
// Median ng reference = z-score na 0 (lalaki, 120 buwan)
[$l, $m, $sd] = $t['bmi']['M'][120];
eq('WHO: z = 0 sa median', round(who_z($m, $l, $m, $sd), 6), 0.0);
// Sa +1 SD: M * (1 + L*S*1)^(1/L)
eq('WHO: z = 1 sa +1 SD', round(who_z($m * pow(1 + $l * $sd, 1 / $l), $l, $m, $sd), 6), 1.0);
eq('WHO: z = -2 sa -2 SD', round(who_z($m * pow(1 - 2 * $l * $sd, 1 / $l), $l, $m, $sd), 6), -2.0);
[$hl, $hm, $hs] = $t['hfa']['F'][120];
$w = who_assess('F', '2016-06-15', '2026-06-15', round($m * 1.0, 2) * ($hm / 100) ** 2, $hm / 100);
eq('WHO: edad sa buwan', $w['age_months'], 120);
eq('WHO: tangkad sa median = Normal', $w['hfa_category'], 'Normal');
$sev = who_assess('M', '2016-06-15', '2026-06-15', 18, 1.38);   // BMI 9.45, napakababa
eq('WHO: BMI 9.45 sa 10 taon = Severely Wasted', $sev['bmi_category'], 'Severely Wasted');
$ob = who_assess('M', '2016-06-15', '2026-06-15', 60, 1.38);    // BMI 31.5
eq('WHO: BMI 31.5 sa 10 taon = Obese', $ob['bmi_category'], 'Obese');
eq('WHO: tangkad 1.10 m sa 10 taon = Severely Stunted', who_assess('M', '2016-06-15', '2026-06-15', 20, 1.10)['hfa_category'], 'Severely Stunted');
eq('WHO: walang birthdate = walang kategorya', who_assess('M', null, '2026-06-15', 30, 1.3)['bmi_category'], '');
// MPS: raw 30, 40, 45, 25 sa 50 aytem -> mean 35, MPS 70; 75% ng 50 = 37.5 -> 2 ang umabot
$mp = mps_stats([30, 40, 45, 25, null], 50);
eq('MPS mean', $mp['mean'], 35.0);
eq('MPS 35/50', $mp['mps'], 70.0);
eq('MPS median (30+40)/2', $mp['median'], 35.0);
eq('MPS SD sqrt(62.5)', round($mp['sd'], 4), 7.9057);
eq('MPS umabot sa 75%', $mp['passed'], 2);
eq('MPS % umabot', $mp['pass_pct'], 50.0);
eq('MPS eksaktong 75% ay pasado', mps_stats([37.5], 50)['passed'], 1);
eq('MPS walang aytem', mps_stats([10], 0)['mps'], null);
// Phil-IRI
eq('Phil-IRI 97/80', philiri_level(97, 80, $R), 'Independent');
eq('Phil-IRI 96/80', philiri_level(96, 80, $R), 'Instructional');
eq('Phil-IRI 97/79', philiri_level(97, 79, $R), 'Instructional');
eq('Phil-IRI 90/59', philiri_level(90, 59, $R), 'Instructional');
eq('Phil-IRI 89/100', philiri_level(89, 100, $R), 'Frustration');
eq('Phil-IRI 100/58', philiri_level(100, 58, $R), 'Frustration');
eq('Phil-IRI kulang', philiri_level(95, null, $R), '');
// SF9 observed values
eq('values AO', valid_value_mark('AO'), true);
eq('values so (maliit na titik)', valid_value_mark('so'), true);
eq('values RO NO', valid_value_mark('RO') && valid_value_mark('NO'), true);
eq('values mali', valid_value_mark('XX'), false);
eq('values 4 na marka', array_keys(value_marks()), ['AO', 'SO', 'RO', 'NO']);
// Settings: maling halaga ay hindi tinatanggap; tamang halaga ay pumapalit
$m2 = rules_merge(['passing' => 'abc', 'rank_tie' => 'dense', 'honors_min_subject' => 80, 'descriptors' => [[0, 74, 'Bagsak'], [75, 100, 'Pasado', 'P'], ['x']], 'actions' => ['remedial' => 'SUMMER REMEDIAL CLASS']]);
eq('settings: maling passing = default', $m2['passing'], 75);
eq('settings: rank_tie', $m2['rank_tie'], 'dense');
eq('settings: honors_min_subject', $m2['honors_min_subject'], 80);
eq('settings: descriptor mula sa settings', descriptor_for(80, $m2), ['Pasado', 'P']);
eq('settings: label ng remedial', $m2['actions']['remedial'], 'SUMMER REMEDIAL CLASS');
eq('settings: hindi nagalaw ang promoted', $m2['actions']['promoted'], 'PROMOTED');

echo $fail ? "$fail ANG BUMAGSAK, $pass ang pumasa.\n" : "$pass ang pumasa.\n";
exit($fail ? 1 : 0);
