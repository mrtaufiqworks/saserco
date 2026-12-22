<?php
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/auth_ui.php';
db(); // ke install.php jika belum dipasang

if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

$mesej = '';
if (!empty($_SESSION['mesej_login'])) {
    $mesej = $_SESSION['mesej_login'];
    unset($_SESSION['mesej_login']);
}

// Had cubaan log masuk: 5 gagal / nama pengguna atau 8 gagal / IP dalam 15 minit
const HAD_NAMA = 5;
const HAD_IP   = 8;
const TEMPOH_KUNCI = 15; // minit

function bilangan_gagal(string $ip, string $nama): array
{
    $st = db()->prepare('SELECT
        (SELECT COUNT(*) FROM cubaan_log_masuk WHERE ip = ? AND masa > NOW() - INTERVAL ' . TEMPOH_KUNCI . ' MINUTE),
        (SELECT COUNT(*) FROM cubaan_log_masuk WHERE nama_pengguna = ? AND masa > NOW() - INTERVAL ' . TEMPOH_KUNCI . ' MINUTE)');
    $st->execute([$ip, $nama]);
    return array_map('intval', $st->fetch(PDO::FETCH_NUM));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo  = db();
    $ip   = ip_pengguna();
    $nama = mb_substr(trim($_POST['nama_pengguna'] ?? ''), 0, 50);
    $pdo->exec('DELETE FROM cubaan_log_masuk WHERE masa < NOW() - INTERVAL 1 DAY');
    [$gagalIp, $gagalNama] = bilangan_gagal($ip, $nama);

    if (!semak_csrf_senyap()) {
        $mesej = 'Sesi borang tamat. Sila cuba semula.';
    } elseif ($gagalIp >= HAD_IP || $gagalNama >= HAD_NAMA) {
        $mesej = 'Terlalu banyak cubaan gagal. Sila cuba semula selepas ' . TEMPOH_KUNCI . ' minit.';
    } elseif (!turnstile_sah()) {
        $mesej = 'Semakan keselamatan Cloudflare gagal. Sila cuba lagi.';
    } else {
        $st = $pdo->prepare('SELECT * FROM pengguna WHERE nama_pengguna = ?');
        $st->execute([$nama]);
        $u = $st->fetch();
        $kl = (string)($_POST['kata_laluan'] ?? '');
        // Masa semakan sama sama ada pengguna wujud atau tidak (elak teka nama pengguna)
        $sah = password_verify($kl, $u['kata_laluan'] ?? '$2y$12$1jMSNp.CXvBon3kCic3pwetew1OobIrftyYq9PYaVFHt1YvveFGT.');
        if ($u && $sah && (int)$u['aktif']) {
            $pdo->prepare('DELETE FROM cubaan_log_masuk WHERE nama_pengguna = ?')->execute([$nama]);
            $kemas = [];
            if (password_needs_rehash($u['kata_laluan'], algo_kata_laluan())) $kemas['kata_laluan'] = hash_kata_laluan($kl);
            // Kata laluan lama yang tidak memenuhi dasar baharu -> wajib tukar
            if (semak_kata_laluan($kl, $u['nama_pengguna']) !== null) $kemas['perlu_tukar_kl'] = 1;
            if ($kemas) {
                $set = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($kemas)));
                $pdo->prepare("UPDATE pengguna SET $set WHERE id = ?")->execute([...array_values($kemas), $u['id']]);
            }
            session_regenerate_id(true);
            $_SESSION = ['separa' => ['id' => (int)$u['id'], 'masa' => time()], 'csrf' => bin2hex(random_bytes(16))];
            header('Location: ' . ((int)$u['totp_aktif'] ? '2fa.php' : '2fa_daftar.php'));
            exit;
        }
        $pdo->prepare('INSERT INTO cubaan_log_masuk (ip, nama_pengguna) VALUES (?, ?)')->execute([$ip, $nama]);
        audit('LOG_MASUK_GAGAL', $nama, $u && !(int)$u['aktif'] ? 'Akaun tidak aktif' : 'Nama pengguna / kata laluan salah', ['id' => $u['id'] ?? null, 'nama_pengguna' => $nama]);
        if ($u && $gagalNama + 1 === HAD_NAMA) {
            audit('AKAUN_DIKUNCI', $nama, TEMPOH_KUNCI . ' minit', ['id' => $u['id'], 'nama_pengguna' => $nama]);
            maklum_pengguna((int)$u['id'], 'Akaun dikunci sementara',
                'Terdapat ' . HAD_NAMA . " cubaan log masuk GAGAL ke akaun SASERCO anda.\nAkaun dikunci selama " . TEMPOH_KUNCI . " minit.\n\n"
                . 'Masa : ' . date('d/m/Y h:i A') . "\nIP   : $ip\n\nJika bukan anda, maklumkan kepada admin dan pertimbangkan untuk menukar kata laluan.");
        }
        usleep(random_int(300000, 700000)); // perlahankan cubaan meneka
        $baki = HAD_NAMA - ($gagalNama + 1);
        $mesej = 'Nama pengguna atau kata laluan salah.' . ($baki > 0 && $baki <= 2 ? " ($baki cubaan lagi sebelum dikunci sementara)" : '');
    }
}

kepala_auth('Log masuk');
?>
  <?php if (isset($_GET['dipasang'])): ?><div class="amaran berjaya">Pemasangan berjaya. Sila log masuk.</div><?php endif; ?>
  <?php if ($mesej): ?><div class="amaran ralat"><?= h($mesej) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <label>Nama pengguna<input name="nama_pengguna" required autofocus autocomplete="username" maxlength="50"></label>
    <label>Kata laluan<input type="password" name="kata_laluan" required autocomplete="current-password" maxlength="128"></label>
    <?= widget_turnstile() ?>
    <button class="butang penuh">Log masuk</button>
  </form>
  <p class="kecil" style="text-align:center;margin-top:14px"><a href="index.php">‹ Kembali ke laman utama</a></p>
<?php kaki_auth();
