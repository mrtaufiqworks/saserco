<?php
// Papar lampiran borang (hanya untuk pengguna log masuk). Fail disimpan di simpanan/ yang dilindungi.
require_once __DIR__ . '/inc/db.php';
perlu_login();

$st = db()->prepare('SELECT * FROM borang_lampiran WHERE id = ?');
$st->execute([(int)($_GET['id'] ?? 0)]);
$l = $st->fetch();
$laluan = $l ? realpath(__DIR__ . '/simpanan/' . $l['fail']) : false;
$asas = realpath(__DIR__ . '/simpanan');
if (!$l || !$laluan || !$asas || !str_starts_with($laluan, $asas) || !is_file($laluan)) {
    http_response_code(404);
    exit('Lampiran tidak dijumpai.');
}
audit('LAMPIRAN', 'lampiran id=' . $l['id'], $l['nama_asal']);
$mime = $l['jenis_mime'] ?: 'application/octet-stream';
$inline = (bool)preg_match('#^(application/pdf|image/(png|jpeg|webp))$#', $mime);
hantar_fail($laluan, $mime, $l['nama_asal'], $inline, $mime !== 'application/pdf');
