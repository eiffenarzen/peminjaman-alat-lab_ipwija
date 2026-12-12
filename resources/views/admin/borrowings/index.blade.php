@extends('layouts.app')

@section('title', 'Kelola Peminjaman' . (auth()->user()->isSuperAdmin() ? '' : ' - ' . auth()->user()->managed_lab))

@section('content')
<!-- FCFS Status Banner per Lab -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
    @foreach($pendingHeads as $labName => $head)
        <div class="bg-white rounded-2xl border {{ $head ? 'border-amber-200 bg-amber-50/40' : 'border-emerald-200 bg-emerald-50/40' }} p-4 flex items-center justify-between gap-4 shadow-sm">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider {{ $head ? 'text-amber-700' : 'text-emerald-700' }}">Antrean FCFS • {{ $labName }}</p>
                @if($head)
                    <p class="text-sm font-semibold text-slate-800 mt-1">
                        Antrean #1: <span class="font-mono">#B-{{ str_pad($head->id, 4, '0', STR_PAD_LEFT) }}</span> ({{ $head->borrowerName() }})
                    </p>
                    <p class="text-xs text-amber-700 mt-0.5">Walk-in terkunci hingga antrean #1 dikonfirmasi.</p>
                @else
                    <p class="text-sm font-semibold text-slate-800 mt-1">Antrean online kosong</p>
                    <p class="text-xs text-emerald-700 mt-0.5">Peminjaman langsung (Walk-in) tersedia.</p>
                @endif
            </div>
            @if($head)
                <a href="{{ route('admin.borrowings.show', $head) }}" class="shrink-0 bg-amber-600 hover:bg-amber-700 text-white px-3.5 py-2 rounded-xl text-xs font-bold transition-colors">
                    Proses #1 &rarr;
                </a>
            @else
                <a href="{{ route('admin.borrowings.walkin.create', ['ruang_lab' => $labName]) }}" class="shrink-0 bg-emerald-600 hover:bg-emerald-700 text-white px-3.5 py-2 rounded-xl text-xs font-bold transition-colors">
                    + Walk-in
                </a>
            @endif
        </div>
    @endforeach
</div>

<div class="mb-6 flex flex-col lg:flex-row gap-4 justify-between items-start lg:items-center">
    <form action="{{ route('admin.borrowings.index') }}" method="GET" class="flex flex-wrap gap-3 w-full lg:w-auto">
        <div class="relative flex-1 sm:w-64">
            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                <i data-lucide="search" class="w-4 h-4 text-slate-400"></i>
            </div>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama, NIM, matkul..." class="block w-full pl-10 pr-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white shadow-[0_2px_10px_rgb(0,0,0,0.02)] outline-none transition-all">
        </div>
        @if(auth()->user()->isSuperAdmin())
            <select name="ruang_lab" class="border border-slate-200 rounded-xl text-sm py-2.5 px-4 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white shadow-[0_2px_10px_rgb(0,0,0,0.02)] outline-none transition-all">
                <option value="">Semua Ruang Lab</option>
                @foreach($labs as $lab)
                    <option value="{{ $lab }}" {{ request('ruang_lab') == $lab ? 'selected' : '' }}>{{ $lab }}</option>
                @endforeach
            </select>
        @endif
        <select name="status" class="border border-slate-200 rounded-xl text-sm py-2.5 px-4 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white shadow-[0_2px_10px_rgb(0,0,0,0.02)] outline-none transition-all">
            <option value="">Semua Status</option>
            <option value="Menunggu Persetujuan" {{ request('status') == 'Menunggu Persetujuan' ? 'selected' : '' }}>Menunggu Persetujuan</option>
            <option value="Disetujui" {{ request('status') == 'Disetujui' ? 'selected' : '' }}>Disetujui</option>
            <option value="Dipinjam" {{ request('status') == 'Dipinjam' ? 'selected' : '' }}>Dipinjam</option>
            <option value="Dikembalikan" {{ request('status') == 'Dikembalikan' ? 'selected' : '' }}>Dikembalikan</option>
            <option value="Dibatalkan" {{ request('status') == 'Dibatalkan' ? 'selected' : '' }}>Dibatalkan</option>
            <option value="Ditolak" {{ request('status') == 'Ditolak' ? 'selected' : '' }}>Ditolak</option>
            <option value="Terlambat" {{ request('status') == 'Terlambat' || request('overdue') == '1' ? 'selected' : '' }}>Terlambat</option>
        </select>
        <button type="submit" class="bg-white border border-slate-200 text-slate-700 hover:text-blue-600 hover:border-blue-300 hover:bg-blue-50 px-5 py-2.5 rounded-xl text-sm font-semibold transition-colors shadow-sm">
            Filter
        </button>
        @if(request()->anyFilled(['search', 'status', 'ruang_lab']))
            <a href="{{ route('admin.borrowings.index') }}" class="text-sm font-medium text-red-500 hover:text-red-600 flex items-center px-2 transition-colors">Reset</a>
        @endif
    </form>

    <a href="{{ route('admin.borrowings.walkin.create') }}" class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2.5 rounded-xl text-sm font-semibold shadow-sm transition-colors shrink-0">
        <i data-lucide="user-plus" class="w-4 h-4"></i> Peminjaman Walk-in
    </a>
</div>

<div class="bg-white rounded-2xl shadow-[0_2px_10px_rgb(0,0,0,0.02)] border border-slate-100 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm whitespace-nowrap">
            <thead class="bg-slate-50/80 text-slate-500 font-semibold border-b border-slate-100 text-xs uppercase tracking-wider">
                <tr>
                    <th class="px-6 py-4">ID / Antrean FCFS</th>
                    <th class="px-6 py-4">Peminjam</th>
                    <th class="px-6 py-4">Ruang Lab & Alat</th>
                    <th class="px-6 py-4">Jadwal Praktik</th>
                    <th class="px-6 py-4">Status</th>
                    <th class="px-6 py-4 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-50">
                @forelse($borrowings as $borrowing)
                    @php $queuePos = $queuePositions[$borrowing->id] ?? null; @endphp
                    <tr class="hover:bg-slate-50/80 transition-colors group">
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-2">
                                <span class="font-mono text-slate-900 font-semibold">#B-{{ str_pad($borrowing->id, 4, '0', STR_PAD_LEFT) }}</span>
                                @if($queuePos === 1)
                                    <span class="inline-flex items-center rounded-md bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800 border border-amber-200">FCFS #1</span>
                                @elseif($queuePos)
                                    <span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">Antrean #{{ $queuePos }}</span>
                                @endif
                                @if($borrowing->is_walkin)
                                    <span class="inline-flex items-center rounded-md bg-indigo-50 px-2 py-0.5 text-[10px] font-bold text-indigo-700 border border-indigo-200">Walk-in</span>
                                @endif
                            </div>
                            <div class="text-xs text-slate-500 mt-1">{{ $borrowing->tgl_pengajuan->format('d M Y H:i') }}</div>
                        </td>
                        <td class="px-6 py-4">
                            <div class="font-semibold text-slate-800">{{ $borrowing->borrowerName() }}</div>
                            <div class="text-xs text-slate-500 mt-1">{{ $borrowing->borrowerNim() }} • {{ ucfirst($borrowing->borrowerRole()) }}</div>
                        </td>
                        <td class="px-6 py-4">
                            <div class="text-[11px] font-semibold text-blue-600 mb-0.5">{{ $borrowing->ruang_lab }}</div>
                            <div class="max-w-[200px] truncate text-slate-700 font-medium" title="{{ $borrowing->items->pluck('tool.nama_alat')->implode(', ') }}">
                                {{ $borrowing->items->first()?->tool?->nama_alat ?? '-' }} 
                                @if($borrowing->items->count() > 1)
                                    <span class="text-[10px] font-bold text-slate-500 bg-slate-200/50 px-1.5 py-0.5 rounded ml-1">+{{ $borrowing->items->count() - 1 }}</span>
                                @endif
                            </div>
                            <div class="text-[11px] text-slate-500 mt-1">
                                {{ $borrowing->items->sum('jumlah_unit') }} unit •
                                <span class="font-semibold {{ $borrowing->isPraktikumMatkul() ? 'text-indigo-600' : 'text-slate-600' }}">{{ $borrowing->jenis_praktik }}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <div class="text-slate-700 font-medium">{{ $borrowing->tgl_rencana_pinjam->format('d M Y') }}</div>
                            <div class="text-xs text-slate-500 mt-0.5">{{ $borrowing->jamRange() }}</div>
                            @if($borrowing->isOverdue())
                                <div class="text-xs text-red-600 font-bold mt-1 flex items-center gap-1"><i data-lucide="alert-circle" class="w-3 h-3"></i> Terlambat</div>
                            @endif
                        </td>
                        <td class="px-6 py-4">
                            @if($borrowing->status == 'Menunggu Persetujuan')
                                <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-700">Menunggu Persetujuan</span>
                            @elseif($borrowing->status == 'Disetujui')
                                <span class="inline-flex items-center rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-medium text-blue-700">Disetujui</span>
                            @elseif($borrowing->status == 'Dipinjam')
                                <span class="inline-flex items-center rounded-full bg-purple-100 px-2.5 py-0.5 text-xs font-medium text-purple-700">Dipinjam</span>
                            @elseif($borrowing->status == 'Dikembalikan')
                                <span class="inline-flex items-center rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-medium text-green-700">Dikembalikan</span>
                            @elseif($borrowing->status == 'Dibatalkan')
                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600">Dibatalkan</span>
                            @else
                                <span class="inline-flex items-center rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-medium text-red-700">Ditolak</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 text-center">
                            <a href="{{ route('admin.borrowings.show', $borrowing) }}" class="inline-flex items-center justify-center bg-white border border-slate-200 text-slate-700 hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors shadow-sm">
                                Detail & Proses
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-6 py-12 text-center text-slate-500">
                            <div class="w-16 h-16 bg-slate-50 rounded-2xl flex items-center justify-center mx-auto mb-4 border border-slate-100">
                                <i data-lucide="inbox" class="w-8 h-8 text-slate-300"></i>
                            </div>
                            <p class="text-base font-semibold text-slate-700 mb-1">Tidak ada data peminjaman</p>
                            <p class="text-sm">Belum ada pengajuan peminjaman atau sesuai dengan filter.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($borrowings->hasPages())
        <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/50">
            {{ $borrowings->links() }}
        </div>
    @endif
</div>
@endsection
