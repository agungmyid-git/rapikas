<?php

namespace App\Services;

use App\Models\Akun;
use App\Models\Jurnal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pembaca buku besar.
 *
 * Semua angka di RapiKas berasal dari sini, dan semuanya dihitung ulang dari
 * tabel jurnal_baris setiap kali diminta. Tidak ada tabel saldo yang disimpan.
 *
 * Pilihan itu disengaja. Saldo tersimpan memang lebih cepat dibaca, tetapi ia
 * menciptakan dua sumber kebenaran yang cepat atau lambat berselisih — dan saat
 * berselisih, tidak ada cara memutuskan mana yang benar tanpa menghitung ulang
 * dari jurnal juga. Untuk ukuran pembukuan UMKM, menghitung ulang cukup murah:
 * indeks (akun_id, jurnal_id) membuat penjumlahan satu akun selama setahun
 * hanya menyentuh baris akun itu saja.
 *
 * Hanya jurnal berstatus diposting yang dihitung. Draf belum berlaku, dan yang
 * dibatalkan sudah tidak berlaku.
 */
class BukuBesarService
{
    /**
     * Saldo satu akun sampai tanggal tertentu, bertanda menurut saldo normalnya.
     *
     * Akun laba rugi dihitung sejak awal tahun buku, akun neraca sejak awal
     * pembukuan — sebab saldo pendapatan dan beban ditutup setiap akhir tahun,
     * sedangkan saldo aset, kewajiban, dan ekuitas berlanjut.
     */
    public function saldo(int $akunId, ?string $sampai = null, ?string $sejak = null): float
    {
        $akun = Akun::findOrFail($akunId);
        $j = $this->jumlahBaris([$akunId], $sejak, $sampai)->first();

        return $akun->saldoDari(
            (float) ($j->debit ?? 0),
            (float) ($j->kredit ?? 0),
        );
    }

    /**
     * Saldo banyak akun sekaligus, dikunci pada id akun.
     *
     * Laporan memerlukan puluhan akun sekaligus; menanyakannya satu per satu
     * berarti puluhan kueri untuk satu halaman.
     *
     * @param  array<int,int>  $akunIds
     * @return array<int,float>
     */
    public function saldoBanyak(array $akunIds, ?string $sampai = null, ?string $sejak = null): array
    {
        if ($akunIds === []) {
            return [];
        }

        $akun = Akun::whereIn('id', $akunIds)->get()->keyBy('id');
        $jumlah = $this->jumlahBaris($akunIds, $sejak, $sampai)->keyBy('akun_id');

        $hasil = [];

        foreach ($akunIds as $id) {
            $j = $jumlah->get($id);
            $hasil[$id] = $akun->get($id)?->saldoDari(
                (float) ($j->debit ?? 0),
                (float) ($j->kredit ?? 0),
            ) ?? 0.0;
        }

        return $hasil;
    }

    /**
     * Mutasi debit dan kredit satu akun dalam suatu rentang.
     *
     * @return array{debit:float,kredit:float}
     */
    public function mutasi(int $akunId, string $dari, string $sampai): array
    {
        $j = $this->jumlahBaris([$akunId], $dari, $sampai)->first();

        return [
            'debit' => round((float) ($j->debit ?? 0), 2),
            'kredit' => round((float) ($j->kredit ?? 0), 2),
        ];
    }

    /**
     * Buku besar satu akun: saldo awal, tiap mutasi, dan saldo berjalan.
     *
     * @return array{akun:Akun,saldo_awal:float,baris:Collection,saldo_akhir:float}
     */
    public function bukuBesar(int $akunId, string $dari, string $sampai): array
    {
        $akun = Akun::findOrFail($akunId);
        $awal = $this->saldo($akunId, Carbon::parse($dari)->subDay()->toDateString());

        $baris = DB::connection('tenant')->table('jurnal_baris as b')
            ->join('jurnal as j', 'j.id', '=', 'b.jurnal_id')
            ->leftJoin('kontak as k', 'k.id', '=', 'b.kontak_id')
            ->where('b.akun_id', $akunId)
            ->where('j.status', Jurnal::DIPOSTING)
            ->whereBetween('j.tanggal', [$dari, $sampai])
            ->orderBy('j.tanggal')
            ->orderBy('j.id')
            ->orderBy('b.urutan')
            ->select([
                'b.id', 'b.debit', 'b.kredit', 'b.keterangan',
                'j.id as jurnal_id', 'j.nomor', 'j.tanggal', 'j.jenis',
                'j.keterangan as jurnal_keterangan', 'j.referensi',
                'k.nama as kontak',
            ])
            ->get();

        $berjalan = $awal;

        $baris = $baris->map(function ($b) use (&$berjalan, $akun) {
            $berjalan = round($berjalan + $akun->saldoDari((float) $b->debit, (float) $b->kredit), 2);
            $b->saldo = $berjalan;

            return $b;
        });

        return [
            'akun' => $akun,
            'saldo_awal' => $awal,
            'baris' => $baris,
            'saldo_akhir' => $berjalan,
        ];
    }

    /**
     * Neraca saldo seluruh akun detail pada suatu rentang.
     *
     * Kolomnya mengikuti kelaziman: saldo awal, mutasi debit, mutasi kredit,
     * dan saldo akhir. Akun tanpa saldo dan tanpa mutasi dibuang, sebab bagan
     * akun bawaan memuat akun yang belum tentu dipakai tiap usaha.
     */
    public function neracaSaldo(string $dari, string $sampai, bool $sertakanNol = false): Collection
    {
        $akun = Akun::detail()->orderBy('kode')->get();
        $ids = $akun->pluck('id')->all();

        $sebelum = Carbon::parse($dari)->subDay()->toDateString();
        $awal = $this->saldoBanyak($ids, $sebelum);
        $mutasi = $this->jumlahBaris($ids, $dari, $sampai)->keyBy('akun_id');
        $akhir = $this->saldoBanyak($ids, $sampai);

        return $akun->map(function (Akun $a) use ($awal, $mutasi, $akhir) {
            $m = $mutasi->get($a->id);

            return (object) [
                'akun' => $a,
                'saldo_awal' => $awal[$a->id] ?? 0.0,
                'debit' => round((float) ($m->debit ?? 0), 2),
                'kredit' => round((float) ($m->kredit ?? 0), 2),
                'saldo_akhir' => $akhir[$a->id] ?? 0.0,
            ];
        })->filter(fn ($r) => $sertakanNol
            || $r->saldo_awal != 0.0 || $r->debit != 0.0 || $r->kredit != 0.0 || $r->saldo_akhir != 0.0
        )->values();
    }

    /**
     * Jumlah saldo seluruh akun dalam satu kelompok atau lebih.
     *
     * Akun kontra dibalik tandanya lewat Akun::nilaiLaporan(): Akumulasi
     * Penyusutan mengurangi aset, Potongan Penjualan mengurangi pendapatan.
     * Menjumlahkan saldo mentahnya justru menambahkan keduanya, dan akibatnya
     * baru terlihat sebagai neraca yang timpang persis sebesar akun kontra itu.
     */
    public function totalKelompok(string|array $kelompok, ?string $sampai = null, ?string $sejak = null): float
    {
        $akun = Akun::detail()->kelompok($kelompok)->get();
        $saldo = $this->saldoBanyak($akun->pluck('id')->all(), $sampai, $sejak);

        return round($akun->sum(fn (Akun $a) => $a->nilaiLaporan($saldo[$a->id] ?? 0.0)), 2);
    }

    /**
     * Apakah buku besar seimbang: jumlah debit sama dengan jumlah kredit.
     *
     * Kalau tidak, ada jurnal yang lolos tanpa melewati JurnalService, atau
     * data diubah langsung lewat SQL. Diperiksa oleh perintah pemeriksaan
     * kesehatan, bukan oleh laporan.
     */
    public function selisihBukuBesar(?string $sampai = null): float
    {
        $j = DB::connection('tenant')->table('jurnal_baris as b')
            ->join('jurnal as j', 'j.id', '=', 'b.jurnal_id')
            ->where('j.status', Jurnal::DIPOSTING)
            ->when($sampai, fn ($q) => $q->whereDate('j.tanggal', '<=', $sampai))
            ->selectRaw('COALESCE(SUM(b.debit),0) as debit, COALESCE(SUM(b.kredit),0) as kredit')
            ->first();

        return round((float) $j->debit - (float) $j->kredit, 2);
    }

    // ---------------------------------------------------------------- privat

    /**
     * Penjumlahan debit dan kredit per akun. Inti dari seluruh kelas ini.
     *
     * @param  array<int,int>  $akunIds
     */
    /**
     * Mutasi bersih (debit dikurangi kredit) sekelompok akun per tanggal.
     * Dipakai grafik saldo harian di dasbor; satu kueri untuk seluruh rentang.
     *
     * @return array<string, float> 'Y-m-d' => debit - kredit
     */
    public function mutasiHarian(array $akunIds, string $dari, string $sampai): array
    {
        if ($akunIds === []) {
            return [];
        }

        return DB::connection('tenant')->table('jurnal_baris as b')
            ->join('jurnal as j', 'j.id', '=', 'b.jurnal_id')
            ->whereIn('b.akun_id', $akunIds)
            ->where('j.status', Jurnal::DIPOSTING)
            ->whereDate('j.tanggal', '>=', $dari)
            ->whereDate('j.tanggal', '<=', $sampai)
            ->groupByRaw('DATE(j.tanggal)')
            ->selectRaw('DATE(j.tanggal) as hari, COALESCE(SUM(b.debit),0) - COALESCE(SUM(b.kredit),0) as bersih')
            ->pluck('bersih', 'hari')
            ->map(fn ($n) => round((float) $n, 2))
            ->all();
    }

    private function jumlahBaris(array $akunIds, ?string $sejak, ?string $sampai): Collection
    {
        if ($akunIds === []) {
            return collect();
        }

        return collect(DB::connection('tenant')->table('jurnal_baris as b')
            ->join('jurnal as j', 'j.id', '=', 'b.jurnal_id')
            ->whereIn('b.akun_id', $akunIds)
            ->where('j.status', Jurnal::DIPOSTING)
            ->when($sejak, fn ($q) => $q->whereDate('j.tanggal', '>=', $sejak))
            ->when($sampai, fn ($q) => $q->whereDate('j.tanggal', '<=', $sampai))
            ->groupBy('b.akun_id')
            ->selectRaw('b.akun_id, COALESCE(SUM(b.debit),0) as debit, COALESCE(SUM(b.kredit),0) as kredit')
            ->get());
    }
}
