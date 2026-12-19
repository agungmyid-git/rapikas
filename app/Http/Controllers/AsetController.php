<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\MelampirkanBukti;
use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\AsetTetap;
use App\Models\Periode;
use App\Services\NomorService;
use App\Services\PenyusutanService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Aset tetap dan penyusutan bulanannya. */
class AsetController extends Controller
{
    use MelampirkanBukti;

    public function __construct(
        private PenyusutanService $penyusutan,
        private NomorService $nomor,
    ) {}

    public function index(Request $request)
    {
        $daftar = AsetTetap::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('cari'), fn ($q) => $q->where(function ($w) use ($request) {
                $cari = '%'.$request->string('cari').'%';
                $w->where('nama', 'like', $cari)->orWhere('kode', 'like', $cari);
            }))
            ->orderBy('kode')
            ->get();

        return view('aset.index', [
            'daftar' => $daftar,
            'periode' => Periode::where('status', Periode::TERBUKA)
                ->whereDate('tanggal_selesai', '<=', now()->endOfMonth())
                ->orderByDesc('tanggal_mulai')->get(),
            'totalPerolehan' => round((float) $daftar->where('status', 'aktif')->sum('harga_perolehan'), 2),
            'totalNilaiBuku' => round($daftar->where('status', 'aktif')->sum(fn ($a) => $a->nilaiBuku()), 2),
        ]);
    }

    public function form()
    {
        return view('aset.form', $this->pilihan());
    }

    public function show(AsetTetap $aset)
    {
        return view('aset.show', [
            'aset' => $aset->load(['penyusutan.periode', 'akunAset', 'akunAkumulasi', 'akunBeban']),
            'daftarKas' => AkunKas::aktif()->get(),
        ]);
    }

    public function simpan(Request $request)
    {
        $data = $request->validate([
            'kode' => ['nullable', 'string', 'max:30', Rule::unique('tenant.aset_tetap', 'kode')],
            'nama' => ['required', 'string', 'max:150'],
            'kategori' => ['nullable', 'string', 'max:40'],
            'tanggal_perolehan' => ['required', 'date'],
            'harga_perolehan' => ['required', 'numeric', 'min:1'],
            'nilai_residu' => ['nullable', 'numeric', 'min:0', 'lt:harga_perolehan'],
            'umur_bulan' => ['required', 'integer', 'min:1', 'max:600'],
            'akun_aset_id' => ['required', 'exists:tenant.akun,id'],
            'akun_akumulasi_id' => ['required', 'different:akun_aset_id', 'exists:tenant.akun,id'],
            'akun_beban_id' => ['required', 'exists:tenant.akun,id'],
            'akun_lawan_id' => ['required', 'exists:tenant.akun,id'],
            'keterangan' => ['nullable', 'string', 'max:200'],
        ], [
            'nilai_residu.lt' => 'Nilai residu harus lebih kecil daripada harga perolehan.',
            'akun_akumulasi_id.different' => 'Akun akumulasi penyusutan harus berbeda dari akun asetnya.',
        ], [
            'nama' => 'nama aset',
            'harga_perolehan' => 'harga perolehan',
            'umur_bulan' => 'umur manfaat',
            'akun_lawan_id' => 'sumber pembayaran',
        ]);
        $this->sahkanBukti($request);

        $akunLawan = (int) $data['akun_lawan_id'];
        unset($data['akun_lawan_id']);

        $data['kode'] = ($data['kode'] ?? null) ?: $this->nomor->berikutnya('aset', $data['tanggal_perolehan']);
        $data['metode'] = 'garis_lurus';

        $aset = $this->penyusutan->catatPerolehan($data, $akunLawan);

        return $this->lampirkanBukti($request, $aset, redirect()->route('aset.show', $aset)->with('pesan',
            "{$aset->nama} tercatat. Penyusutan Rp ".rupiah($aset->penyusutanPerBulan())
            .' per bulan akan dihitung mulai bulan depan.'));
    }

    public function susutkan(Request $request)
    {
        $data = $request->validate([
            'periode_id' => ['required', 'exists:tenant.periode,id'],
        ], [], ['periode_id' => 'periode']);

        $periode = Periode::findOrFail($data['periode_id']);
        $hasil = $this->penyusutan->jalankan($periode);

        if ($hasil['jumlah'] === 0) {
            return back()->with('pesan',
                "Tidak ada aset yang perlu disusutkan pada {$periode->nama} — "
                .'mungkin semuanya sudah dihitung, atau belum sampai bulan pertama penyusutannya.');
        }

        return back()->with('pesan',
            "Penyusutan {$periode->nama} dihitung untuk {$hasil['jumlah']} aset, "
            .'seluruhnya Rp '.rupiah($hasil['total']).'.');
    }

    public function lepas(Request $request, AsetTetap $aset)
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'nilai_pelepasan' => ['required', 'numeric', 'min:0'],
            'akun_kas_id' => ['nullable', 'required_unless:nilai_pelepasan,0', 'exists:tenant.akun_kas,id'],
            'keterangan' => ['nullable', 'string', 'max:200'],
        ], [
            'akun_kas_id.required_unless' => 'Sebutkan uang hasil pelepasan diterima di kas atau rekening yang mana.',
        ], ['nilai_pelepasan' => 'nilai pelepasan']);

        $this->penyusutan->lepas(
            $aset,
            $data['tanggal'],
            (float) $data['nilai_pelepasan'],
            $data['akun_kas_id'] ?? null,
            $data['keterangan'] ?? '',
        );

        return back()->with('pesan', "{$aset->nama} dicatat sebagai dilepas.");
    }

    private function pilihan(): array
    {
        return [
            'akunAset' => Akun::detail()->aktif()->where('sub_kelompok', 'aset_tetap')->where('kontra', false)->orderBy('kode')->get(),
            'akunAkumulasi' => Akun::detail()->aktif()->where('sub_kelompok', 'aset_tetap')->where('kontra', true)->orderBy('kode')->get(),
            'akunBeban' => Akun::detail()->aktif()->kelompok('beban')->orderBy('kode')->get(),

            // Sumber pembayaran: kas, bank, atau utang kalau asetnya dicicil.
            'akunLawan' => Akun::detail()->aktif()->kelompok(['aset', 'kewajiban'])->orderBy('kode')->get(),
        ];
    }
}
