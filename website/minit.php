<?php
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/minit.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();

$pdo = db();
$tahun = (int)($_GET['tahun'] ?? 0);
$jenis = $_GET['jenis'] ?? '';
$where = []; $param = [];
if (isset(JENIS_MESYUARAT[$jenis])) { $where[] = 'jenis = ?'; $param[] = $jenis; }
if ($tahun) { $where[] = 'tahun = ?'; $param[] = $tahun; }
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$st = $pdo->prepare("SELECT * FROM minit $sqlWhere ORDER BY tarikh DESC, tahun DESC, bil DESC");
$st->execute($param);
$senarai = $st->fetchAll();
$senaraiTahun = $pdo->query('SELECT DISTINCT tahun FROM minit ORDER BY tahun DESC')->fetchAll(PDO::FETCH_COLUMN);
// notis yang sudah berlalu tetapi belum ada minit
$tiadaMinit = $pdo->query("SELECT m.* FROM mesyuarat m LEFT JOIN minit n ON n.mesyuarat_id = m.id
    WHERE n.id IS NULL AND m.tarikh IS NOT NULL AND m.tarikh <= CURDATE() ORDER BY m.tarikh DESC LIMIT 5")->fetchAll();

kepala('Minit Mesyuarat', 'minit');
?>
<div class="tajuk-baris">
  <h1>Minit Mesyuarat</h1>
  <a class="butang" href="minit_borang.php">+ Minit Baru</a>
</div>
<?= papar_flash() ?>

<?php if ($tiadaMinit): ?>
<div class="kad kad-sorot">
  <div class="kecil">Mesyuarat yang belum ada minit</div>
  <?php foreach ($tiadaMinit as $t): ?>
    <div class="baris-belum"><span><b><?= h(JENIS_MESYUARAT[$t['jenis']][0] ?? '') ?> Bil <?= (int)$t['bil'] ?>/<?= (int)$t['tahun'] ?></b> · <?= h(tarikh_ms($t['tarikh'])) ?></span>
      <a class="butang kecil-btn" href="minit_borang.php?mesyuarat=<?= (int)$t['id'] ?>">Sediakan minit</a></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<form class="kad baris-borang" method="get">
  <select name="jenis" onchange="this.form.submit()">
    <option value="">Semua jenis</option>
    <?php foreach (JENIS_MESYUARAT as $k => $j): ?><option value="<?= $k ?>" <?= $jenis === $k ? 'selected' : '' ?>><?= h($j[0]) ?></option><?php endforeach; ?>
  </select>
  <select name="tahun" onchange="this.form.submit()">
    <option value="">Semua tahun</option>
    <?php foreach ($senaraiTahun as $t): ?><option <?= $tahun === (int)$t ? 'selected' : '' ?>><?= (int)$t ?></option><?php endforeach; ?>
  </select>
</form>

<div class="kad jadual-skrol">
  <table class="jadual">
    <thead><tr><th>Bil</th><th>Mesyuarat</th><th>Tarikh</th><th class="kanan">Hadir</th><th class="kanan">Agenda</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php if (!$senarai): ?><tr><td colspan="7" class="kecil">Belum ada minit. Klik <b>+ Minit Baru</b>, atau <b>Sediakan minit</b> dari notis panggilan.</td></tr><?php endif; ?>
    <?php foreach ($senarai as $r): $kh = json_selamat($r['kehadiran'], []); $ag = json_selamat($r['agenda'], []); ?>
      <tr>
        <td class="nowrap"><b><?= (int)$r['bil'] ?>/<?= (int)$r['tahun'] ?></b></td>
        <td><a href="minit_borang.php?id=<?= (int)$r['id'] ?>"><?= h(JENIS_MESYUARAT[$r['jenis']][0] ?? $r['jenis']) ?></a><div class="kecil"><?= h($r['rujukan']) ?></div></td>
        <td class="nowrap"><?= $r['tarikh'] ? h(tarikh_ms($r['tarikh'], true)) : '-' ?></td>
        <td class="kanan"><?= count($kh['hadir'] ?? []) ?>/<?= count($kh['hadir'] ?? []) + count($kh['tidak'] ?? []) ?></td>
        <td class="kanan"><?= count($ag) ?></td>
        <td><span class="label <?= $r['status'] === 'Disahkan' ? 'hijau' : 'kelabu' ?>"><?= h($r['status']) ?></span></td>
        <td class="nowrap"><a href="minit_borang.php?id=<?= (int)$r['id'] ?>">Edit</a> · <a href="minit_cetak.php?id=<?= (int)$r['id'] ?>" target="_blank">Cetak</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php kaki(); ?>
