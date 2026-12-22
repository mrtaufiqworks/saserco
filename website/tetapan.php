<?php
// Tetapan surat rasmi: maklumat koperasi, penandatangan lalai, kop surat & tandatangan
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/notis.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();

$ralat = [];
// ---- Tetapan emel notifikasi (SMTP) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['tindakan'] ?? '', ['smtp', 'uji_smtp'], true)) {
    semak_csrf($_POST['csrf'] ?? '');
    if ($_POST['tindakan'] === 'smtp') {
        $host = trim((string)($_POST['smtp_host'] ?? ''));
        $dari = trim((string)($_POST['smtp_dari'] ?? ''));
        $port = (int)($_POST['smtp_port'] ?? 465);
        $aman = in_array($_POST['smtp_aman'] ?? '', ['ssl', 'tls', 'tempatan'], true) ? $_POST['smtp_aman'] : 'ssl';
        if ($host !== '' && !preg_match('/^[a-z0-9.\-]+$/i', $host)) $ralat[] = 'Pelayan SMTP tidak sah.';
        elseif ($dari !== '' && !filter_var($dari, FILTER_VALIDATE_EMAIL)) $ralat[] = 'Emel pengirim tidak sah.';
        elseif ($port < 1 || $port > 65535) $ralat[] = 'Port tidak sah.';
        elseif ($aman === 'tempatan' && !in_array(strtolower($host), ['localhost', '127.0.0.1'], true)) $ralat[] = 'Pilihan "Pelayan sama (localhost)" mesti guna pelayan SMTP localhost.';
        else {
            $d = ['smtp_host' => $host, 'smtp_port' => (string)$port, 'smtp_aman' => $aman, 'smtp_dari' => $dari,
                  'smtp_pengguna' => trim((string)($_POST['smtp_pengguna'] ?? '')),
                  'smtp_nama' => mb_substr(preg_replace('/[\r\n]+/', ' ', trim((string)($_POST['smtp_nama'] ?? 'SASERCO'))), 0, 60)];
            if ((string)($_POST['smtp_kata'] ?? '') !== '') $d['smtp_kata'] = enc((string)$_POST['smtp_kata']);
            $st = db()->prepare('INSERT INTO tetapan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)');
            foreach ($d as $k => $v) $st->execute([$k, $v]);
            flash('Tetapan emel disimpan.');
            header('Location: tetapan.php#emel');
            exit;
        }
    } else {
        $ke = (string)dec(db()->query('SELECT emel FROM pengguna WHERE id = ' . (int)$_SESSION['user_id'])->fetchColumn() ?: '');
        $e = $ke === '' ? 'Tetapkan emel anda dahulu di halaman Akaun saya.' : hantar_emel($ke, '[' . NAMA_SISTEM . '] Emel ujian', bungkus_notis('Ini emel ujian. Notifikasi keselamatan SASERCO berfungsi dengan baik.'));
        audit('SMTP_UJI', '', $e ? 'Gagal' : 'Berjaya');
        flash($e ? 'Emel ujian GAGAL: ' . $e : "Emel ujian dihantar ke $ke. Semak peti masuk (dan folder spam).", $e ? 'ralat' : 'berjaya');
        header('Location: tetapan.php#emel');
        exit;
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$ralat) {
    semak_csrf($_POST['csrf'] ?? '');
    $data = [];
    foreach (['nama_koperasi', 'singkatan', 'no_pendaftaran', 'no_pendaftaran_ssm', 'alamat_koperasi', 'kod_rujukan', 'pnt_nama', 'pnt_no_anggota', 'pnt_jawatan', 'sapaan', 'ayat_kehadiran', 'sk', 'warna_jalur',
              'alamat_resit', 'emel_koperasi', 'laman_web', 'fi_masuk', 'syer_minimum', 'nota_resit'] as $k) {
        $data[$k] = trim((string)($_POST[$k] ?? ''));
    }
    if (!preg_match('/^#[0-9a-f]{6}$/i', $data['warna_jalur'])) $data['warna_jalur'] = TETAPAN_LALAI['warna_jalur'];
    foreach (['fi_masuk', 'syer_minimum'] as $k) {
        $n = str_ireplace(['rm', ',', ' '], '', $data[$k]);
        if (!is_numeric($n) || (float)$n < 0) $ralat[] = ($k === 'fi_masuk' ? 'Fi masuk' : 'Syer minimum') . ' mesti nombor.';
        else $data[$k] = number_format((float)$n, 2, '.', '');
    }

    // Tandatangan yang telah diproses di pelayar (latar dibuang) - PNG base64
    $ttData = (string)($_POST['tandatangan_data'] ?? '');
    if ($ttData !== '' && empty($_POST['buang_tandatangan'])) {
        if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $ttData, $mm)) {
            $ralat[] = 'Data tandatangan tidak sah.';
        } else {
            $bin = base64_decode($mm[1], true);
            $info = $bin !== false ? @getimagesizefromstring($bin) : false;
            if (!$info || $info[2] !== IMAGETYPE_PNG || strlen($bin) > 4 * 1024 * 1024) {
                $ralat[] = 'Imej tandatangan tidak sah atau terlalu besar.';
            } else {
                if (!is_dir(__DIR__ . '/simpanan/surat')) mkdir(__DIR__ . '/simpanan/surat', 0775, true);
                $dest = 'simpanan/surat/tandatangan_' . date('YmdHis') . '.png';
                // tandatangan disimpan berencrypt
                $sem = __DIR__ . '/' . $dest . '.tmp';
                if (file_put_contents($sem, $bin) === false) $ralat[] = 'Tidak dapat simpan tandatangan.';
                else {
                    encrypt_fail($sem, __DIR__ . '/' . $dest);
                    @unlink($sem);
                    $data['tandatangan'] = $dest;
                }
            }
        }
    }

    // Muat naik kop surat (PNG/JPG, maks 2MB)
    foreach (['kop_surat' => 'kop'] as $k => $nama) {
        $f = $_FILES[$k] ?? null;
        if (!empty($_POST["buang_$k"])) { $data[$k] = ''; continue; }
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) continue;
        if ($f['error'] !== UPLOAD_ERR_OK) { $ralat[] = "Muat naik $nama gagal."; continue; }
        if ($f['size'] > 2 * 1024 * 1024) { $ralat[] = "Fail $nama melebihi 2MB."; continue; }
        $info = @getimagesize($f['tmp_name']);
        $ext = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg'][$info[2] ?? 0] ?? null;
        if (!$ext) { $ralat[] = "Fail $nama mesti imej PNG atau JPG."; continue; }
        $dest = "assets/surat/{$nama}_" . date('YmdHis') . ".$ext";
        if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/' . $dest)) { $ralat[] = "Tidak dapat simpan fail $nama."; continue; }
        $data[$k] = $dest;
    }
    if (!empty($_POST['buang_tandatangan'])) $data['tandatangan'] = '';
    if (!$ralat) {
        simpan_tetapan($data);
        flash('Tetapan disimpan.');
        header('Location: tetapan.php');
        exit;
    }
}
$T = tetapan();
$v = fn($k) => h($T[$k] ?? '');

kepala('Tetapan', 'tetapan');
?>
<h1>Tetapan Surat</h1>
<p class="kecil">Maklumat ini digunakan sebagai nilai lalai bagi setiap notis panggilan baru. Notis yang sudah disimpan tidak terjejas, kecuali kop surat, tandatangan dan nama koperasi.</p>
<?= papar_flash() ?>
<?php if ($ralat): ?><div class="amaran ralat"><ul><?php foreach ($ralat as $r): ?><li><?= h($r) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<form method="post" enctype="multipart/form-data">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <section class="kad">
    <h2>Koperasi</h2>
    <div class="grid-borang">
      <label class="penuh-lebar">Nama penuh koperasi<input name="nama_koperasi" value="<?= $v('nama_koperasi') ?>"></label>
      <label>Singkatan<input name="singkatan" value="<?= $v('singkatan') ?>"></label>
      <label>No pendaftaran (SKM)<input name="no_pendaftaran" value="<?= $v('no_pendaftaran') ?>"></label>
      <label>No pendaftaran 12 digit<input name="no_pendaftaran_ssm" value="<?= $v('no_pendaftaran_ssm') ?>"><span class="kecil">dipaparkan dalam tajuk minit</span></label>
      <label class="penuh-lebar">Alamat koperasi<textarea name="alamat_koperasi" rows="2"><?= $v('alamat_koperasi') ?></textarea><span class="kecil">dipaparkan di kaki halaman pertama minit</span></label>
      <label>Kod rujukan surat<input name="kod_rujukan" value="<?= $v('kod_rujukan') ?>"><span class="kecil">cth. KOPERASI/admin → KOPERASI/admin/ALK(9)</span></label>
      <label>Warna jalur kop<input type="color" name="warna_jalur" value="<?= $v('warna_jalur') ?>"></label>
    </div>
  </section>

  <section class="kad">
    <h2>Kop surat &amp; tandatangan</h2>
    <div class="grid-2">
      <div>
        <p class="kecil">Kop surat semasa</p>
        <div class="pratonton-imej"><?php if ($T['kop_surat']): ?><img src="<?= $v('kop_surat') ?>" alt="Kop surat"><?php else: ?><span class="kecil">Tiada</span><?php endif; ?></div>
        <label>Tukar kop surat (PNG/JPG)<input type="file" name="kop_surat" accept="image/png,image/jpeg"></label>
        <?php if ($T['kop_surat']): ?><label class="radio"><input type="checkbox" name="buang_kop_surat" value="1"> Buang kop surat</label><?php endif; ?>
      </div>
      <div>
        <p class="kecil">Tandatangan digital semasa</p>
        <div class="pratonton-imej papan-telus"><?php if (url_tandatangan()): ?><img src="<?= h(url_tandatangan()) ?>" alt="Tandatangan" style="max-height:110px"><?php else: ?><span class="kecil">Tiada</span><?php endif; ?></div>
        <label>Muat naik tandatangan baharu (gambar / imbasan)
          <input type="file" id="ttFail" accept="image/png,image/jpeg,image/webp"></label>
        <p class="kecil">Tip: tandatangan atas kertas putih, ambil gambar dalam cahaya terang. Latar akan dibuang secara automatik.</p>
        <div id="ttKawalan" class="tt-kawalan" hidden>
          <div class="pratonton-imej papan-telus"><canvas id="ttKanvas"></canvas></div>
          <label class="radio"><input type="checkbox" id="ttBuang" checked> Buang latar automatik</label>
          <label>Kepekaan buang latar: <b id="ttKepekaanNilai">40</b>
            <input type="range" id="ttKepekaan" min="5" max="140" value="40"></label>
          <label>Warna dakwat
            <select id="ttDakwat"><option value="asal">Asal</option><option value="hitam">Hitam</option><option value="biru">Biru</option></select></label>
          <button type="button" class="pautan-bahaya" id="ttBatal">Batal tandatangan baharu</button>
        </div>
        <p class="kecil" id="ttMesej"></p>
        <input type="hidden" name="tandatangan_data" id="ttData">
        <?php if ($T['tandatangan']): ?><label class="radio"><input type="checkbox" name="buang_tandatangan" value="1"> Buang tandatangan</label><?php endif; ?>
      </div>
    </div>
  </section>

  <section class="kad">
    <h2>Nilai lalai notis panggilan</h2>
    <div class="grid-borang">
      <label>Nama penandatangan<input name="pnt_nama" value="<?= $v('pnt_nama') ?>"></label>
      <label>No anggota penandatangan<input name="pnt_no_anggota" value="<?= $v('pnt_no_anggota') ?>"></label>
      <label>Jawatan<input name="pnt_jawatan" value="<?= $v('pnt_jawatan') ?>"></label>
      <label>Sapaan<input name="sapaan" value="<?= $v('sapaan') ?>"></label>
      <label class="penuh-lebar">Ayat kehadiran <span class="kecil">(guna **teks** untuk huruf tebal)</span><textarea name="ayat_kehadiran" rows="2"><?= $v('ayat_kehadiran') ?></textarea></label>
      <label class="penuh-lebar">s.k (satu baris setiap penerima)<textarea name="sk" rows="2"><?= $v('sk') ?></textarea></label>
    </div>
  </section>
  <section class="kad">
    <h2>Resit pendaftaran anggota</h2>
    <div class="grid-borang">
      <label>Fi masuk lalai (RM)<input name="fi_masuk" value="<?= $v('fi_masuk') ?>" inputmode="decimal"></label>
      <label>Syer minimum lalai (RM)<input name="syer_minimum" value="<?= $v('syer_minimum') ?>" inputmode="decimal"></label>
      <label class="penuh-lebar">Alamat pada resit<textarea name="alamat_resit" rows="3"><?= $v('alamat_resit') ?></textarea></label>
      <label>Emel koperasi<input name="emel_koperasi" value="<?= $v('emel_koperasi') ?>"></label>
      <label>Laman web<input name="laman_web" value="<?= $v('laman_web') ?>"></label>
      <label class="penuh-lebar">Nota kaki resit<input name="nota_resit" value="<?= $v('nota_resit') ?>"></label>
    </div>
    <p class="kecil">Fi masuk &amp; syer minimum diisi secara automatik untuk ahli baharu (dari Borang Masuk atau Tambah Ahli).</p>
  </section>
  <div class="tindakan"><button class="butang">Simpan tetapan</button></div>
</form>
<?php
$pdoS = db();
$jumAhli = (int)$pdoS->query('SELECT COUNT(*) FROM ahli')->fetchColumn();
$belumEnc = 0;
foreach ($pdoS->query("SELECT no_kp, telefon FROM ahli WHERE (no_kp IS NOT NULL AND no_kp <> '' AND no_kp NOT LIKE 'enc:v1:%') OR (telefon IS NOT NULL AND telefon <> '' AND telefon NOT LIKE 'enc:v1:%')") as $_) $belumEnc++;
$rahsiaDiLuar = !str_starts_with(realpath(FAIL_RAHSIA) ?: '', realpath(__DIR__) . DIRECTORY_SEPARATOR);
$semakan = [
    ['Data peribadi ahli diencrypt (AES-256-GCM)', $belumEnc === 0, $belumEnc === 0 ? "$jumAhli rekod dilindungi" : "$belumEnc rekod belum diencrypt"],
    ['Fail kunci di luar folder web', $rahsiaDiLuar, $rahsiaDiLuar ? 'Kunci tidak boleh dicapai dari internet' : 'Pindahkan saserco-rahsia.php keluar dari folder sistem'],
    ['Sambungan HTTPS', guna_https() || mod_tempatan(), guna_https() ? 'Aktif' : (mod_tempatan() ? 'Tidak perlu (komputer sendiri)' : 'Belum aktif — hidupkan SSL di cPanel')],
    ['install.php dibuang', !is_file(__DIR__ . '/install.php') || mod_tempatan(), is_file(__DIR__ . '/install.php') ? (mod_tempatan() ? 'Masih ada (OK di komputer sendiri; padam di server)' : 'Padam install.php dari server') : 'Sudah dibuang'],
    ['Had cubaan log masuk', true, '5 cubaan / pengguna, 8 / IP, kunci 15 minit'],
    ['2FA untuk semua pengguna', ($tiada2fa = (int)$pdoS->query('SELECT COUNT(*) FROM pengguna WHERE aktif = 1 AND totp_aktif = 0')->fetchColumn()) === 0, $tiada2fa ? "$tiada2fa pengguna belum daftar (akan diwajibkan semasa log masuk)" : 'Semua pengguna aktif menggunakan Authenticator'],
    ['Emel notifikasi', smtp_sedia(), smtp_sedia() ? 'Dikonfigurasi' : 'Belum ditetapkan — isi bahagian Emel di bawah'],
    ['Cloudflare Turnstile', turnstile_aktif() || mod_tempatan(), turnstile_aktif() ? 'Aktif pada halaman log masuk' : (mod_tempatan() ? 'Tidak perlu (komputer sendiri)' : 'Belum ditetapkan dalam saserco-rahsia.php')],
    ['Hanya trafik Cloudflare', HANYA_CLOUDFLARE || mod_tempatan(), HANYA_CLOUDFLARE ? 'Aktif — akses terus ke pelayan ditolak' . (strlen(CLOUDFLARE_TANDA) >= 24 ? ' (tanda rahsia)' : ' (semakan IP)') : (mod_tempatan() ? 'Tidak perlu (komputer sendiri)' : 'Belum diaktifkan')],
    ['Data sulit di peti Google Sheets', peti_aktif(), peti_aktif() ? 'Aktif — MySQL tidak menyimpan data sulit' : 'Belum — data sulit masih dalam MySQL (berencrypt)'],
    ['Sandaran terkini', ($sb = $pdoS->query("SELECT MAX(masa) FROM audit_log WHERE tindakan = 'SANDARAN'")->fetchColumn()) && strtotime($sb) > time() - 35 * 86400, $sb ? 'Terakhir ' . date('d/m/Y', strtotime($sb)) : 'Belum pernah — buat di menu Sandaran'],
];
?>
<section class="kad">
  <h2>Status keselamatan</h2>
  <table class="jadual">
    <?php foreach ($semakan as [$tajuk, $ok, $ket]): ?>
      <tr><td style="width:2em"><?= $ok ? '✅' : '⚠️' ?></td><td><b><?= h($tajuk) ?></b></td><td class="kecil"><?= h($ket) ?></td></tr>
    <?php endforeach; ?>
  </table>
  <p class="kecil">Kunci encryption disimpan dalam <code><?= h(mod_tempatan() ? FAIL_RAHSIA : basename(FAIL_RAHSIA)) ?></code>. Simpan salinan sandaran di tempat selamat — tanpa fail ini, data peribadi tidak boleh dibaca semula.</p>
</section>
<?php $S = tetapan_smtp(); ?>
<section class="kad" id="emel">
  <h2>Emel notifikasi keselamatan (SMTP)</h2>
  <p class="kecil">Digunakan untuk amaran log masuk peranti baharu, akaun dikunci, 2FA diset semula dan sandaran. Untuk emel Namecheap (Private Email): pelayan <code>mail.privateemail.com</code>, port <code>465</code>, SSL. Kata laluan disimpan berencrypt.</p>
  <form method="post" class="grid-borang" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="tindakan" value="smtp">
    <label>Pelayan SMTP<input name="smtp_host" value="<?= h($S['host']) ?>" placeholder="mail.privateemail.com"></label>
    <label>Port<input name="smtp_port" value="<?= h($S['port']) ?>" inputmode="numeric"></label>
    <label>Keselamatan<select name="smtp_aman"><option value="ssl" <?= $S['aman'] === 'ssl' ? 'selected' : '' ?>>SSL (port 465)</option><option value="tls" <?= $S['aman'] === 'tls' ? 'selected' : '' ?>>STARTTLS (port 587)</option><option value="tempatan" <?= $S['aman'] === 'tempatan' ? 'selected' : '' ?>>Pelayan sama (localhost, port 587/25)</option></select></label>
    <label>Nama pengguna SMTP<input name="smtp_pengguna" value="<?= h($S['user']) ?>" autocomplete="off"></label>
    <label>Kata laluan SMTP<input type="password" name="smtp_kata" placeholder="<?= $S['kata'] !== '' ? '•••••••• (biar kosong jika tidak ubah)' : '' ?>" autocomplete="new-password"></label>
    <label>Emel pengirim<input type="email" name="smtp_dari" value="<?= h($S['dari']) ?>" placeholder="notifikasi@domain-anda"></label>
    <label>Nama pengirim<input name="smtp_nama" value="<?= h($S['nama']) ?>"></label>
    <div class="penuh-lebar butang-butang"><button class="butang">Simpan tetapan emel</button></div>
  </form>
  <form method="post" style="margin-top:8px"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="tindakan" value="uji_smtp"><button class="butang kedua" <?= smtp_sedia() ? '' : 'disabled' ?>>Hantar emel ujian kepada saya</button></form>
</section>
<script src="assets/tandatangan.js"></script>
<?php kaki(); ?>
