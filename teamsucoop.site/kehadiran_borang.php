<?php
// Rekod kehadiran satu mesyuarat: Fizikal / Dalam Talian / Tidak Hadir + elaun & status bayaran
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/kehadiran.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();
$pdo = db();

$mid = (int)($_GET['mesyuarat'] ?? 0);
$m = muat_mesyuarat($mid);
if (!$m) {
    flash('Mesyuarat tidak dijumpai.', 'ralat');
    header('Location: kehadiran.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    semak_csrf($_POST['csrf'] ?? '');
    perlu_sunting();
    if (($_POST['tindakan'] ?? '') === 'peringatan') {
        [$ok, $msg] = hantar_peringatan_bendahari($mid, (string)($_POST['nota'] ?? ''));
        flash($msg, $ok ? 'berjaya' : 'ralat');
        header("Location: kehadiran_borang.php?mesyuarat=$mid");
        exit;
    }
    $baris = json_decode((string)($_POST['baris_json'] ?? '[]'), true);
    $tarikhBayar = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['tarikh_bayar'] ?? '') ? $_POST['tarikh_bayar'] : date('Y-m-d');
    if (!is_array($baris)) $baris = [];
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM kehadiran_mesyuarat WHERE mesyuarat_id = ?')->execute([$mid]);
        $ins = $pdo->prepare('INSERT INTO kehadiran_mesyuarat (mesyuarat_id, susunan, nama, no_anggota, cara_hadir, elaun, dibayar, tarikh_bayar, catatan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $i = 0;
        foreach ($baris as $b) {
            $nama = mb_substr(trim((string)($b['nama'] ?? '')), 0, 150);
            if ($nama === '') continue;
            $mod = in_array($b['mod'] ?? '', MOD_HADIR, true) ? $b['mod'] : 'Fizikal';
            $elaun = $mod === 'Tidak Hadir' ? 0 : max(0, round((float)($b['elaun'] ?? 0), 2));
            $dibayar = !empty($b['dibayar']) && $mod !== 'Tidak Hadir' ? 1 : 0;
            $tb = $dibayar ? (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($b['tarikh_bayar'] ?? '')) ? $b['tarikh_bayar'] : $tarikhBayar) : null;
            $ins->execute([$mid, ++$i, $nama, mb_substr(trim((string)($b['no_anggota'] ?? '')), 0, 30) ?: null, $mod, $elaun, $dibayar, $tb,
                mb_substr(trim((string)($b['catatan'] ?? '')), 0, 255) ?: null]);
        }
        $pdo->commit();
        flash("Kehadiran disimpan ($i orang).");
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('SASERCO kehadiran: ' . $e->getMessage());
        flash('Kehadiran tidak dapat disimpan.', 'ralat');
    }
    header("Location: kehadiran_borang.php?mesyuarat=$mid");
    exit;
}

$rekod = muat_kehadiran($mid);
$sumber = '';
if (!$rekod) [$rekod, $sumber] = calon_kehadiran($m);
$kadar = kadar_elaun();
$emelB = emel_bendahari();
$boleh = boleh_sunting();
$data = array_map(fn($r) => [
    'nama' => $r['nama'], 'no_anggota' => (string)$r['no_anggota'], 'mod' => $r['cara_hadir'] ?? $r['mod'], 'elaun' => (float)$r['elaun'],
    'dibayar' => (int)$r['dibayar'], 'tarikh_bayar' => $r['tarikh_bayar'], 'catatan' => (string)($r['catatan'] ?? ''),
], $rekod);

kepala('Kehadiran ' . label_mesyuarat($m), 'kehadiran');
?>
<div class="tajuk-baris">
  <h1>Kehadiran: <?= h(label_mesyuarat($m)) ?></h1>
  <div class="butang-butang"><a class="butang kedua" href="kehadiran.php?tahun=<?= (int)$m['tahun'] ?>">‹ Semua mesyuarat</a></div>
</div>
<?= papar_flash() ?>
<p class="kecil"><?= $m['tarikh'] ? h(tarikh_ms($m['tarikh'], true)) : '' ?><?= $m['tempat'] ? ' · ' . h($m['tempat']) : '' ?><?= $m['tatacara'] ? ' · ' . h($m['tatacara']) : '' ?>
  · Kadar elaun: Fizikal <b><?= rm($kadar['Fizikal']) ?></b>, Dalam talian <b><?= rm($kadar['Dalam Talian']) ?></b></p>
<?php if ($sumber): ?><div class="amaran berjaya">Senarai diisi daripada <b><?= h($sumber) ?></b>. Semak, ubah jika perlu, kemudian tekan <b>Simpan kehadiran</b>.</div><?php endif; ?>

<form method="post" id="borangKh">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <input type="hidden" name="baris_json" id="barisJson">
  <div class="kad jadual-skrol">
    <table class="jadual" id="jadualKh">
      <thead><tr><th>#</th><th>Nama</th><th>No anggota</th><th>Kehadiran</th><th class="kanan">Elaun (RM)</th><th>Dibayar</th><th>Catatan</th><th></th></tr></thead>
      <tbody></tbody>
      <tfoot><tr><td colspan="4" class="kanan"><b>Jumlah</b></td><td class="kanan"><b id="jumElaun">0.00</b></td><td colspan="3" class="kecil" id="jumBelum"></td></tr></tfoot>
    </table>
    <?php if ($boleh): ?>
    <div class="baris-borang" style="margin-top:10px;position:relative">
      <input id="cariAhli" placeholder="Cari ahli (nama / no anggota) untuk ditambah" autocomplete="off" style="min-width:280px">
      <button type="button" class="butang kedua" id="tambahKosong">+ Baris kosong</button>
      <div id="hasilCari" class="kotak-cadangan" hidden></div>
    </div>
    <?php endif; ?>
  </div>

  <?php if ($boleh): ?>
  <div class="kad baris-borang">
    <label class="kecil">Set semua kepada
      <select id="setSemua"><option value="">—</option><?php foreach (MOD_HADIR as $md): ?><option><?= $md ?></option><?php endforeach; ?></select></label>
    <label class="kecil">Tarikh bayar<input type="date" name="tarikh_bayar" value="<?= date('Y-m-d') ?>"></label>
    <button type="button" class="butang kedua" id="bayarSemua">Tandakan semua dibayar</button>
    <button class="butang">Simpan kehadiran</button>
  </div>
  <?php endif; ?>
</form>

<?php if ($boleh && muat_kehadiran($mid)): ?>
<form method="post" class="kad baris-borang" onsubmit="return confirm('Hantar emel peringatan elaun mesyuarat ini kepada Bendahari?');">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="tindakan" value="peringatan">
  <input name="nota" maxlength="300" placeholder="Nota tambahan (pilihan)">
  <button class="butang kedua" <?= $emelB && smtp_sedia() ? '' : 'disabled' ?>>✉ Ingatkan Bendahari (mesyuarat ini)</button>
  <?php if (!$emelB): ?><span class="kecil">Emel Bendahari belum ditetapkan (menu Kehadiran).</span><?php endif; ?>
</form>
<?php endif; ?>

<style>
.kotak-cadangan { position: absolute; top: 100%; left: 0; z-index: 20; background: #fff; border: 1px solid var(--garis); border-radius: 8px; box-shadow: 0 6px 20px rgba(0,0,0,.12); min-width: 320px; max-height: 260px; overflow: auto; }
.kotak-cadangan button { display: block; width: 100%; text-align: left; padding: 8px 12px; border: 0; background: none; cursor: pointer; font: inherit; }
.kotak-cadangan button:hover { background: var(--hijau-l); }
#jadualKh input[type=text], #jadualKh input[type=number] { width: 100%; min-width: 80px; }
#jadualKh td.nama input { min-width: 250px; }
#jadualKh input[data-k=catatan] { min-width: 120px; }
#jadualKh input[data-k=no_anggota] { min-width: 120px; }
#jadualKh tr.tidak-hadir td { color: #888; }
</style>
<script>
(function () {
  var boleh = <?= $boleh ? 'true' : 'false' ?>;
  var KADAR = <?= json_encode($kadar) ?>, MOD = <?= json_encode(MOD_HADIR) ?>;
  var baris = <?= json_encode($data, JSON_UNESCAPED_UNICODE) ?>;
  var tb = document.querySelector('#jadualKh tbody');
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
  function jumlah() {
    var j = 0, b = 0, n = 0;
    baris.forEach(function (r) { if (r.mod !== 'Tidak Hadir') { j += +r.elaun || 0; if (!r.dibayar) { b += +r.elaun || 0; n++; } } });
    document.getElementById('jumElaun').textContent = j.toFixed(2);
    document.getElementById('jumBelum').innerHTML = b > 0 ? '<span class="cip merah">Belum dibayar: RM ' + b.toFixed(2) + ' (' + n + ' orang)</span>' : (j > 0 ? '<span class="cip hijau">Semua telah dibayar</span>' : '');
  }
  function lukis() {
    tb.innerHTML = '';
    baris.forEach(function (r, i) {
      var tr = document.createElement('tr');
      if (r.mod === 'Tidak Hadir') tr.className = 'tidak-hadir';
      var dis = boleh ? '' : ' disabled';
      tr.innerHTML = '<td>' + (i + 1) + '</td>'
        + '<td class="nama"><input type="text" data-k="nama" value="' + esc(r.nama) + '" maxlength="150"' + dis + '></td>'
        + '<td><input type="text" data-k="no_anggota" value="' + esc(r.no_anggota) + '" maxlength="30"' + dis + '></td>'
        + '<td><select data-k="mod"' + dis + '>' + MOD.map(function (m) { return '<option' + (m === r.mod ? ' selected' : '') + '>' + m + '</option>'; }).join('') + '</select></td>'
        + '<td class="kanan"><input type="number" data-k="elaun" min="0" step="0.01" value="' + (+r.elaun || 0).toFixed(2) + '"' + (r.mod === 'Tidak Hadir' || !boleh ? ' disabled' : '') + '></td>'
        + '<td class="nowrap"><label class="radio"><input type="checkbox" data-k="dibayar"' + (r.dibayar ? ' checked' : '') + (r.mod === 'Tidak Hadir' || !boleh ? ' disabled' : '') + '> '
          + (r.dibayar && r.tarikh_bayar ? '<span class="kecil">' + esc(r.tarikh_bayar.split('-').reverse().join('/')) + '</span>' : '') + '</label></td>'
        + '<td><input type="text" data-k="catatan" value="' + esc(r.catatan) + '" maxlength="255"' + dis + '></td>'
        + '<td>' + (boleh ? '<button type="button" class="butang kedua" data-buang="' + i + '" title="Buang">✕</button>' : '') + '</td>';
      tr.addEventListener('input', function (e) { ubah(i, e.target); });
      tr.addEventListener('change', function (e) { ubah(i, e.target); });
      tb.appendChild(tr);
    });
    if (!baris.length) tb.innerHTML = '<tr><td colspan="8" class="kecil">Tiada rekod. Cari ahli atau tambah baris.</td></tr>';
    jumlah();
  }
  function ubah(i, el) {
    var k = el.getAttribute('data-k'); if (!k) return;
    var r = baris[i];
    if (k === 'dibayar') { r.dibayar = el.checked ? 1 : 0; if (!el.checked) r.tarikh_bayar = null; }
    else if (k === 'mod') { r.mod = el.value; r.elaun = KADAR[r.mod] || 0; if (r.mod === 'Tidak Hadir') { r.dibayar = 0; } lukis(); return; }
    else r[k] = el.value;
    jumlah();
  }
  tb.addEventListener('click', function (e) {
    var b = e.target.closest('[data-buang]'); if (!b) return;
    baris.splice(+b.getAttribute('data-buang'), 1); lukis();
  });
  function tambah(nama, no) {
    var mod = <?= json_encode(mod_lalai($m['tatacara'] ?? null)) ?>;
    baris.push({ nama: nama || '', no_anggota: no || '', mod: mod, elaun: KADAR[mod] || 0, dibayar: 0, tarikh_bayar: null, catatan: '' });
    lukis();
  }
  if (boleh) {
    document.getElementById('tambahKosong').addEventListener('click', function () { tambah('', ''); tb.querySelector('tr:last-child input').focus(); });
    document.getElementById('setSemua').addEventListener('change', function () {
      var v = this.value; if (!v) return;
      baris.forEach(function (r) { r.mod = v; r.elaun = KADAR[v] || 0; if (v === 'Tidak Hadir') r.dibayar = 0; });
      this.value = ''; lukis();
    });
    document.getElementById('bayarSemua').addEventListener('click', function () {
      baris.forEach(function (r) { if (r.mod !== 'Tidak Hadir' && (+r.elaun || 0) > 0) r.dibayar = 1; }); lukis();
    });
    var cari = document.getElementById('cariAhli'), hasil = document.getElementById('hasilCari'), t;
    cari.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); var f = hasil.querySelector('button'); if (f && !hasil.hidden) f.click(); } });
    cari.addEventListener('input', function () {
      clearTimeout(t); var q = cari.value.trim();
      if (q.length < 2) { hasil.hidden = true; return; }
      t = setTimeout(function () {
        fetch('ahli_cari.php?q=' + encodeURIComponent(q)).then(function (r) { return r.json(); }).then(function (j) {
          hasil.innerHTML = ''; (j || []).forEach(function (a) {
            var b = document.createElement('button'); b.type = 'button';
            b.innerHTML = '<b>' + esc(a.nama) + '</b> <span class="kecil">' + esc(a.no_anggota || '') + '</span>';
            b.addEventListener('click', function () { tambah(a.nama, a.no_anggota); cari.value = ''; hasil.hidden = true; });
            hasil.appendChild(b);
          });
          hasil.hidden = !hasil.children.length;
        });
      }, 250);
    });
    document.getElementById('borangKh').addEventListener('submit', function () {
      document.getElementById('barisJson').value = JSON.stringify(baris);
    });
  }
  lukis();
})();
</script>
<?php kaki();
