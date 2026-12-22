<?php
// Hantar tandatangan digital (hanya selepas log masuk). Fail disimpan dalam simpanan/ yang dilindungi.
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/notis.php';
perlu_login();

if (($_GET['k'] ?? '') !== 'tandatangan') {
    http_response_code(404);
    exit;
}
$asas = realpath(__DIR__);
$laluan = realpath(__DIR__ . '/' . tetapan('tandatangan'));
if (!$laluan || !str_starts_with($laluan, $asas . DIRECTORY_SEPARATOR . 'simpanan') || !is_file($laluan)) {
    http_response_code(404);
    exit;
}
hantar_fail($laluan, 'image/png', 'tandatangan.png', true, true); // tandatangan disimpan berencrypt
