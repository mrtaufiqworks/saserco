<?php
// Muat turun notis panggilan / minit mesyuarat / surat rasmi sebagai fail Word (.docx).
// Fail Word TIDAK mengandungi tandatangan digital (dokumen boleh disunting) - guna PDF untuk versi bertandatangan.
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/notis.php';
require_once __DIR__ . '/inc/surat.php';
require_once __DIR__ . '/inc/minit.php';
require_once __DIR__ . '/inc/docx.php';
perlu_login();

$jenis = (string)($_GET['jenis'] ?? '');
$id = (int)($_GET['id'] ?? 0);
if (!class_exists('ZipArchive')) {
    http_response_code(500);
    exit('Sambungan PHP "zip" diperlukan untuk menjana fail Word.');
}
try {
    if ($jenis === 'notis' && ($m = muat_mesyuarat($id))) {
        $d = docx_notis($m, $m['agenda']);
        $nama = nama_fail_notis($m);
    } elseif ($jenis === 'minit' && ($m = muat_minit($id))) {
        $d = docx_minit($m);
        $nama = nama_fail_minit($m);
    } elseif ($jenis === 'surat' && ($s = muat_surat($id))) {
        $d = docx_surat($s, $s['blok']);
        $nama = nama_fail_surat($s);
    } else {
        http_response_code(404);
        exit('Dokumen tidak dijumpai.');
    }
    audit('MUAT_TURUN_WORD', "$jenis id=$id", $nama . '.docx');
    docx_hantar($d, $nama, $nama);
} catch (Throwable $e) {
    error_log('SASERCO Word: ' . $e->getMessage());
    http_response_code(500);
    exit('Fail Word tidak dapat dijana.' . (mod_tempatan() ? ' ' . h($e->getMessage()) : ''));
}
