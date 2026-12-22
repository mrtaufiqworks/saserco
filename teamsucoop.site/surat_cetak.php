<?php
// Paparan surat rasmi A4 untuk cetak / simpan PDF.
// GET ?id=N -> surat tersimpan; POST -> pratonton langsung dari borang
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/surat.php';
perlu_login();

$pratonton = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($pratonton) {
    semak_csrf($_POST['csrf'] ?? '');
    $s = [];
    foreach (['bil', 'tahun', 'rujukan', 'tarikh', 'penerima', 'sapaan', 'tajuk', 'pembuka', 'penutup', 'salam',
              'pnt_nama', 'pnt_no_anggota', 'pnt_jawatan', 'sk'] as $k) {
        $s[$k] = (string)($_POST[$k] ?? '');
    }
    $s['tandatangan'] = !empty($_POST['tandatangan']);
    $blok = [];
    foreach ((array)($_POST['blok_jenis'] ?? []) as $i => $j) {
        $blok[] = ['jenis' => isset(BLOK_SURAT[$j]) ? $j : 'biasa', 'kandungan' => (string)($_POST['blok_isi'][$i] ?? '')];
    }
} else {
    $s = muat_surat((int)($_GET['id'] ?? 0));
    if (!$s) {
        flash('Surat tidak dijumpai.', 'ralat');
        header('Location: surat.php');
        exit;
    }
    $blok = $s['blok'];
}
?>
<!DOCTYPE html>
<html lang="ms">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h(nama_fail_surat($s)) ?></title>
<link rel="stylesheet" href="assets/surat.css">
<style>:root { --jalur: <?= preg_match('/^#[0-9a-f]{3,6}$/i', tetapan('warna_jalur')) ? tetapan('warna_jalur') : '#BF8F17' ?>; }</style>
</head>
<body class="<?= $pratonton ? 'pratonton' : 'cetak-surat' ?>">
<?php if (!$pratonton): ?>
<div class="bar-alat">
  <a href="surat.php">‹ Senarai surat</a>
  <a href="surat_borang.php?id=<?= (int)$s['id'] ?>">Edit</a>
  <button class="utama" onclick="window.print()">Cetak / Simpan PDF</button>
  <a href="dokumen_word.php?jenis=surat&amp;id=<?= (int)$s['id'] ?>" title="Fail Word tanpa tandatangan digital - untuk versi bertandatangan guna Cetak / Simpan PDF">Muat turun Word</a>
  <span class="nota">Untuk PDF: pilih destinasi "Save as PDF", saiz kertas A4.</span>
</div>
<?php endif; ?>
<div id="sumber"><?= render_surat($s, $blok) ?></div>
<div id="halaman-halaman"></div>
<script src="assets/surat-halaman.js"></script>
</body>
</html>
