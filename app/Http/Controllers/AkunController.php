<?php

namespace App\Http\Controllers;

use App\Models\Akun;
use App\Services\BukuBesarService;
use App\Services\Exceptions\GalatPembukuan;
use App\Services\PencatatAktivitas;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Bagan akun.
 *
 * UMKM boleh menambah akun sendiri — tiap usaha punya pos biaya yang khas, dan
 * memaksa semuanya masuk "Beban Lain-lain" membuat laporan tidak berguna.
 * Yang tidak boleh diubah adalah kelompok dan saldo normal akun yang sudah
 * dipakai, sebab mengubahnya membalik tanda seluruh saldo lama sekaligus.
 */
class AkunController extends Controller
{
    public function __construct(private PencatatAktivitas $pencatat) {}

    public function index(Request $request, BukuBesarService $bukuBesar)
    {
        $akun = Akun::query()
            ->when($request->filled('kelompok'), fn ($q) => $q->where('kelompok', $request->string('kelompok')))
            ->when($request->filled('cari'), fn ($q) => $q->where(function ($w) use ($request) {
                $cari = '%'.$request->string('cari').'%';
                $w->where('nama', 'like', $cari)->orWhere('kode', 'like', $cari);
            }))
            ->when(! $request->boolean('nonaktif'), fn ($q) => $q->aktif())
            ->orderBy('kode')
            ->get();

        return view('akun.index', [
            'akun' => $akun,
            'saldo' => $bukuBesar->saldoBanyak($akun->where('detail', true)->pluck('id')->all()),
        ]);
    }

    public function create()
    {
        return view('akun.form', ['akun' => null, 'induk' => $this->induk()]);
    }

    public function store(Request $request)
    {
        $akun = Akun::create($this->sahkan($request));

        $this->pencatat->catat('dibuat', "Menambah akun {$akun->label()}", $akun);

        return redirect()->route('akun.index')->with('pesan', "Akun {$akun->label()} ditambahkan.");
    }

    public function edit(Akun $akun)
    {
        return view('akun.form', [
            'akun' => $akun,
            'induk' => $this->induk($akun),
            'terpakai' => $akun->baris()->exists(),
        ]);
    }

    public function update(Request $request, Akun $akun)
    {
        $terpakai = $akun->baris()->exists();
        $data = $this->sahkan($request, $akun);

        if ($terpakai) {
            // Kelompok menentukan laporan mana yang memuat akun ini, dan saldo
            // normal menentukan tandanya. Mengubah keduanya setelah ada mutasi
            // akan menggeser seluruh saldo lama tanpa satu pun jurnal koreksi.
            if ($data['kelompok'] !== $akun->kelompok || $data['saldo_normal'] !== $akun->saldo_normal) {
                throw new GalatPembukuan(
                    "Akun {$akun->label()} sudah dipakai bertransaksi, sehingga kelompok dan saldo normalnya "
                    .'tidak dapat diubah. Nonaktifkan akun ini dan buatlah akun baru bila memang keliru.'
                );
            }

            if (! $data['detail']) {
                throw new GalatPembukuan(
                    "Akun {$akun->label()} sudah memuat transaksi, sehingga tidak dapat dijadikan akun induk."
                );
            }
        }

        $sebelum = $akun->only(['kode', 'nama', 'aktif']);
        $akun->update($data);

        $this->pencatat->catat('diubah', "Mengubah akun {$akun->label()}", $akun, $sebelum, $akun->only(['kode', 'nama', 'aktif']));

        return redirect()->route('akun.index')->with('pesan', "Akun {$akun->label()} diperbarui.");
    }

    public function destroy(Akun $akun)
    {
        if ($akun->sistem) {
            throw new GalatPembukuan(
                "Akun {$akun->label()} adalah akun bawaan yang ditunjuk oleh modul lain. "
                .'Ia boleh dinonaktifkan, tetapi tidak boleh dihapus.'
            );
        }

        if ($akun->baris()->exists() || $akun->anak()->exists()) {
            $akun->update(['aktif' => false]);

            return back()->with('pesan', "Akun {$akun->label()} dinonaktifkan karena sudah dipakai.");
        }

        $label = $akun->label();
        $akun->delete();

        $this->pencatat->catat('dihapus', "Menghapus akun {$label}");

        return back()->with('pesan', "Akun {$label} dihapus.");
    }

    // ---------------------------------------------------------------- privat

    private function induk(?Akun $kecuali = null)
    {
        return Akun::where('detail', false)
            ->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali->id))
            ->orderBy('kode')->get();
    }

    private function sahkan(Request $request, ?Akun $akun = null): array
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:20', 'regex:/^[0-9A-Za-z.\-]+$/', Rule::unique('tenant.akun', 'kode')->ignore($akun?->id)],
            'nama' => ['required', 'string', 'max:150'],
            'induk_id' => ['nullable', 'exists:tenant.akun,id'],
            'kelompok' => ['required', 'in:'.implode(',', array_keys(Akun::KELOMPOK))],
            'sub_kelompok' => ['nullable', 'in:'.implode(',', array_keys(Akun::SUB_KELOMPOK))],
            'saldo_normal' => ['required', 'in:D,K'],
            'detail' => ['nullable', 'boolean'],
            'kontra' => ['nullable', 'boolean'],
            'aktif' => ['nullable', 'boolean'],
            'nama_awam' => ['nullable', 'string', 'max:150'],
            'keterangan' => ['nullable', 'string', 'max:200'],
        ], [
            'kode.regex' => 'Kode akun hanya boleh memuat angka, huruf, titik, dan tanda hubung.',
        ], ['kode' => 'kode akun', 'nama' => 'nama akun', 'saldo_normal' => 'saldo normal']);

        $induk = $data['induk_id'] ? Akun::find($data['induk_id']) : null;

        return $data + [
            'detail' => $request->boolean('detail', true),
            'kontra' => $request->boolean('kontra'),
            'aktif' => $request->boolean('aktif', true),
            'level' => $induk ? $induk->level + 1 : 1,
            'sistem' => $akun?->sistem ?? false,
        ];
    }
}
