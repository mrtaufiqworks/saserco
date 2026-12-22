<?php
// Kehadiran mesyuarat & elaun: senarai, kadar elaun, emel Bendahari & peringatan
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/kehadiran.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    semak_csrf($_POST['csrf'] ?? '');
    $t = $_POST['tindakan'] ?? '';
    if ($t === 'kadar') {
        if (!adalah_admin()) tolak_akses('Hanya admin boleh menukar kadar elaun.');
        simpan_kadar_elaun((float)($_POST['elaun_fizikal'] ?? 0), (float)($_POST['elaun_talian'] ?? 0));
        flash('Kadar elaun dikemas kini. Kadar baharu digunakan untuk rekod kehadiran yang dibuat selepas ini.');
    } elseif ($t === 'emel') {
        if (!adalah_admin()) tolak_akses('Hanya admin boleh menukar emel Bendahari.');
        $e = simpan_emel_bendahari((string)($_POST['emel_bendahari'] ?? ''));
        flash($e ?: 'Emel Bendahari disimpan.', $e ? 'ralat' : 'berjaya');
    } elseif ($t === 'peringatan') {
        perlu_sunting();
        [$ok, $msg] = hantar_peringatan_bendahari(null, (string)($_POST['nota'] ?? ''));
        flash($msg, $ok ? 'berjaya' : 'ralat');
    }
    header('Location: kehadiran.php' . (isset($_GET['tahun']) ? '?tahun=' . (int)$_GET['tahun'] : ''));
    exit;
}

$senaraiTahun = $pdo->query('SELECT DISTINCT tahun FROM mesyuarat ORDER BY tahun DESC')->fetchAll(PDO::FETCH_COLUMN);
$tahun = (int)($_GET['tahun'] ?? ($senaraiTahun[0] ?? date('Y')));
$kadar = kadar_elaun();
$belum = elaun_belum_dibayar();
$emelB = emel_bendahari();

$st = $pdo->prepare("SELECT m.*,
    SUM(k.cara_hadir = 'Fizikal') fizikal, SUM(k.cara_hadir = 'Dalam Talian') talian, SUM(k.cara_hadir = 'Tidak Hadir') tidak,
    COALESCE(SUM(CASE WHEN k.cara_hadir <> 'Tidak Hadir' THEN k.elaun END), 0) elaun,
    COALESCE(SUM(CASE WHEN k.cara_hadir <> 'Tidak Hadir' AND k.dibayar = 0 THEN k.elaun END), 0) belum,
    COUNT(k.id) direkod
    FROM mesyuarat m LEFT JOIN kehadiran_mesyuarat k ON k.mesyuarat_id = m.id
    WHERE m.tahun = ? GROUP BY m.id ORDER BY m.tarikh DESC, m.id DESC");
$st->execute([$tahun]);
$mesy = $st->fetchAll();

$st = $pdo->prepare("SELECT k.nama, MAX(k.no_anggota) no_anggota, SUM(k.cara_hadir = 'Fizikal') fizikal, SUM(k.cara_hadir = 'Dalam Talian') talian,
    SUM(k.cara_hadir = 'Tidak Hadir') tidak, SUM(CASE WHEN k.cara_hadir <> 'Tidak Hadir' THEN k.elaun ELSE 0 END) elaun,
    SUM(CASE WHEN k.cara_hadir <> 'Tidak Hadir' AND k.dibayar = 1 THEN k.elaun ELSE 0 END) dibayar
    FROM kehadiran_mesyuarat k JOIN mesyuarat m ON m.id = k.mesyuarat_id
    WHERE m.tahun = ? GROUP BY k.nama ORDER BY k.nama");
$st->execute([$tahun]);
$orang = $st->fetchAll();
$tok = h(csrf_token());

kepala('Kehadiran Mesyuarat', 'kehadiran');
?>
<div class="tajuk-baris"><h1>Kehadiran &amp; elaun</h1></div>
<?= papar_flash() ?>

<?php if ($belum['bil'] > 0): ?>
  <div class="kad kad-sorot">
    <div class="kecil">Elaun kehadiran belum dibayar</div>
    <b><?= rm($belum['jumlah']) ?></b>
    <div><?= $belum['bil'] ?> kehadiran daripada <?= $belum['mesyuarat'] ?> mesyuarat</div>
    <?php if (boleh_sunting()): ?>
      <form method="post" class="baris-borang" style="margin-top:10px" onsubmit="return confirm('Hantar emel peringatan kepada Bendahari sekarang?');">
        <input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="tindakan" value="peringatan">
        <input name="nota" maxlength="300" placeholder="Nota tambahan (pilihan), cth. mohon dibayar sebelum 30 hb">
        <button class="butang" <?= $emelB && smtp_sedia() ? '' : 'disabled' ?>>✉ Hantar peringatan kepada Bendahari</button>
      </form>
      <?php if (!$emelB): ?><p class="kecil">Tetapkan emel Bendahari di bawah dahulu.</p>
      <?php elseif (!smtp_sedia()): ?><p class="kecil">Emel notifikasi (SMTP) belum ditetapkan di Tetapan.</p><?php endif; ?>
    <?php endif; ?>
  </div>
<?php endif; ?>

<form class="kad baris-borang" method="get">
  <select name="tahun" onchange="this.form.submit()">
    <?php foreach ($senaraiTahun ?: [date('Y')] as $t): ?><option <?= $tahun === (int)$t ? 'selected' : '' ?>><?= (int)$t ?></option><?php endforeach; ?>
  </select>
</form>

<div class="kad jadual-skrol">
  <h2>Mesyuarat <?= $tahun ?></h2>
  <table class="jadual">
    <thead><tr><th>Mesyuarat</th><th>Tarikh</th><th class="kanan">Fizikal</th><th class="kanan">Dalam talian</th><th class="kanan">Tidak hadir</th><th class="kanan">Elaun</th><th class="kanan">Belum dibayar</th><th></th></tr></thead>
    <tbody>
    <?php if (!$mesy): ?><tr><td colspan="8" class="kecil">Tiada mesyuarat untuk tahun ini. Mesyuarat diambil dari menu Notis Panggilan.</td></tr><?php endif; ?>
    <?php foreach ($mesy as $m): ?>
      <tr>
        <td><b><?= h(label_mesyuarat($m)) ?></b><div class="kecil"><?= h($m['tatacara'] ?: '') ?></div></td>
        <td class="nowrap"><?= $m['tarikh'] ? h(tarikh_ms($m['tarikh'])) : '-' ?></td>
        <?php if ((int)$m['direkod']): ?>
          <td class="kanan"><?= (int)$m['fizikal'] ?></td><td class="kanan"><?= (int)$m['talian'] ?></td><td class="kanan"><?= (int)$m['tidak'] ?></td>
          <td class="kanan"><?= rm($m['elaun']) ?></td>
          <td class="kanan"><?= (float)$m['belum'] > 0 ? '<span class="cip merah">' . rm($m['belum']) . '</span>' : '<span class="cip hijau">Selesai</span>' ?></td>
        <?php else: ?>
          <td colspan="5" class="kecil">Belum direkod</td>
        <?php endif; ?>
        <td class="nowrap"><a href="kehadiran_borang.php?mesyuarat=<?= (int)$m['id'] ?>"><?= (int)$m['direkod'] ? 'Lihat / kemas kini' : '+ Rekod kehadiran' ?></a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php if ($orang): ?>
<div class="kad jadual-skrol">
  <h2>Ringkasan elaun mengikut individu (<?= $tahun ?>)</h2>
  <table class="jadual">
    <thead><tr><th>Nama</th><th class="kanan">Fizikal</th><th class="kanan">Dalam talian</th><th class="kanan">Tidak hadir</th><th class="kanan">Jumlah elaun</th><th class="kanan">Dibayar</th><th class="kanan">Belum</th></tr></thead>
    <tbody>
    <?php foreach ($orang as $o): $b = (float)$o['elaun'] - (float)$o['dibayar']; ?>
      <tr>
        <td><b><?= h($o['nama']) ?></b><?php if ($o['no_anggota']): ?><div class="kecil"><?= h($o['no_anggota']) ?></div><?php endif; ?></td>
        <td class="kanan"><?= (int)$o['fizikal'] ?></td><td class="kanan"><?= (int)$o['talian'] ?></td><td class="kanan"><?= (int)$o['tidak'] ?></td>
        <td class="kanan"><?= rm($o['elaun']) ?></td><td class="kanan"><?= rm($o['dibayar']) ?></td>
        <td class="kanan"><?= $b > 0 ? '<span class="merah"><b>' . rm($b) . '</b></span>' : '-' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
<div class="grid-2">
  <section class="kad">
    <h2>Kadar elaun</h2>
    <form method="post" class="grid-borang">
      <input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="tindakan" value="kadar">
      <label>Hadir fizikal (RM)<input type="number" name="elaun_fizikal" min="0" step="0.01" value="<?= h(number_format($kadar['Fizikal'], 2, '.', '')) ?>" <?= adalah_admin() ? '' : 'disabled' ?>></label>
      <label>Hadir dalam talian (RM)<input type="number" name="elaun_talian" min="0" step="0.01" value="<?= h(number_format($kadar['Dalam Talian'], 2, '.', '')) ?>" <?= adalah_admin() ? '' : 'disabled' ?>></label>
      <?php if (adalah_admin()): ?><div class="penuh-lebar"><button class="butang kedua">Simpan kadar</button></div><?php endif; ?>
    </form>
    <p class="kecil">Elaun setiap orang disimpan bersama rekod kehadiran, jadi perubahan kadar tidak mengubah rekod lama.</p>
  </section>
  <section class="kad">
    <h2>Emel Bendahari</h2>
    <form method="post" class="grid-borang">
      <input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="tindakan" value="emel">
      <label class="penuh-lebar">Emel penerima peringatan<input name="emel_bendahari" value="<?= h(implode(', ', $emelB)) ?>" placeholder="bendahari@contoh.my" <?= adalah_admin() ? '' : 'disabled' ?>></label>
      <?php if (adalah_admin()): ?><div class="penuh-lebar"><button class="butang kedua">Simpan emel</button></div><?php endif; ?>
    </form>
    <p class="kecil">Boleh isi sehingga 5 emel, dipisahkan dengan koma (cth. Bendahari dan Penolong Bendahari).</p>
  </section>
</div>
<?php kaki();
