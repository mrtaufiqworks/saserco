<?php
// ================================================================
//  Penjana fail Word (.docx) ringan - tanpa library luar.
//  Meniru format cetak SASERCO: A4, Times New Roman 12pt, jalur emas
//  atas & bawah setiap halaman, kop di halaman 1, Rujukan + tajuk di
//  kepala halaman 2 dan seterusnya.
// ================================================================

const TW_PT = 20;          // 1pt = 20 twips
const EMU_PT = 12700;      // 1pt = 12700 EMU
const LEBAR_TEKS_PT = 451; // 595pt - margin 72pt x 2

class Docx
{
    private array $badan = [];
    private array $media = [];        // nama => bait
    private array $rels = [];         // bahagian => [rId => [jenis, sasaran]]
    private array $nombor = [];       // numId => abstractNumId
    private int $docPr = 1;
    public array $kepala = ['first' => '', 'default' => ''];
    public array $kaki = ['first' => '', 'default' => ''];
    public int $margin_atas = 54;
    public int $margin_bawah = 36;

    // ---------- teks ----------
    public static function x(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    // Larian teks: **tebal** dan baris baharu disokong
    public static function larian(string $teks, bool $tebal = false, array $gaya = []): string
    {
        $out = '';
        $bahagian = preg_split('/(\*\*.+?\*\*)/s', $teks, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        foreach ($bahagian as $b) {
            $t = $tebal;
            if (preg_match('/^\*\*(.+)\*\*$/s', $b, $m)) {
                $b = $m[1];
                $t = true;
            }
            $baris = preg_split('/\r?\n/', $b);
            foreach ($baris as $i => $l) {
                $out .= '<w:r>' . self::rpr($t, $gaya) . ($i > 0 ? '<w:br/>' : '')
                    . ($l !== '' ? '<w:t xml:space="preserve">' . self::x($l) . '</w:t>' : '') . '</w:r>';
            }
        }
        return $out;
    }

    public static function rpr(bool $tebal = false, array $g = []): string
    {
        $s = '';
        if (!empty($g['font'])) $s .= '<w:rFonts w:ascii="' . $g['font'] . '" w:hAnsi="' . $g['font'] . '" w:cs="' . $g['font'] . '"/>';
        if ($tebal) $s .= '<w:b/><w:bCs/>';
        if (!empty($g['warna'])) $s .= '<w:color w:val="' . $g['warna'] . '"/>';
        if (!empty($g['saiz'])) $s .= '<w:sz w:val="' . ($g['saiz'] * 2) . '"/><w:szCs w:val="' . ($g['saiz'] * 2) . '"/>';
        return $s === '' ? '' : '<w:rPr>' . $s . '</w:rPr>';
    }

    // Perenggan. $p: jajar, selepas, sebelum, kiri, kanan, gantung, tab[], sempadan_bawah, ikut, satu, numId
    public static function perenggan(string $larian, array $p = []): string
    {
        $ppr = '';
        if (!empty($p['ikut'])) $ppr .= '<w:keepNext/>';
        if (!empty($p['satu'])) $ppr .= '<w:keepLines/>';
        if (isset($p['numId'])) $ppr .= '<w:numPr><w:ilvl w:val="0"/><w:numId w:val="' . $p['numId'] . '"/></w:numPr>';
        if (!empty($p['sempadan_bawah'])) {
            [$jenis, $tebalPt] = $p['sempadan_bawah'];
            $ppr .= '<w:pBdr><w:bottom w:val="' . $jenis . '" w:sz="' . (int)($tebalPt * 8) . '" w:space="1" w:color="000000"/></w:pBdr>';
        }
        if (!empty($p['tab'])) {
            $ppr .= '<w:tabs>';
            foreach ($p['tab'] as $t) $ppr .= '<w:tab w:val="left" w:pos="' . (int)($t * TW_PT) . '"/>';
            $ppr .= '</w:tabs>';
        }
        $ppr .= '<w:spacing w:before="' . (int)(($p['sebelum'] ?? 0) * TW_PT) . '" w:after="' . (int)(($p['selepas'] ?? 13.8) * TW_PT)
            . '" w:line="' . ($p['garis'] ?? 276) . '" w:lineRule="' . (!empty($p['auto']) ? 'auto' : 'exact') . '"/>';
        if (isset($p['kiri']) || isset($p['kanan']) || isset($p['gantung'])) {
            $ppr .= '<w:ind w:left="' . (int)(($p['kiri'] ?? 0) * TW_PT) . '" w:right="' . (int)(($p['kanan'] ?? 0) * TW_PT) . '"'
                . (isset($p['gantung']) ? ' w:hanging="' . (int)($p['gantung'] * TW_PT) . '"' : '') . '/>';
        }
        $ppr .= '<w:jc w:val="' . ($p['jajar'] ?? 'both') . '"/>';
        return '<w:p><w:pPr>' . $ppr . '</w:pPr>' . $larian . '</w:p>';
    }

    // Jadual tanpa sempadan. $baris: senarai baris, setiap sel = XML perenggan; $lebar dalam pt
    public static function jadual(array $baris, array $lebar, float $inden = 0, array $o = []): string
    {
        $grid = '';
        foreach ($lebar as $l) $grid .= '<w:gridCol w:w="' . (int)($l * TW_PT) . '"/>';
        $sempadan = !empty($o['sempadan'])
            ? '<w:tblBorders><w:top w:val="single" w:sz="4" w:color="000000"/><w:left w:val="single" w:sz="4" w:color="000000"/><w:bottom w:val="single" w:sz="4" w:color="000000"/><w:right w:val="single" w:sz="4" w:color="000000"/><w:insideH w:val="single" w:sz="4" w:color="000000"/><w:insideV w:val="single" w:sz="4" w:color="000000"/></w:tblBorders>'
            : '<w:tblBorders><w:top w:val="nil"/><w:left w:val="nil"/><w:bottom w:val="nil"/><w:right w:val="nil"/><w:insideH w:val="nil"/><w:insideV w:val="nil"/></w:tblBorders>';
        $x = '<w:tbl><w:tblPr><w:tblW w:w="' . (int)(array_sum($lebar) * TW_PT) . '" w:type="dxa"/>'
            . '<w:tblInd w:w="' . (int)($inden * TW_PT) . '" w:type="dxa"/>' . $sempadan . '<w:tblLayout w:type="fixed"/>'
            . '<w:tblCellMar><w:top w:w="0" w:type="dxa"/><w:left w:w="0" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/><w:right w:w="0" w:type="dxa"/></w:tblCellMar>'
            . '</w:tblPr><w:tblGrid>' . $grid . '</w:tblGrid>';
        foreach ($baris as $sel) {
            $x .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>';
            foreach ($sel as $i => $isi) {
                $x .= '<w:tc><w:tcPr><w:tcW w:w="' . (int)($lebar[$i] * TW_PT) . '" w:type="dxa"/></w:tcPr>' . ($isi !== '' ? $isi : '<w:p/>') . '</w:tc>';
            }
            $x .= '</w:tr>';
        }
        return $x . '</w:tbl>';
    }

    // Perenggan untuk sel jadual (tiada jarak selepas)
    public static function sel(string $teks, bool $tebal = false, array $p = []): string
    {
        return self::perenggan(self::larian($teks, $tebal), $p + ['selepas' => 1, 'jajar' => 'left']);
    }

    public function tambah(string $xml): void
    {
        $this->badan[] = $xml;
    }

    // ---------- senarai bernombor (setiap senarai bermula semula di 1) ----------
    // $jenis: 'huruf' (a. b. c.) atau 'roman' (i. ii. iii.)
    public function senarai(string $jenis): int
    {
        $id = count($this->nombor) + 1;
        $this->nombor[$id] = $jenis === 'roman' ? 2 : 1;
        return $id;
    }

    // ---------- gambar ----------
    public function gambar(string $bahagian, string $nama, string $bait): string
    {
        $this->media[$nama] = $bait;
        $rid = 'rIdG' . (count($this->rels[$bahagian] ?? []) + 1);
        $this->rels[$bahagian][$rid] = ['http://schemas.openxmlformats.org/officeDocument/2006/relationships/image', 'media/' . $nama];
        return $rid;
    }

    private function grafik(string $rid, int $cx, int $cy, int $id): string
    {
        return '<a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:nvPicPr><pic:cNvPr id="' . $id . '" name="g' . $id . '.png"/><pic:cNvPicPr/></pic:nvPicPr>'
            . '<pic:blipFill><a:blip r:embed="' . $rid . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic>';
    }

    public function gambar_sebaris(string $rid, float $wPt, float $hPt): string
    {
        $id = $this->docPr++;
        $cx = (int)($wPt * EMU_PT);
        $cy = (int)($hPt * EMU_PT);
        return '<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="' . $cx . '" cy="' . $cy . '"/><wp:effectExtent l="0" t="0" r="0" b="0"/>'
            . '<wp:docPr id="' . $id . '" name="Gambar ' . $id . '"/><wp:cNvGraphicFramePr><a:graphicFrameLocks xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" noChangeAspect="1"/></wp:cNvGraphicFramePr>'
            . $this->grafik($rid, $cx, $cy, $id) . '</wp:inline></w:drawing></w:r>';
    }

    // Gambar terapung relatif kepada halaman (untuk jalur emas)
    public function gambar_halaman(string $rid, float $xPt, float $yPt, float $wPt, float $hPt): string
    {
        $id = $this->docPr++;
        $cx = (int)($wPt * EMU_PT);
        $cy = (int)($hPt * EMU_PT);
        return '<w:r><w:drawing><wp:anchor distT="0" distB="0" distL="0" distR="0" simplePos="0" relativeHeight="' . $id . '" behindDoc="1" locked="1" layoutInCell="1" allowOverlap="1">'
            . '<wp:simplePos x="0" y="0"/><wp:positionH relativeFrom="page"><wp:posOffset>' . (int)($xPt * EMU_PT) . '</wp:posOffset></wp:positionH>'
            . '<wp:positionV relativeFrom="page"><wp:posOffset>' . (int)($yPt * EMU_PT) . '</wp:posOffset></wp:positionV>'
            . '<wp:extent cx="' . $cx . '" cy="' . $cy . '"/><wp:effectExtent l="0" t="0" r="0" b="0"/><wp:wrapNone/>'
            . '<wp:docPr id="' . $id . '" name="Jalur ' . $id . '"/><wp:cNvGraphicFramePr/>'
            . $this->grafik($rid, $cx, $cy, $id) . '</wp:anchor></w:drawing></w:r>';
    }

    // PNG 1x1 satu warna (tanpa sambungan GD)
    public static function png_warna(string $hex): string
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        $rgb = pack('H*', str_pad(substr($hex, 0, 6), 6, '0'));
        $cebis = fn($t, $d) => pack('N', strlen($d)) . $t . $d . pack('N', crc32($t . $d));
        return "\x89PNG\r\n\x1a\n" . $cebis('IHDR', pack('NNCCCCC', 1, 1, 8, 2, 0, 0, 0))
            . $cebis('IDAT', gzcompress("\x00" . $rgb)) . $cebis('IEND', '');
    }

    // ---------- bina fail ----------
    private static function ns(): string
    {
        return 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
            . 'xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" '
            . 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
            . 'xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"';
    }

    private function rels_xml(string $bahagian, array $tambahan = []): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach (array_merge($tambahan, $this->rels[$bahagian] ?? []) as $id => [$jenis, $sasaran]) {
            $x .= '<Relationship Id="' . $id . '" Type="' . $jenis . '" Target="' . $sasaran . '"/>';
        }
        return $x . '</Relationships>';
    }

    public function simpan(string $laluan, string $tajuk = ''): void
    {
        $R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
        $pengepala = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $z = new ZipArchive();
        if ($z->open($laluan, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Tidak dapat mencipta fail Word.');

        $z->addFromString('[Content_Types].xml', $pengepala . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Default Extension="png" ContentType="image/png"/><Default Extension="jpg" ContentType="image/jpeg"/><Default Extension="jpeg" ContentType="image/jpeg"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            . '<Override PartName="/word/settings.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.settings+xml"/>'
            . '<Override PartName="/word/numbering.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.numbering+xml"/>'
            . '<Override PartName="/word/header1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/>'
            . '<Override PartName="/word/header2.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/>'
            . '<Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/>'
            . '<Override PartName="/word/footer2.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/></Types>');

        $z->addFromString('_rels/.rels', $pengepala . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="' . $R . 'officeDocument" Target="word/document.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="' . $R . 'extended-properties" Target="docProps/app.xml"/></Relationships>');

        $kini = gmdate('Y-m-d\TH:i:s\Z');
        $z->addFromString('docProps/core.xml', $pengepala . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>' . self::x($tajuk) . '</dc:title><dc:creator>' . self::x(NAMA_SISTEM) . '</dc:creator><dc:language>ms-MY</dc:language>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $kini . '</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">' . $kini . '</dcterms:modified></cp:coreProperties>');
        $z->addFromString('docProps/app.xml', $pengepala . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>' . self::x(NAMA_SISTEM) . '</Application></Properties>');

        $z->addFromString('word/styles.xml', $pengepala . '<w:styles ' . self::ns() . '><w:docDefaults><w:rPrDefault><w:rPr>'
            . '<w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:eastAsia="Times New Roman" w:cs="Times New Roman"/>'
            . '<w:sz w:val="24"/><w:szCs w:val="24"/><w:lang w:val="ms-MY"/></w:rPr></w:rPrDefault>'
            . '<w:pPrDefault><w:pPr><w:spacing w:after="0" w:line="276" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
            . '<w:style w:type="table" w:default="1" w:styleId="TableNormal"><w:name w:val="Normal Table"/><w:tblPr><w:tblInd w:w="0" w:type="dxa"/><w:tblCellMar><w:top w:w="0" w:type="dxa"/><w:left w:w="0" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/><w:right w:w="0" w:type="dxa"/></w:tblCellMar></w:tblPr></w:style>'
            . '</w:styles>');

        $z->addFromString('word/settings.xml', $pengepala . '<w:settings ' . self::ns() . '><w:zoom w:percent="100"/><w:defaultTabStop w:val="720"/>'
            . '<w:characterSpacingControl w:val="doNotCompress"/><w:compat><w:compatSetting w:name="compatibilityMode" w:uri="http://schemas.microsoft.com/office/word" w:val="15"/></w:compat></w:settings>');

        // Penomboran: 1 = a. b. c. (notis/surat), 2 = i. ii. iii. (minit)
        $num = $pengepala . '<w:numbering ' . self::ns() . '>'
            . '<w:abstractNum w:abstractNumId="1"><w:multiLevelType w:val="singleLevel"/><w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="lowerLetter"/><w:lvlText w:val="%1."/><w:lvlJc w:val="left"/>'
            . '<w:pPr><w:tabs><w:tab w:val="num" w:pos="1440"/></w:tabs><w:ind w:left="1440" w:hanging="360"/></w:pPr></w:lvl></w:abstractNum>'
            . '<w:abstractNum w:abstractNumId="2"><w:multiLevelType w:val="singleLevel"/><w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="lowerRoman"/><w:lvlText w:val="%1."/><w:lvlJc w:val="right"/>'
            . '<w:pPr><w:tabs><w:tab w:val="num" w:pos="1520"/></w:tabs><w:ind w:left="1520" w:hanging="220"/></w:pPr></w:lvl></w:abstractNum>';
        foreach ($this->nombor as $id => $abs) {
            $num .= '<w:num w:numId="' . $id . '"><w:abstractNumId w:val="' . $abs . '"/><w:lvlOverride w:ilvl="0"><w:startOverride w:val="1"/></w:lvlOverride></w:num>';
        }
        $z->addFromString('word/numbering.xml', $num . '</w:numbering>');

        $bahagian = ['header1' => ['hdr', $this->kepala['first']], 'header2' => ['hdr', $this->kepala['default']],
                     'footer1' => ['ftr', $this->kaki['first']], 'footer2' => ['ftr', $this->kaki['default']]];
        foreach ($bahagian as $nama => [$tag, $isi]) {
            $z->addFromString("word/$nama.xml", $pengepala . '<w:' . $tag . ' ' . self::ns() . '>' . ($isi !== '' ? $isi : '<w:p/>') . '</w:' . $tag . '>');
            $z->addFromString("word/_rels/$nama.xml.rels", $this->rels_xml($nama));
        }

        $sekt = '<w:sectPr><w:headerReference w:type="default" r:id="rIdH2"/><w:headerReference w:type="first" r:id="rIdH1"/>'
            . '<w:footerReference w:type="default" r:id="rIdF2"/><w:footerReference w:type="first" r:id="rIdF1"/>'
            . '<w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="' . ($this->margin_atas * TW_PT) . '" w:right="1440" w:bottom="' . ($this->margin_bawah * TW_PT)
            . '" w:left="1440" w:header="160" w:footer="300" w:gutter="0"/><w:titlePg/></w:sectPr>';
        // Word memerlukan perenggan selepas jadual terakhir (perenggan 1pt supaya tidak menambah halaman)
        $akhir = end($this->badan) ?: '';
        if (str_starts_with($akhir, '<w:tbl')) $this->badan[] = self::perenggan('', ['selepas' => 0, 'garis' => 20]);
        $z->addFromString('word/document.xml', $pengepala . '<w:document ' . self::ns() . '><w:body>' . implode('', $this->badan) . $sekt . '</w:body></w:document>');
        $z->addFromString('word/_rels/document.xml.rels', $this->rels_xml('document', [
            'rIdS' => [$R . 'styles', 'styles.xml'], 'rIdSt' => [$R . 'settings', 'settings.xml'], 'rIdN' => [$R . 'numbering', 'numbering.xml'],
            'rIdH1' => [$R . 'header', 'header1.xml'], 'rIdH2' => [$R . 'header', 'header2.xml'],
            'rIdF1' => [$R . 'footer', 'footer1.xml'], 'rIdF2' => [$R . 'footer', 'footer2.xml'],
        ]));
        foreach ($this->media as $n => $b) $z->addFromString('word/media/' . $n, $b);
        if (!$z->close()) throw new RuntimeException('Gagal menyiapkan fail Word.');
    }
}

// ================================================================
//  Bahagian bersama dokumen SASERCO
// ================================================================

// Jalur emas atas (kepala) & bawah (kaki), serta kop di kepala halaman 1
function docx_rangka(Docx $d, array $ruj, string $tajuk, bool $minit = false): void
{
    $T = tetapan();
    $warna = preg_match('/^#[0-9a-f]{3,6}$/i', (string)$T['warna_jalur']) ? $T['warna_jalur'] : '#BF8F17';
    $png = Docx::png_warna($warna);
    $jalur = [];
    foreach (['header1', 'header2', 'footer1', 'footer2'] as $b) $jalur[$b] = $d->gambar($b, 'jalur.png', $png);
    $atas = fn($b) => $d->gambar_halaman($jalur[$b], 0, 0, 595.3, 7);
    $bawah = fn($b) => $d->gambar_halaman($jalur[$b], 0, 841.9 - 11, 595.3, 10);

    // Halaman 1: jalur + kop
    $kop = '';
    $laluanKop = __DIR__ . '/../' . (string)$T['kop_surat'];
    if (!empty($T['kop_surat']) && is_file($laluanKop) && preg_match('/\.(png|jpe?g)$/i', $laluanKop, $e)) {
        $rid = $d->gambar('header1', 'kop.' . strtolower($e[1] === 'jpeg' ? 'jpg' : $e[1]), file_get_contents($laluanKop));
        $kop = $d->gambar_sebaris($rid, 432, 100);
    }
    $d->kepala['first'] = Docx::perenggan($atas('header1') . $kop, ['jajar' => 'center', 'selepas' => 12, 'auto' => true, 'garis' => 240]);

    // Halaman 2+: jalur + Rujukan (+ Tarikh) + tajuk
    $barisRuj = [];
    foreach ($ruj as $label => $nilai) $barisRuj[] = [Docx::sel($label), Docx::sel(': ' . $nilai)];
    $d->kepala['default'] = Docx::perenggan($atas('header2'), ['selepas' => 0, 'garis' => 240])
        . Docx::jadual($barisRuj, [72, LEBAR_TEKS_PT - 72])
        . Docx::perenggan('', ['selepas' => 0])
        . docx_tajuk($tajuk) ;

    // Kaki halaman
    $kakiPertama = $bawah('footer1');
    $kakiLain = $bawah('footer2');
    if ($minit) {
        $alamat = trim((string)$T['alamat_koperasi']);
        $d->kaki['first'] = Docx::perenggan($kakiPertama . Docx::larian($alamat, false, ['font' => 'Calibri', 'saiz' => 9, 'warna' => '333333']),
            ['jajar' => 'center', 'selepas' => 0, 'garis' => 240]);
        $d->kaki['default'] = Docx::perenggan($kakiLain . '<w:r>' . Docx::rpr(false, ['saiz' => 10]) . '<w:fldChar w:fldCharType="begin"/></w:r><w:r>' . Docx::rpr(false, ['saiz' => 10])
            . '<w:instrText xml:space="preserve"> PAGE </w:instrText></w:r><w:r>' . Docx::rpr(false, ['saiz' => 10]) . '<w:fldChar w:fldCharType="separate"/></w:r><w:r>'
            . Docx::rpr(false, ['saiz' => 10]) . '<w:t>2</w:t></w:r><w:r>' . Docx::rpr(false, ['saiz' => 10]) . '<w:fldChar w:fldCharType="end"/></w:r>',
            ['jajar' => 'center', 'selepas' => 0, 'garis' => 240]);
    } else {
        $d->kaki['first'] = Docx::perenggan($kakiPertama, ['selepas' => 0]);
        $d->kaki['default'] = Docx::perenggan($kakiLain, ['selepas' => 0]);
    }
}

function docx_tajuk(string $tajuk, float $selepas = 15): string
{
    return Docx::perenggan(Docx::larian($tajuk, true), ['jajar' => 'left', 'selepas' => $selepas, 'sempadan_bawah' => ['single', 1], 'ikut' => true]);
}

function docx_ruj(array $ruj): string
{
    $b = [];
    foreach ($ruj as $label => $nilai) $b[] = [Docx::sel($label), Docx::sel(': ' . $nilai)];
    return Docx::jadual($b, [72, LEBAR_TEKS_PT - 72]) . Docx::perenggan('', ['selepas' => 0, 'garis' => 240]);
}

// Senarai bernombor (a. b. c. / i. ii. iii.)
function docx_senarai(Docx $d, array $item, string $jenis): void
{
    $id = $d->senarai($jenis);
    $n = count($item);
    foreach (array_values($item) as $i => $t) {
        $d->tambah(Docx::perenggan(Docx::larian($t), ['numId' => $id, 'selepas' => $i === $n - 1 ? 13.8 : ($jenis === 'roman' ? 1 : 0),
            'kiri' => $jenis === 'roman' ? 76 : 72, 'gantung' => $jenis === 'roman' ? 11 : 18]));
    }
}

// Blok tandatangan tunggal (notis & surat) - tanpa gambar tandatangan
function docx_tt(Docx $d, string $salam, string $nama, string $noAnggota, string $jawatan): void
{
    $T = tetapan();
    $baris1 = '(' . mb_strtoupper($nama) . ')' . ($noAnggota !== '' ? ' (' . $noAnggota . ')' : '');
    $baris3 = mb_strtoupper($T['nama_koperasi']) . ($T['singkatan'] ? ' (**' . $T['singkatan'] . '**)' : '');
    $isi = Docx::perenggan(Docx::larian($salam), ['jajar' => 'left', 'selepas' => 42, 'ikut' => true])
        . Docx::perenggan('', ['jajar' => 'left', 'selepas' => 4, 'kanan' => LEBAR_TEKS_PT - 294, 'sempadan_bawah' => ['single', 1], 'ikut' => true, 'garis' => 40])
        . Docx::perenggan(Docx::larian($baris1, true) . '<w:r><w:br/></w:r>' . Docx::larian($jawatan) . '<w:r><w:br/></w:r>' . Docx::larian($baris3),
            ['jajar' => 'left', 'selepas' => 0]);
    $d->tambah(Docx::jadual([[$isi]], [LEBAR_TEKS_PT]));
}

function docx_sk(Docx $d, string $sk): void
{
    $baris = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', trim($sk))), fn($x) => $x !== ''));
    if (!$baris) return;
    $d->tambah(Docx::perenggan('', ['selepas' => 0, 'garis' => 240]));
    $r = [];
    foreach ($baris as $i => $b) $r[] = [Docx::sel($i === 0 ? 's.k' : ''), Docx::sel($b)];
    $d->tambah(Docx::jadual($r, [36, LEBAR_TEKS_PT - 36]));
}

function docx_hantar(Docx $d, string $namaFail, string $tajuk): void
{
    $tmp = tempnam(sys_get_temp_dir(), 'ssd');
    try {
        $d->simpan($tmp, $tajuk);
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="' . $namaFail . '.docx"');
        header('Content-Length: ' . filesize($tmp));
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        readfile($tmp);
    } finally {
        @unlink($tmp);
    }
}

// ================================================================
//  Notis panggilan mesyuarat
// ================================================================
function docx_notis(array $m, array $agenda): Docx
{
    $T = tetapan();
    [$namaMesy, , , $pihak] = JENIS_MESYUARAT[$m['jenis']] ?? JENIS_MESYUARAT['ALK'];
    $namaKop = $T['nama_koperasi'];
    $bilTahun = (int)$m['bil'] . '/' . (int)$m['tahun'];
    $tajuk = 'NOTIS PANGGILAN ' . mb_strtoupper($namaMesy) . ' ' . mb_strtoupper($namaKop) . ' BIL ' . $bilTahun . ' BAGI TAHUN ' . (int)$m['tahun'];
    $masa = masa_ms($m['masa_mula'] ?? '');
    if (!empty($m['masa_tamat'])) $masa .= ' – ' . masa_ms($m['masa_tamat']);
    $ruj = ['Rujukan Kami' => (string)($m['rujukan'] ?? ''), 'Tarikh' => tarikh_ms($m['tarikh_notis'] ?? '')];

    $d = new Docx();
    docx_rangka($d, $ruj, $tajuk);
    $d->tambah(docx_ruj($ruj));
    $d->tambah(Docx::perenggan(Docx::larian((string)($m['penerima'] ?? ''), true), ['jajar' => 'left', 'selepas' => 16]));
    $d->tambah(Docx::perenggan(Docx::larian((string)($m['sapaan'] ?: 'Tuan,'))));
    $d->tambah(docx_tajuk($tajuk));
    $d->tambah(Docx::perenggan(Docx::larian('Dengan hormatnya perkara di atas adalah dirujuk.')));
    $p = 2;
    $d->tambah(Docx::perenggan(Docx::larian($p++ . ".\tUntuk makluman, pihak $namaKop akan mengadakan $namaMesy bilangan $bilTahun bagi tahun " . (int)$m['tahun'] . '. Maklumat berkenaan mesyuarat adalah seperti berikut:-'), ['tab' => [36]]));

    $butiran = ['Tarikh' => tarikh_ms($m['tarikh'] ?? '', true), 'Masa' => $masa, 'Tempat' => (string)($m['tempat'] ?? ''), 'Tatacara mesyuarat' => (string)($m['tatacara'] ?? '')];
    if (!empty($m['pautan']) && ($m['tatacara'] ?? '') !== 'Fizikal') $butiran['Pautan'] = $m['pautan'];
    $r = [];
    foreach ($butiran as $l => $v) $r[] = [Docx::sel($l), Docx::sel(':'), Docx::sel((string)$v)];
    $d->tambah(Docx::jadual($r, [108, 36, LEBAR_TEKS_PT - 72 - 144], 72));
    $d->tambah(Docx::perenggan('', ['selepas' => 0, 'garis' => 240]));

    $d->tambah(Docx::perenggan(Docx::larian($p++ . ".\tAgenda-agenda yang akan dibawa semasa mesyuarat adalah seperti berikut:-"), ['tab' => [36], 'ikut' => true]));
    docx_senarai($d, array_filter(array_map('strval', $agenda), fn($a) => trim($a) !== ''), 'huruf');

    if (!empty($m['tarikh_akhir_agenda'])) {
        $d->tambah(Docx::perenggan(Docx::larian("Sebarang agenda yang ingin dibangkitkan oleh $pihak, hendaklah dimaklumkan kepada Setiausaha selewat-lewatnya **" . tarikh_ms($m['tarikh_akhir_agenda']) . '.**')));
    }
    if (trim((string)($m['ayat_kehadiran'] ?? '')) !== '') $d->tambah(Docx::perenggan(Docx::larian($m['ayat_kehadiran'])));
    $d->tambah(Docx::perenggan(Docx::larian('Sekian, terima kasih.'), ['ikut' => true]));
    docx_tt($d, 'Yang Benar,', (string)($m['pnt_nama'] ?? ''), (string)($m['pnt_no_anggota'] ?? ''), (string)($m['pnt_jawatan'] ?? ''));
    if (trim((string)($m['sk'] ?? '')) !== '') docx_sk($d, $m['sk']);
    return $d;
}

// ================================================================
//  Surat rasmi
// ================================================================
function docx_surat(array $s, array $blok): Docx
{
    $tajuk = str_replace('**', '', trim((string)($s['tajuk'] ?? '')));
    $ruj = ['Rujukan Kami' => (string)($s['rujukan'] ?? ''), 'Tarikh' => tarikh_ms($s['tarikh'] ?? '')];
    $d = new Docx();
    docx_rangka($d, $ruj, $tajuk);
    $d->tambah(docx_ruj($ruj));
    $d->tambah(Docx::perenggan(Docx::larian(implode("\n", baris((string)($s['penerima'] ?? '')))), ['jajar' => 'left', 'selepas' => 16]));
    if (trim((string)($s['sapaan'] ?? '')) !== '') $d->tambah(Docx::perenggan(Docx::larian($s['sapaan'])));
    $d->tambah(docx_tajuk($tajuk));
    $no = 1;
    if (trim((string)($s['pembuka'] ?? '')) !== '') {
        $d->tambah(Docx::perenggan(Docx::larian($s['pembuka'])));
        $no = 2;
    }
    foreach ($blok as $bk) {
        $isi = trim((string)$bk['kandungan']);
        if ($isi === '') continue;
        switch ($bk['jenis']) {
            case 'perenggan':
                $d->tambah(Docx::perenggan(Docx::larian($no++ . ".\t" . $isi), ['tab' => [36]]));
                break;
            case 'senarai':
                docx_senarai($d, baris($isi), 'huruf');
                break;
            case 'butiran':
                $r = [];
                foreach (baris($isi) as $b) {
                    [$l, $v] = array_pad(array_map('trim', explode('|', $b, 2)), 2, '');
                    $r[] = [Docx::perenggan(Docx::larian($l), ['selepas' => 1, 'jajar' => 'left']), Docx::sel(':'), Docx::perenggan(Docx::larian($v), ['selepas' => 1, 'jajar' => 'left'])];
                }
                $d->tambah(Docx::jadual($r, [108, 36, LEBAR_TEKS_PT - 72 - 144], 72));
                $d->tambah(Docx::perenggan('', ['selepas' => 0, 'garis' => 240]));
                break;
            default:
                $d->tambah(Docx::perenggan(Docx::larian($isi)));
        }
    }
    if (trim((string)($s['penutup'] ?? '')) !== '') $d->tambah(Docx::perenggan(Docx::larian($s['penutup']), ['ikut' => true]));
    docx_tt($d, (string)($s['salam'] ?: 'Yang Benar,'), (string)($s['pnt_nama'] ?? ''), (string)($s['pnt_no_anggota'] ?? ''), (string)($s['pnt_jawatan'] ?? ''));
    if (trim((string)($s['sk'] ?? '')) !== '') docx_sk($d, $s['sk']);
    return $d;
}

// ================================================================
//  Minit mesyuarat
// ================================================================
function docx_orang(Docx $d, array $senarai): void
{
    $r = [];
    $i = 0;
    foreach ($senarai as $o) {
        if (trim((string)($o['nama'] ?? '')) === '') continue;
        $i++;
        $r[] = [Docx::sel($i . '.'), Docx::sel((string)$o['nama']), Docx::sel(trim((string)($o['no'] ?? '')) !== '' ? '[' . $o['no'] . ']' : '', false, ['kiri' => 8])];
    }
    if (!$r) return;
    $d->tambah(Docx::jadual($r, [24, 230, LEBAR_TEKS_PT - 36 - 254], 36));
    $d->tambah(Docx::perenggan('', ['selepas' => 0, 'garis' => 240]));
}

function docx_minit(array $m): Docx
{
    $T = tetapan();
    $kh = json_selamat($m['kehadiran'] ?? null, []);
    $agenda = json_selamat($m['agenda'] ?? null, []);
    $masa = masa_ms($m['masa_mula'] ?? '');
    if (!empty($m['masa_tamat'])) $masa .= ' – ' . masa_ms($m['masa_tamat']);
    $tajuk = trim((string)($m['tajuk'] ?? '')) !== '' ? $m['tajuk'] : tajuk_minit_lalai($m);
    $penutup = trim((string)($m['penutup'] ?? '')) !== '' ? $m['penutup'] : penutup_minit_lalai($m['masa_tamat'] ?? null);
    $sing = $T['singkatan'] ? ' **' . $T['singkatan'] . '**' : '';
    $ruj = ['Rujukan Kami' => (string)($m['rujukan'] ?? '')];

    $d = new Docx();
    $d->margin_bawah = 54;
    docx_rangka($d, $ruj, $tajuk, true);
    $d->tambah(docx_ruj($ruj));
    $d->tambah(docx_tajuk($tajuk, 13.8));

    $r = [];
    foreach (['Tarikh' => tarikh_ms($m['tarikh'] ?? '', true), 'Masa' => $masa, 'Tempat' => (string)($m['tempat'] ?? ''), 'Tatacara' => (string)($m['tatacara'] ?? '')] as $l => $v) {
        $r[] = [Docx::sel($l), Docx::sel(':'), Docx::sel($v)];
    }
    $d->tambah(Docx::jadual($r, [72, 14, LEBAR_TEKS_PT - 36 - 86], 36));
    $d->tambah(Docx::perenggan('', ['selepas' => 4, 'garis' => 240]));

    $tajukBhg = fn($t) => Docx::perenggan(Docx::larian($t, true), ['jajar' => 'left', 'sebelum' => 4, 'selepas' => 8, 'ikut' => true]);
    $ada = fn($s) => (bool)array_filter($s ?? [], fn($o) => trim((string)($o['nama'] ?? '')) !== '');
    $d->tambah($tajukBhg(($m['jenis'] ?? '') === 'ALK' ? 'KEHADIRAN ANGGOTA LEMBAGA KOPERASI' : 'KEHADIRAN'));
    docx_orang($d, $kh['hadir'] ?? []);
    if ($ada($kh['tidak'] ?? [])) { $d->tambah($tajukBhg('TIDAK HADIR')); docx_orang($d, $kh['tidak']); }
    if ($ada($kh['jemputan'] ?? [])) { $d->tambah($tajukBhg('TURUT HADIR')); docx_orang($d, $kh['jemputan']); }

    foreach ($agenda as $ai => $a) {
        $no = $ai + 1;
        $sub = 0;
        $d->tambah($tajukBhg('AGENDA ' . $no . ': ' . mb_strtoupper(trim((string)($a['tajuk'] ?? '')))));
        foreach (gabung_senarai($a['blok'] ?? []) as $b) {
            $j = $b['jenis'] ?? 'perenggan';
            if ($j === 'perenggan' && trim((string)($b['isi'] ?? '')) !== '') {
                $d->tambah(Docx::perenggan(Docx::larian($b['isi'])));
            } elseif ($j === 'sub' && trim((string)($b['isi'] ?? '')) !== '') {
                $sub++;
                $d->tambah(Docx::perenggan(Docx::larian($no . '.' . $sub . "\t" . $b['isi']), ['kiri' => 36, 'gantung' => 36, 'tab' => [36]]));
            } elseif ($j === 'senarai' && ($baris = baris_teks($b['isi'] ?? ''))) {
                docx_senarai($d, $baris, 'roman');
            } elseif ($j === 'usul') {
                $r = [];
                foreach (['dicadang' => 'Dicadangkan oleh', 'disokong' => 'Disokong oleh', 'keputusan' => 'Keputusan'] as $k => $l) {
                    if (trim((string)($b[$k] ?? '')) !== '') $r[] = [Docx::sel($l, true), Docx::sel(':'), Docx::sel((string)$b[$k], $k === 'keputusan')];
                }
                if ($r) {
                    $d->tambah(Docx::jadual($r, [108, 14, LEBAR_TEKS_PT - 122]));
                    $d->tambah(Docx::perenggan('', ['selepas' => 6, 'garis' => 240]));
                }
            } elseif ($j === 'tindakan' && ($pihak = pihak_tindakan($b['isi'] ?? ''))) {
                $d->tambah(Docx::perenggan(Docx::larian('**Tindakan:** ' . implode(', ', $pihak)), ['jajar' => 'right']));
            }
        }
    }

    $d->tambah(Docx::perenggan(Docx::larian($penutup)));
    $d->tambah(Docx::perenggan(Docx::larian('Sekian, terima kasih.'), ['ikut' => true]));

    // Tandatangan dua lajur (tanpa gambar tandatangan)
    $lajur = function (string $label, string $nama, string $jaw, string $noA) use ($sing) {
        $x = Docx::perenggan(Docx::larian($label), ['jajar' => 'left', 'selepas' => 42, 'ikut' => true]);
        $x .= Docx::perenggan('', ['jajar' => 'left', 'selepas' => 4, 'kanan' => 207.5 - 190, 'sempadan_bawah' => ['dotted', 1], 'ikut' => true, 'garis' => 40]);
        $x .= Docx::perenggan(Docx::larian($nama, true) . '<w:r><w:br/></w:r>' . Docx::larian('(' . $jaw . $sing . ')' . ($noA !== '' ? "\n(" . $noA . ')' : '')),
            ['jajar' => 'left', 'selepas' => 0]);
        return $x;
    };
    $d->tambah(Docx::perenggan('', ['selepas' => 4, 'garis' => 240, 'ikut' => true]));
    $d->tambah(Docx::jadual([[
        $lajur('Disediakan oleh,', (string)($m['sedia_nama'] ?? ''), (string)($m['sedia_jawatan'] ?? ''), (string)($m['sedia_no'] ?? '')),
        '',
        $lajur('Disahkan oleh,', (string)($m['sah_nama'] ?? ''), (string)($m['sah_jawatan'] ?? ''), (string)($m['sah_no'] ?? '')),
    ]], [207.5, 36, 207.5]));
    return $d;
}
