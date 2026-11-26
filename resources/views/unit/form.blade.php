@php($editing = $unit->exists)
@php($tahunAktif = $tahunAktif ?? \App\Models\Tahun::aktif())
@php($paguAnggaran = $paguAnggaran ?? null)
@php($opsiWadir = $opsiWadir ?? \App\Models\Unit::WADIR_BIDANG)

<x-app-layout>
    <x-slot name="title">{{ $editing ? 'Ubah' : 'Tambah' }} Unit Kerja</x-slot>
    <x-slot name="header"><span class="text-sm text-slate-500">Master Data · Unit Kerja</span></x-slot>

    <div class="mx-auto max-w-3xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
        <x-ui.page-header :title="$editing ? 'Ubah unit kerja' : 'Tambah unit kerja'" :back="route('unit.index')" />

        <form method="POST" action="{{ $editing ? route('unit.update', $unit) : route('unit.store') }}">
            @csrf
            @if ($editing) @method('PUT') @endif

            <x-ui.card>
                <div class="grid gap-5 sm:grid-cols-6">
                    <div class="space-y-1.5 sm:col-span-2">
                        <label for="unit_id" class="block text-sm font-medium text-slate-700">
                            Kode unit
                            <span class="text-red-500" aria-hidden="true">*</span>
                        </label>
                        <x-ui.input name="unit_id" :value="$unit->unit_id" maxlength="20" class="font-mono uppercase" autofocus />
                        @error('unit_id')
                            <p class="text-sm text-red-600" id="unit_id-error">{{ $message }}</p>
                        @else
                            <p class="text-xs text-slate-500">Huruf kapital/angka, mis. TI atau P3M.</p>
                        @enderror
                    </div>
                    <x-ui.field label="Nama unit" name="nama_unit" required class="sm:col-span-4">
                        <x-ui.input name="nama_unit" :value="$unit->nama_unit" />
                    </x-ui.field>
                    <x-ui.field label="Jenis" name="jenis" required class="sm:col-span-3">
                        <x-ui.select name="jenis" :options="array_combine(\App\Models\Unit::JENIS, \App\Models\Unit::JENIS)" :value="$unit->jenis" />
                    </x-ui.field>
                    <x-ui.field label="Bidang Wadir pembina" name="wadir_bidang" class="sm:col-span-3">
                        <x-ui.select name="wadir_bidang" :options="$opsiWadir" :value="$unit->wadir_bidang" placeholder="— Pilih bidang Wadir —" />
                    </x-ui.field>
                    <x-ui.field label="Keterangan" name="keterangan" class="sm:col-span-6">
                        <x-ui.textarea name="keterangan" :value="$unit->keterangan" rows="2" />
                    </x-ui.field>
                    <div class="sm:col-span-6">
                        <label for="pagu_anggaran" class="block text-sm font-medium text-slate-700">
                            Pagu anggaran unit{{ $tahunAktif ? ' '.$tahunAktif->tahun : '' }} (Rp)
                            <span class="text-red-500" aria-hidden="true">*</span>
                        </label>
                        <x-ui.input name="pagu_anggaran" :value="$paguAnggaran !== null ? number_format((float) $paguAnggaran, 0, ',', '.') : null"
                            inputmode="numeric" class="tabular-nums" placeholder="mis. 1.500.000.000"
                            x-data x-on:input="const d = $el.value.replace(/[^0-9]/g, ''); $el.value = d ? Number(d).toLocaleString('id-ID') : ''" />
                        @error('pagu_anggaran')
                            <p class="mt-1 text-sm text-red-600" id="pagu_anggaran-error">{{ $message }}</p>
                        @elseif (! $tahunAktif)
                            <p class="mt-1 text-xs text-slate-500">Belum ada tahun anggaran aktif. Aktifkan tahun anggaran terlebih dahulu.</p>
                        @else
                            <p class="mt-1 text-xs text-slate-500">Nominal pagu anggaran unit untuk tahun {{ $tahunAktif->tahun }}. Sisa pagu dihitung otomatis dari akumulasi RAB pada daftar unit.</p>
                        @endif
                    </div>
                    <div class="sm:col-span-6">
                        <x-ui.toggle name="is_active" :checked="$unit->is_active" label="Unit aktif"
                            description="Hanya unit aktif yang bisa dipilih saat membuat pengguna dan usulan." />
                    </div>
                </div>

                <x-slot name="footer">
                    <x-ui.button variant="secondary" :href="route('unit.index')">Batal</x-ui.button>
                    <x-ui.button type="submit">{{ $editing ? 'Simpan perubahan' : 'Simpan unit' }}</x-ui.button>
                </x-slot>
            </x-ui.card>
        </form>
    </div>
</x-app-layout>
