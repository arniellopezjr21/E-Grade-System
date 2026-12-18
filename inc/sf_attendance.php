<?php
/** Attendance: paglo-load ng datos at ang mga computation ng SF2/SF4 (ayon sa formula sa opisyal na form). */
declare(strict_types=1);

/** Lahat ng Lunes-Biyernes ng buwan ('YYYY-MM'). */
function month_weekdays(string $ym): array
{
    $out = [];
    $d = new DateTimeImmutable($ym . '-01');
    $n = (int)$d->format('t');
    for ($i = 0; $i < $n; $i++) {
        $x = $d->modify("+$i day");
        if ((int)$x->format('N') <= 5) {
            $out[] = $x->format('Y-m-d');
        }
    }
    return $out;
}

function valid_month(string $ym): bool
{
    return (bool)preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym);
}

/**
 * School days at attendance ng maraming section sa isang hanay ng petsa (dalawang query lang).
 * Ibinabalik ang ['days' => [section => [petsa, ...]], 'att' => [section => [student => [petsa => status]]]].
 */
function att_load(array $sectionIds, string $from, string $to): array
{
    $days = [];
    $att = [];
    if (!$sectionIds) {
        return ['days' => $days, 'att' => $att];
    }
    $in = in_marks($sectionIds);
    foreach (q("SELECT section_id, day FROM school_days WHERE section_id IN ($in) AND day BETWEEN ? AND ? ORDER BY day", [...$sectionIds, $from, $to]) as $r) {
        $days[(int)$r['section_id']][] = $r['day'];
    }
    foreach (q("SELECT section_id, student_id, att_date, status FROM attendance WHERE section_id IN ($in) AND att_date BETWEEN ? AND ? AND status <> 'present'", [...$sectionIds, $from, $to]) as $r) {
        $att[(int)$r['section_id']][(int)$r['student_id']][$r['att_date']] = $r['status'];
    }
    return ['days' => $days, 'att' => $att];
}

/** Petsa kung saan magsisimula ang pagtingin sa "5 magkakasunod na absent" (kasama ang dulo ng nakaraang buwan). */
function att_lookback(string $ym): string
{
    return (new DateTimeImmutable($ym . '-01'))->modify('-21 days')->format('Y-m-d');
}

/**
 * Mga bilang ng SF2 para sa isang section at buwan.
 * $learners: mula sa section_learners(); $days: school days (kasama ang lookback); $att: [student => [petsa => status]].
 */
function sf2_compute(array $learners, array $days, array $att, string $ym, array $syInfo): array
{
    $start = $ym . '-01';
    $end = date('Y-m-t', strtotime($start));
    $monthDays = array_values(array_filter($days, fn($d) => $d >= $start && $d <= $end));
    $nDays = count($monthDays);
    $zero = ['M' => 0, 'F' => 0, 'T' => 0];
    $sum = [
        'enrol_bosy' => $zero, 'late_month' => $zero, 'registered' => $zero, 'total_attendance' => $zero,
        'consec5' => $zero, 'drop_month' => $zero, 'drop_prev' => $zero, 'to_month' => $zero, 'to_prev' => $zero,
        'ti_month' => $zero, 'ti_prev' => $zero,
    ];
    $perDay = [];
    foreach ($monthDays as $d) {
        $perDay[$d] = $zero;
    }
    $rows = [];
    $consecNames = [];
    $add = function (string $key, string $sex) use (&$sum): void {
        $sum[$key][$sex]++;
        $sum[$key]['T']++;
    };
    foreach ($learners as $l) {
        $sx = $l['sex'];
        $mine = $att[(int)$l['id']] ?? [];
        $absent = 0;
        $tardy = 0;
        foreach ($monthDays as $d) {
            if (!enrol_active_on($l, $d)) {
                continue;
            }
            $st = $mine[$d] ?? 'present';
            if ($st === 'absent') {
                $absent++;
            } else {
                $perDay[$d][$sx]++;
                $perDay[$d]['T']++;
                $sum['total_attendance'][$sx]++;
                $sum['total_attendance']['T']++;
                if ($st === 'tardy') {
                    $tardy++;
                }
            }
        }
        // SF2 (DO 4 s.2014): magkakasunod na school day na absent, default 5 (maaaring nagsimula noong nakaraang buwan)
        $needRun = grading_rules()['sf2_consecutive_absences'];
        $run = 0;
        $flag = false;
        foreach ($days as $d) {
            if ($d > $end) {
                break;
            }
            $run = (enrol_active_on($l, $d) && ($mine[$d] ?? '') === 'absent') ? $run + 1 : 0;
            if ($run >= $needRun && $d >= $start) {
                $flag = true;
            }
        }
        if ($flag) {
            $add('consec5', $sx);
            $consecNames[] = person_name($l);
        }
        if (enrol_active_on($l, $syInfo['first_friday'])) {
            $add('enrol_bosy', $sx);
        }
        if (enrol_active_on($l, $end)) {
            $add('registered', $sx);
        }
        $inMonth = fn(?string $d) => $d !== null && $d >= $start && $d <= $end;
        $before = fn(?string $d) => $d !== null && $d < $start;
        if ($l['entry_code'] === 'LE' && $inMonth($l['date_enrolled'])) {
            $add('late_month', $sx);
        }
        if ($l['entry_code'] === 'T/I') {
            if ($inMonth($l['date_enrolled'])) { $add('ti_month', $sx); } elseif ($before($l['date_enrolled'])) { $add('ti_prev', $sx); }
        }
        if ($l['status'] === 'dropped' || $l['status'] === 'nls') {   // NLS (No Longer in School) ay binibilang kasama ng dropped out sa SF2
            if ($inMonth($l['effective_date'])) { $add('drop_month', $sx); } elseif ($before($l['effective_date'])) { $add('drop_prev', $sx); }
        }
        if ($l['status'] === 'transferred_out') {
            if ($inMonth($l['effective_date'])) { $add('to_month', $sx); } elseif ($before($l['effective_date'])) { $add('to_prev', $sx); }
        }
        $rows[(int)$l['id']] = ['absent' => $absent, 'tardy' => $tardy];
    }
    $calc = [];
    foreach (['M', 'F', 'T'] as $k) {
        $ada = sf2_ada(array_column($perDay, $k), $nDays);
        $calc['ada'][$k] = $ada;
        $calc['pct_att'][$k] = sf2_pct_attendance($ada, $sum['registered'][$k]);
        $calc['pct_enrol'][$k] = sf2_pct_enrolment($sum['registered'][$k], $sum['enrol_bosy'][$k]);
    }
    return ['month_days' => $monthDays, 'n_days' => $nDays, 'rows' => $rows, 'per_day' => $perDay, 'sum' => $sum,
        'calc' => $calc, 'consec_names' => $consecNames, 'start' => $start, 'end' => $end];
}

/**
 * Attendance kada buwan ng buong school year para sa SF9:
 * ['months' => ['YYYY-MM' => bilang ng school days], 'students' => [id => ['YYYY-MM' => ['days' =>, 'absent' =>, 'tardy' =>]]]].
 */
function att_year_summary(int $sectionId, array $learners, array $syInfo): array
{
    $data = att_load([$sectionId], $syInfo['start'], $syInfo['end']);
    $days = $data['days'][$sectionId] ?? [];
    $att = $data['att'][$sectionId] ?? [];
    $months = [];
    foreach (array_keys(sy_months($syInfo)) as $ym) {
        $months[$ym] = 0;
    }
    foreach ($days as $d) {
        $months[substr($d, 0, 7)] = ($months[substr($d, 0, 7)] ?? 0) + 1;
    }
    $students = [];
    foreach ($learners as $l) {
        $id = (int)$l['id'];
        foreach ($days as $d) {
            if (!enrol_active_on($l, $d)) {
                continue;
            }
            $ym = substr($d, 0, 7);
            $students[$id][$ym] ??= ['days' => 0, 'absent' => 0, 'tardy' => 0];
            $students[$id][$ym]['days']++;
            $st = $att[$id][$d] ?? 'present';
            if ($st !== 'present') {
                $students[$id][$ym][$st]++;
            }
        }
    }
    return ['months' => $months, 'students' => $students];
}
