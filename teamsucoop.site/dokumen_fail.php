<?php
// Buka / muat turun fail dokumen (hanya selepas log masuk)
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/dokumen.php';
perlu_login();

$st = db()->prepare('SELECT * FROM dokumen_fail WHERE id = ?');
$st->execute([(int)($_GET['id'] ?? 0)]);
$f = $st->fetch();
$asas = realpath(dir_dokumen());
$laluan = $f ? realpath(dir_dokumen() . '/' . $f['fail']) : false;
if (!$f || !$asas || !$laluan || !str_starts_with($laluan, $asas) || !is_file($laluan)) {
    http_response_code(404);
    exit('Fail tidak dijumpai.');
}
$ext = sambungan($f['nama']);
if (empty($_SERVER['HTTP_RANGE']) || preg_match('/bytes=0-/', (string)$_SERVER['HTTP_RANGE'])) audit('MUAT_TURUN', 'dokumen id=' . $f['id'], $f['nama'] . (!empty($_GET['muat']) ? ' (muat turun)' : ''));
$terus = isset(PAPAR_TERUS[$ext]) && empty($_GET['muat']);
$mime = $terus ? PAPAR_TERUS[$ext] : ($f['jenis_mime'] ?: 'application/octet-stream');
if (!$terus && preg_match('#^(text/html|image/svg|application/xhtml)#', $mime)) $mime = 'application/octet-stream';

$jenisTeks = $ext === 'txt' ? '; charset=utf-8' : '';
hantar_fail($laluan, $mime . $jenisTeks, $f['nama'], $terus, $ext !== 'pdf');
