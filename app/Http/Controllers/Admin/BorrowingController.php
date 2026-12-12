<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\Tool;
use App\Models\User;
use App\Services\BorrowingSlotService;
use App\Services\N8nWebhookService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BorrowingController extends Controller
{
    private function authorizeLab(string $lab): void
    {
        if (!auth()->user()->canManageLab($lab)) {
            abort(403, 'Anda tidak memiliki akses ke pengajuan ' . $lab . '.');
        }
    }

    private function fcfsBlockMessage(Borrowing $head): string
    {
        $code = '#B-' . str_pad($head->id, 4, '0', STR_PAD_LEFT);
        return "Metode FCFS: Harap konfirmasi antrean {$code} ({$head->borrowerName()}) untuk {$head->ruang_lab} terlebih dahulu.";
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $query = Borrowing::with(['mahasiswa', 'items.tool']);

        if (!$user->isSuperAdmin()) {
            $query->forLab($user->managed_lab);
        } elseif ($request->filled('ruang_lab')) {
            $query->forLab($request->ruang_lab);
        }

        if ($request->filled('status')) {
            if ($request->status === 'Terlambat') {
                $query->overdue();
            } else {
                $query->where('status', $request->status);
            }
        }

        if ($request->filled('overdue')) {
            $query->overdue();
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('walkin_nama', 'like', "%{$search}%")
                  ->orWhere('walkin_nim', 'like', "%{$search}%")
                  ->orWhere('mata_kuliah', 'like', "%{$search}%")
                  ->orWhereHas('mahasiswa', fn ($mq) => $mq->where('nama_lengkap', 'like', "%{$search}%")->orWhere('nim', 'like', "%{$search}%"));
            });
        }

        $borrowings = $query->orderByRaw("CASE WHEN status = 'Menunggu Persetujuan' THEN 0 ELSE 1 END")
            ->orderBy('tgl_pengajuan', 'asc')
            ->paginate(10)
            ->withQueryString();

        $queuePositions = Borrowing::queuePositions($user->isSuperAdmin() ? null : $user->managed_lab);
        $labs = Tool::LABS;

        $pendingHeads = [];
        foreach ($labs as $lab) {
            if ($user->canManageLab($lab)) {
                $pendingHeads[$lab] = Borrowing::headOfQueue($lab);
            }
        }

        return view('admin.borrowings.index', compact('borrowings', 'queuePositions', 'labs', 'pendingHeads'));
    }

    public function show(Borrowing $borrowing, BorrowingSlotService $slotService)
    {
        $this->authorizeLab($borrowing->ruang_lab);

        $borrowing->load(['mahasiswa', 'items.tool', 'admin']);
        $headOfQueue = Borrowing::headOfQueue($borrowing->ruang_lab);
        $isHeadOfQueue = $borrowing->status === 'Menunggu Persetujuan' && $headOfQueue && $headOfQueue->id === $borrowing->id;

        $slotInspection = ['slot_locked' => false, 'override_possible' => false, 'confirmed_conflicts' => [], 'pending_conflicts' => []];
        if (in_array($borrowing->status, ['Menunggu Persetujuan', 'Disetujui'], true)) {
            $slotInspection = $slotService->inspectSlot(
                $borrowing->ruang_lab,
                $borrowing->tgl_rencana_pinjam->toDateString(),
                substr($borrowing->jam_mulai ?? Borrowing::OPEN_TIME, 0, 5),
                substr($borrowing->jam_selesai ?? Borrowing::CLOSE_TIME, 0, 5),
                $borrowing->jenis_praktik,
                $borrowing->id
            );
        }

        return view('admin.borrowings.show', compact('borrowing', 'headOfQueue', 'isHeadOfQueue', 'slotInspection'));
    }

    public function approve(Borrowing $borrowing, BorrowingSlotService $slotService, N8nWebhookService $webhook)
    {
        $this->authorizeLab($borrowing->ruang_lab);

        if ($borrowing->status !== 'Menunggu Persetujuan') {
            return back()->with('error', 'Pengajuan sudah diproses.');
        }

        $head = Borrowing::headOfQueue($borrowing->ruang_lab);
        if ($head && $head->id !== $borrowing->id) {
            return back()->with('error', $this->fcfsBlockMessage($head));
        }

        try {
            DB::transaction(function () use ($borrowing, $slotService) {
                $borrowing->load('items');

                $slotInspection = $slotService->inspectSlot(
                    $borrowing->ruang_lab,
                    $borrowing->tgl_rencana_pinjam->toDateString(),
                    substr($borrowing->jam_mulai ?? Borrowing::OPEN_TIME, 0, 5),
                    substr($borrowing->jam_selesai ?? Borrowing::CLOSE_TIME, 0, 5),
                    $borrowing->jenis_praktik,
                    $borrowing->id
                );

                if ($slotInspection['slot_locked']) {
                    $conflict = $slotInspection['confirmed_conflicts'][0] ?? null;
                    $detail = $conflict ? " ({$conflict['kode']} pukul {$conflict['jam_range']})" : '';
                    throw new \Exception("Slot {$borrowing->ruang_lab} pada tanggal & jam tersebut sudah terisi{$detail}. Silakan tolak pengajuan ini.");
                }

                if ($slotInspection['override_possible']) {
                    $conflict = $slotInspection['confirmed_conflicts'][0] ?? null;
                    $detail = $conflict ? " ({$conflict['kode']} atas nama {$conflict['peminjam']})" : '';
                    throw new \Exception("Jam ini masih terisi Praktik Mandiri{$detail}. Gunakan tombol 'Batalkan/Geser Jadwal Mandiri' pada peminjaman tersebut terlebih dahulu sebelum menyetujui Praktikum Mata Kuliah ini.");
                }

                $bookedMap = $slotInspection['tool_booked_qty'];
                foreach ($borrowing->items as $item) {
                    $tool = Tool::lockForUpdate()->findOrFail($item->tool_id);
                    if ($tool->status_alat !== 'Tersedia') {
                        throw new \Exception("Alat {$tool->nama_alat} sedang tidak tersedia.");
                    }
                    $remaining = max(0, $tool->stok_total - (int) ($bookedMap[$tool->id] ?? 0));
                    if ($remaining < $item->jumlah_unit) {
                        throw new \Exception("Kuota alat {$tool->nama_alat} di jam tersebut tidak mencukupi (tersisa {$remaining} unit).");
                    }
                }

                $before = $borrowing->toArray();

                $borrowing->update([
                    'status' => 'Disetujui',
                    'diproses_oleh' => auth()->id(),
                ]);

                AuditLog::record('Peminjaman', 'APPROVE', (string) $borrowing->id, $before, $borrowing->fresh()->toArray());
            });
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        $webhook->sendBorrowingEvent('borrowing.approved', $borrowing);

        return back()->with('success', 'Pengajuan berhasil disetujui.');
    }

    public function reject(Request $request, Borrowing $borrowing, N8nWebhookService $webhook)
    {
        $this->authorizeLab($borrowing->ruang_lab);

        if ($borrowing->status !== 'Menunggu Persetujuan') {
            return back()->with('error', 'Pengajuan sudah diproses.');
        }

        $head = Borrowing::headOfQueue($borrowing->ruang_lab);
        if ($head && $head->id !== $borrowing->id) {
            return back()->with('error', $this->fcfsBlockMessage($head));
        }

        $request->validate(['catatan_admin' => 'required|string|max:500'], [
            'catatan_admin.required' => 'Catatan wajib diisi saat menolak pengajuan.',
        ]);

        $before = $borrowing->toArray();

        $borrowing->update([
            'status' => 'Ditolak',
            'diproses_oleh' => auth()->id(),
            'catatan_admin' => $request->catatan_admin,
        ]);

        AuditLog::record('Peminjaman', 'REJECT', (string) $borrowing->id, $before, $borrowing->fresh()->toArray());

        $webhook->sendBorrowingEvent('borrowing.rejected', $borrowing);

        return back()->with('success', 'Pengajuan berhasil ditolak.');
    }

    public function overrideForCourse(Request $request, Borrowing $borrowing, N8nWebhookService $webhook)
    {
        $this->authorizeLab($borrowing->ruang_lab);

        if ($borrowing->jenis_praktik !== Borrowing::PRAKTIK_MANDIRI) {
            return back()->with('error', 'Hanya pengajuan Praktik Mandiri yang dapat dialihkan untuk prioritas jadwal mata kuliah.');
        }

        if (!in_array($borrowing->status, ['Menunggu Persetujuan', 'Disetujui'], true)) {
            return back()->with('error', 'Pengajuan dengan status ini tidak dapat dialihkan.');
        }

        $request->validate(['catatan_admin' => 'required|string|max:500'], [
            'catatan_admin.required' => 'Alasan pengalihan jadwal mata kuliah wajib diisi.',
        ]);

        $before = $borrowing->toArray();

        $borrowing->update([
            'status' => 'Dibatalkan',
            'diproses_oleh' => auth()->id(),
            'catatan_admin' => '[Dialihkan untuk Praktikum Mata Kuliah] ' . $request->catatan_admin,
        ]);

        AuditLog::record('Peminjaman', 'OVERRIDE', (string) $borrowing->id, $before, $borrowing->fresh()->toArray());

        $webhook->sendBorrowingEvent('borrowing.overridden', $borrowing);

        return back()->with('success', 'Slot Praktik Mandiri berhasil dibatalkan/dialihkan untuk jadwal Praktikum Mata Kuliah dan notifikasi telah dikirim.');
    }

    public function walkinCreate(Request $request)
    {
        $user = auth()->user();
        $labs = $user->isSuperAdmin() ? Tool::LABS : [$user->managed_lab];
        $selectedLab = $user->isSuperAdmin()
            ? (in_array($request->input('ruang_lab'), Tool::LABS, true) ? $request->input('ruang_lab') : Tool::LAB_KOMPUTER)
            : $user->managed_lab;

        $headOfQueue = Borrowing::headOfQueue($selectedLab);
        $tools = Tool::where('lokasi', $selectedLab)
            ->where('status_alat', 'Tersedia')
            ->where('stok_tersedia', '>', 0)
            ->orderBy('nama_alat')
            ->get();

        $registeredUsers = User::whereIn('role', ['mahasiswa', 'dosen'])
            ->where('is_active', true)
            ->orderBy('nama_lengkap')
            ->get(['id', 'nama_lengkap', 'nim', 'role', 'program_studi']);

        $todayConfirmed = Borrowing::with('mahasiswa')
            ->where('ruang_lab', $selectedLab)
            ->whereDate('tgl_rencana_pinjam', now()->toDateString())
            ->whereIn('status', Borrowing::CONFIRMED_STATUSES)
            ->orderBy('jam_mulai')
            ->get();

        return view('admin.borrowings.walkin', compact('labs', 'selectedLab', 'headOfQueue', 'tools', 'registeredUsers', 'todayConfirmed'));
    }

    public function walkinStore(Request $request, BorrowingSlotService $slotService)
    {
        $user = auth()->user();
        $allowedLabs = $user->isSuperAdmin() ? Tool::LABS : [$user->managed_lab];

        $request->validate([
            'ruang_lab' => 'required|in:' . implode(',', $allowedLabs),
            'borrower_mode' => 'required|in:guest,registered',
            'mahasiswa_id' => 'required_if:borrower_mode,registered|nullable|exists:users,id',
            'walkin_nama' => 'required_if:borrower_mode,guest|nullable|string|max:100',
            'walkin_nim' => 'required_if:borrower_mode,guest|nullable|string|max:30',
            'walkin_prodi' => 'required_if:borrower_mode,guest|nullable|string|max:100',
            'walkin_role' => 'required_if:borrower_mode,guest|nullable|in:mahasiswa,dosen',
            'jam_mulai' => 'required|date_format:H:i|after_or_equal:' . Borrowing::OPEN_TIME . '|before:' . Borrowing::CLOSE_TIME,
            'jam_selesai' => 'required|date_format:H:i|after:jam_mulai|before_or_equal:' . Borrowing::CLOSE_TIME,
            'jenis_praktik' => 'required|in:' . Borrowing::PRAKTIK_MANDIRI . ',' . Borrowing::PRAKTIK_MATKUL,
            'mata_kuliah' => 'required_if:jenis_praktik,' . Borrowing::PRAKTIK_MATKUL . '|nullable|string|max:150',
            'dosen_pengampu' => 'required_if:jenis_praktik,' . Borrowing::PRAKTIK_MATKUL . '|nullable|string|max:150',
            'keperluan' => 'required|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.tool_id' => 'required|exists:tools,id',
            'items.*.jumlah_unit' => 'required|integer|min:1',
        ], [
            'jam_mulai.after_or_equal' => 'Jam operasional lab dimulai pukul ' . Borrowing::OPEN_TIME . '.',
            'jam_selesai.before_or_equal' => 'Jam operasional lab berakhir pukul ' . Borrowing::CLOSE_TIME . '.',
            'jam_selesai.after' => 'Jam selesai harus lebih akhir dari jam mulai.',
            'items.required' => 'Pilih minimal 1 alat.',
        ]);

        $this->authorizeLab($request->ruang_lab);

        // Strict FCFS Lock for Walk-in: must have NO pending online queue in this lab
        $head = Borrowing::headOfQueue($request->ruang_lab);
        if ($head) {
            return back()->with('error', "Metode FCFS: Masih ada antrean online #B-" . str_pad($head->id, 4, '0', STR_PAD_LEFT) . " ({$head->borrowerName()}) di {$request->ruang_lab} yang belum dikonfirmasi. Konfirmasi antrean tersebut terlebih dahulu sebelum melayani walk-in.")->withInput();
        }

        $today = now()->toDateString();

        try {
            $borrowing = DB::transaction(function () use ($request, $today, $slotService) {
                $slotInspection = $slotService->inspectSlot(
                    $request->ruang_lab,
                    $today,
                    $request->jam_mulai,
                    $request->jam_selesai,
                    $request->jenis_praktik
                );

                if ($slotInspection['slot_locked'] || $slotInspection['override_possible']) {
                    $conflict = $slotInspection['confirmed_conflicts'][0] ?? null;
                    $detail = $conflict ? " ({$conflict['kode']} pukul {$conflict['jam_range']})" : '';
                    throw new \Exception("Slot {$request->ruang_lab} pada jam tersebut sudah terisi{$detail}.");
                }

                if ($request->borrower_mode === 'registered') {
                    $hasActive = Borrowing::where('mahasiswa_id', $request->mahasiswa_id)
                        ->whereIn('status', Borrowing::ACTIVE_STATUSES)
                        ->exists();
                    if ($hasActive) {
                        throw new \Exception('Akun peminjam tersebut masih memiliki peminjaman aktif.');
                    }
                }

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
                        throw new \Exception("Alat {$tool->nama_alat} bukan milik {$request->ruang_lab}.");
                    }

                    if ($tool->status_alat !== 'Tersedia') {
                        throw new \Exception("Alat {$tool->nama_alat} sedang tidak tersedia.");
                    }

                    if ($tool->stok_tersedia < $qty) {
                        throw new \Exception("Stok fisik {$tool->nama_alat} di lab saat ini hanya {$tool->stok_tersedia} unit.");
                    }

                    $remainingInSlot = max(0, $tool->stok_total - (int) ($bookedMap[$tool->id] ?? 0));
                    if ($remainingInSlot < $qty) {
                        throw new \Exception("Kuota alat {$tool->nama_alat} pada jam tersebut tersisa {$remainingInSlot} unit.");
                    }

                    $validatedItems[] = ['tool' => $tool, 'qty' => $qty];
                }

                $borrowing = Borrowing::create([
                    'mahasiswa_id' => $request->borrower_mode === 'registered' ? $request->mahasiswa_id : null,
                    'ruang_lab' => $request->ruang_lab,
                    'tgl_pengajuan' => now(),
                    'tgl_rencana_pinjam' => $today,
                    'tgl_rencana_kembali' => $today,
                    'jam_mulai' => $request->jam_mulai,
                    'jam_selesai' => $request->jam_selesai,
                    'keperluan' => $request->keperluan,
                    'jenis_praktik' => $request->jenis_praktik,
                    'mata_kuliah' => $request->jenis_praktik === Borrowing::PRAKTIK_MATKUL ? $request->mata_kuliah : null,
                    'dosen_pengampu' => $request->jenis_praktik === Borrowing::PRAKTIK_MATKUL ? $request->dosen_pengampu : null,
                    'is_walkin' => true,
                    'walkin_nama' => $request->borrower_mode === 'guest' ? $request->walkin_nama : null,
                    'walkin_nim' => $request->borrower_mode === 'guest' ? $request->walkin_nim : null,
                    'walkin_prodi' => $request->borrower_mode === 'guest' ? $request->walkin_prodi : null,
                    'walkin_role' => $request->borrower_mode === 'guest' ? $request->walkin_role : null,
                    'status' => 'Dipinjam',
                    'diproses_oleh' => auth()->id(),
                    'catatan_admin' => 'Peminjaman langsung (Walk-in) dicatat oleh Admin.',
                ]);

                foreach ($validatedItems as $entry) {
                    BorrowingItem::create([
                        'borrowing_id' => $borrowing->id,
                        'tool_id' => $entry['tool']->id,
                        'jumlah_unit' => $entry['qty'],
                    ]);

                    $entry['tool']->decrement('stok_tersedia', $entry['qty']);
                }

                AuditLog::record('Peminjaman', 'WALKIN', (string) $borrowing->id, null, $borrowing->load('items')->toArray());

                return $borrowing;
            });

            return redirect()->route('admin.borrowings.show', $borrowing)->with('success', 'Peminjaman langsung (Walk-in) berhasil dicatat dan alat berstatus Dipinjam.');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }
    }

    public function returnForm(Borrowing $borrowing)
    {
        $this->authorizeLab($borrowing->ruang_lab);

        if ($borrowing->status !== 'Dipinjam') {
            return back()->with('error', 'Peminjaman belum dalam status dipinjam.');
        }

        $borrowing->load(['mahasiswa', 'items.tool']);
        return view('admin.borrowings.return', compact('borrowing'));
    }

    public function processReturn(Request $request, Borrowing $borrowing, N8nWebhookService $webhook)
    {
        $this->authorizeLab($borrowing->ruang_lab);

        if ($borrowing->status !== 'Dipinjam') {
            return back()->with('error', 'Peminjaman belum dalam status dipinjam.');
        }

        $request->validate([
            'kondisi' => 'required|array',
            'catatan.*' => 'nullable|string|max:500',
        ]);

        $before = $borrowing->toArray();

        DB::transaction(function () use ($borrowing, $request) {
            $validationErrors = [];

            foreach ($borrowing->items as $item) {
                $kondisiInput = $request->kondisi[$item->id];
                $totalReturned = 0;

                if (is_array($kondisiInput)) {
                    foreach (['Baik', 'Rusak Ringan', 'Rusak Berat', 'Hilang'] as $k) {
                        $qty = (int) ($kondisiInput[$k] ?? 0);
                        if ($qty > 0) {
                            $totalReturned += $qty;
                        }
                    }
                } else {
                    $totalReturned = $item->jumlah_unit;
                }

                if ($totalReturned !== $item->jumlah_unit) {
                    $validationErrors["kondisi.{$item->id}"] = "Total unit pengembalian untuk alat {$item->tool->nama_alat} harus {$item->jumlah_unit}.";
                }
            }

            if (!empty($validationErrors)) {
                throw \Illuminate\Validation\ValidationException::withMessages($validationErrors);
            }

            foreach ($borrowing->items as $item) {
                $kondisiInput = $request->kondisi[$item->id];
                $catatan = $request->catatan[$item->id] ?? null;

                $kondisiDetail = [];
                $jmlBaik = 0;
                $jmlRusak = 0;

                if (is_array($kondisiInput)) {
                    foreach (['Baik', 'Rusak Ringan', 'Rusak Berat', 'Hilang'] as $k) {
                        $qty = (int) ($kondisiInput[$k] ?? 0);
                        if ($qty > 0) {
                            $kondisiDetail[$k] = $qty;
                            if ($k === 'Baik') {
                                $jmlBaik += $qty;
                            } else {
                                $jmlRusak += $qty;
                            }
                        }
                    }
                } else {
                    $kondisiDetail[$kondisiInput] = $item->jumlah_unit;
                    if ($kondisiInput === 'Baik') {
                        $jmlBaik += $item->jumlah_unit;
                    } else {
                        $jmlRusak += $item->jumlah_unit;
                    }
                }

                if ($jmlBaik === $item->jumlah_unit) {
                    $mainKondisi = 'Baik';
                } elseif ($jmlRusak === $item->jumlah_unit) {
                    $mainKondisi = array_key_first($kondisiDetail);
                } else {
                    $mainKondisi = 'Sebagian Rusak/Hilang';
                }

                $item->update([
                    'kondisi_saat_kembali' => $mainKondisi,
                    'kondisi_detail' => json_encode($kondisiDetail),
                    'catatan_pengembalian' => $catatan,
                ]);

                if ($jmlBaik > 0) {
                    Tool::where('id', $item->tool_id)->increment('stok_tersedia', $jmlBaik);
                }
                if ($jmlRusak > 0) {
                    Tool::where('id', $item->tool_id)->decrement('stok_total', $jmlRusak);
                }
            }

            $borrowing->update(['status' => 'Dikembalikan']);
        });

        AuditLog::record('Peminjaman', 'RETURN', (string) $borrowing->id, $before, $borrowing->fresh()->load('items')->toArray());

        $webhook->sendBorrowingEvent('borrowing.returned', $borrowing);

        return redirect()->route('admin.borrowings.index')->with('success', 'Pengembalian berhasil dicatat.');
    }

    public function handover(Borrowing $borrowing, N8nWebhookService $webhook)
    {
        $this->authorizeLab($borrowing->ruang_lab);

        if ($borrowing->status !== 'Disetujui') {
            return back()->with('error', 'Status tidak valid untuk penyerahan.');
        }

        try {
            DB::transaction(function () use ($borrowing) {
                $borrowing->load('items');

                foreach ($borrowing->items as $item) {
                    $tool = Tool::lockForUpdate()->findOrFail($item->tool_id);
                    if ($tool->stok_tersedia < $item->jumlah_unit) {
                        throw new \Exception("Stok fisik {$tool->nama_alat} di lab saat ini tersisa {$tool->stok_tersedia} unit (alat dari peminjaman lain belum dikembalikan).");
                    }
                    $tool->decrement('stok_tersedia', $item->jumlah_unit);
                }

                $before = $borrowing->toArray();
                $borrowing->update(['status' => 'Dipinjam']);

                AuditLog::record('Peminjaman', 'UPDATE', (string) $borrowing->id, $before, $borrowing->fresh()->toArray());
            });
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        $webhook->sendBorrowingEvent('borrowing.handed_over', $borrowing);

        return back()->with('success', 'Alat telah diserahkan ke peminjam dan stok fisik di lab diperbarui.');
    }
}
