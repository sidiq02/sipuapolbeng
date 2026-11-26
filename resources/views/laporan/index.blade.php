@php
    use App\Enums\PrioritasUsulan;
    use App\Enums\StatusUsulan;
    use App\Models\Tahun;
    use App\Models\Usulan;
    use App\Support\Format;

    $items = $usulans ?? $rows ?? $usulan ?? collect();
    $tahunId = $tahun?->id ?? request('tahun_id') ?? request('tahun') ?? null;
    $tahunAktif = $tahun ?? (isset($tahunId) && is_numeric($tahunId) ? (Tahun::find($tahunId) ?? Tahun::where('tahun', (int) $tahunId)->first()) : Tahun::aktif());
    $opsiTahun = $opsiTahun ?? $tahunOptions ?? (class_exists(Tahun::class) ? Tahun::orderByDesc('tahun')->pluck('tahun', 'id')->all() : []);
    $keyword = $q ?? $keyword ?? request('q') ?? request('search') ?? request('keyword') ?? '';
    $unitKerja = $unit ?? auth()->user()?->unit;
    $totalNilai = $total ?? ($items instanceof \Illuminate\Support\Collection || $items instanceof \Illuminate\Contracts\Pagination\Paginator ? (float) $items->sum('total_rab') : 0);
    $totalData = method_exists($items, 'total') ? $items->total() : ($items instanceof \Countable || is_array($items) ? count($items) : 0);
    $allIdsArray = ($items instanceof \Illuminate\Contracts\Pagination\Paginator || $items instanceof \Illuminate\Support\Collection)
        ? $items->pluck('id')->map(fn ($id) => (string) $id)->values()->all()
        : [];

    // Menyiapkan parameter filter aktif untuk sinkronisasi tombol aksi cetak dan ekspor
    $queryFilter = request()->except(['format', '_token', 'page', 'aksi', 'action']);
    if (!isset($queryFilter['tahun']) && !isset($queryFilter['tahun_id']) && $tahunAktif) {
        $queryFilter['tahun'] = $tahunAktif->tahun ?? $tahunAktif->id;
    }

    $baseExportRoute = Route::has('laporan.usulan') ? 'laporan.usulan' : 'laporan.show';
    $baseExportParams = Route::has('laporan.usulan') ? $queryFilter : array_merge(['jenis' => 'usulan'], $queryFilter);

    $urlCetak = route($baseExportRoute, array_merge($baseExportParams, ['format' => 'cetak']));
    $urlPdf = route($baseExportRoute, array_merge($baseExportParams, ['format' => 'pdf']));
    $urlExcel = route($baseExportRoute, array_merge($baseExportParams, ['format' => 'xlsx']));

    // Target action HTTPS untuk cetak massal RKAKL dan RKT (menggunakan secure_url)
    $actionCetakRkakl = secure_url(Route::has('laporan.usulan.cetak-rkakl') ? route('laporan.usulan.cetak-rkakl', [], false) : (Route::has('cetak.massal-rkakl') ? route('cetak.massal-rkakl', [], false) : 'laporan/usulan/cetak-rkakl'));
    $actionCetakRkt = secure_url(Route::has('laporan.usulan.cetak-rkt') ? route('laporan.usulan.cetak-rkt', [], false) : (Route::has('cetak.rkt.post') ? route('cetak.rkt.post', [], false) : 'laporan/usulan/cetak-rkt'));
@endphp

<x-app-layout>
    <x-slot name="title">{{ $judul ?? 'Laporan Usulan Final' }}</x-slot>
    <x-slot name="header">
        <span class="text-sm text-slate-500">Laporan</span>
    </x-slot>

    <div x-data="laporanFinalManager()" class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        {{-- Header Halaman Laporan & Tombol Aksi Cetak/Ekspor --}}
        <x-ui.page-header
            :title="$judul ?? 'Laporan Usulan Final'"
            :description="'Daftar usulan kegiatan anggaran berstatus Disahkan untuk '.($unitKerja?->nama_unit ?? 'unit kerja Anda').'.'"
        >
            <x-slot name="actions">
                <div class="flex flex-wrap items-center gap-2" id="laporan-export-actions">
                    {{-- Tombol Cetak Dokumen Resmi --}}
                    <x-ui.button
                        id="btn-cetak-laporan"
                        variant="secondary"
                        :href="$urlCetak"
                        target="_blank"
                        @click="startExport('cetak', $el.href)"
                        ::class="{ 'opacity-50 pointer-events-none cursor-not-allowed': exporting !== null }"
                        aria-label="Cetak pratinjau laporan">
                        <span x-show="exporting !== 'cetak'" class="inline-flex items-center gap-1.5">
                            <svg class="h-4 w-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                            </svg>
                            <span>Cetak</span>
                        </span>
                        <span x-show="exporting === 'cetak'" x-cloak class="inline-flex items-center gap-1.5">
                            <svg class="h-4 w-4 animate-spin text-slate-600" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                            </svg>
                            <span>Mempersiapkan...</span>
                        </span>
                    </x-ui.button>

                    {{-- Tombol Ekspor Unduh Excel --}}
                    <x-ui.button
                        id="btn-ekspor-excel"
                        variant="secondary"
                        :href="$urlExcel"
                        @click.prevent="startExport('excel', $el.href)"
                        ::class="{ 'opacity-50 pointer-events-none cursor-not-allowed': exporting !== null }"
                        aria-label="Ekspor data laporan ke berkas Excel">
                        <span x-show="exporting !== 'excel'" class="inline-flex items-center gap-1.5">
                            <svg class="h-4 w-4 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3M3 17V7a2 2 0 012-2h6l2 2h7a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2z" />
                            </svg>
                            <span>Excel</span>
                        </span>
                        <span x-show="exporting === 'excel'" x-cloak class="inline-flex items-center gap-1.5">
                            <svg class="h-4 w-4 animate-spin text-emerald-600" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                            </svg>
                            <span>Mengunduh...</span>
                        </span>
                    </x-ui.button>

                    {{-- Tombol Ekspor Unduh PDF --}}
                    <x-ui.button
                        id="btn-unduh-pdf"
                        variant="primary"
                        :href="$urlPdf"
                        @click.prevent="startExport('pdf', $el.href)"
                        ::class="{ 'opacity-50 pointer-events-none cursor-not-allowed': exporting !== null }"
                        aria-label="Unduh berkas laporan dalam format PDF">
                        <span x-show="exporting !== 'pdf'" class="inline-flex items-center gap-1.5">
                            <svg class="h-4 w-4 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                            </svg>
                            <span>Unduh PDF</span>
                        </span>
                        <span x-show="exporting === 'pdf'" x-cloak class="inline-flex items-center gap-1.5">
                            <svg class="h-4 w-4 animate-spin text-white" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                            </svg>
                            <span>Mengunduh...</span>
                        </span>
                    </x-ui.button>
                </div>
            </x-slot>
        </x-ui.page-header>

        {{-- Feedback Visual Saat Proses Ekspor / Unduhan Berjalan (Export Loading State) --}}
        <div x-show="exporting !== null" x-cloak class="rounded-xl border border-blue-200 bg-blue-50/90 p-4 text-sm text-blue-900 shadow-sm" role="status" aria-live="polite" id="laporan-export-state">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <svg class="h-5 w-5 animate-spin text-blue-600 shrink-0" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <div>
                        <p class="font-medium text-blue-900" x-text="exporting === 'cetak' ? 'Menyiapkan dokumen pratinjau cetak...' : (exporting === 'excel' ? 'Menyiapkan dan mengekspor berkas Excel...' : 'Menyiapkan dan mengunduh berkas PDF...')"></p>
                        <p class="text-xs text-blue-700">Proses ekspor dokumen sedang berlangsung, berkas akan segera siap atau terunduh secara otomatis.</p>
                    </div>
                </div>
                <span class="inline-flex items-center rounded-full bg-blue-100 px-2.5 py-1 text-xs font-semibold text-blue-800 animate-pulse">
                    Memproses Unduhan
                </span>
            </div>
        </div>

        {{-- Pesan Notifikasi Sukses --}}
        @if (session('success') || session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800 shadow-sm" role="status" id="laporan-success-state">
                <div class="flex items-start gap-3">
                    <svg class="h-5 w-5 text-emerald-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <div class="flex-1 font-medium">
                        {{ session('success') ?? session('status') }}
                    </div>
                </div>
            </div>
        @endif

        {{-- Pesan Notifikasi Peringatan Data Kosong (Warning State) --}}
        @if (session('warning'))
            <div x-data="{ open: true }" x-show="open" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 shadow-sm transition-all" role="alert" id="laporan-warning-state">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <svg class="h-5 w-5 text-amber-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                        <div class="flex-1">
                            <h3 class="font-semibold text-amber-900">Peringatan</h3>
                            <p class="mt-0.5 text-amber-800">
                                {{ session('warning') }}
                            </p>
                        </div>
                    </div>
                    <button type="button" @click="open = false" class="rounded p-1 text-amber-500 hover:bg-amber-100 hover:text-amber-700 focus:outline-none focus:ring-2 focus:ring-amber-400" title="Tutup peringatan" aria-label="Tutup pesan peringatan">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>
        @endif

        {{-- Pesan Notifikasi Galat (Error State) --}}
        @php
            $hasError = session('error') || session('alert') || session('status_error') || (isset($errors) && $errors->any());
            $errorText = session('error') ?? session('alert') ?? session('status_error');
            $isDuplicateOfWarning = session('warning') && ($errorText === session('warning'));
        @endphp
        @if ($hasError && ! $isDuplicateOfWarning)
            <div x-data="{ open: true }" x-show="open" class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 shadow-sm transition-all" role="alert" id="laporan-error-state">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <svg class="h-5 w-5 text-red-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                        <div class="flex-1">
                            <h3 class="font-semibold text-red-900">Perhatian</h3>
                            <p class="mt-0.5 text-red-700">
                                {{ $errorText ?? 'Terjadi kendala saat memproses permintaan laporan.' }}
                            </p>
                            @if (isset($errors) && $errors->any())
                                <ul class="mt-2 list-inside list-disc space-y-1 text-xs text-red-600">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </div>
                    <button type="button" @click="open = false" class="rounded p-1 text-red-500 hover:bg-red-100 hover:text-red-700 focus:outline-none focus:ring-2 focus:ring-red-400" title="Tutup pemberitahuan" aria-label="Tutup pesan error">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>
        @endif

        {{-- Indikator Visual Proses Penyiapan Dokumen Cetak (Loading State) --}}
        <div x-show="isPrinting !== null" x-cloak class="rounded-xl border border-blue-200 bg-blue-50/90 p-4 text-sm text-blue-900 shadow-sm" role="status" aria-live="polite">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <svg class="h-5 w-5 animate-spin text-blue-600 shrink-0" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <div>
                        <p class="font-medium text-blue-900" x-text="isPrinting === 'rkakl' ? 'Menyiapkan dan menggabungkan dokumen RKAKL (PDF)...' : 'Menyiapkan dokumen Rencana Kerja Tahunan / RKT (PDF)...'"></p>
                        <p class="text-xs text-blue-700">Proses pencetakan sedang berjalan, dokumen akan segera dibuka di jendela baru.</p>
                    </div>
                </div>
                <span class="inline-flex items-center rounded-full bg-blue-100 px-2.5 py-1 text-xs font-semibold text-blue-800 animate-pulse">
                    Memproses Dokumen
                </span>
            </div>
        </div>

        {{-- Form Filter Pencarian Kata Kunci dan Tahun Anggaran --}}
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <form method="GET" action="{{ url()->current() }}" @submit="isFiltering = true" class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between" id="form-filter-laporan">
                <div class="flex flex-col sm:flex-row sm:items-center gap-3 flex-1">
                    {{-- Input Pencarian Kata Kunci --}}
                    <div class="relative flex-1">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11ZM2 9a7 7 0 1 1 12.452 4.391l3.328 3.329a.75.75 0 1 1-1.06 1.06l-3.329-3.328A7 7 0 0 1 2 9Z" clip-rule="evenodd" />
                        </svg>
                        <input type="search"
                            name="q"
                            id="search-laporan"
                            value="{{ request('q', request('search', request('keyword', $keyword))) }}"
                            placeholder="Cari nomor usulan atau nama kegiatan..."
                            aria-label="Cari nomor usulan atau kegiatan"
                            class="block w-full rounded-md border-0 py-2 pl-9 pr-3 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 placeholder:text-slate-400 focus:ring-2 focus:ring-inset focus:ring-blue-600">
                    </div>

                    {{-- Filter Tahun Anggaran --}}
                    <div class="w-full sm:w-52">
                        <label for="filter-tahun" class="sr-only">Tahun Anggaran</label>
                        <select name="tahun"
                            id="filter-tahun"
                            aria-label="Filter Tahun Anggaran"
                            class="block w-full rounded-md border-0 py-2 pl-3 pr-9 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-blue-600">
                            <option value="">Semua Tahun Anggaran</option>
                            @foreach ($opsiTahun as $optKey => $optVal)
                                @php
                                    $valCheck = request('tahun', request('tahun_id', $tahunAktif?->id ?? $tahunAktif?->tahun ?? ''));
                                    $selected = ((string) $valCheck === (string) $optKey) || ((string) request('tahun', '') === (string) $optVal);
                                @endphp
                                <option value="{{ $optKey }}" @selected($selected)>{{ $optVal }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                {{-- Tombol Terapkan & Reset Filter --}}
                <div class="flex items-center gap-2 shrink-0">
                    <x-ui.button type="submit" variant="secondary" ::disabled="isFiltering" class="inline-flex items-center gap-1.5">
                        <svg x-show="isFiltering" class="h-4 w-4 animate-spin text-slate-600" fill="none" viewBox="0 0 24 24" style="display: none;" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                        <span x-text="isFiltering ? 'Memuat...' : 'Cari'">Cari</span>
                    </x-ui.button>

                    @if (request()->hasAny(['q', 'search', 'keyword', 'tahun', 'tahun_id']))
                        <x-ui.button variant="ghost" :href="url()->current()" title="Reset filter pencarian">
                            Reset
                        </x-ui.button>
                    @endif
                </div>
            </form>
        </div>

        {{-- Form Aksi Cetak Massal Dokumen (RKAKL dan RKT) --}}
        <form id="form-cetak-massal"
            method="POST"
            action="{{ $actionCetakRkakl }}"
            target="_blank"
            @submit="handleFormSubmit($event)">
            @csrf
            <input type="hidden" name="_token" value="{{ csrf_token() }}">
            <input type="hidden" name="tahun" value="{{ $tahunAktif?->tahun ?? request('tahun', '') }}">
            <input type="hidden" name="tahun_id" value="{{ $tahunAktif?->id ?? request('tahun_id', '') }}">

            @if (! empty($allIdsArray))
                {{-- Bilah Status Seleksi & Tombol Aksi Cetak Massal --}}
                <div class="mb-4 flex flex-col gap-3 rounded-xl border border-slate-200 bg-slate-50/90 px-4 py-3 shadow-sm sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex flex-wrap items-center gap-3 text-sm">
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1 text-xs font-medium text-slate-700 shadow-sm ring-1 ring-inset ring-slate-200">
                            <span class="font-bold text-blue-700 tabular-nums" x-text="selectedIds.length">0</span>
                            <span>dari {{ $totalData }} usulan dipilih</span>
                        </span>
                        <div class="inline-flex items-center gap-2 text-xs">
                            <button type="button"
                                @click="allSelected = true; toggleAll()"
                                class="font-medium text-blue-600 hover:text-blue-800 hover:underline focus:outline-none">
                                Pilih Semua
                            </button>
                            <span class="text-slate-300">|</span>
                            <button type="button"
                                @click="allSelected = false; toggleAll()"
                                class="font-medium text-slate-500 hover:text-slate-700 hover:underline focus:outline-none">
                                Kosongkan
                            </button>
                        </div>
                    </div>

                    {{-- Tombol Submit Cetak Massal --}}
                    <div class="flex flex-wrap items-center gap-2">
                        {{-- Tombol Cetak Massal RKAKL --}}
                        <button type="submit"
                            id="btn-cetak-massal-rkakl"
                            name="aksi"
                            value="rkakl"
                            formaction="{{ $actionCetakRkakl }}"
                            :disabled="selectedIds.length === 0 || isPrinting !== null"
                            @click="currentAction = 'rkakl'"
                            class="inline-flex items-center gap-1.5 rounded-md bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white shadow-sm hover:bg-blue-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 disabled:opacity-50 disabled:cursor-not-allowed transition-all"
                            title="Cetak gabungan dokumen RKAKL dari usulan yang dipilih">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                            </svg>
                            <span>Cetak Massal RKAKL</span>
                        </button>

                        {{-- Tombol Cetak RKT Terpilih --}}
                        <button type="submit"
                            id="btn-cetak-rkt-terpilih"
                            name="aksi"
                            value="rkt"
                            formaction="{{ $actionCetakRkt }}"
                            :disabled="selectedIds.length === 0 || isPrinting !== null"
                            @click="currentAction = 'rkt'"
                            class="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 disabled:opacity-50 disabled:cursor-not-allowed transition-all"
                            title="Cetak Rencana Kerja Tahunan dari usulan yang dipilih">
                            <svg class="h-4 w-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span>Cetak RKT Terpilih</span>
                        </button>
                    </div>
                </div>

                {{-- Tabel Daftar Usulan Disahkan --}}
                <div class="relative overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                                <tr>
                                    <th scope="col" class="w-12 px-4 py-3.5 text-center">
                                        <label for="check-all" class="sr-only">Pilih Semua</label>
                                        <input type="checkbox"
                                            id="check-all"
                                            x-model="allSelected"
                                            @change="toggleAll()"
                                            class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500 cursor-pointer"
                                            aria-label="Pilih Semua Usulan">
                                    </th>
                                    <th scope="col" class="px-3 py-3.5 text-center w-12">No</th>
                                    <th scope="col" class="px-4 py-3.5">Nomor Usulan</th>
                                    <th scope="col" class="px-4 py-3.5">Nama / Judul Kegiatan</th>
                                    <th scope="col" class="px-4 py-3.5">IKU Terkait</th>
                                    <th scope="col" class="px-4 py-3.5">Tingkat Prioritas</th>
                                    <th scope="col" class="px-4 py-3.5">Status</th>
                                    <th scope="col" class="px-4 py-3.5 text-right">Total Anggaran</th>
                                    <th scope="col" class="px-4 py-3.5 text-right"><span class="sr-only">Aksi</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-700">
                                @foreach ($items as $u)
                                    @php
                                        $uIdStr = (string) $u->id;
                                        $statusObj = $u->status instanceof StatusUsulan ? $u->status : StatusUsulan::dariNilai($u->status);
                                        $prioritasLabel = '—';
                                        if ($u->prioritas instanceof PrioritasUsulan) {
                                            $prioritasLabel = $u->prioritas->label();
                                        } elseif (! empty($u->prioritas)) {
                                            $prioritasLabel = PrioritasUsulan::labelDari((string) $u->prioritas) ?? (string) $u->prioritas;
                                        }
                                        $ikues = $u->ikus ? $u->ikus->pluck('kode_iku')->implode(', ') : '';
                                    @endphp
                                    <tr :class="{ 'bg-blue-50/50': selectedIds.includes('{{ $uIdStr }}') || selectedIds.includes({{ $u->id }}) }" class="hover:bg-slate-50 transition-colors">
                                        <td class="px-4 py-3 text-center">
                                            <label for="check-usulan-{{ $u->id }}" class="sr-only">Pilih usulan {{ $u->nomor }}</label>
                                            <input type="checkbox"
                                                id="check-usulan-{{ $u->id }}"
                                                name="ids[]"
                                                value="{{ $u->id }}"
                                                x-model="selectedIds"
                                                @change="updateCheckAllState()"
                                                class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500 cursor-pointer usulan-checkbox"
                                                aria-label="Pilih usulan {{ $u->nomor }}">
                                        </td>
                                        <td class="px-3 py-3 text-center tabular-nums text-slate-500 text-xs">
                                            {{ (method_exists($items, 'firstItem') && $items->firstItem()) ? $items->firstItem() + $loop->index : $loop->iteration }}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 font-mono text-xs font-medium text-slate-800">
                                            <a href="{{ route('usulan.show', $u) }}" class="hover:text-blue-700 hover:underline">
                                                {{ $u->nomor }}
                                            </a>
                                        </td>
                                        <td class="px-4 py-3">
                                            <a href="{{ route('usulan.show', $u) }}" class="font-medium text-slate-900 hover:text-blue-700 hover:underline block max-w-md">
                                                {{ $u->judul_kegiatan }}
                                            </a>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                                                @if ($u->unit)
                                                    <span>{{ $u->unit->nama_unit }}</span>
                                                @endif
                                                @if ($u->tahun)
                                                    <span>· Tahun {{ $u->tahun->tahun }}</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="px-4 py-3 text-xs text-slate-600">
                                            {{ $ikues ?: '—' }}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-xs">
                                            {{ $prioritasLabel }}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3">
                                            <x-ui.badge :color="$statusObj?->color() ?? 'green'">
                                                {{ $statusObj?->label() ?? 'Disahkan' }}
                                            </x-ui.badge>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right font-medium tabular-nums text-slate-900">
                                            {{ Format::rupiah((float) ($u->total_rab ?? 0)) }}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right text-xs">
                                            <div class="inline-flex items-center gap-1.5 justify-end">
                                                <a href="{{ route('cetak.rkakl', $u) }}"
                                                   target="_blank"
                                                   class="inline-flex items-center gap-1 rounded border border-slate-300 bg-white px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                                                   title="Cetak RKAKL satuan">
                                                    RKAKL
                                                </a>
                                                <a href="{{ route('usulan.show', $u) }}"
                                                   class="inline-flex items-center gap-1 rounded border border-transparent px-2 py-1 text-xs font-medium text-blue-600 hover:text-blue-800 hover:underline">
                                                    Detail
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="border-t border-slate-200 bg-slate-50 font-semibold text-slate-800">
                                <tr>
                                    <td colspan="7" class="px-4 py-3 text-right text-xs uppercase tracking-wider text-slate-600">
                                        Total Anggaran Tertera:
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-sm font-bold text-slate-900">
                                        {{ Format::rupiah((float) $totalNilai) }}
                                    </td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    {{-- Kontrol Navigasi Paginasi --}}
                    @if (method_exists($items, 'hasPages') && $items->hasPages())
                        <div class="border-t border-slate-200 bg-slate-50/50 px-4 py-3 sm:px-6">
                            {{ $items->links() }}
                        </div>
                    @endif
                </div>
            @else
                {{-- Empty State jika tidak ada data usulan disahkan --}}
                <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50/50 p-8 text-center text-slate-600 sm:p-12 shadow-sm" id="empty-state-laporan" role="status">
                    <div class="mx-auto flex max-w-md flex-col items-center justify-center space-y-3">
                        <div class="rounded-full bg-slate-100 p-3 text-slate-500 ring-1 ring-slate-200">
                            <svg class="h-8 w-8 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                            </svg>
                        </div>
                        <div class="space-y-1">
                            <h3 class="text-base font-semibold text-slate-800">Tidak ada usulan disahkan ditemukan</h3>
                            <p class="text-sm text-slate-500">
                                Tidak ditemukan usulan berstatus Disahkan untuk unit kerja Anda
                                @if (!empty($keyword)) dengan kata kunci <span class="font-medium text-slate-700">"{{ $keyword }}"</span>@endif
                                @if ($tahunAktif) pada tahun anggaran <span class="font-medium text-slate-700">{{ $tahunAktif->tahun }}</span>@endif.
                            </p>
                        </div>
                        @if (request()->hasAny(['q', 'search', 'keyword', 'tahun', 'tahun_id']))
                            <div class="pt-2">
                                <x-ui.button variant="secondary" size="sm" :href="url()->current()">
                                    Reset Filter Pencarian
                                </x-ui.button>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </form>
    </div>

    @push('scripts')
        <script>
            function laporanFinalManager() {
                return {
                    selectedIds: [],
                    allSelected: false,
                    isFiltering: false,
                    isPrinting: null,
                    exporting: null,
                    currentAction: '',
                    allIds: @json($allIdsArray),
                    csrfToken: '{{ csrf_token() }}',
                    urlCetakRkakl: '{{ $actionCetakRkakl }}',
                    urlCetakRkt: '{{ $actionCetakRkt }}',
                    tahun: '{{ $tahunAktif?->tahun ?? request("tahun", "") }}',
                    tahunId: '{{ $tahunAktif?->id ?? request("tahun_id", "") }}',

                    init() {
                        this.updateCheckAllState();
                    },

                    toggleAll() {
                        if (this.allSelected) {
                            this.selectedIds = [...this.allIds];
                        } else {
                            this.selectedIds = [];
                        }
                    },

                    updateCheckAllState() {
                        if (!this.allIds || this.allIds.length === 0) {
                            this.allSelected = false;
                            return;
                        }
                        const selectedStrings = this.selectedIds.map(String);
                        this.allSelected = this.allIds.length > 0 && this.allIds.every(id => selectedStrings.includes(String(id)));
                    },

                    startExport(type, url) {
                        this.exporting = type;
                        if (type === 'cetak') {
                            setTimeout(() => {
                                if (this.exporting === 'cetak') {
                                    this.exporting = null;
                                }
                            }, 2500);
                        } else {
                            window.location.href = url;
                            setTimeout(() => {
                                if (this.exporting === type) {
                                    this.exporting = null;
                                }
                            }, 3500);
                        }
                    },

                    // Dynamic form generator untuk pencetakan massal ber-skema HTTPS dan token CSRF
                    generateDynamicForm(type = 'rkakl', customUrl = null) {
                        const targetUrl = customUrl || (type === 'rkt' ? this.urlCetakRkt : this.urlCetakRkakl);
                        const secureUrl = targetUrl.startsWith('http://') ? targetUrl.replace('http://', 'https://') : targetUrl;

                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.action = secureUrl;
                        form.target = '_blank';
                        form.style.display = 'none';

                        // Menyematkan input tersembunyi token CSRF (_token)
                        const tokenInput = document.createElement('input');
                        tokenInput.type = 'hidden';
                        tokenInput.name = '_token';
                        tokenInput.value = this.csrfToken;
                        form.appendChild(tokenInput);

                        // Menyematkan parameter tahun & tahun_id jika tersedia
                        if (this.tahun) {
                            const tahunInput = document.createElement('input');
                            tahunInput.type = 'hidden';
                            tahunInput.name = 'tahun';
                            tahunInput.value = this.tahun;
                            form.appendChild(tahunInput);
                        }

                        if (this.tahunId) {
                            const tahunIdInput = document.createElement('input');
                            tahunIdInput.type = 'hidden';
                            tahunIdInput.name = 'tahun_id';
                            tahunIdInput.value = this.tahunId;
                            form.appendChild(tahunIdInput);
                        }

                        // Menyematkan parameter aksi cetak
                        const aksiInput = document.createElement('input');
                        aksiInput.type = 'hidden';
                        aksiInput.name = 'aksi';
                        aksiInput.value = type;
                        form.appendChild(aksiInput);

                        // Menyematkan daftar usulan terpilih (ids[])
                        this.selectedIds.forEach(id => {
                            const idInput = document.createElement('input');
                            idInput.type = 'hidden';
                            idInput.name = 'ids[]';
                            idInput.value = id;
                            form.appendChild(idInput);
                        });

                        document.body.appendChild(form);
                        return form;
                    },

                    submitDynamicForm(type = 'rkakl', customUrl = null) {
                        if (this.selectedIds.length === 0) {
                            alert('Silakan pilih setidaknya satu usulan untuk dicetak.');
                            return false;
                        }

                        this.isPrinting = type;
                        const form = this.generateDynamicForm(type, customUrl);
                        if (form) {
                            form.submit();
                            setTimeout(() => {
                                form.remove();
                                if (this.isPrinting === type) {
                                    this.isPrinting = null;
                                }
                            }, 4000);
                        }
                        return true;
                    },

                    cetakMassal(type) {
                        return this.submitDynamicForm(type);
                    },

                    handleFormSubmit(e) {
                        if (this.selectedIds.length === 0) {
                            if (e && e.preventDefault) {
                                e.preventDefault();
                            }
                            alert('Silakan pilih setidaknya satu usulan untuk dicetak.');
                            return false;
                        }

                        const type = this.currentAction || 'rkakl';
                        const secureUrl = type === 'rkt' ? this.urlCetakRkt : this.urlCetakRkakl;
                        const form = e ? (e.target || document.getElementById('form-cetak-massal')) : document.getElementById('form-cetak-massal');

                        if (form) {
                            // Selalu pastikan method POST dan target action ber-skema HTTPS
                            form.method = 'POST';
                            form.action = secureUrl;

                            // Pastikan input token CSRF (_token) selalu ada pada form
                            let tokenInput = form.querySelector('input[name="_token"]');
                            if (!tokenInput) {
                                tokenInput = document.createElement('input');
                                tokenInput.type = 'hidden';
                                tokenInput.name = '_token';
                                form.appendChild(tokenInput);
                            }
                            tokenInput.value = this.csrfToken;
                        }

                        if (e && e.submitter) {
                            e.submitter.formAction = secureUrl;
                        }

                        this.isPrinting = type;
                        setTimeout(() => {
                            if (this.isPrinting === type) {
                                this.isPrinting = null;
                            }
                        }, 4000);
                    }
                };
            }

            if (window.Alpine) {
                window.Alpine.data('laporanFinalManager', laporanFinalManager);
            } else {
                document.addEventListener('alpine:init', () => {
                    window.Alpine.data('laporanFinalManager', laporanFinalManager);
                });
            }

            document.addEventListener('DOMContentLoaded', function () {
                const checkAll = document.getElementById('check-all');
                const checkboxes = document.querySelectorAll('.usulan-checkbox');

                if (checkAll && checkboxes.length > 0) {
                    checkAll.addEventListener('change', function () {
                        checkboxes.forEach(function (cb) {
                            cb.checked = checkAll.checked;
                            cb.dispatchEvent(new Event('change', { bubbles: true }));
                        });
                    });
                }
            });
        </script>
    @endpush
</x-app-layout>
