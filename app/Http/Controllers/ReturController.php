<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\MelampirkanBukti;
use App\Models\AkunKas;
use App\Models\Pembelian;
use App\Models\Penjualan;
use App\Models\ReturPembelian;
use App\Models\ReturPenjualan;
use App\Services\Exceptions\GalatPembukuan;
use App\Services\ReturPembelianService;
use App\Services\ReturPenjualanService;
use Illuminate\Http\Request;

/**
 * Retur penjualan dan retur pembelian.
 *
 * Keduanya ditangani satu kelas karena alurnya sama persis dari sisi pemakai:
 * buka dokumen asalnya, sebutkan barang apa dan berapa yang kembali, lalu
 * tentukan apakah tagihannya yang dipotong atau uangnya yang berpindah. Yang
 * berbeda hanya arah jurnalnya, dan itu urusan service masing-masing.
 *
 * Retur selalu dimulai dari dokumen asalnya, tidak pernah dari daftar kosong.
 * Tanpa dokumen asal, harga pokok barang yang kembali tidak diketahui dan tidak
 * ada batas berapa banyak yang boleh dikembalikan.
 */
class ReturController extends Controller
{
    use MelampirkanBukti;

    public function __construct(
        private ReturPenjualanService $returJual,
        private ReturPembelianService $returBeli,
    ) {}

    /** Daftar retur, satu halaman untuk kedua arah. */
    public function index(Request $request)
    {
        $jenis = $request->string('jenis')->toString() === 'pembelian' ? 'pembelian' : 'penjualan';

        $daftar = ($jenis === 'penjualan'
            ? ReturPenjualan::with(['kontak', 'penjualan'])
            : ReturPembelian::with(['kontak', 'pembelian']))
            ->when($request->filled('dari'), fn ($q) => $q->whereDate('tanggal', '>=', $request->date('dari')))
            ->when($request->filled('sampai'), fn ($q) => $q->whereDate('tanggal', '<=', $request->date('sampai')))
            ->when($request->filled('cari'), fn ($q) => $q->where(function ($w) use ($request) {
                $cari = '%'.$request->string('cari').'%';
                $w->where('nomor', 'like', $cari)->orWhere('alasan', 'like', $cari);
            }))
            ->orderByDesc('tanggal')->orderByDesc('id')
            ->paginate(30)->withQueryString();

        return view('retur.index', ['jenis' => $jenis, 'daftar' => $daftar]);
    }

    // ------------------------------------------------------------- penjualan

    public function formPenjualan(Penjualan $dokumen)
    {
        $this->pastikanDapatDiretur($dokumen);

        $dokumen->load('baris.barang');

        return view('retur.form', [
            'jenis' => 'penjualan',
            'dokumen' => $dokumen,
            'sisa' => $this->returJual->sisaDapatDiretur($dokumen),
            'daftarKas' => AkunKas::aktif()->orderByDesc('utama')->get(),
        ]);
    }

    public function simpanPenjualan(Request $request, Penjualan $dokumen)
    {
        $data = $this->sahkan($request);

        $retur = $this->returJual->buat($dokumen, $data, $data['baris']);

        return $this->lampirkanBukti($request, $retur, redirect()->route('retur.jual.show', $retur)
            ->with('pesan', "Retur {$retur->nomor} tercatat. Stok dan buku besar sudah diperbarui."));
    }

    public function showPenjualan(ReturPenjualan $retur)
    {
        $retur->load(['baris.barang', 'kontak', 'akunKas', 'penjualan', 'jurnal.baris.akun']);

        return view('retur.show', ['jenis' => 'penjualan', 'retur' => $retur, 'asal' => $retur->penjualan]);
    }

    public function batalPenjualan(Request $request, ReturPenjualan $retur)
    {
        $this->returJual->batalkan($retur, $this->alasan($request));

        return back()->with('pesan', "Retur {$retur->nomor} dibatalkan. Stok dan sisa tagihannya dipulihkan.");
    }

    // ------------------------------------------------------------- pembelian

    public function formPembelian(Pembelian $dokumen)
    {
        $this->pastikanDapatDiretur($dokumen);

        $dokumen->load('baris.barang');

        return view('retur.form', [
            'jenis' => 'pembelian',
            'dokumen' => $dokumen,
            'sisa' => $this->returBeli->sisaDapatDiretur($dokumen),
            'daftarKas' => AkunKas::aktif()->orderByDesc('utama')->get(),
        ]);
    }

    public function simpanPembelian(Request $request, Pembelian $dokumen)
    {
        $data = $this->sahkan($request);

        $retur = $this->returBeli->buat($dokumen, $data, $data['baris']);

        return $this->lampirkanBukti($request, $retur, redirect()->route('retur.beli.show', $retur)
            ->with('pesan', "Retur {$retur->nomor} tercatat. Stok dan buku besar sudah diperbarui."));
    }

    public function showPembelian(ReturPembelian $retur)
    {
        $retur->load(['baris.barang', 'kontak', 'akunKas', 'pembelian', 'jurnal.baris.akun']);

        return view('retur.show', ['jenis' => 'pembelian', 'retur' => $retur, 'asal' => $retur->pembelian]);
    }

    public function batalPembelian(Request $request, ReturPembelian $retur)
    {
        $this->returBeli->batalkan($retur, $this->alasan($request));

        return back()->with('pesan', "Retur {$retur->nomor} dibatalkan. Stok dan sisa utangnya dipulihkan.");
    }

    // ---------------------------------------------------------------- privat

    private function pastikanDapatDiretur(Penjualan|Pembelian $dokumen): void
    {
        if (! $dokumen->sudahDiposting()) {
            throw new GalatPembukuan(
                "Dokumen {$dokumen->nomor} belum diposting, sehingga belum ada yang bisa diretur."
            );
        }
    }

    private function sahkan(Request $request): array
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'alasan' => ['required', 'string', 'max:200'],
            'cara_kembali' => ['required', 'in:potong_tagihan,uang_kembali'],
            'akun_kas_id' => ['nullable', 'required_if:cara_kembali,uang_kembali', 'exists:tenant.akun_kas,id'],
            'baris' => ['required', 'array', 'min:1'],
            'baris.*.baris_id' => ['required', 'integer'],
            'baris.*.qty' => ['nullable', 'numeric', 'min:0'],
        ], [
            'akun_kas_id.required_if' => 'Sebutkan uangnya berpindah lewat kas atau rekening yang mana.',
        ], [
            'alasan' => 'alasan retur',
            'cara_kembali' => 'cara pengembalian',
            'baris' => 'barang yang diretur',
        ]);

        $this->sahkanBukti($request);

        // Baris tanpa kuantitas dibuang di sini supaya service tidak perlu
        // mengurus bentuk masukan dari formulir.
        $data['baris'] = array_values(array_filter(
            $data['baris'],
            fn ($b) => (float) ($b['qty'] ?? 0) > 0,
        ));

        if ($data['baris'] === []) {
            throw new GalatPembukuan('Isikan kuantitas pada barang yang dikembalikan.');
        }

        return $data;
    }

    private function alasan(Request $request): string
    {
        return $request->validate(
            ['alasan' => ['required', 'string', 'max:200']],
            [],
            ['alasan' => 'alasan pembatalan'],
        )['alasan'];
    }
}
