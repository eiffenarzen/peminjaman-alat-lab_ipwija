<?php

namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\Tool;
use App\Services\BorrowingSlotService;
use App\Services\N8nWebhookService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BorrowingController extends Controller
{
    public function index()
    {
        $borrowings = Borrowing::where('mahasiswa_id', auth()->id())
            ->with('items.tool')
            ->latest('tgl_pengajuan')
            ->paginate(10);

        return view('mahasiswa.borrowings.index', compact('borrowings'));
    }

    public function show(Borrowing $borrowing)
    {
        if ($borrowing->mahasiswa_id !== auth()->id()) {
            abort(403);
        }

        $borrowing->load(['items.tool', 'admin']);
        return view('mahasiswa.borrowings.show', compact('borrowing'));
    }

    public function create()
    {
        return redirect()->route('mahasiswa.catalog.index');
    }

    public function store(Request $request, BorrowingSlotService $slotService, N8nWebhookService $webhook)
    {
        $user = auth()->user();

        $request->validate([
            'ruang_lab' => 'required|in:' . implode(',', Tool::LABS),
            'items' => 'required|array|min:1',
            'items.*.tool_id' => 'required|exists:tools,id',
            'items.*.jumlah_unit' => 'required|integer|min:1',
            'tgl_rencana_pinjam' => 'required|date|after_or_equal:today',
            'jam_mulai' => 'required|date_format:H:i|after_or_equal:' . Borrowing::OPEN_TIME . '|before:' . Borrowing::CLOSE_TIME,
            'jam_selesai' => 'required|date_format:H:i|after:jam_mulai|before_or_equal:' . Borrowing::CLOSE_TIME,
            'jenis_praktik' => 'required|in:' . Borrowing::PRAKTIK_MANDIRI . ',' . Borrowing::PRAKTIK_MATKUL,
            'mata_kuliah' => 'required_if:jenis_praktik,' . Borrowing::PRAKTIK_MATKUL . '|nullable|string|max:150',
            'dosen_pengampu' => ($user->isDosen() ? 'nullable' : 'required_if:jenis_praktik,' . Borrowing::PRAKTIK_MATKUL . '|nullable') . '|string|max:150',
            'keperluan' => 'required|string|max:500',
        ], [
            'ruang_lab.required' => 'Pilih Ruang Lab praktik.',
            'ruang_lab.in' => 'Ruang Lab tidak valid.',
            'items.required' => 'Pilih minimal 1 alat.',
            'items.min' => 'Pilih minimal 1 alat.',
            'tgl_rencana_pinjam.after_or_equal' => 'Tanggal praktik minimal hari ini.',
            'jam_mulai.after_or_equal' => 'Jam operasional lab dimulai pukul ' . Borrowing::OPEN_TIME . '.',
            'jam_mulai.before' => 'Jam mulai harus sebelum jam tutup lab (' . Borrowing::CLOSE_TIME . ').',
            'jam_selesai.after' => 'Jam selesai harus lebih akhir dari jam mulai.',
            'jam_selesai.before_or_equal' => 'Jam operasional lab berakhir pukul ' . Borrowing::CLOSE_TIME . '.',
            'mata_kuliah.required_if' => 'Nama mata kuliah wajib diisi untuk Praktikum Mata Kuliah.',
            'dosen_pengampu.required_if' => 'Nama dosen pengampu wajib diisi untuk Praktikum Mata Kuliah.',
        ]);

        // Prevent booking a past time on today's date
        if ($request->tgl_rencana_pinjam === now()->toDateString() && $request->jam_selesai <= now()->format('H:i')) {
            return back()->with('error', 'Jam selesai praktik hari ini sudah terlewat.')->withInput();
        }

        // Check active borrowing (max 1 active per user)
        $hasActive = Borrowing::where('mahasiswa_id', $user->id)
            ->whereIn('status', Borrowing::ACTIVE_STATUSES)
            ->exists();

        if ($hasActive) {
            return back()->with('error', 'Anda masih memiliki pengajuan aktif. Selesaikan atau batalkan pengajuan aktif terlebih dahulu.')->withInput();
        }

        $dosenPengampu = $request->jenis_praktik === Borrowing::PRAKTIK_MATKUL
            ? ($request->filled('dosen_pengampu') ? $request->dosen_pengampu : ($user->isDosen() ? $user->nama_lengkap : null))
            : null;

        try {
            $createdBorrowing = DB::transaction(function () use ($request, $user, $slotService, $dosenPengampu) {
                $slotInspection = $slotService->inspectSlot(
                    $request->ruang_lab,
                    $request->tgl_rencana_pinjam,
                    $request->jam_mulai,
                    $request->jam_selesai,
                    $request->jenis_praktik
                );

                if ($slotInspection['slot_locked']) {
                    $conflict = $slotInspection['confirmed_conflicts'][0] ?? null;
                    $detail = $conflict ? " ({$conflict['kode']} pukul {$conflict['jam_range']})" : '';
                    throw new \Exception("Ruang {$request->ruang_lab} pada tanggal dan jam tersebut sudah terisi{$detail}. Silakan pilih jam lain.");
                }

                // Merge duplicate tool entries if any
                $requestedTools = [];
                foreach ($request->items as $itemData) {
                    $toolId = (int) $itemData['tool_id'];
                    $requestedTools[$toolId] = ($requestedTools[$toolId] ?? 0) + (int) $itemData['jumlah_unit'];
                }

                $bookedMap = $slotInspection['tool_booked_qty'];
                $validatedItems = [];

                foreach ($requestedTools as $toolId => $qty) {
                    $tool = Tool::lockForUpdate()->findOrFail($toolId);

                    if ($tool->lokasi !== $request->ruang_lab) {
                        throw new \Exception("Alat {$tool->nama_alat} berada di {$tool->lokasi}, tidak dapat digabungkan ke pengajuan {$request->ruang_lab}.");
                    }

                    if ($tool->status_alat !== 'Tersedia') {
                        throw new \Exception("Alat {$tool->nama_alat} tidak tersedia untuk dipinjam.");
                    }

                    $bookedInSlot = (int) ($bookedMap[$tool->id] ?? 0);
                    $remainingInSlot = max(0, $tool->stok_total - $bookedInSlot);

                    if ($remainingInSlot < $qty) {
                        throw new \Exception("Kuota alat {$tool->nama_alat} pada jam {$request->jam_mulai} - {$request->jam_selesai} tidak mencukupi. Tersisa: {$remainingInSlot} unit.");
                    }

                    $validatedItems[] = ['tool' => $tool, 'qty' => $qty];
                }

                $borrowing = Borrowing::create([
                    'mahasiswa_id' => $user->id,
                    'ruang_lab' => $request->ruang_lab,
                    'tgl_pengajuan' => now(),
                    'tgl_rencana_pinjam' => $request->tgl_rencana_pinjam,
                    'tgl_rencana_kembali' => $request->tgl_rencana_pinjam, // Same-day return
                    'jam_mulai' => $request->jam_mulai,
                    'jam_selesai' => $request->jam_selesai,
                    'keperluan' => $request->keperluan,
                    'jenis_praktik' => $request->jenis_praktik,
                    'mata_kuliah' => $request->jenis_praktik === Borrowing::PRAKTIK_MATKUL ? $request->mata_kuliah : null,
                    'dosen_pengampu' => $dosenPengampu,
                    'is_walkin' => false,
                    'status' => 'Menunggu Persetujuan',
                ]);

                foreach ($validatedItems as $entry) {
                    BorrowingItem::create([
                        'borrowing_id' => $borrowing->id,
                        'tool_id' => $entry['tool']->id,
                        'jumlah_unit' => $entry['qty'],
                    ]);
                }

                AuditLog::record('Peminjaman', 'CREATE', (string) $borrowing->id, null, $borrowing->load('items')->toArray());

                return $borrowing;
            });

            $webhook->sendBorrowingEvent('borrowing.submitted', $createdBorrowing);

            return redirect()->route('mahasiswa.borrowings.index')->with('success', 'Pengajuan peminjaman berhasil disubmit dan masuk antrean FCFS!');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }
    }

    public function cancel(Borrowing $borrowing, N8nWebhookService $webhook)
    {
        if ($borrowing->mahasiswa_id !== auth()->id()) {
            abort(403);
        }

        if (!in_array($borrowing->status, ['Menunggu Persetujuan', 'Disetujui'], true)) {
            return back()->with('error', 'Pengajuan yang sudah diserahkan/selesai tidak dapat dibatalkan.');
        }

        $before = $borrowing->toArray();
        $borrowing->update([
            'status' => 'Dibatalkan',
            'catatan_admin' => 'Dibatalkan sendiri oleh peminjam.',
        ]);

        AuditLog::record('Peminjaman', 'CANCEL', (string) $borrowing->id, $before, $borrowing->fresh()->toArray());

        $webhook->sendBorrowingEvent('borrowing.cancelled', $borrowing);

        return back()->with('success', 'Pengajuan peminjaman berhasil dibatalkan. Anda sekarang dapat mengajukan jadwal baru.');
    }
}
