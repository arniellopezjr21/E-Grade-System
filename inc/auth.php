<?php
/** Login at mga role check. Lahat ng proteksyon ay nasa server, hindi sa pagtatago ng button. */
declare(strict_types=1);

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $row = q('SELECT u.id, u.username, u.full_name, u.role, u.school_id, u.active,
                             s.name AS school_name, s.level AS school_level
                      FROM users u LEFT JOIN schools s ON s.id = u.school_id WHERE u.id = ?', [$_SESSION['uid']])->fetch();
            if ($row && (int)$row['active'] === 1) {
                $user = $row;
            } else {
                unset($_SESSION['uid']);
            }
        }
    }
    return $user;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        redirect('login.php');
    }
    return $u;
}

function is_admin(?array $u = null): bool
{
    $u = $u ?? current_user();
    return $u !== null && $u['role'] === 'superadmin';
}

function is_school_head(?array $u = null): bool
{
    $u = $u ?? current_user();
    return $u !== null && $u['role'] === 'school_head';
}

function require_admin(): array
{
    $u = require_login();
    if (!is_admin($u)) {
        abort(403, 'Para lang ito sa SuperAdmin.');
    }
    return $u;
}

/** May K-12 ba ang user (para sa School Forms at Aking Advisory)? */
function user_has_k12(?array $u = null): bool
{
    $u = $u ?? current_user();
    if (!$u) {
        return false;
    }
    if (is_admin($u)) {
        static $any = null;
        if ($any === null) {
            $any = (bool)q("SELECT 1 FROM schools WHERE level = 'k12' LIMIT 1")->fetchColumn();
        }
        return $any;
    }
    return $u['school_level'] === 'k12';
}

/**
 * Kinukuha ang subject class kung may karapatan ang user:
 * ang teacher ng klase, o ang SuperAdmin. Kasama na ang datos ng paaralan.
 */
function load_class_for_user(int $classId): array
{
    $u = require_login();
    $c = q('SELECT c.*, s.name AS school_name, s.level AS school_level, s.settings AS school_settings,
                   t.full_name AS teacher_name
            FROM classes c JOIN schools s ON s.id = c.school_id JOIN users t ON t.id = c.teacher_id
            WHERE c.id = ?', [$classId])->fetch();
    if (!$c) {
        abort(404, 'Walang ganitong klase.');
    }
    if (!is_admin($u) && (int)$c['teacher_id'] !== (int)$u['id']) {
        abort(403, 'Hindi mo klase ito.');
    }
    return $c;
}

/** Mga paaralang puwedeng piliin ng user (lahat para sa SuperAdmin, sarili lang para sa iba). */
function schools_for_user(array $u, ?string $level = null): array
{
    $sql = 'SELECT * FROM schools WHERE 1=1';
    $p = [];
    if (!is_admin($u)) {
        $sql .= ' AND id = ?';
        $p[] = (int)$u['school_id'];
    }
    if ($level !== null) {
        $sql .= ' AND level = ?';
        $p[] = $level;
    }
    return q($sql . ' ORDER BY name', $p)->fetchAll();
}
