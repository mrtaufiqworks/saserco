<?php
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();

$pdo = db();
$jumlahAhli = (int)$pdo->query("SELECT COUNT(*) FROM ahli")->fetchColumn();
$aktif      = (int)$pdo->query("SELECT COUNT(*) FROM ahli WHERE status = 'Aktif'")->fetchColumn();
$baruThn    = (int)$pdo->query("SELECT COUNT(*) FROM ahli WHERE YEAR(COALESCE(tarikh_lulus, tarikh_daftar)) = YEAR(CURDATE())")->fetchColumn();
$thnAkhir   = $pdo->query("SELECT MAX(tahun) FROM rekod_tahunan")->fetchColumn();
$syer = $dividen = null;
if ($thnAkhir) {
    $st = $pdo->prepare("SELECT SUM(jumlah_syer_simpanan), SUM(dividen) FROM rekod_tahunan WHERE tahun = ?");
    $st->execute([$thnAkhir]);
    [$syer, $dividen] = $st->fetch(PDO::FETCH_NUM);
}
$ikutBatch = $pdo->query("SELECT COALESCE(NULLIF(batch,''),'(tiada)') b, COUNT(*) n FROM ahli GROUP BY b ORDER BY b = '(tiada)', CAST(REGEXP_SUBSTR(b, '[0-9]+') AS UNSIGNED), b")->fetchAll();
require_once __DIR__ . '/inc/notis.php';
$akanDatang = $pdo->query('SELECT * FROM mesyuarat WHERE tarikh >= CURDATE() ORDER BY tarikh, masa_mula LIMIT 1')->fetch();
 $kiraBorang = $pdo->query("SELECT status, COUNT(*) n FROM borang WHERE status IN ('Baru','Disemak','Menunggu ALK') GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$logImport = $pdo->query("SELECT * FROM log_import ORDER BY id DESC LIMIT 5")->fetchAll();

kepala('Dashboard', 'index');
?>
<h1>Dashboard</h1>

<div class="statistik">
  <div class="stat"><b><?= number_format($jumlahAhli) ?></b><span>Jumlah ahli berdaftar</span></div>
  <div class="stat"><b><?= number_format($aktif) ?></b><span>Ahli aktif</span></div>
  <div class="stat"><b><?= number_format($baruThn) ?></b><span>Ahli baru <?= date('Y') ?></span></div>
  <a class="stat" href="ringkasan.php"><b><?= $syer !== null ? rm($syer) : '-' ?></b><span>Total syer &amp; simpanan <?= $thnAkhir ? h($thnAkhir) : '' ?> ›</span></a>
  <a class="stat" href="ringkasan.php"><b><?= $dividen !== null ? rm($dividen) : '-' ?></b><span>Dividen <?= $thnAkhir ? h($thnAkhir) : '' ?> ›</span></a>
</div>

<?php if ($kiraBorang): ?>
  <a class="kad kad-sorot kad-borang" href="borang.php">
    <div class="kecil">Borang masuk belum selesai</div>
    <b><?= array_sum($kiraBorang) ?> borang</b>
    <div><?= implode(' · ', array_map(fn($s, $n) => "$n " . mb_strtolower($s), array_keys($kiraBorang), $kiraBorang)) ?></div>
  </a>
<?php endif; ?>
<?php
require_once __DIR__ . '/inc/kehadiran.php';
$elaunBelum = elaun_belum_dibayar();
if ($elaunBelum['bil'] > 0): ?>
  <a class="kad kad-sorot kad-borang" href="kehadiran.php">
    <div class="kecil">Elaun kehadiran belum dibayar</div>
    <b><?= rm($elaunBelum['jumlah']) ?></b>
    <div><?= $elaunBelum['bil'] ?> kehadiran · <?= $elaunBelum['mesyuarat'] ?> mesyuarat — klik untuk ingatkan Bendahari</div>
  </a>
<?php endif; ?>
<?php if ($akanDatang): ?>
  <a class="kad kad-sorot" href="mesyuarat_borang.php?id=<?= (int)$akanDatang['id'] ?>">
    <div class="kecil">Mesyuarat akan datang</div>
    <b><?= h(JENIS_MESYUARAT[$akanDatang['jenis']][0] ?? '') ?> Bil <?= (int)$akanDatang['bil'] ?>/<?= (int)$akanDatang['tahun'] ?></b>
    <div><?= h(tarikh_ms($akanDatang['tarikh'], true)) ?><?= $akanDatang['masa_mula'] ? ', ' . h(masa_ms($akanDatang['masa_mula'])) : '' ?><?= $akanDatang['tempat'] ? ' · ' . h($akanDatang['tempat']) : '' ?></div>
  </a>
<?php endif; ?>

<?php if (!$jumlahAhli): ?>
  <div class="kad">
    <h2>Mula di sini</h2>
    <p>Belum ada data ahli. Import fail Excel keahlian anda untuk bermula.</p>
    <a class="butang" href="import.php">Import Excel</a>
  </div>
<?php else: ?>
<div class="grid-2">
  <section class="kad">
    <h2>Ahli mengikut batch</h2>
    <table class="jadual">
      <thead><tr><th>Batch</th><th class="kanan">Bil. ahli</th></tr></thead>
      <tbody>
      <?php foreach ($ikutBatch as $r): ?>
        <tr><td><a href="ahli.php?batch=<?= urlencode($r['b'] === '(tiada)' ? '' : $r['b']) ?>"><?= h($r['b']) ?></a></td><td class="kanan"><?= (int)$r['n'] ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>
  <section class="kad">
    <h2>Import terkini</h2>
    <?php if (!$logImport): ?><p class="kecil">Tiada rekod import.</p><?php else: ?>
    <table class="jadual">
      <thead><tr><th>Masa</th><th>Fail</th><th class="kanan">Baru</th><th class="kanan">Kemas kini</th><th class="kanan">Ralat</th></tr></thead>
      <tbody>
      <?php foreach ($logImport as $l): ?>
        <tr><td><?= h(date('d/m/Y H:i', strtotime($l['masa']))) ?></td><td><?= h($l['nama_fail']) ?></td>
            <td class="kanan"><?= (int)$l['baru'] ?></td><td class="kanan"><?= (int)$l['dikemaskini'] ?></td><td class="kanan"><?= (int)$l['ralat'] ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>
</div>
<?php endif; ?>
<?php kaki(); ?>
