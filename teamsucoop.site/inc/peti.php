<?php
// ================================================================
//  Peti simpanan data sulit di Google Sheets (melalui Apps Script)
//
//  - Data sulit diencrypt DI SINI (enc_ikat, terikat kepada rekod+medan)
//    sebelum dihantar; Google hanya menyimpan kod rawak.
//  - Setiap permintaan ditandatangani HMAC + cap masa + nonce;
//    jawapan peti turut disahkan tandatangannya.
//  - MySQL hanya menyimpan indeks buta (HMAC) untuk carian tepat.
// ================================================================

const PETI_MEDAN = AHLI_SULIT;

function peti_tetapan(): array
{
    static $t = null;
    if ($t !== null) return $t;
    $r = [];
    foreach (db()->query("SELECT kunci, nilai FROM tetapan WHERE kunci IN ('peti_url','peti_rahsia','peti_mod')") as $x) $r[$x['kunci']] = $x['nilai'];
    return $t = [
        'url'    => (string)dec($r['peti_url'] ?? ''),
        'rahsia' => (string)dec($r['peti_rahsia'] ?? ''),
        'mod'    => ($r['peti_mod'] ?? '') === '1',
    ];
}

function peti_dikonfigur(): bool
{
    $t = peti_tetapan();
    return $t['url'] !== '' && $t['rahsia'] !== '';
}

// Peti aktif = data sulit kini disimpan di Google Sheets (selepas pemindahan)
function peti_aktif(): bool
{
    return peti_tetapan()['mod'] && peti_dikonfigur();
}

function peti_cafile(): ?string
{
    foreach ([ini_get('curl.cainfo'), ini_get('openssl.cafile'), dirname(PHP_BINARY, 2) . '/apache/bin/curl-ca-bundle.crt',
              dirname(PHP_BINARY) . '/extras/ssl/cacert.pem'] as $f) {
        if ($f && is_file($f)) return $f;
    }
    return null;
}

// Panggil peti. Lontar RuntimeException jika gagal / jawapan tidak sah.
function peti_panggil(string $op, array $param = [], ?array $tetapan = null): array
{
    $t = $tetapan ?? peti_tetapan();
    if ($t['url'] === '' || $t['rahsia'] === '') throw new RuntimeException('Peti simpanan belum dikonfigurasi.');
    if (!preg_match('#^https://script\.google\.com/macros/s/[A-Za-z0-9_\-]+/exec$#', $t['url']) && !mod_tempatan()) {
        throw new RuntimeException('URL peti tidak sah.');
    }
    $badan = json_encode(['op' => $op] + $param, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $nonce = bin2hex(random_bytes(16));
    $ts = time();
    $mohon = json_encode(['v' => 1, 'ts' => $ts, 'nonce' => $nonce, 'badan' => $badan,
        'sig' => hash_hmac('sha256', "v1\n$ts\n$nonce\n$badan", $t['rahsia'])]);

    $c = curl_init($t['url']);
    $opsyen = [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $mohon,
        CURLOPT_HTTPHEADER     => ['Content-Type: text/plain; charset=utf-8'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,   // Apps Script membalas 302 ke googleusercontent.com
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 45,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_PROTOCOLS      => mod_tempatan() ? (CURLPROTO_HTTPS | CURLPROTO_HTTP) : CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS=> mod_tempatan() ? (CURLPROTO_HTTPS | CURLPROTO_HTTP) : CURLPROTO_HTTPS,
    ];
    if ($ca = peti_cafile()) $opsyen[CURLOPT_CAINFO] = $ca;
    curl_setopt_array($c, $opsyen);
    $jawapan = curl_exec($c);
    $ralat = curl_error($c);
    $kod = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    curl_close($c);
    if ($jawapan === false) throw new RuntimeException('Tidak dapat menghubungi peti Google: ' . $ralat);
    $j = json_decode((string)$jawapan, true);
    if (!is_array($j)) throw new RuntimeException("Jawapan peti tidak sah (HTTP $kod).");
    if (!isset($j['badan'], $j['sig'])) throw new RuntimeException('Peti menolak: ' . ($j['ralat'] ?? 'tidak diketahui'));
    if (!hash_equals(hash_hmac('sha256', "r1\n$nonce\n" . $j['badan'], $t['rahsia']), (string)$j['sig'])) {
        throw new RuntimeException('Tandatangan jawapan peti tidak sah.');
    }
    $hasil = json_decode($j['badan'], true);
    if (!is_array($hasil) || empty($hasil['ok'])) throw new RuntimeException('Peti: ' . ($hasil['ralat'] ?? 'ralat'));
    return $hasil;
}

// ---------------- Rekod ----------------

// Bina sel berencrypt untuk medan yang diberi (null = kosongkan)
function peti_sel(string $id, array $medan): array
{
    $sel = [];
    foreach (PETI_MEDAN as $k) {
        if (!array_key_exists($k, $medan)) continue;
        $v = $medan[$k];
        $v = ($v === null) ? null : trim((string)(adalah_enc($v) ? dec($v) : $v));
        $sel[$k] = ($v === null || $v === '') ? null : enc_ikat($v, "$id|$k");
    }
    return $sel;
}

// Simpan banyak rekod: [[id, medan(teks asal), label], ...]
function peti_simpan_banyak(array $senarai): void
{
    $rekod = [];
    foreach ($senarai as [$id, $medan, $label]) {
        $sel = peti_sel($id, $medan);
        if (!$sel && $label === null) continue;
        $rekod[] = ['id' => $id, 'medan' => (object)$sel] + ($label !== null ? ['label' => (string)$label] : []);
    }
    foreach (array_chunk($rekod, 200) as $k) peti_panggil('simpan', ['rekod' => $k]);
}

function peti_ambil(string $id): array
{
    static $cache = [];
    if (array_key_exists($id, $cache)) return $cache[$id];
    $h = peti_panggil('ambil', ['id' => $id]);
    $out = array_fill_keys(PETI_MEDAN, null);
    foreach ((array)($h['rekod']['medan'] ?? []) as $k => $v) {
        if (in_array($k, PETI_MEDAN, true)) $out[$k] = dec_ikat($v, "$id|$k");
    }
    return $cache[$id] = $out;
}

function peti_padam(string $id): void
{
    peti_panggil('padam', ['id' => $id]);
}

// ---------------- Ahli ----------------

// Ambil subset medan sulit (teks asal) daripada data ahli
function sulit_dari(array $d): array
{
    $s = [];
    foreach (PETI_MEDAN as $k) if (array_key_exists($k, $d)) $s[$k] = adalah_enc($d[$k]) ? dec($d[$k]) : $d[$k];
    return $s;
}

// Sediakan data untuk MySQL. Dalam mod peti, medan sulit dikosongkan (hanya indeks buta disimpan).
function ahli_untuk_mysql(array $d): array
{
    if (!peti_aktif()) return ahli_sedia($d);
    foreach (AHLI_INDEKS as $k => $kb) if (array_key_exists($k, $d)) $d[$kb] = bi($k, adalah_enc($d[$k]) ? dec($d[$k]) : $d[$k]);
    foreach (PETI_MEDAN as $k) if (array_key_exists($k, $d)) $d[$k] = null;
    return $d;
}

// Simpan medan sulit ahli ke peti (tiada kesan jika peti tidak aktif - sudah disimpan berencrypt dalam MySQL)
function ahli_ke_peti(int $id, array $dataAsal, ?string $label = null): void
{
    if (!peti_aktif()) return;
    $s = sulit_dari($dataAsal);
    if ($s || $label !== null) peti_simpan_banyak([["ahli:$id", $s, $label]]);
}

// Rekod ahli lengkap (dengan data sulit). Satu bacaan peti; jika gagal, '_ralat_peti' diisi.
function ahli_penuh(array $r): array
{
    if (!peti_aktif()) return ahli_dec($r);
    try {
        foreach (peti_ambil('ahli:' . (int)$r['id']) as $k => $v) $r[$k] = $v;
    } catch (Throwable $e) {
        error_log('SASERCO peti: ' . $e->getMessage());
        foreach (PETI_MEDAN as $k) $r[$k] = null;
        $r['_ralat_peti'] = $e->getMessage();
    }
    return $r;
}

// ---------------- Borang ----------------

// Bahagian data borang untuk MySQL: dalam mod peti, medan sulit dibuang (hanya senarai medan yang diisi disimpan)
function borang_data_mysql(array $d): string
{
    if (peti_aktif()) {
        $d['_ada'] = array_values(array_filter(PETI_MEDAN, fn($k) => trim((string)($d[$k] ?? '')) !== ''));
        foreach (PETI_MEDAN as $k) unset($d[$k]);
    }
    return enc(json_encode($d, JSON_UNESCAPED_UNICODE));
}

function borang_ke_peti(int $id, array $d, ?string $label = null): void
{
    if (!peti_aktif()) return;
    $s = [];
    foreach (PETI_MEDAN as $k) $s[$k] = trim((string)($d[$k] ?? '')) === '' ? null : $d[$k];
    peti_simpan_banyak([["borang:$id", $s, $label]]);
}

function amaran_peti(array $r): string
{
    return empty($r['_ralat_peti']) ? '' : '<div class="amaran ralat">⚠️ Data sulit tidak dapat dimuat dari peti Google: ' . h($r['_ralat_peti']) . '</div>';
}
