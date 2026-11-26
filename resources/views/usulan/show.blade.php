@php
    use App\Enums\KeputusanVerifikasi;
    use App\Enums\PrioritasUsulan;
    use App\Enums\StatusUsulan;
    use App\Models\User;
    use App\Models\UsulanDokumen;
    use App\Models\UsulanLog;
    use App\Support\Format;

    $statusUsulanEnum = $usulan->status instanceof StatusUsulan
        ? $usulan->status
        : (StatusUsulan::dariNilai($usulan->getRawOriginal('status')) ?? StatusUsulan::Draft);

    // Perencanaan hanya memantau usulan berstatus Diajukan secara baca-saja:
    // tidak ada form/tombol yang mengirim perubahan status maupun data usulan.
    $perencanaan = auth()->user()?->hasRole(User::ROLE_PERENCANAAN) ?? false;
    $bacaSaja = $perencanaan && $statusUsulanEnum === StatusUsulan::Diajukan;
    $isPengusul = ! auth()->check() || (auth()->user()?->hasRole(User::ROLE_PENGUSUL) ?? false) || ! (auth()->user()?->isVerifikator() ?? false);

    // Otorisasi cetak RKAKL & RKT: hanya untuk role Pengusul saat usulan telah berstatus disetujui
    $authUser = auth()->user();
    $isRolePengusul = $authUser && ($authUser->isPengusul() || $authUser->hasRole(User::ROLE_PENGUSUL) || $authUser->role === User::ROLE_PENGUSUL || $authUser->hasRole('pengusul') || $authUser->role === 'pengusul');
    $rawStatus = (string) ($usulan->getRawOriginal('status') ?? ($usulan->status instanceof StatusUsulan ? $usulan->status->value : $usulan->status));
    $isStatusDisetujui = ($statusUsulanEnum === StatusUsulan::Disahkan)
        || in_array(strtolower(trim($rawStatus)), ['disahkan', 'disetujui', 'sah', 'approved'], true);
    $bisaCetak = $isRolePengusul && $isStatusDisetujui;

    // Otorisasi cetak TOR & RAB: untuk Pengusul unit kerja pemilik usulan (pencegahan IDOR)
    $bisaCetakTorRab = (! $authUser)
        || (($isRolePengusul || ! $authUser->isVerifikator())
            && (! $authUser->unit_id || (int) $authUser->unit_id === (int) $usulan->unit_id));

    // Catatan perbaikan dari Perencanaan: log pengembalian terakhir beserta
    // rekomendasi per kategori dokumen. Ditampilkan saat status Perlu Perbaikan
    // atau bila usulan pernah dikembalikan (ada log aksi 'kembalikan').
    $rekomendasiPerbaikan = UsulanLog::rekomendasiPerbaikan($usulan);
    $tampilkanCatatanPerbaikan = $statusUsulanEnum === StatusUsulan::PerluPerbaikan || $rekomendasiPerbaikan !== null;

    // Pesan hasil aksi verifikasi dari redirect controller: "success" berisi
    // teks kanonik pesanHasil(), sedangkan "status" dipakai jalur kompatibilitas.
    // Ditampilkan apa adanya tanpa mengubah teks pesan.
    $pesanHasilVerifikasi = session('success') ?? session('status');

    // Helper ekstraksi jejak audit penetapan prioritas dari UsulanLog
    $ekstrakAuditPrioritas = function (UsulanLog $log) use ($usulan): array {
        $catatan = (string) $log->catatan;

        // 1. Ekstraksi Total Skor
        $totalSkor = null;
        if (preg_match('/Total skor:\s*([0-9]+(?:\.[0-9]+)?)/i', $catatan, $m)) {
            $totalSkor = number_format((float) $m[1], 2, '.', '');
        } elseif (preg_match('/Total lama:\s*([0-9]+(?:\.[0-9]+)?)/i', $catatan, $m)) {
            $totalSkor = number_format((float) $m[1], 2, '.', '');
        }
        if (! $totalSkor && $usulan->prioritas_skor_total !== null) {
            $totalSkor = number_format((float) $usulan->prioritas_skor_total, 2, '.', '');
        }

        // 2. Ekstraksi Skor per Kriteria (K1–K5)
        $skorPerKriteria = [];
        $rincianSkor = [];

        // 2a. Dari "Rincian skor: K1 (...): 4; K2 (...): 5; ..."
        if (preg_match('/Rincian skor:\s*(.+?)\.(?=\s+(?:Status|Penilai|Waktu|Skor lama|Skor baru|Total lama|Catatan)|$)/is', $catatan, $m)) {
            $items = explode(';', $m[1]);
            foreach ($items as $item) {
                $item = trim($item);
                if ($item !== '') {
                    $rincianSkor[] = $item;
                    if (preg_match('/^(K[1-5])(?:\s*\((.*)\))?\s*[:=]\s*([0-9]+(?:\.[0-9]+)?)$/i', $item, $km)) {
                        $kode = strtoupper($km[1]);
                        $skorPerKriteria[$kode] = (int) $km[3];
                    }
                }
            }
        }

        // 2b. Dari "Skor baru: K1=4, K2=5, ..." jika belum lengkap
        if (count($skorPerKriteria) < 5) {
            if (preg_match('/Skor baru:\s*([^.]+?)(?:\.|$)/i', $catatan, $m)) {
                $skorItems = explode(',', $m[1]);
                foreach ($skorItems as $item) {
                    $item = trim($item);
                    if ($item !== '') {
                        if (preg_match('/^(K[1-5])\s*=\s*([0-9]+(?:\.[0-9]+)?)$/i', $item, $km)) {
                            $kode = strtoupper($km[1]);
                            $skorPerKriteria[$kode] ??= (int) $km[2];
                            $labelK = \App\Support\PenilaianPrioritas::KRITERIA[$kode]['label'] ?? null;
                            $teksItem = $labelK ? "{$kode} ({$labelK}): {$km[2]}" : "{$kode}: {$km[2]}";
                            if (! in_array($teksItem, $rincianSkor, true)) {
                                $rincianSkor[] = $teksItem;
                            }
                        }
                    }
                }
            }
        }

        // 2c. Fallback ke kolom usulan jika masih belum lengkap dan usulan memiliki skor K1-K5
        if (count($skorPerKriteria) < 5 && $usulan->prioritas_skor_k1 !== null) {
            foreach (\App\Support\PenilaianPrioritas::KRITERIA as $k) {
                $kode = $k['kode'];
                $kolom = 'prioritas_skor_'.strtolower($kode);
                $valK = $usulan->{$kolom};
                if ($valK !== null) {
                    $skorPerKriteria[$kode] ??= (int) $valK;
                    $teksItem = "{$kode} ({$k['label']}): {$valK}";
                    if (! in_array($teksItem, $rincianSkor, true)) {
                        $rincianSkor[] = $teksItem;
                    }
                }
            }
        }

        // Susun daftar kriteria terstruktur (K1-K5)
        $kriteriaList = [];
        foreach (\App\Support\PenilaianPrioritas::KRITERIA as $k) {
            $kode = $k['kode'];
            $skorVal = $skorPerKriteria[$kode] ?? null;
            $bobotVal = (int) $k['bobot'];
            $labelVal = $k['label'];
            $rubrikVal = ($skorVal !== null && isset(\App\Support\PenilaianPrioritas::RUBRIK[$skorVal]))
                ? \App\Support\PenilaianPrioritas::RUBRIK[$skorVal]
                : null;
            $kontribusiVal = ($skorVal !== null) ? ($skorVal * $bobotVal / 100) : null;

            $kriteriaList[] = [
                'kode' => $kode,
                'label' => $labelVal,
                'bobot' => $bobotVal,
                'bantuan' => $k['bantuan'] ?? '',
                'skor' => $skorVal,
                'rubrik' => $rubrikVal,
                'kontribusi' => $kontribusiVal,
                'teks' => $skorVal !== null ? "{$kode} ({$labelVal}): {$skorVal}" : null,
            ];
        }

        if (! $totalSkor && count($skorPerKriteria) === 5) {
            $totalSkor = number_format(array_sum(array_column($kriteriaList, 'kontribusi')), 2, '.', '');
        }

        // 3. Ekstraksi Konteks IKU (jika ada pada format lama)
        $konteksIku = null;
        if (preg_match('/(?:Keterkaitan IKU:\s*([^.]+)|Tanpa keterkaitan IKU)\./i', $catatan, $m)) {
            $konteksIku = trim($m[0]);
        }

        // 4. Ekstraksi Catatan Penilai
        $catatanPenilai = null;
        if (preg_match('/Catatan:\s*(.+?)(?=\s+(?:Prioritas lama|Prioritas baru|Total skor|Rincian skor|Status:|Penilai:|Waktu:|Skor lama|Skor baru|Total lama)|$)/is', $catatan, $m)) {
            $catatanPenilai = rtrim(trim($m[1]), '.');
        } else {
            $tokens = 'Prioritas lama|Prioritas baru|Total skor|Rincian skor|Status|Penilai|Waktu|Catatan|Tanpa keterkaitan IKU|Keterkaitan IKU|Skor lama|Skor baru|Total lama|$';
            $sisa = $catatan;
            $sisa = preg_replace('/Prioritas lama:\s*.+?\.\s*(?=(?:'.$tokens.'))/is', '', $sisa);
            $sisa = preg_replace('/Prioritas baru:\s*.+?\.\s*(?=(?:'.$tokens.'))/is', '', $sisa);
            $sisa = preg_replace('/Total skor:\s*[0-9]+(?:\.[0-9]+)?\.\s*/i', '', $sisa);
            $sisa = preg_replace('/Rincian skor:\s*.+?\.\s*(?=(?:'.$tokens.'))/is', '', $sisa);
            $sisa = preg_replace('/Skor lama:\s*.+?\.\s*(?=(?:'.$tokens.'))/is', '', $sisa);
            $sisa = preg_replace('/Skor baru:\s*.+?\.\s*(?=(?:'.$tokens.'))/is', '', $sisa);
            $sisa = preg_replace('/Total lama:\s*[0-9]+(?:\.[0-9]+)?\.\s*/i', '', $sisa);
            $sisa = preg_replace('/Status:\s*.+?\.\s*(?=(?:'.$tokens.'))/is', '', $sisa);
            $sisa = preg_replace('/Penilai:\s*.+?\.\s*(?=(?:'.$tokens.'))/is', '', $sisa);
            $sisa = preg_replace('/Waktu:\s*[0-9\-:\s]+\.\s*/i', '', $sisa);
            $sisa = preg_replace('/(?:Tanpa keterkaitan IKU|Keterkaitan IKU:\s*.+?)\.\s*/is', '', $sisa);
            $sisa = trim($sisa);
            if ($sisa !== '' && ! preg_match('/^(?:Total skor|Rincian skor|Penilai|Waktu|Skor lama|Skor baru|Total lama|Status):/i', $sisa)) {
                $catatanPenilai = rtrim($sisa, '.');
            }
        }

        if (! $catatanPenilai && $usulan->catatan_verifikasi) {
            $catatanPenilai = $usulan->catatan_verifikasi;
        }

        // 5. Ekstraksi Prioritas Baru (Kanonik)
        $prioritasBaruNama = $log->prioritasBaru();
        if (! $prioritasBaruNama) {
            if (preg_match('/Prioritas baru:\s*([^.]+?)(?:\.|$)/i', $catatan, $m)) {
                $prioritasBaruNama = trim($m[1]);
            } elseif (preg_match('/(?:Prioritas|Kategori prioritas):\s*([^.]+?)(?:\.|$)/i', $catatan, $m)) {
                $prioritasBaruNama = trim($m[1]);
            }
        }

        $prioritasBaruEnum = $prioritasBaruNama ? \App\Enums\PrioritasUsulan::dariNilai($prioritasBaruNama) : null;
        if (! $prioritasBaruEnum) {
            $rawUsulan = $usulan->getRawOriginal('prioritas');
            $prioritasBaruEnum = $rawUsulan ? \App\Enums\PrioritasUsulan::dariNilai($rawUsulan) : null;
        }
        if (! $prioritasBaruEnum && $totalSkor !== null) {
            $prioritasBaruEnum = \App\Support\PenilaianPrioritas::kategoriDariTotal((float) $totalSkor);
        }

        // 6. Ekstraksi Prioritas Lama (Kanonik)
        $prioritasLamaRaw = $log->prioritasLama();
        if (! $prioritasLamaRaw && preg_match('/Prioritas lama:\s*([^.]+?)(?:\.|$)/i', $catatan, $m)) {
            $val = trim($m[1]);
            $prioritasLamaRaw = $val === '-' ? null : $val;
        }
        $prioritasLamaEnum = $prioritasLamaRaw ? \App\Enums\PrioritasUsulan::dariNilai($prioritasLamaRaw) : null;

        // 7. Ekstraksi Penilai
        $namaPenilai = $log->user?->nama_lengkap ?: ($log->user?->name ?? null);
        if (! $namaPenilai && preg_match('/Penilai:\s*([^.(]+)/i', $catatan, $m)) {
            $namaPenilai = trim($m[1]);
        }
        $namaPenilai ??= ($usulan->penilaiPrioritas?->nama_lengkap ?: ($usulan->penilaiPrioritas?->name ?? 'Sistem'));

        // 8. Ekstraksi Waktu
        $waktu = $log->created_at;
        if (! $waktu && preg_match('/Waktu:\s*([0-9\-\s:]+)/i', $catatan, $m)) {
            try {
                $waktu = \Carbon\Carbon::parse(trim($m[1]));
            } catch (\Throwable) {}
        }
        $waktu ??= ($usulan->prioritas_dinilai_pada ?? now());

        return [
            'penilai' => $namaPenilai,
            'user' => $log->user,
            'waktu' => $waktu,
            'prioritas_baru_label' => $prioritasBaruEnum?->label() ?? '—',
            'prioritas_baru_color' => $prioritasBaruEnum?->color() ?? 'slate',
            'prioritas_lama_label' => $prioritasLamaEnum?->label(),
            'total_skor' => $totalSkor,
            'kriteria_list' => $kriteriaList,
            'skor_kriteria' => $skorPerKriteria,
            'has_kriteria' => ! empty($skorPerKriteria),
            'rincian_skor' => $rincianSkor,
            'konteks_iku' => $konteksIku,
            'catatan_penilai' => $catatanPenilai,
            'catatan_verifikasi' => $catatanPenilai,
            'catatan_lengkap' => $catatan,
        ];
    };
@endphp

<x-app-layout>
    <x-slot name="title">{{ $usulan->nomor }}</x-slot>
    <x-slot name="header"><span class="text-sm text-slate-500">Detail usulan</span></x-slot>

    <div x-data="cetakDokumenManager()" class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        @if ($pesanHasilVerifikasi)
            <x-ui.card class="border-emerald-200 bg-emerald-50">
                <div class="flex items-start gap-3 text-sm text-emerald-900" role="status" aria-live="polite">
                    <x-ui.badge color="green">Berhasil</x-ui.badge>
                    <p class="flex-1">{{ $pesanHasilVerifikasi }}</p>
                </div>
            </x-ui.card>
        @endif

        {{-- Banner notifikasi galat ramah pengguna dari session flash error --}}
        @if (session('error'))
            <div x-data="{ show: true }" x-show="show" x-transition class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900 shadow-sm" role="alert" aria-live="assertive">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <x-ui.badge color="red" class="shrink-0 mt-0.5">Galat</x-ui.badge>
                        <div class="flex items-start gap-2">
                            <x-icon name="alert" class="h-5 w-5 text-red-600 shrink-0 mt-0.5" />
                            <div class="space-y-1">
                                <p class="font-medium text-red-900 leading-relaxed">{{ session('error') }}</p>
                            </div>
                        </div>
                    </div>
                    <button type="button" @click="show = false" class="rounded-md p-1 text-red-500 hover:bg-red-100 hover:text-red-700 transition shrink-0" title="Tutup notifikasi">
                        <span class="sr-only">Tutup notifikasi</span>
                        <x-icon name="x" class="h-4 w-4" />
                    </button>
                </div>
            </div>
        @endif

        {{-- Pesan error interaktif dari aksi unduh dokumen (Alpine.js) --}}
        <div x-show="pesanError" x-cloak class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900" role="alert" aria-live="assertive">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-2">
                    <svg class="h-5 w-5 text-red-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span class="font-medium" x-text="pesanError"></span>
                </div>
                <button type="button" @click="pesanError = null" class="text-red-500 hover:text-red-700" title="Tutup">
                    <span class="sr-only">Tutup</span>
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>
        </div>

        {{-- Indikator Visual Status Proses Penyiapan Dokumen Cetak / Unduh (Alpine.js) --}}
        <div x-show="sedangMengunduh !== null" x-cloak class="rounded-xl border border-blue-200 bg-blue-50/90 p-4 text-sm text-blue-900 shadow-sm" role="status" aria-live="polite">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <svg class="h-5 w-5 animate-spin text-blue-600 flex-shrink-0" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <div>
                        <p class="font-medium text-blue-900" x-text="sedangMengunduh === 'tor' ? 'Menyiapkan dokumen Kerangka Acuan Kerja (TOR)...' : (sedangMengunduh === 'rab' ? 'Menyiapkan dokumen Rencana Anggaran Biaya (RAB)...' : (sedangMengunduh === 'rkakl' ? 'Menyiapkan dokumen RKAKL...' : 'Menyiapkan dokumen RKT...'))"></p>
                        <p class="text-xs text-blue-700">Proses penyiapan dokumen sedang berjalan, tampilan cetak atau berkas akan segera dibuka.</p>
                    </div>
                </div>
                <span class="inline-flex items-center rounded-full bg-blue-100 px-2.5 py-1 text-xs font-semibold text-blue-800 animate-pulse">
                    Memproses
                </span>
            </div>
        </div>

        <x-ui.page-header :title="$usulan->judul_kegiatan" :back="auth()->user()->hasRole('pengusul') ? route('usulan.index') : route('verifikasi.index')">
            <x-slot name="description">
                <span class="inline-flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span class="font-mono font-medium text-slate-700">{{ $usulan->nomor }}</span>
                    <span aria-hidden="true">·</span>
                    <span>{{ $usulan->unit->nama_unit }}</span>
                    <span aria-hidden="true">·</span>
                    <span>TA {{ $usulan->tahun->tahun }}</span>
                    <span aria-hidden="true">·</span>
                    <span class="tabular-nums">{{ Format::rupiah($usulan->total_rab) }}</span>
                    <x-ui.badge :color="$statusUsulanEnum->color()">{{ $statusUsulanEnum->label() }}</x-ui.badge>
                    @if ($tanpaReferensi)
                        <x-ui.badge color="amber">Tanpa referensi / perlu telaah SBM</x-ui.badge>
                    @endif
                </span>
                @if ($statusUsulanEnum === StatusUsulan::PerluPerbaikan)
                    <span class="mt-1 block font-medium text-amber-700">Dikembalikan untuk perbaikan — lihat catatan Perencanaan</span>
                @endif
            </x-slot>
            <x-slot name="actions">
                @unless ($bacaSaja)
                    @if ($bisaCetakTorRab)
                        {{-- Tombol Akses Cetak Dokumen TOR --}}
                        <a href="{{ route('cetak.tor', $usulan) }}"
                            target="_blank"
                            @click="bukaCetak('tor', $event)"
                            :class="{ 'opacity-60 pointer-events-none cursor-not-allowed': sedangMengunduh !== null }"
                            class="inline-flex items-center justify-center gap-1.5 rounded-md border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 focus-visible:ring-offset-2"
                            title="Cetak Dokumen Kerangka Acuan Kerja (TOR)">
                            <svg x-show="sedangMengunduh === 'tor'" class="h-4 w-4 animate-spin text-slate-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" style="display: none;">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                            </svg>
                            <svg x-show="sedangMengunduh !== 'tor'" class="h-4 w-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                            </svg>
                            <span x-show="sedangMengunduh !== 'tor'">Cetak TOR</span>
                            <span x-show="sedangMengunduh === 'tor'" style="display: none;">Menyiapkan TOR...</span>
                        </a>

                        {{-- Tombol Akses Cetak Dokumen RAB --}}
                        <a href="{{ route('cetak.rab', $usulan) }}"
                            target="_blank"
                            @click="bukaCetak('rab', $event)"
                            :class="{ 'opacity-60 pointer-events-none cursor-not-allowed': sedangMengunduh !== null }"
                            class="inline-flex items-center justify-center gap-1.5 rounded-md border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 focus-visible:ring-offset-2"
                            title="Cetak Dokumen Rincian Anggaran Biaya (RAB)">
                            <svg x-show="sedangMengunduh === 'rab'" class="h-4 w-4 animate-spin text-slate-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" style="display: none;">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                            </svg>
                            <svg x-show="sedangMengunduh !== 'rab'" class="h-4 w-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span x-show="sedangMengunduh !== 'rab'">Cetak RAB</span>
                            <span x-show="sedangMengunduh === 'rab'" style="display: none;">Menyiapkan RAB...</span>
                        </a>
                    @endif

                    @if ($bisaCetak)
                        {{-- Tombol Akses Cetak Dokumen RKAKL (membuka dokumen PDF langsung di peramban) --}}
                        <a href="{{ route('cetak.rkakl', $usulan) }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            @click="bukaDokumenPdf('rkakl', '{{ route('cetak.rkakl', $usulan) }}', $event)"
                            :class="{ 'opacity-60 pointer-events-none cursor-not-allowed': sedangMengunduh !== null }"
                            class="inline-flex items-center justify-center gap-1.5 rounded-md border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 focus-visible:ring-offset-2"
                            title="Cetak Dokumen RKAKL (PDF)">
                            <svg x-show="sedangMengunduh === 'rkakl'" class="h-4 w-4 animate-spin text-slate-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" style="display: none;">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                            </svg>
                            <svg x-show="sedangMengunduh !== 'rkakl'" class="h-4 w-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                            </svg>
                            <span x-show="sedangMengunduh !== 'rkakl'">Cetak RKAKL</span>
                            <span x-show="sedangMengunduh === 'rkakl'" style="display: none;">Menyiapkan RKAKL...</span>
                        </a>

                        {{-- Tombol Akses Cetak Dokumen RKT (membuka dokumen PDF langsung di peramban) --}}
                        <a href="{{ route('cetak.rkt', ['tahun' => $usulan->tahun_id]) }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            @click="bukaDokumenPdf('rkt', '{{ route('cetak.rkt', ['tahun' => $usulan->tahun_id]) }}', $event)"
                            :class="{ 'opacity-60 pointer-events-none cursor-not-allowed': sedangMengunduh !== null }"
                            class="inline-flex items-center justify-center gap-1.5 rounded-md border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 focus-visible:ring-offset-2"
                            title="Cetak Dokumen RKT (PDF)">
                            <svg x-show="sedangMengunduh === 'rkt'" class="h-4 w-4 animate-spin text-slate-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" style="display: none;">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                            </svg>
                            <svg x-show="sedangMengunduh !== 'rkt'" class="h-4 w-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span x-show="sedangMengunduh !== 'rkt'">Cetak RKT</span>
                            <span x-show="sedangMengunduh === 'rkt'" style="display: none;">Menyiapkan RKT...</span>
                        </a>
                    @endif
                    @if ($statusUsulanEnum->isEditable())
                        <x-ui.button :href="route('usulan.edit', [$usulan, 'info'])">
                            {{ $statusUsulanEnum === StatusUsulan::PerluPerbaikan ? 'Perbaiki usulan' : 'Ubah usulan' }}
                        </x-ui.button>
                    @else
                        <x-ui.button variant="secondary" disabled :title="'Usulan berstatus '.$statusUsulanEnum->label().' terkunci dan tidak dapat diubah.'">Ubah usulan</x-ui.button>
                    @endif
                    @if ($statusUsulanEnum === StatusUsulan::PerluPerbaikan && $isPengusul)
                        <form method="POST" action="{{ route('usulan.kirim', $usulan) }}" class="inline">
                            @csrf
                            <x-ui.button type="submit">Kirim ulang usulan</x-ui.button>
                        </form>
                    @endif
                @endunless
            </x-slot>
        </x-ui.page-header>

        {{-- Ringkasan (baca-saja) --}}
        <section class="grid grid-cols-2 gap-3 lg:grid-cols-3">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <p class="text-xs font-medium text-slate-500">Unit kerja pengusul</p>
                <p class="mt-1 text-sm font-semibold text-slate-900">{{ $usulan->unit->nama_unit }}</p>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <p class="text-xs font-medium text-slate-500">Judul / nama kegiatan</p>
                <p class="mt-1 text-sm font-semibold text-slate-900">{{ $usulan->judul_kegiatan }}</p>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <p class="text-xs font-medium text-slate-500">Tahun anggaran</p>
                <p class="mt-1 text-sm font-semibold tabular-nums text-slate-900">{{ $usulan->tahun->tahun }}</p>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <p class="text-xs font-medium text-slate-500">Total nilai usulan</p>
                <p class="mt-1 text-lg font-semibold tabular-nums text-slate-900">{{ Format::rupiah($usulan->total_rab) }}</p>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <p class="text-xs font-medium text-slate-500">Status</p>
                <x-ui.badge :color="$statusUsulanEnum->color()" class="mt-1.5 text-sm">{{ $statusUsulanEnum->label() }}</x-ui.badge>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <p class="text-xs font-medium text-slate-500">Diajukan</p>
                <p class="mt-1 text-sm font-medium text-slate-900">{{ Format::tanggal($usulan->submitted_at, true) }}</p>
            </div>
        </section>

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="min-w-0 space-y-6 lg:col-span-2">
                {{-- Catatan perbaikan dari Perencanaan --}}
                @if ($tampilkanCatatanPerbaikan)
                    <x-ui.card title="Catatan perbaikan dari Perencanaan">
                        @if ($rekomendasiPerbaikan)
                            <div class="space-y-4 text-sm">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500">
                                    <span>Dikembalikan oleh <span class="font-medium text-slate-700">{{ $rekomendasiPerbaikan->user?->name ?? 'Sistem' }}</span></span>
                                    <span aria-hidden="true">·</span>
                                    <span>{{ Format::tanggal($rekomendasiPerbaikan->created_at, true) }}</span>
                                </div>

                                @if ($rekomendasiPerbaikan->catatan)
                                    <p class="whitespace-pre-line rounded-lg border border-amber-100 bg-amber-50 p-3 text-slate-800">{{ $rekomendasiPerbaikan->catatan }}</p>
                                @endif

                                @php
                                    $rekomendasiKategori = $rekomendasiPerbaikan->keterangan ?? [];
                                @endphp
                                @if (! empty($rekomendasiKategori))
                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Rekomendasi per kategori dokumen</p>
                                        <ul class="mt-2 space-y-2">
                                            @foreach ($rekomendasiKategori as $kategori => $catatan)
                                                <li class="rounded-lg border border-slate-200 p-3">
                                                    <p class="text-xs font-medium text-slate-500">{{ UsulanDokumen::KATEGORI[$kategori] ?? ucfirst(str_replace('_', ' ', $kategori)) }}</p>
                                                    <p class="mt-1 whitespace-pre-line text-slate-800">{{ $catatan }}</p>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                            </div>
                        @else
                            <p class="text-sm text-slate-500">Belum ada catatan perbaikan.</p>
                        @endif

                        @if ($statusUsulanEnum === StatusUsulan::PerluPerbaikan && $isPengusul)
                            <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3">
                                <x-ui.button :href="route('usulan.edit', [$usulan, 'info'])" size="sm">Perbaiki usulan</x-ui.button>
                                <form method="POST" action="{{ route('usulan.kirim', $usulan) }}" class="inline">
                                    @csrf
                                    <x-ui.button type="submit" variant="secondary" size="sm">Kirim ulang usulan</x-ui.button>
                                </form>
                            </div>
                        @endif
                    </x-ui.card>
                @endif

                {{-- Informasi kegiatan --}}
                <x-ui.card title="Informasi kegiatan">
                    <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                        @foreach ([
                            'Program' => $usulan->program,
                            'Hasil (outcome)' => $usulan->hasil,
                            'Jenis output' => $usulan->jenis_output,
                            'Volume output' => $usulan->volume_output ? Format::angka($usulan->volume_output).' '.$usulan->satuan_output : null,
                            'Waktu pelaksanaan' => $usulan->waktu_mulai ? Format::tanggal($usulan->waktu_mulai).' – '.Format::tanggal($usulan->waktu_selesai) : null,
                            'Dibuat oleh' => $usulan->pembuat->name,
                        ] as $label => $nilai)
                            <div>
                                <dt class="text-xs font-medium text-slate-500">{{ $label }}</dt>
                                <dd class="mt-0.5 text-slate-900">{{ $nilai ?: '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </x-ui.card>

                {{-- KAK/TOR --}}
                <x-ui.card title="Kerangka Acuan Kerja (KAK/TOR)">
                    <dl class="space-y-5 text-sm">
                        @foreach (\App\Models\Usulan::WAJIB_KAK as $field => $label)
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $label }}</dt>
                                <dd class="mt-1 whitespace-pre-line leading-relaxed text-slate-800">{{ $usulan->{$field} ?: '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </x-ui.card>

                {{-- RAB --}}
                <x-ui.card title="Rencana Anggaran Biaya" :padding="false">
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="px-4 py-2.5">Akun</th>
                                    <th class="px-4 py-2.5">Uraian</th>
                                    <th class="px-4 py-2.5 text-right">Volume</th>
                                    <th class="px-4 py-2.5 text-right">Harga satuan</th>
                                    <th class="px-4 py-2.5 text-right">Jumlah</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse ($usulan->rabItems as $item)
                                    <tr>
                                        <td class="whitespace-nowrap px-4 py-2.5 font-mono text-xs" title="{{ $item->akun?->nama_akun }}">{{ $item->kode_akun }}</td>
                                        <td class="px-4 py-2.5">{{ $item->uraian }}</td>
                                        <td class="whitespace-nowrap px-4 py-2.5 text-right tabular-nums">{{ Format::angka($item->volume) }} {{ $item->satuan }}</td>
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
                                        <td class="whitespace-nowrap px-4 py-2.5 text-right font-semibold tabular-nums text-slate-900">{{ Format::rupiah($usulan->total_rab) }}</td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </x-ui.card>

                {{-- Dokumen Pendukung --}}
                <x-ui.card title="Dokumen Pendukung">
                    <ul class="space-y-3">
                        @forelse ($usulan->dokumens->reject(fn ($dok) => $dok->isPenandaKategori()) as $dok)
                            <li class="flex items-center justify-between rounded-lg border border-slate-200 p-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-red-50 text-xs font-bold text-red-600">PDF</span>
                                    <div class="min-w-0">
                                        <a href="{{ route('usulan.dokumen.download', [$usulan, $dok]) }}" target="_blank"
                                            class="block truncate text-sm font-medium text-slate-900 hover:text-blue-700 hover:underline">{{ $dok->nama_asli }}</a>
                                        <p class="text-xs text-slate-500">{{ $dok->kategoriLabel() }} · {{ $dok->ukuranLabel() }}</p>
                                    </div>
                                </div>
                            </li>
                        @empty
                            <li class="text-sm text-slate-500">Belum ada dokumen pendukung.</li>
                        @endforelse
                    </ul>
                </x-ui.card>

                {{-- Rekam Jejak Catatan Verifikasi Terkelompok per Peran & Keterangan Dokumen --}}
                @php
                    $daftarPeranVerifikator = UsulanLog::PERAN_VERIFIKATOR;
                    $riwayatVerifikasiPerPeran = UsulanLog::riwayatCatatanPerPeran($usulan);
                    $riwayatKeteranganDokumen = $usulan->riwayatKeteranganDokumen();
                @endphp
                <x-ui.card id="rekam-jejak-verifikasi" title="Rekam Jejak Catatan Verifikasi" description="Rekam jejak catatan dan keputusan verifikasi berjenjang yang terkelompok per peran verifikator serta rincian keterangan kelengkapan dokumen.">
                    <div class="space-y-6">
                        {{-- Blok Rincian Keterangan Kelengkapan Dokumen Verifikator --}}
                        <div class="rounded-lg border border-slate-200 bg-white shadow-2xs overflow-hidden" id="riwayat-keterangan-dokumen">
                            {{-- Header Blok Keterangan Dokumen --}}
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 bg-slate-50/80 px-4 py-3">
                                <div class="flex items-center gap-2.5">
                                    <span class="flex h-6 w-6 items-center justify-center rounded-full bg-blue-100 text-blue-700">
                                        <x-icon name="document" class="h-3.5 w-3.5" />
                                    </span>
                                    <div>
                                        <h3 class="text-sm font-semibold text-slate-900">
                                            Keterangan Kelengkapan Dokumen
                                        </h3>
                                        <p class="text-[11px] text-slate-500">Rincian catatan kelengkapan berkas usulan per kategori dokumen dari verifikator</p>
                                    </div>
                                </div>
                                @if ($riwayatKeteranganDokumen->isNotEmpty())
                                    <span class="inline-flex items-center rounded-md bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-blue-700 ring-1 ring-inset ring-blue-700/10">
                                        {{ $riwayatKeteranganDokumen->count() }} Kategori
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-500">
                                        Belum ada keterangan
                                    </span>
                                @endif
                            </div>

                            {{-- Daftar Rincian Catatan Kelengkapan Dokumen --}}
                            <div class="p-4" id="daftar-rincian-keterangan-dokumen">
                                @forelse ($riwayatKeteranganDokumen as $logKeterangan)
                                    @php
                                        $namaVerifikatorKet = $logKeterangan->user?->nama_lengkap ?: ($logKeterangan->user?->name ?? 'Verifikator');
                                        $labelKategori = $logKeterangan->kategoriLabel() ?: ($logKeterangan->tahap ?: 'Dokumen');
                                        $kategoriKey = $logKeterangan->kategoriKeterangan() ?? (string) $logKeterangan->tahap;
                                    @endphp
                                    <div @class([
                                        'space-y-3',
                                        'pt-4 mt-4 border-t border-slate-100' => ! $loop->first,
                                    ]) id="keterangan-kategori-{{ $kategoriKey }}">
                                        {{-- Info Kategori Dokumen & Meta Verifikator --}}
                                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                            <div class="space-y-0.5 text-xs">
                                                <div class="flex flex-wrap items-center gap-1.5 text-slate-700">
                                                    <span class="font-medium text-slate-500">Kategori dokumen:</span>
                                                    <span class="font-semibold text-slate-900">{{ $labelKategori }}</span>
                                                    @if ($kategoriKey && $kategoriKey !== $labelKategori)
                                                        <span class="text-slate-400 font-mono text-[11px]">({{ $kategoriKey }})</span>
                                                    @endif
                                                </div>
                                                <div class="flex flex-wrap items-center gap-1.5 text-slate-500">
                                                    <span>Verifikator:</span>
                                                    <span class="font-medium text-slate-700">{{ $namaVerifikatorKet }}</span>
                                                    @if ($logKeterangan->user?->jabatan)
                                                        <span class="text-slate-500">({{ $logKeterangan->user->jabatan }})</span>
                                                    @endif
                                                    @if ($logKeterangan->created_at)
                                                        <span>·</span>
                                                        <span class="tabular-nums font-medium text-slate-700">{{ Format::tanggal($logKeterangan->created_at, true) }}</span>
                                                    @endif
                                                </div>
                                            </div>
                                            <div class="flex items-center gap-1.5 text-xs self-start sm:self-center">
                                                <span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700 border border-slate-200">
                                                    {{ $labelKategori }}
                                                </span>
                                            </div>
                                        </div>

                                        {{-- Rincian Isi Keterangan --}}
                                        <div class="rounded-lg border border-slate-200/80 bg-slate-50/60 p-3">
                                            <p class="text-xs font-medium text-slate-600 mb-1">Rincian keterangan kelengkapan:</p>
                                            @if (filled($logKeterangan->catatan))
                                                <p class="whitespace-pre-line text-xs text-slate-800 leading-relaxed">{{ $logKeterangan->catatan }}</p>
                                            @else
                                                <p class="text-xs italic text-slate-400">Tidak ada keterangan kelengkapan yang disertakan.</p>
                                            @endif
                                        </div>
                                    </div>
                                @empty
                                    <div class="rounded-lg border border-dashed border-slate-200 bg-slate-50/50 p-4 text-center text-xs text-slate-500">
                                        Belum ada catatan keterangan kelengkapan dokumen dari verifikator.
                                    </div>
                                @endforelse
                            </div>
                        </div>

                        {{-- Rekam Jejak Catatan Verifikasi Berjenjang per Peran --}}
                        <div class="space-y-4">
                            @foreach ($daftarPeranVerifikator as $peranKey => $peranNama)
                                @php
                                    $logsPeran = $riwayatVerifikasiPerPeran->get($peranKey, collect());
                                    $logTerbaru = $logsPeran->last();
                                    $adaLog = $logsPeran->isNotEmpty();
                                @endphp
                                <div class="rounded-lg border border-slate-200 bg-white shadow-2xs overflow-hidden" id="verifikasi-peran-{{ $peranKey }}">
                                    {{-- Header Kelompok Peran --}}
                                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 bg-slate-50/80 px-4 py-3">
                                        <div class="flex items-center gap-2.5">
                                            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-slate-200 font-mono text-xs font-bold text-slate-700">
                                                {{ $loop->iteration }}
                                            </span>
                                            <div>
                                                <h3 class="text-sm font-semibold text-slate-900">
                                                    Verifikasi {{ $peranNama }}
                                                </h3>
                                                <p class="text-[11px] text-slate-500">Tahap telaah dan keputusan verifikator {{ $peranNama }}</p>
                                            </div>
                                        </div>
                                        @if ($adaLog && $logTerbaru)
                                            @php
                                                $keputusanTerbaru = KeputusanVerifikasi::dariNilai($logTerbaru->aksi);
                                            @endphp
                                            <div class="flex items-center gap-2">
                                                <span class="text-xs text-slate-500">Keputusan akhir:</span>
                                                <x-ui.badge :color="$keputusanTerbaru?->color() ?? 'blue'">
                                                    {{ $logTerbaru->keputusanLabel() }}
                                                </x-ui.badge>
                                            </div>
                                        @else
                                            <span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-500">
                                                Belum ada verifikasi
                                            </span>
                                        @endif
                                    </div>

                                    {{-- Daftar Catatan Verifikasi untuk Peran Ini --}}
                                    <div class="p-4">
                                        @forelse ($logsPeran as $logItem)
                                            @php
                                                $keputusanItem = KeputusanVerifikasi::dariNilai($logItem->aksi);
                                                $namaVerifikator = $logItem->user?->nama_lengkap ?: ($logItem->user?->name ?? 'Verifikator');
                                            @endphp
                                            <div @class([
                                                'space-y-3',
                                                'pt-4 mt-4 border-t border-slate-100' => ! $loop->first,
                                            ])>
                                                {{-- Info Meta Verifikator, Tanggal, dan Keputusan --}}
                                                <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                                    <div class="space-y-0.5 text-xs">
                                                        <div class="flex flex-wrap items-center gap-1.5 text-slate-700">
                                                            <span class="font-medium text-slate-500">Nama verifikator:</span>
                                                            <span class="font-semibold text-slate-900">{{ $namaVerifikator }}</span>
                                                            @if ($logItem->user?->jabatan)
                                                                <span class="text-slate-500">({{ $logItem->user->jabatan }})</span>
                                                            @endif
                                                        </div>
                                                        <p class="text-slate-500">
                                                            Tanggal verifikasi: <span class="tabular-nums font-medium text-slate-700">{{ Format::tanggal($logItem->created_at, true) }}</span>
                                                        </p>
                                                    </div>
                                                    <div class="flex items-center gap-1.5 text-xs self-start sm:self-center">
                                                        <span class="text-slate-500">Keputusan:</span>
                                                        <x-ui.badge :color="$keputusanItem?->color() ?? 'blue'">
                                                            {{ $logItem->keputusanLabel() }}
                                                        </x-ui.badge>
                                                    </div>
                                                </div>

                                                {{-- Rincian Catatan Khusus --}}
                                                <div class="rounded-lg border border-slate-200/80 bg-slate-50/60 p-3">
                                                    <p class="text-xs font-medium text-slate-600 mb-1">Rincian catatan khusus:</p>
                                                    @if (filled($logItem->catatan))
                                                        <p class="whitespace-pre-line text-xs text-slate-800 leading-relaxed">{{ $logItem->catatan }}</p>
                                                    @else
                                                        <p class="text-xs italic text-slate-400">Tidak ada catatan khusus yang disertakan.</p>
                                                    @endif
                                                </div>
                                            </div>
                                        @empty
                                            <div class="rounded-lg border border-dashed border-slate-200 bg-slate-50/50 p-4 text-center text-xs text-slate-500">
                                                Belum ada rekam jejak catatan verifikasi dari {{ $peranNama }}.
                                            </div>
                                        @endforelse
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </x-ui.card>

                {{-- Riwayat Perubahan Status --}}
                <x-ui.card title="Riwayat Perubahan Status">
                    <ol class="relative space-y-6 border-l border-slate-200 pl-6 ml-2">
                        @php
                            $logsStatusUsulan = $usulan->logs->filter(fn ($l) => ! $l->isKeterangan());
                        @endphp
                        @forelse ($logsStatusUsulan as $log)
                            @php
                                $isPrioritas = $log->isPrioritas();
                                $audit = $isPrioritas ? $ekstrakAuditPrioritas($log) : null;
                                $statusKeEnum = $log->status_ke instanceof StatusUsulan
                                    ? $log->status_ke
                                    : ($log->getRawOriginal('status_ke') ? StatusUsulan::dariNilai($log->getRawOriginal('status_ke')) : null);
                                $keputusanVerifikasi = KeputusanVerifikasi::dariNilai($log->aksi);
                            @endphp
                            <li class="relative">
                                <span @class([
                                    'absolute -left-[31px] top-1 flex h-4 w-4 items-center justify-center rounded-full ring-4 ring-white',
                                    'bg-indigo-600' => $isPrioritas,
                                    'bg-blue-600' => ! $isPrioritas,
                                ])></span>

                                @if ($isPrioritas)
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-semibold text-slate-900">{{ $log->aksiLabel() }}</span>
                                        <span class="rounded bg-indigo-50 border border-indigo-200 px-2 py-0.5 text-xs font-medium text-indigo-700">Penetapan prioritas</span>
                                        @if ($audit['prioritas_baru_label'] && $audit['prioritas_baru_label'] !== '—')
                                            <x-ui.badge :color="$audit['prioritas_baru_color']">{{ $audit['prioritas_baru_label'] }}</x-ui.badge>
                                        @endif
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        Penilai: <span class="font-medium text-slate-700">{{ $audit['penilai'] }}</span>
                                        @if ($log->user?->name && $log->user->name !== $audit['penilai'])
                                            <span class="text-slate-400">({{ $log->user->name }})</span>
                                        @endif
                                        · Waktu penilaian: <span class="tabular-nums font-medium text-slate-700">{{ Format::tanggal($audit['waktu'], true) }}</span>
                                    </p>

                                    <div class="mt-2.5 rounded-lg border border-indigo-100 bg-slate-50 p-4 text-xs text-slate-700 space-y-3.5">
                                        {{-- Header Jejak Audit: Prioritas & Total Skor --}}
                                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200/80 pb-3">
                                            <div>
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="font-semibold text-slate-900 text-sm">Jejak Audit Penilaian Prioritas</span>
                                                    @if (! empty($audit['prioritas_lama_label']))
                                                        <span class="text-xs text-slate-500">
                                                            ({{ $audit['prioritas_lama_label'] }} <span aria-hidden="true">&rarr;</span> <strong class="font-semibold text-slate-800">{{ $audit['prioritas_baru_label'] }}</strong>)
                                                        </span>
                                                    @endif
                                                </div>
                                                <p class="text-[11px] text-slate-500 mt-0.5">Penetapan kriteria terbobot dan skor prioritas usulan anggaran</p>
                                            </div>

                                            @if ($audit['total_skor'])
                                                <div class="inline-flex items-center gap-2 rounded-lg border border-indigo-200 bg-indigo-50/90 px-3 py-1.5 text-indigo-900 shadow-2xs">
                                                    <span class="text-[11px] font-medium text-indigo-700">Total Skor:</span>
                                                    <span class="font-mono text-base font-bold tabular-nums text-indigo-950">{{ $audit['total_skor'] }}</span>
                                                    <span class="text-[10px] text-indigo-500">/ 5.00</span>
                                                </div>
                                            @endif
                                        </div>

                                        {{-- Daftar Skor per Kriteria (K1–K5) --}}
                                        @if ($audit['has_kriteria'])
                                            <div>
                                                <div class="mb-2 flex items-center justify-between">
                                                    <p class="font-semibold uppercase tracking-wide text-[11px] text-slate-600">Rincian Skor per Kriteria (K1–K5)</p>
                                                    <span class="text-[10px] text-slate-400">Skor 1–5 dengan bobot persentase</span>
                                                </div>

                                                <div class="divide-y divide-slate-200/80 rounded-lg border border-slate-200 bg-white overflow-hidden shadow-2xs">
                                                    @foreach ($audit['kriteria_list'] as $kItem)
                                                        <div class="flex flex-col gap-2 p-2.5 sm:flex-row sm:items-center sm:justify-between hover:bg-slate-50/60 transition-colors">
                                                            <div class="flex items-start gap-2.5 min-w-0">
                                                                <span class="inline-flex h-5 items-center justify-center rounded bg-slate-100 px-1.5 font-mono text-[11px] font-bold text-slate-700 border border-slate-200 shrink-0">{{ $kItem['kode'] }}</span>
                                                                <div class="min-w-0">
                                                                    <p class="font-medium text-slate-800 leading-snug">{{ $kItem['label'] }}</p>
                                                                    <p class="text-[10px] text-slate-400">Bobot: {{ $kItem['bobot'] }}%</p>
                                                                </div>
                                                            </div>
                                                            <div class="flex items-center gap-2 shrink-0 self-end sm:self-auto text-xs">
                                                                @if ($kItem['skor'] !== null)
                                                                    <span class="inline-flex items-center gap-1 rounded bg-slate-100 px-2 py-0.5 font-medium text-slate-800">
                                                                        Skor: <strong class="font-bold text-slate-900">{{ $kItem['skor'] }}</strong>
                                                                    </span>
                                                                    @if ($kItem['rubrik'])
                                                                        <span class="inline-flex rounded border border-slate-200 bg-white px-1.5 py-0.5 text-[10px] text-slate-600">{{ $kItem['rubrik'] }}</span>
                                                                    @endif
                                                                    @if ($kItem['kontribusi'] !== null)
                                                                        <span class="font-mono text-[11px] font-semibold text-indigo-700 tabular-nums" title="Kontribusi skor terbobot">+{{ number_format($kItem['kontribusi'], 2) }}</span>
                                                                    @endif
                                                                @else
                                                                    <span class="text-slate-400">—</span>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @elseif (! empty($audit['rincian_skor']))
                                            <div>
                                                <p class="font-semibold uppercase tracking-wide text-[11px] text-slate-600 mb-1.5">Rincian skor kriteria:</p>
                                                <ul class="grid grid-cols-1 gap-1.5 sm:grid-cols-2 text-[11px] text-slate-600">
                                                    @foreach ($audit['rincian_skor'] as $skorItem)
                                                        <li class="flex items-center gap-1 rounded-lg bg-white px-2.5 py-1.5 border border-slate-200 shadow-2xs">
                                                            <span class="font-mono text-slate-800">{{ $skorItem }}</span>
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        @endif

                                        {{-- Konteks IKU (bila ada) --}}
                                        @if (! empty($audit['konteks_iku']))
                                            <div class="rounded-lg border border-slate-200 bg-white p-2.5 text-[11px] text-slate-600 flex items-center gap-2">
                                                <span class="font-semibold text-slate-700 shrink-0">Konteks IKU:</span>
                                                <span class="text-slate-800">{{ $audit['konteks_iku'] }}</span>
                                            </div>
                                        @endif

                                        {{-- Catatan Penilai --}}
                                        <div class="rounded-lg border border-slate-200 bg-white p-3 space-y-1">
                                            <div class="flex items-center justify-between text-xs">
                                                <span class="font-semibold text-slate-700">Catatan Penilai:</span>
                                                @if ($audit['penilai'])
                                                    <span class="text-[11px] text-slate-400">oleh {{ $audit['penilai'] }}</span>
                                                @endif
                                            </div>
                                            @if (! empty($audit['catatan_penilai']))
                                                <p class="whitespace-pre-line text-xs text-slate-800 leading-relaxed">{{ $audit['catatan_penilai'] }}</p>
                                            @else
                                                <p class="text-xs italic text-slate-400">Tidak ada catatan penilai.</p>
                                            @endif
                                        </div>

                                        {{-- Rincian Log Audit Lengkap (Collapsible) --}}
                                        @if (! empty($audit['catatan_lengkap']))
                                            <div class="pt-1 border-t border-slate-200/60">
                                                <details class="text-[11px] text-slate-500">
                                                    <summary class="cursor-pointer hover:text-slate-700">Lihat rincian log lengkap</summary>
                                                    <p class="mt-1 whitespace-pre-line rounded bg-white p-2 text-[11px] text-slate-600 border border-slate-200">{{ $audit['catatan_lengkap'] }}</p>
                                                </details>
                                            </div>
                                        @endif
                                    </div>
                                @else
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-semibold text-slate-900">{{ $log->aksiLabel() }}</span>
                                        @if ($keputusanVerifikasi)
                                            <x-ui.badge :color="$keputusanVerifikasi->color()">{{ $keputusanVerifikasi->label() }}</x-ui.badge>
                                        @endif
                                        @if ($statusKeEnum)
                                            <x-ui.badge :color="$statusKeEnum->color()">{{ $statusKeEnum->label() }}</x-ui.badge>
                                        @endif
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        Oleh <span class="font-medium text-slate-700">{{ $log->user?->nama_lengkap ?: ($log->user?->name ?? 'Sistem') }}</span> · {{ Format::tanggal($log->created_at, true) }}
                                    </p>
                                    @if ($log->catatan)
                                        <p class="mt-2 whitespace-pre-line rounded-lg bg-slate-50 p-3 text-xs text-slate-700 border border-slate-100">{{ $log->catatan }}</p>
                                    @endif
                                @endif
                            </li>
                        @empty
                            <li class="text-sm text-slate-500">Belum ada riwayat perubahan status.</li>
                        @endforelse
                    </ol>
                </x-ui.card>
            </div>

            <div class="min-w-0 space-y-6">
                @if ($statusUsulanEnum === StatusUsulan::Draft)
                    <x-ui.card title="Pengajuan usulan">
                        @error('pagu')
                            <div class="mb-3 flex gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2.5 text-sm text-red-900">
                                <x-icon name="alert" class="mt-0.5 h-4 w-4 shrink-0" />
                                <p>{{ $message }}</p>
                            </div>
                        @enderror
                        @error('kirim')
                            <div class="mb-3 flex gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2.5 text-sm text-red-900">
                                <x-icon name="alert" class="mt-0.5 h-4 w-4 shrink-0" />
                                <p>{{ $message }}</p>
                            </div>
                        @enderror
                        <form method="POST" action="{{ route('usulan.kirim', $usulan) }}">
                            @csrf
                            <x-ui.button type="submit" class="w-full">Kirim usulan</x-ui.button>
                        </form>
                        <p class="mt-2 text-xs text-slate-500">Pastikan seluruh data dan RAB sudah benar. Usulan yang dikirim akan menunggu verifikasi Perencanaan.</p>
                    </x-ui.card>
                @elseif ($statusUsulanEnum === StatusUsulan::PerluPerbaikan && $isPengusul)
                    <x-ui.card title="Kirim ulang usulan">
                        @error('pagu')
                            <div class="mb-3 flex gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2.5 text-sm text-red-900">
                                <x-icon name="alert" class="mt-0.5 h-4 w-4 shrink-0" />
                                <p>{{ $message }}</p>
                            </div>
                        @enderror
                        @error('kirim')
                            <div class="mb-3 flex gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2.5 text-sm text-red-900">
                                <x-icon name="alert" class="mt-0.5 h-4 w-4 shrink-0" />
                                <p>{{ $message }}</p>
                            </div>
                        @enderror
                        <form method="POST" action="{{ route('usulan.kirim', $usulan) }}">
                            @csrf
                            <x-ui.button type="submit" class="w-full">Kirim ulang usulan</x-ui.button>
                        </form>
                        <p class="mt-2 text-xs text-slate-500">Pastikan perbaikan telah selesai. Usulan yang dikirim ulang akan masuk kembali ke antrean verifikasi Perencanaan.</p>
                    </x-ui.card>
                @endif

                @unless ($bacaSaja)
                    <x-usulan.panel-verifikasi :usulan="$usulan" />
                @endunless

                {{-- Status Usulan --}}
                <x-ui.card title="Status Usulan">
                    <div class="space-y-3">
                        <div>
                            <p class="text-xs font-medium text-slate-500">Status Saat Ini</p>
                            <div class="mt-1.5">
                                <x-ui.badge :color="$statusUsulanEnum->color()" class="text-sm px-2.5 py-1">{{ $statusUsulanEnum->label() }}</x-ui.badge>
                            </div>
                        </div>
                        @if ($usulan->submitted_at)
                            <div>
                                <p class="text-xs font-medium text-slate-500">Tanggal Pengajuan</p>
                                <p class="mt-0.5 text-sm font-medium text-slate-900">{{ Format::tanggal($usulan->submitted_at, true) }}</p>
                            </div>
                        @endif
                        @php
                            $rawPrioritas = $usulan->getRawOriginal('prioritas');
                            $prioritasEnum = $usulan->prioritas
                                ?? ($rawPrioritas ? PrioritasUsulan::dariNilai($rawPrioritas) : null)
                                ?? ($usulan->prioritas_skor_total !== null ? \App\Support\PenilaianPrioritas::kategoriDariTotal((float) $usulan->prioritas_skor_total) : null);
                        @endphp
                        @if ($prioritasEnum)
                            <div>
                                <p class="text-xs font-medium text-slate-500">Prioritas</p>
                                <div class="mt-1 flex flex-wrap items-center gap-2">
                                    <x-ui.badge :color="$prioritasEnum->color()">{{ $prioritasEnum->label() }}</x-ui.badge>
                                    @if ($usulan->prioritas_dinilai_pada)
                                        <span class="text-xs text-slate-500 tabular-nums">({{ Format::tanggal($usulan->prioritas_dinilai_pada, true) }})</span>
                                    @endif
                                </div>
                                @php
                                    $penilaiPrioritas = $usulan->penilaiPrioritas ?? $usulan->logs->where('aksi', UsulanLog::AKSI_PRIORITAS)->last()?->user;
                                @endphp
                                @if ($penilaiPrioritas)
                                    <p class="mt-1 text-xs text-slate-500">
                                        Dinilai oleh <span class="font-medium text-slate-700">{{ $penilaiPrioritas->nama_lengkap ?: $penilaiPrioritas->name }}</span>
                                    </p>
                                @endif
                            </div>
                        @endif
                    </div>
                </x-ui.card>

                {{-- IKU --}}
                <x-ui.card title="IKU terkait">
                    @if ($usulan->ikus->isEmpty() && in_array($statusUsulanEnum, [StatusUsulan::Draft, StatusUsulan::PerluPerbaikan]))
                        <div class="mb-3 flex gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-sm text-amber-900">
                            <x-icon name="alert" class="mt-0.5 h-4 w-4 shrink-0" />
                            <p>Peringatan: Usulan ini belum memiliki IKU yang dipersyaratkan. Harap pilih minimal satu IKU sebelum usulan dikirim.</p>
                        </div>
                    @endif
                    @forelse ($usulan->ikus as $iku)
                        <div class="flex gap-2 py-1.5 text-sm">
                            <span class="font-mono text-xs font-semibold text-slate-900">{{ $iku->kode_iku }}</span>
                            <span class="flex-1 text-slate-700">{{ $iku->nama_iku }}</span>
                            <x-ui.badge :color="$iku->sifat === 'Wajib' ? 'amber' : 'slate'">{{ $iku->sifat }}</x-ui.badge>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">Belum ada IKU dipilih.</p>
                    @endforelse
                </x-ui.card>

                {{-- Dokumen --}}
                <x-ui.card title="Data dukung">
                    @if ($tanpaReferensi)
                        <div class="mb-3">
                            <x-ui.badge color="amber">Tanpa referensi / perlu telaah SBM</x-ui.badge>
                        </div>
                    @endif
                    <ul class="space-y-2">
                        @forelse ($usulan->dokumens->reject(fn ($dok) => $dok->isPenandaKategori()) as $dok)
                            <li class="flex items-center gap-3">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded bg-red-50 text-[10px] font-bold text-red-600">PDF</span>
                                <div class="min-w-0">
                                    <a href="{{ route('usulan.dokumen.download', [$usulan, $dok]) }}" target="_blank"
                                        class="block truncate text-sm font-medium text-slate-900 hover:text-blue-700 hover:underline">{{ $dok->nama_asli }}</a>
                                    <p class="text-xs text-slate-500">{{ $dok->kategoriLabel() }} · {{ $dok->ukuranLabel() }}</p>
                                </div>
                            </li>
                        @empty
                            @if ($tanpaReferensi)
                                <li class="text-sm text-slate-500">Dokumen data dukung tidak diwajibkan.</li>
                            @else
                                <li class="text-sm text-slate-500">Belum ada dokumen.</li>
                            @endif
                        @endforelse
                    </ul>
                </x-ui.card>

                {{-- Riwayat --}}
                <x-ui.card title="Riwayat status">
                    <ol class="relative space-y-5 border-l border-slate-200 pl-5">
                        @php
                            $sidebarLogsStatus = $usulan->logs->reverse()->filter(fn ($l) => ! $l->isKeterangan());
                        @endphp
                        @foreach ($sidebarLogsStatus as $log)
                            @php
                                $isPrioritas = $log->isPrioritas();
                                $audit = $isPrioritas ? $ekstrakAuditPrioritas($log) : null;
                                $statusKeEnum = $log->status_ke instanceof StatusUsulan
                                    ? $log->status_ke
                                    : ($log->getRawOriginal('status_ke') ? StatusUsulan::dariNilai($log->getRawOriginal('status_ke')) : null);
                                $keputusanVerifikasi = KeputusanVerifikasi::dariNilai($log->aksi);
                            @endphp
                            <li class="relative">
                                <span @class([
                                    'absolute -left-[26px] top-1 h-3 w-3 rounded-full ring-4 ring-white',
                                    'bg-indigo-600' => $isPrioritas,
                                    'bg-blue-600' => ! $isPrioritas && $loop->first,
                                    'bg-slate-300' => ! $isPrioritas && ! $loop->first,
                                ])></span>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <p class="text-sm font-medium text-slate-900">{{ $log->aksiLabel() }}</p>
                                    @if ($isPrioritas)
                                        <span class="text-[10px] font-medium text-indigo-700 bg-indigo-50 border border-indigo-200 px-1.5 py-0.5 rounded">Penetapan prioritas</span>
                                    @elseif ($keputusanVerifikasi)
                                        <x-ui.badge :color="$keputusanVerifikasi->color()">{{ $keputusanVerifikasi->label() }}</x-ui.badge>
                                    @endif
                                </div>
                                <p class="text-xs text-slate-500">
                                    {{ $isPrioritas ? 'Penilai: ' : '' }}<span class="font-medium text-slate-700">{{ $isPrioritas ? $audit['penilai'] : ($log->user?->nama_lengkap ?: ($log->user?->name ?? 'Sistem')) }}</span>
                                    · <span class="tabular-nums">{{ Format::tanggal($isPrioritas ? $audit['waktu'] : $log->created_at, true) }}</span>
                                </p>
                                @if ($isPrioritas && $audit['prioritas_baru_label'] && $audit['prioritas_baru_label'] !== '—')
                                    <x-ui.badge :color="$audit['prioritas_baru_color']" class="mt-1">{{ $audit['prioritas_baru_label'] }}</x-ui.badge>
                                @elseif ($statusKeEnum)
                                    <x-ui.badge :color="$statusKeEnum->color()" class="mt-1">{{ $statusKeEnum->label() }}</x-ui.badge>
                                @endif
                                @if ($isPrioritas)
                                    @if ($audit['total_skor'])
                                        <p class="mt-1 text-[11px] font-medium text-indigo-700">Total skor: <strong class="font-mono text-indigo-950">{{ $audit['total_skor'] }}</strong></p>
                                    @endif
                                    @if ($audit['catatan_penilai'])
                                        <p class="mt-1.5 whitespace-pre-line rounded-md bg-slate-50 px-2.5 py-1.5 text-xs text-slate-700 border border-slate-100">{{ $audit['catatan_penilai'] }}</p>
                                    @endif
                                @elseif ($log->catatan)
                                    <p class="mt-1.5 whitespace-pre-line rounded-md bg-slate-50 px-2.5 py-1.5 text-xs text-slate-700">{{ $log->catatan }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </x-ui.card>
            </div>
        </div>
    </div>

    <script>
        function cetakDokumenManager() {
            return {
                sedangMengunduh: null,
                pesanError: null,

                labelDokumen(jenis) {
                    const map = {
                        'tor': 'Kerangka Acuan Kerja (TOR)',
                        'rab': 'Rencana Anggaran Biaya (RAB)',
                        'rkakl': 'RKAKL',
                        'rkt': 'RKT'
                    };
                    return map[jenis] || (jenis ? jenis.toUpperCase() : 'Dokumen');
                },

                bukaCetak(jenis, event) {
                    const url = (event && event.currentTarget && event.currentTarget.href) ? event.currentTarget.href : null;
                    return this.bukaDokumenPdf(jenis, url, event);
                },

                bukaDokumenPdf(jenis, url, event) {
                    if (this.sedangMengunduh) {
                        if (event && event.preventDefault) event.preventDefault();
                        return;
                    }

                    this.pesanError = null;

                    const finalUrl = url || (event && event.currentTarget && event.currentTarget.href);
                    if (!finalUrl) {
                        if (event && event.preventDefault) event.preventDefault();
                        this.tanganiGalat(jenis, `Tautan dokumen PDF ${this.labelDokumen(jenis)} tidak valid atau belum tersedia.`);
                        return;
                    }

                    this.sedangMengunduh = jenis;

                    try {
                        // Jika bukan event tautan native target="_blank", buka jendela baru via script
                        if (!event || !event.currentTarget || !event.currentTarget.href) {
                            const win = window.open(finalUrl, '_blank', 'noopener,noreferrer');
                            if (!win || win.closed || typeof win.closed === 'undefined') {
                                throw new Error(`Peramban memblokir pembukaan tab baru. Harap izinkan pop-up pada peramban Anda untuk membuka dokumen PDF ${this.labelDokumen(jenis)}.`);
                            }
                        }

                        setTimeout(() => {
                            if (this.sedangMengunduh === jenis) {
                                this.sedangMengunduh = null;
                            }
                        }, 2500);
                    } catch (err) {
                        if (event && event.preventDefault) event.preventDefault();
                        console.error(`Gagal membuka dokumen PDF ${jenis}:`, err);
                        this.tanganiGalat(jenis, err);
                        this.sedangMengunduh = null;
                    }
                },

                tanganiGalat(jenis, err) {
                    const label = this.labelDokumen(jenis);
                    let pesan = '';

                    if (typeof err === 'string') {
                        pesan = err;
                    } else if (err && err.message) {
                        pesan = err.message;
                    } else {
                        pesan = `Terjadi kesalahan saat memproses pembukaan dokumen PDF ${label}.`;
                    }

                    // Tangani galat "Failed to fetch" dan galat jaringan agar ramah dan informatif bagi pengguna
                    if (/failed to fetch|network\s*error|load failed/i.test(pesan)) {
                        pesan = `Gagal menghubungi server untuk membuka dokumen PDF ${label}. Pastikan koneksi internet stabil dan silakan coba beberapa saat lagi.`;
                    } else if (/403|hak akses|forbidden/i.test(pesan)) {
                        pesan = `Anda tidak memiliki hak akses untuk membuka atau mencetak dokumen PDF ${label}. Dokumen hanya dapat diakses oleh Pengusul dari unit kerja pemilik usulan.`;
                    } else if (/404|tidak ditemukan|not found/i.test(pesan)) {
                        pesan = `Dokumen PDF ${label} belum tersedia atau usulan belum berstatus disetujui.`;
                    } else if (/500|server error|internal/i.test(pesan)) {
                        pesan = `Terjadi kesalahan di server saat memproses pembuatan dokumen PDF ${label}. Silakan coba beberapa saat lagi.`;
                    }

                    this.pesanError = pesan;
                },

                async unduh(jenis, url, namaDefault) {
                    // Teruskan aksi unduh langsung ke pembukaan stream PDF peramban tanpa fetch blob
                    this.bukaDokumenPdf(jenis, url);
                }
            };
        }

        if (window.Alpine) {
            window.Alpine.data('cetakDokumenManager', cetakDokumenManager);
        } else {
            document.addEventListener('alpine:init', () => {
                window.Alpine.data('cetakDokumenManager', cetakDokumenManager);
            });
        }
    </script>
</x-app-layout>
