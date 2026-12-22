<?php
// Langkah 2 log masuk: kod dari aplikasi Authenticator (atau kod pemulihan)
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/auth_ui.php';
$u = pengguna_separa();
if (!(int)$u['totp_aktif']) {
    header('Location: 2fa_daftar.php');
    exit;
}
$mesej = '';
if (terkunci_2fa($u)) {
    $_SESSION = ['mesej_login' => 'Terlalu banyak kod salah. Akaun dikunci 15 minit.'];
    header('Location: login.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!semak_csrf_senyap()) {
        $mesej = 'Sesi borang tamat. Sila cuba semula.';
    } else {
        $jenis = sahkan_kod_2fa($u, (string)($_POST['kod'] ?? ''));
        if ($jenis) {
            db()->prepare('DELETE FROM cubaan_log_masuk WHERE nama_pengguna = ?')->execute(['2fa:' . $u['id']]);
            selesai_log_masuk($u);
            header('Location: ' . (!empty($_SESSION['perlu_tukar_kl']) ? 'akaun.php?wajib=1' : 'dashboard.php'));
            exit;
        }
        $mesej = gagal_2fa($u, 'Kod log masuk');
    }
}
kepala_auth('Pengesahan dua langkah');
?>
  <h2 class="tajuk-auth">Pengesahan dua langkah</h2>
  <p class="kecil">Buka aplikasi <b>Authenticator</b> di telefon anda dan masukkan kod 6 digit untuk <b><?= h(NAMA_SISTEM) ?> (<?= h($u['nama_pengguna']) ?>)</b>.</p>
  <?php if ($mesej): ?><div class="amaran ralat"><?= h($mesej) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <label>Kod pengesahan<input name="kod" class="input-kod" inputmode="numeric" autocomplete="one-time-code" maxlength="9" required autofocus placeholder="000000"></label>
    <button class="butang penuh">Sahkan</button>
  </form>
  <details class="kecil"><summary>Telefon hilang?</summary>
    <p>Masukkan salah satu <b>kod pemulihan</b> (format XXXX-XXXX) dalam ruangan yang sama. Setiap kod hanya boleh digunakan sekali. Jika tiada kod pemulihan, minta admin set semula 2FA anda.</p>
  </details>
  <p class="kecil"><a href="logout.php">Batal</a></p>
<?php kaki_auth();
