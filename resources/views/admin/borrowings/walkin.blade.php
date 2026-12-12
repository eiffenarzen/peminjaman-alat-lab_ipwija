@extends('layouts.app')

@section('title', 'Peminjaman Langsung (Walk-in)')

@section('content')
<div class="mb-6 flex items-center justify-between">
    <div class="flex items-center gap-4">
        <a href="{{ route('admin.borrowings.index') }}" class="p-2 bg-white border border-slate-200 rounded-xl text-slate-500 hover:text-slate-700 hover:bg-slate-50 transition-colors">
            <i data-lucide="arrow-left" class="w-5 h-5"></i>
        </a>
        <div>
            <h2 class="text-xl font-bold text-slate-800">Catat Peminjaman Langsung (Walk-in)</h2>
            <p class="text-xs text-slate-500">Tanpa notifikasi email/WA. Status langsung Dipinjam untuk praktik hari ini ({{ date('d M Y') }}).</p>
        </div>
    </div>
</div>

@if(auth()->user()->isSuperAdmin())
    <div class="bg-white rounded-2xl border border-slate-200 p-4 mb-6 flex flex-wrap items-center gap-3">
        <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Pilih Ruang Lab:</span>
        @foreach($labs as $lab)
            <a href="{{ route('admin.borrowings.walkin.create', ['ruang_lab' => $lab]) }}"
               class="px-4 py-2 rounded-xl text-sm font-semibold border transition-colors {{ $selectedLab === $lab ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100' }}">
                {{ $lab }}
            </a>
        @endforeach
    </div>
@endif

@if($headOfQueue)
    <div class="bg-amber-50 border border-amber-300 rounded-2xl p-6 mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex gap-3 items-start">
            <i data-lucide="lock" class="w-6 h-6 text-amber-600 shrink-0 mt-0.5"></i>
            <div>
                <h3 class="font-bold text-amber-900 text-base">Form Walk-in Terkunci oleh Metode FCFS</h3>
                <p class="text-sm text-amber-800 mt-1">
                    Masih ada pengajuan online di <strong>{{ $selectedLab }}</strong> yang belum dikonfirmasi:
                    <span class="font-mono font-bold">#B-{{ str_pad($headOfQueue->id, 4, '0', STR_PAD_LEFT) }}</span>
                    atas nama <strong>{{ $headOfQueue->borrowerName() }}</strong> ({{ $headOfQueue->tgl_pengajuan->format('d M Y H:i') }}).
                </p>
                <p class="text-xs text-amber-700 mt-1">Admin wajib meninjau & mengonfirmasi antrean online lebih dulu sebelum melayani peminjaman walk-in.</p>
            </div>
        </div>
        <a href="{{ route('admin.borrowings.show', $headOfQueue) }}" class="shrink-0 bg-amber-600 hover:bg-amber-700 text-white px-4 py-2.5 rounded-xl text-sm font-bold transition-colors">
            Konfirmasi Antrean #1 &rarr;
        </a>
    </div>
@endif

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2">
        <form action="{{ route('admin.borrowings.walkin.store') }}" method="POST"
              x-data="{
                  borrowerMode: '{{ old('borrower_mode', 'guest') }}',
                  jenisPraktik: '{{ old('jenis_praktik', 'Praktik Mandiri') }}',
                  userOpen: false,
                  userSearch: '',
                  userRoleFilter: '',
                  selectedUserId: '{{ old('mahasiswa_id', '') }}',
                  users: @js($registeredUsers->map(fn($u) => [
                      'id' => (string) $u->id,
                      'nama' => $u->nama_lengkap,
                      'nim' => $u->nim ?? '-',
                      'role' => $u->role,
                      'prodi' => $u->program_studi ?? '-',
                  ])->values()),
                  get selectedUserLabel() {
                      const found = this.users.find(u => u.id === String(this.selectedUserId));
                      return found ? `${found.nama} (${found.nim} • ${found.role.charAt(0).toUpperCase() + found.role.slice(1)} • ${found.prodi})` : '';
                  },
                  get filteredUsers() {
                      const q = this.userSearch.trim().toLowerCase();
                      return this.users.filter(u => {
                          if (this.userRoleFilter && u.role !== this.userRoleFilter) return false;
                          if (!q) return true;
                          return u.nama.toLowerCase().includes(q) || u.nim.toLowerCase().includes(q) || u.prodi.toLowerCase().includes(q);
                      });
                  },
                  toolSearch: '',
                  toolCategoryFilter: ''
              }"
              class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-6 {{ $headOfQueue ? 'opacity-60 pointer-events-none select-none' : '' }}">
            @csrf
            <input type="hidden" name="ruang_lab" value="{{ $selectedLab }}">

            @if($errors->any())
                <div class="bg-rose-50 border border-rose-200 text-rose-600 px-4 py-3 rounded-xl text-sm">
                    <ul class="list-disc pl-4 space-y-1">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div>
                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Mode Data Peminjam</label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="cursor-pointer">
                        <input type="radio" name="borrower_mode" value="guest" x-model="borrowerMode" class="peer sr-only">
                        <div class="rounded-xl border border-slate-200 px-4 py-2.5 text-center text-sm font-semibold text-slate-600 peer-checked:border-indigo-600 peer-checked:bg-indigo-50 peer-checked:text-indigo-700">
                            Input Langsung (Tanpa Akun)
                        </div>
                    </label>
                    <label class="cursor-pointer">
                        <input type="radio" name="borrower_mode" value="registered" x-model="borrowerMode" class="peer sr-only">
                        <div class="rounded-xl border border-slate-200 px-4 py-2.5 text-center text-sm font-semibold text-slate-600 peer-checked:border-indigo-600 peer-checked:bg-indigo-50 peer-checked:text-indigo-700">
                            Pilih Akun Terdaftar
                        </div>
                    </label>
                </div>
            </div>

            <!-- Guest Direct Input -->
            <div x-show="borrowerMode === 'guest'" class="grid grid-cols-1 md:grid-cols-2 gap-4 bg-slate-50 p-4 rounded-xl border border-slate-200">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Peran <span class="text-rose-500">*</span></label>
                    <select name="walkin_role" :required="borrowerMode === 'guest'" :disabled="borrowerMode !== 'guest'" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
                        <option value="mahasiswa" {{ old('walkin_role') === 'mahasiswa' ? 'selected' : '' }}>Mahasiswa</option>
                        <option value="dosen" {{ old('walkin_role') === 'dosen' ? 'selected' : '' }}>Dosen</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">NIM / NIDN / NUPTK <span class="text-rose-500">*</span></label>
                    <input type="text" name="walkin_nim" value="{{ old('walkin_nim') }}" :required="borrowerMode === 'guest'" :disabled="borrowerMode !== 'guest'" placeholder="Contoh: 20230102030" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Lengkap <span class="text-rose-500">*</span></label>
                    <input type="text" name="walkin_nama" value="{{ old('walkin_nama') }}" :required="borrowerMode === 'guest'" :disabled="borrowerMode !== 'guest'" placeholder="Nama peminjam" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kelas / Program Studi <span class="text-rose-500">*</span></label>
                    <input type="text" name="walkin_prodi" value="{{ old('walkin_prodi') }}" :required="borrowerMode === 'guest'" :disabled="borrowerMode !== 'guest'" placeholder="Contoh: Informatika - IP231" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
                </div>
            </div>

            <!-- Registered User Searchable Select -->
            <div x-show="borrowerMode === 'registered'" x-cloak class="bg-slate-50 p-4 rounded-xl border border-slate-200 relative" @click.outside="userOpen = false">
                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Pilih Akun Mahasiswa / Dosen <span class="text-rose-500">*</span></label>
                <input type="hidden" name="mahasiswa_id" :value="selectedUserId" :required="borrowerMode === 'registered'" :disabled="borrowerMode !== 'registered'">

                <button type="button" @click="userOpen = !userOpen; if(userOpen) $nextTick(() => $refs.userSearchInput.focus())"
                    class="flex items-center justify-between w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm bg-white text-left focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                    <span x-text="selectedUserLabel || '-- Cari & Pilih Peminjam --'" :class="selectedUserLabel ? 'text-slate-900 font-medium' : 'text-slate-400'" class="truncate mr-2"></span>
                    <i data-lucide="chevron-down" class="w-4 h-4 text-slate-400 shrink-0"></i>
                </button>

                <div x-show="userOpen" x-cloak class="mt-2 bg-white border border-slate-200 rounded-xl shadow-lg overflow-hidden z-30 relative">
                    <div class="p-2.5 border-b border-slate-100 bg-slate-50/70 space-y-2">
                        <div class="relative">
                            <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-2.5"></i>
                            <input type="text" x-model="userSearch" x-ref="userSearchInput" @keydown.enter.prevent=""
                                placeholder="Cari nama, NIM/NIDN, atau prodi..."
                                class="w-full text-sm border border-slate-200 rounded-lg py-2 pl-9 pr-3 bg-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
                        </div>
                        <div class="flex items-center gap-1.5 text-xs">
                            <button type="button" @click="userRoleFilter = ''" :class="userRoleFilter === '' ? 'bg-indigo-600 text-white' : 'bg-white text-slate-600 border border-slate-200'" class="px-2.5 py-1 rounded-lg font-semibold">Semua</button>
                            <button type="button" @click="userRoleFilter = 'mahasiswa'" :class="userRoleFilter === 'mahasiswa' ? 'bg-indigo-600 text-white' : 'bg-white text-slate-600 border border-slate-200'" class="px-2.5 py-1 rounded-lg font-semibold">Mahasiswa</button>
                            <button type="button" @click="userRoleFilter = 'dosen'" :class="userRoleFilter === 'dosen' ? 'bg-indigo-600 text-white' : 'bg-white text-slate-600 border border-slate-200'" class="px-2.5 py-1 rounded-lg font-semibold">Dosen</button>
                            <span class="ml-auto text-[11px] text-slate-400" x-text="filteredUsers.length + ' akun'"></span>
                        </div>
                    </div>
                    <ul class="max-h-56 overflow-y-auto divide-y divide-slate-50 p-1">
                        <template x-for="u in filteredUsers" :key="u.id">
                            <li>
                                <button type="button" @click="selectedUserId = u.id; userOpen = false;"
                                    class="w-full text-left px-3 py-2 rounded-lg text-sm transition-colors flex items-center justify-between gap-2"
                                    :class="selectedUserId === u.id ? 'bg-indigo-50 text-indigo-700 font-semibold' : 'text-slate-700 hover:bg-slate-50'">
                                    <div class="min-w-0">
                                        <p class="truncate" x-text="u.nama"></p>
                                        <p class="text-[11px] text-slate-500 font-mono truncate" x-text="u.nim + ' • ' + u.prodi"></p>
                                    </div>
                                    <span class="shrink-0 text-[10px] font-bold px-2 py-0.5 rounded-full" :class="u.role === 'dosen' ? 'bg-purple-100 text-purple-700' : 'bg-blue-100 text-blue-700'" x-text="u.role.charAt(0).toUpperCase() + u.role.slice(1)"></span>
                                </button>
                            </li>
                        </template>
                        <li x-show="filteredUsers.length === 0" class="p-4 text-center text-xs text-slate-500">
                            Akun peminjam tidak ditemukan.
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Jam & Jenis Praktik -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Jam Mulai <span class="text-rose-500">*</span></label>
                    <input type="time" name="jam_mulai" value="{{ old('jam_mulai', now()->format('H:i')) }}" min="08:00" max="21:29" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Jam Selesai <span class="text-rose-500">*</span></label>
                    <input type="time" name="jam_selesai" value="{{ old('jam_selesai', now()->addHours(2)->format('H:i')) }}" min="08:01" max="21:30" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Jenis Praktik <span class="text-rose-500">*</span></label>
                    <select name="jenis_praktik" x-model="jenisPraktik" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
                        <option value="Praktik Mandiri">Praktik Mandiri</option>
                        <option value="Praktikum Mata Kuliah">Praktikum Mata Kuliah</option>
                    </select>
                </div>
            </div>

            <div x-show="jenisPraktik === 'Praktikum Mata Kuliah'" x-cloak class="grid grid-cols-1 md:grid-cols-2 gap-4 bg-slate-50 p-4 rounded-xl border border-slate-200">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Mata Kuliah <span class="text-rose-500">*</span></label>
                    <input type="text" name="mata_kuliah" value="{{ old('mata_kuliah') }}" :required="jenisPraktik === 'Praktikum Mata Kuliah'" :disabled="jenisPraktik !== 'Praktikum Mata Kuliah'" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Dosen Pengampu <span class="text-rose-500">*</span></label>
                    <input type="text" name="dosen_pengampu" value="{{ old('dosen_pengampu') }}" :required="jenisPraktik === 'Praktikum Mata Kuliah'" :disabled="jenisPraktik !== 'Praktikum Mata Kuliah'" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Keperluan Praktik <span class="text-rose-500">*</span></label>
                <textarea name="keperluan" rows="2" required placeholder="Contoh: Praktik langsung di ruang lab" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">{{ old('keperluan') }}</textarea>
            </div>

            <!-- Alat Selector -->
            <div>
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-2">
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">Pilih Alat ({{ $selectedLab }})</label>
                    <div class="flex items-center gap-2">
                        <input type="text" x-model="toolSearch" @keydown.enter.prevent="" placeholder="Cari nama/kode alat..."
                            class="text-xs rounded-lg border border-slate-300 px-3 py-1.5 bg-white w-48 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
                        <select x-model="toolCategoryFilter" class="text-xs rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
                            <option value="">Semua Kategori</option>
                            @foreach($tools->pluck('kategori')->unique()->filter() as $kat)
                                <option value="{{ strtolower($kat) }}">{{ $kat }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="max-h-72 overflow-y-auto border border-slate-200 rounded-xl divide-y divide-slate-100">
                    @forelse($tools as $idx => $tool)
                        <div class="p-3 flex items-center justify-between gap-4 hover:bg-slate-50"
                             x-data="{ checked: false, qty: 1, name: @js(strtolower($tool->nama_alat)), code: @js(strtolower($tool->kode_alat)), cat: @js(strtolower($tool->kategori ?? '')) }"
                             x-show="checked || ((!toolCategoryFilter || cat === toolCategoryFilter) && (!toolSearch.trim() || name.includes(toolSearch.trim().toLowerCase()) || code.includes(toolSearch.trim().toLowerCase())))">
                            <label class="flex items-center gap-3 cursor-pointer flex-1 min-w-0">
                                <input type="checkbox" x-model="checked" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-800 truncate">{{ $tool->nama_alat }}</p>
                                    <p class="text-xs text-slate-500 font-mono">{{ $tool->kode_alat }} • {{ $tool->kategori }} • Stok fisik: {{ $tool->stok_tersedia }} unit</p>
                                </div>
                            </label>
                            <div class="flex items-center gap-2 shrink-0" x-show="checked" x-cloak>
                                <input type="hidden" :name="checked ? 'items[{{ $idx }}][tool_id]' : null" value="{{ $tool->id }}">
                                <label class="text-xs text-slate-500">Unit:</label>
                                <input type="number" :name="checked ? 'items[{{ $idx }}][jumlah_unit]' : null" x-model.number="qty" min="1" max="{{ $tool->stok_tersedia }}" class="w-16 rounded-lg border border-slate-300 px-2 py-1 text-sm text-center">
                            </div>
                        </div>
                    @empty
                        <p class="p-4 text-sm text-slate-500 text-center">Tidak ada alat dengan stok fisik tersedia di {{ $selectedLab }}.</p>
                    @endforelse
                </div>
            </div>

            <div class="pt-4 border-t border-slate-100 flex justify-end gap-3">
                <a href="{{ route('admin.borrowings.index') }}" class="px-5 py-2.5 rounded-xl border border-slate-200 text-slate-700 text-sm font-semibold hover:bg-slate-50">Batal</a>
                <button type="submit" {{ $headOfQueue ? 'disabled' : '' }} class="px-6 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold shadow-sm disabled:opacity-50">
                    Catat & Serahkan Alat
                </button>
            </div>
        </form>
    </div>

    <!-- Today's Confirmed Slots -->
    <div>
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
            <h3 class="font-bold text-slate-800 text-sm uppercase tracking-wider mb-3">Jadwal Terisi Hari Ini ({{ $selectedLab }})</h3>
            <div class="space-y-3">
                @forelse($todayConfirmed as $slot)
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-1">
                        <div class="flex justify-between items-center font-bold text-slate-800">
                            <span>{{ $slot->jamRange() }}</span>
                            <span class="px-2 py-0.5 rounded bg-blue-100 text-blue-700 text-[10px]">{{ $slot->status }}</span>
                        </div>
                        <p class="text-slate-700 font-medium">{{ $slot->borrowerName() }} • {{ $slot->jenis_praktik }}</p>
                        @if($slot->jenis_praktik === 'Praktik Mandiri' && $slot->status === 'Disetujui')
                            <a href="{{ route('admin.borrowings.show', $slot) }}" class="inline-block text-amber-700 underline font-semibold mt-1">Lihat / Geser Jadwal &rarr;</a>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-slate-500">Belum ada jadwal terkonfirmasi hari ini di {{ $selectedLab }}.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
