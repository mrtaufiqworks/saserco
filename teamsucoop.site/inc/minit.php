<?php
// ================================================================
//  Minit mesyuarat: data, nilai lalai & templat
// ================================================================
require_once __DIR__ . '/notis.php';

const STATUS_MINIT = ['Draf', 'Disahkan'];
const KEPUTUSAN_LAZIM = ['Diterima oleh majoriti', 'Diterima sebulat suara', 'Diluluskan', 'Ditolak', 'Ditangguhkan'];
const BLOK_MINIT = [
    'perenggan' => 'Perenggan',
    'sub'       => 'Sub-perkara (3.1, 3.2…)',
    'senarai'   => 'Senarai i, ii, iii',
    'usul'      => 'Usul: Dicadangkan / Disokong / Keputusan',
    'tindakan'  => 'Tindakan',
];

// Kehadiran & pegawai lalai (dari templat minit asal) - digunakan jika belum ada minit
const ALK_LALAI = [
    ['nama' => 'Anggota Lembaga Satu', 'no' => 'KSB(1)99-002'],
    ['nama' => 'Anggota Lembaga Dua', 'no' => 'KSB(1)99-001'],
    ['nama' => 'Anggota Lembaga Tiga', 'no' => 'KSB(1)99-006'],
    ['nama' => 'Anggota Lembaga Empat', 'no' => 'KSB(1)99-007'],
    ['nama' => 'Anggota Lembaga Lima', 'no' => 'KSB(1)99-010'],
    ['nama' => 'Anggota Lembaga Enam', 'no' => 'KSB(1)99-028'],
    ['nama' => 'Anggota Lembaga Tujuh', 'no' => 'KSB(1)99-004'],
    ['nama' => 'Anggota Lembaga Lapan', 'no' => 'KSB(1)99-009'],
    ['nama' => 'Anggota Lembaga Sembilan', 'no' => 'KSB(1)99-040'],
];

function tajuk_minit_lalai(array $m): string
{
    $T = tetapan();
    $nama = JENIS_MESYUARAT[$m['jenis']][0] ?? 'Mesyuarat';
    $s = 'MINIT ' . mb_strtoupper($nama) . ($m['jenis'] === 'ALK' ? ' KOPERASI' : '')
        . ' BIL ' . (int)$m['bil'] . '/' . (int)$m['tahun'];
    if (trim((string)($m['penggal'] ?? '')) !== '') $s .= ' BAGI PENGGAL ' . trim($m['penggal']);
    $s .= ' ' . mb_strtoupper($T['nama_koperasi']);
    if (!empty($T['no_pendaftaran_ssm'])) $s .= ' (' . $T['no_pendaftaran_ssm'] . ')';
    return $s;
}

function rujukan_minit_lalai(string $jenis, int $bil, int $tahun, int $urutan): string
{
    return tetapan('kod_rujukan') . '/' . (JENIS_MESYUARAT[$jenis][1] ?? $jenis) . "($bil/$tahun)/Minit Mesyuarat($urutan)";
}

function penutup_minit_lalai(?string $masaTamat): string
{
    $m = masa_ms($masaTamat);
    return 'Mesyuarat ditangguhkan' . ($m ? ' pada jam ' . $m : '') . ' dengan ucapan terima kasih oleh Pengerusi Koperasi kepada semua yang hadir.';
}

function nama_fail_minit(array $m): string
{
    $s = 'MINIT_' . ($m['jenis'] ?? '') . '_Bil_' . $m['bil'] . '-' . $m['tahun'] . '_' . str_replace('-', '', (string)($m['tarikh'] ?: date('Y-m-d')));
    return preg_replace('/[^A-Za-z0-9_\-]+/', '_', $s);
}

function json_selamat($s, $lalai)
{
    if (is_array($s)) return $s;
    $d = json_decode((string)$s, true);
    return is_array($d) ? $d : $lalai;
}

// Senarai kehadiran dalam jadual tersusun
function jadual_orang(array $senarai): string
{
    $h = '<table class="kehadiran boleh-pecah"><tbody>';
    $i = 0;
    foreach ($senarai as $o) {
        if (trim((string)($o['nama'] ?? '')) === '') continue;
        $i++;
        $h .= '<tr><td class="bil">' . $i . '.</td><td>' . h($o['nama']) . '</td><td class="no">'
            . (trim((string)($o['no'] ?? '')) !== '' ? '[' . h($o['no']) . ']' : '') . '</td></tr>';
    }
    return $h . '</tbody></table>';
}

function render_minit(array $m): string
{
    $T = tetapan();
    $kh = json_selamat($m['kehadiran'] ?? null, []);
    $agenda = json_selamat($m['agenda'] ?? null, []);
    $kosong = '<span class="belum-isi">[belum diisi]</span>';
    $v = fn($x) => trim((string)$x) === '' ? $kosong : h($x);
    $masa = masa_ms($m['masa_mula'] ?? '');
    if (!empty($m['masa_tamat'])) $masa .= ' – ' . masa_ms($m['masa_tamat']);
    $tajukKh = ($m['jenis'] ?? '') === 'ALK' ? 'KEHADIRAN ANGGOTA LEMBAGA KOPERASI' : 'KEHADIRAN';
    $tajuk = trim((string)($m['tajuk'] ?? '')) !== '' ? $m['tajuk'] : tajuk_minit_lalai($m);
    $penutup = trim((string)($m['penutup'] ?? '')) !== '' ? $m['penutup'] : penutup_minit_lalai($m['masa_tamat'] ?? null);
    $singkatan = $T['singkatan'] ? ' <b>' . h($T['singkatan']) . '</b>' : '';

    ob_start();
    ?>
<div class="surat minit">
  <?php if (!empty($T['kop_surat'])): ?><img class="kop" src="<?= h($T['kop_surat']) ?>" alt=""><?php endif; ?>

  <table class="ruj">
    <tr><td>Rujukan Kami</td><td>: <?= $v($m['rujukan'] ?? '') ?></td></tr>
  </table>

  <p class="tajuk"><b><?= h($tajuk) ?></b></p>

  <table class="butiran">
    <tr><td>Tarikh</td><td>:</td><td><?= $v(tarikh_ms($m['tarikh'] ?? '', true)) ?></td></tr>
    <tr><td>Masa</td><td>:</td><td><?= $v($masa) ?></td></tr>
    <tr><td>Tempat</td><td>:</td><td><?= $v($m['tempat'] ?? '') ?></td></tr>
    <tr><td>Tatacara</td><td>:</td><td><?= $v($m['tatacara'] ?? '') ?></td></tr>
  </table>

  <p class="tajuk-agenda jaga-bersama"><?= $tajukKh ?></p>
  <?= jadual_orang($kh['hadir'] ?? []) ?>

  <?php if (array_filter($kh['tidak'] ?? [], fn($o) => trim((string)($o['nama'] ?? '')) !== '')): ?>
  <p class="tajuk-agenda jaga-bersama">TIDAK HADIR</p>
  <?= jadual_orang($kh['tidak']) ?>
  <?php endif; ?>

  <?php if (array_filter($kh['jemputan'] ?? [], fn($o) => trim((string)($o['nama'] ?? '')) !== '')): ?>
  <p class="tajuk-agenda jaga-bersama">TURUT HADIR</p>
  <?= jadual_orang($kh['jemputan']) ?>
  <?php endif; ?>

  <?php foreach ($agenda as $ai => $a):
      $no = $ai + 1; $sub = 0; ?>
  <p class="tajuk-agenda jaga-bersama">AGENDA <?= $no ?>: <?= h(mb_strtoupper(trim((string)($a['tajuk'] ?? '')))) ?></p>
    <?php foreach (gabung_senarai($a['blok'] ?? []) as $b):
        $j = $b['jenis'] ?? 'perenggan';
        if ($j === 'perenggan' && trim((string)($b['isi'] ?? '')) !== ''): ?>
  <p><?= nl2br(tebal($b['isi'])) ?></p>
    <?php elseif ($j === 'sub' && trim((string)($b['isi'] ?? '')) !== ''): $sub++; ?>
  <p class="sub"><span><?= $no . '.' . $sub ?></span><?= nl2br(tebal($b['isi'])) ?></p>
    <?php elseif ($j === 'senarai' && ($baris = baris_teks($b['isi'] ?? ''))): ?>
  <ol class="roman"><?php foreach ($baris as $x): ?><li><?= tebal($x) ?></li><?php endforeach; ?></ol>
    <?php elseif ($j === 'usul' && (trim((string)($b['dicadang'] ?? '')) . trim((string)($b['disokong'] ?? '')) . trim((string)($b['keputusan'] ?? ''))) !== ''): ?>
  <table class="usul">
    <?php if (trim((string)($b['dicadang'] ?? '')) !== ''): ?><tr><td>Dicadangkan oleh</td><td>:</td><td><?= h($b['dicadang']) ?></td></tr><?php endif; ?>
    <?php if (trim((string)($b['disokong'] ?? '')) !== ''): ?><tr><td>Disokong oleh</td><td>:</td><td><?= h($b['disokong']) ?></td></tr><?php endif; ?>
    <?php if (trim((string)($b['keputusan'] ?? '')) !== ''): ?><tr><td>Keputusan</td><td>:</td><td><b><?= h($b['keputusan']) ?></b></td></tr><?php endif; ?>
  </table>
    <?php elseif ($j === 'tindakan' && ($pihak = pihak_tindakan($b['isi'] ?? ''))): ?>
  <p class="tindakan-minit"><b>Tindakan:</b> <?= h(implode(', ', $pihak)) ?></p>
    <?php endif; endforeach; ?>
  <?php endforeach; ?>

  <p class="penutup-minit"><?= tebal($penutup) ?></p>
  <p>Sekian, terima kasih.</p>

  <div class="tt-dua">
    <div>
      <p>Disediakan oleh,</p>
      <div class="ruang-tt"><?php if (!empty($m['tandatangan']) && url_tandatangan() !== ''): ?><img src="<?= h(url_tandatangan()) ?>" alt=""><?php endif; ?></div>
      <div class="garis-tt"></div>
      <p class="pnt"><b><?= $v($m['sedia_nama'] ?? '') ?></b><br>
        (<?= h($m['sedia_jawatan'] ?? '') ?><?= $singkatan ?>)<?= !empty($m['sedia_no']) ? '<br>(' . h($m['sedia_no']) . ')' : '' ?></p>
    </div>
    <div>
      <p>Disahkan oleh,</p>
      <div class="ruang-tt"></div>
      <div class="garis-tt"></div>
      <p class="pnt"><b><?= $v($m['sah_nama'] ?? '') ?></b><br>
        (<?= h($m['sah_jawatan'] ?? '') ?><?= $singkatan ?>)<?= !empty($m['sah_no']) ? '<br>(' . h($m['sah_no']) . ')' : '' ?></p>
    </div>
  </div>
</div>
<?php
    return ob_get_clean();
}

// Senarai i, ii, iii yang ditulis dalam beberapa blok berturutan dicantum menjadi satu senarai
// supaya penomboran bersambung (bukan bermula semula di "i" bagi setiap blok)
function gabung_senarai(array $blok): array
{
    $out = [];
    foreach ($blok as $b) {
        $akhir = count($out) - 1;
        if (($b['jenis'] ?? '') === 'senarai' && $akhir >= 0 && ($out[$akhir]['jenis'] ?? '') === 'senarai') {
            $out[$akhir]['isi'] = rtrim((string)$out[$akhir]['isi']) . "\n" . (string)($b['isi'] ?? '');
            continue;
        }
        $out[] = $b;
    }
    return $out;
}

// Pihak yang bertanggungjawab bagi blok Tindakan (satu baris satu pihak;
// format lama "Pihak | Perkara" diterima - hanya bahagian pihak digunakan)
function pihak_tindakan($s): array
{
    $p = [];
    foreach (baris_teks($s) as $x) {
        $x = trim(explode('|', $x, 2)[0]);
        if ($x !== '' && !in_array($x, $p, true)) $p[] = $x;
    }
    return $p;
}

function baris_teks($s): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string)$s)), fn($x) => $x !== ''));
}

function muat_minit(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM minit WHERE id = ?');
    $st->execute([$id]);
    $m = $st->fetch();
    if (!$m) return null;
    $m['kehadiran'] = json_selamat($m['kehadiran'], ['hadir' => [], 'tidak' => [], 'jemputan' => []]);
    $m['agenda'] = json_selamat($m['agenda'], []);
    return $m;
}
