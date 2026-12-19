<?php

namespace App\Http\Controllers;

use App\Models\AkunKas;
use App\Models\Kontak;
use App\Models\TransaksiKas;
use App\Services\BukuBesarService;
use App\Services\Exceptions\GalatPembukuan;
use App\Services\KasService;
use App\Services\LampiranService;
use Illuminate\Http\Request;

/**
 * Uang masuk, uang keluar, dan pindah antar tempat uang.
 *
 * Formulirnya sengaja tidak menyebut debit dan kredit sama sekali. Yang ditanya
 * hanya: dari kas mana, untuk apa, berapa. Penerjemahannya menjadi jurnal
 * dikerjakan KasService.
 */
class KasController extends Controller
{
    public function __construct(private KasService $kas) {}

    public function index(Request $request, BukuBesarService $bukuBesar)
    {
        $daftarKas = AkunKas::aktif()->with('akun')->orderByDesc('utama')->get();

        $transaksi = TransaksiKas::query()
            ->with(['akunKas', 'akunKasTujuan', 'akunLawan', 'kontak'])
            ->when($request->filled('kas'), fn ($q) => $q->where(function ($w) use ($request) {
                $w->where('akun_kas_id', $request->integer('kas'))
                    ->orWhere('akun_kas_tujuan_id', $request->integer('kas'));
            }))
            ->when($request->filled('jenis'), fn ($q) => $q->where('jenis', $request->string('jenis')))
            ->when($request->filled('dari'), fn ($q) => $q->whereDate('tanggal', '>=', $request->date('dari')))
            ->when($request->filled('sampai'), fn ($q) => $q->whereDate('tanggal', '<=', $request->date('sampai')))
            ->when($request->filled('cari'), fn ($q) => $q->where(function ($w) use ($request) {
                $cari = '%'.$request->string('cari').'%';
                $w->where('keterangan', 'like', $cari)->orWhere('nomor', 'like', $cari);
            }))
            ->orderByDesc('tanggal')->orderByDesc('id')
            ->paginate(30)->withQueryString();

        return view('kas.index', [
            'transaksi' => $transaksi,
            'daftarKas' => $daftarKas,
            'saldo' => $bukuBesar->saldoBanyak($daftarKas->pluck('akun_id')->all()),
        ]);
    }

    public function form(string $jenis)
    {
        return view('kas.form', [
            'jenis' => $jenis,
            'transaksi' => null,
        ] + $this->pilihan($jenis));
    }

    public function ubah(TransaksiKas $transaksi)
    {
        abort_if($transaksi->sudahDiposting(), 403, 'Transaksi yang sudah diposting tidak dapat diubah.');

        return view('kas.form', [
            'jenis' => $transaksi->jenis,
            'transaksi' => $transaksi,
        ] + $this->pilihan($transaksi->jenis));
    }

    public function simpan(Request $request)
    {
        $data = $this->sahkan($request);
        $this->sahkanBukti($request);

        $trx = $this->kas->buat($data);

        // Hampir semua transaksi kas langsung benar dan tidak perlu ditinjau.
        // Kotak "simpan sebagai draf" ada untuk yang sebaliknya — nota yang
        // belum lengkap, atau kasir yang belum yakin akun lawannya.
        if (! $request->boolean('draf')) {
            $this->kas->posting($trx);
        }

        return $this->lampirkanBukti($request, $trx, redirect()->route('kas.show', $trx)
            ->with('pesan', "Transaksi {$trx->nomor} tersimpan."));
    }

    public function perbarui(Request $request, TransaksiKas $transaksi)
    {
        $data = $this->sahkan($request, $transaksi->jenis);
        $this->sahkanBukti($request);

        $this->kas->ubah($transaksi, $data);

        if (! $request->boolean('draf')) {
            $this->kas->posting($transaksi);
        }

        return $this->lampirkanBukti($request, $transaksi,
            redirect()->route('kas.show', $transaksi)->with('pesan', 'Transaksi diperbarui.'));
    }

    public function show(TransaksiKas $transaksi)
    {
        $transaksi->load(['akunKas', 'akunKasTujuan', 'akunLawan', 'kontak', 'jurnal.baris.akun']);

        return view('kas.show', ['transaksi' => $transaksi]);
    }

    public function posting(TransaksiKas $transaksi)
    {
        $this->kas->posting($transaksi);

        return back()->with('pesan', "Transaksi {$transaksi->nomor} diposting ke buku besar.");
    }

    public function batal(Request $request, TransaksiKas $transaksi)
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:200']], [], ['alasan' => 'alasan pembatalan']);

        $this->kas->batalkan($transaksi, $data['alasan']);

        return back()->with('pesan', "Transaksi {$transaksi->nomor} dibatalkan.");
    }

    public function hapus(TransaksiKas $transaksi)
    {
        $nomor = $transaksi->nomor;
        $this->kas->hapus($transaksi);

        return redirect()->route('kas.index')->with('pesan', "Draf {$nomor} dihapus.");
    }

    // ---------------------------------------------------------------- privat

    private function pilihan(string $jenis): array
    {
        return [
            'daftarKas' => AkunKas::aktif()->orderByDesc('utama')->get(),
            'akunLawan' => $jenis === TransaksiKas::TRANSFER ? collect() : $this->kas->akunLawan($jenis),
            'kontak' => Kontak::aktif()->orderBy('nama')->get(),
            'saranAkun' => $this->saranAkun($jenis),
        ];
    }

    /**
     * "Ingat pemasok": untuk tiap kontak, akun lawan yang terakhir dipakai pada
     * transaksi sejenis. Formulir memakainya untuk mengusulkan "untuk apa"
     * begitu kontaknya dipilih — usulan saja, tidak pernah menimpa pilihan.
     *
     * @return array<int, int> kontak_id => akun_lawan_id
     */
    private function saranAkun(string $jenis): array
    {
        if ($jenis === TransaksiKas::TRANSFER) {
            return [];
        }

        return TransaksiKas::query()
            ->where('jenis', $jenis)
            ->where('status', '!=', TransaksiKas::DIBATALKAN)
            ->whereNotNull('kontak_id')->whereNotNull('akun_lawan_id')
            ->reorder('id', 'desc')->limit(500)
            ->get(['id', 'kontak_id', 'akun_lawan_id'])
            ->sortBy('id')              // yang terbaru menimpa yang lama
            ->pluck('akun_lawan_id', 'kontak_id')
            ->all();
    }

    /** Foto nota/bukti yang ikut dikirim bersama formulir (boleh kosong). */
    private function sahkanBukti(Request $request): void
    {
        $request->validate([
            'bukti' => ['nullable', 'file', 'max:'.(LampiranService::UKURAN_MAKSIMUM / 1024),
                'mimes:'.implode(',', array_merge(array_values(LampiranService::TIPE), ['jpeg'])),
            ],
        ], [], ['bukti' => 'foto nota']);
    }

    /**
     * Melampirkan bukti sesudah transaksinya tersimpan. Gagal melampirkan tidak
     * membatalkan transaksinya — pengguna diberi tahu dan bisa melampirkan
     * ulang dari halaman transaksi.
     */
    private function lampirkanBukti(Request $request, TransaksiKas $trx, $arah)
    {
        if (! $request->hasFile('bukti')) {
            return $arah;
        }

        try {
            app(LampiranService::class)->unggah($trx, $request->file('bukti'));
        } catch (GalatPembukuan $e) {
            return $arah->with('galat', 'Transaksi tersimpan, tetapi foto nota tidak terlampir: '.$e->getMessage());
        }

        return $arah;
    }

    private function sahkan(Request $request, ?string $jenisTetap = null): array
    {
        $jenis = $jenisTetap ?? $request->string('jenis')->toString();

        $aturan = [
            'jenis' => ['required', 'in:masuk,keluar,transfer'],
            'tanggal' => ['required', 'date'],
            'akun_kas_id' => ['required', 'exists:tenant.akun_kas,id'],
            'jumlah' => ['required', 'numeric', 'min:0.01'],
            'keterangan' => ['required', 'string', 'max:200'],
            'metode' => ['nullable', 'in:tunai,transfer,qris,kartu'],
            'referensi' => ['nullable', 'string', 'max:60'],
            'kontak_id' => ['nullable', 'exists:tenant.kontak,id'],
        ];

        $aturan += $jenis === TransaksiKas::TRANSFER
            ? ['akun_kas_tujuan_id' => ['required', 'different:akun_kas_id', 'exists:tenant.akun_kas,id']]
            : ['akun_lawan_id' => ['required', 'exists:tenant.akun,id']];

        return $request->validate($aturan, [
            'akun_kas_tujuan_id.different' => 'Tempat uang asal dan tujuan tidak boleh sama.',
        ], [
            'akun_kas_id' => 'tempat uang',
            'akun_kas_tujuan_id' => 'tempat uang tujuan',
            'akun_lawan_id' => 'untuk apa',
            'jumlah' => 'jumlah',
            'keterangan' => 'keterangan',
        ]) + ['jenis' => $jenis];
    }
}
