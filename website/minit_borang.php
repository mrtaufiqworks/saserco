<?php
// Borang minit mesyuarat (kehadiran & agenda berstruktur) + pratonton A4 langsung
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/minit.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();

$pdo = db();
$id  = (int)($_GET['id'] ?? 0);
$akhir = $pdo->query('SELECT id FROM minit ORDER BY tarikh DESC, id DESC LIMIT 1')->fetchColumn();
$minitAkhir = $akhir ? muat_minit((int)$akhir) : null;

if ($id) {
    $m = muat_minit($id);
    if (!$m) {
        flash('Minit tidak dijumpai.', 'ralat');
        header('Location: minit.php');
        exit;
    }
} else {
    // Nilai lalai: dari notis panggilan (jika dipilih) & minit terakhir
    $n = !empty($_GET['mesyuarat']) ? muat_mesyuarat((int)$_GET['mesyuarat']) : null;
    if ($n) {
        $ada = $pdo->prepare('SELECT id FROM minit WHERE mesyuarat_id = ?');
        $ada->execute([$n['id']]);
        if ($x = $ada->fetchColumn()) {
            header('Location: minit_borang.php?id=' . $x);
            exit;
        }
    }
    $jenis = $n['jenis'] ?? 'ALK';
    $tahun = (int)($n['tahun'] ?? date('Y'));
    $st = $pdo->prepare('SELECT COALESCE(MAX(bil),0)+1 FROM minit WHERE jenis = ? AND tahun = ?');
    $st->execute([$jenis, $tahun]);
    $bil = (int)($n['bil'] ?? $st->fetchColumn());
    $urutan = (int)$pdo->query('SELECT COUNT(*) FROM minit')->fetchColumn() + 1;

    // kehadiran: semua ALK dari minit terakhir dimasukkan sebagai "hadir" (alihkan yang tidak hadir)
    $hadir = $minitAkhir ? array_merge($minitAkhir['kehadiran']['hadir'] ?? [], $minitAkhir['kehadiran']['tidak'] ?? []) : ALK_LALAI;

    $agenda = [['tajuk' => 'Ucapan Alu-aluan Pengerusi Koperasi', 'blok' => [['jenis' => 'perenggan', 'isi' => '']]]];
    $senaraiAgenda = $n ? $n['agenda'] : ['Pengesahan Minit Mesyuarat Yang Lepas', 'Hal-hal berbangkit'];
    foreach ($senaraiAgenda as $t) {
        $blok = [['jenis' => 'perenggan', 'isi' => '']];
        if (preg_match('/minit/i', $t)) $blok[] = ['jenis' => 'usul', 'dicadang' => '', 'disokong' => '', 'keputusan' => 'Diterima oleh majoriti'];
        $agenda[] = ['tajuk' => $t, 'blok' => $blok];
    }

    $m = [
        'mesyuarat_id' => $n['id'] ?? null, 'jenis' => $jenis, 'bil' => $bil, 'tahun' => $tahun,
        'penggal' => $minitAkhir['penggal'] ?? '', 'rujukan' => rujukan_minit_lalai($jenis, $bil, $tahun, $urutan), 'tajuk' => '',
        'tarikh' => $n['tarikh'] ?? date('Y-m-d'), 'masa_mula' => $n['masa_mula'] ?? '', 'masa_tamat' => $n['masa_tamat'] ?? '',
        'tempat' => $n['tempat'] ?? '', 'tatacara' => $n['tatacara'] ?? 'Fizikal',
        'kehadiran' => ['hadir' => $hadir, 'tidak' => [], 'jemputan' => []], 'agenda' => $agenda, 'penutup' => '',
        'sedia_nama' => $minitAkhir['sedia_nama'] ?? 'Anggota Lembaga Enam', 'sedia_jawatan' => $minitAkhir['sedia_jawatan'] ?? 'Setiausaha',
        'sedia_no' => $minitAkhir['sedia_no'] ?? 'KSB(1)99-028',
        'sah_nama' => $minitAkhir['sah_nama'] ?? 'Anggota Lembaga Satu', 'sah_jawatan' => $minitAkhir['sah_jawatan'] ?? 'Pengerusi',
        'sah_no' => $minitAkhir['sah_no'] ?? 'KSB(1)99-002', 'tandatangan' => 0, 'status' => 'Draf',
    ];
}

$ralat = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    semak_csrf($_POST['csrf'] ?? '');
    $d = [];
    foreach (['jenis', 'penggal', 'rujukan', 'tajuk', 'tarikh', 'masa_mula', 'masa_tamat', 'tempat', 'tatacara', 'penutup',
              'sedia_nama', 'sedia_jawatan', 'sedia_no', 'sah_nama', 'sah_jawatan', 'sah_no', 'status'] as $k) {
        $val = trim((string)($_POST[$k] ?? ''));
        $d[$k] = $val === '' ? null : $val;
    }
    $d['bil'] = (int)($_POST['bil'] ?? 0);
    $d['tahun'] = (int)($_POST['tahun'] ?? 0);
    $d['mesyuarat_id'] = (int)($_POST['mesyuarat_id'] ?? 0) ?: null;
    $d['tandatangan'] = empty($_POST['tandatangan']) ? 0 : 1;
    $kh = json_selamat($_POST['kehadiran_json'] ?? '', null);
    $ag = json_selamat($_POST['agenda_json'] ?? '', null);
    if (!is_array($kh) || !is_array($ag)) $ralat[] = 'Data kehadiran/agenda tidak sah. Muat semula halaman.';
    $d['kehadiran'] = json_encode($kh ?: [], JSON_UNESCAPED_UNICODE);
    $d['agenda'] = json_encode($ag ?: [], JSON_UNESCAPED_UNICODE);
    if (!isset(JENIS_MESYUARAT[$d['jenis']])) $ralat[] = 'Jenis mesyuarat tidak sah.';
    if ($d['bil'] < 1) $ralat[] = 'Bil mesyuarat mesti 1 atau lebih.';
    if ($d['tahun'] < 2000 || $d['tahun'] > 2100) $ralat[] = 'Tahun tidak sah.';
    if (!in_array($d['status'], STATUS_MINIT, true)) $d['status'] = 'Draf';
    if ($d['tarikh'] && !DateTime::createFromFormat('!Y-m-d', $d['tarikh'])) $ralat[] = 'Tarikh tidak sah.';
    if (!$ralat) {
        $st = $pdo->prepare('SELECT id FROM minit WHERE jenis = ? AND bil = ? AND tahun = ? AND id <> ?');
        $st->execute([$d['jenis'], $d['bil'], $d['tahun'], $id]);
        if ($st->fetch()) $ralat[] = 'Minit ' . JENIS_MESYUARAT[$d['jenis']][0] . " Bil {$d['bil']}/{$d['tahun']} sudah wujud.";
    }
    if (!$ralat) {
        if ($id) {
            $set = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($d)));
            $pdo->prepare("UPDATE minit SET $set WHERE id = ?")->execute([...array_values($d), $id]);
        } else {
            $kol = implode(', ', array_map(fn($k) => "`$k`", array_keys($d)));
            $pdo->prepare("INSERT INTO minit ($kol) VALUES (" . implode(',', array_fill(0, count($d), '?')) . ')')->execute(array_values($d));
            $id = (int)$pdo->lastInsertId();
        }
        flash('Minit disimpan.');
        header('Location: ' . (($_POST['selepas'] ?? '') === 'cetak' ? 'minit_cetak.php?id=' . $id : 'minit_borang.php?id=' . $id));
        exit;
    }
    $m = array_merge($m, $d, ['kehadiran' => $kh ?: $m['kehadiran'], 'agenda' => $ag ?: $m['agenda']]);
}

$v = fn($k) => h($m[$k] ?? '');
$hhmm = fn($t) => $t ? substr($t, 0, 5) : '';
$kehadiranLepas = $minitAkhir && (int)$minitAkhir['id'] !== $id ? $minitAkhir['kehadiran'] : null;

kepala($id ? 'Edit Minit' : 'Minit Mesyuarat Baru', 'minit');
?>
<div class="tajuk-baris">
  <div>
    <a href="minit.php" class="kecil">‹ Senarai minit</a>
    <h1><?= $id ? 'Minit ' . h(JENIS_MESYUARAT[$m['jenis']][1] ?? '') . ' Bil ' . (int)$m['bil'] . '/' . (int)$m['tahun'] : 'Minit Mesyuarat Baru' ?></h1>
    <?php if (!empty($m['mesyuarat_id'])): ?><span class="kecil">Dipautkan kepada <a href="mesyuarat_borang.php?id=<?= (int)$m['mesyuarat_id'] ?>">notis panggilan</a></span><?php endif; ?>
  </div>
  <?php if ($id): ?><div class="butang-butang"><a class="butang kedua" href="minit_cetak.php?id=<?= $id ?>" target="_blank">Cetak / PDF</a></div><?php endif; ?>
</div>
<?= papar_flash() ?>
<?php if ($ralat): ?>
  <div class="amaran ralat"><b>Sila betulkan:</b><ul><?php foreach ($ralat as $r): ?><li><?= h($r) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="editor">
<form method="post" id="borangMinit" class="editor-borang">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <input type="hidden" name="selepas" id="selepas" value="">
  <input type="hidden" name="mesyuarat_id" value="<?= (int)($m['mesyuarat_id'] ?? 0) ?: '' ?>">
  <input type="hidden" name="kehadiran_json" id="kehadiranJson">
  <input type="hidden" name="agenda_json" id="agendaJson">

  <section class="kad">
    <h2>Mesyuarat</h2>
    <div class="grid-borang">
      <label>Jenis mesyuarat<select name="jenis"><?php foreach (JENIS_MESYUARAT as $k => $j): ?><option value="<?= $k ?>" <?= $m['jenis'] === $k ? 'selected' : '' ?>><?= h($j[0]) ?></option><?php endforeach; ?></select></label>
      <label>Bil<input type="number" name="bil" min="1" value="<?= (int)$m['bil'] ?>" required></label>
      <label>Tahun<input type="number" name="tahun" min="2000" max="2100" value="<?= (int)$m['tahun'] ?>" required></label>
      <label>Penggal <span class="kecil">(cth. 2025/2026)</span><input name="penggal" value="<?= $v('penggal') ?>"></label>
      <label class="penuh-lebar">Rujukan kami<input name="rujukan" value="<?= $v('rujukan') ?>"></label>
      <label class="penuh-lebar">Tajuk minit <span class="kecil">(kosongkan untuk tajuk automatik)</span><textarea name="tajuk" rows="2" placeholder="<?= h(tajuk_minit_lalai($m)) ?>"><?= $v('tajuk') ?></textarea></label>
      <label>Tarikh<input type="date" name="tarikh" value="<?= $v('tarikh') ?>"></label>
      <label>Masa mula<input type="time" name="masa_mula" value="<?= h($hhmm($m['masa_mula'] ?? '')) ?>"></label>
      <label>Masa tangguh<input type="time" name="masa_tamat" value="<?= h($hhmm($m['masa_tamat'] ?? '')) ?>"></label>
      <label>Tatacara<select name="tatacara"><?php foreach (TATACARA as $t): ?><option <?= ($m['tatacara'] ?? '') === $t ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></label>
      <label class="penuh-lebar">Tempat<input name="tempat" value="<?= $v('tempat') ?>"></label>
      <label>Status<select name="status"><?php foreach (STATUS_MINIT as $s): ?><option <?= ($m['status'] ?? '') === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></label>
    </div>
  </section>

  <section class="kad">
    <div class="kad-kepala"><h2>Kehadiran</h2>
      <?php if ($kehadiranLepas): ?><button type="button" class="butang kedua kecil-btn" id="salinKehadiran">Salin dari minit lepas</button><?php endif; ?></div>
    <div class="cari-ahli tambah-orang">
      <input id="cariOrang" placeholder="Cari ahli untuk ditambah…" autocomplete="off">
      <select id="kumpulanTambah"><option value="hadir">ke Hadir</option><option value="tidak">ke Tidak Hadir</option><option value="jemputan">ke Turut Hadir</option></select>
      <div class="cadangan" id="cadanganOrang" hidden></div>
    </div>
    <div id="kehadiranUI"></div>
  </section>

  <section class="kad">
    <h2>Agenda &amp; perbincangan</h2>
    <p class="kecil">Guna <b>Usul</b> untuk Dicadangkan / Disokong / Keputusan, dan <b>Tindakan</b> untuk pihak yang bertindak (satu baris satu pihak, cth. <code>Setiausaha</code>). Item <b>Senarai</b> boleh ditulis satu baris satu item; blok Senarai yang berturutan akan bersambung nombornya (i, ii, iii…). Guna **teks** untuk huruf tebal.</p>
    <div id="agendaUI"></div>
    <button type="button" class="butang kedua" id="tambahAgenda">+ Tambah agenda</button>
  </section>

  <section class="kad">
    <h2>Penutup &amp; pengesahan</h2>
    <div class="grid-borang">
      <label class="penuh-lebar">Ayat penangguhan <span class="kecil">(kosongkan untuk ayat automatik ikut masa tangguh)</span>
        <textarea name="penutup" rows="2" placeholder="<?= h(penutup_minit_lalai($m['masa_tamat'] ?? null)) ?>"><?= $v('penutup') ?></textarea></label>
      <label>Disediakan oleh<input name="sedia_nama" value="<?= $v('sedia_nama') ?>"></label>
      <label>Jawatan<input name="sedia_jawatan" value="<?= $v('sedia_jawatan') ?>"></label>
      <label>No anggota<input name="sedia_no" value="<?= $v('sedia_no') ?>"></label>
      <label class="radio"><input type="checkbox" name="tandatangan" value="1" <?= !empty($m['tandatangan']) ? 'checked' : '' ?>> Tandatangan digital (penyedia)</label>
      <label>Disahkan oleh<input name="sah_nama" value="<?= $v('sah_nama') ?>"></label>
      <label>Jawatan<input name="sah_jawatan" value="<?= $v('sah_jawatan') ?>"></label>
      <label>No anggota<input name="sah_no" value="<?= $v('sah_no') ?>"></label>
    </div>
  </section>

  <div class="tindakan tetap-bawah">
    <button class="butang">Simpan</button>
    <button class="butang kedua" onclick="document.getElementById('selepas').value='cetak'">Simpan &amp; cetak</button>
    <a href="minit.php">Batal</a>
  </div>
</form>

<?php if ($id): ?>
<form method="post" action="minit_padam.php" class="padam-notis" onsubmit="return confirm('Padam minit ini? Tindakan ini tidak boleh dibatalkan.');">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <input type="hidden" name="id" value="<?= $id ?>">
  <button class="pautan-bahaya">Padam minit ini</button>
</form>
<?php endif; ?>

<aside class="editor-pratonton">
  <div class="pratonton-tajuk"><b>Pratonton</b><span class="kecil" id="statusPratonton">dikemas kini automatik</span></div>
  <div class="kertas-wrap" id="kertasWrap"><iframe id="kertas" title="Pratonton minit"></iframe></div>
</aside>
</div>

<datalist id="senaraiKeputusan"><?php foreach (KEPUTUSAN_LAZIM as $k): ?><option value="<?= h($k) ?>"><?php endforeach; ?></datalist>
<datalist id="senaraiHadir"></datalist>
<script>
window.MINIT = {
  kehadiran: <?= json_encode($m['kehadiran'] + ['hadir' => [], 'tidak' => [], 'jemputan' => []], JSON_UNESCAPED_UNICODE) ?>,
  agenda: <?= json_encode($m['agenda'], JSON_UNESCAPED_UNICODE) ?>,
  kehadiranLepas: <?= json_encode($kehadiranLepas, JSON_UNESCAPED_UNICODE) ?>,
  jenisBlok: <?= json_encode(BLOK_MINIT, JSON_UNESCAPED_UNICODE) ?>
};
</script>
<script src="assets/minit.js?v=20261212b"></script>
<?php kaki(); ?>
