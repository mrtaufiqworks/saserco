<?php
require_once __DIR__ . '/inc/db.php';
if (!empty($_SESSION['user_id'])) {
    audit('LOG_KELUAR', '', isset($_GET['tamat']) ? 'Tamat masa (tiada aktiviti)' : '');
    db()->prepare('UPDATE pengguna SET sesi_token = NULL WHERE id = ? AND sesi_token = ?')->execute([$_SESSION['user_id'], $_SESSION['sesi_token'] ?? '']);
}
$mesej = isset($_GET['tamat']) ? 'Sesi tamat kerana tiada aktiviti. Sila log masuk semula.' : 'Anda telah log keluar dengan selamat.';
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Strict']);
}
session_destroy();
session_start();
session_regenerate_id(true);
$_SESSION['mesej_login'] = $mesej;
header('Location: login.php');
