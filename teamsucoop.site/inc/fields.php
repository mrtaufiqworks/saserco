<?php
// ================================================================
//  Definisi medan & alias header Excel.
//  Untuk tambah nama kolum lain yang patut dikenal pasti,
//  tambah sahaja alias (huruf kecil, tanpa simbol) dalam senarai.
//  "payment date#1" = kolum "Payment Date" yang pertama, "#2" = yang kedua.
//
//  jenis: teks | tarikh | wang | ic | telefon | tahun
// ================================================================

const MEDAN_AHLI = [
    'no_anggota'          => ['No Anggota', 'teks', ['no anggota', 'no ahli', 'nombor anggota', 'nombor ahli', 'no keahlian', 'member no']],
    'nama'                => ['Nama Penuh', 'teks', ['nama penuh mengikut kp', 'nama penuh mengikut ic', 'nama penuh', 'nama', 'nama ahli', 'nama anggota']],
    'perujuk'             => ['Perujuk', 'teks', ['perujuk', 'dirujuk oleh', 'pencadang']],
    'alamat'              => ['Alamat Surat Menyurat', 'teks', ['alamat surat menyurat', 'alamat', 'alamat rumah']],
    'tahun_spm'           => ['Tahun SPM', 'tahun', ['tahun spm', 'spm']],
    'batch'               => ['Nama/Nombor Batch', 'teks', ['nama nombor batch', 'batch', 'nama batch', 'nombor batch', 'no batch']],
    'emel'                => ['Alamat Emel', 'teks', ['alamat emel', 'emel', 'email', 'e mel', 'alamat email']],
    'telefon'             => ['No Telefon', 'telefon', ['no telefon', 'nombor telefon', 'telefon', 'no tel', 'no hp', 'no telefon bimbit']],
    'no_kp'               => ['No Kad Pengenalan', 'ic', ['no kad pengenalan', 'nombor kad pengenalan', 'no kp', 'kad pengenalan', 'no ic', 'no mykad']],
    'jantina'             => ['Jantina', 'teks', ['jantina']],
    'negeri_lahir'        => ['Negeri Kelahiran', 'teks', ['negeri kelahiran', 'negeri lahir', 'tempat lahir']],
    'warganegara'         => ['Kewarganegaraan', 'teks', ['kewarganegaraan', 'warganegara']],
    'nama_bank'           => ['Nama Bank', 'teks', ['nama bank', 'bank']],
    'no_akaun_bank'       => ['Nombor Akaun Bank', 'teks', ['nombor akaun bank', 'no akaun bank', 'no akaun', 'nombor akaun']],
    'waris_nama'          => ['Nama Waris', 'teks', ['nama waris', 'waris']],
    'waris_kp'            => ['No KP Waris', 'ic', ['no kad pengenalan waris', 'no kp waris', 'kad pengenalan waris', 'no ic waris']],
    'waris_telefon'       => ['No Telefon Waris', 'telefon', ['no telefon waris', 'telefon waris', 'no tel waris']],
    'waris_hubungan'      => ['Hubungan Waris', 'teks', ['hubungan', 'hubungan waris', 'hubungan dengan waris']],
    'tarikh_daftar'       => ['Tarikh Daftar', 'tarikh', ['registration date', 'tarikh daftar', 'tarikh pendaftaran', 'timestamp']],
    'tarikh_lulus'        => ['Tarikh Lulus', 'tarikh', ['approved date', 'tarikh lulus', 'tarikh diluluskan', 'tarikh kelulusan']],
    'jumlah_bayaran'      => ['Jumlah Bayaran', 'wang', ['payment amount', 'jumlah bayaran', 'amaun bayaran']],
    'tarikh_bayaran'      => ['Tarikh Bayaran', 'tarikh', ['payment date#1', 'tarikh bayaran']],
    'yuran_pendaftaran'   => ['Yuran Pendaftaran', 'wang', ['yuran pendaftaran', 'yuran masuk']],
    'syer_asal'           => ['Syer Asal', 'wang', ['syer asal']],
    'tarikh_bayaran_syer' => ['Tarikh Bayaran Syer', 'tarikh', ['payment date#2', 'tarikh bayaran syer']],
    'syer_tambahan'       => ['Syer Tambahan', 'wang', ['syer tambahan']],
    'status'              => ['Status Keahlian', 'teks', ['status', 'status keahlian', 'status ahli']],
];

// Medan yang berulang setiap tahun (tahun dikesan automatik dari header)
const MEDAN_TAHUNAN = [
    'syer_1jan'            => 'Jumlah Syer 1 Jan',
    'syer_30jun'           => 'Jumlah Syer 30 Jun',
    'syer_31dis'           => 'Jumlah Syer 31 Dis',
    'dividen'              => 'Dividen',
    'honorarium'           => 'Honorarium ALK',
    'simpanan_31dis'       => 'Akaun Simpanan 31 Dis',
    'jumlah_syer_simpanan' => 'Total Syer & Simpanan',
];
