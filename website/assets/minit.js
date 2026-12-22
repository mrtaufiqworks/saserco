/* SASERCO - editor minit mesyuarat: kehadiran, agenda berblok & pratonton langsung */
(function () {
  'use strict';
  var M = window.MINIT, $ = function (i) { return document.getElementById(i); };
  var f = $('borangMinit');
  var kh = { hadir: M.kehadiran.hadir || [], tidak: M.kehadiran.tidak || [], jemputan: M.kehadiran.jemputan || [] };
  var agenda = (M.agenda || []).map(function (a) { return { tajuk: a.tajuk || '', blok: a.blok || [] }; });
  var KUMPULAN = { hadir: 'Hadir', tidak: 'Tidak hadir', jemputan: 'Turut hadir (jemputan)' };

  function el(tag, attr, anak) {
    var e = document.createElement(tag);
    for (var k in (attr || {})) {
      if (k === 'text') e.textContent = attr[k];
      else if (k.slice(0, 2) === 'on') e.addEventListener(k.slice(2), attr[k]);
      else if (k === 'value') e.value = attr[k];
      else e.setAttribute(k, attr[k]);
    }
    (anak || []).forEach(function (c) { if (c) e.appendChild(c); });
    return e;
  }
  function kawalan(senarai, i, lukis) {
    return el('span', { class: 'kawalan' }, [
      el('button', { type: 'button', title: 'Naik', text: '↑', onclick: function () { if (i > 0) { var x = senarai.splice(i, 1)[0]; senarai.splice(i - 1, 0, x); lukis(); ubah(); } } }),
      el('button', { type: 'button', title: 'Turun', text: '↓', onclick: function () { if (i < senarai.length - 1) { var x = senarai.splice(i, 1)[0]; senarai.splice(i + 1, 0, x); lukis(); ubah(); } } }),
      el('button', { type: 'button', title: 'Buang', text: '✕', 'data-g': 'buang', onclick: function () { senarai.splice(i, 1); lukis(); ubah(); } })
    ]);
  }
  function autoTinggi(t) { t.style.height = 'auto'; t.style.height = (t.scrollHeight + 2) + 'px'; }
  function kawasan(nilai, simpan, attr) {
    var t = el('textarea', Object.assign({ rows: 2 }, attr || {}));
    t.value = nilai || '';
    t.addEventListener('input', function () { simpan(t.value); autoTinggi(t); ubah(); });
    setTimeout(function () { autoTinggi(t); }, 0);
    return t;
  }
  function input(nilai, simpan, attr) {
    var t = el('input', attr || {}); t.value = nilai || '';
    t.addEventListener('input', function () { simpan(t.value); ubah(); });
    return t;
  }

  // ---------------- Kehadiran ----------------
  function lukisKehadiran() {
    var w = $('kehadiranUI'); w.innerHTML = '';
    Object.keys(KUMPULAN).forEach(function (g) {
      var senarai = kh[g];
      var kotak = el('div', { class: 'kumpulan-orang' }, [el('h3', { text: KUMPULAN[g] + ' (' + senarai.filter(function (o) { return (o.nama || '').trim(); }).length + ')' })]);
      senarai.forEach(function (o, i) {
        var alih = null;
        if (g === 'hadir') alih = el('button', { type: 'button', class: 'alih', title: 'Pindah ke Tidak hadir', text: '→ Tidak hadir', onclick: function () { kh.tidak.push(senarai.splice(i, 1)[0]); lukisKehadiran(); ubah(); } });
        if (g === 'tidak') alih = el('button', { type: 'button', class: 'alih', title: 'Pindah ke Hadir', text: '← Hadir', onclick: function () { kh.hadir.push(senarai.splice(i, 1)[0]); lukisKehadiran(); ubah(); } });
        kotak.appendChild(el('div', { class: 'baris-orang' }, [
          el('span', { class: 'bil', text: (i + 1) + '.' }),
          input(o.nama, function (x) { o.nama = x; kemasDatalist(); }, { placeholder: 'Nama', class: 'nama' }),
          input(o.no, function (x) { o.no = x; }, { placeholder: g === 'jemputan' ? 'Jawatan / No' : 'No anggota', class: 'no' }),
          alih, kawalan(senarai, i, lukisKehadiran)
        ]));
      });
      kotak.appendChild(el('button', { type: 'button', class: 'butang kedua kecil-btn', text: '+ Tambah baris', onclick: function () { senarai.push({ nama: '', no: '' }); lukisKehadiran(); } }));
      w.appendChild(kotak);
    });
    kemasDatalist();
  }
  function kemasDatalist() {
    var d = $('senaraiHadir'); d.innerHTML = '';
    kh.hadir.forEach(function (o) { if ((o.nama || '').trim()) d.appendChild(el('option', { value: o.nama })); });
  }
  if ($('salinKehadiran')) $('salinKehadiran').addEventListener('click', function () {
    var L = M.kehadiranLepas;
    kh.hadir = JSON.parse(JSON.stringify(L.hadir || [])); kh.tidak = JSON.parse(JSON.stringify(L.tidak || [])); kh.jemputan = JSON.parse(JSON.stringify(L.jemputan || []));
    lukisKehadiran(); ubah();
  });

  // cari ahli untuk tambah ke kehadiran
  var cari = $('cariOrang'), kotakCari = $('cadanganOrang'), pemasaCari;
  cari.addEventListener('input', function () {
    clearTimeout(pemasaCari);
    var q = cari.value.trim();
    if (q.length < 2) { kotakCari.hidden = true; return; }
    pemasaCari = setTimeout(function () {
      fetch('ahli_cari.php?q=' + encodeURIComponent(q)).then(function (r) { return r.json(); }).then(function (s) {
        kotakCari.innerHTML = s.length ? '' : '<div class="kecil">Tiada padanan.</div>';
        s.forEach(function (a) {
          kotakCari.appendChild(el('button', { type: 'button', onclick: function () {
            kh[$('kumpulanTambah').value].push({ nama: a.nama, no: a.no_anggota || '' });
            kotakCari.hidden = true; cari.value = ''; lukisKehadiran(); ubah();
          } }, [el('b', { text: a.nama }), el('span', { class: 'kecil', text: '  ' + (a.no_anggota || '') })]));
        });
        kotakCari.hidden = false;
      });
    }, 250);
  });
  cari.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
  document.addEventListener('click', function (e) { if (!e.target.closest('.tambah-orang')) kotakCari.hidden = true; });

  // ---------------- Agenda ----------------
  function blokBaru(jenis) {
    if (jenis === 'usul') return { jenis: 'usul', dicadang: '', disokong: '', keputusan: 'Diterima oleh majoriti' };
    return { jenis: jenis, isi: '' };
  }
  var CONTOH = {
    perenggan: 'Catatan perbincangan…',
    sub: 'Perkara (akan bernombor 3.1, 3.2…)',
    senarai: 'Satu baris satu item\ncth. Nama Ahli Contoh – KSB(1)99-041',
    tindakan: 'Pihak yang bertindak, satu baris satu pihak\ncth. Setiausaha\nBendahari'
  };
  function lukisAgenda() {
    var w = $('agendaUI'); w.innerHTML = '';
    agenda.forEach(function (a, ai) {
      var kad = el('div', { class: 'agenda-kad' });
      kad.appendChild(el('div', { class: 'agenda-kepala' }, [
        el('span', { class: 'agenda-no', text: 'Agenda ' + (ai + 1) }),
        input(a.tajuk, function (x) { a.tajuk = x; }, { placeholder: 'Tajuk agenda', class: 'agenda-tajuk' }),
        kawalan(agenda, ai, lukisAgenda)
      ]));
      var sub = 0;
      a.blok.forEach(function (b, bi) {
        var label = M.jenisBlok[b.jenis] || b.jenis;
        if (b.jenis === 'sub') { sub++; label = 'Sub-perkara ' + (ai + 1) + '.' + sub; }
        var badan;
        if (b.jenis === 'usul') {
          badan = el('div', { class: 'grid-usul' }, [
            el('label', { text: 'Dicadangkan oleh' }, [input(b.dicadang, function (x) { b.dicadang = x; }, { list: 'senaraiHadir' })]),
            el('label', { text: 'Disokong oleh' }, [input(b.disokong, function (x) { b.disokong = x; }, { list: 'senaraiHadir' })]),
            el('label', { text: 'Keputusan' }, [input(b.keputusan, function (x) { b.keputusan = x; }, { list: 'senaraiKeputusan' })])
          ]);
        } else {
          badan = kawasan(b.isi, function (x) { b.isi = x; }, { placeholder: CONTOH[b.jenis] || '' });
        }
        kad.appendChild(el('div', { class: 'blok blok-' + b.jenis }, [
          el('div', { class: 'blok-kepala' }, [el('span', { class: 'blok-label', text: label }), kawalan(a.blok, bi, lukisAgenda)]),
          badan
        ]));
      });
      var tambah = el('div', { class: 'tambah-blok' }, [el('span', { class: 'kecil', text: 'Tambah:' })]);
      [['perenggan', '+ Perenggan'], ['sub', '+ Sub-perkara'], ['senarai', '+ Senarai i, ii'], ['usul', '+ Usul'], ['tindakan', '+ Tindakan']].forEach(function (x) {
        tambah.appendChild(el('button', { type: 'button', class: 'butang kedua kecil-btn', text: x[1], onclick: function () { a.blok.push(blokBaru(x[0])); lukisAgenda(); ubah(); } }));
      });
      tambah.appendChild(el('button', { type: 'button', class: 'butang kecil-btn', text: '⇩ Borang menunggu ALK', title: 'Masukkan senarai borang masuk yang menunggu kelulusan ALK', onclick: function () { tarikBorang(a); } }));
      kad.appendChild(tambah);
      w.appendChild(kad);
    });
  }
  // Masukkan senarai borang "Menunggu ALK" ke dalam agenda (sub-perkara + senarai + usul)
  function tarikBorang(a) {
    fetch('borang_api.php').then(function (r) { return r.json(); }).then(function (kumpulan) {
      if (!kumpulan.length) { alert('Tiada borang berstatus "Menunggu ALK". Hantar borang untuk kelulusan ALK di menu Borang Masuk dahulu.'); return; }
      kumpulan.forEach(function (k) {
        a.blok.push({ jenis: 'sub', isi: k.ayat });
        a.blok.push({ jenis: 'senarai', isi: k.item.join('\n') });
        a.blok.push(blokBaru('usul'));
      });
      if (!a.tajuk.trim()) a.tajuk = kumpulan.length === 1 && kumpulan[0].jenis === 'KEAHLIAN' ? 'Pengesahan Anggota Baharu' : 'Pengesahan Permohonan Anggota';
      lukisAgenda(); ubah();
      alert(kumpulan.reduce(function (n, k) { return n + k.item.length; }, 0) + ' borang dimasukkan. Selepas mesyuarat, luluskan borang tersebut di menu Borang Masuk (pilih semua → Luluskan) dengan rujukan minit ini.');
    });
  }

  $('tambahAgenda').addEventListener('click', function () {
    var akhir = agenda[agenda.length - 1];
    var baru = { tajuk: '', blok: [blokBaru('perenggan')] };
    // sisip sebelum "Hal-hal berbangkit" jika itu agenda terakhir
    if (akhir && /hal-hal berbangkit/i.test(akhir.tajuk)) agenda.splice(agenda.length - 1, 0, baru); else agenda.push(baru);
    lukisAgenda(); ubah();
  });

  // ---------------- Simpan ke borang & pratonton ----------------
  function bersih(s) { return s.filter(function (o) { return (o.nama || '').trim(); }); }
  function siri() {
    $('kehadiranJson').value = JSON.stringify({ hadir: bersih(kh.hadir), tidak: bersih(kh.tidak), jemputan: bersih(kh.jemputan) });
    $('agendaJson').value = JSON.stringify(agenda);
  }
  var iframe = $('kertas'), wrap = $('kertasWrap'), pemasa = null, giliran = 0;
  function skala() {
    var s = Math.min(1, wrap.clientWidth / 794);
    iframe.style.transform = 'scale(' + s + ')';
    var doc = iframe.contentDocument, tinggi = doc && doc.body ? Math.max(1123, doc.body.scrollHeight) : 1123;
    iframe.style.height = tinggi + 'px'; wrap.style.height = (tinggi * s) + 'px';
  }
  function pratonton() {
    siri();
    var n = ++giliran; $('statusPratonton').textContent = 'mengemas kini…';
    fetch('minit_cetak.php', { method: 'POST', body: new FormData(f) }).then(function (r) { return r.text(); }).then(function (html) {
      if (n !== giliran) return; iframe.srcdoc = html; $('statusPratonton').textContent = 'dikemas kini automatik';
    }).catch(function () { $('statusPratonton').textContent = 'pratonton gagal dimuat'; });
  }
  function ubah() { clearTimeout(pemasa); pemasa = setTimeout(pratonton, 400); }
  iframe.addEventListener('load', function () { skala(); setTimeout(skala, 300); });
  window.addEventListener('resize', skala);
  f.addEventListener('input', function (e) { if (e.target !== cari) ubah(); });
  f.addEventListener('change', ubah);
  f.addEventListener('submit', siri);

  lukisKehadiran(); lukisAgenda(); pratonton();
})();
