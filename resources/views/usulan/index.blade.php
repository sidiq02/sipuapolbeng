@php
    use App\Enums\StatusUsulan as S;
    use App\Support\Format;

    $hitung = fn (array $statuses) => collect($statuses)->sum(fn ($s) => $ringkasan[$s->value]->jumlah ?? 0);
    $kartu = [
        ['label' => 'Draft', 'value' => $hitung([S::Draft]), 'status' => 'draft'],
        ['label' => 'Diproses', 'value' => $hitung([S::Diajukan, S::DiWadir, S::DiSpi, S::DiDirektur]), 'status' => null],
        ['label' => 'Perlu perbaikan', 'value' => $hitung([S::PerluPerbaikan]), 'status' => 'perlu_perbaikan'],
        ['label' => 'Disahkan', 'value' => $hitung([S::Disahkan]), 'status' => 'disahkan'],
    ];
    $totalNilai = $ringkasan->sum('nilai');
@endphp

<x-app-layout>
    <x-slot name="title">Usulan Saya</x-slot>
    <x-slot name="header"><span class="text-sm text-slate-500">Usulan</span></x-slot>

    <div x-data="usulanIndexManager()" class="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
        <x-ui.page-header title="Usulan Saya" :description="'Usulan anggaran '.($unit?->nama_unit ?? 'unit kerja Anda').'.'">
            <x-slot name="actions">
                <x-ui.button variant="secondary" :href="route('usulan.rkt', ['tahun' => $tahunId])" title="Rencana Kerja Tahunan dari usulan yang disahkan">Cetak RKT (PDF)</x-ui.button>
                <x-ui.button :href="route('usulan.create')">+ Buat usulan</x-ui.button>
            </x-slot>
        </x-ui.page-header>

        {{-- Indikator Visual Status Proses Penyiapan Dokumen Cetak --}}
        <div x-show="sedangCetak !== null" x-cloak class="rounded-xl border border-blue-200 bg-blue-50/90 p-4 text-sm text-blue-900 shadow-sm" role="status" aria-live="polite">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <svg class="h-5 w-5 animate-spin text-blue-600 shrink-0" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <div>
                        <p class="font-medium text-blue-900" x-text="sedangCetak && sedangCetak.startsWith('tor-') ? 'Menyiapkan dokumen Kerangka Acuan Kerja (TOR)...' : 'Menyiapkan dokumen Rencana Anggaran Biaya (RAB)...'"></p>
                        <p class="text-xs text-blue-700">Proses penyiapan dokumen cetak sedang berjalan, tampilan cetak akan segera dibuka di jendela baru.</p>
                    </div>
                </div>
                <span class="inline-flex items-center rounded-full bg-blue-100 px-2.5 py-1 text-xs font-semibold text-blue-800 animate-pulse">
                    Menyiapkan Dokumen
                </span>
            </div>
        </div>

        <section class="grid grid-cols-2 gap-3 lg:grid-cols-5">
            @foreach ($kartu as $k)
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                    <p class="text-xs font-medium text-slate-500">{{ $k['label'] }}</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ $k['value'] }}</p>
                </div>
            @endforeach
            <div class="col-span-2 rounded-xl border border-slate-200 bg-white px-4 py-3 lg:col-span-1">
                <p class="text-xs font-medium text-slate-500">Total nilai usulan</p>
                <p class="mt-1 text-lg font-semibold tabular-nums text-slate-900">{{ Format::rupiah($totalNilai) }}</p>
            </div>
        </section>

        @php
            $nominalPagu = $pagu['pagu'] ?? null;
            $fleksibel = ! empty($pagu['fleksibel']);
            $paguTersedia = ! $fleksibel && $nominalPagu !== null;
            $terpakaiPagu = (float) ($pagu['terpakai'] ?? 0);
            $sisaPagu = $paguTersedia ? ($pagu['sisa'] ?? ($nominalPagu - $terpakaiPagu)) : null;
            $persenPagu = ($paguTersedia && (float) $nominalPagu > 0)
                ? max(0, min(100, ($terpakaiPagu / (float) $nominalPagu) * 100))
                : 0;
            $paguHabis = $sisaPagu !== null && $sisaPagu <= 0;
        @endphp
        <div class="rounded-xl border border-slate-200 bg-white px-5 py-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">Pagu Penetapan Unit</h2>
                    <p class="text-xs text-slate-500">Pagu unit {{ $pagu['unit'] ?? 'unit kerja Anda' }} tahun anggaran {{ $pagu['tahun'] ?? '-' }}.</p>
                </div>
                @if ($fleksibel)
                    <span class="inline-flex items-center gap-1.5 self-start rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700 ring-1 ring-inset ring-blue-200">
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7Z" />
                        </svg>
                        Fleksibel / Tanpa Batasan
                    </span>
                @else
                    <div class="flex flex-wrap items-center gap-6">
                        <div>
                            <span class="text-xs text-slate-500">Pagu:</span>
                            <span class="ml-1 text-sm font-semibold tabular-nums text-slate-900">{{ Format::rupiah($nominalPagu) }}</span>
                        </div>
                        <div>
                            <span class="text-xs text-slate-500">Terpakai:</span>
                            <span class="ml-1 text-sm font-semibold tabular-nums text-slate-900">{{ Format::rupiah($terpakaiPagu) }}</span>
                        </div>
                        <div>
                            <span class="text-xs text-slate-500">Sisa pagu:</span>
                            <span class="ml-1 text-sm font-semibold tabular-nums {{ ($sisaPagu !== null && $sisaPagu < 0) ? 'text-red-600' : 'text-emerald-600' }}">{{ $sisaPagu !== null ? Format::rupiah($sisaPagu) : '—' }}</span>
                        </div>
                    </div>
                @endif
            </div>

            @if ($fleksibel)
                <p class="mt-3 text-sm text-slate-600">Pagu unit tidak dibatasi, sehingga usulan dapat diajukan tanpa batasan nominal pagu pada tahun anggaran ini.</p>
            @endif

            @unless ($fleksibel)
                <div class="mt-4">
                    <div class="flex items-center justify-between text-xs text-slate-500">
                        <span>Utilisasi pagu</span>
                        <span class="font-medium tabular-nums">{{ number_format($persenPagu, 0, ',', '.') }}%</span>
                    </div>
                    <div class="mt-1.5 h-2 w-full overflow-hidden rounded-full bg-slate-100">
                        <div class="h-full rounded-full {{ $paguHabis ? 'bg-red-500' : ($persenPagu >= 80 ? 'bg-amber-500' : 'bg-emerald-500') }}" style="width: {{ $persenPagu }}%"></div>
                    </div>
                </div>
            @endunless

            @unless ($fleksibel)
                @if ($paguHabis)
                    <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="alert">
                        <p class="font-medium">Sisa pagu unit: {{ Format::rupiah($sisaPagu) }}.</p>
                        <p class="mt-0.5 text-xs text-amber-700">Pagu unit tahun anggaran ini sudah habis atau terlampaui. Usulan baru tidak dapat melebihi sisa pagu.</p>
                    </div>
                @endif
            @endunless
        </div>

        <x-ui.search placeholder="Cari judul atau nomor usulan…">
            <x-ui.select name="tahun" :options="$tahunOptions" :value="$tahunId" placeholder="Semua tahun" class="sm:w-36" />
            <x-ui.select name="status" :options="S::options()" :value="request('status')" placeholder="Semua status" class="sm:w-48" />
        </x-ui.search>

        <x-ui.table :paginator="$usulans" empty="Belum ada usulan anggaran untuk tahun anggaran aktif. Silakan buat usulan baru atau pilih tahun anggaran lainnya.">
            <x-slot name="head">
                <th class="px-4 py-3">Nomor Usulan</th>
                <th class="px-4 py-3">Judul / Kegiatan</th>
                <th class="px-4 py-3">Tahun Anggaran</th>
                <th class="px-4 py-3 text-right">Total Anggaran</th>
                <th class="px-4 py-3">Terakhir Diperbarui</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3 text-right"><span class="sr-only">Aksi</span></th>
            </x-slot>

            @foreach ($usulans as $u)
                <tr class="hover:bg-slate-50">
                    <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-600">
                        <a href="{{ route('usulan.show', $u) }}" class="hover:text-blue-700 hover:underline">{{ $u->nomor }}</a>
                    </td>
                    <td class="px-4 py-3">
                        <a href="{{ route('usulan.show', $u) }}" class="font-medium text-slate-900 hover:text-blue-700 hover:underline">{{ $u->judul_kegiatan }}</a>
                    </td>
                    <td class="px-4 py-3 tabular-nums">{{ $u->tahun->tahun }}</td>
                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ Format::rupiah((float) $u->rabItems->sum(fn ($i) => (float) $i->volume * (float) $i->harga_satuan)) }}</td>
                    <td class="whitespace-nowrap px-4 py-3 text-slate-600 tabular-nums">{{ $u->updated_at?->translatedFormat('d M Y H:i') ?? '-' }}</td>
                    <td class="px-4 py-3">
                        @if ($u->status === S::PerluPerbaikan)
                            <div class="flex flex-col items-start gap-1">
                                <x-ui.badge :color="$u->status?->color() ?? 'slate'">{{ $u->status?->label() ?? $u->getRawOriginal('status') }}</x-ui.badge>
                                <a href="{{ route('usulan.show', $u) }}" class="inline-flex items-center gap-1 text-xs font-medium text-amber-700 hover:text-amber-900 hover:underline">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 8h10M7 12h7m-9 8h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2Z" />
                                    </svg>
                                    Ada catatan Perencanaan
                                </a>
                            </div>
                        @else
                            <x-ui.badge :color="$u->status?->color() ?? 'slate'">{{ $u->status?->label() ?? $u->getRawOriginal('status') }}</x-ui.badge>
                        @endif
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-right">
                        <div class="inline-flex items-center gap-1.5 justify-end">
                            {{-- Tombol Cetak Dokumen TOR --}}
                            <a href="{{ route('cetak.tor', $u) }}"
                               target="_blank"
                               @click="bukaCetak('tor-{{ $u->id }}')"
                               :class="{ 'opacity-50 pointer-events-none cursor-not-allowed': sedangCetak === 'tor-{{ $u->id }}' }"
                               class="inline-flex items-center gap-1 rounded-md border border-slate-300 bg-white px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                               title="Cetak Dokumen Kerangka Acuan Kerja (TOR)">
                                <svg x-show="sedangCetak === 'tor-{{ $u->id }}'" class="h-3.5 w-3.5 animate-spin text-slate-600" fill="none" viewBox="0 0 24 24" style="display: none;">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                </svg>
                                <svg x-show="sedangCetak !== 'tor-{{ $u->id }}'" class="h-3.5 w-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                </svg>
                                <span x-show="sedangCetak !== 'tor-{{ $u->id }}'">Cetak TOR</span>
                                <span x-show="sedangCetak === 'tor-{{ $u->id }}'" style="display: none;">Menyiapkan...</span>
                            </a>

                            {{-- Tombol Cetak Dokumen RAB --}}
                            <a href="{{ route('cetak.rab', $u) }}"
                               target="_blank"
                               @click="bukaCetak('rab-{{ $u->id }}')"
                               :class="{ 'opacity-50 pointer-events-none cursor-not-allowed': sedangCetak === 'rab-{{ $u->id }}' }"
                               class="inline-flex items-center gap-1 rounded-md border border-slate-300 bg-white px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                               title="Cetak Dokumen Rincian Anggaran Biaya (RAB)">
                                <svg x-show="sedangCetak === 'rab-{{ $u->id }}'" class="h-3.5 w-3.5 animate-spin text-slate-600" fill="none" viewBox="0 0 24 24" style="display: none;">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                </svg>
                                <svg x-show="sedangCetak !== 'rab-{{ $u->id }}'" class="h-3.5 w-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                                <span x-show="sedangCetak !== 'rab-{{ $u->id }}'">Cetak RAB</span>
                                <span x-show="sedangCetak === 'rab-{{ $u->id }}'" style="display: none;">Menyiapkan...</span>
                            </a>

                            <x-ui.button size="sm" variant="ghost" :href="route('usulan.show', $u)">Detail</x-ui.button>
                            @if ($u->status === S::PerluPerbaikan)
                                <x-ui.button size="sm" variant="secondary" :href="route('usulan.edit', [$u, 'info'])" title="Perbaiki usulan ini">Perbaiki usulan</x-ui.button>
                            @elseif ($bisaUbah[$u->id] ?? false)
                                <a href="{{ route('usulan.edit', $u) }}" class="text-indigo-600 hover:text-indigo-900 font-medium" title="Lanjutkan menyusun usulan ini">Ubah</a>
                            @else
                                <x-ui.button
                                    size="sm"
                                    variant="ghost"
                                    disabled
                                    class="pointer-events-none opacity-50"
                                    :title="'Usulan berstatus '.($u->status?->label() ?? $u->getRawOriginal('status')).' terkunci dan tidak dapat diubah.'"
                                >Ubah</x-ui.button>
                            @endif
                            @can('delete', $u)
                                <x-ui.delete-button :action="route('usulan.destroy', $u)" :item="$u->judul_kegiatan" />
                            @endcan
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    </div>

    <script>
        function usulanIndexManager() {
            return {
                sedangCetak: null,
                bukaCetak(key) {
                    if (this.sedangCetak) return;
                    this.sedangCetak = key;
                    setTimeout(() => {
                        if (this.sedangCetak === key) {
                            this.sedangCetak = null;
                        }
                    }, 2500);
                }
            };
        }

        if (window.Alpine) {
            window.Alpine.data('usulanIndexManager', usulanIndexManager);
        } else {
            document.addEventListener('alpine:init', () => {
                window.Alpine.data('usulanIndexManager', usulanIndexManager);
            });
        }
    </script>
</x-app-layout>
