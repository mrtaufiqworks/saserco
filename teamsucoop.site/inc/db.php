<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/kripto.php';
require_once __DIR__ . '/keselamatan.php';
require_once __DIR__ . '/emel.php';
require_once __DIR__ . '/peti.php';
require_once __DIR__ . '/url.php';

function guna_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

if (PHP_SAPI !== 'cli') {
    header_remove('X-Powered-By');
    // Pilihan: hanya terima trafik melalui Cloudflare (elak serangan terus ke pelayan asal)
    if (HANYA_CLOUDFLARE && !mod_tempatan() && !trafik_cloudflare_sah()) {
        http_response_code(403);
        exit('Akses tidak dibenarkan.');
    }
    // Server awam: paksa HTTPS
    if (!mod_tempatan() && !guna_https()) {
        header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }
    $cf = 'https://challenges.cloudflare.com';
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' $cf; style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; frame-src 'self' blob: $cf; worker-src 'self' blob:; "
        . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    header('Cache-Control: no-store, private, no-transform'); // no-transform: Cloudflare tidak menyuntik skrip / mengubah halaman
    if (guna_https() && !mod_tempatan()) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

url_mula(); // URL bersih tanpa .php

if (session_status() === PHP_SESSION_NONE) {
    session_name(guna_https() ? '__Host-SASERCO' : 'SASERCO_SESI');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => guna_https(),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_cache_limiter(''); // kekalkan Cache-Control: no-store
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.sid_length', '48');
    ini_set('session.sid_bits_per_character', '6');
    ini_set('session.gc_maxlifetime', (string)TAMAT_MUTLAK);
    session_start();
    if (PHP_SAPI !== 'cli') {
        semak_sesi();
        kawal_akses();
        register_shutdown_function('audit_post_automatik');
    }
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]
            );
            require_once __DIR__ . '/migrasi.php';
            migrasi($pdo);
        } catch (PDOException $e) {
            // Pangkalan data belum wujud -> pergi ke pemasangan
            if ((int)($e->errorInfo[1] ?? 0) === 1049 || str_contains($e->getMessage(), 'Unknown database')) {
                header('Location: install.php');
                exit;
            }
            http_response_code(500);
            error_log('SASERCO DB: ' . $e->getMessage());
            exit(mod_tempatan()
                ? 'Tidak dapat sambung ke MySQL. Pastikan MySQL di XAMPP Control Panel sudah "Start". (' . htmlspecialchars($e->getMessage()) . ')'
                : 'Sistem tidak dapat sambung ke pangkalan data buat masa ini. Sila cuba sebentar lagi.');
        }
    }
    return $pdo;
}

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function perlu_login(): void
{
    db(); // pastikan sistem sudah dipasang
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
}

function perlu_sunting(): void
{
    if (!boleh_sunting()) tolak_akses('Akaun anda hanya boleh melihat.');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function semak_csrf_senyap(): bool
{
    return hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''));
}

function semak_csrf($token): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)$token)) {
        http_response_code(403);
        exit('Token keselamatan tidak sah. Sila muat semula halaman.');
    }
}

function rm($n): string
{
    return ($n === null || $n === '') ? '-' : 'RM ' . number_format((float)$n, 2);
}

function tarikh($d): string
{
    return $d ? date('d/m/Y', strtotime($d)) : '-';
}

function format_kp($kp): string
{
    $kp = (string)$kp;
    return preg_match('/^\d{12}$/', $kp) ? substr($kp, 0, 6) . '-' . substr($kp, 6, 2) . '-' . substr($kp, 8) : ($kp ?: '-');
}

// ---------- Mesej flash ----------
function flash(string $mesej, string $jenis = 'berjaya'): void
{
    $_SESSION['flash'] = [$mesej, $jenis];
}

function papar_flash(): string
{
    if (empty($_SESSION['flash'])) return '';
    [$m, $j] = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return '<div class="amaran ' . h($j) . '">' . nl2br(h($m)) . '</div>';
}

// ---------- No Anggota ----------
// Susun ikut nombor running di hujung (cth. KSB(1)99-017 -> 17)
const SUSUN_NO_ANGGOTA = "no_anggota IS NULL, CAST(REGEXP_SUBSTR(no_anggota, '[0-9]+$') AS UNSIGNED), no_anggota";

// Cadang No Anggota seterusnya berdasarkan nombor running tertinggi
function cadang_no_anggota(): string
{
    $akhir = db()->query("SELECT no_anggota FROM ahli WHERE no_anggota REGEXP '[0-9]+$'
        ORDER BY CAST(REGEXP_SUBSTR(no_anggota, '[0-9]+$') AS UNSIGNED) DESC LIMIT 1")->fetchColumn();
    if (!$akhir || !preg_match('/^(.*?)(\d+)$/', $akhir, $m)) return '';
    return $m[1] . str_pad((string)((int)$m[2] + 1), strlen($m[2]), '0', STR_PAD_LEFT);
}
