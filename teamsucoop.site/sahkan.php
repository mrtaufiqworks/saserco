<?php
// Sahkan semula identiti (kata laluan + kod 2FA) sebelum tindakan sensitif
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/auth_ui.php';
perlu_login();
$kembali = pautan_dalaman((string)($_GET['kembali'] ?? $_POST['kembali'] ?? 'dashboard.php'));
$st = db()->prepare('SELECT * FROM pengguna WHERE id = ?');
$st->execute([(int)$_SESSION['user_id']]);
$u = $st->fetch();
$mesej = '';
if (terkunci_2fa($u)) {
    audit('LOG_KELUAR', '', 'Dikunci semasa sahkan semula');
    tamatkan_sesi('Terlalu banyak cubaan salah. Akaun dikunci 15 minit.');
    header('Location: login.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    semak_csrf($_POST['csrf'] ?? '');
    $okKl = password_verify((string)($_POST['kata_laluan'] ?? ''), $u['kata_laluan']);
    $okKod = $okKl && sahkan_kod_2fa($u, (string)($_POST['kod'] ?? ''), false) !== null;
    if ($okKl && $okKod) {
        $_SESSION['sah_semula'] = time();
        db()->prepare('DELETE FROM cubaan_log_masuk WHERE nama_pengguna = ?')->execute(['2fa:' . $u['id']]);
        audit('SAH_SEMULA', $kembali);
        header('Location: ' . $kembali);
        exit;
    }
    $mesej = gagal_2fa($u, 'Sahkan semula');
    $mesej = 'Kata laluan atau kod pengesahan salah.';
}
kepala_auth('Sahkan identiti');
?>
  <h2 class="tajuk-auth">Sahkan identiti anda</h2>
  <p class="kecil">Tindakan ini melibatkan data sulit. Sila masukkan semula kata laluan dan kod dari aplikasi Authenticator.</p>
  <?php if ($mesej): ?><div class="amaran ralat"><?= h($mesej) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="kembali" value="<?= h($kembali) ?>">
    <label>Kata laluan<input type="password" name="kata_laluan" required autofocus autocomplete="current-password"></label>
    <label>Kod 6 digit Authenticator<input name="kod" class="input-kod" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required placeholder="000000"></label>
    <button class="butang penuh">Sahkan</button>
  </form>
  <p class="kecil"><a href="dashboard.php">Batal</a></p>
<?php kaki_auth();
