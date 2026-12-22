<?php
/**
 * ZZ: Sediakan pangkalan data zz_saserco dengan DATA DUMMY (dijalankan oleh zz_setup.bat).
 * Semua ahli, No. KP, telefon, akaun bank adalah rekaan.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$web = __DIR__ . '/teamsucoop.site';
require $web . '/config.php';
require_once $web . '/inc/keselamatan.php';

$KL = 'Demo-Koperasi-2027!';
$TOTP = 'JBSWY3DPEHPK3PXP'; // rahsia 2FA demo (masukkan sekali ke Google/Microsoft Authenticator)

$pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
// Skema asas (sama seperti install.php sistem asal)
$pdo->exec("CREATE TABLE IF NOT EXISTS pengguna (id INT AUTO_INCREMENT PRIMARY KEY, nama_pengguna VARCHAR(50) NOT NULL UNIQUE, kata_laluan VARCHAR(255) NOT NULL, nama_penuh VARCHAR(150) NOT NULL, dicipta DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE IF NOT EXISTS ahli (
    id INT AUTO_INCREMENT PRIMARY KEY, no_anggota VARCHAR(30) NULL UNIQUE, nama VARCHAR(200) NOT NULL, perujuk VARCHAR(200) NULL, alamat TEXT NULL,
    tahun_spm SMALLINT NULL, batch VARCHAR(100) NULL, emel TEXT NULL, telefon TEXT NULL, no_kp TEXT NULL, jantina VARCHAR(20) NULL,
    negeri_lahir VARCHAR(60) NULL, warganegara VARCHAR(60) NULL, nama_bank VARCHAR(100) NULL, no_akaun_bank TEXT NULL, waris_nama TEXT NULL,
    waris_kp TEXT NULL, waris_telefon TEXT NULL, waris_hubungan VARCHAR(60) NULL, tarikh_daftar DATE NULL, tarikh_lulus DATE NULL,
    jumlah_bayaran DECIMAL(12,2) NULL, tarikh_bayaran DATE NULL, yuran_pendaftaran DECIMAL(12,2) NULL, syer_asal DECIMAL(12,2) NULL,
    tarikh_bayaran_syer DATE NULL, syer_tambahan DECIMAL(12,2) NULL, status VARCHAR(30) NOT NULL DEFAULT 'Aktif',
    dicipta DATETIME DEFAULT CURRENT_TIMESTAMP, dikemaskini DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    no_kp_bi CHAR(32) NULL, telefon_bi CHAR(32) NULL, emel_bi CHAR(32) NULL,
    INDEX idx_no_kp_bi (no_kp_bi), INDEX idx_telefon_bi (telefon_bi), INDEX idx_emel_bi (emel_bi), INDEX idx_nama (nama), INDEX idx_batch (batch)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE IF NOT EXISTS rekod_tahunan (id INT AUTO_INCREMENT PRIMARY KEY, ahli_id INT NOT NULL, tahun SMALLINT NOT NULL, syer_1jan DECIMAL(12,2) NULL,
    syer_30jun DECIMAL(12,2) NULL, syer_31dis DECIMAL(12,2) NULL, dividen DECIMAL(12,2) NULL, honorarium DECIMAL(12,2) NULL, simpanan_31dis DECIMAL(12,2) NULL,
    jumlah_syer_simpanan DECIMAL(12,2) NULL, UNIQUE KEY uniq_ahli_tahun (ahli_id, tahun),
    CONSTRAINT fk_rekod_ahli FOREIGN KEY (ahli_id) REFERENCES ahli(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE IF NOT EXISTS tetapan_tahunan (tahun SMALLINT PRIMARY KEY, kadar_dividen DECIMAL(5,2) NULL, jumlah_honorarium_alk DECIMAL(12,2) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE IF NOT EXISTS log_import (id INT AUTO_INCREMENT PRIMARY KEY, nama_fail VARCHAR(255) NOT NULL, pengguna_id INT NULL, masa DATETIME DEFAULT CURRENT_TIMESTAMP,
    baru INT NOT NULL DEFAULT 0, dikemaskini INT NOT NULL DEFAULT 0, dilangkau INT NOT NULL DEFAULT 0, ralat INT NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE IF NOT EXISTS tetapan (kunci VARCHAR(50) PRIMARY KEY, nilai TEXT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("INSERT IGNORE INTO tetapan (kunci, nilai) VALUES ('kripto_versi', '1')");
$st = $pdo->prepare('INSERT INTO pengguna (nama_pengguna, kata_laluan, nama_penuh) VALUES (?,?,?)');
$st->execute(['admin_demo', hash_kata_laluan($KL), 'SETIAUSAHA DEMO']);
$st->execute(['pemerhati_demo', hash_kata_laluan($KL), 'PEMERHATI DEMO']);

// Muatkan sistem penuh (CLI): db() menjalankan migrasi (jadual mesyuarat, surat, minit, keselamatan, dll.)
require $web . '/inc/db.php';
db();
$p = db();
$p->prepare("UPDATE pengguna SET peranan = ?, aktif = 1, totp_rahsia = ?, totp_aktif = 1 WHERE nama_pengguna = ?")->execute(['admin', enc($TOTP), 'admin_demo']);
$p->prepare("UPDATE pengguna SET peranan = ?, aktif = 1, totp_rahsia = ?, totp_aktif = 1 WHERE nama_pengguna = ?")->execute(['pemerhati', enc($TOTP), 'pemerhati_demo']);

// Ahli dummy
$nama = ['AHMAD FAIZAL BIN CONTOH', 'NUR SYAHIRAH BINTI DEMO', 'MUHAMMAD IQBAL BIN UJIAN', 'SITI KHADIJAH BINTI SAMPEL', 'HAFIZUL RAHMAN BIN REKAAN',
         'AINUL MARDHIAH BINTI CONTOH', 'KHAIRUL ANUAR BIN DEMO', 'FARAH NADIA BINTI UJIAN', 'ZULKIFLI BIN SAMPEL', 'NURUL IZZAH BINTI REKAAN'];
$negeri = ['Selangor', 'Johor', 'Kedah', 'Perak', 'Kelantan', 'Pahang', 'Melaka', 'Sabah', 'Sarawak', 'Terengganu'];
$kol = null;
foreach ($nama as $i => $n) {
    $d = ahli_sedia([
        'no_anggota' => sprintf('KSB(1)01-%03d', $i + 1), 'nama' => $n, 'perujuk' => 'ADMIN DEMO',
        'alamat' => 'No. ' . ($i + 1) . ', Jalan Contoh ' . ($i + 3) . ', Taman Demo, 43000 Kajang', 'tahun_spm' => 2010 + ($i % 6),
        'batch' => 'BATCH ' . (2010 + ($i % 6)), 'emel' => 'ahli' . ($i + 1) . '@demo.local', 'telefon' => '01' . (2 + $i % 7) . '-' . (3000000 + $i * 1234),
        'no_kp' => sprintf('9%d0%d%02d-10-%04d', $i % 9, ($i % 9) + 1, 10 + $i, 1000 + $i), 'jantina' => $i % 2 ? 'Perempuan' : 'Lelaki',
        'negeri_lahir' => $negeri[$i], 'warganegara' => 'Malaysia', 'nama_bank' => 'BANK DEMO BERHAD', 'no_akaun_bank' => '1234' . str_pad((string)($i * 7919), 8, '0', STR_PAD_LEFT),
        'waris_nama' => 'WARIS ' . explode(' ', $n)[0] . ' (DEMO)', 'waris_kp' => sprintf('6%d0101-10-%04d', $i % 9, 5000 + $i), 'waris_telefon' => '019-' . (8000000 + $i),
        'waris_hubungan' => 'Ibu', 'tarikh_daftar' => date('Y-m-d', strtotime('2024-01-15 +' . ($i * 20) . ' days')),
        'tarikh_lulus' => date('Y-m-d', strtotime('2024-02-01 +' . ($i * 20) . ' days')), 'jumlah_bayaran' => 150 + $i * 10,
        'tarikh_bayaran' => date('Y-m-d', strtotime('2024-01-20 +' . ($i * 20) . ' days')), 'yuran_pendaftaran' => 50, 'syer_asal' => 100 + $i * 10,
        'syer_tambahan' => $i % 3 ? 0 : 200, 'status' => $i === 9 ? 'Tidak Aktif' : 'Aktif',
    ]);
    $c = array_keys($d);
    $p->prepare('INSERT INTO ahli (`' . implode('`,`', $c) . '`) VALUES (' . implode(',', array_fill(0, count($c), '?')) . ')')->execute(array_values($d));
    $id = (int)$p->lastInsertId();
    foreach ([2024, 2025] as $th) {
        $syer = 100 + $i * 10 + ($th - 2024) * 50;
        $p->prepare('INSERT INTO rekod_tahunan (ahli_id, tahun, syer_1jan, syer_30jun, syer_31dis, dividen, honorarium, simpanan_31dis, jumlah_syer_simpanan) VALUES (?,?,?,?,?,?,?,?,?)')
          ->execute([$id, $th, $syer, $syer, $syer + 50, round(($syer + 50) * 0.05, 2), 0, 20 * $i, $syer + 50 + 20 * $i]);
    }
}
$p->exec("INSERT INTO tetapan_tahunan (tahun, kadar_dividen, jumlah_honorarium_alk) VALUES (2024, 5.00, 1200.00), (2025, 5.50, 1500.00)");

$info = "SASERCO - akaun DEMO (localhost, data dummy)\nLaman: http://localhost/zz_saserco/teamsucoop.site/\n\n"
      . "Admin     : admin_demo / $KL\nPemerhati : pemerhati_demo / $KL\n\n"
      . "2FA (wajib): dalam Google/Microsoft Authenticator pilih 'Masukkan kunci persediaan' dan taip: $TOTP\n"
      . "(rahsia 2FA demo ini sama untuk kedua-dua akaun demo)\n";
file_put_contents(__DIR__ . '/zz_LOGIN-INFO.txt', $info);
echo $info;
