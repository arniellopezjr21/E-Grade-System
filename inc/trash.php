<?php
/**
 * Recycle Bin: bago burahin ang isang class record, learner o section, kinokopya muna ang lahat ng kaugnay na hanay
 * papunta sa recycle_bin. Sa pag-restore, ibinabalik ang mga hanay na may parehong ID; hindi pinapatungan ang anumang mayroon na.
 * Backup: buong kopya ng database bilang SQL (gzip).
 */
declare(strict_types=1);

/** Mga table na puwedeng i-restore mula sa Recycle Bin, ayon sa tamang pagkakasunod (magulang muna). */
const TRASH_TABLES = ['sections', 'classes', 'enrolments', 'learners', 'items', 'scores', 'grade_overrides', 'school_days', 'attendance',
    'health_records', 'book_issuances', 'sf9_values', 'remedials', 'behavior_logs', 'reading_records'];

function table_exists(string $t): bool
{
    static $all = null;
    if ($all === null) { $all = array_flip(db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)); }
    return isset($all[$t]);
}

function trash_put(string $kind, ?int $schoolId, string $label, array $tables, array $extra = []): int
{
    $u = current_user();
    $payload = json_encode(['tables' => array_filter($tables), 'extra' => $extra], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    q('INSERT INTO recycle_bin (school_id, kind, label, payload, deleted_by, deleted_by_name) VALUES (?,?,?,?,?,?)',
        [$schoolId, $kind, mb_substr($label, 0, 200), $payload, $u['id'] ?? null, $u['full_name'] ?? '']);
    return (int)db()->lastInsertId();
}

/** Class record: kinokopya ang klase, mga learner, gawain, iskor at manual na marka, saka binubura. */
function trash_class(array $class): void
{
    $cid = (int)$class['id'];
    db()->beginTransaction();
    trash_put('class', (int)$class['school_id'], 'Class record: ' . $class['subject'] . ' · ' . trim(grade_label((string)$class['grade_level']) . ' ' . $class['section_label']) . ' · SY ' . $class['school_year'], [
        'classes' => q('SELECT * FROM classes WHERE id = ?', [$cid])->fetchAll(),
        'learners' => q('SELECT * FROM learners WHERE class_id = ?', [$cid])->fetchAll(),
        'items' => q('SELECT * FROM items WHERE class_id = ?', [$cid])->fetchAll(),
        'scores' => q('SELECT s.* FROM scores s JOIN items i ON i.id = s.item_id WHERE i.class_id = ?', [$cid])->fetchAll(),
        'grade_overrides' => q('SELECT * FROM grade_overrides WHERE class_id = ?', [$cid])->fetchAll(),
    ]);
    q('DELETE FROM classes WHERE id = ?', [$cid]);
    db()->commit();
}

/** Isang learner ng class record, kasama ang mga iskor niya. */
function trash_class_learner(array $class, int $learnerId): bool
{
    $l = q('SELECT * FROM learners WHERE id = ? AND class_id = ?', [$learnerId, $class['id']])->fetch();
    if (!$l) { return false; }
    db()->beginTransaction();
    trash_put('learner', (int)$class['school_id'], 'Learner: ' . $l['last_name'] . ', ' . $l['first_name'] . ' · ' . $class['subject'], [
        'learners' => [$l],
        'scores' => q('SELECT * FROM scores WHERE learner_id = ?', [$learnerId])->fetchAll(),
        'grade_overrides' => q('SELECT * FROM grade_overrides WHERE learner_id = ?', [$learnerId])->fetchAll(),
    ]);
    q('DELETE FROM learners WHERE id = ?', [$learnerId]);
    db()->commit();
    return true;
}

/** Mga table na may section_id at student_id (datos ng learner sa loob ng section). */
function section_data_tables(): array
{
    return array_values(array_filter(['attendance', 'health_records', 'book_issuances', 'sf9_values', 'remedials', 'behavior_logs', 'reading_records'], 'table_exists'));
}

/** Learner na inalis sa section: enrolment at ang attendance niya sa section na iyon. */
function trash_enrolment(array $section, array $enrol): void
{
    $st = q('SELECT last_name, first_name FROM students WHERE id = ?', [$enrol['student_id']])->fetch();
    db()->beginTransaction();
    trash_put('enrolment', (int)$section['school_id'], 'Learner sa section: ' . ($st['last_name'] ?? '') . ', ' . ($st['first_name'] ?? '') . ' · ' . section_title($section), [
        'enrolments' => [$enrol],
        'attendance' => q('SELECT * FROM attendance WHERE section_id = ? AND student_id = ?', [$section['id'], $enrol['student_id']])->fetchAll(),
    ]);
    q('DELETE FROM attendance WHERE section_id = ? AND student_id = ?', [$section['id'], $enrol['student_id']]);
    q('DELETE FROM enrolments WHERE id = ?', [$enrol['id']]);
    db()->commit();
}

/** Buong section: enrolment, attendance, health, aklat, values, remedial. Ang mga class record ay nananatili at ikinakabit muli sa pag-restore. */
function trash_section(array $section): void
{
    $sid = (int)$section['id'];
    $tables = ['sections' => q('SELECT * FROM sections WHERE id = ?', [$sid])->fetchAll(), 'enrolments' => q('SELECT * FROM enrolments WHERE section_id = ?', [$sid])->fetchAll(),
        'school_days' => q('SELECT * FROM school_days WHERE section_id = ?', [$sid])->fetchAll()];
    foreach (section_data_tables() as $t) { $tables[$t] = q("SELECT * FROM `$t` WHERE section_id = ?", [$sid])->fetchAll(); }
    db()->beginTransaction();
    trash_put('section', (int)$section['school_id'], 'Section: ' . section_title($section) . ' · SY ' . $section['school_year'], $tables,
        ['relink_classes' => q('SELECT id FROM classes WHERE section_id = ?', [$sid])->fetchAll(PDO::FETCH_COLUMN)]);
    q('DELETE FROM sections WHERE id = ?', [$sid]);
    db()->commit();
}

/**
 * Ibinabalik ang isang laman ng Recycle Bin. Hindi pinapatungan ang mga hanay na mayroon na (nilalaktawan).
 * Ibinabalik ang [naibalik, nilaktawan] o string na mensahe ng error (walang nabago).
 */
function trash_restore(array $bin)
{
    $data = json_decode((string)$bin['payload'], true);
    if (!is_array($data) || empty($data['tables'])) { return 'Hindi mabasa ang laman nito.'; }
    $done = 0;
    $skip = 0;
    $first = true;
    db()->beginTransaction();
    try {
        foreach (TRASH_TABLES as $t) {
            if (empty($data['tables'][$t]) || !table_exists($t)) { continue; }
            $cols = array_flip(db()->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_COLUMN));
            foreach ($data['tables'][$t] as $row) {
                $row = array_intersect_key((array)$row, $cols);   // mga column lang na umiiral pa
                if (!$row) { continue; }
                try {
                    q("INSERT INTO `$t` (`" . implode('`,`', array_keys($row)) . '`) VALUES (' . in_marks($row) . ')', array_values($row));
                    $done++;
                } catch (PDOException $e) {
                    if ($first || $e->getCode() !== '23000') { throw $e; }
                    $skip++;   // may kapareho na, o wala na ang pinagkakabitan (hal. binurang gawain): laktawan
                }
                $first = false;
            }
        }
        foreach ((array)($data['extra']['relink_classes'] ?? []) as $cid) {
            $sec = $data['tables']['sections'][0]['id'] ?? 0;
            q('UPDATE classes SET section_id = ? WHERE id = ? AND section_id IS NULL', [(int)$sec, (int)$cid]);
        }
        q('DELETE FROM recycle_bin WHERE id = ?', [$bin['id']]);
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        return $e instanceof PDOException && $e->getCode() === '23000'
            ? 'Hindi maibalik: may kapareho na nito ngayon (hal. parehong pangalan ng section), o wala na ang paaralan, teacher o learner na pinagkakabitan nito.'
            : 'Hindi maibalik dahil sa error. Walang nabago.';
    }
    return [$done, $skip];
}

/** Buong database bilang SQL (para sa phpMyAdmin). Hindi kasama ang mismong table ng mga backup. */
function backup_sql(): array
{
    $pdo = db();
    $out = "-- " . APP_NAME . " v" . APP_VERSION . " backup " . date('Y-m-d H:i:s') . "\n-- Para i-restore: i-import sa phpMyAdmin sa database na may parehong mga table.\nSET FOREIGN_KEY_CHECKS=0;\nSET NAMES utf8mb4;\n";
    $n = 0;
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        if ($t === 'backups') { continue; }
        $out .= "\nDELETE FROM `$t`;\n";
        $st = $pdo->query("SELECT * FROM `$t`");
        $buf = [];
        $cols = null;
        while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            $cols = $cols ?? '`' . implode('`,`', array_keys($row)) . '`';
            $buf[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $row)) . ')';
            $n++;
            if (count($buf) >= 200) { $out .= "INSERT INTO `$t` ($cols) VALUES\n" . implode(",\n", $buf) . ";\n"; $buf = []; }
        }
        if ($buf) { $out .= "INSERT INTO `$t` ($cols) VALUES\n" . implode(",\n", $buf) . ";\n"; }
    }
    return [$out . "\nSET FOREIGN_KEY_CHECKS=1;\n", $n];
}

/** Gumagawa at nag-iimbak ng backup. Ibinabalik ang id, o 0 kapag masyadong malaki para maimbak (i-download na lang). */
function backup_store(string $kind, string $by): int
{
    [$sql, $n] = backup_sql();
    $gz = gzencode($sql, 6);
    if (strlen($gz) > 6000000) { return 0; }
    q('INSERT INTO backups (kind, n_rows, bytes, payload, created_by_name) VALUES (?,?,?,?,?)', [$kind, $n, strlen($gz), $gz, $by]);
    $id = (int)db()->lastInsertId();
    // Itago lang ang 7 pinakabagong araw-araw at 10 pinakabagong manual
    foreach (['daily' => 7, 'manual' => 10] as $k => $keep) {
        $old = q('SELECT id FROM backups WHERE kind = ? ORDER BY id DESC LIMIT 100 OFFSET ' . $keep, [$k])->fetchAll(PDO::FETCH_COLUMN);
        if ($old) { q('DELETE FROM backups WHERE id IN (' . in_marks($old) . ')', $old); }
    }
    return $id;
}

/** Araw-araw na backup: ginagawa sa unang bukas ng Dashboard ng SuperAdmin o School Head kada araw. Tahimik kapag pumalya. */
function backup_daily_if_due(array $u): void
{
    try {
        if (!table_exists('backups')) { return; }
        $last = db()->query("SELECT MAX(created_at) FROM backups WHERE kind = 'daily'")->fetchColumn();
        if ($last && substr((string)$last, 0, 10) === date('Y-m-d')) { return; }
        backup_store('daily', 'Kusang backup (' . $u['full_name'] . ')');
    } catch (Throwable $e) {
        error_log('E-Grade daily backup: ' . $e->getMessage());
    }
}
