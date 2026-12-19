<?php

namespace App\Http\Controllers;

use App\Models\LogAktivitas;
use Illuminate\Http\Request;

/** Jejak siapa mengubah apa di dalam pembukuan usaha ini. */
class LogController extends Controller
{
    public function index(Request $request)
    {
        $daftar = LogAktivitas::query()
            ->when($request->filled('aksi'), fn ($q) => $q->where('aksi', $request->string('aksi')))
            ->when($request->filled('cari'), fn ($q) => $q->where(function ($w) use ($request) {
                $cari = '%'.$request->string('cari').'%';
                $w->where('keterangan', 'like', $cari)->orWhere('user_nama', 'like', $cari);
            }))
            ->when($request->filled('dari'), fn ($q) => $q->whereDate('created_at', '>=', $request->date('dari')))
            ->orderByDesc('id')
            ->paginate(50)->withQueryString();

        return view('log', ['daftar' => $daftar]);
    }
}
