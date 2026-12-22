/* SASERCO - pecah surat/notis/minit kepada halaman A4.
   Halaman 1: kandungan penuh (dengan kop). Halaman 2+: Rujukan (& Tarikh), kemudian tajuk.
   Pilihan pada #sumber (digunakan oleh minit sahaja):
     data-kelas="minit"     -> kelas tambahan pada setiap .halaman
     data-nombor="1"        -> nombor halaman di kaki halaman 2+
     <template id="kakiAlamat"> -> kaki halaman pertama (alamat koperasi)
   Elemen .jaga-bersama (tajuk bahagian) tidak ditinggalkan bersendirian di hujung halaman. */
(function () {
  var akar = document.getElementById('sumber');
  var sumber = akar.querySelector('.surat'), keluar = document.getElementById('halaman-halaman');
  var blok = Array.prototype.slice.call(sumber.children);
  var ruj = sumber.querySelector('.ruj'), tajuk = sumber.querySelector('.tajuk');
  var kelas = akar.dataset.kelas || '', bernombor = akar.dataset.nombor === '1';
  var halaman, surat, n = 0, kepala = 0;

  // nombor senarai kekal (a, b, c / i, ii...) walaupun bersambung ke halaman lain
  Array.prototype.forEach.call(sumber.querySelectorAll('ol'), function (ol) {
    Array.prototype.forEach.call(ol.children, function (li, i) { li.value = i + 1; });
  });

  function baru() {
    n++;
    halaman = document.createElement('div'); halaman.className = 'halaman' + (kelas ? ' ' + kelas : '');
    surat = document.createElement('div'); surat.className = 'surat';
    halaman.appendChild(surat); keluar.appendChild(halaman);
    kepala = 0;
    if (n > 1) {                      // halaman 2+: Rujukan & Tarikh, kemudian tajuk
      if (ruj) { surat.appendChild(ruj.cloneNode(true)); kepala++; }
      if (tajuk) { surat.appendChild(tajuk.cloneNode(true)); kepala++; }
    }
  }
  // halaman baru; bawa bersama tajuk bahagian yang tertinggal di hujung halaman semasa
  function halamanBaru() {
    var ikut = [];
    while (surat.children.length > kepala + 1 && surat.lastElementChild.classList.contains('jaga-bersama')) {
      ikut.unshift(surat.removeChild(surat.lastElementChild));
    }
    baru();
    ikut.forEach(function (e) { surat.appendChild(e); });
  }
  function muat() {
    var akhir = surat.lastElementChild;
    return !akhir || akhir.offsetTop + akhir.offsetHeight <= surat.clientHeight + 0.5;
  }
  function bolehPecah(el) {
    return el.matches('ol, table.butiran, table.sk, table.boleh-pecah');
  }
  function bekas(el) {                 // salinan kosong bagi senarai/jadual (kekalkan thead)
    var c = el.cloneNode(false);
    if (el.tagName === 'TABLE') {
      if (el.tHead) c.appendChild(el.tHead.cloneNode(true));
      c.appendChild(document.createElement('tbody'));
    }
    return c;
  }
  function item(el) {
    if (el.tagName !== 'TABLE') return Array.prototype.slice.call(el.children);
    var r = [];
    Array.prototype.forEach.call(el.tBodies, function (tb) { r = r.concat(Array.prototype.slice.call(tb.rows)); });
    return r;
  }
  function isi(c) { return c.tagName === 'TABLE' ? c.tBodies[0] : c; }

  function susun() {
    baru();
    blok.forEach(function (b) {
      surat.appendChild(b);
      if (muat()) return;
      surat.removeChild(b);
      if (bolehPecah(b)) {
        var c = bekas(b); surat.appendChild(c);
        item(b).forEach(function (it) {
          isi(c).appendChild(it);
          if (muat()) return;
          isi(c).removeChild(it);
          if (!item(c).length) surat.removeChild(c);
          halamanBaru();
          c = bekas(b); surat.appendChild(c); isi(c).appendChild(it);
        });
      } else {
        halamanBaru(); surat.appendChild(b);
      }
    });

    var hal = keluar.querySelectorAll('.halaman');
    var kaki = document.getElementById('kakiAlamat');
    if (kaki && hal[0]) hal[0].appendChild(kaki.content.cloneNode(true));
    if (bernombor) {
      Array.prototype.forEach.call(hal, function (h, i) {
        if (i === 0) return;
        var d = document.createElement('div'); d.className = 'no-hal'; d.textContent = i + 1;
        h.appendChild(d);
      });
    }
    document.documentElement.setAttribute('data-halaman', n);
    akar.remove();
  }

  var siap = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();
  siap.then(susun);
})();
