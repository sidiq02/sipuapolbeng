@php
    use App\Support\Format;
    use App\Enums\PrioritasUsulan;
    use App\Enums\StatusUsulan;

    // Inisialisasi daftar usulan (mendukung usulan tunggal maupun kumpulan usulan teragregasi)
    $daftarUsulan = $usulans ?? (isset($usulan) && $usulan ? collect([$usulan]) : collect());
    if ($daftarUsulan instanceof \Illuminate\Support\Collection) {
        $daftarUsulan = $daftarUsulan->filter()->values();
    } elseif (is_array($daftarUsulan)) {
        $daftarUsulan = collect($daftarUsulan)->filter()->values();
    } else {
        $daftarUsulan = collect($daftarUsulan ? [$daftarUsulan] : [])->filter()->values();
    }

    $usulanUtama = $usulan ?? $daftarUsulan->first();
    $unit = $unit ?? $usulanUtama?->unit ?? null;
    $tahun = $tahun ?? $tahunAktif ?? $usulanUtama?->tahun ?? null;
    $tahunAnggaran = $tahunAnggaran ?? $tahun?->tahun ?? (is_numeric($tahun) ? $tahun : date('Y'));

    $kodeUnit = $unit?->unit_id ?? $usulanUtama?->unit?->unit_id ?? '';
    $namaUnit = $unit?->nama_unit ?? $usulanUtama?->unit?->nama_unit ?? '';

    // Identitas Satker dan Kementerian
    $satkerData = $satker ?? [];
    $kementerian = $kementerian ?? ($satkerData['kementerian'] ?? 'Kementerian Pendidikan Tinggi, Sains, dan Teknologi');
    $namaSatker = $namaSatker ?? $identitasSatker ?? ($satkerData['nama'] ?? ($satkerData['nama_satker'] ?? 'Politeknik Negeri Bengkalis'));

    // Kalkulasi total alokasi belanja untuk seluruh usulan secara akurat
    $grandTotalAkhir = (float) $daftarUsulan->sum(function ($u) {
        $items = $u->rabItems ?? collect();
        if ($items->isNotEmpty()) {
            $sum = (float) $items->sum(function ($item) {
                if (isset($item->jumlah) && is_numeric($item->jumlah) && (float) $item->jumlah > 0) {
                    return (float) $item->jumlah;
                }
                $vol = is_numeric($item->volume ?? null) ? (float) $item->volume : 0;
                $hrg = is_numeric($item->harga_satuan ?? null) ? (float) $item->harga_satuan : 0;
                return $vol * $hrg;
            });
            if ($sum > 0) {
                return $sum;
            }
        }
        return (float) ($u->total_rab ?? 0);
    });

    $totalAlokasi = $totalAlokasi ?? $totalAlokasiBelanja ?? $totalRab ?? $grandTotal ?? null;
    if ($grandTotalAkhir == 0 && isset($totalAlokasi) && is_numeric($totalAlokasi) && (float) $totalAlokasi > 0) {
        $grandTotalAkhir = (float) $totalAlokasi;
    }
    $totalAlokasi = $grandTotalAkhir;

    // Resolusi log pengesahan terakhir bila belum tersedia
    $pengesahan = $pengesahan ?? $logPengesahan ?? null;
    if (! $pengesahan && $usulanUtama) {
        $logs = $usulanUtama?->logs ?? collect();
        $pengesahan = $logs->filter(function ($log) {
            $statusKe = $log?->status_ke instanceof StatusUsulan
                ? $log->status_ke->value
                : (string) ($log?->status_ke?->value ?? $log?->status_ke ?? '');

            return $log?->aksi === 'sahkan'
                || in_array(strtolower(trim($statusKe)), ['disahkan', 'disetujui', 'sah', 'approved'], true);
        })->last();
    }
    if (! $pengesahan && $daftarUsulan->isNotEmpty()) {
        foreach ($daftarUsulan as $uItem) {
            $uLogs = $uItem->logs ?? collect();
            $p = $uLogs->filter(function ($log) {
                $statusKe = $log?->status_ke instanceof StatusUsulan
                    ? $log->status_ke->value
                    : (string) ($log?->status_ke?->value ?? $log?->status_ke ?? '');

                return $log?->aksi === 'sahkan'
                    || in_array(strtolower(trim($statusKe)), ['disahkan', 'disetujui', 'sah', 'approved'], true);
            })->last();
            if ($p) {
                $pengesahan = $p;
                break;
            }
        }
    }

    $pejabatPengesah = $pejabatPengesah ?? $pengesahan?->user ?? \App\Models\User::where('role', \App\Models\User::ROLE_DIREKTUR)->first();
    $pejabatPengusul = $pejabatPengusul ?? $pembuat ?? $usulanUtama?->pembuat ?? $usulanUtama?->user ?? auth()->user();

    $dicetak = $dicetak ?? now();
    $tanggalPengesahan = $pengesahan?->created_at
        ? Format::tanggal($pengesahan->created_at)
        : ($dicetak ? Format::tanggal($dicetak) : date('d/m/Y'));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>RINCIAN KERTAS KERJA SATKER (RKAKL) {{ $tahunAnggaran }} — {{ $namaUnit ?: 'Politeknik Negeri Bengkalis' }}</title>
    <style>
        /* Standar Ukuran Halaman A4 Portrait */
        @page {
            size: a4 portrait;
            margin: 15mm 12mm 16mm 12mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 8.5pt;
            line-height: 1.35;
            color: #0f172a;
            margin: 0;
            padding: 0;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        @media print {
            body {
                width: 100%;
                margin: 0;
                padding: 0;
            }
        }

        /* Page-break rules untuk layout dokumen cetak A4 */
        .page-break {
            page-break-after: always;
            break-after: page;
        }

        .avoid-break {
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }

        thead {
            display: table-header-group;
        }

        tfoot {
            display: table-footer-group;
        }

        tr {
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }

        /* Running Footer Dokumen Resmi */
        footer {
            position: fixed;
            bottom: -10mm;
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
            border: none;
            padding: 0;
            vertical-align: middle;
            font-size: 7.5pt;
            color: #64748b;
        }

        .footer-left {
            text-align: left;
        }

        .footer-right {
            text-align: right;
        }

        .page-number:before {
            content: "Halaman " counter(page);
        }

        /* Kop Dokumen RKAKL */
        .header-doc {
            text-align: center;
            margin-bottom: 8px;
        }

        .kementerian-nama {
            font-size: 9pt;
            font-weight: 600;
            color: #334155;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            margin-bottom: 2px;
        }

        .satker-nama {
            font-size: 11pt;
            font-weight: bold;
            color: #0f172a;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 4px;
        }

        .judul-rkakl {
            font-size: 12.5pt;
            font-weight: bold;
            color: #0f172a;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin: 4px 0 2px 0;
        }

        .subjudul-rkakl {
            font-size: 9.5pt;
            font-weight: 600;
            color: #475569;
            margin: 0;
        }

        .divider-thick {
            border-bottom: 1.8pt solid #0f172a;
            margin: 6px 0 10px 0;
        }

        /* Tabel Metadata Header Dokumen */
        table.meta-header {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 8.5pt;
            background-color: #f8fafc;
            border: 0.8pt solid #cbd5e1;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }

        table.meta-header td {
            padding: 3.5px 6px;
            vertical-align: top;
            border: none;
        }

        table.meta-header td.label {
            width: 155px;
            color: #475569;
            font-weight: 600;
            white-space: nowrap;
        }

        table.meta-header td.separator {
            width: 8px;
            text-align: center;
            color: #64748b;
        }

        table.meta-header td.value {
            color: #0f172a;
        }

        /* Tabel Rincian Anggaran (RAB) */
        table.rab {
            width: 100%;
            border-collapse: collapse;
            font-size: 8pt;
            page-break-inside: auto;
            margin-top: 4px;
        }

        table.rab thead {
            display: table-header-group;
        }

        table.rab th {
            background-color: #f1f5f9;
            color: #1e293b;
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.02em;
            text-align: center;
            border: 0.8pt solid #94a3b8;
            padding: 5px 4px;
        }

        table.rab td {
            border: 0.8pt solid #94a3b8;
            padding: 4px 5px;
            vertical-align: top;
        }

        table.rab tr {
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }

        /* Header Kelompok Usulan Anggaran */
        table.rab tr.header-usulan td {
            background-color: #e2e8f0;
            border-top: 1.2pt solid #475569;
            border-bottom: 1pt solid #64748b;
            padding: 6px 8px;
            color: #0f172a;
            page-break-inside: avoid !important;
            page-break-after: avoid !important;
            break-inside: avoid !important;
            break-after: avoid !important;
        }

        .nama-kegiatan {
            font-size: 8.5pt;
            font-weight: bold;
            color: #0f172a;
            text-transform: uppercase;
        }

        .meta-kegiatan {
            font-size: 7.5pt;
            color: #475569;
            margin-top: 2px;
        }

        /* Baris Kelompok Akun Belanja */
        table.rab tr.akun {
            background-color: #f8fafc;
            font-weight: bold;
            page-break-inside: avoid !important;
            page-break-after: avoid !important;
            break-inside: avoid !important;
            break-after: avoid !important;
        }

        table.rab tr.akun td {
            border-top: 0.8pt solid #64748b;
            border-bottom: 0.8pt solid #64748b;
            padding: 4px 5px;
            color: #1e293b;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }

        table.rab tr.akun td.kode-akun {
            font-family: DejaVu Sans, monospace;
            font-size: 8pt;
            font-weight: bold;
            text-align: center;
        }

        /* Baris Rincian Biaya Item */
        table.rab tr.rincian td {
            background-color: #ffffff;
            color: #1e293b;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }

        table.rab tr.rincian td.uraian-item {
            padding-left: 14px;
            word-wrap: break-word;
        }

        .bullet {
            color: #64748b;
            margin-right: 3px;
        }

        /* Format Angka & Posisi */
        .num {
            text-align: right;
            white-space: nowrap;
        }

        .center {
            text-align: center;
            white-space: nowrap;
        }

        /* Subtotal Usulan & Total Akhir */
        table.rab tr.subtotal-kegiatan td {
            background-color: #f1f5f9;
            font-weight: bold;
            border-top: 0.8pt solid #94a3b8;
            border-bottom: 1pt solid #64748b;
            padding: 4px 6px;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }

        table.rab tr.total td {
            background-color: #e2e8f0;
            font-weight: bold;
            font-size: 8.5pt;
            border-top: 1.5pt solid #334155;
            border-bottom: 1.5pt solid #334155;
            padding: 6px 8px;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }

        /* Blok Tanda Tangan & Pengesahan Resmi */
        .ttd-container {
            width: 100%;
            margin-top: 24px;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }

        table.ttd {
            width: 100%;
            border-collapse: collapse;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }

        table.ttd tr {
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }

        table.ttd td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            border: none;
            padding: 0 12px;
            font-size: 8.5pt;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }

        .stempel {
            margin: 6px auto;
            display: inline-block;
            border: 1.5pt solid #15803d;
            color: #15803d;
            background-color: #f0fdf4;
            padding: 3px 12px;
            font-weight: bold;
            font-size: 8pt;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            border-radius: 2px;
        }

        .jabatan-pejabat {
            font-weight: bold;
            color: #0f172a;
            margin-top: 2px;
        }

        .nama-pejabat {
            font-weight: bold;
            text-decoration: underline;
            color: #0f172a;
            margin-top: 4px;
        }

        .nip-pejabat {
            font-size: 8pt;
            color: #475569;
            margin-top: 2px;
        }
    </style>
</head>
<body>
    <!-- Running Footer Otomatis -->
    <footer>
        <table class="footer-table">
            <tr>
                <td class="footer-left">
                    SIPUA &bull; Rincian Kertas Kerja Satker (RKAKL) — {{ $kodeUnit ?: 'Unit' }}
                </td>
                <td class="footer-right">
                    <span class="page-number"></span>
                </td>
            </tr>
        </table>
    </footer>

    <!-- Kop Dokumen RKAKL -->
    <div class="header-doc">
        <div class="kementerian-nama">{{ $kementerian }}</div>
        <div class="satker-nama">{{ $namaSatker }}</div>
        <h1 class="judul-rkakl">Rincian Kertas Kerja Satker</h1>
        <p class="subjudul-rkakl">Tahun Anggaran {{ $tahunAnggaran }}</p>
    </div>
    <div class="divider-thick"></div>

    <!-- Metadata Dokumen RKAKL (Header Dokumen) -->
    <table class="meta-header">
        <tr>
            <td class="label">Kementerian/Lembaga</td>
            <td class="separator">:</td>
            <td class="value">{{ $kementerian }}</td>
            <td class="label" style="text-align: right; width: 140px;">Total Alokasi</td>
            <td class="separator">:</td>
            <td class="value" style="font-weight: bold; color: #047857;">
                {{ Format::rupiah($grandTotalAkhir) }}
            </td>
        </tr>
        <tr>
            <td class="label">Satuan Kerja (Satker)</td>
            <td class="separator">:</td>
            <td class="value"><strong>{{ $namaSatker }}</strong></td>
            <td class="label" style="text-align: right; width: 140px;">Tahun Anggaran</td>
            <td class="separator">:</td>
            <td class="value"><strong>{{ $tahunAnggaran }}</strong></td>
        </tr>
        <tr>
            <td class="label">Unit Kerja Pengusul</td>
            <td class="separator">:</td>
            <td class="value" colspan="4">
                <strong>{{ $kodeUnit ? $kodeUnit . ' — ' : '' }}{{ $namaUnit ?: '-' }}</strong>
            </td>
        </tr>
    </table>

    <!-- Tabel Rincian Biaya Belanja (RAB) Terstruktur dan Terkelompok -->
    <table class="rab">
        <thead>
            <tr>
                <th style="width: 75px;">Kode</th>
                <th>Uraian Belanja</th>
                <th class="num" style="width: 50px;">Volume</th>
                <th class="center" style="width: 50px;">Satuan</th>
                <th class="num" style="width: 95px;">Harga Satuan</th>
                <th class="num" style="width: 105px;">Jumlah</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($daftarUsulan as $idx => $itemUsulan)
                {{-- Header Kelompok Usulan: Identifikasi Nama Kegiatan yang Jelas --}}
                <tr class="header-usulan" style="page-break-inside: avoid; page-break-after: avoid; break-inside: avoid; break-after: avoid;">
                    <td colspan="6">
                        <div class="nama-kegiatan">
                            Kegiatan: {{ $itemUsulan->judul_kegiatan ?: ('Usulan Kegiatan ' . ($itemUsulan->nomor ?: ($idx + 1))) }}
                        </div>
                        <div class="meta-kegiatan">
                            <span>Nomor Usulan: <strong>{{ $itemUsulan->nomor ?: '-' }}</strong></span>
                            @if ($itemUsulan->program)
                                <span> &bull; Program: {{ $itemUsulan->program }}</span>
                            @endif
                            @if ($itemUsulan->jenis_output || $itemUsulan->volume_output)
                                <span> &bull; Target: {{ $itemUsulan->jenis_output ?: '-' }} ({{ is_numeric($itemUsulan->volume_output) ? Format::angka($itemUsulan->volume_output) : ($itemUsulan->volume_output ?: '-') }} {{ $itemUsulan->satuan_output ?: '' }})</span>
                            @endif
                            @if ($itemUsulan->prioritas)
                                <span> &bull; Prioritas: {{ is_object($itemUsulan->prioritas) && method_exists($itemUsulan->prioritas, 'label') ? $itemUsulan->prioritas->label() : (string) $itemUsulan->prioritas }}</span>
                            @endif
                        </div>
                    </td>
                </tr>

                @php
                    $rabItemsUsulan = $itemUsulan->rabItems ?? collect();
                    $grupAkunUsulan = $rabItemsUsulan->groupBy('kode_akun');
                    $subtotalUsulan = 0;
                @endphp

                @forelse ($grupAkunUsulan as $kodeAkun => $itemsBelanja)
                    @php
                        $itemsBelanjaCol = $itemsBelanja instanceof \Illuminate\Support\Collection ? $itemsBelanja : collect($itemsBelanja);
                        $namaAkun = $itemsBelanjaCol->first()?->akun?->nama_akun
                            ?? ($kodeAkun ? 'Akun ' . $kodeAkun : 'Kelompok Belanja');

                        $subtotalAkun = (float) $itemsBelanjaCol->sum(function ($it) {
                            if (isset($it->jumlah) && is_numeric($it->jumlah) && (float) $it->jumlah > 0) {
                                return (float) $it->jumlah;
                            }
                            $vol = is_numeric($it->volume ?? null) ? (float) $it->volume : 0;
                            $hrg = is_numeric($it->harga_satuan ?? null) ? (float) $it->harga_satuan : 0;
                            return $vol * $hrg;
                        });
                        $subtotalUsulan += $subtotalAkun;
                    @endphp

                    {{-- Baris Kelompok Belanja (Akun Induk) & Subtotal per Kelompok Belanja --}}
                    <tr class="akun" style="page-break-inside: avoid; page-break-after: avoid; break-inside: avoid; break-after: avoid;">
                        <td class="kode-akun">{{ $kodeAkun ?: '-' }}</td>
                        <td colspan="4" class="nama-akun">{{ $namaAkun }}</td>
                        <td class="num">{{ Format::rupiah($subtotalAkun) }}</td>
                    </tr>

                    {{-- Baris Item Rincian Belanja --}}
                    @foreach ($itemsBelanjaCol as $item)
                        @php
                            $vol = is_numeric($item->volume ?? null) ? (float) $item->volume : 0;
                            $hrg = is_numeric($item->harga_satuan ?? null) ? (float) $item->harga_satuan : 0;
                            $sub = (isset($item->jumlah) && is_numeric($item->jumlah) && (float) $item->jumlah > 0)
                                ? (float) $item->jumlah
                                : ($vol * $hrg);
                        @endphp
                        <tr class="rincian" style="page-break-inside: avoid; break-inside: avoid;">
                            <td class="center" style="color: #94a3b8;">&bull;</td>
                            <td class="uraian-item">
                                <span class="bullet">&ndash;</span> {{ $item->uraian ?: '-' }}
                            </td>
                            <td class="num">{{ is_numeric($item->volume ?? null) ? Format::angka($item->volume) : '-' }}</td>
                            <td class="center">{{ $item->satuan ?: '-' }}</td>
                            <td class="num">{{ Format::rupiah($hrg) }}</td>
                            <td class="num">{{ Format::rupiah($sub) }}</td>
                        </tr>
                    @endforeach

                @empty
                    <tr class="rincian" style="page-break-inside: avoid; break-inside: avoid;">
                        <td colspan="6" class="center" style="padding: 8px; color: #64748b; font-style: italic;">
                            Tidak ada rincian belanja pada usulan ini.
                        </td>
                    </tr>
                @endforelse

                {{-- Baris Subtotal Kegiatan Usulan --}}
                @php
                    $subtotalUsulanFinal = ($subtotalUsulan > 0) ? $subtotalUsulan : (float) ($itemUsulan->total_rab ?? 0);
                @endphp
                <tr class="subtotal-kegiatan" style="page-break-inside: avoid; break-inside: avoid;">
                    <td colspan="5" style="text-align: right;">
                        <strong>Subtotal Kegiatan: {{ $itemUsulan->judul_kegiatan ?: ('Usulan Kegiatan ' . ($itemUsulan->nomor ?: ($idx + 1))) }}</strong>
                    </td>
                    <td class="num">
                        <strong>{{ Format::rupiah($subtotalUsulanFinal) }}</strong>
                    </td>
                </tr>

            @empty
                <tr class="rincian" style="page-break-inside: avoid; break-inside: avoid;">
                    <td colspan="6" class="center" style="padding: 16px; color: #64748b;">
                        Tidak ada usulan anggaran belanja.
                    </td>
                </tr>
            @endforelse

            {{-- Baris Jumlah Total Akhir Seluruh Usulan Secara Akurat --}}
            <tr class="total" style="page-break-inside: avoid; break-inside: avoid;">
                <td colspan="5" style="text-align: right; font-weight: bold; text-transform: uppercase;">
                    JUMLAH TOTAL
                </td>
                <td class="num" style="font-weight: bold;">
                    {{ Format::rupiah($grandTotalAkhir) }}
                </td>
            </tr>
        </tbody>
    </table>

    <!-- Bagian Bawah Dokumen: Blok Usulan Unit Kerja & Blok Pengesahan Resmi -->
    <div class="ttd-container avoid-break" style="page-break-inside: avoid; break-inside: avoid;">
        <table class="ttd" style="page-break-inside: avoid; break-inside: avoid;">
            <tr style="page-break-inside: avoid; break-inside: avoid;">
                <td style="page-break-inside: avoid; break-inside: avoid;">
                    <div>Diusulkan oleh,</div>
                    <div class="jabatan-pejabat">{{ $namaUnit ?: ($unit?->nama_unit ?? 'Unit Kerja Pengusul') }}</div>
                    @if ($pejabatPengusul?->jabatan)
                        <div style="color: #475569; font-size: 8pt; margin-top: 1px;">{{ $pejabatPengusul->jabatan }}</div>
                    @endif
                    <div style="height: 48px;"></div>
                    <div class="nama-pejabat">{{ $pejabatPengusul?->nama_lengkap ?: ($pejabatPengusul?->name ?: 'Pengusul Unit Kerja') }}</div>
                    <div class="nip-pejabat">{{ $pejabatPengusul?->nip ? 'NIP ' . $pejabatPengusul->nip : 'NIP. -' }}</div>
                </td>
                <td style="page-break-inside: avoid; break-inside: avoid;">
                    <div>Disahkan, {{ $tanggalPengesahan }}</div>
                    <div class="jabatan-pejabat">{{ $pejabatPengesah?->jabatan ?: 'Direktur' }}</div>
                    <div style="margin: 6px auto;">
                        <span class="stempel">DISAHKAN DI SIPUA</span>
                    </div>
                    <div class="nama-pejabat">{{ $pejabatPengesah?->nama_lengkap ?: ($pejabatPengesah?->name ?: 'Direktur') }}</div>
                    <div class="nip-pejabat">{{ $pejabatPengesah?->nip ? 'NIP ' . $pejabatPengesah->nip : 'NIP. -' }}</div>
                    @if ($pengesahan?->catatan)
                        <div style="font-size: 7.5pt; color: #64748b; margin-top: 4px; font-style: italic;">
                            Catatan: {{ $pengesahan->catatan }}
                        </div>
                    @endif
                </td>
            </tr>
        </table>
    </div>

    {{-- Jejak Audit Riwayat Verifikasi & Pengesahan Dokumen --}}
    @php
        $logsRiwayat = collect();
        foreach ($daftarUsulan as $u) {
            $uLogs = ($u->logs ?? collect())->filter(function ($l) {
                return ! empty($l?->tahap) || in_array($l?->aksi, ['verifikasi', 'sahkan', 'setujui', 'tolak', 'perlu_perbaikan'], true);
            });
            $logsRiwayat = $logsRiwayat->concat($uLogs);
        }
        $logsRiwayat = $logsRiwayat->sortBy('created_at')->values();
    @endphp
    @if ($logsRiwayat->isNotEmpty())
        <div class="avoid-break" style="margin-top: 20px; page-break-inside: avoid; break-inside: avoid; border-top: 0.5pt dashed #cbd5e1; padding-top: 8px;">
            <div style="font-size: 8pt; font-weight: bold; color: #475569; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.03em;">
                Riwayat Pengesahan &amp; Verifikasi Dokumen
            </div>
            <table style="width: 100%; border-collapse: collapse; font-size: 7.5pt;">
                <thead>
                    <tr style="background-color: #f8fafc; color: #475569; border-bottom: 0.8pt solid #cbd5e1;">
                        <th style="text-align: left; padding: 3px 5px; width: 100px;">Waktu</th>
                        <th style="text-align: left; padding: 3px 5px; width: 85px;">Tahap</th>
                        <th style="text-align: left; padding: 3px 5px; width: 75px;">Aksi</th>
                        <th style="text-align: left; padding: 3px 5px; width: 120px;">Verifikator</th>
                        <th style="text-align: left; padding: 3px 5px;">Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($logsRiwayat as $logItem)
                        <tr style="border-bottom: 0.5pt solid #e2e8f0; page-break-inside: avoid; break-inside: avoid;">
                            <td style="padding: 3px 5px; color: #64748b; white-space: nowrap;">
                                {{ $logItem?->created_at ? Format::tanggal($logItem->created_at, true) : '-' }}
                            </td>
                            <td style="padding: 3px 5px; font-weight: 500; color: #334155;">
                                {{ $logItem?->tahap ? ucwords(str_replace('_', ' ', (string) $logItem->tahap)) : '-' }}
                            </td>
                            <td style="padding: 3px 5px; font-weight: bold; color: #0f172a;">
                                {{ $logItem?->aksi ? ucwords(str_replace('_', ' ', (string) $logItem->aksi)) : '-' }}
                            </td>
                            <td style="padding: 3px 5px; color: #334155;">
                                {{ $logItem?->user?->nama_lengkap ?? $logItem?->user?->name ?? '-' }}
                                @if ($logItem?->user?->nip)
                                    <span style="color: #64748b; font-size: 7pt;">(NIP {{ $logItem?->user?->nip }})</span>
                                @endif
                            </td>
                            <td style="padding: 3px 5px; color: #475569;">
                                {{ $logItem?->catatan ?? '-' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</body>
</html>
