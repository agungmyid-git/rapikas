<?php

namespace App\Http\Controllers;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Services\BukuBesarService;
use App\Services\PencatatAktivitas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Tempat uang disimpan: laci kasir, rekening bank, dompet digital. */
class AkunKasController extends Controller
{
    public function __construct(private PencatatAktivitas $pencatat) {}

    public function index(BukuBesarService $bukuBesar)
    {
        $daftar = AkunKas::with('akun')->orderByDesc('utama')->orderBy('nama')->get();

        return view('akun-kas.index', [
            'daftar' => $daftar,
            'saldo' => $bukuBesar->saldoBanyak($daftar->pluck('akun_id')->all()),
        ]);
    }

    public function create()
    {
        return view('akun-kas.form', ['akunKas' => null, 'akun' => $this->akunTersedia()]);
    }

    public function store(Request $request)
    {
        $kas = DB::connection('tenant')->transaction(function () use ($request) {
            $data = $this->sahkan($request);
            $kas = AkunKas::create($data);
            $this->tetapkanUtama($kas);

            return $kas;
        });

        $this->pencatat->catat('dibuat', "Menambah tempat uang {$kas->nama}", $kas);

        return redirect()->route('akun-kas.index')->with('pesan', "{$kas->nama} ditambahkan.");
    }

    public function edit(AkunKas $akunKas)
    {
        return view('akun-kas.form', [
            'akunKas' => $akunKas,
            'akun' => $this->akunTersedia($akunKas),
        ]);
    }

    public function update(Request $request, AkunKas $akunKas)
    {
        DB::connection('tenant')->transaction(function () use ($request, $akunKas) {
            $akunKas->update($this->sahkan($request, $akunKas));
            $this->tetapkanUtama($akunKas);
        });

        $this->pencatat->catat('diubah', "Mengubah tempat uang {$akunKas->nama}", $akunKas);

        return redirect()->route('akun-kas.index')->with('pesan', "{$akunKas->nama} diperbarui.");
    }

    public function destroy(AkunKas $akunKas)
    {
        if ($akunKas->akun->baris()->exists()) {
            $akunKas->update(['aktif' => false]);

            return back()->with('pesan',
                "{$akunKas->nama} dinonaktifkan, tidak dihapus — mutasinya masih ada di buku besar.");
        }

        $nama = $akunKas->nama;
        $akunKas->delete();

        $this->pencatat->catat('dihapus', "Menghapus tempat uang {$nama}");

        return back()->with('pesan', "{$nama} dihapus.");
    }

    // ---------------------------------------------------------------- privat

    /**
     * Akun buku besar yang boleh ditunjuk.
     *
     * Hanya akun aset lancar yang belum dipakai tempat uang lain: satu akun
     * mewakili satu tempat uang, supaya mutasinya tidak tercampur.
     */
    private function akunTersedia(?AkunKas $kecuali = null)
    {
        $terpakai = AkunKas::when($kecuali, fn ($q) => $q->whereKeyNot($kecuali->id))->pluck('akun_id');

        return Akun::detail()->aktif()
            ->where('sub_kelompok', 'aset_lancar')
            ->whereNotIn('id', $terpakai)
            ->orderBy('kode')->get();
    }

    /** Hanya boleh ada satu tempat uang utama; yang lain diturunkan. */
    private function tetapkanUtama(AkunKas $kas): void
    {
        if ($kas->utama) {
            AkunKas::whereKeyNot($kas->id)->update(['utama' => false]);
        }
    }

    private function sahkan(Request $request, ?AkunKas $kas = null): array
    {
        return $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'jenis' => ['required', 'in:kas,bank,ewallet'],
            'akun_id' => ['required', 'exists:tenant.akun,id', Rule::unique('tenant.akun_kas', 'akun_id')->ignore($kas?->id)],
            'bank' => ['nullable', 'string', 'max:60'],
            'no_rekening' => ['nullable', 'string', 'max:40'],
            'atas_nama' => ['nullable', 'string', 'max:150'],
            'utama' => ['nullable', 'boolean'],
            'aktif' => ['nullable', 'boolean'],
        ], [
            'akun_id.unique' => 'Akun itu sudah dipakai tempat uang lain. Satu akun hanya boleh mewakili satu tempat uang.',
        ], ['nama' => 'nama', 'akun_id' => 'akun buku besar']) + [
            'utama' => $request->boolean('utama'),
            'aktif' => $request->boolean('aktif', true),
        ];
    }
}
