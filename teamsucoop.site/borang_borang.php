<?php
// Isi / edit borang masuk
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/borang.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();

$pdo = db();
$id = (int)($_GET['id'] ?? 0);
const JENIS_FAIL = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

if ($id) {
    $b = muat_borang($id);
    if (!$b) {
        flash('Borang tidak dijumpai.', 'ralat');
        header('Location: borang.php');
        exit;
    }
    // Borang mengandungi data peribadi -> perlu sahkan identiti
    if ($_SERVER['REQUEST_METHOD'] === 'GET') perlu_sah_semula();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') audit('BUKA_BORANG', 'borang id=' . $id, $b['no_daftar'] ?? '');
} elseif (($_GET['jenis'] ?? '') === 'KEMASKINI') {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') perlu_sah_semula(); // memaparkan maklumat semasa ahli
} else {
    $jenis = $_GET['jenis'] ?? '';
    if (!isset(JENIS_BORANG[$jenis])) {
        // pilih jenis borang dahulu
        kepala('Borang Baru', 'borang'); ?>
        <a href="borang.php" class="kecil">‹ Senarai borang</a>
        <h1>Borang Baru</h1>
        <p class="kecil">Pilih jenis borang yang diterima.</p>
        <div class="pilih-jenis">
          <?php foreach (JENIS_BORANG as $k => [$label]): ?>
            <a class="kad pilih-kad" href="borang_borang.php?jenis=<?= $k ?>"><b><?= h($label) ?></b>
              <span class="kecil"><?= ['KEAHLIAN' => 'Pemohon baharu. Bila diluluskan, rekod ahli & No Anggota dicipta automatik.',
                  'SYER' => 'Ahli menambah syer. Bila diluluskan, syer tambahan ahli dikemas kini.',
                  'BERHENTI' => 'Ahli memohon berhenti. Bila diluluskan, status ahli jadi Berhenti.',
                  'KEMASKINI' => 'Tukar telefon, emel, alamat, bank atau waris. Dikemas kini bila diluluskan.',
                  'LAIN' => 'Permohonan lain untuk direkod & dibawa ke mesyuarat.'][$k] ?></span></a>
          <?php endforeach; ?>
        </div>
        <?php kaki();
        exit;
    }
    $b = ['id' => 0, 'jenis' => $jenis, 'no_daftar' => no_daftar_baru((int)date('Y')), 'tarikh_terima' => date('Y-m-d'),
          'cara_terima' => 'Borang kertas', 'ahli_id' => null, 'ahli_nama' => null, 'ahli_no' => null, 'data' => ['warganegara' => 'Malaysia'],
          'status' => 'Baru', 'catatan' => '', 'lampiran' => [], 'hasil' => null];
}

[$labelJenis, $perluAhli, $medanTambahan] = JENIS_BORANG[$b['jenis']];
$selesai = in_array($b['status'], ['Lulus', 'Ditolak'], true);
$ralat = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$selesai) {
    semak_csrf($_POST['csrf'] ?? '');
    $d = [];
    $medan = $b['jenis'] === 'KEAHLIAN' ? MEDAN_KEAHLIAN : ($b['jenis'] === 'KEMASKINI' ? MEDAN_KEMASKINI : []);
    foreach ($medan as $k) {
        $v = trim((string)($_POST['d'][$k] ?? ''));
        if (in_array(MEDAN_AHLI[$k][1], ['ic'], true) && $v !== '') {
            $v = preg_replace('/\D/', '', $v);
            if (strlen($v) !== 12) $ralat[] = label_medan($k) . ' mesti 12 digit.';
        }
        if ($k === 'emel' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) $ralat[] = 'Alamat emel tidak sah.';
        $d[$k] = $v;
    }
    foreach ($medanTambahan as $k => [$label, $jenisM, $wajib]) {
        $v = trim((string)($_POST['d'][$k] ?? ''));
        if ($jenisM === 'wang' && $v !== '') {
            $v = str_ireplace(['rm', ',', ' '], '', $v);
            if (!is_numeric($v) || (float)$v <= 0) $ralat[] = "$label mesti nombor lebih dari 0.";
        }
        if ($wajib && $v === '') $ralat[] = "$label wajib diisi.";
        $d[$k] = $v;
    }
    $ahliId = (int)($_POST['ahli_id'] ?? 0) ?: null;
    if ($perluAhli && !$ahliId) $ralat[] = 'Sila pilih ahli.';

    if ($b['jenis'] === 'KEAHLIAN') {
        if ($d['nama'] === '') $ralat[] = 'Nama penuh wajib diisi.';
        if ($d['no_kp'] !== '') {
            $st = $pdo->prepare('SELECT nama, no_anggota FROM ahli WHERE no_kp_bi = ?');
            $st->execute([bi('no_kp', $d['no_kp'])]);
            if ($x = $st->fetch()) $ralat[] = "No KP ini sudah didaftarkan sebagai ahli: {$x['nama']} ({$x['no_anggota']}).";
        }
        $cad = trim((string)($_POST['d']['no_anggota_cadangan'] ?? ''));
        // cadang semula jika kosong atau batch berubah ketika kod batch masih "XX"
        if ($cad === '' || (str_contains($cad, 'XX') && preg_match('/\d/', $d['batch']))) $cad = cadang_no_anggota_baru($d['batch'], (int)$b['id']);
        $d['no_anggota_cadangan'] = $cad;
    }

    $nama = $b['jenis'] === 'KEAHLIAN' ? $d['nama'] : null;
    if ($ahliId) {
        $st = $pdo->prepare('SELECT nama FROM ahli WHERE id = ?');
        $st->execute([$ahliId]);
        $nama = $st->fetchColumn() ?: null;
        if (!$nama) $ralat[] = 'Ahli tidak dijumpai.';
    }

    if (!$ralat) {
        $rekod = [
            'jenis' => $b['jenis'], 'tarikh_terima' => ($_POST['tarikh_terima'] ?? '') ?: null,
            'cara_terima' => ($_POST['cara_terima'] ?? '') ?: null, 'ahli_id' => $ahliId, 'nama' => $nama,
            'data' => borang_data_mysql($d), 'catatan' => trim((string)($_POST['catatan'] ?? '')) ?: null,
        ];
        $idAsal = $id;
        try {
            $pdo->beginTransaction();
            if ($id) {
                $set = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($rekod)));
                $pdo->prepare("UPDATE borang SET $set WHERE id = ?")->execute([...array_values($rekod), $id]);
            } else {
                $rekod['no_daftar'] = no_daftar_baru((int)date('Y', strtotime($rekod['tarikh_terima'] ?: 'now')));
                $kol = implode(', ', array_map(fn($k) => "`$k`", array_keys($rekod)));
                $pdo->prepare("INSERT INTO borang ($kol) VALUES (" . implode(',', array_fill(0, count($rekod), '?')) . ')')->execute(array_values($rekod));
                $id = (int)$pdo->lastInsertId();
            }
            borang_ke_peti($id, $d, $rekod['no_daftar'] ?? null); // data sulit ke peti Google (mod peti)
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $id = $idAsal;
            $ralat[] = 'Borang TIDAK disimpan: data sulit gagal dihantar ke peti Google (' . $e->getMessage() . '). Sila cuba lagi.';
        }
    }
    if (!$ralat) {
        // lampiran baharu
        $dir = __DIR__ . "/simpanan/borang/$id";
        $fails = $_FILES['lampiran'] ?? null;
        $gagal = [];
        if ($fails && is_array($fails['name'])) {
            foreach ($fails['name'] as $i => $namaAsal) {
                if ($fails['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
                $ext = strtolower(pathinfo($namaAsal, PATHINFO_EXTENSION));
                if ($fails['error'][$i] !== UPLOAD_ERR_OK || !isset(JENIS_FAIL[$ext]) || $fails['size'][$i] > 15 * 1024 * 1024) {
                    $gagal[] = $namaAsal;
                    continue;
                }
                if (!is_dir($dir)) mkdir($dir, 0775, true);
                $simpan = bin2hex(random_bytes(8)) . '.' . $ext;
                $berjaya = true;
                try {
                    if (!is_uploaded_file($fails['tmp_name'][$i])) throw new RuntimeException('bukan fail muat naik');
                    encrypt_fail($fails['tmp_name'][$i], "$dir/$simpan");
                } catch (Throwable $e) { @unlink("$dir/$simpan"); $berjaya = false; }
                if ($berjaya) {
                    $pdo->prepare('INSERT INTO borang_lampiran (borang_id, nama_asal, fail, jenis_mime, saiz) VALUES (?,?,?,?,?)')
                        ->execute([$id, mb_substr($namaAsal, 0, 250), "borang/$id/$simpan", JENIS_FAIL[$ext], (int)$fails['size'][$i]]);
                } else {
                    $gagal[] = $namaAsal;
                }
            }
        }
        // buang lampiran yang ditanda
        foreach ((array)($_POST['buang_lampiran'] ?? []) as $lid) {
            $st = $pdo->prepare('SELECT fail FROM borang_lampiran WHERE id = ? AND borang_id = ?');
            $st->execute([(int)$lid, $id]);
            if ($f = $st->fetchColumn()) {
                @unlink(__DIR__ . '/simpanan/' . $f);
                $pdo->prepare('DELETE FROM borang_lampiran WHERE id = ?')->execute([(int)$lid]);
            }
        }
        flash('Borang disimpan.' . ($gagal ? ' Lampiran tidak diterima (hanya PDF/JPG/PNG/WEBP, maks 15MB): ' . implode(', ', $gagal) : ''), $gagal ? 'ralat' : 'berjaya');
        header('Location: borang_borang.php?id=' . $id);
        exit;
    }
    $b = array_merge($b, ['data' => $d, 'ahli_id' => $ahliId, 'ahli_nama' => $nama, 'tarikh_terima' => $_POST['tarikh_terima'] ?? '',
                          'cara_terima' => $_POST['cara_terima'] ?? '', 'catatan' => $_POST['catatan'] ?? '']);
}

$d = $b['data'];
$dv = fn($k) => h($d[$k] ?? '');
// maklumat semasa ahli (untuk kemaskini)
$semasa = [];
if ($b['ahli_id']) {
    $st = $pdo->prepare('SELECT * FROM ahli WHERE id = ?');
    $st->execute([$b['ahli_id']]);
    $semasa = ($x = $st->fetch()) ? ahli_penuh($x) : [];
}
$senaraiMinit = $pdo->query("SELECT jenis, bil, tahun FROM minit ORDER BY tarikh DESC LIMIT 20")->fetchAll();

function input_borang(string $k, string $label, string $jenis, $nilai, bool $wajib = false, string $ph = ''): string
{
    $nm = 'name="d[' . $k . ']"' . ($wajib ? ' required' : '');
    $v = h($nilai ?? '');
    $phRaw = $ph;
    $ph = $ph !== '' ? ' placeholder="' . h($ph) . '"' : '';
    switch ($jenis) {
        case 'tarikh': $in = "<input type=\"date\" $nm value=\"$v\">"; break;
        case 'wang':   $in = "<input type=\"number\" step=\"0.01\" min=\"0\" $nm value=\"$v\" placeholder=\"0.00\">"; break;
        case 'tahun':  $in = "<input type=\"number\" min=\"1950\" max=\"2100\" $nm value=\"$v\"$ph>"; break;
        case 'panjang':$in = "<textarea $nm rows=\"3\"$ph>$v</textarea>"; break;
        case 'ic':     $in = "<input $nm value=\"$v\" inputmode=\"numeric\" placeholder=\"" . h($phRaw !== '' ? $phRaw : 'cth. 990101145678') . "\">"; break;
        case 'jantina':
            $in = "<select $nm>" . implode('', array_map(fn($o) => '<option value="' . $o . '"' . ($o === ($nilai ?? '') ? ' selected' : '') . '>' . ($o ?: '— Pilih —') . '</option>', ['', 'Lelaki', 'Perempuan'])) . '</select>';
            break;
        default: $in = "<input $nm value=\"$v\"$ph>";
    }
    $lebar = in_array($k, ['nama', 'alamat', 'sebab', 'keterangan', 'perkara'], true) ? ' class="penuh-lebar"' : '';
    return "<label$lebar>" . h($label) . ($wajib ? ' <span class="merah">*</span>' : '') . $in . '</label>';
}

kepala($id ? $b['no_daftar'] : 'Borang Baru', 'borang');
?>
<div class="tajuk-baris">
  <div>
    <a href="borang.php" class="kecil">‹ Senarai borang</a>
    <h1><?= h($labelJenis) ?> <span class="kecil"><?= h($b['no_daftar']) ?></span></h1>
  </div>
</div>
<?= papar_flash() ?>
<?php if ($ralat): ?><div class="amaran ralat"><b>Sila betulkan:</b><ul><?php foreach ($ralat as $r): ?><li><?= h($r) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<div class="editor editor-borang-masuk">
<form method="post" enctype="multipart/form-data" class="editor-borang" id="borangMasuk">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <fieldset <?= $selesai ? 'disabled' : '' ?> class="tanpa-bingkai">
  <section class="kad">
    <h2>Penerimaan</h2>
    <div class="grid-borang">
      <label>Tarikh terima<input type="date" name="tarikh_terima" value="<?= h($b['tarikh_terima']) ?>"></label>
      <label>Cara terima<select name="cara_terima"><?php foreach (CARA_TERIMA as $c): ?><option <?= $b['cara_terima'] === $c ? 'selected' : '' ?>><?= $c ?></option><?php endforeach; ?></select></label>
    </div>
  </section>

  <?php if ($perluAhli || $b['jenis'] === 'LAIN'): ?>
  <section class="kad">
    <h2>Ahli<?= $perluAhli ? ' <span class="merah">*</span>' : ' <span class="kecil">(pilihan)</span>' ?></h2>
    <input type="hidden" name="ahli_id" id="ahliId" value="<?= (int)$b['ahli_id'] ?: '' ?>">
    <div id="ahliDipilih" class="ahli-dipilih" <?= $b['ahli_id'] ? '' : 'hidden' ?>>
      <b id="ahliNama"><?= h($b['ahli_nama'] ?? '') ?></b> <span class="kecil" id="ahliNo"><?= h($b['ahli_no'] ?? ($semasa['no_anggota'] ?? '')) ?></span>
      <?php if (!$selesai): ?><button type="button" class="pautan-bahaya" id="tukarAhli">Tukar</button><?php endif; ?>
    </div>
    <div class="cari-ahli" id="kotakCari" <?= $b['ahli_id'] ? 'hidden' : '' ?>>
      <input id="cariAhli" placeholder="Taip nama, no anggota atau no KP…" autocomplete="off">
      <div class="cadangan" id="cadanganAhli" hidden></div>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($b['jenis'] === 'KEAHLIAN'): ?>
  <section class="kad">
    <h2>Maklumat pemohon</h2>
    <div class="grid-borang">
      <?php foreach (MEDAN_KEAHLIAN as $k) {
          $jm = MEDAN_AHLI[$k][1];
          echo input_borang($k, label_medan($k), $k === 'jantina' ? 'jantina' : ($k === 'alamat' ? 'panjang' : $jm), $d[$k] ?? '', $k === 'nama');
      } ?>
    </div>
  </section>
  <section class="kad">
    <h2>No Anggota</h2>
    <label>Cadangan No Anggota <span class="kecil">(dijana ikut batch &amp; nombor running; kosongkan untuk jana semula)</span>
      <input name="d[no_anggota_cadangan]" value="<?= $dv('no_anggota_cadangan') ?>" placeholder="dijana semasa simpan"></label>
  </section>
  <?php elseif ($b['jenis'] === 'KEMASKINI'): ?>
  <section class="kad">
    <h2>Maklumat baharu <span class="kecil">(isi yang berubah sahaja)</span></h2>
    <div class="grid-borang">
      <?php foreach (MEDAN_KEMASKINI as $k) {
          $jm = MEDAN_AHLI[$k][1];
          echo input_borang($k, label_medan($k), $k === 'alamat' ? 'panjang' : $jm, $d[$k] ?? '', false, isset($semasa[$k]) && $semasa[$k] !== null ? 'Semasa: ' . $semasa[$k] : '');
      } ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($medanTambahan): ?>
  <section class="kad">
    <h2>Butiran permohonan</h2>
    <div class="grid-borang">
      <?php foreach ($medanTambahan as $k => [$label, $jm, $wajib]) echo input_borang($k, $label, $jm, $d[$k] ?? '', $wajib); ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="kad">
    <h2>Lampiran <span class="kecil">(salinan borang, KP, slip bayaran…)</span></h2>
    <?php if ($b['lampiran']): ?>
      <ul class="senarai-lampiran">
        <?php foreach ($b['lampiran'] as $l): ?>
          <li><a href="lampiran.php?id=<?= (int)$l['id'] ?>" target="_blank"><?= h($l['nama_asal']) ?></a>
            <span class="kecil"><?= number_format($l['saiz'] / 1024, 0) ?> KB</span>
            <?php if (!$selesai): ?><label class="radio kecil"><input type="checkbox" name="buang_lampiran[]" value="<?= (int)$l['id'] ?>"> buang</label><?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <?php if (!$selesai): ?><input type="file" name="lampiran[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp"><p class="kecil">PDF, JPG, PNG atau WEBP, maksimum 15MB setiap fail.</p><?php endif; ?>
  </section>

  <section class="kad">
    <h2>Catatan</h2>
    <textarea name="catatan" rows="3" class="penuh" placeholder="cth. Dokumen belum lengkap, menunggu salinan KP waris"><?= h($b['catatan'] ?? '') ?></textarea>
  </section>
  </fieldset>

  <?php if (!$selesai): ?>
  <div class="tindakan tetap-bawah">
    <button class="butang">Simpan borang</button>
    <a href="borang.php">Batal</a>
  </div>
  <?php endif; ?>
</form>

<aside class="editor-pratonton">
  <?php if ($id): ?>
  <section class="kad status-borang">
    <h2>Status</h2>
    <div class="aliran">
      <?php foreach (STATUS_BORANG as $s): if ($s === 'Ditolak' && $b['status'] !== 'Ditolak') continue; if ($s === 'Lulus' && $b['status'] === 'Ditolak') continue; ?>
        <span class="langkah <?= $s === $b['status'] ? 'semasa' : (array_search($s, STATUS_BORANG) < array_search($b['status'], STATUS_BORANG) ? 'lepas' : '') ?>"><?= $s ?></span>
      <?php endforeach; ?>
    </div>
    <?php if ($selesai): ?>
      <p><b><?= h($b['status']) ?></b> pada <?= h(tarikh_ms($b['tarikh_keputusan'])) ?><?= $b['rujukan_keputusan'] ? ' · ' . h($b['rujukan_keputusan']) : '' ?></p>
      <?php if ($b['hasil']): ?><div class="amaran berjaya"><?= h($b['hasil']) ?></div><?php endif; ?>
      <?php if ($b['ahli_id']): ?><a class="butang kedua" href="ahli_lihat.php?id=<?= (int)$b['ahli_id'] ?>">Lihat rekod ahli</a><?php endif; ?>
    <?php else: ?>
      <form method="post" action="borang_tindakan.php" class="tindakan-status">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="ids[]" value="<?= $id ?>">
        <input type="hidden" name="kembali" value="borang_borang.php?id=<?= $id ?>">
        <?php if ($b['status'] === 'Baru'): ?><button name="status" value="Disemak" class="butang kedua penuh">✓ Tandakan sudah disemak (lengkap)</button><?php endif; ?>
        <?php if (in_array($b['status'], ['Baru', 'Disemak'], true)): ?><button name="status" value="Menunggu ALK" class="butang kedua penuh">Hantar untuk kelulusan ALK</button><?php endif; ?>
        <div class="keputusan-kotak">
          <label>Tarikh keputusan<input type="date" name="tarikh" value="<?= date('Y-m-d') ?>"></label>
          <label>Rujukan keputusan<input name="rujukan" list="senaraiRujMinit" placeholder="cth. Minit ALK Bil 1/2026"></label>
          <button name="status" value="Lulus" class="butang penuh" onclick="return confirm('Luluskan borang ini? Rekod ahli akan dikemas kini secara automatik.');">Luluskan</button>
          <button name="status" value="Ditolak" class="pautan-bahaya" onclick="return confirm('Tolak borang ini?');">Tolak permohonan</button>
        </div>
      </form>
    <?php endif; ?>
  </section>
  <form method="post" action="borang_padam.php" onsubmit="return confirm('Padam borang ini beserta lampirannya? Rekod ahli yang telah dikemas kini tidak akan berubah.');">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="id" value="<?= $id ?>">
    <button class="pautan-bahaya">Padam borang ini</button>
  </form>
  <?php else: ?>
  <section class="kad"><h2>Aliran</h2><p class="kecil">Baru → Disemak → Menunggu ALK → <b>Lulus</b> / Ditolak.<br>Bila diluluskan, sistem akan mengemas kini rekod ahli secara automatik.</p></section>
  <?php endif; ?>
</aside>
</div>
<datalist id="senaraiRujMinit"><?php foreach ($senaraiMinit as $mn): ?><option value="Minit <?= h(JENIS_MESYUARAT[$mn['jenis']][1] ?? $mn['jenis']) ?> Bil <?= (int)$mn['bil'] ?>/<?= (int)$mn['tahun'] ?>"><?php endforeach; ?></datalist>

<script>
(function () {
  var cari = document.getElementById('cariAhli'); if (!cari) return;
  var kotak = document.getElementById('cadanganAhli'), pemasa;
  cari.addEventListener('input', function () {
    clearTimeout(pemasa); var q = cari.value.trim();
    if (q.length < 2) { kotak.hidden = true; return; }
    pemasa = setTimeout(function () {
      fetch('ahli_cari.php?q=' + encodeURIComponent(q)).then(function (r) { return r.json(); }).then(function (s) {
        kotak.innerHTML = s.length ? '' : '<div class="kecil">Tiada padanan.</div>';
        s.forEach(function (a) {
          var btn = document.createElement('button'); btn.type = 'button';
          btn.innerHTML = '<b></b> <span class="kecil"></span>';
          btn.querySelector('b').textContent = a.nama; btn.querySelector('span').textContent = a.no_anggota || '';
          btn.addEventListener('click', function () {
            document.getElementById('ahliId').value = a.id;
            document.getElementById('ahliNama').textContent = a.nama;
            document.getElementById('ahliNo').textContent = a.no_anggota || '';
            document.getElementById('ahliDipilih').hidden = false; document.getElementById('kotakCari').hidden = true;
            kotak.hidden = true; cari.value = '';
          });
          kotak.appendChild(btn);
        });
        kotak.hidden = false;
      });
    }, 250);
  });
  cari.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
  var t = document.getElementById('tukarAhli');
  if (t) t.addEventListener('click', function () { document.getElementById('kotakCari').hidden = false; document.getElementById('ahliDipilih').hidden = true; cari.focus(); });
})();
</script>
<?php kaki(); ?>
