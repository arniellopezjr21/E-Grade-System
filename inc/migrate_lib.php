<?php
/** Pagpapatakbo ng mga migration (install/migrations/NNN_pangalan.sql), isang beses lang bawat isa. */
declare(strict_types=1);

function migration_files(): array
{
    $files = glob(dirname(__DIR__) . '/install/migrations/*.sql') ?: [];
    sort($files);
    $out = [];
    foreach ($files as $f) {
        $out[basename($f, '.sql')] = $f;
    }
    return $out;
}

function ensure_migrations_table(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
        name VARCHAR(100) NOT NULL PRIMARY KEY,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
}

function applied_migrations(PDO $pdo): array
{
    return $pdo->query('SELECT name FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
}

function mark_migration(PDO $pdo, string $name): void
{
    $pdo->prepare('INSERT IGNORE INTO migrations (name) VALUES (?)')->execute([$name]);
}

/** Hinahati ang SQL file sa mga statement (walang stored procedure sa mga migration natin). */
function split_sql(string $sql): array
{
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    return array_values(array_filter(array_map('trim', preg_split('/;\s*(\r?\n|$)/', $sql))));
}

/**
 * Pinapatakbo ang isang SQL file. Nilalaktawan ang "naroon na" (table, column, index, foreign key)
 * para ligtas ulitin kapag naputol ang naunang pagtakbo. Ibinabalik ang bilang ng [ginawa, nilaktawan].
 */
function run_sql_file(PDO $pdo, string $file): array
{
    $done = 0;
    $skipped = 0;
    foreach (split_sql((string)file_get_contents($file)) as $stmt) {
        try {
            $pdo->exec($stmt);
            $done++;
        } catch (PDOException $e) {
            $code = (int)($e->errorInfo[1] ?? 0);
            // 1050 table exists, 1060 duplicate column, 1061 duplicate key, 1826/1022/121 duplicate foreign key
            if (in_array($code, [1050, 1060, 1061, 1826, 1022], true) || strpos($e->getMessage(), 'errno: 121') !== false) {
                $skipped++;
                continue;
            }
            throw $e;
        }
    }
    return [$done, $skipped];
}

/** Lahat ng hindi pa nagagawang migration. Ibinabalik ang listahan ng mga pinatakbo. */
function run_pending_migrations(PDO $pdo): array
{
    ensure_migrations_table($pdo);
    $applied = applied_migrations($pdo);
    // Lumang install na wala pang talaan: may 'schools' na, kaya tapos na ang base schema.
    if (!$applied && $pdo->query("SHOW TABLES LIKE 'schools'")->fetch()) {
        mark_migration($pdo, '001_base');
        $applied[] = '001_base';
    }
    $ran = [];
    foreach (migration_files() as $name => $file) {
        if (in_array($name, $applied, true)) {
            continue;
        }
        [$done, $skipped] = run_sql_file($pdo, $file);
        mark_migration($pdo, $name);
        $ran[$name] = [$done, $skipped];
    }
    return $ran;
}
