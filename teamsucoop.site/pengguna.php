<?php
// Pengurusan pengguna (admin sahaja): peranan, aktif, set semula kata laluan / 2FA
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();
perlu_sah_semula($_SERVER['REQUEST_METHOD'] === 'GET' ? TEMPOH_SAH_SEMULA : 1800);
$pdo = db();
$saya = (int)$_SESSION['user_id'];

function muat_pengguna(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM pengguna WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}
function bil_admin_aktif(): int
{
    return (int)db()->query("SELECT COUNT(*) FROM pengguna WHERE peranan = 'admin' AND aktif = 1")->fetchColumn();
}

$ralat = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    semak_csrf($_POST['csrf'] ?? '');
    $t = $_POST['tindakan'] ?? '';
    $sasaran = isset($_POST['id']) ? muat_pengguna((int)$_POST['id']) : null;

    if ($t === 'tambah') {
        $nama = trim((string)($_POST['nama_penuh'] ?? ''));
        $np = strtolower(trim((string)($_POST['nama_pengguna'] ?? '')));
        $emel = trim((string)($_POST['emel'] ?? ''));
        $per = (string)($_POST['peranan'] ?? '');
        $ada = $pdo->prepare('SELECT COUNT(*) FROM pengguna WHERE nama_pengguna = ?');
        $ada->execute([$np]);
        if ($nama === '' || !preg_match('/^[a-z0-9._-]{3,30}$/', $np)) $ralat = 'Isi nama penuh. Nama pengguna 3–30 aksara (huruf kecil, nombor, titik, sengkang).';
        elseif ((int)$ada->fetchColumn()) $ralat = 'Nama pengguna sudah digunakan.';
        elseif (!isset(PERANAN[$per])) $ralat = 'Peranan tidak sah.';
        elseif ($emel !== '' && !filter_var($emel, FILTER_VALIDATE_EMAIL)) $ralat = 'Emel tidak sah.';
        else {
            $sementara = kata_laluan_sementara();
            $pdo->prepare('INSERT INTO pengguna (nama_pengguna, kata_laluan, nama_penuh, peranan, emel, aktif, perlu_tukar_kl) VALUES (?, ?, ?, ?, ?, 1, 1)')
                ->execute([$np, hash_kata_laluan($sementara), $nama, $per, $emel === '' ? null : enc($emel)]);
            audit('PENGGUNA_BAHARU', $np, 'Peranan: ' . $per);
            maklum_admin('Pengguna baharu ditambah', "Akaun baharu \"$np\" ($nama) dengan peranan " . PERANAN[$per] . " telah dicipta oleh " . $_SESSION['nama_pengguna'] . '.');
            $_SESSION['kl_papar'] = [$np, $sementara];
            header('Location: pengguna.php');
            exit;
        }
    } elseif ($sasaran) {
        $np = $sasaran['nama_pengguna'];
        $diri = (int)$sasaran['id'] === $saya;
        $adminTerakhir = $sasaran['peranan'] === 'admin' && (int)$sasaran['aktif'] && bil_admin_aktif() <= 1;
        if ($t === 'kemaskini') {
            $per = (string)($_POST['peranan'] ?? $sasaran['peranan']);
            $aktif = !empty($_POST['aktif']) ? 1 : 0;
            $emel = trim((string)($_POST['emel'] ?? ''));
            $nama = trim((string)($_POST['nama_penuh'] ?? $sasaran['nama_penuh']));
            if (!isset(PERANAN[$per])) $ralat = 'Peranan tidak sah.';
            elseif ($emel !== '' && !filter_var($emel, FILTER_VALIDATE_EMAIL)) $ralat = 'Emel tidak sah.';
            elseif ($adminTerakhir && ($per !== 'admin' || !$aktif)) $ralat = 'Mesti ada sekurang-kurangnya seorang admin aktif.';
            else {
                $pdo->prepare('UPDATE pengguna SET nama_penuh = ?, peranan = ?, aktif = ?, emel = ?' . (!$aktif ? ', sesi_token = NULL' : '') . ' WHERE id = ?')
                    ->execute([$nama ?: $sasaran['nama_penuh'], $per, $aktif, $emel === '' ? null : enc($emel), $sasaran['id']]);
                $ubah = [];
                if ($per !== $sasaran['peranan']) $ubah[] = "peranan {$sasaran['peranan']} → $per";
                if ($aktif !== (int)$sasaran['aktif']) $ubah[] = $aktif ? 'diaktifkan' : 'dinyahaktifkan';
                audit('PENGGUNA_DIKEMASKINI', $np, implode('; ', $ubah) ?: 'maklumat');
                if ($ubah) maklum_admin('Akaun pengguna diubah', "Akaun \"$np\": " . implode('; ', $ubah) . ' (oleh ' . $_SESSION['nama_pengguna'] . ').');
                flash("Akaun $np dikemas kini.");
            }
        } elseif ($t === 'reset_2fa') {
            $pdo->prepare('UPDATE pengguna SET totp_aktif = 0, totp_rahsia = NULL, totp_langkah_akhir = NULL, kod_pemulihan = NULL, sesi_token = NULL WHERE id = ?')->execute([$sasaran['id']]);
            audit('2FA_DISET_SEMULA', $np);
            maklum_pengguna((int)$sasaran['id'], '2FA anda telah diset semula', "Admin telah set semula pengesahan dua langkah akaun SASERCO anda.\nAnda perlu imbas kod QR baharu semasa log masuk seterusnya.\n\nJika anda tidak meminta ini, hubungi admin SEGERA.");
            maklum_admin('2FA pengguna diset semula', "2FA akaun \"$np\" diset semula oleh " . $_SESSION['nama_pengguna'] . '.');
            flash("2FA untuk $np diset semula. Pengguna akan mendaftar semula pada log masuk seterusnya.");
        } elseif ($t === 'reset_kl') {
            $sementara = kata_laluan_sementara();
            $pdo->prepare('UPDATE pengguna SET kata_laluan = ?, perlu_tukar_kl = 1, sesi_token = NULL WHERE id = ?')->execute([hash_kata_laluan($sementara), $sasaran['id']]);
            audit('KATA_LALUAN_DISET_SEMULA', $np);
            maklum_pengguna((int)$sasaran['id'], 'Kata laluan anda telah diset semula', "Admin telah set semula kata laluan akaun SASERCO anda. Dapatkan kata laluan sementara daripada admin secara bersemuka/telefon.\n\nJika anda tidak meminta ini, hubungi admin SEGERA.");
            $_SESSION['kl_papar'] = [$np, $sementara];
        } elseif ($t === 'tamat_sesi') {
            $pdo->prepare('UPDATE pengguna SET sesi_token = NULL WHERE id = ?')->execute([$sasaran['id']]);
            audit('SESI_DITAMATKAN', $np);
            flash("Sesi $np ditamatkan.");
            if ($diri) {
                header('Location: login.php');
                exit;
            }
        }
        if (!$ralat) {
            header('Location: pengguna.php');
            exit;
        }
    }
}

$klPapar = $_SESSION['kl_papar'] ?? null;
unset($_SESSION['kl_papar']);
$senarai = $pdo->query('SELECT * FROM pengguna ORDER BY aktif DESC, peranan, nama_penuh')->fetchAll();
$tok = h(csrf_token());
kepala('Pengguna', 'pengguna');
?>
<div class="tajuk-baris"><h1>Pengguna &amp; peranan</h1></div>
<?= papar_flash() ?>
<?php if ($ralat): ?><div class="amaran ralat"><?= h($ralat) ?></div><?php endif; ?>
<?php if ($klPapar): ?>
  <div class="amaran berjaya">Kata laluan sementara untuk <b><?= h($klPapar[0]) ?></b>: <code class="kunci-manual"><?= h($klPapar[1]) ?></code><br>
  <span class="kecil">Dipaparkan <b>sekali sahaja</b>. Beri secara bersemuka / panggilan telefon — <b>jangan</b> hantar melalui WhatsApp atau emel. Pengguna wajib tukar kata laluan &amp; daftar 2FA semasa log masuk pertama.</span></div>
<?php endif; ?>

<section class="kad">
  <h2>Senarai pengguna</h2>
  <div class="jadual-skrol"><table class="jadual">
    <tr><th>Nama</th><th>Peranan</th><th>Status</th><th>2FA</th><th>Log masuk terakhir</th><th></th></tr>
    <?php foreach ($senarai as $p): $e = (string)dec($p['emel'] ?? ''); ?>
    <tr>
      <td><b><?= h($p['nama_penuh']) ?></b><br><span class="kecil"><?= h($p['nama_pengguna']) ?><?= $e ? ' · ' . h($e) : ' · <i>tiada emel</i>' ?></span></td>
      <td><?= h(PERANAN[$p['peranan']] ?? $p['peranan']) ?></td>
      <td><?= (int)$p['aktif'] ? '✅ Aktif' : '⛔ Tidak aktif' ?><?= $p['perlu_tukar_kl'] ? '<br><span class="kecil">Perlu tukar kata laluan</span>' : '' ?></td>
      <td><?= (int)$p['totp_aktif'] ? '✅' : '<span class="kecil">Belum daftar</span>' ?></td>
      <td class="kecil"><?= $p['log_masuk_akhir'] ? h(date('d/m/Y h:i A', strtotime($p['log_masuk_akhir']))) . '<br>' . h($p['ip_akhir']) : '-' ?></td>
      <td><details><summary class="butang kedua">Urus</summary>
        <form method="post" class="grid-borang kotak-urus">
          <input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="tindakan" value="kemaskini">
          <label>Nama penuh<input name="nama_penuh" value="<?= h($p['nama_penuh']) ?>" maxlength="150"></label>
          <label>Emel<input type="email" name="emel" value="<?= h($e) ?>" maxlength="150"></label>
          <label>Peranan<select name="peranan"><?php foreach (PERANAN as $k => $l): ?><option value="<?= $k ?>" <?= $p['peranan'] === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></label>
          <label class="radio"><input type="checkbox" name="aktif" value="1" <?= (int)$p['aktif'] ? 'checked' : '' ?>> Akaun aktif</label>
          <div class="penuh-lebar"><button class="butang">Simpan</button></div>
        </form>
        <div class="butang-butang" style="flex-wrap:wrap;margin-top:8px">
          <?php foreach (['reset_kl' => ['Set semula kata laluan', 'Jana kata laluan sementara baharu untuk ' . $p['nama_pengguna'] . '?'],
                          'reset_2fa' => ['Set semula 2FA', 'Set semula 2FA ' . $p['nama_pengguna'] . '? Pengguna perlu imbas QR baharu.'],
                          'tamat_sesi' => ['Tamatkan sesi', 'Log keluar ' . $p['nama_pengguna'] . ' dari semua peranti?']] as $tk => [$lbl, $sah]): ?>
            <form method="post" onsubmit="return confirm(<?= h(json_encode($sah)) ?>);">
              <input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="tindakan" value="<?= $tk ?>">
              <button class="butang kedua"><?= h($lbl) ?></button>
            </form>
          <?php endforeach; ?>
        </div>
      </details></td>
    </tr>
    <?php endforeach; ?>
  </table></div>
</section>

<section class="kad">
  <h2>Tambah pengguna</h2>
  <form method="post" class="grid-borang" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="tindakan" value="tambah">
    <label>Nama penuh<input name="nama_penuh" required maxlength="150"></label>
    <label>Nama pengguna<input name="nama_pengguna" required pattern="[a-z0-9._\-]{3,30}" maxlength="30" placeholder="cth. bendahari"></label>
    <label>Emel (untuk notifikasi)<input type="email" name="emel" maxlength="150"></label>
    <label>Peranan<select name="peranan"><?php foreach (PERANAN as $k => $l): ?><option value="<?= $k ?>" <?= $k === 'pemerhati' ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></label>
    <div class="penuh-lebar"><button class="butang">Tambah pengguna</button></div>
  </form>
  <p class="kecil"><b>Admin</b>: semua termasuk pengguna, tetapan, log audit &amp; sandaran. <b>Setiausaha</b>: lihat &amp; sunting rekod, borang, mesyuarat, surat, dokumen. <b>Pemerhati</b>: lihat senarai sahaja — No KP &amp; akaun bank sentiasa disorok.</p>
</section>
<?php kaki();
