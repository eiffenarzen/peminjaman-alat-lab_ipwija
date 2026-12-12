<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Borrowing;
use App\Models\Item;
use App\Models\Tool;
use App\Models\User;

class DashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $lab = $user->isSuperAdmin() ? null : $user->managed_lab;

        $toolQuery = Tool::query()->when($lab, fn ($q) => $q->where('lokasi', $lab));
        $itemQuery = Item::query()->when($lab, fn ($q) => $q->where('lokasi', $lab));
        $borrowingQuery = Borrowing::query()->forLab($lab);

        $stats = [
            'total_alat' => (clone $toolQuery)->count(),
            'alat_tersedia' => (clone $toolQuery)->sum('stok_tersedia'),
            'peminjaman_menunggu' => (clone $borrowingQuery)->where('status', 'Menunggu Persetujuan')->count(),
            'peminjaman_aktif' => (clone $borrowingQuery)->whereIn('status', ['Disetujui', 'Dipinjam'])->count(),
            'total_mahasiswa' => User::whereIn('role', ['mahasiswa', 'dosen'])->count(),
            'overdue' => (clone $borrowingQuery)->overdue()->count(),
            'total_barang_inventaris' => (clone $itemQuery)->count(),
        ];

        $recentBorrowings = Borrowing::with('mahasiswa')
            ->forLab($lab)
            ->latest('tgl_pengajuan')
            ->take(5)
            ->get();

        $activeBorrowingsList = Borrowing::with('mahasiswa', 'items.tool')
            ->forLab($lab)
            ->whereIn('status', ['Disetujui', 'Dipinjam'])
            ->orderBy('tgl_rencana_kembali', 'asc')
            ->take(5)
            ->get();

        $lowStockTools = (clone $toolQuery)->where('stok_tersedia', '<=', 5)
            ->orderBy('stok_tersedia', 'asc')
            ->take(5)
            ->get();

        // Data for Chart
        $borrowingsPerMonth = Borrowing::selectRaw('MONTH(tgl_pengajuan) as month, COUNT(*) as count')
            ->forLab($lab)
            ->whereYear('tgl_pengajuan', date('Y'))
            ->groupBy('month')
            ->orderBy('month')
            ->get()
            ->pluck('count', 'month')
            ->toArray();

        $chartData = [];
        for ($i = 1; $i <= 12; $i++) {
            $chartData[] = $borrowingsPerMonth[$i] ?? 0;
        }

        return view('admin.dashboard', compact('stats', 'recentBorrowings', 'activeBorrowingsList', 'lowStockTools', 'chartData'));
    }
}
