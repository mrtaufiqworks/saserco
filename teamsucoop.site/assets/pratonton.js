/* SASERCO - pratonton Word, Excel, PowerPoint & teks dalam pelayar (luar talian) */
(function () {
  'use strict';
  var p = document.getElementById('pemapar'); if (!p) return;
  var jenis = p.dataset.jenis, src = p.dataset.src, ext = p.dataset.ext;
  var isi = document.getElementById('kandungan'), memuat = document.getElementById('memuat');
  if (!isi) return;

  function gagal(mesej) {
    if (memuat) memuat.remove();
    isi.innerHTML = '<div class="tiada-pratonton"><p><b>Pratonton gagal dipaparkan.</b></p><p class="kecil"></p><a class="butang" href="' + src + '">Muat turun</a></div>';
    isi.querySelector('.kecil').textContent = mesej || '';
  }
  function siap() { if (memuat) memuat.remove(); }
  function ambil(sebagai) {
    return fetch(src, { credentials: 'same-origin' }).then(function (r) {
      if (!r.ok) throw new Error('Fail tidak dapat dibaca (' + r.status + ').');
      return sebagai === 'teks' ? r.text() : r.arrayBuffer();
    });
  }

  // ---------- Word (.docx) ----------
  if (jenis === 'word') {
    ambil().then(function (buf) {
      isi.className = 'docx-wrap';
      return docx.renderAsync(buf, isi, null, { className: 'docx', inWrapper: true, ignoreLastRenderedPageBreak: true, breakPages: true, experimental: true });
    }).then(siap).catch(function (e) { gagal(e.message); });
  }

  // ---------- Excel / CSV ----------
  if (jenis === 'excel') {
    ambil().then(function (buf) {
      var wb = XLSX.read(new Uint8Array(buf), { type: 'array', cellDates: false, raw: ext === 'csv' || ext === 'tsv' });
      var tab = document.createElement('div'); tab.className = 'tab-sheet';
      var kotak = document.createElement('div'); kotak.className = 'sheet-wrap';
      wb.SheetNames.forEach(function (nama, i) {
        var b = document.createElement('button'); b.type = 'button'; b.textContent = nama;
        b.addEventListener('click', function () { tunjuk(i); });
        tab.appendChild(b);
      });
      function tunjuk(i) {
        Array.prototype.forEach.call(tab.children, function (b, j) { b.classList.toggle('aktif', i === j); });
        var ws = wb.Sheets[wb.SheetNames[i]];
        var jl = ws['!ref'] ? XLSX.utils.decode_range(ws['!ref']) : null;
        var besar = jl && (jl.e.r - jl.s.r) > 3000;
        if (besar) { ws = Object.assign({}, ws); ws['!ref'] = XLSX.utils.encode_range({ s: jl.s, e: { r: jl.s.r + 3000, c: jl.e.c } }); }
        kotak.innerHTML = XLSX.utils.sheet_to_html(ws, { editable: false, header: '', footer: '' }) +
          (besar ? '<p class="kecil">Dipaparkan 3,000 baris pertama sahaja. Muat turun untuk lihat semua.</p>' : '');
        // tambah tajuk lajur A, B, C & nombor baris seperti Excel
        var t = kotak.querySelector('table');
        if (t && jl) {
          var th = document.createElement('tr'); th.className = 'kepala-lajur'; th.appendChild(document.createElement('th'));
          for (var c = jl.s.c; c <= jl.e.c; c++) { var x = document.createElement('th'); x.textContent = XLSX.utils.encode_col(c); th.appendChild(x); }
          var body = t.tBodies[0] || t;
          Array.prototype.forEach.call(body.rows, function (row, r) { var n = document.createElement('th'); n.textContent = jl.s.r + r + 1; row.insertBefore(n, row.firstChild); });
          body.insertBefore(th, body.firstChild);
        }
      }
      isi.appendChild(kotak);
      if (wb.SheetNames.length > 1) isi.appendChild(tab);
      tunjuk(0); siap();
    }).catch(function (e) { gagal(e.message); });
  }

  // ---------- PowerPoint (.pptx) ----------
  if (jenis === 'ppt') {
    ambil().then(function (buf) {
      isi.className = 'pptx-wrap';
      var lebar = Math.min(960, isi.clientWidth || 960);
      var pv = pptxPreview.init(isi, { width: lebar, height: Math.round(lebar * 9 / 16), mode: 'list' });
      return pv.preview(buf);
    }).then(siap).catch(function (e) { gagal(e.message); });
  }

  // ---------- Teks ----------
  if (jenis === 'teks') {
    ambil('teks').then(function (t) {
      if (ext === 'json') { try { t = JSON.stringify(JSON.parse(t), null, 2); } catch (e) { /* biar asal */ } }
      var pre = document.createElement('pre'); pre.className = 'teks-wrap';
      pre.textContent = t.length > 2000000 ? t.slice(0, 2000000) + '\n\n… (dipotong)' : t;
      isi.appendChild(pre); siap();
    }).catch(function (e) { gagal(e.message); });
  }
})();
// zum gambar (klik)
(function () { var i = document.getElementById('imejLihat'); if (i) i.addEventListener('click', function () { i.classList.toggle('zum'); }); })();
