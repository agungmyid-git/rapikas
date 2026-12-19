<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\MelampirkanBukti;
use App\Models\Akun;
use App\Models\Jurnal;
use App\Models\Kontak;
use App\Services\JurnalService;
use Illuminate\Http\Request;

/**
 * Jurnal umum.
 *
 * Sebagian besar UMKM tidak akan pernah membuka halaman ini — hampir semua
 * jurnal terbentuk sendiri dari faktur, kas, dan pembayaran. Ia disediakan
 * untuk penyesuaian yang tidak punya dokumennya sendiri: pemakaian
 * perlengkapan, sewa dibayar di muka yang jatuh temponya tiba, koreksi.
 */
class JurnalController extends Controller
{
    use MelampirkanBukti;

    public function __construct(private JurnalService $jurnal) {}

    public function index(Request $request)
    {
        $daftar = Jurnal::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('jenis'), fn ($q) => $q->where('jenis', $request->string('jenis')))
            ->when($request->filled('dari'), fn ($q) => $q->whereDate('tanggal', '>=', $request->date('dari')))
            ->when($request->filled('sampai'), fn ($q) => $q->whereDate('tanggal', '<=', $request->date('sampai')))
            ->when($request->filled('cari'), fn ($q) => $q->where(function ($w) use ($request) {
                $cari = '%'.$request->string('cari').'%';
                $w->where('nomor', 'like', $cari)->orWhere('keterangan', 'like', $cari)->orWhere('referensi', 'like', $cari);
            }))
            ->orderByDesc('tanggal')->orderByDesc('id')
            ->paginate(40)->withQueryString();

        return view('jurnal.index', ['daftar' => $daftar]);
    }

    public function form()
    {
        return view('jurnal.form', ['jurnal' => null] + $this->pilihan());
    }

    public function ubah(Jurnal $jurnal)
    {
        abort_unless($jurnal->draf(), 403, 'Jurnal yang sudah diposting tidak dapat diubah.');
        abort_if($jurnal->dariDokumen(), 403, 'Jurnal ini terbentuk dari dokumen lain. Ubahlah dokumennya.');

        $jurnal->load('baris');

        return view('jurnal.form', ['jurnal' => $jurnal] + $this->pilihan());
    }

    public function simpan(Request $request)
    {
        [$data, $baris] = $this->sahkan($request);
        $this->sahkanBukti($request);

        $jurnal = $this->jurnal->buat($data, $baris);

        if (! $request->boolean('draf')) {
            $this->jurnal->posting($jurnal);
        }

        return $this->lampirkanBukti($request, $jurnal,
            redirect()->route('jurnal.show', $jurnal)->with('pesan', "Jurnal {$jurnal->nomor} tersimpan."));
    }

    public function perbarui(Request $request, Jurnal $jurnal)
    {
        [$data, $baris] = $this->sahkan($request);
        $this->sahkanBukti($request);

        $this->jurnal->ubah($jurnal, $data, $baris);

        if (! $request->boolean('draf')) {
            $this->jurnal->posting($jurnal);
        }

        return $this->lampirkanBukti($request, $jurnal,
            redirect()->route('jurnal.show', $jurnal)->with('pesan', 'Jurnal diperbarui.'));
    }

    public function show(Jurnal $jurnal)
    {
        return view('jurnal.show', [
            'jurnal' => $jurnal->load(['baris.akun', 'baris.kontak', 'periode']),
        ]);
    }

    public function posting(Jurnal $jurnal)
    {
        $this->jurnal->posting($jurnal);

        return back()->with('pesan', "Jurnal {$jurnal->nomor} diposting ke buku besar.");
    }

    public function batal(Request $request, Jurnal $jurnal)
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:200']], [], ['alasan' => 'alasan pembatalan']);

        $this->jurnal->batalkan($jurnal, $data['alasan']);

        return back()->with('pesan', "Jurnal {$jurnal->nomor} dibatalkan.");
    }

    public function hapus(Jurnal $jurnal)
    {
        $nomor = $jurnal->nomor;
        $this->jurnal->hapus($jurnal);

        return redirect()->route('jurnal.index')->with('pesan', "Draf {$nomor} dihapus.");
    }

    // ---------------------------------------------------------------- privat

    private function pilihan(): array
    {
        return [
            'akun' => Akun::detail()->aktif()->orderBy('kode')->get(),
            'kontak' => Kontak::aktif()->orderBy('nama')->get(),
        ];
    }

    /** @return array{0:array,1:array} */
    private function sahkan(Request $request): array
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'jenis' => ['required', 'in:umum,penyesuaian'],
            'referensi' => ['nullable', 'string', 'max:60'],
            'keterangan' => ['required', 'string', 'max:200'],
            'baris' => ['required', 'array', 'min:2'],
            'baris.*.akun_id' => ['nullable', 'exists:tenant.akun,id'],
            'baris.*.kontak_id' => ['nullable', 'exists:tenant.kontak,id'],
            'baris.*.debit' => ['nullable', 'numeric', 'min:0'],
            'baris.*.kredit' => ['nullable', 'numeric', 'min:0'],
            'baris.*.keterangan' => ['nullable', 'string', 'max:200'],
        ], [], ['keterangan' => 'keterangan', 'baris' => 'baris jurnal']);

        $baris = $data['baris'];
        unset($data['baris']);

        return [$data, $baris];
    }
}
