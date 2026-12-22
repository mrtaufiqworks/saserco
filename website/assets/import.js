/* SASERCO - Import Excel dengan pengesanan kolum automatik */
(function () {
  'use strict';

  // ---------- Pengesanan kolum (logik tulen, tiada DOM) ----------

  function normAlias(s) {
    return String(s == null ? '' : s).toLowerCase().replace(/&/g, ' dan ').replace(/[^a-z0-9]+/g, ' ').trim();
  }
  function normRegex(s) {
    return String(s == null ? '' : s).toLowerCase().replace(/\s+/g, ' ').trim();
  }

  var PADA = '(?:(?:se)?hingga\\s+|pada\\s+|sehingga\\s+)?';
  // Kolum yang ada tahun dalam header -> rekod tahunan
  var POLA_TAHUNAN = [
    ['syer_30jun', new RegExp('jumlah\\s+syer\\s+' + PADA + '30\\s*jun\\w*\\s*(\\d{4})')],
    ['syer_31dis', new RegExp('jumlah\\s+syer\\s+' + PADA + '31\\s*dis\\w*\\s*(\\d{4})')],
    ['syer_1jan', new RegExp('jumlah\\s+syer\\s+' + PADA + '0?1\\s*jan\\w*\\s*(\\d{4})')],
    ['simpanan_31dis', new RegExp('(?:akaun\\s+)?simpanan\\s+' + PADA + '31\\s*dis\\w*\\s*(\\d{4})')],
    ['jumlah_syer_simpanan', /(?:total|jumlah)\s+syer\s*(?:&|dan)\s*simpanan\s*(\d{4})/],
    ['dividen', /dividen\s*(\d{4})(?:\s*\(\s*([\d.]+)\s*%\s*\))?/],
    ['honorarium', /hon\w*ium\s*(?:alk\s*)?(\d{4})(?:\s*\(\s*rm\s*([\d,.]+)\s*\))?/]
  ];
  var ABAIKAN = ['bil', 'bilangan', 'no', 'no bil', 'nombor'];

  function kesanKolum(headers, medan) {
    var indeks = {};
    medan.forEach(function (m) {
      m.alias.forEach(function (a) { if (!(a in indeks)) indeks[a] = m.kunci; });
    });
    var kiraan = {}, digunakan = {};
    return headers.map(function (h) {
      var n = normAlias(h);
      var hasil;
      if (!n) return { medan: '', status: 'kosong' };
      if (ABAIKAN.indexOf(n) !== -1) return { medan: '', status: 'abaikan' };
      kiraan[n] = (kiraan[n] || 0) + 1;
      var k = indeks[n + '#' + kiraan[n]] || indeks[n];
      if (k) {
        hasil = { medan: 'ahli:' + k, status: 'dikesan' };
      } else {
        var r = normRegex(h);
        for (var i = 0; i < POLA_TAHUNAN.length; i++) {
          var m = r.match(POLA_TAHUNAN[i][1]);
          if (m) {
            hasil = { medan: 'thn:' + m[1] + ':' + POLA_TAHUNAN[i][0], status: 'dikesan', tahun: +m[1] };
            if (m[2]) hasil.meta = parseFloat(m[2].replace(/,/g, ''));
            break;
          }
        }
      }
      if (!hasil) return { medan: '', status: 'tidak' };
      if (digunakan[hasil.medan]) return { medan: '', status: 'berulang' };
      digunakan[hasil.medan] = true;
      return hasil;
    });
  }

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = { kesanKolum: kesanKolum, normAlias: normAlias };
    return;
  }

  // ---------- Antara muka (pelayar) ----------

  var S = window.SASERCO;
  var $ = function (id) { return document.getElementById(id); };
  var buku = null, sheet = null, julat = null, barisHeader = 0, peta = [], namaFail = '';

  function teksSel(c) {
    if (!c) return '';
    if (c.w != null) return String(c.w);
    return c.v == null ? '' : String(c.v);
  }
  function sel(r, c) { return sheet[XLSX.utils.encode_cell({ r: r, c: c })]; }
  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (x) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[x];
    });
  }
  function tunjuk(id, ya) { $(id).classList.toggle('tersembunyi', !ya); }

  function analisis(ws) {
    var jl = XLSX.utils.decode_range(ws['!ref'] || 'A1:A1');
    var terbaik = { skor: -1, baris: 0, hasil: [] };
    for (var r = jl.s.r; r <= Math.min(jl.e.r, jl.s.r + 15); r++) {
      var headers = [];
      for (var c = jl.s.c; c <= jl.e.c; c++) headers.push(teksSel(ws[XLSX.utils.encode_cell({ r: r, c: c })]));
      var hasil = kesanKolum(headers, S.medan);
      var skor = hasil.filter(function (x) { return x.status === 'dikesan'; }).length;
      if (skor > terbaik.skor) terbaik = { skor: skor, baris: r, hasil: hasil, headers: headers };
    }
    terbaik.julat = jl;
    return terbaik;
  }

  $('fail').addEventListener('change', function (e) {
    var f = e.target.files[0];
    $('keputusan').innerHTML = '';
    tunjuk('keputusan', false);
    if (!f) return;
    namaFail = f.name;
    $('mesejFail').innerHTML = '<p class="kecil">Membaca fail…</p>';
    var rd = new FileReader();
    rd.onload = function (ev) {
      try {
        buku = XLSX.read(new Uint8Array(ev.target.result), { type: 'array', raw: true });
      } catch (err) {
        $('mesejFail').innerHTML = '<div class="amaran ralat">Fail tidak dapat dibaca: ' + esc(err.message) + '</div>';
        return;
      }
      var selSheet = $('pilihSheet');
      selSheet.innerHTML = '';
      var terbaik = null, skorTerbaik = -1;
      buku.SheetNames.forEach(function (n) {
        var o = document.createElement('option');
        o.value = n; o.textContent = n;
        selSheet.appendChild(o);
        var a = analisis(buku.Sheets[n]);
        if (a.skor > skorTerbaik) { skorTerbaik = a.skor; terbaik = n; }
      });
      selSheet.value = terbaik;
      tunjuk('pilihSheetWrap', buku.SheetNames.length > 1);
      muatSheet(terbaik);
    };
    rd.readAsArrayBuffer(f);
  });

  $('pilihSheet').addEventListener('change', function () { muatSheet(this.value); });

  function muatSheet(nama) {
    sheet = buku.Sheets[nama];
    var a = analisis(sheet);
    julat = a.julat;
    barisHeader = a.baris;
    if (a.skor < 2) {
      $('mesejFail').innerHTML = '<div class="amaran ralat">Tidak jumpa baris tajuk yang dikenali dalam sheet "' + esc(nama) + '". Pastikan baris pertama mengandungi nama kolum seperti "No Anggota" dan "Nama Penuh".</div>';
      tunjuk('langkah2', false); tunjuk('langkah3', false);
      return;
    }
    peta = a.hasil.map(function (h, i) {
      return { kol: julat.s.c + i, header: a.headers[i], medan: h.medan, status: h.status, tahun: h.tahun, meta: h.meta };
    });
    var bil = kiraBarisData();
    $('mesejFail').innerHTML = '<div class="amaran berjaya">Baris tajuk dijumpai di baris ' + (barisHeader + 1) +
      '. Terdapat <b>' + bil + '</b> baris data.</div>';
    lukisPeta();
    tunjuk('langkah2', true); tunjuk('langkah3', true);
  }

  function kiraBarisData() {
    var n = 0;
    for (var r = barisHeader + 1; r <= julat.e.r; r++) {
      if (barisIniJumlah(r)) continue;
      for (var i = 0; i < peta.length; i++) {
        if (teksSel(sel(r, peta[i].kol)).trim() !== '') { n++; break; }
      }
    }
    return n;
  }

  function contoh(kol) {
    for (var r = barisHeader + 1; r <= Math.min(julat.e.r, barisHeader + 30); r++) {
      var t = teksSel(sel(r, kol)).trim();
      if (t) return t;
    }
    return '';
  }

  function senaraiTahun() {
    var t = {};
    peta.forEach(function (p) { var m = /^thn:(\d{4}):/.exec(p.medan); if (m) t[m[1]] = 1; });
    var kini = new Date().getFullYear();
    t[kini] = 1;
    return Object.keys(t).sort();
  }

  function pilihan(nilai) {
    var h = '<option value="">— Abaikan kolum ini —</option><optgroup label="Maklumat Ahli">';
    S.medan.forEach(function (m) {
      var v = 'ahli:' + m.kunci;
      h += '<option value="' + v + '"' + (v === nilai ? ' selected' : '') + '>' + esc(m.label) + '</option>';
    });
    h += '</optgroup>';
    senaraiTahun().forEach(function (thn) {
      h += '<optgroup label="Rekod Tahunan ' + thn + '">';
      Object.keys(S.medanTahunan).forEach(function (k) {
        var v = 'thn:' + thn + ':' + k;
        h += '<option value="' + v + '"' + (v === nilai ? ' selected' : '') + '>' + esc(S.medanTahunan[k]) + ' ' + thn + '</option>';
      });
      h += '</optgroup>';
    });
    return h;
  }

  function lukisPeta() {
    var tb = $('jadualPeta').querySelector('tbody');
    var kiraMedan = {};
    peta.forEach(function (p) { if (p.medan) kiraMedan[p.medan] = (kiraMedan[p.medan] || 0) + 1; });
    tb.innerHTML = peta.map(function (p, i) {
      var cls = p.medan ? (kiraMedan[p.medan] > 1 ? 'baris-berulang' : 'baris-ok') : (p.header.trim() ? 'baris-abai' : 'baris-kosong');
      if (!p.medan && !p.header.trim() && !contoh(p.kol)) return '';
      return '<tr class="' + cls + '"><td>' + XLSX.utils.encode_col(p.kol) + '</td><td>' + esc(p.header || '(tiada tajuk)') +
        '</td><td><select data-i="' + i + '">' + pilihan(p.medan) + '</select>' +
        (kiraMedan[p.medan] > 1 ? '<div class="kecil merah">Medan ini dipilih lebih dari sekali</div>' : '') +
        '</td><td class="kecil">' + esc(contoh(p.kol).slice(0, 40)) + '</td></tr>';
    }).join('');
    tb.querySelectorAll('select').forEach(function (s) {
      s.addEventListener('change', function () {
        var p = peta[+this.dataset.i];
        p.medan = this.value;
        p.status = this.value ? 'manual' : 'abaikan';
        lukisPeta();
      });
    });
    lukisRingkasan(kiraMedan);
  }

  function lukisRingkasan(kiraMedan) {
    var dipeta = peta.filter(function (p) { return p.medan; }).length;
    var tidak = peta.filter(function (p) { return !p.medan && p.header.trim() && p.status !== 'abaikan'; }).length;
    var tahun = senaraiTahun().filter(function (t) {
      return peta.some(function (p) { return p.medan.indexOf('thn:' + t + ':') === 0; });
    });
    var h = '<span class="cip hijau">' + dipeta + ' kolum dipetakan</span>';
    if (tidak) h += '<span class="cip kuning">' + tidak + ' kolum tidak dikenal pasti (akan diabaikan)</span>';
    if (tahun.length) h += '<span class="cip biru">Rekod tahunan: ' + tahun.join(', ') + '</span>';
    var berulang = Object.keys(kiraMedan).filter(function (k) { return kiraMedan[k] > 1; }).length;
    if (berulang) h += '<span class="cip merah">' + berulang + ' medan berulang</span>';
    $('ringkasan').innerHTML = h;
  }

  // Baris jumlah dalam Excel (cth. "KOSONGKAN ROW INI", "JUMLAH") tidak diimport;
  // sistem kira jumlah sendiri secara automatik.
  var POLA_JUMLAH = /kosongkan\s*(row|baris)|^\s*(jumlah|total|grand total)(\s+keseluruhan|\s+besar)?\s*:?\s*$/i;
  var barisJumlah = [];
  function barisIniJumlah(r) {
    for (var c = julat.s.c; c <= julat.e.c; c++) {
      var x = sel(r, c);
      if (x && x.t === 's' && POLA_JUMLAH.test(teksSel(x))) return true;
    }
    return false;
  }

  function nilaiSel(c) {
    if (!c || c.t === 'e' || c.t === 'z') return null;
    var o = { t: c.t, v: c.v };
    if (c.w != null) o.w = c.w;
    if (c.t === 'd' && c.v instanceof Date) o.v = c.v.toISOString().slice(0, 10);
    return o;
  }

  $('btnImport').addEventListener('click', function () {
    var aktif = peta.filter(function (p) { return p.medan; });
    var kira = {};
    for (var i = 0; i < aktif.length; i++) {
      if (kira[aktif[i].medan]) { alert('Ada medan yang dipilih lebih dari sekali. Sila betulkan pemetaan (baris merah).'); return; }
      kira[aktif[i].medan] = 1;
    }
    if (!kira['ahli:nama'] && !kira['ahli:no_anggota']) {
      alert('Sekurang-kurangnya kolum "Nama Penuh" atau "No Anggota" mesti dipetakan.'); return;
    }

    var meta = {};
    aktif.forEach(function (p) {
      var m = /^thn:(\d{4}):(dividen|honorarium)$/.exec(p.medan);
      if (m && p.meta != null) {
        meta[m[1]] = meta[m[1]] || { tahun: +m[1] };
        if (m[2] === 'dividen') meta[m[1]].kadar_dividen = p.meta;
        else meta[m[1]].jumlah_honorarium = p.meta;
      }
    });

    var baris = [];
    barisJumlah = [];
    for (var r = barisHeader + 1; r <= julat.e.r; r++) {
      if (barisIniJumlah(r)) { barisJumlah.push(r + 1); continue; }
      var sel2 = aktif.map(function (p) { return nilaiSel(sel(r, p.kol)); });
      var ada = sel2.some(function (c) { return c && String(c.w != null ? c.w : c.v).trim() !== ''; });
      if (ada) baris.push({ n: r + 1, c: sel2 });
    }
    if (!baris.length) { alert('Tiada baris data untuk diimport.'); return; }

    var mod = document.querySelector('input[name=mod]:checked').value;
    var btn = this;
    btn.disabled = true;
    $('statusImport').textContent = 'Mengimport ' + baris.length + ' baris…';

    fetch('import_proses.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        csrf: S.csrf, mod: mod, nama_fail: namaFail,
        peta: aktif.map(function (p) { return p.medan; }),
        meta: Object.keys(meta).map(function (k) { return meta[k]; }),
        baris: baris
      })
    }).then(function (res) {
      return res.text().then(function (t) {
        try { return JSON.parse(t); } catch (e) { throw new Error(t.slice(0, 500) || ('HTTP ' + res.status)); }
      });
    }).then(function (j) {
      btn.disabled = false;
      $('statusImport').textContent = '';
      lukisKeputusan(j);
    }).catch(function (err) {
      btn.disabled = false;
      $('statusImport').textContent = '';
      $('keputusan').innerHTML = '<div class="amaran ralat">Import gagal: ' + esc(err.message) + '</div>';
      tunjuk('keputusan', true);
    });
  });

  function lukisKeputusan(j) {
    var h = '';
    if (!j.ok) {
      h = '<div class="amaran ralat">Import gagal: ' + esc(j.mesej || 'Ralat tidak diketahui') + '</div>';
    } else {
      h = '<h2>Keputusan import</h2><div class="statistik">' +
        '<div class="stat"><b>' + j.baru + '</b><span>Ahli baru</span></div>' +
        '<div class="stat"><b>' + j.dikemaskini + '</b><span>Dikemas kini</span></div>' +
        '<div class="stat"><b>' + j.dilangkau + '</b><span>Dilangkau</span></div>' +
        '<div class="stat' + (j.ralat.length ? ' merah' : '') + '"><b>' + j.ralat.length + '</b><span>Ralat</span></div>' +
        '<div class="stat"><b>' + j.rekod_tahunan + '</b><span>Rekod tahunan</span></div></div>';
      if (j.ralat.length) {
        h += '<h3>Baris yang tidak diimport</h3><ul class="senarai-ralat">' + j.ralat.map(function (e) {
          return '<li><b>Baris ' + e.baris + ':</b> ' + esc(e.mesej) + '</li>';
        }).join('') + '</ul>';
      }
      if (barisJumlah.length) {
        h += '<div class="amaran berjaya">Baris jumlah di baris ' + barisJumlah.join(', ') +
          ' tidak diimport. Jumlah dikira automatik oleh sistem (lihat <a href="ringkasan.php">Ringkasan Kewangan</a>).</div>';
      }
      if (j.amaran.length) {
        h += '<h3>Amaran</h3><ul class="senarai-amaran">' + j.amaran.map(function (e) {
          return '<li><b>Baris ' + e.baris + ':</b> ' + esc(e.mesej) + '</li>';
        }).join('') + '</ul>';
      }
      h += '<p><a class="butang" href="ahli.php">Lihat senarai ahli</a></p>';
    }
    $('keputusan').innerHTML = h;
    tunjuk('keputusan', true);
    $('keputusan').scrollIntoView({ behavior: 'smooth' });
  }
})();
