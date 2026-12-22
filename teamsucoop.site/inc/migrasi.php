<?php
// Jadual tambahan yang dicipta secara automatik (untuk sistem yang sudah dipasang).
function migrasi(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS tetapan (
        kunci VARCHAR(50) PRIMARY KEY,
        nilai TEXT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS mesyuarat (
        id INT AUTO_INCREMENT PRIMARY KEY,
        jenis VARCHAR(10) NOT NULL,
        bil INT NOT NULL,
        tahun SMALLINT NOT NULL,
        rujukan VARCHAR(100) NULL,
        tarikh_notis DATE NULL,
        tarikh DATE NULL,
        masa_mula TIME NULL,
        masa_tamat TIME NULL,
        tempat VARCHAR(255) NULL,
        tatacara VARCHAR(30) NULL,
        pautan VARCHAR(255) NULL,
        tarikh_akhir_agenda DATE NULL,
        penerima VARCHAR(255) NULL,
        sapaan VARCHAR(50) NULL,
        ayat_kehadiran TEXT NULL,
        pnt_nama VARCHAR(150) NULL,
        pnt_no_anggota VARCHAR(30) NULL,
        pnt_jawatan VARCHAR(100) NULL,
        sk TEXT NULL,
        tandatangan TINYINT(1) NOT NULL DEFAULT 1,
        status VARCHAR(20) NOT NULL DEFAULT 'Draf',
        dicipta DATETIME DEFAULT CURRENT_TIMESTAMP,
        dikemaskini DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_bil (jenis, bil, tahun),
        INDEX idx_tarikh (tarikh)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS mesyuarat_agenda (
        id INT AUTO_INCREMENT PRIMARY KEY,
        mesyuarat_id INT NOT NULL,
        susunan INT NOT NULL,
        perkara TEXT NOT NULL,
        CONSTRAINT fk_agenda_mesyuarat FOREIGN KEY (mesyuarat_id) REFERENCES mesyuarat(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS surat (
        id INT AUTO_INCREMENT PRIMARY KEY,
        bil INT NOT NULL,
        tahun SMALLINT NOT NULL,
        rujukan VARCHAR(100) NULL,
        tarikh DATE NULL,
        kategori VARCHAR(60) NULL,
        ahli_id INT NULL,
        penerima TEXT NULL,
        sapaan VARCHAR(60) NULL,
        tajuk TEXT NULL,
        pembuka TEXT NULL,
        penutup TEXT NULL,
        salam VARCHAR(100) NULL,
        pnt_nama VARCHAR(150) NULL,
        pnt_no_anggota VARCHAR(30) NULL,
        pnt_jawatan VARCHAR(100) NULL,
        sk TEXT NULL,
        tandatangan TINYINT(1) NOT NULL DEFAULT 1,
        status VARCHAR(20) NOT NULL DEFAULT 'Draf',
        dicipta DATETIME DEFAULT CURRENT_TIMESTAMP,
        dikemaskini DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_bil_surat (bil, tahun),
        INDEX idx_tarikh_surat (tarikh)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS surat_blok (
        id INT AUTO_INCREMENT PRIMARY KEY,
        surat_id INT NOT NULL,
        susunan INT NOT NULL,
        jenis VARCHAR(20) NOT NULL,
        kandungan TEXT NOT NULL,
        CONSTRAINT fk_blok_surat FOREIGN KEY (surat_id) REFERENCES surat(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS minit (
        id INT AUTO_INCREMENT PRIMARY KEY,
        mesyuarat_id INT NULL,
        jenis VARCHAR(10) NOT NULL,
        bil INT NOT NULL,
        tahun SMALLINT NOT NULL,
        penggal VARCHAR(20) NULL,
        rujukan VARCHAR(150) NULL,
        tajuk TEXT NULL,
        tarikh DATE NULL,
        masa_mula TIME NULL,
        masa_tamat TIME NULL,
        tempat VARCHAR(255) NULL,
        tatacara VARCHAR(30) NULL,
        kehadiran LONGTEXT NULL,
        agenda LONGTEXT NULL,
        penutup TEXT NULL,
        sedia_nama VARCHAR(150) NULL,
        sedia_jawatan VARCHAR(100) NULL,
        sedia_no VARCHAR(30) NULL,
        sah_nama VARCHAR(150) NULL,
        sah_jawatan VARCHAR(100) NULL,
        sah_no VARCHAR(30) NULL,
        tandatangan TINYINT(1) NOT NULL DEFAULT 0,
        status VARCHAR(20) NOT NULL DEFAULT 'Draf',
        dicipta DATETIME DEFAULT CURRENT_TIMESTAMP,
        dikemaskini DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_minit (jenis, bil, tahun),
        INDEX idx_minit_mesyuarat (mesyuarat_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS borang (
        id INT AUTO_INCREMENT PRIMARY KEY,
        no_daftar VARCHAR(30) NOT NULL UNIQUE,
        jenis VARCHAR(20) NOT NULL,
        tarikh_terima DATE NULL,
        cara_terima VARCHAR(30) NULL,
        ahli_id INT NULL,
        nama VARCHAR(200) NULL,
        data LONGTEXT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'Baru',
        catatan TEXT NULL,
        tarikh_keputusan DATE NULL,
        rujukan_keputusan VARCHAR(150) NULL,
        hasil TEXT NULL,
        dicipta DATETIME DEFAULT CURRENT_TIMESTAMP,
        dikemaskini DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_borang_status (status),
        INDEX idx_borang_ahli (ahli_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS borang_lampiran (
        id INT AUTO_INCREMENT PRIMARY KEY,
        borang_id INT NOT NULL,
        nama_asal VARCHAR(255) NOT NULL,
        fail VARCHAR(255) NOT NULL,
        jenis_mime VARCHAR(100) NULL,
        saiz INT NULL,
        dicipta DATETIME DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_lampiran_borang FOREIGN KEY (borang_id) REFERENCES borang(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS dokumen_folder (
        id INT AUTO_INCREMENT PRIMARY KEY,
        parent_id INT NULL,
        nama VARCHAR(200) NOT NULL,
        dicipta DATETIME DEFAULT CURRENT_TIMESTAMP,
        dikemaskini DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_folder_parent (parent_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS dokumen_fail (
        id INT AUTO_INCREMENT PRIMARY KEY,
        folder_id INT NULL,
        nama VARCHAR(255) NOT NULL,
        fail VARCHAR(255) NOT NULL,
        jenis_mime VARCHAR(150) NULL,
        saiz BIGINT NOT NULL DEFAULT 0,
        pengguna_id INT NULL,
        dicipta DATETIME DEFAULT CURRENT_TIMESTAMP,
        dikemaskini DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_fail_folder (folder_id),
        INDEX idx_fail_nama (nama)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS cubaan_log_masuk (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ip VARCHAR(45) NOT NULL,
        nama_pengguna VARCHAR(100) NULL,
        masa DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_cubaan_ip (ip, masa),
        INDEX idx_cubaan_nama (nama_pengguna, masa)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Kehadiran mesyuarat & elaun
    $pdo->exec("CREATE TABLE IF NOT EXISTS kehadiran_mesyuarat (
        id INT AUTO_INCREMENT PRIMARY KEY,
        mesyuarat_id INT NOT NULL,
        susunan INT NOT NULL DEFAULT 0,
        nama VARCHAR(150) NOT NULL,
        no_anggota VARCHAR(30) NULL,
        cara_hadir VARCHAR(20) NOT NULL DEFAULT 'Fizikal',
        elaun DECIMAL(10,2) NOT NULL DEFAULT 0,
        dibayar TINYINT(1) NOT NULL DEFAULT 0,
        tarikh_bayar DATE NULL,
        catatan VARCHAR(255) NULL,
        INDEX idx_kh_mesy (mesyuarat_id),
        INDEX idx_kh_bayar (dibayar)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    migrasi_kripto($pdo);
    migrasi_keselamatan($pdo);
}

// ----------------------------------------------------------------
//  Pengguna berperanan, 2FA, audit, peranti dikenali
// ----------------------------------------------------------------
function migrasi_keselamatan(PDO $pdo): void
{
    if ($pdo->query("SELECT nilai FROM tetapan WHERE kunci = 'skema_keselamatan'")->fetchColumn() === '1') return;
    if (!$pdo->query("SHOW TABLES LIKE 'pengguna'")->fetch()) return;
    $lajur = [];
    foreach ($pdo->query('SHOW COLUMNS FROM pengguna') as $c) $lajur[$c['Field']] = true;
    $tambah = [
        'peranan'            => "VARCHAR(20) NOT NULL DEFAULT 'admin'",
        'emel'               => 'TEXT NULL',
        'aktif'              => 'TINYINT(1) NOT NULL DEFAULT 1',
        'totp_rahsia'        => 'TEXT NULL',
        'totp_aktif'         => 'TINYINT(1) NOT NULL DEFAULT 0',
        'totp_langkah_akhir' => 'BIGINT NULL',
        'kod_pemulihan'      => 'TEXT NULL',
        'sesi_token'         => 'CHAR(64) NULL',
        'perlu_tukar_kl'     => 'TINYINT(1) NOT NULL DEFAULT 0',
        'kata_laluan_ditukar'=> 'DATETIME NULL',
        'log_masuk_akhir'    => 'DATETIME NULL',
        'ip_akhir'           => 'VARCHAR(45) NULL',
    ];
    foreach ($tambah as $k => $def) {
        if (!isset($lajur[$k])) $pdo->exec("ALTER TABLE pengguna ADD `$k` $def");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS audit_log (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        masa DATETIME NOT NULL,
        pengguna_id INT NULL,
        nama_pengguna VARCHAR(100) NOT NULL DEFAULT '',
        ip VARCHAR(45) NOT NULL DEFAULT '',
        ua VARCHAR(255) NULL,
        tindakan VARCHAR(60) NOT NULL,
        sasaran VARCHAR(190) NOT NULL DEFAULT '',
        butiran TEXT NULL,
        hash_sebelum CHAR(64) NOT NULL,
        hash CHAR(64) NOT NULL,
        INDEX idx_audit_masa (masa),
        INDEX idx_audit_pengguna (pengguna_id),
        INDEX idx_audit_tindakan (tindakan)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS peranti_dikenali (
        id INT AUTO_INCREMENT PRIMARY KEY,
        pengguna_id INT NOT NULL,
        token_hash CHAR(64) NOT NULL,
        ua VARCHAR(255) NULL,
        ip VARCHAR(45) NULL,
        pertama DATETIME DEFAULT CURRENT_TIMESTAMP,
        terakhir DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_peranti (pengguna_id, token_hash)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Encrypt tandatangan digital sedia ada
    $tt = $pdo->query("SELECT nilai FROM tetapan WHERE kunci = 'tandatangan'")->fetchColumn() ?: 'simpanan/surat/tandatangan.png';
    $p = __DIR__ . '/../' . $tt;
    if (str_starts_with($tt, 'simpanan/') && is_file($p)) encrypt_fail_di_tempat($p);
    $pdo->exec("INSERT INTO tetapan (kunci, nilai) VALUES ('skema_keselamatan', '1') ON DUPLICATE KEY UPDATE nilai = '1'");
}

// ----------------------------------------------------------------
//  Encryption data & fail sedia ada (sekali sahaja, idempoten)
// ----------------------------------------------------------------
function migrasi_kripto(PDO $pdo): void
{
    $versi = $pdo->query("SELECT nilai FROM tetapan WHERE kunci = 'kripto_versi'")->fetchColumn();
    if ($versi === '1') return;
    if (!$pdo->query("SHOW TABLES LIKE 'ahli'")->fetch()) return; // belum dipasang

    if ((int)$pdo->query("SELECT GET_LOCK('saserco_migrasi_kripto', 60)")->fetchColumn() !== 1) return;
    try {
        $versi = $pdo->query("SELECT nilai FROM tetapan WHERE kunci = 'kripto_versi'")->fetchColumn();
        if ($versi === '1') return;
        @set_time_limit(0);

        // 1. Lajur: medan sulit -> TEXT, tambah lajur indeks buta
        $lajur = [];
        foreach ($pdo->query('SHOW COLUMNS FROM ahli') as $c) $lajur[$c['Field']] = strtolower($c['Type']);
        $indeks = [];
        foreach ($pdo->query('SHOW INDEX FROM ahli') as $i) $indeks[$i['Key_name']] = true;
        if (isset($indeks['idx_kp'])) $pdo->exec('ALTER TABLE ahli DROP INDEX idx_kp');
        foreach (AHLI_SULIT as $k) {
            if (isset($lajur[$k]) && !str_contains($lajur[$k], 'text')) $pdo->exec("ALTER TABLE ahli MODIFY `$k` TEXT NULL");
        }
        foreach (AHLI_INDEKS as $kb) {
            if (!isset($lajur[$kb])) $pdo->exec("ALTER TABLE ahli ADD `$kb` CHAR(32) NULL, ADD INDEX idx_$kb (`$kb`)");
        }

        // 2. Encrypt rekod ahli
        $kol = implode(', ', array_map(fn($k) => "`$k`", AHLI_SULIT));
        $baris = $pdo->query("SELECT id, $kol FROM ahli")->fetchAll();
        $pdo->beginTransaction();
        foreach ($baris as $r) {
            $id = $r['id'];
            unset($r['id']);
            $s = ahli_sedia($r);
            $set = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($s)));
            $pdo->prepare("UPDATE ahli SET $set WHERE id = ?")->execute([...array_values($s), $id]);
        }
        // 3. Encrypt data borang
        foreach ($pdo->query("SELECT id, data FROM borang WHERE data IS NOT NULL AND data NOT LIKE 'enc:v1:%'")->fetchAll() as $b) {
            $pdo->prepare('UPDATE borang SET data = ? WHERE id = ?')->execute([enc($b['data']), $b['id']]);
        }
        $pdo->commit();

        // 4. Encrypt fail sedia ada (lampiran borang & Fail Dokumen)
        $simpanan = __DIR__ . '/../simpanan/';
        foreach ($pdo->query('SELECT fail FROM borang_lampiran') as $f) encrypt_fail_di_tempat($simpanan . $f['fail']);
        foreach ($pdo->query('SELECT fail FROM dokumen_fail') as $f) encrypt_fail_di_tempat($simpanan . 'dokumen/' . $f['fail']);

        // 5. Pindah tandatangan digital dari assets/ (awam) ke simpanan/ (dilindungi)
        $tt = $pdo->query("SELECT nilai FROM tetapan WHERE kunci = 'tandatangan'")->fetchColumn();
        $akar = __DIR__ . '/../';
        if (!is_dir($akar . 'simpanan/surat')) @mkdir($akar . 'simpanan/surat', 0775, true);
        if ($tt === false) {
            if (is_file($akar . 'assets/surat/tandatangan.png') && !is_file($akar . 'simpanan/surat/tandatangan.png')) {
                @rename($akar . 'assets/surat/tandatangan.png', $akar . 'simpanan/surat/tandatangan.png');
            }
        } elseif (str_starts_with((string)$tt, 'assets/') && is_file($akar . $tt)) {
            $baru = 'simpanan/surat/' . basename($tt);
            if (@rename($akar . $tt, $akar . $baru)) {
                $pdo->prepare("UPDATE tetapan SET nilai = ? WHERE kunci = 'tandatangan'")->execute([$baru]);
            }
        }

        $pdo->exec("INSERT INTO tetapan (kunci, nilai) VALUES ('kripto_versi', '1') ON DUPLICATE KEY UPDATE nilai = '1'");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('saserco_migrasi_kripto')");
    }
}
