<?php
// ================================================================
//  SASERCO - Tetapan sistem
//
//  Kata laluan pangkalan data & KUNCI ENCRYPTION TIDAK disimpan di sini.
//  Ia disimpan dalam fail "saserco-rahsia.php" DI LUAR folder web:
//    - PC (XAMPP) : C:\xampp\saserco-rahsia.php  (dicipta automatik kali pertama)
//    - Namecheap  : /home/NAMA_AKAUN/saserco-rahsia.php  (di luar public_html)
//  Fail itu dicari secara automatik di folder induk sistem (1 & 2 aras ke atas).
//
//  PENTING: Simpan salinan (backup) fail saserco-rahsia.php di tempat selamat.
//  Tanpa kunci di dalamnya, data peribadi & fail berencrypt TIDAK BOLEH dibuka.
// ================================================================

define('NAMA_SISTEM', 'SASERCO');
define('NAMA_KOPERASI', 'Sistem Pengurusan Setiausaha Koperasi');
date_default_timezone_set('Asia/Kuala_Lumpur');

// Mod tempatan = dibuka dari PC sendiri (localhost) atau baris arahan
function mod_tempatan(): bool
{
    if (PHP_SAPI === 'cli') return true;
    $hos = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
    if (in_array($hos, ['localhost', '127.0.0.1', '[::1]', '::1'], true)) return true;
    // rangkaian dalaman (cth. dibuka dari telefon melalui WiFi rumah/pejabat)
    return (bool)filter_var($hos, FILTER_VALIDATE_IP) && !filter_var($hos, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
}

// Cari / cipta fail rahsia
function laluan_rahsia(): ?string
{
    $calon = array_filter([
        getenv('SASERCO_RAHSIA') ?: null,
        dirname(__DIR__) . DIRECTORY_SEPARATOR . 'saserco-rahsia.php',
        dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'saserco-rahsia.php',
    ]);
    foreach ($calon as $c) {
        if (is_file($c)) return $c;
    }
    return null;
}

function cipta_rahsia_tempatan(): ?string
{
    // Hanya di PC sendiri: cipta kunci baharu di luar folder web (C:\xampp\ bagi XAMPP)
    $sasaran = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'saserco-rahsia.php';
    $isi = "<?php\n"
        . "// ==============================================================\n"
        . "//  FAIL RAHSIA SASERCO - JANGAN KONGSI, JANGAN LETAK DALAM public_html\n"
        . "//  Simpan SALINAN fail ini di tempat selamat (pendrive / Google Drive peribadi).\n"
        . "//  Tanpa 'kunci' & 'kunci_indeks', data peribadi & fail berencrypt TIDAK BOLEH dibuka.\n"
        . "//  Di Namecheap: tukar db_name / db_user / db_pass sahaja. JANGAN ubah kunci.\n"
        . "//  Dicipta: " . date('Y-m-d H:i') . "\n"
        . "// ==============================================================\n"
        . "return [\n"
        . "    'db_host' => 'localhost',\n"
        . "    'db_name' => 'saserco',\n"
        . "    'db_user' => 'root',\n"
        . "    'db_pass' => '',\n"
        . "    'kunci' => '" . base64_encode(random_bytes(32)) . "',\n"
        . "    'kunci_indeks' => '" . base64_encode(random_bytes(32)) . "',\n"
        . "    // --- Cloudflare (isi selepas domain diletak di Cloudflare; biar kosong di komputer sendiri) ---\n"
        . "    'turnstile_site' => '',\n"
        . "    'turnstile_rahsia' => '',\n"
        . "    'hanya_cloudflare' => false, // true = tolak trafik yang tidak melalui Cloudflare\n"
        . "    'cloudflare_tanda' => '',    // nilai header X-Saserco-Asal dari Cloudflare Transform Rule\n"
        . "];\n";
    if (@file_put_contents($sasaran, $isi, LOCK_EX) === false) return null;
    @chmod($sasaran, 0600);
    return $sasaran;
}

$__laluan = laluan_rahsia();
if (!$__laluan && mod_tempatan()) $__laluan = cipta_rahsia_tempatan();
if (!$__laluan) {
    http_response_code(500);
    exit('Konfigurasi tidak lengkap: fail saserco-rahsia.php tidak dijumpai di luar folder web. Rujuk PANDUAN-PUBLISH.txt.');
}
$__r = require $__laluan;
if (!is_array($__r) || empty($__r['kunci']) || empty($__r['kunci_indeks'])) {
    http_response_code(500);
    exit('Fail saserco-rahsia.php tidak sah (kunci tiada).');
}
define('FAIL_RAHSIA', $__laluan);
define('DB_HOST', $__r['db_host'] ?? 'localhost');
define('DB_NAME', $__r['db_name'] ?? 'saserco');
define('DB_USER', $__r['db_user'] ?? 'root');
define('DB_PASS', $__r['db_pass'] ?? '');
define('KUNCI_DATA', base64_decode($__r['kunci']));
define('KUNCI_INDEKS', base64_decode($__r['kunci_indeks']));
// Cloudflare (pilihan) - isi dalam saserco-rahsia.php bila domain sudah melalui Cloudflare
define('TURNSTILE_SITE', (string)($__r['turnstile_site'] ?? ''));
define('TURNSTILE_RAHSIA', (string)($__r['turnstile_rahsia'] ?? ''));
define('HANYA_CLOUDFLARE', !empty($__r['hanya_cloudflare']));
// Tanda rahsia yang Cloudflare letak pada setiap permintaan (Transform Rule: header X-Saserco-Asal)
define('CLOUDFLARE_TANDA', (string)($__r['cloudflare_tanda'] ?? ''));
unset($__r, $__laluan);
if (strlen(KUNCI_DATA) !== 32 || strlen(KUNCI_INDEKS) !== 32) {
    http_response_code(500);
    exit('Kunci dalam saserco-rahsia.php tidak sah.');
}

// Di server awam: jangan papar ralat teknikal kepada pengunjung
if (!mod_tempatan()) {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}
