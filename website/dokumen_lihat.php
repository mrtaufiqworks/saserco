<?php
// Pratonton fail dokumen dalam sistem (tanpa muat turun ke komputer)
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/dokumen.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();

$pdo = db();
$st = $pdo->prepare('SELECT * FROM dokumen_fail WHERE id = ?');
$st->execute([(int)($_GET['id'] ?? 0)]);
$f = $st->fetch();
if (!$f) {
    flash('Fail tidak dijumpai.', 'ralat');
    header('Location: dokumen.php');
    exit;
}
$id = (int)$f['id'];
$jenis = jenis_pratonton($f['nama']);
$ext = sambungan($f['nama']);
$laluan = laluan_folder($f['folder_id'] ? (int)$f['folder_id'] : null);
[$lab, $warna] = lencana_fail($f['nama']);
$src = 'dokumen_fail.php?id=' . $id;
$srcMuat = $src . '&muat=1';

// fail sebelum / seterusnya dalam folder yang sama (ikut nama)
$st = $pdo->prepare('SELECT id, nama FROM dokumen_fail WHERE ' . ($f['folder_id'] ? 'folder_id = ?' : 'folder_id IS NULL') . ' ORDER BY nama');
$st->execute($f['folder_id'] ? [$f['folder_id']] : []);
$adik = $st->fetchAll();
$pos = array_search($id, array_map('intval', array_column($adik, 'id')), true);
$sebelum = $pos > 0 ? $adik[$pos - 1] : null;
$selepas = $pos !== false && $pos < count($adik) - 1 ? $adik[$pos + 1] : null;

// Kandungan ZIP (dibaca di pelayan)
$isiZip = null;
if ($jenis === 'zip' && class_exists('ZipArchive')) {
    $z = new ZipArchive();
    $tmpZip = nyahsulit_ke_sementara(dir_dokumen() . '/' . $f['fail']); // fail disimpan berencrypt
    if ($z->open($tmpZip) === true) {
        $isiZip = [];
        for ($i = 0; $i < min($z->numFiles, 2000); $i++) {
            $s = $z->statIndex($i);
            $isiZip[] = ['nama' => $s['name'], 'saiz' => $s['size'], 'folder' => str_ends_with($s['name'], '/')];
        }
        $z->close();
    }
    @unlink($tmpZip);
}

$folderUrl = 'dokumen.php' . ($f['folder_id'] ? '?folder=' . (int)$f['folder_id'] : '');
kepala($f['nama'], 'dokumen');
?>
<div class="lihat-kepala">
  <div class="lihat-tajuk">
    <nav class="breadcrumb">
      <a href="dokumen.php">Fail Dokumen</a>
      <?php foreach ($laluan as $l): ?><span>›</span><a href="dokumen.php?folder=<?= (int)$l['id'] ?>"><?= h($l['nama']) ?></a><?php endforeach; ?>
    </nav>
    <h1><span class="lencana-fail <?= $warna ?>"><?= h(mb_substr($lab, 0, 4)) ?></span> <?= h($f['nama']) ?></h1>
    <span class="kecil"><?= saiz_mesra($f['saiz']) ?> · dikemas kini <?= h(date('d/m/Y g:i a', strtotime($f['dikemaskini']))) ?></span>
  </div>
  <div class="butang-butang">
    <?php if ($sebelum): ?><a class="butang kedua kecil-btn" href="dokumen_lihat.php?id=<?= (int)$sebelum['id'] ?>" title="<?= h($sebelum['nama']) ?>">‹ Sebelum</a><?php endif; ?>
    <?php if ($selepas): ?><a class="butang kedua kecil-btn" href="dokumen_lihat.php?id=<?= (int)$selepas['id'] ?>" title="<?= h($selepas['nama']) ?>">Seterusnya ›</a><?php endif; ?>
    <?php if (in_array($jenis, ['pdf', 'imej'], true)): ?><a class="butang kedua kecil-btn" href="<?= h($src) ?>" target="_blank">Skrin penuh</a><?php endif; ?>
    <a class="butang kecil-btn" href="<?= h($srcMuat) ?>">Muat turun</a>
    <a class="butang kedua kecil-btn" href="<?= h($folderUrl) ?>">Tutup</a>
  </div>
</div>

<div class="pemapar pemapar-<?= $jenis ?>" id="pemapar" data-jenis="<?= $jenis ?>" data-src="<?= h($srcMuat) ?>" data-ext="<?= h($ext) ?>">
<?php switch ($jenis):
  case 'pdf': ?>
    <iframe src="<?= h($src) ?>#view=FitH" title="<?= h($f['nama']) ?>"></iframe>
  <?php break; case 'imej': ?>
    <div class="imej-wrap"><img src="<?= h($src) ?>" alt="<?= h($f['nama']) ?>" id="imejLihat"></div>
  <?php break; case 'video': ?>
    <video src="<?= h($src) ?>" controls preload="metadata"></video>
  <?php break; case 'audio': ?>
    <div class="audio-wrap"><span class="lencana-fail media besar">♪</span><audio src="<?= h($src) ?>" controls preload="metadata"></audio></div>
  <?php break; case 'zip': ?>
    <?php if ($isiZip === null): ?>
      <div class="tiada-pratonton">Kandungan ZIP tidak dapat dibaca.</div>
    <?php else: ?>
      <div class="kad"><b><?= count($isiZip) ?> item dalam arkib</b>
        <table class="jadual"><thead><tr><th>Nama</th><th class="kanan">Saiz</th></tr></thead><tbody>
        <?php foreach ($isiZip as $z): ?>
          <tr><td><?= $z['folder'] ? '<span class="ikon-folder kecil-ikon"></span>' : '' ?><?= h($z['nama']) ?></td><td class="kanan kecil"><?= $z['folder'] ? '' : saiz_mesra($z['saiz']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
  <?php break; case 'tiada': ?>
    <div class="tiada-pratonton">
      <span class="lencana-fail <?= $warna ?> besar"><?= h(mb_substr($lab, 0, 4)) ?></span>
      <p><b>Pratonton tidak tersedia untuk fail .<?= h($ext ?: '?') ?></b></p>
      <p class="kecil"><?= in_array($ext, ['doc', 'ppt'], true) ? 'Format Office lama (.' . h($ext) . ') tidak dapat dipaparkan dalam pelayar. Simpan semula sebagai .' . h($ext) . 'x dalam Office untuk pratonton.' : 'Jenis fail ini hanya boleh dibuka dengan aplikasinya.' ?></p>
      <a class="butang" href="<?= h($srcMuat) ?>">Muat turun</a>
    </div>
  <?php break; default: ?>
    <div class="memuat" id="memuat">Memuatkan pratonton…</div>
    <div id="kandungan"></div>
<?php endswitch; ?>
</div>

<?php if ($jenis === 'word'): ?>
<script src="assets/pratonton/jszip.min.js"></script>
<script src="assets/pratonton/docx-preview.min.js"></script>
<?php elseif ($jenis === 'excel'): ?>
<script src="assets/xlsx.full.min.js"></script>
<?php elseif ($jenis === 'ppt'): ?>
<script src="assets/pratonton/pptx-preview.umd.js"></script>
<?php endif; ?>
<script src="assets/pratonton.js"></script>
<?php kaki(); ?>
