<?php
// Status & lanjutan sesi (untuk amaran kiraan detik)
require_once __DIR__ . '/inc/db.php';
header('Content-Type: application/json; charset=utf-8');
if (empty($_SESSION['user_id'])) {
    echo json_encode(['aktif' => false]);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') semak_csrf($_POST['csrf'] ?? ''); // lanjutkan: aktif_akhir dikemas kini oleh semak_sesi()
echo json_encode(['aktif' => true, 'baki' => max(0, TAMAT_TANPA_AKTIVITI - (time() - (int)$_SESSION['aktif_akhir']))]);
