@props(['usulan', 'opsiKeputusan' => null, 'tampilkanKeputusan' => true, 'prioritasAksi' => null, 'prioritasField' => 'keterangan', 'readOnly' => false])

@php
    use App\Enums\KeputusanVerifikasi;
    use App\Enums\PrioritasUsulan;
    use App\Models\Usulan;
    use App\Support\Format;

    $user = auth()->user();

    // Mode baca-saja dipaksa oleh pemanggil (mis. Wadir membuka usulan yang
    // belum/sudah lewat tahapnya). Semua form aksi (prioritas, keterangan,
    // keputusan) ditutup sehingga panel hanya menampilkan hasil verifikasi.
    $readOnly = (bool) $readOnly;

    // Status usulan dibaca lewat cast toleran (null bila nilai lama tak dikenal),
    // sehingga akses ->value harus null-safe agar panel tidak melempar fatal.
    $statusUsulan = $usulan->status instanceof \App\Enums\StatusUsulan
        ? $usulan->status
        : \App\Enums\StatusUsulan::dariNilai($usulan->getRawOriginal('status'));
    $statusValue = $statusUsulan?->value;

    $isSpi = ($user?->hasRole(\App\Models\User::ROLE_SPI) ?? false)
        || strtolower((string) $user?->role) === \App\Models\User::ROLE_SPI;
    $isWadir = ($user?->hasRole(\App\Models\User::ROLE_WADIR, ...\App\Models\User::WADIR_PILIHAN) ?? false)
        || str_starts_with((string) $user?->role, 'wadir');
    $isDirektur = ($user?->hasRole(\App\Models\User::ROLE_DIREKTUR) ?? false)
        || strtolower((string) $user?->role) === \App\Models\User::ROLE_DIREKTUR;

    $isTahapSpi = $statusValue === \App\Enums\StatusUsulan::DiSpi->value;
    $isTahapWadir = $statusValue === \App\Enums\StatusUsulan::DiWadir->value;
    $isTahapDirektur = $statusValue === \App\Enums\StatusUsulan::DiDirektur->value;

    if ($isSpi && $isTahapSpi && ! isset($attributes['read-only'])) {
        $readOnly = false;
    }

    if ($isDirektur && $isTahapDirektur && ! isset($attributes['read-only'])) {
        $readOnly = false;
    }

    $bisaVerifikasi = ! $readOnly && (
        ($user?->can('verify', $usulan) ?? false)
        || ($isWadir && $isTahapWadir)
        || ($isSpi && $isTahapSpi)
        || ($isDirektur && $isTahapDirektur)
    );
    $bisaPrioritas = ! $readOnly && ($user?->can('setPrioritas', $usulan) ?? false);

    // Standardisasi opsi prioritas usulan sesuai opsi kanonik sistem PrioritasUsulan
    $opsiPrioritas = PrioritasUsulan::options();

    // Resolusi prioritas yang aman terhadap nilai lama/tersimpan tidak baku.
    // Kolom prioritas ber-cast enum; nilai nama seperti "Tinggi" tidak boleh
    // membuat halaman gagal. Membaca nilai mentah lalu memetakan ke case enum
    // lewat dariNilai() yang toleran (null bila kosong/tak dikenal).
    $prioritasInfo = (function () use ($usulan): ?array {
        $raw = $usulan->getRawOriginal('prioritas');
        if ($raw === null || $raw === '') {
            if ($usulan->prioritas_skor_total !== null) {
                $enumDariTotal = \App\Support\PenilaianPrioritas::kategoriDariTotal((float) $usulan->prioritas_skor_total);

                return [
                    'value' => $enumDariTotal->value,
                    'nama' => $enumDariTotal->nama(),
                    'label' => $enumDariTotal->label(),
                    'color' => $enumDariTotal->color(),
                ];
            }

            return null;
        }

        $enum = $raw instanceof PrioritasUsulan
            ? $raw
            : PrioritasUsulan::dariNilai($raw);

        if ($enum === null) {
            if (is_numeric($raw)) {
                $enum = \App\Support\PenilaianPrioritas::kategoriDariTotal((float) $raw);

                return [
                    'value' => $enum->value,
                    'nama' => $enum->nama(),
                    'label' => $enum->label(),
                    'color' => $enum->color(),
                ];
            }

            return ['value' => (string) $raw, 'label' => (string) $raw, 'color' => 'slate', 'nama' => (string) $raw];
        }

        // 'value' = nilai kanonik (untuk badge); 'nama' = kunci map Usulan::PRIORITAS
        // yang sama persis dengan opsi select agar nilai tersimpan terpilih ulang.
        return [
            'value' => $enum->value,
            'nama' => $enum->nama(),
            'label' => $enum->label(),
            'color' => $enum->color(),
        ];
    })();

    // Panel keputusan per tahap dihitung SEBELUM render agar hasil keputusan
    // tersimpan tidak bergantung pada urutan blok. Direktur: usulan harus
    // berada di tahap Direktur, pengguna ber-role Direktur, otorisasi verify
    // lolos, dan halaman tidak memaksa baca-saja.
    $panelDirekturAktif = $bisaVerifikasi
        && $isTahapDirektur
        && $isDirektur;

    // Usulan yang sudah lolos verifikasi Perencanaan (di tahap berikutnya atau final).
    $lolosVerifikasi = in_array($statusUsulan, [
        \App\Enums\StatusUsulan::DiSpi,
        \App\Enums\StatusUsulan::DiDirektur,
        \App\Enums\StatusUsulan::Disahkan,
    ], true);

    // Form prioritas dirender bila usulan sudah lolos verifikasi, pemanggil
    // memberi aksi prioritas eksplisit (halaman periksa), ATAU pengguna memang
    // berhak menetapkan prioritas — yaitu Perencanaan pada usulan berstatus
    // Diajukan. Tanpa cabang terakhir ini panel tampil baca-saja (select
    // prioritas hilang) pada usulan yang baru diajukan, padahal ability
    // setPrioritas sudah mengizinkannya.
    $tampilkanPrioritas = $lolosVerifikasi || $prioritasAksi !== null || $bisaPrioritas;
    $prioritasAksi ??= route('verifikasi.prioritas.store', $usulan);

    // Hasil keputusan terakhir dari setiap tahap verifikasi (US-21, US-23).
    $aksiKeputusan = array_values(KeputusanVerifikasi::aksiWorkflow());

    $hasil = $usulan->logs
        ? $usulan->logs
            ->whereIn('aksi', $aksiKeputusan)
            ->groupBy('tahap')
            ->map->last()
        : collect();
    $logPrioritas = $usulan->logs ? $usulan->logs->where('aksi', 'prioritas')->last() : null;

    // Status kelengkapan per kategori dokumen (acuan form keterangan Perencanaan).
    $kategoriBerkas = $usulan->dokumens()
        ->berkas()
        ->pluck('kategori')
        ->map(fn ($kategori) => \App\Models\UsulanDokumen::kategoriBerlaku($kategori))
        ->all();

    $kelengkapanKategori = [];
    foreach (\App\Models\UsulanDokumen::KATEGORI as $kategori => $label) {
        $kelengkapanKategori[$kategori] = \App\Models\UsulanDokumen::bebasBerkas($kategori)
            || in_array($kategori, $kategoriBerkas, true);
    }

    // Keterangan tersimpan: satu baris per kategori (tahap = kategori).
    $keteranganKategori = $usulan->logs
        ->where('aksi', \App\Models\UsulanLog::AKSI_KETERANGAN)
        ->keyBy('tahap');

    $bidangUser = $user ? Usulan::identifikasiBidangWadir($user) : null;
    $isWadir2 = ($bidangUser === Usulan::WADIR_II)
        || (str_contains(strtolower((string) $user?->name), 'wadir 2') || str_contains(strtolower((string) $user?->name), 'wadir ii'))
        || (str_contains(strtolower((string) $user?->jabatan), 'wadir 2') || str_contains(strtolower((string) $user?->jabatan), 'wadir ii'))
        || (str_contains(strtolower((string) $user?->email), 'wadir2') || str_contains(strtolower((string) $user?->email), 'wadir_2'));

    // Riwayat telaah Wadir I atau Wadir III
    $logsUsulan = ($usulan->logs ?? collect())->sortBy('id');
    $logTelaahWadir = $logsUsulan->filter(function ($log) use ($usulan) {
        $userLog = $log->user;
        $bidangLog = $userLog ? Usulan::identifikasiBidangWadir($userLog) : null;
        $tahapLog = strtolower(trim((string) $log->tahap));

        if (in_array($bidangLog, [Usulan::WADIR_I, Usulan::WADIR_III], true)) {
            return true;
        }
        if (in_array($tahapLog, ['wadir_1', 'wadir_3', 'wadir_i', 'wadir_iii', 'wadir 1', 'wadir 3', 'wadir i', 'wadir iii'], true)) {
            return true;
        }
        $bidangUsulan = $usulan->wadirBidang();
        if (in_array($bidangUsulan, [Usulan::WADIR_I, Usulan::WADIR_III], true)) {
            if (in_array($tahapLog, ['wadir', \App\Models\User::ROLE_WADIR], true) && $bidangLog !== Usulan::WADIR_II) {
                return true;
            }
        }

        return false;
    })->last();

    $bidangAsalWadir = null;
    if ($logTelaahWadir?->user) {
        $bidangAsalWadir = Usulan::identifikasiBidangWadir($logTelaahWadir->user);
    }
    if (! $bidangAsalWadir) {
        $tahapLog = strtolower(trim((string) $logTelaahWadir?->tahap));
        if (str_contains($tahapLog, '3') || str_contains($tahapLog, 'iii')) {
            $bidangAsalWadir = Usulan::WADIR_III;
        } elseif (str_contains($tahapLog, '1') || str_contains($tahapLog, 'i')) {
            $bidangAsalWadir = Usulan::WADIR_I;
        } else {
            $bidangAsalWadir = $usulan->wadirBidang();
        }
    }

    $labelWadirAsal = match ($bidangAsalWadir) {
        Usulan::WADIR_III => 'Wadir III',
        Usulan::WADIR_I => 'Wadir I',
        default => ($usulan->wadirBidang() === Usulan::WADIR_III ? 'Wadir III' : 'Wadir I'),
    };
    $labelLengkapWadirAsal = match ($bidangAsalWadir) {
        Usulan::WADIR_III => Usulan::LABEL_WADIR[Usulan::WADIR_III] ?? 'Wadir III (Bidang Kemahasiswaan dan Kerjasama)',
        Usulan::WADIR_I => Usulan::LABEL_WADIR[Usulan::WADIR_I] ?? 'Wadir I (Bidang Akademik)',
        default => Usulan::LABEL_WADIR[$usulan->wadirBidang()] ?? ($usulan->wadirBidang() === Usulan::WADIR_III ? 'Wadir III' : 'Wadir I'),
    };

    $hasTelaahWadirBidang = $logTelaahWadir !== null || (
        in_array($usulan->wadirBidang(), [Usulan::WADIR_I, Usulan::WADIR_III], true) && filled($usulan->catatan_verifikasi)
    );

    $isWadirUmumMeninjauWadir2 = ($bidangUser === null) && ($user?->hasRole(\App\Models\User::ROLE_WADIR) || str_starts_with((string) $user?->role, 'wadir')) && $hasTelaahWadirBidang;

    $tampilkanTelaahWadirII = ($isWadir2 || $isWadirUmumMeninjauWadir2) && $hasTelaahWadirBidang;
@endphp

{{-- Hasil verifikasi tahap sebelumnya --}}
@if ($hasil->isNotEmpty() || $logPrioritas || filled($usulan->catatan_verifikasi))
    <x-ui.card title="Hasil verifikasi">
        <ul class="space-y-4">
            @foreach (['perencanaan' => 'Perencanaan', 'wadir' => 'Wadir', 'spi' => 'SPI', 'direktur' => 'Direktur'] as $tahap => $label)
                @php
                    $log = $hasil->get($tahap);
                    if ($tahap === 'wadir' && ! $log && (in_array($statusValue, [\App\Enums\StatusUsulan::DiSpi->value, \App\Enums\StatusUsulan::DiDirektur->value, \App\Enums\StatusUsulan::Disahkan->value], true) || filled($usulan->catatan_verifikasi) || $hasTelaahWadirBidang)) {
                        $log = $logTelaahWadir ?: (object) [
                            'aksi' => 'teruskan',
                            'catatan' => $usulan->catatan_verifikasi,
                            'created_at' => $usulan->verified_at ? \Illuminate\Support\Carbon::parse($usulan->verified_at) : null,
                            'user' => null,
                        ];
                    }
                @endphp
                @if ($log)
                    @php
                        $labelTampilTahap = $label;
                        if ($tahap === 'wadir' && $tampilkanTelaahWadirII) {
                            $labelTampilTahap = 'Telaah '.$labelWadirAsal;
                        }
                        $catatanTampil = $log->catatan ?: ($tahap === 'wadir' ? ($usulan->catatan_verifikasi ?: null) : null);
                    @endphp
                    <li class="text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-medium text-slate-900">{{ $labelTampilTahap }}</span>
                            <x-ui.badge :color="KeputusanVerifikasi::colorDari($log->aksi)">{{ KeputusanVerifikasi::labelDari($log->aksi) }}</x-ui.badge>
                        </div>
                        <p class="text-xs text-slate-500">
                            <span class="font-medium text-slate-600">{{ $log->user?->name ?? 'Sistem' }}</span>
                            · {{ $log->created_at ? Format::tanggal($log->created_at, true) : '—' }}
                        </p>
                        <p class="mt-1 whitespace-pre-line rounded-md bg-slate-50 px-2.5 py-1.5 text-xs text-slate-700">{{ $catatanTampil ?: '—' }}</p>
                    </li>
                @endif
            @endforeach
            @if ($logPrioritas)
                @php
                    $logPrioritasNama = $logPrioritas->prioritasBaru();
                    $logPrioritasEnum = $logPrioritasNama ? PrioritasUsulan::dariNilai($logPrioritasNama) : null;
                    if (! $logPrioritasEnum) {
                        $logPrioritasEnum = PrioritasUsulan::dariNilai($usulan->getRawOriginal('prioritas'));
                    }
                    $logPrioritasLabel = $logPrioritasEnum?->label() ?? ($prioritasInfo['label'] ?? null);
                    $logPrioritasColor = $logPrioritasEnum?->color() ?? ($prioritasInfo['color'] ?? 'slate');
                    $namaPenilaiLog = $logPrioritas->user?->nama_lengkap ?: ($logPrioritas->user?->name ?? 'Sistem');
                @endphp
                <li class="border-t border-slate-100 pt-3 text-xs text-slate-500">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-medium text-slate-900">Tingkat prioritas</span>
                        @if ($logPrioritasLabel)
                            <x-ui.badge :color="$logPrioritasColor">{{ $logPrioritasLabel }}</x-ui.badge>
                        @endif
                    </div>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Prioritas ditetapkan {{ $namaPenilaiLog }} · {{ Format::tanggal($logPrioritas->created_at, true) }}
                    </p>
                </li>
            @endif
        </ul>
    </x-ui.card>
@endif

{{-- Prioritas (Perencanaan) --}}
@if ($bisaPrioritas && $tampilkanPrioritas)
    @php
        $ikuWajib = $usulan->ikus->where('sifat', 'Wajib')->count();
    @endphp
    <x-ui.card title="Tingkat prioritas" description="Wajib ditetapkan sebelum usulan diteruskan ke Wadir.">
        @if ($prioritasInfo)
            <div class="mb-3 flex items-center justify-between gap-2 rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-800" role="status">
                <div class="flex items-center gap-2">
                    <x-icon name="check-circle" class="h-4 w-4 shrink-0" />
                    <span>Prioritas tersimpan: <strong>{{ $prioritasInfo['label'] }}</strong></span>
                </div>
                <x-ui.badge :color="$prioritasInfo['color']">{{ $prioritasInfo['label'] }}</x-ui.badge>
            </div>
        @endif
        @php
            // Nilai terpilih: old() → nilai kanonik / value dari opsiPrioritas
            $rawTerpilih = old('prioritas', $prioritasInfo['value'] ?? ($prioritasInfo['nama'] ?? null));
            $enumTerpilih = PrioritasUsulan::dariNilai($rawTerpilih);
            $nilaiTerpilih = $enumTerpilih?->value ?? (string) $rawTerpilih;
            $catatanPrioritasTersimpan = $logPrioritas?->catatan;
        @endphp
        <form method="POST" action="{{ $prioritasAksi }}" class="space-y-3">
            @csrf
            <div>
                <label for="prioritas" class="block text-sm font-medium text-slate-700">Tingkat prioritas</label>
                <x-ui.select name="prioritas" class="mt-1.5" placeholder="— Pilih prioritas —"
                    :options="$opsiPrioritas"
                    :value="$nilaiTerpilih" />
                @error('prioritas')
                    <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
            <p class="text-xs text-slate-500">
                Pertimbangan: usulan ini mendukung <strong class="text-slate-700">{{ $ikuWajib }} IKU wajib</strong>
                dari {{ $usulan->ikus->count() }} IKU terpilih.
            </p>
            <div>
                <x-ui.textarea :name="$prioritasField" rows="2"
                    :value="old($prioritasField)"
                    placeholder="Keterangan (opsional)" />
                @error($prioritasField)
                    <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
            <x-ui.button type="submit" variant="secondary" class="w-full">{{ $prioritasInfo ? 'Ubah prioritas' : 'Simpan prioritas' }}</x-ui.button>
        </form>
    </x-ui.card>
@endif

{{-- Keterangan dokumen belum lengkap (Perencanaan) --}}
@if ($user->hasRole('perencanaan') && ! $readOnly)
    <x-ui.card title="Keterangan dokumen" description="Keterangan wajib diisi untuk setiap dokumen yang belum lengkap.">
        <form method="POST" action="{{ route('verifikasi.keterangan', $usulan) }}" class="space-y-4">
            @csrf
            <ul class="space-y-4">
                @foreach (\App\Models\UsulanDokumen::KATEGORI as $kategori => $label)
                    @php
                        $lengkap = $kelengkapanKategori[$kategori] ?? false;
                        $simpanan = $keteranganKategori[$kategori] ?? null;
                    @endphp
                    <li class="space-y-1.5">
                        <div class="flex items-start justify-between gap-2">
                            <span class="text-sm font-medium text-slate-700">{{ $label }}</span>
                            <x-ui.badge :color="$lengkap ? 'green' : 'amber'">{{ $lengkap ? 'Lengkap' : 'Belum lengkap' }}</x-ui.badge>
                        </div>
                        @if ($lengkap)
                            @if ($simpanan)
                                <p class="whitespace-pre-line rounded-md bg-slate-50 px-2.5 py-1.5 text-xs text-slate-700">{{ $simpanan->catatan }}</p>
                            @endif
                        @else
                            <x-ui.textarea :name="'catatan['.$kategori.']'" rows="2"
                                :value="old('catatan.'.$kategori)"
                                placeholder="Keterangan untuk dokumen yang belum lengkap…" />
                            @error('catatan.'.$kategori)
                                <p class="text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        @endif
                    </li>
                @endforeach
            </ul>
            <x-ui.button type="submit" variant="secondary" class="w-full">Simpan keterangan</x-ui.button>
        </form>
    </x-ui.card>
@endif

{{-- Keputusan verifikasi Wadir: tiga keputusan (Disetujui / Dikembalikan / Ditolak).
     Form hanya dirender saat usulan benar-benar berada di tahap Wadir. Bila usulan
     sudah diteruskan (di_spi ke atas), tampilkan penanda idempoten agar Wadir tahu
     keputusan tidak hilang — pengiriman ulang tetap ditangani backend (idempoten). --}}
@if ($user?->hasRole('wadir') && ! $readOnly && $lolosVerifikasi)
    <x-ui.card title="Verifikasi Wadir telah selesai" description="Usulan ini sudah diteruskan ke SPI." class="ring-2 ring-slate-200">
        <p class="text-sm text-slate-600">
            Keputusan Wadir sudah tersimpan pada riwayat verifikasi di atas. Mengirim ulang
            keputusan “Disetujui” bersifat idempoten dan tidak akan menggandakan penerusan ke SPI.
        </p>
    </x-ui.card>
@endif

{{-- Keputusan verifikasi SPI: tepat tiga keputusan kanonik (Disetujui /
     Dikembalikan / Ditolak) yang dikirim apa adanya ke VerifikasiController.
     Catatan wajib saat Dikembalikan/Ditolak (penanda required pada label dan
     atribut). Hasil tersimpan ditampilkan baca-saja saat pengguna tidak berhak
     memverifikasi. --}}
@php
    $logSpi = $hasil->get('spi');
@endphp

{{-- Hasil verifikasi SPI tersimpan (baca-saja): catatan, label keputusan,
     tanggal verifikasi, dan pengguna verifikator. Tampil setiap kali panel
     dimuat, termasuk setelah halaman dimuat ulang. --}}
@if ($logSpi && ! ($isSpi && $isTahapSpi && ! $readOnly))
    <x-ui.card title="Hasil verifikasi SPI" description="Keputusan yang sudah tersimpan.">
        <div class="space-y-2 text-sm" role="status" aria-live="polite">
            <div class="flex items-center justify-between gap-2">
                <span class="text-slate-500">Keputusan</span>
                <x-ui.badge :color="KeputusanVerifikasi::colorDari($logSpi->aksi)">{{ KeputusanVerifikasi::labelDari($logSpi->aksi) }}</x-ui.badge>
            </div>
            <div class="flex items-center justify-between gap-2">
                <span class="text-slate-500">Tanggal verifikasi</span>
                <span class="font-medium text-slate-800">{{ Format::tanggal($logSpi->created_at, true) }}</span>
            </div>
            <div class="flex items-center justify-between gap-2">
                <span class="text-slate-500">Verifikator</span>
                <span class="font-medium text-slate-800">{{ $logSpi->user?->name ?? 'Sistem' }}</span>
            </div>
            <div>
                <p class="text-slate-500">Catatan verifikasi</p>
                <p class="mt-1 whitespace-pre-line rounded-md bg-slate-50 px-2.5 py-1.5 text-xs text-slate-700">{{ $logSpi->catatan ?: '—' }}</p>
            </div>
        </div>
    </x-ui.card>
@endif

{{-- Keputusan final Direktur: Approve / Reject (US approval Direktur).
     Hanya tampil dan aktif bagi pengguna ber-role Direktur saat usulan berada
     di tahap Direktur. Form menuju route verifikasi.keputusan yang diproteksi
     middleware role:direktur. Reject wajib menyertai alasan; Approve opsional.
     Tombol dikunci (disabled) saat form dikirim agar dobel-klik tidak
     mengirim permintaan kedua. --}}
{{-- Usulan sudah final (Disahkan/Ditolak): status tidak dapat diubah lagi.
     Tampilkan penanda agar Direktur tahu keputusan tidak hilang; pengiriman
     ulang tetap idempoten dan ditolak backend dengan pesan konflik. --}}
@php
    $statusFinal = in_array($statusValue, [
        \App\Enums\StatusUsulan::Disahkan->value,
        \App\Enums\StatusUsulan::Ditolak->value,
    ], true);
@endphp
@if ($statusFinal && ($isDirektur || ($user?->hasRole(\App\Models\User::ROLE_DIREKTUR) ?? false)))
    <x-ui.card title="Keputusan final Direktur telah ditetapkan"
        description="Status usulan sudah final dan tidak dapat diubah lagi." class="ring-2 ring-slate-200">
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <x-ui.badge :color="$statusValue === \App\Enums\StatusUsulan::Disahkan->value ? 'green' : 'red'">
                {{ $statusValue === \App\Enums\StatusUsulan::Disahkan->value ? 'Disetujui / Disahkan' : 'Ditolak' }}
            </x-ui.badge>
            <span class="text-slate-600">Keputusan tercatat pada riwayat verifikasi di atas.</span>
        </div>
    </x-ui.card>
@endif
{{-- US-16: kelengkapan administrasi (Perencanaan) sebelum keputusan. --}}
@if ($bisaVerifikasi && $tampilkanKeputusan && ! $readOnly && ! $panelDirekturAktif && ($user?->hasRole('perencanaan') ?? false))
    <x-ui.card title="Kelengkapan dokumen" description="Ringkasan kelengkapan administrasi sebelum keputusan verifikasi.">
        <ul class="space-y-1.5">
            @foreach ($usulan->kelengkapan() as $cek)
                <li class="flex items-start gap-2 text-sm">
                    @if ($cek['ok'])
                        <x-icon name="check-circle" class="h-4 w-4 text-emerald-600" />
                    @else
                        <x-icon name="alert" class="h-4 w-4 text-amber-600" />
                    @endif
                    <span @class(['text-slate-700', 'text-amber-800' => ! $cek['ok']])>{{ $cek['label'] }}</span>
                </li>
            @endforeach
        </ul>
        @if (\App\Models\UsulanDokumen::tanpaReferensi(\App\Models\UsulanDokumen::kategoriBerlaku($usulan)))
            <div class="mt-3">
                <x-ui.badge color="amber">Tanpa referensi / perlu telaah SBM</x-ui.badge>
            </div>
        @endif
    </x-ui.card>
@endif

{{-- Form keputusan verifikasi untuk seluruh peran verifikator (Wadir, SPI, Direktur, Perencanaan).
     Disusun secara baku dan konsisten dalam tata letak vertikal:
     1. Radio button opsi keputusan
     2. Textarea catatan / rekomendasi
     3. Tombol aksi simpan verifikasi --}}
@php
    $aksiFormKeputusan = null;
    $judulFormKeputusan = 'Keputusan verifikasi';
    $deskripsiFormKeputusan = 'Tetapkan hasil verifikasi usulan ini.';
    $konfirmasiFormKeputusan = 'Ya, simpan keputusan ini?';

    // Daftar opsi kanonik untuk form: pakai prop pemanggil bila tersedia; bila
    // panel dirender tanpa prop (mis. dari halaman detail usulan), turunkan
    // dari peran pemilik tahap aktif lewat sumber tunggal VerifikasiController
    // sehingga Wadir/SPI tidak pernah melihat opsi di luar wewenangnya.
    $daftarOpsiKeputusan = $opsiKeputusan
        ?: \App\Http\Controllers\VerifikasiController::opsiKeputusanUntukUsulan($usulan);

    if (($isSpi || $isTahapSpi) && $statusValue === \App\Enums\StatusUsulan::DiSpi->value) {
        $daftarOpsiKeputusan = [
            KeputusanVerifikasi::Teruskan->value => [
                'nilai' => KeputusanVerifikasi::Teruskan->value,
                'label' => 'Teruskan',
                'bantuan' => 'Setujui dan teruskan usulan ke tahap verifikasi Direktur.',
                'warna' => 'green',
            ],
            KeputusanVerifikasi::Kembalikan->value => [
                'nilai' => KeputusanVerifikasi::Kembalikan->value,
                'label' => 'Kembalikan',
                'bantuan' => 'Kembalikan usulan ke pengusul untuk diperbaiki.',
                'warna' => 'amber',
            ],
            KeputusanVerifikasi::Tolak->value => [
                'nilai' => KeputusanVerifikasi::Tolak->value,
                'label' => 'Tolak',
                'bantuan' => 'Tolak usulan anggaran ini.',
                'warna' => 'red',
            ],
        ];
    }

    if (($isDirektur || $isTahapDirektur) && $statusValue === \App\Enums\StatusUsulan::DiDirektur->value) {
        $daftarOpsiKeputusan = [
            KeputusanVerifikasi::Sahkan->value => [
                'nilai' => KeputusanVerifikasi::Sahkan->value,
                'label' => 'Sahkan',
                'bantuan' => 'Setujui dan sahkan usulan anggaran ini.',
                'warna' => 'green',
            ],
            KeputusanVerifikasi::Tolak->value => [
                'nilai' => KeputusanVerifikasi::Tolak->value,
                'label' => 'Tolak',
                'bantuan' => 'Tolak usulan anggaran ini.',
                'warna' => 'red',
            ],
        ];
    }

    if ($bisaVerifikasi && ! $readOnly && $tampilkanKeputusan) {
        if ($panelDirekturAktif || ($isDirektur && $isTahapDirektur)) {
            $aksiFormKeputusan = route('verifikasi.keputusan', $usulan);
            $judulFormKeputusan = 'Keputusan final Direktur';
            $deskripsiFormKeputusan = 'Setujui atau tolak usulan anggaran ini.';
            $konfirmasiFormKeputusan = 'Ya, simpan keputusan final ini?';
        } elseif ($user?->hasRole('wadir') && $statusValue === \App\Enums\StatusUsulan::DiWadir->value) {
            $aksiFormKeputusan = route('verifikasi.proses', $usulan);
            $judulFormKeputusan = 'Keputusan verifikasi';
            $konfirmasiFormKeputusan = 'Ya, simpan keputusan verifikasi ini?';
        } elseif (($isSpi || ($user?->hasRole('spi') ?? false)) && $statusValue === \App\Enums\StatusUsulan::DiSpi->value) {
            $aksiFormKeputusan = route('verifikasi.proses', $usulan);
            $judulFormKeputusan = 'Keputusan verifikasi SPI';
            $konfirmasiFormKeputusan = 'Ya, simpan keputusan verifikasi SPI ini?';
        } elseif ($user?->hasRole('perencanaan')) {
            // Status tahap dikirim lewat query aksi agar validasi controller
            // tetap menerima field status tanpa markup form tambahan.
            $aksiFormKeputusan = route('verifikasi.proses', ['usulan' => $usulan, 'status' => $statusValue]);
            $judulFormKeputusan = ($user?->hasRole(\App\Models\User::ROLE_DIREKTUR) ?? false) ? 'Pengesahan' : 'Keputusan verifikasi';
        }
    }
@endphp
{{-- Riwayat telaah dan rekomendasi Wadir I atau Wadir III saat usulan ditinjau oleh Wadir II --}}
@if ($tampilkanTelaahWadirII)
    @php
        $catatanPertimbanganTelaah = $logTelaahWadir?->catatan ?: ($usulan->catatan_verifikasi ?: null);
        $aksiTelaah = (string) ($logTelaahWadir?->getRawOriginal('aksi') ?? $logTelaahWadir?->aksi ?? 'teruskan');
        $labelRekomendasiTelaah = KeputusanVerifikasi::labelDari($aksiTelaah) ?? 'Diteruskan';
        $namaPenelaah = $logTelaahWadir?->user?->nama_lengkap ?: ($logTelaahWadir?->user?->name ?: $labelWadirAsal);
        $waktuTelaah = $logTelaahWadir?->created_at ?: ($usulan->verified_at ? \Illuminate\Support\Carbon::parse($usulan->verified_at) : null);
    @endphp
    <x-ui.card title="Riwayat telaah dan rekomendasi {{ $labelWadirAsal }}"
        description="Telaah verifikasi, catatan pertimbangan, dan rekomendasi dari {{ $labelLengkapWadirAsal }}."
        class="border-indigo-200 bg-indigo-50/40">
        <div class="space-y-3 text-sm">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-indigo-100 pb-2">
                <div class="flex items-center gap-2">
                    <x-ui.badge color="indigo">{{ $labelWadirAsal }}</x-ui.badge>
                    <x-ui.badge :color="KeputusanVerifikasi::colorDari($aksiTelaah)">
                        {{ $labelRekomendasiTelaah }}
                    </x-ui.badge>
                </div>
                <span class="text-xs text-slate-500">
                    Diverifikasi oleh <span class="font-medium text-slate-800">{{ $namaPenelaah }}</span>
                    @if ($waktuTelaah)
                        · <span class="tabular-nums">{{ Format::tanggal($waktuTelaah, true) }}</span>
                    @endif
                </span>
            </div>

            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-600">Catatan pertimbangan</p>
                <p class="mt-1 whitespace-pre-line rounded-md bg-white px-3 py-2 text-slate-800 ring-1 ring-inset ring-indigo-100 shadow-sm">
                    {{ $catatanPertimbanganTelaah ?: 'Tidak ada catatan pertimbangan khusus dari '.$labelWadirAsal.'.' }}
                </p>
            </div>

            <dl class="grid gap-2 text-xs text-slate-600 sm:grid-cols-2">
                <div class="flex items-center justify-between gap-2">
                    <dt class="text-slate-500">Rekomendasi</dt>
                    <dd class="font-semibold text-slate-900">{{ $labelRekomendasiTelaah }}</dd>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <dt class="text-slate-500">Penelaah</dt>
                    <dd class="font-medium text-slate-900">{{ $namaPenelaah }}</dd>
                </div>
            </dl>
        </div>
    </x-ui.card>
@endif

@if ($aksiFormKeputusan)
    @php
        $kelasWarna = [
            'green' => 'border-emerald-600 bg-emerald-50/60',
            'amber' => 'border-amber-500 bg-amber-50/60',
            'red' => 'border-red-600 bg-red-50/60',
            'slate' => 'border-slate-400 bg-slate-50',
        ];

        $nilaiWajibCatatan = collect($daftarOpsiKeputusan)
            ->map(function ($item, $kunci): ?string {
                $nama = is_array($item) ? ($item['nama'] ?? $item['nilai'] ?? null) : (is_string($kunci) && KeputusanVerifikasi::dariNilai($kunci) !== null ? $kunci : $item);
                $enum = KeputusanVerifikasi::dariNilai($nama);

                return ($enum !== null && $enum->wajibCatatan()) ? $enum->value : null;
            })
            ->filter()
            ->values()
            ->all();

        $terpilihKeputusan = old('keputusan');
    @endphp

    <x-ui.card :title="$judulFormKeputusan" :description="$deskripsiFormKeputusan" class="ring-2 ring-blue-600/20" id="panel-form-keputusan">
        <form method="POST" action="{{ $aksiFormKeputusan }}" class="space-y-4" id="form-keputusan"
            x-data="{ keputusan: @js($terpilihKeputusan), wajibCatatan: @js($nilaiWajibCatatan) }"
            onsubmit="if (confirm(@js($konfirmasiFormKeputusan))) { const btn = this.querySelector('button[type=\'submit\']'); if (btn) { setTimeout(() => { btn.disabled = true; }, 0); } return true; } return false;">
            @csrf

            {{-- 1. Radio button opsi keputusan (tersusun vertikal) --}}
            <fieldset class="space-y-2">
                <legend class="sr-only">Keputusan verifikasi</legend>
                @foreach ($daftarOpsiKeputusan as $kunci => $opsiItem)
                    @php
                        $kunciSah = is_string($kunci) && KeputusanVerifikasi::dariNilai($kunci) !== null;
                        $namaOpsi = is_array($opsiItem)
                            ? ($opsiItem['nama'] ?? $opsiItem['nilai'] ?? $kunci)
                            : ($kunciSah ? $kunci : $opsiItem);
                        $enum = KeputusanVerifikasi::dariNilai($namaOpsi);
                    @endphp
                    @continue($enum === null)
                    @php
                        $nilai = $enum->value;
                        $label = is_array($opsiItem)
                            ? ($opsiItem['label'] ?? $enum->label())
                            : ($kunciSah && is_string($opsiItem) && $opsiItem !== '' ? $opsiItem : $enum->label());
                        $bantuan = is_array($opsiItem) ? ($opsiItem['bantuan'] ?? null) : null;
                        $warna = is_array($opsiItem) ? ($opsiItem['warna'] ?? $enum->color()) : $enum->color();
                        $kelas = str_contains($warna, 'border-')
                            ? $warna
                            : ($kelasWarna[$warna] ?? $kelasWarna['slate']);
                    @endphp
                    <label @class(['flex gap-3 rounded-lg border border-slate-200 p-3 cursor-pointer hover:border-slate-300 transition-colors'])
                        :class="keputusan === '{{ $nilai }}' && '{{ $kelas }}'">
                        <input type="radio" name="keputusan" value="{{ $nilai }}"
                            x-model="keputusan" @checked($terpilihKeputusan === $nilai)
                            class="mt-0.5 border-slate-300 text-blue-600 focus:ring-blue-600">
                        <span class="block">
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

            {{-- 2. Textarea catatan rekomendasi / catatan verifikasi (tersusun vertikal di bawah opsi keputusan) --}}
            <div>
                <label for="catatan" class="block text-sm font-medium text-slate-700">
                    Catatan / rekomendasi
                    <span x-show="wajibCatatan.includes(keputusan)" x-cloak aria-hidden="true" class="text-red-500">*</span>
                    <span x-show="wajibCatatan.includes(keputusan)" x-cloak class="ml-1 text-xs font-normal text-red-600">(wajib untuk keputusan ini)</span>
                    <span x-show="! wajibCatatan.includes(keputusan)" x-cloak class="ml-1 text-xs font-normal text-slate-500">(opsional)</span>
                </label>
                <x-ui.textarea id="catatan" name="catatan" rows="3"
                    ::required="wajibCatatan.includes(keputusan)"
                    ::aria-required="wajibCatatan.includes(keputusan) ? 'true' : 'false'"
                    ::placeholder="wajibCatatan.includes(keputusan) ? 'Wajib diisi untuk keputusan ini…' : 'Catatan / rekomendasi (opsional)'"
                    :value="old('catatan')"
                    placeholder="Catatan / rekomendasi (opsional)" />
                @error('catatan')
                    <p id="catatan-error" class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            {{-- 3. Tombol aksi verifikasi (tersusun vertikal di bawah catatan) --}}
            <x-ui.button type="submit" class="w-full" id="tombol-simpan-keputusan">Simpan keputusan</x-ui.button>
        </form>
    </x-ui.card>
@endif
