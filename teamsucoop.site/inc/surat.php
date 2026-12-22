<?php
// ================================================================
//  Surat rasmi keluaran koperasi: templat & data
//  (guna tetapan, format tarikh & kop yang sama dengan notis panggilan)
// ================================================================
require_once __DIR__ . '/notis.php';

// Jenis blok isi surat
const BLOK_SURAT = [
    'perenggan' => 'Perenggan bernombor',
    'biasa'     => 'Perenggan biasa (tanpa nombor)',
    'senarai'   => 'Senarai a, b, c (satu baris satu item)',
    'butiran'   => 'Butiran  Label : Nilai (satu baris, guna | antara label & nilai)',
];
const KATEGORI_SURAT = ['Surat Am', 'Surat kepada Ahli', 'Surat kepada Agensi / Bank', 'Surat Pengesahan', 'Surat Lantikan', 'Surat Jemputan', 'Surat Makluman'];
const STATUS_SURAT = ['Draf', 'Dihantar'];

function rujukan_surat_lalai(int $bil, int $tahun): string
{
    return tetapan('kod_rujukan') . '/SR/' . $tahun . '(' . $bil . ')';
}

function nama_fail_surat(array $s): string
{
    $t = mb_strtoupper(trim(preg_replace('/\*\*/', '', (string)($s['tajuk'] ?? 'SURAT'))));
    $t = mb_substr($t, 0, 60);
    $n = 'SR_' . $s['bil'] . '-' . $s['tahun'] . '_' . str_replace('-', '', (string)($s['tarikh'] ?: date('Y-m-d'))) . '_' . $t;
    return trim(preg_replace('/[^A-Za-z0-9_\-]+/', '_', $n), '_');
}

function baris(string $s): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $s)), fn($x) => $x !== ''));
}

// $s: data surat; $blok: senarai ['jenis' => .., 'kandungan' => ..]
function render_surat(array $s, array $blok): string
{
    $T = tetapan();
    $kosong = '<span class="belum-isi">[belum diisi]</span>';
    $v = fn($x) => trim((string)$x) === '' ? $kosong : h($x);
    $no = trim((string)($s['pembuka'] ?? '')) !== '' ? 2 : 1;

    ob_start();
    ?>
<div class="surat">
  <?php if (!empty($T['kop_surat'])): ?><img class="kop" src="<?= h($T['kop_surat']) ?>" alt=""><?php endif; ?>

  <table class="ruj">
    <tr><td>Rujukan Kami</td><td>: <?= $v($s['rujukan'] ?? '') ?></td></tr>
    <tr><td>Tarikh</td><td>: <?= $v(tarikh_ms($s['tarikh'] ?? '')) ?></td></tr>
  </table>

  <p class="penerima"><?php
    $b = baris((string)($s['penerima'] ?? ''));
    echo $b ? implode('<br>', array_map('tebal', $b)) : $kosong;
  ?></p>
  <?php if (trim((string)($s['sapaan'] ?? '')) !== ''): ?><p><?= h($s['sapaan']) ?></p><?php endif; ?>
  <p class="tajuk"><b><?= trim((string)($s['tajuk'] ?? '')) === '' ? $kosong : nl2br(h(str_replace('**', '', $s['tajuk']))) ?></b></p>

  <?php if (trim((string)($s['pembuka'] ?? '')) !== ''): ?><p><?= tebal($s['pembuka']) ?></p><?php endif; ?>

  <?php foreach ($blok as $bk):
      $isi = trim((string)$bk['kandungan']);
      if ($isi === '') continue;
      switch ($bk['jenis']):
        case 'perenggan': ?>
  <p class="nom"><span><?= $no++ ?>.</span><?= nl2br(tebal($isi)) ?></p>
<?php     break;
        case 'senarai': ?>
  <ol class="agenda">
    <?php foreach (baris($isi) as $item): ?><li><?= tebal($item) ?></li><?php endforeach; ?>
  </ol>
<?php     break;
        case 'butiran': ?>
  <table class="butiran">
    <?php foreach (baris($isi) as $r): [$lab, $nil] = array_pad(array_map('trim', explode('|', $r, 2)), 2, ''); ?>
      <tr><td><?= tebal($lab) ?></td><td>:</td><td><?= tebal($nil) ?></td></tr>
    <?php endforeach; ?>
  </table>
<?php     break;
        default: ?>
  <p><?= nl2br(tebal($isi)) ?></p>
<?php endswitch; endforeach; ?>

  <?php if (trim((string)($s['penutup'] ?? '')) !== ''): ?><p><?= tebal($s['penutup']) ?></p><?php endif; ?>

  <div class="tt">
    <p><?= h($s['salam'] ?? 'Yang Benar,') ?></p>
    <div class="ruang-tt">
      <?php if (!empty($s['tandatangan']) && url_tandatangan() !== ''): ?><img src="<?= h(url_tandatangan()) ?>" alt=""><?php endif; ?>
    </div>
    <div class="garis-tt"></div>
    <p class="pnt"><b>(<?= h(mb_strtoupper($s['pnt_nama'] ?? '')) ?>)<?= !empty($s['pnt_no_anggota']) ? ' (' . h($s['pnt_no_anggota']) . ')' : '' ?></b><br>
      <?= h($s['pnt_jawatan'] ?? '') ?><br>
      <?= h(mb_strtoupper($T['nama_koperasi'])) ?><?= $T['singkatan'] ? ' (<b>' . h($T['singkatan']) . '</b>)' : '' ?></p>
  </div>

  <?php if (trim((string)($s['sk'] ?? '')) !== ''): ?>
  <table class="sk">
    <?php foreach (baris($s['sk']) as $i => $r): ?>
      <tr><td><?= $i === 0 ? 's.k' : '' ?></td><td><?= h($r) ?></td></tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>
</div>
<?php
    return ob_get_clean();
}

function muat_surat(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM surat WHERE id = ?');
    $st->execute([$id]);
    $s = $st->fetch();
    if (!$s) return null;
    $st = db()->prepare('SELECT jenis, kandungan FROM surat_blok WHERE surat_id = ? ORDER BY susunan');
    $st->execute([$id]);
    $s['blok'] = $st->fetchAll();
    return $s;
}

function bil_surat_seterusnya(int $tahun): int
{
    $st = db()->prepare('SELECT COALESCE(MAX(bil), 0) + 1 FROM surat WHERE tahun = ?');
    $st->execute([$tahun]);
    return (int)$st->fetchColumn();
}
