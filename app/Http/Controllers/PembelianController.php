<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\MelampirkanBukti;
use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\Barang;
use App\Models\Kontak;
use App\Models\Pembelian;
use App\Models\PembelianBaris;
use App\Services\PembelianService;
use Illuminate\Http\Request;

class PembelianController extends Controller
{
    use MelampirkanBukti;

    public function __construct(private PembelianService $pembelian) {}

    public function index(Request $request)
    {
        $daftar = Pembelian::query()
            ->with('kontak')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->string('bayar')->toString() === 'belum', fn ($q) => $q->belumLunas())
            ->when($request->filled('kontak'), fn ($q) => $q->where('kontak_id', $request->integer('kontak')))
            ->when($request->filled('dari'), fn ($q) => $q->whereDate('tanggal', '>=', $request->date('dari')))
            ->when($request->filled('sampai'), fn ($q) => $q->whereDate('tanggal', '<=', $request->date('sampai')))
            ->when($request->filled('cari'), fn ($q) => $q->where(function ($w) use ($request) {
                $cari = '%'.$request->string('cari').'%';
                $w->where('nomor', 'like', $cari)->orWhere('referensi', 'like', $cari);
            }))
            ->orderByDesc('tanggal')->orderByDesc('id')
            ->paginate(30)->withQueryString();

        return view('pembelian.index', [
            'daftar' => $daftar,
            'kontak' => Kontak::pemasok()->aktif()->orderBy('nama')->get(),
        ]);
    }

    public function form()
    {
        return view('pembelian.form', ['dokumen' => null] + $this->pilihan());
    }

    public function ubah(Pembelian $dokumen)
    {
        abort_unless($dokumen->draf(), 403, 'Tagihan yang sudah diposting tidak dapat diubah.');

        $dokumen->load('baris.barang');

        return view('pembelian.form', ['dokumen' => $dokumen] + $this->pilihan());
    }

    public function simpan(Request $request)
    {
        [$data, $baris] = $this->sahkan($request);
        $this->sahkanBukti($request);

        $tagihan = $this->pembelian->buat($data, $baris);

        if (! $request->boolean('draf')) {
            $this->pembelian->posting($tagihan);
        }

        return $this->lampirkanBukti($request, $tagihan, redirect()->route('pembelian.show', $tagihan)
            ->with('pesan', "Tagihan {$tagihan->nomor} tersimpan."));
    }

    public function perbarui(Request $request, Pembelian $dokumen)
    {
        [$data, $baris] = $this->sahkan($request);
        $this->sahkanBukti($request);

        $this->pembelian->ubah($dokumen, $data, $baris);

        if (! $request->boolean('draf')) {
            $this->pembelian->posting($dokumen);
        }

        return $this->lampirkanBukti($request, $dokumen,
            redirect()->route('pembelian.show', $dokumen)->with('pesan', 'Tagihan diperbarui.'));
    }

    public function show(Pembelian $dokumen)
    {
        $dokumen->load(['baris.barang', 'kontak', 'akunKas', 'jurnal.baris.akun', 'alokasi.pembayaran', 'retur']);

        return view('pembelian.show', ['dokumen' => $dokumen]);
    }

    public function cetak(Pembelian $dokumen)
    {
        $dokumen->load(['baris', 'kontak']);

        return view('pembelian.cetak', ['dokumen' => $dokumen]);
    }

    public function posting(Pembelian $dokumen)
    {
        $this->pembelian->posting($dokumen);

        return back()->with('pesan', "Tagihan {$dokumen->nomor} diposting. Stok dan buku besar sudah diperbarui.");
    }

    public function batal(Request $request, Pembelian $dokumen)
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:200']], [], ['alasan' => 'alasan pembatalan']);

        $this->pembelian->batalkan($dokumen, $data['alasan']);

        return back()->with('pesan', "Tagihan {$dokumen->nomor} dibatalkan.");
    }

    public function hapus(Pembelian $dokumen)
    {
        $nomor = $dokumen->nomor;
        $this->pembelian->hapus($dokumen);

        return redirect()->route('pembelian.index')->with('pesan', "Draf {$nomor} dihapus.");
    }

    // ---------------------------------------------------------------- privat

    private function pilihan(): array
    {
        return [
            'kontak' => Kontak::pemasok()->aktif()->orderBy('nama')->get(),
            'barang' => Barang::aktif()->orderBy('nama')->get(),
            'daftarKas' => AkunKas::aktif()->orderByDesc('utama')->get(),

            // Baris pembelian yang bukan barang dagangan langsung menjadi beban
            // atau aset — misalnya membeli etalase, atau membayar jasa servis.
            'akunBeban' => Akun::detail()->aktif()
                ->kelompok(['beban', 'beban_pokok', 'beban_lain', 'aset'])
                ->orderBy('kode')->get(),
            'saranAkun' => $this->saranAkun(),
        ];
    }

    /**
     * "Ingat pemasok": untuk tiap pemasok, akun beban/aset yang terakhir dipakai
     * pada baris pembelian yang bukan barang dagangan.
     *
     * @return array<int, int> kontak_id => akun_id
     */
    private function saranAkun(): array
    {
        return PembelianBaris::query()
            ->join('pembelian', 'pembelian.id', '=', 'pembelian_baris.pembelian_id')
            ->where('pembelian.status', '!=', Pembelian::DIBATALKAN)
            ->whereNotNull('pembelian.kontak_id')
            ->whereNull('pembelian_baris.barang_id')
            ->whereNotNull('pembelian_baris.akun_id')
            ->reorder('pembelian_baris.id', 'desc')->limit(500)
            ->get(['pembelian_baris.id', 'pembelian.kontak_id', 'pembelian_baris.akun_id'])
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
            'kontak_id.required_if' => 'Pembelian kredit harus menyebutkan pemasoknya.',
            'akun_kas_id.required_if' => 'Sebutkan uangnya dibayar dari kas atau rekening yang mana.',
            'jatuh_tempo.after_or_equal' => 'Jatuh tempo tidak boleh mendahului tanggal tagihan.',
        ], ['baris' => 'baris barang']);

        $baris = $data['baris'];
        unset($data['baris']);

        return [$data, $baris];
    }
}
