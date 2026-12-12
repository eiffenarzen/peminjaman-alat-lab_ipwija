<?php

namespace App\Services;

use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\Tool;
use Illuminate\Support\Collection;

class BorrowingSlotService
{
    /**
     * Inspect slot availability, exclusive room lock (Opsi 1), and overlapping tool reservations.
     */
    public function inspectSlot(
        string $ruangLab,
        string $tanggal,
        string $jamMulai,
        string $jamSelesai,
        string $jenisPraktik = Borrowing::PRAKTIK_MANDIRI,
        ?int $excludeBorrowingId = null
    ): array {
        $overlapping = Borrowing::with(['mahasiswa', 'items'])
            ->overlappingSlot($ruangLab, $tanggal, $jamMulai, $jamSelesai, Borrowing::ACTIVE_STATUSES, $excludeBorrowingId)
            ->orderBy('tgl_pengajuan')
            ->get();

        $confirmedConflicts = [];
        $pendingConflicts = [];
        $toolBookedQty = [];
        $hasConfirmedMatkul = false;
        $hasConfirmedMandiri = false;

        foreach ($overlapping as $b) {
            foreach ($b->items as $item) {
                $toolBookedQty[$item->tool_id] = ($toolBookedQty[$item->tool_id] ?? 0) + $item->jumlah_unit;
            }

            $summary = [
                'id' => $b->id,
                'kode' => '#B-' . str_pad($b->id, 4, '0', STR_PAD_LEFT),
                'jam_range' => $b->jamRange(),
                'jenis_praktik' => $b->jenis_praktik,
                'mata_kuliah' => $b->mata_kuliah,
                'peminjam' => $b->borrowerName(),
                'status' => $b->status,
            ];

            if (in_array($b->status, Borrowing::CONFIRMED_STATUSES, true)) {
                $confirmedConflicts[] = $summary;
                if ($b->isPraktikumMatkul()) {
                    $hasConfirmedMatkul = true;
                } else {
                    $hasConfirmedMandiri = true;
                }
            } else {
                $pendingConflicts[] = $summary;
            }
        }

        // Opsi 1: 1 confirmed session locks the lab room for that overlapping time window.
        // Exception: Praktikum Mata Kuliah may be submitted when only Praktik Mandiri occupies the slot
        // so Admin can override/reschedule the individual session.
        $slotLocked = $hasConfirmedMatkul || ($hasConfirmedMandiri && $jenisPraktik !== Borrowing::PRAKTIK_MATKUL);
        $overridePossible = !$hasConfirmedMatkul && $hasConfirmedMandiri && $jenisPraktik === Borrowing::PRAKTIK_MATKUL;

        return [
            'slot_locked' => $slotLocked,
            'override_possible' => $overridePossible,
            'confirmed_conflicts' => $confirmedConflicts,
            'pending_conflicts' => $pendingConflicts,
            'tool_booked_qty' => $toolBookedQty,
        ];
    }

    /**
     * Build per-tool availability info for the selected slot.
     */
    public function buildToolAvailability(Collection $tools, array $slotInspection): array
    {
        $bookedMap = $slotInspection['tool_booked_qty'] ?? [];
        $availability = [];

        foreach ($tools as $tool) {
            $booked = (int) ($bookedMap[$tool->id] ?? 0);
            $remaining = max(0, $tool->stok_total - $booked);

            $availability[$tool->id] = [
                'stok_total' => $tool->stok_total,
                'booked_qty' => $booked,
                'remaining' => $remaining,
                'has_overlap' => $booked > 0,
            ];
        }

        return $availability;
    }
}
