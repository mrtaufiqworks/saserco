<?php
// Borang notis panggilan mesyuarat dengan pratonton A4 langsung
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/notis.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();

$pdo = db();
$id  = (int)($_GET['id'] ?? 0);
$T   = tetapan();

// Bil seterusnya bagi setiap jenis & tahun
$maxBil = [];
foreach ($pdo->query('SELECT jenis, tahun, MAX(bil) b FROM mesyuarat GROUP BY jenis, tahun') as $r) {
    $maxBil[$r['jenis'] . '-' . $r['tahun']] = (int)$r['b'];
}

if ($id) {
    $m = muat_mesyuarat($id);
    if (!$m) {
        flash('Notis tidak dijumpai.', 'ralat');
        header('Location: mesyuarat.php');
        exit;
    }
} else {
    $jenis = isset(JENIS_MESYUARAT[$_GET['jenis'] ?? '']) ? $_GET['jenis'] : 'ALK';
    $tahun = (int)date('Y');
    $bil   = ($maxBil["$jenis-$tahun"] ?? 0) + 1;
    $m = [
        'jenis' => $jenis, 'bil' => $bil, 'tahun' => $tahun,
        'rujukan' => rujukan_lalai($jenis, $bil), 'tarikh_notis' => date('Y-m-d'),
        'tarikh' => '', 'masa_mula' => '09:00', 'masa_tamat' => '', 'tempat' => '', 'tatacara' => 'Fizikal', 'pautan' => '',
        'tarikh_akhir_agenda' => '', 'penerima' => penerima_lalai($jenis), 'sapaan' => $T['sapaan'],
        'ayat_kehadiran' => $T['ayat_kehadiran'], 'pnt_nama' => $T['pnt_nama'], 'pnt_no_anggota' => $T['pnt_no_anggota'],
        'pnt_jawatan' => $T['pnt_jawatan'], 'sk' => $T['sk'], 'tandatangan' => 1, 'status' => 'Draf',
        'agenda' => [
            $bil > 1 ? 'Membentangkan dan mengesahkan Minit ' . JENIS_MESYUARAT[$jenis][0] . ' Koperasi Bil ' . ($bil - 1) . '/' . $tahun
                     : 'Membentangkan dan mengesahkan Minit ' . JENIS_MESYUARAT[$jenis][0] . ' Koperasi yang lepas',
            '',
            'Hal-hal berbangkit',
        ],
    ];
    // Salin butiran dari mesyuarat lain
    if (!empty($_GET['salin']) && ($s = muat_mesyuarat((int)$_GET['salin']))) {
        foreach (['masa_mula', 'masa_tamat', 'tempat', 'tatacara', 'pautan', 'penerima', 'sapaan', 'ayat_kehadiran', 'pnt_nama', 'pnt_no_anggota', 'pnt_jawatan', 'sk', 'tandatangan'] as $k) {
            $m[$k] = $s[$k];
        }
        $agendaSalin = $s['agenda'];
        if ($agendaSalin) $agendaSalin[0] = $m['agenda'][0]; // agenda pertama: minit mesyuarat terkini
        $m['agenda'] = $agendaSalin ?: $m['agenda'];
        if ($s['jenis'] !== $m['jenis']) {
            $m['jenis'] = $s['jenis'];
            $m['bil'] = ($maxBil[$s['jenis'] . '-' . $m['tahun']] ?? 0) + 1;
            $m['rujukan'] = rujukan_lalai($m['jenis'], $m['bil']);
        }
    }
}

$ralat = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    semak_csrf($_POST['csrf'] ?? '');
    $d = [];
    foreach (['jenis', 'rujukan', 'tarikh_notis', 'tarikh', 'masa_mula', 'masa_tamat', 'tempat', 'tatacara', 'pautan',
              'tarikh_akhir_agenda', 'penerima', 'sapaan', 'ayat_kehadiran', 'pnt_nama', 'pnt_no_anggota', 'pnt_jawatan', 'sk', 'status'] as $k) {
        $v = trim((string)($_POST[$k] ?? ''));
        $d[$k] = $v === '' ? null : $v;
    }
    $d['bil']   = (int)($_POST['bil'] ?? 0);
    $d['tahun'] = (int)($_POST['tahun'] ?? 0);
    $d['tandatangan'] = empty($_POST['tandatangan']) ? 0 : 1;
    if (!isset(JENIS_MESYUARAT[$d['jenis']])) $ralat[] = 'Jenis mesyuarat tidak sah.';
    if ($d['bil'] < 1) $ralat[] = 'Bilangan mesyuarat mesti 1 atau lebih.';
    if ($d['tahun'] < 2000 || $d['tahun'] > 2100) $ralat[] = 'Tahun tidak sah.';
    if (!in_array($d['status'], STATUS_NOTIS, true)) $d['status'] = 'Draf';
    foreach (['tarikh_notis', 'tarikh', 'tarikh_akhir_agenda'] as $k) {
        if ($d[$k] && !DateTime::createFromFormat('!Y-m-d', $d[$k])) $ralat[] = "Format tarikh tidak sah ($k).";
    }
    foreach (['masa_mula', 'masa_tamat'] as $k) {
        if ($d[$k] && !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $d[$k])) $ralat[] = 'Format masa tidak sah.';
    }
    $agenda = array_values(array_filter(array_map('trim', (array)($_POST['agenda'] ?? [])), fn($x) => $x !== ''));
    if (!$ralat) {
        $st = $pdo->prepare('SELECT id FROM mesyuarat WHERE jenis = ? AND bil = ? AND tahun = ? AND id <> ?');
        $st->execute([$d['jenis'], $d['bil'], $d['tahun'], $id]);
        if ($st->fetch()) $ralat[] = JENIS_MESYUARAT[$d['jenis']][0] . " Bil {$d['bil']}/{$d['tahun']} sudah wujud.";
    }

    if (!$ralat) {
        try {
            $pdo->beginTransaction();
            if ($id) {
                $set = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($d)));
                $pdo->prepare("UPDATE mesyuarat SET $set WHERE id = ?")->execute([...array_values($d), $id]);
                $pdo->prepare('DELETE FROM mesyuarat_agenda WHERE mesyuarat_id = ?')->execute([$id]);
            } else {
                $kol = implode(', ', array_map(fn($k) => "`$k`", array_keys($d)));
                $pdo->prepare("INSERT INTO mesyuarat ($kol) VALUES (" . implode(',', array_fill(0, count($d), '?')) . ')')->execute(array_values($d));
                $id = (int)$pdo->lastInsertId();
            }
            $stA = $pdo->prepare('INSERT INTO mesyuarat_agenda (mesyuarat_id, susunan, perkara) VALUES (?, ?, ?)');
            foreach ($agenda as $i => $a) $stA->execute([$id, $i + 1, $a]);
            $pdo->commit();
            flash('Notis panggilan disimpan.');
            header('Location: ' . (($_POST['selepas'] ?? '') === 'cetak' ? 'notis_cetak.php?id=' . $id : 'mesyuarat_borang.php?id=' . $id));
            exit;
        } catch (Throwable $e) {
            $pdo->rollBack();
            $ralat[] = 'Gagal simpan: ' . $e->getMessage();
        }
    }
    $m = array_merge($m, $d, ['agenda' => $agenda ?: ['']]);
}

$v = fn($k) => h($m[$k] ?? '');
$hhmm = fn($t) => $t ? substr($t, 0, 5) : '';

kepala($id ? 'Edit Notis Panggilan' : 'Notis Panggilan Baru', 'mesyuarat');
?>
<div class="tajuk-baris">
  <div>
    <a href="mesyuarat.php" class="kecil">‹ Senarai mesyuarat</a>
    <h1><?= $id ? 'Notis Panggilan ' . h(JENIS_MESYUARAT[$m['jenis']][1] ?? '') . ' Bil ' . (int)$m['bil'] . '/' . (int)$m['tahun'] : 'Notis Panggilan Baru' ?></h1>
  </div>
  <?php if ($id): ?>
  <div class="butang-butang">
    <a class="butang kedua" href="notis_cetak.php?id=<?= $id ?>" target="_blank">Cetak / PDF</a>
    <a class="butang kedua" href="mesyuarat_borang.php?salin=<?= $id ?>">Salin ke notis baru</a>
  </div>
  <?php endif; ?>
</div>
<?= papar_flash() ?>
<?php if ($ralat): ?>
  <div class="amaran ralat"><b>Sila betulkan:</b><ul><?php foreach ($ralat as $r): ?><li><?= h($r) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="editor">
<form method="post" id="borangNotis" class="editor-borang">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <input type="hidden" name="selepas" id="selepas" value="">

  <section class="kad">
    <h2>Mesyuarat</h2>
    <div class="grid-borang">
      <label>Jenis mesyuarat
        <select name="jenis" id="fJenis">
          <?php foreach (JENIS_MESYUARAT as $k => $j): ?><option value="<?= $k ?>" <?= $m['jenis'] === $k ? 'selected' : '' ?>><?= h($j[0]) ?></option><?php endforeach; ?>
        </select></label>
      <label>Bil<input type="number" name="bil" id="fBil" min="1" value="<?= (int)$m['bil'] ?>" required></label>
      <label>Tahun<input type="number" name="tahun" id="fTahun" min="2000" max="2100" value="<?= (int)$m['tahun'] ?>" required></label>
      <label>Status
        <select name="status"><?php foreach (STATUS_NOTIS as $s): ?><option <?= ($m['status'] ?? '') === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></label>
      <label>Rujukan kami<input name="rujukan" id="fRujukan" value="<?= $v('rujukan') ?>"></label>
      <label>Tarikh notis<input type="date" name="tarikh_notis" value="<?= $v('tarikh_notis') ?>"></label>
    </div>
  </section>

  <section class="kad">
    <h2>Butiran mesyuarat</h2>
    <div class="grid-borang">
      <label>Tarikh mesyuarat<input type="date" name="tarikh" id="fTarikh" value="<?= $v('tarikh') ?>"></label>
      <label>Masa mula<input type="time" name="masa_mula" value="<?= h($hhmm($m['masa_mula'] ?? '')) ?>"></label>
      <label>Masa tamat <span class="kecil">(pilihan)</span><input type="time" name="masa_tamat" value="<?= h($hhmm($m['masa_tamat'] ?? '')) ?>"></label>
      <label>Tatacara
        <select name="tatacara" id="fTatacara"><?php foreach (TATACARA as $t): ?><option <?= ($m['tatacara'] ?? '') === $t ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></label>
      <label class="penuh-lebar">Tempat<input name="tempat" value="<?= $v('tempat') ?>" placeholder="cth. NeCoffee Cafe, Bandar Tasik Selatan, KL"></label>
      <label class="penuh-lebar" id="wrapPautan">Pautan mesyuarat dalam talian<input name="pautan" value="<?= $v('pautan') ?>" placeholder="https://meet.google.com/..."></label>
      <label>Tarikh akhir hantar agenda <span class="kecil">(pilihan)</span><input type="date" name="tarikh_akhir_agenda" id="fAkhir" value="<?= $v('tarikh_akhir_agenda') ?>"></label>
    </div>
  </section>

  <section class="kad">
    <h2>Agenda</h2>
    <ol class="senarai-agenda" id="senaraiAgenda">
      <?php foreach ($m['agenda'] ?: [''] as $a): ?>
        <li><textarea name="agenda[]" rows="1" placeholder="Perkara agenda…"><?= h($a) ?></textarea>
          <span class="kawalan"><button type="button" data-g="naik" title="Naik">↑</button><button type="button" data-g="turun" title="Turun">↓</button><button type="button" data-g="buang" title="Buang">✕</button></span></li>
      <?php endforeach; ?>
    </ol>
    <button type="button" class="butang kedua" id="tambahAgenda">+ Tambah agenda</button>
  </section>

  <section class="kad">
    <h2>Penerima, penutup &amp; tandatangan</h2>
    <div class="grid-borang">
      <label class="penuh-lebar">Penerima<input name="penerima" id="fPenerima" value="<?= $v('penerima') ?>"></label>
      <label>Sapaan<input name="sapaan" value="<?= $v('sapaan') ?>"></label>
      <label class="penuh-lebar">Ayat kehadiran <span class="kecil">(guna **teks** untuk huruf tebal)</span><textarea name="ayat_kehadiran" rows="2"><?= $v('ayat_kehadiran') ?></textarea></label>
      <label>Nama penandatangan<input name="pnt_nama" value="<?= $v('pnt_nama') ?>"></label>
      <label>No anggota<input name="pnt_no_anggota" value="<?= $v('pnt_no_anggota') ?>"></label>
      <label>Jawatan<input name="pnt_jawatan" value="<?= $v('pnt_jawatan') ?>"></label>
      <label class="radio"><input type="checkbox" name="tandatangan" value="1" <?= !empty($m['tandatangan']) ? 'checked' : '' ?>> Sertakan tandatangan digital</label>
      <label class="penuh-lebar">s.k (salinan kepada, satu baris setiap penerima)<textarea name="sk" rows="2"><?= $v('sk') ?></textarea></label>
    </div>
  </section>

  <div class="tindakan tetap-bawah">
    <button class="butang">Simpan</button>
    <button class="butang kedua" onclick="document.getElementById('selepas').value='cetak'">Simpan &amp; cetak</button>
    <a href="mesyuarat.php">Batal</a>
  </div>
</form>

<?php if ($id): ?>
<form method="post" action="mesyuarat_padam.php" class="padam-notis" onsubmit="return confirm('Padam notis ini? Tindakan ini tidak boleh dibatalkan.');">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <input type="hidden" name="id" value="<?= $id ?>">
  <button class="pautan-bahaya">Padam notis ini</button>
</form>
<?php endif; ?>

<aside class="editor-pratonton">
  <div class="pratonton-tajuk"><b>Pratonton</b><span class="kecil" id="statusPratonton">dikemas kini automatik</span></div>
  <div class="kertas-wrap" id="kertasWrap"><iframe id="kertas" title="Pratonton notis"></iframe></div>
</aside>
</div>

<script>
(function () {
  var MAXBIL = <?= json_encode($maxBil) ?>, ID = <?= (int)$id ?>;
  var JENIS = <?= json_encode(array_map(fn($j) => ['nama' => $j[0], 'kod' => $j[1], 'penerima' => $j[2]], JENIS_MESYUARAT), JSON_UNESCAPED_UNICODE) ?>;
  var KOD_RUJ = <?= json_encode($T['kod_rujukan']) ?>, NAMA_KOP = <?= json_encode(mb_strtoupper($T['nama_koperasi'])) ?>;
  var f = document.getElementById('borangNotis'), $ = function (i) { return document.getElementById(i); };

  // --- auto isi rujukan / bil / penerima (selagi pengguna tidak mengubah sendiri)
  var rujAuto = $('fRujukan').value === KOD_RUJ + '/' + JENIS[$('fJenis').value].kod + '(' + $('fBil').value + ')';
  $('fRujukan').addEventListener('input', function () { rujAuto = false; });
  function kemasRujukan() { if (rujAuto) $('fRujukan').value = KOD_RUJ + '/' + JENIS[$('fJenis').value].kod + '(' + $('fBil').value + ')'; }
  $('fBil').addEventListener('input', kemasRujukan);
  function bilBaru() {
    if (ID) return;
    $('fBil').value = (MAXBIL[$('fJenis').value + '-' + $('fTahun').value] || 0) + 1;
    kemasRujukan();
  }
  $('fJenis').addEventListener('change', function () {
    bilBaru();
    $('fPenerima').value = JENIS[this.value].penerima + ' ' + NAMA_KOP;
  });
  $('fTahun').addEventListener('change', bilBaru);

  // --- pautan hanya untuk dalam talian / hibrid
  function semakPautan() { $('wrapPautan').style.display = $('fTatacara').value === 'Fizikal' ? 'none' : ''; }
  $('fTatacara').addEventListener('change', semakPautan); semakPautan();

  // --- cadang tarikh akhir agenda (4 hari sebelum mesyuarat)
  $('fTarikh').addEventListener('change', function () {
    if ($('fAkhir').value || !this.value) return;
    var d = new Date(this.value + 'T00:00:00'); d.setDate(d.getDate() - 4);
    $('fAkhir').value = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  });

  // --- agenda: tambah / naik / turun / buang
  var senarai = $('senaraiAgenda');
  function autoTinggi(t) { t.style.height = 'auto'; t.style.height = t.scrollHeight + 'px'; }
  senarai.querySelectorAll('textarea').forEach(autoTinggi);
  senarai.addEventListener('input', function (e) { if (e.target.tagName === 'TEXTAREA') autoTinggi(e.target); });
  senarai.addEventListener('click', function (e) {
    var g = e.target.dataset && e.target.dataset.g; if (!g) return;
    var li = e.target.closest('li');
    if (g === 'naik' && li.previousElementSibling) senarai.insertBefore(li, li.previousElementSibling);
    if (g === 'turun' && li.nextElementSibling) senarai.insertBefore(li.nextElementSibling, li);
    if (g === 'buang') { if (senarai.children.length > 1) li.remove(); else li.querySelector('textarea').value = ''; }
    jadualPratonton();
  });
  $('tambahAgenda').addEventListener('click', function () {
    var akhir = senarai.lastElementChild, baru = akhir.cloneNode(true);
    baru.querySelector('textarea').value = '';
    // sisip sebelum "Hal-hal berbangkit" jika itu agenda terakhir
    if (/hal-hal berbangkit/i.test(akhir.querySelector('textarea').value)) senarai.insertBefore(baru, akhir);
    else senarai.appendChild(baru);
    baru.querySelector('textarea').focus();
  });

  // --- pratonton langsung
  var iframe = $('kertas'), wrap = $('kertasWrap'), pemasa = null, giliran = 0;
  function skala() {
    var s = Math.min(1, wrap.clientWidth / 794);
    iframe.style.transform = 'scale(' + s + ')';
    var doc = iframe.contentDocument, tinggi = doc && doc.body ? Math.max(1123, doc.body.scrollHeight) : 1123;
    iframe.style.height = tinggi + 'px';
    wrap.style.height = (tinggi * s) + 'px';
  }
  function pratonton() {
    var n = ++giliran;
    $('statusPratonton').textContent = 'mengemas kini…';
    fetch('notis_cetak.php', { method: 'POST', body: new FormData(f) })
      .then(function (r) { return r.text(); })
      .then(function (html) {
        if (n !== giliran) return;
        iframe.srcdoc = html;
        $('statusPratonton').textContent = 'dikemas kini automatik';
      })
      .catch(function () { $('statusPratonton').textContent = 'pratonton gagal dimuat'; });
  }
  function jadualPratonton() { clearTimeout(pemasa); pemasa = setTimeout(pratonton, 350); }
  iframe.addEventListener('load', function () { skala(); setTimeout(skala, 200); });
  window.addEventListener('resize', skala);
  f.addEventListener('input', jadualPratonton);
  f.addEventListener('change', jadualPratonton);
  pratonton();
})();
</script>
<?php kaki(); ?>
