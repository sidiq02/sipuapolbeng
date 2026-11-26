@php
    use App\Enums\StatusUsulan;
    use App\Models\Usulan;
    use App\Support\Format;

    $query = request()->except('format');
    $filters = $filters ?? ['tahun', 'unit', 'status', 'prioritas'];
    $jumlah = match ($jenis) {
        'iku' => (isset($perIku) ? $perIku->count() : 0).' IKU · '.($tanpaUsulan ?? 0).' belum punya usulan',
        'prioritas' => (isset($rows) ? $rows->count() : 0).' usulan berprioritas',
        default => (isset($usulans) && method_exists($usulans, 'total') ? $usulans->total() : (isset($rows) ? $rows->count() : 0)).' usulan',
    };
    $hasErrorMsg = session('error') || session('alert') || session('status_error') || (isset($errors) && $errors->any());
    $isIkuEmpty = ($jenis === 'iku' && (isset($perIku) ? $perIku->isEmpty() : (isset($rows) ? $rows->isEmpty() : true)));
@endphp

<x-app-layout>
    <x-slot name="title">{{ $judul }}</x-slot>
    <x-slot name="header"><span class="text-sm text-slate-500">Laporan</span></x-slot>

    @push('scripts')
        @include('laporan._style')
    @endpush

    <div x-data="{
        loading: false,
        exporting: null,
        startExport(type, url) {
            this.exporting = type;
            if (type === 'cetak') {
                window.open(url, '_blank');
                setTimeout(() => { this.exporting = null; }, 2500);
            } else {
                window.location.href = url;
                setTimeout(() => { this.exporting = null; }, 3500);
            }
        },
        gantiJenis(newJenis) {
            if (newJenis && newJenis !== '{{ $jenis }}') {
                this.loading = true;
                let routeTemplate = '{{ route("laporan.show", ":jenis") }}';
                let targetUrl = routeTemplate.replace(':jenis', newJenis);
                let form = document.getElementById('form-filter-laporan');
                let formData = new FormData(form);
                formData.delete('jenis');
                let params = new URLSearchParams(formData);
                let queryStr = params.toString();
                window.location.href = targetUrl + (queryStr ? '?' + queryStr : '');
            }
        }
    }" class="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
        {{-- Header Halaman Laporan & Tombol Aksi Cetak/Unduh --}}
        <x-ui.page-header :title="$judul" :description="$jumlah.' · total '.Format::rupiah($total)">
            <x-slot name="actions">
                <div class="flex flex-wrap items-center gap-2">
                    {{-- Tombol Cetak Dokumen Resmi --}}
                    <x-ui.button
                        variant="secondary"
                        :href="route('laporan.show', [$jenis] + $query + ['format' => 'cetak'])"
                        target="_blank"
                        @click="startExport('cetak', $el.href)"
                        ::class="{ 'opacity-50 pointer-events-none cursor-not-allowed': exporting !== null }"
                        aria-label="Cetak laporan">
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
                        variant="secondary"
                        :href="route('laporan.show', [$jenis] + $query + ['format' => 'xlsx'])"
                        @click.prevent="startExport('excel', $el.href)"
                        ::class="{ 'opacity-50 pointer-events-none cursor-not-allowed': exporting !== null }"
                        aria-label="Unduh format Excel">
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
                        variant="primary"
                        :href="route('laporan.show', [$jenis] + $query + ['format' => 'pdf'])"
                        @click.prevent="startExport('pdf', $el.href)"
                        ::class="{ 'opacity-50 pointer-events-none cursor-not-allowed': exporting !== null }"
                        aria-label="Unduh dokumen PDF">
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

        {{-- Feedback Visual Saat Proses Ekspor / Unduhan Berjalan --}}
        <div x-show="exporting !== null" x-cloak class="rounded-xl border border-blue-200 bg-blue-50/90 p-4 text-sm text-blue-900 shadow-sm" role="status" aria-live="polite" id="laporan-export-state">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <svg class="h-5 w-5 animate-spin text-blue-600 flex-shrink-0" fill="none" viewBox="0 0 24 24" aria-hidden="true">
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

        {{-- Navigasi Tab Pilihan Jenis Laporan --}}
        @if ($tersedia->count() > 1)
            <nav class="flex flex-wrap gap-1 border-b border-slate-200" aria-label="Jenis laporan">
                @foreach ($tersedia as $key => $label)
                    <a href="{{ route('laporan.show', [$key] + request()->only('tahun', 'unit')) }}" @if ($jenis === $key) aria-current="page" @endif
                        @class(['-mb-px border-b-2 px-3 py-2 text-sm font-medium',
                            'border-blue-600 text-blue-700' => $jenis === $key,
                            'border-transparent text-slate-500 hover:text-slate-800' => $jenis !== $key])>{{ $label }}</a>
                @endforeach
            </nav>
        @endif

        {{-- Komponen Error State / Alert jika terdapat pesan kesalahan --}}
        @if ($hasErrorMsg)
            <div x-data="{ open: true }" x-show="open" class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 shadow-sm transition-all" role="alert" id="laporan-error-state">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <div class="flex-shrink-0 text-red-600 mt-0.5">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                        </div>
                        <div class="flex-1">
                            <h3 class="font-semibold text-red-900">Terjadi Kesalahan / Kendala</h3>
                            <p class="mt-0.5 text-red-700">
                                {{ session('error') ?? session('alert') ?? session('status_error') ?? 'Terjadi kesalahan saat memuat atau memfilter data laporan usulan. Silakan periksa kembali parameter filter yang Anda masukkan.' }}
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
                    <button type="button" @click="open = false" class="rounded p-1 text-red-500 hover:bg-red-100 hover:text-red-700 focus:outline-none focus:ring-2 focus:ring-red-400" title="Tutup pemberitahuan kesalahan" aria-label="Tutup pesan error">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>
        @endif

        {{-- Form Pemilihan Jenis Laporan, Filter Tahun Anggaran, dan Parameter Kriteria --}}
        <form method="GET" action="{{ route('laporan.show', $jenis) }}" @submit="loading = true" class="flex flex-col gap-2.5 sm:flex-row sm:flex-wrap sm:items-center" id="form-filter-laporan">
            {{-- Pilihan Jenis Laporan Interaktif --}}
            @if (isset($tersedia) && $tersedia->count() > 1)
                <div class="w-full sm:w-auto">
                    <label for="filter-jenis" class="sr-only">Jenis Laporan</label>
                    <select name="jenis" id="filter-jenis"
                        class="block w-full rounded-md border-0 py-2 pl-3 pr-9 text-sm text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-blue-600 sm:w-60"
                        @change="gantiJenis($event.target.value)"
                        aria-label="Jenis Laporan">
                        @foreach ($tersedia as $key => $label)
                            <option value="{{ $key }}" @selected($jenis === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            {{-- Filter Tahun Anggaran --}}
            @if (!isset($filters) || in_array('tahun', $filters))
                @php
                    $selectedTahun = request()->has('tahun')
                        ? (request()->filled('tahun') ? ($tahun?->id ?? request('tahun')) : '')
                        : ($tahun?->id ?? '');
                @endphp
                <div class="w-full sm:w-auto">
                    <label for="tahun" class="sr-only">Tahun Anggaran</label>
                    <x-ui.select name="tahun" id="tahun" :options="$opsiTahun ?? $tahunOptions ?? []" :value="$selectedTahun" :placeholder="$jenis === 'iku' ? null : 'Semua tahun anggaran'" class="w-full sm:w-44" aria-label="Tahun anggaran" onchange="this.form.submit()" />
                </div>
            @endif

            {{-- Filter Unit Kerja --}}
            @if (in_array('unit', $filters))
                <div class="w-full sm:w-auto">
                    <label for="unit" class="sr-only">Unit Kerja</label>
                    <x-ui.select name="unit" id="unit" :options="$opsiUnit ?? $unitOptions ?? []" :value="request('unit')" placeholder="Semua unit kerja" class="w-full sm:w-60" aria-label="Unit kerja" />
                </div>
            @endif

            {{-- Filter Status Usulan --}}
            @if (in_array('status', $filters))
                <div class="w-full sm:w-auto">
                    <label for="status" class="sr-only">Status Usulan</label>
                    <x-ui.select name="status" id="status" :options="$opsiStatus ?? $statusOptions ?? StatusUsulan::options()" :value="request('status')" placeholder="Semua status usulan" class="w-full sm:w-48" aria-label="Status usulan" />
                </div>
            @endif

            {{-- Filter Tingkat Prioritas --}}
            @if (in_array('prioritas', $filters))
                <div class="w-full sm:w-auto">
                    <label for="prioritas" class="sr-only">Tingkat Prioritas</label>
                    <x-ui.select name="prioritas" id="prioritas" :options="$opsiPrioritas ?? $prioritasOptions ?? array_combine(array_keys(Usulan::PRIORITAS), array_keys(Usulan::PRIORITAS))" :value="request('prioritas')" placeholder="Semua tingkat prioritas" class="w-full sm:w-40" aria-label="Tingkat prioritas" />
                </div>
            @endif

            {{-- Tombol Terapkan & Reset Filter --}}
            <div class="flex items-center gap-2">
                <x-ui.button type="submit" variant="secondary" class="inline-flex items-center gap-1.5" ::disabled="loading">
                    <svg x-show="loading" class="h-4 w-4 animate-spin text-slate-600" fill="none" viewBox="0 0 24 24" style="display: none;" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span x-text="loading ? 'Memuat...' : 'Terapkan'">Terapkan</span>
                </x-ui.button>

                {{-- Tautan Reset Filter --}}
                <x-ui.button variant="ghost" :href="route('laporan.show', $jenis)" title="Reset filter pencarian" aria-label="Reset filter">
                    Reset
                </x-ui.button>
            </div>
        </form>

        {{-- Indikator Loading Visual saat memuat/memfilter data --}}
        <div x-show="loading" x-cloak class="rounded-xl border border-blue-200 bg-blue-50/80 p-6 text-center shadow-sm" role="status" aria-label="Memuat data laporan usulan..." id="laporan-loading-state">
            <div class="inline-flex items-center gap-3 text-blue-700">
                <svg class="h-6 w-6 animate-spin text-blue-600" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                </svg>
                <span class="text-sm font-medium">Memuat dan memfilter data laporan usulan...</span>
            </div>
            <div class="mt-4 animate-pulse space-y-3">
                <div class="h-4 w-3/4 mx-auto rounded bg-blue-200/60"></div>
                <div class="h-4 w-1/2 mx-auto rounded bg-blue-200/40"></div>
            </div>
        </div>

        {{-- Blok Komponen Peringatan Empty State Data Laporan IKU --}}
        @if ($isIkuEmpty)
            <div class="rounded-xl border border-dashed border-amber-300 bg-amber-50/70 p-8 text-center text-slate-600 sm:p-10 shadow-sm print:hidden" id="empty-state-laporan-iku" role="status" aria-label="Peringatan: Tidak ada data keterkaitan IKU">
                <div class="mx-auto flex max-w-lg flex-col items-center justify-center space-y-3 py-2">
                    <div class="rounded-full bg-amber-100 p-3 text-amber-600 ring-1 ring-amber-200">
                        <svg class="h-8 w-8 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                        </svg>
                    </div>
                    <div class="space-y-1">
                        <h3 class="text-base font-semibold text-slate-800">Tidak ada data IKU ditemukan</h3>
                        <p class="max-w-md text-sm text-slate-600">
                            Tidak ditemukan data keterkaitan usulan anggaran dengan Indikator Kinerja Utama (IKU) untuk tahun anggaran <span class="font-semibold text-slate-800">{{ $tahun?->tahun ?? request('tahun') ?? 'yang dipilih' }}</span>. Seluruh data laporan pada tahun terpilih tidak ditemukan.
                        </p>
                        <p class="text-xs text-slate-500">
                            Silakan pilih tahun anggaran lain atau sesuaikan kriteria filter pencarian Anda.
                        </p>
                    </div>
                    @if (request()->hasAny(['tahun', 'unit']))
                        <div class="pt-2">
                            <a href="{{ route('laporan.show', $jenis) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-1.5 text-xs font-medium text-slate-700 shadow-sm hover:bg-slate-50 hover:text-slate-900">
                                <svg class="h-3.5 w-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                </svg>
                                <span>Reset filter pencarian</span>
                            </a>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        {{-- Kontainer Tabel Rekapitulasi Laporan --}}
        <div class="relative overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" :class="{ 'opacity-50 pointer-events-none': loading }">
            <div class="overflow-x-auto p-4">
                @include('laporan._tabel')
            </div>

            {{-- Kontrol Navigasi Paginasi Tabel ($usulans->links()) --}}
            @if (isset($usulans) && method_exists($usulans, 'links'))
                <div class="border-t border-slate-200 bg-slate-50/50 px-4 py-3 sm:px-6" id="laporan-pagination">
                    {{ $usulans->links() }}
                </div>
            @endif
        </div>

        <p class="text-xs text-slate-500">Cetak, PDF, dan Excel berisi data yang sama dengan tabel di atas, lengkap dengan tahun anggaran dan tanggal pembuatan.</p>
    </div>
</x-app-layout>
