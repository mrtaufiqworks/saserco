<?php
// ================================================================
//  Borang masuk: jenis, medan, aliran status & pelaksanaan keputusan
// ================================================================
require_once __DIR__ . '/fields.php';
require_once __DIR__ . '/notis.php';

const STATUS_BORANG = ['Baru', 'Disemak', 'Menunggu ALK', 'Lulus', 'Ditolak'];
const STATUS_TERBUKA = ['Baru', 'Disemak', 'Menunggu ALK'];
const CARA_TERIMA = ['Borang kertas', 'Google Form', 'Emel', 'WhatsApp', 'Serahan tangan', 'Lain-lain'];

// Medan permohonan keahlian = maklumat ahli dalam Excel, tanpa bahagian kewangan
const MEDAN_KEAHLIAN = ['nama', 'no_kp', 'jantina', 'negeri_lahir', 'warganegara', 'telefon', 'emel', 'alamat',
    'tahun_spm', 'batch', 'perujuk', 'nama_bank', 'no_akaun_bank', 'waris_nama', 'waris_kp', 'waris_telefon', 'waris_hubungan'];
const MEDAN_KEMASKINI = ['telefon', 'emel', 'alamat', 'nama_bank', 'no_akaun_bank', 'waris_nama', 'waris_kp', 'waris_telefon', 'waris_hubungan'];

// jenis => [label, perlu ahli sedia ada?, medan tambahan [kunci => [label, jenis, wajib]]]
const JENIS_BORANG = [
    'KEAHLIAN'  => ['Permohonan Keahlian', false, []],
    'SYER'      => ['Tambah Syer', true, [
        'jumlah' => ['Jumlah tambahan syer (RM)', 'wang', true],
        'tarikh_bayaran' => ['Tarikh bayaran', 'tarikh', false],
        'cara_bayaran' => ['Cara bayaran', 'teks', false],
        'no_resit' => ['No resit / rujukan transaksi', 'teks', false],
    ]],
    'BERHENTI'  => ['Berhenti Keahlian', true, [
        'tarikh_berkuat' => ['Tarikh berkuat kuasa dimohon', 'tarikh', false],
        'sebab' => ['Sebab berhenti', 'panjang', false],
    ]],
    'KEMASKINI' => ['Kemaskini Maklumat / Waris', true, []],
    'LAIN'      => ['Lain-lain Permohonan', false, [
        'perkara' => ['Perkara', 'teks', true],
        'keterangan' => ['Keterangan', 'panjang', false],
    ]],
];

function label_medan(string $k): string
{
    return MEDAN_AHLI[$k][0] ?? $k;
}

function no_daftar_baru(int $tahun): string
{
    $st = db()->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(no_daftar, '/', -1) AS UNSIGNED)) FROM borang WHERE no_daftar LIKE ?");
    $st->execute(["BM/$tahun/%"]);
    return sprintf('BM/%d/%03d', $tahun, (int)$st->fetchColumn() + 1);
}

// Nombor running tertinggi: ahli sedia ada + cadangan borang keahlian yang masih terbuka
function running_tertinggi(int $kecuali = 0): int
{
    $max = (int)db()->query("SELECT MAX(CAST(REGEXP_SUBSTR(no_anggota, '[0-9]+$') AS UNSIGNED)) FROM ahli")->fetchColumn();
    $st = db()->prepare("SELECT data FROM borang WHERE jenis = 'KEAHLIAN' AND status IN ('Baru','Disemak','Menunggu ALK') AND id <> ?");
    $st->execute([$kecuali]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $d) {
        $d = data_borang($d);
        if (preg_match('/(\d+)$/', (string)($d['no_anggota_cadangan'] ?? ''), $m)) $max = max($max, (int)$m[1]);
    }
    return $max;
}

// Cadangan No Anggota: KSB(1) + kod batch (2 digit) + '-' + running global (3 digit)
function cadang_no_anggota_baru(?string $batch, int $kecuali = 0): string
{
    $awalan = 'KSB(1)';
    $contoh = db()->query("SELECT no_anggota FROM ahli WHERE no_anggota REGEXP '^.*\\\\)[0-9]+-[0-9]+$' ORDER BY id DESC LIMIT 1")->fetchColumn();
    if ($contoh && preg_match('/^(.*\))\d+-\d+$/', $contoh, $m)) $awalan = $m[1];
    $kod = preg_match('/(\d+)/', (string)$batch, $m) ? str_pad(substr($m[1], -2), 2, '0', STR_PAD_LEFT) : 'XX';
    return $awalan . $kod . '-' . str_pad((string)(running_tertinggi($kecuali) + 1), 3, '0', STR_PAD_LEFT);
}

// Data borang (JSON berencrypt) -> tatasusunan
function data_borang($raw): array
{
    if (is_array($raw)) return $raw;
    $d = json_decode((string)dec($raw), true);
    return is_array($d) ? $d : [];
}

function muat_borang(int $id, bool $penuh = true): ?array
{
    $st = db()->prepare('SELECT b.*, a.nama AS ahli_nama, a.no_anggota AS ahli_no FROM borang b LEFT JOIN ahli a ON a.id = b.ahli_id WHERE b.id = ?');
    $st->execute([$id]);
    $b = $st->fetch();
    if (!$b) return null;
    $b['data'] = data_borang($b['data']);
    // Medan sulit disimpan dalam peti Google (mod peti)
    if ($penuh && peti_aktif() && !empty($b['data']['_ada'])) {
        try {
            foreach (peti_ambil('borang:' . $id) as $k => $v) if ($v !== null) $b['data'][$k] = $v;
        } catch (Throwable $e) {
            error_log('SASERCO peti: ' . $e->getMessage());
            $b['_ralat_peti'] = $e->getMessage();
        }
    }
    $st = db()->prepare('SELECT * FROM borang_lampiran WHERE borang_id = ? ORDER BY id');
    $st->execute([$id]);
    $b['lampiran'] = $st->fetchAll();
    return $b;
}

// Ringkasan satu baris (untuk senarai & minit)
function ringkas_borang(array $b): string
{
    $d = data_borang($b['data']);
    $nama = $b['ahli_nama'] ?? $b['nama'] ?? ($d['nama'] ?? '');
    $no = $b['ahli_no'] ?? '';
    switch ($b['jenis']) {
        case 'KEAHLIAN':
            return ($d['nama'] ?? $nama) . (!empty($d['no_anggota_cadangan']) ? ' – ' . $d['no_anggota_cadangan'] : '');
        case 'SYER':
            return $nama . ($no ? " [$no]" : '') . ' sebanyak RM' . number_format((float)($d['jumlah'] ?? 0), 2);
        case 'BERHENTI':
            return $nama . ($no ? " [$no]" : '');
        case 'KEMASKINI':
            $diisi = array_keys(array_filter(array_intersect_key($d, array_flip(MEDAN_KEMASKINI)), fn($x) => is_string($x) && trim($x) !== ''));
            $diisi = array_values(array_intersect(MEDAN_KEMASKINI, array_unique(array_merge($diisi, (array)($d['_ada'] ?? [])))));
            $ubah = array_map('label_medan', $diisi);
            return $nama . ($no ? " [$no]" : '') . ($ubah ? ' – ' . mb_strtolower(implode(', ', $ubah)) : '');
        default:
            return trim(($d['perkara'] ?? '') . ($nama ? " ($nama)" : ''));
    }
}

/**
 * Luluskan borang & laksanakan kesan kepada rekod ahli.
 * Dipanggil di dalam transaksi oleh pemanggil. Pulangkan mesej hasil; lontar Exception jika gagal.
 */
function laksana_lulus(array $b, string $tarikh, ?string $rujukan): string
{
    $pdo = db();
    $d = $b['data'];
    switch ($b['jenis']) {
        case 'KEAHLIAN':
            if (!empty($d['no_kp'])) {
                $st = $pdo->prepare('SELECT nama, no_anggota FROM ahli WHERE no_kp_bi = ?');
                $st->execute([bi('no_kp', $d['no_kp'])]);
                if ($x = $st->fetch()) throw new Exception("No KP sudah didaftarkan kepada {$x['nama']} ({$x['no_anggota']}).");
            }
            $no = trim((string)($d['no_anggota_cadangan'] ?? '')) ?: cadang_no_anggota_baru($d['batch'] ?? null, (int)$b['id']);
            $st = $pdo->prepare('SELECT nama FROM ahli WHERE no_anggota = ?');
            $st->execute([$no]);
            if ($x = $st->fetchColumn()) throw new Exception("No Anggota $no sudah digunakan oleh $x.");
            require_once __DIR__ . '/resit.php';
            // fi masuk & syer minimum lalai -> resit pendaftaran terus tersedia
            $data = ['no_anggota' => $no, 'status' => 'Aktif', 'tarikh_daftar' => $b['tarikh_terima'] ?: null, 'tarikh_lulus' => $tarikh,
                     'tarikh_bayaran' => $tarikh] + bayaran_lalai();
            foreach (MEDAN_KEAHLIAN as $k) {
                $v = trim((string)($d[$k] ?? ''));
                $data[$k] = $v === '' ? null : $v;
            }
            $simpan = ahli_untuk_mysql($data);
            $kol = implode(', ', array_map(fn($k) => "`$k`", array_keys($simpan)));
            $pdo->prepare("INSERT INTO ahli ($kol) VALUES (" . implode(',', array_fill(0, count($simpan), '?')) . ')')->execute(array_values($simpan));
            $ahliId = (int)$pdo->lastInsertId();
            ahli_ke_peti($ahliId, $data, $no);
            $pdo->prepare('UPDATE borang SET ahli_id = ? WHERE id = ?')->execute([$ahliId, $b['id']]);
            return "Ahli baru didaftarkan: {$data['nama']} ($no). Resit pendaftaran RM" . number_format($data['jumlah_bayaran'], 2) . ' dijana.';

        case 'SYER':
            $jumlah = round((float)($d['jumlah'] ?? 0), 2);
            $pdo->prepare('UPDATE ahli SET syer_tambahan = COALESCE(syer_tambahan, 0) + ? WHERE id = ?')->execute([$jumlah, $b['ahli_id']]);
            return 'Syer tambahan ahli ditambah RM' . number_format($jumlah, 2) . '.';

        case 'BERHENTI':
            $pdo->prepare("UPDATE ahli SET status = 'Berhenti' WHERE id = ?")->execute([$b['ahli_id']]);
            return 'Status ahli ditukar kepada Berhenti.';

        case 'KEMASKINI':
            $ubah = [];
            foreach (MEDAN_KEMASKINI as $k) {
                if (trim((string)($d[$k] ?? '')) !== '') $ubah[$k] = trim($d[$k]);
            }
            if ($ubah) {
                $simpan = ahli_untuk_mysql($ubah);
                $set = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($simpan)));
                $pdo->prepare("UPDATE ahli SET $set WHERE id = ?")->execute([...array_values($simpan), $b['ahli_id']]);
                ahli_ke_peti((int)$b['ahli_id'], $ubah);
            }
            return 'Maklumat ahli dikemas kini: ' . mb_strtolower(implode(', ', array_map('label_medan', array_keys($ubah)))) . '.';
    }
    return 'Permohonan diluluskan.';
}

// Tukar status borang (dengan pelaksanaan jika Lulus). Pulangkan [ok, mesej].
function tukar_status_borang(int $id, string $status, string $tarikh, ?string $rujukan): array
{
    $pdo = db();
    $b = muat_borang($id, $status === 'Lulus');
    if (!$b) return [false, 'Borang tidak dijumpai.'];
    if (!empty($b['_ralat_peti'])) return [false, "{$b['no_daftar']}: data sulit tidak dapat dimuat dari peti Google. Cuba lagi."];
    if (in_array($b['status'], ['Lulus', 'Ditolak'], true)) return [false, "{$b['no_daftar']} sudah {$b['status']}."];
    if (!in_array($status, STATUS_BORANG, true)) return [false, 'Status tidak sah.'];
    try {
        $pdo->beginTransaction();
        $hasil = null;
        if ($status === 'Lulus') $hasil = laksana_lulus($b, $tarikh, $rujukan);
        $akhir = in_array($status, ['Lulus', 'Ditolak'], true);
        $pdo->prepare('UPDATE borang SET status = ?, tarikh_keputusan = ?, rujukan_keputusan = ?, hasil = COALESCE(?, hasil) WHERE id = ?')
            ->execute([$status, $akhir ? $tarikh : null, $akhir ? $rujukan : null, $hasil, $id]);
        $pdo->commit();
        return [true, "{$b['no_daftar']}: " . ($hasil ?? "status ditukar kepada $status.")];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return [false, "{$b['no_daftar']}: " . $e->getMessage()];
    }
}
