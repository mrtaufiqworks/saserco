<?php
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/surat.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();

$pdo = db();
$q = trim($_GET['q'] ?? '');
$kategori = $_GET['kategori'] ?? '';
$tahun = (int)($_GET['tahun'] ?? 0);

$where = [];
$param = [];
if ($q !== '') {
    $where[] = '(tajuk LIKE ? OR penerima LIKE ? OR rujukan LIKE ?)';
    array_push($param, "%$q%", "%$q%", "%$q%");
}
if ($kategori !== '') { $where[] = 'kategori = ?'; $param[] = $kategori; }
if ($tahun) { $where[] = 'tahun = ?'; $param[] = $tahun; }
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$st = $pdo->prepare("SELECT * FROM surat $sqlWhere ORDER BY tahun DESC, bil DESC LIMIT 500");
$st->execute($param);
$senarai = $st->fetchAll();
$senaraiKategori = $pdo->query('SELECT DISTINCT kategori FROM surat WHERE kategori IS NOT NULL ORDER BY kategori')->fetchAll(PDO::FETCH_COLUMN);
$senaraiTahun = $pdo->query('SELECT DISTINCT tahun FROM surat ORDER BY tahun DESC')->fetchAll(PDO::FETCH_COLUMN);

function penerima_ringkas(?string $p): string
{
    $b = baris((string)$p);
    return $b ? str_replace('**', '', $b[0]) : '-';
}

kepala('Surat Rasmi', 'surat');
?>
<div class="tajuk-baris">
  <h1>Surat Rasmi <span class="kecil">(<?= count($senarai) ?>)</span></h1>
  <a class="butang" href="surat_borang.php">+ Surat Baru</a>
</div>
<?= papar_flash() ?>

<form class="kad baris-borang" method="get">
  <input type="search" name="q" value="<?= h($q) ?>" placeholder="Cari tajuk, penerima atau rujukan…" class="lebar">
  <select name="kategori" onchange="this.form.submit()">
    <option value="">Semua kategori</option>
    <?php foreach ($senaraiKategori as $k): ?><option <?= $kategori === $k ? 'selected' : '' ?>><?= h($k) ?></option><?php endforeach; ?>
  </select>
  <select name="tahun" onchange="this.form.submit()">
    <option value="">Semua tahun</option>
    <?php foreach ($senaraiTahun as $t): ?><option <?= $tahun === (int)$t ? 'selected' : '' ?>><?= (int)$t ?></option><?php endforeach; ?>
  </select>
  <button class="butang">Cari</button>
</form>

<div class="kad jadual-skrol">
  <table class="jadual">
    <thead><tr><th>Rujukan</th><th>Tarikh</th><th>Tajuk</th><th>Penerima</th><th>Kategori</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php if (!$senarai): ?>
      <tr><td colspan="7" class="kecil">Belum ada surat. Klik <b>+ Surat Baru</b> untuk mula.</td></tr>
    <?php endif; ?>
    <?php foreach ($senarai as $r): ?>
      <tr>
        <td class="nowrap"><b><?= h($r['rujukan'] ?: $r['bil'] . '/' . $r['tahun']) ?></b></td>
        <td class="nowrap"><?= $r['tarikh'] ? h(tarikh_ms($r['tarikh'])) : '-' ?></td>
        <td><a href="surat_borang.php?id=<?= (int)$r['id'] ?>"><?= h(mb_strimwidth(str_replace('**', '', (string)$r['tajuk']), 0, 90, '…')) ?></a></td>
        <td><?= h(penerima_ringkas($r['penerima'])) ?></td>
        <td class="kecil"><?= h($r['kategori'] ?: '-') ?></td>
        <td><span class="label <?= $r['status'] === 'Dihantar' ? 'hijau' : 'kelabu' ?>"><?= h($r['status']) ?></span></td>
        <td class="nowrap"><a href="surat_borang.php?id=<?= (int)$r['id'] ?>">Edit</a> · <a href="surat_cetak.php?id=<?= (int)$r['id'] ?>" target="_blank">Cetak</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php kaki(); ?>
