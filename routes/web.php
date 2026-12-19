<?php

use App\Http\Controllers\AkunController;
use App\Http\Controllers\AkunKasController;
use App\Http\Controllers\AsetController;
use App\Http\Controllers\Auth\GoogleMasukController;
use App\Http\Controllers\Auth\MasukController;
use App\Http\Controllers\BarangController;
use App\Http\Controllers\CalkController;
use App\Http\Controllers\DasborController;
use App\Http\Controllers\JurnalController;
use App\Http\Controllers\KasController;
use App\Http\Controllers\KontakController;
use App\Http\Controllers\LampiranController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\PajakController;
use App\Http\Controllers\PembayaranController;
use App\Http\Controllers\PembelianController;
use App\Http\Controllers\PengaturanController;
use App\Http\Controllers\PenggunaController;
use App\Http\Controllers\PenjualanController;
use App\Http\Controllers\PeriodeController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\RekonsiliasiController;
use App\Http\Controllers\ReturController;
use App\Http\Controllers\SaldoAwalController;
use App\Http\Controllers\UsahaController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rute RapiKas
|--------------------------------------------------------------------------
| Tiga lapis:
|
|   tamu      masuk dan daftar
|   auth      memilih usaha — belum ada pembukuan yang terbuka di sini
|   usaha     seluruh pembukuan; koneksi basis data usaha sudah terpasang
|
| Middleware "usaha" yang membuka basis data UMKM yang bersangkutan, dan
| "boleh-tulis" yang menahan penulisan pada usaha yang ditangguhkan.
*/

Route::middleware('guest')->group(function () {
    Route::get('/masuk', [MasukController::class, 'tampil'])->name('login');
    Route::post('/masuk', [MasukController::class, 'proses'])->middleware('throttle:masuk');
    Route::post('/masuk/google', [GoogleMasukController::class, 'arahkan'])->name('masuk.google')->middleware('throttle:20,1');

    Route::get('/daftar', [UsahaController::class, 'formDaftar'])->name('daftar');
    Route::post('/daftar', [UsahaController::class, 'daftar'])->middleware('throttle:daftar');
});

// Halaman muka. Pengguna yang sudah masuk langsung ke daftar usahanya.
// Pemasangan mandiri tidak memakai halaman promosi layanan resmi: tamu
// langsung diarahkan ke halaman masuk.
Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('usaha.pilih');
    }

    return config('rapikas.layanan_resmi') ? view('beranda') : redirect()->route('login');
})->name('beranda');

// Kebijakan Privasi dan Ketentuan Layanan — terbuka untuk siapa pun.
Route::view('/privasi', 'legal.privasi')->name('privasi');
Route::view('/ketentuan', 'legal.ketentuan')->name('ketentuan');

Route::post('/keluar', [MasukController::class, 'keluar'])->name('keluar')->middleware('auth');

// Kembali dari Google — melayani masuk (tamu) maupun menautkan (sudah masuk),
// sehingga sengaja di luar grup guest/auth. Tujuannya dibaca dari sesi.
Route::get('/masuk/google/kembali', [GoogleMasukController::class, 'kembali'])
    ->name('masuk.google.kembali')->middleware('throttle:20,1');

// ------------------------------------------------- Sesudah masuk, sebelum usaha
Route::middleware('auth')->group(function () {
    Route::get('/usaha', [UsahaController::class, 'pilih'])->name('usaha.pilih');
    Route::post('/usaha/{usaha:slug}/buka', [UsahaController::class, 'buka'])->name('usaha.buka');
    Route::get('/usaha/baru', [UsahaController::class, 'formTambah'])->name('usaha.baru');
    Route::post('/usaha/baru', [UsahaController::class, 'tambah']);

    // Menyalakan kembali pembukuan yang ditutup. Di luar grup "usaha" karena
    // usaha nonaktif memang tidak bisa dibuka — kewenangannya diperiksa di
    // dalam aksinya sendiri.
    Route::post('/usaha/{usaha:slug}/aktifkan', [UsahaController::class, 'aktifkan'])->name('usaha.aktifkan');
});

// ------------------------------------------------------- Di dalam sebuah usaha
Route::middleware(['auth', 'usaha', 'boleh-tulis'])->group(function () {

    Route::get('/dasbor', DasborController::class)->name('dasbor');

    // Profil akun ada di dalam grup usaha bukan karena datanya milik usaha —
    // ia tinggal di basis data pusat — melainkan karena halamannya memakai tata
    // letak bermenu, dan menu itu hanya berarti bila ada usaha yang terbuka.
    Route::get('/profil', [ProfilController::class, 'edit'])->name('profil.edit');
    Route::put('/profil', [ProfilController::class, 'perbarui'])->name('profil.perbarui');
    Route::post('/profil/google', [GoogleMasukController::class, 'tautkan'])->name('profil.google.tautkan')->middleware('throttle:10,1');
    Route::delete('/profil/google', [GoogleMasukController::class, 'putuskan'])->name('profil.google.putuskan');

    // ------------------------------------------------------------- Laporan
    Route::prefix('laporan')->name('laporan.')->controller(LaporanController::class)->group(function () {
        Route::get('/posisi-keuangan', 'posisi')->name('posisi');
        Route::get('/laba-rugi', 'labaRugi')->name('laba-rugi');
        Route::get('/catatan', 'calk')->name('calk');
        Route::get('/arus-kas', 'arusKas')->name('arus-kas');
        Route::get('/piutang-utang', 'umur')->name('umur');
        Route::get('/laba-barang', 'labaBarang')->name('laba-barang');
        Route::get('/neraca-saldo', 'neracaSaldo')->name('neraca-saldo');
        Route::get('/buku-besar', 'bukuBesar')->name('buku-besar');
    });

    // --------------------------------------------------------- Kas dan bank
    Route::controller(KasController::class)->prefix('kas')->name('kas.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/baru/{jenis}', 'form')->name('form')->whereIn('jenis', ['masuk', 'keluar', 'transfer']);
        Route::get('/{transaksi}', 'show')->name('show');
        Route::get('/{transaksi}/ubah', 'ubah')->name('ubah');

        Route::middleware('peran:admin,akuntan,kasir')->group(function () {
            Route::post('/', 'simpan')->name('simpan');
            Route::put('/{transaksi}', 'perbarui')->name('perbarui');
            Route::post('/{transaksi}/posting', 'posting')->name('posting');
            Route::delete('/{transaksi}', 'hapus')->name('hapus');
        });

        Route::post('/{transaksi}/batal', 'batal')->name('batal')->middleware('peran:admin,akuntan');
    });

    // ------------------------------------------------- Penjualan dan pembelian
    foreach ([
        'penjualan' => PenjualanController::class,
        'pembelian' => PembelianController::class,
    ] as $awalan => $kelas) {
        Route::controller($kelas)->prefix($awalan)->name($awalan.'.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/baru', 'form')->name('form');
            Route::get('/{dokumen}', 'show')->name('show');
            Route::get('/{dokumen}/ubah', 'ubah')->name('ubah');
            Route::get('/{dokumen}/cetak', 'cetak')->name('cetak');

            Route::middleware('peran:admin,akuntan,kasir')->group(function () {
                Route::post('/', 'simpan')->name('simpan');
                Route::put('/{dokumen}', 'perbarui')->name('perbarui');
                Route::post('/{dokumen}/posting', 'posting')->name('posting');
                Route::delete('/{dokumen}', 'hapus')->name('hapus');
            });

            Route::post('/{dokumen}/batal', 'batal')->name('batal')->middleware('peran:admin,akuntan');
        });
    }

    // -------------------------------------------------------------- Lampiran
    // Berkasnya dilayani lewat controller, bukan alamat langsung: isinya urusan
    // dagang orang dan tidak boleh bisa diambil siapa pun yang menebak alamatnya.
    Route::controller(LampiranController::class)->prefix('lampiran')->name('lampiran.')->group(function () {
        Route::get('/{lampiran}', 'tampil')->name('tampil');

        Route::middleware('peran:admin,akuntan,kasir')->group(function () {
            Route::post('/', 'unggah')->name('unggah');
            Route::delete('/{lampiran}', 'hapus')->name('hapus');
        });
    });

    // ----------------------------------------------------------------- Retur
    // Retur selalu dimulai dari dokumen asalnya; tanpa itu harga pokok barang
    // yang kembali tidak diketahui dan tidak ada batas berapa yang boleh kembali.
    Route::controller(ReturController::class)->group(function () {
        Route::get('/retur', 'index')->name('retur.index');

        Route::get('/penjualan/{dokumen}/retur', 'formPenjualan')->name('retur.jual.form');
        Route::get('/retur/penjualan/{retur}', 'showPenjualan')->name('retur.jual.show');
        Route::get('/pembelian/{dokumen}/retur', 'formPembelian')->name('retur.beli.form');
        Route::get('/retur/pembelian/{retur}', 'showPembelian')->name('retur.beli.show');

        Route::middleware('peran:admin,akuntan,kasir')->group(function () {
            Route::post('/penjualan/{dokumen}/retur', 'simpanPenjualan')->name('retur.jual.simpan');
            Route::post('/pembelian/{dokumen}/retur', 'simpanPembelian')->name('retur.beli.simpan');
        });

        Route::middleware('peran:admin,akuntan')->group(function () {
            Route::post('/retur/penjualan/{retur}/batal', 'batalPenjualan')->name('retur.jual.batal');
            Route::post('/retur/pembelian/{retur}/batal', 'batalPembelian')->name('retur.beli.batal');
        });
    });

    // ------------------------------------------------------------ Pembayaran
    Route::controller(PembayaranController::class)->prefix('pembayaran')->name('pembayaran.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/baru/{arah}', 'form')->name('form')->whereIn('arah', ['masuk', 'keluar']);
        Route::get('/{pembayaran}', 'show')->name('show');

        Route::middleware('peran:admin,akuntan,kasir')->group(function () {
            Route::post('/', 'simpan')->name('simpan');
            Route::post('/cepat/{jenis}/{id}', 'cepat')->name('cepat')->whereIn('jenis', ['penjualan', 'pembelian']);
        });

        Route::post('/{pembayaran}/batal', 'batal')->name('batal')->middleware('peran:admin,akuntan');
    });

    // ----------------------------------------------------------- Data induk
    Route::resource('kontak', KontakController::class)->except('show')
        ->parameters(['kontak' => 'kontak'])
        ->names('kontak')
        ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'peran:admin,akuntan,kasir');

    Route::resource('barang', BarangController::class)
        ->names('barang')
        ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'peran:admin,akuntan,kasir');

    Route::post('barang/{barang}/sesuaikan', [BarangController::class, 'sesuaikan'])
        ->name('barang.sesuaikan')->middleware('peran:admin,akuntan');

    Route::resource('akun', AkunController::class)->except('show')
        ->names('akun')
        ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'peran:admin,akuntan');

    Route::resource('akun-kas', AkunKasController::class)->except('show')
        ->parameters(['akun-kas' => 'akunKas'])
        ->names('akun-kas')
        ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'peran:admin');

    // ----------------------------------------------------------- Aset tetap
    Route::controller(AsetController::class)->prefix('aset')->name('aset.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/baru', 'form')->name('form');
        Route::get('/{aset}', 'show')->name('show');

        Route::middleware('peran:admin,akuntan')->group(function () {
            Route::post('/', 'simpan')->name('simpan');
            Route::post('/{aset}/lepas', 'lepas')->name('lepas');
            Route::post('/susutkan', 'susutkan')->name('susutkan');
        });
    });

    // --------------------------------------------------------------- Jurnal
    Route::middleware('peran:admin,akuntan')->group(function () {
        Route::controller(JurnalController::class)->prefix('jurnal')->name('jurnal.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/baru', 'form')->name('form');
            Route::get('/{jurnal}', 'show')->name('show');
            Route::get('/{jurnal}/ubah', 'ubah')->name('ubah');
            Route::post('/', 'simpan')->name('simpan');
            Route::put('/{jurnal}', 'perbarui')->name('perbarui');
            Route::post('/{jurnal}/posting', 'posting')->name('posting');
            Route::post('/{jurnal}/batal', 'batal')->name('batal');
            Route::delete('/{jurnal}', 'hapus')->name('hapus');
        });

        Route::controller(PajakController::class)->prefix('pajak')->name('pajak.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/hitung', 'hitung')->name('hitung');
            Route::post('/{pajak}/jurnalkan', 'jurnalkan')->name('jurnalkan');
            Route::post('/{pajak}/setor', 'setor')->name('setor');
        });

        Route::controller(PeriodeController::class)->prefix('periode')->name('periode.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/{periode}/tutup', 'tutup')->name('tutup');
            Route::post('/{periode}/buka', 'buka')->name('buka');
            Route::post('/tahun-buku', 'tambahTahun')->name('tahun-buku');
        });

        Route::get('/jejak', [LogController::class, 'index'])->name('log.index');

        // Rekonsiliasi bank. Pekerjaan bulanan yang membuktikan saldo di
        // pembukuan benar-benar sama dengan saldo di bank.
        Route::controller(RekonsiliasiController::class)->prefix('rekonsiliasi')->name('rekonsiliasi.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'mulai')->name('mulai');
            Route::get('/{rekonsiliasi}', 'kerja')->name('kerja');
            Route::put('/{rekonsiliasi}', 'simpan')->name('simpan');
            Route::post('/{rekonsiliasi}/buka', 'bukaKembali')->name('buka');
            Route::delete('/{rekonsiliasi}', 'hapus')->name('hapus');
        });

        // Menyunting bagian bertulisan CALK. Rincian angkanya tidak disunting
        // dari mana pun — ia dihitung dari buku besar tiap kali dibuka.
        Route::get('/laporan/catatan/sunting', [CalkController::class, 'sunting'])->name('calk.sunting');
        Route::put('/laporan/catatan/sunting', [CalkController::class, 'simpan'])->name('calk.simpan');
    });

    // ----------------------------------------------------------- Pengaturan
    Route::middleware('peran:admin')->group(function () {
        Route::get('/pengaturan/usaha', [PengaturanController::class, 'usaha'])->name('pengaturan.usaha');
        Route::put('/pengaturan/usaha', [PengaturanController::class, 'simpanUsaha'])->name('pengaturan.usaha.simpan');

        // Menutup pembukuan hanya hak pemilik. Admin boleh mengurus segalanya
        // di dalam usaha, tetapi tidak mencabut jalan masuk seluruh orang.
        Route::post('/pengaturan/usaha/tutup', [UsahaController::class, 'nonaktifkan'])
            ->middleware('peran:pemilik')->name('usaha.nonaktifkan');

        // Seluruh data pembukuan dalam satu ZIP — hak pemilik usaha.
        Route::get('/pengaturan/unduh-data', [\App\Http\Controllers\UnduhDataController::class, 'tampil'])
            ->middleware('peran:pemilik')->name('unduh-data.tampil');
        Route::post('/pengaturan/unduh-data', [\App\Http\Controllers\UnduhDataController::class, 'unduh'])
            ->middleware(['peran:pemilik', 'throttle:5,10'])->name('unduh-data.unduh');

        // Salinan otomatis ke Google Drive pemilik — hak pemilik usaha.
        Route::controller(\App\Http\Controllers\SalinanDriveController::class)
            ->prefix('pengaturan/salinan-drive')->name('salinan-drive.')->middleware('peran:pemilik')
            ->group(function () {
                Route::get('/', 'tampil')->name('tampil');
                Route::post('/hubungkan', 'hubungkan')->name('hubungkan');
                Route::get('/kembali', 'kembali')->name('kembali');
                Route::put('/', 'simpan')->name('simpan');
                Route::post('/kirim', 'kirimSekarang')->middleware('throttle:3,10')->name('kirim');
                Route::delete('/', 'putuskan')->name('putuskan');
            });
        Route::get('/pengaturan/akun', [PengaturanController::class, 'akun'])->name('pengaturan.akun');
        Route::put('/pengaturan/akun', [PengaturanController::class, 'simpanAkun'])->name('pengaturan.akun.simpan');

        Route::get('/pengaturan/saldo-awal', [SaldoAwalController::class, 'form'])->name('saldo-awal.form');
        Route::post('/pengaturan/saldo-awal', [SaldoAwalController::class, 'simpan'])->name('saldo-awal.simpan');

        Route::controller(PenggunaController::class)->prefix('pengguna')->name('pengguna.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'undang')->name('undang');
            Route::put('/{user}', 'perbarui')->name('perbarui');
            Route::delete('/{user}', 'cabut')->name('cabut');
        });
    });
});
