{{--
    Tabel laporan yang sama untuk layar, halaman cetak, dan PDF (US-36 AC6).
    Gaya ada di laporan/_style (CSS polos, karena DomPDF tidak membaca Tailwind).
--}}
@php
    use App\Enums\PrioritasUsulan;
    use App\Enums\StatusUsulan;
    use App\Support\Format;
@endphp

@if ($jenis === 'usulan')
    <div class="overflow-x-auto">
        <table class="lap min-w-full">
            <thead>
                <tr>
                    <th class="num">No</th>
                    <th>Nomor Usulan</th>
                    <th>Unit Kerja Pengusul</th>
                    <th>Nama / Judul Kegiatan</th>
                    <th>IKU Terkait</th>
                    <th>Tingkat Prioritas</th>
                    <th>Status Usulan</th>
                    <th class="num">Total Nilai Usulan</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $u)
                    <tr>
                        <td class="num">{{ (method_exists($rows, 'firstItem') && $rows->firstItem()) ? $rows->firstItem() + $loop->index : $loop->iteration }}</td>
                        <td class="mono">{{ $u->nomor }}</td>
                        <td>{{ $u->unit?->nama_unit ?? '—' }}</td>
                        <td>{{ $u->judul_kegiatan }}</td>
                        <td>{{ $u->ikus->pluck('kode_iku')->implode(', ') ?: '—' }}</td>
                        <td>
                            @php
                                $prioritasLabel = '—';
                                if ($u->prioritas instanceof PrioritasUsulan) {
                                    $prioritasLabel = $u->prioritas->label();
                                } elseif (! empty($u->prioritas)) {
                                    $prioritasLabel = PrioritasUsulan::labelDari((string) $u->prioritas) ?? (string) $u->prioritas;
                                }
                            @endphp
                            {{ $prioritasLabel }}
                        </td>
                        <td>
                            @php
                                $statusLabel = $u->status instanceof StatusUsulan
                                    ? $u->status->label()
                                    : (StatusUsulan::labelDari((string) $u->status) ?? (string) $u->status);
                            @endphp
                            {{ $statusLabel }}
                        </td>
                        <td class="num">{{ Format::rupiah((float) $u->total_rab) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="kosong py-8 text-center text-slate-500">
                            <div class="flex flex-col items-center justify-center space-y-2 py-4">
                                <svg class="h-8 w-8 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                </svg>
                                <span class="font-semibold text-slate-700">Tidak ada data usulan yang memenuhi kriteria filter.</span>
                                <span class="text-xs text-slate-500">Daftar usulan kosong untuk kriteria yang dipilih. Silakan atur ulang atau reset filter pencarian Anda.</span>
                                @if (request()->hasAny(['tahun', 'unit', 'status', 'prioritas']))
                                    <div class="pt-2 print:hidden">
                                        <a href="{{ route('laporan.show', $jenis) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-1.5 text-xs font-medium text-slate-700 shadow-sm hover:bg-slate-50 hover:text-slate-900">
                                            <svg class="h-3.5 w-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                            </svg>
                                            <span>Reset filter pencarian</span>
                                        </a>
                                    </div>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="7">Total {{ method_exists($rows, 'total') ? $rows->total() : $rows->count() }} usulan</td>
                    <td class="num">{{ Format::rupiah($total) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

@elseif ($jenis === 'prioritas')
    @if ($rows->isEmpty())
        <div class="mb-5 rounded-xl border border-dashed border-slate-300 bg-slate-50/80 p-8 text-center text-slate-500 print:hidden" id="empty-state-prioritas">
            <div class="mx-auto flex max-w-md flex-col items-center justify-center space-y-3 py-2">
                <div class="rounded-full bg-slate-100 p-3 text-slate-400 ring-1 ring-slate-200">
                    <svg class="h-8 w-8 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                    </svg>
                </div>
                <div class="space-y-1">
                    <h3 class="text-base font-semibold text-slate-800">Tidak ada data usulan berprioritas</h3>
                    <p class="max-w-md text-sm text-slate-500">
                        Tidak terdapat data usulan berprioritas pada tahun anggaran{{ isset($tahun) && $tahun ? ' ' . $tahun->tahun : '' }}. Silakan pilih tahun anggaran lain atau sesuaikan filter pencarian Anda.
                    </p>
                </div>
                @if (request()->hasAny(['tahun', 'unit']))
                    <div class="pt-2">
                        <a href="{{ route('laporan.show', $jenis) }}" class="inline-flex items-center gap-1.5 text-xs font-medium text-blue-600 hover:text-blue-800 hover:underline">
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                            </svg>
                            <span>Reset filter pencarian</span>
                        </a>
                    </div>
                @endif
            </div>
        </div>
    @endif

    <div class="overflow-x-auto">
        <table class="lap min-w-full">
            <thead>
                <tr>
                    <th class="num">No</th>
                    <th>Nomor Usulan</th>
                    <th>Unit Kerja</th>
                    <th>Nama Usulan Kegiatan</th>
                    <th>Rincian IKU</th>
                    <th class="num">Nilai Anggaran</th>
                </tr>
            </thead>
            @foreach ($kelompok as $p => $daftar)
                <tbody>
                    <tr class="grup">
                        <td colspan="6">Prioritas {{ $p }} — {{ $daftar->count() }} usulan</td>
                    </tr>
                    @forelse ($daftar as $u)
                        <tr>
                            <td class="num">{{ $loop->iteration }}</td>
                            <td class="mono">{{ $u->nomor }}</td>
                            <td>{{ $u->unit?->nama_unit ?? '—' }}</td>
                            <td>{{ $u->judul_kegiatan }}</td>
                            <td>{{ $u->ikus->pluck('kode_iku')->implode(', ') ?: '—' }}</td>
                            <td class="num">{{ Format::rupiah((float) $u->total_rab) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="kosong py-3 text-center text-slate-500">Tidak ada usulan untuk prioritas {{ $p }}.</td>
                        </tr>
                    @endforelse
                    <tr class="subtotal">
                        <td colspan="5">Subtotal prioritas {{ $p }}</td>
                        <td class="num">{{ Format::rupiah((float) ($subtotals[$p] ?? $subtotal[$p] ?? $daftar->sum('total_rab'))) }}</td>
                    </tr>
                </tbody>
            @endforeach
            <tfoot>
                <tr>
                    <td colspan="5">Total {{ $rows->count() }} usulan berprioritas</td>
                    <td class="num">{{ Format::rupiah($total) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

@elseif ($jenis === 'iku')
    @php
        $daftarIku = $perIku ?? $rows ?? collect();
    @endphp

    <div class="overflow-x-auto">
        <table class="lap min-w-full">
            <thead>
                <tr>
                    <th class="mono">Kode IKU</th>
                    <th>Indikator Kinerja Utama / Usulan Terkait</th>
                    <th>Unit Kerja Pengusul</th>
                    <th class="num">Jumlah Usulan</th>
                    <th class="num">Nominal Anggaran</th>
                </tr>
            </thead>
            @forelse ($daftarIku as $r)
                <tbody>
                    {{-- Baris Master IKU dengan agregasi jumlah usulan dan nominal anggaran --}}
                    <tr @class(['grup', 'peringatan' => $r['jumlah'] === 0])>
                        <td class="mono font-semibold">{{ $r['iku']->kode_iku }}</td>
                        <td>
                            <div class="font-semibold text-slate-900">{{ $r['iku']->nama_iku }}</div>
                            <div class="muted text-xs text-slate-500">
                                Sifat: {{ $r['iku']->sifat }}@if ($r['iku']->target) &middot; Target: {{ $r['iku']->target }}@endif
                            </div>
                        </td>
                        <td>
                            @if ($r['jumlah'] === 0)
                                <span class="inline-block rounded bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800">
                                    Belum ada usulan terkait
                                </span>
                            @else
                                <span class="muted text-xs text-slate-500">—</span>
                            @endif
                        </td>
                        <td class="num font-semibold">{{ $r['jumlah'] }} usulan</td>
                        <td class="num font-semibold">{{ Format::rupiah((float) $r['nilai']) }}</td>
                    </tr>

                    {{-- Baris Detail Anak Usulan atau Empty State per Item jika IKU belum memiliki usulan --}}
                    @if ($r['usulans']->isEmpty())
                        <tr class="peringatan bg-amber-50/60 text-amber-900">
                            <td class="text-center text-amber-500 font-semibold">•</td>
                            <td colspan="4" class="py-2.5 text-xs text-amber-800">
                                <span class="font-semibold text-amber-900">Belum ada usulan terkait</span>
                                <span class="text-amber-700 print:hidden">— Indikator Kinerja Utama ini belum memiliki usulan anggaran kegiatan pada tahun anggaran yang dipilih.</span>
                            </td>
                        </tr>
                    @else
                        @foreach ($r['usulans'] as $u)
                            <tr class="hover:bg-slate-50/60">
                                <td class="text-center text-slate-400">•</td>
                                <td style="padding-left: 20px;">
                                    <span class="mono muted font-mono text-xs font-medium text-slate-600">{{ $u->nomor }}</span>
                                    <span class="text-slate-800">{{ $u->judul_kegiatan }}</span>
                                </td>
                                <td>{{ $u->unit?->nama_unit ?? '—' }}</td>
                                <td class="num muted text-slate-400 text-xs">—</td>
                                <td class="num font-medium text-slate-800">{{ Format::rupiah((float) $u->total_rab) }}</td>
                            </tr>
                        @endforeach
                    @endif
                </tbody>
            @empty
                <tbody>
                    <tr>
                        <td colspan="5" class="kosong py-8 text-center text-slate-500">
                            <div class="flex flex-col items-center justify-center space-y-2 py-4">
                                <svg class="h-8 w-8 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                </svg>
                                <span class="font-semibold text-slate-700">Belum ada IKU untuk tahun ini.</span>
                                <span class="text-xs text-slate-500">Tidak ada data Indikator Kinerja Utama (IKU) yang ditemukan pada tahun anggaran terpilih.</span>
                                @if (request()->hasAny(['tahun', 'unit']))
                                    <div class="pt-2 print:hidden">
                                        <a href="{{ route('laporan.show', $jenis) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-1.5 text-xs font-medium text-slate-700 shadow-sm hover:bg-slate-50 hover:text-slate-900">
                                            <svg class="h-3.5 w-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                            </svg>
                                            <span>Reset filter pencarian</span>
                                        </a>
                                    </div>
                                @endif
                            </div>
                        </td>
                    </tr>
                </tbody>
            @endforelse
            <tfoot>
                <tr>
                    <td colspan="4" class="font-bold">Total nilai usulan yang terkait IKU (tanpa hitung ganda)</td>
                    <td class="num font-bold">{{ Format::rupiah($total) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
@endif
