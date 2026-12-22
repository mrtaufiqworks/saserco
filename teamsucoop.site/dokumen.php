<?php
// Fail Dokumen: pengurus folder & fail
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/dokumen.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();

$pdo = db();
$folder = (int)($_GET['folder'] ?? 0) ?: null;
$q = trim($_GET['q'] ?? '');
$susun = in_array($_GET['susun'] ?? '', ['nama', 'tarikh', 'saiz'], true) ? $_GET['susun'] : 'nama';

$laluan = laluan_folder($folder);
if ($folder && !$laluan) {
    header('Location: dokumen.php');
    exit;
}

$orderFolder = $susun === 'tarikh' ? 'f.dikemaskini DESC' : 'f.nama';
$orderFail = ['nama' => 'nama', 'tarikh' => 'dikemaskini DESC', 'saiz' => 'saiz DESC'][$susun];

if ($q !== '') {
    $like = '%' . $q . '%';
    $st = $pdo->prepare("SELECT f.*, (SELECT COUNT(*) FROM dokumen_folder c WHERE c.parent_id = f.id) + (SELECT COUNT(*) FROM dokumen_fail d WHERE d.folder_id = f.id) bil
        FROM dokumen_folder f WHERE f.nama LIKE ? ORDER BY $orderFolder LIMIT 200");
    $st->execute([$like]);
    $folders = $st->fetchAll();
    $st = $pdo->prepare("SELECT * FROM dokumen_fail WHERE nama LIKE ? ORDER BY $orderFail LIMIT 500");
    $st->execute([$like]);
    $fails = $st->fetchAll();
} else {
    $st = $pdo->prepare("SELECT f.*, (SELECT COUNT(*) FROM dokumen_folder c WHERE c.parent_id = f.id) + (SELECT COUNT(*) FROM dokumen_fail d WHERE d.folder_id = f.id) bil
        FROM dokumen_folder f WHERE " . ($folder ? 'f.parent_id = ?' : 'f.parent_id IS NULL') . " ORDER BY $orderFolder");
    $st->execute($folder ? [$folder] : []);
    $folders = $st->fetchAll();
    $st = $pdo->prepare('SELECT * FROM dokumen_fail WHERE ' . ($folder ? 'folder_id = ?' : 'folder_id IS NULL') . " ORDER BY $orderFail");
    $st->execute($folder ? [$folder] : []);
    $fails = $st->fetchAll();
}

// laluan teks bagi setiap folder (untuk hasil carian & dialog pindah)
$semua = semua_folder();
$peta = [];
foreach ($semua as $f) $peta[(int)$f['id']] = $f;
$laluanTeks = function (?int $id) use ($peta) {
    $b = [];
    $had = 50;
    while ($id && isset($peta[$id]) && $had--) { array_unshift($b, $peta[$id]['nama']); $id = $peta[$id]['parent_id'] ? (int)$peta[$id]['parent_id'] : null; }
    return $b ? implode(' / ', $b) : 'Fail Dokumen';
};
$jumlah = $pdo->query('SELECT COUNT(*) n, COALESCE(SUM(saiz),0) s FROM dokumen_fail')->fetch();
$url = fn(array $p) => 'dokumen.php?' . http_build_query(array_filter($p + ['folder' => $folder, 'susun' => $susun !== 'nama' ? $susun : null], fn($v) => $v !== null && $v !== ''));

kepala('Fail Dokumen', 'dokumen');
?>
<div class="tajuk-baris">
  <div>
    <nav class="breadcrumb">
      <a href="dokumen.php">Fail Dokumen</a>
      <?php foreach ($laluan as $l): ?><span>›</span><a href="dokumen.php?folder=<?= (int)$l['id'] ?>"><?= h($l['nama']) ?></a><?php endforeach; ?>
    </nav>
    <h1><?= $q !== '' ? 'Hasil carian "' . h($q) . '"' : h($laluan ? end($laluan)['nama'] : 'Fail Dokumen') ?></h1>
  </div>
  <form class="cari-dokumen" method="get">
    <input type="search" name="q" value="<?= h($q) ?>" placeholder="Cari fail atau folder…">
  </form>
</div>
<?= papar_flash() ?>

<?php if ($q === ''): ?>
<div class="bar-alat-dok">
  <button type="button" class="butang" id="btnFolderBaru">+ Folder baru</button>
  <label class="butang kedua">⇧ Muat naik fail<input type="file" id="inputFail" multiple hidden></label>
  <label class="butang kedua">⇧ Muat naik folder<input type="file" id="inputFolder" webkitdirectory multiple hidden></label>
  <span class="kecil ruang-kanan">Susun:
    <?php foreach (['nama' => 'Nama', 'tarikh' => 'Terkini', 'saiz' => 'Saiz'] as $k => $l): ?>
      <a href="<?= h($url(['susun' => $k])) ?>" class="<?= $susun === $k ? 'tebal' : '' ?>"><?= $l ?></a>
    <?php endforeach; ?>
  </span>
</div>
<?php else: ?>
<p><a href="dokumen.php">‹ Kembali ke Fail Dokumen</a></p>
<?php endif; ?>

<div class="kad jadual-skrol kawasan-lepas" id="kawasanLepas">
  <table class="jadual jadual-dokumen">
    <thead><tr><th class="sempit"><input type="checkbox" id="pilihSemua" title="Pilih semua"></th><th>Nama</th>
      <?php if ($q !== ''): ?><th>Lokasi</th><?php endif; ?><th class="sorok-kecil">Jenis</th><th class="kanan">Saiz</th><th class="sorok-kecil">Dikemas kini</th><th class="sempit"></th></tr></thead>
    <tbody>
    <?php if ($folder && $q === ''): $induk = count($laluan) > 1 ? (int)$laluan[count($laluan) - 2]['id'] : 0; ?>
      <tr class="baris-naik"><td></td><td colspan="5"><a href="dokumen.php<?= $induk ? '?folder=' . $induk : '' ?>">↰ Folder induk</a></td></tr>
    <?php endif; ?>
    <?php foreach ($folders as $f): ?>
      <tr data-jenis="folder" data-id="<?= (int)$f['id'] ?>" data-nama="<?= h($f['nama']) ?>">
        <td><input type="checkbox" class="pilih"></td>
        <td><a class="nama-item" href="dokumen.php?folder=<?= (int)$f['id'] ?>"><span class="ikon-folder"></span><?= h($f['nama']) ?></a></td>
        <?php if ($q !== ''): ?><td class="kecil"><?= h($laluanTeks($f['parent_id'] ? (int)$f['parent_id'] : null)) ?></td><?php endif; ?>
        <td class="kecil sorok-kecil">Folder</td>
        <td class="kanan kecil"><?= (int)$f['bil'] ?> item</td>
        <td class="kecil nowrap sorok-kecil"><?= h(date('d/m/Y g:i a', strtotime($f['dikemaskini']))) ?></td>
        <td><button type="button" class="btn-menu" title="Tindakan">⋯</button></td>
      </tr>
    <?php endforeach; ?>
    <?php foreach ($fails as $f): [$lab, $warna] = lencana_fail($f['nama']); ?>
      <tr data-jenis="fail" data-id="<?= (int)$f['id'] ?>" data-nama="<?= h($f['nama']) ?>">
        <td><input type="checkbox" class="pilih"></td>
        <td><a class="nama-item" href="dokumen_lihat.php?id=<?= (int)$f['id'] ?>">
          <span class="lencana-fail <?= $warna ?>"><?= h(mb_substr($lab, 0, 4)) ?></span><?= h($f['nama']) ?></a></td>
        <?php if ($q !== ''): ?><td class="kecil"><a href="dokumen.php<?= $f['folder_id'] ? '?folder=' . (int)$f['folder_id'] : '' ?>"><?= h($laluanTeks($f['folder_id'] ? (int)$f['folder_id'] : null)) ?></a></td><?php endif; ?>
        <td class="kecil sorok-kecil"><?= h($lab) ?></td>
        <td class="kanan kecil nowrap"><?= saiz_mesra($f['saiz']) ?></td>
        <td class="kecil nowrap sorok-kecil"><?= h(date('d/m/Y g:i a', strtotime($f['dikemaskini']))) ?></td>
        <td><button type="button" class="btn-menu" title="Tindakan">⋯</button></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$folders && !$fails): ?>
      <tr><td colspan="7"><div class="kosong-dok"><?= $q !== '' ? 'Tiada fail atau folder sepadan.' : '<b>Folder ini kosong.</b><br>Seret &amp; lepas fail atau folder ke sini, atau guna butang <b>Muat naik</b> di atas.' ?></div></td></tr>
    <?php endif; ?>
    </tbody>
  </table>
  <div class="tindih-lepas" id="tindihLepas"><div>Lepaskan untuk muat naik ke <b><?= h($laluan ? end($laluan)['nama'] : 'Fail Dokumen') ?></b></div></div>
</div>
<p class="kecil">Jumlah: <?= number_format((int)$jumlah['n']) ?> fail · <?= saiz_mesra($jumlah['s']) ?> · Had setiap muat naik: <?= saiz_mesra(had_muat_naik()) ?></p>

<div class="kad bar-pukal" id="barPukal" hidden>
  <b><span id="bilPilih">0</span> dipilih</b>
  <button type="button" class="butang kedua kecil-btn" id="btnPindahPukal">Pindah ke…</button>
  <button type="button" class="pautan-bahaya" id="btnPadamPukal">Padam</button>
</div>

<!-- menu tindakan -->
<div class="menu-tindakan" id="menuTindakan" hidden>
  <button type="button" data-t="buka">Pratonton</button>
  <button type="button" data-t="muat">Muat turun</button>
  <button type="button" data-t="namakan">Namakan semula</button>
  <button type="button" data-t="pindah">Pindah ke…</button>
  <button type="button" data-t="padam" class="merah">Padam</button>
</div>

<dialog id="dialogNama" class="dialog">
  <form method="dialog">
    <h3 id="dialogNamaTajuk">Folder baru</h3>
    <input id="dialogNamaInput" autocomplete="off" required maxlength="200">
    <div class="tindakan"><button class="butang" value="ok">Simpan</button><button class="butang kedua" value="batal" formnovalidate>Batal</button></div>
  </form>
</dialog>

<dialog id="dialogPindah" class="dialog">
  <form method="dialog">
    <h3>Pindah ke folder</h3>
    <div class="pokok" id="pokokFolder">
      <label><input type="radio" name="ke" value="" checked> <b>Fail Dokumen</b> (utama)</label>
      <?php foreach (pokok_folder(null, 0, $semua) as $p): ?>
        <label style="padding-left:<?= 10 + $p['aras'] * 18 ?>px"><input type="radio" name="ke" value="<?= $p['id'] ?>"> <span class="ikon-folder kecil-ikon"></span><?= h($p['nama']) ?></label>
      <?php endforeach; ?>
    </div>
    <div class="tindakan"><button class="butang" value="ok">Pindah</button><button class="butang kedua" value="batal">Batal</button></div>
  </form>
</dialog>

<div class="panel-muat" id="panelMuat" hidden><b>Muat naik</b><div id="senaraiMuat"></div></div>

<script>
window.DOK = { csrf: <?= json_encode(csrf_token()) ?>, folder: <?= (int)$folder ?>, had: <?= had_muat_naik() ?> };
</script>
<script src="assets/dokumen.js"></script>
<?php kaki(); ?>
