<?php
// Carian ahli (JSON) untuk borang surat, minit & borang masuk.
// Tidak memulangkan data sulit; alamat diambil berasingan untuk SATU ahli yang dipilih.
require_once __DIR__ . '/inc/db.php';
header('Content-Type: application/json; charset=utf-8');
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo '[]';
    exit;
}
if (isset($_GET['alamat'])) {
    $st = db()->prepare('SELECT * FROM ahli WHERE id = ?');
    $st->execute([(int)$_GET['alamat']]);
    $a = $st->fetch();
    if (!$a) {
        echo json_encode(['alamat' => '']);
        exit;
    }
    $a = ahli_penuh($a);
    audit('LIHAT_ALAMAT', 'ahli id=' . $a['id'], 'Untuk surat');
    echo json_encode(['alamat' => (string)($a['alamat'] ?? ''), 'ralat' => $a['_ralat_peti'] ?? null], JSON_UNESCAPED_UNICODE);
    exit;
}
$q = trim($_GET['q'] ?? '');
if (mb_strlen($q) < 2) {
    echo '[]';
    exit;
}
$like = '%' . $q . '%';
// No KP diencrypt: padanan tepat melalui indeks buta
$st = db()->prepare("SELECT id, no_anggota, nama, jantina, batch FROM ahli
    WHERE nama LIKE ? OR no_anggota LIKE ? OR no_kp_bi = ?
    ORDER BY nama LIMIT 10");
$st->execute([$like, $like, bi('no_kp', $q) ?? '']);
echo json_encode($st->fetchAll(), JSON_UNESCAPED_UNICODE);
