@props(['usulan', 'prev' => null, 'next' => true, 'nextLabel' => 'Simpan & lanjut', 'kirim' => false])
@aware(['kelengkapan' => null])

@php
    // Navigasi dihitung dari posisi kunci langkah pada STEPS, bukan dari
    // urutan yang ditulis di masing-masing view langkah. Langkah aktif dibaca
    // dari parameter rute {step} agar tautan tetap konsisten saat URL dibuka
    // langsung maupun setelah refresh.
    $kunciLangkah = \App\Http\Controllers\UsulanController::stepKeys();
    $langkahAktif = request()->route('step');

    if (! is_string($langkahAktif) || ! in_array($langkahAktif, $kunciLangkah, true)) {
        $langkahAktif = $kunciLangkah[0] ?? 'info';
    }

    $langkahSebelum = \App\Http\Controllers\UsulanController::previousStep($langkahAktif);
    $langkahSesudah = \App\Http\Controllers\UsulanController::nextStep($langkahAktif);
    $tampilkanLanjut = $next && $langkahSesudah !== null;

    // Usulan yang dikembalikan Perencanaan tetap dapat diperbaiki pada semua
    // langkah. Tombol kirim pada status ini berfungsi sebagai kirim ulang.
    $statusUsulanEnum = $usulan->status instanceof \App\Enums\StatusUsulan
        ? $usulan->status
        : (\App\Enums\StatusUsulan::dariNilai($usulan->getRawOriginal('status')) ?? \App\Enums\StatusUsulan::dariNilai($usulan->status));
    $perluPerbaikan = $statusUsulanEnum === \App\Enums\StatusUsulan::PerluPerbaikan
        || (method_exists($usulan, 'isPerluPerbaikan') && $usulan->isPerluPerbaikan());
@endphp

@if (session('success'))
    <div class="mb-3 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800" role="status">
        <span class="font-medium">{{ session('success') }}</span>
    </div>
@endif

{{-- Tombol di kaki setiap langkah wizard. Nilai name="aksi" menentukan tujuan setelah simpan. --}}
<div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-between">
    <div>
        @if ($langkahSebelum && $usulan->exists)
            <x-ui.button variant="ghost" :href="route('usulan.edit', [$usulan, $langkahSebelum])">&larr; Sebelumnya</x-ui.button>
        @endif
    </div>
    <div class="flex flex-col-reverse gap-2 sm:flex-row">
        @if ($usulan->exists)
            <x-ui.button type="submit" name="aksi" value="simpan" variant="secondary">Simpan sebagai Draft</x-ui.button>
        @endif
        @if ($tampilkanLanjut)
            <x-ui.button type="submit" name="aksi" value="lanjut">{{ $nextLabel }} &rarr;</x-ui.button>
        @endif
        @if (($kirim || $perluPerbaikan) && $usulan->exists)
            @php
                // Nilai kelengkapan langkah berasal dari controller (diteruskan
                // komponen wizard); butir dokumen untuk kategori bebas berkas
                // sudah dinilai lengkap di sana, sehingga tombol tidak lagi
                // bergantung pada keberadaan file yang terunggah.
                $statusLangkah = $kelengkapan;

                if (blank($statusLangkah)) {
                    $statusLangkah = collect($usulan->kelengkapan())->keyBy('step');

                    $terakhir = $usulan->dokumens()->latest('id')->first();
                    $kategoriTerakhir = $terakhir?->kategori
                        ? \App\Models\UsulanDokumen::kategoriBerlaku($terakhir->kategori)
                        : null;
                    $bebasBerkas = $kategoriTerakhir !== null
                        && \App\Models\UsulanDokumen::bebasBerkas($kategoriTerakhir);
                    $penandaKategori = $terakhir !== null && $terakhir->isPenandaKategori();
                    $adaBerkas = $usulan->dokumens()->berkas()->exists();

                    $statusLangkah->put('dokumen', [
                        'step' => 'dokumen',
                        'ok' => $penandaKategori ? $bebasBerkas : ($adaBerkas || $bebasBerkas),
                    ]);
                }

                $lengkap = collect($statusLangkah)->every(fn ($cek) => (bool) ($cek['ok'] ?? false));
                $tombolAktif = $perluPerbaikan || $lengkap;
            @endphp
            <div class="flex flex-col items-stretch gap-2 sm:items-end">
                @if ($perluPerbaikan)
                    {{-- Penegas bahwa usulan sedang dalam proses perbaikan. --}}
                    <p class="text-xs text-amber-700 sm:max-w-xs sm:text-right">
                        Usulan sedang diperbaiki dan akan masuk kembali ke antrean verifikasi Perencanaan setelah dikirim ulang.
                    </p>
                @endif

                {{-- Form kirim diteleport ke body agar tidak bersarang di dalam
                     form langkah; aksinya tetap memakai route kirim yang sama. --}}
                <div x-data="{ open: false }" class="inline-block">
                    <x-ui.button type="button" :disabled="! $tombolAktif" @click="open = true">
                        {{ $perluPerbaikan ? 'Kirim ulang usulan' : 'Kirim ke Perencanaan' }}
                    </x-ui.button>

                    <template x-teleport="body">
                        <div x-show="open" x-cloak @keydown.escape.window="open = false" class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-center" role="dialog" aria-modal="true">
                            <div class="absolute inset-0 bg-slate-900/40" @click="open = false"></div>
                            <div x-trap.noscroll="open" class="relative w-full max-w-md rounded-xl bg-white p-5 shadow-xl">
                                <h2 class="text-base font-semibold text-slate-900">{{ $perluPerbaikan ? 'Kirim ulang usulan?' : 'Kirim usulan untuk diverifikasi?' }}</h2>
                                <p class="mt-2 text-sm text-slate-600">
                                    <span class="font-medium text-slate-900">{{ $usulan->judul_kegiatan }}</span>
                                    senilai <span class="font-medium tabular-nums text-slate-900">{{ \App\Support\Format::rupiah($usulan->total_rab) }}</span>
                                    @if ($perluPerbaikan)
                                        akan dikirim ulang ke Perencanaan dan masuk kembali ke antrean verifikasi. Pastikan perbaikan data dan dokumen sudah selesai.
                                    @else
                                        akan dikirim ke Perencanaan. Setelah dikirim, usulan <strong>tidak bisa diubah</strong> kecuali dikembalikan untuk perbaikan.
                                    @endif
                                </p>
                                <form method="POST" action="{{ route('usulan.kirim', $usulan) }}" class="mt-5 flex justify-end gap-2">
                                    @csrf
                                    <x-ui.button type="button" variant="secondary" @click="open = false">Batal</x-ui.button>
                                    <x-ui.button type="submit">{{ $perluPerbaikan ? 'Ya, kirim ulang usulan' : 'Ya, kirim usulan' }}</x-ui.button>
                                </form>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        @endif
    </div>
</div>
