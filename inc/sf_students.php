<?php
/** Learner master data: mga field, validation, at pag-save. Gamit ng form at ng import. */
declare(strict_types=1);

/** key => [label sa SF1, pinakamahabang haba] ayon sa pagkakasunod ng mga column sa import. */
function student_fields(): array
{
    return [
        'lrn' => ['LRN', 12], 'last_name' => ['Last Name', 80], 'first_name' => ['First Name', 80], 'middle_name' => ['Middle Name', 80],
        'name_ext' => ['Name Ext.', 10], 'sex' => ['Sex (M/F)', 6], 'birthdate' => ['Birth Date (mm/dd/yyyy)', 10],
        'birth_place' => ['Birth Place (Province)', 80], 'mother_tongue' => ['Mother Tongue', 60], 'ip_group' => ['IP (Ethnic Group)', 60],
        'religion' => ['Religion', 60], 'addr_street' => ['House #/ Street/ Sitio/ Purok', 120], 'addr_barangay' => ['Barangay', 80],
        'addr_city' => ['Municipality/ City', 80], 'addr_province' => ['Province', 80], 'father_name' => ["Father's Name", 150],
        'mother_maiden_name' => ["Mother's Maiden Name", 150], 'guardian_name' => ['Guardian Name', 150],
        'guardian_relationship' => ['Relationship', 40], 'contact_no' => ['Contact Number', 40],
        'learning_modality' => ['Learning Modality', 40], 'remarks' => ['Remarks', 255],
    ];
}

/**
 * Nililinis at sinusuri ang datos ng isang learner.
 * Ibinabalik ang [malinis na datos, mga error (field => mensahe)].
 */
function validate_student(array $in, int $schoolId, int $excludeId = 0): array
{
    $d = [];
    $err = [];
    foreach (student_fields() as $k => [$label, $max]) {
        $d[$k] = mb_substr(trim((string)($in[$k] ?? '')), 0, $k === 'lrn' ? 40 : $max);
    }
    $d['lrn'] = preg_replace('/[\s-]/', '', $d['lrn']);
    if (!preg_match('/^\d{12}$/', $d['lrn'])) {
        $err['lrn'] = 'Dapat eksaktong 12 numero ang LRN.';
    } elseif (q('SELECT 1 FROM students WHERE school_id = ? AND lrn = ? AND id <> ?', [$schoolId, $d['lrn'], $excludeId])->fetch()) {
        $err['lrn'] = 'May ibang mag-aaral na sa paaralang ito na may ganitong LRN.';
    }
    if ($d['last_name'] === '') { $err['last_name'] = 'Ilagay ang apelyido.'; }
    if ($d['first_name'] === '') { $err['first_name'] = 'Ilagay ang pangalan.'; }
    $sex = strtoupper(substr($d['sex'], 0, 1));
    if ($sex === 'L') { $sex = 'M'; } // Lalaki
    if ($sex === 'B') { $sex = 'F'; } // Babae
    if ($sex !== 'M' && $sex !== 'F') { $err['sex'] = 'Ilagay ang M o F.'; }
    $d['sex'] = $sex;
    if ($d['birthdate'] === '') {
        $d['birthdate'] = null;
    } else {
        $bd = valid_date($d['birthdate']);
        if (!$bd || $bd > date('Y-m-d') || $bd < '1950-01-01') {
            $err['birthdate'] = 'Hindi wastong petsa ng kapanganakan (mm/dd/yyyy).';
        }
        $d['birthdate'] = $bd;
    }
    return [$d, $err];
}

function save_student(array $d, int $schoolId, int $id = 0): int
{
    $cols = array_keys(student_fields());
    $vals = array_map(fn($c) => $d[$c], $cols);
    if ($id) {
        q('UPDATE students SET ' . implode(' = ?, ', $cols) . ' = ? WHERE id = ? AND school_id = ?', [...$vals, $id, $schoolId]);
        // Para tugma ang pangalan sa mga naka-link na class record
        q('UPDATE learners SET last_name = ?, first_name = ?, middle_name = ?, sex = ? WHERE student_id = ?',
            [$d['last_name'], $d['first_name'], $d['middle_name'], $d['sex'], $id]);
        return $id;
    }
    q('INSERT INTO students (school_id, ' . implode(', ', $cols) . ') VALUES (?' . str_repeat(',?', count($cols)) . ')', [$schoolId, ...$vals]);
    return (int)db()->lastInsertId();
}

/** Sinusuri ang status at petsa ng enrolment. Ibinabalik ang [datos, error]. */
function validate_enrolment(string $status, ?string $date, string $remarks, array $syInfo, ?string $dateEnrolled = null): array
{
    $codes = sf_config()['enrol_status'];
    $err = [];
    if (!isset($codes[$status])) {
        return [[], ['status' => 'Pumili ng status.']];
    }
    $d = valid_date($date);
    $isEntry = in_array($status, ['transferred_in', 'late_enrolee'], true);
    $isExit = in_array($status, ['transferred_out', 'dropped', 'nls'], true);
    if (($isEntry || $isExit) && !$d) {
        $err['effective_date'] = 'Ilagay ang petsa kung kailan ito nagkabisa.';
    } elseif ($d && ($d < $syInfo['start'] || $d > $syInfo['end'])) {
        $err['effective_date'] = 'Dapat nasa loob ng school year (' . fmt_date($syInfo['start']) . ' hanggang ' . fmt_date($syInfo['end']) . ').';
    } elseif ($isExit && $dateEnrolled && $d < $dateEnrolled) {
        $err['effective_date'] = 'Hindi puwedeng mas maaga sa petsa ng pag-enrol (' . fmt_date($dateEnrolled) . ').';
    }
    if ($isExit && trim($remarks) === '') {
        $err['remarks'] = $status === 'dropped' ? 'Ilagay ang dahilan ng pag-drop.' : ($status === 'nls' ? 'Ilagay ang dahilan.' : 'Ilagay ang paaralang lilipatan.');
    }
    return [['status' => $status, 'date' => $d, 'remarks' => mb_substr(trim($remarks), 0, 255),
        'entry_code' => $isEntry ? $codes[$status][1] : null], $err];
}
