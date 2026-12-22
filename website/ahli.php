<?php
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();

$pdo   = db();
$q     = trim($_GET['q'] ?? '');
$batch = $_GET['batch'] ?? null;
$hal   = max(1, (int)($_GET['hal'] ?? 1));
$saiz  = 50;

$where = [];
$param = [];
if ($q !== '') {
    // No KP / telefon / emel diencrypt: dicari secara tepat melalui indeks buta
    $where[] = '(nama LIKE ? OR no_anggota LIKE ? OR no_kp_bi = ? OR telefon_bi = ? OR emel_bi = ?)';
    $like = '%' . $q . '%';
    array_push($param, $like, $like, bi('no_kp', $q) ?? '', bi('telefon', $q) ?? '', bi('emel', $q) ?? '');
}
if ($batch !== null && $batch !== '') {
    $where[] = 'batch = ?';
    $param[] = $batch;
}
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$st = $pdo->prepare("SELECT COUNT(*) FROM ahli $sqlWhere");
$st->execute($param);
$jumlah = (int)$st->fetchColumn();
$jumHal = max(1, (int)ceil($jumlah / $saiz));
$hal = min($hal, $jumHal);
$mula = ($hal - 1) * $saiz;

// Tahun rekod terkini & jumlah keseluruhan (dikira terus dari DB, ikut tapisan)
$thnAkhir = (int)$pdo->query('SELECT MAX(tahun) FROM rekod_tahunan')->fetchColumn();
$st = $pdo->prepare("SELECT SUM(COALESCE(syer_asal,0) + COALESCE(syer_tambahan,0)) syer, SUM(r.jumlah_syer_simpanan) jumlah
    FROM ahli LEFT JOIN rekod_tahunan r ON r.ahli_id = ahli.id AND r.tahun = ? $sqlWhere");
$st->execute([$thnAkhir, ...$param]);
$jumlahSemua = $st->fetch();

// Rekod yang nampak seperti baris jumlah dari Excel
$baris_jumlah = $pdo->query("SELECT id, nama FROM ahli WHERE nama REGEXP '(?i)kosongkan|^ *(jumlah|total)( keseluruhan)? *$' LIMIT 5")->fetchAll();

$st = $pdo->prepare("SELECT ahli.id, no_anggota, nama, no_kp, telefon, batch, tarikh_lulus, status, yuran_pendaftaran, syer_asal, jumlah_bayaran,
    COALESCE(syer_asal,0) + COALESCE(syer_tambahan,0) AS syer, r.jumlah_syer_simpanan
    FROM ahli LEFT JOIN rekod_tahunan r ON r.ahli_id = ahli.id AND r.tahun = $thnAkhir $sqlWhere
    ORDER BY " . SUSUN_NO_ANGGOTA . ", nama LIMIT $mula, $saiz");
$st->execute($param);
$senarai = array_map('ahli_dec', $st->fetchAll());

$senaraiBatch = $pdo->query("SELECT DISTINCT batch FROM ahli WHERE batch IS NOT NULL AND batch <> '' ORDER BY CAST(REGEXP_SUBSTR(batch, '[0-9]+') AS UNSIGNED), batch")->fetchAll(PDO::FETCH_COLUMN);

function pautan_hal(int $h): string
{
    $g = $_GET;
    $g['hal'] = $h;
    return 'ahli.php?' . http_build_query($g);
}

kepala('Senarai Ahli', 'ahli');
?>
<div class="tajuk-baris">
  <h1>Senarai Ahli <span class="kecil">(<?= number_format($jumlah) ?>)</span></h1>
  <div class="butang-butang">
    <a class="butang kedua" href="import.php">Import Excel</a>
    <a class="butang" href="ahli_borang.php">+ Tambah Ahli</a>
  </div>
</div>
<?= papar_flash() ?>
<?php foreach ($baris_jumlah as $bj): ?>
  <div class="amaran ralat">Rekod <a href="ahli_lihat.php?id=<?= (int)$bj['id'] ?>"><b><?= h($bj['nama']) ?></b></a> nampak seperti baris jumlah dari Excel, bukan ahli sebenar. Jumlah kini dikira automatik di bawah, jadi rekod ini boleh dipadam.</div>
<?php endforeach; ?>

<form class="kad baris-borang" method="get">
  <input type="search" name="q" value="<?= h($q) ?>" placeholder="Cari nama, no anggota, no KP, telefon, emel…" class="lebar">
  <select name="batch">
    <option value="">Semua batch</option>
    <?php foreach ($senaraiBatch as $b): ?>
      <option value="<?= h($b) ?>" <?= $batch === $b ? 'selected' : '' ?>><?= h($b) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="butang">Cari</button>
  <?php if ($q !== '' || $batch): ?><a href="ahli.php" class="kecil">Kosongkan</a><?php endif; ?>
</form>

<div class="kad jadual-skrol">
  <table class="jadual">
    <thead><tr><th>No Anggota</th><th>Nama</th><?php if (!peti_aktif()): ?><th>No KP</th><th>Telefon</th><?php endif; ?><th>Batch</th><th>Tarikh Lulus</th><th>Status</th><th class="kanan" title="Syer asal + syer tambahan">Syer (RM)</th><th class="kanan" title="Jumlah syer &amp; simpanan">S&amp;S<?= $thnAkhir ? ' ' . $thnAkhir : '' ?></th><th>Resit</th></tr></thead>
    <tbody>
    <?php if (!$senarai): ?>
      <tr><td colspan="10" class="kecil">Tiada rekod dijumpai.</td></tr>
    <?php endif; ?>
    <?php foreach ($senarai as $a): ?>
      <tr class="boleh-klik" onclick="location='ahli_lihat.php?id=<?= (int)$a['id'] ?>'">
        <td class="nowrap"><?= h($a['no_anggota'] ?: '-') ?></td>
        <td><a href="ahli_lihat.php?id=<?= (int)$a['id'] ?>"><?= h($a['nama']) ?></a></td>
        <?php if (!peti_aktif()): ?><td class="nowrap"><span class="topeng"><?= h(topeng_kp($a['no_kp'])) ?></span></td>
        <td><?= h($a['telefon'] ?: '-') ?></td><?php endif; ?>
        <td class="nowrap"><?= h($a['batch'] ?: '-') ?></td>
        <td><?= tarikh($a['tarikh_lulus']) ?></td>
        <td><span class="label <?= $a['status'] === 'Aktif' ? 'hijau' : 'kelabu' ?>"><?= h($a['status']) ?></span></td>
        <td class="kanan"><?= $a['syer'] > 0 ? number_format((float)$a['syer'], 2) : '-' ?></td>
        <td class="kanan"><?= $a['jumlah_syer_simpanan'] !== null ? number_format((float)$a['jumlah_syer_simpanan'], 2) : '-' ?></td>
        <td class="nowrap"><?php if ($a['yuran_pendaftaran'] !== null || $a['syer_asal'] !== null || $a['jumlah_bayaran'] !== null): ?>
          <a class="pautan-resit" href="resit.php?id=<?= (int)$a['id'] ?>" onclick="event.stopPropagation()" title="Pratonton resit pendaftaran">🧾 Lihat</a>
          <?php else: ?><span class="kecil" title="Tiada maklumat bayaran">—</span><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <?php if ($jumlah): ?>
    <tfoot><tr class="baris-jumlah">
      <td colspan="7">JUMLAH KESELURUHAN <span class="kecil">(<?= number_format($jumlah) ?> ahli<?= ($q !== '' || $batch) ? ', ikut tapisan' : '' ?>)</span></td>
      <td class="kanan"><?= number_format((float)$jumlahSemua['syer'], 2) ?></td>
      <td class="kanan"><?= number_format((float)$jumlahSemua['jumlah'], 2) ?></td><td></td>
    </tr></tfoot>
    <?php endif; ?>
  </table>
</div>

<?php if ($jumHal > 1): ?>
<div class="halaman">
  <?php if ($hal > 1): ?><a href="<?= h(pautan_hal($hal - 1)) ?>">‹ Sebelum</a><?php endif; ?>
  <span>Halaman <?= $hal ?> / <?= $jumHal ?></span>
  <?php if ($hal < $jumHal): ?><a href="<?= h(pautan_hal($hal + 1)) ?>">Seterusnya ›</a><?php endif; ?>
</div>
<?php endif; ?>
<?php kaki(); ?>
