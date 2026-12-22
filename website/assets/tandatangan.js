/* SASERCO - Proses tandatangan: buang latar automatik, potong, warna dakwat */
(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  var fail = $('ttFail'), kanvas = $('ttKanvas'), data = $('ttData');
  if (!fail) return;
  var imej = null;

  function median(arr) { arr.sort(function (a, b) { return a - b; }); return arr[arr.length >> 1]; }

  function proses() {
    if (!imej) return;
    var buang = $('ttBuang').checked, kepekaan = +$('ttKepekaan').value, dakwat = $('ttDakwat').value;
    $('ttKepekaanNilai').textContent = kepekaan;

    // saiz kerja (maks 1400px)
    var s = Math.min(1, 1400 / Math.max(imej.naturalWidth, imej.naturalHeight));
    var W = Math.round(imej.naturalWidth * s), H = Math.round(imej.naturalHeight * s);
    var c = document.createElement('canvas'); c.width = W; c.height = H;
    var x = c.getContext('2d'); x.drawImage(imej, 0, 0, W, H);
    var d = x.getImageData(0, 0, W, H), p = d.data;

    // anggar warna latar dari tepi imej
    var r = [], g = [], b = [];
    function ambil(i) { if (p[i + 3] > 200) { r.push(p[i]); g.push(p[i + 1]); b.push(p[i + 2]); } }
    var langkah = Math.max(1, Math.floor((W + H) / 400));
    for (var i = 0; i < W; i += langkah) { ambil(i * 4); ambil(((H - 1) * W + i) * 4); }
    for (var j = 0; j < H; j += langkah) { ambil(j * W * 4); ambil((j * W + W - 1) * 4); }
    var latar = r.length ? [median(r), median(g), median(b)] : [255, 255, 255];
    var lumLatar = 0.299 * latar[0] + 0.587 * latar[1] + 0.114 * latar[2];
    var lembut = 45;

    var minX = W, minY = H, maxX = -1, maxY = -1;
    for (var y = 0; y < H; y++) {
      for (var xx = 0; xx < W; xx++) {
        var k = (y * W + xx) * 4;
        var a = p[k + 3] / 255;
        if (buang) {
          var lum = 0.299 * p[k] + 0.587 * p[k + 1] + 0.114 * p[k + 2];
          var gelap = lumLatar - lum;                                   // dakwat lebih gelap dari latar
          var beza = Math.sqrt(Math.pow(p[k] - latar[0], 2) + Math.pow(p[k + 1] - latar[1], 2) + Math.pow(p[k + 2] - latar[2], 2));
          var skor = Math.max(gelap, beza * 0.6);
          a *= Math.max(0, Math.min(1, (skor - kepekaan) / lembut));
        }
        if (a > 0 && dakwat !== 'asal') {
          var w = dakwat === 'hitam' ? [20, 20, 28] : [16, 38, 128];
          p[k] = w[0]; p[k + 1] = w[1]; p[k + 2] = w[2];
        }
        p[k + 3] = Math.round(a * 255);
        if (a > 0.15) {
          if (xx < minX) minX = xx; if (xx > maxX) maxX = xx;
          if (y < minY) minY = y; if (y > maxY) maxY = y;
        }
      }
    }
    x.putImageData(d, 0, 0);

    if (maxX < 0) { $('ttMesej').textContent = 'Tiada tandatangan dikesan. Kurangkan kepekaan.'; data.value = ''; return; }
    // potong rapat + sedikit ruang
    var pad = Math.round(Math.max(maxX - minX, maxY - minY) * 0.06) + 4;
    minX = Math.max(0, minX - pad); minY = Math.max(0, minY - pad);
    maxX = Math.min(W - 1, maxX + pad); maxY = Math.min(H - 1, maxY + pad);
    var cw = maxX - minX + 1, ch = maxY - minY + 1;
    kanvas.width = cw; kanvas.height = ch;
    kanvas.getContext('2d').drawImage(c, minX, minY, cw, ch, 0, 0, cw, ch);
    data.value = kanvas.toDataURL('image/png');
    $('ttMesej').textContent = 'Sedia. Klik "Simpan tetapan" untuk guna tandatangan ini.';
    $('ttKawalan').hidden = false;
  }

  fail.addEventListener('change', function () {
    var f = fail.files[0];
    if (!f) return;
    if (!/^image\/(png|jpe?g|webp)$/.test(f.type)) { $('ttMesej').textContent = 'Pilih imej PNG, JPG atau WEBP.'; return; }
    var url = URL.createObjectURL(f);
    imej = new Image();
    imej.onload = function () { proses(); URL.revokeObjectURL(url); };
    imej.src = url;
  });
  ['ttBuang', 'ttKepekaan', 'ttDakwat'].forEach(function (id) {
    $(id).addEventListener('input', proses);
    $(id).addEventListener('change', proses);
  });
  $('ttBatal').addEventListener('click', function () {
    imej = null; data.value = ''; fail.value = ''; $('ttKawalan').hidden = true; $('ttMesej').textContent = '';
  });
})();
