<?php
/**
 * Konfigurasi Database untuk Hosting Online (InfinityFree / cPanel / VPS).
 *
 * Cara pakai di InfinityFree:
 *   1. Salin file ini menjadi: config/db_online.php
 *   2. Ubah 'enabled' => true
 *   3. Isi host, dbname, username, password sesuai halaman "MySQL Databases" di InfinityFree vPanel.
 */
return [
    'enabled'  => false,
    'host'     => 'ISI_MYSQL_HOSTNAME_DARI_INFINITYFREE', // contoh: sql305.infinityfree.com
    'port'     => 3306,
    'dbname'   => 'if0_XXXXXXXX_aircargo',                // contoh: if0_38491022_aircargo
    'username' => 'if0_XXXXXXXX',                         // contoh: if0_38491022
    'password' => 'ISI_PASSWORD_VPANEL',                  // password akun InfinityFree / MySQL Anda
    'updated_at' => '2026-12-05',
];
