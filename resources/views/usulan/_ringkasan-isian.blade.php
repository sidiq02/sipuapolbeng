@props(['usulan', 'prioritasInfo' => null])

@php
    use App\Enums\PrioritasUsulan;
    use App\Enums\StatusUsulan;
    use App\Models\UsulanDokumen;
    use App\Models\UsulanLog;
    use App\Models\User;
    use App\Support\Format;

    // Hanya menampilkan bagian yang sudah tersedia (relasi eager-loaded).
    $unit = $usulan->unit;
    $tahun = $usulan->tahun;
    $rabItems = $usulan->rabItems ?? collect();
    $ikus = $usulan->ikus ?? collect();

    $totalRab = (float) ($usulan->total_rab ?? 0);
    if ($totalRab <= 0) {
        $totalRab = (float) $rabItems->sum('jumlah');
    }

    // Dokumen TOR/KAK & data dukung: hanya berkas terlampir (penanda kategori
    // tanpa file tidak ditampilkan sebagai dokumen). Relasi dokumens dimuat di
    // muka oleh controller (scope berkas).
    $dokumens = ($usulan->dokumens ?? collect())->reject(fn ($dok) => $dok->isPenandaKategori());
    $dokumenKak = $dokumens->filter(function ($dok) {
        $teks = strtolower($dok->kategori.' '.$dok->kategoriLabel().' '.$dok->nama_asli);

        return str_contains($teks, 'kak') || str_contains($teks, 'tor');
    });
    $dokumenLain = $dokumens->reject(fn ($dok) => $dokumenKak->contains('id', $dok->id));

    // Catatan verifikasi Perencanaan per item TOR/KAK & RAB: satu baris
    // UsulanLog per kategori dokumen (aksi keterangan, tahap = kategori).
    // Relasi logs.user dimuat di muka oleh controller pemanggil (halaman detail
    // verifikasi Wadir maupun usulan.show), sehingga partial ini tidak pernah
    // memicu lazy-load tambahan — cukup baca relasi yang sudah eager-loaded.
    $keteranganPerencanaan = $usulan->relationLoaded('logs') && $usulan->logs
        ? $usulan->logs
            ->filter(fn ($log) => $log->aksi === UsulanLog::AKSI_KETERANGAN && filled($log->catatan))
            ->keyBy('tahap')
        : collect();

    // Hasil verifikasi per tahap beserta jejak audit (nama verifikator, waktu,
    // dan catatan). Dibaca murni dari baris audit usulan_logs — bukan dari input
    // klien. Relasi logs.user dimuat di muka oleh controller pemanggil,
    // sehingga tidak memicu lazy-load tambahan.
    $aksiKeputusan = ['teruskan', 'kembalikan', 'tolak', 'sahkan'];
    $logKeputusan = $usulan->relationLoaded('logs') && $usulan->logs
        ? $usulan->logs->whereIn('aksi', $aksiKeputusan)->sortBy('id')
        : collect();
    $hasilTahap = $logKeputusan->groupBy('tahap')->map->last();

    $labelTahapVerifikasi = [
        User::ROLE_PERENCANAAN => 'Perencanaan',
        User::ROLE_WADIR => 'Wadir',
        User::ROLE_SPI => 'SPI',
        User::ROLE_DIREKTUR => 'Direktur',
    ];
    $labelKeputusanVerifikasi = [
        'teruskan' => 'Disetujui',
        'kembalikan' => 'Dikembalikan',
        'tolak' => 'Ditolak',
        'sahkan' => 'Disahkan',
    ];
    $warnaKeputusanVerifikasi = [
        'teruskan' => 'green',
        'sahkan' => 'green',
        'kembalikan' => 'amber',
        'tolak' => 'red',
    ];

    // Prioritas: utamakan $prioritasInfo yang sudah diresolusi aman pemanggil,
    // fallback ke nilai mentah agar partial tetap utuh saat dirender mandiri.
    $prioritas = is_array($prioritasInfo) ? $prioritasInfo : null;
    if ($prioritas === null) {
        $rawPrioritas = $usulan->getRawOriginal('prioritas');
        $enumPrioritas = PrioritasUsulan::dariNilai($rawPrioritas);
        if (filled($rawPrioritas)) {
            $prioritas = [
                'value' => $enumPrioritas?->value ?? $rawPrioritas,
                'label' => $enumPrioritas?->label() ?? $rawPrioritas,
                'color' => $enumPrioritas?->color() ?? 'slate',
            ];
        }
    }

    // Status dibaca lewat cast toleran agar nilai lama tidak melempar fatal.
    $enumStatus = $usulan->status instanceof StatusUsulan
        ? $usulan->status
        : StatusUsulan::dariNilai($usulan->getRawOriginal('status'));
    $statusLabel = $enumStatus?->label();
    $statusColor = $enumStatus?->color() ?? 'slate';

    $formatRupiah = fn ($nilai) => Format::rupiah((float) $nilai);
@endphp

<x-ui.card title="Ringkasan isian pengusul" description="Data yang disimpan pada usulan ini sebelum diverifikasi.">
    <div class="space-y-5">
        {{-- Metadata utama --}}
        <dl class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div class="rounded-lg border border-slate-200 px-3 py-2">
                <dt class="text-xs font-medium text-slate-500">Judul / nama kegiatan</dt>
                <dd class="mt-0.5 text-sm font-semibold text-slate-900">{{ $usulan->judul_kegiatan ?: '—' }}</dd>
            </div>
            <div class="rounded-lg border border-slate-200 px-3 py-2">
                <dt class="text-xs font-medium text-slate-500">Unit kerja</dt>
                <dd class="mt-0.5 text-sm font-semibold text-slate-900">{{ $unit->nama_unit ?? '—' }}</dd>
            </div>
            <div class="rounded-lg border border-slate-200 px-3 py-2">
                <dt class="text-xs font-medium text-slate-500">Tahun anggaran</dt>
                <dd class="mt-0.5 text-sm font-semibold tabular-nums text-slate-900">{{ $tahun->tahun ?? '—' }}</dd>
            </div>
        </dl>

        {{-- Metadata wizard lain --}}
        <dl class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div>
                <dt class="text-xs font-medium text-slate-500">Status</dt>
                <dd class="mt-1">
                    @if ($statusLabel)
                        <x-ui.badge :color="$statusColor">{{ $statusLabel }}</x-ui.badge>
                    @else
                        <span class="text-sm text-slate-500">—</span>
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-slate-500">Prioritas</dt>
                <dd class="mt-1">
                    @if ($prioritas)
                        <x-ui.badge :color="$prioritas['color'] ?? 'slate'">{{ $prioritas['label'] ?? '—' }}</x-ui.badge>
                    @else
                        <span class="text-sm text-slate-500">Belum dinilai</span>
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-slate-500">Tanggal diajukan</dt>
                <dd class="mt-1 text-sm font-medium text-slate-900">{{ Format::tanggal($usulan->submitted_at, true) }}</dd>
            </div>
        </dl>

        {{-- Akun belanja / RAB --}}
        <div>
            <div class="mb-2 flex items-center justify-between">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Rencana Anggaran Biaya (RAB)</h3>
                <span class="text-sm font-semibold tabular-nums text-slate-900">Total {{ Format::rupiah($totalRab) }}</span>
            </div>

            @if ($rabItems->isNotEmpty())
                <div class="overflow-x-auto rounded-lg border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50">
                            <tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                <th class="px-3 py-2">Akun belanja</th>
                                <th class="px-3 py-2">Uraian</th>
                                <th class="px-3 py-2 text-right">Volume</th>
                                <th class="px-3 py-2">Satuan</th>
                                <th class="px-3 py-2 text-right">Harga satuan</th>
                                <th class="px-3 py-2 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($rabItems as $item)
                                @php
                                    $akun = $item->akun;
                                    $jumlah = (float) ($item->jumlah ?? 0);
                                    if ($jumlah <= 0) {
                                        $jumlah = (float) $item->volume * (float) $item->harga_satuan;
                                    }
                                @endphp
                                <tr>
                                    <td class="px-3 py-2">
                                        <span class="block font-mono text-xs font-semibold text-slate-900">{{ $akun->kode_akun ?? $item->kode_akun }}</span>
                                        <span class="block text-xs text-slate-500">{{ $akun->nama_akun ?? '—' }}</span>
                                    </td>
                                    <td class="px-3 py-2 text-slate-700">{{ $item->uraian ?: '—' }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums text-slate-700">{{ Format::angka($item->volume) }}</td>
                                    <td class="px-3 py-2 text-slate-700">{{ $item->satuan ?: '—' }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums text-slate-700">{{ $formatRupiah($item->harga_satuan) }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums font-medium text-slate-900">{{ $formatRupiah($jumlah) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="border-t border-slate-200 bg-slate-50">
                            <tr>
                                <td colspan="5" class="px-3 py-2 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">Total anggaran</td>
                                <td class="px-3 py-2 text-right font-semibold tabular-nums text-slate-900">{{ $formatRupiah($totalRab) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @else
                <p class="rounded-lg border border-dashed border-slate-200 px-3 py-4 text-sm text-slate-500">Belum ada item RAB. Total anggaran: {{ $formatRupiah($totalRab) }}.</p>
            @endif
        </div>

        {{-- IKU terkait --}}
        <div>
            <div class="mb-2 flex items-center justify-between">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Keterkaitan IKU</h3>
                <span class="text-xs text-slate-500">{{ $ikus->count() }} IKU · {{ $ikus->where('sifat', 'Wajib')->count() }} wajib</span>
            </div>
            @if ($ikus->isNotEmpty())
                <ul class="space-y-1.5">
                    @foreach ($ikus as $iku)
                        <li class="flex flex-wrap items-center gap-2 rounded-lg border border-slate-200 px-3 py-2">
                            <span class="font-mono text-xs font-semibold text-slate-900">{{ $iku->kode_iku }}</span>
                            <span class="min-w-0 flex-1 text-sm text-slate-700">{{ $iku->nama_iku }}</span>
                            @if (filled($iku->target))
                                <span class="text-xs text-slate-500">Target: {{ $iku->target }}</span>
                            @endif
                            <x-ui.badge :color="$iku->sifat === 'Wajib' ? 'amber' : 'slate'">{{ $iku->sifat }}</x-ui.badge>
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="rounded-lg border border-dashed border-slate-300 bg-slate-50 px-3 py-4 text-sm text-slate-600">
                    Usulan ini tidak terkait IKU. Tidak ada indikator kinerja utama yang dipilih pengusul.
                </div>
            @endif
        </div>

        {{-- Dokumen TOR/KAK --}}
        <div>
            <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Dokumen TOR/KAK</h3>
            @if ($dokumenKak->isNotEmpty())
                <ul class="space-y-1.5">
                    @foreach ($dokumenKak as $dok)
                        <li class="flex items-center gap-3 rounded-lg border border-slate-200 px-3 py-2">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded bg-red-50 text-[10px] font-bold text-red-600">PDF</span>
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('usulan.dokumen.download', [$usulan, $dok]) }}" target="_blank"
                                    class="block truncate text-sm font-medium text-slate-900 hover:text-blue-700 hover:underline">{{ $dok->nama_asli }}</a>
                                <p class="text-xs text-slate-500">{{ $dok->kategoriLabel() }} · {{ $dok->ukuranLabel() }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="rounded-lg border border-dashed border-slate-200 px-3 py-4 text-sm text-slate-500">Dokumen TOR/KAK belum diunggah.</p>
            @endif
        </div>

        {{-- Dokumen data dukung lain --}}
        <div>
            <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Dokumen data dukung</h3>
            @if ($dokumenLain->isNotEmpty())
                <ul class="space-y-1.5">
                    @foreach ($dokumenLain as $dok)
                        <li class="flex items-center gap-3 rounded-lg border border-slate-200 px-3 py-2">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded bg-red-50 text-[10px] font-bold text-red-600">PDF</span>
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('usulan.dokumen.download', [$usulan, $dok]) }}" target="_blank"
                                    class="block truncate text-sm font-medium text-slate-900 hover:text-blue-700 hover:underline">{{ $dok->nama_asli }}</a>
                                <p class="text-xs text-slate-500">{{ $dok->kategoriLabel() }} · {{ $dok->ukuranLabel() }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="rounded-lg border border-dashed border-slate-200 px-3 py-4 text-sm text-slate-500">Belum ada dokumen data dukung.</p>
            @endif
        </div>

        {{-- Catatan verifikasi Perencanaan per item TOR/KAK & RAB --}}
        @if ($keteranganPerencanaan->isNotEmpty())
            <div>
                <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Catatan verifikasi Perencanaan</h3>
                <ul class="space-y-1.5">
                    @foreach ($keteranganPerencanaan as $kategori => $log)
                        <li class="rounded-lg border border-amber-100 bg-amber-50/60 px-3 py-2">
                            <p class="text-xs font-medium text-slate-600">{{ UsulanDokumen::label($kategori) ?: $kategori }}</p>
                            <p class="mt-1 whitespace-pre-line text-sm text-slate-800">{{ $log->catatan }}</p>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ $log->user?->name ?? 'Perencanaan' }} · {{ Format::tanggal($log->created_at, true) }}
                            </p>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Hasil verifikasi Perencanaan & Wadir (beserta tanggal verifikasi) --}}
        <div>
            <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Hasil verifikasi</h3>
            <ul class="space-y-2">
                @foreach ([User::ROLE_PERENCANAAN => 'Perencanaan', User::ROLE_WADIR => 'Wadir'] as $tahap => $labelTahap)
                    @php $logTahap = $hasilTahap->get($tahap); @endphp
                    <li class="rounded-lg border border-slate-200 px-3 py-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-sm font-medium text-slate-800">{{ $labelTahapVerifikasi[$tahap] ?? $labelTahap }}</p>
                            @if ($logTahap)
                                <x-ui.badge :color="$warnaKeputusanVerifikasi[$logTahap->aksi] ?? 'slate'">{{ $labelKeputusanVerifikasi[$logTahap->aksi] ?? $logTahap->aksi }}</x-ui.badge>
                            @else
                                <x-ui.badge color="slate">Belum diverifikasi</x-ui.badge>
                            @endif
                        </div>
                        @if ($logTahap)
                            @if (filled($logTahap->catatan))
                                <p class="mt-1 whitespace-pre-line text-sm text-slate-800">{{ $logTahap->catatan }}</p>
                            @else
                                <p class="mt-1 text-sm text-slate-500">Tidak ada catatan verifikasi.</p>
                            @endif
                            <p class="mt-1 text-xs text-slate-500">
                                Verifikator: {{ $logTahap->user?->nama_lengkap ?: ($logTahap->user?->name ?: $labelTahap) }}
                                · Waktu: {{ Format::tanggal($logTahap->created_at, true) }}
                            </p>
                        @else
                            <p class="mt-1 text-xs text-slate-500">Tahap {{ $labelTahapVerifikasi[$tahap] ?? $labelTahap }} belum memberikan keputusan.</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>

        {{-- Semua riwayat keputusan verifikasi (jejak audit lengkap per tahap) --}}
        @if ($logKeputusan->isNotEmpty())
            <div>
                <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Riwayat verifikasi</h3>
                <ol class="space-y-1.5">
                    @foreach ($logKeputusan as $log)
                        <li class="flex flex-wrap items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm">
                            <x-ui.badge :color="$warnaKeputusanVerifikasi[$log->aksi] ?? 'slate'">{{ $labelKeputusanVerifikasi[$log->aksi] ?? $log->aksi }}</x-ui.badge>
                            <span class="text-slate-700">{{ $labelTahapVerifikasi[$log->tahap] ?? $log->tahap }}</span>
                            <span class="min-w-0 flex-1 truncate text-xs text-slate-500">{{ $log->catatan ?: '—' }}</span>
                            <span class="text-xs text-slate-500">
                                {{ $log->user?->nama_lengkap ?? $log->user?->name ?? 'Sistem' }} · {{ Format::tanggal($log->created_at, true) }}
                            </span>
                        </li>
                    @endforeach
                </ol>
            </div>
        @endif
    </div>
</x-ui.card>
