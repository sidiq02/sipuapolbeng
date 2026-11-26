@props([
    'tren' => null,
    'judulUsulan' => 'Diusulkan',
    'paguData' => null,
    'totalAnggaran' => null,
    'unit' => null,
    'tahun' => null,
    'mode' => null,
])

@php
    use App\Support\Format;

    // Tentukan mode: apakah grafik pagu unit kerja atau tren tahunan
    $isPaguUnit = $mode === 'unit'
        || $paguData !== null
        || $attributes->has('pagu-data')
        || ($tren === null && $totalAnggaran !== null);

    // Ekstraksi nilai alokasi pagu
    $alokasiPagu = 0.0;
    if ($paguData) {
        if (is_numeric($paguData)) {
            $alokasiPagu = (float) $paguData;
        } elseif (is_array($paguData)) {
            $alokasiPagu = (float) ($paguData['nominal'] ?? $paguData['alokasi'] ?? $paguData['pagu'] ?? 0);
        } elseif (is_object($paguData)) {
            $alokasiPagu = (float) ($paguData->nominal ?? $paguData->alokasi ?? $paguData->pagu ?? 0);
        }
    }

    // Ekstraksi pagu terpakai (akumulasi RAB usulan unit)
    $paguTerpakai = 0.0;
    if ($paguData && is_object($paguData) && isset($paguData->terpakai)) {
        $paguTerpakai = (float) $paguData->terpakai;
    } elseif ($paguData && is_array($paguData) && isset($paguData['terpakai'])) {
        $paguTerpakai = (float) $paguData['terpakai'];
    } elseif ($totalAnggaran !== null) {
        $paguTerpakai = (float) $totalAnggaran;
    } elseif ($paguData && is_object($paguData) && isset($paguData->unit_id, $paguData->tahun_id)) {
        $paguTerpakai = (float) (\App\Models\PaguUnit::ringkasanSisa($paguData->unit_id, $paguData->tahun_id)['terpakai'] ?? 0);
    }

    // Ekstraksi sisa pagu
    $sisaPagu = 0.0;
    if ($paguData && is_object($paguData) && isset($paguData->sisa)) {
        $sisaPagu = (float) $paguData->sisa;
    } elseif ($paguData && is_array($paguData) && isset($paguData['sisa'])) {
        $sisaPagu = (float) $paguData['sisa'];
    } else {
        $sisaPagu = $alokasiPagu > 0 ? max(0, $alokasiPagu - $paguTerpakai) : 0;
    }

    $persenTerpakai = $alokasiPagu > 0 ? min(100, round(($paguTerpakai / $alokasiPagu) * 100, 1)) : 0;
    $persenSisa = $alokasiPagu > 0 ? max(0, round(100 - ($paguTerpakai / $alokasiPagu) * 100, 1)) : 0;
    $melebihiPagu = $alokasiPagu > 0 && $paguTerpakai > $alokasiPagu;

    $namaUnit = $unit?->nama_unit ?? (is_string($unit) ? $unit : 'Unit Kerja');
    $tahunTeks = $tahun?->tahun ?? (is_numeric($tahun) ? $tahun : date('Y'));
@endphp

@if ($isPaguUnit)
    {{-- ==================== MODE GRAFIK PAGU UNIT KERJA ==================== --}}
    <x-ui.card
        title="Visualisasi Pagu Anggaran Unit Kerja"
        description="Grafik perbandingan alokasi pagu, pagu terpakai, dan sisa anggaran unit kerja tahun {{ $tahunTeks }}."
    >
        @if ($alokasiPagu <= 0 && $paguTerpakai <= 0)
            {{-- Empty State: belum ada data pagu dan usulan --}}
            <div class="py-10 px-4 text-center">
                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-500 mb-3">
                    <x-icon name="chart" class="h-6 w-6" />
                </div>
                <h4 class="text-sm font-semibold text-slate-900">Data Pagu Anggaran Belum Tersedia</h4>
                <p class="mt-1 text-xs text-slate-500 max-w-md mx-auto">
                    Alokasi pagu anggaran untuk unit kerja <strong class="text-slate-700">{{ $namaUnit }}</strong> pada tahun {{ $tahunTeks }} belum ditentukan oleh Admin atau belum ada usulan anggaran yang dibuat.
                </p>
            </div>
        @else
            {{-- 3 Kartu Metrik Ringkasan Responsif --}}
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 mb-6">
                {{-- Alokasi Pagu --}}
                <div class="rounded-xl border border-blue-100 bg-blue-50/50 p-4 transition duration-150 hover:shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-blue-700">Alokasi Pagu</span>
                        <span class="h-2.5 w-2.5 rounded-full bg-blue-500"></span>
                    </div>
                    <p class="mt-2 text-xl font-bold text-slate-900 tabular-nums sm:text-2xl">
                        {{ Format::rupiah($alokasiPagu) }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500">
                        {{ $alokasiPagu > 0 ? 'Pagu unit tahun anggaran '.$tahunTeks : 'Pagu belum ditetapkan / fleksibel' }}
                    </p>
                </div>

                {{-- Pagu Terpakai --}}
                <div class="rounded-xl border border-amber-100 bg-amber-50/50 p-4 transition duration-150 hover:shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-amber-700">Pagu Terpakai</span>
                        <span class="h-2.5 w-2.5 rounded-full bg-amber-500"></span>
                    </div>
                    <p class="mt-2 text-xl font-bold text-slate-900 tabular-nums sm:text-2xl">
                        {{ Format::rupiah($paguTerpakai) }}
                    </p>
                    <div class="mt-1 flex items-center justify-between text-xs text-slate-500">
                        <span>Total usulan belanja</span>
                        @if ($alokasiPagu > 0)
                            <span class="font-semibold text-amber-700">{{ $persenTerpakai }}%</span>
                        @endif
                    </div>
                </div>

                {{-- Sisa Pagu --}}
                <div @class([
                    'rounded-xl border p-4 transition duration-150 hover:shadow-sm',
                    'border-emerald-100 bg-emerald-50/50' => ! $melebihiPagu,
                    'border-red-100 bg-red-50/50' => $melebihiPagu,
                ])>
                    <div class="flex items-center justify-between">
                        <span @class([
                            'text-xs font-semibold uppercase tracking-wider',
                            'text-emerald-700' => ! $melebihiPagu,
                            'text-red-700' => $melebihiPagu,
                        ])>
                            {{ $melebihiPagu ? 'Defisit Pagu' : 'Sisa Pagu' }}
                        </span>
                        <span @class([
                            'h-2.5 w-2.5 rounded-full',
                            'bg-emerald-500' => ! $melebihiPagu,
                            'bg-red-500' => $melebihiPagu,
                        ])></span>
                    </div>
                    <p @class([
                        'mt-2 text-xl font-bold tabular-nums sm:text-2xl',
                        'text-slate-900' => ! $melebihiPagu,
                        'text-red-700' => $melebihiPagu,
                    ])>
                        {{ Format::rupiah($sisaPagu) }}
                    </p>
                    <div class="mt-1 flex items-center justify-between text-xs text-slate-500">
                        <span>{{ $melebihiPagu ? 'Melebihi alokasi unit' : 'Anggaran tersedia' }}</span>
                        @if ($alokasiPagu > 0)
                            <span @class(['font-semibold', 'text-emerald-700' => ! $melebihiPagu, 'text-red-700' => $melebihiPagu])>
                                {{ $persenSisa }}%
                            </span>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Progress bar tingkat serapan pagu anggaran --}}
            @if ($alokasiPagu > 0)
                <div class="mb-6 rounded-lg bg-slate-50 p-3.5 border border-slate-100">
                    <div class="flex items-center justify-between text-xs font-medium text-slate-700 mb-1.5">
                        <span class="flex items-center gap-1.5">
                            <span class="inline-block h-2 w-2 rounded-full {{ $melebihiPagu ? 'bg-red-500' : 'bg-blue-600' }}"></span>
                            Tingkat Penyerapan Anggaran Unit Kerja
                        </span>
                        <span class="tabular-nums font-bold {{ $melebihiPagu ? 'text-red-600' : 'text-slate-900' }}">
                            {{ $persenTerpakai }}%
                        </span>
                    </div>
                    <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-200">
                        <div
                            class="h-full rounded-full transition-all duration-500 {{ $melebihiPagu ? 'bg-red-500' : ($persenTerpakai > 80 ? 'bg-amber-500' : 'bg-blue-600') }}"
                            style="width: {{ min(100, $persenTerpakai) }}%"
                            role="progressbar"
                            aria-valuenow="{{ $persenTerpakai }}"
                            aria-valuemin="0"
                            aria-valuemax="100"
                        ></div>
                    </div>
                </div>
            @endif

            {{-- Visualisasi Grafik Responsif Chart.js --}}
            <div
                class="relative h-64 sm:h-72 w-full"
                x-data="{
                    loading: true,
                    error: false,
                    data: {
                        alokasi: {{ (float) $alokasiPagu }},
                        terpakai: {{ (float) $paguTerpakai }},
                        sisa: {{ (float) $sisaPagu }}
                    },
                    async init() {
                        try {
                            const Chart = await window.loadChart();
                            const rp = (v) => 'Rp ' + Number(v).toLocaleString('id-ID');
                            const singkat = (v) => {
                                if (v >= 1e9) return (v / 1e9).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' M';
                                if (v >= 1e6) return (v / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 0 }) + ' jt';
                                return v.toLocaleString('id-ID');
                            };

                            new Chart(this.$refs.canvas, {
                                type: 'bar',
                                data: {
                                    labels: ['Alokasi Pagu', 'Pagu Terpakai', 'Sisa Pagu'],
                                    datasets: [{
                                        label: 'Nominal (Rp)',
                                        data: [this.data.alokasi, this.data.terpakai, this.data.sisa],
                                        backgroundColor: [
                                            'rgba(59, 130, 246, 0.85)',
                                            'rgba(245, 158, 11, 0.85)',
                                            'rgba(16, 185, 129, 0.85)',
                                        ],
                                        borderColor: [
                                            'rgb(37, 99, 235)',
                                            'rgb(217, 119, 6)',
                                            'rgb(5, 150, 105)',
                                        ],
                                        borderWidth: 1.5,
                                        borderRadius: 6,
                                        maxBarThickness: 56,
                                    }],
                                },
                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    plugins: {
                                        legend: {
                                            display: false,
                                        },
                                        tooltip: {
                                            callbacks: {
                                                label: (c) => `${c.label || c.dataset.label}: ${rp(c.raw)}`,
                                            },
                                        },
                                    },
                                    scales: {
                                        y: {
                                            beginAtZero: true,
                                            ticks: { callback: singkat },
                                            grid: { color: '#f1f5f9' },
                                        },
                                        x: {
                                            grid: { display: false },
                                        },
                                    },
                                },
                            });
                            this.loading = false;
                        } catch (e) {
                            console.error('Gagal merender grafik pagu unit:', e);
                            this.loading = false;
                            this.error = true;
                        }
                    }
                }"
            >
                {{-- Loading / Skeleton State --}}
                <div x-show="loading" class="flex h-full w-full flex-col justify-end space-y-4 pb-4 animate-pulse">
                    <div class="flex h-48 items-end justify-around gap-6 px-4">
                        <div class="w-1/4 h-5/6 rounded-t-md bg-slate-200"></div>
                        <div class="w-1/4 h-3/6 rounded-t-md bg-slate-200"></div>
                        <div class="w-1/4 h-2/6 rounded-t-md bg-slate-200"></div>
                    </div>
                    <div class="h-4 w-full rounded bg-slate-200"></div>
                </div>

                {{-- Error State --}}
                <div x-show="error" x-cloak class="flex h-full w-full items-center justify-center rounded-lg border border-red-200 bg-red-50 p-4 text-center">
                    <div>
                        <p class="text-sm font-medium text-red-800">Visualisasi grafik tidak dapat dimuat</p>
                        <p class="mt-1 text-xs text-red-600">Rincian data nominal pagu unit tetap dapat dilihat pada kartu ringkasan di atas.</p>
                    </div>
                </div>

                {{-- Canvas --}}
                <canvas x-ref="canvas" x-show="!loading && !error" role="img" aria-label="Grafik perbandingan alokasi pagu, pagu terpakai, dan sisa pagu unit kerja"></canvas>
            </div>

            {{-- Aksesibilitas: Alternatif teks untuk pembaca layar & cetak --}}
            <div class="sr-only">
                <table>
                    <caption>Perbandingan Pagu Anggaran Unit Kerja {{ $namaUnit }}</caption>
                    <thead>
                        <tr><th>Kategori</th><th>Nominal</th><th>Persentase</th></tr>
                    </thead>
                    <tbody>
                        <tr><td>Alokasi Pagu</td><td>{{ Format::rupiah($alokasiPagu) }}</td><td>100%</td></tr>
                        <tr><td>Pagu Terpakai</td><td>{{ Format::rupiah($paguTerpakai) }}</td><td>{{ $persenTerpakai }}%</td></tr>
                        <tr><td>Sisa Pagu</td><td>{{ Format::rupiah($sisaPagu) }}</td><td>{{ $persenSisa }}%</td></tr>
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>
@else
    {{-- ==================== MODE GRAFIK TREN PAGU TAHUNAN ==================== --}}
    {{--
        US-27 Grafik pagu anggaran tahunan.
        Batang: nilai diusulkan dan disahkan; garis: pagu institusi (jika diisi Admin).
    --}}
    <x-ui.card title="Pagu dan usulan per tahun" description="Garis = pagu institusi. Batang = nilai usulan (tidak termasuk yang ditolak) dan yang disahkan.">
        @if (empty($tren) || $tren->isEmpty())
            <p class="py-8 text-center text-sm text-slate-500">Belum ada data pagu atau usulan yang diajukan.</p>
        @else
            <div class="relative h-64"
                x-data="{
                    loading: true,
                    error: false,
                    data: @js($tren),
                    async init() {
                        try {
                            const Chart = await window.loadChart();
                            const rp = (v) => 'Rp ' + Number(v).toLocaleString('id-ID');
                            const singkat = (v) => v >= 1e9 ? (v / 1e9).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' M'
                                : v >= 1e6 ? (v / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 0 }) + ' jt' : v.toLocaleString('id-ID');
                            new Chart(this.$refs.canvas, {
                                data: {
                                    labels: this.data.map(r => r.tahun),
                                    datasets: [
                                        { type: 'line', label: 'Pagu', data: this.data.map(r => r.pagu), borderColor: '#0f172a', backgroundColor: '#0f172a', borderWidth: 2, pointRadius: 3, spanGaps: true, order: 0 },
                                        { type: 'bar', label: @js($judulUsulan), data: this.data.map(r => r.diusulkan), backgroundColor: '#93c5fd', borderRadius: 4, order: 1 },
                                        { type: 'bar', label: 'Disahkan', data: this.data.map(r => r.disahkan), backgroundColor: '#2563eb', borderRadius: 4, order: 1 },
                                    ],
                                },
                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    interaction: { mode: 'index', intersect: false },
                                    plugins: {
                                        legend: { position: 'bottom', labels: { boxWidth: 12, usePointStyle: true } },
                                        tooltip: { callbacks: { label: (c) => `${c.dataset.label}: ${c.raw === null ? '—' : rp(c.raw)}` } },
                                    },
                                    scales: {
                                        y: { beginAtZero: true, ticks: { callback: singkat }, grid: { color: '#f1f5f9' } },
                                        x: { grid: { display: false } },
                                    },
                                },
                            });
                            this.loading = false;
                        } catch (e) {
                            console.error('Gagal memuat grafik tren:', e);
                            this.loading = false;
                            this.error = true;
                        }
                    },
                }">
                {{-- Skeleton / Loading State --}}
                <div x-show="loading" class="flex h-full w-full flex-col justify-end space-y-4 pb-4 animate-pulse">
                    <div class="flex h-48 items-end justify-around gap-6 px-4">
                        <div class="w-1/4 h-5/6 rounded-t-md bg-slate-200"></div>
                        <div class="w-1/4 h-3/6 rounded-t-md bg-slate-200"></div>
                        <div class="w-1/4 h-4/6 rounded-t-md bg-slate-200"></div>
                    </div>
                    <div class="h-4 w-full rounded bg-slate-200"></div>
                </div>

                {{-- Error State --}}
                <div x-show="error" x-cloak class="flex h-full w-full items-center justify-center rounded-lg border border-red-200 bg-red-50 p-4 text-center">
                    <div>
                        <p class="text-sm font-medium text-red-800">Visualisasi grafik tidak dapat dimuat</p>
                        <p class="mt-1 text-xs text-red-600">Silakan muat ulang halaman.</p>
                    </div>
                </div>

                <canvas x-ref="canvas" x-show="!loading && !error" role="img" aria-label="Grafik pagu dan nilai usulan per tahun"></canvas>
            </div>

            {{-- Alternatif teks untuk pembaca layar & cetak --}}
            <div class="sr-only">
                <table>
                    <caption>Pagu dan usulan per tahun</caption>
                    <tr><th>Tahun</th><th>Pagu</th><th>{{ $judulUsulan }}</th><th>Disahkan</th></tr>
                    @foreach ($tren as $r)
                        <tr>
                            <td>{{ $r['tahun'] }}</td>
                            <td>{{ $r['pagu'] !== null ? \App\Support\Format::rupiah($r['pagu']) : '—' }}</td>
                            <td>{{ \App\Support\Format::rupiah($r['diusulkan']) }}</td>
                            <td>{{ \App\Support\Format::rupiah($r['disahkan']) }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        @endif
    </x-ui.card>
@endif
