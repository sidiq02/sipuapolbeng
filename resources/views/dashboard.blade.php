@php
    use App\Models\Usulan;
    use App\Support\Format;

    $user = $user ?? auth()->user();
    $aksen = [
        'blue' => 'before:bg-blue-500', 'amber' => 'before:bg-amber-500', 'green' => 'before:bg-emerald-500',
        'red' => 'before:bg-red-500', 'slate' => 'before:bg-slate-300', 'purple' => 'before:bg-purple-500',
    ];
    $perStatus = isset($perStatus) ? (is_iterable($perStatus) ? collect($perStatus) : collect()) : collect();
    $statusTampil = $perStatus->filter(fn ($s) => (data_get($s, 'jumlah') ?? 0) > 0);
    $totalJumlah = max(1, (int) $perStatus->sum(fn ($s) => data_get($s, 'jumlah') ?? 0));
    $warnaStatus = ['slate' => 'bg-slate-400', 'blue' => 'bg-blue-500', 'amber' => 'bg-amber-500', 'green' => 'bg-emerald-500', 'red' => 'bg-red-500', 'purple' => 'bg-purple-500'];
    $isPengusul = $user?->hasRole('pengusul') ?? false;
    $isPerencanaan = $user?->hasRole('perencanaan') ?? false;
    $isWadir = $user?->hasRole(\App\Models\User::ROLE_WADIR) || str_starts_with((string) $user?->role, 'wadir');
    $isSpi = $user?->hasRole(\App\Models\User::ROLE_SPI) || $user?->role === 'spi' || $user?->role === \App\Models\User::ROLE_SPI;
    $isDirektur = $user?->hasRole(\App\Models\User::ROLE_DIREKTUR) || $user?->role === 'direktur' || $user?->role === \App\Models\User::ROLE_DIREKTUR;

    // Variabel pengusul, perencanaan, wadir, spi & direktur dengan fallback defensif
    $unit = $unit ?? null;
    $unitKerjaAkun = $unitKerjaAkun ?? $unit ?? $user?->unit ?? null;
    $unitKerja = $unitKerja ?? $unitKerjaAkun;
    $tahun = $tahun ?? null;
    $tahunAktif = $tahunAktif ?? (\App\Models\Tahun::class ? \App\Models\Tahun::aktif() : null);
    $tahunAnggaranAktif = $tahunAktif ?? $tahun ?? null;
    $tahunOptions = $tahunOptions ?? (\App\Models\Tahun::class ? \App\Models\Tahun::orderByDesc('tahun')->pluck('tahun', 'id')->all() : []);
    $totalUsulan = isset($totalUsulan) ? (int) $totalUsulan : (isset($total_usulan) ? (int) $total_usulan : (isset($total['jumlah']) ? (int) $total['jumlah'] : 0));
    $totalAnggaran = isset($totalAnggaran) ? (float) $totalAnggaran : (isset($total_anggaran) ? (float) $total_anggaran : (isset($total['nilai']) ? (float) $total['nilai'] : 0.0));
    $totalUsulanVal = $totalUsulan;
    $totalAnggaranVal = $totalAnggaran;
    $paguData = $paguData ?? null;

    // Hitung status counts untuk kartu metrik status pengusul, perencanaan & wadir
    $statusCounts = (isset($statusCounts) && is_iterable($statusCounts)) ? (array) $statusCounts : [];
    $sCounts = $statusCounts;
    $countDraft = $sCounts['draft'] ?? $sCounts['Draft'] ?? 0;
    $countDiajukan = $sCounts['diajukan'] ?? $sCounts['Diajukan'] ?? ($sCounts['belum_diverifikasi'] ?? 0);
    $countPerluPerbaikanDiproses = $sCounts['perlu_perbaikan_diproses'] ?? $sCounts['Perlu Perbaikan/Diproses'] ?? (($sCounts['perlu_perbaikan'] ?? 0) + ($sCounts['diproses'] ?? 0));
    $countDisetujui = $sCounts['disetujui'] ?? $sCounts['Disetujui/Diterima'] ?? ($sCounts['disahkan'] ?? ($sCounts['Disahkan'] ?? 0));
    $countDitolak = $sCounts['ditolak'] ?? $sCounts['Ditolak'] ?? 0;

    // Variabel metrik khusus Wadir
    $kartuMetrikWadir = $kartuMetrikWadir ?? $kartuMetrik ?? $metrikWadir ?? [];
    $masukCountWadir = $masukCount ?? ($kartuMetrikWadir['masuk']['jumlah'] ?? $totalUsulan);
    $belumDiverifikasiCountWadir = $belumDiverifikasiCount ?? ($kartuMetrikWadir['belum_diverifikasi']['jumlah'] ?? ($sCounts['belum_diverifikasi'] ?? 0));
    $disetujuiCountWadir = $disetujuiCount ?? ($kartuMetrikWadir['disetujui']['jumlah'] ?? ($sCounts['disetujui'] ?? 0));
    $dikembalikanCountWadir = $dikembalikanCount ?? ($kartuMetrikWadir['dikembalikan']['jumlah'] ?? ($sCounts['dikembalikan'] ?? 0));

    // Variabel metrik khusus SPI
    $kartuMetrikSpi = $kartuMetrikSpi ?? $kartuMetrik ?? $metrikSpi ?? [];
    $masukCountSpi = $masukCount ?? ($kartuMetrikSpi['masuk']['jumlah'] ?? $totalUsulan);
    $masukNilaiSpi = $masukNilai ?? ($kartuMetrikSpi['masuk']['nilai'] ?? ($kartuMetrikSpi['masuk']['nominal'] ?? $totalAnggaran));
    $belumDiverifikasiCountSpi = $belumDiverifikasiCount ?? ($kartuMetrikSpi['belum_diverifikasi']['jumlah'] ?? ($sCounts['belum_diverifikasi'] ?? 0));
    $belumDiverifikasiNilaiSpi = $belumDiverifikasiNilai ?? ($kartuMetrikSpi['belum_diverifikasi']['nilai'] ?? ($kartuMetrikSpi['belum_diverifikasi']['nominal'] ?? 0.0));
    $telahDiverifikasiCountSpi = $telahDiverifikasiCount ?? $sudahDiverifikasiCount ?? ($kartuMetrikSpi['telah_diverifikasi']['jumlah'] ?? ($kartuMetrikSpi['sudah_diverifikasi']['jumlah'] ?? 0));
    $telahDiverifikasiNilaiSpi = $telahDiverifikasiNilai ?? $sudahDiverifikasiNilai ?? ($kartuMetrikSpi['telah_diverifikasi']['nilai'] ?? ($kartuMetrikSpi['sudah_diverifikasi']['nilai'] ?? ($kartuMetrikSpi['telah_diverifikasi']['nominal'] ?? 0.0)));
    $breakdownStatusSpi = $breakdownStatus ?? $breakdown_status ?? $rincianStatus ?? [];

    // Variabel daftar IKU dan kriteria prioritas dengan fallback defensif
    $daftarIkuItems = (isset($daftarIku) && is_iterable($daftarIku) && collect($daftarIku)->isNotEmpty()) ? collect($daftarIku) : (isset($ikus) && is_iterable($ikus) ? collect($ikus) : collect());
    $kriteriaPrioritasItems = (isset($kriteriaPrioritas) && ! empty($kriteriaPrioritas)) ? $kriteriaPrioritas : \App\Support\PenilaianPrioritas::KRITERIA;

    // Data agregasi unit dan prioritas untuk rekapitulasi dan visualisasi dengan fallback defensif
    $rekapUnit = (isset($rekapUnit) && is_iterable($rekapUnit))
        ? collect($rekapUnit)
        : ((isset($rekapitulasiUnit) && is_iterable($rekapitulasiUnit))
            ? collect($rekapitulasiUnit)
            : ((isset($perUnit) && is_iterable($perUnit))
                ? collect($perUnit)
                : collect()));

    $distribusiPrioritas = (isset($distribusiPrioritas) && is_iterable($distribusiPrioritas))
        ? collect($distribusiPrioritas)
        : ((isset($perPrioritas) && is_iterable($perPrioritas))
            ? collect($perPrioritas)
            : ((isset($agregasiPrioritas) && is_iterable($agregasiPrioritas))
                ? collect($agregasiPrioritas)
                : collect()));

    $agregasiPrioritasData = (isset($agregasiPrioritas) && is_iterable($agregasiPrioritas))
        ? collect($agregasiPrioritas)
        : ($distribusiPrioritas ?? collect());
    $tren = isset($tren) && is_iterable($tren) ? collect($tren) : collect();
    $kpi = isset($kpi) && is_array($kpi) ? $kpi : [];
    $menunggu = isset($menunggu) && is_iterable($menunggu) ? collect($menunggu) : collect();
@endphp

<x-app-layout>
    <x-slot name="title">Dashboard {{ $isPengusul ? 'Pengusul' : ($isPerencanaan ? 'Perencanaan' : ($isWadir ? 'Wadir' : ($isSpi ? 'SPI' : ($isDirektur ? 'Direktur' : 'Verifikator')))) }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center gap-2">
            <h1 class="text-base font-semibold text-slate-900">{{ $isPengusul ? 'Dashboard Pengusul' : ($isPerencanaan ? 'Dashboard Pengelolaan Usulan' : ($isWadir ? 'Dashboard Usulan Wadir' : ($isSpi ? 'Dashboard Usulan SPI' : ($isDirektur ? 'Dashboard Eksekutif Direktur' : 'Dashboard Verifikator')))) }}</h1>
            <x-ui.badge :color="$isPengusul ? 'blue' : ($isPerencanaan ? 'emerald' : ($isWadir ? 'amber' : ($isSpi ? 'purple' : ($isDirektur ? 'blue' : 'violet'))))">Peran: {{ $user?->roleLabel() ?? ($isDirektur ? 'Direktur' : 'Pengguna') }}</x-ui.badge>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">

        {{-- Penanda peran: bedakan dashboard Pengusul, Perencanaan, Wadir, SPI, Direktur, dan Verifikator --}}
        <div @class([
            'flex items-center gap-2 rounded-lg border px-3 py-2 text-sm',
            'border-blue-200 bg-blue-50 text-blue-800' => $isPengusul,
            'border-emerald-200 bg-emerald-50 text-emerald-800' => $isPerencanaan,
            'border-amber-200 bg-amber-50 text-amber-800' => $isWadir,
            'border-purple-200 bg-purple-50 text-purple-800' => $isSpi,
            'border-sky-200 bg-sky-50 text-sky-800' => $isDirektur,
            'border-violet-200 bg-violet-50 text-violet-800' => ! $isPengusul && ! $isPerencanaan && ! $isWadir && ! $isSpi && ! $isDirektur,
        ])>
            <x-icon name="user" class="h-4 w-4 shrink-0" />
            <p>
                Anda masuk sebagai <strong>{{ $user?->roleLabel() ?? ($isDirektur ? 'Direktur' : 'Pengguna') }}</strong> —
                tampilan ini adalah <strong>{{ $isPengusul ? 'Dashboard Pengusul' : ($isPerencanaan ? 'Dashboard Pengelolaan Usulan' : ($isWadir ? 'Dashboard Usulan Wadir' : ($isSpi ? 'Dashboard Usulan SPI' : ($isDirektur ? 'Dashboard Eksekutif Direktur' : 'Dashboard Verifikator')))) }}</strong>.
            </p>
        </div>

        @if ($isPengusul)
            {{-- ===================== DASHBOARD PENGUSUL ===================== --}}

            <div x-data="{ loading: false, loadingWidget: false }" class="space-y-6">
                {{-- Skeleton Loading State (Placeholder animasi Tailwind animate-pulse sebelum data usulan selesai dimuat) --}}
                <div x-show="loading" x-cloak class="animate-pulse space-y-6" id="dashboard-usulan-skeleton" role="status" aria-label="Memuat data dashboard usulan...">
                    {{-- Skeleton Header Unit Kerja & Tahun Aktif --}}
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 space-y-4">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div class="space-y-2">
                                <div class="flex gap-2">
                                    <div class="h-5 w-24 rounded bg-slate-200"></div>
                                    <div class="h-5 w-36 rounded bg-slate-200"></div>
                                </div>
                                <div class="h-7 w-64 rounded bg-slate-200"></div>
                                <div class="h-4 w-48 rounded bg-slate-200"></div>
                            </div>
                            <div class="h-9 w-32 rounded bg-slate-200"></div>
                        </div>
                        <div class="grid grid-cols-1 gap-4 border-t border-slate-100 pt-5 sm:grid-cols-2 lg:grid-cols-3">
                            <div class="h-16 rounded-lg bg-slate-100"></div>
                            <div class="h-16 rounded-lg bg-slate-100"></div>
                            <div class="h-16 rounded-lg bg-slate-100"></div>
                        </div>
                    </div>

                    {{-- Skeleton 5 Kartu Metrik Status --}}
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                        @for ($i = 0; $i < 5; $i++)
                            <div class="rounded-xl border border-slate-200 bg-white p-4 space-y-3">
                                <div class="flex items-center justify-between">
                                    <div class="h-3 w-16 rounded bg-slate-200"></div>
                                    <div class="h-2 w-2 rounded-full bg-slate-200"></div>
                                </div>
                                <div class="h-8 w-14 rounded bg-slate-200"></div>
                                <div class="h-3 w-28 rounded bg-slate-200"></div>
                            </div>
                        @endfor
                    </div>

                    {{-- Skeleton Grafik Pagu & Konten Usulan --}}
                    <div class="rounded-xl border border-slate-200 bg-white p-6 space-y-4">
                        <div class="h-5 w-48 rounded bg-slate-200"></div>
                        <div class="h-56 rounded-lg bg-slate-100"></div>
                    </div>

                    {{-- Skeleton Section Widget IKU & Prioritas --}}
                    <div class="grid gap-6 lg:grid-cols-2">
                        <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-4">
                            <div class="flex items-center justify-between">
                                <div class="h-5 w-36 rounded bg-slate-200"></div>
                                <div class="h-5 w-16 rounded bg-slate-200"></div>
                            </div>
                            <div class="space-y-3">
                                <div class="h-12 rounded-lg bg-slate-100"></div>
                                <div class="h-12 rounded-lg bg-slate-100"></div>
                                <div class="h-12 rounded-lg bg-slate-100"></div>
                            </div>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-4">
                            <div class="flex items-center justify-between">
                                <div class="h-5 w-36 rounded bg-slate-200"></div>
                                <div class="h-5 w-20 rounded bg-slate-200"></div>
                            </div>
                            <div class="space-y-3">
                                <div class="h-12 rounded-lg bg-slate-100"></div>
                                <div class="h-12 rounded-lg bg-slate-100"></div>
                                <div class="h-12 rounded-lg bg-slate-100"></div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Konten Utama Dashboard Pengusul --}}
                <div x-show="!loading" class="space-y-6">

            {{-- 1. Header Identitas Unit Kerja & Tahun Aktif --}}
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div class="space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center gap-1.5 rounded-md bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700">
                                <x-icon name="building" class="h-3.5 w-3.5" />
                                Unit Kerja: {{ $unitKerja?->unit_id ?? 'UNIT' }}
                            </span>
                            <span class="inline-flex items-center gap-1.5 rounded-md bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">
                                <x-icon name="calendar" class="h-3.5 w-3.5" />
                                Tahun Anggaran Aktif: {{ $tahunAnggaranAktif?->tahun ?? '-' }}
                            </span>
                            @if ($unitKerja?->jenis)
                                <x-ui.badge color="slate">{{ ucfirst($unitKerja->jenis) }}</x-ui.badge>
                            @endif
                        </div>
                        <h2 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">
                            {{ $unitKerja?->nama_unit ?? 'Unit Kerja Pengusul' }}
                        </h2>
                        <p class="text-sm text-slate-500">
                            Pengusul: <strong class="text-slate-700">{{ $user->name }}</strong>
                            @if ($user->nip) · NIP: {{ $user->nip }} @endif
                            @if ($user->jabatan) · {{ $user->jabatan }} @endif
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <form method="GET" class="flex items-center gap-2" @submit="loading = true">
                            <label for="tahun" class="text-xs font-medium text-slate-500">Tahun:</label>
                            <x-ui.select name="tahun" :options="$tahunOptions" :value="$tahun?->id" class="w-28 text-sm" onchange="loading = true; this.form.submit()" />
                            <noscript><x-ui.button type="submit" variant="secondary" size="sm">Tampilkan</x-ui.button></noscript>
                        </form>
                        <x-ui.button href="{{ route('usulan.create') }}" tag="a" class="shrink-0">
                            <x-icon name="document" class="mr-1.5 h-4 w-4" />
                            Buat Usulan Baru
                        </x-ui.button>
                    </div>
                </div>

                @if ($tahun && $tahunAktif && $tahun->id !== $tahunAktif->id)
                    <div class="mt-4 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600">
                        Menampilkan data tahun {{ $tahun->tahun }}. Tahun anggaran aktif: {{ $tahunAktif->tahun }}.
                        <a href="{{ route('dashboard') }}" class="font-medium text-blue-700 hover:underline">Kembali ke tahun aktif</a>
                    </div>
                @endif

                {{-- Ringkasan Total Usulan & Akumulasi Anggaran --}}
                <div class="mt-5 grid grid-cols-1 gap-4 border-t border-slate-100 pt-5 sm:grid-cols-2 lg:grid-cols-3">
                    <div class="flex items-center gap-3 rounded-lg bg-slate-50 p-3.5">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-600">
                            <x-icon name="document" class="h-5 w-5" />
                        </div>
                        <div>
                            <p class="text-xs font-medium text-slate-500">Total usulan</p>
                            <p class="text-xl font-bold text-slate-900 tabular-nums">
                                {{ number_format($totalUsulanVal, 0, ',', '.') }}
                                <span class="text-xs font-normal text-slate-500">usulan</span>
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-3 rounded-lg bg-slate-50 p-3.5">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-emerald-100 text-emerald-600">
                            <x-icon name="wallet" class="h-5 w-5" />
                        </div>
                        <div>
                            <p class="text-xs font-medium text-slate-500">Total akumulasi anggaran usulan</p>
                            <p class="text-xl font-bold text-emerald-700 tabular-nums">
                                {{ Format::rupiah($totalAnggaranVal) }}
                            </p>
                        </div>
                    </div>

                    @if (isset($paguData) && $paguData?->nominal !== null)
                        <div class="flex items-center gap-3 rounded-lg bg-slate-50 p-3.5 sm:col-span-2 lg:col-span-1">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-indigo-100 text-indigo-600">
                                <x-icon name="chart" class="h-5 w-5" />
                            </div>
                            <div>
                                <p class="text-xs font-medium text-slate-500">Pagu Unit Kerja {{ $tahunAnggaranAktif?->tahun }}</p>
                                <p class="text-xl font-bold text-slate-900 tabular-nums">
                                    {{ Format::rupiah($paguData->nominal) }}
                                </p>
                            </div>
                        </div>
                    @endif
                </div>
            </section>

            {{-- 2. Lima (5) Kartu Metrik Statistik Usulan per Status --}}
            <section aria-label="Metrik Status Usulan" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                {{-- 1. Draft --}}
                <a href="{{ route('usulan.index', ['status' => 'draft']) }}"
                    class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 transition duration-150 hover:border-slate-400 hover:shadow-sm before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-slate-400">
                    <div>
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Draft</p>
                            <span class="h-2 w-2 rounded-full bg-slate-400"></span>
                        </div>
                        <p class="mt-2 text-2xl font-bold text-slate-900 tabular-nums">
                            {{ number_format($countDraft, 0, ',', '.') }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500">Belum diajukan</p>
                    </div>
                    <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs text-slate-500">
                        <span>Lihat draft</span>
                        <span class="font-medium text-blue-600 group-hover:underline">&rarr;</span>
                    </div>
                </a>

                {{-- 2. Diajukan --}}
                <a href="{{ route('usulan.index', ['status' => 'diajukan']) }}"
                    class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 transition duration-150 hover:border-blue-400 hover:shadow-sm before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-blue-500">
                    <div>
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-semibold uppercase tracking-wider text-blue-700">Diajukan</p>
                            <span class="h-2 w-2 rounded-full bg-blue-500"></span>
                        </div>
                        <p class="mt-2 text-2xl font-bold text-slate-900 tabular-nums">
                            {{ number_format($countDiajukan, 0, ',', '.') }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500">Menunggu verifikasi</p>
                    </div>
                    <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs text-slate-500">
                        <span>Lihat diajukan</span>
                        <span class="font-medium text-blue-600 group-hover:underline">&rarr;</span>
                    </div>
                </a>

                {{-- 3. Perlu Perbaikan/Diproses --}}
                <a href="{{ route('usulan.index', ['status' => 'perlu_perbaikan']) }}"
                    class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 transition duration-150 hover:border-amber-400 hover:shadow-sm before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-amber-500">
                    <div>
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-semibold uppercase tracking-wider text-amber-700">Perlu Perbaikan/Diproses</p>
                            <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                        </div>
                        <p class="mt-2 text-2xl font-bold text-slate-900 tabular-nums">
                            {{ number_format($countPerluPerbaikanDiproses, 0, ',', '.') }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500">Perlu perbaikan atau diproses</p>
                    </div>
                    <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs text-slate-500">
                        <span>Perlu perbaikan & diproses</span>
                        <span class="font-medium text-blue-600 group-hover:underline">&rarr;</span>
                    </div>
                </a>

                {{-- 4. Disetujui/Diterima --}}
                <a href="{{ route('usulan.index', ['status' => 'disahkan']) }}"
                    class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 transition duration-150 hover:border-emerald-400 hover:shadow-sm before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-emerald-500">
                    <div>
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-semibold uppercase tracking-wider text-emerald-700">Disetujui/Diterima</p>
                            <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                        </div>
                        <p class="mt-2 text-2xl font-bold text-slate-900 tabular-nums">
                            {{ number_format($countDisetujui, 0, ',', '.') }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500">Disahkan / diterima</p>
                    </div>
                    <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs text-slate-500">
                        <span>Usulan Disahkan</span>
                        <span class="font-medium text-blue-600 group-hover:underline">&rarr;</span>
                    </div>
                </a>

                {{-- 5. Ditolak --}}
                <a href="{{ route('usulan.index', ['status' => 'ditolak']) }}"
                    class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 transition duration-150 hover:border-red-400 hover:shadow-sm before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-red-500">
                    <div>
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-semibold uppercase tracking-wider text-red-700">Ditolak</p>
                            <span class="h-2 w-2 rounded-full bg-red-500"></span>
                        </div>
                        <p class="mt-2 text-2xl font-bold text-slate-900 tabular-nums">
                            {{ number_format($countDitolak, 0, ',', '.') }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500">Tidak disetujui</p>
                    </div>
                    <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs text-slate-500">
                        <span>Lihat ditolak</span>
                        <span class="font-medium text-blue-600 group-hover:underline">&rarr;</span>
                    </div>
                </a>
            </section>

            {{-- 3. Visualisasi Grafik Pagu Anggaran Unit Kerja --}}
            <x-dash.chart-pagu
                :pagu-data="$paguData"
                :total-anggaran="$totalAnggaranVal"
                :unit="$unitKerja"
                :tahun="$tahunAnggaranAktif ?? $tahun"
            />

            {{-- 4. Empty State Informatif (jika totalUsulan bernilai 0) --}}
            @if ($totalUsulanVal === 0)
                <div class="rounded-xl border-2 border-dashed border-slate-200 bg-white p-8 text-center sm:p-12 shadow-sm">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-blue-50 text-blue-600 mb-4">
                        <x-icon name="document" class="h-7 w-7" />
                    </div>
                    <h3 class="text-base font-semibold text-slate-900">
                        Belum Ada Usulan Anggaran pada Tahun {{ $tahunAnggaranAktif?->tahun ?? $tahun?->tahun ?? 'Berjalan' }}
                    </h3>
                    <p class="mx-auto mt-2 max-w-lg text-sm text-slate-500">
                        Unit kerja <strong class="text-slate-700">{{ $unitKerja?->nama_unit ?? 'Anda' }}</strong> belum memiliki usulan kegiatan atau anggaran yang diajukan pada tahun anggaran ini. Mulai buat usulan baru untuk merencanakan anggaran dan program kerja unit Anda.
                    </p>
                    <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
                        <x-ui.button href="{{ route('usulan.create') }}" tag="a">
                            <x-icon name="document" class="mr-1.5 h-4 w-4" />
                            Buat Usulan Baru
                        </x-ui.button>
                        <x-ui.button href="{{ route('usulan.index') }}" tag="a" variant="secondary">
                            Lihat Daftar Usulan
                        </x-ui.button>
                    </div>
                </div>
            @endif

            {{-- 4. Detail Konten Pengusul --}}
            <div class="grid gap-6 lg:grid-cols-3">
                <div class="min-w-0 space-y-6 lg:col-span-2">
                    {{-- Sebaran status --}}
                    <x-ui.card title="Sebaran status" :description="number_format($totalUsulanVal, 0, ',', '.').' usulan · '.Format::rupiah($totalAnggaranVal)">
                        @if ($statusTampil->isEmpty())
                            <p class="py-4 text-center text-sm text-slate-500">Belum ada usulan pada tahun ini.</p>
                        @else
                            <div class="flex h-3 overflow-hidden rounded-full bg-slate-100" role="img" aria-label="Proporsi usulan per status">
                                @foreach ($statusTampil as $s)
                                    <div class="{{ $warnaStatus[$s['status']->color()] }} border-r-2 border-white last:border-r-0" style="width: {{ $s['jumlah'] / $totalJumlah * 100 }}%"></div>
                                @endforeach
                            </div>
                            <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-2 sm:grid-cols-2">
                                @foreach ($statusTampil as $s)
                                    <div class="flex items-center justify-between gap-3 text-sm">
                                        <dt class="flex items-center gap-2 text-slate-600">
                                            <span class="h-2.5 w-2.5 rounded-sm {{ $warnaStatus[$s['status']->color()] }}"></span>{{ $s['status']->label() }}
                                        </dt>
                                        <dd class="tabular-nums text-slate-900"><span class="font-semibold">{{ $s['jumlah'] }}</span>
                                            <span class="text-xs text-slate-500">· {{ Format::rupiah($s['nilai']) }}</span></dd>
                                    </div>
                                @endforeach
                            </dl>
                        @endif
                    </x-ui.card>

                    @if ($tren !== null)
                        <x-dash.chart-pagu :tren="$tren" judul-usulan="Diusulkan unit" />
                    @endif
                </div>

                <div class="min-w-0 space-y-6">
                    {{-- Usulan yang perlu dilengkapi --}}
                    <x-ui.card title="Perlu Anda lengkapi" :padding="false">
                        <ul class="divide-y divide-slate-100">
                            @forelse ($menunggu as $u)
                                <li>
                                    <a href="{{ route('usulan.edit', $u) }}" class="block px-5 py-3 hover:bg-slate-50">
                                        <p class="truncate text-sm font-medium text-slate-900">{{ $u->judul_kegiatan }}</p>
                                        <p class="mt-0.5 flex items-center gap-2 text-xs text-slate-500">
                                            <x-ui.badge :color="$u->status?->color() ?? 'slate'">{{ $u->status?->label() ?? $u->getRawOriginal('status') }}</x-ui.badge>
                                            <span class="ml-auto tabular-nums">{{ Format::rupiah($u->total_rab) }}</span>
                                        </p>
                                    </a>
                                </li>
                            @empty
                                <li class="px-5 py-6 text-center text-sm text-slate-500">Tidak ada yang menunggu.</li>
                            @endforelse
                        </ul>
                    </x-ui.card>
                </div>
            </div>

            {{-- 5. Section Widget: Informasi IKU PTN dan Kriteria Prioritas Usulan --}}
            <section aria-label="Widget Informasi IKU PTN dan Kriteria Prioritas" id="widget-iku-prioritas" class="space-y-6">
                {{-- Skeleton Loading Placeholder untuk Widget IKU & Prioritas --}}
                <div x-show="loadingWidget" x-cloak class="animate-pulse grid grid-cols-1 gap-6 lg:grid-cols-2" id="skeleton-widget-iku-prioritas" role="status" aria-label="Memuat widget informasi...">
                    <div class="rounded-xl border border-slate-200 bg-white p-6 space-y-4 shadow-sm">
                        <div class="flex items-center justify-between">
                            <div class="h-5 w-36 rounded bg-slate-200"></div>
                            <div class="h-5 w-16 rounded bg-slate-200"></div>
                        </div>
                        <div class="space-y-3 pt-2">
                            @for ($i = 0; $i < 4; $i++)
                                <div class="flex items-center justify-between gap-4 py-2 border-b border-slate-100 last:border-b-0">
                                    <div class="space-y-1.5 flex-1">
                                        <div class="h-4 w-16 rounded bg-slate-200"></div>
                                        <div class="h-3.5 w-4/5 rounded bg-slate-100"></div>
                                    </div>
                                    <div class="h-5 w-12 rounded bg-slate-200"></div>
                                </div>
                            @endfor
                        </div>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-6 space-y-4 shadow-sm">
                        <div class="flex items-center justify-between">
                            <div class="h-5 w-36 rounded bg-slate-200"></div>
                            <div class="h-5 w-20 rounded bg-slate-200"></div>
                        </div>
                        <div class="space-y-3 pt-2">
                            @for ($i = 0; $i < 5; $i++)
                                <div class="rounded-lg border border-slate-100 p-2.5 space-y-1.5">
                                    <div class="flex items-center justify-between">
                                        <div class="h-4 w-32 rounded bg-slate-200"></div>
                                        <div class="h-4 w-10 rounded bg-slate-200"></div>
                                    </div>
                                    <div class="h-3 w-3/4 rounded bg-slate-100"></div>
                                </div>
                            @endfor
                        </div>
                    </div>
                </div>

                {{-- Konten Widget IKU PTN dan Kriteria Prioritas --}}
                <div x-show="!loadingWidget" class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    {{-- Widget 1: Daftar IKU PTN Aktif --}}
                    <x-ui.card title="IKU PTN {{ $tahunAnggaranAktif?->tahun ?? $tahun?->tahun }}" :description="'Daftar Indikator Kinerja Utama aktif ('.$daftarIkuItems->count().' IKU)'">
                        @if ($daftarIkuItems->isEmpty())
                            <div class="py-8 text-center">
                                <x-icon name="target" class="mx-auto h-8 w-8 text-slate-300" />
                                <p class="mt-2 text-sm text-slate-500">Belum ada IKU untuk tahun ini.</p>
                                <p class="text-xs text-slate-400">Data IKU PTN aktif akan muncul setelah dikonfigurasi.</p>
                            </div>
                        @else
                            <ul class="divide-y divide-slate-100">
                                @foreach ($daftarIkuItems as $iku)
                                    <li class="py-3 first:pt-0 last:pb-0">
                                        <div class="flex items-start justify-between gap-3">
                                            <div class="min-w-0 flex-1 space-y-1">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="inline-flex items-center rounded bg-slate-100 px-2 py-0.5 font-mono text-xs font-bold text-slate-800">
                                                        {{ $iku->kode_iku }}
                                                    </span>
                                                    <h4 class="text-sm font-semibold text-slate-900">{{ $iku->nama_iku }}</h4>
                                                </div>
                                                @if ($iku->deskripsi)
                                                    <p class="text-xs text-slate-500">{{ $iku->deskripsi }}</p>
                                                @endif
                                                @if ($iku->target)
                                                    <p class="text-xs text-slate-600">
                                                        Target capaian: <strong class="text-slate-800">{{ $iku->target }}</strong>
                                                    </p>
                                                @endif
                                            </div>
                                            <div class="shrink-0">
                                                @if ($iku->sifat === 'Wajib')
                                                    <x-ui.badge color="amber">Wajib</x-ui.badge>
                                                @else
                                                    <x-ui.badge color="slate">Pilihan</x-ui.badge>
                                                @endif
                                            </div>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </x-ui.card>

                    {{-- Widget 2: Kriteria Prioritas Usulan --}}
                    <x-ui.card title="Kriteria prioritas" description="Pedoman bobot kriteria penilaian (K1–K5) dan kategori penetapan prioritas">
                        <div class="space-y-4">
                            {{-- Bobot Penilaian Kriteria Usulan K1-K5 --}}
                            <div class="space-y-2">
                                <div class="flex items-center justify-between">
                                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Bobot Penilaian Kriteria Usulan</p>
                                    <span class="text-xs font-medium text-slate-400">Bobot K1–K5 (100%)</span>
                                </div>
                                <div class="space-y-2">
                                    @foreach ($kriteriaPrioritasItems as $kriteria)
                                        <div class="rounded-lg border border-slate-100 bg-slate-50/70 p-2.5 transition hover:bg-slate-50">
                                            <div class="flex items-center justify-between gap-2">
                                                <div class="flex items-center gap-2 min-w-0">
                                                    <span class="inline-flex shrink-0 items-center rounded bg-slate-200 px-1.5 py-0.5 font-mono text-xs font-bold text-slate-800">
                                                        {{ data_get($kriteria, 'kode') }}
                                                    </span>
                                                    <span class="truncate text-xs font-medium text-slate-900">
                                                        {{ data_get($kriteria, 'label') }}
                                                    </span>
                                                </div>
                                                <span class="inline-flex shrink-0 items-center rounded-full bg-blue-50 px-2 py-0.5 text-xs font-semibold text-blue-700 tabular-nums">
                                                    {{ data_get($kriteria, 'bobot') }}%
                                                </span>
                                            </div>
                                            @if ($bantuan = data_get($kriteria, 'bantuan'))
                                                <p class="mt-1 pl-7 text-xs text-slate-500">{{ $bantuan }}</p>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            {{-- Tingkatan Kategori Prioritas Usulan --}}
                            <div class="border-t border-slate-100 pt-3">
                                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-2">Tingkatan Kategori Prioritas Usulan</p>
                                <dl class="space-y-2 text-xs">
                                    <div class="flex items-start gap-2.5">
                                        <dt class="shrink-0"><x-ui.badge color="red">Tinggi</x-ui.badge></dt>
                                        <dd class="text-slate-600">Skor terbobot &ge; 4.00. Mendukung IKU wajib secara langsung atau kebutuhan mendesak operasional.</dd>
                                    </div>
                                    <div class="flex items-start gap-2.5">
                                        <dt class="shrink-0"><x-ui.badge color="amber">Sedang</x-ui.badge></dt>
                                        <dd class="text-slate-600">Skor terbobot 3.00 &ndash; 3.99. Mendukung IKU pilihan atau peningkatan mutu layanan.</dd>
                                    </div>
                                    <div class="flex items-start gap-2.5">
                                        <dt class="shrink-0"><x-ui.badge color="slate">Rendah</x-ui.badge></dt>
                                        <dd class="text-slate-600">Skor terbobot &lt; 3.00. Bermanfaat tetapi dapat ditunda ke tahun berikutnya.</dd>
                                    </div>
                                </dl>
                                <p class="mt-3 text-xs text-slate-400">Prioritas ditetapkan oleh Perencanaan saat verifikasi.</p>
                            </div>
                        </div>
                    </x-ui.card>
                </div>
            </section>
                </div>
            </div>

        @elseif ($isDirektur)
            {{-- ===================== DASHBOARD EKSEKUTIF DIREKTUR (US-32) ===================== --}}
            @php
                // Fallback defensif untuk properti unit kerja dan pagu yang null
                $dirUnit = $unitKerjaAkun ?? ((isset($unit) && $unit instanceof \App\Models\Unit) ? $unit : null) ?? $user?->unit ?? null;
                $dirNamaUnit = $namaUnit ?? $dirUnit?->nama_unit ?? 'Direktorat / Pimpinan Institusi';
                $dirKodeUnit = $kodeUnit ?? $dirUnit?->unit_id ?? 'DIR';
                $paguData = $paguData ?? null;
                $dirPaguData = $paguData;
                $dirPaguNominal = is_object($dirPaguData)
                    ? ($dirPaguData->nominal ?? null)
                    : (is_array($dirPaguData) ? ($dirPaguData['nominal'] ?? null) : null);
                if ($dirPaguNominal === null && isset($nominalPagu) && $nominalPagu !== null && is_numeric($nominalPagu) && $nominalPagu > 0) {
                    $dirPaguNominal = (float) $nominalPagu;
                }
                $dirPaguInstitusi = (float) ($paguInstitusi ?? $totalPaguInstitusi ?? $totalPagu ?? (isset($tahun) && $tahun?->pagu ? $tahun->pagu : 0.0));
                $dirPaguFormatted = $paguFormatted ?? $pagu_formatted ?? ($dirPaguNominal !== null
                    ? Format::rupiah((float) $dirPaguNominal)
                    : ($dirPaguInstitusi > 0 ? Format::rupiah($dirPaguInstitusi) : 'Tidak terikat pagu unit'));

                $dirTotalUsulan = max(0, (int) ($totalUsulan ?? $total_usulan ?? ($total['jumlah'] ?? 0)));
                $dirTotalAnggaran = max(0.0, (float) ($totalAnggaran ?? $total_anggaran ?? ($total['nilai'] ?? 0.0)));
                $dirTotalAnggaranFmt = $totalAnggaranFormatted ?? $total_anggaran_formatted ?? $formattedNominal ?? Format::rupiah($dirTotalAnggaran);

                $dirCounts = (isset($statusCounts) && is_iterable($statusCounts)) ? (array) $statusCounts : [];
                $dirMenungguPengesahanJml = max(0, (int) ($dirCounts['menunggu_pengesahan'] ?? $dirCounts['di_direktur'] ?? 0));
                $dirTelahDiverifikasiJml = max(0, (int) ($dirCounts['telah_diverifikasi'] ?? 0));
                $dirDisahkanJml = max(0, (int) ($dirCounts['disahkan'] ?? 0));
                $dirDitolakJml = max(0, (int) ($dirCounts['ditolak'] ?? 0));
                $dirDiajukanJml = max(0, (int) ($dirCounts['diajukan'] ?? 0));
                $dirDiWadirJml = max(0, (int) ($dirCounts['di_wadir'] ?? 0));
                $dirDiSpiJml = max(0, (int) ($dirCounts['di_spi'] ?? 0));
                $dirPerluPerbaikanJml = max(0, (int) ($dirCounts['perlu_perbaikan'] ?? 0));

                // Nominal per status dengan fallback defensif dari rincianStatus/rekapStatus/perStatus
                $dirRincian = (isset($rincianStatus) && is_iterable($rincianStatus))
                    ? (array) $rincianStatus
                    : ((isset($rekapStatus) && is_iterable($rekapStatus))
                        ? (array) $rekapStatus
                        : ((isset($breakdownStatus) && is_iterable($breakdownStatus)) ? (array) $breakdownStatus : []));
                $dirDiajukanNom = max(0.0, (float) (data_get($dirRincian, 'diajukan.nilai') ?? data_get($dirRincian, 'diajukan.nominal') ?? data_get($perStatus, 'diajukan.nilai', 0.0)));
                $dirDiWadirNom = max(0.0, (float) (data_get($dirRincian, 'di_wadir.nilai') ?? data_get($dirRincian, 'di_wadir.nominal') ?? data_get($perStatus, 'di_wadir.nilai', 0.0)));
                $dirDiSpiNom = max(0.0, (float) (data_get($dirRincian, 'di_spi.nilai') ?? data_get($dirRincian, 'di_spi.nominal') ?? data_get($perStatus, 'di_spi.nilai', 0.0)));
                $dirDiDirekturNom = max(0.0, (float) (data_get($dirRincian, 'di_direktur.nilai') ?? data_get($dirRincian, 'di_direktur.nominal') ?? data_get($perStatus, 'di_direktur.nilai', 0.0)));
                $dirDisahkanNom = max(0.0, (float) (data_get($dirRincian, 'disahkan.nilai') ?? data_get($dirRincian, 'disahkan.nominal') ?? data_get($perStatus, 'disahkan.nilai', 0.0)));
                $dirPerluPerbaikanNom = max(0.0, (float) (data_get($dirRincian, 'perlu_perbaikan.nilai') ?? data_get($dirRincian, 'perlu_perbaikan.nominal') ?? data_get($perStatus, 'perlu_perbaikan.nilai', 0.0)));
                $dirDitolakNom = max(0.0, (float) (data_get($dirRincian, 'ditolak.nilai') ?? data_get($dirRincian, 'ditolak.nominal') ?? data_get($perStatus, 'ditolak.nilai', 0.0)));

                // Rincian agregasi status untuk visualisasi
                $dirStatusItems = [
                    'diajukan' => [
                        'label' => 'Diajukan',
                        'badge' => 'blue',
                        'bar' => 'bg-blue-500',
                        'border' => 'border-blue-200',
                        'bg' => 'bg-blue-50/60',
                        'text' => 'text-blue-700',
                        'keterangan' => 'Menunggu telaah Perencanaan',
                        'jumlah' => $dirDiajukanJml,
                        'persen' => $dirTotalUsulan > 0 ? round(($dirDiajukanJml / $dirTotalUsulan) * 100, 1) : 0,
                        'nominal' => $dirDiajukanNom,
                        'formatted' => Format::rupiah($dirDiajukanNom),
                    ],
                    'di_wadir' => [
                        'label' => 'Telaah Wadir',
                        'badge' => 'amber',
                        'bar' => 'bg-amber-500',
                        'border' => 'border-amber-200',
                        'bg' => 'bg-amber-50/60',
                        'text' => 'text-amber-700',
                        'keterangan' => 'Dalam proses Wadir Bidang',
                        'jumlah' => $dirDiWadirJml,
                        'persen' => $dirTotalUsulan > 0 ? round(($dirDiWadirJml / $dirTotalUsulan) * 100, 1) : 0,
                        'nominal' => $dirDiWadirNom,
                        'formatted' => Format::rupiah($dirDiWadirNom),
                    ],
                    'di_spi' => [
                        'label' => 'Telaah SPI',
                        'badge' => 'purple',
                        'bar' => 'bg-purple-500',
                        'border' => 'border-purple-200',
                        'bg' => 'bg-purple-50/60',
                        'text' => 'text-purple-700',
                        'keterangan' => 'Dalam telaah kepatuhan SPI',
                        'jumlah' => $dirDiSpiJml,
                        'persen' => $dirTotalUsulan > 0 ? round(($dirDiSpiJml / $dirTotalUsulan) * 100, 1) : 0,
                        'nominal' => $dirDiSpiNom,
                        'formatted' => Format::rupiah($dirDiSpiNom),
                    ],
                    'di_direktur' => [
                        'label' => 'Menunggu Pengesahan',
                        'badge' => 'amber',
                        'bar' => 'bg-sky-500',
                        'border' => 'border-sky-200',
                        'bg' => 'bg-sky-50/60',
                        'text' => 'text-sky-800',
                        'keterangan' => 'Menunggu keputusan Direktur',
                        'jumlah' => $dirMenungguPengesahanJml,
                        'persen' => $dirTotalUsulan > 0 ? round(($dirMenungguPengesahanJml / $dirTotalUsulan) * 100, 1) : 0,
                        'nominal' => $dirDiDirekturNom,
                        'formatted' => Format::rupiah($dirDiDirekturNom),
                    ],
                    'disahkan' => [
                        'label' => 'Disahkan',
                        'badge' => 'green',
                        'bar' => 'bg-emerald-500',
                        'border' => 'border-emerald-200',
                        'bg' => 'bg-emerald-50/60',
                        'text' => 'text-emerald-700',
                        'keterangan' => 'Telah resmi disahkan Direktur',
                        'jumlah' => $dirDisahkanJml,
                        'persen' => $dirTotalUsulan > 0 ? round(($dirDisahkanJml / $dirTotalUsulan) * 100, 1) : 0,
                        'nominal' => $dirDisahkanNom,
                        'formatted' => Format::rupiah($dirDisahkanNom),
                    ],
                    'perlu_perbaikan' => [
                        'label' => 'Perlu Perbaikan',
                        'badge' => 'slate',
                        'bar' => 'bg-rose-400',
                        'border' => 'border-rose-200',
                        'bg' => 'bg-rose-50/60',
                        'text' => 'text-rose-700',
                        'keterangan' => 'Dikembalikan ke unit pengusul',
                        'jumlah' => $dirPerluPerbaikanJml,
                        'persen' => $dirTotalUsulan > 0 ? round(($dirPerluPerbaikanJml / $dirTotalUsulan) * 100, 1) : 0,
                        'nominal' => $dirPerluPerbaikanNom,
                        'formatted' => Format::rupiah($dirPerluPerbaikanNom),
                    ],
                    'ditolak' => [
                        'label' => 'Ditolak',
                        'badge' => 'red',
                        'bar' => 'bg-red-500',
                        'border' => 'border-red-200',
                        'bg' => 'bg-red-50/60',
                        'text' => 'text-red-700',
                        'keterangan' => 'Usulan ditolak institusi',
                        'jumlah' => $dirDitolakJml,
                        'persen' => $dirTotalUsulan > 0 ? round(($dirDitolakJml / $dirTotalUsulan) * 100, 1) : 0,
                        'nominal' => $dirDitolakNom,
                        'formatted' => Format::rupiah($dirDitolakNom),
                    ],
                ];

                // Data agregasi prioritas dengan penanganan null yang defensif (fallback collect())
                $distribusiPrioritas = (isset($distribusiPrioritas) && is_iterable($distribusiPrioritas))
                    ? collect($distribusiPrioritas)
                    : ((isset($agregasiPrioritas) && is_iterable($agregasiPrioritas))
                        ? collect($agregasiPrioritas)
                        : ((isset($perPrioritas) && is_iterable($perPrioritas))
                            ? collect($perPrioritas)
                            : ((isset($rekapPrioritas) && is_iterable($rekapPrioritas))
                                ? collect($rekapPrioritas)
                                : ((isset($prioritas) && is_iterable($prioritas))
                                    ? collect($prioritas)
                                    : collect()))));
                $dirPrioritasData = $distribusiPrioritas;

                $dirPrioTinggi = $dirPrioritasData['Tinggi'] ?? $dirPrioritasData['tinggi'] ?? null;
                $dirPrioSedang = $dirPrioritasData['Sedang'] ?? $dirPrioritasData['sedang'] ?? null;
                $dirPrioRendah = $dirPrioritasData['Rendah'] ?? $dirPrioritasData['rendah'] ?? null;
                $dirPrioBelum  = $dirPrioritasData['Belum'] ?? $dirPrioritasData['belum'] ?? null;

                $dirPrioTinggiJml = (int) data_get($dirPrioTinggi, 'jumlah', 0);
                $dirPrioTinggiNom = (float) (data_get($dirPrioTinggi, 'nominal') ?? data_get($dirPrioTinggi, 'nilai') ?? data_get($dirPrioTinggi, 'total_anggaran') ?? 0.0);
                $dirPrioTinggiFmt = data_get($dirPrioTinggi, 'formatted_nominal') ?? data_get($dirPrioTinggi, 'nominal_formatted') ?? data_get($dirPrioTinggi, 'formatted') ?? Format::rupiah($dirPrioTinggiNom);

                $dirPrioSedangJml = (int) data_get($dirPrioSedang, 'jumlah', 0);
                $dirPrioSedangNom = (float) (data_get($dirPrioSedang, 'nominal') ?? data_get($dirPrioSedang, 'nilai') ?? data_get($dirPrioSedang, 'total_anggaran') ?? 0.0);
                $dirPrioSedangFmt = data_get($dirPrioSedang, 'formatted_nominal') ?? data_get($dirPrioSedang, 'nominal_formatted') ?? data_get($dirPrioSedang, 'formatted') ?? Format::rupiah($dirPrioSedangNom);

                $dirPrioRendahJml = (int) data_get($dirPrioRendah, 'jumlah', 0);
                $dirPrioRendahNom = (float) (data_get($dirPrioRendah, 'nominal') ?? data_get($dirPrioRendah, 'nilai') ?? data_get($dirPrioRendah, 'total_anggaran') ?? 0.0);
                $dirPrioRendahFmt = data_get($dirPrioRendah, 'formatted_nominal') ?? data_get($dirPrioRendah, 'nominal_formatted') ?? data_get($dirPrioRendah, 'formatted') ?? Format::rupiah($dirPrioRendahNom);

                $dirPrioBelumJml = (int) data_get($dirPrioBelum, 'jumlah', 0);
                $dirPrioBelumNom = (float) (data_get($dirPrioBelum, 'nominal') ?? data_get($dirPrioBelum, 'nilai') ?? data_get($dirPrioBelum, 'total_anggaran') ?? 0.0);
                $dirPrioBelumFmt = data_get($dirPrioBelum, 'formatted_nominal') ?? data_get($dirPrioBelum, 'nominal_formatted') ?? data_get($dirPrioBelum, 'formatted') ?? Format::rupiah($dirPrioBelumNom);

                $totPrioJmlDir = $dirPrioTinggiJml + $dirPrioSedangJml + $dirPrioRendahJml + $dirPrioBelumJml;
                $totPrioNomDir = $dirPrioTinggiNom + $dirPrioSedangNom + $dirPrioRendahNom + $dirPrioBelumNom;

                $pctDirTinggi = $totPrioJmlDir > 0 ? round(($dirPrioTinggiJml / $totPrioJmlDir) * 100, 1) : 0;
                $pctDirSedang = $totPrioJmlDir > 0 ? round(($dirPrioSedangJml / $totPrioJmlDir) * 100, 1) : 0;
                $pctDirRendah = $totPrioJmlDir > 0 ? round(($dirPrioRendahJml / $totPrioJmlDir) * 100, 1) : 0;
                $pctDirBelum  = $totPrioJmlDir > 0 ? round(($dirPrioBelumJml / $totPrioJmlDir) * 100, 1) : 0;

                $dirBarisPrioritas = [
                    [
                        'prioritas' => 'Tinggi',
                        'badge' => 'red',
                        'barColor' => 'bg-red-500',
                        'bg' => 'bg-red-50/70',
                        'border' => 'border-red-200',
                        'textBadge' => 'text-red-700',
                        'keterangan' => 'Skor terbobot ≥ 4.00 · Kebutuhan mendesak / IKU wajib',
                        'jumlah' => $dirPrioTinggiJml,
                        'persen' => $pctDirTinggi,
                        'nominal' => $dirPrioTinggiNom,
                        'formatted' => $dirPrioTinggiFmt,
                    ],
                    [
                        'prioritas' => 'Sedang',
                        'badge' => 'amber',
                        'barColor' => 'bg-amber-500',
                        'bg' => 'bg-amber-50/70',
                        'border' => 'border-amber-200',
                        'textBadge' => 'text-amber-700',
                        'keterangan' => 'Skor terbobot 3.00 – 3.99 · Peningkatan mutu layanan',
                        'jumlah' => $dirPrioSedangJml,
                        'persen' => $pctDirSedang,
                        'nominal' => $dirPrioSedangNom,
                        'formatted' => $dirPrioSedangFmt,
                    ],
                    [
                        'prioritas' => 'Rendah',
                        'badge' => 'slate',
                        'barColor' => 'bg-slate-400',
                        'bg' => 'bg-slate-50/80',
                        'border' => 'border-slate-200',
                        'textBadge' => 'text-slate-700',
                        'keterangan' => 'Skor terbobot < 3.00 · Dapat ditunda ke tahun berikutnya',
                        'jumlah' => $dirPrioRendahJml,
                        'persen' => $pctDirRendah,
                        'nominal' => $dirPrioRendahNom,
                        'formatted' => $dirPrioRendahFmt,
                    ],
                ];

                if ($dirPrioBelumJml > 0) {
                    $dirBarisPrioritas[] = [
                        'prioritas' => 'Belum dinilai',
                        'badge' => 'slate',
                        'barColor' => 'bg-slate-300',
                        'bg' => 'bg-slate-50/50',
                        'border' => 'border-slate-200',
                        'textBadge' => 'text-slate-500',
                        'keterangan' => 'Belum diverifikasi skor prioritas',
                        'jumlah' => $dirPrioBelumJml,
                        'persen' => $pctDirBelum,
                        'nominal' => $dirPrioBelumNom,
                        'formatted' => $dirPrioBelumFmt,
                    ];
                }

                // Data rekap unit kerja dengan koleksi defensif (fallback collect())
                $rekapUnit = (isset($rekapUnit) && is_iterable($rekapUnit))
                    ? collect($rekapUnit)
                    : ((isset($rekapitulasiUnit) && is_iterable($rekapitulasiUnit))
                        ? collect($rekapitulasiUnit)
                        : ((isset($rekapUnitKerja) && is_iterable($rekapUnitKerja))
                            ? collect($rekapUnitKerja)
                            : ((isset($perUnit) && is_iterable($perUnit))
                                ? collect($perUnit)
                                : collect())));
                $itemsRekapDir = $rekapUnit;
                $hasRekapDataDir = $itemsRekapDir->isNotEmpty();
                $totRekapUsulanDir = $hasRekapDataDir ? $itemsRekapDir->sum(fn ($u) => (int) (data_get($u, 'total_usulan') ?? data_get($u, 'jumlah', 0))) : 0;
                $totRekapDiprosesDir = $hasRekapDataDir ? $itemsRekapDir->sum(fn ($u) => (int) data_get($u, 'diproses', 0)) : 0;
                $totRekapDisahkanDir = $hasRekapDataDir ? $itemsRekapDir->sum(fn ($u) => (int) data_get($u, 'disahkan', 0)) : 0;
                $totRekapNilaiDir = $hasRekapDataDir ? $itemsRekapDir->sum(fn ($u) => (float) (data_get($u, 'total_anggaran') ?? data_get($u, 'nilai', 0.0))) : 0.0;
                $totRekapPaguDir = $hasRekapDataDir ? $itemsRekapDir->sum(fn ($u) => (float) (data_get($u, 'pagu') ?? data_get($u, 'pagu_unit', 0.0))) : 0.0;
                $adaPaguDir = $hasRekapDataDir && $totRekapPaguDir > 0;

                // Data usulan menunggu pengesahan Direktur, terverifikasi, dan seluruh usulan institusi
                $listMenungguDir = (isset($daftarUsulanMenunggu) && is_iterable($daftarUsulanMenunggu))
                    ? collect($daftarUsulanMenunggu)
                    : ((isset($usulanMenungguPengesahan) && is_iterable($usulanMenungguPengesahan))
                        ? collect($usulanMenungguPengesahan)
                        : ((isset($menungguPengesahan) && is_iterable($menungguPengesahan))
                            ? collect($menungguPengesahan)
                            : ((isset($menunggu) && is_iterable($menunggu)) ? collect($menunggu) : collect())));

                $listTerverifikasiDir = (isset($daftarUsulanDiverifikasi) && is_iterable($daftarUsulanDiverifikasi))
                    ? collect($daftarUsulanDiverifikasi)
                    : ((isset($usulanTelahDiverifikasi) && is_iterable($usulanTelahDiverifikasi))
                        ? collect($usulanTelahDiverifikasi)
                        : ((isset($telahDiverifikasi) && is_iterable($telahDiverifikasi))
                            ? collect($telahDiverifikasi)
                            : collect()));

                $listSeluruhUsulanDir = (isset($daftarUsulan) && is_iterable($daftarUsulan))
                    ? collect($daftarUsulan)
                    : ((isset($usulanInstitusi) && is_iterable($usulanInstitusi))
                        ? collect($usulanInstitusi)
                        : ((isset($seluruhUsulan) && is_iterable($seluruhUsulan))
                            ? collect($seluruhUsulan)
                            : collect()));

                $tren = (isset($tren) && is_iterable($tren)) ? collect($tren) : collect();
            @endphp

            <div x-data="{
                loading: false,
                hasError: false,
                errorMessage: '',
                triggerError(msg) {
                    this.hasError = true;
                    this.errorMessage = msg || 'Terjadi kesalahan sistem saat memproses data dashboard eksekutif.';
                },
                retry() {
                    this.loading = true;
                    this.hasError = false;
                    window.location.reload();
                }
            }" class="space-y-6" id="dashboard-direktur">

                {{-- 1. Loading Skeleton State --}}
                <div x-show="loading" x-cloak class="animate-pulse space-y-6" id="dashboard-direktur-skeleton" role="status" aria-label="Memuat data dashboard eksekutif Direktur...">
                    {{-- Skeleton Header & Filter Tahun --}}
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <div class="space-y-2">
                            <div class="h-4 w-32 rounded bg-slate-200"></div>
                            <div class="h-8 w-64 rounded bg-slate-200"></div>
                            <div class="h-4 w-48 rounded bg-slate-100"></div>
                        </div>
                        <div class="flex items-center gap-2">
                            <div class="h-4 w-24 rounded bg-slate-200"></div>
                            <div class="h-9 w-28 rounded-lg bg-slate-200"></div>
                        </div>
                    </div>

                    {{-- Skeleton Kartu Metrik KPI Eksekutif --}}
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                        @for ($i = 0; $i < 6; $i++)
                            <div class="rounded-xl border border-slate-200 bg-white p-4 space-y-3 shadow-sm">
                                <div class="flex items-center justify-between">
                                    <div class="h-3 w-20 rounded bg-slate-200"></div>
                                    <div class="h-2 w-2 rounded-full bg-slate-200"></div>
                                </div>
                                <div class="h-7 w-20 rounded bg-slate-200"></div>
                                <div class="h-3 w-28 rounded bg-slate-100"></div>
                                <div class="border-t border-slate-100 pt-2 flex items-center justify-between">
                                    <div class="h-3 w-16 rounded bg-slate-100"></div>
                                    <div class="h-3 w-3 rounded bg-slate-200"></div>
                                </div>
                            </div>
                        @endfor
                    </div>

                    {{-- Skeleton Grid Analisis Status & Prioritas --}}
                    <div class="grid gap-6 lg:grid-cols-3">
                        <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-4 shadow-sm lg:col-span-2">
                            <div class="h-5 w-48 rounded bg-slate-200"></div>
                            <div class="h-3.5 w-full rounded-full bg-slate-100"></div>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                @for ($i = 0; $i < 3; $i++)
                                    <div class="h-20 rounded-lg bg-slate-50 border border-slate-100"></div>
                                @endfor
                            </div>
                        </div>

                        <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-4 shadow-sm">
                            <div class="h-5 w-44 rounded bg-slate-200"></div>
                            <div class="h-3.5 w-full rounded-full bg-slate-100"></div>
                            <div class="space-y-2.5 pt-2">
                                @for ($i = 0; $i < 3; $i++)
                                    <div class="h-16 rounded-lg bg-slate-50 border border-slate-100"></div>
                                @endfor
                            </div>
                        </div>
                    </div>

                    {{-- Skeleton Tabel Rekapitulasi Unit Kerja --}}
                    <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-4 shadow-sm">
                        <div class="h-5 w-48 rounded bg-slate-200"></div>
                        <div class="h-32 rounded-lg bg-slate-50"></div>
                    </div>

                    {{-- Skeleton Tabel Usulan Menunggu Pengesahan --}}
                    <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-4 shadow-sm">
                        <div class="h-5 w-56 rounded bg-slate-200"></div>
                        <div class="h-36 rounded-lg bg-slate-50"></div>
                    </div>

                    {{-- Skeleton Tabel Usulan Telah Diverifikasi --}}
                    <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-4 shadow-sm">
                        <div class="h-5 w-52 rounded bg-slate-200"></div>
                        <div class="h-36 rounded-lg bg-slate-50"></div>
                    </div>
                </div>

                {{-- 2. Error State dengan Tombol Retry --}}
                <div x-show="hasError" x-cloak class="rounded-xl border border-red-200 bg-red-50 p-6 text-center shadow-sm" id="dashboard-direktur-error-state" role="alert">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-red-100 text-red-600 mb-3">
                        <x-icon name="alert" class="h-6 w-6" />
                    </div>
                    <h3 class="text-base font-semibold text-red-900">Gagal Memuat Data Dashboard Eksekutif</h3>
                    <p class="mx-auto mt-1 max-w-md text-sm text-red-700" x-text="errorMessage || 'Terjadi kendala saat memproses kalkulasi dan agregasi data usulan anggaran. Silakan coba kembali.'">
                        Terjadi kendala saat memproses kalkulasi dan agregasi data usulan anggaran. Silakan coba kembali.
                    </p>
                    <div class="mt-5 flex flex-wrap items-center justify-center gap-3">
                        <x-ui.button type="button" @click="retry()" variant="primary">
                            Coba Lagi (Retry)
                        </x-ui.button>
                        <a href="{{ route('dashboard') }}" class="inline-flex items-center justify-center rounded-md border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 transition-colors">
                            Muat Ulang Halaman
                        </a>
                    </div>
                </div>

                {{-- 3. Konten Utama Dashboard Eksekutif Direktur --}}
                <div x-show="!loading && !hasError" class="space-y-6">

                    {{-- Header Sapaan Eksekutif & Filter Tahun Anggaran --}}
                    <section class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between" aria-label="Sapaan Eksekutif dan Filter Tahun">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="inline-flex items-center gap-1 rounded-md bg-blue-100 px-2 py-0.5 text-xs font-semibold text-blue-800">
                                    <x-icon name="chart" class="h-3 w-3" />
                                    Ringkasan Eksekutif Institusi
                                </span>
                            </div>
                            <h2 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                                Selamat Datang, {{ $user?->name ?? 'Direktur' }}
                            </h2>
                            <p class="mt-0.5 text-sm text-slate-600">
                                Pimpinan Institusi (Direktur) · Ringkasan komprehensif seluruh usulan kegiatan dan alokasi anggaran tahun {{ $tahun?->tahun ?? $tahunAnggaranAktif?->tahun ?? 'berjalan' }}.
                            </p>
                            <div class="mt-2.5 flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center gap-1.5 rounded-md bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">
                                    <x-icon name="building" class="h-3.5 w-3.5 text-slate-500" />
                                    Unit: {{ $dirNamaUnit }} ({{ $dirKodeUnit }})
                                </span>
                                <span class="inline-flex items-center gap-1.5 rounded-md bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">
                                    <x-icon name="wallet" class="h-3.5 w-3.5 text-emerald-500" />
                                    Pagu Unit: {{ $dirPaguNominal !== null ? Format::rupiah((float) $dirPaguNominal) : 'Tidak terikat pagu unit' }}
                                </span>
                                <span class="inline-flex items-center gap-1.5 rounded-md bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-700">
                                    <x-icon name="chart" class="h-3.5 w-3.5 text-sky-500" />
                                    Pagu Institusi: {{ $dirPaguInstitusi > 0 ? Format::rupiah($dirPaguInstitusi) : ($tahun?->pagu ? Format::rupiah((float) $tahun->pagu) : 'Belum ditetapkan') }}
                                </span>
                            </div>
                        </div>

                        {{-- Form Filter Pilihan Tahun Anggaran --}}
                        <form method="GET" class="flex items-center gap-2" @submit="loading = true">
                            <label for="tahun-direktur" class="text-sm font-medium text-slate-600">Tahun Anggaran:</label>
                            <x-ui.select name="tahun" id="tahun-direktur" :options="$tahunOptions ?? []" :value="$tahun?->id ?? null" class="w-32 text-sm" onchange="loading = true; this.form.submit()" />
                            <noscript><x-ui.button type="submit" variant="secondary" size="sm">Tampilkan</x-ui.button></noscript>
                        </form>
                    </section>

                    @if (isset($tahun, $tahunAktif) && $tahun && $tahunAktif && $tahun->id !== $tahunAktif->id)
                        <div class="flex flex-col gap-2 rounded-lg border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-800 sm:flex-row sm:items-center sm:justify-between">
                            <span>
                                Menampilkan data usulan anggaran tahun <strong>{{ $tahun->tahun }}</strong>. Tahun anggaran aktif saat ini: <strong>{{ $tahunAktif->tahun }}</strong>.
                            </span>
                            <a href="{{ route('dashboard') }}" class="font-semibold text-amber-900 underline hover:text-amber-700 shrink-0">
                                Kembali ke tahun aktif &rarr;
                            </a>
                        </div>
                    @endif

                    {{-- Kartu Ringkasan KPI Eksekutif (Total Usulan, Akumulasi Anggaran, Status Verifikasi) --}}
                    <section aria-label="Kartu Ringkasan KPI Eksekutif Direktur" class="grid grid-cols-2 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                        {{-- 1. Total Seluruh Usulan --}}
                        <div class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-blue-400 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-blue-600">
                            <div>
                                <div class="flex items-center justify-between">
                                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Total Usulan</p>
                                    <span class="h-2 w-2 rounded-full bg-blue-600"></span>
                                </div>
                                <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                    {{ number_format($dirTotalUsulan, 0, ',', '.') }}
                                </p>
                                <p class="mt-1 text-xs text-slate-500">Seluruh unit kerja</p>
                            </div>
                            <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs font-semibold text-slate-700 tabular-nums">
                                <span class="truncate" title="{{ $dirTotalAnggaranFmt }}">{{ $dirTotalAnggaranFmt }}</span>
                                <span class="text-[11px] font-normal text-slate-400">Total</span>
                            </div>
                        </div>

                        {{-- 2. Akumulasi Total Anggaran --}}
                        <div class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-violet-400 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-violet-600">
                            <div>
                                <div class="flex items-center justify-between">
                                    <p class="text-xs font-semibold uppercase tracking-wider text-violet-700">Total Anggaran</p>
                                    <span class="h-2 w-2 rounded-full bg-violet-600"></span>
                                </div>
                                <p class="mt-2 text-lg sm:text-xl font-bold tracking-tight text-slate-900 tabular-nums truncate" title="{{ $dirTotalAnggaranFmt }}">
                                    {{ $dirTotalAnggaranFmt }}
                                </p>
                                <p class="mt-1 text-xs text-slate-500">Akumulasi usulan RAB</p>
                            </div>
                            <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs text-slate-500">
                                <span>Format nominal</span>
                                <span class="font-semibold text-violet-700 tabular-nums">{{ number_format($dirTotalUsulan, 0, ',', '.') }} usulan</span>
                            </div>
                        </div>

                        {{-- 3. Menunggu Pengesahan Direktur --}}
                        <a href="{{ route('verifikasi.index') }}" class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-amber-400 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-amber-500">
                            <div>
                                <div class="flex items-center justify-between">
                                    <p class="text-xs font-semibold uppercase tracking-wider text-amber-700">Menunggu Pengesahan</p>
                                    <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                                </div>
                                <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                    {{ number_format($dirMenungguPengesahanJml, 0, ',', '.') }}
                                </p>
                                <p class="mt-1 text-xs text-slate-500">Menunggu keputusan Direktur</p>
                            </div>
                            <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs font-semibold text-amber-800 tabular-nums">
                                <span class="truncate" title="{{ Format::rupiah($dirDiDirekturNom) }}">
                                    {{ Format::rupiah($dirDiDirekturNom) }}
                                </span>
                                <span class="font-medium text-amber-600 group-hover:translate-x-0.5 transition-transform">&rarr;</span>
                            </div>
                        </a>

                        {{-- 4. Telah Melalui Verifikasi --}}
                        <div class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-sky-400 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-sky-500">
                            <div>
                                <div class="flex items-center justify-between">
                                    <p class="text-xs font-semibold uppercase tracking-wider text-sky-700">Telah Diverifikasi</p>
                                    <span class="h-2 w-2 rounded-full bg-sky-500"></span>
                                </div>
                                <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                    {{ number_format($dirTelahDiverifikasiJml, 0, ',', '.') }}
                                </p>
                                <p class="mt-1 text-xs text-slate-500">Lolos telaah Wadir & SPI</p>
                            </div>
                            <div class="mt-3 border-t border-slate-100 pt-2 text-xs text-slate-400">
                                <span>Multi-tahap verifikasi</span>
                            </div>
                        </div>

                        {{-- 5. Disahkan --}}
                        <div class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-emerald-400 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-emerald-500">
                            <div>
                                <div class="flex items-center justify-between">
                                    <p class="text-xs font-semibold uppercase tracking-wider text-emerald-700">Disahkan</p>
                                    <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                                </div>
                                <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                    {{ number_format($dirDisahkanJml, 0, ',', '.') }}
                                </p>
                                <p class="mt-1 text-xs text-slate-500">Resmi disahkan</p>
                            </div>
                            <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs font-semibold text-emerald-800 tabular-nums">
                                <span class="truncate" title="{{ Format::rupiah($dirDisahkanNom) }}">
                                    {{ Format::rupiah($dirDisahkanNom) }}
                                </span>
                                <span class="text-[11px] font-normal text-emerald-600">Disetujui</span>
                            </div>
                        </div>

                        {{-- 6. Ditolak --}}
                        <div class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-red-400 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-red-500">
                            <div>
                                <div class="flex items-center justify-between">
                                    <p class="text-xs font-semibold uppercase tracking-wider text-red-700">Ditolak</p>
                                    <span class="h-2 w-2 rounded-full bg-red-500"></span>
                                </div>
                                <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                    {{ number_format($dirDitolakJml, 0, ',', '.') }}
                                </p>
                                <p class="mt-1 text-xs text-slate-500">Tidak disetujui</p>
                            </div>
                            <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs font-semibold text-red-800 tabular-nums">
                                <span class="truncate" title="{{ Format::rupiah($dirDitolakNom) }}">
                                    {{ Format::rupiah($dirDitolakNom) }}
                                </span>
                                <span class="text-[11px] font-normal text-rose-600">Ditolak</span>
                            </div>
                        </div>
                    </section>

                    {{-- Empty State Informatif (jika total usulan bernilai 0 pada filter tahun yang dipilih) --}}
                    @if ($dirTotalUsulan === 0)
                        <div class="rounded-xl border-2 border-dashed border-slate-200 bg-white p-8 text-center sm:p-12 shadow-sm" id="dashboard-direktur-empty-state" role="status" aria-label="Tidak ada usulan eksekutif pada tahun yang dipilih">
                            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-blue-50 text-blue-600 mb-4">
                                <x-icon name="document" class="h-7 w-7" />
                            </div>
                            <h3 class="text-base font-semibold text-slate-900">
                                Belum Ada Usulan Anggaran pada Tahun Anggaran {{ $tahun?->tahun ?? $tahunAnggaranAktif?->tahun ?? 'Berjalan' }}
                            </h3>
                            <p class="mx-auto mt-2 max-w-lg text-sm text-slate-500">
                                Tidak ditemukan usulan kegiatan dan anggaran yang diajukan oleh unit kerja institusi pada tahun anggaran {{ $tahun?->tahun ?? $tahunAnggaranAktif?->tahun ?? 'berjalan' }}. Seluruh metrik KPI eksekutif, rincian agregasi status usulan, dan sebaran prioritas akan terisi otomatis setelah usulan diajukan dan diproses.
                            </p>
                            <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
                                @if (isset($tahun, $tahunAktif) && $tahun && $tahunAktif && $tahun->id !== $tahunAktif->id)
                                    <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1.5 rounded-md bg-blue-600 px-3.5 py-2 text-sm font-medium text-white hover:bg-blue-700 transition">
                                        <x-icon name="calendar" class="h-4 w-4" />
                                        Kembali ke Tahun Aktif ({{ $tahunAktif->tahun }})
                                    </a>
                                @endif
                                <a href="{{ route('usulan.index') }}" class="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 transition">
                                    Lihat Semua Usulan
                                </a>
                            </div>
                        </div>
                    @endif

                    {{-- Grid Analisis Status & Prioritas Usulan --}}
                    <div class="grid gap-6 lg:grid-cols-3">
                        {{-- 1. Kartu Rincian Agregasi Status Usulan --}}
                        <div class="min-w-0 lg:col-span-2">
                            <x-ui.card
                                id="rincian-agregasi-status-direktur"
                                title="Rincian Agregasi Status Usulan"
                                :description="number_format($dirTotalUsulan, 0, ',', '.').' total usulan · '.$dirTotalAnggaranFmt"
                            >
                                @if ($dirTotalUsulan === 0)
                                    <div class="py-8 text-center" id="empty-status-direktur">
                                        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400 mb-3">
                                            <x-icon name="chart" class="h-6 w-6" />
                                        </div>
                                        <h4 class="text-sm font-semibold text-slate-900">Belum Ada Usulan</h4>
                                        <p class="mx-auto mt-1 max-w-sm text-xs text-slate-500">
                                            Belum ada data usulan yang tercatat untuk tahun anggaran {{ $tahun?->tahun ?? $tahunAnggaranAktif?->tahun ?? 'berjalan' }}.
                                        </p>
                                    </div>
                                @else
                                    <div class="space-y-5">
                                        {{-- Stacked Bar Proporsi Distribusi Status Usulan --}}
                                        <div class="space-y-1.5">
                                            <div class="flex items-center justify-between text-xs text-slate-600">
                                                <span class="font-medium">Proporsi Distribusi Status Usulan</span>
                                                <span class="tabular-nums font-semibold text-slate-900">{{ number_format($dirTotalUsulan, 0, ',', '.') }} usulan</span>
                                            </div>
                                            <div class="flex h-3.5 w-full overflow-hidden rounded-full bg-slate-100 p-0.5 shadow-inner" role="img" aria-label="Visualisasi proporsi status usulan eksekutif">
                                                @php
                                                    $adaPersenStatus = collect($dirStatusItems)->contains(fn ($item) => ($item['persen'] ?? 0) > 0);
                                                @endphp
                                                @if ($adaPersenStatus)
                                                    @foreach ($dirStatusItems as $key => $item)
                                                        @if ($item['persen'] > 0)
                                                            <div class="h-full {{ $item['bar'] }} first:rounded-l-full last:rounded-r-full transition-all duration-300"
                                                                 style="width: {{ $item['persen'] }}%"
                                                                 title="{{ $item['label'] }}: {{ $item['persen'] }}% ({{ $item['jumlah'] }} usulan · {{ $item['formatted'] }})">
                                                            </div>
                                                        @endif
                                                    @endforeach
                                                @else
                                                    <div class="flex h-full w-full items-center justify-center text-[10px] text-slate-400">
                                                        Belum ada proporsi data status
                                                    </div>
                                                @endif
                                            </div>
                                        </div>

                                        {{-- Grid Rincian Status Usulan --}}
                                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                            @foreach ($dirStatusItems as $key => $item)
                                                <div class="rounded-lg border {{ $item['border'] }} {{ $item['bg'] }} p-3 transition hover:shadow-sm space-y-2">
                                                    <div class="flex items-center justify-between gap-2">
                                                        <x-ui.badge :color="$item['badge']">{{ $item['label'] }}</x-ui.badge>
                                                        <span class="text-xs font-semibold tabular-nums {{ $item['text'] }}">{{ $item['persen'] }}%</span>
                                                    </div>
                                                    <div>
                                                        <p class="text-xl font-bold text-slate-900 tabular-nums">
                                                             {{ number_format($item['jumlah'], 0, ',', '.') }}
                                                             <span class="text-xs font-normal text-slate-500">usulan</span>
                                                        </p>
                                                        <p class="mt-0.5 text-xs font-semibold text-slate-800 tabular-nums truncate" title="{{ $item['formatted'] }}">
                                                            {{ $item['formatted'] }}
                                                        </p>
                                                    </div>
                                                    <div class="flex items-center gap-2 pt-1 border-t border-slate-100">
                                                        <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-200/80">
                                                            <div class="h-full {{ $item['bar'] }} rounded-full" style="width: {{ $item['persen'] }}%"></div>
                                                        </div>
                                                        <span class="text-[11px] text-slate-500 truncate" title="{{ $item['keterangan'] }}">
                                                            {{ $item['keterangan'] }}
                                                        </span>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            </x-ui.card>
                        </div>

                        {{-- 2. Kartu Rincian Agregasi Tingkat Prioritas --}}
                        <div class="min-w-0">
                            <x-ui.card
                                id="rincian-agregasi-prioritas-direktur"
                                title="Rincian Agregasi Tingkat Prioritas"
                                description="Agregasi jumlah usulan dan total nilai anggaran per tingkat prioritas kriteria K1–K5"
                            >
                                @if ($totPrioJmlDir === 0 || $distribusiPrioritas->isEmpty())
                                    <div class="py-8 text-center" id="empty-state-prioritas-direktur">
                                        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400 mb-3">
                                            <x-icon name="chart" class="h-6 w-6" />
                                        </div>
                                        <h4 class="text-sm font-semibold text-slate-900">Belum Ada Prioritas</h4>
                                        <p class="mx-auto mt-1 max-w-sm text-xs text-slate-500">
                                            Belum ada data usulan yang dinilai tingkat prioritasnya untuk tahun anggaran {{ $tahun?->tahun ?? $tahunAnggaranAktif?->tahun ?? 'berjalan' }}.
                                        </p>
                                    </div>
                                @else
                                    <div class="space-y-4">
                                        {{-- Stacked Bar Proporsi Prioritas Usulan --}}
                                        <div class="space-y-1.5">
                                            <div class="flex items-center justify-between text-xs text-slate-600">
                                                <span class="font-medium">Distribusi Proporsi Prioritas</span>
                                                <span class="tabular-nums font-semibold text-slate-900">{{ number_format($totPrioJmlDir, 0, ',', '.') }} usulan</span>
                                            </div>
                                            <div class="flex h-3 w-full overflow-hidden rounded-full bg-slate-100 p-0.5 shadow-inner" role="img" aria-label="Visualisasi persentase prioritas usulan Direktur">
                                                @php
                                                    $adaPersenPrioritas = collect($dirBarisPrioritas)->contains(fn ($bp) => ($bp['persen'] ?? 0) > 0);
                                                @endphp
                                                @if ($adaPersenPrioritas)
                                                    @foreach ($dirBarisPrioritas as $bp)
                                                        @if ($bp['persen'] > 0)
                                                            <div class="h-full {{ $bp['barColor'] }} first:rounded-l-full last:rounded-r-full transition-all duration-300"
                                                                 style="width: {{ $bp['persen'] }}%"
                                                                 title="{{ $bp['prioritas'] }}: {{ $bp['persen'] }}% ({{ $bp['jumlah'] }} usulan)">
                                                            </div>
                                                        @endif
                                                    @endforeach
                                                @else
                                                    <div class="flex h-full w-full items-center justify-center text-[10px] text-slate-400">
                                                        Belum ada proporsi data prioritas
                                                    </div>
                                                @endif
                                            </div>
                                        </div>

                                        {{-- Tabel Agregasi Prioritas --}}
                                        <div class="overflow-x-auto rounded-lg border border-slate-200">
                                            <table class="min-w-full divide-y divide-slate-200 text-xs">
                                                <thead class="bg-slate-50 text-left font-semibold uppercase tracking-wider text-slate-600">
                                                    <tr>
                                                        <th scope="col" class="px-3 py-2">Tingkat Prioritas</th>
                                                        <th scope="col" class="px-3 py-2 text-right">Jumlah</th>
                                                        <th scope="col" class="px-3 py-2 text-right">Proporsi</th>
                                                        <th scope="col" class="px-3 py-2 text-right">Nilai Anggaran</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-slate-100 bg-white">
                                                    @foreach ($dirBarisPrioritas as $bp)
                                                        <tr class="transition hover:bg-slate-50/80">
                                                            <td class="px-3 py-2 font-medium text-slate-900">
                                                                <x-ui.badge :color="$bp['badge']">{{ $bp['prioritas'] }}</x-ui.badge>
                                                            </td>
                                                            <td class="px-3 py-2 text-right tabular-nums font-semibold text-slate-900">
                                                                {{ number_format($bp['jumlah'], 0, ',', '.') }}
                                                            </td>
                                                            <td class="px-3 py-2 text-right tabular-nums text-slate-600">
                                                                {{ $bp['persen'] }}%
                                                            </td>
                                                            <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums font-semibold text-slate-900">
                                                                {{ $bp['formatted'] }}
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                                <tfoot class="border-t-2 border-slate-200 bg-slate-50/90 font-semibold text-slate-900">
                                                    <tr>
                                                        <td class="px-3 py-2">Total</td>
                                                        <td class="px-3 py-2 text-right tabular-nums font-bold">
                                                             {{ number_format($totPrioJmlDir, 0, ',', '.') }}
                                                        </td>
                                                        <td class="px-3 py-2 text-right tabular-nums">100%</td>
                                                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums font-bold text-slate-900">
                                                            {{ Format::rupiah($totPrioNomDir) }}
                                                        </td>
                                                    </tr>
                                                </tfoot>
                                            </table>
                                        </div>
                                    </div>
                                @endif
                            </x-ui.card>
                        </div>
                    </div>

                    {{-- Visualisasi Grafik Tren Usulan dan Pagu Institusi Tahunan --}}
                    @if (isset($tren))
                        <div id="grafik-tren-direktur" class="mt-6">
                            <x-dash.chart-pagu :tren="$tren" judul-usulan="Seluruh Usulan" />
                        </div>
                    @endif

                    {{-- 3. Tabel Rekapitulasi Usulan Anggaran per Unit Kerja --}}
                    <x-ui.card
                        id="rekap-unit-kerja-direktur"
                        title="Rekapitulasi Usulan Anggaran per Unit Kerja"
                        :description="$hasRekapDataDir ? 'Rekapitulasi usulan kegiatan, pagu unit kerja, dan total alokasi anggaran per unit kerja ('.$itemsRekapDir->count().' unit kerja)' : 'Rekapitulasi usulan dan tindak lanjut per unit kerja pada tahun anggaran '.($tahun?->tahun ?? $tahunAnggaranAktif?->tahun ?? 'berjalan')"
                        :padding="false"
                    >
                        @if (! $hasRekapDataDir || $itemsRekapDir->isEmpty())
                            <div class="py-12 px-6 text-center" id="empty-state-rekap-unit-direktur" role="status" aria-label="Belum ada usulan per unit kerja">
                                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-slate-100 text-slate-400 mb-3.5">
                                    <x-icon name="building" class="h-7 w-7" />
                                </div>
                                <h4 class="text-base font-semibold text-slate-900">Belum Ada Usulan per Unit Kerja</h4>
                                <p class="mx-auto mt-1.5 max-w-md text-sm text-slate-500">
                                    Tidak ditemukan data usulan kegiatan dari unit kerja pada tahun anggaran {{ $tahun?->tahun ?? $tahunAnggaranAktif?->tahun ?? 'berjalan' }}.
                                </p>
                            </div>
                        @else
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-slate-200 text-sm">
                                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">
                                        <tr>
                                            <th scope="col" class="px-4 py-3">Nama Unit Kerja</th>
                                            @if ($adaPaguDir)
                                                <th scope="col" class="px-4 py-3 text-right hidden lg:table-cell">Pagu Unit</th>
                                            @endif
                                            <th scope="col" class="px-4 py-3 text-right">Jumlah Usulan</th>
                                            <th scope="col" class="px-4 py-3 text-right hidden sm:table-cell">Diproses</th>
                                            <th scope="col" class="px-4 py-3 text-right hidden sm:table-cell">Disahkan</th>
                                            <th scope="col" class="px-4 py-3 text-right">Total Nilai Anggaran</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 bg-white">
                                        @foreach ($itemsRekapDir as $u)
                                            @php
                                                $jmlU = (int) (data_get($u, 'total_usulan') ?? data_get($u, 'jumlah', 0));
                                                $jmlDiprosesU = (int) data_get($u, 'diproses', 0);
                                                $jmlDisahkanU = (int) data_get($u, 'disahkan', 0);
                                                $nomAnggaranU = (float) (data_get($u, 'total_anggaran') ?? data_get($u, 'nilai', 0.0));
                                                $nomPaguU = (float) (data_get($u, 'pagu') ?? data_get($u, 'pagu_unit') ?? data_get($u, 'nominal_pagu', 0.0));
                                                $fmtAnggaranU = data_get($u, 'total_anggaran_formatted') ?? Format::rupiah($nomAnggaranU);
                                                $namaUnitU = data_get($u, 'nama_unit', '-');
                                                $kodeUnitU = data_get($u, 'kode') ?? data_get($u, 'unit_id', 'UNIT');
                                            @endphp
                                            <tr class="transition hover:bg-slate-50/80">
                                                <td class="px-4 py-3">
                                                    <div class="flex items-start gap-2 sm:items-center">
                                                        <span class="inline-flex shrink-0 items-center rounded bg-slate-100 px-2 py-0.5 font-mono text-xs font-semibold text-slate-700">
                                                            {{ $kodeUnitU }}
                                                        </span>
                                                        <div class="min-w-0">
                                                            <span class="font-medium text-slate-900 block truncate sm:inline">{{ $namaUnitU }}</span>
                                                            <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-slate-500 sm:hidden">
                                                                <span class="inline-flex items-center gap-1 text-amber-700 bg-amber-50 px-1.5 py-0.5 rounded text-[11px] font-medium">
                                                                    Diproses: {{ number_format($jmlDiprosesU, 0, ',', '.') }}
                                                                </span>
                                                                <span class="inline-flex items-center gap-1 text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded text-[11px] font-medium">
                                                                    Disahkan: {{ number_format($jmlDisahkanU, 0, ',', '.') }}
                                                                </span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                                @if ($adaPaguDir)
                                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-slate-600 hidden lg:table-cell">
                                                        {{ $nomPaguU > 0 ? Format::rupiah($nomPaguU) : '-' }}
                                                    </td>
                                                @endif
                                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums font-semibold text-slate-900">
                                                    {{ number_format($jmlU, 0, ',', '.') }}
                                                </td>
                                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-amber-700 font-medium hidden sm:table-cell">
                                                    {{ number_format($jmlDiprosesU, 0, ',', '.') }}
                                                </td>
                                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums font-medium text-emerald-600 hidden sm:table-cell">
                                                    {{ number_format($jmlDisahkanU, 0, ',', '.') }}
                                                </td>
                                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums font-semibold text-slate-900">
                                                    {{ $fmtAnggaranU }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot class="border-t-2 border-slate-200 bg-slate-50/90 text-xs font-semibold text-slate-900">
                                        <tr>
                                            <td class="px-4 py-3">
                                                <span class="font-bold">Total Seluruh Unit Kerja</span>
                                            </td>
                                            @if ($adaPaguDir)
                                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-slate-700 hidden lg:table-cell">
                                                    {{ Format::rupiah($totRekapPaguDir) }}
                                                </td>
                                            @endif
                                            <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums font-bold">
                                                {{ number_format($totRekapUsulanDir, 0, ',', '.') }}
                                            </td>
                                            <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-amber-700 hidden sm:table-cell">
                                                {{ number_format($totRekapDiprosesDir, 0, ',', '.') }}
                                            </td>
                                            <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-emerald-700 hidden sm:table-cell">
                                                {{ number_format($totRekapDisahkanDir, 0, ',', '.') }}
                                            </td>
                                            <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums font-bold text-slate-900">
                                                {{ Format::rupiah($totRekapNilaiDir) }}
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        @endif
                    </x-ui.card>

                    {{-- 4. Tabel Daftar Usulan Menunggu Pengesahan Direktur --}}
                    <x-ui.card
                        id="menunggu-pengesahan-direktur"
                        title="Daftar Usulan Menunggu Pengesahan Direktur"
                        :description="'Daftar usulan kegiatan yang memerlukan telaah akhir dan penetapan pengesahan oleh Direktur ('.$listMenungguDir->count().' usulan)'"
                        :padding="false"
                    >
                        @if ($listMenungguDir->isEmpty())
                            {{-- Visual Empty State apabila tidak ada data usulan yang menunggu pengesahan --}}
                            <div class="py-12 px-6 text-center" id="empty-state-menunggu-pengesahan-direktur" role="status" aria-label="Tidak ada usulan menunggu pengesahan">
                                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-50 text-emerald-600 mb-3.5 shadow-sm">
                                    <x-icon name="check" class="h-7 w-7" />
                                </div>
                                <h4 class="text-base font-semibold text-slate-900">Tidak Ada Usulan Menunggu Pengesahan</h4>
                                <p class="mx-auto mt-1.5 max-w-md text-sm text-slate-500">
                                    Saat ini tidak ada usulan kegiatan yang menunggu keputusan pengesahan Direktur pada tahun anggaran {{ $tahun?->tahun ?? $tahunAnggaranAktif?->tahun ?? 'berjalan' }}. Semua usulan yang masuk ke tahapan ini telah selesai ditindaklanjuti.
                                </p>
                                <div class="mt-5 flex flex-wrap items-center justify-center gap-3">
                                    <a href="{{ route('verifikasi.index') }}" class="inline-flex items-center gap-1.5 rounded-md bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-700 transition">
                                        <x-icon name="check" class="h-4 w-4" />
                                        Buka Antrean Verifikasi
                                    </a>
                                    <a href="{{ route('usulan.index') }}" class="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 transition">
                                        Lihat Semua Usulan
                                    </a>
                                </div>
                            </div>
                        @else
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-slate-200 text-sm">
                                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">
                                        <tr>
                                            <th scope="col" class="px-4 py-3">Nomor Usulan</th>
                                            <th scope="col" class="px-4 py-3">Usulan / Kegiatan</th>
                                            <th scope="col" class="px-4 py-3">Unit Kerja</th>
                                            <th scope="col" class="px-4 py-3 text-right">Nilai Anggaran</th>
                                            <th scope="col" class="px-4 py-3 text-center">Prioritas</th>
                                            <th scope="col" class="px-4 py-3 text-center">Status</th>
                                            <th scope="col" class="px-4 py-3 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 bg-white">
                                        @foreach ($listMenungguDir as $u)
                                            @php
                                                $idUsulan = is_object($u) && isset($u->id) ? $u->id : (data_get($u, 'id') ?? 0);
                                                $nomorUsulan = data_get($u, 'nomor') ?? ('USL-' . str_pad((int) $idUsulan, 4, '0', STR_PAD_LEFT));
                                                $judulKegiatan = data_get($u, 'judul_kegiatan', 'Tanpa Judul');
                                                $nilaiUsulan = (float) (data_get($u, 'total_rab') ?? 0.0);
                                                $namaPembuat = data_get($u, 'pembuat.name') ?? data_get($u, 'pembuat_nama') ?? 'Pengusul';
                                                $submittedAt = data_get($u, 'submitted_at');
                                                $unitKode = data_get($u, 'unit.unit_id') ?? data_get($u, 'unit_kode') ?? 'UNIT';
                                                $unitNama = data_get($u, 'unit.nama_unit') ?? data_get($u, 'unit_nama') ?? '-';

                                                // Prioritas
                                                $rawPrio = is_object($u) && isset($u->prioritas) ? $u->prioritas : data_get($u, 'prioritas');
                                                $prioVal = $rawPrio instanceof \App\Enums\PrioritasUsulan ? $rawPrio->nama() : ($rawPrio ?? null);
                                                $prioLower = strtolower((string) $prioVal);
                                                $prioBadgeColor = match ($prioLower) {
                                                    'tinggi' => 'red',
                                                    'sedang' => 'amber',
                                                    'rendah' => 'slate',
                                                    default => 'slate',
                                                };
                                                $prioBadgeLabel = $prioVal ? ucfirst($prioLower) : 'Belum dinilai';

                                                // Status
                                                $rawStatus = is_object($u) && isset($u->status) ? $u->status : data_get($u, 'status');
                                                $statusEnum = $rawStatus instanceof \App\Enums\StatusUsulan ? $rawStatus : \App\Enums\StatusUsulan::dariNilai($rawStatus);
                                                $statusBadgeColor = $statusEnum?->color() ?? 'blue';
                                                $statusBadgeLabel = $statusEnum?->label() ?? 'Menunggu pengesahan';
                                                $skorTotal = data_get($u, 'prioritas_skor_total');
                                            @endphp
                                            <tr class="transition hover:bg-slate-50/80">
                                                <td class="whitespace-nowrap px-4 py-3 font-mono text-xs font-semibold text-slate-700">
                                                    {{ $nomorUsulan }}
                                                </td>
                                                <td class="px-4 py-3">
                                                    <div class="space-y-0.5">
                                                        <a href="{{ route('usulan.show', $u instanceof \App\Models\Usulan ? $u : $idUsulan) }}" class="font-medium text-slate-900 hover:text-blue-700 hover:underline block max-w-md truncate" title="{{ $judulKegiatan }}">
                                                            {{ $judulKegiatan }}
                                                        </a>
                                                        <div class="flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                                                            <span>{{ $namaPembuat }}</span>
                                                            @if ($submittedAt)
                                                                <span>· diajukan {{ ($submittedAt instanceof \Carbon\CarbonInterface ? $submittedAt : \Carbon\Carbon::parse($submittedAt))->translatedFormat('d M Y') }}</span>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="px-4 py-3">
                                                    <div class="flex items-center gap-1.5">
                                                        <span class="inline-flex shrink-0 items-center rounded bg-slate-100 px-2 py-0.5 font-mono text-xs font-semibold text-slate-700">
                                                            {{ $unitKode }}
                                                        </span>
                                                        <span class="text-xs text-slate-700 truncate max-w-[140px]" title="{{ $unitNama }}">
                                                            {{ $unitNama }}
                                                        </span>
                                                    </div>
                                                </td>
                                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums font-semibold text-slate-900">
                                                    {{ Format::rupiah($nilaiUsulan) }}
                                                </td>
                                                <td class="whitespace-nowrap px-4 py-3 text-center">
                                                    <x-ui.badge :color="$prioBadgeColor">{{ $prioBadgeLabel }}</x-ui.badge>
                                                    @if ($skorTotal)
                                                        <span class="block text-[11px] text-slate-500 tabular-nums mt-0.5 font-mono">
                                                            Skor {{ number_format((float) $skorTotal, 2) }}
                                                        </span>
                                                    @endif
                                                </td>
                                                <td class="whitespace-nowrap px-4 py-3 text-center">
                                                    <x-ui.badge :color="$statusBadgeColor">{{ $statusBadgeLabel }}</x-ui.badge>
                                                </td>
                                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                                    <div class="flex items-center justify-end gap-1.5">
                                                        <x-ui.button size="sm" variant="primary" :href="route('verifikasi.periksa', $u instanceof \App\Models\Usulan ? $u : $idUsulan)">
                                                            Periksa & Sahkan
                                                        </x-ui.button>
                                                        <a href="{{ route('usulan.show', $u instanceof \App\Models\Usulan ? $u : $idUsulan) }}" class="inline-flex items-center rounded-md border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 hover:text-blue-700 transition" title="Lihat rincian usulan">
                                                            Detail
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif

                        @if ($listMenungguDir->isNotEmpty())
                            <x-slot name="footer">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs text-slate-500">
                                        Menampilkan {{ $listMenungguDir->count() }} usulan yang membutuhkan keputusan Direktur
                                    </span>
                                    <a href="{{ route('verifikasi.index') }}" class="text-sm font-medium text-blue-700 hover:underline">
                                        Buka antrean verifikasi & pengesahan Direktur &rarr;
                                    </a>
                                </div>
                            </x-slot>
                        @endif
                    </x-ui.card>

                    {{-- 5. Tabel Daftar Usulan Telah Melalui Proses Verifikasi --}}
                    <x-ui.card
                        id="daftar-usulan-terverifikasi-direktur"
                        title="Daftar Usulan Telah Diverifikasi"
                        :description="'Daftar usulan kegiatan yang telah melalui tahapan proses verifikasi pada tahun anggaran '.($tahun?->tahun ?? $tahunAnggaranAktif?->tahun ?? 'berjalan').' ('.$listTerverifikasiDir->count().' usulan)'"
                        :padding="false"
                    >
                        @if ($listTerverifikasiDir->isEmpty())
                            {{-- Visual Empty State apabila belum ada data usulan terverifikasi --}}
                            <div class="py-12 px-6 text-center" id="empty-state-terverifikasi-direktur" role="status" aria-label="Belum ada usulan terverifikasi">
                                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-slate-100 text-slate-400 mb-3.5">
                                    <x-icon name="document" class="h-7 w-7" />
                                </div>
                                <h4 class="text-base font-semibold text-slate-900">Belum Ada Usulan yang Telah Diverifikasi</h4>
                                <p class="mx-auto mt-1.5 max-w-md text-sm text-slate-500">
                                    Tidak ditemukan usulan kegiatan yang telah melalui proses verifikasi pada tahun anggaran {{ $tahun?->tahun ?? $tahunAnggaranAktif?->tahun ?? 'berjalan' }}.
                                </p>
                            </div>
                        @else
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-slate-200 text-sm">
                                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">
                                        <tr>
                                            <th scope="col" class="px-4 py-3">Nomor Usulan</th>
                                            <th scope="col" class="px-4 py-3">Usulan / Kegiatan</th>
                                            <th scope="col" class="px-4 py-3">Unit Kerja</th>
                                            <th scope="col" class="px-4 py-3 text-right">Nilai Anggaran</th>
                                            <th scope="col" class="px-4 py-3 text-center">Prioritas</th>
                                            <th scope="col" class="px-4 py-3 text-center">Status</th>
                                            <th scope="col" class="px-4 py-3 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 bg-white">
                                        @foreach ($listTerverifikasiDir as $u)
                                            @php
                                                $idUsulan = is_object($u) && isset($u->id) ? $u->id : (data_get($u, 'id') ?? 0);
                                                $nomorUsulan = data_get($u, 'nomor') ?? ('USL-' . str_pad((int) $idUsulan, 4, '0', STR_PAD_LEFT));
                                                $judulKegiatan = data_get($u, 'judul_kegiatan', 'Tanpa Judul');
                                                $nilaiUsulan = (float) (data_get($u, 'total_rab') ?? 0.0);
                                                $namaPembuat = data_get($u, 'pembuat.name') ?? data_get($u, 'pembuat_nama') ?? 'Pengusul';
                                                $tglVerif = data_get($u, 'verified_at') ?? data_get($u, 'updated_at');
                                                $unitKode = data_get($u, 'unit.unit_id') ?? data_get($u, 'unit_kode') ?? 'UNIT';
                                                $unitNama = data_get($u, 'unit.nama_unit') ?? data_get($u, 'unit_nama') ?? '-';

                                                // Prioritas
                                                $rawPrio = is_object($u) && isset($u->prioritas) ? $u->prioritas : data_get($u, 'prioritas');
                                                $prioVal = $rawPrio instanceof \App\Enums\PrioritasUsulan ? $rawPrio->nama() : ($rawPrio ?? null);
                                                $prioLower = strtolower((string) $prioVal);
                                                $prioBadgeColor = match ($prioLower) {
                                                    'tinggi' => 'red',
                                                    'sedang' => 'amber',
                                                    'rendah' => 'slate',
                                                    default => 'slate',
                                                };
                                                $prioBadgeLabel = $prioVal ? ucfirst($prioLower) : 'Belum dinilai';

                                                // Status
                                                $rawStatus = is_object($u) && isset($u->status) ? $u->status : data_get($u, 'status');
                                                $statusEnum = $rawStatus instanceof \App\Enums\StatusUsulan ? $rawStatus : \App\Enums\StatusUsulan::dariNilai($rawStatus);
                                                $statusBadgeColor = $statusEnum?->color() ?? 'slate';
                                                $statusBadgeLabel = $statusEnum?->label() ?? (is_string($rawStatus) ? $rawStatus : 'Terverifikasi');
                                                $rawStatusVal = is_object($u) && method_exists($u, 'getRawOriginal') ? $u->getRawOriginal('status') : (data_get($u, 'status') instanceof \App\Enums\StatusUsulan ? data_get($u, 'status')->value : (string) data_get($u, 'status'));
                                                $isStatusMenunggu = $rawStatus === \App\Enums\StatusUsulan::DiDirektur || $rawStatusVal === 'di_direktur';
                                            @endphp
                                            <tr class="transition hover:bg-slate-50/80">
                                                <td class="whitespace-nowrap px-4 py-3 font-mono text-xs font-semibold text-slate-700">
                                                    {{ $nomorUsulan }}
                                                </td>
                                                <td class="px-4 py-3">
                                                    <div class="space-y-0.5">
                                                        <a href="{{ route('usulan.show', $u instanceof \App\Models\Usulan ? $u : $idUsulan) }}" class="font-medium text-slate-900 hover:text-blue-700 hover:underline block max-w-md truncate" title="{{ $judulKegiatan }}">
                                                            {{ $judulKegiatan }}
                                                        </a>
                                                        <div class="flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                                                            <span>{{ $namaPembuat }}</span>
                                                            @if ($tglVerif)
                                                                <span>· diverifikasi {{ ($tglVerif instanceof \Carbon\CarbonInterface ? $tglVerif : \Carbon\Carbon::parse($tglVerif))->translatedFormat('d M Y') }}</span>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="px-4 py-3">
                                                    <div class="flex items-center gap-1.5">
                                                        <span class="inline-flex shrink-0 items-center rounded bg-slate-100 px-2 py-0.5 font-mono text-xs font-semibold text-slate-700">
                                                            {{ $unitKode }}
                                                        </span>
                                                        <span class="text-xs text-slate-700 truncate max-w-[140px]" title="{{ $unitNama }}">
                                                            {{ $unitNama }}
                                                        </span>
                                                    </div>
                                                </td>
                                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums font-semibold text-slate-900">
                                                    {{ Format::rupiah($nilaiUsulan) }}
                                                </td>
                                                <td class="whitespace-nowrap px-4 py-3 text-center">
                                                    <x-ui.badge :color="$prioBadgeColor">{{ $prioBadgeLabel }}</x-ui.badge>
                                                </td>
                                                <td class="whitespace-nowrap px-4 py-3 text-center">
                                                    <x-ui.badge :color="$statusBadgeColor">{{ $statusBadgeLabel }}</x-ui.badge>
                                                </td>
                                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                                    <div class="flex items-center justify-end gap-1.5">
                                                        @if ($isStatusMenunggu)
                                                            <x-ui.button size="sm" variant="primary" :href="route('verifikasi.periksa', $u instanceof \App\Models\Usulan ? $u : $idUsulan)">
                                                                Periksa
                                                            </x-ui.button>
                                                        @endif
                                                        <a href="{{ route('usulan.show', $u instanceof \App\Models\Usulan ? $u : $idUsulan) }}" class="inline-flex items-center rounded-md border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 hover:text-blue-700 transition" title="Lihat rincian usulan">
                                                            Detail
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif

                        @if ($listTerverifikasiDir->isNotEmpty())
                            <x-slot name="footer">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs text-slate-500">
                                        Menampilkan {{ $listTerverifikasiDir->count() }} usulan yang telah melalui proses verifikasi
                                    </span>
                                    <a href="{{ route('verifikasi.index', ['tab' => 'riwayat']) }}" class="text-sm font-medium text-blue-700 hover:underline">
                                        Lihat seluruh riwayat verifikasi &rarr;
                                    </a>
                                </div>
                            </x-slot>
                        @endif
                    </x-ui.card>
                </div>
            </div>

        @else
            {{-- ===================== DASHBOARD VERIFIKATOR & PERENCANAAN ===================== --}}

            <div x-data="{ loading: false }" class="space-y-6">
                {{-- Skeleton Loading State (Placeholder animasi Tailwind animate-pulse sebelum data usulan selesai dimuat) --}}
                <div x-show="loading" x-cloak class="animate-pulse space-y-6" id="dashboard-verifikator-skeleton" role="status" aria-label="Memuat data dashboard usulan...">
                    {{-- Skeleton Sapaan & Filter Tahun --}}
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <div class="space-y-2">
                            <div class="h-4 w-28 rounded bg-slate-200"></div>
                            <div class="h-8 w-56 rounded bg-slate-200"></div>
                            <div class="h-4 w-44 rounded bg-slate-200"></div>
                        </div>
                        <div class="flex items-center gap-2">
                            <div class="h-4 w-24 rounded bg-slate-200"></div>
                            <div class="h-9 w-28 rounded-lg bg-slate-200"></div>
                        </div>
                    </div>

                    {{-- Skeleton Kartu Metrik Ringkasan Usulan --}}
                    <div @class([
                        'grid gap-3 grid-cols-2 sm:grid-cols-2',
                        'lg:grid-cols-4' => $isSpi || $isWadir,
                        'lg:grid-cols-6' => ! $isSpi && ! $isWadir,
                    ])>
                        @for ($i = 0; $i < ($isSpi || $isWadir ? 4 : 6); $i++)
                            <div class="rounded-xl border border-slate-200 bg-white p-4 space-y-3 shadow-sm">
                                <div class="flex items-center justify-between">
                                    <div class="h-3 w-20 rounded bg-slate-200"></div>
                                    <div class="h-2 w-2 rounded-full bg-slate-200"></div>
                                </div>
                                <div class="h-7 w-16 rounded bg-slate-200"></div>
                                <div class="h-3 w-24 rounded bg-slate-100"></div>
                                <div class="border-t border-slate-100 pt-2 flex items-center justify-between">
                                    <div class="h-3 w-16 rounded bg-slate-100"></div>
                                    <div class="h-3 w-3 rounded bg-slate-200"></div>
                                </div>
                            </div>
                        @endfor
                    </div>

                    {{-- Skeleton Grid Rekapitulasi & Visualisasi Prioritas --}}
                    <div class="grid gap-6 lg:grid-cols-3">
                        <div class="min-w-0 space-y-6 lg:col-span-2">
                            {{-- Skeleton Sebaran Status --}}
                            <div class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-4 shadow-sm">
                                <div class="flex items-center justify-between">
                                    <div class="space-y-1.5">
                                        <div class="h-5 w-32 rounded bg-slate-200"></div>
                                        <div class="h-3.5 w-48 rounded bg-slate-100"></div>
                                    </div>
                                </div>
                                <div class="h-3 w-full rounded-full bg-slate-100"></div>
                                <div class="grid grid-cols-1 gap-2 pt-2 sm:grid-cols-2">
                                    <div class="h-4 rounded bg-slate-100"></div>
                                    <div class="h-4 rounded bg-slate-100"></div>
                                    <div class="h-4 rounded bg-slate-100"></div>
                                    <div class="h-4 rounded bg-slate-100"></div>
                                </div>
                            </div>

                            {{-- Skeleton Tabel Rekapitulasi per Unit Kerja --}}
                            <div class="rounded-xl border border-slate-200 bg-white shadow-sm overflow-hidden" id="skeleton-rekap-unit" role="status" aria-label="Memuat rekapitulasi unit kerja...">
                                <div class="border-b border-slate-100 p-5 space-y-1.5">
                                    <div class="h-5 w-44 rounded bg-slate-200"></div>
                                    <div class="h-3.5 w-64 rounded bg-slate-100"></div>
                                </div>
                                <div class="p-4 space-y-3">
                                    <div class="hidden sm:grid sm:grid-cols-5 sm:gap-4 rounded bg-slate-100/70 p-2.5">
                                        <div class="h-4 w-28 rounded bg-slate-200"></div>
                                        <div class="h-4 w-16 rounded bg-slate-200 ml-auto"></div>
                                        <div class="h-4 w-16 rounded bg-slate-200 ml-auto"></div>
                                        <div class="h-4 w-16 rounded bg-slate-200 ml-auto"></div>
                                        <div class="h-4 w-28 rounded bg-slate-200 ml-auto"></div>
                                    </div>
                                    @for ($j = 0; $j < 4; $j++)
                                        <div class="flex flex-col gap-2 py-2.5 border-b border-slate-100 last:border-b-0 sm:grid sm:grid-cols-5 sm:gap-4 sm:items-center">
                                            <div class="flex items-center gap-2">
                                                <div class="h-5 w-10 rounded bg-slate-200"></div>
                                                <div class="h-4 w-32 rounded bg-slate-200"></div>
                                            </div>
                                            <div class="h-4 w-12 rounded bg-slate-100 ml-auto"></div>
                                            <div class="h-4 w-12 rounded bg-slate-100 ml-auto hidden sm:block"></div>
                                            <div class="h-4 w-12 rounded bg-slate-100 ml-auto hidden sm:block"></div>
                                            <div class="h-4 w-24 rounded bg-slate-200 ml-auto"></div>
                                        </div>
                                    @endfor
                                    <div class="hidden sm:grid sm:grid-cols-5 sm:gap-4 border-t-2 border-slate-200 pt-3 bg-slate-50 p-2.5 rounded">
                                        <div class="h-4 w-32 rounded bg-slate-200"></div>
                                        <div class="h-4 w-14 rounded bg-slate-200 ml-auto"></div>
                                        <div class="h-4 w-14 rounded bg-slate-200 ml-auto"></div>
                                        <div class="h-4 w-14 rounded bg-slate-200 ml-auto"></div>
                                        <div class="h-4 w-32 rounded bg-slate-200 ml-auto"></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="min-w-0 space-y-6">
                            {{-- Skeleton Menunggu Tindakan --}}
                            <div class="rounded-xl border border-slate-200 bg-white shadow-sm overflow-hidden">
                                <div class="border-b border-slate-100 p-4">
                                    <div class="h-4 w-28 rounded bg-slate-200"></div>
                                </div>
                                <div class="p-4 space-y-3">
                                    @for ($j = 0; $j < 3; $j++)
                                        <div class="space-y-1.5 py-2 border-b border-slate-100 last:border-b-0">
                                            <div class="h-4 w-3/4 rounded bg-slate-200"></div>
                                            <div class="flex justify-between">
                                                <div class="h-3 w-20 rounded bg-slate-100"></div>
                                                <div class="h-3 w-16 rounded bg-slate-200"></div>
                                            </div>
                                        </div>
                                    @endfor
                                </div>
                            </div>

                            {{-- Skeleton Visualisasi Prioritas --}}
                            <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-4 shadow-sm">
                                <div class="space-y-1.5">
                                    <div class="h-4 w-36 rounded bg-slate-200"></div>
                                    <div class="h-3 w-48 rounded bg-slate-100"></div>
                                </div>
                                <div class="h-3.5 w-full rounded-full bg-slate-100"></div>
                                <div class="space-y-2.5 pt-2">
                                    @for ($j = 0; $j < 3; $j++)
                                        <div class="h-16 rounded-lg bg-slate-50 border border-slate-100"></div>
                                    @endfor
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Konten Utama Verifikator & Perencanaan --}}
                <div x-show="!loading" class="space-y-6">

            {{-- Sapaan + pilih tahun --}}
            <section class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-sm text-slate-500">Selamat datang,</p>
                    <h2 class="text-2xl font-semibold tracking-tight text-slate-900">{{ $user->name }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ $user->roleLabel() }}@if ($user->unit) · {{ $user->unit->nama_unit }}@endif</p>
                </div>
                <form method="GET" class="flex items-center gap-2" @submit="loading = true">
                    <label for="tahun" class="text-sm font-medium text-slate-600">Tahun anggaran</label>
                    <x-ui.select name="tahun" id="tahun" :options="$tahunOptions" :value="$tahun?->id" class="w-28 text-sm" onchange="loading = true; this.form.submit()" />
                    <noscript><x-ui.button type="submit" variant="secondary" size="sm">Tampilkan</x-ui.button></noscript>
                </form>
            </section>

            @if ($tahun && $tahunAktif && $tahun->id !== $tahunAktif->id)
                <p class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600">
                    Menampilkan data tahun {{ $tahun->tahun }}. Tahun anggaran aktif: {{ $tahunAktif->tahun }}.
                    <a href="{{ route('dashboard') }}" class="font-medium text-blue-700 hover:underline">Kembali ke tahun aktif</a>
                </p>
            @endif

            @if ($isPerencanaan)
                {{-- Baris Kartu Metrik Ringkasan Usulan untuk Role Perencanaan (US-29) --}}
                <section aria-label="Ringkasan Metrik Usulan Perencanaan" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    {{-- 1. Kartu Total Usulan Masuk --}}
                    <div class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-blue-300 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-blue-600">
                        <div>
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Total Usulan</p>
                                <span class="h-2 w-2 rounded-full bg-blue-600"></span>
                            </div>
                            <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                {{ number_format($totalUsulan, 0, ',', '.') }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Seluruh usulan masuk</p>
                        </div>
                        <div class="mt-3 border-t border-slate-100 pt-2 text-xs text-slate-400">
                            <span>Akumulasi usulan</span>
                        </div>
                    </div>

                    {{-- 2. Belum Diverifikasi --}}
                    <a href="{{ route('verifikasi.index') }}" class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-amber-400 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-amber-500">
                        <div>
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold uppercase tracking-wider text-amber-700">Belum Diverifikasi</p>
                                <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                            </div>
                            <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                {{ number_format($statusCounts['belum_diverifikasi'] ?? $statusCounts['diajukan'] ?? 0, 0, ',', '.') }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Menunggu verifikasi</p>
                        </div>
                        <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs text-slate-500">
                            <span class="group-hover:text-amber-700">Periksa antrean</span>
                            <span class="font-medium text-amber-600 group-hover:translate-x-0.5 transition-transform">&rarr;</span>
                        </div>
                    </a>

                    {{-- 3. Sedang Dalam Proses --}}
                    <div class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-sky-300 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-sky-500">
                        <div>
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold uppercase tracking-wider text-sky-700">Sedang Proses</p>
                                <span class="h-2 w-2 rounded-full bg-sky-500"></span>
                            </div>
                            <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                {{ number_format($statusCounts['sedang_proses'] ?? $statusCounts['diproses'] ?? 0, 0, ',', '.') }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Wadir s.d. Direktur</p>
                        </div>
                        <div class="mt-3 border-t border-slate-100 pt-2 text-xs text-slate-400">
                            <span>Dalam proses review</span>
                        </div>
                    </div>

                    {{-- 4. Dikembalikan --}}
                    <div class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-rose-300 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-rose-500">
                        <div>
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold uppercase tracking-wider text-rose-700">Dikembalikan</p>
                                <span class="h-2 w-2 rounded-full bg-rose-500"></span>
                            </div>
                            <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                {{ number_format($statusCounts['dikembalikan'] ?? $statusCounts['perlu_perbaikan'] ?? 0, 0, ',', '.') }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Perlu perbaikan unit</p>
                        </div>
                        <div class="mt-3 border-t border-slate-100 pt-2 text-xs text-slate-400">
                            <span>Revisi oleh pengusul</span>
                        </div>
                    </div>

                    {{-- 5. Diteruskan --}}
                    <a href="{{ route('verifikasi.index', ['tab' => 'riwayat']) }}" class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-emerald-400 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-emerald-500">
                        <div>
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold uppercase tracking-wider text-emerald-700">Diteruskan</p>
                                <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                            </div>
                            <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                {{ number_format($statusCounts['diteruskan'] ?? 0, 0, ',', '.') }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Lolos verifikasi</p>
                        </div>
                        <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs text-slate-500">
                            <span class="group-hover:text-emerald-700">Lihat riwayat</span>
                            <span class="font-medium text-emerald-600 group-hover:translate-x-0.5 transition-transform">&rarr;</span>
                        </div>
                    </a>

                    {{-- 6. Total Nilai Anggaran --}}
                    <div class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-violet-300 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-violet-600">
                        <div>
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold uppercase tracking-wider text-violet-700">Total Anggaran</p>
                                <span class="h-2 w-2 rounded-full bg-violet-600"></span>
                            </div>
                            <p class="mt-2 text-lg sm:text-xl font-bold tracking-tight text-slate-900 tabular-nums truncate" title="{{ Format::rupiah($totalAnggaran) }}">
                                {{ Format::rupiah($totalAnggaran) }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Akumulasi usulan RAB</p>
                        </div>
                        <div class="mt-3 border-t border-slate-100 pt-2 text-xs text-slate-400">
                            <span>Format rupiah</span>
                        </div>
                    </div>
                </section>
            @elseif ($isWadir)
                {{-- Baris Kartu Metrik Ringkasan Usulan untuk Role Wadir (US-30) --}}
                <section aria-label="Ringkasan Metrik Usulan Wadir" class="grid grid-cols-2 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {{-- 1. Masuk ke Wadir --}}
                    <div class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-blue-300 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-blue-600">
                        <div>
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Masuk ke Wadir</p>
                                <span class="h-2 w-2 rounded-full bg-blue-600"></span>
                            </div>
                            <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                {{ number_format($masukCountWadir, 0, ',', '.') }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Lolos verifikasi Perencanaan</p>
                        </div>
                        <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs font-semibold text-slate-700 tabular-nums">
                            <span class="truncate" title="{{ $kartuMetrikWadir['masuk']['formatted_nominal'] ?? Format::rupiah($kartuMetrikWadir['masuk']['nilai'] ?? $totalAnggaran) }}">
                                {{ $kartuMetrikWadir['masuk']['formatted_nominal'] ?? Format::rupiah($kartuMetrikWadir['masuk']['nilai'] ?? $totalAnggaran) }}
                            </span>
                            <span class="text-[11px] font-normal text-slate-400">Total anggaran</span>
                        </div>
                    </div>

                    {{-- 2. Belum Diverifikasi --}}
                    <a href="{{ route('verifikasi.index') }}" class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-amber-400 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-amber-500">
                        <div>
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold uppercase tracking-wider text-amber-700">Belum Diverifikasi</p>
                                <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                            </div>
                            <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                {{ number_format($belumDiverifikasiCountWadir, 0, ',', '.') }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Menunggu verifikasi Wadir</p>
                        </div>
                        <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs font-semibold text-amber-800 tabular-nums">
                            <span class="truncate" title="{{ $kartuMetrikWadir['belum_diverifikasi']['formatted_nominal'] ?? Format::rupiah($kartuMetrikWadir['belum_diverifikasi']['nilai'] ?? 0) }}">
                                {{ $kartuMetrikWadir['belum_diverifikasi']['formatted_nominal'] ?? Format::rupiah($kartuMetrikWadir['belum_diverifikasi']['nilai'] ?? 0) }}
                            </span>
                            <span class="font-medium text-amber-600 group-hover:translate-x-0.5 transition-transform">&rarr;</span>
                        </div>
                    </a>

                    {{-- 3. Disetujui --}}
                    <div class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-emerald-300 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-emerald-500">
                        <div>
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold uppercase tracking-wider text-emerald-700">Disetujui</p>
                                <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                            </div>
                            <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                {{ number_format($disetujuiCountWadir, 0, ',', '.') }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Diteruskan ke SPI</p>
                        </div>
                        <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs font-semibold text-emerald-800 tabular-nums">
                            <span class="truncate" title="{{ $kartuMetrikWadir['disetujui']['formatted_nominal'] ?? Format::rupiah($kartuMetrikWadir['disetujui']['nilai'] ?? 0) }}">
                                {{ $kartuMetrikWadir['disetujui']['formatted_nominal'] ?? Format::rupiah($kartuMetrikWadir['disetujui']['nilai'] ?? 0) }}
                            </span>
                            <span class="text-[11px] font-normal text-emerald-600">Disetujui Wadir</span>
                        </div>
                    </div>

                    {{-- 4. Dikembalikan --}}
                    <div class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-rose-300 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-rose-500">
                        <div>
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold uppercase tracking-wider text-rose-700">Dikembalikan</p>
                                <span class="h-2 w-2 rounded-full bg-rose-500"></span>
                            </div>
                            <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                {{ number_format($dikembalikanCountWadir, 0, ',', '.') }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Perlu perbaikan pengusul</p>
                        </div>
                        <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs font-semibold text-rose-800 tabular-nums">
                            <span class="truncate" title="{{ $kartuMetrikWadir['dikembalikan']['formatted_nominal'] ?? Format::rupiah($kartuMetrikWadir['dikembalikan']['nilai'] ?? 0) }}">
                                {{ $kartuMetrikWadir['dikembalikan']['formatted_nominal'] ?? Format::rupiah($kartuMetrikWadir['dikembalikan']['nilai'] ?? 0) }}
                            </span>
                            <span class="text-[11px] font-normal text-rose-600">Revisi unit</span>
                        </div>
                    </div>
                </section>
            @elseif ($isSpi)
                {{-- Baris Kartu Metrik Ringkasan Usulan untuk Role SPI (US-31) --}}
                <section aria-label="Ringkasan Metrik Usulan SPI" class="grid grid-cols-2 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {{-- 1. Usulan Masuk ke SPI --}}
                    <div class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-blue-300 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-blue-600">
                        <div>
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Masuk ke SPI</p>
                                <span class="h-2 w-2 rounded-full bg-blue-600"></span>
                            </div>
                            <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                {{ number_format($masukCountSpi, 0, ',', '.') }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Lolos verifikasi Wadir</p>
                        </div>
                        <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs font-semibold text-slate-700 tabular-nums">
                            <span class="truncate" title="{{ $kartuMetrikSpi['masuk']['formatted_nominal'] ?? Format::rupiah($masukNilaiSpi) }}">
                                {{ $kartuMetrikSpi['masuk']['formatted_nominal'] ?? Format::rupiah($masukNilaiSpi) }}
                            </span>
                            <span class="text-[11px] font-normal text-slate-400">Total anggaran</span>
                        </div>
                    </div>

                    {{-- 2. Belum Diverifikasi --}}
                    <a href="{{ route('verifikasi.index') }}" class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-amber-400 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-amber-500">
                        <div>
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold uppercase tracking-wider text-amber-700">Belum Diverifikasi</p>
                                <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                            </div>
                            <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                {{ number_format($belumDiverifikasiCountSpi, 0, ',', '.') }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Menunggu verifikasi SPI</p>
                        </div>
                        <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs font-semibold text-amber-800 tabular-nums">
                            <span class="truncate" title="{{ $kartuMetrikSpi['belum_diverifikasi']['formatted_nominal'] ?? Format::rupiah($belumDiverifikasiNilaiSpi) }}">
                                {{ $kartuMetrikSpi['belum_diverifikasi']['formatted_nominal'] ?? Format::rupiah($belumDiverifikasiNilaiSpi) }}
                            </span>
                            <span class="font-medium text-amber-600 group-hover:translate-x-0.5 transition-transform">&rarr;</span>
                        </div>
                    </a>

                    {{-- 3. Telah Diverifikasi --}}
                    <a href="{{ route('verifikasi.index', ['tab' => 'riwayat']) }}" class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-emerald-300 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-emerald-500">
                        <div>
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold uppercase tracking-wider text-emerald-700">Telah Diverifikasi</p>
                                <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                            </div>
                            <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                {{ number_format($telahDiverifikasiCountSpi, 0, ',', '.') }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Selesai ditelaah SPI</p>
                        </div>
                        <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs font-semibold text-emerald-800 tabular-nums">
                            <span class="truncate" title="{{ $kartuMetrikSpi['telah_diverifikasi']['formatted_nominal'] ?? $kartuMetrikSpi['sudah_diverifikasi']['formatted_nominal'] ?? Format::rupiah($telahDiverifikasiNilaiSpi) }}">
                                {{ $kartuMetrikSpi['telah_diverifikasi']['formatted_nominal'] ?? $kartuMetrikSpi['sudah_diverifikasi']['formatted_nominal'] ?? Format::rupiah($telahDiverifikasiNilaiSpi) }}
                            </span>
                            <span class="font-medium text-emerald-600 group-hover:translate-x-0.5 transition-transform">&rarr;</span>
                        </div>
                    </a>

                    {{-- 4. Total Nilai Anggaran --}}
                    <div class="group relative flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition duration-150 hover:border-purple-300 hover:shadow-md before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-purple-600">
                        <div>
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold uppercase tracking-wider text-purple-700">Total Nilai Anggaran</p>
                                <span class="h-2 w-2 rounded-full bg-purple-600"></span>
                            </div>
                            <p class="mt-2 text-lg sm:text-xl font-bold tracking-tight text-slate-900 tabular-nums truncate" title="{{ Format::rupiah($totalAnggaranVal) }}">
                                {{ Format::rupiah($totalAnggaranVal) }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Akumulasi anggaran RAB usulan</p>
                        </div>
                        <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs text-slate-500">
                            <span>Format nominal rupiah</span>
                            <span class="font-semibold text-purple-700 tabular-nums">{{ number_format($masukCountSpi, 0, ',', '.') }} usulan</span>
                        </div>
                    </div>
                </section>
            @elseif (! empty($kpi))
                {{-- KPI Verifikator --}}
                <section @class(["grid grid-cols-2 gap-3 md:grid-cols-3", "xl:grid-cols-5" => count($kpi) === 5, "xl:grid-cols-6" => count($kpi) === 6])>
                    @foreach ($kpi as $k)
                        @php $tag = $k['link'] ? 'a' : 'div'; @endphp
                        <{{ $tag }} @if ($k['link']) href="{{ $k['link'] }}" @endif
                            class="relative overflow-hidden rounded-xl border border-slate-200 bg-white px-4 py-3.5 before:absolute before:inset-y-0 before:left-0 before:w-1 {{ $aksen[$k['warna']] }} {{ $k['link'] ? 'transition hover:border-slate-300 hover:shadow-sm' : '' }}">
                            <p class="text-xs font-medium text-slate-500">{{ $k['label'] }}</p>
                            <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ number_format($k['jumlah'], 0, ',', '.') }}</p>
                            <p class="truncate text-xs tabular-nums text-slate-500">{{ Format::rupiah($k['nilai']) }}</p>
                        </{{ $tag }}>
                    @endforeach
                </section>
            @endif

            {{-- Empty State Informatif saat totalUsulan bernilai 0 pada filter tahun yang dipilih --}}
            @if ($totalUsulan === 0)
                <div class="rounded-xl border-2 border-dashed border-slate-200 bg-white p-8 text-center sm:p-12 shadow-sm" id="dashboard-empty-state" role="status" aria-label="Tidak ada data usulan">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-slate-100 text-slate-500 mb-4">
                        <x-icon name="document" class="h-7 w-7" />
                    </div>
                    <h3 class="text-base font-semibold text-slate-900">
                        @if ($isSpi)
                            Belum Ada Usulan yang Masuk ke SPI pada Tahun Anggaran {{ $tahun?->tahun ?? $tahunAnggaranAktif?->tahun ?? 'Berjalan' }}
                        @elseif ($isWadir)
                            Belum Ada Usulan yang Masuk ke Wadir pada Tahun Anggaran {{ $tahun?->tahun ?? $tahunAnggaranAktif?->tahun ?? 'Berjalan' }}
                        @else
                            Belum Ada Usulan pada Tahun Anggaran {{ $tahun?->tahun ?? $tahunAnggaranAktif?->tahun ?? 'Berjalan' }}
                        @endif
                    </h3>
                    <p class="mx-auto mt-2 max-w-lg text-sm text-slate-500">
                        @if ($isSpi)
                            Tidak ditemukan usulan yang masuk ke tahap telaah SPI pada tahun anggaran yang dipilih. Seluruh metrik usulan, visualisasi breakdown status, dan sebaran prioritas akan terisi setelah usulan diverifikasi dan diteruskan oleh Wadir.
                        @else
                            Tidak ditemukan data pengajuan usulan anggaran pada tahun anggaran yang dipilih. Seluruh metrik agregasi usulan, rekapitulasi unit kerja, dan distribusi prioritas saat ini tidak memiliki data untuk ditampilkan.
                        @endif
                    </p>
                    <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
                        @if ($tahun && $tahunAktif && $tahun->id !== $tahunAktif->id)
                            <x-ui.button href="{{ route('dashboard') }}" tag="a" variant="secondary">
                                <x-icon name="calendar" class="mr-1.5 h-4 w-4" />
                                Kembali ke Tahun Anggaran Aktif ({{ $tahunAktif->tahun }})
                            </x-ui.button>
                        @endif
                        <x-ui.button href="{{ route('verifikasi.index') }}" tag="a">
                            <x-icon name="check" class="mr-1.5 h-4 w-4" />
                            Buka Antrean Verifikasi
                        </x-ui.button>
                    </div>
                </div>
            @endif

            <div class="grid gap-6 lg:grid-cols-3">
                <div class="min-w-0 space-y-6 lg:col-span-2">
                    @if ($isSpi)
                        {{-- Komponen Visualisasi Breakdown Jumlah Usulan Berdasarkan Status Usulan (SPI) --}}
                        @php
                            $breakdownItems = collect($breakdownStatusSpi);
                            $totalBreakdownUsulan = $masukCountSpi;
                            $totalBreakdownNilai = $masukNilaiSpi;

                            $statusStyleMap = [
                                'di_spi' => [
                                    'badge' => 'amber',
                                    'bar' => 'bg-amber-500',
                                    'border' => 'border-amber-200',
                                    'bg' => 'bg-amber-50/60',
                                    'text' => 'text-amber-700',
                                ],
                                'di_direktur' => [
                                    'badge' => 'blue',
                                    'bar' => 'bg-sky-500',
                                    'border' => 'border-sky-200',
                                    'bg' => 'bg-sky-50/60',
                                    'text' => 'text-sky-700',
                                ],
                                'disahkan' => [
                                    'badge' => 'emerald',
                                    'bar' => 'bg-emerald-500',
                                    'border' => 'border-emerald-200',
                                    'bg' => 'bg-emerald-50/60',
                                    'text' => 'text-emerald-700',
                                ],
                                'dikembalikan' => [
                                    'badge' => 'rose',
                                    'bar' => 'bg-rose-500',
                                    'border' => 'border-rose-200',
                                    'bg' => 'bg-rose-50/60',
                                    'text' => 'text-rose-700',
                                ],
                                'ditolak' => [
                                    'badge' => 'red',
                                    'bar' => 'bg-red-500',
                                    'border' => 'border-red-200',
                                    'bg' => 'bg-red-50/60',
                                    'text' => 'text-red-700',
                                ],
                            ];
                        @endphp

                        <x-ui.card
                            id="breakdown-status-spi"
                            title="Breakdown Status Usulan"
                            :description="number_format($totalBreakdownUsulan, 0, ',', '.').' usulan masuk · '.Format::rupiah($totalBreakdownNilai)"
                        >
                            @if ($totalBreakdownUsulan === 0)
                                <div class="py-8 text-center" id="empty-breakdown-status">
                                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400 mb-3">
                                        <x-icon name="chart" class="h-6 w-6" />
                                    </div>
                                    <h4 class="text-sm font-semibold text-slate-900">Belum Ada Usulan Masuk</h4>
                                    <p class="mx-auto mt-1 max-w-sm text-xs text-slate-500">
                                        Belum ada usulan yang masuk ke tahap penelaahan SPI untuk tahun anggaran {{ $tahun?->tahun ?? $tahunAnggaranAktif?->tahun ?? 'berjalan' }}.
                                    </p>
                                </div>
                            @else
                                <div class="space-y-5">
                                    {{-- Bar Visualisasi Stacked Proporsi Status Usulan --}}
                                    <div class="space-y-1.5">
                                        <div class="flex items-center justify-between text-xs text-slate-600">
                                            <span class="font-medium">Proporsi Distribusi Status Usulan</span>
                                            <span class="tabular-nums font-semibold text-slate-900">{{ number_format($totalBreakdownUsulan, 0, ',', '.') }} usulan</span>
                                        </div>
                                        <div class="flex h-3.5 w-full overflow-hidden rounded-full bg-slate-100 p-0.5 shadow-inner" role="img" aria-label="Visualisasi proporsi status usulan SPI">
                                            @foreach ($breakdownItems as $key => $item)
                                                @php
                                                    $pct = (float) ($item['persen'] ?? 0);
                                                    $style = $statusStyleMap[$key] ?? ['bar' => 'bg-slate-400'];
                                                @endphp
                                                @if ($pct > 0)
                                                    <div class="h-full {{ $style['bar'] }} first:rounded-l-full last:rounded-r-full transition-all duration-300"
                                                         style="width: {{ $pct }}%"
                                                         title="{{ $item['label'] }}: {{ $pct }}% ({{ $item['jumlah'] }} usulan · {{ $item['formatted_nominal'] ?? Format::rupiah($item['nominal'] ?? $item['nilai'] ?? 0) }})">
                                                    </div>
                                                @endif
                                            @endforeach
                                        </div>
                                    </div>

                                    {{-- Grid Kartu Breakdown Status Usulan --}}
                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                        @foreach ($breakdownItems as $key => $item)
                                            @php
                                                $style = $statusStyleMap[$key] ?? [
                                                    'badge' => 'slate',
                                                    'bar' => 'bg-slate-400',
                                                    'border' => 'border-slate-200',
                                                    'bg' => 'bg-slate-50/60',
                                                    'text' => 'text-slate-700',
                                                ];
                                                $jml = (int) ($item['jumlah'] ?? 0);
                                                $pct = (float) ($item['persen'] ?? 0);
                                                $nomFormatted = $item['formatted_nominal'] ?? Format::rupiah((float) ($item['nominal'] ?? $item['nilai'] ?? 0));
                                            @endphp
                                            <div class="rounded-lg border {{ $style['border'] }} {{ $style['bg'] }} p-3 transition hover:shadow-sm space-y-2">
                                                <div class="flex items-center justify-between gap-2">
                                                    <x-ui.badge :color="$style['badge']">{{ $item['label'] }}</x-ui.badge>
                                                    <span class="text-xs font-semibold tabular-nums {{ $style['text'] }}">{{ $pct }}%</span>
                                                </div>
                                                <div>
                                                    <p class="text-xl font-bold text-slate-900 tabular-nums">
                                                        {{ number_format($jml, 0, ',', '.') }}
                                                        <span class="text-xs font-normal text-slate-500">usulan</span>
                                                    </p>
                                                    <p class="mt-0.5 text-xs font-semibold text-slate-800 tabular-nums truncate" title="{{ $nomFormatted }}">
                                                        {{ $nomFormatted }}
                                                    </p>
                                                </div>
                                                <div class="flex items-center gap-2 pt-1 border-t border-slate-100">
                                                    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-200/80">
                                                        <div class="h-full {{ $style['bar'] }} rounded-full" style="width: {{ $pct }}%"></div>
                                                    </div>
                                                    <span class="text-[11px] text-slate-500 truncate" title="{{ $item['keterangan'] ?? '' }}">
                                                        {{ $item['keterangan'] ?? '' }}
                                                    </span>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </x-ui.card>
                    @else
                        {{-- Sebaran status --}}
                        <x-ui.card title="Sebaran status" :description="number_format($totalUsulan, 0, ',', '.').' usulan · '.Format::rupiah($totalAnggaran)">
                            @if ($statusTampil->isEmpty())
                                <p class="py-4 text-center text-sm text-slate-500">Belum ada usulan pada tahun ini.</p>
                            @else
                                <div class="flex h-3 overflow-hidden rounded-full bg-slate-100" role="img" aria-label="Proporsi usulan per status">
                                    @foreach ($statusTampil as $s)
                                        <div class="{{ $warnaStatus[$s['status']->color()] }} border-r-2 border-white last:border-r-0" style="width: {{ $s['jumlah'] / $totalJumlah * 100 }}%"></div>
                                    @endforeach
                                </div>
                                <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-2 sm:grid-cols-2">
                                    @foreach ($statusTampil as $s)
                                        <div class="flex items-center justify-between gap-3 text-sm">
                                            <dt class="flex items-center gap-2 text-slate-600">
                                                <span class="h-2.5 w-2.5 rounded-sm {{ $warnaStatus[$s['status']->color()] }}"></span>{{ $s['status']->label() }}
                                            </dt>
                                            <dd class="tabular-nums text-slate-900"><span class="font-semibold">{{ $s['jumlah'] }}</span>
                                                <span class="text-xs text-slate-500">· {{ Format::rupiah($s['nilai']) }}</span></dd>
                                        </div>
                                    @endforeach
                                </dl>
                            @endif
                        </x-ui.card>
                    @endif

                    @if ($tren !== null)
                        <x-dash.chart-pagu :tren="$tren" judul-usulan="Diusulkan" />
                    @endif

                    @if ($isWadir || $isSpi)
                        {{-- Seksi Agregasi Jumlah Usulan dan Total Nilai Anggaran per Prioritas Wadir & SPI --}}
                        @php
                            $agregasiList = collect($agregasiPrioritasData ?? []);
                            $itemTinggi = $agregasiList['Tinggi'] ?? $agregasiList['tinggi'] ?? null;
                            $itemSedang = $agregasiList['Sedang'] ?? $agregasiList['sedang'] ?? null;
                            $itemRendah = $agregasiList['Rendah'] ?? $agregasiList['rendah'] ?? null;
                            $itemBelum = $agregasiList['Belum'] ?? $agregasiList['belum'] ?? null;

                            $prioTinggiJml = (int) ($itemTinggi['jumlah'] ?? 0);
                            $prioTinggiNom = (float) ($itemTinggi['nominal'] ?? $itemTinggi['nilai'] ?? $itemTinggi['total_anggaran'] ?? 0.0);
                            $prioTinggiFmt = $itemTinggi['formatted_nominal'] ?? $itemTinggi['nominal_formatted'] ?? Format::rupiah($prioTinggiNom);

                            $prioSedangJml = (int) ($itemSedang['jumlah'] ?? 0);
                            $prioSedangNom = (float) ($itemSedang['nominal'] ?? $itemSedang['nilai'] ?? $itemSedang['total_anggaran'] ?? 0.0);
                            $prioSedangFmt = $itemSedang['formatted_nominal'] ?? $itemSedang['nominal_formatted'] ?? Format::rupiah($prioSedangNom);

                            $prioRendahJml = (int) ($itemRendah['jumlah'] ?? 0);
                            $prioRendahNom = (float) ($itemRendah['nominal'] ?? $itemRendah['nilai'] ?? $itemRendah['total_anggaran'] ?? 0.0);
                            $prioRendahFmt = $itemRendah['formatted_nominal'] ?? $itemRendah['nominal_formatted'] ?? Format::rupiah($prioRendahNom);

                            $prioBelumJml = (int) ($itemBelum['jumlah'] ?? 0);
                            $prioBelumNom = (float) ($itemBelum['nominal'] ?? $itemBelum['nilai'] ?? $itemBelum['total_anggaran'] ?? 0.0);
                            $prioBelumFmt = $itemBelum['formatted_nominal'] ?? $itemBelum['nominal_formatted'] ?? Format::rupiah($prioBelumNom);

                            $totUsulanPrioritas = $prioTinggiJml + $prioSedangJml + $prioRendahJml + $prioBelumJml;
                            $totNominalPrioritas = $prioTinggiNom + $prioSedangNom + $prioRendahNom + $prioBelumNom;

                            $pctWadirTinggi = $totUsulanPrioritas > 0 ? round(($prioTinggiJml / $totUsulanPrioritas) * 100, 1) : 0;
                            $pctWadirSedang = $totUsulanPrioritas > 0 ? round(($prioSedangJml / $totUsulanPrioritas) * 100, 1) : 0;
                            $pctWadirRendah = $totUsulanPrioritas > 0 ? round(($prioRendahJml / $totUsulanPrioritas) * 100, 1) : 0;
                            $pctWadirBelum = $totUsulanPrioritas > 0 ? round(($prioBelumJml / $totUsulanPrioritas) * 100, 1) : 0;

                            $barisPrioritas = [
                                [
                                    'prioritas' => 'Tinggi',
                                    'badge' => 'red',
                                    'bg' => 'bg-red-50/70',
                                    'border' => 'border-red-200',
                                    'textBadge' => 'text-red-700',
                                    'keterangan' => 'Skor terbobot ≥ 4.00 · Kebutuhan mendesak / IKU wajib',
                                    'jumlah' => $prioTinggiJml,
                                    'persen' => $pctWadirTinggi,
                                    'nominal' => $prioTinggiNom,
                                    'formatted' => $prioTinggiFmt,
                                ],
                                [
                                    'prioritas' => 'Sedang',
                                    'badge' => 'amber',
                                    'bg' => 'bg-amber-50/70',
                                    'border' => 'border-amber-200',
                                    'textBadge' => 'text-amber-700',
                                    'keterangan' => 'Skor terbobot 3.00 – 3.99 · Peningkatan mutu layanan',
                                    'jumlah' => $prioSedangJml,
                                    'persen' => $pctWadirSedang,
                                    'nominal' => $prioSedangNom,
                                    'formatted' => $prioSedangFmt,
                                ],
                                [
                                    'prioritas' => 'Rendah',
                                    'badge' => 'slate',
                                    'bg' => 'bg-slate-50/80',
                                    'border' => 'border-slate-200',
                                    'textBadge' => 'text-slate-700',
                                    'keterangan' => 'Skor terbobot < 3.00 · Dapat ditunda ke tahun berikutnya',
                                    'jumlah' => $prioRendahJml,
                                    'persen' => $pctWadirRendah,
                                    'nominal' => $prioRendahNom,
                                    'formatted' => $prioRendahFmt,
                                ],
                            ];

                            if ($prioBelumJml > 0) {
                                $barisPrioritas[] = [
                                    'prioritas' => 'Belum dinilai',
                                    'badge' => 'slate',
                                    'bg' => 'bg-slate-50/50',
                                    'border' => 'border-slate-200',
                                    'textBadge' => 'text-slate-500',
                                    'keterangan' => 'Belum diverifikasi skor prioritas',
                                    'jumlah' => $prioBelumJml,
                                    'persen' => $pctWadirBelum,
                                    'nominal' => $prioBelumNom,
                                    'formatted' => $prioBelumFmt,
                                ];
                            }
                        @endphp

                        <x-ui.card title="Ringkasan Prioritas Usulan" :description="'Agregasi jumlah usulan dan total nilai anggaran per prioritas yang masuk ke '.($isSpi ? 'SPI' : 'Wadir')">
                            @if ($totUsulanPrioritas === 0)
                                {{-- Empty state jika belum ada usulan atau prioritas --}}
                                <div class="py-8 text-center" id="empty-state-prioritas-{{ $isSpi ? 'spi' : 'wadir' }}">
                                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400 mb-3">
                                        <x-icon name="chart" class="h-6 w-6" />
                                    </div>
                                    <h4 class="text-sm font-semibold text-slate-900">Belum Ada Usulan atau Prioritas</h4>
                                    <p class="mx-auto mt-1 max-w-sm text-xs text-slate-500">
                                        Belum ada data usulan yang dinilai tingkat prioritasnya untuk tahun anggaran {{ $tahun?->tahun ?? $tahunAnggaranAktif?->tahun ?? 'berjalan' }}.
                                    </p>
                                </div>
                            @else
                                <div class="space-y-5">
                                    {{-- Kartu Ringkasan Metrik per Tingkat Prioritas --}}
                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                        @foreach (array_slice($barisPrioritas, 0, 3) as $bp)
                                            <div class="rounded-lg border {{ $bp['border'] }} {{ $bp['bg'] }} p-3.5 space-y-2">
                                                <div class="flex items-center justify-between">
                                                    <x-ui.badge :color="$bp['badge']">{{ $bp['prioritas'] }}</x-ui.badge>
                                                    <span class="text-xs font-semibold tabular-nums {{ $bp['textBadge'] }}">{{ $bp['persen'] }}%</span>
                                                </div>
                                                <div>
                                                    <p class="text-xl font-bold text-slate-900 tabular-nums">
                                                        {{ number_format($bp['jumlah'], 0, ',', '.') }}
                                                        <span class="text-xs font-normal text-slate-500">usulan</span>
                                                    </p>
                                                    <p class="mt-1 text-sm font-semibold text-slate-800 tabular-nums truncate" title="{{ $bp['formatted'] }}">
                                                        {{ $bp['formatted'] }}
                                                    </p>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>

                                    {{-- Tabel Agregasi Jumlah Usulan & Total Nilai Anggaran per Prioritas --}}
                                    <div class="overflow-x-auto rounded-lg border border-slate-200">
                                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                                            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">
                                                <tr>
                                                    <th scope="col" class="px-4 py-3">Tingkat Prioritas</th>
                                                    <th scope="col" class="px-4 py-3 hidden sm:table-cell">Keterangan</th>
                                                    <th scope="col" class="px-4 py-3 text-right">Jumlah Usulan</th>
                                                    <th scope="col" class="px-4 py-3 text-right">Proporsi</th>
                                                    <th scope="col" class="px-4 py-3 text-right">Total Nilai Anggaran</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-slate-100 bg-white">
                                                @foreach ($barisPrioritas as $bp)
                                                    <tr class="transition hover:bg-slate-50/80">
                                                        <td class="px-4 py-3 font-medium text-slate-900">
                                                             <div class="flex items-center gap-2">
                                                                <x-ui.badge :color="$bp['badge']">{{ $bp['prioritas'] }}</x-ui.badge>
                                                            </div>
                                                        </td>
                                                        <td class="px-4 py-3 text-xs text-slate-500 hidden sm:table-cell">
                                                            {{ $bp['keterangan'] }}
                                                        </td>
                                                        <td class="px-4 py-3 text-right tabular-nums font-semibold text-slate-900">
                                                            {{ number_format($bp['jumlah'], 0, ',', '.') }}
                                                        </td>
                                                        <td class="px-4 py-3 text-right tabular-nums text-xs font-medium text-slate-600">
                                                            {{ $bp['persen'] }}%
                                                        </td>
                                                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums font-semibold text-slate-900">
                                                            {{ $bp['formatted'] }}
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                            <tfoot class="border-t-2 border-slate-200 bg-slate-50/90 text-xs font-semibold text-slate-900">
                                                <tr>
                                                    <td colspan="2" class="px-4 py-3 hidden sm:table-cell">Total Akumulasi Prioritas</td>
                                                    <td class="px-4 py-3 sm:hidden">Total</td>
                                                    <td class="px-4 py-3 text-right tabular-nums font-bold">
                                                        {{ number_format($totUsulanPrioritas, 0, ',', '.') }}
                                                    </td>
                                                    <td class="px-4 py-3 text-right tabular-nums">100%</td>
                                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums font-bold text-slate-900">
                                                        {{ Format::rupiah($totNominalPrioritas) }}
                                                    </td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </div>
                            @endif
                        </x-ui.card>
                    @endif

                    {{-- Tabel Rekapitulasi Usulan per Unit Kerja --}}
                    @if ($rekapUnit !== null || $isWadir || $isSpi)
                        @php
                            $itemsRekap = $rekapUnit ?? collect();
                            $hasRekapData = $itemsRekap->isNotEmpty();
                            $totalRekapUsulan = $hasRekapData ? $itemsRekap->sum(fn ($u) => (int) ($u->total_usulan ?? $u->jumlah ?? 0)) : 0;
                            $totalRekapDiproses = $hasRekapData ? $itemsRekap->sum(fn ($u) => (int) ($u->diproses ?? 0)) : 0;
                            $totalRekapDisahkan = $hasRekapData ? $itemsRekap->sum(fn ($u) => (int) ($u->disahkan ?? 0)) : 0;
                            $totalRekapNilai = $hasRekapData ? $itemsRekap->sum(fn ($u) => (float) ($u->total_anggaran ?? $u->nilai ?? 0.0)) : 0.0;
                            $totalRekapPagu = $hasRekapData ? $itemsRekap->sum(fn ($u) => (float) ($u->pagu ?? $u->pagu_unit ?? 0.0)) : 0.0;
                            $adaDataPagu = $hasRekapData && $totalRekapPagu > 0;
                        @endphp

                        <x-ui.card
                            id="rekap-unit-kerja"
                            title="Rekap per unit kerja"
                            :description="$hasRekapData ? 'Rekapitulasi perbandingan usulan, status tindak lanjut, dan total anggaran per unit kerja ('.$itemsRekap->count().' unit)' : 'Rekapitulasi usulan dan tindak lanjut per unit kerja pada tahun anggaran '.($tahun?->tahun ?? $tahunAnggaranAktif?->tahun ?? 'berjalan')"
                            :padding="false"
                        >
                            @if (! $hasRekapData)
                                {{-- Empty State Informatif saat belum ada usulan atau unit tercatat --}}
                                <div class="py-12 px-6 text-center" id="empty-state-rekap-unit" role="status" aria-label="Belum ada usulan per unit kerja">
                                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-slate-100 text-slate-400 mb-3.5">
                                        <x-icon name="building" class="h-7 w-7" />
                                    </div>
                                    <h4 class="text-base font-semibold text-slate-900">Belum Ada Usulan per Unit Kerja</h4>
                                    <p class="mx-auto mt-1.5 max-w-md text-sm text-slate-500">
                                        Tidak ditemukan data usulan kegiatan dari unit kerja pada tahun anggaran {{ $tahun?->tahun ?? $tahunAnggaranAktif?->tahun ?? 'berjalan' }}.
                                        Data rekapitulasi akan terakumulasi secara otomatis setelah unit kerja mengajukan usulan anggaran.
                                    </p>
                                    @if ($tahun && $tahunAktif && $tahun->id !== $tahunAktif->id)
                                        <div class="mt-4">
                                            <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-blue-600 hover:text-blue-800 hover:underline">
                                                <x-icon name="calendar" class="h-3.5 w-3.5" />
                                                Kembali ke tahun anggaran aktif ({{ $tahunAktif->tahun }})
                                            </a>
                                        </div>
                                    @endif
                                </div>
                            @else
                                {{-- Tampilan Tabel Rekapitulasi Responsif --}}
                                <div class="overflow-x-auto">
                                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">
                                            <tr>
                                                <th scope="col" class="px-4 py-3">Nama Unit</th>
                                                @if ($adaDataPagu)
                                                    <th scope="col" class="px-4 py-3 text-right hidden lg:table-cell">Pagu Unit</th>
                                                @endif
                                                <th scope="col" class="px-4 py-3 text-right">Jumlah Usulan</th>
                                                <th scope="col" class="px-4 py-3 text-right hidden sm:table-cell">Diproses</th>
                                                <th scope="col" class="px-4 py-3 text-right hidden sm:table-cell">Disahkan</th>
                                                <th scope="col" class="px-4 py-3 text-right">Total Nilai Anggaran Usulan</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100 bg-white">
                                            @foreach ($itemsRekap as $u)
                                                @php
                                                    $jmlUsulan = (int) ($u->total_usulan ?? $u->jumlah ?? 0);
                                                    $jmlDiproses = (int) ($u->diproses ?? 0);
                                                    $jmlDisahkan = (int) ($u->disahkan ?? 0);
                                                    $nominalAnggaran = (float) ($u->total_anggaran ?? $u->nilai ?? 0.0);
                                                    $nominalPaguUnit = (float) ($u->pagu ?? $u->pagu_unit ?? 0.0);
                                                    $formattedAnggaran = $u->total_anggaran_formatted ?? Format::rupiah($nominalAnggaran);
                                                @endphp
                                                <tr class="transition hover:bg-slate-50/80">
                                                    {{-- Kolom Unit Kerja --}}
                                                    <td class="px-4 py-3">
                                                        <div class="flex items-start gap-2 sm:items-center">
                                                            <span class="inline-flex shrink-0 items-center rounded bg-slate-100 px-2 py-0.5 font-mono text-xs font-semibold text-slate-700">
                                                                {{ $u->kode }}
                                                            </span>
                                                            <div class="min-w-0">
                                                                <span class="font-medium text-slate-900 block truncate sm:inline">{{ $u->nama_unit }}</span>
                                                                {{-- Ringkasan status khusus layar kecil (mobile) saat kolom sm tersembunyi --}}
                                                                <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-slate-500 sm:hidden">
                                                                    <span class="inline-flex items-center gap-1 text-amber-700 bg-amber-50 px-1.5 py-0.5 rounded text-[11px] font-medium">
                                                                        Diproses: {{ number_format($jmlDiproses, 0, ',', '.') }}
                                                                    </span>
                                                                    <span class="inline-flex items-center gap-1 text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded text-[11px] font-medium">
                                                                        Disahkan: {{ number_format($jmlDisahkan, 0, ',', '.') }}
                                                                    </span>
                                                                    @if ($adaDataPagu && $nominalPaguUnit > 0)
                                                                        <span class="text-slate-400 text-[11px]">
                                                                            · Pagu: {{ Format::rupiah($nominalPaguUnit) }}
                                                                        </span>
                                                                    @endif
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>

                                                    {{-- Kolom Pagu Unit (Desktop besar) --}}
                                                    @if ($adaDataPagu)
                                                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-slate-600 hidden lg:table-cell">
                                                            {{ $nominalPaguUnit > 0 ? Format::rupiah($nominalPaguUnit) : '-' }}
                                                        </td>
                                                    @endif

                                                    {{-- Kolom Jumlah Usulan --}}
                                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums font-semibold text-slate-900">
                                                        {{ number_format($jmlUsulan, 0, ',', '.') }}
                                                    </td>

                                                    {{-- Kolom Diproses (Tablet ke atas) --}}
                                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-amber-700 font-medium hidden sm:table-cell">
                                                        {{ number_format($jmlDiproses, 0, ',', '.') }}
                                                    </td>

                                                    {{-- Kolom Disahkan (Tablet ke atas) --}}
                                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums font-medium text-emerald-600 hidden sm:table-cell">
                                                        {{ number_format($jmlDisahkan, 0, ',', '.') }}
                                                    </td>

                                                    {{-- Kolom Total Nilai Anggaran Usulan --}}
                                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums font-semibold text-slate-900">
                                                        {{ $formattedAnggaran }}
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                        <tfoot class="border-t-2 border-slate-200 bg-slate-50/90 text-xs font-semibold text-slate-900">
                                            <tr>
                                                <td class="px-4 py-3">
                                                    <span class="font-bold">Total Seluruh Unit</span>
                                                    <span class="text-slate-500 font-normal sm:hidden block text-[11px]">
                                                        Diproses: {{ number_format($totalRekapDiproses, 0, ',', '.') }} · Disahkan: {{ number_format($totalRekapDisahkan, 0, ',', '.') }}
                                                    </span>
                                                </td>
                                                @if ($adaDataPagu)
                                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-slate-700 hidden lg:table-cell">
                                                        {{ Format::rupiah($totalRekapPagu) }}
                                                    </td>
                                                @endif
                                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums font-bold">
                                                    {{ number_format($totalRekapUsulan, 0, ',', '.') }}
                                                </td>
                                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-amber-700 hidden sm:table-cell">
                                                    {{ number_format($totalRekapDiproses, 0, ',', '.') }}
                                                </td>
                                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-emerald-700 hidden sm:table-cell">
                                                    {{ number_format($totalRekapDisahkan, 0, ',', '.') }}
                                                </td>
                                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums font-bold text-slate-900">
                                                    {{ Format::rupiah($totalRekapNilai) }}
                                                </td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            @endif
                        </x-ui.card>
                    @endif
                </div>

                <div class="min-w-0 space-y-6">
                    {{-- Daftar menunggu tindakan --}}
                    <x-ui.card title="Menunggu Anda" :padding="false">
                        <ul class="divide-y divide-slate-100">
                            @forelse ($menunggu as $u)
                                <li>
                                    <a href="{{ route('usulan.show', $u) }}" class="block px-5 py-3 hover:bg-slate-50">
                                        <p class="truncate text-sm font-medium text-slate-900">{{ $u->judul_kegiatan }}</p>
                                        <p class="mt-0.5 flex items-center gap-2 text-xs text-slate-500">
                                            {{ $u->unit->unit_id }} · {{ $u->submitted_at?->locale('id')->diffForHumans() }}
                                            <span class="ml-auto tabular-nums">{{ Format::rupiah($u->total_rab) }}</span>
                                        </p>
                                    </a>
                                </li>
                            @empty
                                <li class="px-5 py-6 text-center text-sm text-slate-500">Tidak ada yang menunggu.</li>
                            @endforelse
                        </ul>
                        @if ($menunggu->isNotEmpty())
                            <x-slot name="footer">
                                <a href="{{ route('verifikasi.index') }}" class="text-sm font-medium text-blue-700 hover:underline">Buka antrean &rarr;</a>
                            </x-slot>
                        @endif
                    </x-ui.card>

                    {{-- Widget Visualisasi Distribusi Tingkat Prioritas Usulan --}}
                    @if ($distribusiPrioritas !== null)
                        @php
                            $prioTinggi = $distribusiPrioritas['Tinggi'] ?? $distribusiPrioritas['tinggi'] ?? ['jumlah' => 0, 'nilai' => 0.0];
                            $prioSedang = $distribusiPrioritas['Sedang'] ?? $distribusiPrioritas['sedang'] ?? ['jumlah' => 0, 'nilai' => 0.0];
                            $prioRendah = $distribusiPrioritas['Rendah'] ?? $distribusiPrioritas['rendah'] ?? ['jumlah' => 0, 'nilai' => 0.0];
                            $prioBelum  = $distribusiPrioritas['Belum'] ?? $distribusiPrioritas['belum'] ?? ['jumlah' => 0, 'nilai' => 0.0];

                            $totalUsulanPrio = ($prioTinggi['jumlah'] ?? 0) + ($prioSedang['jumlah'] ?? 0) + ($prioRendah['jumlah'] ?? 0) + ($prioBelum['jumlah'] ?? 0);
                            $totalNilaiPrio  = ($prioTinggi['nilai'] ?? 0) + ($prioSedang['nilai'] ?? 0) + ($prioRendah['nilai'] ?? 0) + ($prioBelum['nilai'] ?? 0);

                            $pctTinggi = $totalUsulanPrio > 0 ? round((($prioTinggi['jumlah'] ?? 0) / $totalUsulanPrio) * 100, 1) : 0;
                            $pctSedang = $totalUsulanPrio > 0 ? round((($prioSedang['jumlah'] ?? 0) / $totalUsulanPrio) * 100, 1) : 0;
                            $pctRendah = $totalUsulanPrio > 0 ? round((($prioRendah['jumlah'] ?? 0) / $totalUsulanPrio) * 100, 1) : 0;
                            $pctBelum  = $totalUsulanPrio > 0 ? round((($prioBelum['jumlah'] ?? 0) / $totalUsulanPrio) * 100, 1) : 0;

                            $daftarPrioritasVisual = [
                                [
                                    'kunci' => 'Tinggi',
                                    'label' => 'Tinggi',
                                    'badge' => 'red',
                                    'barColor' => 'bg-red-500',
                                    'ringColor' => 'border-red-200',
                                    'bgLight' => 'bg-red-50/60',
                                    'textPersen' => 'text-red-700',
                                    'jumlah' => $prioTinggi['jumlah'] ?? 0,
                                    'nilai' => $prioTinggi['nilai'] ?? 0,
                                    'persen' => $pctTinggi,
                                    'deskripsi' => 'Skor terbobot ≥ 4.00 · Kebutuhan mendesak / IKU wajib',
                                ],
                                [
                                    'kunci' => 'Sedang',
                                    'label' => 'Sedang',
                                    'badge' => 'amber',
                                    'barColor' => 'bg-amber-500',
                                    'ringColor' => 'border-amber-200',
                                    'bgLight' => 'bg-amber-50/60',
                                    'textPersen' => 'text-amber-700',
                                    'jumlah' => $prioSedang['jumlah'] ?? 0,
                                    'nilai' => $prioSedang['nilai'] ?? 0,
                                    'persen' => $pctSedang,
                                    'deskripsi' => 'Skor terbobot 3.00 – 3.99 · Peningkatan mutu layanan',
                                ],
                                [
                                    'kunci' => 'Rendah',
                                    'label' => 'Rendah',
                                    'badge' => 'slate',
                                    'barColor' => 'bg-slate-400',
                                    'ringColor' => 'border-slate-200',
                                    'bgLight' => 'bg-slate-50/80',
                                    'textPersen' => 'text-slate-700',
                                    'jumlah' => $prioRendah['jumlah'] ?? 0,
                                    'nilai' => $prioRendah['nilai'] ?? 0,
                                    'persen' => $pctRendah,
                                    'deskripsi' => 'Skor terbobot < 3.00 · Dapat ditunda ke tahun berikutnya',
                                ],
                            ];

                            if (($prioBelum['jumlah'] ?? 0) > 0) {
                                $daftarPrioritasVisual[] = [
                                    'kunci' => 'Belum',
                                    'label' => 'Belum dinilai',
                                    'badge' => 'slate',
                                    'barColor' => 'bg-slate-300',
                                    'ringColor' => 'border-slate-200',
                                    'bgLight' => 'bg-slate-50/50',
                                    'textPersen' => 'text-slate-500',
                                    'jumlah' => $prioBelum['jumlah'] ?? 0,
                                    'nilai' => $prioBelum['nilai'] ?? 0,
                                    'persen' => $pctBelum,
                                    'deskripsi' => 'Belum dilakukan verifikasi skor prioritas',
                                ];
                            }
                        @endphp

                        <x-ui.card title="Berdasarkan prioritas" description="Visualisasi distribusi dan persentase usulan berdasarkan tingkat prioritas (tinggi, sedang, rendah)">
                            @if ($totalUsulanPrio === 0)
                                <div class="py-6 text-center">
                                    <x-icon name="chart" class="mx-auto h-8 w-8 text-slate-300" />
                                    <p class="mt-2 text-sm text-slate-500">Belum ada usulan yang diprioritaskan.</p>
                                    <p class="text-xs text-slate-400">Distribusi tingkat prioritas akan tampil setelah usulan dinilai.</p>
                                </div>
                            @else
                                <div class="space-y-4">
                                    {{-- Bar Visualisasi Stacked Persentase Prioritas --}}
                                    <div class="space-y-1.5">
                                        <div class="flex items-center justify-between text-xs text-slate-600">
                                            <span class="font-medium">Distribusi Proporsi Prioritas</span>
                                            <span class="tabular-nums font-semibold text-slate-900">{{ number_format($totalUsulanPrio, 0, ',', '.') }} usulan</span>
                                        </div>
                                        <div class="flex h-3.5 w-full overflow-hidden rounded-full bg-slate-100 p-0.5 shadow-inner" role="img" aria-label="Visualisasi persentase prioritas usulan">
                                            @if ($pctTinggi > 0)
                                                <div class="h-full bg-red-500 first:rounded-l-full last:rounded-r-full transition-all duration-300" style="width: {{ $pctTinggi }}%" title="Tinggi: {{ $pctTinggi }}% ({{ $prioTinggi['jumlah'] }} usulan)"></div>
                                            @endif
                                            @if ($pctSedang > 0)
                                                <div class="h-full bg-amber-500 first:rounded-l-full last:rounded-r-full transition-all duration-300" style="width: {{ $pctSedang }}%" title="Sedang: {{ $pctSedang }}% ({{ $prioSedang['jumlah'] }} usulan)"></div>
                                            @endif
                                            @if ($pctRendah > 0)
                                                <div class="h-full bg-slate-400 first:rounded-l-full last:rounded-r-full transition-all duration-300" style="width: {{ $pctRendah }}%" title="Rendah: {{ $pctRendah }}% ({{ $prioRendah['jumlah'] }} usulan)"></div>
                                            @endif
                                            @if ($pctBelum > 0)
                                                <div class="h-full bg-slate-300 first:rounded-l-full last:rounded-r-full transition-all duration-300" style="width: {{ $pctBelum }}%" title="Belum: {{ $pctBelum }}% ({{ $prioBelum['jumlah'] }} usulan)"></div>
                                            @endif
                                        </div>
                                    </div>

                                    {{-- Daftar Visual Tingkat Prioritas (Tinggi, Sedang, Rendah) yang merender data distribusiPrioritas --}}
                                    <div class="space-y-2.5">
                                        @foreach ($daftarPrioritasVisual as $item)
                                            @continue($item['kunci'] === 'Belum' && ! $item['jumlah'])
                                            <div class="rounded-lg border {{ $item['ringColor'] }} {{ $item['bgLight'] }} p-3 transition hover:shadow-sm">
                                                <div class="flex items-center justify-between gap-2">
                                                    <div class="flex items-center gap-2">
                                                        <x-ui.badge :color="$item['badge']">{{ $item['label'] }}</x-ui.badge>
                                                        <span class="text-xs font-semibold tabular-nums {{ $item['textPersen'] }}">
                                                            {{ $item['persen'] }}%
                                                        </span>
                                                    </div>
                                                    <div class="text-right tabular-nums">
                                                        <span class="text-sm font-bold text-slate-900">{{ number_format($item['jumlah'], 0, ',', '.') }}</span>
                                                        <span class="text-xs text-slate-500">usulan</span>
                                                    </div>
                                                </div>

                                                {{-- Mini progress bar per prioritas --}}
                                                <div class="mt-2 flex items-center gap-2">
                                                    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-200/80">
                                                        <div class="h-full {{ $item['barColor'] }} rounded-full" style="width: {{ $item['persen'] }}%"></div>
                                                    </div>
                                                    <span class="whitespace-nowrap text-xs font-medium tabular-nums text-slate-600">
                                                        {{ Format::rupiah($item['nilai']) }}
                                                    </span>
                                                </div>

                                                <p class="mt-1.5 text-[11px] text-slate-500">{{ $item['deskripsi'] }}</p>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </x-ui.card>
                    @endif
                </div>
            </div>

                </div>
            </div>
        @endif

    </div>
</x-app-layout>
