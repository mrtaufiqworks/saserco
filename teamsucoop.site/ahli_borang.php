<?php
// Tambah ahli baru (tiada ?id) atau edit ahli sedia ada (?id=N)
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/fields.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();

$pdo = db();
$id  = (int)($_GET['id'] ?? 0);
$STATUS = ['Aktif', 'Berhenti', 'Meninggal Dunia', 'Dipecat'];

$KUMPULAN = [
    'Maklumat keahlian'  => ['no_anggota', 'status', 'tarikh_daftar', 'tarikh_lulus', 'perujuk'],
    'Maklumat peribadi'  => ['nama', 'no_kp', 'jantina', 'negeri_lahir', 'warganegara', 'telefon', 'emel', 'alamat', 'tahun_spm', 'batch'],
    'Bank & waris'       => ['nama_bank', 'no_akaun_bank', 'waris_nama', 'waris_kp', 'waris_telefon', 'waris_hubungan'],
    'Bayaran & syer'     => ['jumlah_bayaran', 'tarikh_bayaran', 'yuran_pendaftaran', 'syer_asal', 'tarikh_bayaran_syer', 'syer_tambahan'],
];

// ---------- Muat data sedia ada ----------
$ahli = [];
$tahunan = [];
if ($id) {
    $st = $pdo->prepare('SELECT * FROM ahli WHERE id = ?');
    $st->execute([$id]);
    $ahli = $st->fetch();
    if ($ahli) {
        // Borang sunting memaparkan data sulit penuh -> perlu sahkan identiti
        if ($_SERVER['REQUEST_METHOD'] === 'GET') perlu_sah_semula(); // POST simpan dibenarkan walaupun lama menyunting
        if ($_SERVER['REQUEST_METHOD'] === 'GET') audit('BUKA_SUNTING_AHLI', 'ahli id=' . $id, $ahli['no_anggota'] ?? '');
        $ahli = ahli_penuh($ahli);
    }
    if (!$ahli) {
        flash('Rekod ahli tidak dijumpai.', 'ralat');
        header('Location: ahli.php');
        exit;
    }
    $st = $pdo->prepare('SELECT * FROM rekod_tahunan WHERE ahli_id = ? ORDER BY tahun');
    $st->execute([$id]);
    $tahunan = $st->fetchAll();
} else {
    // ahli baharu: fi masuk & syer minimum lalai supaya resit pendaftaran terus tersedia
    require_once __DIR__ . '/inc/resit.php';
    $ahli = ['no_anggota' => cadang_no_anggota(), 'status' => 'Aktif', 'warganegara' => 'Malaysia', 'tarikh_daftar' => date('Y-m-d'),
             'tarikh_bayaran' => date('Y-m-d')] + array_map(fn($n) => number_format($n, 2, '.', ''), bayaran_lalai());
}

$ralat = [];

// ---------- Simpan ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    semak_csrf($_POST['csrf'] ?? '');
    $data = [];
    foreach (MEDAN_AHLI as $k => [$label, $jenis]) {
        $v = trim((string)($_POST[$k] ?? ''));
        if ($v === '') { $data[$k] = null; continue; }
        switch ($jenis) {
            case 'ic':
                $d = preg_replace('/\D/', '', $v);
                if (strlen($d) !== 12) $ralat[$k] = "$label mesti 12 digit.";
                $data[$k] = $d ?: $v;
                break;
            case 'wang':
                $n = str_ireplace(['rm', ',', ' '], '', $v);
                if (!is_numeric($n)) $ralat[$k] = "$label mesti nombor.";
                $data[$k] = is_numeric($n) ? round((float)$n, 2) : $v;
                break;
            case 'tarikh':
                $t = DateTime::createFromFormat('!Y-m-d', $v);
                if (!$t) $ralat[$k] = "$label tidak sah.";
                $data[$k] = $v;
                break;
            case 'tahun':
                if (!preg_match('/^(19|20)\d{2}$/', $v)) $ralat[$k] = "$label mesti tahun 4 digit.";
                $data[$k] = $v;
                break;
            default:
                $data[$k] = $v;
        }
    }
    $data['status'] = $data['status'] ?: 'Aktif';
    if (empty($data['nama'])) $ralat['nama'] = 'Nama penuh wajib diisi.';
    if (!empty($data['emel']) && !filter_var($data['emel'], FILTER_VALIDATE_EMAIL)) $ralat['emel'] = 'Alamat emel tidak sah.';
    if (!empty($data['no_anggota'])) {
        $st = $pdo->prepare('SELECT id, nama FROM ahli WHERE no_anggota = ? AND id <> ?');
        $st->execute([$data['no_anggota'], $id]);
        if ($dup = $st->fetch()) $ralat['no_anggota'] = 'No Anggota ini sudah digunakan oleh ' . $dup['nama'] . '.';
    }

    // Rekod tahunan
    $rtBaru = [];
    foreach (($_POST['rt'] ?? []) as $i => $r) {
        $thn = trim((string)($r['tahun'] ?? ''));
        $nilai = [];
        foreach (array_keys(MEDAN_TAHUNAN) as $k) {
            $v = str_ireplace(['rm', ',', ' '], '', (string)($r[$k] ?? ''));
            if ($v === '') { $nilai[$k] = null; continue; }
            if (!is_numeric($v)) { $ralat["rt_$i"] = "Rekod tahunan $thn: " . MEDAN_TAHUNAN[$k] . ' mesti nombor.'; continue; }
            $nilai[$k] = round((float)$v, 2);
        }
        $kosong = !array_filter($nilai, fn($x) => $x !== null);
        if ($thn === '' && $kosong) continue; // baris tambah yang tidak diisi
        if (!preg_match('/^(19|20)\d{2}$/', $thn)) { $ralat["rt_$i"] = 'Tahun rekod tahunan mesti 4 digit.'; continue; }
        if (isset($rtBaru[$thn]) && empty($r['padam'])) { $ralat["rt_$i"] = "Tahun $thn berulang dalam rekod tahunan."; continue; }
        $rtBaru[$thn] = ['padam' => !empty($r['padam']), 'nilai' => $nilai];
    }

    if (!$ralat) {
        try {
            $pdo->beginTransaction();
            $simpan = ahli_untuk_mysql($data); // encrypt medan sulit / hantar ke peti + indeks buta
            if ($id) {
                $set = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($simpan)));
                $pdo->prepare("UPDATE ahli SET $set WHERE id = ?")->execute([...array_values($simpan), $id]);
            } else {
                $kol = implode(', ', array_map(fn($k) => "`$k`", array_keys($simpan)));
                $pdo->prepare("INSERT INTO ahli ($kol) VALUES (" . implode(',', array_fill(0, count($simpan), '?')) . ')')
                    ->execute(array_values($simpan));
                $id = (int)$pdo->lastInsertId();
            }
            ahli_ke_peti($id, $data, $data['no_anggota'] ?? null); // gagal -> rollback
            // Rekod tahunan: padam tahun yang dibuang, simpan yang lain
            $sedia = array_column($tahunan, 'tahun');
            foreach ($sedia as $t) {
                if (!isset($rtBaru[$t]) || $rtBaru[$t]['padam']) {
                    $pdo->prepare('DELETE FROM rekod_tahunan WHERE ahli_id = ? AND tahun = ?')->execute([$id, $t]);
                }
            }
            $kol = array_keys(MEDAN_TAHUNAN);
            $sql = 'INSERT INTO rekod_tahunan (ahli_id, tahun, ' . implode(', ', $kol) . ') VALUES (?, ?, '
                . implode(', ', array_fill(0, count($kol), '?')) . ') ON DUPLICATE KEY UPDATE '
                . implode(', ', array_map(fn($k) => "$k = VALUES($k)", $kol));
            $stRt = $pdo->prepare($sql);
            foreach ($rtBaru as $t => $r) {
                if (!$r['padam']) $stRt->execute([$id, $t, ...array_values($r['nilai'])]);
            }
            $pdo->commit();
            flash(($_GET['id'] ?? 0) ? 'Maklumat ahli dikemas kini.' : 'Ahli baru ditambah.');
            header('Location: ahli_lihat.php?id=' . $id);
            exit;
        } catch (Throwable $e) {
            $pdo->rollBack();
            $ralat['_'] = 'Gagal simpan: ' . $e->getMessage();
        }
    }

    // Papar semula apa yang ditaip
    $ahli = array_merge($ahli, array_map(fn($v) => $v === null ? '' : $v, $data));
    $tahunan = [];
    foreach ($_POST['rt'] ?? [] as $r) {
        if (trim((string)($r['tahun'] ?? '')) === '' && !array_filter(array_intersect_key($r, MEDAN_TAHUNAN), fn($x) => trim((string)$x) !== '')) continue;
        $tahunan[] = $r;
    }
}

// ---------- Paparan ----------
function input_medan(string $k, array $ahli, array $ralat, array $STATUS): string
{
    [$label, $jenis] = MEDAN_AHLI[$k];
    $v = $ahli[$k] ?? '';
    $wajib = $k === 'nama' ? ' required' : '';
    $cls = isset($ralat[$k]) ? ' class="salah"' : '';
    $nm = 'name="' . $k . '"' . $cls . $wajib;
    if ($k === 'status') {
        $opt = in_array($v, $STATUS, true) || $v === '' ? $STATUS : [...$STATUS, $v];
        $in = "<select $nm>" . implode('', array_map(fn($s) => '<option' . ($s === $v ? ' selected' : '') . '>' . h($s) . '</option>', $opt)) . '</select>';
    } elseif ($k === 'jantina') {
        $opt = ['', 'Lelaki', 'Perempuan'];
        if ($v !== '' && !in_array($v, $opt, true)) $opt[] = $v;
        $in = "<select $nm>" . implode('', array_map(fn($s) => '<option value="' . h($s) . '"' . ($s === $v ? ' selected' : '') . '>' . ($s === '' ? '— Pilih —' : h($s)) . '</option>', $opt)) . '</select>';
    } elseif ($k === 'alamat') {
        $in = "<textarea $nm rows=\"3\">" . h($v) . '</textarea>';
    } elseif ($jenis === 'tarikh') {
        $in = "<input type=\"date\" $nm value=\"" . h($v) . '">';
    } elseif ($jenis === 'wang') {
        $in = "<input type=\"number\" step=\"0.01\" $nm value=\"" . h($v) . '" placeholder="0.00">';
    } elseif ($jenis === 'tahun') {
        $in = "<input type=\"number\" min=\"1950\" max=\"2100\" $nm value=\"" . h($v) . '">';
    } elseif ($k === 'emel') {
        $in = "<input type=\"email\" $nm value=\"" . h($v) . '">';
    } elseif ($jenis === 'ic') {
        $in = "<input $nm value=\"" . h($v) . '" placeholder="cth. 900101145678" inputmode="numeric">';
    } else {
        $in = "<input $nm value=\"" . h($v) . '">';
    }
    $lebar = in_array($k, ['alamat', 'nama'], true) ? ' class="penuh-lebar"' : '';
    return "<label$lebar>" . h($label) . ($wajib ? ' <span class="merah">*</span>' : '') . $in
        . (isset($ralat[$k]) ? '<span class="kecil merah">' . h($ralat[$k]) . '</span>' : '') . '</label>';
}

kepala($id ? 'Edit Ahli' : 'Tambah Ahli', 'ahli');
?>
<div class="tajuk-baris">
  <div>
    <a href="<?= $id ? 'ahli_lihat.php?id=' . $id : 'ahli.php' ?>" class="kecil">‹ Kembali</a>
    <h1><?= $id ? 'Edit: ' . h($ahli['nama']) : 'Tambah Ahli Baru' ?></h1>
  </div>
</div>

<?php if ($ralat): ?>
  <div class="amaran ralat"><b>Sila betulkan:</b><ul><?php foreach ($ralat as $r): ?><li><?= h($r) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" class="borang-ahli">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">

  <?php foreach ($KUMPULAN as $tajuk => $senarai): ?>
    <section class="kad">
      <h2><?= h($tajuk) ?></h2>
      <div class="grid-borang">
        <?php foreach ($senarai as $k) echo input_medan($k, $ahli, $ralat, $STATUS); ?>
      </div>
      <?php if ($tajuk === 'Maklumat keahlian' && !$id): ?>
        <p class="kecil">No Anggota dicadangkan secara automatik berdasarkan nombor running terakhir. Boleh diubah.</p>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>

  <section class="kad">
    <h2>Rekod syer, dividen &amp; simpanan (RM)</h2>
    <div class="jadual-skrol">
      <table class="jadual jadual-input" id="jadualRt">
        <thead><tr><th>Tahun</th>
          <?php foreach (MEDAN_TAHUNAN as $label): ?><th><?= h($label) ?></th><?php endforeach; ?>
          <th>Padam</th></tr></thead>
        <tbody>
        <?php
        $baris = $tahunan;
        $baris[] = []; // baris kosong untuk tambah tahun baru
        foreach ($baris as $i => $r): ?>
          <tr>
            <td><input name="rt[<?= $i ?>][tahun]" value="<?= h($r['tahun'] ?? '') ?>" placeholder="<?= $r ? '' : 'Tahun baru' ?>" size="6" inputmode="numeric"></td>
            <?php foreach (array_keys(MEDAN_TAHUNAN) as $k): ?>
              <td><input type="number" step="0.01" name="rt[<?= $i ?>][<?= $k ?>]" value="<?= h($r[$k] ?? '') ?>"></td>
            <?php endforeach; ?>
            <td class="tengah"><?php if ($r): ?><input type="checkbox" name="rt[<?= $i ?>][padam]" value="1" <?= !empty($r['padam']) ? 'checked' : '' ?> title="Padam rekod tahun ini"><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <button type="button" class="butang kedua" id="tambahTahun">+ Tambah tahun</button>
  </section>

  <div class="tindakan tetap-bawah">
    <button class="butang"><?= $id ? 'Simpan perubahan' : 'Simpan ahli baru' ?></button>
    <a href="<?= $id ? 'ahli_lihat.php?id=' . $id : 'ahli.php' ?>">Batal</a>
  </div>
</form>

<script>
document.getElementById('tambahTahun').addEventListener('click', function () {
  var tb = document.querySelector('#jadualRt tbody');
  var akhir = tb.lastElementChild;
  var baru = akhir.cloneNode(true);
  var n = tb.children.length;
  baru.querySelectorAll('input').forEach(function (inp) {
    inp.name = inp.name.replace(/rt\[\d+\]/, 'rt[' + n + ']');
    if (inp.type === 'checkbox') inp.parentNode.innerHTML = ''; else inp.value = '';
  });
  tb.appendChild(baru);
  baru.querySelector('input').focus();
});
</script>
<?php kaki(); ?>
