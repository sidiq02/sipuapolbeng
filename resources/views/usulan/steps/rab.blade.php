{{-- RAB Step Form & Alpine.js Editor --}}
@php
    // Baris awal: old() setelah gagal validasi, atau data tersimpan.
    $rows = collect(old('items', $items->map(fn ($i) => [
        'kode_akun' => $i->kode_akun,
        'uraian' => $i->uraian,
        'volume' => (float) $i->volume,
        'satuan' => $i->satuan,
        'harga_satuan' => (float) $i->harga_satuan,
    ])->all()))->values()->map(fn ($r) => [
        'kode_akun' => $r['kode_akun'] ?? '',
        'uraian' => $r['uraian'] ?? '',
        'volume' => is_numeric($r['volume'] ?? null) ? (float) $r['volume'] : null,
        'satuan' => $r['satuan'] ?? '',
        'harga_satuan' => is_numeric($r['harga_satuan'] ?? null) ? (float) $r['harga_satuan'] : null,
    ]);

    // Ringkasan pesan validasi RAB (items & items.*) agar tampil di dalam form,
    // bukan sebagai halaman error.
    $rabErrors = collect($errors->getMessages())
        ->filter(fn ($messages, $key) => $key === 'items' || str_starts_with($key, 'items.'))
        ->flatten()
        ->unique()
        ->values();
@endphp

<x-usulan.wizard :usulan="$usulan" :step="$step" :steps="$steps" :kelengkapan="$kelengkapan">
    <form method="POST" action="{{ route('usulan.rab', $usulan) }}" class="space-y-5"
        x-data="rabEditor(@js($rows), @js((string) array_key_first($akunOptions)), @js($pagu['fleksibel'] ? null : ($pagu['sisa'] !== null ? (float) $pagu['sisa'] : null)))"
        @submit="if (melebihiPagu) $event.preventDefault()">
        @csrf
        @method('PUT')

        @if ($rabErrors->isNotEmpty())
            <x-ui.card :padding="false" class="border-red-200">
                <div class="flex flex-col gap-2 bg-red-50 px-5 py-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <x-icon name="exclamation-triangle" class="h-4 w-4 shrink-0 text-red-600" />
                        <h2 class="text-sm font-semibold text-red-800">Periksa kembali RAB</h2>
                        <x-ui.badge color="red">{{ $rabErrors->count() }} pesan</x-ui.badge>
                    </div>
                    <ul class="list-inside list-disc space-y-1 text-sm text-red-700">
                        @foreach ($rabErrors as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            </x-ui.card>
        @endif

        <x-ui.card :padding="false">
            <div class="flex flex-col gap-1 border-b border-slate-200 px-5 py-4">
                <h2 class="text-sm font-semibold text-slate-900">Ringkasan sisa pagu</h2>
                <p class="text-sm text-slate-500">
                    Pagu unit{{ $pagu['unit'] ? ' '.$pagu['unit'] : '' }}{{ $pagu['tahun'] ? ' tahun anggaran '.$pagu['tahun'] : '' }}.
                </p>
            </div>

            @if (! empty($pagu['fleksibel']))
                <div class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <span class="inline-flex w-fit items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-sm font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-200">
                        <x-icon name="check-circle" class="h-4 w-4" />
                        Pagu Fleksibel — Tidak Ada Batasan
                    </span>
                    <div class="text-sm text-slate-500 sm:text-right">
                        <p>RAB unit{{ $pagu['unit'] ? ' '.$pagu['unit'] : '' }} dapat disusun tanpa batas pagu pada tahun anggaran aktif.</p>
                        <p class="mt-1 text-slate-600">
                            Sisa pagu:
                            <span class="font-semibold tabular-nums text-slate-900">{{ $pagu['sisa'] !== null ? \App\Support\Format::rupiah((float) $pagu['sisa']) : '— (tidak dibatasi)' }}</span>
                        </p>
                    </div>
                </div>
            @elseif ($pagu['pagu'] === null)
                <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm text-amber-700">Pagu anggaran unit pengusul belum ditetapkan untuk tahun anggaran aktif. Hubungi Administrator.</p>
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Nominal pagu</dt>
                            <dd class="mt-0.5 font-semibold tabular-nums text-slate-900">&mdash;</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Sisa pagu</dt>
                            <dd class="mt-0.5 font-semibold tabular-nums text-slate-900">
                                {{ $pagu['sisa'] !== null ? \App\Support\Format::rupiah((float) $pagu['sisa']) : '— (tidak dibatasi)' }}
                            </dd>
                        </div>
                    </dl>
                </div>
            @else
                <dl class="grid grid-cols-1 divide-y divide-slate-100 sm:grid-cols-3 sm:divide-x sm:divide-y-0">
                    <div class="px-5 py-4">
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Nominal pagu</dt>
                        <dd class="mt-1 text-lg font-semibold tabular-nums text-slate-900">{{ \App\Support\Format::rupiah($pagu['pagu']) }}</dd>
                    </div>
                    <div class="px-5 py-4">
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Total RAB terpakai</dt>
                        <dd class="mt-1 text-lg font-semibold tabular-nums text-slate-900">{{ \App\Support\Format::rupiah($pagu['terpakai']) }}</dd>
                        <p class="mt-0.5 text-xs text-slate-500">Akumulasi RAB usulan lain pada unit &amp; tahun ini (tanpa usulan ini).</p>
                    </div>
                    <div class="px-5 py-4">
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Sisa pagu</dt>
                        <dd class="mt-1 text-lg font-semibold tabular-nums {{ $pagu['sisa'] < 0 ? 'text-red-600' : 'text-emerald-600' }}">{{ \App\Support\Format::rupiah($pagu['sisa']) }}</dd>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Setelah RAB ini ({{ \App\Support\Format::rupiah($pagu['sisa'] - (float) $usulan->rabItems()->sum('jumlah')) }}).
                        </p>
                    </div>
                </dl>
            @endif
        </x-ui.card>

        {{-- Blok pesan impor Excel di atas tabel RAB. --}}
        @php
            $importErrors = collect(session('import_errors', []));
            $importErrorMessage = $errors->first('berkas') ?: session('import_error');
        @endphp

        @if (session('import_sukses'))
            <x-ui.card :padding="false" class="border-emerald-200">
                <div class="flex items-start gap-2 bg-emerald-50 px-5 py-4 text-sm text-emerald-800" role="status">
                    <x-icon name="check-circle" class="h-4 w-4 shrink-0 text-emerald-600" />
                    <p class="font-medium">{{ session('import_sukses') }}</p>
                </div>
            </x-ui.card>
        @endif

        @if ($importErrorMessage || $importErrors->isNotEmpty())
            <x-ui.card :padding="false" class="border-red-200">
                <div class="flex flex-col gap-2 bg-red-50 px-5 py-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <x-icon name="exclamation-triangle" class="h-4 w-4 shrink-0 text-red-600" />
                        <h2 class="text-sm font-semibold text-red-800">Impor RAB gagal</h2>
                        @if ($importErrors->isNotEmpty())
                            <x-ui.badge color="red">{{ $importErrors->count() }} baris bermasalah</x-ui.badge>
                        @endif
                    </div>
                    @if ($importErrorMessage)
                        <p class="text-sm text-red-700">{{ $importErrorMessage }}</p>
                    @endif
                    @if ($importErrors->isNotEmpty())
                        <ul class="space-y-1 text-sm text-red-700">
                            @foreach ($importErrors as $galat)
                                @php($nomor = data_get($galat, 'baris'))
                                @php($alasan = data_get($galat, 'alasan'))
                                <li class="flex items-start gap-2">
                                    <x-ui.badge color="red">{{ $nomor }}</x-ui.badge>
                                    <span>Baris {{ $nomor }}: {{ $alasan }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </x-ui.card>
        @endif

        <x-ui.card :padding="false">
            <div class="flex flex-col gap-1 border-b border-slate-200 px-5 py-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">Rencana Anggaran Biaya</h2>
                    <p class="text-sm text-slate-500">Langkah 4 dari 5. Jumlah = volume × harga satuan, dihitung otomatis. Setelah ini, lengkapi Data dukung &amp; kirim.</p>
                </div>
                <div class="flex flex-col items-start gap-2 sm:items-end">
                    <div class="text-right">
                        <p class="text-xs text-slate-500">Total RAB</p>
                        <p class="text-xl font-semibold tabular-nums text-slate-900" x-text="rupiah(total)"></p>
                    </div>
                    @if ($usulan->exists)
                        <x-ui.button variant="secondary" size="sm" :href="route('usulan.rab.template', $usulan)">
                            <x-icon name="arrow-down-tray" class="h-4 w-4" />
                            Unduh template
                        </x-ui.button>
                    @endif
                </div>
            </div>

            @if ($errors->has('nominal') || $errors->has('total_rab'))
                <div class="border-b border-red-200 bg-red-50 px-5 py-3 text-sm text-red-700" role="alert">
                    <p class="font-medium flex items-center gap-1.5">
                        <x-icon name="exclamation-triangle" class="h-4 w-4 shrink-0 text-red-600" />
                        <span>{{ $errors->first('nominal') ?: $errors->first('total_rab') }}</span>
                    </p>
                </div>
            @endif

            {{-- Blok pesan hanya dirender saat pagu ditetapkan (> 0 / tidak fleksibel).
                 Visibilitas mengikuti properti melebihiPagu yang dihitung dari baris tabel. --}}
            @if (! $pagu['fleksibel'] && $pagu['sisa'] !== null)
                <div x-show="melebihiPagu" x-cloak class="border-b border-amber-200 bg-amber-50 px-5 py-3 text-sm text-amber-800" role="alert" style="display: none;">
                    <p class="font-medium flex items-center gap-1.5">
                        <x-icon name="exclamation-triangle" class="h-4 w-4 shrink-0 text-amber-600" />
                        Total RAB melebihi sisa pagu unit
                    </p>
                    <p class="mt-1 pl-6">
                        Sisa pagu:
                        <span class="font-semibold tabular-nums" x-text="rupiah(Math.max(sisaPagu, 0))"></span>,
                        kelebihan:
                        <span class="font-semibold tabular-nums" x-text="rupiah(Math.max(total - sisaPagu, 0))"></span>.
                    </p>
                    <p class="mt-1 pl-6">Kurangi nominal item RAB sebelum menyimpan; formulir tidak akan dikirim selama melebihi pagu.</p>
                </div>
            @endif

            @if ($errors->has('items') || $errors->has('items.*'))
                <p class="border-b border-red-200 bg-red-50 px-5 py-3 text-sm text-red-700" role="alert">
                    Rincian pesan validasi RAB ditampilkan pada ringkasan di bagian atas formulir.
                </p>
            @endif

            @if (! $akunOptions)
                <p class="px-5 py-6 text-sm text-amber-700">Belum ada akun belanja aktif. Minta Administrator menambahkan akun belanja.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="w-8 px-3 py-2.5">#</th>
                                <th class="min-w-[13rem] px-2 py-2.5">Akun belanja</th>
                                <th class="min-w-[36rem] px-2 py-2.5">Uraian</th>
                                <th class="w-28 px-2 py-2.5">Volume</th>
                                <th class="w-32 px-2 py-2.5">Satuan</th>
                                <th class="w-48 min-w-[11rem] px-2 py-2.5">Harga satuan (Rp)</th>
                                <th class="w-48 min-w-[11rem] whitespace-nowrap px-2 py-2.5 text-right">Jumlah</th>
                                <th class="w-10 px-2 py-2.5"><span class="sr-only">Hapus</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="(row, i) in rows" :key="row.key">
                                <tr class="align-top">
                                    <td class="px-3 py-2.5 text-xs tabular-nums text-slate-400" x-text="i + 1"></td>
                                    <td class="px-2 py-2">
                                        <select :name="`items[${i}][kode_akun]`" x-model="row.kode_akun" required
                                            class="block w-full rounded-md border-0 py-1.5 pl-2 pr-8 text-sm ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-blue-600">
                                            @foreach ($akunOptions as $kode => $label)
                                                <option value="{{ $kode }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="px-2 py-2">
                                        <input type="text" :name="`items[${i}][uraian]`" x-model="row.uraian" required maxlength="255" placeholder="mis. Konsumsi rapat"
                                            class="block w-full rounded-md border-0 px-2 py-1.5 text-sm ring-1 ring-inset ring-slate-300 placeholder:text-slate-400 focus:ring-2 focus:ring-blue-600">
                                    </td>
                                    <td class="px-2 py-2">
                                        <input type="number" :name="`items[${i}][volume]`" x-model.number="row.volume" required min="0.01" step="0.01"
                                            class="block w-full rounded-md border-0 px-2 py-1.5 text-right text-sm tabular-nums ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-blue-600">
                                    </td>
                                    <td class="px-2 py-2">
                                        <input type="text" :name="`items[${i}][satuan]`" x-model="row.satuan" required maxlength="50" placeholder="OK, Paket"
                                            list="satuan-umum"
                                            class="block w-full rounded-md border-0 px-2 py-1.5 text-sm ring-1 ring-inset ring-slate-300 placeholder:text-slate-400 focus:ring-2 focus:ring-blue-600">
                                    </td>
                                    <td class="px-2 py-2">
                                        <input type="hidden" :name="`items[${i}][harga_satuan]`" :value="row.harga_satuan ?? ''">
                                        <input type="text" inputmode="numeric" required :value="ribuan(row.harga_satuan)"
                                            @input="row.harga_satuan = angka($event.target.value); $event.target.value = ribuan(row.harga_satuan)"
                                            aria-label="Harga satuan"
                                            class="block w-full rounded-md border-0 px-2 py-1.5 text-right text-sm tabular-nums ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-blue-600">
                                    </td>
                                    <td class="whitespace-nowrap px-2 py-2.5 text-right font-medium tabular-nums text-slate-900" x-text="rupiah(jumlah(row))"></td>
                                    <td class="px-2 py-2">
                                        <button type="button" @click="hapus(i)" title="Hapus baris"
                                            class="rounded-md p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600">
                                            <span class="sr-only">Hapus baris</span>
                                            <x-icon name="x" class="h-4 w-4" />
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="rows.length === 0">
                                <td colspan="8" class="px-5 py-10 text-center text-sm text-slate-500">Belum ada item RAB. Anda tetap dapat menyimpan draft tanpa item.</td>
                            </tr>
                        </tbody>
                        <tfoot class="border-t border-slate-200 bg-slate-50">
                            <tr>
                                <td colspan="6" class="px-3 py-3">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-ui.button variant="secondary" size="sm" type="button" @click="tambah()">+ Tambah item</x-ui.button>
                                        <x-ui.button variant="secondary" size="sm" type="button" @click="$dispatch('buka-impor-rab')">
                                            <x-icon name="document" class="h-4 w-4" />
                                            Impor Excel
                                        </x-ui.button>
                                        <span class="text-xs text-slate-500" x-text="`${rows.length} item`"></span>
                                    </div>
                                </td>
                                <td class="px-2 py-3 text-right font-semibold tabular-nums text-slate-900" x-text="rupiah(total)"></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <datalist id="satuan-umum">
                    @foreach (['OK', 'OH', 'OJ', 'OB', 'Paket', 'Kegiatan', 'Unit', 'Buah', 'Rim', 'Set', 'Kali', 'Dokumen'] as $s)
                        <option value="{{ $s }}"></option>
                    @endforeach
                </datalist>
            @endif
        </x-ui.card>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                @if ($usulan->exists)
                    <x-ui.button variant="ghost" :href="route('usulan.edit', [$usulan, 'kak'])">&larr; Sebelumnya</x-ui.button>
                @endif
            </div>
            <div class="flex flex-col-reverse gap-2 sm:flex-row">
                <button type="submit" name="aksi" value="draft"
                    class="inline-flex items-center justify-center gap-1.5 rounded-md border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Simpan draft</button>
                <button type="submit" name="aksi" value="lanjut"
                    class="inline-flex items-center justify-center gap-1.5 rounded-md bg-blue-600 px-3.5 py-2 text-sm font-medium text-white transition-colors hover:bg-blue-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Simpan &amp; lanjut &rarr;</button>
            </div>
        </div>
    </form>

    {{-- Panel impor Excel: form terpisah di luar <form> RAB agar tidak bersarang.
         Panel dibuka kembali otomatis saat redirect setelah impor gagal agar
         pengusul dapat memilih ulang berkas tanpa menutup pesan galat. --}}
    @php($imporTerbukaAwal = $importErrorMessage !== null || $importErrors->isNotEmpty())
    <div x-data="{ imporTerbuka: @js($imporTerbukaAwal) }" x-show="imporTerbuka" x-cloak
        @buka-impor-rab.window="imporTerbuka = true"
        @keydown.escape.window="imporTerbuka = false"
        class="fixed inset-0 z-50 flex items-center justify-center p-4" style="display: none;"
        role="dialog" aria-modal="true" aria-labelledby="impor-rab-judul">
        <div class="absolute inset-0 bg-slate-900/50" @click="imporTerbuka = false"></div>
        <div class="relative w-full max-w-lg">
            <x-ui.card :padding="false">
                <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4">
                    <div>
                        <h2 id="impor-rab-judul" class="text-sm font-semibold text-slate-900">Impor RAB dari Excel</h2>
                        <p class="mt-0.5 text-sm text-slate-500">Tambahkan item RAB sekaligus dari berkas .xlsx.</p>
                    </div>
                    <button type="button" @click="imporTerbuka = false" title="Tutup"
                        class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600">
                        <span class="sr-only">Tutup</span>
                        <x-icon name="x" class="h-4 w-4" />
                    </button>
                </div>
                <form method="POST" action="{{ route('usulan.rab.import', $usulan) }}" enctype="multipart/form-data"
                    class="space-y-4 px-5 py-4">
                    @csrf
                    <div>
                        <label for="berkas" class="block text-sm font-medium text-slate-700">Berkas Excel</label>
                        <input id="berkas" name="berkas" type="file" accept=".xlsx" required
                            class="mt-1 block w-full rounded-md border-0 px-2 py-1.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-slate-700 hover:file:bg-slate-200 focus:ring-2 focus:ring-blue-600">
                        <p class="mt-1 text-xs text-slate-500">Format .xlsx, maksimal 2 MB dan 200 baris.</p>
                        @error('berkas')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        @if ($usulan->exists)
                            <a href="{{ route('usulan.rab.template', $usulan) }}"
                                class="inline-flex items-center gap-1.5 text-sm font-medium text-blue-700 hover:underline">
                                <x-icon name="arrow-down-tray" class="h-4 w-4" />
                                Unduh template
                            </a>
                        @endif
                        <div class="ml-auto flex gap-2">
                            <x-ui.button variant="ghost" type="button" @click="imporTerbuka = false">Batal</x-ui.button>
                            <x-ui.button type="submit">
                                <x-icon name="document" class="h-4 w-4" />
                                Impor
                            </x-ui.button>
                        </div>
                    </div>
                </form>
            </x-ui.card>
        </div>
    </div>

    @push('scripts')
        <script>
            function rabEditor(initial, defaultAkun, sisaPagu = null) {
                let seq = 0;
                const blank = () => ({ key: ++seq, kode_akun: defaultAkun ?? '', uraian: '', volume: 1, satuan: '', harga_satuan: null });

                return {
                    rows: initial.map(r => ({ key: ++seq, ...r })),
                    sisaPagu: sisaPagu !== null && sisaPagu !== '' ? Number(sisaPagu) : null,
                    get total() {
                        return this.rows.reduce((sum, r) => sum + this.jumlah(r), 0);
                    },
                    get melebihiPagu() {
                        return this.sisaPagu !== null && this.total > this.sisaPagu;
                    },
                    jumlah(r) {
                        return Math.round((Number(r.volume) || 0) * (Number(r.harga_satuan) || 0) * 100) / 100;
                    },
                    tambah() {
                        this.rows.push(blank());
                        this.$nextTick(() => this.$root.querySelectorAll('tbody tr')[this.rows.length - 1]?.querySelector('input[type=text]')?.focus());
                    },
                    hapus(i) {
                        this.rows.splice(i, 1);
                    },
                    angka(text) {
                        const digits = String(text).replace(/[^0-9]/g, '');
                        return digits === '' ? null : Number(digits);
                    },
                    ribuan(n) {
                        return n === null || n === undefined || n === '' ? '' : Number(n).toLocaleString('id-ID');
                    },
                    rupiah(n) {
                        return 'Rp ' + Number(n || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
                    },
                };
            }
        </script>
    @endpush
</x-usulan.wizard>
