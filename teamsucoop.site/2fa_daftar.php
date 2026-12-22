<?php
// Pendaftaran 2FA (wajib untuk setiap pengguna pada log masuk pertama)
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/auth_ui.php';
$u = pengguna_separa();
$pdo = db();
$s = &$_SESSION['separa'];
$mesej = '';

// Langkah 3: kod pemulihan sudah dipaparkan -> teruskan masuk
if (!empty($s['kod_papar']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['teruskan'])) {
    if (semak_csrf_senyap() && !empty($_POST['sudah_simpan'])) {
        selesai_log_masuk($u);
        header('Location: ' . (!empty($_SESSION['perlu_tukar_kl']) ? 'akaun.php?wajib=1' : 'dashboard.php'));
        exit;
    }
    $mesej = 'Sila tandakan bahawa anda sudah menyimpan kod pemulihan.';
}

if ((int)$u['totp_aktif'] && empty($s['kod_papar'])) {
    header('Location: 2fa.php');
    exit;
}

if (empty($s['kod_papar'])) {
    if (empty($s['totp_baru'])) $s['totp_baru'] = totp_rahsia_baru();
    if (terkunci_2fa($u)) {
        $_SESSION = ['mesej_login' => 'Terlalu banyak kod salah. Akaun dikunci 15 minit.'];
        header('Location: login.php');
        exit;
    }
    // Langkah 2: sahkan kod pertama dari aplikasi
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kod'])) {
        if (!semak_csrf_senyap()) {
            $mesej = 'Sesi borang tamat. Sila cuba semula.';
        } elseif (($l = totp_semak($s['totp_baru'], (string)$_POST['kod'])) !== null) {
            $kod = jana_kod_pemulihan();
            $pdo->prepare('UPDATE pengguna SET totp_rahsia = ?, totp_aktif = 1, totp_langkah_akhir = ?, kod_pemulihan = ? WHERE id = ?')
                ->execute([enc($s['totp_baru']), $l, enc(json_encode(array_map('hash_kod_pemulihan', $kod))), $u['id']]);
            audit('2FA_DIAKTIFKAN', $u['nama_pengguna'], '', $u);
            maklum_pengguna((int)$u['id'], 'Pengesahan dua langkah diaktifkan',
                "Aplikasi Authenticator telah didaftarkan untuk akaun SASERCO anda.\n\nJika bukan anda, maklumkan admin SEGERA.");
            unset($s['totp_baru']);
            $s['kod_papar'] = $kod;
            $s['masa'] = time();
        } else {
            $mesej = gagal_2fa($u, 'Pendaftaran 2FA');
        }
    }
}

kepala_auth('Daftar pengesahan dua langkah');
if (!empty($s['kod_papar'])): ?>
  <h2 class="tajuk-auth">Simpan kod pemulihan anda</h2>
  <p class="kecil">Jika telefon hilang, gunakan salah satu kod di bawah untuk log masuk. <b>Setiap kod sekali guna sahaja.</b> Kod ini <b>tidak akan dipaparkan lagi</b> — cetak atau tulis dan simpan di tempat selamat (bukan dalam telefon yang sama).</p>
  <?php if ($mesej): ?><div class="amaran ralat"><?= h($mesej) ?></div><?php endif; ?>
  <div class="kod-pemulihan"><?php foreach ($s['kod_papar'] as $k): ?><code><?= h($k) ?></code><?php endforeach; ?></div>
  <p><button type="button" class="butang sekunder" onclick="window.print()">Cetak kod</button></p>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <label class="radio"><input type="checkbox" name="sudah_simpan" value="1" required> Saya sudah menyimpan kod pemulihan ini dengan selamat</label>
    <button class="butang penuh" name="teruskan" value="1">Teruskan ke sistem</button>
  </form>
<?php else: ?>
  <h2 class="tajuk-auth">Aktifkan pengesahan dua langkah</h2>
  <p class="kecil">Demi keselamatan data ahli, setiap akaun <b>wajib</b> menggunakan aplikasi Authenticator.</p>
  <ol class="langkah-2fa kecil">
    <li>Pasang <b>Google Authenticator</b> atau <b>Microsoft Authenticator</b> di telefon (Play Store / App Store).</li>
    <li>Dalam aplikasi, tekan <b>+</b> → <b>Imbas kod QR</b>, dan imbas kod di bawah.</li>
    <li>Masukkan kod 6 digit yang muncul.</li>
  </ol>
  <div class="qr-2fa" id="qr" data-uri="<?= h(totp_uri($s['totp_baru'], $u['nama_pengguna'])) ?>"></div>
  <details class="kecil"><summary>Tidak boleh imbas? Masukkan kunci secara manual</summary>
    <p>Akaun: <b><?= h(NAMA_SISTEM . ' (' . $u['nama_pengguna'] . ')') ?></b><br>Kunci: <code class="kunci-manual"><?= h(trim(chunk_split($s['totp_baru'], 4, ' '))) ?></code><br>Jenis: berasaskan masa</p>
  </details>
  <?php if ($mesej): ?><div class="amaran ralat"><?= h($mesej) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <label>Kod 6 digit dari aplikasi<input name="kod" class="input-kod" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required placeholder="000000"></label>
    <button class="butang penuh">Sahkan &amp; aktifkan</button>
  </form>
  <p class="kecil"><a href="logout.php">Batal</a></p>
  <script src="assets/qrcode.js"></script>
  <script>
  (function () {
    var el = document.getElementById('qr'), q = qrcode(0, 'M');
    q.addData(el.getAttribute('data-uri')); q.make();
    el.innerHTML = q.createSvgTag({ cellSize: 5, margin: 3, scalable: true });
  })();
  </script>
<?php endif;
kaki_auth();
