<?php
// Log audit (admin): siapa buat apa, bila, dari mana + semakan integriti rantai
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();
$pdo = db();

$semakan = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['tindakan'] ?? '') === 'semak') {
    semak_csrf($_POST['csrf'] ?? '');
    $semakan = semak_rantai_audit();
    audit('SEMAK_AUDIT', '', $semakan[0] ? "Sah ({$semakan[1]} rekod)" : "ROSAK pada id {$semakan[2]}");
    if (!$semakan[0]) {
        maklum_admin('AMARAN: Log audit telah diusik', "Semakan integriti log audit SASERCO GAGAL pada rekod id {$semakan[2]} ({$semakan[3]}).\nIni bermaksud seseorang mungkin telah mengubah atau memadam rekod audit terus dalam pangkalan data.\n\nSemak akses cPanel/phpMyAdmin dan tukar kata laluan pangkalan data.");
    }
}

$f = [
    'pengguna' => trim((string)($_GET['pengguna'] ?? '')),
    'tindakan' => trim((string)($_GET['tindakan'] ?? '')),
    'dari'     => preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['dari'] ?? '') ? $_GET['dari'] : '',
    'hingga'   => preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['hingga'] ?? '') ? $_GET['hingga'] : '',
    'sulit'    => !empty($_GET['sulit']),
];
$where = [];
$param = [];
if ($f['pengguna'] !== '') { $where[] = 'nama_pengguna = ?'; $param[] = $f['pengguna']; }
if ($f['tindakan'] !== '') { $where[] = 'tindakan LIKE ?'; $param[] = $f['tindakan'] . '%'; }
if ($f['dari'] !== '') { $where[] = 'masa >= ?'; $param[] = $f['dari'] . ' 00:00:00'; }
if ($f['hingga'] !== '') { $where[] = 'masa <= ?'; $param[] = $f['hingga'] . ' 23:59:59'; }
if ($f['sulit']) $where[] = "tindakan IN ('LIHAT_PENUH','BUKA_SUNTING_AHLI','BUKA_BORANG','SANDARAN','LOG_MASUK_GAGAL','2FA_GAGAL','AKAUN_DIKUNCI','AKSES_DITOLAK','SESI_DITOLAK','KOD_PEMULIHAN_DIGUNA','2FA_DISET_SEMULA','KATA_LALUAN_DISET_SEMULA','PENGGUNA_BAHARU','PENGGUNA_DIKEMASKINI')";
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$hal = max(1, (int)($_GET['hal'] ?? 1));
$saiz = 100;
$st = $pdo->prepare("SELECT COUNT(*) FROM audit_log $sqlWhere");
$st->execute($param);
$jumlah = (int)$st->fetchColumn();
$st = $pdo->prepare("SELECT * FROM audit_log $sqlWhere ORDER BY id DESC LIMIT $saiz OFFSET " . (($hal - 1) * $saiz));
$st->execute($param);
$rekod = $st->fetchAll();
$penggunaSenarai = $pdo->query('SELECT DISTINCT nama_pengguna FROM audit_log WHERE nama_pengguna <> "" ORDER BY nama_pengguna')->fetchAll(PDO::FETCH_COLUMN);
$tindakanSenarai = $pdo->query('SELECT DISTINCT tindakan FROM audit_log ORDER BY tindakan')->fetchAll(PDO::FETCH_COLUMN);
$tok = h(csrf_token());
$bahaya = ['LOG_MASUK_GAGAL', '2FA_GAGAL', 'AKAUN_DIKUNCI', 'AKSES_DITOLAK', 'SESI_DITOLAK', 'KOD_PEMULIHAN_DIGUNA'];

kepala('Log Audit', 'audit');
?>
<div class="tajuk-baris"><h1>Log audit</h1>
  <form method="post"><input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="tindakan" value="semak"><button class="butang kedua">🔍 Semak integriti log</button></form>
</div>
<?php if ($semakan): ?>
  <div class="amaran <?= $semakan[0] ? 'berjaya' : 'ralat' ?>"><?= $semakan[0]
    ? '✅ Log audit SAH — ' . number_format($semakan[1]) . ' rekod, tiada pengubahsuaian dikesan.'
    : '⚠️ LOG AUDIT TELAH DIUSIK pada rekod #' . (int)$semakan[2] . ' — ' . h($semakan[3]) . '. Semua admin telah dimaklumkan melalui emel.' ?></div>
<?php endif; ?>
<p class="kecil">Setiap rekod dirantai dengan HMAC-SHA256: jika sesiapa mengubah atau memadam rekod terus dalam pangkalan data, semakan integriti akan mengesannya. Data sulit (No KP, kata laluan, dll.) tidak pernah disimpan dalam log.</p>

<form class="kad penapis" method="get">
  <div class="grid-borang">
    <label>Pengguna<select name="pengguna"><option value="">Semua</option><?php foreach ($penggunaSenarai as $p): ?><option <?= $f['pengguna'] === $p ? 'selected' : '' ?>><?= h($p) ?></option><?php endforeach; ?></select></label>
    <label>Tindakan<select name="tindakan"><option value="">Semua</option><?php foreach ($tindakanSenarai as $t): ?><option value="<?= h($t) ?>" <?= $f['tindakan'] === $t ? 'selected' : '' ?>><?= h(label_audit($t)) ?></option><?php endforeach; ?></select></label>
    <label>Dari<input type="date" name="dari" value="<?= h($f['dari']) ?>"></label>
    <label>Hingga<input type="date" name="hingga" value="<?= h($f['hingga']) ?>"></label>
    <label class="radio"><input type="checkbox" name="sulit" value="1" <?= $f['sulit'] ? 'checked' : '' ?>> Tindakan sensitif sahaja</label>
    <div><button class="butang">Tapis</button> <a href="audit.php" class="kecil">Set semula</a></div>
  </div>
</form>

<section class="kad">
  <p class="kecil"><?= number_format($jumlah) ?> rekod</p>
  <div class="jadual-skrol"><table class="jadual">
    <tr><th>#</th><th>Masa</th><th>Pengguna</th><th>Tindakan</th><th>Sasaran</th><th>Butiran</th><th>IP / Peranti</th></tr>
    <?php foreach ($rekod as $r): ?>
    <tr class="<?= in_array($r['tindakan'], $bahaya, true) ? 'audit-rosak' : '' ?>">
      <td class="kecil"><?= (int)$r['id'] ?></td>
      <td class="nowrap"><?= h(date('d/m/Y', strtotime($r['masa']))) ?><br><span class="kecil"><?= h(date('h:i:s A', strtotime($r['masa']))) ?></span></td>
      <td><?= h($r['nama_pengguna'] ?: '-') ?></td>
      <td><?= h(label_audit($r['tindakan'])) ?></td>
      <td class="kecil"><?= h($r['sasaran']) ?></td>
      <td class="kecil"><?= h($r['butiran']) ?></td>
      <td class="kecil"><?= h($r['ip']) ?><br><?= h(nama_peranti((string)$r['ua'])) ?></td>
    </tr>
    <?php endforeach; ?>
  </table></div>
  <?php $halMaks = max(1, (int)ceil($jumlah / $saiz)); if ($halMaks > 1): $q = $_GET; ?>
    <div class="butang-butang" style="margin-top:10px">
      <?php if ($hal > 1): $q['hal'] = $hal - 1; ?><a class="butang kedua" href="?<?= h(http_build_query($q)) ?>">‹ Sebelum</a><?php endif; ?>
      <span class="kecil">Halaman <?= $hal ?> / <?= $halMaks ?></span>
      <?php if ($hal < $halMaks): $q['hal'] = $hal + 1; ?><a class="butang kedua" href="?<?= h(http_build_query($q)) ?>">Seterusnya ›</a><?php endif; ?>
    </div>
  <?php endif; ?>
</section>
<?php kaki();
