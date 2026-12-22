<?php
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/minit.php';
perlu_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: minit.php');
    exit;
}
semak_csrf($_POST['csrf'] ?? '');
$m = muat_minit((int)($_POST['id'] ?? 0));
if ($m) {
    db()->prepare('DELETE FROM minit WHERE id = ?')->execute([$m['id']]);
    flash('Minit Bil ' . $m['bil'] . '/' . $m['tahun'] . ' telah dipadam.');
} else {
    flash('Minit tidak dijumpai.', 'ralat');
}
header('Location: minit.php');
