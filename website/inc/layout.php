<?php
function ikon(string $n): string
{
    $p = [
        'index'     => '<path d="M3 12l9-8 9 8"/><path d="M5 10v10h5v-6h4v6h5V10"/>',
        'ahli'      => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.4-5.5 6.5-5.5s5.7 1.9 6.5 5.5"/><circle cx="17.5" cy="9" r="2.5"/><path d="M17 14.5c2.3.2 3.9 1.8 4.5 4.5"/>',
        'ringkasan' => '<path d="M4 20V10"/><path d="M10 20V4"/><path d="M16 20v-7"/><path d="M22 20H2"/>',
        'mesyuarat' => '<rect x="3" y="4.5" width="18" height="16" rx="2"/><path d="M3 9.5h18"/><path d="M8 2.5v4"/><path d="M16 2.5v4"/><path d="M7.5 14h4"/><path d="M7.5 17h7"/>',
        'tetapan'   => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'dokumen'   => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2.5h8a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        'borang'    => '<path d="M4 13.5V6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v7.5"/><path d="M2.5 13.5h5l1.5 3h6l1.5-3h5V19a1.5 1.5 0 0 1-1.5 1.5h-16A1.5 1.5 0 0 1 2.5 19z"/><path d="M9 9.5l2 2 4-4"/>',
        'minit'     => '<path d="M14 3H6.5A1.5 1.5 0 0 0 5 4.5v15A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5V8z"/><path d="M14 3v5h5"/><path d="M8.5 12.5h7"/><path d="M8.5 16h5"/>',
        'surat'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3.5 6.5l8.5 6 8.5-6"/>',
        'import'    => '<path d="M12 3v12"/><path d="M7 10l5 5 5-5"/><path d="M4 17v3h16v-3"/>',
        'keluar'    => '<path d="M15 4h4v16h-4"/><path d="M10 8l-4 4 4 4"/><path d="M6 12h10"/>',
        'pengguna'  => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>',
        'audit'     => '<path d="M12 2.5l8 3.5v6c0 5-3.5 8.5-8 9.5-4.5-1-8-4.5-8-9.5V6z"/><path d="M8.5 12l2.5 2.5 4.5-5"/>',
        'sandaran'  => '<ellipse cx="12" cy="5.5" rx="8" ry="3"/><path d="M4 5.5v13c0 1.7 3.6 3 8 3s8-1.3 8-3v-13"/><path d="M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
        'kehadiran' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.3-5.5 6.5-5.5s5.7 1.9 6.5 5.5"/><path d="M15.5 11.5l2 2 4-4.5"/>',
        'peti'      => '<path d="M7 18a4.5 4.5 0 0 1-.5-9A6 6 0 0 1 18 8.5a4 4 0 0 1 0 8"/><rect x="9" y="13" width="6" height="7" rx="1"/><path d="M10.5 13v-1.5a1.5 1.5 0 0 1 3 0V13"/>',
        'akaun'     => '<rect x="4" y="10.5" width="16" height="10.5" rx="2"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/>',
    ];
    return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$n] ?? '') . '</svg>';
}

function kepala(string $tajuk, string $aktif = ''): void
{
    // Lencana: bilangan borang yang belum selesai
    $lencana = [];
    try {
        $lencana['borang'] = (int)db()->query("SELECT COUNT(*) FROM borang WHERE status IN ('Baru','Disemak','Menunggu ALK')")->fetchColumn();
    } catch (Throwable $e) {
    }
    // Menu mengikut kategori
    $menu = [
        'Utama'     => ['index' => ['dashboard.php', 'Dashboard']],
        'Keahlian'  => ['ahli' => ['ahli.php', 'Senarai Ahli'], 'borang' => ['borang.php', 'Borang Masuk'], 'import' => ['import.php', 'Import Excel']],
        'Kewangan'  => ['ringkasan' => ['ringkasan.php', 'Ringkasan Kewangan']],
        'Mesyuarat' => ['mesyuarat' => ['mesyuarat.php', 'Notis Panggilan'], 'minit' => ['minit.php', 'Minit Mesyuarat'], 'kehadiran' => ['kehadiran.php', 'Kehadiran']],
        'Surat-menyurat' => ['surat' => ['surat.php', 'Surat Rasmi']],
        'Dokumen'   => ['dokumen' => ['dokumen.php', 'Fail Dokumen']],
        'Tetapan'   => ['tetapan' => ['tetapan.php', 'Tetapan Surat']],
        'Keselamatan' => ['pengguna' => ['pengguna.php', 'Pengguna'], 'audit' => ['audit.php', 'Log Audit'], 'sandaran' => ['sandaran.php', 'Sandaran'], 'peti' => ['peti_google.php', 'Peti Google']],
    ];
    // Sorok menu yang tidak dibenarkan untuk peranan semasa
    foreach ($menu as $kat => $item) {
        foreach ($item as $k => [$url]) {
            if ((in_array($url, HALAMAN_ADMIN, true) && !adalah_admin()) || (peranan() === 'pemerhati' && in_array($url, HALAMAN_TIDAK_PEMERHATI, true))) unset($menu[$kat][$k]);
        }
        if (!$menu[$kat]) unset($menu[$kat]);
    }
    ?>
<!DOCTYPE html>
<html lang="ms">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($tajuk) ?> · <?= h(NAMA_SISTEM) ?></title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="ada-sidebar peranan-<?= h(peranan()) ?>">
<aside class="sidebar" id="sidebar">
  <div class="brand"><span class="logo">S</span><div><b><?= h(NAMA_SISTEM) ?></b><small><?= h(NAMA_KOPERASI) ?></small></div></div>
  <nav>
    <?php foreach ($menu as $kategori => $item): ?>
      <div class="kategori"><?= h($kategori) ?></div>
      <?php foreach ($item as $k => [$url, $label]): ?>
        <a href="<?= $url ?>" class="<?= $aktif === $k ? 'aktif' : '' ?>"><?= ikon($k) ?><span><?= h($label) ?></span><?php if (!empty($lencana[$k])): ?><em class="lencana"><?= (int)$lencana[$k] ?></em><?php endif; ?></a>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>
  <div class="sidebar-bawah">
    <a href="akaun.php" class="pengguna <?= $aktif === 'akaun' ? 'aktif' : '' ?>" title="Akaun saya"><span class="avatar"><?= h(mb_strtoupper(mb_substr($_SESSION['nama_penuh'] ?? '?', 0, 1))) ?></span><span><?= h($_SESSION['nama_penuh'] ?? '') ?><small><?= h(PERANAN[peranan()] ?? '') ?></small></span></a>
    <a href="logout.php" class="keluar"><?= ikon('keluar') ?><span>Log keluar</span></a>
  </div>
</aside>
<div class="lapik" id="lapik"></div>
<div class="kawasan">
  <header class="bar-mudah">
    <button class="hamburger" id="hamburger" aria-label="Buka menu"><span></span><span></span><span></span></button>
    <b><?= h(NAMA_SISTEM) ?></b>
  </header>
  <main class="kandungan">
  <div class="amaran-sesi" id="amaranSesi" hidden>⏳ Sesi akan tamat dalam <b id="bakiSesi">2:00</b> kerana tiada aktiviti. <button type="button" class="butang" id="lanjutSesi">Teruskan sesi</button></div>
<?php
}

function kaki(): void
{
    ?>
  </main>
</div>
<script>
(function () {
  var b = document.body, t = document.getElementById('hamburger'), l = document.getElementById('lapik');
  t.addEventListener('click', function () { b.classList.toggle('menu-buka'); });
  l.addEventListener('click', function () { b.classList.remove('menu-buka'); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') b.classList.remove('menu-buka'); });
})();
// Amaran & tamat sesi automatik (<?= TAMAT_TANPA_AKTIVITI / 60 ?> minit tanpa aktiviti)
(function () {
  var csrf = <?= json_encode(csrf_token()) ?>, tamat = Date.now() + <?= TAMAT_TANPA_AKTIVITI ?> * 1000;
  var kotak = document.getElementById('amaranSesi'), baki = document.getElementById('bakiSesi');
  function status() {
    fetch('sesi.php?status=1', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j.aktif) { location.href = 'logout.php?tamat=1'; return; }
      tamat = Date.now() + j.baki * 1000;
    }).catch(function () {});
  }
  function lanjut() {
    var fd = new FormData(); fd.append('csrf', csrf);
    fetch('sesi.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j.aktif) { location.href = 'logout.php?tamat=1'; return; }
      tamat = Date.now() + j.baki * 1000; kotak.hidden = true;
    });
  }
  document.getElementById('lanjutSesi').addEventListener('click', lanjut);
  // Aktiviti di halaman (menaip, klik) melanjutkan sesi - maksimum sekali setiap 5 minit
  var akhirLanjut = Date.now();
  ['keydown', 'mousedown', 'touchstart'].forEach(function (ev) {
    document.addEventListener(ev, function () { if (Date.now() - akhirLanjut > 300000) { akhirLanjut = Date.now(); lanjut(); } }, { passive: true });
  });
  setInterval(function () {
    var s = Math.round((tamat - Date.now()) / 1000);
    if (s <= 0) { location.href = 'logout.php?tamat=1'; return; }
    if (s <= 120) { kotak.hidden = false; baki.textContent = Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2); }
    else kotak.hidden = true;
    if (s % 60 === 0) status(); // segerak dengan tab lain
  }, 1000);
})();
</script>
</body>
</html>
<?php
}
