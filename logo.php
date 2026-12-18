<?php
/** Ibinibigay ang logo ng isang paaralan. Bukas kahit hindi naka-login (kailangan ng login page); larawan lang ang laman. */
require __DIR__ . '/inc/bootstrap.php';
$row = null;
try {
    $row = q('SELECT mime, data, updated_at FROM school_logos WHERE school_id = ?', [(int)($_GET['school'] ?? 0)])->fetch();
} catch (Throwable $e) {
    $row = null;
}
if (!$row || !in_array($row['mime'], ['image/png', 'image/jpeg'], true)) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $row['mime']);
header('Cache-Control: public, max-age=86400');
echo base64_decode($row['data']);
