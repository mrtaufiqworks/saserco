<?php
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/notis.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();

$pdo   = db();
$jenis = $_GET['jenis'] ?? '';
$tahun = (int)($_GET['tahun'] ?? 0);

$where = [];
$param = [];
if (isset(JENIS_MESYUARAT[$jenis])) { $where[] = 'm.jenis = ?'; $param[] = $jenis; }
if ($tahun) { $where[] = 'm.tahun = ?'; $param[] = $tahun; }
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$st = $pdo->prepare("SELECT m.*, (SELECT COUNT(*) FROM mesyuarat_agenda a WHERE a.mesyuarat_id = m.id) bil_agenda,
    (SELECT n.id FROM minit n WHERE n.mesyuarat_id = m.id LIMIT 1) minit_id
    FROM mesyuarat m $sqlWhere ORDER BY m.tahun DESC, m.tarikh DESC, m.bil DESC");
$st->execute($param);
$senarai = $st->fetchAll();
$senaraiTahun = $pdo->query('SELECT DISTINCT tahun FROM mesyuarat ORDER BY tahun DESC')->fetchAll(PDO::FETCH_COLUMN);
$akanDatang = $pdo->query('SELECT * FROM mesyuarat WHERE tarikh >= CURDATE() ORDER BY tarikh, masa_mula LIMIT 1')->fetch();

kepala('Mesyuarat', 'mesyuarat');
?>
<div class="tajuk-baris">
  <h1>Mesyuarat</h1>
  <div class="butang-butang">
    <a class="butang" href="mesyuarat_borang.php">+ Notis Panggilan Baru</a>
  </div>
</div>
<?= papar_flash() ?>

<?php if ($akanDatang): ?>
  <div class="kad kad-sorot">
    <div class="kecil">Mesyuarat akan datang</div>
    <b><?= h(JENIS_MESYUARAT[$akanDatang['jenis']][0] ?? '') ?> Bil <?= (int)$akanDatang['bil'] ?>/<?= (int)$akanDatang['tahun'] ?></b>
    <div><?= h(tarikh_ms($akanDatang['tarikh'], true)) ?><?= $akanDatang['masa_mula'] ? ', ' . h(masa_ms($akanDatang['masa_mula'])) : '' ?><?= $akanDatang['tempat'] ? ' · ' . h($akanDatang['tempat']) : '' ?></div>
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
    <thead><tr><th>Bil</th><th>Mesyuarat</th><th>Tarikh</th><th>Tempat</th><th class="kanan">Agenda</th><th>Notis</th><th>Minit</th><th></th></tr></thead>
    <tbody>
    <?php if (!$senarai): ?>
      <tr><td colspan="8" class="kecil">Belum ada notis panggilan. Klik <b>+ Notis Panggilan Baru</b> untuk mula.</td></tr>
    <?php endif; ?>
    <?php foreach ($senarai as $r): ?>
      <tr>
        <td class="nowrap"><b><?= (int)$r['bil'] ?>/<?= (int)$r['tahun'] ?></b></td>
        <td><a href="mesyuarat_borang.php?id=<?= (int)$r['id'] ?>"><?= h(JENIS_MESYUARAT[$r['jenis']][0] ?? $r['jenis']) ?></a>
          <div class="kecil"><?= h($r['rujukan']) ?></div></td>
        <td class="nowrap"><?= $r['tarikh'] ? h(tarikh_ms($r['tarikh'], true)) : '-' ?><div class="kecil"><?= h(masa_ms($r['masa_mula'])) ?></div></td>
        <td><?= h($r['tempat'] ?: '-') ?><div class="kecil"><?= h($r['tatacara']) ?></div></td>
        <td class="kanan"><?= (int)$r['bil_agenda'] ?></td>
        <td><span class="label <?= $r['status'] === 'Dihantar' ? 'hijau' : 'kelabu' ?>"><?= h($r['status']) ?></span></td>
        <td class="nowrap"><?php if ($r['minit_id']): ?><a href="minit_borang.php?id=<?= (int)$r['minit_id'] ?>">Lihat minit</a><?php else: ?><a href="minit_borang.php?mesyuarat=<?= (int)$r['id'] ?>">+ Minit</a><?php endif; ?></td>
        <td class="nowrap"><a href="mesyuarat_borang.php?id=<?= (int)$r['id'] ?>">Edit</a> · <a href="notis_cetak.php?id=<?= (int)$r['id'] ?>" target="_blank">Cetak</a> · <a href="kehadiran_borang.php?mesyuarat=<?= (int)$r['id'] ?>">Kehadiran</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php kaki(); ?>
