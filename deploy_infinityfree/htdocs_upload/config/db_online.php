<?php
/**
 * Konfigurasi Database InfinityFree (ISI 4 DATA DARI VPANEL -> MySQL Databases).
 *
 * Contoh data di InfinityFree vPanel -> "MySQL Databases":
 *   - MySQL Hostname : sql305.infinityfree.com   (bukan localhost!)
 *   - MySQL DB Name  : if0_38491022_aircargo
 *   - MySQL Username : if0_38491022
 *   - MySQL Password : Password akun InfinityFree Anda (klik Show/Hide di vPanel)
 */
return [
    'enabled'    => true,
    'host'       => 'ISI_MYSQL_HOSTNAME_DARI_INFINITYFREE',
    'port'       => 3306,
    'dbname'     => 'if0_XXXXXXXX_aircargo',
    'username'   => 'if0_XXXXXXXX',
    'password'   => 'ISI_PASSWORD_VPANEL',
    'updated_at' => '2026-12-05',
];

