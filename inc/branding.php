<?php
/** Pangalan at logo ng paaralan: sa login page at sa header ng mga ulat na ipi-print. */
declare(strict_types=1);

const LOGO_MAX_BYTES = 300 * 1024;
const LOGO_TYPES = [IMAGETYPE_PNG => 'image/png', IMAGETYPE_JPEG => 'image/jpeg'];

/** Bersyon (oras ng huling palit) ng logo ng paaralan, o null kung wala. Ligtas kahit wala pa ang table (bago ang upgrade). */
function school_logo_version(int $schoolId): ?string
{
    static $cache = [];
    if (!array_key_exists($schoolId, $cache)) {
        try {
            $v = q('SELECT updated_at FROM school_logos WHERE school_id = ?', [$schoolId])->fetchColumn();
            $cache[$schoolId] = $v ? (string)strtotime((string)$v) : null;
        } catch (Throwable $e) {
            $cache[$schoolId] = null;
        }
    }
    return $cache[$schoolId];
}

/** <img> ng logo, o '' kung wala. */
function school_logo_img(int $schoolId, string $alt, string $class = 'school-logo'): string
{
    $v = school_logo_version($schoolId);
    return $v === null ? '' : '<img class="' . h($class) . '" src="logo.php?school=' . $schoolId . '&amp;v=' . h($v) . '" alt="' . h($alt) . '">';
}

/** Sinusuri ang in-upload na logo. Ibinabalik ang [mime, base64] o isang string na mensahe ng error. */
function read_logo_upload(array $file)
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name'])) { return 'Hindi na-upload ang logo. Subukan muli.'; }
    if ((int)$file['size'] > LOGO_MAX_BYTES) { return 'Masyadong malaki ang logo. Hanggang 300 KB lang.'; }
    $info = @getimagesize($file['tmp_name']);
    if (!$info || !isset(LOGO_TYPES[$info[2]])) { return 'PNG o JPG lang ang tinatanggap na logo.'; }
    if ($info[0] > 2000 || $info[1] > 2000) { return 'Masyadong malaki ang sukat ng logo. Hanggang 2000 x 2000 pixels.'; }
    return [LOGO_TYPES[$info[2]], base64_encode((string)file_get_contents($file['tmp_name']))];
}

/**
 * Letterhead ng mga ulat na sariling gawa ng system (hindi ang opisyal na SF1-SF10): logo, pangalan ng paaralan, at isang linya sa ilalim.
 */
function print_letterhead(int $schoolId, string $schoolName, string $line = ''): void
{
    echo '<div class="letterhead">' . school_logo_img($schoolId, 'Logo ng ' . $schoolName) . '<div><strong>' . h($schoolName) . '</strong>' . ($line !== '' ? '<span>' . h($line) . '</span>' : '') . '</div></div>';
}

/**
 * Paaralang ipapakita sa login page: ang nasa ?s=SCHOOL_ID (DepEd) kung mayroon; ang huling ginamit sa device na ito (cookie);
 * o ang nag-iisang paaralan. Pangalan at logo lang ang kinukuha, walang ibang datos.
 */
function login_school(): ?array
{
    try {
        $code = get_str('s', 20);
        if ($code !== '') {
            $s = q('SELECT id, name, motto FROM schools WHERE school_code = ? ORDER BY id LIMIT 1', [$code])->fetch();
            if ($s) { return $s; }
        }
        $cid = (int)($_COOKIE['egrade_school'] ?? 0);
        if ($cid > 0) {
            $s = q('SELECT id, name, motto FROM schools WHERE id = ?', [$cid])->fetch();
            if ($s) { return $s; }
        }
        $all = q('SELECT id, name, motto FROM schools ORDER BY id LIMIT 2')->fetchAll();
        return count($all) === 1 ? $all[0] : null;
    } catch (Throwable $e) {
        return null;
    }
}
