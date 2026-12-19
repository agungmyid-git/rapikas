<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu akun di bagan akun.
 *
 * Kelompok akun menentukan ke laporan mana ia masuk dan bagaimana saldonya
 * dibaca. Lima kelompok pokok mengikuti persamaan dasar akuntansi:
 *
 *     Aset = Kewajiban + Ekuitas + (Pendapatan − Beban)
 *
 * Akun bersaldo normal debit (aset dan beban) bertambah di sisi debit; akun
 * bersaldo normal kredit (kewajiban, ekuitas, pendapatan) bertambah di sisi
 * kredit. Seluruh laporan di RapiKas berdiri di atas dua kalimat itu.
 */
class Akun extends ModelUsaha
{
    protected $table = 'akun';

    public const DEBIT = 'D';

    public const KREDIT = 'K';

    /** Kelompok akun beserta laporan yang memuatnya. */
    public const KELOMPOK = [
        'aset' => ['nama' => 'Aset', 'normal' => 'D', 'laporan' => 'posisi'],
        'kewajiban' => ['nama' => 'Kewajiban', 'normal' => 'K', 'laporan' => 'posisi'],
        'ekuitas' => ['nama' => 'Ekuitas', 'normal' => 'K', 'laporan' => 'posisi'],
        'pendapatan' => ['nama' => 'Pendapatan', 'normal' => 'K', 'laporan' => 'laba_rugi'],
        'beban_pokok' => ['nama' => 'Beban Pokok Penjualan', 'normal' => 'D', 'laporan' => 'laba_rugi'],
        'beban' => ['nama' => 'Beban Operasional', 'normal' => 'D', 'laporan' => 'laba_rugi'],
        'pendapatan_lain' => ['nama' => 'Pendapatan Lain', 'normal' => 'K', 'laporan' => 'laba_rugi'],
        'beban_lain' => ['nama' => 'Beban Lain', 'normal' => 'D', 'laporan' => 'laba_rugi'],
        'pajak' => ['nama' => 'Pajak Penghasilan', 'normal' => 'D', 'laporan' => 'laba_rugi'],
    ];

    public const SUB_KELOMPOK = [
        'aset_lancar' => 'Aset Lancar',
        'aset_tetap' => 'Aset Tetap',
        'kewajiban_pendek' => 'Kewajiban Jangka Pendek',
        'kewajiban_panjang' => 'Kewajiban Jangka Panjang',
        'ekuitas' => 'Ekuitas',
        'penjualan' => 'Pendapatan Penjualan',
        'hpp' => 'Beban Pokok Penjualan',
        'operasional' => 'Beban Operasional',
        'lain' => 'Pendapatan dan Beban Lain',
        'pajak' => 'Pajak Penghasilan',
    ];

    protected function casts(): array
    {
        return [
            'detail' => 'boolean',
            'kontra' => 'boolean',
            'sistem' => 'boolean',
            'aktif' => 'boolean',
        ];
    }

    public function induk(): BelongsTo
    {
        return $this->belongsTo(self::class, 'induk_id');
    }

    public function anak(): HasMany
    {
        return $this->hasMany(self::class, 'induk_id')->orderBy('kode');
    }

    public function baris(): HasMany
    {
        return $this->hasMany(JurnalBaris::class, 'akun_id');
    }

    public function scopeDetail(Builder $q): Builder
    {
        return $q->where('detail', true);
    }

    public function scopeAktif(Builder $q): Builder
    {
        return $q->where('aktif', true);
    }

    public function scopeKelompok(Builder $q, string|array $kelompok): Builder
    {
        return $q->whereIn('kelompok', (array) $kelompok);
    }

    /** Akun neraca membawa saldonya ke tahun berikutnya; akun laba rugi tidak. */
    public function scopeNeraca(Builder $q): Builder
    {
        return $q->whereIn('kelompok', ['aset', 'kewajiban', 'ekuitas']);
    }

    public function scopeLabaRugi(Builder $q): Builder
    {
        return $q->whereIn('kelompok', ['pendapatan', 'beban_pokok', 'beban', 'pendapatan_lain', 'beban_lain', 'pajak']);
    }

    public function masukNeraca(): bool
    {
        return in_array($this->kelompok, ['aset', 'kewajiban', 'ekuitas'], true);
    }

    public function bersaldoDebit(): bool
    {
        return $this->saldo_normal === self::DEBIT;
    }

    /**
     * Mengubah pasangan debit-kredit menjadi saldo bertanda menurut saldo
     * normal akunnya. Akun kas dengan debit 100 dan kredit 30 bersaldo 70;
     * akun utang dengan debit 30 dan kredit 100 juga bersaldo 70 — keduanya
     * positif, karena masing-masing dibaca dari sisinya sendiri.
     */
    public function saldoDari(float $debit, float $kredit): float
    {
        return $this->bersaldoDebit()
            ? round($debit - $kredit, 2)
            : round($kredit - $debit, 2);
    }

    /**
     * Saldo sebagaimana ia disajikan di dalam kelompoknya.
     *
     * Akun kontra bersaldo normal berlawanan dengan kelompoknya, sehingga
     * saldonya sendiri selalu positif: Akumulasi Penyusutan bersaldo kredit di
     * dalam kelompok aset, Potongan Penjualan bersaldo debit di dalam kelompok
     * pendapatan. Yang benar di laporan justru sebaliknya — keduanya mengurangi
     * kelompoknya, jadi tandanya dibalik di sini.
     *
     * Pembalikan sengaja tidak dilakukan di saldo() maupun di buku besar. Di
     * sana yang dicari adalah saldo akun itu sendiri, dan Akumulasi Penyusutan
     * sebesar minus dua juta akan lebih membingungkan daripada menjelaskan.
     */
    public function nilaiLaporan(float $saldo): float
    {
        return $this->kontra ? -$saldo : $saldo;
    }

    public function label(): string
    {
        return $this->kode.' — '.$this->nama;
    }

    public function namaKelompok(): string
    {
        return self::KELOMPOK[$this->kelompok]['nama'] ?? $this->kelompok;
    }
}
