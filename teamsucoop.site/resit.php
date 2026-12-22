<?php
// Resit pendaftaran anggota (saiz Letter, mengikut format resit asal SASERCO)
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/resit.php';
perlu_login();

$st = db()->prepare('SELECT * FROM ahli WHERE id = ?');
$st->execute([(int)($_GET['id'] ?? 0)]);
$a = $st->fetch();
if ($a) $a = ahli_penuh($a);
if ($a && $_SERVER['REQUEST_METHOD'] === 'GET') audit('RESIT', 'ahli id=' . $a['id'], $a['no_anggota'] ?? '');
if (!$a) {
    flash('Rekod ahli tidak dijumpai.', 'ralat');
    header('Location: ahli.php');
    exit;
}
$r = data_resit($a);
$T = tetapan();
$jalur = '#BF9000'; // warna emas resit asal
$kembali = isset($_GET['dari']) && $_GET['dari'] === 'profil' ? 'ahli_lihat.php?id=' . (int)$a['id'] : 'ahli.php';
$alamat = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string)$T['alamat_resit']))));
$baris = array_merge([mb_strtoupper($T['nama_koperasi'])], $alamat,
    $T['emel_koperasi'] ? ['Email: ' . $T['emel_koperasi']] : [], $T['laman_web'] ? ['Website: ' . $T['laman_web']] : []);
$kepada = array_values(array_filter([mb_strtoupper((string)$a['nama']), (string)$a['telefon'], (string)$a['emel']], fn($x) => trim($x) !== ''));
?>
<!DOCTYPE html>
<html lang="ms">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h(nama_fail_resit($a)) ?></title>
<style>
  @font-face { font-family: "RobotoResit"; src: url(assets/font/roboto-latin-400-normal.woff2) format("woff2"); font-weight: 400; }
  @font-face { font-family: "RobotoResit"; src: url(assets/font/roboto-latin-700-normal.woff2) format("woff2"); font-weight: 700; }
  @page { size: letter; margin: 0; }
  html, body { margin: 0; padding: 0; }
  body { background: #e9ecea; font-family: "RobotoResit", Roboto, "Segoe UI", Arial, sans-serif; }
  .bar-alat { position: sticky; top: 0; z-index: 5; display: flex; gap: 10px; align-items: center; justify-content: center; flex-wrap: wrap;
    padding: 10px; background: #0a4f42; font: 14px "Segoe UI", system-ui, sans-serif; color: #fff; }
  .bar-alat a, .bar-alat button { font: inherit; color: #fff; background: rgba(255,255,255,.15); border: 0; border-radius: 6px; padding: 8px 14px; cursor: pointer; text-decoration: none; }
  .bar-alat button.utama { background: #fff; color: #0a4f42; font-weight: 600; }
  .bar-alat .nota { font-size: 12px; opacity: .8; }
  .amaran { max-width: 612pt; margin: 14px auto 0; padding: 10px 14px; border-radius: 6px; background: #fde8e6; color: #b3261e; font: 14px "Segoe UI", sans-serif; }
  .kertas { position: relative; width: 612pt; height: 792pt; margin: 20px auto; background: #fff; box-shadow: 0 2px 16px rgba(0,0,0,.15); overflow: hidden; color: #000; }
  .kertas * { box-sizing: border-box; }
  .jalur { position: absolute; left: 7pt; width: 597pt; background: <?= h($jalur) ?>; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .kop { position: absolute; left: 16.85pt; top: 144.5pt; width: 413.5pt; }
  .tajuk-resit { position: absolute; right: 51pt; top: 193pt; font-size: 24pt; font-weight: 700; letter-spacing: .3pt; }
  .alamat { position: absolute; left: 31.8pt; top: 268.9pt; font-size: 11pt; line-height: 16.8pt; color: #3a3a3a; }
  .alamat div { height: 16.8pt; white-space: nowrap; }
  .medan-kanan { position: absolute; left: 472pt; width: 111pt; text-align: center; font-size: 9pt; font-weight: 700; color: #1f3864; border-bottom: .75pt solid #a6a6a6; padding-bottom: 2.5pt; }
  .label-kepada { position: absolute; left: 31.6pt; top: 388.4pt; font-size: 9pt; font-weight: 700; color: #1f3864; }
  .garis { position: absolute; height: 0; border-top: .75pt solid #a6a6a6; }
  .kepada { position: absolute; left: 31.7pt; top: 405.9pt; font-size: 10pt; line-height: 16.8pt; }
  .kepada div { height: 16.8pt; white-space: nowrap; }
  table.item { position: absolute; left: 30pt; top: 477pt; width: 553pt; border-collapse: collapse; font-size: 9pt; table-layout: fixed; }
  table.item th { height: 16pt; background: <?= h($jalur) ?>; color: #fff; font-weight: 700; text-align: center; padding: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  table.item td { height: 16.8pt; border: .75pt solid #c8c8c8; padding: 0 1.6pt; vertical-align: middle; }
  table.item tbody tr:nth-child(even) td { background: #f3f3f3; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  table.item td.wang { text-align: right; }
  table.item col.c1 { width: 330pt; } table.item col.c2 { width: 112pt; } table.item col.c3 { width: 111pt; }
  .jumlah { position: absolute; left: 472pt; width: 111pt; text-align: right; font-size: 12pt; font-weight: 700; padding-right: 1.6pt; border-bottom: 1pt solid #000; padding-bottom: 7pt; }
  .nota-kaki { position: absolute; left: 8.4pt; top: 645.3pt; font-size: 10pt; text-transform: uppercase; }
  @media print {
    body { background: #fff; }
    .bar-alat, .amaran { display: none !important; }
    .kertas { margin: 0; box-shadow: none; }
  }
  @media screen and (max-width: 840px) { .kertas { zoom: .55; } }
</style>
</head>
<body>
<div class="bar-alat">
  <a href="<?= h($kembali) ?>">‹ Kembali</a>
  <?php if ($r): ?><button class="utama" onclick="window.print()">Cetak / Simpan PDF</button>
  <span class="nota">Untuk PDF: pilih "Save as PDF", saiz kertas Letter.</span><?php endif; ?>
  <a href="ahli_borang.php?id=<?= (int)$a['id'] ?>">Edit maklumat bayaran</a>
</div>
<?php if (!$r): ?>
  <div class="amaran">Ahli ini belum ada maklumat bayaran (Yuran Pendaftaran / Syer Asal). Klik <b>Edit maklumat bayaran</b> untuk mengisinya, kemudian resit akan dijana.</div>
<?php endif; ?>

<div class="kertas">
  <div class="jalur" style="top:119pt;height:13pt"></div>
  <?php if (!empty($T['kop_surat'])): ?><img class="kop" src="<?= h($T['kop_surat']) ?>" alt=""><?php endif; ?>
  <div class="tajuk-resit">RESIT</div>

  <div class="alamat"><?php foreach ($baris as $b): ?><div><?= h($b) ?></div><?php endforeach; ?></div>

  <div class="medan-kanan" style="top:271.9pt"><?= h($r ? tarikh_resit($r['tarikh']) : '') ?>&nbsp;</div>
  <div class="medan-kanan" style="top:322.3pt"><?= h($r['no'] ?? ($a['no_anggota'] ?? '')) ?>&nbsp;</div>

  <div class="label-kepada">BIL KEPADA</div>
  <div class="garis" style="left:31.5pt;width:287.5pt;top:401pt"></div>
  <div class="garis" style="left:360pt;width:223pt;top:401pt"></div>
  <div class="kepada"><?php foreach ($kepada as $k): ?><div><?= h($k) ?></div><?php endforeach; ?></div>

  <table class="item">
    <colgroup><col class="c1"><col class="c2"><col class="c3"></colgroup>
    <thead><tr><th>HURAIAN</th><th>HARGA SEUNIT</th><th>JUMLAH</th></tr></thead>
    <tbody>
      <?php $item = $r['item'] ?? []; while (count($item) < 3) $item[] = null;
      foreach ($item as $it): ?>
        <tr><td><?= $it ? h($it[0]) : '' ?></td><td></td><td class="wang"><?= $it ? h(rm_resit($it[1])) : '' ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php $bilBaris = max(3, count($r['item'] ?? [])); $bawahJadual = 477 + 16 + 16.8 * $bilBaris; ?>
  <div class="garis" style="left:360pt;width:223pt;top:<?= $bawahJadual ?>pt;border-top:1pt solid #000"></div>
  <div class="jumlah" style="top:<?= $bawahJadual + 8.6 ?>pt"><?= $r ? h(rm_resit($r['jumlah'])) : '' ?></div>

  <div class="nota-kaki"><?= h($T['nota_resit']) ?></div>
  <div class="jalur" style="top:658pt;height:15pt"></div>
</div>
</body>
</html>
