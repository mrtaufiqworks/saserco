<?php
// Ringkasan kewangan - semua jumlah dikira terus dari pangkalan data (sentiasa terkini)
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/fields.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();

$pdo    = db();
$batch  = $_GET['batch'] ?? '';
$status = $_GET['status'] ?? '';

$where = [];
$param = [];
if ($batch !== '')  { $where[] = 'a.batch = ?';  $param[] = $batch; }
if ($status !== '') { $where[] = 'a.status = ?'; $param[] = $status; }
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// 1. Keahlian & bayaran
$st = $pdo->prepare("SELECT COUNT(*) bil, SUM(jumlah_bayaran) jumlah_bayaran, SUM(yuran_pendaftaran) yuran,
    SUM(syer_asal) syer_asal, SUM(syer_tambahan) syer_tambahan FROM ahli a $sqlWhere");
$st->execute($param);
$asas = $st->fetch();

// 2. Rekod tahunan
$kol = array_keys(MEDAN_TAHUNAN);
$sum = implode(', ', array_map(fn($k) => "SUM(r.$k) AS $k", $kol));
$st = $pdo->prepare("SELECT r.tahun, COUNT(DISTINCT r.ahli_id) bil, $sum, t.kadar_dividen, t.jumlah_honorarium_alk
    FROM rekod_tahunan r JOIN ahli a ON a.id = r.ahli_id LEFT JOIN tetapan_tahunan t ON t.tahun = r.tahun
    $sqlWhere GROUP BY r.tahun, t.kadar_dividen, t.jumlah_honorarium_alk ORDER BY r.tahun");
$st->execute($param);
$tahunan = $st->fetchAll();
$thnAkhir = $tahunan ? (int)end($tahunan)['tahun'] : null;

// 3. Mengikut batch (tahun terkini)
$st = $pdo->prepare("SELECT COALESCE(NULLIF(a.batch,''),'(tiada batch)') b, COUNT(DISTINCT a.id) bil,
    SUM(a.syer_asal) syer_asal, SUM(a.syer_tambahan) syer_tambahan,
    SUM(r.syer_31dis) syer_31dis, SUM(r.dividen) dividen, SUM(r.simpanan_31dis) simpanan, SUM(r.jumlah_syer_simpanan) jumlah
    FROM ahli a LEFT JOIN rekod_tahunan r ON r.ahli_id = a.id AND r.tahun = ?
    $sqlWhere GROUP BY b ORDER BY b = '(tiada)', CAST(REGEXP_SUBSTR(b, '[0-9]+') AS UNSIGNED), b");
$st->execute([$thnAkhir ?? 0, ...$param]);
$ikutBatch = $st->fetchAll();

$senaraiBatch  = $pdo->query("SELECT DISTINCT batch FROM ahli WHERE batch IS NOT NULL AND batch <> '' ORDER BY CAST(REGEXP_SUBSTR(batch, '[0-9]+') AS UNSIGNED), batch")->fetchAll(PDO::FETCH_COLUMN);
$senaraiStatus = $pdo->query("SELECT DISTINCT status FROM ahli ORDER BY status")->fetchAll(PDO::FETCH_COLUMN);

function sel_rm($n): string
{
    return $n === null ? '<span class="kecil">-</span>' : number_format((float)$n, 2);
}

kepala('Ringkasan Kewangan', 'ringkasan');
?>
<div class="tajuk-baris">
  <div>
    <h1>Ringkasan Kewangan</h1>
    <p class="kecil">Jumlah dikira terus daripada rekod ahli setiap kali halaman ini dibuka. Sebarang tambah, edit atau padam rekod akan terus dikira semula. Dikemas kini: <?= date('d/m/Y, g:i a') ?></p>
  </div>
  <button class="butang kedua tiada-cetak" onclick="window.print()">Cetak</button>
</div>

<form class="kad baris-borang tiada-cetak" method="get">
  <select name="batch" onchange="this.form.submit()">
    <option value="">Semua batch</option>
    <?php foreach ($senaraiBatch as $b): ?><option <?= $batch === $b ? 'selected' : '' ?>><?= h($b) ?></option><?php endforeach; ?>
  </select>
  <select name="status" onchange="this.form.submit()">
    <option value="">Semua status</option>
    <?php foreach ($senaraiStatus as $s): ?><option <?= $status === $s ? 'selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?>
  </select>
  <?php if ($batch !== '' || $status !== ''): ?><a href="ringkasan.php" class="kecil">Kosongkan tapisan</a><?php endif; ?>
</form>
<?php if ($batch !== '' || $status !== ''): ?>
  <p class="kecil">Tapisan: <?= $batch !== '' ? 'Batch <b>' . h($batch) . '</b> ' : '' ?><?= $status !== '' ? 'Status <b>' . h($status) . '</b>' : '' ?></p>
<?php endif; ?>

<div class="statistik">
  <div class="stat"><b><?= number_format((int)$asas['bil']) ?></b><span>Bilangan ahli</span></div>
  <div class="stat"><b><?= rm($asas['yuran']) ?></b><span>Jumlah yuran pendaftaran</span></div>
  <div class="stat"><b><?= rm((float)$asas['syer_asal'] + (float)$asas['syer_tambahan']) ?></b><span>Syer asal + tambahan</span></div>
  <?php if ($thnAkhir): $t = end($tahunan); ?>
  <div class="stat"><b><?= rm($t['jumlah_syer_simpanan']) ?></b><span>Total syer &amp; simpanan <?= $thnAkhir ?></span></div>
  <?php endif; ?>
</div>

<section class="kad">
  <h2>Keahlian &amp; bayaran</h2>
  <div class="jadual-skrol">
    <table class="jadual">
      <thead><tr><th class="kanan">Bil. ahli</th><th class="kanan">Jumlah bayaran</th><th class="kanan">Yuran pendaftaran</th><th class="kanan">Syer asal</th><th class="kanan">Syer tambahan</th></tr></thead>
      <tbody><tr class="baris-jumlah">
        <td class="kanan"><?= number_format((int)$asas['bil']) ?></td>
        <td class="kanan"><?= sel_rm($asas['jumlah_bayaran']) ?></td>
        <td class="kanan"><?= sel_rm($asas['yuran']) ?></td>
        <td class="kanan"><?= sel_rm($asas['syer_asal']) ?></td>
        <td class="kanan"><?= sel_rm($asas['syer_tambahan']) ?></td>
      </tr></tbody>
    </table>
  </div>
</section>

<section class="kad">
  <h2>Syer, dividen &amp; simpanan mengikut tahun (RM)</h2>
  <?php if (!$tahunan): ?>
    <p class="kecil">Tiada rekod tahunan.</p>
  <?php else: ?>
  <div class="jadual-skrol">
    <table class="jadual">
      <thead><tr><th>Tahun</th><th class="kanan">Bil. ahli</th>
        <?php foreach (MEDAN_TAHUNAN as $label): ?><th class="kanan"><?= h($label) ?></th><?php endforeach; ?>
      </tr></thead>
      <tbody>
      <?php foreach ($tahunan as $t): ?>
        <tr>
          <td><b><?= (int)$t['tahun'] ?></b></td>
          <td class="kanan"><?= (int)$t['bil'] ?></td>
          <?php foreach ($kol as $k): ?>
            <td class="kanan<?= $k === 'jumlah_syer_simpanan' ? ' tebal' : '' ?>"><?= sel_rm($t[$k]) ?>
              <?php if ($k === 'dividen' && $t['kadar_dividen'] !== null): ?><div class="kecil">kadar <?= (float)$t['kadar_dividen'] ?>%</div><?php endif; ?>
              <?php if ($k === 'honorarium' && $t['jumlah_honorarium_alk'] !== null): ?>
                <?php $baki = (float)$t['jumlah_honorarium_alk'] - (float)$t['honorarium']; ?>
                <div class="kecil<?= abs($baki) > 0.009 ? ' merah' : '' ?>">peruntukan <?= number_format((float)$t['jumlah_honorarium_alk'], 2) ?><?= abs($baki) > 0.009 ? ' · beza ' . number_format($baki, 2) : ' ✓' ?></div>
              <?php endif; ?>
            </td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<section class="kad">
  <h2>Mengikut batch<?= $thnAkhir ? ' (rekod tahun ' . $thnAkhir . ')' : '' ?></h2>
  <div class="jadual-skrol">
    <table class="jadual">
      <thead><tr><th>Batch</th><th class="kanan">Bil. ahli</th><th class="kanan">Syer asal</th><th class="kanan">Syer tambahan</th>
        <th class="kanan">Syer 31 Dis</th><th class="kanan">Dividen</th><th class="kanan">Simpanan</th><th class="kanan">Total syer &amp; simpanan</th></tr></thead>
      <tbody>
      <?php $jum = []; foreach ($ikutBatch as $r): foreach (['bil','syer_asal','syer_tambahan','syer_31dis','dividen','simpanan','jumlah'] as $k) $jum[$k] = ($jum[$k] ?? 0) + (float)$r[$k]; ?>
        <tr>
          <td><a href="ahli.php?batch=<?= urlencode($r['b'] === '(tiada batch)' ? '' : $r['b']) ?>"><?= h($r['b']) ?></a></td>
          <td class="kanan"><?= (int)$r['bil'] ?></td>
          <td class="kanan"><?= sel_rm($r['syer_asal']) ?></td>
          <td class="kanan"><?= sel_rm($r['syer_tambahan']) ?></td>
          <td class="kanan"><?= sel_rm($r['syer_31dis']) ?></td>
          <td class="kanan"><?= sel_rm($r['dividen']) ?></td>
          <td class="kanan"><?= sel_rm($r['simpanan']) ?></td>
          <td class="kanan tebal"><?= sel_rm($r['jumlah']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <?php if ($ikutBatch): ?>
      <tfoot><tr class="baris-jumlah">
        <td>JUMLAH</td><td class="kanan"><?= (int)$jum['bil'] ?></td>
        <?php foreach (['syer_asal','syer_tambahan','syer_31dis','dividen','simpanan','jumlah'] as $k): ?><td class="kanan"><?= number_format($jum[$k], 2) ?></td><?php endforeach; ?>
      </tr></tfoot>
      <?php endif; ?>
    </table>
  </div>
</section>
<?php kaki(); ?>
