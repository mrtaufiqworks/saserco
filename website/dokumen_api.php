<?php
// Tindakan Fail Dokumen (JSON): cipta_folder, muat_naik, namakan, pindah, padam
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/dokumen.php';
header('Content-Type: application/json; charset=utf-8');

function balas(array $d, int $kod = 200): void
{
    http_response_code($kod);
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($_SESSION['user_id'])) balas(['ok' => false, 'mesej' => 'Sesi tamat. Sila log masuk semula.'], 401);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') balas(['ok' => false, 'mesej' => 'Kaedah tidak sah.'], 405);
// fail terlalu besar: PHP buang semua data POST
if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    balas(['ok' => false, 'mesej' => 'Muat naik melebihi had pelayan (' . saiz_mesra(had_muat_naik()) . ').'], 413);
}
if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) balas(['ok' => false, 'mesej' => 'Token tidak sah. Muat semula halaman.'], 403);

$pdo = db();
$tindakan = $_POST['tindakan'] ?? '';
$folder = (int)($_POST['folder'] ?? 0) ?: null;

function folder_wujud(?int $id): bool
{
    if (!$id) return true;
    $st = db()->prepare('SELECT 1 FROM dokumen_folder WHERE id = ?');
    $st->execute([$id]);
    return (bool)$st->fetchColumn();
}
if (!folder_wujud($folder)) balas(['ok' => false, 'mesej' => 'Folder tidak dijumpai.'], 404);

switch ($tindakan) {
    case 'cipta_folder':
        $nama = bersih_nama((string)($_POST['nama'] ?? ''));
        if ($nama === '') balas(['ok' => false, 'mesej' => 'Nama folder diperlukan.']);
        $nama = nama_unik($folder, $nama, 'folder');
        $pdo->prepare('INSERT INTO dokumen_folder (parent_id, nama) VALUES (?, ?)')->execute([$folder, $nama]);
        balas(['ok' => true, 'mesej' => "Folder \"$nama\" dicipta.", 'id' => (int)$pdo->lastInsertId()]);

    case 'muat_naik':
        $f = $_FILES['fail'] ?? null;
        if (!$f || !is_array($f['name'])) balas(['ok' => false, 'mesej' => 'Tiada fail diterima.']);
        $laluanRelatif = (array)($_POST['laluan'] ?? []);
        $diterima = []; $ditolak = [];
        $sub = date('Y/m');
        $dir = dir_dokumen() . '/' . $sub;
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) balas(['ok' => false, 'mesej' => 'Tidak dapat cipta folder simpanan.']);
        foreach ($f['name'] as $i => $namaAsal) {
            $nama = bersih_nama(basename(str_replace('\\', '/', (string)$namaAsal)));
            if ($f['error'][$i] === UPLOAD_ERR_INI_SIZE || $f['error'][$i] === UPLOAD_ERR_FORM_SIZE) { $ditolak[] = "$nama (terlalu besar)"; continue; }
            if ($f['error'][$i] !== UPLOAD_ERR_OK || $nama === '') { $ditolak[] = ($nama ?: 'fail') . ' (gagal dimuat naik)'; continue; }
            $ext = sambungan($nama);
            if (in_array($ext, SAMBUNGAN_DISEKAT, true)) { $ditolak[] = "$nama (jenis fail tidak dibenarkan)"; continue; }

            // muat naik folder: cipta subfolder mengikut laluan relatif
            $sasaran = $folder;
            $rel = trim(str_replace('\\', '/', (string)($laluanRelatif[$i] ?? '')), '/');
            if ($rel !== '' && str_contains($rel, '/')) {
                $bahagian = explode('/', $rel);
                array_pop($bahagian); // nama fail
                foreach ($bahagian as $b) {
                    if ($b === '' || $b === '.' || $b === '..') continue;
                    $sasaran = folder_anak($sasaran, $b);
                }
            }

            $simpan = bin2hex(random_bytes(12)) . ($ext !== '' ? '.' . $ext : '');
            // jenis MIME dikesan dari fail asal, kemudian fail disimpan berencrypt
            $mime = function_exists('mime_content_type') ? (@mime_content_type($f['tmp_name'][$i]) ?: null) : null;
            try {
                if (!is_uploaded_file($f['tmp_name'][$i])) throw new RuntimeException('bukan fail muat naik');
                encrypt_fail($f['tmp_name'][$i], "$dir/$simpan");
            } catch (Throwable $e) {
                @unlink("$dir/$simpan");
                $ditolak[] = "$nama (tidak dapat disimpan)";
                continue;
            }
            @unlink($f['tmp_name'][$i]);
            $namaAkhir = nama_unik($sasaran, $nama, 'fail');
            $pdo->prepare('INSERT INTO dokumen_fail (folder_id, nama, fail, jenis_mime, saiz, pengguna_id) VALUES (?,?,?,?,?,?)')
                ->execute([$sasaran, $namaAkhir, "$sub/$simpan", $mime, (int)$f['size'][$i], $_SESSION['user_id']]);
            $diterima[] = $namaAkhir;
        }
        balas(['ok' => (bool)$diterima, 'diterima' => $diterima, 'ditolak' => $ditolak,
               'mesej' => count($diterima) . ' fail dimuat naik.' . ($ditolak ? ' Ditolak: ' . implode(', ', $ditolak) : '')]);

    case 'namakan':
        $jenis = $_POST['jenis'] === 'folder' ? 'folder' : 'fail';
        $id = (int)($_POST['id'] ?? 0);
        $nama = bersih_nama((string)($_POST['nama'] ?? ''));
        if ($nama === '') balas(['ok' => false, 'mesej' => 'Nama diperlukan.']);
        $jadual = $jenis === 'folder' ? 'dokumen_folder' : 'dokumen_fail';
        $kol = $jenis === 'folder' ? 'parent_id' : 'folder_id';
        $st = $pdo->prepare("SELECT * FROM $jadual WHERE id = ?");
        $st->execute([$id]);
        $r = $st->fetch();
        if (!$r) balas(['ok' => false, 'mesej' => 'Item tidak dijumpai.']);
        if ($jenis === 'fail') {
            // kekalkan sambungan asal jika pengguna tidak menaipnya
            $extAsal = sambungan($r['nama']);
            if ($extAsal !== '' && sambungan($nama) !== $extAsal) $nama .= '.' . $extAsal;
            if (in_array(sambungan($nama), SAMBUNGAN_DISEKAT, true)) balas(['ok' => false, 'mesej' => 'Sambungan fail tidak dibenarkan.']);
        }
        $nama = nama_unik($r[$kol] ? (int)$r[$kol] : null, $nama, $jenis, $id);
        $pdo->prepare("UPDATE $jadual SET nama = ? WHERE id = ?")->execute([$nama, $id]);
        balas(['ok' => true, 'mesej' => "Dinamakan semula kepada \"$nama\"."]);

    case 'pindah':
    case 'padam':
        $folderIds = array_values(array_filter(array_map('intval', (array)($_POST['folder_ids'] ?? []))));
        $failIds = array_values(array_filter(array_map('intval', (array)($_POST['fail_ids'] ?? []))));
        if (!$folderIds && !$failIds) balas(['ok' => false, 'mesej' => 'Tiada item dipilih.']);

        if ($tindakan === 'padam') {
            $bf = 0; $bfail = 0;
            foreach ($folderIds as $fid) { [$a, $b] = padam_folder($fid); $bf += $a; $bfail += $b; }
            foreach ($failIds as $id) {
                $st = $pdo->prepare('SELECT * FROM dokumen_fail WHERE id = ?');
                $st->execute([$id]);
                if ($r = $st->fetch()) { padam_fail_fizikal($r); $pdo->prepare('DELETE FROM dokumen_fail WHERE id = ?')->execute([$id]); $bfail++; }
            }
            balas(['ok' => true, 'mesej' => ($bf ? "$bf folder dan " : '') . "$bfail fail dipadam."]);
        }

        $ke = (int)($_POST['ke'] ?? 0) ?: null;
        if (!folder_wujud($ke)) balas(['ok' => false, 'mesej' => 'Folder destinasi tidak dijumpai.']);
        foreach ($folderIds as $fid) {
            if ($ke && ($fid === $ke || in_array($ke, keturunan_folder($fid), true))) {
                balas(['ok' => false, 'mesej' => 'Folder tidak boleh dipindah ke dalam dirinya sendiri atau subfoldernya.']);
            }
        }
        foreach ($folderIds as $fid) {
            $st = $pdo->prepare('SELECT nama FROM dokumen_folder WHERE id = ?');
            $st->execute([$fid]);
            if (($n = $st->fetchColumn()) !== false) {
                $pdo->prepare('UPDATE dokumen_folder SET parent_id = ?, nama = ? WHERE id = ?')->execute([$ke, nama_unik($ke, $n, 'folder', $fid), $fid]);
            }
        }
        foreach ($failIds as $id) {
            $st = $pdo->prepare('SELECT nama FROM dokumen_fail WHERE id = ?');
            $st->execute([$id]);
            if (($n = $st->fetchColumn()) !== false) {
                $pdo->prepare('UPDATE dokumen_fail SET folder_id = ?, nama = ? WHERE id = ?')->execute([$ke, nama_unik($ke, $n, 'fail', $id), $id]);
            }
        }
        balas(['ok' => true, 'mesej' => (count($folderIds) + count($failIds)) . ' item dipindahkan.']);
}
balas(['ok' => false, 'mesej' => 'Tindakan tidak dikenali.'], 400);
