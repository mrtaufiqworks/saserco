<?php
// Senarai borang masuk + tindakan pukal
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/borang.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();

$pdo = db();
$status = $_GET['status'] ?? 'terbuka';
$jenis  = $_GET['jenis'] ?? '';
$q      = trim($_GET['q'] ?? '');

$where = []; $param = [];
if ($status === 'terbuka') $where[] = "b.status IN ('Baru','Disemak','Menunggu ALK')";
elseif (in_array($status, STATUS_BORANG, true)) { $where[] = 'b.status = ?'; $param[] = $status; }
if (isset(JENIS_BORANG[$jenis])) { $where[] = 'b.jenis = ?'; $param[] = $jenis; }
if ($q !== '') { $where[] = '(b.no_daftar LIKE ? OR b.nama LIKE ? OR a.no_anggota LIKE ? OR a.nama LIKE ?)'; array_push($param, "%$q%", "%$q%", "%$q%", "%$q%"); }
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$st = $pdo->prepare("SELECT b.*, a.nama AS ahli_nama, a.no_anggota AS ahli_no,
    (SELECT COUNT(*) FROM borang_lampiran l WHERE l.borang_id = b.id) bil_lampiran
    FROM borang b LEFT JOIN ahli a ON a.id = b.ahli_id $sqlWhere
    ORDER BY FIELD(b.status,'Menunggu ALK','Disemak','Baru','Lulus','Ditolak'), b.tarikh_terima, b.id LIMIT 500");
$st->execute($param);
$senarai = $st->fetchAll();

$kiraan = ['terbuka' => 0];
foreach ($pdo->query('SELECT status, COUNT(*) n FROM borang GROUP BY status') as $r) {
    $kiraan[$r['status']] = (int)$r['n'];
    if (in_array($r['status'], STATUS_TERBUKA, true)) $kiraan['terbuka'] += (int)$r['n'];
}
$senaraiMinit = $pdo->query("SELECT jenis, bil, tahun FROM minit ORDER BY tarikh DESC LIMIT 20")->fetchAll();
$warna = ['Baru' => 'biru', 'Disemak' => 'kuning', 'Menunggu ALK' => 'oren', 'Lulus' => 'hijau', 'Ditolak' => 'kelabu'];

kepala('Borang Masuk', 'borang');
?>
<div class="tajuk-baris">
  <h1>Borang Masuk</h1>
  <a class="butang" href="borang_borang.php">+ Borang Baru</a>
</div>
<?= papar_flash() ?>

<div class="tab-status">
  <?php foreach (['terbuka' => 'Belum selesai', 'Baru' => 'Baru', 'Disemak' => 'Disemak', 'Menunggu ALK' => 'Menunggu ALK', 'Lulus' => 'Lulus', 'Ditolak' => 'Ditolak', 'semua' => 'Semua'] as $k => $l): ?>
    <a href="?<?= h(http_build_query(['status' => $k, 'jenis' => $jenis, 'q' => $q])) ?>" class="<?= $status === $k ? 'aktif' : '' ?>"><?= h($l) ?><?php if (isset($kiraan[$k]) && $kiraan[$k]): ?> <span class="bilangan"><?= $kiraan[$k] ?></span><?php endif; ?></a>
  <?php endforeach; ?>
</div>

<form class="kad baris-borang" method="get">
  <input type="hidden" name="status" value="<?= h($status) ?>">
  <input type="search" name="q" value="<?= h($q) ?>" placeholder="Cari no daftar, nama, no anggota…" class="lebar">
  <select name="jenis" onchange="this.form.submit()">
    <option value="">Semua jenis</option>
    <?php foreach (JENIS_BORANG as $k => [$l]): ?><option value="<?= $k ?>" <?= $jenis === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?>
  </select>
  <button class="butang">Cari</button>
</form>

<form method="post" action="borang_tindakan.php" id="borangPukal">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <input type="hidden" name="kembali" value="borang.php?<?= h(http_build_query($_GET)) ?>">
  <div class="kad jadual-skrol">
    <table class="jadual">
      <thead><tr><th><input type="checkbox" id="pilihSemua" title="Pilih semua"></th><th>No Daftar</th><th>Jenis</th><th>Butiran</th><th>Tarikh Terima</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php if (!$senarai): ?><tr><td colspan="7" class="kecil">Tiada borang.</td></tr><?php endif; ?>
      <?php foreach ($senarai as $r): $buka = in_array($r['status'], STATUS_TERBUKA, true); ?>
        <tr>
          <td><?php if ($buka): ?><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" class="pilih"><?php endif; ?></td>
          <td class="nowrap"><a href="borang_borang.php?id=<?= (int)$r['id'] ?>"><b><?= h($r['no_daftar']) ?></b></a></td>
          <td class="kecil"><?= h(JENIS_BORANG[$r['jenis']][0] ?? $r['jenis']) ?></td>
          <td><?= h(ringkas_borang($r)) ?><?= $r['bil_lampiran'] ? ' <span class="kecil" title="lampiran">📎' . (int)$r['bil_lampiran'] . '</span>' : '' ?>
            <?php if ($r['catatan']): ?><div class="kecil"><?= h(mb_strimwidth($r['catatan'], 0, 80, '…')) ?></div><?php endif; ?></td>
          <td class="nowrap"><?= $r['tarikh_terima'] ? h(tarikh_ms($r['tarikh_terima'])) : '-' ?></td>
          <td><span class="label <?= $warna[$r['status']] ?? 'kelabu' ?>"><?= h($r['status']) ?></span>
            <?php if (!$buka && $r['tarikh_keputusan']): ?><div class="kecil"><?= h(tarikh_ms($r['tarikh_keputusan'])) ?></div><?php endif; ?></td>
          <td><a href="borang_borang.php?id=<?= (int)$r['id'] ?>"><?= $buka ? 'Buka' : 'Lihat' ?></a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="kad bar-pukal" id="barPukal" hidden>
    <b><span id="bilPilih">0</span> dipilih</b>
    <button name="status" value="Disemak" class="butang kedua kecil-btn">Tandakan disemak</button>
    <button name="status" value="Menunggu ALK" class="butang kedua kecil-btn">Hantar ke ALK</button>
    <span class="pemisah-v"></span>
    <label class="kecil">Tarikh keputusan <input type="date" name="tarikh" value="<?= date('Y-m-d') ?>"></label>
    <label class="kecil">Rujukan <input name="rujukan" list="senaraiRujMinit" placeholder="cth. Minit ALK Bil 1/2026"></label>
    <button name="status" value="Lulus" class="butang kecil-btn" onclick="return confirm('Luluskan semua borang yang dipilih? Rekod ahli akan dikemas kini secara automatik.');">Luluskan</button>
    <button name="status" value="Ditolak" class="pautan-bahaya" onclick="return confirm('Tolak semua borang yang dipilih?');">Tolak</button>
  </div>
</form>
<datalist id="senaraiRujMinit"><?php foreach ($senaraiMinit as $mn): ?><option value="Minit <?= h(JENIS_MESYUARAT[$mn['jenis']][1] ?? $mn['jenis']) ?> Bil <?= (int)$mn['bil'] ?>/<?= (int)$mn['tahun'] ?>"><?php endforeach; ?></datalist>

<script>
(function () {
  var semua = document.getElementById('pilihSemua'), bar = document.getElementById('barPukal');
  function kemas() {
    var n = document.querySelectorAll('.pilih:checked').length;
    document.getElementById('bilPilih').textContent = n; bar.hidden = n === 0;
  }
  semua.addEventListener('change', function () { document.querySelectorAll('.pilih').forEach(function (c) { c.checked = semua.checked; }); kemas(); });
  document.querySelectorAll('.pilih').forEach(function (c) { c.addEventListener('change', kemas); });
})();
</script>
<?php kaki(); ?>
