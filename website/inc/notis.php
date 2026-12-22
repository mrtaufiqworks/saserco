<?php
// ================================================================
//  Notis panggilan mesyuarat: tetapan, format & templat surat
// ================================================================

// Jenis mesyuarat: [nama, kod rujukan, penerima (awalan), pihak yang boleh bawa agenda]
const JENIS_MESYUARAT = [
    'ALK'  => ['Mesyuarat Anggota Lembaga', 'ALK', 'ANGGOTA LEMBAGA', 'Anggota Lembaga Koperasi'],
    'MAT'  => ['Mesyuarat Agung Tahunan', 'MAT', 'SEMUA ANGGOTA', 'anggota koperasi'],
    'MALB' => ['Mesyuarat Agung Luar Biasa', 'MALB', 'SEMUA ANGGOTA', 'anggota koperasi'],
];
const TATACARA = ['Fizikal', 'Dalam Talian', 'Hibrid'];
const STATUS_NOTIS = ['Draf', 'Dihantar'];

const TETAPAN_LALAI = [
    'nama_koperasi'      => 'Koperasi Contoh Berhad',
    'singkatan'          => 'SASERCO',
    'no_pendaftaran'     => 'W-0-0000',
    'kod_rujukan'        => 'KOPERASI/admin',
    'pnt_nama'           => 'SETIAUSAHA DEMO',
    'pnt_no_anggota'     => 'KSB(1)99-046',
    'pnt_jawatan'        => 'Naib Setiausaha',
    'sapaan'             => 'Tuan,',
    'ayat_kehadiran'     => 'Kehadiran Tuan adalah **diwajibkan** bagi melancarkan perjalanan mesyuarat kita.',
    'sk'                 => 'Koperasi Contoh Berhad (W-0-0000)',
    'warna_jalur'        => '#BF8F17',
    'no_pendaftaran_ssm' => '000000000000',
    'alamat_koperasi'    => 'No. 1, Jalan Contoh, 00000 Bandar Contoh, Malaysia',
    'alamat_resit'       => "No. 1, Jalan Contoh,\n00000 Bandar Contoh",
    'emel_koperasi'      => 'admin@example.com',
    'laman_web'          => 'https://example.com/',
    'fi_masuk'           => '50.00',
    'syer_minimum'       => '500.00',
    'nota_resit'         => 'INI ADALAH CETAKAN KOMPUTER. TANDATANGAN TIDAK DIPERLUKAN.',
    'kop_surat'          => 'assets/surat/kop.png',
    'tandatangan'        => 'simpanan/surat/tandatangan.png',
];

function tetapan(?string $kunci = null)
{
    static $cache = null;
    if ($cache === null) {
        $cache = TETAPAN_LALAI;
        foreach (db()->query('SELECT kunci, nilai FROM tetapan') as $r) {
            $cache[$r['kunci']] = $r['nilai'];
        }
    }
    return $kunci === null ? $cache : ($cache[$kunci] ?? null);
}

// URL tandatangan digital (dihantar melalui gambar.php - perlu log masuk, tidak boleh dicapai umum)
function url_tandatangan(): string
{
    $p = (string)tetapan('tandatangan');
    $penuh = __DIR__ . '/../' . $p;
    return ($p !== '' && is_file($penuh)) ? 'gambar.php?k=tandatangan&v=' . filemtime($penuh) : '';
}

function simpan_tetapan(array $data): void
{
    $st = db()->prepare('INSERT INTO tetapan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)');
    foreach ($data as $k => $v) {
        if (array_key_exists($k, TETAPAN_LALAI)) $st->execute([$k, $v]);
    }
}

// ---------- Format Bahasa Melayu ----------
const BULAN_MS = [1 => 'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
const HARI_MS  = ['Ahad', 'Isnin', 'Selasa', 'Rabu', 'Khamis', 'Jumaat', 'Sabtu'];

function tarikh_ms(?string $d, bool $hari = false): string
{
    if (!$d || !($t = strtotime($d))) return '';
    $s = date('j', $t) . ' ' . BULAN_MS[(int)date('n', $t)] . ' ' . date('Y', $t);
    return $hari ? $s . ' (' . HARI_MS[(int)date('w', $t)] . ')' : $s;
}

function masa_ms(?string $m): string
{
    if (!$m || !preg_match('/^(\d{1,2}):(\d{2})/', $m, $x)) return '';
    $j = (int)$x[1];
    $sebut = $j < 12 ? 'pagi' : ($j < 14 ? 'tengah hari' : ($j < 19 ? 'petang' : 'malam'));
    if ($j === 12 && (int)$x[2] === 0) $sebut = 'tengah hari';
    $j12 = $j % 12 ?: 12;
    return $j12 . ':' . $x[2] . ' ' . $sebut;
}

// **teks** -> <b>teks</b> (selepas escape HTML)
function tebal(string $s): string
{
    return preg_replace('/\*\*(.+?)\*\*/s', '<b>$1</b>', h($s));
}

function rujukan_lalai(string $jenis, int $bil): string
{
    return tetapan('kod_rujukan') . '/' . (JENIS_MESYUARAT[$jenis][1] ?? $jenis) . '(' . $bil . ')';
}

function penerima_lalai(string $jenis): string
{
    return (JENIS_MESYUARAT[$jenis][2] ?? 'ANGGOTA') . ' ' . mb_strtoupper(tetapan('nama_koperasi'));
}

function nama_fail_notis(array $m): string
{
    $jenis = JENIS_MESYUARAT[$m['jenis']][0] ?? 'Mesyuarat';
    $s = 'Bil_' . $m['bil'] . '-' . $m['tahun'] . '_' . str_replace('-', '', (string)($m['tarikh_notis'] ?: date('Y-m-d')))
        . '_NOTIS_PANGGILAN_' . mb_strtoupper($jenis) . ($m['jenis'] === 'ALK' ? ' KOPERASI' : '');
    return preg_replace('/[^A-Za-z0-9_\-]+/', '_', $s);
}

// ---------- Templat surat ----------
// $m: data mesyuarat, $agenda: senarai teks agenda
function render_notis(array $m, array $agenda): string
{
    $T = tetapan();
    [$namaMesy, , , $pihak] = JENIS_MESYUARAT[$m['jenis']] ?? JENIS_MESYUARAT['ALK'];
    $namaKop  = $T['nama_koperasi'];
    $bilTahun = (int)$m['bil'] . '/' . (int)$m['tahun'];
    $tajuk    = 'NOTIS PANGGILAN ' . mb_strtoupper($namaMesy) . ' ' . mb_strtoupper($namaKop)
        . ' BIL ' . $bilTahun . ' BAGI TAHUN ' . (int)$m['tahun'];

    $masa = masa_ms($m['masa_mula'] ?? '');
    if (!empty($m['masa_tamat'])) $masa .= ' – ' . masa_ms($m['masa_tamat']);

    $butiran = [
        'Tarikh'             => tarikh_ms($m['tarikh'] ?? '', true),
        'Masa'               => $masa,
        'Tempat'             => $m['tempat'] ?? '',
        'Tatacara mesyuarat' => $m['tatacara'] ?? '',
    ];
    if (!empty($m['pautan']) && ($m['tatacara'] ?? '') !== 'Fizikal') $butiran['Pautan'] = $m['pautan'];

    $kosong = '<span class="belum-isi">[belum diisi]</span>';
    $v = fn($x) => trim((string)$x) === '' ? $kosong : h($x);

    $p = 2;
    ob_start();
    ?>
<div class="surat">
  <?php if (!empty($T['kop_surat'])): ?><img class="kop" src="<?= h($T['kop_surat']) ?>" alt=""><?php endif; ?>

  <table class="ruj">
    <tr><td>Rujukan Kami</td><td>: <?= $v($m['rujukan'] ?? '') ?></td></tr>
    <tr><td>Tarikh</td><td>: <?= $v(tarikh_ms($m['tarikh_notis'] ?? '')) ?></td></tr>
  </table>

  <p class="penerima"><b><?= $v($m['penerima'] ?? '') ?></b></p>
  <p><?= h($m['sapaan'] ?? 'Tuan,') ?></p>
  <p class="tajuk"><b><?= h($tajuk) ?></b></p>

  <p>Dengan hormatnya perkara di atas adalah dirujuk.</p>

  <p class="nom"><span><?= $p++ ?>.</span>Untuk makluman, pihak <?= h($namaKop) ?> akan mengadakan <?= h($namaMesy) ?> bilangan <?= $bilTahun ?> bagi tahun <?= (int)$m['tahun'] ?>. Maklumat berkenaan mesyuarat adalah seperti berikut:-</p>

  <table class="butiran">
    <?php foreach ($butiran as $label => $isi): ?>
      <tr><td><?= h($label) ?></td><td>:</td><td><?= $v($isi) ?></td></tr>
    <?php endforeach; ?>
  </table>

  <p class="nom"><span><?= $p++ ?>.</span>Agenda-agenda yang akan dibawa semasa mesyuarat adalah seperti berikut:-</p>
  <ol class="agenda">
    <?php foreach ($agenda as $a): if (trim($a) === '') continue; ?>
      <li><?= tebal($a) ?></li>
    <?php endforeach; ?>
  </ol>

  <?php if (!empty($m['tarikh_akhir_agenda'])): ?>
  <p>Sebarang agenda yang ingin dibangkitkan oleh <?= h($pihak) ?>, hendaklah dimaklumkan kepada Setiausaha selewat-lewatnya <b><?= h(tarikh_ms($m['tarikh_akhir_agenda'])) ?>.</b></p>
  <?php endif; ?>

  <?php if (trim((string)($m['ayat_kehadiran'] ?? '')) !== ''): ?>
  <p><?= tebal($m['ayat_kehadiran']) ?></p>
  <?php endif; ?>

  <p>Sekian, terima kasih.</p>

  <div class="tt">
    <p>Yang Benar,</p>
    <div class="ruang-tt">
      <?php if (!empty($m['tandatangan']) && url_tandatangan() !== ''): ?><img src="<?= h(url_tandatangan()) ?>" alt=""><?php endif; ?>
    </div>
    <div class="garis-tt"></div>
    <p class="pnt"><b>(<?= h(mb_strtoupper($m['pnt_nama'] ?? '')) ?>)<?= !empty($m['pnt_no_anggota']) ? ' (' . h($m['pnt_no_anggota']) . ')' : '' ?></b><br>
      <?= h($m['pnt_jawatan'] ?? '') ?><br>
      <?= h(mb_strtoupper($namaKop)) ?><?= $T['singkatan'] ? ' (<b>' . h($T['singkatan']) . '</b>)' : '' ?></p>
  </div>

  <?php if (trim((string)($m['sk'] ?? '')) !== ''): ?>
  <table class="sk">
    <?php foreach (preg_split('/\r?\n/', trim($m['sk'])) as $i => $baris): ?>
      <tr><td><?= $i === 0 ? 's.k' : '' ?></td><td><?= h($baris) ?></td></tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>
</div>
<?php
    return ob_get_clean();
}

// Muat mesyuarat + agenda dari DB
function muat_mesyuarat(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM mesyuarat WHERE id = ?');
    $st->execute([$id]);
    $m = $st->fetch();
    if (!$m) return null;
    $st = db()->prepare('SELECT perkara FROM mesyuarat_agenda WHERE mesyuarat_id = ? ORDER BY susunan');
    $st->execute([$id]);
    $m['agenda'] = $st->fetchAll(PDO::FETCH_COLUMN);
    return $m;
}
