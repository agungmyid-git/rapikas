<?php

namespace App\Models;

use App\Services\Exceptions\GalatPembukuan;
use App\Tenancy\PengelolaUsaha;
use Illuminate\Support\Facades\Cache;

/**
 * Pengaturan pembukuan sebuah usaha, berpasangan kunci-nilai.
 *
 * Yang terpenting di sini adalah penunjukan akun bawaan tiap modul: akun mana
 * yang dipakai sebagai Piutang Usaha saat faktur diterbitkan, akun mana sebagai
 * Harga Pokok Penjualan, dan seterusnya. Modul memanggilnya lewat akun(),
 * bukan mencari akun berdasarkan kodenya — supaya UMKM yang ingin menyusun
 * ulang bagan akunnya tidak mematahkan penerbitan faktur.
 */
class Pengaturan extends ModelUsaha
{
    protected $table = 'pengaturan';

    public $timestamps = true;

    /** Kunci akun bawaan yang wajib ada sebelum modulnya dipakai. */
    public const AKUN_BAWAAN = [
        'akun_kas' => 'Kas',
        'akun_piutang' => 'Piutang Usaha',
        'akun_persediaan' => 'Persediaan Barang Dagang',
        'akun_utang' => 'Utang Usaha',
        'akun_penjualan' => 'Penjualan',
        'akun_retur_penjualan' => 'Retur Penjualan',
        'akun_diskon_penjualan' => 'Potongan Penjualan',
        'akun_hpp' => 'Harga Pokok Penjualan',
        'akun_ppn_masukan' => 'PPN Masukan',
        'akun_ppn_keluaran' => 'PPN Keluaran',
        'akun_utang_pajak' => 'Utang Pajak',
        'akun_pph_final' => 'Beban Pajak Penghasilan Final',
        'akun_modal' => 'Modal Pemilik',
        'akun_prive' => 'Prive',
        'akun_saldo_laba' => 'Saldo Laba',
        'akun_ikhtisar' => 'Ikhtisar Laba Rugi',
        'akun_selisih_stok' => 'Beban Selisih Persediaan',
        'akun_beban_penyusutan' => 'Beban Penyusutan',
        'akun_ongkos_kirim' => 'Ongkos Kirim yang Ditagihkan',
        'akun_ongkos_angkut' => 'Ongkos Angkut Pembelian',
    ];

    private const CACHE = 'rapikas.pengaturan';

    public static function ambil(string $kunci, mixed $bawaan = null): mixed
    {
        return static::semua()[$kunci] ?? $bawaan;
    }

    public static function simpan(string $kunci, mixed $nilai, string $kelompok = 'umum'): void
    {
        static::updateOrCreate(
            ['kunci' => $kunci],
            ['nilai' => is_scalar($nilai) || $nilai === null ? $nilai : json_encode($nilai), 'kelompok' => $kelompok],
        );

        static::lupakan();
    }

    /**
     * Seluruh pengaturan dalam satu larik.
     *
     * Disimpan sementara per usaha. Kuncinya memuat nama basis data karena satu
     * proses melayani banyak usaha berturut-turut — kunci yang sama untuk semua
     * usaha berarti pengaturan usaha A terbaca oleh usaha B.
     */
    public static function semua(): array
    {
        return Cache::remember(static::kunciCache(), 300, fn () => static::pluck('nilai', 'kunci')->all());
    }

    public static function lupakan(): void
    {
        Cache::forget(static::kunciCache());
    }

    private static function kunciCache(): string
    {
        return self::CACHE.'.'.app(PengelolaUsaha::class)->wajib()->basis_data;
    }

    /**
     * Akun yang ditunjuk sebuah pengaturan.
     *
     * Berhenti dengan galat kalau belum ditunjuk. Membiarkannya kosong berarti
     * jurnal terbentuk tanpa salah satu sisinya, dan itu baru ketahuan saat
     * neraca tidak seimbang berbulan-bulan kemudian.
     */
    public static function akun(string $kunci): Akun
    {
        $id = static::ambil($kunci);

        $akun = $id ? Akun::find($id) : null;

        return $akun ?? throw new GalatPembukuan(
            'Akun bawaan "'.(self::AKUN_BAWAAN[$kunci] ?? $kunci).'" belum ditentukan. '
            .'Aturlah lebih dulu di menu Pengaturan → Akun Bawaan.'
        );
    }

    public static function akunAtau(string $kunci, ?int $pilihan): Akun
    {
        return $pilihan ? Akun::findOrFail($pilihan) : static::akun($kunci);
    }
}
