@php($editing = $iku->exists)

<x-app-layout>
    <x-slot name="title">{{ $editing ? 'Ubah' : 'Tambah' }} IKU</x-slot>
    <x-slot name="header"><span class="text-sm text-slate-500">Master Data · IKU</span></x-slot>

    <div class="mx-auto max-w-3xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
        <x-ui.page-header :title="$editing ? 'Ubah IKU' : 'Tambah IKU'" :back="route('iku.index')" />

        <form method="POST" action="{{ $editing ? route('iku.update', $iku) : route('iku.store') }}">
            @csrf
            @if ($editing) @method('PUT') @endif

            <x-ui.card>
                <div class="grid gap-5 sm:grid-cols-6">
                    <x-ui.field label="Kode IKU" name="kode_iku" required hint="Unik per tahun, mis. IKU1." class="sm:col-span-2">
                        <x-ui.input name="kode_iku" :value="$iku->kode_iku" maxlength="20" class="font-mono uppercase" autofocus />
                    </x-ui.field>
                    <x-ui.field label="Tahun" name="tahun" required class="sm:col-span-2">
                        <x-ui.select name="tahun" :options="$tahunOptions" :value="$iku->tahun" placeholder="Pilih tahun" />
                    </x-ui.field>
                    <x-ui.field label="Sifat" name="sifat" required class="sm:col-span-2">
                        <x-ui.select name="sifat" :options="['Wajib' => 'Wajib', 'Pilihan' => 'Pilihan']"
                            :value="$iku->sifat ?? 'Wajib'" placeholder="Pilih sifat" />
                    </x-ui.field>
                    <x-ui.field label="Target" name="target" required hint="mis. 80% atau 25 publikasi" class="sm:col-span-2">
                        <x-ui.input name="target" :value="$iku->target" />
                    </x-ui.field>
                    <x-ui.field label="Nama indikator" name="nama_iku" required class="sm:col-span-6">
                        <x-ui.input name="nama_iku" :value="$iku->nama_iku" />
                    </x-ui.field>

                    <x-ui.field label="Deskripsi" name="deskripsi" class="sm:col-span-6">
                        <x-ui.textarea name="deskripsi" :value="$iku->deskripsi" rows="4" />
                    </x-ui.field>
                    <x-ui.field label="Kriteria" name="kriteria" hint="Satu kriteria per baris." class="sm:col-span-6">
                        <x-ui.textarea name="kriteria" :value="$iku->kriteria" rows="4" />
                    </x-ui.field>
                </div>

                <x-slot name="footer">
                    <x-ui.button variant="secondary" :href="route('iku.index')">Batal</x-ui.button>
                    <x-ui.button type="submit">{{ $editing ? 'Simpan perubahan' : 'Simpan IKU' }}</x-ui.button>
                </x-slot>
            </x-ui.card>
        </form>
    </div>
</x-app-layout>
