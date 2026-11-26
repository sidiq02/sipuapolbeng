@php
    use App\Models\Usulan;
    use App\Support\Format;

    $isAdmin = $user->isAdmin();

    $aksen = [
        'blue' => 'before:bg-blue-500', 'amber' => 'before:bg-amber-500', 'green' => 'before:bg-emerald-500',
        'red' => 'before:bg-red-500', 'slate' => 'before:bg-slate-300',
    ];
    $perStatus = $perStatus ?? collect();
    $statusTampil = $perStatus->filter(fn ($s) => $s['jumlah'] > 0);
    $totalJumlah = max(1, $perStatus->sum('jumlah'));
    $warnaStatus = ['slate' => 'bg-slate-400', 'blue' => 'bg-blue-500', 'amber' => 'bg-amber-500', 'green' => 'bg-emerald-500', 'red' => 'bg-red-500'];
@endphp

<x-app-layout>
    <x-slot name="title">Dashboard {{ $isAdmin ? 'Administrator' : 'Verifikator' }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center gap-2">
            <h1 class="text-base font-semibold text-slate-900">{{ $isAdmin ? 'Dashboard Administrator' : 'Dashboard Verifikator' }}</h1>
            <x-ui.badge :color="$isAdmin ? 'slate' : 'violet'">Peran: {{ $user->roleLabel() }}</x-ui.badge>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">

        @if ($isAdmin)
            {{-- ===================== Dashboard Administrator (US-26) ===================== --}}
            <div class="flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-700">
                <x-icon name="user" class="h-4 w-4 shrink-0" />
                <p>
                    Anda masuk sebagai <strong>{{ $user->roleLabel() }}</strong> —
                    tampilan ini adalah <strong>Dashboard Administrator</strong>.
                </p>
            </div>

            <section>
                <p class="text-sm text-slate-500">Selamat datang,</p>
                <h2 class="text-2xl font-semibold tracking-tight text-slate-900">{{ $user->name }}</h2>
                <p class="mt-1 text-sm text-slate-600">
                    Administrator · Tahun anggaran aktif:
                    <span class="font-medium text-slate-900">{{ $tahunAktif->tahun ?? 'belum ditetapkan' }}</span>
                    @unless ($tahunAktif)
                        · <a href="{{ route('tahun.index') }}" class="font-medium text-blue-700 hover:underline">Atur sekarang</a>
                    @endunless
                </p>
            </section>

            @php
                // Fallback defensif bila data statistik tidak terdefinisi
                $statUserVal = isset($jumlahUser) && is_numeric($jumlahUser)
                    ? (int) $jumlahUser
                    : (isset($totalUser) && is_numeric($totalUser)
                        ? (int) $totalUser
                        : (isset($jumlahPengguna) && is_numeric($jumlahPengguna)
                            ? (int) $jumlahPengguna
                            : (isset($stats[0]['value']) && is_numeric($stats[0]['value']) ? (int) $stats[0]['value'] : 0)));

                $statUnitVal = isset($jumlahUnit) && is_numeric($jumlahUnit)
                    ? (int) $jumlahUnit
                    : (isset($totalUnit) && is_numeric($totalUnit)
                        ? (int) $totalUnit
                        : (isset($jumlahUnitKerja) && is_numeric($jumlahUnitKerja)
                            ? (int) $jumlahUnitKerja
                            : (isset($stats[1]['value']) && is_numeric($stats[1]['value']) ? (int) $stats[1]['value'] : 0)));

                $statIkuVal = isset($jumlahIku) && is_numeric($jumlahIku)
                    ? (int) $jumlahIku
                    : (isset($totalIku) && is_numeric($totalIku)
                        ? (int) $totalIku
                        : (isset($stats[2]['value']) && is_numeric($stats[2]['value']) ? (int) $stats[2]['value'] : 0));

                $subUser = !empty($stats[0]['sub']) ? $stats[0]['sub'] : 'Pengguna terdaftar di sistem';
                $subUnit = !empty($stats[1]['sub']) ? $stats[1]['sub'] : 'Unit kerja terdaftar';
                $subIku = !empty($stats[2]['sub']) ? $stats[2]['sub'] : 'Indikator kinerja utama';

                $kartuStatistik = [
                    [
                        'label' => 'Jumlah User',
                        'sublabel' => 'Pengguna',
                        'value' => max(0, $statUserVal),
                        'route' => 'users.index',
                        'icon' => 'users',
                        'icon_bg' => 'bg-blue-50 text-blue-600 group-hover:bg-blue-100',
                        'border_hover' => 'hover:border-blue-300',
                        'sub' => $subUser,
                        'empty_sub' => 'Belum ada pengguna terdaftar',
                    ],
                    [
                        'label' => 'Jumlah Unit Kerja',
                        'sublabel' => 'Unit kerja',
                        'value' => max(0, $statUnitVal),
                        'route' => 'unit.index',
                        'icon' => 'building',
                        'icon_bg' => 'bg-emerald-50 text-emerald-600 group-hover:bg-emerald-100',
                        'border_hover' => 'hover:border-emerald-300',
                        'sub' => $subUnit,
                        'empty_sub' => 'Belum ada unit kerja terdaftar',
                    ],
                    [
                        'label' => 'Jumlah IKU',
                        'sublabel' => 'Indikator Kinerja Utama (IKU)',
                        'value' => max(0, $statIkuVal),
                        'route' => 'iku.index',
                        'icon' => 'target',
                        'icon_bg' => 'bg-amber-50 text-amber-600 group-hover:bg-amber-100',
                        'border_hover' => 'hover:border-amber-300',
                        'sub' => $subIku,
                        'empty_sub' => 'Belum ada IKU terdaftar',
                    ],
                ];
            @endphp

            <section aria-label="Ringkasan Statistik" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($kartuStatistik as $card)
                    <a href="{{ route($card['route']) }}"
                        class="group relative flex min-h-[140px] flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white p-5 transition duration-150 hover:shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 {{ $card['border_hover'] }}">
                        <div>
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <p class="text-sm font-semibold text-slate-700 group-hover:text-slate-900">{{ $card['label'] }}</p>
                                    <p class="text-xs text-slate-400">{{ $card['sublabel'] }}</p>
                                </div>
                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg {{ $card['icon_bg'] }} transition">
                                    <x-icon :name="$card['icon']" class="h-5 w-5" />
                                </div>
                            </div>

                            <div class="mt-4 flex items-baseline justify-between gap-2">
                                <p class="text-3xl font-semibold tabular-nums {{ $card['value'] === 0 ? 'text-slate-500' : 'text-slate-900' }}">
                                    {{ number_format($card['value'], 0, ',', '.') }}
                                </p>
                                @if ($card['value'] === 0)
                                    <x-ui.badge color="slate">0 data</x-ui.badge>
                                @endif
                            </div>
                        </div>

                        <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-3 text-xs">
                            @if ($card['value'] === 0)
                                <span class="italic text-slate-400">{{ $card['empty_sub'] }}</span>
                                <span class="font-medium text-blue-600 group-hover:underline">Tambah data &rarr;</span>
                            @else
                                <span class="truncate text-slate-500">{{ $card['sub'] }}</span>
                                <span class="font-medium text-blue-600 group-hover:underline">Kelola &rarr;</span>
                            @endif
                        </div>
                    </a>
                @endforeach
            </section>

            <x-ui.card title="Pengguna per peran" :description="$jumlahUsulan.' usulan tercatat di sistem.'">
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    @foreach (\App\Models\User::ROLES as $kode => $label)
                        <a href="{{ route('users.index', ['role' => $kode]) }}" class="rounded-lg bg-slate-50 px-3 py-2.5 hover:bg-slate-100">
                            <p class="text-xs text-slate-500">{{ $label }}</p>
                            <p class="text-lg font-semibold tabular-nums text-slate-900">{{ $perPeran[$kode] ?? 0 }}</p>
                        </a>
                    @endforeach
                </div>
            </x-ui.card>
        @else
            {{-- ===================== Dashboard Verifikator (US-29 s.d. US-32) ===================== --}}
            <div class="flex items-center gap-2 rounded-lg border border-violet-200 bg-violet-50 px-3 py-2 text-sm text-violet-800">
                <x-icon name="user" class="h-4 w-4 shrink-0" />
                <p>
                    Anda masuk sebagai <strong>{{ $user->roleLabel() }}</strong> —
                    tampilan ini adalah <strong>Dashboard Verifikator</strong>.
                </p>
            </div>

            <section class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-sm text-slate-500">Selamat datang,</p>
                    <h2 class="text-2xl font-semibold tracking-tight text-slate-900">{{ $user->name }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ $user->roleLabel() }}@if ($user->unit) · {{ $user->unit->nama_unit }}@endif</p>
                </div>
                @isset($tahunOptions)
                    <form method="GET" class="flex items-center gap-2">
                        <label for="tahun" class="text-sm text-slate-500">Tahun anggaran</label>
                        <x-ui.select name="tahun" :options="$tahunOptions" :value="$tahun?->id" class="w-28" onchange="this.form.submit()" />
                        <noscript><x-ui.button type="submit" variant="secondary">Tampilkan</x-ui.button></noscript>
                    </form>
                @endisset
            </section>

            @if (($tahun ?? null) && ($tahunAktif ?? null) && $tahun->id !== $tahunAktif->id)
                <p class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600">
                    Menampilkan data tahun {{ $tahun->tahun }}. Tahun anggaran aktif: {{ $tahunAktif->tahun }}.
                    <a href="{{ route('dashboard') }}" class="font-medium text-blue-700 hover:underline">Kembali ke tahun aktif</a>
                </p>
            @endif

            {{-- KPI --}}
            @if (! empty($kpi))
                <section @class(["grid grid-cols-2 gap-3 md:grid-cols-3", "xl:grid-cols-5" => count($kpi) === 5, "xl:grid-cols-6" => count($kpi) === 6])>
                    @foreach ($kpi as $k)
                        @php($tag = $k['link'] ? 'a' : 'div')
                        <{{ $tag }} @if ($k['link']) href="{{ $k['link'] }}" @endif
                            class="relative overflow-hidden rounded-xl border border-slate-200 bg-white px-4 py-3.5 before:absolute before:inset-y-0 before:left-0 before:w-1 {{ $aksen[$k['warna']] }} {{ $k['link'] ? 'transition hover:border-slate-300 hover:shadow-sm' : '' }}">
                            <p class="text-xs font-medium text-slate-500">{{ $k['label'] }}</p>
                            <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ number_format($k['jumlah'], 0, ',', '.') }}</p>
                            <p class="truncate text-xs tabular-nums text-slate-500">{{ Format::rupiah($k['nilai']) }}</p>
                        </{{ $tag }}>
                    @endforeach
                </section>
            @endif

            <div class="grid gap-6 lg:grid-cols-3">
                <div class="min-w-0 space-y-6 lg:col-span-2">
                    {{-- Sebaran status --}}
                    <x-ui.card title="Sebaran status" :description="number_format($total['jumlah'] ?? 0, 0, ',', '.').' usulan · '.Format::rupiah($total['nilai'] ?? 0)">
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

                    @if (! empty($tren))
                        <x-dash.chart-pagu :tren="$tren" judul-usulan="Diusulkan" />
                    @endif

                    {{-- Rekap per unit --}}
                    @if (! empty($perUnit))
                        <x-ui.card title="Rekap per unit kerja" :padding="false">
                            <div class="overflow-x-auto">
                                <table class="min-w-full text-sm">
                                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                        <tr>
                                            <th class="px-4 py-2.5">Unit kerja</th>
                                            <th class="px-4 py-2.5 text-right">Usulan</th>
                                            <th class="px-4 py-2.5 text-right">Diproses</th>
                                            <th class="px-4 py-2.5 text-right">Disahkan</th>
                                            <th class="px-4 py-2.5 text-right">Nilai usulan</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach ($perUnit as $u)
                                            <tr>
                                                <td class="px-4 py-2.5"><span class="font-mono text-xs text-slate-500">{{ $u->kode }}</span> {{ $u->nama_unit }}</td>
                                                <td class="px-4 py-2.5 text-right tabular-nums">{{ $u->jumlah }}</td>
                                                <td class="px-4 py-2.5 text-right tabular-nums">{{ $u->diproses }}</td>
                                                <td class="px-4 py-2.5 text-right tabular-nums">{{ $u->disahkan }}</td>
                                                <td class="whitespace-nowrap px-4 py-2.5 text-right tabular-nums">{{ Format::rupiah($u->nilai) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </x-ui.card>
                    @endif
                </div>

                <div class="min-w-0 space-y-6">
                    {{-- Daftar menunggu tindakan --}}
                    <x-ui.card title="Menunggu Anda" :padding="false">
                        <ul class="divide-y divide-slate-100">
                            @forelse ($menunggu ?? [] as $u)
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
                        @if (! empty($menunggu) && $menunggu->isNotEmpty())
                            <x-slot name="footer">
                                <a href="{{ route('verifikasi.index') }}" class="text-sm font-medium text-blue-700 hover:underline">Buka antrean &rarr;</a>
                            </x-slot>
                        @endif
                    </x-ui.card>

                    {{-- Prioritas --}}
                    @if (! empty($perPrioritas))
                        <x-ui.card title="Berdasarkan prioritas">
                            <dl class="space-y-3">
                                @foreach ($perPrioritas as $p => $row)
                                    @continue($p === 'Belum' && ! $row['jumlah'])
                                    <div class="flex items-center justify-between gap-3 text-sm">
                                        <dt>
                                            @if ($p === 'Belum')
                                                <span class="text-slate-500">Belum diprioritaskan</span>
                                            @else
                                                <x-ui.badge :color="Usulan::PRIORITAS[$p]">{{ $p }}</x-ui.badge>
                                            @endif
                                        </dt>
                                        <dd class="text-right tabular-nums">
                                            <span class="font-semibold text-slate-900">{{ $row['jumlah'] }}</span>
                                            <span class="block text-xs text-slate-500">{{ Format::rupiah($row['nilai']) }}</span>
                                        </dd>
                                    </div>
                                @endforeach
                            </dl>
                        </x-ui.card>
                    @endif
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
