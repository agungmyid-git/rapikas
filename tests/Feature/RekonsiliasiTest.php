<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\Jurnal;
use App\Models\JurnalBaris;
use App\Models\Rekonsiliasi;
use App\Models\TransaksiKas;
use App\Services\Exceptions\GalatPembukuan;
use App\Services\JurnalService;
use App\Services\KasService;
use App\Services\RekonsiliasiService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Rekonsiliasi bank.
 *
 * Yang dijaga di sini bukan sekadar aritmetikanya, melainkan janji yang
 * dibuatnya: rekonsiliasi yang dinyatakan selesai adalah bukti bahwa saldo
 * pembukuan pernah cocok dengan saldo bank pada tanggal itu. Bukti itu tidak
 * berarti apa-apa kalau baris jurnalnya masih bisa dibatalkan diam-diam
 * sesudahnya — karena itu penguncian ikut diuji.
 */
class RekonsiliasiTest extends TestCase
{
    private RekonsiliasiService $rekonsiliasi;

    private KasService $kas;

    private AkunKas $bank;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rekonsiliasi = app(RekonsiliasiService::class);
        $this->kas = app(KasService::class);

        $this->bank = AkunKas::create([
            'nama' => 'BRI Simpedes',
            'jenis' => 'bank',
            'akun_id' => $this->akun('1-1201'),
            'no_rekening' => '0123-01-004567-50-1',
        ]);
    }

    // ------------------------------------------------------------ aritmetika

    public function test_seluruh_mutasi_cocok_menghasilkan_selisih_nol(): void
    {
        $this->masuk(5_000_000, 'Setoran modal');
        $this->keluar(1_200_000, 'Bayar sewa');

        $r = $this->rekonsiliasi->mulai($this->bank, $this->akhirBulan(), 3_800_000);

        $this->rekonsiliasi->simpan($r, $this->semuaMutasi($r), 3_800_000);

        $ringkas = $this->rekonsiliasi->ringkasan($r->fresh());

        $this->assertSame(3_800_000.0, $ringkas['saldo_buku']);
        $this->assertSame(0.0, $ringkas['belum_cocok']);
        $this->assertSame(0.0, $ringkas['selisih']);
    }

    /**
     * Setoran yang belum sampai ke bank membuat saldo koran lebih kecil
     * daripada saldo buku — dan itu wajar, bukan selisih.
     */
    public function test_setoran_dalam_perjalanan_mengurangi_saldo_menurut_koran(): void
    {
        $this->masuk(5_000_000, 'Setoran modal');
        $belum = $this->masuk(700_000, 'Setoran sore, belum masuk bank');

        $r = $this->rekonsiliasi->mulai($this->bank, $this->akhirBulan(), 5_000_000);

        // Hanya yang pertama dicentang.
        $this->rekonsiliasi->simpan($r, [$this->barisKas($belum, kecuali: true)], 5_000_000);

        $ringkas = $this->rekonsiliasi->ringkasan($r->fresh());

        $this->assertSame(5_700_000.0, $ringkas['saldo_buku']);
        $this->assertSame(700_000.0, $ringkas['setoran_perjalanan']);
        $this->assertSame(5_000_000.0, $ringkas['saldo_seharusnya']);
        $this->assertSame(0.0, $ringkas['selisih'], 'Setoran dalam perjalanan bukan selisih.');
    }

    public function test_pembayaran_yang_belum_dipotong_bank_menambah_saldo_menurut_koran(): void
    {
        $this->masuk(5_000_000, 'Setoran modal');
        $belum = $this->keluar(800_000, 'Transfer ke pemasok, belum terpotong');

        $r = $this->rekonsiliasi->mulai($this->bank, $this->akhirBulan(), 5_000_000);
        $this->rekonsiliasi->simpan($r, [$this->barisKas($belum, kecuali: true)], 5_000_000);

        $ringkas = $this->rekonsiliasi->ringkasan($r->fresh());

        $this->assertSame(4_200_000.0, $ringkas['saldo_buku']);
        $this->assertSame(800_000.0, $ringkas['pembayaran_beredar']);
        $this->assertSame(5_000_000.0, $ringkas['saldo_seharusnya']);
        $this->assertSame(0.0, $ringkas['selisih']);
    }

    /**
     * Biaya administrasi bank yang belum dicatat — inilah temuan yang justru
     * dicari rekonsiliasi.
     */
    public function test_mutasi_bank_yang_belum_dicatat_muncul_sebagai_selisih(): void
    {
        $this->masuk(5_000_000, 'Setoran modal');

        // Bank memotong biaya admin Rp15.000 yang belum dicatat di pembukuan.
        $r = $this->rekonsiliasi->mulai($this->bank, $this->akhirBulan(), 4_985_000);
        $this->rekonsiliasi->simpan($r, $this->semuaMutasi($r), 4_985_000);

        $this->assertSame(15_000.0, $this->rekonsiliasi->ringkasan($r->fresh())['selisih']);

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/Masih ada selisih/i');

        $this->rekonsiliasi->selesaikan($r->fresh());
    }

    public function test_selisih_hilang_sesudah_biaya_bank_dicatat(): void
    {
        $this->masuk(5_000_000, 'Setoran modal');

        $r = $this->rekonsiliasi->mulai($this->bank, $this->akhirBulan(), 4_985_000);
        $this->rekonsiliasi->simpan($r, $this->semuaMutasi($r), 4_985_000);

        // Pemakai mencatat biaya adminnya, lalu mencentang mutasinya.
        $this->keluar(15_000, 'Biaya administrasi bank', '6-1108');

        $r = $r->fresh();
        $this->rekonsiliasi->simpan($r, $this->semuaMutasi($r), 4_985_000);

        $selesai = $this->rekonsiliasi->selesaikan($r->fresh());

        $this->assertSame(Rekonsiliasi::SELESAI, $selesai->status);
        $this->assertSame(0.0, (float) $selesai->selisih);
        $this->assertSame(4_985_000.0, (float) $selesai->saldo_buku);
    }

    // -------------------------------------------------------------- kuncinya

    public function test_jurnal_yang_sudah_direkonsiliasi_tidak_dapat_dibatalkan(): void
    {
        $trx = $this->masuk(5_000_000, 'Setoran modal');

        $r = $this->rekonsiliasi->mulai($this->bank, $this->akhirBulan(), 5_000_000);
        $this->rekonsiliasi->simpan($r, $this->semuaMutasi($r), 5_000_000);
        $this->rekonsiliasi->selesaikan($r->fresh());

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/sudah dicocokkan dengan rekening koran/i');

        app(JurnalService::class)->batalkan($trx->fresh()->jurnal, 'Coba batalkan');
    }

    public function test_membuka_kembali_melepaskan_kuncinya(): void
    {
        $trx = $this->masuk(5_000_000, 'Setoran modal');

        $r = $this->rekonsiliasi->mulai($this->bank, $this->akhirBulan(), 5_000_000);
        $this->rekonsiliasi->simpan($r, $this->semuaMutasi($r), 5_000_000);
        $this->rekonsiliasi->selesaikan($r->fresh());

        $this->rekonsiliasi->bukaKembali($r->fresh(), 'Ada mutasi bulan itu yang baru ketahuan');

        $this->assertTrue($r->fresh()->draf());

        // Centangnya sengaja dipertahankan supaya pekerjaan mencocokkan tidak
        // hilang — tetapi rekonsiliasi yang dibuka kembali berhenti mengunci,
        // sebab justru itulah gunanya dibuka.
        $this->assertSame(1, JurnalBaris::where('rekonsiliasi_id', $r->id)->count());

        app(JurnalService::class)->batalkan($trx->fresh()->jurnal, 'Koreksi');

        $this->assertTrue($trx->fresh()->jurnal->dibatalkan());
    }

    public function test_membuka_kembali_harus_disertai_alasan(): void
    {
        $this->masuk(1_000_000, 'Setoran');

        $r = $this->rekonsiliasi->mulai($this->bank, $this->akhirBulan(), 1_000_000);
        $this->rekonsiliasi->simpan($r, $this->semuaMutasi($r), 1_000_000);
        $this->rekonsiliasi->selesaikan($r->fresh());

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/alasan tertulis/i');

        $this->rekonsiliasi->bukaKembali($r->fresh(), '   ');
    }

    // -------------------------------------------------------------- urutannya

    public function test_hanya_satu_rekonsiliasi_berjalan_per_tempat_uang(): void
    {
        $this->masuk(1_000_000, 'Setoran');
        $this->rekonsiliasi->mulai($this->bank, $this->akhirBulan(), 1_000_000);

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/belum diselesaikan/i');

        $this->rekonsiliasi->mulai($this->bank, $this->akhirBulan(), 1_000_000);
    }

    public function test_tidak_dapat_merekonsiliasi_tanggal_yang_sudah_terlewati(): void
    {
        $this->masuk(1_000_000, 'Setoran');

        $r = $this->rekonsiliasi->mulai($this->bank, $this->akhirBulan(), 1_000_000);
        $this->rekonsiliasi->simpan($r, $this->semuaMutasi($r), 1_000_000);
        $this->rekonsiliasi->selesaikan($r->fresh());

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/sudah direkonsiliasi sampai/i');

        $this->rekonsiliasi->mulai($this->bank, $this->akhirBulan(), 1_000_000);
    }

    public function test_mutasi_yang_sudah_tuntas_tidak_muncul_lagi_bulan_berikutnya(): void
    {
        $this->masuk(1_000_000, 'Setoran bulan pertama', tanggal: $this->tanggal(1, 10));

        $r1 = $this->rekonsiliasi->mulai($this->bank, $this->tanggal(1, 31), 1_000_000);
        $this->rekonsiliasi->simpan($r1, $this->semuaMutasi($r1), 1_000_000);
        $this->rekonsiliasi->selesaikan($r1->fresh());

        $this->masuk(400_000, 'Setoran bulan kedua', tanggal: $this->tanggal(2, 5));

        $r2 = $this->rekonsiliasi->mulai($this->bank, $this->tanggal(2, 28), 1_400_000);
        $mutasi = $this->rekonsiliasi->mutasi($r2);

        $this->assertCount(1, $mutasi, 'Hanya mutasi bulan kedua yang perlu dicocokkan lagi.');
        $this->assertSame('400000.00', $mutasi->first()->debit);
    }

    public function test_menghapus_draf_melepaskan_seluruh_centangnya(): void
    {
        $this->masuk(1_000_000, 'Setoran');

        $r = $this->rekonsiliasi->mulai($this->bank, $this->akhirBulan(), 1_000_000);
        $this->rekonsiliasi->simpan($r, $this->semuaMutasi($r), 1_000_000);

        $this->assertSame(1, JurnalBaris::where('rekonsiliasi_id', $r->id)->count());

        $this->rekonsiliasi->hapus($r->fresh());

        $this->assertNull(Rekonsiliasi::find($r->id));
        $this->assertSame(0, JurnalBaris::whereNotNull('rekonsiliasi_id')->count(),
            'Centangnya harus ikut lepas, kalau tidak barisnya terkunci selamanya tanpa pemiliknya.');
    }

    public function test_rekonsiliasi_selesai_tidak_dapat_diubah_lagi(): void
    {
        $this->masuk(1_000_000, 'Setoran');

        $r = $this->rekonsiliasi->mulai($this->bank, $this->akhirBulan(), 1_000_000);
        $this->rekonsiliasi->simpan($r, $this->semuaMutasi($r), 1_000_000);
        $this->rekonsiliasi->selesaikan($r->fresh());

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/sudah dinyatakan selesai/i');

        $this->rekonsiliasi->simpan($r->fresh(), [], 999_999);
    }

    public function test_mutasi_sesudah_tanggal_koran_tidak_ikut_dicocokkan(): void
    {
        $this->masuk(1_000_000, 'Sebelum tutup buku koran', tanggal: $this->tanggal(1, 10));
        $this->masuk(500_000, 'Sesudah tutup buku koran', tanggal: $this->tanggal(2, 3));

        $r = $this->rekonsiliasi->mulai($this->bank, $this->tanggal(1, 31), 1_000_000);

        $this->assertCount(1, $this->rekonsiliasi->mutasi($r));
        $this->assertSame(1_000_000.0, $this->rekonsiliasi->ringkasan($r)['saldo_buku'],
            'Saldo buku pun dihitung sampai tanggal koran, bukan sampai hari ini.');
    }

    // ---------------------------------------------------------------- bantu

    private function masuk(float $jumlah, string $keterangan, string $lawan = '3-1101', ?string $tanggal = null): TransaksiKas
    {
        return $this->kas->posting($this->kas->buat([
            'tanggal' => $tanggal ?? $this->tanggal(1, 5),
            'jenis' => TransaksiKas::MASUK,
            'akun_kas_id' => $this->bank->id,
            'akun_lawan_id' => $this->akun($lawan),
            'jumlah' => $jumlah,
            'keterangan' => $keterangan,
        ]));
    }

    private function keluar(float $jumlah, string $keterangan, string $lawan = '6-1102'): TransaksiKas
    {
        return $this->kas->posting($this->kas->buat([
            'tanggal' => $this->tanggal(1, 20),
            'jenis' => TransaksiKas::KELUAR,
            'akun_kas_id' => $this->bank->id,
            'akun_lawan_id' => $this->akun($lawan),
            'jumlah' => $jumlah,
            'keterangan' => $keterangan,
        ]));
    }

    /** @return array<int,int> id seluruh baris yang perlu dicocokkan */
    private function semuaMutasi(Rekonsiliasi $r): array
    {
        return $this->rekonsiliasi->mutasi($r)->pluck('id')->all();
    }

    /**
     * Id baris kas sebuah transaksi — atau seluruh baris kecuali itu, bila
     * $kecuali diminta.
     */
    private function barisKas(TransaksiKas $trx, bool $kecuali = false): int
    {
        $baris = JurnalBaris::where('jurnal_id', $trx->jurnal_id)
            ->where('akun_id', $this->bank->akun_id)
            ->firstOrFail();

        if (! $kecuali) {
            return $baris->id;
        }

        // Baris kas dari jurnal lain — yang dianggap sudah muncul di koran.
        return JurnalBaris::join('jurnal as j', 'j.id', '=', 'jurnal_baris.jurnal_id')
            ->where('jurnal_baris.akun_id', $this->bank->akun_id)
            ->where('j.status', Jurnal::DIPOSTING)
            ->where('jurnal_baris.id', '!=', $baris->id)
            ->value('jurnal_baris.id');
    }

    private function tanggal(int $bulan, int $hari): string
    {
        return Carbon::create((int) now()->year, $bulan, $hari)->toDateString();
    }

    private function akhirBulan(): string
    {
        return Carbon::create((int) now()->year, 1, 31)->toDateString();
    }

    private function akun(string $kode): int
    {
        return Akun::where('kode', $kode)->value('id');
    }
}
