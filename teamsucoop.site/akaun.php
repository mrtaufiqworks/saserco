<?php
// Akaun saya: kata laluan, emel notifikasi, 2FA & kod pemulihan, peranti, aktiviti
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();
$pdo = db();
$id = (int)$_SESSION['user_id'];
$muat = function () use ($pdo, $id) {
    $st = $pdo->prepare('SELECT * FROM pengguna WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch();
};
$u = $muat();
$wajib = !empty($_SESSION['perlu_tukar_kl']);
$ralat = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    semak_csrf($_POST['csrf'] ?? '');
    $t = $_POST['tindakan'] ?? '';
    if ($t === 'kata_laluan') {
        $baru = (string)($_POST['kata_laluan_baru'] ?? '');
        if (!password_verify((string)($_POST['kata_laluan'] ?? ''), $u['kata_laluan'])) {
            $ralat = 'Kata laluan semasa salah.';
            audit('TUKAR_KL_GAGAL', '', 'Kata laluan semasa salah');
        } elseif ($baru !== (string)($_POST['kata_laluan2'] ?? '')) {
            $ralat = 'Kata laluan baharu tidak sepadan.';
        } elseif (password_verify($baru, $u['kata_laluan'])) {
            $ralat = 'Kata laluan baharu mesti berbeza daripada yang lama.';
        } elseif ($e = semak_kata_laluan($baru, $u['nama_pengguna'])) {
            $ralat = $e;
        } else {
            $token = bin2hex(random_bytes(32)); // tamatkan sesi lain
            $pdo->prepare('UPDATE pengguna SET kata_laluan = ?, perlu_tukar_kl = 0, kata_laluan_ditukar = NOW(), sesi_token = ? WHERE id = ?')
                ->execute([hash_kata_laluan($baru), $token, $id]);
            session_regenerate_id(true);
            $_SESSION['sesi_token'] = $token;
            $_SESSION['perlu_tukar_kl'] = 0;
            audit('KATA_LALUAN_DITUKAR');
            maklum_pengguna($id, 'Kata laluan ditukar', 'Kata laluan akaun SASERCO anda baru sahaja ditukar (' . date('d/m/Y h:i A') . ', ' . nama_peranti() . ").\n\nJika bukan anda, maklumkan admin SEGERA.");
            flash('Kata laluan berjaya ditukar. Semua sesi lain telah dilog keluar.');
            header('Location: ' . ($wajib ? 'dashboard.php' : 'akaun.php'));
            exit;
        }
    } elseif ($t === 'emel' && !$wajib) {
        $emel = trim((string)($_POST['emel'] ?? ''));
        if (!password_verify((string)($_POST['kata_laluan'] ?? ''), $u['kata_laluan'])) {
            $ralat = 'Kata laluan semasa salah.';
        } elseif ($emel !== '' && !filter_var($emel, FILTER_VALIDATE_EMAIL)) {
            $ralat = 'Alamat emel tidak sah.';
        } else {
            $lama = (string)dec($u['emel'] ?? '');
            $pdo->prepare('UPDATE pengguna SET emel = ? WHERE id = ?')->execute([$emel === '' ? null : enc($emel), $id]);
            audit('EMEL_DITUKAR');
            if ($lama !== '' && smtp_sedia()) hantar_emel($lama, '[' . NAMA_SISTEM . '] Emel notifikasi ditukar', bungkus_notis("Emel notifikasi akaun SASERCO anda telah ditukar.\nJika bukan anda, maklumkan admin SEGERA."));
            flash('Emel notifikasi dikemas kini.');
            header('Location: akaun.php');
            exit;
        }
    } elseif ($t === 'kod_baru' && !$wajib) {
        perlu_sah_semula(TEMPOH_SAH_SEMULA, 'akaun.php');
        $kod = jana_kod_pemulihan();
        $pdo->prepare('UPDATE pengguna SET kod_pemulihan = ? WHERE id = ?')->execute([enc(json_encode(array_map('hash_kod_pemulihan', $kod))), $id]);
        audit('KOD_PEMULIHAN_BAHARU');
        maklum_pengguna($id, 'Kod pemulihan baharu dijana', "Kod pemulihan baharu telah dijana. Kod lama tidak lagi sah.\n\nJika bukan anda, maklumkan admin SEGERA.");
        $_SESSION['kod_papar'] = $kod;
        header('Location: akaun.php#kod');
        exit;
    } elseif ($t === 'lupa_peranti' && !$wajib) {
        $pdo->prepare('DELETE FROM peranti_dikenali WHERE pengguna_id = ?')->execute([$id]);
        audit('PERANTI_DILUPAKAN');
        flash('Semua peranti dilupakan. Log masuk seterusnya dari mana-mana peranti akan menghantar notifikasi emel.');
        header('Location: akaun.php');
        exit;
    }
}

$kodPapar = $_SESSION['kod_papar'] ?? null;
unset($_SESSION['kod_papar']);
$bakiKod = count(json_decode((string)dec($u['kod_pemulihan'] ?? ''), true) ?: []);
$st = $pdo->prepare('SELECT * FROM peranti_dikenali WHERE pengguna_id = ? ORDER BY terakhir DESC');
$st->execute([$id]);
$peranti = $st->fetchAll();
$st = $pdo->prepare('SELECT masa, tindakan, sasaran, ip FROM audit_log WHERE pengguna_id = ? ORDER BY id DESC LIMIT 12');
$st->execute([$id]);
$aktiviti = $st->fetchAll();
$tok = h(csrf_token());

kepala('Akaun saya', 'akaun');
?>
<div class="tajuk-baris"><h1>Akaun saya</h1></div>
<?= papar_flash() ?>
<?php if ($wajib): ?><div class="amaran ralat"><b>Anda wajib menukar kata laluan sebelum meneruskan.</b> Kata laluan semasa tidak memenuhi dasar keselamatan baharu atau telah ditetapkan oleh admin.</div><?php endif; ?>
<?php if ($ralat): ?><div class="amaran ralat"><?= h($ralat) ?></div><?php endif; ?>

<?php if (!$wajib): ?>
<section class="kad">
  <h2>Maklumat akaun</h2>
  <div class="grid-borang">
    <div><span class="kecil">Nama</span><br><b><?= h($u['nama_penuh']) ?></b></div>
    <div><span class="kecil">Nama pengguna</span><br><b><?= h($u['nama_pengguna']) ?></b></div>
    <div><span class="kecil">Peranan</span><br><b><?= h(PERANAN[$u['peranan']] ?? $u['peranan']) ?></b></div>
    <div><span class="kecil">Kata laluan ditukar</span><br><b><?= $u['kata_laluan_ditukar'] ? h(date('d/m/Y', strtotime($u['kata_laluan_ditukar']))) : '-' ?></b></div>
  </div>
</section>
<?php endif; ?>

<section class="kad">
  <h2>Tukar kata laluan</h2>
  <form method="post" autocomplete="off" class="grid-borang">
    <input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="tindakan" value="kata_laluan">
    <label>Kata laluan semasa<input type="password" name="kata_laluan" required autocomplete="current-password"></label>
    <label>Kata laluan baharu<input type="password" name="kata_laluan_baru" required minlength="12" maxlength="128" autocomplete="new-password" id="klBaru"></label>
    <label>Ulang kata laluan baharu<input type="password" name="kata_laluan2" required minlength="12" maxlength="128" autocomplete="new-password"></label>
    <p class="kecil penuh-lebar">Sekurang-kurangnya <b>12 aksara</b> dengan 3 daripada: huruf kecil, huruf besar, nombor, simbol. Tip: guna ayat pendek yang hanya anda tahu, cth. <i>Kopi-Pagi-Isnin-2027!</i></p>
    <div class="penuh-lebar"><button class="butang">Tukar kata laluan</button></div>
  </form>
</section>

<?php if (!$wajib): ?>
<section class="kad">
  <h2>Emel notifikasi keselamatan</h2>
  <p class="kecil">Amaran log masuk dari peranti baharu, akaun dikunci dan perubahan kata laluan dihantar ke emel ini.</p>
  <form method="post" autocomplete="off" class="grid-borang">
    <input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="tindakan" value="emel">
    <label>Emel<input type="email" name="emel" value="<?= h(dec($u['emel'] ?? '')) ?>" maxlength="150"></label>
    <label>Kata laluan semasa (pengesahan)<input type="password" name="kata_laluan" required autocomplete="current-password"></label>
    <div class="penuh-lebar"><button class="butang kedua">Simpan emel</button></div>
  </form>
</section>

<section class="kad" id="kod">
  <h2>Pengesahan dua langkah</h2>
  <p>✅ Aktif menggunakan aplikasi Authenticator. Baki kod pemulihan: <b><?= $bakiKod ?></b> / 10</p>
  <?php if ($kodPapar): ?>
    <div class="amaran berjaya">Kod pemulihan baharu (dipaparkan <b>sekali sahaja</b> — simpan sekarang):</div>
    <div class="kod-pemulihan"><?php foreach ($kodPapar as $k): ?><code><?= h($k) ?></code><?php endforeach; ?></div>
  <?php endif; ?>
  <form method="post" onsubmit="return confirm('Jana kod pemulihan baharu? Semua kod lama tidak lagi sah.');">
    <input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="tindakan" value="kod_baru">
    <button class="butang kedua">Jana kod pemulihan baharu</button>
  </form>
  <p class="kecil">Tukar telefon? Minta admin set semula 2FA anda; anda akan diminta imbas kod QR baharu semasa log masuk.</p>
</section>

<section class="kad">
  <h2>Peranti dikenali</h2>
  <div class="jadual-skrol"><table class="jadual">
    <tr><th>Peranti</th><th>IP terakhir</th><th>Pertama</th><th>Terakhir</th></tr>
    <?php foreach ($peranti as $p): ?>
      <tr><td><?= h(nama_peranti((string)$p['ua'])) ?></td><td><?= h($p['ip']) ?></td><td><?= h(date('d/m/Y', strtotime($p['pertama']))) ?></td><td><?= h(date('d/m/Y h:i A', strtotime($p['terakhir']))) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$peranti): ?><tr><td colspan="4" class="kecil">Tiada.</td></tr><?php endif; ?>
  </table></div>
  <form method="post" onsubmit="return confirm('Lupakan semua peranti?');" style="margin-top:10px">
    <input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="tindakan" value="lupa_peranti">
    <button class="butang kedua">Lupakan semua peranti</button>
  </form>
</section>

<section class="kad">
  <h2>Aktiviti terkini saya</h2>
  <div class="jadual-skrol"><table class="jadual">
    <tr><th>Masa</th><th>Tindakan</th><th>Sasaran</th><th>IP</th></tr>
    <?php foreach ($aktiviti as $r): ?>
      <tr><td class="nowrap"><?= h(date('d/m/Y h:i A', strtotime($r['masa']))) ?></td><td><?= h(label_audit($r['tindakan'])) ?></td><td class="kecil"><?= h($r['sasaran']) ?></td><td class="kecil"><?= h($r['ip']) ?></td></tr>
    <?php endforeach; ?>
  </table></div>
  <p class="kecil">Nampak aktiviti yang bukan anda? Tukar kata laluan segera dan maklumkan admin.</p>
</section>
<?php endif; ?>
<?php kaki();
