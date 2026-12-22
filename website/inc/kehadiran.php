<?php
// ================================================================
//  Kehadiran mesyuarat & elaun kehadiran
// ================================================================
require_once __DIR__ . '/notis.php';
require_once __DIR__ . '/minit.php';

const MOD_HADIR = ['Fizikal', 'Dalam Talian', 'Tidak Hadir'];

// Kadar elaun semasa (disimpan dalam jadual tetapan)
function kadar_elaun(): array
{
    return [
        'Fizikal'      => (float)(tetapan('elaun_fizikal') ?? 0),
        'Dalam Talian' => (float)(tetapan('elaun_talian') ?? 0),
        'Tidak Hadir'  => 0.0,
    ];
}

function simpan_kadar_elaun(float $fizikal, float $talian): void
{
    $st = db()->prepare('INSERT INTO tetapan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)');
    $st->execute(['elaun_fizikal', number_format(max(0, $fizikal), 2, '.', '')]);
    $st->execute(['elaun_talian', number_format(max(0, $talian), 2, '.', '')]);
}

function muat_kehadiran(int $mesyuaratId): array
{
    $st = db()->prepare('SELECT * FROM kehadiran_mesyuarat WHERE mesyuarat_id = ? ORDER BY susunan, id');
    $st->execute([$mesyuaratId]);
    return $st->fetchAll();
}

// Mod lalai mengikut tatacara mesyuarat
function mod_lalai(?string $tatacara): string
{
    return $tatacara === 'Dalam Talian' ? 'Dalam Talian' : 'Fizikal';
}

// Senarai cadangan untuk mesyuarat yang belum direkod: minit -> mesyuarat lepas (jenis sama) -> senarai ALK
// Pulangkan [senarai, sumber]
function calon_kehadiran(array $m): array
{
    $pdo = db();
    $kadar = kadar_elaun();
    $mod = mod_lalai($m['tatacara'] ?? null);
    $baris = function (array $o, string $mod) use ($kadar) {
        return ['nama' => trim((string)($o['nama'] ?? '')), 'no_anggota' => trim((string)($o['no'] ?? $o['no_anggota'] ?? '')),
                'mod' => $mod, 'elaun' => $kadar[$mod], 'dibayar' => 0, 'tarikh_bayar' => null, 'catatan' => ''];
    };
    // 1. Minit mesyuarat ini
    $st = $pdo->prepare('SELECT kehadiran FROM minit WHERE mesyuarat_id = ? ORDER BY id DESC LIMIT 1');
    $st->execute([$m['id']]);
    if ($kh = $st->fetchColumn()) {
        $kh = json_selamat($kh, []);
        $out = [];
        foreach ($kh['hadir'] ?? [] as $o) if (trim((string)($o['nama'] ?? '')) !== '') $out[] = $baris($o, $mod);
        foreach ($kh['tidak'] ?? [] as $o) if (trim((string)($o['nama'] ?? '')) !== '') $out[] = $baris($o, 'Tidak Hadir');
        if ($out) return [$out, 'minit mesyuarat ini'];
    }
    // 2. Mesyuarat terdahulu (jenis sama) yang sudah direkod
    $st = $pdo->prepare('SELECT k.nama, k.no_anggota FROM kehadiran_mesyuarat k
        WHERE k.mesyuarat_id = (SELECT m2.id FROM mesyuarat m2 JOIN kehadiran_mesyuarat k2 ON k2.mesyuarat_id = m2.id
            WHERE m2.jenis = ? AND m2.id <> ? ORDER BY m2.tarikh DESC, m2.id DESC LIMIT 1)
        ORDER BY k.susunan, k.id');
    $st->execute([$m['jenis'], $m['id']]);
    if ($r = $st->fetchAll()) return [array_map(fn($o) => $baris($o, $mod), $r), 'mesyuarat terdahulu'];
    // 3. Senarai Anggota Lembaga lalai
    if (($m['jenis'] ?? '') === 'ALK') return [array_map(fn($o) => $baris($o, $mod), ALK_LALAI), 'senarai Anggota Lembaga'];
    return [[], ''];
}

// Ringkasan elaun belum dibayar (untuk peringatan)
function elaun_belum_dibayar(): array
{
    $r = db()->query("SELECT COUNT(*) n, COALESCE(SUM(elaun), 0) jumlah, COUNT(DISTINCT mesyuarat_id) mesy
        FROM kehadiran_mesyuarat WHERE dibayar = 0 AND elaun > 0 AND cara_hadir <> 'Tidak Hadir'")->fetch();
    return ['bil' => (int)$r['n'], 'jumlah' => (float)$r['jumlah'], 'mesyuarat' => (int)$r['mesy']];
}

function label_mesyuarat(array $m): string
{
    return (JENIS_MESYUARAT[$m['jenis']][0] ?? $m['jenis']) . ' Bil ' . (int)$m['bil'] . '/' . (int)$m['tahun'];
}

// ---------------- Peringatan emel kepada Bendahari ----------------
function emel_bendahari(): array
{
    $v = (string)dec(tetapan('emel_bendahari') ?? '');
    return array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', $v)), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
}

function simpan_emel_bendahari(string $senarai): ?string
{
    $e = array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', $senarai)), fn($x) => $x !== ''));
    foreach ($e as $x) if (!filter_var($x, FILTER_VALIDATE_EMAIL)) return "Emel tidak sah: $x";
    if (count($e) > 5) return 'Maksimum 5 alamat emel.';
    db()->prepare('INSERT INTO tetapan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)')
        ->execute(['emel_bendahari', $e ? enc(implode(', ', $e)) : '']);
    return null;
}

// Senarai elaun belum dibayar, dikumpul mengikut mesyuarat. $mesyuaratId = null untuk semua.
function senarai_belum_dibayar(?int $mesyuaratId = null): array
{
    $sql = "SELECT k.*, m.jenis, m.bil, m.tahun, m.tarikh FROM kehadiran_mesyuarat k JOIN mesyuarat m ON m.id = k.mesyuarat_id
        WHERE k.dibayar = 0 AND k.elaun > 0 AND k.cara_hadir <> 'Tidak Hadir'" . ($mesyuaratId ? ' AND k.mesyuarat_id = ?' : '') . '
        ORDER BY m.tarikh, m.id, k.susunan, k.id';
    $st = db()->prepare($sql);
    $st->execute($mesyuaratId ? [$mesyuaratId] : []);
    $kump = [];
    foreach ($st as $r) $kump[$r['mesyuarat_id']][] = $r;
    return $kump;
}

// Hantar emel peringatan. Pulangkan [ok, mesej]
function hantar_peringatan_bendahari(?int $mesyuaratId = null, string $nota = ''): array
{
    $ke = emel_bendahari();
    if (!$ke) return [false, 'Emel Bendahari belum ditetapkan.'];
    if (!smtp_sedia()) return [false, 'Emel notifikasi (SMTP) belum ditetapkan di Tetapan.'];
    $kump = senarai_belum_dibayar($mesyuaratId);
    if (!$kump) return [false, 'Tiada elaun kehadiran yang belum dibayar.'];

    $jumlah = 0.0;
    $bil = 0;
    $isi = "Peringatan: elaun kehadiran mesyuarat berikut BELUM DIBAYAR.\n";
    if (trim($nota) !== '') $isi .= "\nNota: " . trim($nota) . "\n";
    foreach ($kump as $rows) {
        $m = $rows[0];
        $sub = 0.0;
        $isi .= "\n" . str_repeat('-', 60) . "\n" . label_mesyuarat($m) . ' - ' . tarikh_ms($m['tarikh']) . "\n" . str_repeat('-', 60) . "\n";
        foreach ($rows as $i => $r) {
            $isi .= sprintf("%2d. %-38s %-14s RM %8s\n", $i + 1, mb_strimwidth($r['nama'], 0, 38, '…'), $r['cara_hadir'], number_format((float)$r['elaun'], 2));
            if ($r['no_anggota']) $isi .= '    ' . $r['no_anggota'] . "\n";
            $sub += (float)$r['elaun'];
            $bil++;
        }
        $isi .= sprintf("%56s RM %8s\n", 'Jumlah:', number_format($sub, 2));
        $jumlah += $sub;
    }
    $isi .= "\nJUMLAH KESELURUHAN BELUM DIBAYAR: RM " . number_format($jumlah, 2) . " ($bil kehadiran, " . count($kump) . " mesyuarat)\n"
        . "\nSelepas pembayaran dibuat, sila maklumkan kepada Setiausaha supaya status dikemas kini dalam sistem."
        . "\n\nDihantar oleh: " . ($_SESSION['nama_penuh'] ?? '') . ' (' . ($_SESSION['nama_pengguna'] ?? '') . ')';
    $subjek = '[' . NAMA_SISTEM . '] Peringatan elaun kehadiran belum dibayar - RM ' . number_format($jumlah, 2);

    $gagal = [];
    $isi = "Assalamualaikum dan salam sejahtera,\n\n" . $isi . "\n\n--\nPeringatan automatik " . NAMA_SISTEM . ' (' . NAMA_KOPERASI . ").\nJangan balas emel ini.";
    foreach ($ke as $e) if ($r = hantar_emel($e, $subjek, $isi)) $gagal[] = "$e ($r)";
    audit('PERINGATAN_ELAUN', $mesyuaratId ? "mesyuarat id=$mesyuaratId" : 'semua', 'RM ' . number_format($jumlah, 2) . ", $bil kehadiran, kepada " . count($ke) . ' penerima' . ($gagal ? ', GAGAL ' . count($gagal) : ''));
    if ($gagal) return [false, 'Gagal dihantar kepada: ' . implode('; ', $gagal)];
    return [true, 'Peringatan dihantar kepada ' . implode(', ', $ke) . ' (RM ' . number_format($jumlah, 2) . ", $bil kehadiran)."];
}
