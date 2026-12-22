<?php
// ================================================================
//  Fail Dokumen: folder bersarang & fail (disimpan di simpanan/dokumen)
//  Folder hanya wujud dalam pangkalan data; fail fizikal disimpan rata
//  ikut tahun/bulan, jadi namakan semula & pindah tidak menyentuh cakera.
// ================================================================

// Sambungan yang tidak dibenarkan (skrip/boleh laksana)
const SAMBUNGAN_DISEKAT = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps', 'exe', 'msi', 'bat', 'cmd',
    'com', 'scr', 'ps1', 'vbs', 'vbe', 'wsf', 'wsh', 'sh', 'cgi', 'htaccess', 'htpasswd', 'dll', 'jar'];
// Boleh dipaparkan terus oleh pelayar (dihantar inline)
const PAPAR_TERUS = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
    'gif' => 'image/gif', 'webp' => 'image/webp', 'bmp' => 'image/bmp', 'ico' => 'image/x-icon', 'svg' => 'image/svg+xml',
    'txt' => 'text/plain', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/mp4', 'm4v' => 'video/mp4',
    'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'm4a' => 'audio/mp4', 'aac' => 'audio/aac', 'ogg' => 'audio/ogg', 'oga' => 'audio/ogg'];

// Jenis pemapar pratonton ikut sambungan
function jenis_pratonton(string $nama): string
{
    $e = sambungan($nama);
    $peta = [
        'pdf' => ['pdf'],
        'imej' => ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'ico', 'svg'],
        'video' => ['mp4', 'webm', 'mov', 'm4v'],
        'audio' => ['mp3', 'wav', 'm4a', 'aac', 'ogg', 'oga'],
        'word' => ['docx', 'docm', 'dotx'],
        'excel' => ['xlsx', 'xlsm', 'xls', 'xlsb', 'ods', 'csv', 'tsv'],
        'ppt' => ['pptx', 'ppsx'],
        'teks' => ['txt', 'md', 'log', 'json', 'xml', 'html', 'htm', 'css', 'js', 'ini', 'sql', 'yml', 'yaml', 'vcf'],
        'zip' => ['zip'],
    ];
    foreach ($peta as $jenis => $senarai) {
        if (in_array($e, $senarai, true)) return $jenis;
    }
    return 'tiada';
}

function dir_dokumen(): string
{
    return __DIR__ . '/../simpanan/dokumen';
}

function bersih_nama(string $n): string
{
    $n = trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', '_', $n));
    $n = trim($n, ". ");
    return mb_substr($n, 0, 200);
}

function sambungan(string $nama): string
{
    return strtolower(pathinfo($nama, PATHINFO_EXTENSION));
}

// Laluan breadcrumb dari akar ke folder
function laluan_folder(?int $id): array
{
    $laluan = [];
    $st = db()->prepare('SELECT id, parent_id, nama FROM dokumen_folder WHERE id = ?');
    $had = 50;
    while ($id && $had--) {
        $st->execute([$id]);
        $f = $st->fetch();
        if (!$f) break;
        array_unshift($laluan, $f);
        $id = $f['parent_id'] ? (int)$f['parent_id'] : null;
    }
    return $laluan;
}

function semua_folder(): array
{
    return db()->query('SELECT id, parent_id, nama FROM dokumen_folder ORDER BY nama')->fetchAll();
}

// Senarai rata bertakuk untuk pilihan "Pindah ke"
function pokok_folder(?int $parent = null, int $aras = 0, ?array $semua = null): array
{
    $semua ??= semua_folder();
    $out = [];
    foreach ($semua as $f) {
        if ((int)$f['parent_id'] === (int)$parent && ($parent !== null || $f['parent_id'] === null)) {
            $out[] = ['id' => (int)$f['id'], 'nama' => $f['nama'], 'aras' => $aras];
            $out = array_merge($out, pokok_folder((int)$f['id'], $aras + 1, $semua));
        }
    }
    return $out;
}

function keturunan_folder(int $id): array
{
    $semua = semua_folder();
    $hasil = [];
    $baris = [$id];
    while ($baris) {
        $semasa = array_shift($baris);
        foreach ($semua as $f) {
            if ((int)$f['parent_id'] === $semasa) {
                $hasil[] = (int)$f['id'];
                $baris[] = (int)$f['id'];
            }
        }
    }
    return $hasil;
}

// Nama unik dalam folder: "Laporan.pdf" -> "Laporan (2).pdf"
function nama_unik(?int $folder, string $nama, string $jenis, int $kecuali = 0): string
{
    $jadual = $jenis === 'folder' ? 'dokumen_folder' : 'dokumen_fail';
    $kol = $jenis === 'folder' ? 'parent_id' : 'folder_id';
    $st = db()->prepare("SELECT LOWER(nama) FROM $jadual WHERE " . ($folder ? "$kol = ?" : "$kol IS NULL") . ' AND id <> ?');
    $st->execute($folder ? [$folder, $kecuali] : [$kecuali]);
    $ada = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
    if (!isset($ada[mb_strtolower($nama)])) return $nama;
    $ext = $jenis === 'fail' ? sambungan($nama) : '';
    $asas = $ext !== '' ? mb_substr($nama, 0, -(mb_strlen($ext) + 1)) : $nama;
    for ($i = 2; $i < 1000; $i++) {
        $calon = $asas . " ($i)" . ($ext !== '' ? ".$ext" : '');
        if (!isset($ada[mb_strtolower($calon)])) return $calon;
    }
    return $asas . ' (' . uniqid() . ')' . ($ext !== '' ? ".$ext" : '');
}

// Cari atau cipta subfolder (untuk muat naik folder)
function folder_anak(?int $parent, string $nama): int
{
    $nama = bersih_nama($nama) ?: 'Folder';
    $st = db()->prepare('SELECT id FROM dokumen_folder WHERE ' . ($parent ? 'parent_id = ?' : 'parent_id IS NULL') . ' AND nama = ? LIMIT 1');
    $st->execute($parent ? [$parent, $nama] : [$nama]);
    if ($id = $st->fetchColumn()) return (int)$id;
    db()->prepare('INSERT INTO dokumen_folder (parent_id, nama) VALUES (?, ?)')->execute([$parent, $nama]);
    return (int)db()->lastInsertId();
}

function padam_fail_fizikal(array $fail): void
{
    $p = dir_dokumen() . '/' . $fail['fail'];
    if (is_file($p)) @unlink($p);
}

// Padam folder bersama semua kandungan
function padam_folder(int $id): array
{
    $ids = array_merge([$id], keturunan_folder($id));
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT * FROM dokumen_fail WHERE folder_id IN ($in)");
    $st->execute($ids);
    $fail = $st->fetchAll();
    foreach ($fail as $f) padam_fail_fizikal($f);
    db()->prepare("DELETE FROM dokumen_fail WHERE folder_id IN ($in)")->execute($ids);
    db()->prepare("DELETE FROM dokumen_folder WHERE id IN ($in)")->execute($ids);
    return [count($ids), count($fail)];
}

function saiz_mesra($b): string
{
    $b = (float)$b;
    if ($b < 1024) return (int)$b . ' B';
    if ($b < 1048576) return number_format($b / 1024, 0) . ' KB';
    if ($b < 1073741824) return number_format($b / 1048576, 1) . ' MB';
    return number_format($b / 1073741824, 2) . ' GB';
}

function had_muat_naik(): int
{
    $tukar = function ($v) {
        $v = trim((string)$v);
        $n = (float)$v;
        switch (strtolower(substr($v, -1))) {
            case 'g': $n *= 1024;
            case 'm': $n *= 1024;
            case 'k': $n *= 1024;
        }
        return (int)$n;
    };
    return min($tukar(ini_get('upload_max_filesize')), $tukar(ini_get('post_max_size')));
}

// Lencana jenis fail: [label, kelas warna]
function lencana_fail(string $nama): array
{
    $e = sambungan($nama);
    $peta = [
        'pdf' => 'pdf', 'doc' => 'word', 'docx' => 'word', 'odt' => 'word', 'rtf' => 'word',
        'xls' => 'excel', 'xlsx' => 'excel', 'xlsm' => 'excel', 'csv' => 'excel', 'ods' => 'excel',
        'ppt' => 'ppt', 'pptx' => 'ppt', 'odp' => 'ppt',
        'png' => 'img', 'jpg' => 'img', 'jpeg' => 'img', 'gif' => 'img', 'webp' => 'img', 'svg' => 'img', 'heic' => 'img',
        'zip' => 'zip', 'rar' => 'zip', '7z' => 'zip',
        'mp4' => 'media', 'mov' => 'media', 'mp3' => 'media', 'm4a' => 'media',
    ];
    return [strtoupper($e ?: 'FAIL'), $peta[$e] ?? 'lain'];
}
