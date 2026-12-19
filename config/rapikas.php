<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Basis data tiap usaha
    |--------------------------------------------------------------------------
    | Awalan nama basis data yang dibuat untuk tiap UMKM. Jangan diubah setelah
    | ada usaha yang terdaftar — basis data yang sudah jadi tidak ikut berganti
    | nama, sedangkan pencarian nama baru akan memakai awalan yang lain.
    */
    'awalan_db' => env('RAPIKAS_AWALAN_DB', 'rapikas_u_'),

    /*
    |--------------------------------------------------------------------------
    | Layanan resmi atau pemasangan mandiri
    |--------------------------------------------------------------------------
    | true hanya untuk layanan yang dikelola agung.my.id (rapikas.web.id).
    | Kebijakan Privasi dan Ketentuan Layanan versi resmi memuat janji khusus
    | layanan itu — lokasi server, cadangan terenkripsi, kontak pengelola —
    | yang keliru bila ditampilkan di instalasi milik orang lain. Pemasangan
    | mandiri (bawaan: false) menampilkan pernyataan umum sebagai gantinya.
    */
    'layanan_resmi' => (bool) env('RAPIKAS_LAYANAN_RESMI', false),

    /*
    | Pendaftaran usaha baru lewat /daftar. Pemasangan pribadi biasanya
    | mematikannya setelah usahanya sendiri terdaftar.
    */
    'pendaftaran_terbuka' => (bool) env('RAPIKAS_PENDAFTARAN_TERBUKA', true),

    /*
    | Pemasangan mandiri: cadangan harian otomatis ke /app/backup-offsite
    | (petakan ke folder di komputer Anda). Layanan resmi mencadangkan lewat
    | timer di server, sehingga ini dimatikan di sana.
    */
    'cadangan_harian' => (bool) env('RAPIKAS_CADANGAN_HARIAN', false),

    /*
    |--------------------------------------------------------------------------
    | Peran di dalam sebuah usaha
    |--------------------------------------------------------------------------
    | Urutannya berarti: yang di atas mencakup wewenang yang di bawah.
    */
    'peran' => [
        'pemilik' => 'Pemilik — akses penuh, termasuk menutup usaha',
        'admin' => 'Admin — akses penuh atas pembukuan dan pengguna',
        'akuntan' => 'Akuntan — memasukkan dan memposting transaksi',
        'kasir' => 'Kasir — transaksi harian kas, penjualan, pembelian',
        'pelihat' => 'Pelihat — hanya membaca laporan',
    ],

    /*
    |--------------------------------------------------------------------------
    | Standar akuntansi
    |--------------------------------------------------------------------------
    | RapiKas menyusun laporan menurut SAK EMKM: basis akrual sederhana dengan
    | tiga laporan wajib (Laporan Posisi Keuangan, Laporan Laba Rugi, dan
    | Catatan atas Laporan Keuangan).
    */
    'standar' => 'SAK EMKM',

    /*
    |--------------------------------------------------------------------------
    | Menu samping
    |--------------------------------------------------------------------------
    | Urutannya mengikuti kebiasaan kerja UMKM, bukan urutan siklus akuntansi:
    | yang dipakai tiap hari di atas, yang dipakai tiap bulan di tengah, yang
    | jarang disentuh di bawah. Kunci "peran" membatasi siapa yang melihatnya;
    | kosong berarti semua peran.
    */
    'menu' => [
        [
            'judul' => 'Sehari-hari',
            'item' => [
                ['label' => 'Dasbor', 'rute' => 'dasbor', 'ikon' => 'rumah'],
                ['label' => 'Kas & Bank', 'rute' => 'kas.index', 'aktif' => 'kas.*', 'ikon' => 'dompet'],
                ['label' => 'Penjualan', 'rute' => 'penjualan.index', 'aktif' => 'penjualan.*', 'ikon' => 'keranjang'],
                ['label' => 'Pembelian', 'rute' => 'pembelian.index', 'aktif' => 'pembelian.*', 'ikon' => 'kotak'],
                ['label' => 'Pembayaran', 'rute' => 'pembayaran.index', 'aktif' => 'pembayaran.*', 'ikon' => 'uang'],
                ['label' => 'Retur', 'rute' => 'retur.index', 'aktif' => 'retur.*', 'ikon' => 'kembali'],
            ],
        ],
        [
            'judul' => 'Laporan',
            'item' => [
                ['label' => 'Posisi Keuangan', 'rute' => 'laporan.posisi', 'ikon' => 'neraca'],
                ['label' => 'Laba Rugi', 'rute' => 'laporan.laba-rugi', 'ikon' => 'grafik'],
                ['label' => 'Catatan (CALK)', 'rute' => 'laporan.calk', 'ikon' => 'buku'],
                ['label' => 'Arus Kas', 'rute' => 'laporan.arus-kas', 'ikon' => 'arus'],
                ['label' => 'Piutang & Utang', 'rute' => 'laporan.umur', 'ikon' => 'jam'],
                ['label' => 'Laba per Barang', 'rute' => 'laporan.laba-barang', 'ikon' => 'label'],
                ['label' => 'Neraca Saldo', 'rute' => 'laporan.neraca-saldo', 'ikon' => 'daftar'],
                ['label' => 'Buku Besar', 'rute' => 'laporan.buku-besar', 'ikon' => 'buku'],
            ],
        ],
        [
            'judul' => 'Data',
            'item' => [
                ['label' => 'Pelanggan & Pemasok', 'rute' => 'kontak.index', 'aktif' => 'kontak.*', 'ikon' => 'orang'],
                ['label' => 'Barang & Jasa', 'rute' => 'barang.index', 'aktif' => 'barang.*', 'ikon' => 'label'],
                ['label' => 'Aset Tetap', 'rute' => 'aset.index', 'aktif' => 'aset.*', 'ikon' => 'gedung'],
                ['label' => 'Bagan Akun', 'rute' => 'akun.index', 'aktif' => 'akun.*', 'ikon' => 'daftar'],
                ['label' => 'Tempat Uang', 'rute' => 'akun-kas.index', 'aktif' => 'akun-kas.*', 'ikon' => 'dompet'],
            ],
        ],
        [
            'judul' => 'Tiap Bulan',
            'item' => [
                ['label' => 'Jurnal', 'rute' => 'jurnal.index', 'aktif' => 'jurnal.*', 'ikon' => 'buku', 'peran' => ['admin', 'akuntan']],
                ['label' => 'Rekonsiliasi Bank', 'rute' => 'rekonsiliasi.index', 'aktif' => 'rekonsiliasi.*', 'ikon' => 'neraca', 'peran' => ['admin', 'akuntan']],
                ['label' => 'Pajak UMKM', 'rute' => 'pajak.index', 'aktif' => 'pajak.*', 'ikon' => 'meterai', 'peran' => ['admin', 'akuntan']],
                ['label' => 'Tutup Periode', 'rute' => 'periode.index', 'aktif' => 'periode.*', 'ikon' => 'gembok', 'peran' => ['admin', 'akuntan']],
            ],
        ],
        [
            'judul' => 'Pengaturan',
            'item' => [
                ['label' => 'Profil Usaha', 'rute' => 'pengaturan.usaha', 'ikon' => 'toko', 'peran' => ['admin']],
                ['label' => 'Saldo Awal', 'rute' => 'saldo-awal.form', 'ikon' => 'neraca', 'peran' => ['admin']],
                ['label' => 'Akun Bawaan', 'rute' => 'pengaturan.akun', 'ikon' => 'gir', 'peran' => ['admin']],
                ['label' => 'Pengguna', 'rute' => 'pengguna.index', 'aktif' => 'pengguna.*', 'ikon' => 'orang', 'peran' => ['admin']],
                ['label' => 'Jejak Aktivitas', 'rute' => 'log.index', 'ikon' => 'jam', 'peran' => ['admin', 'akuntan']],
                ['label' => 'Unduh Semua Data', 'rute' => 'unduh-data.tampil', 'ikon' => 'unduh', 'peran' => ['pemilik']],
                ['label' => 'Salinan ke Drive', 'rute' => 'salinan-drive.tampil', 'aktif' => 'salinan-drive.*', 'ikon' => 'arus', 'peran' => ['pemilik']],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Perpajakan UMKM
    |--------------------------------------------------------------------------
    | Angka bawaan menurut PP 55/2022 dan UU 7/2021. Tiap usaha bisa memakai
    | angka sendiri lewat kolom pada tabel usaha.
    */
    'pajak' => [
        'tarif_pph_final' => 0.5,          // PP 55/2022 Pasal 57
        'batas_omzet_bebas' => 500_000_000, // Pasal 60 ayat (2), orang pribadi
        'batas_pkp' => 4_800_000_000,       // PMK 197/2013: wajib dikukuhkan PKP
        'tarif_ppn' => 11.0,
    ],

];
