<?php
// Bingkai ringkas untuk halaman log masuk / 2FA / sahkan semula
function kepala_auth(string $tajuk): void
{
    ?>
<!DOCTYPE html>
<html lang="ms">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= h($tajuk) ?> · <?= h(NAMA_SISTEM) ?></title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="halaman-login">
<div class="kotak-login">
  <div class="brand besar"><span class="logo">S</span><div><b><?= h(NAMA_SISTEM) ?></b><small><?= h(NAMA_KOPERASI) ?></small></div></div>
<?php
}

function kaki_auth(): void
{
    ?>
  <p class="kecil nota-aman">🔒 Sambungan selamat · Aktiviti direkodkan</p>
</div>
</body>
</html>
<?php
}
