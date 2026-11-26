<x-app-layout>
    <x-slot name="title">Tahun Anggaran &amp; Pagu Unit</x-slot>
    <x-slot name="header"><span class="text-sm text-slate-500">Master Data</span></x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <x-ui.page-header title="Tahun Anggaran &amp; Pagu Unit"
            description="Kelola tahun anggaran dan tetapkan batas maksimal nilai pagu anggaran (baseline) per unit kerja.">
            <x-slot name="actions">
                <x-ui.button :href="route('tahun.create')">+ Tambah tahun</x-ui.button>
            </x-slot>
        </x-ui.page-header>

        @unless ($tahuns->contains(fn ($t) => $t->status))
            <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="status">
                Belum ada tahun anggaran yang <span class="font-semibold">aktif</span>. Pengajuan usulan baru tidak dapat dibuat sebelum salah satu tahun diaktifkan.
            </div>
        @endunless

        {{-- Daftar Tahun Anggaran --}}
        <x-ui.table empty="Belum ada tahun anggaran.">
            <x-slot name="head">
                <th class="px-4 py-3">Tahun</th>
                <th class="px-4 py-3 text-right">Pagu Institusi</th>
                <th class="px-4 py-3 text-right">Jumlah Pagu Unit</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3"><span class="sr-only">Aksi</span></th>
            </x-slot>

            @foreach ($tahuns as $t)
                <tr @class(['bg-blue-50/40' => $t->status, 'hover:bg-slate-50' => ! $t->status])>
                    <td class="px-4 py-3 text-base font-semibold tabular-nums text-slate-900">{{ $t->tahun }}</td>
                    <td class="px-4 py-3 text-right tabular-nums text-slate-600">{{ $t->pagu ? \App\Support\Format::rupiah($t->pagu) : '—' }}</td>
                    <td class="px-4 py-3 text-right tabular-nums text-slate-600">
                        {{ \App\Support\Format::rupiah($t->paguUnits->sum('nominal')) }}
                        <span class="text-xs text-slate-400">({{ $t->paguUnits->count() }} unit)</span>
                    </td>
                    <td class="px-4 py-3">
                        @if ($t->status)
                            <x-ui.badge color="green"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span> Aktif</x-ui.badge>
                        @else
                            <x-ui.badge>Nonaktif</x-ui.badge>
                        @endif
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-right">
                        @if ($t->status)
                            <span class="mr-1 inline-flex items-center gap-1.5 text-xs font-medium text-emerald-700">
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span> Sedang aktif
                            </span>
                        @else
                            <form method="POST" action="{{ route('tahun.activate', $t) }}" class="mr-1 inline">
                                @csrf
                                @method('PATCH')
                                <x-ui.button type="submit" variant="secondary" size="sm"
                                    title="Jadikan tahun {{ $t->tahun }} sebagai tahun anggaran aktif">Aktifkan</x-ui.button>
                            </form>
                        @endif
                        <x-ui.button variant="secondary" size="sm" :href="route('tahun.edit', $t)" class="mr-1">Kelola Pagu</x-ui.button>
                        <x-ui.edit-link :href="route('tahun.edit', $t)" :item="'tahun '.$t->tahun" />
                        @unless ($t->status)
                            <x-ui.delete-button :action="route('tahun.destroy', $t)" :item="'Tahun anggaran '.$t->tahun" />
                        @endunless
                    </td>
                </tr>
            @endforeach
        </x-ui.table>

        {{-- Detail Pagu Unit per Tahun Aktif atau Pilihan --}}
        @php
            $tahunAktif = $tahuns->first(fn($t) => $t->status) ?? $tahuns->first();
            $units = \App\Models\Unit::active()->orderBy('nama_unit')->get();
            $paguUnitsMap = $tahunAktif ? $tahunAktif->paguUnits->keyBy('unit_id') : collect();
        @endphp

        @if ($tahunAktif)
            <div class="mt-8 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">Daftar Pagu Unit — Tahun Anggaran {{ $tahunAktif->tahun }}</h3>
                        <p class="text-sm text-slate-500">Tetapkan atau ubah batas maksimal nilai pagu anggaran (baseline) untuk masing-masing unit kerja.</p>
                    </div>
                    <div>
                        <x-ui.button :href="route('tahun.edit', $tahunAktif)">+ Tambah / Ubah Pagu Unit</x-ui.button>
                    </div>
                </div>

                <x-ui.table empty="Belum ada pagu unit yang ditetapkan untuk tahun ini.">
                    <x-slot name="head">
                        <th class="px-4 py-3">Kode Unit</th>
                        <th class="px-4 py-3">Nama Unit</th>
                        <th class="px-4 py-3">Jenis</th>
                        <th class="px-4 py-3 text-right">Nilai Pagu (Baseline)</th>
                        <th class="px-4 py-3"><span class="sr-only">Aksi</span></th>
                    </x-slot>

                    @foreach ($units as $u)
                        @php($pagu = $paguUnitsMap[$u->id] ?? null)
                        <tr class="hover:bg-slate-50">
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs font-semibold text-slate-900">{{ $u->unit_id }}</td>
                            <td class="px-4 py-3 font-medium text-slate-900">{{ $u->nama_unit }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $u->jenis }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums font-semibold text-slate-900">
                                {{ $pagu && $pagu->nominal !== null ? \App\Support\Format::rupiah($pagu->nominal) : '— (Belum diset)' }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                <a href="{{ route('tahun.edit', $tahunAktif) }}" class="text-xs font-medium text-blue-600 hover:underline">Kelola</a>
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
            </div>
        @endif
    </div>
</x-app-layout>
