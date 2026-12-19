<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\MelampirkanBukti;
use App\Models\AkunKas;
use App\Models\Barang;
use App\Models\Kontak;
use App\Models\Penjualan;
use App\Models\PenjualanBaris;
use App\Services\PenjualanService;
use Illuminate\Http\Request;

class PenjualanController extends Controller
{
    use MelampirkanBukti;

    public function __construct(private PenjualanService $penjualan) {}

    public function index(Request $request)
    {
        $daftar = Penjualan::query()
            ->with('kontak')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->string('bayar')->toString() === 'belum', fn ($q) => $q->belumLunas())
            ->when($request->filled('kontak'), fn ($q) => $q->where('kontak_id', $request->integer('kontak')))
            ->when($request->filled('dari'), fn ($q) => $q->whereDate('tanggal', '>=', $request->date('dari')))
            ->when($request->filled('sampai'), fn ($q) => $q->whereDate('tanggal', '<=', $request->date('sampai')))
            ->when($request->filled('cari'), fn ($q) => $q->where('nomor', 'like', '%'.$request->string('cari').'%'))
            ->orderByDesc('tanggal')->orderByDesc('id')
            ->paginate(30)->withQueryString();

        return view('penjualan.index', [
            'daftar' => $daftar,
            'kontak' => Kontak::pelanggan()->aktif()->orderBy('nama')->get(),
        ]);
    }

    public function form()
    {
        return view('penjualan.form', ['dokumen' => null] + $this->pilihan());
    }

    public function ubah(Penjualan $dokumen)
    {
        abort_unless($dokumen->draf(), 403, 'Faktur yang sudah diposting tidak dapat diubah.');

        $dokumen->load('baris.barang');

        return view('penjualan.form', ['dokumen' => $dokumen] + $this->pilihan());
    }

    public function simpan(Request $request)
    {
        [$data, $baris] = $this->sahkan($request);
        $this->sahkanBukti($request);

        $faktur = $this->penjualan->buat($data, $baris);

        if (! $request->boolean('draf')) {
            $this->penjualan->posting($faktur);
        }

        return $this->lampirkanBukti($request, $faktur, redirect()->route('penjualan.show', $faktur)
            ->with('pesan', "Faktur {$faktur->nomor} tersimpan."));
    }

    public function perbarui(Request $request, Penjualan $dokumen)
    {
        [$data, $baris] = $this->sahkan($request);
        $this->sahkanBukti($request);

        $this->penjualan->ubah($dokumen, $data, $baris);

        if (! $request->boolean('draf')) {
            $this->penjualan->posting($dokumen);
        }

        return $this->lampirkanBukti($request, $dokumen,
            redirect()->route('penjualan.show', $dokumen)->with('pesan', 'Faktur diperbarui.'));
    }

    public function show(Penjualan $dokumen)
    {
        $dokumen->load(['baris.barang', 'kontak', 'akunKas', 'jurnal.baris.akun', 'alokasi.pembayaran', 'retur']);

        return view('penjualan.show', ['dokumen' => $dokumen]);
    }

    public function cetak(Penjualan $dokumen)
    {
        $dokumen->load(['baris', 'kontak']);

        return view('penjualan.cetak', ['dokumen' => $dokumen]);
    }

    public function posting(Penjualan $dokumen)
    {
        $this->penjualan->posting($dokumen);

        return back()->with('pesan', "Faktur {$dokumen->nomor} diposting. Stok dan buku besar sudah diperbarui.");
    }

    public function batal(Request $request, Penjualan $dokumen)
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:200']], [], ['alasan' => 'alasan pembatalan']);

        $this->penjualan->batalkan($dokumen, $data['alasan']);

        return back()->with('pesan', "Faktur {$dokumen->nomor} dibatalkan dan stoknya dikembalikan.");
    }

    public function hapus(Penjualan $dokumen)
    {
        $nomor = $dokumen->nomor;
        $this->penjualan->hapus($dokumen);

        return redirect()->route('penjualan.index')->with('pesan', "Draf {$nomor} dihapus.");
    }

    // ---------------------------------------------------------------- privat

    private function pilihan(): array
    {
        return [
            'kontak' => Kontak::pelanggan()->aktif()->orderBy('nama')->get(),
            'barang' => Barang::aktif()->orderBy('nama')->get(),
            'daftarKas' => AkunKas::aktif()->orderByDesc('utama')->get(),
            'akunPendapatan' => $this->penjualan->akunPendapatan(),
            'saranAkun' => $this->saranAkun(),
        ];
    }

    /**
     * "Ingat pelanggan": untuk tiap pelanggan, akun pendapatan yang terakhir
     * dipakai pada baris bebas (bukan barang dagangan).
     *
     * @return array<int, int> kontak_id => akun_id
     */
    private function saranAkun(): array
    {
        return PenjualanBaris::query()
            ->join('penjualan', 'penjualan.id', '=', 'penjualan_baris.penjualan_id')
            ->where('penjualan.status', '!=', Penjualan::DIBATALKAN)
            ->whereNotNull('penjualan.kontak_id')
            ->whereNull('penjualan_baris.barang_id')
            ->whereNotNull('penjualan_baris.akun_id')
            ->reorder('penjualan_baris.id', 'desc')->limit(500)
            ->get(['penjualan_baris.id', 'penjualan.kontak_id', 'penjualan_baris.akun_id'])
            ->sortBy('id')
            ->pluck('akun_id', 'kontak_id')
            ->all();
    }

    /** @return array{0:array,1:array} */
    private function sahkan(Request $request): array
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'cara_bayar' => ['required', 'in:tunai,kredit'],
            'kontak_id' => ['nullable', 'required_if:cara_bayar,kredit', 'exists:tenant.kontak,id'],
            'akun_kas_id' => ['nullable', 'required_if:cara_bayar,tunai', 'exists:tenant.akun_kas,id'],
            'jatuh_tempo' => ['nullable', 'date', 'after_or_equal:tanggal'],
            'diskon' => ['nullable', 'numeric', 'min:0'],
            'biaya_kirim' => ['nullable', 'numeric', 'min:0'],
            'referensi' => ['nullable', 'string', 'max:60'],
            'keterangan' => ['nullable', 'string', 'max:200'],

            'baris' => ['required', 'array', 'min:1'],
            'baris.*.barang_id' => ['nullable', 'exists:tenant.barang,id'],
            'baris.*.akun_id' => ['nullable', 'exists:tenant.akun,id'],
            'baris.*.deskripsi' => ['nullable', 'string', 'max:200'],
            'baris.*.qty' => ['nullable', 'numeric', 'min:0'],
            'baris.*.harga' => ['nullable', 'numeric', 'min:0'],
            'baris.*.diskon_persen' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], [
            'kontak_id.required_if' => 'Penjualan kredit harus menyebutkan pelanggannya.',
            'akun_kas_id.required_if' => 'Sebutkan uangnya diterima di kas atau rekening yang mana.',
            'jatuh_tempo.after_or_equal' => 'Jatuh tempo tidak boleh mendahului tanggal faktur.',
        ], ['baris' => 'baris barang']);

        $baris = $data['baris'];
        unset($data['baris']);

        return [$data, $baris];
    }
}
