<?php
/** SF10: pinagsasama ang lahat ng school year ng isang LRN sa system at ang mga record na mano-manong na-encode. */
declare(strict_types=1);

function sf10_eligibility_fields(): array
{
    return ['completer' => 'Completer (hal. Elementary School Completer)', 'gen_avg' => 'General Average', 'citation' => 'Citation (if any)',
        'school_name' => 'Name of School', 'school_id' => 'School ID', 'school_address' => 'Address of School',
        'other_credential' => 'Other Credential Presented (PEPT Passer / ALS A & E Passer / Others)', 'rating' => 'Rating',
        'exam_date' => 'Date of Examination/Assessment (mm/dd/yyyy)', 'testing_center' => 'Name and Address of Testing Center'];
}

/**
 * Mga scholastic record ng learner, nakaayos ayon sa school year.
 * Bawat block: school, school_code, district, division, region, grade, section, sy, adviser, rows, ga, remedials, manual.
 * rows: [learning area, [t1, t2, t3], final, remarks, bahagi?]
 */
function sf10_records(array $student): array
{
    $cfg = sf_config();
    $blocks = [];
    $ids = q('SELECT id FROM students WHERE lrn = ?', [$student['lrn']])->fetchAll(PDO::FETCH_COLUMN);
    $in = in_marks($ids);
    $enrols = q("SELECT e.student_id, se.*, sc.name AS school_name, sc.school_code, sc.district, sc.division, sc.region, sc.settings AS school_settings,
                        u.full_name AS adviser_name
                 FROM enrolments e JOIN sections se ON se.id = e.section_id JOIN schools sc ON sc.id = se.school_id
                 LEFT JOIN users u ON u.id = se.adviser_id WHERE e.student_id IN ($in)", $ids)->fetchAll();
    foreach ($enrols as $sec) {
        $stId = (int)$sec['student_id'];
        $g = sf_grades([$sec], grading_settings('k12', $sec['school_settings']), null, $stId)[(int)$sec['id']];
        $s = $g['students'][$stId] ?? null;
        $rows = [];
        foreach ($g['areas'] as $a) {
            $x = $s['areas'][$a['name']];
            $rows[] = [$a['name'], array_map('show_grade', array_values($x['terms'])), show_grade($x['final']),
                $x['final'] === null ? '' : ($x['final'] >= $cfg['passing'] ? 'Passed' : 'Failed'), false];
            foreach ($x['components'] as $cn => $part) {
                $rows[] = [$cn, array_map('show_grade', array_values($part['terms'])), show_grade($part['final']), '', true];
            }
        }
        $remedials = [];
        foreach (q('SELECT * FROM remedials WHERE section_id = ? AND student_id = ? ORDER BY learning_area', [$sec['id'], $stId]) as $r) {
            $final = $s['areas'][$r['learning_area']]['final'] ?? null;
            $re = ($final !== null && $r['remedial_mark'] !== null) ? (int)round(($final + (float)$r['remedial_mark']) / 2) : null;
            $remedials[] = ['area' => $r['learning_area'], 'from' => $r['date_from'], 'to' => $r['date_to'], 'final' => show_grade($final),
                'mark' => $r['remedial_mark'] === null ? '' : (string)(int)round((float)$r['remedial_mark']), 'recomputed' => show_grade($re),
                'remarks' => $re === null ? '' : ($re >= $cfg['passing'] ? 'Passed' : 'Failed')];
        }
        $blocks[] = ['school' => $sec['school_name'], 'school_code' => $sec['school_code'], 'district' => $sec['district'], 'division' => $sec['division'],
            'region' => $sec['region'], 'grade' => $sec['grade_level'], 'section' => $sec['name'], 'sy' => $sec['school_year'],
            'adviser' => $sec['adviser_name'] ?? '', 'rows' => $rows, 'ga' => show_grade($s['ga_round'] ?? null),
            'action' => !empty($s['action']) ? $cfg['actions'][$s['action']] : '', 'remedials' => $remedials, 'manual' => false, 'missing' => $g['missing']];
    }
    foreach (q("SELECT * FROM sf10_external WHERE student_id IN ($in)", $ids) as $x) {
        $rows = [];
        foreach (json_decode((string)$x['grades'], true) ?: [] as $r) {
            $rows[] = [(string)($r[0] ?? ''), [(string)($r[1] ?? ''), (string)($r[2] ?? ''), (string)($r[3] ?? '')], (string)($r[4] ?? ''), (string)($r[5] ?? ''), false];
        }
        $blocks[] = ['school' => $x['school_name'], 'school_code' => $x['school_code'], 'district' => $x['district'], 'division' => $x['division'],
            'region' => $x['region'], 'grade' => $x['grade_level'], 'section' => $x['section_name'], 'sy' => $x['school_year'], 'adviser' => $x['adviser_name'],
            'rows' => $rows, 'ga' => $x['general_average'], 'action' => '', 'remedials' => [], 'manual' => true, 'missing' => [], 'external_id' => (int)$x['id']];
    }
    usort($blocks, fn($a, $b) => [$a['sy'], grade_sort($a['grade'])] <=> [$b['sy'], grade_sort($b['grade'])]);
    return $blocks;
}
