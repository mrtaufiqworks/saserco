<?php
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/borang.php';
perlu_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: borang.php');
    exit;
}
semak_csrf($_POST['csrf'] ?? '');
$b = muat_borang((int)($_POST['id'] ?? 0), false);
if ($b && peti_aktif()) {
    try {
        peti_padam('borang:' . $b['id']);
    } catch (Throwable $e) {
        flash('Gagal memadam data sulit borang di peti Google: ' . $e->getMessage(), 'ralat');
        header('Location: borang.php');
        exit;
    }
}
if ($b) {
    foreach ($b['lampiran'] as $l) @unlink(__DIR__ . '/simpanan/' . $l['fail']);
    @rmdir(__DIR__ . '/simpanan/borang/' . $b['id']);
    db()->prepare('DELETE FROM borang WHERE id = ?')->execute([$b['id']]);
    flash('Borang ' . $b['no_daftar'] . ' telah dipadam.');
} else {
    flash('Borang tidak dijumpai.', 'ralat');
}
header('Location: borang.php');
