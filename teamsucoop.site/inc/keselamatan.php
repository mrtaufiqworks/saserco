<?php
// ================================================================
//  SASERCO - modul keselamatan
//  IP sebenar (Cloudflare), dasar kata laluan, peranan, sesi,
//  2FA (TOTP), kod pemulihan, topeng data, sahkan semula, audit,
//  Turnstile.
// ================================================================

const TAMAT_TANPA_AKTIVITI = 1800;   // 30 minit
const TAMAT_MUTLAK         = 43200;  // 12 jam maksimum satu sesi
const TEMPOH_SAH_SEMULA    = 600;    // 10 minit selepas sahkan semula
const TEMPOH_SEPARA        = 600;    // 10 minit untuk lengkapkan 2FA

const PERANAN = [
    'admin'      => 'Admin',
    'setiausaha' => 'Setiausaha (sunting)',
    'pemerhati'  => 'Pemerhati (baca sahaja)',
];
const HALAMAN_ADMIN = ['tetapan.php', 'pengguna.php', 'audit.php', 'sandaran.php', 'peti_google.php'];
const HALAMAN_TIDAK_PEMERHATI = ['ahli_borang.php', 'import.php', 'import_proses.php', 'borang_borang.php'];
const POST_PEMERHATI = ['logout.php', 'akaun.php', 'sahkan.php', 'sesi.php', 'notis_cetak.php', 'surat_cetak.php', 'minit_cetak.php'];
// Halaman yang boleh dibuka ketika wajib tukar kata laluan
const HALAMAN_TUKAR_KL = ['akaun.php', 'logout.php', 'sesi.php'];

// ---------------------------------------------------------------
//  IP sebenar pengguna
// ---------------------------------------------------------------
const JULAT_CLOUDFLARE = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
    '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
    '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
    '2a06:98c0::/29', '2c0f:f248::/32',
];

function ip_dalam_julat(string $ip, string $cidr): bool
{
    [$rangkaian, $bit] = explode('/', $cidr);
    $a = @inet_pton($ip);
    $b = @inet_pton($rangkaian);
    if ($a === false || $b === false || strlen($a) !== strlen($b)) return false;
    $bit = (int)$bit;
    $penuh = intdiv($bit, 8);
    if (strncmp($a, $b, $penuh) !== 0) return false;
    $baki = $bit % 8;
    if ($baki === 0) return true;
    $topeng = chr((0xFF << (8 - $baki)) & 0xFF);
    return (($a[$penuh] & $topeng) === ($b[$penuh] & $topeng));
}

function dari_cloudflare(): bool
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    foreach (JULAT_CLOUDFLARE as $c) if (ip_dalam_julat($ip, $c)) return true;
    return false;
}

// Adakah permintaan ini benar-benar melalui Cloudflare?
// Utama: tanda rahsia (header X-Saserco-Asal) yang hanya Cloudflare tahu - tidak terjejas walaupun
// pelayan hosting menukar IP Cloudflare kepada IP pelawat. Sandaran: semakan julat IP Cloudflare.
function trafik_cloudflare_sah(): bool
{
    if (strlen(CLOUDFLARE_TANDA) >= 24) return hash_equals(CLOUDFLARE_TANDA, (string)($_SERVER['HTTP_X_SASERCO_ASAL'] ?? ''));
    return dari_cloudflare();
}

// Header CF-Connecting-IP hanya dipercayai jika permintaan benar-benar datang dari Cloudflare
function ip_pengguna(): string
{
    static $ip = null;
    if ($ip !== null) return $ip;
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP']) && dari_cloudflare()) {
        $cf = trim((string)$_SERVER['HTTP_CF_CONNECTING_IP']);
        if (filter_var($cf, FILTER_VALIDATE_IP)) $ip = $cf;
    }
    return $ip = substr($ip, 0, 45);
}

function ua_pengguna(): string
{
    return mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
}

// Nama ringkas peranti dari user agent (untuk emel & senarai)
function nama_peranti(?string $ua = null): string
{
    $ua = $ua ?? ua_pengguna();
    $os = preg_match('/Windows/i', $ua) ? 'Windows' : (preg_match('/iPhone|iPad/i', $ua) ? 'iPhone/iPad'
        : (preg_match('/Android/i', $ua) ? 'Android' : (preg_match('/Mac OS/i', $ua) ? 'Mac' : (preg_match('/Linux/i', $ua) ? 'Linux' : 'Peranti tidak dikenali'))));
    $pl = preg_match('/Edg\//', $ua) ? 'Edge' : (preg_match('/OPR\//', $ua) ? 'Opera' : (preg_match('/Chrome\//', $ua) ? 'Chrome'
        : (preg_match('/Firefox\//', $ua) ? 'Firefox' : (preg_match('/Safari\//', $ua) ? 'Safari' : 'pelayar lain'))));
    return "$pl di $os";
}

// ---------------------------------------------------------------
//  Kata laluan
// ---------------------------------------------------------------
function algo_kata_laluan()
{
    return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
}

function hash_kata_laluan(string $kl): string
{
    return password_hash($kl, algo_kata_laluan());
}

const KATA_LALUAN_LEMAH = ['password', 'katalaluan', 'kata laluan', 'qwerty', 'abc123', '123456', '1234567890', 'iloveyou',
    'admin', 'saserco', 'saseroba', 'koperasi', 'malaysia', 'welcome', 'letmein', 'rahsia', 'sayang', 'bismillah',
    'p@ssw0rd', 'passw0rd', 'qwertyuiop', 'asdfghjkl', 'zxcvbnm', '11111111', '00000000', '12345678'];

// Pulangkan mesej ralat, atau null jika kata laluan memenuhi dasar
function semak_kata_laluan(string $kl, string $namaPengguna = ''): ?string
{
    if (mb_strlen($kl) < 12) return 'Kata laluan mesti sekurang-kurangnya 12 aksara.';
    if (mb_strlen($kl) > 128) return 'Kata laluan terlalu panjang (maksimum 128 aksara).';
    $jenis = (int)preg_match('/[a-z]/', $kl) + (int)preg_match('/[A-Z]/', $kl) + (int)preg_match('/\d/', $kl) + (int)preg_match('/[^a-zA-Z\d]/', $kl);
    if ($jenis < 3) return 'Kata laluan mesti ada sekurang-kurangnya 3 daripada: huruf kecil, huruf besar, nombor, simbol.';
    if (preg_match('/(.)\1{3,}/u', $kl)) return 'Kata laluan tidak boleh ada aksara yang sama berulang 4 kali.';
    $kecil = mb_strtolower($kl);
    if ($namaPengguna !== '' && mb_strlen($namaPengguna) >= 3 && str_contains($kecil, mb_strtolower($namaPengguna))) {
        return 'Kata laluan tidak boleh mengandungi nama pengguna.';
    }
    foreach (KATA_LALUAN_LEMAH as $w) {
        if (str_contains($kecil, $w) && mb_strlen($kecil) - mb_strlen($w) < 6) return 'Kata laluan terlalu mudah diteka. Guna ayat atau gabungan perkataan yang unik.';
    }
    return null;
}

// ---------------------------------------------------------------
//  TOTP (RFC 6238) - Google / Microsoft Authenticator
// ---------------------------------------------------------------
const ABJAD_B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function b32_enkod(string $bait): string
{
    $bit = '';
    foreach (str_split($bait) as $c) $bit .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bit, 5) as $k) $out .= ABJAD_B32[bindec(str_pad($k, 5, '0'))];
    return $out;
}

function b32_dekod(string $s): string
{
    $s = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s));
    $bit = '';
    foreach (str_split($s) as $c) $bit .= str_pad(decbin(strpos(ABJAD_B32, $c)), 5, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bit, 8) as $b) if (strlen($b) === 8) $out .= chr(bindec($b));
    return $out;
}

function totp_rahsia_baru(): string
{
    return b32_enkod(random_bytes(20));
}

function totp_kod(string $rahsiaB32, int $langkah): string
{
    $hmac = hash_hmac('sha1', pack('J', $langkah), b32_dekod($rahsiaB32), true);
    $o = ord($hmac[19]) & 0x0F;
    $n = ((ord($hmac[$o]) & 0x7F) << 24) | (ord($hmac[$o + 1]) << 16) | (ord($hmac[$o + 2]) << 8) | ord($hmac[$o + 3]);
    return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
}

// Pulangkan langkah masa yang sepadan (untuk anti-ulang guna), atau null
function totp_semak(string $rahsiaB32, string $kod, ?int $langkahAkhir = null): ?int
{
    $kod = preg_replace('/\D/', '', $kod);
    if (strlen($kod) !== 6) return null;
    $kini = intdiv(time(), 30);
    for ($d = -1; $d <= 1; $d++) {
        $l = $kini + $d;
        if ($langkahAkhir !== null && $l <= $langkahAkhir) continue; // kod sudah digunakan
        if (hash_equals(totp_kod($rahsiaB32, $l), $kod)) return $l;
    }
    return null;
}

function totp_uri(string $rahsiaB32, string $namaPengguna): string
{
    $label = rawurlencode(NAMA_SISTEM . ':' . $namaPengguna);
    return "otpauth://totp/$label?secret=$rahsiaB32&issuer=" . rawurlencode(NAMA_SISTEM) . '&algorithm=SHA1&digits=6&period=30';
}

// ---------------------------------------------------------------
//  Kod pemulihan (10 kod sekali guna)
// ---------------------------------------------------------------
function hash_kod_pemulihan(string $kod): string
{
    return hash_hmac('sha256', strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $kod)), KUNCI_INDEKS);
}

function jana_kod_pemulihan(): array
{
    $kod = [];
    for ($i = 0; $i < 10; $i++) {
        $s = substr(b32_enkod(random_bytes(5)), 0, 8);
        $kod[] = substr($s, 0, 4) . '-' . substr($s, 4, 4);
    }
    return $kod;
}

// ---------------------------------------------------------------
//  Topeng data sensitif
// ---------------------------------------------------------------
function topeng_kp($kp): string
{
    $d = preg_replace('/\D/', '', (string)$kp);
    if ($d === '') return ((string)$kp === '') ? '-' : '••••••';
    return strlen($d) === 12 ? '••••••-••-' . substr($d, 8) : str_repeat('•', max(0, strlen($d) - 4)) . substr($d, -4);
}

function topeng_akaun($n): string
{
    $s = preg_replace('/\s+/', '', (string)$n);
    if ($s === '') return '-';
    return str_repeat('•', max(4, strlen($s) - 4)) . substr($s, -4);
}

// ---------------------------------------------------------------
//  Peranan
// ---------------------------------------------------------------
function peranan(): string
{
    return (string)($_SESSION['peranan'] ?? '');
}

function adalah_admin(): bool
{
    return peranan() === 'admin';
}

function boleh_sunting(): bool
{
    return in_array(peranan(), ['admin', 'setiausaha'], true);
}

function tolak_akses(string $sebab = 'Akaun anda tidak mempunyai kebenaran untuk tindakan ini.'): void
{
    if (!empty($_SESSION['user_id'])) audit('AKSES_DITOLAK', skrip_semasa(), $sebab);
    http_response_code(403);
    if (str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') || str_ends_with(skrip_semasa(), '_api.php') || skrip_semasa() === 'ahli_cari.php') {
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['ok' => false, 'mesej' => $sebab]));
    }
    exit('<!DOCTYPE html><meta charset="utf-8"><link rel="stylesheet" href="assets/style.css"><body class="halaman-login"><div class="kotak-login"><h2>Akses ditolak</h2><p>' . h($sebab) . '</p><p><a class="butang" href="dashboard.php">Kembali ke Dashboard</a></p></div>');
}

function skrip_semasa(): string
{
    return basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
}

// ---------------------------------------------------------------
//  Sesi: tamat tempoh, satu sesi aktif per pengguna, peranan semasa
// ---------------------------------------------------------------
function tamatkan_sesi(string $sebab): void
{
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['mesej_login'] = $sebab;
}

function semak_sesi(): void
{
    if (empty($_SESSION['user_id'])) return;
    $kini = time();
    $id = (int)$_SESSION['user_id'];
    $ping = skrip_semasa() === 'sesi.php' && isset($_GET['status']);
    if ($kini - (int)($_SESSION['aktif_akhir'] ?? 0) > TAMAT_TANPA_AKTIVITI) {
        audit('SESI_TAMAT', '', 'Tiada aktiviti');
        tamatkan_sesi('Sesi tamat kerana tiada aktiviti selama ' . (TAMAT_TANPA_AKTIVITI / 60) . ' minit. Sila log masuk semula.');
        return;
    }
    if ($kini - (int)($_SESSION['mula'] ?? 0) > TAMAT_MUTLAK) {
        tamatkan_sesi('Sesi telah mencapai had maksimum. Sila log masuk semula.');
        return;
    }
    if (!hash_equals((string)($_SESSION['ua'] ?? ''), hash('sha256', ua_pengguna()))) {
        audit('SESI_DITOLAK', '', 'Pelayar berubah di tengah sesi');
        tamatkan_sesi('Sesi ditamatkan atas sebab keselamatan. Sila log masuk semula.');
        return;
    }
    $st = db()->prepare('SELECT nama_penuh, peranan, aktif, sesi_token, perlu_tukar_kl FROM pengguna WHERE id = ?');
    $st->execute([$id]);
    $u = $st->fetch();
    if (!$u || !(int)$u['aktif']) {
        tamatkan_sesi('Akaun anda telah dinyahaktifkan. Hubungi admin.');
        return;
    }
    if (!hash_equals((string)$u['sesi_token'], (string)($_SESSION['sesi_token'] ?? ''))) {
        tamatkan_sesi('Anda telah log keluar kerana akaun ini log masuk di peranti lain.');
        return;
    }
    $_SESSION['peranan'] = $u['peranan'];
    $_SESSION['nama_penuh'] = $u['nama_penuh'];
    $_SESSION['perlu_tukar_kl'] = (int)$u['perlu_tukar_kl'];
    if (!$ping) $_SESSION['aktif_akhir'] = $kini; // semakan status tidak melanjutkan sesi
}

// Kawalan akses berpusat (dipanggil untuk setiap permintaan yang sudah log masuk)
function kawal_akses(): void
{
    if (empty($_SESSION['user_id'])) return;
    $s = skrip_semasa();
    if (!empty($_SESSION['perlu_tukar_kl']) && !in_array($s, HALAMAN_TUKAR_KL, true)) {
        header('Location: akaun.php?wajib=1');
        exit;
    }
    if (in_array($s, HALAMAN_ADMIN, true) && !adalah_admin()) tolak_akses('Halaman ini untuk admin sahaja.');
    if (peranan() === 'pemerhati') {
        if (in_array($s, HALAMAN_TIDAK_PEMERHATI, true)) tolak_akses('Akaun pemerhati hanya boleh melihat senarai.');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' && !in_array($s, POST_PEMERHATI, true)) {
            tolak_akses('Akaun pemerhati tidak boleh membuat perubahan.');
        }
    }
}

// Selesaikan log masuk selepas kata laluan + 2FA berjaya
function selesai_log_masuk(array $u): void
{
    session_regenerate_id(true);
    $token = bin2hex(random_bytes(32));
    db()->prepare('UPDATE pengguna SET sesi_token = ?, log_masuk_akhir = NOW(), ip_akhir = ? WHERE id = ?')
        ->execute([$token, ip_pengguna(), $u['id']]);
    $baharu = !peranti_dikenali((int)$u['id']);
    $_SESSION = [
        'user_id'        => (int)$u['id'],
        'nama_pengguna'  => $u['nama_pengguna'],
        'nama_penuh'     => $u['nama_penuh'],
        'peranan'        => $u['peranan'],
        'sesi_token'     => $token,
        'perlu_tukar_kl' => (int)$u['perlu_tukar_kl'],
        'mula'           => time(),
        'aktif_akhir'    => time(),
        'ua'             => hash('sha256', ua_pengguna()),
        'csrf'           => bin2hex(random_bytes(16)),
        'sah_semula'     => time(), // baru sahaja sahkan kata laluan + 2FA
    ];
    audit('LOG_MASUK', '', nama_peranti() . ($baharu ? ' (peranti baharu)' : ''));
    if ($baharu) {
        ingat_peranti((int)$u['id']);
        maklum_pengguna((int)$u['id'], 'Log masuk dari peranti baharu',
            "Akaun SASERCO anda baru sahaja log masuk dari peranti yang belum pernah digunakan.\n\n"
            . 'Masa    : ' . date('d/m/Y h:i A') . "\nPeranti : " . nama_peranti() . "\nIP      : " . ip_pengguna() . "\n\n"
            . "Jika ini BUKAN anda, segera tukar kata laluan dan maklumkan kepada admin.");
    }
}

// ---------------------------------------------------------------
//  Peranti dikenali (kuki jangka panjang, disimpan sebagai hash)
// ---------------------------------------------------------------
const KUKI_PERANTI = 'SASERCO_PERANTI';

function peranti_dikenali(int $pid): bool
{
    $t = (string)($_COOKIE[KUKI_PERANTI] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $t)) return false;
    $st = db()->prepare('SELECT id FROM peranti_dikenali WHERE pengguna_id = ? AND token_hash = ?');
    $st->execute([$pid, hash_hmac('sha256', $t, KUNCI_INDEKS)]);
    $id = $st->fetchColumn();
    if ($id) db()->prepare('UPDATE peranti_dikenali SET terakhir = NOW(), ip = ? WHERE id = ?')->execute([ip_pengguna(), $id]);
    return (bool)$id;
}

function ingat_peranti(int $pid): void
{
    $t = (string)($_COOKIE[KUKI_PERANTI] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $t)) {
        $t = bin2hex(random_bytes(32));
        setcookie(KUKI_PERANTI, $t, ['expires' => time() + 31536000, 'path' => '/', 'secure' => guna_https(), 'httponly' => true, 'samesite' => 'Lax']);
    }
    db()->prepare('INSERT INTO peranti_dikenali (pengguna_id, token_hash, ua, ip) VALUES (?, ?, ?, ?)')
        ->execute([$pid, hash_hmac('sha256', $t, KUNCI_INDEKS), ua_pengguna(), ip_pengguna()]);
}

// ---------------------------------------------------------------
//  Sahkan semula (kata laluan + 2FA) untuk tindakan sensitif
// ---------------------------------------------------------------
function baru_sah_semula(int $saat = TEMPOH_SAH_SEMULA): bool
{
    return time() - (int)($_SESSION['sah_semula'] ?? 0) <= $saat;
}

function perlu_sah_semula(int $saat = TEMPOH_SAH_SEMULA, ?string $kembali = null): void
{
    if (baru_sah_semula($saat)) return;
    $kembali = $kembali ?? (string)($_SERVER['REQUEST_URI'] ?? 'dashboard.php');
    header('Location: sahkan.php?kembali=' . rawurlencode(url_bersih(pautan_dalaman($kembali))));
    exit;
}

// Hanya benarkan pautan relatif dalam sistem (elak lompatan ke laman luar)
function pautan_dalaman(string $u): string
{
    $u = basename(parse_url($u, PHP_URL_PATH) ?: 'dashboard.php') . (($q = parse_url($u, PHP_URL_QUERY)) ? '?' . $q : '');
    if (!preg_match('/^([a-z0-9_]+)(\.php)?(\?[^\s<>"\']*)?$/i', $u, $m) || !is_file(__DIR__ . '/../' . $m[1] . '.php')) return 'dashboard.php';
    return $m[1] . '.php' . ($m[3] ?? '');
}

// ---------------------------------------------------------------
//  Log audit berantai (HMAC) - sebarang pengubahsuaian dapat dikesan
// ---------------------------------------------------------------
function kunci_audit(): string
{
    return hash_hmac('sha256', 'saserco-audit-v1', KUNCI_INDEKS, true);
}

function hash_audit(array $r, string $sebelum): string
{
    return hash_hmac('sha256', implode("\x1f", [$sebelum, $r['masa'], (string)$r['pengguna_id'], $r['nama_pengguna'],
        $r['ip'], $r['tindakan'], $r['sasaran'], $r['butiran']]), kunci_audit());
}

function audit(string $tindakan, string $sasaran = '', string $butiran = '', ?array $pengguna = null): void
{
    try {
        $pdo = db();
        $pdo->query("SELECT GET_LOCK('saserco_audit', 10)");
        $sebelum = (string)($pdo->query('SELECT hash FROM audit_log ORDER BY id DESC LIMIT 1')->fetchColumn() ?: str_repeat('0', 64));
        $r = [
            'masa'          => date('Y-m-d H:i:s'),
            'pengguna_id'   => $pengguna['id'] ?? ($_SESSION['user_id'] ?? null),
            'nama_pengguna' => mb_substr((string)($pengguna['nama_pengguna'] ?? ($_SESSION['nama_pengguna'] ?? '')), 0, 100),
            'ip'            => ip_pengguna(),
            'tindakan'      => mb_substr($tindakan, 0, 60),
            'sasaran'       => mb_substr($sasaran, 0, 190),
            'butiran'       => mb_substr($butiran, 0, 2000),
        ];
        $r['hash'] = hash_audit($r, $sebelum);
        $pdo->prepare('INSERT INTO audit_log (masa, pengguna_id, nama_pengguna, ip, ua, tindakan, sasaran, butiran, hash_sebelum, hash)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$r['masa'], $r['pengguna_id'], $r['nama_pengguna'], $r['ip'], ua_pengguna(), $r['tindakan'], $r['sasaran'], $r['butiran'], $sebelum, $r['hash']]);
        $pdo->query("SELECT RELEASE_LOCK('saserco_audit')");
    } catch (Throwable $e) {
        error_log('SASERCO audit: ' . $e->getMessage());
    }
}

// Semak keseluruhan rantai. Pulangkan [ok, jumlah, id_pertama_rosak, sebab]
function semak_rantai_audit(): array
{
    $sebelum = str_repeat('0', 64);
    $n = 0;
    $st = db()->query('SELECT * FROM audit_log ORDER BY id', PDO::FETCH_ASSOC);
    $st->setFetchMode(PDO::FETCH_ASSOC);
    foreach ($st as $r) {
        $n++;
        if (!hash_equals($sebelum, (string)$r['hash_sebelum'])) return [false, $n, (int)$r['id'], 'Rekod sebelum ini telah dipadam atau diubah'];
        $r['pengguna_id'] = $r['pengguna_id'] === null ? '' : $r['pengguna_id'];
        if (!hash_equals(hash_audit($r, $sebelum), (string)$r['hash'])) return [false, $n, (int)$r['id'], 'Kandungan rekod ini telah diubah'];
        $sebelum = $r['hash'];
    }
    return [true, $n, null, ''];
}

// Rekod automatik setiap permintaan yang mengubah data (nama medan sahaja, tiada nilai)
function audit_post_automatik(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' || empty($_SESSION['user_id'])) return;
    $s = skrip_semasa();
    if (in_array($s, ['sesi.php', 'notis_cetak.php', 'surat_cetak.php', 'minit_cetak.php'], true)) return; // pratonton sahaja
    $medan = array_diff(array_keys($_POST), ['csrf', 'kata_laluan', 'kata_laluan2', 'kata_laluan_baru', 'kod', 'tandatangan_data', 'smtp_kata']);
    $id = $_GET['id'] ?? $_POST['id'] ?? '';
    $tindakan = $_POST['tindakan'] ?? $_POST['status'] ?? '';
    $butiran = trim(($tindakan !== '' && is_string($tindakan) ? "tindakan=$tindakan; " : '') . 'medan: ' . implode(', ', array_slice($medan, 0, 40))
        . (!empty($_FILES) ? '; fail dimuat naik' : '') . '; HTTP ' . http_response_code());
    audit('UBAH:' . preg_replace('/\.php$/', '', $s), is_scalar($id) && $id !== '' ? "id=$id" : '', $butiran);
}

// ---------------------------------------------------------------
//  Cloudflare Turnstile
// ---------------------------------------------------------------
function turnstile_aktif(): bool
{
    return TURNSTILE_SITE !== '' && TURNSTILE_RAHSIA !== '' && !mod_tempatan();
}

function turnstile_sah(): bool
{
    if (!turnstile_aktif()) return true;
    $token = (string)($_POST['cf-turnstile-response'] ?? '');
    if ($token === '' || strlen($token) > 2048) return false;
    $data = http_build_query(['secret' => TURNSTILE_RAHSIA, 'response' => $token, 'remoteip' => ip_pengguna()]);
    $jawapan = false;
    if (function_exists('curl_init')) {
        $c = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $data, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8]);
        $jawapan = curl_exec($c);
        curl_close($c);
    } else {
        $jawapan = @file_get_contents('https://challenges.cloudflare.com/turnstile/v0/siteverify', false, stream_context_create(['http' => [
            'method' => 'POST', 'header' => 'Content-Type: application/x-www-form-urlencoded', 'content' => $data, 'timeout' => 8]]));
    }
    $j = $jawapan ? json_decode($jawapan, true) : null;
    return !empty($j['success']);
}

function widget_turnstile(): string
{
    if (!turnstile_aktif()) return '';
    return '<div class="cf-turnstile" data-sitekey="' . h(TURNSTILE_SITE) . '" data-language="ms"></div>'
        . '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>';
}

// ---------------------------------------------------------------
//  Log masuk separa (kata laluan sah, menunggu 2FA)
// ---------------------------------------------------------------
function pengguna_separa(): array
{
    $s = $_SESSION['separa'] ?? null;
    if (!$s || time() - (int)$s['masa'] > TEMPOH_SEPARA) {
        $_SESSION = ['mesej_login' => $s ? 'Masa untuk pengesahan dua langkah tamat. Sila log masuk semula.' : ''];
        header('Location: login.php');
        exit;
    }
    $st = db()->prepare('SELECT * FROM pengguna WHERE id = ? AND aktif = 1');
    $st->execute([(int)$s['id']]);
    $u = $st->fetch();
    if (!$u) {
        $_SESSION = [];
        header('Location: login.php');
        exit;
    }
    return $u;
}

// Had cubaan kod 2FA: 5 gagal dalam 15 minit -> dikunci
function gagal_2fa(array $u, string $jenis): string
{
    $kunci = '2fa:' . $u['id'];
    db()->prepare('INSERT INTO cubaan_log_masuk (ip, nama_pengguna) VALUES (?, ?)')->execute([ip_pengguna(), $kunci]);
    audit('2FA_GAGAL', $u['nama_pengguna'], $jenis, $u);
    $st = db()->prepare('SELECT COUNT(*) FROM cubaan_log_masuk WHERE nama_pengguna = ? AND masa > NOW() - INTERVAL 15 MINUTE');
    $st->execute([$kunci]);
    if ((int)$st->fetchColumn() >= 5) {
        audit('AKAUN_DIKUNCI', $u['nama_pengguna'], '2FA gagal berulang', $u);
        maklum_pengguna((int)$u['id'], 'Kod pengesahan salah berulang kali',
            "Kata laluan akaun SASERCO anda dimasukkan dengan BETUL, tetapi kod pengesahan (2FA) salah 5 kali.\n"
            . "Ini mungkin bermaksud kata laluan anda telah diketahui orang lain.\n\n"
            . 'Masa : ' . date('d/m/Y h:i A') . "\nIP   : " . ip_pengguna() . "\n\nJika bukan anda, TUKAR KATA LALUAN segera dan maklumkan admin.");
        $_SESSION = ['mesej_login' => 'Terlalu banyak kod salah. Akaun dikunci 15 minit.'];
        header('Location: login.php');
        exit;
    }
    return 'Kod tidak sah. Pastikan masa telefon anda tepat (automatik).';
}

function terkunci_2fa(array $u): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM cubaan_log_masuk WHERE nama_pengguna = ? AND masa > NOW() - INTERVAL 15 MINUTE');
    $st->execute(['2fa:' . $u['id']]);
    return (int)$st->fetchColumn() >= 5;
}

// Sahkan kod 2FA (atau kod pemulihan) untuk pengguna; kemas kini anti-ulang. Pulangkan jenis kod yang diguna, atau null.
function sahkan_kod_2fa(array $u, string $kod, bool $benarPemulihan = true): ?string
{
    $rahsia = (string)dec($u['totp_rahsia'] ?? '');
    if ($rahsia !== '' && ($l = totp_semak($rahsia, $kod, $u['totp_langkah_akhir'] !== null ? (int)$u['totp_langkah_akhir'] : null)) !== null) {
        db()->prepare('UPDATE pengguna SET totp_langkah_akhir = ? WHERE id = ?')->execute([$l, $u['id']]);
        return 'totp';
    }
    if ($benarPemulihan && preg_match('/^[A-Za-z2-7]{4}-?[A-Za-z2-7]{4}$/', trim($kod))) {
        $senarai = json_decode((string)dec($u['kod_pemulihan'] ?? ''), true) ?: [];
        $h = hash_kod_pemulihan($kod);
        $i = array_search($h, $senarai, true);
        if ($i !== false) {
            unset($senarai[$i]);
            db()->prepare('UPDATE pengguna SET kod_pemulihan = ? WHERE id = ?')->execute([enc(json_encode(array_values($senarai))), $u['id']]);
            audit('KOD_PEMULIHAN_DIGUNA', $u['nama_pengguna'], 'Baki ' . count($senarai) . ' kod', $u);
            maklum_pengguna((int)$u['id'], 'Kod pemulihan telah digunakan',
                "Satu kod pemulihan akaun SASERCO anda baru sahaja digunakan untuk log masuk.\nBaki kod: " . count($senarai)
                . "\n\nJika bukan anda, maklumkan admin SEGERA.");
            return 'pemulihan';
        }
    }
    return null;
}

// Label mesra untuk kod tindakan audit
function label_audit(string $t): string
{
    static $L = [
        'LOG_MASUK' => 'Log masuk', 'LOG_MASUK_GAGAL' => 'Log masuk gagal', 'LOG_KELUAR' => 'Log keluar', 'SESI_TAMAT' => 'Sesi tamat',
        'SESI_DITOLAK' => 'Sesi ditolak', 'AKAUN_DIKUNCI' => 'Akaun dikunci', '2FA_GAGAL' => 'Kod 2FA salah', '2FA_DIAKTIFKAN' => '2FA diaktifkan',
        '2FA_DISET_SEMULA' => '2FA diset semula', 'KOD_PEMULIHAN_DIGUNA' => 'Kod pemulihan digunakan', 'KOD_PEMULIHAN_BAHARU' => 'Kod pemulihan baharu',
        'KATA_LALUAN_DITUKAR' => 'Kata laluan ditukar', 'TUKAR_KL_GAGAL' => 'Tukar kata laluan gagal', 'KATA_LALUAN_DISET_SEMULA' => 'Kata laluan diset semula',
        'EMEL_DITUKAR' => 'Emel ditukar', 'PERANTI_DILUPAKAN' => 'Peranti dilupakan', 'SAH_SEMULA' => 'Sahkan identiti',
        'AKSES_DITOLAK' => 'Akses ditolak', 'LIHAT_AHLI' => 'Lihat profil ahli', 'LIHAT_PENUH' => 'Papar data sulit penuh',
        'BUKA_SUNTING_AHLI' => 'Buka sunting ahli', 'BUKA_BORANG' => 'Buka borang', 'MUAT_TURUN' => 'Buka/muat turun fail',
        'LAMPIRAN' => 'Buka lampiran borang', 'RESIT' => 'Lihat resit', 'SANDARAN' => 'Muat turun sandaran', 'SANDARAN_GAGAL' => 'Sandaran gagal',
        'PENGGUNA_BAHARU' => 'Pengguna baharu', 'PENGGUNA_DIKEMASKINI' => 'Pengguna dikemas kini', 'SESI_DITAMATKAN' => 'Sesi pengguna ditamatkan',
        'SEMAK_AUDIT' => 'Semak integriti audit', 'LIHAT_ALAMAT' => 'Lihat alamat ahli', 'MUAT_TURUN_WORD' => 'Muat turun Word', 'PERINGATAN_ELAUN' => 'Emel peringatan elaun', 'PETI_TETAPAN' => 'Tetapan peti Google', 'PETI_PINDAH' => 'Pindah data ke peti Google', 'PETI_UJI' => 'Uji peti Google', 'SMTP_UJI' => 'Uji emel', 'EKSPORT_AUDIT' => 'Eksport log audit',
    ];
    if (isset($L[$t])) return $L[$t];
    if (str_starts_with($t, 'UBAH:')) return 'Ubah data (' . substr($t, 5) . ')';
    return $t;
}

function kata_laluan_sementara(): string
{
    $a = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    $s = '';
    for ($i = 0; $i < 16; $i++) $s .= $a[random_int(0, strlen($a) - 1)];
    return substr($s, 0, 4) . '-' . substr($s, 4, 4) . '-' . substr($s, 8, 4) . '-' . substr($s, 12, 4) . '!';
}
