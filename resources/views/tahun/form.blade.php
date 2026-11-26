<x-app-layout>
    <x-slot name="title">{{ $tahun->exists ? 'Ubah' : 'Tambah' }} Tahun Anggaran &amp; Pagu Unit</x-slot>
    <x-slot name="header"><span class="text-sm text-slate-500">Master Data · Tahun Anggaran</span></x-slot>

    <div class="mx-auto max-w-4xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <x-ui.page-header :title="$tahun->exists ? 'Ubah tahun anggaran &amp; pagu unit — '.$tahun->tahun : 'Tambah tahun anggaran'" :back="route('tahun.index')" />

        <form method="POST" action="{{ $tahun->exists ? route('tahun.update', $tahun) : route('tahun.store') }}">
            @csrf
            @if ($tahun->exists) @method('PUT') @endif

            <x-ui.card title="Informasi Tahun Anggaran">
                <div class="space-y-5">
                    @if ($errors->any())
                        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
                            <p class="font-medium">Terdapat kesalahan pada input form.</p>
                            <ul class="mt-1 list-disc space-y-0.5 pl-5">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="grid gap-5 sm:grid-cols-3">
                        <div class="space-y-1.5">
                            <label for="tahun" class="block text-sm font-medium text-slate-700">
                                Tahun anggaran
                                <span class="text-red-500" aria-hidden="true">*</span>
                            </label>
                            <x-ui.input type="number" name="tahun" :value="$tahun->tahun" min="2000" max="2100" class="tabular-nums" autofocus />
                            @error('tahun')
                                <p class="text-sm text-red-600" id="tahun-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="space-y-1.5 sm:col-span-2">
                            <label for="pagu" class="block text-sm font-medium text-slate-700">Pagu anggaran institusi (Rp)</label>
                            <x-ui.input name="pagu" :value="$tahun->pagu ? number_format((float) $tahun->pagu, 0, ',', '.') : null" inputmode="numeric" class="tabular-nums"
                                placeholder="mis. 25.000.000.000"
                                x-data x-on:input="const d = $el.value.replace(/[^0-9]/g, ''); $el.value = d ? Number(d).toLocaleString('id-ID') : ''" />
                            @error('pagu')
                                <p class="text-sm text-red-600" id="pagu-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <x-ui.toggle name="status" :checked="$tahun->status" label="Jadikan tahun aktif"
                            description="Tahun yang sedang aktif akan otomatis dinonaktifkan." />
                        @error('status')
                            <p class="text-sm text-red-600" id="status-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <x-slot name="footer">
                    <x-ui.button variant="secondary" :href="route('tahun.index')">Batal</x-ui.button>
                    <x-ui.button type="submit">{{ $tahun->exists ? 'Simpan perubahan tahun' : 'Simpan tahun' }}</x-ui.button>
                </x-slot>
            </x-ui.card>
        </form>

        @if ($tahun->exists)
            @php
                $units = \App\Models\Unit::active()->orderBy('nama_unit')->get();
                $paguMap = $tahun->paguUnits->keyBy('unit_id');
            @endphp

            <div class="space-y-4 pt-4">
                <div class="border-t border-slate-200 pt-6">
                    <h3 class="text-lg font-bold text-slate-900">Manajemen Pagu Unit Kerja (Baseline) — Tahun {{ $tahun->tahun }}</h3>
                    <p class="text-sm text-slate-500">Tetapkan batas maksimal nilai pagu anggaran untuk masing-masing Jurusan/Bagian pada tahun anggaran ini.</p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($units as $u)
                        @php($paguUnit = $paguMap[$u->id] ?? null)
                        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm space-y-3">
                            <div>
                                <span class="font-mono text-xs font-semibold text-blue-600">{{ $u->unit_id }}</span>
                                <h4 class="font-semibold text-slate-900">{{ $u->nama_unit }}</h4>
                                <span class="text-xs text-slate-500">{{ $u->jenis }}</span>
                            </div>

                            <form method="POST" action="{{ $paguUnit ? route('tahun.pagu-unit.update', [$tahun, $paguUnit]) : route('tahun.pagu-unit.store', $tahun) }}" class="space-y-3">
                                @csrf
                                @if ($paguUnit) @method('PUT') @endif
                                <input type="hidden" name="unit_id" value="{{ $u->id }}">

                                <div>
                                    <label class="block text-xs font-medium text-slate-700">Nilai Pagu (Baseline) Rp</label>
                                    <x-ui.input name="nominal" :value="$paguUnit && $paguUnit->nominal !== null ? number_format((float) $paguUnit->nominal, 0, ',', '.') : ''"
                                        inputmode="numeric" class="mt-1 text-sm tabular-nums" placeholder="0"
                                        x-data x-on:input="const d = $el.value.replace(/[^0-9]/g, ''); $el.value = d ? Number(d).toLocaleString('id-ID') : ''" />
                                </div>

                                <div class="flex items-center justify-between pt-1">
                                    <x-ui.button type="submit" size="sm">Simpan Pagu</x-ui.button>
                                    @if ($paguUnit)
                                        <button type="button" class="text-xs font-medium text-red-600 hover:underline"
                                            onclick="if(confirm('Hapus pagu unit ini?')) { document.getElementById('delete-pagu-{{ $paguUnit->id }}').submit(); }">
                                            Hapus
                                        </button>
                                    @endif
                                </div>
                            </form>

                            @if ($paguUnit)
                                <form id="delete-pagu-{{ $paguUnit->id }}" method="POST" action="{{ route('tahun.pagu-unit.destroy', [$tahun, $paguUnit]) }}" class="hidden">
                                    @csrf
                                    @method('DELETE')
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
