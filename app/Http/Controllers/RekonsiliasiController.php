<?php

namespace App\Http\Controllers;

use App\Models\AkunKas;
use App\Models\Rekonsiliasi;
use App\Services\BukuBesarService;
use App\Services\RekonsiliasiService;
use Illuminate\Http\Request;

/**
 * Mencocokkan pembukuan dengan rekening koran.
 *
 * Alurnya tiga langkah: pilih tempat uang dan tanggal penutupan koran, centang
 * mutasi yang muncul di lembarannya, lalu nyatakan selesai bila selisihnya
 * sudah nol. Selisih yang tersisa bukan hal yang boleh dilewati — ia justru
 * hasil yang dicari.
 */
class RekonsiliasiController extends Controller
{
    public function __construct(private RekonsiliasiService $rekonsiliasi) {}

    public function index(BukuBesarService $bukuBesar)
    {
        $kas = AkunKas::aktif()->with('akun')->orderByDesc('utama')->orderBy('nama')->get();

        return view('rekonsiliasi.index', [
            'daftarKas' => $kas,
            'saldo' => $bukuBesar->saldoBanyak($kas->pluck('akun_id')->all()),
            'terakhir' => $kas->mapWithKeys(fn ($k) => [
                $k->id => $this->rekonsiliasi->terakhirSelesai($k),
            ]),
            'berjalan' => Rekonsiliasi::with('akunKas')
                ->where('status', Rekonsiliasi::DRAF)
                ->orderBy('tanggal')->get(),
            'riwayat' => Rekonsiliasi::with('akunKas')
                ->selesai()->orderByDesc('tanggal')->limit(20)->get(),
        ]);
    }

    public function mulai(Request $request)
    {
        $data = $request->validate([
            'akun_kas_id' => ['required', 'exists:tenant.akun_kas,id'],
            'tanggal' => ['required', 'date'],
            'saldo_koran' => ['required', 'numeric'],
        ], [], [
            'akun_kas_id' => 'tempat uang',
            'tanggal' => 'tanggal penutupan rekening koran',
            'saldo_koran' => 'saldo menurut rekening koran',
        ]);

        $rekonsiliasi = $this->rekonsiliasi->mulai(
            AkunKas::findOrFail($data['akun_kas_id']),
            $data['tanggal'],
            (float) $data['saldo_koran'],
        );

        return redirect()->route('rekonsiliasi.kerja', $rekonsiliasi);
    }

    public function kerja(Rekonsiliasi $rekonsiliasi)
    {
        $rekonsiliasi->load('akunKas');

        return view('rekonsiliasi.kerja', [
            'rekonsiliasi' => $rekonsiliasi,
            'mutasi' => $this->rekonsiliasi->mutasi($rekonsiliasi),
            'ringkas' => $this->rekonsiliasi->ringkasan($rekonsiliasi),
        ]);
    }

    public function simpan(Request $request, Rekonsiliasi $rekonsiliasi)
    {
        $data = $request->validate([
            'saldo_koran' => ['required', 'numeric'],
            'catatan' => ['nullable', 'string', 'max:500'],
            'baris' => ['nullable', 'array'],
            'baris.*' => ['integer'],
        ], [], ['saldo_koran' => 'saldo menurut rekening koran']);

        $this->rekonsiliasi->simpan(
            $rekonsiliasi,
            $data['baris'] ?? [],
            (float) $data['saldo_koran'],
            $data['catatan'] ?? null,
        );

        // Tombol "Selesaikan" mengirim formulir yang sama; menyimpan lebih dulu
        // memastikan yang dinyatakan selesai adalah persis yang terlihat di layar.
        if ($request->boolean('selesaikan')) {
            $this->rekonsiliasi->selesaikan($rekonsiliasi->fresh());

            return redirect()->route('rekonsiliasi.index')
                ->with('pesan', 'Rekonsiliasi selesai — saldo pembukuan cocok dengan rekening koran.');
        }

        return back()->with('pesan', 'Pencocokan disimpan.');
    }

    public function bukaKembali(Request $request, Rekonsiliasi $rekonsiliasi)
    {
        $data = $request->validate(
            ['alasan' => ['required', 'string', 'max:200']],
            [],
            ['alasan' => 'alasan membuka kembali'],
        );

        $this->rekonsiliasi->bukaKembali($rekonsiliasi, $data['alasan']);

        return redirect()->route('rekonsiliasi.kerja', $rekonsiliasi)
            ->with('pesan', 'Rekonsiliasi dibuka kembali. Perubahannya tercatat di jejak aktivitas.');
    }

    public function hapus(Rekonsiliasi $rekonsiliasi)
    {
        $this->rekonsiliasi->hapus($rekonsiliasi);

        return redirect()->route('rekonsiliasi.index')->with('pesan', 'Rekonsiliasi draf dihapus.');
    }
}
