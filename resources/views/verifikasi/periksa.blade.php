@php
    use App\Enums\KeputusanVerifikasi;
    use App\Enums\StatusUsulan;
    use App\Models\User;
    use App\Models\Usulan;
    use App\Models\UsulanDokumen;
    use App\Support\Format;

    $kelengkapan = $kelengkapan ?? [];

    // Daftar opsi keputusan kanonik dikirim controller
    // (VerifikasiController::opsiKeputusanUntukUsulan) sesuai pemilik tahap
    // aktif. Tidak ada string literal keputusan di markup radio: seluruh opsi
    // dirender dari daftar ini.
    $opsiKeputusan = $opsiKeputusan ?? [];

    $berkas = ($usulan->dokumens ?? collect())->reject(fn ($dok) => $dok->isPenandaKategori());

    $dokumenKak = $berkas->filter(function ($dok) {
        $teks = strtolower($dok->kategori.' '.$dok->kategoriLabel().' '.$dok->nama_asli);

        return str_contains($teks, 'kak') || str_contains($teks, 'tor');
    });

    $totalRab = (float) ($usulan->total_rab ?? 0);
    if ($totalRab <= 0) {
        $totalRab = (float) ($usulan->rabItems?->sum('jumlah') ?? 0);
    }

    $belumLengkap = collect($kelengkapan)->filter(fn ($status) => $status !== 'lengkap');
    $jumlahKategori = count($kelengkapan);
    $jumlahLengkap = $jumlahKategori - $belumLengkap->count();
    $semuaLengkap = $belumLengkap->isEmpty();

    $user = auth()->user();
    if ($user && $user->role !== User::ROLE_WADIR && str_starts_with((string) $user->role, 'wadir')) {
        if (! $user->wadir_bidang) {
            $user->wadir_bidang = Usulan::identifikasiBidangWadir($user);
        }
        $user->role = User::ROLE_WADIR;
    }
    $isPerencanaan = $user?->hasRole(User::ROLE_PERENCANAAN) ?? false;
    $isWadir = ($user?->hasRole(User::ROLE_WADIR, ...User::WADIR_PILIHAN) ?? false)
        || str_starts_with((string) $user?->role, 'wadir');
    $isSpi = ($user?->hasRole(User::ROLE_SPI) ?? false)
        || strtolower((string) $user?->role) === User::ROLE_SPI;
    $isDirektur = $user?->hasRole(User::ROLE_DIREKTUR) ?? false;

    $statusUsulan = $usulan->status instanceof StatusUsulan
        ? $usulan->status
        : StatusUsulan::dariNilai($usulan->getRawOriginal('status'));
    $statusValue = $statusUsulan?->value ?? $usulan->getRawOriginal('status');
    $statusLabel = $statusUsulan?->label() ?? (is_string($statusValue) && $statusValue !== '' ? $statusValue : '—');
    $statusColor = $statusUsulan?->color() ?? 'slate';

    $isTahapWadir = $statusValue === StatusUsulan::DiWadir->value;
    $isTahapSpi = $statusValue === StatusUsulan::DiSpi->value;
    $isTahapDirektur = $statusValue === StatusUsulan::DiDirektur->value;

    // Untuk verifikator Wadir di tahap Wadir, pastikan opsi keputusan terstandar
    // (Teruskan, Kembalikan, Tolak) dengan format kanonik yang aman dan jelas.
    if ($isTahapWadir || $isWadir) {
        $opsiKeputusan = [
            KeputusanVerifikasi::Teruskan->value => [
                'nilai' => KeputusanVerifikasi::Teruskan->value,
                'label' => 'Teruskan',
                'bantuan' => 'Setujui dan teruskan usulan ke tahap verifikasi SPI.',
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

    // Untuk verifikator SPI di tahap SPI, pastikan opsi keputusan terstandar
    // (Teruskan, Kembalikan, Tolak) dengan format kanonik yang aktif dan jelas.
    if ($isTahapSpi || $isSpi) {
        $opsiKeputusan = [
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

    // Untuk verifikator Direktur di tahap Direktur, pastikan opsi keputusan terstandar
    // (Sahkan dan Tolak) dengan format kanonik yang aktif dan jelas.
    if ($isTahapDirektur || $isDirektur) {
        $opsiKeputusan = [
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

    // Kartu "Ringkasan isian pengusul" tidak perlu dirender bagi peran Wadir,
    // SPI, dan Direktur, serta bagi Perencanaan pada usulan berstatus Diajukan:
    // informasinya sudah tercakup pada kartu pemeriksaan di atas.
    $sembunyikanRingkasan = ($user?->hasRole(User::ROLE_WADIR, User::ROLE_SPI, User::ROLE_DIREKTUR, ...User::WADIR_PILIHAN) ?? false)
        || $isWadir
        || $isSpi
        || $isDirektur
        || $isTahapDirektur
        || ($isPerencanaan && $statusValue === StatusUsulan::Diajukan->value);

    $bisaVerifikasi = ($user?->can('verify', $usulan) ?? false)
        || ($isWadir && $isTahapWadir)
        || ($isSpi && $isTahapSpi)
        || ($isDirektur && $isTahapDirektur);

    // Pemilik tahap aktif adalah pengguna yang berhak memutuskan usulan pada
    // status saat ini. Status disimpan sebagai string; perbandingan dilakukan
    // ke nilai mentah agar tidak bergantung pada keberhasilan cast enum.
    $tahapAktif = [
        StatusUsulan::Diajukan->value => [User::ROLE_PERENCANAAN],
        StatusUsulan::DiWadir->value => [User::ROLE_WADIR, ...User::WADIR_PILIHAN],
        StatusUsulan::DiSpi->value => [User::ROLE_SPI],
        StatusUsulan::DiDirektur->value => [User::ROLE_DIREKTUR],
    ][$statusValue] ?? null;
    $pemilikTahapAktif = $tahapAktif !== null && (
        $user?->hasRole(...(array) $tahapAktif)
        || ($statusValue === StatusUsulan::DiWadir->value && $isWadir)
        || ($statusValue === StatusUsulan::DiSpi->value && $isSpi)
        || ($statusValue === StatusUsulan::DiDirektur->value && $isDirektur)
    );

    $readOnly = (bool) ($readOnly ?? false)
        || ($isSpi && ! $isTahapSpi)
        || ($isDirektur && ! $isTahapDirektur)
        || (($user?->hasRole(User::ROLE_WADIR, User::ROLE_DIREKTUR, ...User::WADIR_PILIHAN) || $isWadir) && ! $pemilikTahapAktif);

    if ($isWadir && $isTahapWadir) {
        $readOnly = false;
    }

    if ($isSpi && $isTahapSpi) {
        $readOnly = false;
    }

    if ($isDirektur && $isTahapDirektur) {
        $readOnly = false;
    }

    if (method_exists($usulan, 'loadMissing')) {
        $usulan->loadMissing(['logs.user']);
    }

    // Form prioritas inline tidak dirender di halaman periksa. Penilaian
    // prioritas tetap tersedia lewat halaman khusus (tombol "Nilai prioritas"),
    // sehingga field catatan keputusan di komponen bersama tetap menjadi
    // satu-satunya kontrol ber-id/name "catatan" pada tahap mana pun. Tanpa ini
    // field catatan prioritas dan catatan keputusan memakai id yang sama
    // sehingga label serta pesan error keputusan bisa salah sasaran.

    if (method_exists($usulan, 'loadMissing')) {
        $usulan->loadMissing('penilaiPrioritas');
    }
    $logPrioritas = $usulan->logs
        ? $usulan->logs->where('aksi', \App\Models\UsulanLog::AKSI_PRIORITAS)->last()
        : null;
    $penilaiPrioritas = $usulan->penilaiPrioritas ?: $logPrioritas?->user;
    $waktuPrioritas = $usulan->prioritas_dinilai_pada ?? $logPrioritas?->created_at;

    $prioritasInfo = $prioritasInfo ?? (function () use ($usulan): ?array {
        $raw = $usulan->getRawOriginal('prioritas');
        if ($raw === null || $raw === '') {
            return null;
        }

        $enum = $raw instanceof \App\Enums\PrioritasUsulan
            ? $raw
            : \App\Enums\PrioritasUsulan::dariNilai($raw);

        if ($enum === null) {
            return ['value' => $raw, 'label' => $raw, 'color' => 'slate'];
        }

        return ['value' => $enum->value, 'label' => $enum->label(), 'color' => $enum->color()];
    })();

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
        $bidangUsulan = method_exists($usulan, 'wadirBidang') ? $usulan->wadirBidang() : null;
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
            $bidangAsalWadir = method_exists($usulan, 'wadirBidang') ? $usulan->wadirBidang() : null;
        }
    }

    $wadirBidangNilai = method_exists($usulan, 'wadirBidang') ? $usulan->wadirBidang() : null;
    $labelWadirAsal = match ($bidangAsalWadir) {
        Usulan::WADIR_III => 'Wadir III',
        Usulan::WADIR_I => 'Wadir I',
        default => ($wadirBidangNilai === Usulan::WADIR_III ? 'Wadir III' : 'Wadir I'),
    };
    $labelLengkapWadirAsal = match ($bidangAsalWadir) {
        Usulan::WADIR_III => Usulan::LABEL_WADIR[Usulan::WADIR_III] ?? 'Wadir III (Bidang Kemahasiswaan dan Kerjasama)',
        Usulan::WADIR_I => Usulan::LABEL_WADIR[Usulan::WADIR_I] ?? 'Wadir I (Bidang Akademik)',
        default => Usulan::LABEL_WADIR[$wadirBidangNilai ?? ''] ?? ($wadirBidangNilai === Usulan::WADIR_III ? 'Wadir III' : 'Wadir I'),
    };

    $hasTelaahWadirBidang = $logTelaahWadir !== null || (
        in_array($wadirBidangNilai, [Usulan::WADIR_I, Usulan::WADIR_III], true) && filled($usulan->catatan_verifikasi ?? null)
    ) || ($isTahapSpi && filled($usulan->catatan_verifikasi ?? null));

    $isWadirUmumMeninjauWadir2 = ($bidangUser === null) && $isWadir && $hasTelaahWadirBidang;

    $tampilkanTelaahWadirII = ($isWadir2 || $isWadirUmumMeninjauWadir2) && $hasTelaahWadirBidang;

    $isUserWadir = $isWadir;
    $bidangWadirUser = $bidangUser;
    $labelBidangWadirUser = $bidangWadirUser ? (Usulan::LABEL_WADIR[$bidangWadirUser] ?? \App\Models\Unit::WADIR_BIDANG[$bidangWadirUser] ?? $bidangWadirUser) : null;
    $bidangUnitPengusulKode = $usulan->unit?->wadir_bidang ?? (method_exists($usulan, 'wadirBidang') ? $usulan->wadirBidang() : null);
    $bidangUnitPengusulLabel = $usulan->unit?->wadirBidangLabel() ?? (\App\Models\Unit::WADIR_BIDANG[$bidangUnitPengusulKode] ?? null);
    $bidangUnitPengusulLengkap = method_exists($usulan, 'wadirBidangLabel') ? $usulan->wadirBidangLabel() : null;
    $sesuaiBidang = $bidangWadirUser ? ($bidangWadirUser === $bidangUnitPengusulKode) : true;
@endphp

<x-app-layout>
    <x-slot name="title">Periksa {{ $usulan->nomor ?? 'Usulan' }}</x-slot>
    <x-slot name="header"><span class="text-sm text-slate-500">Verifikasi · Pemeriksaan kelengkapan</span></x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        {{-- Banner notifikasi sukses keputusan verifikasi dan navigasi alur penelaahan Wadir --}}
        @php
            $pesanSukses = session('success') ?? session('status') ?? session('pesan');
        @endphp
        @if (session('success') || session('status') || session('pesan'))
            <div class="flex flex-col gap-3 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-emerald-800 shadow-sm sm:flex-row sm:items-center sm:justify-between" role="status" aria-live="polite">
                <div class="flex items-start gap-3">
                    <x-icon name="check-circle" class="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" />
                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <x-ui.badge color="green">Berhasil</x-ui.badge>
                            <span class="font-semibold text-emerald-900">Keputusan verifikasi berhasil disimpan</span>
                        </div>
                        <p class="text-sm text-emerald-800">{{ $pesanSukses }}</p>
                    </div>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    <x-ui.button variant="secondary" :href="route('verifikasi.index')" class="w-full sm:w-auto">
                        Kembali ke daftar antrean verifikasi
                    </x-ui.button>
                </div>
            </div>
        @endif

        @if ($readOnly)
            <div class="flex items-start gap-3 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700" role="status">
                <x-ui.badge color="slate">Baca-saja</x-ui.badge>
                <p class="flex-1">
                    @if ($isSpi)
                        Telaah SPI atas usulan yang telah diverifikasi Wadir. Seluruh informasi RAB, total
                        anggaran, TOR/KAK, IKU, hasil verifikasi, dan prioritas ditampilkan tanpa opsi mengubah data.
                    @else
                        Usulan ini berada di tahap verifikasi {{ $statusLabel }} dan bukan
                        wewenang Anda untuk diputuskan. Seluruh data ditampilkan tanpa opsi mengubah.
                    @endif
                </p>
            </div>
        @endif

        {{-- Keempat tahap (Perencanaan, Wadir, SPI, Direktur) memakai blok header
             yang sama: tautan "‹ Kembali" ke daftar verifikasi, judul kegiatan
             dari usulan yang sedang dibuka, lalu satu baris meta berpemisah "·"
             berisi nomor usulan, unit kerja, tahun anggaran, dan total anggaran.
             Struktur markup mengikuti x-ui.page-header pada usulan/show.blade.php. --}}
        <x-ui.page-header :title="$usulan->judul_kegiatan ?? 'Usulan Anggaran'" :back="route('verifikasi.index')">
            <x-slot name="description">
                <span class="inline-flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span class="font-mono font-medium text-slate-700">{{ $usulan->nomor ?? '—' }}</span>
                    <span aria-hidden="true">·</span>
                    <span>{{ $usulan->unit?->nama_unit ?? '—' }}</span>
                    @if ($bidangUnitPengusulLabel)
                        <span aria-hidden="true">·</span>
                        <span title="{{ $bidangUnitPengusulLengkap ?? 'Bidang '.$bidangUnitPengusulLabel }}">Bidang {{ $bidangUnitPengusulLabel }}</span>
                    @endif
                    <span aria-hidden="true">·</span>
                    <span>TA {{ $usulan->tahun?->tahun ?? '—' }}</span>
                    <span aria-hidden="true">·</span>
                    <span class="tabular-nums">{{ Format::rupiah($totalRab) }}</span>
                </span>
            </x-slot>
            <x-slot name="actions">
                <x-ui.badge :color="$semuaLengkap ? 'green' : 'amber'">
                    {{ $jumlahLengkap }}/{{ $jumlahKategori }} jenis dokumen lengkap
                </x-ui.badge>
                {{-- Perencanaan tidak lagi melihat badge prioritas maupun tombol
                     "Kembali ke daftar" di deretan aksi ini. Badge prioritas
                     dirender bersama tombol "Nilai prioritas" setelah kartu
                     Catatan verifikasi. Peran lain (Wadir/SPI/Direktur) tetap
                     sama seperti sebelumnya. --}}
                @unless ($isPerencanaan)
                    @if ($prioritasInfo)
                        <x-ui.badge :color="$prioritasInfo['color']">{{ $prioritasInfo['label'] }}</x-ui.badge>
                    @else
                        <x-ui.badge color="slate">Belum dinilai</x-ui.badge>
                    @endif
                    <x-ui.button variant="secondary" :href="route('verifikasi.index')">Kembali ke daftar</x-ui.button>
                @endunless
            </x-slot>
        </x-ui.page-header>

        {{-- Penanda bidang binaan Wadir dan kesesuaian unit pengusul --}}
        @if ($isUserWadir && $bidangWadirUser)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-blue-200 bg-blue-50/70 px-4 py-3 text-sm text-blue-900">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-medium text-slate-700">Bidang binaan Anda:</span>
                    <x-ui.badge color="blue">{{ $labelBidangWadirUser }}</x-ui.badge>
                    <span class="text-slate-400">·</span>
                    <span class="text-slate-600">Unit pengusul: <strong class="text-slate-800">{{ $usulan->unit?->nama_unit ?? '—' }}</strong></span>
                    <span class="text-slate-400">·</span>
                    <span class="text-slate-600">Bidang binaan unit: <strong class="text-slate-800">{{ $bidangUnitPengusulLengkap ?? '—' }}</strong></span>
                </div>
                <div>
                    @if ($sesuaiBidang)
                        <x-ui.badge color="green">Sesuai bidang binaan</x-ui.badge>
                    @elseif ($isWadir2 && $hasTelaahWadirBidang)
                        <x-ui.badge color="amber">Telaah lanjutan Wadir II</x-ui.badge>
                    @else
                        <x-ui.badge color="red">Di luar bidang binaan</x-ui.badge>
                    @endif
                </div>
            </div>
        @endif

        {{-- Riwayat verifikasi & hasil telaah per tahap --}}
        @php
            // Hasil verifikasi diambil dari data yang disiapkan controller
            // (VerifikasiController::hasilVerifikasiPerTahap) agar tidak ada
            // query/lazy-load tambahan saat view dirender. Bila variabel tidak
            // tersedia (render di luar controller), susun fallback dari relasi
            // logs yang sudah di-eager load.
            $hasilVerifikasi = $hasilVerifikasi ?? (function () use ($usulan): array {
                $namaTahap = ['perencanaan' => 'Perencanaan', 'wadir' => 'Wadir', 'spi' => 'SPI', 'direktur' => 'Direktur'];
                $hasil = [];
                $logs = ($usulan->logs ?? collect())
                    ->filter(fn ($log) => KeputusanVerifikasi::dariNilai($log->getRawOriginal('aksi') ?? $log->aksi) !== null)
                    ->sortBy('id');
                foreach ($namaTahap as $tahap => $nama) {
                    $log = $logs->where('tahap', $tahap)->last();
                    if ($log === null) {
                        continue;
                    }
                    $aksi = (string) $log->getRawOriginal('aksi');
                    $hasil[$tahap] = [
                        'tahap' => $nama,
                        'keputusan' => $aksi,
                        'label' => KeputusanVerifikasi::labelDari($aksi),
                        'catatan' => $log->catatan,
                        'tanggal' => $log->created_at,
                        'user' => $log->user,
                    ];
                }

                return $hasil;
            })();

            $logKembalikan = ($usulan->logs ?? collect())
                ->where('aksi', KeputusanVerifikasi::Kembalikan->value)
                ->sortBy('id')
                ->last();
            $labelTahapKembalikan = $logKembalikan ? ([
                \App\Models\User::ROLE_PERENCANAAN => 'Perencanaan',
                \App\Models\User::ROLE_WADIR => 'Wadir',
                \App\Models\User::ROLE_SPI => 'SPI',
                \App\Models\User::ROLE_DIREKTUR => 'Direktur',
            ][$logKembalikan->tahap] ?? ucfirst((string) $logKembalikan->tahap)) : null;
        @endphp

        {{-- Kontainer Grid Pemeriksaan Usulan: Area Konten Utama dan Kolom Samping Panel Verifikasi --}}
        <div class="grid gap-6 lg:grid-cols-3">
            {{-- Area Konten Utama (lebar 2 kolom pada layar besar): Identitas Usulan & Berkas (TOR, RAB, Data Dukung) --}}
            <div class="min-w-0 space-y-6 lg:col-span-2">
                {{-- (1) Identitas usulan --}}
                <x-ui.card title="Identitas usulan">
                    <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                        <div>
                            <dt class="text-xs font-medium text-slate-500">Nomor usulan</dt>
                            <dd class="mt-0.5 font-mono font-medium text-slate-900">{{ $usulan->nomor ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">Judul kegiatan</dt>
                            <dd class="mt-0.5 font-medium text-slate-900">{{ $usulan->judul_kegiatan ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">Unit kerja</dt>
                            <dd class="mt-0.5 text-slate-900">{{ $usulan->unit?->nama_unit ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">Bidang binaan unit</dt>
                            <dd class="mt-0.5 text-slate-900">
                                @if ($bidangUnitPengusulLabel)
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-medium text-slate-800">{{ $bidangUnitPengusulLengkap ?? 'Bidang '.$bidangUnitPengusulLabel }}</span>
                                        <x-ui.badge color="blue">Bidang {{ $bidangUnitPengusulLabel }}</x-ui.badge>
                                    </div>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">Tahun anggaran</dt>
                            <dd class="mt-0.5 tabular-nums text-slate-900">{{ $usulan->tahun?->tahun ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">Status usulan</dt>
                            <dd class="mt-1">
                                <x-ui.badge :color="$statusColor">{{ $statusLabel }}</x-ui.badge>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">Total RAB</dt>
                            <dd class="mt-0.5 font-semibold tabular-nums text-slate-900">{{ Format::rupiah($totalRab) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">Kategori prioritas</dt>
                            <dd class="mt-1">
                                @if ($prioritasInfo)
                                    <x-ui.badge :color="$prioritasInfo['color'] ?? 'slate'">{{ $prioritasInfo['label'] ?? '—' }}</x-ui.badge>
                                @else
                                    <x-ui.badge color="slate">Belum dinilai</x-ui.badge>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">Dinilai oleh</dt>
                            <dd class="mt-0.5 text-slate-900">{{ $penilaiPrioritas?->nama_lengkap ?? $penilaiPrioritas?->name ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">Waktu penetapan</dt>
                            <dd class="mt-0.5 tabular-nums text-slate-900">{{ $waktuPrioritas ? Format::tanggal($waktuPrioritas, true) : '—' }}</dd>
                        </div>
                    </dl>
                </x-ui.card>

                {{-- (2) Dokumen berkas Kerangka Acuan Kerja (TOR/KAK) --}}
                <x-ui.card title="Kerangka Acuan Kerja (TOR/KAK)">
                    <dl class="space-y-4 text-sm">
                        @foreach (Usulan::WAJIB_KAK as $field => $label)
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $label }}</dt>
                                <dd class="mt-1 whitespace-pre-line leading-relaxed text-slate-800">{{ $usulan->{$field} ?: '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>

                    <div class="mt-5 border-t border-slate-100 pt-4">
                        <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Dokumen KAK/TOR</h3>
                        <ul class="space-y-2">
                            @forelse ($dokumenKak as $dok)
                                <li class="flex items-center gap-3 rounded-lg border border-slate-200 p-3">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-red-50 text-xs font-bold text-red-600">PDF</span>
                                    <div class="min-w-0">
                                        <a href="{{ route('usulan.dokumen.download', [$usulan, $dok]) }}" target="_blank"
                                            class="block truncate text-sm font-medium text-slate-900 hover:text-blue-700 hover:underline">{{ $dok->nama_asli }}</a>
                                        <p class="text-xs text-slate-500">{{ $dok->kategoriLabel() }} · {{ $dok->ukuranLabel() }}</p>
                                    </div>
                                </li>
                            @empty
                                <li class="text-sm text-slate-500">Dokumen KAK/TOR belum diunggah.</li>
                            @endforelse
                        </ul>
                    </div>
                </x-ui.card>

                {{-- (3) Dokumen berkas Rencana Anggaran Biaya (RAB) --}}
                <x-ui.card title="Rencana Anggaran Biaya (RAB)" :padding="false">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-3">
                        <p class="text-xs text-slate-500">Rincian item anggaran usulan beserta total nilainya.</p>
                        @if ($statusValue === \App\Enums\StatusUsulan::Disahkan->value)
                            <div class="flex items-center gap-2">
                                <x-ui.button variant="secondary" size="sm" :href="route('usulan.rkakl', $usulan)" target="_blank">
                                    Cetak RKAKL (PDF)
                                </x-ui.button>
                            </div>
                        @endif
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="px-4 py-2.5">Uraian</th>
                                    <th class="px-4 py-2.5 text-right">Volume</th>
                                    <th class="px-4 py-2.5">Satuan</th>
                                    <th class="px-4 py-2.5 text-right">Harga satuan</th>
                                    <th class="px-4 py-2.5 text-right">Jumlah</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-700">
                                @forelse ($usulan->rabItems as $item)
                                    <tr>
                                        <td class="px-4 py-2.5">{{ $item->uraian }}</td>
                                        <td class="whitespace-nowrap px-4 py-2.5 text-right tabular-nums">{{ Format::angka($item->volume) }}</td>
                                        <td class="whitespace-nowrap px-4 py-2.5">{{ $item->satuan }}</td>
                                        <td class="whitespace-nowrap px-4 py-2.5 text-right tabular-nums">{{ Format::rupiah($item->harga_satuan) }}</td>
                                        <td class="whitespace-nowrap px-4 py-2.5 text-right font-medium tabular-nums">{{ Format::rupiah($item->jumlah) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">Belum ada item RAB.</td></tr>
                                @endforelse
                            </tbody>
                            @if ($usulan->rabItems->isNotEmpty())
                                <tfoot class="border-t border-slate-200 bg-slate-50">
                                    <tr>
                                        <td colspan="4" class="px-4 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">Total</td>
                                        <td class="whitespace-nowrap px-4 py-2.5 text-right font-semibold tabular-nums text-slate-900">{{ Format::rupiah($totalRab) }}</td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </x-ui.card>

                {{-- (4) Ringkasan isian pengusul berdampingan dengan Dokumen data dukung --}}
                @php
                    $kelasGridRingkasan = ($sembunyikanRingkasan || $isTahapDirektur || $isDirektur)
                        ? 'grid grid-cols-1 gap-6'
                        : 'grid grid-cols-1 gap-6 lg:grid-cols-2';
                @endphp
                <div class="{{ $kelasGridRingkasan }}">
                    {{-- Ringkasan isian pengusul (partial bersama) --}}
                    @unless ($isTahapDirektur || $isDirektur)
                        @unless ($sembunyikanRingkasan)
                            @include('usulan._ringkasan-isian', ['usulan' => $usulan, 'prioritasInfo' => $prioritasInfo ?? null])
                        @endunless
                    @endunless

                    {{-- Dokumen data dukung: hanya kategori yang dipilih/diunggah pengusul --}}
                    @php
                        $daftarKategori = $kategoriDokumenTerpilih ?? [];
                    @endphp
                    <x-ui.card title="Dokumen data dukung" description="Status kelengkapan dan seluruh dokumen terunggah per jenis." :padding="false">
                        @if (empty($daftarKategori))
                            <div class="px-5 py-4 text-sm text-slate-500">Belum ada kategori dokumen data dukung yang dipilih pengusul.</div>
                        @else
                            <ul class="divide-y divide-slate-100">
                                @foreach ($daftarKategori as $kategori => $info)
                                    @php
                                        $label = $info['label'] ?? UsulanDokumen::label($kategori);
                                        $lengkap = ($info['status'] ?? 'belum lengkap') === 'lengkap';
                                        $penanda = (bool) ($info['penanda'] ?? false)
                                            || UsulanDokumen::tanpaReferensi($kategori);
                                        $daftarDokumen = $info['dokumens'] ?? collect();
                                    @endphp
                                    <li class="px-5 py-4">
                                        <div class="flex flex-wrap items-start justify-between gap-2">
                                            <p class="text-sm font-medium text-slate-800">{{ $label }}</p>
                                            @unless ($penanda)
                                                <x-ui.badge :color="$lengkap ? 'green' : 'amber'">{{ $lengkap ? 'Lengkap' : 'Belum lengkap' }}</x-ui.badge>
                                            @endunless
                                        </div>
                                        @if ($penanda && $daftarDokumen->isEmpty())
                                            <p class="mt-2 text-sm text-slate-600">Dipilih sebagai pengganti dokumen data dukung, tidak memerlukan unggahan.</p>
                                        @endif
                                        @if ($daftarDokumen->isNotEmpty())
                                            <ul class="mt-3 space-y-2">
                                                @foreach ($daftarDokumen as $dok)
                                                    <li class="flex items-center gap-3">
                                                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded bg-red-50 text-[10px] font-bold text-red-600">PDF</span>
                                                        <div class="min-w-0">
                                                            <a href="{{ route('usulan.dokumen.download', [$usulan, $dok]) }}" target="_blank"
                                                                class="block truncate text-sm font-medium text-slate-900 hover:text-blue-700 hover:underline">{{ $dok->nama_asli }}</a>
                                                            <p class="text-xs text-slate-500">{{ $dok->ukuranLabel() }} · diunggah {{ Format::tanggal($dok->created_at, true) }}</p>
                                                        </div>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </x-ui.card>
                </div>

                {{-- (5) Data pendukung penilaian prioritas: nilai usulan + IKU terkait --}}
                @php
                    $nilaiUsulan = (float) ($usulan->total_rab ?? 0);
                    if ($nilaiUsulan <= 0) {
                        $nilaiUsulan = (float) ($usulan->rabItems?->sum('jumlah') ?? 0);
                    }
                    $ikuTerkait = $usulan->ikus ?? collect();
                    $ikuWajib = $ikuTerkait->where('sifat', 'Wajib')->count();
                    $ikuPilihan = $ikuTerkait->where('sifat', 'Pilihan')->count();
                @endphp
                <x-ui.card title="Data pendukung penilaian prioritas"
                    description="Nilai usulan dan IKU terkait sebagai bahan pertimbangan penentuan tingkat prioritas.">
                    <div class="grid gap-6 lg:grid-cols-3">
                        <div class="lg:col-span-1">
                            <div class="rounded-lg border border-slate-200 bg-slate-50 p-4">
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Nilai usulan</p>
                                <p class="mt-1 text-2xl font-bold tabular-nums text-slate-900">{{ Format::rupiah($nilaiUsulan) }}</p>
                                <p class="mt-1 text-xs text-slate-500">Sesuai data tersimpan (total RAB usulan).</p>
                            </div>
                            <dl class="mt-4 space-y-3 text-sm">
                                <div class="flex items-center justify-between gap-2">
                                    <dt class="text-slate-500">Jumlah IKU terkait</dt>
                                    <dd class="font-semibold tabular-nums text-slate-900">{{ $ikuTerkait->count() }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <dt class="text-slate-500">IKU sifat wajib</dt>
                                    <dd><x-ui.badge color="amber">{{ $ikuWajib }}</x-ui.badge></dd>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <dt class="text-slate-500">IKU sifat pilihan</dt>
                                    <dd><x-ui.badge color="slate">{{ $ikuPilihan }}</x-ui.badge></dd>
                                </div>
                            </dl>
                        </div>

                        <div class="lg:col-span-2">
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Daftar IKU terkait</p>
                            <ul class="mt-2 divide-y divide-slate-100">
                                @forelse ($ikuTerkait as $iku)
                                    <li class="flex items-start gap-3 py-2.5">
                                        <span class="mt-0.5 shrink-0 rounded bg-slate-100 px-2 py-0.5 font-mono text-xs font-semibold text-slate-700">{{ $iku->kode_iku }}</span>
                                        <div class="min-w-0 flex-1">
                                            <p class="text-sm font-medium text-slate-800">{{ $iku->nama_iku }}</p>
                                            @if ($iku->target)
                                                <p class="text-xs text-slate-500">Target: {{ $iku->target }}</p>
                                            @endif
                                        </div>
                                        <x-ui.badge :color="$iku->sifat === 'Wajib' ? 'amber' : 'slate'">{{ $iku->sifat }}</x-ui.badge>
                                    </li>
                                @empty
                                    <li class="py-3 text-sm text-slate-500">Belum ada IKU terkait pada usulan ini.</li>
                                @endforelse
                            </ul>
                        </div>
                    </div>
                </x-ui.card>

                {{-- (6) Riwayat verifikasi & log catatan verifikator tahap sebelumnya --}}
                @php
                    $tahapRingkas = [
                        User::ROLE_PERENCANAAN => 'perencanaan',
                        User::ROLE_WADIR => 'wadir',
                    ];
                    if (isset($hasilVerifikasi['spi']) || $user?->hasRole(User::ROLE_DIREKTUR)) {
                        $tahapRingkas[User::ROLE_SPI] = 'spi';
                    }
                    $catatanDokumenLengkap = collect($kelompokCatatan ?? [])->filter(fn ($k) => filled($k['catatan']));
                @endphp
                <x-ui.card id="riwayat-verifikasi-sebelumnya"
                    title="Tingkat prioritas &amp; hasil verifikasi"
                    description="Ringkasan prioritas serta riwayat keputusan dan catatan verifikasi tahap sebelumnya (baca-saja).">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <div class="rounded-lg border border-slate-200 px-4 py-3" id="blok-informasi-prioritas">
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Kategori prioritas</p>
                                <span class="text-[11px] text-slate-400">Informasi prioritas</span>
                            </div>
                            <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                @if ($prioritasInfo)
                                    <x-ui.badge :color="$prioritasInfo['color']">{{ $prioritasInfo['label'] }}</x-ui.badge>
                                    @if ($waktuPrioritas)
                                        <span class="text-xs text-slate-500">{{ Format::tanggal($waktuPrioritas, true) }}</span>
                                    @endif
                                    @if ($penilaiPrioritas)
                                        <span class="text-xs text-slate-500">oleh {{ $penilaiPrioritas->nama_lengkap ?: ($penilaiPrioritas->name ?: 'Penilai') }}</span>
                                    @endif
                                @else
                                    <x-ui.badge color="slate">Belum dinilai</x-ui.badge>
                                @endif
                            </div>
                            @if ($logPrioritas && filled($logPrioritas->catatan))
                                <p class="mt-2 whitespace-pre-line text-sm text-slate-700">{{ $logPrioritas->catatan }}</p>
                            @endif
                        </div>
                        @foreach ($tahapRingkas as $tahap => $kunciTahap)
                            @php
                                $logHasil = $hasilVerifikasi[$kunciTahap] ?? null;
                                if ($kunciTahap === 'wadir' && ! $logHasil) {
                                    if ($hasTelaahWadirBidang || $isTahapSpi || in_array($statusValue, [StatusUsulan::DiSpi->value, StatusUsulan::DiDirektur->value, StatusUsulan::Disahkan->value], true) || filled($usulan->catatan_verifikasi)) {
                                        $aksiTelaah = (string) ($logTelaahWadir?->getRawOriginal('aksi') ?? $logTelaahWadir?->aksi ?? 'teruskan');
                                        $tglWadir = $logTelaahWadir?->created_at ?: ($usulan->verified_at ? \Illuminate\Support\Carbon::parse($usulan->verified_at) : null);
                                        $logHasil = [
                                            'tahap' => 'Telaah '.$labelWadirAsal,
                                            'keputusan' => $aksiTelaah,
                                            'label' => KeputusanVerifikasi::labelDari($aksiTelaah) ?? 'Diteruskan',
                                            'catatan' => $logTelaahWadir?->catatan ?: ($usulan->catatan_verifikasi ?: null),
                                            'tanggal' => $tglWadir,
                                            'user' => $logTelaahWadir?->user,
                                        ];
                                    }
                                } elseif ($kunciTahap === 'wadir' && empty($logHasil['catatan']) && filled($usulan->catatan_verifikasi)) {
                                    $logHasil['catatan'] = $usulan->catatan_verifikasi;
                                }
                                $labelTahapCard = $logHasil['tahap'] ?? ucfirst($kunciTahap);
                                if ($kunciTahap === 'wadir' && ($tampilkanTelaahWadirII || $hasTelaahWadirBidang)) {
                                    $labelTahapCard = 'Telaah '.$labelWadirAsal;
                                }
                            @endphp
                            <div class="rounded-lg border border-slate-200 px-4 py-3">
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Verifikasi {{ $labelTahapCard }}</p>
                                <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                    @if ($logHasil)
                                        <x-ui.badge :color="KeputusanVerifikasi::colorDari($logHasil['keputusan'] ?? null)">{{ $logHasil['label'] ?? '—' }}</x-ui.badge>
                                        <span class="text-xs text-slate-500">{{ ! empty($logHasil['tanggal']) ? Format::tanggal($logHasil['tanggal'], true) : '—' }}</span>
                                        <span class="text-xs text-slate-500">oleh {{ $logHasil['user']?->nama_lengkap ?: ($logHasil['user']?->name ?: $labelTahapCard) }}</span>
                                    @else
                                        <x-ui.badge color="slate">Belum diverifikasi</x-ui.badge>
                                    @endif
                                </div>
                                @if ($logHasil && filled($logHasil['catatan'] ?? null))
                                    <div class="mt-2 text-sm text-slate-700">
                                        @if ($kunciTahap === 'wadir' && ($tampilkanTelaahWadirII || $hasTelaahWadirBidang))
                                            <p class="text-xs font-semibold text-slate-500">Catatan pertimbangan &amp; rekomendasi {{ $labelWadirAsal }}:</p>
                                        @endif
                                        <p class="whitespace-pre-line">{{ $logHasil['catatan'] }}</p>
                                    </div>
                                @elseif ($logHasil)
                                    <p class="mt-2 text-sm text-slate-500">Tidak ada catatan verifikasi.</p>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    @if ($catatanDokumenLengkap->isNotEmpty())
                        <div class="mt-4 border-t border-slate-100 pt-3">
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">Catatan verifikasi kelengkapan dokumen (Perencanaan)</p>
                            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ($catatanDokumenLengkap as $k)
                                    <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-3 text-xs">
                                        <div class="flex items-center justify-between gap-1 mb-1">
                                            <span class="font-semibold text-slate-700">{{ $k['label'] }}</span>
                                            <x-ui.badge :color="$k['lengkap'] ? 'green' : 'amber'">{{ $k['lengkap'] ? 'Lengkap' : 'Belum lengkap' }}</x-ui.badge>
                                        </div>
                                        <p class="whitespace-pre-line text-slate-600">{{ $k['catatan'] }}</p>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </x-ui.card>
            </div>

            {{-- Kolom Samping (lebar 1 kolom pada layar besar): Panel Verifikasi & Form Keputusan --}}
            <div class="min-w-0 space-y-6 lg:col-span-1">
                @if ($isPerencanaan)
                    {{-- US-16: kelengkapan administrasi (Perencanaan) sebelum keputusan. --}}
                    @if ($bisaVerifikasi && ! $readOnly)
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

                    {{-- (7) Satu-satunya form catatan verifikasi Perencanaan: tiga kelompok catatan TOR/KAK, RAB, Data Dukung --}}
                    @php
                        $kelompokCatatan = $kelompokCatatan ?? [];
                        $bisaSimpanCatatan = ($isPerencanaan || $bisaVerifikasi) && ! $readOnly;
                    @endphp
                    <x-ui.card title="Catatan verifikasi"
                        description="Catatan wajib diisi pada kelompok dokumen yang belum lengkap.">
                        <form method="POST" action="{{ route('verifikasi.keterangan', $usulan) }}" class="space-y-5">
                            @csrf
                            <ul class="space-y-5">
                                @forelse ($kelompokCatatan as $k)
                                    @php
                                        $lengkap = (bool) ($k['lengkap'] ?? false);
                                    @endphp
                                    <li class="space-y-1.5">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <span class="text-sm font-medium text-slate-700">{{ $k['label'] }}</span>
                                            <x-ui.badge :color="$lengkap ? 'green' : 'amber'">{{ $lengkap ? 'Lengkap' : 'Belum lengkap' }}</x-ui.badge>
                                        </div>

                                        @if ($bisaSimpanCatatan)
                                            @error('catatan.'.$k['kunci'])
                                                <p class="text-sm text-red-600">{{ $message }}</p>
                                            @enderror
                                            <x-ui.textarea :name="'catatan['.$k['kunci'].']'" rows="3"
                                                :value="old('catatan.'.$k['kunci'])"
                                                placeholder="Tuliskan catatan verifikasi untuk {{ $k['label'] }}…" />
                                        @else
                                            <p class="whitespace-pre-line rounded-md bg-slate-50 px-3 py-2 text-sm text-slate-700">{{ filled($k['catatan']) ? $k['catatan'] : '—' }}</p>
                                        @endif
                                    </li>
                                @empty
                                    <li class="text-sm text-slate-500">Belum ada kelompok catatan verifikasi.</li>
                                @endforelse
                            </ul>

                            @if ($bisaSimpanCatatan)
                                <div class="flex items-center justify-end gap-2 border-t border-slate-100 pt-4">
                                    <x-ui.button type="submit" class="w-full">Simpan catatan</x-ui.button>
                                </div>
                            @endif
                        </form>
                    </x-ui.card>

                    {{-- Aksi prioritas Perencanaan --}}
                    <div class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
                        <p class="text-xs font-semibold uppercase tracking-wide text-blue-800">Informasi penilaian prioritas</p>
                        <ul class="mt-2 list-disc space-y-1 pl-5">
                            <li>Usulan yang sudah lolos verifikasi perlu ditetapkan tingkat prioritasnya (Tinggi / Sedang / Rendah).</li>
                            <li>Penetapan prioritas tidak mengubah status verifikasi usulan.</li>
                            <li>Tombol Nilai prioritas membuka halaman penilaian prioritas.</li>
                        </ul>
                        @if ($prioritasInfo)
                            <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-blue-200 pt-2 text-xs">
                                <span class="font-medium text-blue-950">Prioritas ditetapkan:</span>
                                <x-ui.badge :color="$prioritasInfo['color']">{{ $prioritasInfo['label'] }}</x-ui.badge>
                                @if ($penilaiPrioritas)
                                    <span class="text-blue-900">oleh <strong class="font-semibold">{{ $penilaiPrioritas->nama_lengkap ?: ($penilaiPrioritas->name ?: 'Penilai') }}</strong></span>
                                @endif
                                @if ($waktuPrioritas)
                                    <span class="text-blue-900 tabular-nums">pada {{ Format::tanggal($waktuPrioritas, true) }}</span>
                                @endif
                            </div>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-2">
                        @if ($prioritasInfo)
                            <div class="mr-auto flex flex-wrap items-center gap-2 text-xs text-slate-600">
                                <span class="font-medium">Kategori prioritas:</span>
                                <x-ui.badge :color="$prioritasInfo['color']">{{ $prioritasInfo['label'] }}</x-ui.badge>
                                @if ($penilaiPrioritas)
                                    <span>oleh <span class="font-medium text-slate-800">{{ $penilaiPrioritas->nama_lengkap ?: ($penilaiPrioritas->name ?: 'Penilai') }}</span></span>
                                @endif
                                @if ($waktuPrioritas)
                                    <span class="tabular-nums text-slate-500">({{ Format::tanggal($waktuPrioritas, true) }})</span>
                                @endif
                            </div>
                        @else
                            <x-ui.badge color="slate">Belum dinilai</x-ui.badge>
                        @endif
                        @if ($isPerencanaan && ! $readOnly)
                            <x-ui.button size="md" variant="primary" :href="route('verifikasi.prioritas', $usulan)">Nilai prioritas</x-ui.button>
                        @endif
                    </div>

                    {{-- Catatan pengembalian usulan --}}
                    @if ($logKembalikan)
                        <x-ui.card title="Catatan pengembalian usulan"
                            description="Catatan verifikasi yang disampaikan saat usulan dikembalikan untuk diperbaiki."
                            class="border-amber-200 bg-amber-50/40">
                            <div class="space-y-3 text-sm">
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-ui.badge color="amber">Dikembalikan</x-ui.badge>
                                    <span class="text-xs text-slate-600">oleh verifikasi <span class="font-medium text-slate-800">{{ $labelTahapKembalikan }}</span></span>
                                </div>
                                <p class="whitespace-pre-line rounded-md bg-white px-3 py-2 text-slate-800 ring-1 ring-inset ring-amber-100">{{ $logKembalikan->catatan ?: '—' }}</p>
                                <dl class="grid gap-2 text-xs text-slate-600 sm:grid-cols-2">
                                    <div class="flex items-center justify-between gap-2">
                                        <dt class="text-slate-500">Tanggal verifikasi</dt>
                                        <dd class="font-medium tabular-nums text-slate-800">{{ Format::tanggal($logKembalikan->created_at, true) }}</dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-2">
                                        <dt class="text-slate-500">Verifikator</dt>
                                        <dd class="font-medium text-slate-800">{{ $logKembalikan->user?->nama_lengkap ?? $logKembalikan->user?->name ?? 'Sistem' }}</dd>
                                    </div>
                                </dl>
                            </div>
                        </x-ui.card>
                    @endif

                    {{-- Form keputusan Perencanaan --}}
                    @php
                        $tampilkanKeputusanPerencanaan = $isPerencanaan && $bisaVerifikasi && ! $readOnly;
                    @endphp
                    @if ($tampilkanKeputusanPerencanaan && ! empty($opsiKeputusan))
                        <x-ui.card title="Keputusan verifikasi" description="Tetapkan hasil verifikasi usulan ini." class="ring-2 ring-blue-600/20">
                            <form method="POST"
                                action="{{ route('verifikasi.proses', ['usulan' => $usulan, 'status' => $statusValue]) }}"
                                class="space-y-4"
                                onsubmit="return confirm('Ya, simpan keputusan verifikasi ini?')">
                                @csrf

                                <fieldset class="space-y-2">
                                    <legend class="sr-only">Keputusan verifikasi</legend>
                                    @foreach ($opsiKeputusan as $kunciOpsi => $opsiItem)
                                        @php
                                            $kunciSah = is_string($kunciOpsi) && KeputusanVerifikasi::dariNilai($kunciOpsi) !== null;
                                            $mentah = is_array($opsiItem)
                                                ? ($opsiItem['nama'] ?? $opsiItem['nilai'] ?? $kunciOpsi)
                                                : ($kunciSah ? $kunciOpsi : $opsiItem);
                                            $enum = KeputusanVerifikasi::dariNilai($mentah);
                                        @endphp
                                        @continue($enum === null)
                                        @php
                                            $nilaiKeputusan = $enum->value;
                                            $labelKeputusan = is_array($opsiItem)
                                                ? ($opsiItem['label'] ?? $enum->label())
                                                : ($kunciSah && is_string($opsiItem) && $opsiItem !== '' ? $opsiItem : $enum->label());
                                        @endphp
                                        <label class="flex gap-3 rounded-lg border border-slate-200 p-3 cursor-pointer hover:border-slate-300">
                                            <input type="radio" name="keputusan" value="{{ $nilaiKeputusan }}"
                                                @checked(old('keputusan') === $nilaiKeputusan)
                                                class="mt-0.5 border-slate-300 text-blue-600 focus:ring-blue-600">
                                            <span class="block text-sm font-medium text-slate-900">{{ $labelKeputusan }}</span>
                                        </label>
                                    @endforeach
                                </fieldset>
                                @error('keputusan')
                                    <p class="text-sm text-red-600">{{ $message }}</p>
                                @enderror

                                <div>
                                    <label for="catatan" class="block text-sm font-medium text-slate-700">
                                        Catatan / rekomendasi
                                        <span class="ml-1 text-xs font-normal text-slate-500">(wajib untuk Kembalikan/Tolak)</span>
                                    </label>
                                    <textarea id="catatan" name="catatan" rows="3"
                                        @class([
                                            'mt-1.5 block w-full rounded-md border-0 px-3 py-2 text-sm text-slate-900 shadow-sm ring-1 ring-inset placeholder:text-slate-400 focus:ring-2 focus:ring-inset',
                                            'ring-slate-300 focus:ring-blue-600' => ! $errors->has('catatan'),
                                            'ring-red-400 focus:ring-red-500' => $errors->has('catatan'),
                                        ])>{{ old('catatan') }}</textarea>
                                    @error('catatan')
                                        <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>

                                @if ($bisaVerifikasi)
                                    <x-ui.button type="submit" class="w-full">Simpan keputusan</x-ui.button>
                                @endif
                            </form>
                        </x-ui.card>
                    @endif
                @else
                    {{-- Catatan pengembalian usulan untuk verifikator selain Perencanaan --}}
                    @if ($logKembalikan)
                        <x-ui.card title="Catatan pengembalian usulan"
                            description="Catatan verifikasi yang disampaikan saat usulan dikembalikan untuk diperbaiki."
                            class="border-amber-200 bg-amber-50/40">
                            <div class="space-y-3 text-sm">
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-ui.badge color="amber">Dikembalikan</x-ui.badge>
                                    <span class="text-xs text-slate-600">oleh verifikasi <span class="font-medium text-slate-800">{{ $labelTahapKembalikan }}</span></span>
                                </div>
                                <p class="whitespace-pre-line rounded-md bg-white px-3 py-2 text-slate-800 ring-1 ring-inset ring-amber-100">{{ $logKembalikan->catatan ?: '—' }}</p>
                                <dl class="grid gap-2 text-xs text-slate-600 sm:grid-cols-2">
                                    <div class="flex items-center justify-between gap-2">
                                        <dt class="text-slate-500">Tanggal verifikasi</dt>
                                        <dd class="font-medium tabular-nums text-slate-800">{{ $logKembalikan->created_at ? Format::tanggal($logKembalikan->created_at, true) : '—' }}</dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-2">
                                        <dt class="text-slate-500">Verifikator</dt>
                                        <dd class="font-medium text-slate-800">{{ $logKembalikan->user?->nama_lengkap ?? $logKembalikan->user?->name ?? 'Sistem' }}</dd>
                                    </div>
                                </dl>
                            </div>
                        </x-ui.card>
                    @endif

                    {{-- Blok riwayat rekomendasi dan telaah Wadir --}}
                    @if ($hasTelaahWadirBidang && ! $tampilkanTelaahWadirII)
                        @php
                            $catatanPertimbanganTelaah = $logTelaahWadir?->catatan ?: ($usulan->catatan_verifikasi ?: null);
                            $aksiTelaah = (string) ($logTelaahWadir?->getRawOriginal('aksi') ?? $logTelaahWadir?->aksi ?? 'teruskan');
                            $labelRekomendasiTelaah = KeputusanVerifikasi::labelDari($aksiTelaah) ?? 'Diteruskan';
                            $namaPenelaah = $logTelaahWadir?->user?->nama_lengkap ?: ($logTelaahWadir?->user?->name ?: $labelWadirAsal);
                            $waktuTelaah = $logTelaahWadir?->created_at ?: ($usulan->verified_at ? \Illuminate\Support\Carbon::parse($usulan->verified_at) : null);
                        @endphp
                        <x-ui.card id="riwayat-rekomendasi-wadir"
                            title="Riwayat rekomendasi {{ $labelWadirAsal }}"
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
                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-600">Catatan pertimbangan &amp; rekomendasi</p>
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

                    {{-- Panel verifikasi bersama Wadir, SPI, dan Direktur --}}
                    <x-usulan.panel-verifikasi :usulan="$usulan"
                        :opsi-keputusan="$opsiKeputusan"
                        :read-only="$readOnly" :tampilkan-keputusan="true" />
                @endif
            </div>
        </div>

        {{-- Navigasi alur penelaahan: tombol kembali ke daftar antrean verifikasi Wadir, SPI, dan Direktur --}}
        @if ($isUserWadir || $isSpi || $isDirektur)
            <div class="flex items-center justify-between border-t border-slate-200 pt-4">
                <x-ui.button variant="secondary" :href="route('verifikasi.index')">
                    &larr; Kembali ke daftar antrean verifikasi
                </x-ui.button>
            </div>
        @endif

    </div>
</x-app-layout>
