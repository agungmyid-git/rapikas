<?php

namespace App\Http\Controllers;

use App\Models\Kontak;
use App\Services\PencatatAktivitas;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Pelanggan dan pemasok. */
class KontakController extends Controller
{
    public function __construct(private PencatatAktivitas $pencatat) {}

    public function index(Request $request)
    {
        $daftar = Kontak::query()
            ->when($request->filled('jenis'), fn ($q) => $q->where(function ($w) use ($request) {
                $w->where('jenis', $request->string('jenis'))->orWhere('jenis', 'keduanya');
            }))
            ->when($request->filled('cari'), fn ($q) => $q->where(function ($w) use ($request) {
                $cari = '%'.$request->string('cari').'%';
                $w->where('nama', 'like', $cari)->orWhere('kode', 'like', $cari)->orWhere('telepon', 'like', $cari);
            }))
            ->when(! $request->boolean('nonaktif'), fn ($q) => $q->aktif())
            ->orderBy('nama')
            ->paginate(30)->withQueryString();

        return view('kontak.index', ['daftar' => $daftar]);
    }

    public function create()
    {
        return view('kontak.form', ['kontak' => null]);
    }

    public function store(Request $request)
    {
        $kontak = Kontak::create($this->sahkan($request));

        $this->pencatat->catat('dibuat', "Menambah kontak {$kontak->nama}", $kontak);

        return redirect()->route('kontak.index')->with('pesan', "{$kontak->nama} ditambahkan.");
    }

    public function edit(Kontak $kontak)
    {
        return view('kontak.form', ['kontak' => $kontak]);
    }

    public function update(Request $request, Kontak $kontak)
    {
        $sebelum = $kontak->only(['nama', 'jenis', 'telepon']);
        $kontak->update($this->sahkan($request, $kontak));

        $this->pencatat->catat('diubah', "Mengubah kontak {$kontak->nama}", $kontak, $sebelum, $kontak->only(['nama', 'jenis', 'telepon']));

        return redirect()->route('kontak.index')->with('pesan', "{$kontak->nama} diperbarui.");
    }

    /**
     * Menonaktifkan, bukan menghapus.
     *
     * Kontak yang pernah dipakai melekat pada faktur dan baris jurnal. Kalau ia
     * hilang, laporan umur piutang tahun lalu berhenti bisa menyebut kepada
     * siapa piutang itu ditagihkan.
     */
    public function destroy(Kontak $kontak)
    {
        if ($kontak->penjualan()->exists() || $kontak->pembelian()->exists()) {
            $kontak->update(['aktif' => false]);

            $this->pencatat->catat('diubah', "Menonaktifkan kontak {$kontak->nama}", $kontak);

            return back()->with('pesan',
                "{$kontak->nama} dinonaktifkan, tidak dihapus — namanya masih dipakai oleh transaksi lama.");
        }

        $nama = $kontak->nama;
        $kontak->delete();

        $this->pencatat->catat('dihapus', "Menghapus kontak {$nama}");

        return back()->with('pesan', "{$nama} dihapus.");
    }

    private function sahkan(Request $request, ?Kontak $kontak = null): array
    {
        return $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'kode' => ['nullable', 'string', 'max:20', Rule::unique('tenant.kontak', 'kode')->ignore($kontak?->id)],
            'jenis' => ['required', 'in:'.implode(',', array_keys(Kontak::JENIS))],
            'nama_kontak' => ['nullable', 'string', 'max:150'],
            'telepon' => ['nullable', 'string', 'max:25'],
            'email' => ['nullable', 'email', 'max:150'],
            'npwp' => ['nullable', 'string', 'max:25'],
            'alamat' => ['nullable', 'string', 'max:200'],
            'kota' => ['nullable', 'string', 'max:60'],
            'batas_piutang' => ['nullable', 'numeric', 'min:0'],
            'tempo_hari' => ['nullable', 'integer', 'min:0', 'max:365'],
            'aktif' => ['nullable', 'boolean'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ], [], [
            'nama' => 'nama',
            'batas_piutang' => 'batas piutang',
            'tempo_hari' => 'tempo pembayaran',
        ]) + ['aktif' => $request->boolean('aktif', true)];
    }
}
