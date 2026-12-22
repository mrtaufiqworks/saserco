<?php
// Peti simpanan data sulit di Google Sheets (admin): tetapan, uji sambungan, pemindahan data
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/borang.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();
perlu_sah_semula($_SERVER['REQUEST_METHOD'] === 'GET' ? TEMPOH_SAH_SEMULA : 1800);
$pdo = db();
$ralat = '';

function simpan_tetapan_peti(array $d): void
{
    $st = db()->prepare('INSERT INTO tetapan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)');
    foreach ($d as $k => $v) $st->execute([$k, $v]);
}

// Pindahkan semua data sulit (MySQL berencrypt) ke peti, sahkan, kemudian kosongkan dari MySQL
function pindah_ke_peti(PDO $pdo): string
{
    @set_time_limit(0);
    $rekod = [];   // dihantar ke peti
    $jangka = [];  // hash dijangka setiap rekod
    $tambah = function (string $id, array $sulit, ?string $label) use (&$rekod, &$jangka) {
        $sel = peti_sel($id, array_merge(array_fill_keys(PETI_MEDAN, null), $sulit));
        $rekod[] = ['id' => $id, 'medan' => (object)$sel, 'label' => (string)$label];
        $jangka[$id] = hash('sha256', implode('|', array_map(fn($k) => (string)($sel[$k] ?? ''), PETI_MEDAN)));
    };
    $kol = implode(', ', PETI_MEDAN);
    $ahli = $pdo->query("SELECT id, no_anggota, $kol FROM ahli")->fetchAll();
    foreach ($ahli as $a) $tambah('ahli:' . $a['id'], sulit_dari(ahli_dec($a)), $a['no_anggota']);
    $borang = $pdo->query('SELECT id, no_daftar, data FROM borang')->fetchAll();
    $borangData = [];
    foreach ($borang as $b) {
        $d = data_borang($b['data']);
        $borangData[$b['id']] = $d;
        $s = array_intersect_key($d, array_flip(PETI_MEDAN));
        if (array_filter($s, fn($v) => trim((string)$v) !== '')) $tambah('borang:' . $b['id'], $s, $b['no_daftar']);
    }
    // 1. Hantar
    foreach (array_chunk($rekod, 200) as $k) peti_panggil('simpan', ['rekod' => $k]);
    // 2. Sahkan setiap rekod sampai dengan tepat (hash kod berencrypt)
    foreach (array_chunk(array_keys($jangka), 1000) as $ids) {
        $h = peti_panggil('semak', ['id' => $ids])['hash'] ?? [];
        foreach ($ids as $id) {
            if (!hash_equals($jangka[$id], (string)($h[$id] ?? ''))) throw new RuntimeException("Pengesahan gagal untuk $id. Tiada data dikosongkan dari MySQL.");
        }
    }
    // 3. Ujian nyahsulit sebenar untuk beberapa rekod
    $sampel = array_slice($ahli, 0, 3);
    foreach ($sampel as $a) {
        $asal = sulit_dari(ahli_dec($a));
        $dari = peti_ambil('ahli:' . $a['id']);
        foreach ($asal as $k => $v) {
            if (trim((string)$v) !== (string)($dari[$k] ?? '')) throw new RuntimeException("Ujian baca semula gagal (ahli {$a['id']}, $k). Tiada data dikosongkan.");
        }
    }
    // 4. Kosongkan data sulit dari MySQL (indeks buta dikekalkan untuk carian)
    $pdo->beginTransaction();
    try {
        $pdo->exec('UPDATE ahli SET ' . implode(', ', array_map(fn($k) => "`$k` = NULL", PETI_MEDAN)));
        $up = $pdo->prepare('UPDATE borang SET data = ? WHERE id = ?');
        foreach ($borangData as $id => $d) {
            $d['_ada'] = array_values(array_filter(PETI_MEDAN, fn($k) => trim((string)($d[$k] ?? '')) !== ''));
            foreach (PETI_MEDAN as $k) unset($d[$k]);
            $up->execute([enc(json_encode($d, JSON_UNESCAPED_UNICODE)), $id]);
        }
        $pdo->prepare("INSERT INTO tetapan (kunci, nilai) VALUES ('peti_mod', '1') ON DUPLICATE KEY UPDATE nilai = '1'")->execute();
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return count($ahli) . ' ahli & ' . count(array_filter(array_keys($jangka), fn($i) => str_starts_with($i, 'borang:'))) . ' borang dipindahkan dan disahkan.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    semak_csrf($_POST['csrf'] ?? '');
    $t = $_POST['tindakan'] ?? '';
    if ($t === 'tetapan') {
        $url = trim((string)($_POST['peti_url'] ?? ''));
        $rahsia = trim((string)($_POST['peti_rahsia'] ?? ''));
        $semasa = peti_tetapan();
        if ($rahsia === '') $rahsia = $semasa['rahsia'];
        if (!preg_match('#^https://script\.google\.com/macros/s/[A-Za-z0-9_\-]+/exec$#', $url) && !(mod_tempatan() && str_starts_with($url, 'http://127.0.0.1:'))) {
            $ralat = 'URL mesti dalam bentuk https://script.google.com/macros/s/.../exec (URL "Web app" dari Deploy).';
        } elseif (!preg_match('/^[a-f0-9]{64,128}$/', $rahsia)) {
            $ralat = 'RAHSIA tidak sah. Salin tepat dari log pelaksanaan fungsi pasang() di Apps Script.';
        } else {
            try {
                $p = peti_panggil('ping', [], ['url' => $url, 'rahsia' => $rahsia, 'mod' => false]);
                simpan_tetapan_peti(['peti_url' => enc($url), 'peti_rahsia' => enc($rahsia)]);
                audit('PETI_TETAPAN', '', 'Sambungan disahkan');
                flash('Sambungan ke peti Google berjaya (versi ' . ($p['versi'] ?? '?') . ', ' . (int)($p['rekod'] ?? 0) . ' rekod). Tetapan disimpan.');
                header('Location: peti_google.php');
                exit;
            } catch (Throwable $e) {
                $ralat = 'Sambungan gagal, tetapan TIDAK disimpan: ' . $e->getMessage();
            }
        }
    } elseif ($t === 'pindah') {
        $sandaran = $pdo->query("SELECT MAX(masa) FROM audit_log WHERE tindakan = 'SANDARAN'")->fetchColumn();
        if (!peti_dikonfigur()) $ralat = 'Tetapkan sambungan peti dahulu.';
        elseif (peti_aktif()) $ralat = 'Data sudah dipindahkan.';
        elseif (!$sandaran || strtotime($sandaran) < time() - 86400) $ralat = 'Demi keselamatan, buat SANDARAN dahulu (dalam 24 jam terakhir) sebelum memindahkan data.';
        elseif (($_POST['sahkan_teks'] ?? '') !== 'PINDAH') $ralat = 'Taip PINDAH untuk mengesahkan.';
        else {
            try {
                $m = pindah_ke_peti($pdo);
                audit('PETI_PINDAH', '', $m);
                maklum_admin('Data sulit dipindahkan ke peti Google', $m . "\nData sulit kini disimpan berencrypt di Google Sheets; MySQL hanya menyimpan indeks carian.\nDilaksanakan oleh " . $_SESSION['nama_pengguna'] . '.');
                flash('✅ ' . $m . ' Data sulit kini hanya disimpan dalam peti Google.');
                header('Location: peti_google.php');
                exit;
            } catch (Throwable $e) {
                audit('PETI_PINDAH', '', 'GAGAL: ' . mb_substr($e->getMessage(), 0, 200));
                $ralat = 'Pemindahan GAGAL — tiada data dikosongkan dari MySQL. ' . $e->getMessage();
            }
        }
    } elseif ($t === 'uji') {
        try {
            $p = peti_panggil('ping');
            audit('PETI_UJI', '', 'OK');
            flash('Peti berfungsi: versi ' . ($p['versi'] ?? '?') . ', ' . (int)$p['rekod'] . ' rekod' . (!empty($p['kunci']) ? ' — ⚠️ SUIS KECEMASAN KUNCI AKTIF (bacaan disekat)' : '') . '.');
        } catch (Throwable $e) {
            audit('PETI_UJI', '', 'GAGAL');
            flash('Peti tidak dapat dihubungi: ' . $e->getMessage(), 'ralat');
        }
        header('Location: peti_google.php');
        exit;
    }
}

$T = peti_tetapan();
$bilAhli = (int)$pdo->query('SELECT COUNT(*) FROM ahli')->fetchColumn();
$sandaran = $pdo->query("SELECT MAX(masa) FROM audit_log WHERE tindakan = 'SANDARAN'")->fetchColumn();
$tok = h(csrf_token());
kepala('Peti Google', 'peti');
?>
<div class="tajuk-baris"><h1>Peti simpanan Google Sheets</h1></div>
<?= papar_flash() ?>
<?php if ($ralat): ?><div class="amaran ralat"><?= h($ralat) ?></div><?php endif; ?>

<section class="kad">
  <h2>Status</h2>
  <table class="jadual">
    <tr><td style="width:2em"><?= peti_dikonfigur() ? '✅' : '⚪' ?></td><td><b>Sambungan peti</b></td><td class="kecil"><?= peti_dikonfigur() ? 'Dikonfigurasi' : 'Belum ditetapkan' ?></td></tr>
    <tr><td><?= peti_aktif() ? '✅' : '⚪' ?></td><td><b>Lokasi data sulit</b></td><td class="kecil"><?= peti_aktif() ? 'Google Sheets (berencrypt) — MySQL hanya simpan indeks carian' : 'MySQL (berencrypt) — belum dipindahkan' ?></td></tr>
    <tr><td><?= $sandaran && strtotime($sandaran) > time() - 86400 ? '✅' : '⚪' ?></td><td><b>Sandaran 24 jam terakhir</b></td><td class="kecil"><?= $sandaran ? h(date('d/m/Y h:i A', strtotime($sandaran))) : 'Belum pernah' ?></td></tr>
  </table>
  <?php if (peti_dikonfigur()): ?>
    <form method="post" style="margin-top:10px"><input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="tindakan" value="uji"><button class="butang kedua">Uji sambungan</button></form>
  <?php endif; ?>
</section>

<section class="kad">
  <h2>Bagaimana ia melindungi data</h2>
  <ul class="kecil">
    <li>No KP, telefon, emel, alamat, akaun bank &amp; waris <b>diencrypt di SASERCO</b> sebelum dihantar. Google hanya menyimpan kod rawak; kunci kekal di pelayan anda.</li>
    <li>Setiap nilai <b>terikat kepada rekod &amp; lajurnya</b> — jika ditukar atau dipindah dalam Sheets, SASERCO mengesannya.</li>
    <li>Peti <b>tiada fungsi "ambil semua"</b>: hanya satu rekod setiap permintaan, dengan had sejam dan emel amaran kepada pemilik.</li>
    <li>Pemilik boleh menekan <b>suis kecemasan</b> (Script Property <code>KUNCI = 1</code>) untuk menyekat semua bacaan serta-merta.</li>
    <li>Setiap akses direkod dalam helaian <b>Log</b> di Google — di luar capaian sesiapa yang menceroboh pelayan.</li>
  </ul>
</section>

<section class="kad">
  <h2>1. Sambungan</h2>
  <p class="kecil">Ikut <b>PANDUAN-PETI-GOOGLE.txt</b> untuk memasang skrip, kemudian tampal URL Web app dan RAHSIA di sini.</p>
  <form method="post" class="grid-borang" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="tindakan" value="tetapan">
    <label class="penuh-lebar">URL Web app<input name="peti_url" value="<?= h($T['url']) ?>" placeholder="https://script.google.com/macros/s/…/exec" required></label>
    <label class="penuh-lebar">RAHSIA<input type="password" name="peti_rahsia" placeholder="<?= $T['rahsia'] !== '' ? '•••••••• (biar kosong jika tidak ubah)' : 'dari log fungsi pasang()' ?>" autocomplete="off"></label>
    <div class="penuh-lebar"><button class="butang">Uji &amp; simpan</button></div>
  </form>
</section>

<?php if (peti_dikonfigur() && !peti_aktif()): ?>
<section class="kad">
  <h2>2. Pindahkan data sulit ke peti</h2>
  <p>Data sulit bagi <b><?= $bilAhli ?></b> ahli dan semua borang akan dihantar ke Google Sheets, <b>disahkan satu per satu</b>, dan barulah dikosongkan dari MySQL. Jika apa-apa langkah gagal, tiada data dikosongkan.</p>
  <ul class="kecil">
    <li>Wajib ada <b>sandaran dalam 24 jam terakhir</b> (menu Sandaran).</li>
    <li>Selepas pemindahan, senarai ahli tidak lagi memaparkan No KP &amp; telefon; profil, resit &amp; borang memuat data sulit dari peti (±1–2 saat).</li>
    <li>Carian tepat No KP / telefon / emel tetap berfungsi (indeks buta).</li>
  </ul>
  <form method="post" class="grid-borang" onsubmit="return confirm('Pindahkan semua data sulit ke peti Google sekarang?');">
    <input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="tindakan" value="pindah">
    <label>Taip <b>PINDAH</b> untuk sahkan<input name="sahkan_teks" required autocomplete="off"></label>
    <div class="penuh-lebar"><button class="butang">Pindahkan sekarang</button></div>
  </form>
</section>
<?php endif; ?>
<?php kaki();
