<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\MelampirkanBukti;
use App\Models\Akun;
use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\Pengaturan;
use App\Services\JurnalService;
use App\Services\PencatatAktivitas;
use App\Services\PersediaanService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Barang dagangan, jasa, dan kartu stoknya. */
class BarangController extends Controller
{
    use MelampirkanBukti;

    public function __construct(
        private PersediaanService $persediaan,
        private JurnalService $jurnal,
        private PencatatAktivitas $pencatat,
    ) {}

    public function index(Request $request)
    {
        $daftar = Barang::query()
            ->with('kategori')
            ->when($request->filled('kategori'), fn ($q) => $q->where('kategori_id', $request->integer('kategori')))
            ->when($request->filled('jenis'), fn ($q) => $q->where('jenis', $request->string('jenis')))
            ->when($request->boolean('menipis'), fn ($q) => $q->menipis())
            ->when($request->filled('cari'), fn ($q) => $q->where(function ($w) use ($request) {
                $cari = '%'.$request->string('cari').'%';
                $w->where('nama', 'like', $cari)->orWhere('kode', 'like', $cari)->orWhere('barcode', 'like', $cari);
            }))
            ->when(! $request->boolean('nonaktif'), fn ($q) => $q->aktif())
            ->orderBy('nama')
            ->paginate(30)->withQueryString();

        return view('barang.index', [
            'daftar' => $daftar,
            'kategori' => KategoriBarang::orderBy('nama')->get(),
            'nilaiPersediaan' => round((float) Barang::berstok()->sum('nilai_persediaan'), 2),
        ]);
    }

    public function create()
    {
        return view('barang.form', ['barang' => null] + $this->pilihan());
    }

    public function store(Request $request)
    {
        $data = $this->sahkan($request);
        $this->sahkanBukti($request);
        $barang = Barang::create($data);

        $this->pencatat->catat('dibuat', "Menambah barang {$barang->kode} — {$barang->nama}", $barang);

        return $this->lampirkanBukti($request, $barang,
            redirect()->route('barang.show', $barang)->with('pesan', "{$barang->nama} ditambahkan."));
    }

    public function show(Barang $barang)
    {
        return view('barang.show', [
            'barang' => $barang->load('kategori'),
            'kartu' => $barang->kartuStok()->orderByDesc('tanggal')->orderByDesc('id')->paginate(40),
        ]);
    }

    public function edit(Barang $barang)
    {
        return view('barang.form', ['barang' => $barang] + $this->pilihan());
    }

    public function update(Request $request, Barang $barang)
    {
        $sebelum = $barang->only(['nama', 'harga_jual']);
        $data = $this->sahkan($request, $barang);
        $this->sahkanBukti($request);
        $barang->update($data);

        $this->pencatat->catat('diubah', "Mengubah barang {$barang->kode}", $barang, $sebelum, $barang->only(['nama', 'harga_jual']));

        return $this->lampirkanBukti($request, $barang,
            redirect()->route('barang.show', $barang)->with('pesan', "{$barang->nama} diperbarui."));
    }

    public function destroy(Barang $barang)
    {
        // Barang yang sudah pernah bergerak tidak boleh hilang: kartu stoknya
        // adalah dasar harga pokok penjualan yang sudah masuk laporan.
        if ($barang->kartuStok()->exists()) {
            $barang->update(['aktif' => false]);

            $this->pencatat->catat('diubah', "Menonaktifkan barang {$barang->kode}", $barang);

            return redirect()->route('barang.index')->with('pesan',
                "{$barang->nama} dinonaktifkan, tidak dihapus — kartu stoknya masih menjadi dasar laporan.");
        }

        $nama = $barang->nama;
        app(\App\Services\LampiranService::class)->hapusUntuk($barang);
        $barang->delete();

        $this->pencatat->catat('dihapus', "Menghapus barang {$nama}");

        return redirect()->route('barang.index')->with('pesan', "{$nama} dihapus.");
    }

    /**
     * Menyesuaikan stok ke hasil hitung fisik.
     *
     * Selisihnya dibukukan sebagai Beban Selisih Persediaan lawan Persediaan.
     * Menyesuaikan stok tanpa jurnal akan membuat nilai persediaan di neraca
     * berbeda dari kartu stok, dan pemeriksaan rapikas:periksa akan menemukannya
     * — tetapi baru sesudah laporannya terlanjur dipakai.
     */
    public function sesuaikan(Request $request, Barang $barang)
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'qty_fisik' => ['required', 'numeric', 'min:0'],
            'keterangan' => ['nullable', 'string', 'max:200'],
        ], [], ['qty_fisik' => 'jumlah hasil hitung fisik']);
        $this->sahkanBukti($request);

        $keterangan = $data['keterangan'] ?: 'Penyesuaian hasil hitung fisik';
        $selisih = $this->persediaan->sesuaikan($barang, $data['tanggal'], (float) $data['qty_fisik'], $keterangan);

        if ($selisih == 0.0) {
            return back()->with('pesan', 'Stok tercatat sudah sama dengan hasil hitung fisik.'
                .($request->hasFile('bukti') ? ' Tidak ada jurnal yang dibuat, jadi fotonya tidak disimpan.' : ''));
        }

        $akunPersediaan = $barang->akunPersediaan()->id;
        $akunSelisih = Pengaturan::akun('akun_selisih_stok')->id;

        $jurnal = $this->jurnal->buatDanPosting([
            'tanggal' => $data['tanggal'],
            'jenis' => 'penyesuaian',
            'referensi' => $barang->kode,
            'keterangan' => "Penyesuaian stok {$barang->nama} — {$keterangan}",
            'sumber_jenis' => 'Barang',
            'sumber_id' => $barang->id,
        ], $selisih > 0
            ? [
                ['akun_id' => $akunPersediaan, 'debit' => $selisih, 'keterangan' => 'Stok fisik lebih banyak'],
                ['akun_id' => $akunSelisih, 'kredit' => $selisih, 'keterangan' => 'Selisih persediaan'],
            ]
            : [
                ['akun_id' => $akunSelisih, 'debit' => abs($selisih), 'keterangan' => 'Selisih persediaan'],
                ['akun_id' => $akunPersediaan, 'kredit' => abs($selisih), 'keterangan' => 'Stok fisik lebih sedikit'],
            ]);

        // Foto lembar opname menempel di jurnal penyesuaiannya.
        return $this->lampirkanBukti($request, $jurnal, back()->with('pesan',
            'Stok disesuaikan. Selisih Rp '.rupiah(abs($selisih))
            .($selisih > 0 ? ' (lebih)' : ' (kurang)').' sudah dijurnalkan.'
            .($request->hasFile('bukti') ? " Fotonya terlampir di jurnal {$jurnal->nomor}." : '')));
    }

    // ---------------------------------------------------------------- privat

    private function pilihan(): array
    {
        return [
            'kategori' => KategoriBarang::orderBy('nama')->get(),
            'akunPersediaan' => Akun::detail()->aktif()->kelompok('aset')->orderBy('kode')->get(),
            'akunPenjualan' => Akun::detail()->aktif()->kelompok(['pendapatan', 'pendapatan_lain'])->orderBy('kode')->get(),
            'akunHpp' => Akun::detail()->aktif()->kelompok(['beban_pokok', 'beban'])->orderBy('kode')->get(),
        ];
    }

    private function sahkan(Request $request, ?Barang $barang = null): array
    {
        return $request->validate([
            'kode' => ['required', 'string', 'max:30', Rule::unique('tenant.barang', 'kode')->ignore($barang?->id)],
            'barcode' => ['nullable', 'string', 'max:40'],
            'nama' => ['required', 'string', 'max:150'],
            'kategori_id' => ['nullable', 'exists:tenant.kategori_barang,id'],
            'jenis' => ['required', 'in:barang,jasa'],
            'satuan' => ['required', 'string', 'max:20'],
            'harga_jual' => ['nullable', 'numeric', 'min:0'],
            'stok_minimum' => ['nullable', 'numeric', 'min:0'],
            'akun_persediaan_id' => ['nullable', 'exists:tenant.akun,id'],
            'akun_penjualan_id' => ['nullable', 'exists:tenant.akun,id'],
            'akun_hpp_id' => ['nullable', 'exists:tenant.akun,id'],
            'kena_ppn' => ['nullable', 'boolean'],
            'aktif' => ['nullable', 'boolean'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ], [], [
            'kode' => 'kode barang',
            'nama' => 'nama barang',
            'satuan' => 'satuan',
            'harga_jual' => 'harga jual',
        ]) + [
            'kena_ppn' => $request->boolean('kena_ppn'),
            'aktif' => $request->boolean('aktif', true),
        ];
    }
}
