<?php
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();

$pdo = db();
$st = $pdo->prepare('SELECT * FROM ahli WHERE id = ?');
$st->execute([(int)($_GET['id'] ?? 0)]);
$a = $st->fetch();
if ($a) $a = ahli_penuh($a);
if (!$a) {
    header('Location: ahli.php');
    exit;
}
// Data sulit (No KP, akaun bank, KP waris) disorok; papar penuh perlu sahkan identiti
$penuh = isset($_GET['penuh']) && boleh_sunting();
if ($penuh) {
    perlu_sah_semula();
    audit('LIHAT_PENUH', 'ahli id=' . $a['id'], $a['no_anggota'] ?? '');
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    audit('LIHAT_AHLI', 'ahli id=' . $a['id'], $a['no_anggota'] ?? '');
}
$kp = fn($v) => $penuh ? format_kp($v) : topeng_kp($v);
$st = $pdo->prepare('SELECT r.*, t.kadar_dividen FROM rekod_tahunan r LEFT JOIN tetapan_tahunan t ON t.tahun = r.tahun
    WHERE r.ahli_id = ? ORDER BY r.tahun');
$st->execute([$a['id']]);
$tahunan = $st->fetchAll();

function baris(string $label, $nilai): void
{
    echo '<div class="medan"><span>' . h($label) . '</span><b>' . ($nilai === null || $nilai === '' ? '-' : h($nilai)) . '</b></div>';
}

kepala($a['nama'], 'ahli');
?>
<div class="tajuk-baris">
  <div>
    <a href="ahli.php" class="kecil">‹ Senarai ahli</a>
    <h1><?= h($a['nama']) ?></h1>
    <span class="label <?= $a['status'] === 'Aktif' ? 'hijau' : 'kelabu' ?>"><?= h($a['status']) ?></span>
    <span class="kecil">No Anggota: <b><?= h($a['no_anggota'] ?: '-') ?></b></span>
  </div>
  <div class="butang-butang">
    <a class="butang kedua" href="resit.php?id=<?= (int)$a['id'] ?>&dari=profil">🧾 Resit</a>
    <a class="butang" href="ahli_borang.php?id=<?= (int)$a['id'] ?>">Edit</a>
    <form method="post" action="ahli_padam.php" onsubmit="return confirm('Padam ahli <?= h(addslashes($a['nama'])) ?> beserta semua rekod syer/dividen/simpanannya?\n\nTindakan ini tidak boleh dibatalkan.');">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
      <button class="butang bahaya">Padam</button>
    </form>
  </div>
</div>
<?= papar_flash() ?>
<?= amaran_peti($a) ?>
<?php if (boleh_sunting()): ?>
  <p class="kecil"><?php if ($penuh): ?>🔓 Data sulit dipaparkan penuh (direkodkan dalam log audit). <a href="ahli_lihat.php?id=<?= (int)$a['id'] ?>">Sorok semula</a>
  <?php else: ?>🔒 No KP &amp; akaun bank disorok. <a class="butang kedua butang-tunjuk" href="ahli_lihat.php?id=<?= (int)$a['id'] ?>&amp;penuh=1">Tunjuk penuh</a><?php endif; ?></p>
<?php endif; ?>

<div class="grid-2">
  <section class="kad">
    <h2>Maklumat peribadi</h2>
    <?php
    baris('No Kad Pengenalan', $kp($a['no_kp']));
    baris('Jantina', $a['jantina']);
    baris('Negeri Kelahiran', $a['negeri_lahir']);
    baris('Kewarganegaraan', $a['warganegara']);
    baris('No Telefon', $a['telefon']);
    baris('Emel', $a['emel']);
    baris('Alamat Surat Menyurat', $a['alamat']);
    baris('Tahun SPM', $a['tahun_spm']);
    baris('Batch', $a['batch']);
    baris('Perujuk', $a['perujuk']);
    ?>
  </section>
  <div>
    <section class="kad">
      <h2>Keahlian &amp; bayaran</h2>
      <?php
      baris('Tarikh Daftar', tarikh($a['tarikh_daftar']));
      baris('Tarikh Lulus', tarikh($a['tarikh_lulus']));
      baris('Jumlah Bayaran', rm($a['jumlah_bayaran']));
      baris('Tarikh Bayaran', tarikh($a['tarikh_bayaran']));
      baris('Yuran Pendaftaran', rm($a['yuran_pendaftaran']));
      baris('Syer Asal', rm($a['syer_asal']));
      baris('Tarikh Bayaran Syer', tarikh($a['tarikh_bayaran_syer']));
      baris('Syer Tambahan', rm($a['syer_tambahan']));
      ?>
    </section>
    <section class="kad">
      <h2>Bank &amp; waris</h2>
      <?php
      baris('Nama Bank', $a['nama_bank']);
      baris('No Akaun Bank', $penuh ? $a['no_akaun_bank'] : topeng_akaun($a['no_akaun_bank']));
      baris('Nama Waris', $a['waris_nama']);
      baris('No KP Waris', $kp($a['waris_kp']));
      baris('No Telefon Waris', $a['waris_telefon']);
      baris('Hubungan', $a['waris_hubungan']);
      ?>
    </section>
  </div>
</div>

<section class="kad">
  <h2>Rekod syer, dividen &amp; simpanan</h2>
  <?php if (!$tahunan): ?>
    <p class="kecil">Tiada rekod tahunan.</p>
  <?php else: ?>
  <div class="jadual-skrol">
    <table class="jadual">
      <thead><tr><th>Tahun</th><th class="kanan">Syer 1 Jan</th><th class="kanan">Syer 30 Jun</th><th class="kanan">Syer 31 Dis</th>
        <th class="kanan">Dividen</th><th class="kanan">Honorarium ALK</th><th class="kanan">Simpanan 31 Dis</th><th class="kanan">Jumlah Syer &amp; Simpanan</th></tr></thead>
      <tbody>
      <?php foreach ($tahunan as $t): ?>
        <tr>
          <td><b><?= (int)$t['tahun'] ?></b></td>
          <td class="kanan"><?= rm($t['syer_1jan']) ?></td>
          <td class="kanan"><?= rm($t['syer_30jun']) ?></td>
          <td class="kanan"><?= rm($t['syer_31dis']) ?></td>
          <td class="kanan"><?= rm($t['dividen']) ?><?= $t['kadar_dividen'] !== null ? ' <span class="kecil">(' . (float)$t['kadar_dividen'] . '%)</span>' : '' ?></td>
          <td class="kanan"><?= rm($t['honorarium']) ?></td>
          <td class="kanan"><?= rm($t['simpanan_31dis']) ?></td>
          <td class="kanan"><b><?= rm($t['jumlah_syer_simpanan']) ?></b></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>
<?php kaki(); ?>
