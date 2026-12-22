<?php
// ==============================================================
//  SASERCO - fail rahsia LOCALHOST (XAMPP) untuk DEMO. DATA DUMMY SAHAJA.
//  Kunci di bawah ialah kunci BAHARU khas localhost - BUKAN kunci production.
//  (Fail rahsia production yang asal telah diganti; simpanan anda di tempat selamat kekal sah untuk server.)
// ==============================================================
return [
    'db_host' => '127.0.0.1',
    'db_name' => 'zz_saserco',
    'db_user' => 'root',
    'db_pass' => '',
    'kunci' => '__B64__',
    'kunci_indeks' => '__B64__',
    // --- Cloudflare dimatikan di komputer sendiri ---
    'turnstile_site' => '',
    'turnstile_rahsia' => '',
    'hanya_cloudflare' => false,
    'cloudflare_tanda' => '',
];
