<?php
// Paparan notis panggilan A4 untuk cetak / simpan PDF.
// GET ?id=N  -> notis yang tersimpan
// POST       -> pratonton langsung dari borang (tidak disimpan)
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/notis.php';
perlu_login();

$pratonton = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($pratonton) {
    semak_csrf($_POST['csrf'] ?? '');
    $m = [];
    foreach (['jenis', 'bil', 'tahun', 'rujukan', 'tarikh_notis', 'tarikh', 'masa_mula', 'masa_tamat', 'tempat', 'tatacara', 'pautan',
              'tarikh_akhir_agenda', 'penerima', 'sapaan', 'ayat_kehadiran', 'pnt_nama', 'pnt_no_anggota', 'pnt_jawatan', 'sk'] as $k) {
        $m[$k] = trim((string)($_POST[$k] ?? ''));
    }
    if (!isset(JENIS_MESYUARAT[$m['jenis']])) $m['jenis'] = 'ALK';
    $m['tandatangan'] = !empty($_POST['tandatangan']);
    $agenda = array_map('strval', (array)($_POST['agenda'] ?? []));
} else {
    $m = muat_mesyuarat((int)($_GET['id'] ?? 0));
    if (!$m) {
        flash('Notis tidak dijumpai.', 'ralat');
        header('Location: mesyuarat.php');
        exit;
    }
    $agenda = $m['agenda'];
}
?>
<!DOCTYPE html>
<html lang="ms">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h(nama_fail_notis($m)) ?></title>
<link rel="stylesheet" href="assets/surat.css">
<style>:root { --jalur: <?= preg_match('/^#[0-9a-f]{3,6}$/i', tetapan('warna_jalur')) ? tetapan('warna_jalur') : '#BF8F17' ?>; }</style>
</head>
<body class="<?= $pratonton ? 'pratonton' : 'cetak-surat' ?>">
<?php if (!$pratonton): ?>
<div class="bar-alat">
  <a href="mesyuarat.php">‹ Senarai mesyuarat</a>
  <a href="mesyuarat_borang.php?id=<?= (int)$m['id'] ?>">Edit</a>
  <button class="utama" onclick="window.print()">Cetak / Simpan PDF</button>
  <a href="dokumen_word.php?jenis=notis&amp;id=<?= (int)$m['id'] ?>" title="Fail Word tanpa tandatangan digital - untuk versi bertandatangan guna Cetak / Simpan PDF">Muat turun Word</a>
  <span class="nota">Untuk PDF: pilih destinasi "Save as PDF", saiz kertas A4.</span>
</div>
<?php endif; ?>
<!-- Kandungan sumber: dipecah kepada halaman A4 oleh skrip di bawah -->
<div id="sumber"><?= render_notis($m, $agenda) ?></div>
<div id="halaman-halaman"></div>
<script src="assets/surat-halaman.js"></script>
</body>
</html>
