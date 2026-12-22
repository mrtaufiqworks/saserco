<?php
// Borang surat rasmi dengan blok isi fleksibel & pratonton A4 langsung
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/surat.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();

$pdo = db();
$id  = (int)($_GET['id'] ?? 0);
$T   = tetapan();

if ($id) {
    $s = muat_surat($id);
    if (!$s) {
        flash('Surat tidak dijumpai.', 'ralat');
        header('Location: surat.php');
        exit;
    }
} else {
    $tahun = (int)date('Y');
    $bil = bil_surat_seterusnya($tahun);
    $s = [
        'bil' => $bil, 'tahun' => $tahun, 'rujukan' => rujukan_surat_lalai($bil, $tahun), 'tarikh' => date('Y-m-d'),
        'kategori' => 'Surat Am', 'ahli_id' => null, 'penerima' => '', 'sapaan' => $T['sapaan'], 'tajuk' => '',
        'pembuka' => 'Dengan hormatnya perkara di atas adalah dirujuk.', 'penutup' => 'Sekian, terima kasih.', 'salam' => 'Yang Benar,',
        'pnt_nama' => $T['pnt_nama'], 'pnt_no_anggota' => $T['pnt_no_anggota'], 'pnt_jawatan' => $T['pnt_jawatan'],
        'sk' => $T['sk'], 'tandatangan' => 1, 'status' => 'Draf',
        'blok' => [['jenis' => 'perenggan', 'kandungan' => '']],
    ];
    if (!empty($_GET['salin']) && ($c = muat_surat((int)$_GET['salin']))) {
        foreach (['kategori', 'sapaan', 'tajuk', 'pembuka', 'penutup', 'salam', 'pnt_nama', 'pnt_no_anggota', 'pnt_jawatan', 'sk', 'tandatangan', 'blok'] as $k) {
            $s[$k] = $c[$k];
        }
    }
}

$ralat = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    semak_csrf($_POST['csrf'] ?? '');
    $d = [];
    foreach (['rujukan', 'tarikh', 'kategori', 'penerima', 'sapaan', 'tajuk', 'pembuka', 'penutup', 'salam',
              'pnt_nama', 'pnt_no_anggota', 'pnt_jawatan', 'sk', 'status'] as $k) {
        $val = trim((string)($_POST[$k] ?? ''));
        $d[$k] = $val === '' ? null : $val;
    }
    $d['bil'] = (int)($_POST['bil'] ?? 0);
    $d['tahun'] = (int)($_POST['tahun'] ?? 0);
    $d['ahli_id'] = (int)($_POST['ahli_id'] ?? 0) ?: null;
    $d['tandatangan'] = empty($_POST['tandatangan']) ? 0 : 1;
    if (!in_array($d['status'], STATUS_SURAT, true)) $d['status'] = 'Draf';
    if ($d['bil'] < 1) $ralat[] = 'Bil surat mesti 1 atau lebih.';
    if ($d['tahun'] < 2000 || $d['tahun'] > 2100) $ralat[] = 'Tahun tidak sah.';
    if (!$d['tajuk']) $ralat[] = 'Tajuk surat wajib diisi.';
    if ($d['tarikh'] && !DateTime::createFromFormat('!Y-m-d', $d['tarikh'])) $ralat[] = 'Tarikh tidak sah.';
    $blok = [];
    foreach ((array)($_POST['blok_jenis'] ?? []) as $i => $j) {
        $isi = trim((string)($_POST['blok_isi'][$i] ?? ''));
        if ($isi !== '') $blok[] = ['jenis' => isset(BLOK_SURAT[$j]) ? $j : 'biasa', 'kandungan' => $isi];
    }
    if (!$ralat) {
        $st = $pdo->prepare('SELECT id FROM surat WHERE bil = ? AND tahun = ? AND id <> ?');
        $st->execute([$d['bil'], $d['tahun'], $id]);
        if ($st->fetch()) $ralat[] = "Surat Bil {$d['bil']}/{$d['tahun']} sudah wujud.";
    }
    if (!$ralat) {
        try {
            $pdo->beginTransaction();
            if ($id) {
                $set = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($d)));
                $pdo->prepare("UPDATE surat SET $set WHERE id = ?")->execute([...array_values($d), $id]);
                $pdo->prepare('DELETE FROM surat_blok WHERE surat_id = ?')->execute([$id]);
            } else {
                $kol = implode(', ', array_map(fn($k) => "`$k`", array_keys($d)));
                $pdo->prepare("INSERT INTO surat ($kol) VALUES (" . implode(',', array_fill(0, count($d), '?')) . ')')->execute(array_values($d));
                $id = (int)$pdo->lastInsertId();
            }
            $stB = $pdo->prepare('INSERT INTO surat_blok (surat_id, susunan, jenis, kandungan) VALUES (?, ?, ?, ?)');
            foreach ($blok as $i => $b) $stB->execute([$id, $i + 1, $b['jenis'], $b['kandungan']]);
            $pdo->commit();
            flash('Surat disimpan.');
            header('Location: ' . (($_POST['selepas'] ?? '') === 'cetak' ? 'surat_cetak.php?id=' . $id : 'surat_borang.php?id=' . $id));
            exit;
        } catch (Throwable $e) {
            $pdo->rollBack();
            $ralat[] = 'Gagal simpan: ' . $e->getMessage();
        }
    }
    $s = array_merge($s, $d, ['blok' => $blok ?: [['jenis' => 'perenggan', 'kandungan' => '']]]);
}

$v = fn($k) => h($s[$k] ?? '');
$kategoriAda = $pdo->query("SELECT DISTINCT kategori FROM surat WHERE kategori IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);

kepala($id ? 'Edit Surat' : 'Surat Rasmi Baru', 'surat');
?>
<div class="tajuk-baris">
  <div>
    <a href="surat.php" class="kecil">‹ Senarai surat</a>
    <h1><?= $id ? 'Surat ' . h($s['rujukan'] ?: ('Bil ' . $s['bil'] . '/' . $s['tahun'])) : 'Surat Rasmi Baru' ?></h1>
  </div>
  <?php if ($id): ?>
  <div class="butang-butang">
    <a class="butang kedua" href="surat_cetak.php?id=<?= $id ?>" target="_blank">Cetak / PDF</a>
    <a class="butang kedua" href="surat_borang.php?salin=<?= $id ?>">Salin ke surat baru</a>
  </div>
  <?php endif; ?>
</div>
<?= papar_flash() ?>
<?php if ($ralat): ?>
  <div class="amaran ralat"><b>Sila betulkan:</b><ul><?php foreach ($ralat as $r): ?><li><?= h($r) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="editor">
<form method="post" id="borangSurat" class="editor-borang">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <input type="hidden" name="selepas" id="selepas" value="">
  <input type="hidden" name="ahli_id" id="fAhliId" value="<?= (int)($s['ahli_id'] ?? 0) ?: '' ?>">

  <section class="kad">
    <h2>Maklumat surat</h2>
    <div class="grid-borang">
      <label>Bil<input type="number" name="bil" id="fBil" min="1" value="<?= (int)$s['bil'] ?>" required></label>
      <label>Tahun<input type="number" name="tahun" id="fTahun" min="2000" max="2100" value="<?= (int)$s['tahun'] ?>" required></label>
      <label>Tarikh surat<input type="date" name="tarikh" value="<?= $v('tarikh') ?>"></label>
      <label>Status<select name="status"><?php foreach (STATUS_SURAT as $st): ?><option <?= ($s['status'] ?? '') === $st ? 'selected' : '' ?>><?= $st ?></option><?php endforeach; ?></select></label>
      <label>Rujukan kami<input name="rujukan" id="fRujukan" value="<?= $v('rujukan') ?>"></label>
      <label>Kategori<input name="kategori" list="senaraiKategori" value="<?= $v('kategori') ?>"></label>
      <datalist id="senaraiKategori"><?php foreach (array_unique(array_merge(KATEGORI_SURAT, $kategoriAda)) as $k): ?><option value="<?= h($k) ?>"><?php endforeach; ?></datalist>
    </div>
  </section>

  <section class="kad">
    <h2>Penerima</h2>
    <div class="grid-borang">
      <label class="penuh-lebar cari-ahli">Pilih dari senarai ahli <span class="kecil">(pilihan)</span>
        <input id="cariAhli" placeholder="Taip nama, no anggota atau no KP…" autocomplete="off">
        <div class="cadangan" id="cadanganAhli" hidden></div></label>
      <label class="penuh-lebar">Nama &amp; alamat penerima <span class="kecil">(satu baris satu, guna **teks** untuk tebal)</span>
        <textarea name="penerima" id="fPenerima" rows="5" placeholder="**NAMA PENERIMA**&#10;Jawatan / Organisasi&#10;Alamat baris 1&#10;Poskod Bandar, Negeri"><?= $v('penerima') ?></textarea></label>
      <label>Sapaan<input name="sapaan" id="fSapaan" list="senaraiSapaan" value="<?= $v('sapaan') ?>"></label>
      <datalist id="senaraiSapaan"><option value="Tuan,"><option value="Puan,"><option value="Tuan/Puan,"><option value="Saudara,"><option value="Saudari,"></datalist>
    </div>
  </section>

  <section class="kad">
    <h2>Isi surat</h2>
    <label>Tajuk surat <span class="merah">*</span><textarea name="tajuk" rows="2" required placeholder="cth. PENGESAHAN KEAHLIAN KOPERASI CONTOH BERHAD"><?= $v('tajuk') ?></textarea></label>
    <label>Perenggan pembuka <span class="kecil">(kosongkan jika tidak perlu; perenggan bernombor bermula 2.)</span><textarea name="pembuka" rows="2"><?= $v('pembuka') ?></textarea></label>

    <div class="senarai-blok" id="senaraiBlok">
      <?php foreach ($s['blok'] as $b): ?>
        <div class="blok">
          <div class="blok-kepala">
            <select name="blok_jenis[]"><?php foreach (BLOK_SURAT as $k => $l): ?><option value="<?= $k ?>" <?= $b['jenis'] === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select>
            <span class="kawalan"><button type="button" data-g="naik" title="Naik">↑</button><button type="button" data-g="turun" title="Turun">↓</button><button type="button" data-g="buang" title="Buang">✕</button></span>
          </div>
          <textarea name="blok_isi[]" rows="3"><?= h($b['kandungan']) ?></textarea>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="tambah-blok">
      <span class="kecil">Tambah:</span>
      <button type="button" class="butang kedua kecil-btn" data-tambah="perenggan">+ Perenggan bernombor</button>
      <button type="button" class="butang kedua kecil-btn" data-tambah="senarai">+ Senarai a, b, c</button>
      <button type="button" class="butang kedua kecil-btn" data-tambah="butiran">+ Butiran Label : Nilai</button>
      <button type="button" class="butang kedua kecil-btn" data-tambah="biasa">+ Perenggan biasa</button>
    </div>

    <label>Penutup<input name="penutup" value="<?= $v('penutup') ?>"></label>
  </section>

  <section class="kad">
    <h2>Tandatangan &amp; salinan</h2>
    <div class="grid-borang">
      <label>Salam penutup<input name="salam" list="senaraiSalam" value="<?= $v('salam') ?>"></label>
      <datalist id="senaraiSalam"><option value="Yang Benar,"><option value="Saya yang menjalankan amanah,"><option value="Yang ikhlas,"></datalist>
      <label>Nama penandatangan<input name="pnt_nama" value="<?= $v('pnt_nama') ?>"></label>
      <label>No anggota<input name="pnt_no_anggota" value="<?= $v('pnt_no_anggota') ?>"></label>
      <label>Jawatan<input name="pnt_jawatan" value="<?= $v('pnt_jawatan') ?>"></label>
      <label class="radio"><input type="checkbox" name="tandatangan" value="1" <?= !empty($s['tandatangan']) ? 'checked' : '' ?>> Sertakan tandatangan digital</label>
      <label class="penuh-lebar">s.k (salinan kepada, satu baris satu)<textarea name="sk" rows="2"><?= $v('sk') ?></textarea></label>
    </div>
  </section>

  <div class="tindakan tetap-bawah">
    <button class="butang">Simpan</button>
    <button class="butang kedua" onclick="document.getElementById('selepas').value='cetak'">Simpan &amp; cetak</button>
    <a href="surat.php">Batal</a>
  </div>
</form>

<?php if ($id): ?>
<form method="post" action="surat_padam.php" class="padam-notis" onsubmit="return confirm('Padam surat ini? Tindakan ini tidak boleh dibatalkan.');">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <input type="hidden" name="id" value="<?= $id ?>">
  <button class="pautan-bahaya">Padam surat ini</button>
</form>
<?php endif; ?>

<aside class="editor-pratonton">
  <div class="pratonton-tajuk"><b>Pratonton</b><span class="kecil" id="statusPratonton">dikemas kini automatik</span></div>
  <div class="kertas-wrap" id="kertasWrap"><iframe id="kertas" title="Pratonton surat"></iframe></div>
</aside>
</div>

<template id="tmplBlok">
  <div class="blok">
    <div class="blok-kepala">
      <select name="blok_jenis[]"><?php foreach (BLOK_SURAT as $k => $l): ?><option value="<?= $k ?>"><?= h($l) ?></option><?php endforeach; ?></select>
      <span class="kawalan"><button type="button" data-g="naik" title="Naik">↑</button><button type="button" data-g="turun" title="Turun">↓</button><button type="button" data-g="buang" title="Buang">✕</button></span>
    </div>
    <textarea name="blok_isi[]" rows="3"></textarea>
  </div>
</template>

<script>
(function () {
  var $ = function (i) { return document.getElementById(i); }, f = $('borangSurat'), ID = <?= (int)$id ?>;
  var KOD = <?= json_encode($T['kod_rujukan']) ?>;

  // rujukan auto selagi tidak diubah sendiri
  function rujLalai() { return KOD + '/SR/' + $('fTahun').value + '(' + $('fBil').value + ')'; }
  var rujAuto = $('fRujukan').value === rujLalai();
  $('fRujukan').addEventListener('input', function () { rujAuto = false; });
  ['fBil', 'fTahun'].forEach(function (i) { $(i).addEventListener('input', function () { if (rujAuto) $('fRujukan').value = rujLalai(); }); });

  // blok isi
  var senarai = $('senaraiBlok');
  var CONTOH = {
    perenggan: 'Tulis perenggan di sini…',
    senarai: 'Item pertama\nItem kedua\nItem ketiga',
    butiran: 'Tarikh | 12 Disember 2026 (Sabtu)\nMasa | 9:00 pagi\nTempat | …',
    biasa: 'Perenggan tanpa nombor…'
  };
  function autoTinggi(t) { t.style.height = 'auto'; t.style.height = (t.scrollHeight + 2) + 'px'; }
  function pemegang(b) {
    var sel = b.querySelector('select'), ta = b.querySelector('textarea');
    ta.placeholder = CONTOH[sel.value] || '';
    sel.addEventListener('change', function () { ta.placeholder = CONTOH[sel.value] || ''; });
    autoTinggi(ta);
  }
  Array.prototype.forEach.call(senarai.children, pemegang);
  senarai.addEventListener('input', function (e) { if (e.target.tagName === 'TEXTAREA') autoTinggi(e.target); });
  senarai.addEventListener('click', function (e) {
    var g = e.target.dataset && e.target.dataset.g; if (!g) return;
    var b = e.target.closest('.blok');
    if (g === 'naik' && b.previousElementSibling) senarai.insertBefore(b, b.previousElementSibling);
    if (g === 'turun' && b.nextElementSibling) senarai.insertBefore(b.nextElementSibling, b);
    if (g === 'buang') { if (senarai.children.length > 1) b.remove(); else b.querySelector('textarea').value = ''; }
    jadual();
  });
  document.querySelectorAll('[data-tambah]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var b = $('tmplBlok').content.firstElementChild.cloneNode(true);
      b.querySelector('select').value = btn.dataset.tambah;
      senarai.appendChild(b); pemegang(b); b.querySelector('textarea').focus(); jadual();
    });
  });

  // cari ahli -> isi penerima
  var cari = $('cariAhli'), kotak = $('cadanganAhli'), pemasaCari = null;
  cari.addEventListener('input', function () {
    clearTimeout(pemasaCari);
    var q = cari.value.trim();
    if (q.length < 2) { kotak.hidden = true; return; }
    pemasaCari = setTimeout(function () {
      fetch('ahli_cari.php?q=' + encodeURIComponent(q)).then(function (r) { return r.json(); }).then(function (senaraiAhli) {
        kotak.innerHTML = senaraiAhli.length ? '' : '<div class="kecil">Tiada padanan.</div>';
        senaraiAhli.forEach(function (a) {
          var d = document.createElement('button'); d.type = 'button';
          d.innerHTML = '<b></b> <span class="kecil"></span>';
          d.querySelector('b').textContent = a.nama;
          d.querySelector('span').textContent = (a.no_anggota || '') + (a.batch ? ' · ' + a.batch : '');
          d.addEventListener('click', function () {
            kotak.hidden = true; cari.value = '';
            // alamat (data sulit) diambil untuk ahli yang dipilih sahaja
            fetch('ahli_cari.php?alamat=' + encodeURIComponent(a.id)).then(function (r) { return r.json(); }).then(function (x) {
              var alamat = ((x && x.alamat) || '').split(/\s*(?:,|\n)\s*/).filter(Boolean);
              $('fPenerima').value = ['**' + a.nama.toUpperCase() + '**'].concat(a.no_anggota ? ['No Anggota: ' + a.no_anggota] : [], alamat).join('\n');
              $('fAhliId').value = a.id;
              if (a.jantina === 'Perempuan') $('fSapaan').value = 'Puan,'; else if (a.jantina === 'Lelaki') $('fSapaan').value = 'Tuan,';
              if (x && x.ralat) alert(x.ralat);
              jadual();
            });
          });
          kotak.appendChild(d);
        });
        kotak.hidden = false;
      });
    }, 250);
  });
  document.addEventListener('click', function (e) { if (!e.target.closest('.cari-ahli')) kotak.hidden = true; });

  // pratonton langsung
  var iframe = $('kertas'), wrap = $('kertasWrap'), pemasa = null, giliran = 0;
  function skala() {
    var s = Math.min(1, wrap.clientWidth / 794);
    iframe.style.transform = 'scale(' + s + ')';
    var doc = iframe.contentDocument, tinggi = doc && doc.body ? Math.max(1123, doc.body.scrollHeight) : 1123;
    iframe.style.height = tinggi + 'px'; wrap.style.height = (tinggi * s) + 'px';
  }
  function pratonton() {
    var n = ++giliran; $('statusPratonton').textContent = 'mengemas kini…';
    fetch('surat_cetak.php', { method: 'POST', body: new FormData(f) }).then(function (r) { return r.text(); }).then(function (html) {
      if (n !== giliran) return; iframe.srcdoc = html; $('statusPratonton').textContent = 'dikemas kini automatik';
    }).catch(function () { $('statusPratonton').textContent = 'pratonton gagal dimuat'; });
  }
  function jadual() { clearTimeout(pemasa); pemasa = setTimeout(pratonton, 350); }
  iframe.addEventListener('load', function () { skala(); setTimeout(skala, 300); });
  window.addEventListener('resize', skala);
  f.addEventListener('input', function (e) { if (e.target !== cari) jadual(); });
  f.addEventListener('change', jadual);
  pratonton();
})();
</script>
<?php kaki(); ?>
