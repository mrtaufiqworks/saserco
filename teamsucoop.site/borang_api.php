<?php
// JSON: borang berstatus "Menunggu ALK", dikumpul ikut jenis (untuk editor minit)
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/borang.php';
header('Content-Type: application/json; charset=utf-8');
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo '[]';
    exit;
}
$AYAT = [
    'KEAHLIAN'  => 'Setiausaha memaklumkan terdapat penambahan anggota baharu koperasi seperti berikut untuk pengesahan:',
    'SYER'      => 'Bendahari memaklumkan terdapat permohonan penambahan syer oleh anggota koperasi seperti berikut:',
    'BERHENTI'  => 'Setiausaha memaklumkan terdapat permohonan berhenti keahlian seperti berikut:',
    'KEMASKINI' => 'Setiausaha memaklumkan terdapat permohonan kemaskini maklumat anggota seperti berikut:',
    'LAIN'      => 'Setiausaha memaklumkan terdapat permohonan berikut untuk pertimbangan mesyuarat:',
];
$st = db()->query("SELECT b.*, a.nama AS ahli_nama, a.no_anggota AS ahli_no FROM borang b LEFT JOIN ahli a ON a.id = b.ahli_id
    WHERE b.status = 'Menunggu ALK' ORDER BY FIELD(b.jenis,'KEAHLIAN','SYER','KEMASKINI','BERHENTI','LAIN'), b.tarikh_terima, b.id");
$kumpulan = [];
foreach ($st as $b) {
    $j = $b['jenis'];
    $kumpulan[$j] ??= ['jenis' => $j, 'label' => JENIS_BORANG[$j][0] ?? $j, 'ayat' => $AYAT[$j] ?? '', 'item' => [], 'no' => []];
    $kumpulan[$j]['item'][] = ringkas_borang($b);
    $kumpulan[$j]['no'][] = $b['no_daftar'];
}
echo json_encode(array_values($kumpulan), JSON_UNESCAPED_UNICODE);
