<?php
/** Backup ng database (SuperAdmin lang): "Backup ngayon", listahan ng mga naka-imbak na backup, at pag-download. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/trash.php';
$u = require_admin();
if (!table_exists('backups')) { redirect('migrate.php'); }

if (is_post()) {
    require_post_csrf();
    $action = post_str('action');
    if ($action === 'backup_now') {
        @set_time_limit(120);
        $id = backup_store('manual', $u['full_name']);
        flash($id ? 'Nagawa ang backup. I-download ito at itago sa ligtas na lugar.' : 'Masyadong malaki ang database para maimbak dito. Gamitin ang "I-download nang direkta".', $id ? 'ok' : 'err');
        redirect('backup.php');
    } elseif ($action === 'download_now') {
        @set_time_limit(120);
        [$sql] = backup_sql();
        header('Content-Type: application/gzip');
        header('Content-Disposition: attachment; filename="egrade-backup-' . date('Ymd-His') . '.sql.gz"');
        echo gzencode($sql, 6);
        exit;
    } elseif ($action === 'download') {
        $b = q('SELECT * FROM backups WHERE id = ?', [(int)($_POST['backup_id'] ?? 0)])->fetch();
        if (!$b) { abort(404, 'Walang ganitong backup.'); }
        header('Content-Type: application/gzip');
        header('Content-Disposition: attachment; filename="egrade-backup-' . date('Ymd-His', strtotime($b['created_at'])) . '.sql.gz"');
        echo $b['payload'];
        exit;
    } elseif ($action === 'delete') {
        q('DELETE FROM backups WHERE id = ?', [(int)($_POST['backup_id'] ?? 0)]);
        flash('Binura ang backup.');
        redirect('backup.php');
    }
}
$rows = q('SELECT id, kind, n_rows, bytes, created_by_name, created_at FROM backups ORDER BY id DESC')->fetchAll();
page_header('Backup');
$btn = '<form method="post" class="inline">' . csrf_field() . '<button class="btn btn-hero" name="action" value="backup_now">' . icon('db') . 'Backup ngayon</button></form>';
hero('Kaligtasan ng datos', 'Backup ng database', 'Kusang may isang backup kada araw (sa unang bukas ng Dashboard ng SuperAdmin o School Head). Itinatago ang 7 pinakabagong araw-araw at 10 manual.', $btn,
    [['Mga backup', count($rows), 'slate'], ['Pinakabago', $rows ? date('m/d/Y', strtotime($rows[0]['created_at'])) : 'Wala pa', 'green']], true);
echo '<div class="card"><h2>Paano gamitin</h2><p class="muted">Ang backup ay isang <code>.sql.gz</code> file ng lahat ng datos. Itago ang kopya sa sarili mong computer o Google Drive. '
    . 'Para ibalik: sa Hostinger hPanel, buksan ang phpMyAdmin ng database, piliin ang Import, at piliin ang file. <strong>Papalitan nito ang kasalukuyang datos</strong>, kaya gawin lang kapag kailangan talaga.</p>'
    . '<form method="post" class="actions">' . csrf_field() . '<button class="btn btn-light" name="action" value="download_now">' . icon('download') . ' I-download nang direkta (hindi iniimbak)</button><a class="btn btn-light" href="recycle.php">' . icon('trash') . ' Recycle Bin</a></form></div>';
if (!$rows) {
    empty_state('Wala pang backup', 'Pindutin ang "Backup ngayon" sa itaas.', '', 'db');
} else {
    echo '<div class="table-wrap"><table><tr><th>Petsa</th><th>Uri</th><th class="num">Mga hanay</th><th class="num">Laki</th><th>Gumawa</th><th></th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td><strong>' . h(date('m/d/Y g:i A', strtotime($r['created_at']))) . '</strong></td><td><span class="tag ' . ($r['kind'] === 'daily' ? 'tag-ok' : 'tag-gold') . '">' . ($r['kind'] === 'daily' ? 'Araw-araw' : 'Manual') . '</span></td><td class="num">' . number_format((int)$r['n_rows']) . '</td><td class="num">' . number_format($r['bytes'] / 1024, 1) . ' KB</td><td>' . h($r['created_by_name']) . '</td><td class="actions" style="white-space:nowrap">'
            . '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="backup_id" value="' . (int)$r['id'] . '"><button class="btn btn-green btn-sm" name="action" value="download">' . icon('download') . ' I-download</button></form> '
            . '<form method="post" class="inline" data-confirm="Burahin ang backup na ito?">' . csrf_field() . '<input type="hidden" name="backup_id" value="' . (int)$r['id'] . '"><input type="hidden" name="action" value="delete"><button class="btn btn-danger btn-sm">' . icon('trash') . '</button></form></td></tr>';
    }
    echo '</table></div>';
}
page_footer();
