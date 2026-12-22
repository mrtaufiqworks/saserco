<?php
// Terima data import (JSON) dari import.js dan simpan ke pangkalan data.
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/fields.php';

header('Content-Type: application/json; charset=utf-8');

function jawab(array $d): void
{
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($_SESSION['user_id'])) {
    jawab(['ok' => false, 'mesej' => 'Sesi tamat. Sila log masuk semula.']);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    jawab(['ok' => false, 'mesej' => 'Data tidak sah.']);
}
semak_csrf($input['csrf'] ?? '');

@set_time_limit(300);

// ---------------- Penukar nilai ----------------

function nilai_mentah($c): string
{
    if (!is_array($c)) return '';
    if (($c['t'] ?? '') === 'n' && is_numeric($c['v'] ?? null)) {
        $v = (float)$c['v'];
        if (floor($v) == $v && abs($v) < 1e15) return sprintf('%.0f', $v);
        return rtrim(rtrim(sprintf('%.6F', $v), '0'), '.');
    }
    if (isset($c['w']) && $c['w'] !== '') return trim((string)$c['w']);
    return trim((string)($c['v'] ?? ''));
}

function tukar_teks($c): ?string
{
    $s = preg_replace('/\s+/u', ' ', nilai_mentah($c));
    return ($s === '' || $s === '-') ? null : $s;
}

function tukar_ic($c, array &$amaran, string $label): ?string
{
    $s = nilai_mentah($c);
    if ($s === '' || $s === '-') return null;
    $d = preg_replace('/\D/', '', $s);
    if (strlen($d) === 11 && ($c['t'] ?? '') === 'n') {
        $d = '0' . $d; // Excel buang sifar di depan (cth. lahir 2000-an)
    }
    if (strlen($d) === 12) return $d;
    $amaran[] = "$label \"$s\" bukan format 12 digit; disimpan seperti asal.";
    return mb_substr($s, 0, 20);
}

function tukar_telefon($c): ?string
{
    $s = nilai_mentah($c);
    if ($s === '' || $s === '-') return null;
    if (($c['t'] ?? '') === 'n' && $s[0] !== '0' && !str_starts_with($s, '6')) {
        $s = '0' . $s; // Excel buang sifar di depan
    }
    return mb_substr($s, 0, 30);
}

function tukar_tahun($c): ?int
{
    $s = nilai_mentah($c);
    return preg_match('/\b(19|20)\d{2}\b/', $s, $m) ? (int)$m[0] : null;
}

function tukar_wang($c, array &$amaran, string $label): ?float
{
    if (!is_array($c)) return null;
    if (($c['t'] ?? '') === 'n' && is_numeric($c['v'] ?? null)) return round((float)$c['v'], 2);
    $s = nilai_mentah($c);
    $s = str_ireplace(['rm', ',', ' '], '', $s);
    if ($s === '' || $s === '-') return null;
    $neg = false;
    if (preg_match('/^\((.*)\)$/', $s, $m)) { $s = $m[1]; $neg = true; }
    if (!is_numeric($s)) {
        $amaran[] = "$label \"" . nilai_mentah($c) . "\" bukan nombor; diabaikan.";
        return null;
    }
    return round($neg ? -(float)$s : (float)$s, 2);
}

function tukar_tarikh($c, array &$amaran, string $label): ?string
{
    if (!is_array($c)) return null;
    // Nombor siri tarikh Excel
    if (($c['t'] ?? '') === 'n' && is_numeric($c['v'] ?? null)) {
        $siri = (int)floor((float)$c['v']);
        if ($siri > 0 && $siri < 100000) {
            return (new DateTime('1899-12-30'))->modify("+$siri days")->format('Y-m-d');
        }
    }
    $s = trim(nilai_mentah($c));
    if ($s === '' || $s === '-') return null;
    if (preg_match('/^(\S+)\s+\d{1,2}:\d{2}/', $s, $m)) $s = $m[1]; // buang masa
    $bulan = ['januari' => 'Jan', 'februari' => 'Feb', 'mac' => 'Mar', 'april' => 'Apr', 'mei' => 'May', 'jun' => 'Jun',
              'julai' => 'Jul', 'ogos' => 'Aug', 'ogo' => 'Aug', 'september' => 'Sep', 'oktober' => 'Oct', 'okt' => 'Oct',
              'november' => 'Nov', 'disember' => 'Dec', 'dis' => 'Dec'];
    $s2 = preg_replace_callback('/[a-z]+/i', function ($m) use ($bulan) {
        return $bulan[strtolower($m[0])] ?? $m[0];
    }, $s);
    foreach (['d/m/Y', 'd-m-Y', 'd.m.Y', 'Y-m-d', 'Y/m/d', 'd M Y', 'd-M-Y', 'd F Y', 'd/m/y', 'd-m-y', 'd-M-y'] as $f) {
        $d = DateTime::createFromFormat('!' . $f, $s2);
        $e = DateTime::getLastErrors();
        if ($d && (!$e || ($e['warning_count'] === 0 && $e['error_count'] === 0))) {
            $y = (int)$d->format('Y');
            if ($y >= 1900 && $y <= 2100) return $d->format('Y-m-d');
        }
    }
    $amaran[] = "$label \"$s\" tidak dikenali sebagai tarikh; diabaikan.";
    return null;
}

// ---------------- Sahkan pemetaan ----------------

$peta = $input['peta'] ?? [];
$medan = []; // indeks => ['ahli', kunci] atau ['thn', tahun, kunci]
foreach ($peta as $i => $p) {
    if (preg_match('/^ahli:([a-z_]+)$/', (string)$p, $m) && isset(MEDAN_AHLI[$m[1]])) {
        $medan[$i] = ['ahli', $m[1]];
    } elseif (preg_match('/^thn:(\d{4}):([a-z0-9_]+)$/', (string)$p, $m) && isset(MEDAN_TAHUNAN[$m[2]])
        && $m[1] >= 1990 && $m[1] <= 2100) {
        $medan[$i] = ['thn', (int)$m[1], $m[2]];
    }
}
if (!$medan) {
    jawab(['ok' => false, 'mesej' => 'Tiada kolum yang dipetakan.']);
}

$mod   = ($input['mod'] ?? '') === 'baru' ? 'baru' : 'kemaskini';
$baris = $input['baris'] ?? [];

$pdo = db();
$hasil = ['ok' => true, 'baru' => 0, 'dikemaskini' => 0, 'dilangkau' => 0, 'rekod_tahunan' => 0, 'ralat' => [], 'amaran' => []];

try {
    $pdo->beginTransaction();

    // Tetapan tahunan (kadar dividen / jumlah honorarium dari header)
    $stMeta = $pdo->prepare('INSERT INTO tetapan_tahunan (tahun, kadar_dividen, jumlah_honorarium_alk) VALUES (?,?,?)
        ON DUPLICATE KEY UPDATE kadar_dividen = COALESCE(VALUES(kadar_dividen), kadar_dividen),
                                jumlah_honorarium_alk = COALESCE(VALUES(jumlah_honorarium_alk), jumlah_honorarium_alk)');
    foreach (($input['meta'] ?? []) as $mt) {
        $t = (int)($mt['tahun'] ?? 0);
        if ($t >= 1990 && $t <= 2100) {
            $stMeta->execute([$t, $mt['kadar_dividen'] ?? null, $mt['jumlah_honorarium'] ?? null]);
        }
    }

    $cariNo = $pdo->prepare('SELECT id FROM ahli WHERE no_anggota = ?');
    $cariKp = $pdo->prepare("SELECT id FROM ahli WHERE no_kp_bi = ? AND (no_anggota IS NULL OR no_anggota = '') LIMIT 1");
    $cariKpSemua = $pdo->prepare('SELECT id FROM ahli WHERE no_kp_bi = ? LIMIT 1');
    $dilihat = [];
    $tundaPeti = [];

    foreach ($baris as $b) {
        $n = (int)($b['n'] ?? 0);
        $sel = $b['c'] ?? [];
        $data = [];
        $tahunan = [];
        $amaran = [];

        foreach ($medan as $i => $m) {
            $c = $sel[$i] ?? null;
            if ($m[0] === 'ahli') {
                [$label, $jenis] = MEDAN_AHLI[$m[1]];
                switch ($jenis) {
                    case 'tarikh':  $v = tukar_tarikh($c, $amaran, $label); break;
                    case 'wang':    $v = tukar_wang($c, $amaran, $label); break;
                    case 'ic':      $v = tukar_ic($c, $amaran, $label); break;
                    case 'telefon': $v = tukar_telefon($c); break;
                    case 'tahun':   $v = tukar_tahun($c); break;
                    default:        $v = tukar_teks($c);
                }
                if ($v !== null) $data[$m[1]] = $v;
            } else {
                $v = tukar_wang($c, $amaran, MEDAN_TAHUNAN[$m[2]] . ' ' . $m[1]);
                if ($v !== null) $tahunan[$m[1]][$m[2]] = $v;
            }
        }

        if (isset($data['no_anggota'])) $data['no_anggota'] = mb_substr($data['no_anggota'], 0, 30);
        if (isset($data['jantina'])) {
            $j = strtolower($data['jantina']);
            if (in_array($j, ['l', 'lelaki', 'm', 'male'])) $data['jantina'] = 'Lelaki';
            elseif (in_array($j, ['p', 'perempuan', 'f', 'female'])) $data['jantina'] = 'Perempuan';
        }

        $noA = $data['no_anggota'] ?? null;
        $kp  = $data['no_kp'] ?? null;

        if (!$noA && !$kp) {
            if (!empty($data['nama'])) {
                $hasil['ralat'][] = ['baris' => $n, 'mesej' => 'Tiada No Anggota dan No KP untuk "' . $data['nama'] . '".'];
            } else {
                $hasil['ralat'][] = ['baris' => $n, 'mesej' => 'Tiada No Anggota, No KP atau nama (mungkin baris jumlah/kosong).'];
            }
            continue;
        }

        $kunciDilihat = $noA ? "A:$noA" : "K:$kp";
        if (isset($dilihat[$kunciDilihat])) {
            $amaran[] = ($noA ? "No Anggota $noA" : "No KP $kp") . " berulang (sama dengan baris {$dilihat[$kunciDilihat]}); data baris ini menimpa yang sebelumnya.";
        } else {
            $dilihat[$kunciDilihat] = $n;
        }

        // Cari ahli sedia ada
        $id = null;
        if ($noA) {
            $cariNo->execute([$noA]);
            $id = $cariNo->fetchColumn() ?: null;
        }
        if (!$id && $kp) {
            $cariKp->execute([bi('no_kp', $kp)]);
            $id = $cariKp->fetchColumn() ?: null;
            if (!$id && !$noA) {
                $cariKpSemua->execute([bi('no_kp', $kp)]);
                $id = $cariKpSemua->fetchColumn() ?: null;
            }
        }

        if ($id) {
            if ($mod === 'baru') {
                $hasil['dilangkau']++;
                continue;
            }
            if ($data) {
                $tundaPeti[] = ["ahli:$id", sulit_dari($data), $data['no_anggota'] ?? null];
                $simpan = ahli_untuk_mysql($data);
                $set = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($simpan)));
                $pdo->prepare("UPDATE ahli SET $set WHERE id = ?")->execute([...array_values($simpan), $id]);
            }
            $hasil['dikemaskini']++;
        } else {
            if (empty($data['nama'])) {
                $hasil['ralat'][] = ['baris' => $n, 'mesej' => 'Ahli baru (' . ($noA ?: $kp) . ') tiada nama.'];
                continue;
            }
            $simpan = ahli_untuk_mysql($data);
            $kol = implode(', ', array_map(fn($k) => "`$k`", array_keys($simpan)));
            $tanda = implode(', ', array_fill(0, count($simpan), '?'));
            $pdo->prepare("INSERT INTO ahli ($kol) VALUES ($tanda)")->execute(array_values($simpan));
            $id = (int)$pdo->lastInsertId();
            $tundaPeti[] = ["ahli:$id", sulit_dari($data), $data['no_anggota'] ?? null];
            $hasil['baru']++;
        }

        foreach ($tahunan as $thn => $nilai) {
            $kol = array_keys($nilai);
            $sql = 'INSERT INTO rekod_tahunan (ahli_id, tahun, ' . implode(', ', $kol) . ') VALUES (?, ?, '
                . implode(', ', array_fill(0, count($kol), '?')) . ') ON DUPLICATE KEY UPDATE '
                . implode(', ', array_map(fn($k) => "$k = VALUES($k)", $kol));
            $pdo->prepare($sql)->execute([$id, $thn, ...array_values($nilai)]);
            $hasil['rekod_tahunan']++;
        }

        foreach ($amaran as $a) {
            $hasil['amaran'][] = ['baris' => $n, 'mesej' => $a];
        }
    }

    // Data sulit ke peti Google secara berkelompok (gagal -> semua dibatalkan)
    if (peti_aktif() && $tundaPeti) peti_simpan_banyak($tundaPeti);

    $pdo->prepare('INSERT INTO log_import (nama_fail, pengguna_id, baru, dikemaskini, dilangkau, ralat) VALUES (?,?,?,?,?,?)')
        ->execute([mb_substr((string)($input['nama_fail'] ?? 'fail'), 0, 255), $_SESSION['user_id'],
                   $hasil['baru'], $hasil['dikemaskini'], $hasil['dilangkau'], count($hasil['ralat'])]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jawab(['ok' => false, 'mesej' => 'Tiada data disimpan. ' . $e->getMessage()]);
}

jawab($hasil);
