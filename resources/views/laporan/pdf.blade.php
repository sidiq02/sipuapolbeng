@php
    use App\Enums\PrioritasUsulan;
    use App\Enums\StatusUsulan;
    use App\Support\Format;

    $judul = $judul ?? 'Rekapitulasi Usulan Anggaran';
    $thn = $tahunAnggaran ?? $tahun?->tahun ?? 'Semua';
    $jenis = $jenis ?? 'usulan';
    $isLandscape = $jenis === 'usulan';
    $filterLabel = $filterLabel ?? [];
    $total = (float) ($total ?? 0);
    $dicetak = $dicetak ?? now();
    $dicetakOleh = $dicetakOleh ?? auth()->user()?->name ?? 'Sistem';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $judul }} — {{ config('app.name', 'SIPUA') }}</title>
    <style>
        /* Konfigurasi Ukuran Kertas & Margin Standar A4 untuk DomPDF */
        @page {
            size: a4 {{ $isLandscape ? 'landscape' : 'portrait' }};
            margin: 12mm 10mm 15mm 10mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 8pt;
            line-height: 1.35;
            color: #0f172a;
            margin: 0;
            padding: 0;
            background: #ffffff;
        }

        /* Running Footer Otomatis di DomPDF */
        footer {
            position: fixed;
            bottom: -11mm;
            left: 0;
            right: 0;
            height: 8mm;
            border-top: 0.5pt solid #cbd5e1;
            padding-top: 3px;
        }

        .footer-table {
            width: 100%;
            border-collapse: collapse;
        }

        .footer-table td {
            border: none !important;
            padding: 0 !important;
            vertical-align: middle;
            font-size: 7pt;
            color: #64748b;
        }

        .footer-left {
            text-align: left;
            width: 65%;
        }

        .footer-right {
            text-align: right;
            width: 35%;
        }

        .page-number:before {
            content: "Halaman " counter(page);
        }

        /* Kop Laporan Resmi Instansi */
        .kop {
            margin-bottom: 10px;
            page-break-inside: avoid;
        }

        .kop-instansi {
            text-align: center;
            margin-bottom: 3px;
        }

        .instansi-nama {
            font-size: 11.5pt;
            font-weight: bold;
            letter-spacing: 0.04em;
            color: #0f172a;
            text-transform: uppercase;
            margin: 0;
            line-height: 1.2;
        }

        .instansi-sub {
            font-size: 8.5pt;
            font-weight: bold;
            color: #334155;
            letter-spacing: 0.02em;
            margin: 2px 0 0 0;
        }

        .instansi-alamat {
            font-size: 7.5pt;
            color: #64748b;
            margin: 2px 0 0 0;
        }

        .kop-divider {
            border-top: 1.5pt solid #0f172a;
            border-bottom: 0.5pt solid #0f172a;
            height: 2px;
            margin: 5px 0 8px 0;
        }

        .kop-judul {
            text-align: center;
            margin-bottom: 8px;
        }

        .kop-judul h1 {
            font-size: 11pt;
            font-weight: bold;
            margin: 0 0 2px 0;
            letter-spacing: 0.02em;
            color: #0f172a;
            text-transform: uppercase;
        }

        .kop-judul .kop-subjudul {
            font-size: 8.5pt;
            font-weight: bold;
            color: #334155;
            margin: 0;
        }

        /* Tabel Metadata Parameter Filter */
        .kop-meta {
            font-size: 7.5pt;
            margin-top: 5px;
            margin-bottom: 8px;
            border-collapse: collapse;
            width: 100%;
            page-break-inside: avoid;
        }

        .kop-meta td {
            padding: 1.5px 3px;
            border: none !important;
            vertical-align: top;
        }

        .kop-meta td.meta-label {
            width: 110px;
            color: #475569;
            font-weight: bold;
            white-space: nowrap;
        }

        .kop-meta td.meta-sep {
            width: 8px;
            text-align: center;
            color: #475569;
        }

        .kop-meta td.meta-val {
            color: #0f172a;
        }

        /* Tabel Utama Laporan */
        table.lap {
            width: 100%;
            border-collapse: collapse;
            font-size: 7.5pt;
            color: #0f172a;
            margin-top: 4px;
            margin-bottom: 6px;
            table-layout: fixed;
            page-break-inside: auto;
        }

        thead,
        table.lap thead {
            display: table-header-group;
        }

        tfoot,
        table.lap tfoot {
            display: table-footer-group;
        }

        table.lap tr {
            page-break-inside: avoid !important;
        }

        table.lap th {
            background-color: #f1f5f9;
            text-align: left;
            font-weight: bold;
            font-size: 7pt;
            text-transform: uppercase;
            letter-spacing: 0.02em;
            color: #334155;
            border: 0.5pt solid #94a3b8;
            padding: 5px 5px;
            vertical-align: middle;
        }

        table.lap td {
            border: 0.5pt solid #cbd5e1;
            padding: 4px 5px;
            vertical-align: top;
            line-height: 1.3;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        .lap .num {
            text-align: right;
            white-space: nowrap;
        }

        .lap .center {
            text-align: center;
        }

        .lap .mono {
            font-family: DejaVu Sans Mono, monospace;
            font-size: 7pt;
            white-space: nowrap;
        }

        .lap .muted {
            color: #64748b;
        }

        .lap tr.grup td {
            background-color: #f8fafc;
            font-weight: bold;
            color: #0f172a;
            border-top: 1pt solid #94a3b8;
            border-bottom: 1pt solid #94a3b8;
        }

        .lap tr.subtotal td {
            font-weight: bold;
            background-color: #f8fafc;
            border-top: 0.5pt solid #cbd5e1;
            border-bottom: 1pt solid #94a3b8;
        }

        .lap tfoot td {
            font-weight: bold;
            background-color: #e2e8f0;
            color: #0f172a;
            border-top: 1pt solid #64748b;
            border-bottom: 1pt solid #64748b;
            font-size: 7.5pt;
        }

        .lap .kosong {
            text-align: center;
            color: #64748b;
            padding: 14px;
            font-style: italic;
        }
    </style>
</head>
<body>
    {{-- Running Footer --}}
    <footer>
        <table class="footer-table">
            <tr>
                <td class="footer-left">
                    SIPUA &bull; {{ $judul }} &mdash; Tahun Anggaran {{ $thn }}
                </td>
                <td class="footer-right">
                    Waktu unduh: {{ Format::tanggal($dicetak, true) }} WIB &bull; <span class="page-number"></span>
                </td>
            </tr>
        </table>
    </footer>

    <div class="dokumen-container">
        {{-- Kop Surat & Metadata Laporan --}}
        <div class="kop">
            <div class="kop-instansi">
                <div class="instansi-nama">{{ config('app.name', 'SIPUA') }}</div>
                <div class="instansi-sub">SISTEM INFORMASI PENGAJUAN USULAN ANGGARAN</div>
                <div class="instansi-alamat">Kementerian Pendidikan Tinggi, Sains, dan Teknologi &bull; Dokumen Resmi Instansi</div>
            </div>
            <div class="kop-divider"></div>

            <div class="kop-judul">
                <h1>{{ mb_strtoupper($judul, 'UTF-8') }}</h1>
                <div class="kop-subjudul">Tahun Anggaran {{ $thn }}</div>
            </div>

            <table class="kop-meta">
                <tbody>
                    @foreach ($filterLabel as $k => $v)
                        <tr>
                            <td class="meta-label">{{ $k }}</td>
                            <td class="meta-sep">:</td>
                            <td class="meta-val"><strong>{{ $v }}</strong></td>
                        </tr>
                    @endforeach
                    @if (!isset($filterLabel['Tahun anggaran']) && !isset($filterLabel['Tahun Anggaran']))
                        <tr>
                            <td class="meta-label">Tahun anggaran</td>
                            <td class="meta-sep">:</td>
                            <td class="meta-val"><strong>{{ $thn }}</strong></td>
                        </tr>
                    @endif
                    <tr>
                        <td class="meta-label">Tanggal dibuat</td>
                        <td class="meta-sep">:</td>
                        <td class="meta-val">{{ Format::tanggal($dicetak, true) }} WIB oleh {{ $dicetakOleh }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        {{-- Isi Tabel Sesuai Jenis Laporan --}}
        @if ($jenis === 'usulan')
            <table class="lap">
                <thead>
                    <tr>
                        <th class="center" style="width: 4%;">No</th>
                        <th style="width: 13%;">Nomor Usulan</th>
                        <th style="width: 17%;">Unit Kerja Pengusul</th>
                        <th style="width: 26%;">Nama / Judul Kegiatan</th>
                        <th style="width: 10%;">IKU Terkait</th>
                        <th style="width: 10%;">Tingkat Prioritas</th>
                        <th style="width: 9%;">Status Usulan</th>
                        <th class="num" style="width: 11%;">Total Nilai Usulan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $u)
                        <tr>
                            <td class="center">{{ (method_exists($rows, 'firstItem') && $rows->firstItem()) ? $rows->firstItem() + $loop->index : $loop->iteration }}</td>
                            <td class="mono">{{ $u->nomor ?? '—' }}</td>
                            <td>{{ $u->unit?->nama_unit ?? '—' }}</td>
                            <td>{{ $u->judul_kegiatan ?? '—' }}</td>
                            <td>{{ ($u->ikus && $u->ikus->isNotEmpty()) ? $u->ikus->pluck('kode_iku')->implode(', ') : '—' }}</td>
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
                                        : (StatusUsulan::labelDari((string) $u->status) ?? (string) ($u->status ?? '—'));
                                @endphp
                                {{ $statusLabel }}
                            </td>
                            <td class="num">{{ Format::rupiah((float) ($u->total_rab ?? 0)) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="kosong">
                                Tidak ada data usulan yang memenuhi kriteria filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="7" style="font-weight: bold;">
                            Total {{ method_exists($rows, 'total') ? $rows->total() : (is_countable($rows) ? count($rows) : 0) }} usulan
                        </td>
                        <td class="num" style="font-weight: bold;">{{ Format::rupiah($total) }}</td>
                    </tr>
                </tfoot>
            </table>

        @elseif ($jenis === 'prioritas')
            @php
                $kelompokDaftar = $kelompok ?? collect();
            @endphp
            <table class="lap">
                <thead>
                    <tr>
                        <th class="center" style="width: 5%;">No</th>
                        <th style="width: 17%;">Nomor Usulan</th>
                        <th style="width: 20%;">Unit Kerja</th>
                        <th style="width: 29%;">Nama Usulan Kegiatan</th>
                        <th style="width: 13%;">Rincian IKU</th>
                        <th class="num" style="width: 16%;">Nilai Anggaran</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($kelompokDaftar as $p => $daftar)
                        <tr class="grup">
                            <td colspan="6">Prioritas {{ $p }} &mdash; {{ $daftar->count() }} usulan</td>
                        </tr>
                        @forelse ($daftar as $u)
                            <tr>
                                <td class="center">{{ $loop->iteration }}</td>
                                <td class="mono">{{ $u->nomor ?? '—' }}</td>
                                <td>{{ $u->unit?->nama_unit ?? '—' }}</td>
                                <td>{{ $u->judul_kegiatan ?? '—' }}</td>
                                <td>{{ ($u->ikus && $u->ikus->isNotEmpty()) ? $u->ikus->pluck('kode_iku')->implode(', ') : '—' }}</td>
                                <td class="num">{{ Format::rupiah((float) ($u->total_rab ?? 0)) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="kosong">Tidak ada usulan untuk prioritas {{ $p }}.</td>
                            </tr>
                        @endforelse
                        <tr class="subtotal">
                            <td colspan="5" style="font-weight: bold;">Subtotal prioritas {{ $p }}</td>
                            <td class="num" style="font-weight: bold;">
                                {{ Format::rupiah((float) ($subtotals[$p] ?? $subtotal[$p] ?? $daftar->sum('total_rab'))) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="kosong">Tidak ada data usulan berprioritas.</td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="5" style="font-weight: bold;">
                            Total {{ is_countable($rows ?? null) ? count($rows) : (method_exists($rows ?? null, 'count') ? $rows->count() : 0) }} usulan berprioritas
                        </td>
                        <td class="num" style="font-weight: bold;">{{ Format::rupiah($total) }}</td>
                    </tr>
                </tfoot>
            </table>

        @elseif ($jenis === 'iku')
            @php
                $daftarIku = $perIku ?? $rows ?? collect();
            @endphp
            <table class="lap">
                <thead>
                    <tr>
                        <th style="width: 12%;">Kode IKU</th>
                        <th style="width: 43%;">Indikator Kinerja Utama / Usulan Terkait</th>
                        <th style="width: 20%;">Unit Kerja Pengusul</th>
                        <th class="num" style="width: 10%;">Jumlah Usulan</th>
                        <th class="num" style="width: 15%;">Nominal Anggaran</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($daftarIku as $r)
                        {{-- Baris Master IKU --}}
                        <tr class="grup">
                            <td class="mono" style="font-weight: bold;">{{ $r['iku']->kode_iku ?? '—' }}</td>
                            <td>
                                <div style="font-weight: bold; color: #0f172a;">{{ $r['iku']->nama_iku ?? '—' }}</div>
                                <div class="muted" style="font-size: 7pt; margin-top: 1px;">
                                    Sifat: {{ $r['iku']->sifat ?? '—' }}@if (!empty($r['iku']->target)) &bull; Target: {{ $r['iku']->target }}@endif
                                </div>
                            </td>
                            <td>
                                @if (($r['jumlah'] ?? 0) === 0)
                                    <span style="color: #b45309; font-weight: bold;">Belum ada usulan terkait</span>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td class="num" style="font-weight: bold;">{{ $r['jumlah'] ?? 0 }} usulan</td>
                            <td class="num" style="font-weight: bold;">{{ Format::rupiah((float) ($r['nilai'] ?? 0)) }}</td>
                        </tr>

                        {{-- Baris Detail Anak Usulan --}}
                        @if (empty($r['usulans']) || (method_exists($r['usulans'], 'isEmpty') && $r['usulans']->isEmpty()))
                            <tr style="background-color: #fffbeb;">
                                <td class="center" style="color: #d97706; font-weight: bold;">&bull;</td>
                                <td colspan="4" style="color: #92400e; font-size: 7pt; padding-left: 10px;">
                                    Belum ada usulan terkait pada tahun anggaran yang dipilih.
                                </td>
                            </tr>
                        @else
                            @foreach ($r['usulans'] as $u)
                                <tr>
                                    <td class="center" style="color: #94a3b8;">&bull;</td>
                                    <td style="padding-left: 12px;">
                                        <span class="mono muted">{{ $u->nomor ?? '—' }}</span> &mdash;
                                        <span>{{ $u->judul_kegiatan ?? '—' }}</span>
                                    </td>
                                    <td>{{ $u->unit?->nama_unit ?? '—' }}</td>
                                    <td class="num muted">—</td>
                                    <td class="num">{{ Format::rupiah((float) ($u->total_rab ?? 0)) }}</td>
                                </tr>
                            @endforeach
                        @endif
                    @empty
                        <tr>
                            <td colspan="5" class="kosong">Belum ada IKU untuk tahun ini.</td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="4" style="font-weight: bold;">Total nilai usulan yang terkait IKU (tanpa hitung ganda)</td>
                        <td class="num" style="font-weight: bold;">{{ Format::rupiah($total) }}</td>
                    </tr>
                </tfoot>
            </table>
        @endif
    </div>
</body>
</html>
