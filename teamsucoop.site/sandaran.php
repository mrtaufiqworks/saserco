<?php
// Sandaran penuh berencrypt (ZIP AES-256, boleh dibuka dengan 7-Zip / WinRAR)
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();
perlu_sah_semula($_SERVER['REQUEST_METHOD'] === 'GET' ? TEMPOH_SAH_SEMULA : 900);
$pdo = db();
$ralat = '';
$bolehAes = class_exists('ZipArchive') && defined('ZipArchive::EM_AES_256');

function dump_sql(PDO $pdo, string $laluan): void
{
    $f = fopen($laluan, 'wb');
    fwrite($f, "-- Sandaran SASERCO " . date('Y-m-d H:i:s') . "\n-- Data peribadi kekal berencrypt (perlu saserco-rahsia.php yang sama untuk dibaca)\n"
        . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $jadual) {
        $cipta = $pdo->query("SHOW CREATE TABLE `$jadual`")->fetch(PDO::FETCH_NUM)[1];
        fwrite($f, "DROP TABLE IF EXISTS `$jadual`;\n$cipta;\n\n");
        $st = $pdo->query("SELECT * FROM `$jadual`", PDO::FETCH_NUM);
        $kumpulan = [];
        foreach ($st as $baris) {
            $kumpulan[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $baris)) . ')';
            if (count($kumpulan) >= 200) {
                fwrite($f, "INSERT INTO `$jadual` VALUES\n" . implode(",\n", $kumpulan) . ";\n");
                $kumpulan = [];
            }
        }
        if ($kumpulan) fwrite($f, "INSERT INTO `$jadual` VALUES\n" . implode(",\n", $kumpulan) . ";\n");
        fwrite($f, "\n");
    }
    fwrite($f, "SET FOREIGN_KEY_CHECKS=1;\n");
    fclose($f);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    semak_csrf($_POST['csrf'] ?? '');
    $kl = (string)($_POST['kata_laluan_sandaran'] ?? '');
    if (!$bolehAes) {
        $ralat = 'Pelayan ini tidak menyokong ZIP AES-256 (sambungan zip / libzip terlalu lama).';
    } elseif ($kl !== (string)($_POST['kata_laluan_sandaran2'] ?? '')) {
        $ralat = 'Kata laluan sandaran tidak sepadan.';
    } elseif ($e = semak_kata_laluan($kl)) {
        $ralat = 'Kata laluan sandaran: ' . $e;
    } else {
        @set_time_limit(0);
        $tmp = __DIR__ . '/simpanan/tmp';
        if (!is_dir($tmp)) mkdir($tmp, 0700, true);
        $id = bin2hex(random_bytes(8));
        $sql = "$tmp/$id.sql";
        $zipLaluan = "$tmp/$id.zip";
        try {
            dump_sql($pdo, $sql);
            $z = new ZipArchive();
            if ($z->open($zipLaluan, ZipArchive::CREATE | ZipArchive::EXCL) !== true) throw new RuntimeException('Tidak dapat mencipta fail ZIP.');
            $z->setPassword($kl);
            $tambah = function (string $nama) use ($z, $kl) {
                $z->setEncryptionName($nama, ZipArchive::EM_AES_256, $kl);
            };
            $z->addFile($sql, 'saserco.sql');
            $tambah('saserco.sql');
            $z->addFromString('BACA-SAYA.txt', "SANDARAN SASERCO - " . date('d/m/Y h:i A') . "\r\n\r\n"
                . "Kandungan:\r\n- saserco.sql : pangkalan data (import melalui phpMyAdmin)\r\n- simpanan/   : fail dokumen, lampiran & tandatangan (salin ke folder sistem)\r\n\r\n"
                . "PENTING: data peribadi dan fail dalam sandaran ini MASIH BERENCRYPT dengan kunci sistem.\r\n"
                . "Untuk memulihkan, anda MESTI ada fail saserco-rahsia.php yang SAMA. Simpan fail itu berasingan daripada sandaran ini.\r\n");
            $tambah('BACA-SAYA.txt');
            if (!empty($_POST['dengan_fail'])) {
                $asas = realpath(__DIR__ . '/simpanan');
                $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($asas, FilesystemIterator::SKIP_DOTS));
                foreach ($it as $fail) {
                    $p = $fail->getPathname();
                    $rel = 'simpanan/' . str_replace('\\', '/', substr($p, strlen($asas) + 1));
                    if (str_starts_with($rel, 'simpanan/tmp/') || !$fail->isFile()) continue;
                    $z->addFile($p, $rel);
                    $tambah($rel);
                }
            }
            if (!$z->close()) throw new RuntimeException('Gagal menyiapkan ZIP.');
            @unlink($sql);
            $saiz = filesize($zipLaluan);
            audit('SANDARAN', '', (!empty($_POST['dengan_fail']) ? 'DB + fail' : 'DB sahaja') . ', ' . number_format($saiz / 1048576, 1) . ' MB');
            maklum_admin('Sandaran dimuat turun', 'Sandaran penuh SASERCO telah dimuat turun oleh ' . $_SESSION['nama_pengguna']
                . ' pada ' . date('d/m/Y h:i A') . ' dari IP ' . ip_pengguna() . ".\n\nJika ini tidak dijangka, semak Log Audit dan tukar kata laluan.");
            while (ob_get_level()) ob_end_clean();
            header('Content-Type: application/zip');
            header('Content-Length: ' . $saiz);
            header('Content-Disposition: attachment; filename="SASERCO-sandaran-' . date('Ymd-His') . '.zip"');
            header('X-Content-Type-Options: nosniff');
            readfile($zipLaluan);
            @unlink($zipLaluan);
            exit;
        } catch (Throwable $e) {
            @unlink($sql);
            @unlink($zipLaluan);
            error_log('SASERCO sandaran: ' . $e->getMessage());
            audit('SANDARAN_GAGAL', '', mb_substr($e->getMessage(), 0, 200));
            $ralat = 'Sandaran gagal dijana. ' . (mod_tempatan() ? $e->getMessage() : '');
        }
    }
}

$terakhir = $pdo->query("SELECT masa, nama_pengguna FROM audit_log WHERE tindakan = 'SANDARAN' ORDER BY id DESC LIMIT 1")->fetch();
kepala('Sandaran', 'sandaran');
?>
<div class="tajuk-baris"><h1>Sandaran berencrypt</h1></div>
<?php if ($ralat): ?><div class="amaran ralat"><?= h($ralat) ?></div><?php endif; ?>
<?php if (!$bolehAes): ?><div class="amaran ralat">Pelayan ini tidak menyokong ZIP AES-256. Kemas kini PHP ke 8.x dengan sambungan zip.</div><?php endif; ?>
<?php if (peti_aktif()): ?>
  <div class="amaran berjaya">ℹ️ Data sulit ahli (No KP, telefon, alamat, bank, waris) disimpan dalam <b>peti Google Sheets</b> dan disandarkan oleh Google melalui <b>Sejarah versi</b> (Fail → Sejarah versi). Sandaran di sini merangkumi semua data lain, dokumen &amp; lampiran.</div>
<?php endif; ?>
<section class="kad">
  <h2>Muat turun sandaran penuh</h2>
  <p>Sandaran ialah fail <b>ZIP berencrypt AES-256</b> yang boleh dibuka dengan <b>7-Zip</b> atau <b>WinRAR</b> menggunakan kata laluan yang anda tetapkan di bawah.
    Sandaran terakhir: <b><?= $terakhir ? h(date('d/m/Y h:i A', strtotime($terakhir['masa'])) . ' oleh ' . $terakhir['nama_pengguna']) : 'belum pernah' ?></b>.</p>
  <form method="post" class="grid-borang" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <label>Kata laluan sandaran<input type="password" name="kata_laluan_sandaran" required minlength="12" autocomplete="new-password"></label>
    <label>Ulang kata laluan sandaran<input type="password" name="kata_laluan_sandaran2" required minlength="12" autocomplete="new-password"></label>
    <label class="radio penuh-lebar"><input type="checkbox" name="dengan_fail" value="1" checked> Sertakan fail dokumen, lampiran &amp; tandatangan</label>
    <div class="penuh-lebar"><button class="butang" <?= $bolehAes ? '' : 'disabled' ?>>Jana &amp; muat turun sandaran</button></div>
  </form>
</section>
<section class="kad">
  <h2>Amalan sandaran selamat</h2>
  <ul class="kecil">
    <li><b>Dua lapis perlindungan:</b> ZIP dikunci dengan kata laluan sandaran, dan data peribadi di dalamnya masih berencrypt dengan kunci sistem.</li>
    <li>Simpan fail <code>saserco-rahsia.php</code> <b>berasingan</b> daripada sandaran (cth. sandaran di Google Drive, kunci di pendrive). Tanpa kunci, sandaran tidak boleh dibaca — termasuk oleh pencuri.</li>
    <li>Simpan kata laluan sandaran di tempat selamat (cth. pengurus kata laluan). Jika hilang, sandaran tidak boleh dibuka.</li>
    <li>Buat sandaran sekurang-kurangnya sebulan sekali dan selepas setiap mesyuarat agung.</li>
    <li>Setiap muat turun sandaran direkodkan dalam log audit dan semua admin dimaklumkan melalui emel.</li>
  </ul>
</section>
<?php kaki();
