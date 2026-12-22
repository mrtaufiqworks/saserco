<?php
// ================================================================
//  Resit pendaftaran anggota - dijana terus dari rekod ahli
//  No resit = No Anggota; Fi Masuk = Yuran Pendaftaran; Syer Minimum = Syer Asal
// ================================================================
require_once __DIR__ . '/notis.php';

// Item resit bagi seorang ahli. Pulangkan null jika tiada maklumat bayaran.
function data_resit(array $a): ?array
{
    $item = [];
    if ($a['yuran_pendaftaran'] !== null && $a['yuran_pendaftaran'] !== '') $item[] = ['FI MASUK', (float)$a['yuran_pendaftaran']];
    if ($a['syer_asal'] !== null && $a['syer_asal'] !== '') $item[] = ['SYER MINIMUM', (float)$a['syer_asal']];
    if (!$item && $a['jumlah_bayaran'] !== null && $a['jumlah_bayaran'] !== '') $item[] = ['BAYARAN PENDAFTARAN', (float)$a['jumlah_bayaran']];
    if (!$item) return null;
    $tarikh = $a['tarikh_bayaran'] ?: ($a['tarikh_lulus'] ?: $a['tarikh_daftar']);
    return [
        'item' => $item,
        'jumlah' => array_sum(array_column($item, 1)),
        'tarikh' => $tarikh,
        'no' => $a['no_anggota'] ?: ('ID-' . $a['id']),
    ];
}

function rm_resit(float $n): string
{
    return 'RM' . number_format($n, 2);
}

// Tarikh gaya resit asal: "19 Jul 2026"
function tarikh_resit(?string $d): string
{
    return $d && ($t = strtotime($d)) ? date('j M Y', $t) : '';
}

// Nama fail PDF: "KSB104-054 - NAMA AHLI"
function nama_fail_resit(array $a): string
{
    $no = str_replace(['(', ')'], '', (string)($a['no_anggota'] ?: 'RESIT'));
    return trim(preg_replace('/[\\\\\/:*?"<>|]+/', '', $no . ' - ' . mb_strtoupper((string)$a['nama'])));
}

// Nilai bayaran lalai untuk ahli baharu (dari tetapan)
function bayaran_lalai(): array
{
    $fi = (float)tetapan('fi_masuk');
    $syer = (float)tetapan('syer_minimum');
    return ['yuran_pendaftaran' => $fi, 'syer_asal' => $syer, 'jumlah_bayaran' => $fi + $syer];
}
