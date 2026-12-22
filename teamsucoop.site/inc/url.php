<?php
// ================================================================
//  URL bersih: /minit, /ahli_lihat?id=5 (tanpa ".php")
//  Kod sistem kekal menggunakan nama fail; penapis ini menukar
//  setiap pautan, borang, sumber gambar dan arahan "Location"
//  kepada bentuk bersih sebelum dihantar ke pelayar.
//  .htaccess memadankan /nama -> nama.php di pelayan.
// ================================================================

function url_halaman(): array
{
    static $h = null;
    if ($h !== null) return $h;
    $h = [];
    foreach (glob(dirname(__DIR__) . '/*.php') ?: [] as $f) $h[basename($f, '.php')] = true;
    unset($h['config'], $h['install']);
    return $h;
}

// "minit_borang.php?id=3" -> "minit_borang?id=3"; "dashboard.php" -> "dashboard"; luar sistem tidak disentuh
function url_bersih(string $u): string
{
    if (!preg_match('#^(\./)?([a-z0-9_]+)\.php(?=$|[?\#])(.*)$#i', $u, $m)) return $u;
    if (!isset(url_halaman()[$m[2]])) return $u;
    return ($m[2] === 'index' ? './' : $m[2]) . $m[3];
}

function url_tapis_html(string $html): string
{
    if (!str_contains($html, '.php')) return $html;
    $nama = implode('|', array_map(fn($n) => preg_quote($n, '#'), array_keys(url_halaman())));
    if ($nama === '') return $html;
    // Didahului oleh petikan / = / ( / ' (atribut HTML & rentetan JS), diikuti ? " ' # atau &
    return preg_replace_callback('#(?<=["\'=(\s])(' . $nama . ')\.php(?=[?"\'\#&<\s)])#', function ($m) {
        return $m[1] === 'index' ? './' : $m[1];
    }, $html) ?? $html;
}

function url_mula(): void
{
    if (PHP_SAPI === 'cli' || !empty($GLOBALS['URL_BERSIH_MATI'])) return;
    // Arahan Location
    header_register_callback(function () {
        foreach (headers_list() as $h) {
            if (stripos($h, 'Location:') === 0) {
                $u = trim(substr($h, 9));
                $b = url_bersih($u);
                if ($b !== $u) header('Location: ' . $b, true);
            }
        }
    });
    // Kandungan HTML sahaja (bukan JSON, fail, gambar, Word)
    ob_start(function (string $buf, int $fasa) {
        foreach (headers_list() as $h) {
            if (stripos($h, 'Content-Type:') === 0 && stripos($h, 'text/html') === false) return $buf;
        }
        return url_tapis_html($buf);
    });
}
