/* SASERCO - Fail Dokumen: folder, muat naik (drag & drop, folder), namakan, pindah, padam */
(function () {
  'use strict';
  var D = window.DOK, $ = function (i) { return document.getElementById(i); };

  function api(data) {
    var fd = new FormData();
    fd.append('csrf', D.csrf); fd.append('folder', D.folder || '');
    Object.keys(data).forEach(function (k) {
      var v = data[k];
      if (Array.isArray(v)) v.forEach(function (x) { fd.append(k + '[]', x); }); else fd.append(k, v == null ? '' : v);
    });
    return fetch('dokumen_api.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); });
  }
  function selesai(j) {
    if (!j.ok) { alert(j.mesej || 'Ralat.'); return; }
    location.reload();
  }

  // ---------- dialog nama (folder baru / namakan semula) ----------
  var dNama = $('dialogNama');
  function mintaNama(tajuk, asal, cb) {
    $('dialogNamaTajuk').textContent = tajuk;
    var inp = $('dialogNamaInput'); inp.value = asal || '';
    dNama.returnValue = '';
    dNama.showModal();
    setTimeout(function () {
      inp.focus();
      var titik = (asal || '').lastIndexOf('.');
      inp.setSelectionRange(0, titik > 0 ? titik : inp.value.length);
    }, 30);
    dNama.onclose = function () { if (dNama.returnValue === 'ok' && inp.value.trim()) cb(inp.value.trim()); };
  }
  var btnFB = $('btnFolderBaru');
  if (btnFB) btnFB.addEventListener('click', function () {
    mintaNama('Folder baru', 'Folder baru', function (n) { api({ tindakan: 'cipta_folder', nama: n }).then(selesai); });
  });

  // ---------- dialog pindah ----------
  var dPindah = $('dialogPindah');
  function mintaFolder(kecuali, cb) {
    dPindah.querySelectorAll('input[name=ke]').forEach(function (r) {
      r.disabled = kecuali.indexOf(+r.value) !== -1;
      r.parentNode.classList.toggle('kelabu-teks', r.disabled);
    });
    dPindah.querySelector('input[name=ke][value=""]').checked = true;
    dPindah.returnValue = '';
    dPindah.showModal();
    dPindah.onclose = function () {
      if (dPindah.returnValue !== 'ok') return;
      cb(dPindah.querySelector('input[name=ke]:checked').value);
    };
  }

  // ---------- pilihan & tindakan pukal ----------
  function dipilih() {
    var r = { folder_ids: [], fail_ids: [] };
    document.querySelectorAll('tr[data-id] .pilih:checked').forEach(function (c) {
      var tr = c.closest('tr'); r[tr.dataset.jenis === 'folder' ? 'folder_ids' : 'fail_ids'].push(tr.dataset.id);
    });
    return r;
  }
  function kemasPilih() {
    var p = dipilih(), n = p.folder_ids.length + p.fail_ids.length;
    $('bilPilih').textContent = n; $('barPukal').hidden = n === 0;
  }
  var semua = $('pilihSemua');
  semua.addEventListener('change', function () { document.querySelectorAll('tr[data-id] .pilih').forEach(function (c) { c.checked = semua.checked; }); kemasPilih(); });
  document.querySelectorAll('tr[data-id] .pilih').forEach(function (c) { c.addEventListener('change', kemasPilih); });

  function pindah(p) {
    mintaFolder(p.folder_ids.map(Number), function (ke) { api({ tindakan: 'pindah', ke: ke, folder_ids: p.folder_ids, fail_ids: p.fail_ids }).then(selesai); });
  }
  function padam(p, nama) {
    var nf = p.folder_ids.length, nfail = p.fail_ids.length;
    var teks = nama ? 'Padam "' + nama + '"?' : 'Padam ' + (nf + nfail) + ' item yang dipilih?';
    if (nf) teks += '\n\nSemua subfolder dan fail di dalam folder juga akan dipadam.';
    teks += '\nTindakan ini tidak boleh dibatalkan.';
    if (confirm(teks)) api({ tindakan: 'padam', folder_ids: p.folder_ids, fail_ids: p.fail_ids }).then(selesai);
  }
  $('btnPindahPukal').addEventListener('click', function () { pindah(dipilih()); });
  $('btnPadamPukal').addEventListener('click', function () { padam(dipilih()); });

  // ---------- menu ⋯ setiap baris ----------
  var menu = $('menuTindakan'), barisMenu = null;
  document.querySelectorAll('.btn-menu').forEach(function (b) {
    b.addEventListener('click', function (e) {
      e.stopPropagation();
      barisMenu = b.closest('tr');
      var folder = barisMenu.dataset.jenis === 'folder';
      menu.querySelector('[data-t=muat]').hidden = folder;
      var r = b.getBoundingClientRect();
      menu.hidden = false;
      menu.style.top = (window.scrollY + r.bottom + 4) + 'px';
      menu.style.left = (window.scrollX + r.right - menu.offsetWidth) + 'px';
    });
  });
  document.addEventListener('click', function () { menu.hidden = true; });
  menu.addEventListener('click', function (e) {
    var t = e.target.dataset.t; if (!t || !barisMenu) return;
    var id = barisMenu.dataset.id, jenis = barisMenu.dataset.jenis, nama = barisMenu.dataset.nama;
    var p = { folder_ids: jenis === 'folder' ? [id] : [], fail_ids: jenis === 'fail' ? [id] : [] };
    if (t === 'buka') barisMenu.querySelector('.nama-item').click();
    if (t === 'muat') location.href = 'dokumen_fail.php?id=' + id + '&muat=1';
    if (t === 'namakan') mintaNama('Namakan semula', nama, function (n) { api({ tindakan: 'namakan', jenis: jenis, id: id, nama: n }).then(selesai); });
    if (t === 'pindah') pindah(p);
    if (t === 'padam') padam(p, nama);
  });

  // ---------- muat naik ----------
  var panel = $('panelMuat'), senarai = $('senaraiMuat');
  function baris(teks) {
    var d = document.createElement('div'); d.className = 'item-muat';
    d.innerHTML = '<span class="nm"></span><span class="pr"><i></i></span><span class="st kecil"></span>';
    d.querySelector('.nm').textContent = teks;
    senarai.appendChild(d); return d;
  }
  // bahagikan kepada kumpulan supaya setiap permintaan di bawah had pelayan
  function kumpulan(item) {
    var had = D.had * 0.9, k = [], semasa = [], saiz = 0;
    item.forEach(function (it) {
      if (semasa.length && (saiz + it.fail.size > had || semasa.length >= 20)) { k.push(semasa); semasa = []; saiz = 0; }
      semasa.push(it); saiz += it.fail.size;
    });
    if (semasa.length) k.push(semasa);
    return k;
  }
  function hantar(kump, el) {
    return new Promise(function (selesaiP) {
      var fd = new FormData();
      fd.append('csrf', D.csrf); fd.append('folder', D.folder || ''); fd.append('tindakan', 'muat_naik');
      kump.forEach(function (it) { fd.append('fail[]', it.fail, it.fail.name); fd.append('laluan[]', it.laluan || ''); });
      var x = new XMLHttpRequest();
      x.open('POST', 'dokumen_api.php');
      x.upload.onprogress = function (e) { if (e.lengthComputable) el.querySelector('i').style.width = Math.round(e.loaded / e.total * 100) + '%'; };
      x.onload = function () {
        var j = {}; try { j = JSON.parse(x.responseText); } catch (e) { j = { ok: false, mesej: 'Ralat pelayan (' + x.status + ')' }; }
        el.querySelector('i').style.width = '100%';
        el.classList.add(j.ok && !(j.ditolak || []).length ? 'siap' : 'gagal');
        el.querySelector('.st').textContent = j.ok ? ((j.diterima || []).length + ' siap' + ((j.ditolak || []).length ? ' · ditolak: ' + j.ditolak.join(', ') : '')) : (j.mesej || 'Gagal');
        selesaiP(j);
      };
      x.onerror = function () { el.classList.add('gagal'); el.querySelector('.st').textContent = 'Rangkaian gagal'; selesaiP({ ok: false }); };
      x.send(fd);
    });
  }
  function muatNaik(item) {
    if (!item.length) return;
    var besar = item.filter(function (it) { return it.fail.size > D.had; });
    item = item.filter(function (it) { return it.fail.size <= D.had; });
    panel.hidden = false;
    besar.forEach(function (it) { var e = baris(it.fail.name); e.classList.add('gagal'); e.querySelector('.st').textContent = 'Melebihi had ' + Math.round(D.had / 1048576) + 'MB'; });
    var k = kumpulan(item), ralat = besar.length > 0;
    var rantai = Promise.resolve();
    k.forEach(function (kump) {
      var el = baris(kump.length === 1 ? kump[0].fail.name : kump.length + ' fail (' + kump[0].fail.name + ', …)');
      rantai = rantai.then(function () { return hantar(kump, el).then(function (j) { if (!j.ok || (j.ditolak || []).length) ralat = true; }); });
    });
    rantai.then(function () { if (!ralat) setTimeout(function () { location.reload(); }, 500); else { var b = document.createElement('button'); b.className = 'butang kecil-btn'; b.textContent = 'Muat semula senarai'; b.onclick = function () { location.reload(); }; senarai.appendChild(b); } });
  }
  function dariInput(input) {
    var item = Array.prototype.map.call(input.files, function (f) { return { fail: f, laluan: f.webkitRelativePath || '' }; });
    input.value = '';
    muatNaik(item);
  }
  if ($('inputFail')) $('inputFail').addEventListener('change', function () { dariInput(this); });
  if ($('inputFolder')) $('inputFolder').addEventListener('change', function () { dariInput(this); });

  // drag & drop (termasuk folder)
  var kawasan = $('kawasanLepas'), tindih = $('tindihLepas'), kiraan = 0;
  if (!$('inputFail')) return; // mod carian: tiada muat naik
  function adaFail(e) { return e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') !== -1; }
  document.addEventListener('dragenter', function (e) { if (!adaFail(e)) return; e.preventDefault(); kiraan++; kawasan.classList.add('seret'); });
  document.addEventListener('dragleave', function (e) { if (!adaFail(e)) return; kiraan = Math.max(0, kiraan - 1); if (!kiraan) kawasan.classList.remove('seret'); });
  document.addEventListener('dragover', function (e) { if (adaFail(e)) e.preventDefault(); });
  document.addEventListener('drop', function (e) {
    if (!adaFail(e)) return;
    e.preventDefault(); kiraan = 0; kawasan.classList.remove('seret');
    var entri = Array.prototype.map.call(e.dataTransfer.items || [], function (it) { return it.webkitGetAsEntry ? it.webkitGetAsEntry() : null; }).filter(Boolean);
    if (!entri.length) { muatNaik(Array.prototype.map.call(e.dataTransfer.files, function (f) { return { fail: f, laluan: '' }; })); return; }
    var hasil = [];
    function baca(en, laluan) {
      return new Promise(function (ok) {
        if (en.isFile) { en.file(function (f) { hasil.push({ fail: f, laluan: laluan + f.name }); ok(); }, function () { ok(); }); return; }
        var pembaca = en.createReader(), semuaEntri = [];
        (function bacaLagi() {
          pembaca.readEntries(function (bat) {
            if (!bat.length) { Promise.all(semuaEntri.map(function (x) { return baca(x, laluan + en.name + '/'); })).then(ok); return; }
            semuaEntri = semuaEntri.concat(Array.prototype.slice.call(bat)); bacaLagi();
          }, function () { ok(); });
        })();
      });
    }
    Promise.all(entri.map(function (en) { return baca(en, ''); })).then(function () { muatNaik(hasil); });
  });
})();
