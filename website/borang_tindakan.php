<?php
// Tukar status borang (satu atau pukal). Lulus = laksana perubahan pada rekod ahli.
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/borang.php';
perlu_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: borang.php');
    exit;
}
semak_csrf($_POST['csrf'] ?? '');
$kembali = (string)($_POST['kembali'] ?? 'borang.php');
if (!preg_match('/^borang(_borang)?(\.php)?(\?[^\s]*)?$/', $kembali)) $kembali = 'borang.php';

$status = (string)($_POST['status'] ?? '');
$tarikh = (string)($_POST['tarikh'] ?? '');
if (!DateTime::createFromFormat('!Y-m-d', $tarikh)) $tarikh = date('Y-m-d');
$rujukan = trim((string)($_POST['rujukan'] ?? '')) ?: null;
$ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));

if (!$ids || !in_array($status, STATUS_BORANG, true) || $status === 'Baru') {
    flash('Tiada borang dipilih atau tindakan tidak sah.', 'ralat');
    header('Location: ' . $kembali);
    exit;
}

// proses ikut susunan tarikh terima (No Anggota baharu diberi mengikut turutan)
$in = implode(',', array_fill(0, count($ids), '?'));
$st = db()->prepare("SELECT id FROM borang WHERE id IN ($in) ORDER BY tarikh_terima, id");
$st->execute($ids);
$ok = []; $gagal = [];
foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $bid) {
    [$jaya, $mesej] = tukar_status_borang((int)$bid, $status, $tarikh, $rujukan);
    if ($jaya) $ok[] = $mesej; else $gagal[] = $mesej;
}
$teks = ($ok ? count($ok) . " borang dikemas kini:\n" . implode("\n", $ok) : '')
      . ($gagal ? ($ok ? "\n\n" : '') . 'Tidak dapat diproses:' . "\n" . implode("\n", $gagal) : '');
flash($teks, $gagal ? 'ralat' : 'berjaya');
header('Location: ' . $kembali);
