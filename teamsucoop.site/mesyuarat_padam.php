<?php
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/notis.php';
perlu_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: mesyuarat.php');
    exit;
}
semak_csrf($_POST['csrf'] ?? '');
$m = muat_mesyuarat((int)($_POST['id'] ?? 0));
if ($m) {
    db()->prepare('DELETE FROM mesyuarat WHERE id = ?')->execute([$m['id']]);
    flash('Notis ' . (JENIS_MESYUARAT[$m['jenis']][0] ?? '') . ' Bil ' . $m['bil'] . '/' . $m['tahun'] . ' telah dipadam.');
} else {
    flash('Notis tidak dijumpai.', 'ralat');
}
header('Location: mesyuarat.php');
