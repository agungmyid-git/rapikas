<?php

namespace App\Services;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\TransaksiKas;
use App\Services\Exceptions\GalatPembukuan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Uang masuk dan keluar yang bukan pelunasan faktur.
 *
 * Inilah pintu yang paling sering dipakai pemilik UMKM, dan sengaja dibuat
 * sesederhana mungkin: pilih dari kas mana, untuk apa, dan berapa. Yang mana
 * debit dan yang mana kredit ditentukan di sini, bukan oleh pemakainya.
 *
 *     Masuk     Dr  Kas/Bank        Cr  akun lawan
 *     Keluar    Dr  akun lawan      Cr  Kas/Bank
 *     Transfer  Dr  Kas tujuan      Cr  Kas asal
 *
 * Transfer antar tempat uang tidak menyentuh pendapatan atau beban sama sekali.
 * Memindahkan uang dari laci ke bank bukan penghasilan, meskipun saldo bank
 * bertambah — kekeliruan yang mudah terjadi bila kedua mutasi itu dicatat
 * terpisah sebagai penerimaan dan pengeluaran.
 */
class KasService
{
    public function __construct(
        private JurnalService $jurnal,
        private NomorService $nomor,
        private PencatatAktivitas $pencatat,
    ) {}

    public function buat(array $data): TransaksiKas
    {
        $jenis = $data['jenis'];
        $jumlah = round((float) ($data['jumlah'] ?? 0), 2);

        if ($jumlah <= 0) {
            throw new GalatPembukuan('Jumlah transaksi harus lebih besar dari nol.');
        }

        if ($jenis === TransaksiKas::TRANSFER) {
            $this->pastikanTransferSah($data);
        } elseif (empty($data['akun_lawan_id'])) {
            throw new GalatPembukuan('Sebutkan untuk apa uang ini diterima atau dikeluarkan.');
        } else {
            $this->pastikanBukanKas((int) $data['akun_lawan_id']);
        }

        return DB::connection('tenant')->transaction(function () use ($data, $jenis, $jumlah) {
            $tanggal = Carbon::parse($data['tanggal']);

            $trx = TransaksiKas::create([
                'nomor' => $data['nomor'] ?? $this->nomor->berikutnya($this->jenisNomor($jenis), $tanggal),
                'tanggal' => $tanggal->toDateString(),
                'jenis' => $jenis,
                'akun_kas_id' => $data['akun_kas_id'],
                'akun_kas_tujuan_id' => $jenis === TransaksiKas::TRANSFER ? $data['akun_kas_tujuan_id'] : null,
                'akun_lawan_id' => $jenis === TransaksiKas::TRANSFER ? null : $data['akun_lawan_id'],
                'kontak_id' => $data['kontak_id'] ?? null,
                'jumlah' => $jumlah,
                'metode' => $data['metode'] ?? 'tunai',
                'referensi' => $data['referensi'] ?? null,
                'keterangan' => $data['keterangan'],
                'status' => TransaksiKas::DRAF,
                'dibuat_oleh' => Auth::id(),
            ]);

            $this->pencatat->catat('dibuat', "Membuat transaksi kas {$trx->nomor}", $trx);

            return $trx;
        });
    }

    public function ubah(TransaksiKas $trx, array $data): TransaksiKas
    {
        if ($trx->sudahDiposting()) {
            throw new GalatPembukuan("Transaksi {$trx->nomor} sudah diposting dan tidak dapat diubah. Batalkan lebih dahulu.");
        }

        if ($trx->jenis === TransaksiKas::TRANSFER) {
            $this->pastikanTransferSah($data + ['akun_kas_id' => $trx->akun_kas_id]);
        } elseif (! empty($data['akun_lawan_id'])) {
            $this->pastikanBukanKas((int) $data['akun_lawan_id']);
        }

        $trx->update([
            'tanggal' => Carbon::parse($data['tanggal'])->toDateString(),
            'akun_kas_id' => $data['akun_kas_id'],
            'akun_kas_tujuan_id' => $trx->jenis === TransaksiKas::TRANSFER ? $data['akun_kas_tujuan_id'] : null,
            'akun_lawan_id' => $trx->jenis === TransaksiKas::TRANSFER ? null : $data['akun_lawan_id'],
            'kontak_id' => $data['kontak_id'] ?? null,
            'jumlah' => round((float) $data['jumlah'], 2),
            'metode' => $data['metode'] ?? 'tunai',
            'referensi' => $data['referensi'] ?? null,
            'keterangan' => $data['keterangan'],
        ]);

        return $trx->fresh();
    }

    public function posting(TransaksiKas $trx): TransaksiKas
    {
        if ($trx->sudahDiposting()) {
            throw new GalatPembukuan("Transaksi {$trx->nomor} sudah diposting.");
        }

        if ($trx->status === TransaksiKas::DIBATALKAN) {
            throw new GalatPembukuan('Transaksi yang sudah dibatalkan tidak dapat diposting kembali.');
        }

        return DB::connection('tenant')->transaction(function () use ($trx) {
            $jurnal = $this->jurnal->buatDanPosting([
                'tanggal' => $trx->tanggal,
                'jenis' => match ($trx->jenis) {
                    TransaksiKas::MASUK => 'kas_masuk',
                    TransaksiKas::KELUAR => 'kas_keluar',
                    default => 'umum',
                },
                'referensi' => $trx->referensi ?: $trx->nomor,
                'keterangan' => $trx->keterangan,
                'sumber_jenis' => 'TransaksiKas',
                'sumber_id' => $trx->id,
            ], $this->barisJurnal($trx));

            $trx->forceFill([
                'status' => TransaksiKas::DIPOSTING,
                'jurnal_id' => $jurnal->id,
                'diposting_at' => now(),
            ])->save();

            $this->pencatat->catat('diposting', "Memposting transaksi kas {$trx->nomor}", $trx);

            return $trx->fresh();
        });
    }

    public function batalkan(TransaksiKas $trx, string $alasan): TransaksiKas
    {
        if ($trx->status === TransaksiKas::DIBATALKAN) {
            throw new GalatPembukuan("Transaksi {$trx->nomor} sudah dibatalkan.");
        }

        if (trim($alasan) === '') {
            throw new GalatPembukuan('Pembatalan transaksi harus disertai alasan tertulis.');
        }

        return DB::connection('tenant')->transaction(function () use ($trx, $alasan) {
            $this->jurnal->batalkanUntukDokumen($trx->jurnal, "Pembatalan transaksi kas {$trx->nomor}: {$alasan}");

            $trx->forceFill([
                'status' => TransaksiKas::DIBATALKAN,
                'alasan_batal' => $alasan,
            ])->save();

            $this->pencatat->catat('dibatalkan', "Membatalkan transaksi kas {$trx->nomor}: {$alasan}", $trx);

            return $trx->fresh();
        });
    }

    public function hapus(TransaksiKas $trx): void
    {
        if ($trx->sudahDiposting()) {
            throw new GalatPembukuan('Hanya transaksi berstatus draf yang dapat dihapus.');
        }

        $nomor = $trx->nomor;
        $trx->delete();

        $this->pencatat->catat('dihapus', "Menghapus transaksi kas draf {$nomor}");
    }

    /**
     * Akun yang masuk akal dipilih sebagai lawan transaksi kas.
     *
     * Akun kas sendiri dikeluarkan dari daftar: memindahkan uang antar tempat
     * uang adalah transfer, dan mencatatnya sebagai penerimaan dari akun bank
     * akan menggandakan saldo.
     */
    public function akunLawan(string $jenis)
    {
        $kelompok = $jenis === TransaksiKas::MASUK
            ? ['pendapatan', 'pendapatan_lain', 'ekuitas', 'kewajiban', 'aset']
            : ['beban', 'beban_pokok', 'beban_lain', 'pajak', 'ekuitas', 'kewajiban', 'aset'];

        $kasIds = AkunKas::pluck('akun_id');

        return Akun::detail()->aktif()
            ->kelompok($kelompok)
            ->whereNotIn('id', $kasIds)
            ->orderBy('kode')
            ->get();
    }

    // ---------------------------------------------------------------- privat

    private function barisJurnal(TransaksiKas $trx): array
    {
        $kas = $trx->akunKas()->firstOrFail();

        if ($trx->jenis === TransaksiKas::TRANSFER) {
            $tujuan = $trx->akunKasTujuan()->firstOrFail();

            return [
                ['akun_id' => $tujuan->akun_id, 'debit' => (float) $trx->jumlah, 'keterangan' => 'Masuk ke '.$tujuan->nama],
                ['akun_id' => $kas->akun_id, 'kredit' => (float) $trx->jumlah, 'keterangan' => 'Keluar dari '.$kas->nama],
            ];
        }

        $lawan = ['akun_id' => $trx->akun_lawan_id, 'kontak_id' => $trx->kontak_id, 'keterangan' => $trx->keterangan];
        $sisiKas = ['akun_id' => $kas->akun_id, 'keterangan' => $trx->keterangan];

        return $trx->jenis === TransaksiKas::MASUK
            ? [$sisiKas + ['debit' => (float) $trx->jumlah], $lawan + ['kredit' => (float) $trx->jumlah]]
            : [$lawan + ['debit' => (float) $trx->jumlah], $sisiKas + ['kredit' => (float) $trx->jumlah]];
    }

    private function pastikanTransferSah(array $data): void
    {
        if (empty($data['akun_kas_tujuan_id'])) {
            throw new GalatPembukuan('Transfer harus menyebutkan tempat uang tujuannya.');
        }

        if ((int) $data['akun_kas_tujuan_id'] === (int) $data['akun_kas_id']) {
            throw new GalatPembukuan('Tempat uang asal dan tujuan tidak boleh sama.');
        }
    }

    /**
     * Akun lawan tidak boleh berupa akun kas.
     *
     * Kalau boleh, pemindahan uang antar rekening akan tercatat sebagai "kas
     * masuk dengan lawan akun Bank", yang menghasilkan jurnal yang benar tetapi
     * tidak pernah muncul sebagai transfer di laporan arus kas maupun di
     * rekonsiliasi bank.
     */
    private function pastikanBukanKas(int $akunId): void
    {
        if (AkunKas::where('akun_id', $akunId)->exists()) {
            throw new GalatPembukuan(
                'Akun itu adalah tempat penyimpanan uang. Untuk memindahkan uang antar kas atau rekening, pakailah menu Transfer.'
            );
        }
    }

    private function jenisNomor(string $jenis): string
    {
        return match ($jenis) {
            TransaksiKas::MASUK => 'kas_masuk',
            TransaksiKas::KELUAR => 'kas_keluar',
            default => 'transfer',
        };
    }
}
