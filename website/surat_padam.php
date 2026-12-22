<?php
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/surat.php';
perlu_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: surat.php');
    exit;
}
semak_csrf($_POST['csrf'] ?? '');
$s = muat_surat((int)($_POST['id'] ?? 0));
if ($s) {
    db()->prepare('DELETE FROM surat WHERE id = ?')->execute([$s['id']]);
    flash('Surat ' . ($s['rujukan'] ?: $s['bil'] . '/' . $s['tahun']) . ' telah dipadam.');
} else {
    flash('Surat tidak dijumpai.', 'ralat');
}
header('Location: surat.php');
