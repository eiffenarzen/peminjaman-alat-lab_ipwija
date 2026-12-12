@extends('layouts.app')

@section('title', 'Katalog Alat ' . ucfirst(auth()->user()->role))

@section('content')
    <style>
        @media (min-width: 1024px) {
            .cart-open-padding {
                padding-right: 28rem !important;
            }
        }
    </style>
    <div x-data="catalogCart()" class="transition-[padding] duration-500 ease-in-out"
        :class="{'cart-open-padding': isCartOpen}">
        <!-- Search Section -->
        <div class="bg-white rounded-2xl p-4 shadow-[0_2px_10px_rgb(0,0,0,0.02)] border border-slate-100 mb-8">
            <form action="{{ route('mahasiswa.catalog.index') }}" method="GET"
                class="flex flex-col lg:flex-row gap-4 items-center">
                <div class="relative flex-1 w-full">
                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                        <i data-lucide="search" class="w-5 h-5 text-slate-400"></i>
                    </div>
                    <input type="text" name="search" value="{{ request('search') }}"
                        placeholder="Cari nama atau kode alat..."
                        class="block w-full pl-11 pr-4 py-2.5 bg-slate-50 border-slate-200 rounded-xl text-slate-800 placeholder-slate-400 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-200 transition-colors sm:text-sm">
                </div>

                <div class="w-full lg:w-auto flex flex-wrap sm:flex-nowrap items-center gap-3">
                    <select name="lokasi"
                        class="bg-slate-50 border-slate-200 text-slate-700 rounded-xl py-2.5 px-4 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-200 cursor-pointer w-full sm:w-auto sm:text-sm font-medium transition-colors">
                        <option value="">Semua Ruang Lab</option>
                        @foreach($labs as $lab)
                            <option value="{{ $lab }}" {{ request('lokasi') == $lab ? 'selected' : '' }}>{{ $lab }}</option>
                        @endforeach
                    </select>
                    <select name="kategori"
                        class="bg-slate-50 border-slate-200 text-slate-700 rounded-xl py-2.5 px-4 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-200 cursor-pointer w-full sm:w-auto sm:text-sm font-medium transition-colors">
                        <option value="">Semua Kategori</option>
                        @foreach($kategoris as $kat)
                            <option value="{{ $kat }}" {{ request('kategori') == $kat ? 'selected' : '' }}>{{ $kat }}</option>
                        @endforeach
                    </select>
                    <button type="submit"
                        class="bg-blue-600 text-white hover:bg-blue-700 px-6 py-2.5 rounded-xl font-semibold transition-all duration-300 shadow-sm shrink-0 sm:text-sm">
                        Cari Alat
                    </button>
                </div>
            </form>

            @if(request()->anyFilled(['search', 'kategori', 'lokasi']))
                <div class="mt-4 pt-4 border-t border-slate-100 flex items-center justify-between">
                    <span class="text-sm text-slate-500">Hasil pencarian filter aktif</span>
                    <a href="{{ route('mahasiswa.catalog.index') }}"
                        class="text-xs font-semibold text-rose-600 hover:text-rose-700 bg-rose-50 hover:bg-rose-100 px-3 py-1.5 rounded-lg transition-colors flex items-center gap-1.5">
                        <i data-lucide="x" class="w-3 h-3"></i> Reset Filter
                    </a>
                </div>
            @endif
        </div>

        <!-- Tools Grid -->
        <div class="mb-6 flex justify-between items-center">
            <div>
                <h3 class="text-2xl font-bold text-slate-800 tracking-tight">Alat Tersedia</h3>
                <p class="text-xs text-slate-500 mt-0.5">Praktik dilakukan di ruang lab & dikembalikan di hari yang sama (08:00 - 21:30).</p>
            </div>
            <button type="button" @click="isCartOpen = true"
                class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-xl text-sm font-bold transition-all flex items-center gap-2 shadow-sm hover:shadow-md hover:-translate-y-0.5">
                <i data-lucide="shopping-cart" class="w-4 h-4"></i> Keranjang
                <span x-cloak x-show="totalItems > 0"
                    class="bg-rose-500 text-white text-[10px] font-bold px-2 py-0.5 rounded-full"
                    x-text="totalItems"></span>
            </button>
        </div>

        <div class="grid gap-6 transition-all duration-500"
            :class="isCartOpen ? 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4' : 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-5'">
            @forelse($tools as $tool)
                <div
                    class="bg-white rounded-2xl shadow-[0_2px_10px_rgb(0,0,0,0.02)] border border-slate-100 overflow-hidden hover:shadow-[0_8px_30px_rgb(0,0,0,0.06)] hover:-translate-y-1 transition-all duration-300 group flex flex-col">
                    <div class="h-52 relative flex items-center justify-center overflow-hidden bg-white p-2">
                        @if($tool->foto_alat)
                            <img src="{{ Storage::url($tool->foto_alat) }}" alt="{{ $tool->nama_alat }}"
                                class="w-full h-full object-contain transition-transform duration-500 group-hover:scale-105">
                        @else
                            <i data-lucide="cpu"
                                class="w-16 h-16 text-slate-300 group-hover:text-blue-300 transition-all duration-500 relative z-10 group-hover:scale-110"></i>
                        @endif
                    </div>
                    <div class="p-6 flex flex-col flex-1">
                        <div class="flex justify-between items-start gap-2 mb-2">
                            <p class="text-[11px] font-mono font-semibold text-slate-400 truncate">{{ $tool->kode_alat }}</p>
                            <span
                                class="inline-flex items-center rounded bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-600 border border-slate-200 shrink-0 whitespace-nowrap">{{ $tool->kategori }}</span>
                        </div>
                        <h4 class="font-bold text-slate-800 text-lg mb-2 line-clamp-1 group-hover:text-blue-600 transition-colors"
                            title="{{ $tool->nama_alat }}">{{ $tool->nama_alat }}</h4>
                        <p class="text-sm text-slate-500 line-clamp-2 mb-5 flex-1">
                            {{ $tool->deskripsi ?? 'Tidak ada deskripsi.' }}</p>

                        <div class="mt-auto pt-4 border-t border-slate-100 border-dashed mb-3 space-y-2.5">
                            <div class="text-[11px] font-semibold text-slate-500 flex items-center gap-1.5">
                                <i data-lucide="map-pin" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                <span class="text-slate-700 truncate">{{ $tool->lokasi ?? '-' }}</span>
                            </div>
                            <div
                                class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1 bg-green-50 px-3 py-2 rounded-xl border border-green-100/50">
                                <div class="flex items-center gap-1.5 whitespace-nowrap">
                                    <i data-lucide="box" class="w-4 h-4 text-green-500 shrink-0"></i>
                                    <span class="text-green-600/80 text-[10px] sm:text-[11px] font-bold uppercase tracking-wider">Stok Lab</span>
                                </div>
                                <span class="font-black text-green-700 text-sm whitespace-nowrap">{{ $tool->stok_total }}
                                    <span class="text-[10px] font-semibold text-green-600/60 uppercase">Unit</span></span>
                            </div>
                        </div>

                        <button type="button"
                            @click="addToCart({{ $tool->id }}, '{{ $tool->kode_alat }}', '{{ addslashes($tool->nama_alat) }}', {{ $tool->stok_total }}, '{{ addslashes($tool->lokasi ?? '') }}')"
                            class="w-full bg-blue-50 hover:bg-blue-600 text-blue-600 hover:text-white border border-blue-100 hover:border-blue-600 px-4 py-2 rounded-xl text-sm font-bold transition-all duration-300 flex items-center justify-center gap-2">
                            <i data-lucide="plus" class="w-4 h-4"></i> Tambah ke Keranjang
                        </button>
                    </div>
                </div>
            @empty
                <div
                    class="col-span-full py-20 text-center bg-white rounded-[2rem] border border-slate-200 border-dashed shadow-sm">
                    <div
                        class="w-20 h-20 bg-slate-50 rounded-full flex items-center justify-center mx-auto mb-5 border border-slate-100">
                        <i data-lucide="search-x" class="w-10 h-10 text-slate-400"></i>
                    </div>
                    <h3 class="text-xl font-bold text-slate-800 mb-2 tracking-tight">Alat tidak ditemukan</h3>
                    <p class="text-slate-500 font-medium max-w-md mx-auto">Coba gunakan kata kunci pencarian lain atau pilih
                        kategori yang berbeda.</p>
                </div>
            @endforelse
        </div>

        @if($tools->hasPages())
            <div class="mt-10 bg-white px-6 py-4 rounded-2xl shadow-sm border border-slate-100 w-full">
                {{ $tools->links() }}
            </div>
        @endif

        <!-- Cart Slide-over Panel -->
        <div x-cloak x-show="isCartOpen" x-transition:enter="transform transition ease-in-out duration-300 sm:duration-400"
            x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
            x-transition:leave="transform transition ease-in-out duration-300 sm:duration-400"
            x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
            class="fixed inset-y-0 right-0 z-50 w-full max-w-md shadow-2xl border-l border-slate-200 bg-white">

            <form action="{{ route('mahasiswa.borrowings.store') }}" method="POST" class="flex h-full flex-col bg-white">
                @csrf
                <input type="hidden" name="ruang_lab" :value="ruangLab">

                <div class="flex items-center justify-between px-6 py-5 border-b border-slate-100 bg-white">
                    <h2 class="text-lg font-extrabold text-slate-800 flex items-center gap-2" id="slide-over-title">
                        <i data-lucide="shopping-cart" class="w-5 h-5 text-blue-600"></i> Keranjang Peminjaman
                    </h2>
                    <button type="button" @click="isCartOpen = false"
                        class="relative rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-100 p-2 transition-colors">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto px-6 py-6 space-y-5 bg-slate-50/50">

                    @if($errors->any())
                        <div class="bg-rose-50 border border-rose-200 text-rose-600 px-4 py-3 rounded-xl text-sm">
                            <ul class="list-disc pl-4 space-y-1">
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if(session('error'))
                        <div class="bg-rose-50 border border-rose-200 text-rose-600 px-4 py-3 rounded-xl text-sm font-medium">
                            {{ session('error') }}
                        </div>
                    @endif

                    <!-- Lab Mismatch Alert -->
                    <div x-show="labMismatchAlert" x-cloak class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-xs font-medium flex gap-2 items-start">
                        <i data-lucide="alert-triangle" class="w-4 h-4 shrink-0 text-amber-600 mt-0.5"></i>
                        <div class="flex-1">
                            <span x-text="labMismatchAlert"></span>
                        </div>
                        <button type="button" @click="labMismatchAlert = ''" class="text-amber-600 hover:text-amber-800 font-bold">&times;</button>
                    </div>

                    <!-- Selected Ruang Lab Badge -->
                    <div x-show="ruangLab" x-cloak class="bg-blue-50 border border-blue-200 rounded-xl px-4 py-3 flex items-center justify-between">
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-blue-600">Ruang Lab Praktik</p>
                            <p class="text-sm font-bold text-slate-800" x-text="ruangLab"></p>
                        </div>
                        <button type="button" @click="clearCart()" class="text-xs font-semibold text-rose-600 hover:text-rose-700 bg-white px-2.5 py-1 rounded-lg border border-rose-200">
                            Kosongkan
                        </button>
                    </div>

                    <!-- Selected Items -->
                    <div>
                        <h3 class="text-sm font-bold text-slate-700 mb-3 flex items-center justify-between">
                            Daftar Alat
                            <span class="text-xs font-semibold bg-blue-100 text-blue-700 px-2 py-0.5 rounded-full"
                                x-text="items.length + ' Item'"></span>
                        </h3>

                        <div x-show="items.length > 0" class="space-y-3">
                            <template x-for="(item, index) in items" :key="item.id">
                                <div class="bg-white border border-slate-200 rounded-xl p-3 shadow-sm hover:border-blue-300 transition-colors">
                                    <div class="flex items-center gap-4">
                                        <div class="flex-1 min-w-0">
                                            <p class="text-[10px] font-mono font-bold text-slate-400 mb-0.5" x-text="item.kode"></p>
                                            <p class="text-sm font-bold text-slate-800 truncate" x-text="item.name"></p>
                                            <div class="flex items-center gap-2 mt-2">
                                                <input type="hidden" :name="'items['+index+'][tool_id]'" :value="item.id">
                                                <div class="flex items-center bg-slate-50 border border-slate-200 rounded-lg overflow-hidden">
                                                    <button type="button" @click="item.qty > 1 ? item.qty-- : null"
                                                        class="px-2 py-1 text-slate-500 hover:bg-slate-200 hover:text-slate-700 transition-colors">-</button>
                                                    <input type="number" :name="'items['+index+'][jumlah_unit]'"
                                                        x-model.number="item.qty"
                                                        @input="if(item.qty > effectiveMax(item)) item.qty = effectiveMax(item)"
                                                        @blur="if(!item.qty || item.qty < 1) item.qty = 1" min="1"
                                                        :max="effectiveMax(item)"
                                                        class="w-10 text-center border-0 bg-transparent text-xs py-1 focus:ring-0 font-bold p-0">
                                                    <button type="button" @click="item.qty < effectiveMax(item) ? item.qty++ : null"
                                                        class="px-2 py-1 text-slate-500 hover:bg-slate-200 hover:text-slate-700 transition-colors">+</button>
                                                </div>
                                                <span class="text-xs font-medium text-slate-400">Maks: <span x-text="effectiveMax(item)"></span></span>
                                            </div>
                                        </div>
                                        <button type="button" @click="removeFromCart(index)"
                                            class="text-rose-500 hover:text-rose-700 hover:bg-rose-50 p-2.5 rounded-xl transition-colors">
                                            <i data-lucide="trash-2" class="w-4 h-4"></i>
                                        </button>
                                    </div>
                                    <template x-if="slotAvailability[item.id] && slotAvailability[item.id].has_overlap">
                                        <p class="mt-2 text-[11px] font-semibold text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5">
                                            Bentrok jam ini: <span x-text="slotAvailability[item.id].booked_qty"></span> unit sedang dipesan/dipinjam, sisa kuota <span x-text="slotAvailability[item.id].remaining"></span> unit.
                                        </p>
                                    </template>
                                </div>
                            </template>
                        </div>

                        <div x-show="items.length === 0"
                            class="text-center py-8 bg-white border border-dashed border-slate-200 rounded-2xl">
                            <div class="w-12 h-12 bg-slate-50 rounded-full flex items-center justify-center mx-auto mb-3">
                                <i data-lucide="shopping-cart" class="w-5 h-5 text-slate-300"></i>
                            </div>
                            <p class="text-sm font-medium text-slate-500">Keranjang masih kosong.</p>
                            <p class="text-xs text-slate-400 mt-1">Pilih alat dari salah satu Ruang Lab di katalog.</p>
                        </div>
                    </div>

                    <!-- Form Inputs -->
                    <div class="space-y-4 pt-5 border-t border-slate-200">
                        <h3 class="text-sm font-bold text-slate-700 mb-1">Jadwal & Informasi Praktik</h3>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Tanggal Praktik <span class="text-rose-500">*</span></label>
                            <input type="date" name="tgl_rencana_pinjam" x-model="tglPinjam"
                                min="{{ date('Y-m-d') }}" required
                                class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors bg-white shadow-sm font-medium">
                            <p class="text-[11px] text-slate-400 mt-1">Alat hanya digunakan di ruang lab & wajib kembali di hari yang sama.</p>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Jam Mulai <span class="text-rose-500">*</span></label>
                                <input type="time" name="jam_mulai" x-model="jamMulai" min="08:00" max="21:29" required
                                    class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors bg-white shadow-sm font-medium">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Jam Selesai <span class="text-rose-500">*</span></label>
                                <input type="time" name="jam_selesai" x-model="jamSelesai" min="08:01" max="21:30" required
                                    class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors bg-white shadow-sm font-medium">
                            </div>
                        </div>
                        <p class="text-[11px] text-slate-400 -mt-2">Jam operasional lab: 08:00 - 21:30 WIB.</p>

                        <!-- Slot Check Warning Banners (Only appear when overlap exists) -->
                        <div x-show="slotLocked" x-cloak class="bg-rose-50 border border-rose-200 text-rose-700 rounded-xl p-3 text-xs space-y-1">
                            <p class="font-bold">Jadwal Ruang Lab Sudah Terisi!</p>
                            <template x-for="c in confirmedConflicts" :key="c.id">
                                <p x-text="c.kode + ' (' + c.jenis_praktik + ') pukul ' + c.jam_range + ' sudah dikonfirmasi.'"></p>
                            </template>
                            <p class="text-[11px]">Silakan pilih jam lain yang masih kosong.</p>
                        </div>

                        <div x-show="overridePossible && !slotLocked" x-cloak class="bg-blue-50 border border-blue-200 text-blue-800 rounded-xl p-3 text-xs space-y-1">
                            <p class="font-bold">Info Prioritas Jadwal Kuliah</p>
                            <p>Jam ini sedang diisi Praktik Mandiri. Pengajuan Praktikum Mata Kuliah tetap bisa dikirim untuk ditinjau Admin Lab (pengalihan jadwal).</p>
                        </div>

                        <div x-show="pendingConflicts.length > 0 && !slotLocked" x-cloak class="bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3 text-xs space-y-1">
                            <p class="font-bold">Peringatan Bentrok Antrean FCFS</p>
                            <p>Ada <span x-text="pendingConflicts.length"></span> pengajuan lain yang sedang menunggu persetujuan pada rentang jam ini. Jika antrean sebelumnya disetujui Admin, slot ruangan pada jam ini akan terisi.</p>
                        </div>

                        <!-- Jenis Praktik -->
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Jenis Praktik <span class="text-rose-500">*</span></label>
                            <select name="jenis_praktik" x-model="jenisPraktik"
                                class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white shadow-sm font-medium">
                                <option value="Praktik Mandiri">Praktik Mandiri (Individu/Kelompok)</option>
                                <option value="Praktikum Mata Kuliah">Praktikum Mata Kuliah / Kelas</option>
                            </select>
                            @if(!auth()->user()->isDosen())
                                <p x-show="jenisPraktik === 'Praktikum Mata Kuliah'" x-cloak class="text-[11px] text-blue-600 mt-1">
                                    Untuk perwakilan kelas / komting yang ditugaskan dosen. Wajib isi mata kuliah & dosen pengampu.
                                </p>
                            @endif
                        </div>

                        <div x-show="jenisPraktik === 'Praktikum Mata Kuliah'" x-cloak class="space-y-3 bg-white p-3.5 rounded-xl border border-slate-200">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Nama Mata Kuliah <span class="text-rose-500">*</span></label>
                                <input type="text" name="mata_kuliah" x-model="mataKuliah" :required="jenisPraktik === 'Praktikum Mata Kuliah'" :disabled="jenisPraktik !== 'Praktikum Mata Kuliah'"
                                    placeholder="Contoh: Pemrograman Web / Asuhan Kebidanan"
                                    class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Dosen Pengampu <span class="text-rose-500">*</span></label>
                                <input type="text" name="dosen_pengampu" x-model="dosenPengampu" :required="jenisPraktik === 'Praktikum Mata Kuliah'" :disabled="jenisPraktik !== 'Praktikum Mata Kuliah'"
                                    placeholder="Nama dosen pengampu mata kuliah"
                                    class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white">
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Keperluan <span class="text-rose-500">*</span></label>
                            <textarea name="keperluan" rows="2" required placeholder="Jelaskan kegiatan praktik..."
                                class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors bg-white shadow-sm">{{ old('keperluan') }}</textarea>
                        </div>
                    </div>
                </div>

                <div class="border-t border-slate-100 px-6 py-5 bg-white">
                    <button type="submit" x-bind:disabled="items.length === 0 || slotLocked"
                        class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-3.5 px-4 rounded-xl shadow-md shadow-blue-600/20 transition-all flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed hover:-translate-y-0.5">
                        <i data-lucide="send" class="w-4 h-4"></i> Ajukan Peminjaman
                    </button>
                    <p class="text-[10px] text-center text-slate-400 mt-3">Pengajuan akan masuk ke antrean FCFS Ruang Lab terkait.</p>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('catalogCart', () => ({
                isCartOpen: localStorage.getItem('cart_open_{{ auth()->id() }}') === 'true' || {{ $errors->any() || session('error') ? 'true' : 'false' }},
                items: JSON.parse(localStorage.getItem('cart_items_{{ auth()->id() }}') || '[]'),
                ruangLab: localStorage.getItem('cart_lab_{{ auth()->id() }}') || '{{ old('ruang_lab', '') }}',
                tglPinjam: '{{ old('tgl_rencana_pinjam', date('Y-m-d')) }}',
                jamMulai: '{{ old('jam_mulai', '08:00') }}',
                jamSelesai: '{{ old('jam_selesai', '10:00') }}',
                jenisPraktik: '{{ old('jenis_praktik', auth()->user()->isDosen() ? 'Praktikum Mata Kuliah' : 'Praktik Mandiri') }}',
                mataKuliah: @json(old('mata_kuliah', '')),
                dosenPengampu: @json(old('dosen_pengampu', auth()->user()->isDosen() ? auth()->user()->nama_lengkap : '')),
                labMismatchAlert: '',
                slotLocked: false,
                overridePossible: false,
                confirmedConflicts: [],
                pendingConflicts: [],
                slotAvailability: {},

                init() {
                    if (this.items.length > 0 && !this.ruangLab && this.items[0].lokasi) {
                        this.ruangLab = this.items[0].lokasi;
                    }
                    this.$watch('items', val => {
                        localStorage.setItem('cart_items_{{ auth()->id() }}', JSON.stringify(val));
                        if (val.length === 0) {
                            this.ruangLab = '';
                        }
                        this.checkSlot();
                    }, { deep: true });
                    this.$watch('ruangLab', val => {
                        localStorage.setItem('cart_lab_{{ auth()->id() }}', val || '');
                        this.checkSlot();
                    });
                    this.$watch('tglPinjam', () => this.checkSlot());
                    this.$watch('jamMulai', () => this.checkSlot());
                    this.$watch('jamSelesai', () => this.checkSlot());
                    this.$watch('jenisPraktik', () => this.checkSlot());
                    this.$watch('isCartOpen', val => localStorage.setItem('cart_open_{{ auth()->id() }}', val));

                    this.checkSlot();
                },

                effectiveMax(item) {
                    const info = this.slotAvailability[item.id];
                    if (info && typeof info.remaining === 'number') {
                        return Math.max(0, info.remaining);
                    }
                    return item.max;
                },

                async checkSlot() {
                    if (!this.ruangLab || !this.tglPinjam || !this.jamMulai || !this.jamSelesai || this.jamSelesai <= this.jamMulai) {
                        this.slotLocked = false;
                        this.overridePossible = false;
                        this.confirmedConflicts = [];
                        this.pendingConflicts = [];
                        this.slotAvailability = {};
                        return;
                    }

                    try {
                        const params = new URLSearchParams({
                            ruang_lab: this.ruangLab,
                            tgl_rencana_pinjam: this.tglPinjam,
                            jam_mulai: this.jamMulai,
                            jam_selesai: this.jamSelesai,
                            jenis_praktik: this.jenisPraktik,
                        });
                        this.items.forEach(item => params.append('tool_ids[]', item.id));

                        const res = await fetch(`{{ route('mahasiswa.catalog.checkSlot') }}?${params.toString()}`, {
                            headers: { 'Accept': 'application/json' }
                        });
                        if (!res.ok) return;
                        const data = await res.json();
                        this.slotLocked = !!data.slot_locked;
                        this.overridePossible = !!data.override_possible;
                        this.confirmedConflicts = data.confirmed_conflicts || [];
                        this.pendingConflicts = data.pending_conflicts || [];
                        this.slotAvailability = data.tool_availability || {};
                    } catch (e) {
                        // silent fallback; server still enforces on submit
                    }
                },

                addToCart(id, kode, nama, maxStok, lokasi) {
                    if (this.items.length > 0 && this.ruangLab && lokasi && this.ruangLab !== lokasi) {
                        this.labMismatchAlert = `Dalam 1 pengajuan hanya boleh memilih alat dari 1 Ruang Lab (${this.ruangLab}). Kosongkan keranjang dulu jika ingin meminjam di ${lokasi}.`;
                        this.isCartOpen = true;
                        return;
                    }

                    this.labMismatchAlert = '';
                    if (!this.ruangLab && lokasi) {
                        this.ruangLab = lokasi;
                    }

                    const existingIndex = this.items.findIndex(item => item.id === id.toString());
                    if (existingIndex !== -1) {
                        const cap = this.effectiveMax(this.items[existingIndex]);
                        if (this.items[existingIndex].qty < cap) {
                            this.items[existingIndex].qty++;
                        }
                    } else {
                        this.items.push({
                            id: id.toString(),
                            kode: kode,
                            name: nama,
                            max: parseInt(maxStok),
                            lokasi: lokasi,
                            qty: 1
                        });
                        this.$nextTick(() => {
                            if (typeof lucide !== 'undefined') lucide.createIcons();
                        });
                    }

                    this.isCartOpen = true;
                },

                removeFromCart(index) {
                    this.items.splice(index, 1);
                },

                clearCart() {
                    this.items = [];
                    this.ruangLab = '';
                    this.labMismatchAlert = '';
                },

                get totalItems() {
                    return this.items.reduce((total, item) => total + parseInt(item.qty || 0), 0);
                }
            }));
        });
    </script>
@endsection
