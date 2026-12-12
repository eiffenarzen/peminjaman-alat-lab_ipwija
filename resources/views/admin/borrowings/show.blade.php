@extends('layouts.app')

@section('title', 'Detail Peminjaman #B-'.str_pad($borrowing->id, 4, '0', STR_PAD_LEFT))

@section('content')
<div class="mb-6 flex items-center justify-between">
    <div class="flex items-center gap-4">
        <a href="{{ route('admin.borrowings.index') }}" class="p-2 bg-white border border-slate-200 rounded-xl text-slate-500 hover:text-slate-700 hover:bg-slate-50 transition-colors">
            <i data-lucide="arrow-left" class="w-5 h-5"></i>
        </a>
        <div>
            <h2 class="text-xl font-bold text-slate-800">Detail Peminjaman</h2>
            <p class="text-xs text-slate-500">{{ $borrowing->ruang_lab }} {{ $borrowing->is_walkin ? '• Walk-in Langsung' : '' }}</p>
        </div>
    </div>
    
    <div>
        @if($borrowing->status == 'Menunggu Persetujuan')
            <span class="inline-flex items-center rounded-md bg-amber-50 px-3 py-1.5 text-sm font-medium text-amber-700 ring-1 ring-inset ring-amber-600/20 shadow-sm"><span class="w-2 h-2 rounded-full bg-amber-500 mr-2 animate-pulse"></span> Menunggu Persetujuan</span>
        @elseif($borrowing->status == 'Disetujui')
            <span class="inline-flex items-center rounded-md bg-blue-50 px-3 py-1.5 text-sm font-medium text-blue-700 ring-1 ring-inset ring-blue-600/20 shadow-sm"><span class="w-2 h-2 rounded-full bg-blue-500 mr-2"></span> Disetujui</span>
        @elseif($borrowing->status == 'Dipinjam')
            <span class="inline-flex items-center rounded-md bg-purple-50 px-3 py-1.5 text-sm font-medium text-purple-700 ring-1 ring-inset ring-purple-600/20 shadow-sm"><span class="w-2 h-2 rounded-full bg-purple-500 mr-2"></span> Sedang Dipinjam</span>
        @elseif($borrowing->status == 'Dikembalikan')
            <span class="inline-flex items-center rounded-md bg-emerald-50 px-3 py-1.5 text-sm font-medium text-emerald-700 ring-1 ring-inset ring-emerald-600/20 shadow-sm"><span class="w-2 h-2 rounded-full bg-emerald-500 mr-2"></span> Dikembalikan</span>
        @elseif($borrowing->status == 'Dibatalkan')
            <span class="inline-flex items-center rounded-md bg-slate-100 px-3 py-1.5 text-sm font-medium text-slate-700 ring-1 ring-inset ring-slate-600/20 shadow-sm"><span class="w-2 h-2 rounded-full bg-slate-500 mr-2"></span> Dibatalkan</span>
        @else
            <span class="inline-flex items-center rounded-md bg-rose-50 px-3 py-1.5 text-sm font-medium text-rose-700 ring-1 ring-inset ring-rose-600/20 shadow-sm"><span class="w-2 h-2 rounded-full bg-rose-500 mr-2"></span> Ditolak</span>
        @endif
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Left Column: Details -->
    <div class="lg:col-span-2 space-y-6">
        <!-- Borrower Info -->
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 bg-slate-50 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i data-lucide="user" class="w-4 h-4 text-slate-400"></i>
                    <h3 class="font-semibold text-slate-800">Informasi Peminjam</h3>
                </div>
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $borrowing->borrowerRole() === 'dosen' ? 'bg-purple-100 text-purple-700' : 'bg-blue-100 text-blue-700' }}">
                        Sebagai {{ ucfirst($borrowing->borrowerRole()) }}
                    </span>
                    @if($borrowing->is_walkin)
                        <span class="inline-flex items-center rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-semibold text-indigo-700">Walk-in</span>
                    @endif
                </div>
            </div>
            <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-y-4 gap-x-8">
                <div>
                    <p class="text-xs text-slate-500 mb-1">Nama Lengkap</p>
                    <p class="font-medium text-slate-900">{{ $borrowing->borrowerName() }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500 mb-1">{{ $borrowing->borrowerRole() === 'dosen' ? 'NIDN / NUPTK' : 'NIM' }}</p>
                    <p class="font-medium text-slate-900">{{ $borrowing->borrowerNim() }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500 mb-1">Email</p>
                    <p class="font-medium text-slate-900">{{ $borrowing->borrowerEmail() ?: '- (Walk-in)' }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500 mb-1">Program Studi / Kelas</p>
                    <p class="font-medium text-slate-900">{{ $borrowing->borrowerProdi() }}</p>
                </div>
                <div class="md:col-span-2">
                    <p class="text-xs text-slate-500 mb-1">Nomor WhatsApp</p>
                    <p class="font-medium text-slate-900">{{ $borrowing->borrowerWhatsapp() ?: '-' }}</p>
                </div>
            </div>
        </div>

        <!-- Borrowing Details -->
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 bg-slate-50 flex items-center gap-2">
                <i data-lucide="calendar" class="w-4 h-4 text-slate-400"></i>
                <h3 class="font-semibold text-slate-800">Jadwal & Keperluan Praktik</h3>
            </div>
            <div class="p-6">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                    <div class="bg-indigo-50/50 border border-indigo-100 rounded-xl p-4">
                        <p class="text-xs text-indigo-600 font-medium mb-1 uppercase tracking-wider">Ruang Lab</p>
                        <p class="text-sm font-bold text-slate-900">{{ $borrowing->ruang_lab }}</p>
                    </div>
                    <div class="bg-indigo-50/50 border border-indigo-100 rounded-xl p-4">
                        <p class="text-xs text-indigo-600 font-medium mb-1 uppercase tracking-wider">Tanggal Praktik</p>
                        <p class="text-sm font-bold text-slate-900">{{ $borrowing->tgl_rencana_pinjam->format('d M Y') }}</p>
                    </div>
                    <div class="bg-indigo-50/50 border border-indigo-100 rounded-xl p-4">
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="text-xs text-indigo-600 font-medium mb-1 uppercase tracking-wider">Jam Praktik</p>
                                <p class="text-sm font-bold text-slate-900 {{ $borrowing->isOverdue() ? 'text-rose-600' : '' }}">{{ $borrowing->jamRange() }}</p>
                            </div>
                            @if($borrowing->isOverdue())
                                <div class="flex items-center gap-1 bg-rose-100 text-rose-700 px-2 py-0.5 rounded text-[10px] font-bold border border-rose-200 animate-pulse">
                                    TERLAMBAT
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div class="bg-slate-50 rounded-xl p-3.5 border border-slate-100">
                        <p class="text-xs text-slate-500 uppercase tracking-wider font-medium mb-1">Jenis Praktik</p>
                        <p class="text-sm font-bold text-slate-800">{{ $borrowing->jenis_praktik }}</p>
                    </div>
                    @if($borrowing->isPraktikumMatkul())
                        <div class="bg-slate-50 rounded-xl p-3.5 border border-slate-100">
                            <p class="text-xs text-slate-500 uppercase tracking-wider font-medium mb-1">Mata Kuliah & Dosen Pengampu</p>
                            <p class="text-sm font-bold text-slate-800">{{ $borrowing->mata_kuliah }} ({{ $borrowing->dosen_pengampu }})</p>
                        </div>
                    @endif
                </div>

                <div>
                    <p class="text-xs text-slate-500 mb-2 uppercase tracking-wider font-medium">Keperluan Praktikum</p>
                    <div class="bg-slate-50 rounded-xl p-4 text-sm text-slate-700 leading-relaxed border border-slate-100">
                        {{ $borrowing->keperluan }}
                    </div>
                </div>
            </div>
        </div>

        <!-- Items List -->
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 bg-slate-50 flex justify-between items-center">
                <h3 class="font-semibold text-slate-800 flex items-center gap-2">
                    <i data-lucide="package" class="w-4 h-4 text-slate-400"></i>
                    Daftar Alat ({{ $borrowing->items->sum('jumlah_unit') }} unit)
                </h3>
            </div>
            <div class="p-0">
                <table class="w-full text-left text-sm whitespace-nowrap">
                    <thead class="bg-white text-slate-500 border-b border-slate-100">
                        <tr>
                            <th class="px-6 py-3 font-medium">Kode</th>
                            <th class="px-6 py-3 font-medium">Nama Alat</th>
                            <th class="px-6 py-3 text-center font-medium">Jumlah</th>
                            @if($borrowing->status == 'Dikembalikan')
                                <th class="px-6 py-3 font-medium">Kondisi Kembali</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach($borrowing->items as $item)
                        <tr class="hover:bg-slate-50/50">
                            <td class="px-6 py-4 font-mono text-xs text-slate-500">{{ $item->tool->kode_alat }}</td>
                            <td class="px-6 py-4 font-medium text-slate-800">{{ $item->tool->nama_alat }}</td>
                            <td class="px-6 py-4 text-center">
                                <span class="bg-indigo-50 text-indigo-700 px-2.5 py-1 rounded-md font-semibold border border-indigo-100">{{ $item->jumlah_unit }}</span>
                            </td>
                            @if($borrowing->status == 'Dikembalikan')
                                <td class="px-6 py-4">
                                    <div class="flex flex-col gap-1.5">
                                        @if($item->kondisi_detail)
                                            @php $kondisiDetail = json_decode($item->kondisi_detail, true); @endphp
                                            <div class="flex flex-wrap gap-1">
                                                @if(is_array($kondisiDetail))
                                                    @foreach($kondisiDetail as $k => $v)
                                                        <span class="inline-flex items-center rounded bg-{{ $k == 'Baik' ? 'emerald' : 'rose' }}-50 px-2 py-0.5 text-[10px] font-medium text-{{ $k == 'Baik' ? 'emerald' : 'rose' }}-700 ring-1 ring-inset ring-{{ $k == 'Baik' ? 'emerald' : 'rose' }}-600/10">
                                                            {{ $v }} {{ $k }}
                                                        </span>
                                                    @endforeach
                                                @endif
                                            </div>
                                        @else
                                            @if($item->kondisi_saat_kembali == 'Baik')
                                                <span class="text-emerald-600 flex items-center gap-1 text-xs font-medium"><i data-lucide="check" class="w-3.5 h-3.5"></i> Baik</span>
                                            @else
                                                <span class="text-rose-600 flex items-center gap-1 text-xs font-medium"><i data-lucide="alert-triangle" class="w-3.5 h-3.5"></i> {{ $item->kondisi_saat_kembali }}</span>
                                            @endif
                                        @endif
                                        
                                        @if($item->catatan_pengembalian)
                                            <div class="text-[11px] text-slate-600 bg-slate-50 p-2 rounded-lg border border-slate-100 max-w-xs whitespace-normal leading-relaxed">
                                                <span class="font-semibold text-slate-700 block mb-0.5">Catatan Admin:</span>
                                                {{ $item->catatan_pengembalian }}
                                            </div>
                                        @endif
                                    </div>
                                </td>
                            @endif
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Right Column: Actions -->
    <div class="space-y-6">
        @if($borrowing->status == 'Menunggu Persetujuan')
            <div class="bg-white rounded-2xl shadow-md border border-indigo-100 overflow-hidden relative">
                <div class="absolute top-0 left-0 w-full h-1 {{ $isHeadOfQueue ? 'bg-indigo-500' : 'bg-amber-500' }}"></div>
                <div class="p-6">
                    <h3 class="font-bold text-lg text-slate-800 mb-3 flex items-center gap-2">
                        <i data-lucide="check-square" class="w-5 h-5 text-indigo-600"></i> Tindakan Admin (FCFS)
                    </h3>

                    @if(!empty($slotInspection['confirmed_conflicts']))
                        <div class="mb-4 bg-rose-50 border border-rose-200 text-rose-800 p-3.5 rounded-xl text-xs space-y-1.5">
                            <p class="font-bold">Bentrok Slot Terkonfirmasi:</p>
                            @foreach($slotInspection['confirmed_conflicts'] as $conf)
                                <div>
                                    <a href="{{ route('admin.borrowings.show', $conf['id']) }}" class="underline font-bold">{{ $conf['kode'] }}</a>
                                    ({{ $conf['jenis_praktik'] }} • {{ $conf['jam_range'] }}) — {{ $conf['peminjam'] }}
                                </div>
                            @endforeach
                            @if($slotInspection['override_possible'])
                                <p class="text-[11px] text-rose-700">Buka detail booking Praktik Mandiri di atas untuk mengalihkan jadwalnya sebelum menyetujui Praktikum Mata Kuliah ini.</p>
                            @endif
                        </div>
                    @endif

                    @if($isHeadOfQueue)
                        <div class="mb-4 bg-emerald-50 border border-emerald-200 text-emerald-800 px-3.5 py-2.5 rounded-xl text-xs font-semibold">
                            Antrean FCFS #1 untuk {{ $borrowing->ruang_lab }} — Siap dikonfirmasi.
                        </div>

                        <div class="space-y-3">
                            <form action="{{ route('admin.borrowings.approve', $borrowing) }}" method="POST">
                                @csrf
                                <button type="submit" class="w-full flex items-center justify-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white py-3 px-4 rounded-xl font-semibold shadow-sm transition-all hover:shadow-md">
                                    <i data-lucide="check" class="w-4 h-4"></i> Setujui Pengajuan
                                </button>
                            </form>
                            
                            <div x-data="{ open: false }">
                                <button @click="open = !open" type="button" class="w-full flex items-center justify-center gap-2 bg-white border border-rose-200 text-rose-600 hover:bg-rose-50 py-3 px-4 rounded-xl font-semibold transition-colors">
                                    <i data-lucide="x" class="w-4 h-4"></i> Tolak Pengajuan
                                </button>
                                
                                <div x-show="open" x-cloak class="mt-4 p-4 bg-rose-50 border border-rose-100 rounded-xl" x-transition>
                                    <form action="{{ route('admin.borrowings.reject', $borrowing) }}" method="POST">
                                        @csrf
                                        <label class="block text-xs font-semibold text-rose-800 mb-1.5">Alasan Penolakan <span class="text-rose-500">*</span></label>
                                        <textarea name="catatan_admin" required rows="2" placeholder="Alasan penolakan..." class="w-full rounded-xl border border-rose-300 px-4 py-2.5 text-sm focus:ring-2 focus:ring-rose-500 focus:border-rose-500 transition-colors bg-white shadow-sm mb-3"></textarea>
                                        <button type="submit" class="w-full bg-rose-600 hover:bg-rose-700 text-white py-2 rounded-lg text-sm font-medium transition-colors shadow-sm">Konfirmasi Tolak</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="bg-amber-50 border border-amber-200 text-amber-800 p-4 rounded-xl text-xs space-y-3">
                            <p class="font-bold">Terkunci oleh Metode FCFS</p>
                            <p>Masih ada pengajuan lebih awal di <strong>{{ $borrowing->ruang_lab }}</strong> yang belum dikonfirmasi:
                                <span class="font-mono font-bold">#B-{{ str_pad($headOfQueue->id, 4, '0', STR_PAD_LEFT) }}</span> ({{ $headOfQueue->borrowerName() }}).
                            </p>
                            <a href="{{ route('admin.borrowings.show', $headOfQueue) }}" class="inline-flex items-center gap-1.5 bg-amber-600 hover:bg-amber-700 text-white px-3 py-2 rounded-lg font-bold transition-colors">
                                Buka Antrean #1 &rarr;
                            </a>
                        </div>
                    @endif
                </div>
            </div>
        @elseif($borrowing->status == 'Disetujui')
            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
                <h3 class="font-bold text-lg text-slate-800 mb-2">Penyerahan Alat</h3>
                <p class="text-sm text-slate-500 mb-6">Peminjam akan mengambil alat. Konfirmasi jika alat sudah diserahkan.</p>
                <form action="{{ route('admin.borrowings.handover', $borrowing) }}" method="POST">
                    @csrf
                    <button type="submit" class="w-full flex items-center justify-center gap-2 bg-blue-600 hover:bg-blue-700 text-white py-3 px-4 rounded-xl font-semibold shadow-sm transition-all hover:shadow-md">
                        <i data-lucide="package-check" class="w-5 h-5"></i> Alat Diserahkan
                    </button>
                </form>
            </div>
        @elseif($borrowing->status == 'Dipinjam')
            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
                <h3 class="font-bold text-lg text-slate-800 mb-2">Pengembalian Alat</h3>
                <p class="text-sm text-slate-500 mb-6">Peminjam mengembalikan alat. Cek kondisi alat sebelum mencatat.</p>
                <a href="{{ route('admin.borrowings.return', $borrowing) }}" class="w-full flex items-center justify-center gap-2 bg-[#155DFC] hover:bg-[#114bca] text-white py-3 px-4 rounded-xl font-semibold shadow-sm transition-all hover:shadow-md">
                    <i data-lucide="clipboard-check" class="w-5 h-5"></i> Form Pengembalian
                </a>
            </div>
        @endif

        @if($borrowing->jenis_praktik === 'Praktik Mandiri' && in_array($borrowing->status, ['Menunggu Persetujuan', 'Disetujui']))
            <div class="bg-white rounded-2xl shadow-sm border border-amber-200 p-6" x-data="{ openOverride: false }">
                <h3 class="font-bold text-sm text-slate-800 uppercase tracking-wider mb-1">Prioritas Jadwal Kuliah</h3>
                <p class="text-xs text-slate-500 mb-3">Jika slot jam ini dibutuhkan untuk Praktikum Mata Kuliah / Kelas, alihkan booking mandiri ini dengan notifikasi otomatis ke peminjam.</p>
                <button type="button" @click="openOverride = !openOverride" class="w-full flex items-center justify-center gap-2 bg-amber-50 border border-amber-300 text-amber-800 hover:bg-amber-100 py-2.5 px-4 rounded-xl text-xs font-bold transition-colors">
                    <i data-lucide="calendar-x" class="w-4 h-4"></i> Batalkan / Geser untuk Jadwal Kuliah
                </button>
                <div x-show="openOverride" x-cloak class="mt-4 p-4 bg-amber-50/70 border border-amber-200 rounded-xl">
                    <form action="{{ route('admin.borrowings.override', $borrowing) }}" method="POST">
                        @csrf
                        <label class="block text-xs font-semibold text-amber-900 mb-1.5">Alasan Pengalihan (Nama Matkul/Kelas) <span class="text-rose-500">*</span></label>
                        <textarea name="catatan_admin" required rows="2" placeholder="Contoh: Ruang dipakai Praktikum Mata Kuliah Basis Data" class="w-full rounded-xl border border-amber-300 px-3 py-2 text-sm bg-white mb-3"></textarea>
                        <button type="submit" class="w-full bg-amber-600 hover:bg-amber-700 text-white py-2 rounded-lg text-xs font-bold transition-colors">Konfirmasi Alihkan Jadwal</button>
                    </form>
                </div>
            </div>
        @endif

        <!-- Status Info & Logs -->
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
            <h3 class="font-semibold text-slate-800 mb-4 text-sm uppercase tracking-wider">Log Riwayat</h3>
            <div class="relative pl-4 border-l-2 border-slate-100 space-y-6">
                <div class="relative">
                    <div class="absolute -left-[21px] top-1 w-2.5 h-2.5 rounded-full bg-amber-500 ring-4 ring-white"></div>
                    <p class="text-sm font-medium text-slate-900">{{ $borrowing->is_walkin ? 'Peminjaman walk-in dicatat' : 'Pengajuan dibuat' }}</p>
                    <p class="text-xs text-slate-500">{{ $borrowing->tgl_pengajuan->format('d M Y, H:i') }}</p>
                </div>
                
                @if($borrowing->diproses_oleh)
                    <div class="relative">
                        <div class="absolute -left-[21px] top-1 w-2.5 h-2.5 rounded-full {{ in_array($borrowing->status, ['Ditolak', 'Dibatalkan']) ? 'bg-rose-500' : 'bg-blue-500' }} ring-4 ring-white"></div>
                        <p class="text-sm font-medium text-slate-900">
                            @if($borrowing->status == 'Ditolak') Ditolak oleh Admin
                            @elseif($borrowing->status == 'Dibatalkan') Dialihkan/Dibatalkan oleh Admin
                            @elseif($borrowing->is_walkin) Diproses langsung oleh Admin
                            @else Disetujui oleh Admin
                            @endif
                        </p>
                        <p class="text-xs text-slate-500">{{ $borrowing->updated_at->format('d M Y, H:i') }}</p>
                        <p class="text-xs text-slate-400 mt-1">{{ $borrowing->admin?->nama_lengkap ?? '-' }}</p>
                        @if($borrowing->catatan_admin)
                            <div class="mt-2 text-xs bg-slate-50 p-2 rounded border border-slate-100 text-slate-600">
                                "{{ $borrowing->catatan_admin }}"
                            </div>
                        @endif
                    </div>
                @elseif($borrowing->status == 'Dibatalkan')
                    <div class="relative">
                        <div class="absolute -left-[21px] top-1 w-2.5 h-2.5 rounded-full bg-slate-400 ring-4 ring-white"></div>
                        <p class="text-sm font-medium text-slate-900">Dibatalkan oleh peminjam</p>
                        <p class="text-xs text-slate-500">{{ $borrowing->updated_at->format('d M Y, H:i') }}</p>
                    </div>
                @endif
                
                @if(in_array($borrowing->status, ['Dipinjam', 'Dikembalikan']))
                    <div class="relative">
                        <div class="absolute -left-[21px] top-1 w-2.5 h-2.5 rounded-full bg-purple-500 ring-4 ring-white"></div>
                        <p class="text-sm font-medium text-slate-900">Alat diambil (Dipinjam)</p>
                    </div>
                @endif
                
                @if($borrowing->status == 'Dikembalikan')
                    <div class="relative">
                        <div class="absolute -left-[21px] top-1 w-2.5 h-2.5 rounded-full bg-emerald-500 ring-4 ring-white"></div>
                        <p class="text-sm font-medium text-slate-900">Alat dikembalikan</p>
                        <p class="text-xs text-slate-500">{{ $borrowing->updated_at->format('d M Y, H:i') }}</p>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
