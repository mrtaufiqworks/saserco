<?php
// ================================================================
//  Notifikasi emel melalui SMTP (cth. emel Namecheap Private Email)
//  Kata laluan SMTP disimpan berencrypt dalam jadual tetapan.
// ================================================================

function tetapan_smtp(): array
{
    $t = [];
    foreach (db()->query("SELECT kunci, nilai FROM tetapan WHERE kunci LIKE 'smtp\\_%'") as $r) $t[$r['kunci']] = $r['nilai'];
    return [
        'host'   => $t['smtp_host'] ?? '',
        'port'   => (int)($t['smtp_port'] ?? 465),
        'aman'   => $t['smtp_aman'] ?? 'ssl',          // ssl (465) | tls (587)
        'user'   => $t['smtp_pengguna'] ?? '',
        'kata'   => isset($t['smtp_kata']) ? (string)dec($t['smtp_kata']) : '',
        'dari'   => $t['smtp_dari'] ?? '',
        'nama'   => $t['smtp_nama'] ?? 'SASERCO',
    ];
}

// Petunjuk punca jika sambungan gagal (cth. nama pelayan menghala ke Cloudflare)
function diagnosis_smtp(string $host): string
{
    if (in_array(strtolower($host), ['localhost', '127.0.0.1'], true)) return '';
    $ip = gethostbyname($host);
    if ($ip === $host) return ' Nama pelayan "' . $host . '" tidak dijumpai dalam DNS.';
    foreach (JULAT_CLOUDFLARE as $j) {
        if (ip_dalam_julat($ip, $j)) {
            $mail = str_starts_with(strtolower($host), 'mail.') ? $host : 'mail.' . preg_replace('/^www\./i', '', $host);
            return ' PUNCA: "' . $host . '" menghala ke Cloudflare (' . $ip . '), dan Cloudflare tidak melayan emel. JANGAN tukar domain utama kepada awan kelabu. '
                . 'Guna pelayan SMTP "' . $mail . '" (pastikan rekod "mail" di Cloudflare DNS berawan KELABU / DNS only), atau nama pelayan hosting dari cPanel > Connect Devices (cth. serverXXX.web-hosting.com).';
        }
    }
    return " ($host = $ip.) Jika ini pelayan hosting yang sama, cuba pilihan Keselamatan \"Pelayan sama (localhost)\" dengan pelayan localhost, port 587.";
}

function smtp_sedia(): bool
{
    $c = tetapan_smtp();
    return $c['host'] !== '' && $c['dari'] !== '';
}

// Hantar emel teks biasa. Pulangkan null jika berjaya, atau mesej ralat.
function hantar_emel(string $kepada, string $subjek, string $isi): ?string
{
    $c = tetapan_smtp();
    if ($c['host'] === '' || $c['dari'] === '') return 'Tetapan SMTP belum lengkap.';
    if (!filter_var($kepada, FILTER_VALIDATE_EMAIL)) return 'Alamat emel penerima tidak sah.';
    // 'tempatan' = pelayan emel pada pelayan yang sama (localhost) - tanpa SSL, data tidak keluar dari pelayan
    $tempatan = $c['aman'] === 'tempatan';
    if ($tempatan && !in_array(strtolower($c['host']), ['localhost', '127.0.0.1'], true)) return 'Pilihan "Pelayan sama (localhost)" hanya untuk pelayan localhost.';
    $hos = ($c['aman'] === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $c['port'];
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
    $s = @stream_socket_client($hos, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
    if (!$s) return "Tidak dapat sambung ke pelayan emel {$c['host']}:{$c['port']} ($errstr)." . diagnosis_smtp($c['host']);
    stream_set_timeout($s, 10);
    $baca = function () use ($s): string {
        $r = '';
        while (($l = fgets($s, 1024)) !== false) {
            $r .= $l;
            if (strlen($l) < 4 || $l[3] === ' ') break;
        }
        return $r;
    };
    $arah = function (string $cmd, array $kodOk) use ($s, $baca): string {
        if ($cmd !== '') fwrite($s, $cmd . "\r\n");
        $r = $baca();
        if (!in_array((int)substr($r, 0, 3), $kodOk, true)) throw new RuntimeException(trim($r) ?: 'Tiada jawapan pelayan');
        return $r;
    };
    try {
        $arah('', [220]);
        $hosSaya = preg_replace('/[^a-z0-9.\-]/i', '', $_SERVER['SERVER_NAME'] ?? 'localhost') ?: 'localhost';
        $ehlo = $arah("EHLO $hosSaya", [250]);
        if ($c['aman'] === 'tls') {
            $arah('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException('Gagal memulakan TLS');
            }
            $ehlo = $arah("EHLO $hosSaya", [250]);
        }
        // Pelayan sama (localhost): AUTH hanya jika ditawarkan (sesetengah pelayan menerima emel tempatan tanpa AUTH)
        if ($c['user'] !== '' && (!$tempatan || stripos($ehlo, 'AUTH') !== false)) {
            $arah('AUTH LOGIN', [334]);
            $arah(base64_encode($c['user']), [334]);
            $arah(base64_encode($c['kata']), [235]);
        }
        $arah('MAIL FROM:<' . $c['dari'] . '>', [250]);
        $arah('RCPT TO:<' . $kepada . '>', [250, 251]);
        $arah('DATA', [354]);
        $enk = fn($t) => '=?UTF-8?B?' . base64_encode($t) . '?=';
        $kepala = [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . $enk($c['nama']) . ' <' . $c['dari'] . '>',
            'To: <' . $kepada . '>',
            'Subject: ' . $enk($subjek),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . (explode('@', $c['dari'])[1] ?? 'saserco') . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'Auto-Submitted: auto-generated',
        ];
        $badan = implode("\r\n", $kepala) . "\r\n\r\n" . rtrim(chunk_split(base64_encode($isi), 76, "\r\n"));
        $arah($badan . "\r\n.", [250]);
        @fwrite($s, "QUIT\r\n");
        fclose($s);
        return null;
    } catch (Throwable $e) {
        @fclose($s);
        error_log('SASERCO emel: ' . $e->getMessage());
        return 'Pelayan emel menolak: ' . mb_substr($e->getMessage(), 0, 200);
    }
}

function emel_pengguna(int $pid): string
{
    $st = db()->prepare('SELECT emel FROM pengguna WHERE id = ?');
    $st->execute([$pid]);
    return (string)dec($st->fetchColumn() ?: '');
}

function bungkus_notis(string $isi): string
{
    return "Assalamualaikum dan salam sejahtera,\n\n" . $isi
        . "\n\n--\nNotifikasi keselamatan automatik " . NAMA_SISTEM . ' (' . NAMA_KOPERASI . ").\nJangan balas emel ini.";
}

// Notifikasi kepada seorang pengguna (senyap jika SMTP / emel belum ditetapkan)
function maklum_pengguna(int $pid, string $subjek, string $isi): void
{
    try {
        if (!smtp_sedia()) return;
        $e = emel_pengguna($pid);
        if ($e !== '') hantar_emel($e, '[' . NAMA_SISTEM . '] ' . $subjek, bungkus_notis($isi));
    } catch (Throwable $e) {
        error_log('SASERCO maklum: ' . $e->getMessage());
    }
}

// Notifikasi kepada semua admin yang aktif
function maklum_admin(string $subjek, string $isi): void
{
    try {
        if (!smtp_sedia()) return;
        foreach (db()->query("SELECT id FROM pengguna WHERE peranan = 'admin' AND aktif = 1")->fetchAll(PDO::FETCH_COLUMN) as $id) {
            maklum_pengguna((int)$id, $subjek, $isi);
        }
    } catch (Throwable $e) {
        error_log('SASERCO maklum admin: ' . $e->getMessage());
    }
}
