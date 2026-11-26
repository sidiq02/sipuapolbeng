@php
    use App\Enums\PrioritasUsulan;
    use App\Enums\StatusUsulan;
    use App\Models\Unit;
    use App\Models\User;
    use App\Models\Usulan;
    use App\Models\UsulanDokumen;
    use App\Support\Format;

    // Label status "Diajukan" dibaca dari enum aman. Tidak memakai
    // StatusUsulan::Diajukan->label() di view karena nama kasus enum
    // (Diajukan) bertabrakan dengan konstanta kelas StatusUsulan (PHP 8.2).
    $STATUS_DIAJUKAN_LABEL = StatusUsulan::labelDari('diajukan');

    $queueMode = request()->routeIs('verifikasi.index');
    $user = auth()->user();
    $isSpi = $user?->hasRole(User::ROLE_SPI) ?? false;
    $isWadir = ($user?->hasRole(User::ROLE_WADIR) ?? false) || str_starts_with((string) $user?->role, 'wadir');
    $bidangWadirAktif = $user ? Usulan::identifikasiBidangWadir($user) : null;
    $labelBidangWadirAktif = $bidangWadirAktif
        ? (Usulan::LABEL_WADIR[$bidangWadirAktif] ?? Unit::WADIR_BIDANG[$bidangWadirAktif] ?? strtoupper($bidangWadirAktif))
        : null;
    $labelSingkatBidangWadir = $bidangWadirAktif
        ? (Unit::WADIR_BIDANG[$bidangWadirAktif] ?? $labelBidangWadirAktif)
        : null;

    // SPI hanya menelaah: seluruh tampilan read-only, tanpa aksi nilai prioritas.
    $bolehNilai = ($user?->hasRole(User::ROLE_PERENCANAAN) ?? false) && ! $isSpi;
    $bolehLihatTerverifikasi = ($user?->hasRole(User::ROLE_PERENCANAAN) ?? false)
        || $isWadir
        || $isSpi
        || ($user?->hasRole(User::ROLE_DIREKTUR) ?? false);

    // Resolusi prioritas yang aman terhadap nilai lama/tersimpan tidak baku.
    // Kolom prioritas ber-cast enum; nilai nama seperti "Tinggi" (dari data
    // lama) tidak boleh membuat render daftar gagal. Membaca nilai mentah lalu
    // memetakan ke enum tanpa mengubah data.
    $prioritasInfo = function (Usulan $usulan): ?array {
        $raw = $usulan->getRawOriginal('prioritas');
        if ($raw === null || $raw === '') {
            return null;
        }

        $enum = $raw instanceof PrioritasUsulan
            ? $raw
            : (PrioritasUsulan::tryFrom($raw) ?? match (strtolower($raw)) {
                'tinggi' => PrioritasUsulan::TINGGI,
                'sedang' => PrioritasUsulan::SEDANG,
                'rendah' => PrioritasUsulan::RENDAH,
                default => null,
            });

        if ($enum === null) {
            return ['value' => $raw, 'label' => $raw, 'color' => 'slate'];
        }

        return ['value' => $enum->value, 'label' => $enum->label(), 'color' => $enum->color()];
    };

    $judul = [
        'perencanaan' => 'Usulan yang diajukan unit kerja dan menunggu pemeriksaan Perencanaan.',
        'wadir' => 'Usulan yang sudah diverifikasi dan diprioritaskan Perencanaan.',
        'spi' => 'Usulan yang disetujui Wadir dan menunggu telaah SPI.',
        'direktur' => 'Usulan yang lolos verifikasi SPI dan menunggu pengesahan.',
    ][auth()->user()->role] ?? '';

    // Pesan hasil aksi verifikasi dari redirect controller: "success" berisi
    // teks kanonik pesanHasil(), sedangkan "status" dipakai jalur kompatibilitas.
    // Ditampilkan apa adanya tanpa mengubah teks pesan.
    $pesanHasilVerifikasi = session('success') ?? session('status');
@endphp

@if ($queueMode)
    <x-app-layout>
        <x-slot name="title">Antrean Verifikasi</x-slot>
        <x-slot name="header">
            <span class="text-sm text-slate-500">
                Verifikasi · {{ auth()->user()->roleLabel() }}
                @if ($isWadir && $labelBidangWadirAktif)
                    · <span class="font-medium text-slate-700">{{ $labelBidangWadirAktif }}</span>
                @endif
            </span>
        </x-slot>

        <div class="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
            <x-ui.page-header :title="auth()->user()->hasRole('direktur') ? 'Pengesahan Usulan' : 'Antrean Verifikasi'" :description="$judul" />

            @if ($pesanHasilVerifikasi)
                <x-ui.card class="border-emerald-200 bg-emerald-50">
                    <div class="flex items-start gap-3 text-sm text-emerald-900" role="status" aria-live="polite">
                        <x-ui.badge color="green">Berhasil</x-ui.badge>
                        <p class="flex-1">{{ $pesanHasilVerifikasi }}</p>
                    </div>
                </x-ui.card>
            @endif

            {{-- Penanda bidang Wadir yang aktif --}}
            @if ($isWadir && $labelBidangWadirAktif)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
                    <div class="flex items-center gap-2">
                        <span class="font-medium text-slate-700">Bidang binaan aktif:</span>
                        <x-ui.badge color="blue">{{ $labelBidangWadirAktif }}</x-ui.badge>
                    </div>
                    <p class="text-xs text-blue-700">
                        Antrean verifikasi menampilkan usulan dari unit kerja binaan {{ $labelSingkatBidangWadir }}.
                    </p>
                </div>
            @endif

            {{-- Pintasan khusus SPI: daftar usulan yang sudah diteruskan/diverifikasi Wadir --}}
            @if ($isSpi)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
                    <p class="flex-1">
                        Sebagai SPI Anda dapat menelaah usulan yang telah diverifikasi Wadir beserta RAB,
                        total anggaran, TOR/KAK, IKU, hasil verifikasi, dan tingkat prioritasnya. Tampilan bersifat baca-saja.
                    </p>
                    <a href="{{ request()->fullUrlWithQuery(['tab' => 'terverifikasi', 'page' => null]) }}"
                        class="inline-flex items-center gap-1.5 rounded-md bg-blue-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-blue-700">
                        Lihat usulan terverifikasi Wadir
                    </a>
                </div>
            @endif

            {{-- Tab --}}
            <nav class="flex gap-1 border-b border-slate-200" aria-label="Tab">
                @php
                    $tabs = ['antrean' => 'Perlu diproses', 'riwayat' => 'Sudah diproses'];
                    if ($bolehLihatTerverifikasi) {
                        $tabs['terverifikasi'] = $isSpi
                            ? 'Terverifikasi Wadir'
                            : (auth()->user()->hasRole(\App\Models\User::ROLE_WADIR)
                                ? 'Terverifikasi (sudah diteruskan Perencanaan)'
                                : 'Terverifikasi');
                    }
                @endphp
                @foreach ($tabs as $key => $label)
                    <a href="{{ request()->fullUrlWithQuery(['tab' => $key, 'page' => null]) }}"
                        @if ($tab === $key) aria-current="page" @endif
                        @class([
                            '-mb-px inline-flex items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium',
                            'border-blue-600 text-blue-700' => $tab === $key,
                            'border-transparent text-slate-500 hover:text-slate-800' => $tab !== $key,
                        ])>
                        {{ $label }}
                        @if ($key === 'antrean')
                            <span @class(['rounded-full px-2 py-0.5 text-xs tabular-nums', 'bg-blue-600 text-white' => $antreanCount, 'bg-slate-100 text-slate-500' => ! $antreanCount])>{{ $antreanCount }}</span>
                        @endif
                    </a>
                @endforeach
            </nav>

            <x-ui.search placeholder="Cari judul atau nomor…">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <x-ui.select name="tahun" :options="$tahunOptions" :value="$tahunId" placeholder="Semua tahun" class="sm:w-32" />
                <x-ui.select name="unit" :options="$unitOptions" :value="request('unit')" placeholder="Semua unit" class="sm:w-56" />
                <x-ui.select name="prioritas" :options="PrioritasUsulan::options()" :value="request('prioritas')" placeholder="Semua prioritas" class="sm:w-40" />
            </x-ui.search>

            @if ($tab === 'terverifikasi')
                @if ($isSpi)
                    <p class="text-sm text-slate-500">
                        Usulan yang telah diverifikasi Wadir, diurutkan menurut tingkat prioritas (Tinggi → Sedang → Rendah).
                    </p>
                @endif
                @php
                    $pesanKosongTerverifikasi = $isSpi
                        ? 'Belum ada usulan terverifikasi Wadir.'
                        : 'Belum ada usulan yang diteruskan/diverifikasi Wadir.';
                @endphp
                {{-- Satu tabel saja untuk kedua kondisi: <x-ui.table> sudah
                     merender pesan $empty (termasuk empty state terverifikasi)
                     sekaligus paginator {{ $usulans->links() }} di dalam slot
                     paginator. Tidak perlu tabel kedua untuk kondisi kosong. --}}
                <x-ui.table :paginator="$usulans" :empty="$pesanKosongTerverifikasi">
                    <x-slot name="head">
                        <th class="px-4 py-3">Nomor</th>
                        <th class="px-4 py-3">Usulan</th>
                        <th class="px-4 py-3">Unit kerja</th>
                        <th class="px-4 py-3 text-right">Nilai usulan</th>
                        <th class="px-4 py-3">Prioritas</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </x-slot>

                    @foreach ($usulans as $u)
                        @php
                            // Total anggaran: kolom total_rab bila terisi, selain itu
                            // jumlah agregat rab_items (withSum) lalu rincian item.
                            $nilai = (float) ($u->total_rab ?? 0);
                            if ($nilai <= 0) {
                                $nilai = (float) ($u->rab_items_sum ?? 0);
                            }
                            if ($nilai <= 0) {
                                $nilai = (float) ($u->rabItems?->sum('jumlah') ?? 0);
                            }
                        @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-600">{{ $u->nomor }}</td>
                            <td class="px-4 py-3">
                                <a href="{{ route('verifikasi.show', $u) }}" class="font-medium text-slate-900 hover:text-blue-700 hover:underline">{{ $u->judul_kegiatan }}</a>
                                <p class="text-xs text-slate-500">
                                    @if ($u->ikus->isNotEmpty())
                                        IKU: {{ $u->ikus->pluck('kode_iku')->implode(', ') }}
                                        @if ($u->iku_wajib_count)
                                            · {{ $u->iku_wajib_count }} wajib
                                        @endif
                                    @else
                                        Tanpa IKU terkait
                                    @endif
                                </p>
                            </td>
                            <td class="px-4 py-3 text-slate-600">
                                <p class="font-medium text-slate-900">{{ $u->unit->nama_unit }}</p>
                                @php
                                    $bidangUnitKode = $u->unit?->wadir_bidang ?? $u->wadirBidang();
                                    $labelBidangUnit = $u->unit?->wadirBidangLabel() ?? (Unit::WADIR_BIDANG[$bidangUnitKode] ?? null);
                                @endphp
                                @if ($labelBidangUnit)
                                    <div class="mt-1">
                                        <x-ui.badge color="slate" title="{{ $u->wadirBidangLabel() }}">Bidang {{ $labelBidangUnit }}</x-ui.badge>
                                    </div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-slate-900">{{ Format::rupiah($nilai) }}</td>
                            <td class="px-4 py-3">
                                @php $prioritas = $prioritasInfo($u); @endphp
                                @if ($prioritas)
                                    <x-ui.badge :color="$prioritas['color']">{{ $prioritas['label'] }}</x-ui.badge>
                                @else
                                    <x-ui.badge color="slate">Belum dinilai</x-ui.badge>
                                @endif
                                @if ($bolehNilai)
                                    <a href="{{ route('verifikasi.prioritas', $u) }}" class="mt-1 block text-xs font-medium text-blue-700 hover:underline">
                                        {{ $prioritas ? 'Ubah prioritas' : 'Nilai prioritas' }}
                                    </a>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <x-ui.badge :color="StatusUsulan::colorDari($u->getRawOriginal('status'))">{{ StatusUsulan::labelDari($u->getRawOriginal('status')) }}</x-ui.badge>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                @if ($isSpi)
                                    {{-- SPI membuka detail verifikasi (verifikasi.show), bukan
                                         verifikasi.periksa yang mensyaratkan ability verify. --}}
                                    <x-ui.button size="sm" variant="ghost" :href="route('verifikasi.show', $u)">Lihat detail</x-ui.button>
                                @else
                                    <x-ui.button size="sm" variant="primary" :href="route('verifikasi.periksa', $u)">Periksa</x-ui.button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @else
            <x-ui.table :paginator="$usulans" :empty="$tab === 'antrean' ? 'Tidak ada usulan yang menunggu. Antrean bersih.' : 'Belum ada usulan yang Anda proses.'">
                <x-slot name="head">
                    <th class="px-4 py-3">Usulan</th>
                    <th class="px-4 py-3">Unit kerja</th>
                    <th class="px-4 py-3 text-right">Total</th>
                    <th class="px-4 py-3">Prioritas</th>
                    <th class="px-4 py-3">{{ $tab === 'antrean' ? 'Diajukan' : 'Status' }}</th>
                    <th class="px-4 py-3"><span class="sr-only">Aksi</span></th>
                </x-slot>

                @foreach ($usulans as $u)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <a href="{{ route('usulan.show', $u) }}" class="font-medium text-slate-900 hover:text-blue-700 hover:underline">{{ $u->judul_kegiatan }}</a>
                            <p class="text-xs text-slate-500"><span class="font-mono">{{ $u->nomor }}</span>
                                @if ($u->iku_wajib_count) · {{ $u->iku_wajib_count }} IKU wajib @endif
                            </p>
                            @if (UsulanDokumen::usulanTanpaReferensi($u))
                                <div class="mt-1">
                                    <x-ui.badge color="amber">Tanpa referensi / perlu telaah SBM</x-ui.badge>
                                </div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-slate-600">
                            <p class="font-medium text-slate-900">{{ $u->unit->nama_unit }}</p>
                            @php
                                $bidangUnitKode = $u->unit?->wadir_bidang ?? $u->wadirBidang();
                                $labelBidangUnit = $u->unit?->wadirBidangLabel() ?? (Unit::WADIR_BIDANG[$bidangUnitKode] ?? null);
                            @endphp
                            @if ($labelBidangUnit)
                                <div class="mt-1">
                                    <x-ui.badge color="slate" title="{{ $u->wadirBidangLabel() }}">Bidang {{ $labelBidangUnit }}</x-ui.badge>
                                </div>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ Format::rupiah((float) ($u->total_rab ?? 0) > 0 ? $u->total_rab : ($u->rab_items_sum ?? 0)) }}</td>
                        <td class="px-4 py-3">
                            @php $prioritas = $prioritasInfo($u); @endphp
                            @if ($prioritas)
                                <x-ui.badge :color="$prioritas['color']">{{ $prioritas['label'] }}</x-ui.badge>
                            @else
                                <x-ui.badge color="slate">Belum dinilai</x-ui.badge>
                            @endif
                            @if ($bolehNilai)
                                <a href="{{ route('verifikasi.prioritas', $u) }}" class="mt-1 block text-xs font-medium text-blue-700 hover:underline">
                                    {{ $prioritas ? 'Ubah prioritas' : 'Nilai prioritas' }}
                                </a>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-4 py-3">
                            @if ($tab === 'antrean')
                                <span class="text-slate-600">{{ Format::tanggal($u->submitted_at) }}</span>
                                <span class="block text-xs text-slate-400">{{ $u->submitted_at?->locale('id')->diffForHumans() }}</span>
                            @else
                                <x-ui.badge :color="StatusUsulan::colorDari($u->getRawOriginal('status'))">{{ StatusUsulan::labelDari($u->getRawOriginal('status')) }}</x-ui.badge>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            @if ($isSpi)
                                {{-- SPI menelaah secara baca-saja: tanpa aksi verifikasi. --}}
                                <x-ui.button size="sm" variant="ghost" :href="route('verifikasi.show', $u)">Lihat detail</x-ui.button>
                            @else
                                <x-ui.button size="sm" :variant="$tab === 'antrean' ? 'primary' : 'ghost'" :href="route('verifikasi.periksa', $u)">
                                    Periksa
                                </x-ui.button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
            @endif
        </div>
    </x-app-layout>
@else
    {{-- Daftar usulan berstatus Diajukan untuk Perencanaan (baca-saja). --}}
    <x-app-layout>
        <x-slot name="title">Usulan Diajukan</x-slot>
        <x-slot name="header"><span class="text-sm text-slate-500">Verifikasi · Perencanaan</span></x-slot>

        <div class="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
            <x-ui.page-header title="Daftar Usulan Diajukan" description="Usulan yang telah diajukan unit kerja dan menunggu pemeriksaan Perencanaan." />

            @if ($pesanHasilVerifikasi)
                <x-ui.card class="border-emerald-200 bg-emerald-50">
                    <div class="flex items-start gap-3 text-sm text-emerald-900" role="status" aria-live="polite">
                        <x-ui.badge color="green">Berhasil</x-ui.badge>
                        <p class="flex-1">{{ $pesanHasilVerifikasi }}</p>
                    </div>
                </x-ui.card>
            @endif

            <div class="relative overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Unit kerja pengusul</th>
                                <th class="px-4 py-3">Judul/nama kegiatan</th>
                                <th class="px-4 py-3">Tahun anggaran</th>
                                <th class="px-4 py-3 text-right">Total nilai usulan</th>
                                <th class="px-4 py-3">Prioritas</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3"><span class="sr-only">Detail</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @if ($usulans->isEmpty())
                                <tr>
                                    <td colspan="7" class="px-4 py-12 text-center text-sm text-slate-500">Belum ada usulan berstatus Diajukan</td>
                                </tr>
                            @else
                                @foreach ($usulans as $usulan)
                                    @php
                                        $total = (float) $usulan->total_rab > 0
                                            ? $usulan->total_rab
                                            : $usulan->rabItems->sum('jumlah');
                                    @endphp
                                    <tr class="hover:bg-slate-50">
                                        <td class="px-4 py-3 text-slate-600">
                                            <p class="font-medium text-slate-900">{{ $usulan->unit->nama_unit }}</p>
                                            @php
                                                $bidangUnitKode = $usulan->unit?->wadir_bidang ?? $usulan->wadirBidang();
                                                $labelBidangUnit = $usulan->unit?->wadirBidangLabel() ?? (Unit::WADIR_BIDANG[$bidangUnitKode] ?? null);
                                            @endphp
                                            @if ($labelBidangUnit)
                                                <div class="mt-1">
                                                    <x-ui.badge color="slate" title="{{ $usulan->wadirBidangLabel() }}">Bidang {{ $labelBidangUnit }}</x-ui.badge>
                                                </div>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 font-medium text-slate-900">{{ $usulan->judul_kegiatan }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 tabular-nums text-slate-600">{{ $usulan->tahun->tahun }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ Format::rupiah($total) }}</td>
                                        <td class="px-4 py-3">
                                            @php $prioritas = $prioritasInfo($usulan); @endphp
                                            @if ($prioritas)
                                                <x-ui.badge :color="$prioritas['color']">{{ $prioritas['label'] }}</x-ui.badge>
                                            @else
                                                <x-ui.badge color="slate">Belum dinilai</x-ui.badge>
                                            @endif
                                            @if ($bolehNilai)
                                                <a href="{{ route('verifikasi.prioritas', $usulan) }}" class="mt-1 block text-xs font-medium text-blue-700 hover:underline">
                                                    {{ $prioritas ? 'Ubah prioritas' : 'Nilai prioritas' }}
                                                </a>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3">
                                            <x-ui.badge color="blue">{{ $STATUS_DIAJUKAN_LABEL }}</x-ui.badge>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right">
                                            <x-ui.button size="sm" variant="primary" :href="route('verifikasi.periksa', $usulan)">
                                                Periksa
                                            </x-ui.button>
                                        </td>
                                    </tr>
                                @endforeach
                            @endif
                        </tbody>
                    </table>
                </div>
                @if (method_exists($usulans, 'hasPages') && $usulans->hasPages())
                    <div class="border-t border-slate-200 px-4 py-3">{{ $usulans->links() }}</div>
                @endif
            </div>
        </div>
    </x-app-layout>
@endif
