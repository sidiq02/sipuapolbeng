@php
    use App\Enums\PrioritasUsulan;
    use App\Enums\StatusUsulan;
    use App\Models\UsulanDokumen;
    use App\Support\Format;
    use App\Support\PenilaianPrioritas;

    // Resolusi prioritas yang aman terhadap data lama/nilai tidak baku.
    // Menyelaraskan nilai kanonik, nama lama ('Tinggi'), maupun enum.
    $prioritasAktif = $prioritasSaatIni instanceof PrioritasUsulan
        ? $prioritasSaatIni
        : (PrioritasUsulan::dariNilai($prioritasSaatIni ?? null)
            ?? ($prioritasInfo['value'] ?? null ? PrioritasUsulan::dariNilai($prioritasInfo['value']) : null)
            ?? PrioritasUsulan::dariNilai($usulan->getRawOriginal('prioritas') ?? null)
            ?? ($kategoriHasil instanceof PrioritasUsulan ? $kategoriHasil : null));

    $ringkasanIku = $ringkasanIku ?? ['ikus' => collect(), 'jumlah' => 0, 'iku_wajib' => 0, 'tanpa_iku' => true, 'iku_ganda' => false];
    $ikus = $ringkasanIku['ikus'] ?? collect();
    $jumlahIku = (int) ($ringkasanIku['jumlah'] ?? $ikus->count());

    // Selaraskan opsi prioritas usulan memakai opsi kanonik PrioritasUsulan
    $opsiPrioritas = $opsiPrioritas ?? PrioritasUsulan::options();
    $riwayat = $riwayat ?? null;
    $penilai = $penilai ?? null;
    $waktuPrioritas = $waktuPrioritas ?? null;
    $kelengkapan = $kelengkapan ?? [];
    $keterangan = $keterangan ?? [];

    // Ekstraksi catatan penilai murni dari riwayat log agar tidak membawa dump audit string lama
    $catatanPenilaiRiwayat = null;
    if ($riwayat && $riwayat->catatan) {
        $cRaw = (string) $riwayat->catatan;
        if (preg_match('/Catatan:\s*(.+?)(?=\s+(?:Prioritas lama|Prioritas baru|Total skor|Rincian skor|Status:|Penilai:|Waktu:|Skor lama|Skor baru|Total lama)|$)/is', $cRaw, $m)) {
            $catatanPenilaiRiwayat = rtrim(trim($m[1]), '.');
        } elseif (! preg_match('/^(?:Prioritas lama|Prioritas baru|Total skor|Rincian skor|Status:|Penilai:|Waktu:|Skor lama|Skor baru|Total lama)/i', trim($cRaw))) {
            $catatanPenilaiRiwayat = trim($cRaw) !== '' ? trim($cRaw) : null;
        }
    }
    $riwayatPrioritasEnum = $riwayat ? (
        PrioritasUsulan::dariNilai($riwayat->prioritasBaru())
        ?? PrioritasUsulan::dariNilai($riwayat->catatan)
        ?? $prioritasAktif
    ) : null;

    // Sumber tunggal kriteria, bobot, dan rubrik penilaian skor K1–K5.
    $kriteria = $kriteria ?? PenilaianPrioritas::KRITERIA;
    $rubrik = $rubrik ?? PenilaianPrioritas::RUBRIK;
    $rubrikDetail = $rubrikDetail ?? PenilaianPrioritas::RUBRIK_DETAIL;
    $panduanRubrik = $panduanRubrik ?? PenilaianPrioritas::panduanRubrik();
    $skorTersimpan = $skorTersimpan ?? [];
    $totalSkor = $totalSkor ?? null;
    $kontribusi = $kontribusi ?? [];

    // Kategori prioritas hasil kalkulasi total skor
    $kategoriHasil = $kategoriHasil ?? ($totalSkor !== null ? PenilaianPrioritas::kategoriDariTotal((float) $totalSkor) : null);
    $kategoriPrioritas = $kategoriPrioritas ?? $kategoriHasil;
    $kategoriOtomatis = $kategoriOtomatis ?? $kategoriHasil;

    if (is_string($kategoriHasil)) {
        $kategoriHasil = PrioritasUsulan::dariNilai($kategoriHasil);
    }
    if (is_string($kategoriPrioritas)) {
        $kategoriPrioritas = PrioritasUsulan::dariNilai($kategoriPrioritas);
    }
    if (is_string($kategoriOtomatis)) {
        $kategoriOtomatis = PrioritasUsulan::dariNilai($kategoriOtomatis);
    }

    // Ambil skor saat ini dari old input atau data skor lama/tersimpan untuk kalkulasi awal Blade
    $skorSaatIni = [];
    $hasOldSkor = ! empty(old('skor'));
    foreach ($kriteria as $item) {
        $kodeKriteria = $item['kode'];
        $valInput = old('skor.'.$kodeKriteria, $skorTersimpan[$kodeKriteria] ?? null);
        if ($valInput !== null && $valInput !== '') {
            $skorSaatIni[$kodeKriteria] = (int) $valInput;
        }
    }

    if (! empty($skorSaatIni)) {
        $kalkulasiAwal = PenilaianPrioritas::hitung($skorSaatIni);
        $totalSkorTampil = $hasOldSkor ? $kalkulasiAwal['total'] : ($totalSkor !== null ? (float) $totalSkor : $kalkulasiAwal['total']);
        $kontribusiTampil = $hasOldSkor ? $kalkulasiAwal['kontribusi'] : (! empty($kontribusi) ? $kontribusi : $kalkulasiAwal['kontribusi']);
        $kategoriOtomatisTampil = $totalSkorTampil !== null
            ? PenilaianPrioritas::kategoriDariTotal((float) $totalSkorTampil)
            : ($kategoriHasil ?? $kategoriOtomatis ?? null);
    } else {
        $totalSkorTampil = $totalSkor !== null ? (float) $totalSkor : null;
        $kontribusiTampil = $kontribusi;
        $kategoriOtomatisTampil = $kategoriHasil ?? $kategoriOtomatis ?? null;
    }

    if (is_string($kategoriOtomatisTampil)) {
        $kategoriOtomatisTampil = PrioritasUsulan::dariNilai($kategoriOtomatisTampil);
    }

    $warnaBadge = $kategoriOtomatisTampil ? $kategoriOtomatisTampil->color() : 'slate';
    $labelBadge = $kategoriOtomatisTampil ? $kategoriOtomatisTampil->label() : 'Belum dinilai';
    $badgeClassTampil = match ($warnaBadge) {
        'red' => 'bg-red-50 text-red-700 ring-red-600/20',
        'amber' => 'bg-amber-50 text-amber-800 ring-amber-600/20',
        default => 'bg-slate-100 text-slate-700 ring-slate-500/20',
    };

    $statusUsulanEnum = $usulan->status instanceof StatusUsulan
        ? $usulan->status
        : StatusUsulan::dariNilai($usulan->getRawOriginal('status'));

    $totalRab = (float) ($usulan->total_rab ?? 0);
    if ($totalRab <= 0) {
        $totalRab = (float) ($usulan->rabItems?->sum('jumlah') ?? 0);
    }
@endphp

<x-app-layout>
    <x-slot name="title">Penilaian Prioritas Usulan</x-slot>
    <x-slot name="header"><span class="text-sm text-slate-500">Verifikasi · Penetapan Prioritas</span></x-slot>

    <div class="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6 lg:px-8"
        x-data="{ modalPanduanBuka: false }"
        @buka-panduan-rubrik.window="modalPanduanBuka = true"
        @keydown.escape.window="modalPanduanBuka = false">
        <x-ui.page-header title="Penilaian Prioritas Usulan" :description="($usulan->nomor ?? '-').' — '.($usulan->judul_kegiatan ?? '-')">
            <x-slot name="actions">
                <x-ui.button variant="secondary" size="sm" :href="route('usulan.show', $usulan)">Kembali ke usulan</x-ui.button>
            </x-slot>
        </x-ui.page-header>

        @if (session('success'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>
        @endif

        @if (session('error'))
            <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
        @endif

        @if ($errors->any())
            <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                <ul class="list-inside list-disc space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid grid-cols-1 gap-5 lg:grid-cols-5">
            <div class="space-y-5 lg:col-span-2">
                <x-ui.card title="Informasi Usulan">
                    <dl class="space-y-3 text-sm">
                        <div class="flex justify-between gap-4">
                            <dt class="text-slate-500">Nomor</dt>
                            <dd class="text-right font-mono text-xs text-slate-800">{{ $usulan->nomor ?? '-' }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-slate-500">Unit kerja</dt>
                            <dd class="text-right text-slate-800">{{ $usulan->unit->nama_unit ?? '-' }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-slate-500">Tahun</dt>
                            <dd class="text-right text-slate-800">{{ $usulan->tahun->tahun ?? '-' }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-slate-500">Total RAB</dt>
                            <dd class="text-right tabular-nums text-slate-800">{{ Format::rupiah($totalRab) }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-slate-500">Status</dt>
                            <dd class="text-right">
                                @if ($statusUsulanEnum)
                                    <x-ui.badge :color="$statusUsulanEnum->color()">{{ $statusUsulanEnum->label() }}</x-ui.badge>
                                @else
                                    <x-ui.badge color="slate">—</x-ui.badge>
                                @endif
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-slate-500">Prioritas saat ini</dt>
                            <dd class="text-right">
                                @if ($prioritasAktif)
                                    <x-ui.badge :color="$prioritasAktif->color()">{{ $prioritasAktif->label() }}</x-ui.badge>
                                @else
                                    <x-ui.badge color="slate">Belum ditetapkan</x-ui.badge>
                                @endif
                            </dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-slate-500">Dinilai oleh</dt>
                            <dd class="text-right text-slate-800">{{ $penilai ? ($penilai->nama_lengkap ?: $penilai->name) : '—' }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-slate-500">Waktu penilaian</dt>
                            <dd class="text-right text-slate-800">{{ $waktuPrioritas ? $waktuPrioritas->format('d M Y H:i') : '—' }}</dd>
                        </div>
                    </dl>

                    @if ($riwayat)
                        <div class="mt-4 rounded-md bg-slate-50 px-3 py-2 text-xs text-slate-600 space-y-1 border border-slate-100">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-medium text-slate-700">Penetapan terakhir</span>
                                @if ($riwayatPrioritasEnum)
                                    <x-ui.badge :color="$riwayatPrioritasEnum->color()">{{ $riwayatPrioritasEnum->label() }}</x-ui.badge>
                                @endif
                            </div>
                            <p class="text-slate-500">
                                @if ($riwayat->user)
                                    Oleh <span class="font-medium text-slate-700">{{ $riwayat->user->nama_lengkap ?: $riwayat->user->name }}</span>
                                @endif
                                @if ($riwayat->created_at)
                                    · <span class="tabular-nums">{{ Format::tanggal($riwayat->created_at, true) }}</span>
                                @endif
                            </p>
                            @if ($catatanPenilaiRiwayat)
                                <p class="text-slate-700 italic">“{{ $catatanPenilaiRiwayat }}”</p>
                            @endif
                        </div>
                    @endif
                </x-ui.card>

                <x-ui.card title="IKU Terkait">
                    @if ($jumlahIku === 0)
                        <p class="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                            Usulan ini tidak terkait dengan IKU mana pun. Penilaian prioritas tetap dapat dilakukan.
                        </p>
                    @else
                        <ul class="divide-y divide-slate-100">
                            @foreach ($ikus as $iku)
                                <li class="flex items-start justify-between gap-3 py-2 first:pt-0 last:pb-0">
                                <div>
                                        <p class="text-sm font-medium text-slate-900">{{ $iku->kode_iku }} — {{ $iku->nama_iku }}</p>
                                        <p class="text-xs text-slate-500">{{ $iku->sifat }} · {{ $iku->tahun }}</p>
                                    </div>
                                    @if ($iku->sifat === 'Wajib')
                                        <x-ui.badge color="blue">Wajib</x-ui.badge>
                                    @endif
                                </li>
                            @endforeach
                        </ul>

                        @if ($jumlahIku > 1)
                            <p class="mt-3 rounded-md border border-blue-200 bg-blue-50 px-3 py-2 text-sm text-blue-800">
                                Usulan terkait {{ $jumlahIku }} IKU ({{ $ringkasanIku['iku_wajib'] }} wajib). Pertimbangkan seluruh IKU dalam menentukan prioritas.
                            </p>
                        @endif
                    @endif
                </x-ui.card>

                <x-ui.card title="Kerangka Acuan Kerja (KAK/TOR)">
                    <dl class="space-y-4 text-sm">
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Latar Belakang</dt>
                            <dd class="mt-1 whitespace-pre-line leading-relaxed text-slate-800">{{ filled(trim((string) $usulan->latar_belakang)) ? $usulan->latar_belakang : '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Tujuan Kegiatan</dt>
                            <dd class="mt-1 whitespace-pre-line leading-relaxed text-slate-800">{{ filled(trim((string) $usulan->tujuan)) ? $usulan->tujuan : '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Penerima Manfaat</dt>
                            <dd class="mt-1 whitespace-pre-line leading-relaxed text-slate-800">{{ filled(trim((string) $usulan->penerima_manfaat)) ? $usulan->penerima_manfaat : '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Metode Pelaksanaan</dt>
                            <dd class="mt-1 whitespace-pre-line leading-relaxed text-slate-800">{{ filled(trim((string) $usulan->metode_pelaksanaan)) ? $usulan->metode_pelaksanaan : '—' }}</dd>
                        </div>
                    </dl>
                </x-ui.card>

                @if (! empty($kelengkapan))
                    <x-ui.card title="Kelengkapan Dokumen">
                        <ul class="space-y-1.5 text-sm">
                            @foreach ($kelengkapan as $kategori => $status)
                                @php
                                    $kategoriLabel = UsulanDokumen::KATEGORI[$kategori] ?? ucfirst(str_replace('_', ' ', (string) $kategori));
                                    $keteranganKategori = $keterangan[$kategori] ?? null;
                                @endphp
                                <li class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="text-slate-700">{{ $kategoriLabel }}</span>
                                    @if ($status === 'lengkap')
                                        <x-ui.badge color="green">Lengkap</x-ui.badge>
                                    @else
                                        <x-ui.badge color="amber">Belum lengkap</x-ui.badge>
                                    @endif
                                </li>
                                @if ($status !== 'lengkap' && $keteranganKategori)
                                    <li class="pl-3 text-xs text-slate-500">{{ $keteranganKategori }}</li>
                                @endif
                            @endforeach
                        </ul>
                    </x-ui.card>
                @endif
            </div>

            <div class="space-y-5 lg:col-span-3">
                <x-ui.card :padding="false">
                    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Penilaian Skor Kriteria (K1–K5)</h2>
                            <p class="mt-0.5 text-sm text-slate-500">Beri skor 1–5 untuk setiap kriteria penilaian prioritas usulan. Seluruh kriteria wajib diisi.</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button"
                                @click="modalPanduanBuka = true"
                                id="btn-panduan-rubrik"
                                data-test="tombol-panduan-rubrik"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 shadow-sm hover:bg-slate-50 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600 focus:ring-offset-1"
                                title="Panduan Rubrik Skor K1–K5">
                                <svg class="h-4 w-4 text-slate-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25" />
                                </svg>
                                <span>Panduan Rubrik Skor</span>
                            </button>
                        </div>
                    </header>
                    <div class="p-5">
                        <form method="POST" action="{{ route('verifikasi.penilaian.store', $usulan) }}" class="space-y-4" id="form-penilaian-prioritas">
                        @csrf

                        <div class="space-y-3">
                            @foreach ($kriteria as $item)
                                @php
                                    $kode = $item['kode'];
                                    $field = 'skor.'.$kode;
                                    $skorLamaKriteria = $skorTersimpan[$kode] ?? null;
                                    $skorLamaInt = $skorLamaKriteria !== null && $skorLamaKriteria !== '' ? (int) $skorLamaKriteria : null;
                                    $nilaiTerpilih = old($field, $skorLamaKriteria);
                                    $nilaiTerpilihInt = $nilaiTerpilih !== null && $nilaiTerpilih !== '' ? (int) $nilaiTerpilih : null;
                                @endphp

                                <div class="rounded-lg border border-slate-200 p-3">
                                    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                                        <label for="skor-{{ $kode }}" class="text-sm font-medium text-slate-800">
                                            <span class="font-mono">{{ $kode }}</span> — {{ $item['label'] }}
                                        </label>
                                        <div class="flex items-center gap-2">
                                            @if ($skorLamaInt !== null)
                                                <span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-800 border border-slate-200" title="Skor lama terpetakan">
                                                    Skor lama: {{ $skorLamaInt }}
                                                </span>
                                            @endif
                                            <span class="text-xs font-medium text-slate-500">Bobot {{ $item['bobot'] }}%</span>
                                        </div>
                                    </div>

                                    <select name="skor[{{ $kode }}]" id="skor-{{ $kode }}"
                                        data-kode="{{ $kode }}"
                                        data-bobot="{{ $item['bobot'] }}"
                                        @error($field) aria-invalid="true" aria-describedby="skor-{{ $kode }}-error" @enderror
                                        class="kriteria-skor-select mt-2 block w-full rounded-md border-0 py-2 pl-3 pr-9 text-sm text-slate-900 shadow-sm ring-1 ring-inset focus:ring-2 focus:ring-inset {{ $errors->has($field) ? 'ring-red-400 focus:ring-red-500' : 'ring-slate-300 focus:ring-blue-600' }}">
                                        <option value="">— Pilih skor —</option>
                                        @foreach ($rubrik as $skor => $labelRubrik)
                                            <option value="{{ $skor }}" @selected((string) $nilaiTerpilih === (string) $skor)>
                                                {{ $skor }} — {{ $labelRubrik }}
                                            </option>
                                        @endforeach
                                    </select>

                                    {{-- Rincian skor dan kontribusi tiap kriteria rubrik --}}
                                    <div class="mt-2 flex flex-wrap items-center justify-between gap-2 rounded bg-slate-50 px-2.5 py-1.5 text-xs text-slate-600 border border-slate-100">
                                        <div class="flex items-center gap-2">
                                            <span>Rincian skor: <strong id="rincian-skor-{{ $kode }}" class="font-semibold text-slate-800">{{ $nilaiTerpilihInt !== null ? $nilaiTerpilihInt : '—' }}</strong></span>
                                            @if ($skorLamaInt !== null)
                                                <span class="text-slate-400">·</span>
                                                <span class="text-slate-600 font-medium">Skor lama: {{ $skorLamaInt }}@if (isset($rubrik[$skorLamaInt])) ({{ $rubrik[$skorLamaInt] }})@endif</span>
                                            @endif
                                        </div>
                                        <span>Kontribusi bobot: <strong id="rincian-kontribusi-{{ $kode }}" class="font-semibold text-slate-800 tabular-nums">{{ isset($kontribusiTampil[$kode]) ? number_format((float) $kontribusiTampil[$kode], 2, ',', '.') : '0,00' }}</strong></span>
                                    </div>

                                    @if (! empty($item['bantuan']))
                                        <p class="mt-1 text-xs text-slate-500" id="skor-{{ $kode }}-bantuan">{{ $item['bantuan'] }}</p>
                                    @endif

                                    @error($field)
                                        <p class="mt-1 text-sm text-red-600" id="skor-{{ $kode }}-error">{{ $message }}</p>
                                    @enderror
                                </div>
                            @endforeach
                        </div>

                        {{-- Ringkasan total skor terakumulasi dan kategori prioritas otomatis --}}
                        <div class="rounded-lg border border-blue-200 bg-blue-50/60 p-4 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-blue-200/80 pb-3">
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wider text-blue-900">Ringkasan Total Skor Terakumulasi</p>
                                    <p class="text-2xl font-bold tabular-nums text-slate-900" id="ringkasan-total-skor">
                                        {{ $totalSkorTampil !== null ? number_format((float) $totalSkorTampil, 2, ',', '.') : '0,00' }}
                                    </p>
                                </div>
                                <div class="text-right">
                                    <p class="text-xs font-semibold uppercase tracking-wider text-blue-900">Kategori Prioritas Otomatis</p>
                                    <div class="mt-1">
                                        <span id="kategori-prioritas-otomatis" class="inline-flex items-center gap-1 whitespace-nowrap rounded-md px-2.5 py-1 text-xs font-semibold ring-1 ring-inset {{ $badgeClassTampil }}">
                                            {{ $labelBadge }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <p class="text-xs text-slate-600">
                                Kategori prioritas terhitung otomatis berdasarkan akumulasi skor rubrik:
                                <span class="font-medium text-slate-800">Tinggi (&ge; 4,00)</span>,
                                <span class="font-medium text-slate-800">Sedang (3,00 – 3,99)</span>,
                                <span class="font-medium text-slate-800">Rendah (&lt; 3,00)</span>.
                            </p>
                        </div>

                        <x-ui.field label="Catatan Penilaian" name="catatan" hint="Opsional, maksimal 500 karakter.">
                            <x-ui.textarea name="catatan" id="catatan-penilaian" :value="old('catatan', $catatanPenilaiRiwayat)" :rows="3" placeholder="Alasan atau pertimbangan penetapan skor prioritas (opsional)" maxlength="500" />
                        </x-ui.field>

                        <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4">
                            <x-ui.button type="submit">Simpan Penilaian</x-ui.button>
                        </div>
                    </form>
                    </div>
                </x-ui.card>

                <x-ui.card title="Hasil Penilaian Prioritas" description="Total skor akhir, rincian kontribusi tiap kriteria rubrik, dan kategori prioritas otomatis.">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                            <p class="text-xs font-medium text-slate-500">Total Skor Akhir</p>
                            <p class="text-xl font-bold tabular-nums text-slate-900" id="tampil-total-skor">
                                {{ $totalSkorTampil !== null ? number_format((float) $totalSkorTampil, 2, ',', '.') : '0,00' }}
                            </p>
                        </div>
                        <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                            <p class="text-xs font-medium text-slate-500">Kategori Prioritas yang Dihasilkan</p>
                            <div class="mt-1">
                                <span id="tampil-kategori-prioritas" class="inline-flex items-center gap-1 whitespace-nowrap rounded-md px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $badgeClassTampil }}">
                                    {{ $labelBadge }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead>
                                <tr class="text-left text-xs uppercase tracking-wide text-slate-500">
                                    <th scope="col" class="px-3 py-2 font-medium">Kriteria</th>
                                    <th scope="col" class="px-3 py-2 text-right font-medium">Skor</th>
                                    <th scope="col" class="px-3 py-2 text-right font-medium">Bobot</th>
                                    <th scope="col" class="px-3 py-2 text-right font-medium">Kontribusi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($kriteria as $item)
                                    @php
                                        $kode = $item['kode'];
                                        $skorKriteria = $skorSaatIni[$kode] ?? $skorTersimpan[$kode] ?? null;
                                        $skorLamaKriteria = $skorTersimpan[$kode] ?? null;
                                    @endphp
                                    <tr>
                                        <td class="px-3 py-2 text-slate-700">
                                            <span class="font-mono">{{ $kode }}</span> — {{ $item['label'] }}
                                            @if ($skorLamaKriteria !== null)
                                                <span class="block text-xs text-slate-500">
                                                    Skor lama: {{ (int) $skorLamaKriteria }}@if (isset($rubrik[(int) $skorLamaKriteria])) ({{ $rubrik[(int) $skorLamaKriteria] }})@endif
                                                </span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2 text-right tabular-nums text-slate-800" id="tabel-skor-{{ $kode }}">
                                            {{ $skorKriteria !== null ? (int) $skorKriteria : '—' }}
                                        </td>
                                        <td class="px-3 py-2 text-right tabular-nums text-slate-800">{{ $item['bobot'] }}%</td>
                                        <td class="px-3 py-2 text-right tabular-nums text-slate-800" id="tabel-kontribusi-{{ $kode }}">
                                            {{ isset($kontribusiTampil[$kode]) ? number_format((float) $kontribusiTampil[$kode], 2, ',', '.') : '0,00' }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="border-t border-slate-200 font-semibold text-slate-900">
                                    <td class="px-3 py-2" colspan="3">Total Skor Akhir</td>
                                    <td class="px-3 py-2 text-right tabular-nums" id="tabel-total-skor">
                                        {{ $totalSkorTampil !== null ? number_format((float) $totalSkorTampil, 2, ',', '.') : '0,00' }}
                                    </td>
                                </tr>
                                <tr class="border-t border-slate-100 text-xs text-slate-600">
                                    <td class="px-3 py-2" colspan="3">Kategori Prioritas Otomatis</td>
                                    <td class="px-3 py-2 text-right font-semibold text-slate-800" id="tabel-kategori-prioritas">
                                        {{ $labelBadge }}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </x-ui.card>
            </div>
        </div>

        {{-- Modal Panduan Rubrik Skor Kriteria K1–K5 --}}
        <div x-show="modalPanduanBuka"
            x-cloak
            style="display: none;"
            x-init="$watch('modalPanduanBuka', value => {
                if (value) {
                    document.body.classList.add('overflow-y-hidden');
                } else {
                    document.body.classList.remove('overflow-y-hidden');
                }
            })"
            class="fixed inset-0 z-50 overflow-y-auto p-4 sm:p-6 lg:p-8"
            role="dialog"
            aria-modal="true"
            aria-labelledby="modal-panduan-judul"
            id="modal-panduan-rubrik">
            {{-- Backdrop --}}
            <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity"
                x-show="modalPanduanBuka"
                x-transition:enter="ease-out duration-300"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="ease-in duration-200"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                @click="modalPanduanBuka = false"
                aria-hidden="true"></div>

            {{-- Dialog container --}}
            <div class="relative mx-auto my-6 w-full max-w-5xl rounded-xl bg-white shadow-2xl ring-1 ring-slate-900/10 transition-all sm:my-8"
                x-show="modalPanduanBuka"
                x-transition:enter="ease-out duration-300"
                x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave="ease-in duration-200"
                x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95">

                {{-- Header Modal --}}
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-4">
                    <div>
                        <h3 id="modal-panduan-judul" class="text-base font-semibold text-slate-900">
                            Panduan Rubrik Skor Penilaian Prioritas (K1–K5)
                        </h3>
                        <p class="mt-1 text-xs text-slate-500">
                            Tabel acuan kriteria dan rincian deskripsi pilihan skor 1 sampai 5 untuk pedoman penilaian prioritas usulan.
                        </p>
                    </div>
                    <button type="button"
                        @click="modalPanduanBuka = false"
                        title="Tutup panduan"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 focus:outline-none focus:ring-2 focus:ring-blue-600">
                        <span class="sr-only">Tutup panduan</span>
                        <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {{-- Body Modal: Tabel acuan kriteria K1-K5 beserta deskripsi skor 1-5 --}}
                <div class="max-h-[calc(100vh-16rem)] overflow-y-auto px-6 py-5 space-y-5">
                    <div class="overflow-x-auto rounded-lg border border-slate-200 shadow-sm">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-xs text-slate-700" id="tabel-acuan-rubrik">
                            <thead class="bg-slate-50 text-slate-800">
                                <tr>
                                    <th scope="col" class="w-1/4 min-w-[200px] px-3.5 py-3 font-semibold uppercase tracking-wider">
                                        Kriteria &amp; Bobot
                                    </th>
                                    @foreach ($rubrik as $skor => $labelRubrik)
                                        <th scope="col" class="min-w-[145px] px-3 py-3 font-semibold text-center">
                                            <div class="inline-flex flex-col items-center">
                                                <span class="rounded bg-slate-200/80 px-2 py-0.5 text-xs font-bold text-slate-900">Skor {{ $skor }}</span>
                                                <span class="mt-1 text-[11px] font-medium text-slate-600">{{ $labelRubrik }}</span>
                                            </div>
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 bg-white">
                                @foreach ($panduanRubrik as $item)
                                    <tr class="hover:bg-slate-50/60 transition-colors align-top">
                                        <td class="px-3.5 py-3.5 bg-slate-50/40">
                                            <div class="font-semibold text-slate-900">
                                                <span class="font-mono text-blue-700 font-bold">{{ $item['kode'] }}</span> — {{ $item['label'] }}
                                            </div>
                                            <div class="mt-1 flex items-center gap-1.5 text-[11px] font-medium text-slate-500">
                                                <span class="inline-flex items-center rounded bg-blue-50 px-1.5 py-0.5 text-blue-700 font-semibold border border-blue-200/60">
                                                    Bobot {{ $item['bobot'] }}%
                                                </span>
                                            </div>
                                            @if (! empty($item['bantuan']))
                                                <p class="mt-1.5 text-[11px] leading-relaxed text-slate-500">
                                                    {{ $item['bantuan'] }}
                                                </p>
                                            @endif
                                        </td>
                                        @foreach ($rubrik as $skor => $labelRubrik)
                                            @php
                                                $deskripsiSkor = $item['pilihan'][$skor]['deskripsi'] ?? ($rubrikDetail[$item['kode']][$skor] ?? '');
                                            @endphp
                                            <td class="px-3 py-3.5 text-[11px] leading-relaxed text-slate-600">
                                                {{ $deskripsiSkor }}
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- Catatan Ambang Batas Kategori Prioritas --}}
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-3.5 text-xs text-slate-600">
                        <p class="font-semibold text-slate-800">Ketentuan Penetapan Kategori Prioritas:</p>
                        <p class="mt-1">
                            Total skor terbobot dihitung dari akumulasi <code class="rounded bg-slate-200 px-1 py-0.5 font-mono text-[11px] text-slate-800">&Sigma; (skor &times; bobot / 100)</code> dengan rentang nilai 1,00 sampai 5,00:
                        </p>
                        <ul class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-3">
                            <li class="flex items-center gap-2 rounded border border-red-200 bg-red-50/60 px-2.5 py-1.5">
                                <span class="h-2 w-2 rounded-full bg-red-500"></span>
                                <span><strong>Prioritas Tinggi:</strong> total skor &ge; 4,00</span>
                            </li>
                            <li class="flex items-center gap-2 rounded border border-amber-200 bg-amber-50/60 px-2.5 py-1.5">
                                <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                                <span><strong>Prioritas Sedang:</strong> 3,00 &le; skor &lt; 4,00</span>
                            </li>
                            <li class="flex items-center gap-2 rounded border border-slate-200 bg-slate-100 px-2.5 py-1.5">
                                <span class="h-2 w-2 rounded-full bg-slate-400"></span>
                                <span><strong>Prioritas Rendah:</strong> total skor &lt; 3,00</span>
                            </li>
                        </ul>
                    </div>
                </div>

                {{-- Footer Modal --}}
                <div class="flex items-center justify-end gap-3 border-t border-slate-200 bg-slate-50 px-6 py-3.5 rounded-b-xl">
                    <x-ui.button type="button" variant="secondary" size="sm" @click="modalPanduanBuka = false">
                        Tutup
                    </x-ui.button>
                </div>
            </div>
        </div>
    </div>

    {{-- Skrip kalkulasi total skor dan penetapan kategori prioritas interaktif/real-time --}}
    <script>
        (function () {
            function initKalkulasiPrioritas() {
                const kriteriaList = @json($kriteria);
                const initialTotalSkor = @json($totalSkorTampil !== null ? (float) $totalSkorTampil : null);
                const initialKategoriLabel = @json($labelBadge);
                const initialKategoriKode = @json($kategoriOtomatisTampil ? $kategoriOtomatisTampil->value : '');
                const initialBadgeClass = @json($badgeClassTampil);

                function hitungSemua(isManualChange) {
                    let total = 0;
                    let adaSkorDipilih = false;

                    kriteriaList.forEach(function (item) {
                        const kode = item.kode;
                        const bobot = Number(item.bobot) || 0;
                        const selectEl = document.getElementById('skor-' + kode);
                        const val = selectEl ? selectEl.value : '';
                        const skor = val !== '' ? parseInt(val, 10) : 0;

                        if (skor > 0) {
                            adaSkorDipilih = true;
                        }

                        const kontribusi = Math.round((skor * bobot / 100) * 100) / 100;
                        total += kontribusi;

                        const kontribusiText = kontribusi.toLocaleString('id-ID', {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2
                        });
                        const skorText = skor > 0 ? String(skor) : '—';

                        // Update rincian kriteria pada form
                        const rincianSkorEl = document.getElementById('rincian-skor-' + kode);
                        if (rincianSkorEl) {
                            rincianSkorEl.textContent = skorText;
                        }

                        const rincianKontribusiEl = document.getElementById('rincian-kontribusi-' + kode);
                        if (rincianKontribusiEl) {
                            rincianKontribusiEl.textContent = kontribusiText;
                        }

                        // Update baris tabel rincian
                        const tabelSkorEl = document.getElementById('tabel-skor-' + kode);
                        if (tabelSkorEl) {
                            tabelSkorEl.textContent = skorText;
                        }

                        const tabelKontribusiEl = document.getElementById('tabel-kontribusi-' + kode);
                        if (tabelKontribusiEl) {
                            tabelKontribusiEl.textContent = kontribusiText;
                        }
                    });

                    // Bila tidak ada skor yang dipilih di select tapi server memiliki initialTotalSkor,
                    // jangan timpa total skor awal dan kategori awal server saat load awal
                    if (! adaSkorDipilih && initialTotalSkor !== null && ! isManualChange) {
                        return;
                    }

                    total = Math.round(total * 100) / 100;
                    const totalText = total.toLocaleString('id-ID', {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    });

                    // Update elemen ringkasan total skor
                    const ringkasanTotalEl = document.getElementById('ringkasan-total-skor');
                    if (ringkasanTotalEl) {
                        ringkasanTotalEl.textContent = totalText;
                    }

                    const tampilTotalEl = document.getElementById('tampil-total-skor');
                    if (tampilTotalEl) {
                        tampilTotalEl.textContent = totalText;
                    }

                    const tabelTotalEl = document.getElementById('tabel-total-skor');
                    if (tabelTotalEl) {
                        tabelTotalEl.textContent = totalText;
                    }

                    // Tentukan kategori prioritas otomatis berdasarkan akumulasi skor
                    let kategoriKode = '';
                    let kategoriLabel = 'Belum dinilai';
                    let badgeClass = 'bg-slate-100 text-slate-700 ring-slate-500/20';

                    if (adaSkorDipilih) {
                        if (total >= 4.00) {
                            kategoriKode = 'tinggi';
                            kategoriLabel = 'Prioritas Tinggi';
                            badgeClass = 'bg-red-50 text-red-700 ring-red-600/20';
                        } else if (total >= 3.00) {
                            kategoriKode = 'sedang';
                            kategoriLabel = 'Prioritas Sedang';
                            badgeClass = 'bg-amber-50 text-amber-800 ring-amber-600/20';
                        } else {
                            kategoriKode = 'rendah';
                            kategoriLabel = 'Prioritas Rendah';
                            badgeClass = 'bg-slate-100 text-slate-700 ring-slate-500/20';
                        }
                    }

                    // Update badge / teks kategori prioritas otomatis
                    const kategoriOtomatisEl = document.getElementById('kategori-prioritas-otomatis');
                    if (kategoriOtomatisEl) {
                        kategoriOtomatisEl.textContent = kategoriLabel;
                        kategoriOtomatisEl.className = 'inline-flex items-center gap-1 whitespace-nowrap rounded-md px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ' + badgeClass;
                    }

                    const tampilKategoriEl = document.getElementById('tampil-kategori-prioritas');
                    if (tampilKategoriEl) {
                        tampilKategoriEl.textContent = kategoriLabel;
                        tampilKategoriEl.className = 'inline-flex items-center gap-1 whitespace-nowrap rounded-md px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset ' + badgeClass;
                    }

                    const tabelKategoriEl = document.getElementById('tabel-kategori-prioritas');
                    if (tabelKategoriEl) {
                        tabelKategoriEl.textContent = kategoriLabel;
                    }
                }

                // Daftarkan listener pada setiap dropdown kriteria
                kriteriaList.forEach(function (item) {
                    const selectEl = document.getElementById('skor-' + item.kode);
                    if (selectEl) {
                        selectEl.addEventListener('change', function () { hitungSemua(true); });
                        selectEl.addEventListener('input', function () { hitungSemua(true); });
                    }
                });

                // Inisialisasi perhitungan awal
                hitungSemua(false);
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initKalkulasiPrioritas);
            } else {
                initKalkulasiPrioritas();
            }
        })();
    </script>
</x-app-layout>
