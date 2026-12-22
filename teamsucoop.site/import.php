<?php
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/fields.php';
require_once __DIR__ . '/inc/layout.php';
perlu_login();

$medan_js = [];
foreach (MEDAN_AHLI as $k => [$label, $jenis, $alias]) {
    $medan_js[] = ['kunci' => $k, 'label' => $label, 'jenis' => $jenis, 'alias' => $alias];
}

kepala('Import Excel', 'import');
?>
<h1>Import Excel Keahlian</h1>
<p class="kecil">Pilih fail Excel (.xlsx / .xls) atau CSV. Sistem akan cari baris tajuk dan kenal pasti setiap kolum secara automatik. Anda boleh betulkan pemetaan sebelum import.</p>

<section class="kad" id="langkah1">
  <h2><span class="nom">1</span> Pilih fail</h2>
  <div class="baris-borang">
    <input type="file" id="fail" accept=".xlsx,.xls,.xlsm,.csv">
    <label id="pilihSheetWrap" class="tersembunyi">Sheet:
      <select id="pilihSheet"></select>
    </label>
  </div>
  <div id="mesejFail"></div>
</section>

<section class="kad tersembunyi" id="langkah2">
  <h2><span class="nom">2</span> Semak pemetaan kolum</h2>
  <div id="ringkasan" class="cip-cip"></div>
  <div class="jadual-skrol">
    <table class="jadual" id="jadualPeta">
      <thead><tr><th>#</th><th>Header dalam Excel</th><th>Dikesan sebagai</th><th>Contoh data</th></tr></thead>
      <tbody></tbody>
    </table>
  </div>
</section>

<section class="kad tersembunyi" id="langkah3">
  <h2><span class="nom">3</span> Import</h2>
  <p class="kecil">Ahli dipadankan ikut <b>No Anggota</b> (atau <b>No KP</b> jika tiada No Anggota). Sel kosong dalam Excel <b>tidak</b> akan memadam data sedia ada.</p>
  <label class="radio"><input type="radio" name="mod" value="kemaskini" checked> Tambah ahli baru &amp; kemas kini ahli sedia ada</label>
  <label class="radio"><input type="radio" name="mod" value="baru"> Tambah ahli baru sahaja (langkau yang sudah ada)</label>
  <div class="tindakan">
    <button class="butang" id="btnImport">Import data</button>
    <span id="statusImport" class="kecil"></span>
  </div>
</section>

<section class="kad tersembunyi" id="keputusan"></section>

<script>
window.SASERCO = {
  medan: <?= json_encode($medan_js, JSON_UNESCAPED_UNICODE) ?>,
  medanTahunan: <?= json_encode(MEDAN_TAHUNAN, JSON_UNESCAPED_UNICODE) ?>,
  csrf: <?= json_encode(csrf_token()) ?>
};
</script>
<script src="assets/xlsx.full.min.js"></script>
<script src="assets/import.js"></script>
<?php kaki(); ?>
