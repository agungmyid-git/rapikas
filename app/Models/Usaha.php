<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * Satu UMKM yang terdaftar di portal.
 *
 * Model ini tinggal di basis data pusat dan tidak pernah memuat angka
 * pembukuan. Untuk membaca pembukuannya, usaha harus dibuka lebih dulu lewat
 * PengelolaUsaha supaya koneksi "tenant" menunjuk ke basis datanya.
 */
class Usaha extends Model
{
    protected $connection = 'pusat';

    protected $table = 'usaha';

    protected $guarded = ['id'];

    /**
     * Alamat logo usaha, atau null bila belum ada.
     *
     * Dibaca dari larik atributnya, bukan lewat $this->logo. Method ini
     * dipanggil kop laporan pada tiap pencetakan, sedangkan mode ketat
     * Eloquent melempar bila atributnya tidak ikut terambil — satu kueri yang
     * memilih sebagian kolom akan mematahkan seluruh laporan demi sebuah
     * gambar kecil.
     *
     * Berkasnya juga diperiksa keberadaannya. Cadangan basis data dan berkas
     * unggahan dipulihkan terpisah, sehingga kolom yang menunjuk berkas yang
     * sudah tidak ada adalah keadaan yang wajar terjadi; laporan tanpa logo
     * masih sah, laporan dengan gambar rusak tidak enak dilihat siapa pun.
     */
    public function logoUrl(): ?string
    {
        $logo = $this->getAttributes()['logo'] ?? null;

        if (! $logo) {
            return null;
        }

        $disk = Storage::disk('public');

        return $disk->exists($logo) ? $disk->url($logo) : null;
    }

    public const AKTIF = 'aktif';

    public const DITANGGUHKAN = 'ditangguhkan';

    public const NONAKTIF = 'nonaktif';

    /** Jenis usaha menentukan modul mana yang ditawarkan. */
    public const JENIS = [
        'dagang' => 'Perdagangan (jual beli barang)',
        'jasa' => 'Jasa',
        'manufaktur' => 'Produksi / manufaktur',
        'campuran' => 'Campuran barang dan jasa',
    ];

    /**
     * Bentuk badan usaha. Menentukan hak atas pembebasan PPh Final Rp500 juta
     * setahun menurut PP 55/2022 Pasal 60 ayat (2) — lihat PajakService.
     */
    public const BENTUK_BADAN = [
        'orang_pribadi' => 'Perseorangan / orang pribadi',
        'cv' => 'CV (Commanditaire Vennootschap)',
        'firma' => 'Firma',
        'pt' => 'PT (Perseroan Terbatas)',
        'koperasi' => 'Koperasi',
    ];

    public const SKALA = [
        'mikro' => 'Mikro (omzet sampai Rp2 miliar)',
        'kecil' => 'Kecil (omzet Rp2–15 miliar)',
        'menengah' => 'Menengah (omzet Rp15–50 miliar)',
    ];

    protected function casts(): array
    {
        return [
            'npwp' => 'encrypted',
            'pkp' => 'boolean',
            'pkp_sejak' => 'date',
            'berlaku_sampai' => 'date',
            'disiapkan_at' => 'datetime',
            'tarif_pph_final' => 'decimal:2',
            'tarif_ppn' => 'decimal:2',
        ];
    }

    public function pengguna(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'usaha_pengguna')
            ->withPivot(['peran', 'aktif', 'terakhir_dibuka_at'])
            ->withTimestamps();
    }

    public function log(): HasMany
    {
        return $this->hasMany(LogPusat::class);
    }

    public function siap(): bool
    {
        return $this->disiapkan_at !== null;
    }

    public function aktif(): bool
    {
        return $this->status === self::AKTIF;
    }

    /**
     * Pembukuan yang ditutup pemiliknya.
     *
     * Bukan penghapusan: basis datanya utuh dan seluruh angkanya masih ada.
     * Yang berhenti hanyalah jalan masuknya — usaha nonaktif tidak muncul di
     * daftar dan tidak bisa dibuka siapa pun, sampai pemiliknya menyalakannya
     * kembali. Membuang pembukuan orang tidak boleh sejauh satu klik.
     */
    public function nonaktif(): bool
    {
        return $this->status === self::NONAKTIF;
    }

    /**
     * Usaha yang ditangguhkan masih boleh dibaca — pemiliknya tetap bisa
     * mengunduh laporan dan datanya sendiri — tetapi tidak boleh menerima
     * transaksi baru.
     */
    public function bolehMenulis(): bool
    {
        return $this->status === self::AKTIF;
    }

    public function memungutPpn(): bool
    {
        return (bool) $this->pkp;
    }

    /** Berhak atas pembebasan PPh Final Rp500 juta setahun. */
    public function orangPribadi(): bool
    {
        return $this->bentuk_badan === 'orang_pribadi';
    }

    public function pakaiPersediaan(): bool
    {
        return in_array($this->jenis_usaha, ['dagang', 'manufaktur', 'campuran'], true);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
