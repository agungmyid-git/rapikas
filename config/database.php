<?php

use Illuminate\Support\Str;
use Pdo\Mysql;

/*
|--------------------------------------------------------------------------
| Koneksi basis data RapiKas
|--------------------------------------------------------------------------
|
| RapiKas memisahkan data tiap UMKM ke basis data sendiri-sendiri. Karena itu
| ada dua koneksi yang berbeda peran:
|
|   pusat   Daftar usaha, akun pengguna, dan langganan. Satu untuk semua.
|           Namanya tetap, ditentukan di berkas .env.
|
|   tenant  Pembukuan satu UMKM. Nama basis datanya kosong di sini karena
|           baru diisi saat berjalan oleh App\Tenancy\PengelolaUsaha, sesuai
|           usaha yang sedang dibuka pengguna.
|
| Jangan menaruh nama basis data usaha di berkas ini. Kalau "database" pada
| koneksi tenant terisi nilai tetap, seluruh UMKM akan menulis ke tempat yang
| sama dan pembukuan mereka bercampur.
|
*/

$mysql = [
    'driver' => 'mysql',
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => env('DB_PORT', '3306'),
    'username' => env('DB_USERNAME', 'root'),
    'password' => env('DB_PASSWORD', ''),
    'unix_socket' => env('DB_SOCKET', ''),
    'charset' => env('DB_CHARSET', 'utf8mb4'),
    'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
    'prefix' => '',
    'prefix_indexes' => true,
    'strict' => true,
    'engine' => 'InnoDB',
    'options' => extension_loaded('pdo_mysql') ? array_filter([
        Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
    ]) : [],
];

return [

    'default' => env('DB_CONNECTION', 'pusat'),

    'connections' => [

        // Basis data pusat: daftar usaha, pengguna, langganan.
        'pusat' => array_merge($mysql, [
            'database' => env('DB_DATABASE', 'rapikas_pusat'),
        ]),

        // Basis data satu UMKM. Diisi saat berjalan, sengaja kosong di sini.
        'tenant' => array_merge($mysql, [
            'database' => null,
        ]),

    ],

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug(env('APP_NAME', 'rapikas'), '_').'_database_'),
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
        ],

    ],

];
