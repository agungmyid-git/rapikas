<?php

namespace App\Http\Controllers;

use App\Models\LogPusat;
use App\Models\Usaha;
use App\Models\User;
use App\Tenancy\PenyediaUsaha;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Pendaftaran UMKM dan pemilihan usaha yang sedang dibuka.
 *
 * Seluruh kelas ini berjalan tanpa middleware "usaha": pada tahap ini justru
 * belum ada pembukuan yang terbuka, dan menyentuh model pembukuan di sini akan
 * berhenti dengan galat UsahaTidakDipilih — memang begitu maunya.
 */
class UsahaController extends Controller
{
    public function __construct(private PenyediaUsaha $penyedia) {}

    // ---------------------------------------------------- Pendaftaran mandiri

    public function formDaftar()
    {
        abort_unless(config('rapikas.pendaftaran_terbuka'), 404);

        return view('usaha.daftar');
    }

    /**
     * Mendaftarkan usaha sekaligus akun pemiliknya.
     *
     * Basis data usaha dibuat di sini juga, tidak diantrekan. Menyiapkannya
     * memakan beberapa detik, tetapi pendaftar yang langsung bisa memasukkan
     * transaksi pertamanya jauh lebih baik daripada pendaftar yang disuruh
     * menunggu tanpa tahu berapa lama.
     */
    public function daftar(Request $request)
    {
        abort_unless(config('rapikas.pendaftaran_terbuka'), 404);

        $data = $request->validate([
            'nama_usaha' => ['required', 'string', 'max:120'],
            'jenis_usaha' => ['required', 'in:'.implode(',', array_keys(Usaha::JENIS))],
            'bentuk_badan' => ['required', 'in:'.implode(',', array_keys(Usaha::BENTUK_BADAN))],
            'nama' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180', 'unique:pusat.users,email'],
            'telepon' => ['nullable', 'string', 'max:25'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'setuju' => ['accepted'],
        ], [
            'setuju.accepted' => 'Anda perlu menyetujui Ketentuan Layanan dan Kebijakan Privasi.',
        ], [
            'nama_usaha' => 'nama usaha',
            'nama' => 'nama pemilik',
            'email' => 'alamat surel',
            'password' => 'kata sandi',
        ]);

        $slug = $this->slugUnik($data['nama_usaha']);
        $basisData = $this->penyedia->namaBasisData($slug);

        if ($this->penyedia->basisDataAda($basisData)) {
            return back()->withInput()->with('galat',
                'Nama usaha itu bentrok dengan pembukuan yang sudah ada. Coba nama yang sedikit berbeda.');
        }

        [$usaha, $pemilik] = DB::connection('pusat')->transaction(function () use ($data, $slug, $basisData) {
            $pemilik = User::create([
                'nama' => $data['nama'],
                'email' => $data['email'],
                'telepon' => $data['telepon'] ?? null,
                'password' => $data['password'],
            ]);

            $usaha = Usaha::create([
                'nama' => $data['nama_usaha'],
                'slug' => $slug,
                'nama_pemilik' => $data['nama'],
                'jenis_usaha' => $data['jenis_usaha'],
                'bentuk_badan' => $data['bentuk_badan'],
                'basis_data' => $basisData,
                'status' => Usaha::AKTIF,
                'didaftarkan_oleh' => $pemilik->id,
            ]);

            $usaha->pengguna()->attach($pemilik->id, ['peran' => 'pemilik', 'aktif' => true]);

            // Dibaca ulang supaya nilai bawaan basis data — skema pajak, tarif,
            // status PKP — ikut terbawa. Model yang baru dibuat hanya memegang
            // apa yang diisikan, dan modul lain membaca kolom-kolom itu.
            return [$usaha->refresh(), $pemilik];
        });

        return $this->siapkanLaluMasuk($request, $usaha, $pemilik, 'Pendaftaran mandiri lewat web');
    }

    // ------------------------------------------------ Usaha kedua dan seterusnya

    public function formTambah()
    {
        return view('usaha.tambah');
    }

    /** Menambah usaha untuk pengguna yang sudah punya akun. */
    public function tambah(Request $request)
    {
        $data = $request->validate([
            'nama_usaha' => ['required', 'string', 'max:120'],
            'jenis_usaha' => ['required', 'in:'.implode(',', array_keys(Usaha::JENIS))],
            'bentuk_badan' => ['required', 'in:'.implode(',', array_keys(Usaha::BENTUK_BADAN))],
        ], [], ['nama_usaha' => 'nama usaha']);

        $slug = $this->slugUnik($data['nama_usaha']);
        $basisData = $this->penyedia->namaBasisData($slug);

        if ($this->penyedia->basisDataAda($basisData)) {
            return back()->withInput()->with('galat',
                'Nama usaha itu bentrok dengan pembukuan yang sudah ada. Coba nama yang sedikit berbeda.');
        }

        $pemilik = Auth::user();

        $usaha = DB::connection('pusat')->transaction(function () use ($data, $slug, $basisData, $pemilik) {
            $usaha = Usaha::create([
                'nama' => $data['nama_usaha'],
                'slug' => $slug,
                'nama_pemilik' => $pemilik->nama,
                'jenis_usaha' => $data['jenis_usaha'],
                'bentuk_badan' => $data['bentuk_badan'],
                'basis_data' => $basisData,
                'status' => Usaha::AKTIF,
                'didaftarkan_oleh' => $pemilik->id,
            ]);

            $usaha->pengguna()->attach($pemilik->id, ['peran' => 'pemilik', 'aktif' => true]);

            return $usaha->refresh();
        });

        return $this->siapkanLaluMasuk($request, $usaha, $pemilik, 'Usaha tambahan dibuat dari dalam portal');
    }

    // --------------------------------------------------------- Memilih usaha

    public function pilih()
    {
        $daftar = Auth::user()->usahaTersedia()->get();
        $nonaktif = Auth::user()->usahaNonaktif()->get();

        // Satu usaha saja: tidak ada yang perlu dipilih, langsung dibuka.
        // Kecuali bila ada pembukuan tertutup yang menunggu — halamannya masih
        // perlu dilihat supaya pemiliknya bisa menyalakannya kembali.
        if ($daftar->count() === 1 && $nonaktif->isEmpty() && ! request()->boolean('ganti')) {
            return $this->bukaUsaha(request(), $daftar->first());
        }

        return view('usaha.pilih', ['daftar' => $daftar, 'nonaktif' => $nonaktif]);
    }

    // ------------------------------------------------ Menutup & membuka lagi

    /**
     * Menutup pembukuan sebuah usaha.
     *
     * Tidak menghapus apa pun. Basis datanya utuh, seluruh jurnal dan
     * lampirannya masih di tempatnya; yang berhenti hanya jalan masuknya.
     * Pembukuan orang tidak boleh musnah karena satu klik yang salah — dan
     * yang benar-benar ingin membuangnya masih bisa lewat rapikas:hapus-usaha,
     * yang mencadangkan dulu dan menuntut nama usahanya diketik ulang.
     *
     * Nama usaha diminta diketik ulang di sini pun. Ini menutup pintu bagi
     * semua orang yang sedang bekerja di dalamnya, termasuk kasir yang sedang
     * melayani pembeli — konfirmasi satu klik terlalu murah untuk itu.
     */
    public function nonaktifkan(Request $request)
    {
        // Usaha diambil dari sesi, bukan dari alamat — sama seperti seluruh
        // rute di dalam grup "usaha". Menutup pembukuan tidak boleh bisa
        // diarahkan ke usaha lain dengan menukar sepotong URL.
        $usaha = Usaha::findOrFail($request->session()->get('usaha_id'));

        $request->validate(
            ['nama_usaha' => ['required', 'string']],
            [],
            ['nama_usaha' => 'nama usaha'],
        );

        if (trim($request->input('nama_usaha')) !== $usaha->nama) {
            return back()->with('galat',
                'Nama usaha yang Anda ketik tidak sama dengan "'.$usaha->nama.'". '
                .'Pembukuan tidak jadi ditutup.');
        }

        $usaha->update(['status' => Usaha::NONAKTIF]);

        LogPusat::create([
            'usaha_id' => $usaha->id,
            'user_id' => Auth::id(),
            'aksi' => 'usaha_dinonaktifkan',
            'keterangan' => 'Pembukuan '.$usaha->nama.' ditutup oleh pemiliknya',
            'ip' => $request->ip(),
        ]);

        $request->session()->forget(['usaha_id', 'usaha_peran']);

        return redirect()->route('usaha.pilih')->with('pesan',
            'Pembukuan '.$usaha->nama.' ditutup. Datanya tidak dihapus — '
            .'Anda bisa membukanya kembali kapan saja dari halaman ini.');
    }

    /**
     * Menyalakan kembali pembukuan yang ditutup.
     *
     * Di luar middleware "usaha" dengan sengaja: usaha nonaktif memang tidak
     * bisa dibuka, sehingga tombolnya harus ada di tempat yang belum menuntut
     * ada pembukuan terbuka.
     */
    public function aktifkan(Request $request, Usaha $usaha)
    {
        $boleh = Auth::user()->usahaNonaktif()->where('usaha.id', $usaha->id)->exists();

        abort_unless($boleh, 403, 'Hanya pemilik yang dapat membuka kembali pembukuan yang ditutup.');

        $usaha->update(['status' => Usaha::AKTIF]);

        LogPusat::create([
            'usaha_id' => $usaha->id,
            'user_id' => Auth::id(),
            'aksi' => 'usaha_diaktifkan',
            'keterangan' => 'Pembukuan '.$usaha->nama.' dibuka kembali',
            'ip' => $request->ip(),
        ]);

        return redirect()->route('usaha.pilih')->with('pesan',
            'Pembukuan '.$usaha->nama.' aktif kembali.');
    }

    public function buka(Request $request, Usaha $usaha)
    {
        $boleh = Auth::user()->usahaTersedia()->where('usaha.id', $usaha->id)->exists();

        abort_unless($boleh, 403, 'Anda tidak punya akses ke usaha itu.');

        return $this->bukaUsaha($request, $usaha);
    }

    // ---------------------------------------------------------------- privat

    private function bukaUsaha(Request $request, Usaha $usaha)
    {
        $request->session()->put('usaha_id', $usaha->id);

        $usaha->pengguna()->updateExistingPivot(Auth::id(), ['terakhir_dibuka_at' => now()]);

        return redirect()->route('dasbor');
    }

    /**
     * Membuat basis data usaha, lalu langsung membukanya.
     *
     * Kalau penyiapan gagal, baris usaha tetap disimpan dan pemakainya diberi
     * tahu apa adanya. Menghapusnya diam-diam akan membuat orang mendaftar lagi
     * dengan nama yang sama dan bertemu kegagalan yang sama, tanpa ada jejak
     * yang bisa diperiksa pengelola.
     */
    private function siapkanLaluMasuk(Request $request, Usaha $usaha, User $pemilik, string $catatan)
    {
        LogPusat::create([
            'usaha_id' => $usaha->id,
            'user_id' => $pemilik->id,
            'aksi' => 'usaha_didaftarkan',
            'keterangan' => $catatan,
            'data' => ['basis_data' => $usaha->basis_data],
            'ip' => $request->ip(),
        ]);

        try {
            $this->penyedia->sediakan($usaha);
        } catch (\Throwable $e) {
            report($e);

            LogPusat::create([
                'usaha_id' => $usaha->id,
                'user_id' => $pemilik->id,
                'aksi' => 'penyiapan_gagal',
                'keterangan' => Str::limit($e->getMessage(), 240),
            ]);

            return redirect()->route('login')->with('galat',
                'Pendaftaran tersimpan, tetapi penyiapan pembukuannya belum selesai. '
                .'Hubungi pengelola dengan menyebut nama usaha Anda.');
        }

        if (! Auth::check()) {
            Auth::login($pemilik);
            $request->session()->regenerate();
        }

        $request->session()->put('usaha_id', $usaha->id);

        return redirect()->route('dasbor')->with('pesan',
            "Pembukuan {$usaha->nama} sudah siap. Bagan akun dan tahun buku berjalan sudah dibuatkan — "
            .'silakan mulai dari menu Kas & Bank.');
    }

    private function slugUnik(string $nama): string
    {
        $dasar = Str::slug($nama) ?: 'usaha';
        $slug = $dasar;
        $n = 2;

        while (Usaha::where('slug', $slug)->exists()) {
            $slug = $dasar.'-'.$n++;
        }

        return $slug;
    }
}
