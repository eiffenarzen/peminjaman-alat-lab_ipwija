<?php

namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\Controller;
use App\Models\Borrowing;
use App\Models\Tool;
use App\Services\BorrowingSlotService;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function index(Request $request)
    {
        $query = Tool::where('status_alat', 'Tersedia')->where('stok_total', '>', 0);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(fn ($q) => $q->where('nama_alat', 'like', "%{$search}%")->orWhere('kode_alat', 'like', "%{$search}%"));
        }

        if ($request->filled('kategori')) {
            $query->where('kategori', $request->kategori);
        }

        if ($request->filled('lokasi')) {
            $query->where('lokasi', $request->lokasi);
        }

        $tools = $query->orderBy('nama_alat')->paginate(10)->withQueryString();
        $kategoris = Tool::where('status_alat', 'Tersedia')->where('stok_total', '>', 0)->distinct()->pluck('kategori')->filter();
        $labs = Tool::LABS;

        return view('mahasiswa.catalog.index', compact('tools', 'kategoris', 'labs'));
    }

    public function checkSlot(Request $request, BorrowingSlotService $slotService)
    {
        $validated = $request->validate([
            'ruang_lab' => 'required|in:' . implode(',', Tool::LABS),
            'tgl_rencana_pinjam' => 'required|date',
            'jam_mulai' => 'required|date_format:H:i',
            'jam_selesai' => 'required|date_format:H:i|after:jam_mulai',
            'jenis_praktik' => 'nullable|in:' . Borrowing::PRAKTIK_MANDIRI . ',' . Borrowing::PRAKTIK_MATKUL,
            'tool_ids' => 'nullable|array',
            'tool_ids.*' => 'integer|exists:tools,id',
        ]);

        $jenisPraktik = $validated['jenis_praktik'] ?? Borrowing::PRAKTIK_MANDIRI;
        $inspection = $slotService->inspectSlot(
            $validated['ruang_lab'],
            $validated['tgl_rencana_pinjam'],
            $validated['jam_mulai'],
            $validated['jam_selesai'],
            $jenisPraktik
        );

        $toolIds = $validated['tool_ids'] ?? [];
        $tools = empty($toolIds)
            ? Tool::where('lokasi', $validated['ruang_lab'])->get()
            : Tool::whereIn('id', $toolIds)->get();

        $availability = $slotService->buildToolAvailability($tools, $inspection);

        return response()->json([
            'slot_locked' => $inspection['slot_locked'],
            'override_possible' => $inspection['override_possible'],
            'confirmed_conflicts' => $inspection['confirmed_conflicts'],
            'pending_conflicts' => $inspection['pending_conflicts'],
            'tool_availability' => $availability,
        ]);
    }
}
