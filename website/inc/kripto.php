<?php
// ================================================================
//  Encryption data & fail (AES-256-GCM, OpenSSL)
//
//  Medan:  "enc:v1:" + base64(iv[12] + tag[16] + ciphertext)
//  Indeks buta (blind index): HMAC-SHA256 nilai ternormal -> carian tepat
//          No KP / telefon / emel tanpa mendedahkan nilai sebenar.
//  Fail:   "SSRCENC1" + cebisan [panjang(4) + iv(12) + tag(16) + data]
//          setiap cebisan 1MB, dengan nombor cebisan & penanda akhir dalam AAD
//          (tidak boleh disusun semula / dipotong) dan boleh dibaca dari tengah
//          (untuk video / audio).
//  Kunci datang dari fail saserco-rahsia.php (lihat config.php).
// ================================================================

const AWALAN_ENC = 'enc:v1:';
const FAIL_MAGIC = 'SSRCENC1';
const SAIZ_CEBISAN = 1048576;

// Medan ahli yang diencrypt & medan yang ada indeks buta
const AHLI_SULIT = ['no_kp', 'telefon', 'emel', 'alamat', 'no_akaun_bank', 'waris_nama', 'waris_kp', 'waris_telefon'];
const AHLI_INDEKS = ['no_kp' => 'no_kp_bi', 'telefon' => 'telefon_bi', 'emel' => 'emel_bi'];

function enc($teks): ?string
{
    if ($teks === null) return null;
    $teks = (string)$teks;
    if ($teks === '' || str_starts_with($teks, AWALAN_ENC)) return $teks;
    $iv = random_bytes(12);
    $tag = '';
    $c = openssl_encrypt($teks, 'aes-256-gcm', KUNCI_DATA, OPENSSL_RAW_DATA, $iv, $tag, 'saserco', 16);
    if ($c === false) throw new RuntimeException('Encryption gagal.');
    return AWALAN_ENC . base64_encode($iv . $tag . $c);
}

function dec($nilai): ?string
{
    if ($nilai === null) return null;
    $nilai = (string)$nilai;
    if (!str_starts_with($nilai, AWALAN_ENC)) return $nilai; // data lama / biasa
    $b = base64_decode(substr($nilai, strlen(AWALAN_ENC)), true);
    if ($b === false || strlen($b) < 28) return '[data rosak]';
    $p = openssl_decrypt(substr($b, 28), 'aes-256-gcm', KUNCI_DATA, OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16), 'saserco');
    return $p === false ? '[tidak dapat dinyahsulit - kunci salah?]' : $p;
}

// Encryption terikat (v2): AAD mengandungi rujukan rekod & medan, supaya nilai
// tidak boleh dipindah/ditukar antara rekod atau lajur (cth. dalam Google Sheets).
const AWALAN_ENC2 = 'enc:v2:';

function enc_ikat(?string $teks, string $ikatan): ?string
{
    if ($teks === null || $teks === '') return null;
    $iv = random_bytes(12);
    $tag = '';
    $c = openssl_encrypt($teks, 'aes-256-gcm', KUNCI_DATA, OPENSSL_RAW_DATA, $iv, $tag, 'saserco|' . $ikatan, 16);
    if ($c === false) throw new RuntimeException('Encryption gagal.');
    return AWALAN_ENC2 . base64_encode($iv . $tag . $c);
}

// Pulangkan teks asal, null jika kosong; lontar ralat jika diusik / bukan milik rekod ini
function dec_ikat(?string $nilai, string $ikatan): ?string
{
    if ($nilai === null || $nilai === '') return null;
    if (!str_starts_with($nilai, AWALAN_ENC2)) throw new RuntimeException('Format data peti tidak sah.');
    $b = base64_decode(substr($nilai, strlen(AWALAN_ENC2)), true);
    if ($b === false || strlen($b) < 28) throw new RuntimeException('Data peti rosak.');
    $p = openssl_decrypt(substr($b, 28), 'aes-256-gcm', KUNCI_DATA, OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16), 'saserco|' . $ikatan);
    if ($p === false) throw new RuntimeException('Data peti telah diusik atau dipindah dari rekod lain.');
    return $p;
}

function adalah_enc($nilai): bool
{
    return is_string($nilai) && str_starts_with($nilai, AWALAN_ENC);
}

// Nilai ternormal untuk indeks buta
function normal_indeks(string $jenis, ?string $v): ?string
{
    $v = trim((string)$v);
    if ($v === '') return null;
    switch ($jenis) {
        case 'no_kp':
            $d = preg_replace('/\D/', '', $v);
            return $d !== '' ? $d : mb_strtoupper($v);
        case 'telefon':
            $d = preg_replace('/\D/', '', $v);
            if (str_starts_with($d, '60') && strlen($d) >= 11) $d = '0' . substr($d, 2);
            return $d !== '' ? $d : null;
        case 'emel':
            return mb_strtolower($v);
    }
    return $v;
}

function bi(string $jenis, ?string $v): ?string
{
    $n = normal_indeks($jenis, $v);
    return $n === null ? null : substr(hash_hmac('sha256', $jenis . '|' . $n, KUNCI_INDEKS), 0, 32);
}

// Sediakan data ahli sebelum simpan: encrypt medan sulit + kira indeks buta
function ahli_sedia(array $d): array
{
    foreach (AHLI_INDEKS as $k => $kb) {
        if (array_key_exists($k, $d)) $d[$kb] = bi($k, adalah_enc($d[$k]) ? dec($d[$k]) : $d[$k]);
    }
    foreach (AHLI_SULIT as $k) {
        if (array_key_exists($k, $d) && $d[$k] !== null && $d[$k] !== '') $d[$k] = enc($d[$k]);
    }
    return $d;
}

// Nyahsulit rekod ahli selepas baca dari DB
function ahli_dec(array $r): array
{
    foreach (AHLI_SULIT as $k) {
        if (array_key_exists($k, $r)) $r[$k] = dec($r[$k]);
    }
    return $r;
}

// ---------------- Fail ----------------

function aad_cebisan(int $i, bool $akhir): string
{
    return FAIL_MAGIC . pack('N', $i) . ($akhir ? "\x01" : "\x00");
}

function fail_sulit(string $laluan): bool
{
    clearstatcache(true, $laluan);
    if (!is_file($laluan) || filesize($laluan) < strlen(FAIL_MAGIC)) return false;
    $f = fopen($laluan, 'rb');
    $m = fread($f, strlen(FAIL_MAGIC));
    fclose($f);
    return $m === FAIL_MAGIC;
}

// Encrypt fail $sumber -> $sasaran (berstrim, ingatan rendah)
function encrypt_fail(string $sumber, string $sasaran): void
{
    $in = fopen($sumber, 'rb');
    $out = fopen($sasaran, 'wb');
    if (!$in || !$out) throw new RuntimeException('Tidak dapat buka fail untuk encryption.');
    fwrite($out, FAIL_MAGIC);
    $i = 0;
    $semasa = fread($in, SAIZ_CEBISAN);
    while (true) {
        $seterus = feof($in) ? '' : fread($in, SAIZ_CEBISAN);
        $akhir = ($seterus === '' || $seterus === false);
        $iv = random_bytes(12);
        $tag = '';
        $c = openssl_encrypt((string)$semasa, 'aes-256-gcm', KUNCI_DATA, OPENSSL_RAW_DATA, $iv, $tag, aad_cebisan($i, $akhir), 16);
        if ($c === false) throw new RuntimeException('Encryption fail gagal.');
        fwrite($out, pack('N', strlen($c)) . $iv . $tag . $c);
        if ($akhir) break;
        $semasa = $seterus;
        $i++;
    }
    fclose($in);
    fclose($out);
}

// Encrypt fail di tempatnya (untuk fail sedia ada)
function encrypt_fail_di_tempat(string $laluan): bool
{
    if (!is_file($laluan) || fail_sulit($laluan)) return false;
    $tmp = $laluan . '.enc-tmp';
    encrypt_fail($laluan, $tmp);
    if (!@rename($tmp, $laluan)) {
        @unlink($laluan);
        rename($tmp, $laluan);
    }
    return true;
}

// Saiz asal (plaintext) fail berencrypt
function saiz_asal_fail(string $laluan): int
{
    if (!fail_sulit($laluan)) return (int)filesize($laluan);
    clearstatcache(true, $laluan);
    $badan = filesize($laluan) - strlen(FAIL_MAGIC);
    $n = intdiv($badan + SAIZ_CEBISAN + 32 - 1, SAIZ_CEBISAN + 32);
    return max(0, $badan - $n * 32);
}

// Keluarkan bait $mula..$akhir (plaintext) dari fail berencrypt kepada $tulis()
function strim_nyahsulit(string $laluan, int $mula, int $akhir, callable $tulis): void
{
    $f = fopen($laluan, 'rb');
    $i = intdiv($mula, SAIZ_CEBISAN);
    fseek($f, strlen(FAIL_MAGIC) + $i * (SAIZ_CEBISAN + 32));
    $pos = $i * SAIZ_CEBISAN;
    while ($pos <= $akhir) {
        $kepala = fread($f, 32);
        if (strlen($kepala) < 32) throw new RuntimeException('Fail berencrypt tidak lengkap.');
        $panjang = unpack('N', substr($kepala, 0, 4))[1];
        $c = $panjang > 0 ? fread($f, $panjang) : '';
        $iv = substr($kepala, 4, 12);
        $tag = substr($kepala, 16, 16);
        $p = openssl_decrypt($c, 'aes-256-gcm', KUNCI_DATA, OPENSSL_RAW_DATA, $iv, $tag, aad_cebisan($i, false));
        $akhirFail = false;
        if ($p === false) {
            $p = openssl_decrypt($c, 'aes-256-gcm', KUNCI_DATA, OPENSSL_RAW_DATA, $iv, $tag, aad_cebisan($i, true));
            $akhirFail = true;
        }
        if ($p === false) throw new RuntimeException('Fail tidak dapat dinyahsulit (kunci salah atau fail rosak).');
        $dari = max(0, $mula - $pos);
        $hingga = min(strlen($p), $akhir - $pos + 1);
        if ($hingga > $dari) $tulis(substr($p, $dari, $hingga - $dari));
        $pos += strlen($p);
        $i++;
        if ($akhirFail) break;
    }
    fclose($f);
}

// Nyahsulit seluruh fail ke fail sementara (cth. untuk ZipArchive). Pulangkan laluan sementara.
function nyahsulit_ke_sementara(string $laluan): string
{
    $tmp = tempnam(sys_get_temp_dir(), 'ssr');
    if (!fail_sulit($laluan)) {
        copy($laluan, $tmp);
        return $tmp;
    }
    $out = fopen($tmp, 'wb');
    strim_nyahsulit($laluan, 0, PHP_INT_MAX - 1, function ($b) use ($out) { fwrite($out, $b); });
    fclose($out);
    return $tmp;
}

// Hantar fail (sulit atau biasa) ke pelayar dengan sokongan Range
function hantar_fail(string $laluan, string $mime, string $nama, bool $inline, bool $csp = true): void
{
    while (ob_get_level()) ob_end_clean(); // strim terus, tanpa penimbal
    $sulit = fail_sulit($laluan);
    $saiz = $sulit ? saiz_asal_fail($laluan) : (int)filesize($laluan);
    $mula = 0;
    $akhir = $saiz - 1;
    if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $r) && $saiz > 0) {
        if ($r[1] === '' && $r[2] !== '') $mula = max(0, $saiz - (int)$r[2]);
        else { $mula = (int)$r[1]; if ($r[2] !== '') $akhir = min($akhir, (int)$r[2]); }
        if ($mula > $akhir || $mula >= $saiz) { http_response_code(416); header("Content-Range: bytes */$saiz"); exit; }
        http_response_code(206);
        header("Content-Range: bytes $mula-$akhir/$saiz");
    }
    $nama = str_replace(['"', "\r", "\n"], '', $nama);
    header('Accept-Ranges: bytes');
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . max(0, $akhir - $mula + 1));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, private, no-transform'); // fail sulit tidak disimpan dalam cache pelayar
    if ($csp) header("Content-Security-Policy: default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; sandbox");
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^\x20-\x7E]/', '_', $nama) . '"; filename*=UTF-8\'\'' . rawurlencode($nama));
    if ($saiz === 0) return;
    while (ob_get_level()) ob_end_clean();
    if ($sulit) {
        strim_nyahsulit($laluan, $mula, $akhir, function ($b) { echo $b; @flush(); });
        return;
    }
    $fp = fopen($laluan, 'rb');
    fseek($fp, $mula);
    $baki = $akhir - $mula + 1;
    while ($baki > 0 && !feof($fp)) {
        $bahan = fread($fp, (int)min(1048576, $baki));
        echo $bahan;
        $baki -= strlen($bahan);
        @flush();
    }
    fclose($fp);
}
