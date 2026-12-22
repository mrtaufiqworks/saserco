<?php
// Laman utama awam: hanya pengenalan ringkas & butang log masuk (tiada pendaftaran)
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/notis.php';
try {
    $namaKop = (string)tetapan('nama_koperasi');
} catch (Throwable $e) {
    $namaKop = '';
}
$namaKop = $namaKop !== '' ? $namaKop : NAMA_SISTEM;
$masuk = !empty($_SESSION['user_id']);
$tahun = date('Y');
?>
<!DOCTYPE html>
<html lang="ms">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= h($namaKop) ?></title>
<link rel="icon" href="favicon.ico">
<link rel="stylesheet" href="assets/style.css">
<style>
.laman { min-height: 100vh; display: flex; flex-direction: column; background:
  radial-gradient(1200px 600px at 85% -10%, rgba(191,143,23,.25), transparent 60%),
  linear-gradient(160deg, var(--utama) 0%, var(--utama-gelap) 100%); color: #fff; }
.laman header { display: flex; align-items: center; gap: 12px; padding: 22px clamp(20px, 5vw, 56px); }
.laman header .logo { width: 40px; height: 40px; border-radius: 10px; background: #fff; color: var(--utama); display: grid; place-items: center; font-weight: 700; font-size: 20px; }
.laman header b { font-size: 18px; letter-spacing: .5px; }
.laman main { flex: 1; display: grid; place-items: center; padding: 24px clamp(20px, 5vw, 56px) 48px; }
.wira { max-width: 640px; text-align: center; }
.wira .jalur { width: 64px; height: 4px; background: #d9a92b; border-radius: 4px; margin: 0 auto 22px; }
.wira h1 { font-size: clamp(26px, 4.5vw, 40px); line-height: 1.2; margin: 0 0 14px; font-weight: 700; }
.wira p { font-size: 16px; line-height: 1.6; color: rgba(255,255,255,.85); margin: 0 auto 30px; max-width: 520px; }
.wira .butang-masuk { display: inline-flex; align-items: center; gap: 10px; background: #fff; color: var(--utama-gelap); font-weight: 700; font-size: 16px;
  padding: 14px 30px; border-radius: 999px; text-decoration: none; box-shadow: 0 10px 30px rgba(0,0,0,.25); transition: transform .15s, box-shadow .15s; }
.wira .butang-masuk:hover { transform: translateY(-2px); box-shadow: 0 14px 36px rgba(0,0,0,.3); text-decoration: none; }
.wira .butang-masuk svg { width: 18px; height: 18px; }
.wira .nota { margin-top: 18px; font-size: 13px; color: rgba(255,255,255,.65); }
.laman footer { padding: 18px clamp(20px, 5vw, 56px); font-size: 12px; color: rgba(255,255,255,.6); display: flex; justify-content: space-between; flex-wrap: wrap; gap: 8px; }
</style>
</head>
<body class="laman">
  <header><span class="logo">S</span><b><?= h(NAMA_SISTEM) ?></b></header>
  <main>
    <div class="wira">
      <div class="jalur"></div>
      <h1><?= h($namaKop) ?></h1>
      <p>Sistem pengurusan urus setia koperasi: rekod keahlian, mesyuarat, minit, surat rasmi dan dokumen.</p>
      <?php if ($masuk): ?>
        <a class="butang-masuk" href="dashboard.php">Teruskan ke Dashboard
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
      <?php else: ?>
        <a class="butang-masuk" href="login.php">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="10.5" width="16" height="10.5" rx="2"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg>
          Log masuk</a>
      <?php endif; ?>
      <div class="nota">🔒 Akses terhad kepada Anggota Lembaga &amp; urus setia yang berdaftar sahaja.</div>
    </div>
  </main>
  <footer><span>© <?= $tahun ?> <?= h($namaKop) ?></span><span>Sambungan selamat · Aktiviti direkodkan</span></footer>
</body>
</html>
