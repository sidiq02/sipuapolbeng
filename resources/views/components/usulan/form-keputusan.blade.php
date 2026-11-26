@props([
    'usulan' => null,
    'opsiKeputusan' => null,
    'aksi' => null,
    'readOnly' => false,

    // Alias kompatibilitas untuk pemanggil lama (panel-verifikasi) agar satu
    // markup ini tetap dipakai seluruh tahap tanpa memecah pemanggilnya.
    'action' => null,
    'opsi' => null,

    'terpilih' => null,
    'judul' => 'Keputusan verifikasi',
    'deskripsi' => 'Tetapkan hasil verifikasi usulan ini.',
    'teksTombol' => 'Simpan keputusan',
    'konfirmasi' => 'Ya, simpan keputusan ini?',
])

@php
    use App\Enums\KeputusanVerifikasi;

    // Mode baca-saja: form keputusan ditutup sehingga markup ini hanya menjadi
    // satu-satunya form keputusan yang aktif saat pengguna memang berhak.
    $readOnly = (bool) $readOnly;

    // URL kirim: utamakan prop $aksi; $action/Usulan hanya cadangan.
    $aksi = $aksi ?? $action ?? ($usulan ? route('verifikasi.proses', $usulan) : '#');

    // Daftar opsi dapat datang sebagai map nilai => label dari controller
    // (VerifikasiController::opsiKeputusan()) maupun daftar array pemanggil lama.
    // Bila pemanggil tidak mengirim opsi, turunkan dari daftar kanonik peran
    // pemilik tahap aktif (sumber tunggal Task 1/Task 2) agar tahap Wadir/SPI
    // tidak pernah menampilkan opsi di luar wewenangnya; enum lengkap hanya
    // dipakai sebagai cadangan terakhir saat usulan tidak tersedia.
    $opsiKeputusan = $opsiKeputusan
        ?? $opsi
        ?? ($usulan
            ? \App\Http\Controllers\VerifikasiController::opsiKeputusanUntukUsulan($usulan)
            : KeputusanVerifikasi::options());

    // Warna enum dipetakan ke kelas sorotan; nilai yang sudah berupa kelas mentah
    // (mengandung "border-") dipakai apa adanya.
    $kelasWarna = [
        'green' => 'border-emerald-600 bg-emerald-50/60',
        'amber' => 'border-amber-500 bg-amber-50/60',
        'red' => 'border-red-600 bg-red-50/60',
        'slate' => 'border-slate-400 bg-slate-50',
    ];

    $nilaiWajibCatatan = collect($opsiKeputusan)
        ->map(function ($item): ?string {
            $nama = is_array($item) ? ($item['nama'] ?? $item['nilai'] ?? null) : $item;
            $enum = KeputusanVerifikasi::dariNilai($nama);

            return ($enum !== null && $enum->wajibCatatan()) ? $enum->value : null;
        })
        ->filter()
        ->values()
        ->all();

    // Satu nama baku untuk field catatan keputusan di seluruh tahap. Nilai ini
    // dipakai bersama oleh id input, name input, atribut for label, sasaran
    // @error, aria-describedby, dan id pesan error sehingga keempatnya tidak
    // pernah menunjuk field yang berbeda.
    $fieldCatatan = 'catatan';

    $terpilih ??= old('keputusan');
@endphp

@if (! $readOnly)
    <x-ui.card :title="$judul" :description="$deskripsi" class="ring-2 ring-blue-600/20">
        <form method="POST" action="{{ $aksi }}" class="space-y-4"
            x-data="{ keputusan: @js($terpilih), wajibCatatan: @js($nilaiWajibCatatan) }"
            onsubmit="return confirm(@js($konfirmasi))">
            @csrf

            {{-- Satu pola validasi: radio wajib dipilih sebelum form dikirim. --}}
            <fieldset class="space-y-2">
                <legend class="sr-only">Keputusan verifikasi</legend>
                @foreach ($opsiKeputusan as $kunci => $opsiItem)
                    @php
                        $namaOpsi = is_array($opsiItem) ? ($opsiItem['nama'] ?? $opsiItem['nilai'] ?? null) : $opsiItem;
                        $enum = KeputusanVerifikasi::dariNilai($namaOpsi);
                    @endphp
                    @continue($enum === null)
                    @php
                        $nilai = $enum->value;
                        $label = is_array($opsiItem)
                            ? ($opsiItem['label'] ?? $enum->label())
                            : (is_string($kunci) ? $opsiItem : $enum->label());
                        $bantuan = is_array($opsiItem) ? ($opsiItem['bantuan'] ?? null) : null;
                        $warna = is_array($opsiItem) ? ($opsiItem['warna'] ?? $enum->color()) : $enum->color();
                        $kelas = str_contains($warna, 'border-')
                            ? $warna
                            : ($kelasWarna[$warna] ?? $kelasWarna['slate']);
                    @endphp
                    <label @class(['flex gap-3 rounded-lg border border-slate-200 p-3 cursor-pointer hover:border-slate-300'])
                        :class="keputusan === '{{ $nilai }}' && '{{ $kelas }}'">
                        <input type="radio" name="keputusan" value="{{ $nilai }}"
                            x-model="keputusan" @checked($terpilih === $nilai)
                            class="mt-0.5 border-slate-300 text-blue-600 focus:ring-blue-600">
                        <span>
                            <span class="block text-sm font-medium text-slate-900">{{ $label }}</span>
                            @if ($bantuan)
                                <span class="block text-xs text-slate-500">{{ $bantuan }}</span>
                            @endif
                        </span>
                    </label>
                @endforeach
            </fieldset>
            @error('keputusan')
                <p class="text-sm text-red-600">{{ $message }}</p>
            @enderror

            {{-- Tepat satu field catatan: id/name "catatan" seragam dan label
                 for="catatan" menunjuk field yang sama di seluruh tahap. --}}
            <div>
                <label for="{{ $fieldCatatan }}" class="block text-sm font-medium text-slate-700">
                    Catatan / rekomendasi
                    <span x-show="wajibCatatan.includes(keputusan)" x-cloak aria-hidden="true" class="text-red-500">*</span>
                    <span x-show="! wajibCatatan.includes(keputusan)" x-cloak class="ml-1 text-xs font-normal text-slate-500">(opsional)</span>
                </label>
                <textarea id="{{ $fieldCatatan }}" name="{{ $fieldCatatan }}" rows="3"
                    @error($fieldCatatan) aria-invalid="true" aria-describedby="{{ $fieldCatatan }}-error" @enderror
                    ::required="wajibCatatan.includes(keputusan)"
                    ::aria-required="wajibCatatan.includes(keputusan) ? 'true' : 'false'"
                    ::placeholder="wajibCatatan.includes(keputusan) ? 'Wajib diisi untuk keputusan ini…' : 'Catatan / rekomendasi (opsional)'"
                    @class([
                        'mt-1.5 block w-full rounded-md border-0 px-3 py-2 text-sm text-slate-900 shadow-sm ring-1 ring-inset placeholder:text-slate-400 focus:ring-2 focus:ring-inset',
                        'ring-slate-300 focus:ring-blue-600' => ! $errors->has($fieldCatatan),
                        'ring-red-400 focus:ring-red-500' => $errors->has($fieldCatatan),
                    ])>{{ old($fieldCatatan) }}</textarea>
                @error($fieldCatatan)
                    <p id="{{ $fieldCatatan }}-error" class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <x-ui.button type="submit" class="w-full" ::disabled="! keputusan">{{ $teksTombol }}</x-ui.button>
        </form>
    </x-ui.card>
@endif
