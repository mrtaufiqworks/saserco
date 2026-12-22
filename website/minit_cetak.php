<?php
// Paparan minit A4 untuk cetak / simpan PDF. GET ?id=N atau POST (pratonton dari borang)
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/minit.php';
perlu_login();

$pratonton = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($pratonton) {
    semak_csrf($_POST['csrf'] ?? '');
    $m = [];
    foreach (['jenis', 'bil', 'tahun', 'penggal', 'rujukan', 'tajuk', 'tarikh', 'masa_mula', 'masa_tamat', 'tempat', 'tatacara',
              'penutup', 'sedia_nama', 'sedia_jawatan', 'sedia_no', 'sah_nama', 'sah_jawatan', 'sah_no'] as $k) {
        $m[$k] = trim((string)($_POST[$k] ?? ''));
    }
    if (!isset(JENIS_MESYUARAT[$m['jenis']])) $m['jenis'] = 'ALK';
    $m['tandatangan'] = !empty($_POST['tandatangan']);
    $m['kehadiran'] = json_selamat($_POST['kehadiran_json'] ?? '', []);
    $m['agenda'] = json_selamat($_POST['agenda_json'] ?? '', []);
} else {
    $m = muat_minit((int)($_GET['id'] ?? 0));
    if (!$m) {
        flash('Minit tidak dijumpai.', 'ralat');
        header('Location: minit.php');
        exit;
    }
}
$alamat = trim((string)tetapan('alamat_koperasi'));
?>
<!DOCTYPE html>
<html lang="ms">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h(nama_fail_minit($m)) ?></title>
<link rel="stylesheet" href="assets/surat.css?v=20261212b">
<style>:root { --jalur: <?= preg_match('/^#[0-9a-f]{3,6}$/i', tetapan('warna_jalur')) ? tetapan('warna_jalur') : '#BF8F17' ?>; }</style>
</head>
<body class="<?= $pratonton ? 'pratonton' : 'cetak-surat' ?>">
<?php if (!$pratonton): ?>
<div class="bar-alat">
  <a href="minit.php">‹ Senarai minit</a>
  <a href="minit_borang.php?id=<?= (int)$m['id'] ?>">Edit</a>
  <button class="utama" onclick="window.print()">Cetak / Simpan PDF</button>
  <a href="dokumen_word.php?jenis=minit&amp;id=<?= (int)$m['id'] ?>" title="Fail Word tanpa tandatangan digital - untuk versi bertandatangan guna Cetak / Simpan PDF">Muat turun Word</a>
  <span class="nota">Untuk PDF: pilih destinasi "Save as PDF", saiz kertas A4.</span>
</div>
<?php endif; ?>
<div id="sumber" data-kelas="minit" data-nombor="1"><?= render_minit($m) ?></div>
<?php if ($alamat !== ''): ?><template id="kakiAlamat"><div class="kaki-alamat"><?= h($alamat) ?></div></template><?php endif; ?>
<div id="halaman-halaman"></div>
<script src="assets/surat-halaman.js"></script>
</body>
</html>
