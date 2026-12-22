<?php
// Padam ahli (bersama rekod tahunannya). Hanya terima POST.
require_once __DIR__ . '/inc/db.php';
perlu_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ahli.php');
    exit;
}
semak_csrf($_POST['csrf'] ?? '');

$st = db()->prepare('SELECT id, nama, no_anggota FROM ahli WHERE id = ?');
$st->execute([(int)($_POST['id'] ?? 0)]);
$a = $st->fetch();

if ($a) {
    // Padam data sulit di peti Google dahulu (PDPA: data dipadam sepenuhnya)
    if (peti_aktif()) {
        try {
            peti_padam('ahli:' . $a['id']);
        } catch (Throwable $e) {
            flash('Gagal memadam data sulit di peti Google: ' . $e->getMessage() . '. Rekod tidak dipadam.', 'ralat');
            header('Location: ahli_lihat.php?id=' . $a['id']);
            exit;
        }
    }
    db()->prepare('DELETE FROM ahli WHERE id = ?')->execute([$a['id']]);
    flash('Ahli ' . $a['nama'] . ($a['no_anggota'] ? ' (' . $a['no_anggota'] . ')' : '') . ' telah dipadam.');
} else {
    flash('Rekod ahli tidak dijumpai.', 'ralat');
}
header('Location: ahli.php');
