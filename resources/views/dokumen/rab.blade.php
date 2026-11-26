@php
    use App\Support\Format;
    use App\Enums\PrioritasUsulan;
    use App\Enums\StatusUsulan;

    // Inisialisasi variabel dengan fallback aman bila dipanggil tanpa seluruh data
    $usulan = $usulan ?? null;
    $unit = $unit ?? $usulan?->unit ?? null;
    $tahun = $tahun ?? $usulan?->tahun ?? null;
    $pembuat = $pembuat ?? $usulan?->pembuat ?? null;
    $rabItems = $rabItems ?? $usulan?->rabItems ?? collect();
    $perAkun = $perAkun ?? $rabItems->groupBy('kode_akun');

    // Kalkulasi subtotal dan grand total secara aman dan akurat
    $calculatedTotal = (float) $rabItems->sum(function ($item) {
        if (isset($item->jumlah) && is_numeric($item->jumlah) && (float) $item->jumlah > 0) {
            return (float) $item->jumlah;
        }
        $vol = is_numeric($item->volume ?? null) ? (float) $item->volume : 0;
        $hrg = is_numeric($item->harga_satuan ?? null) ? (float) $item->harga_satuan : 0;
        return $vol * $hrg;
    });

    $grandTotal = isset($totalRab) && (float) $totalRab > 0
        ? (float) $totalRab
        : (((float) ($usulan?->total_rab ?? 0) > 0) ? (float) $usulan->total_rab : $calculatedTotal);

    $pengesahan = $pengesahan ?? $usulan?->logs?->where('aksi', 'sahkan')->last() ?? null;
    $dicetak = $dicetak ?? now();

    // Helper teks pembersih & penanganan data kosong
    $val = function (mixed $text, string $default = '-'): string {
        if ($text === null) {
            return $default;
        }
        if ($text instanceof PrioritasUsulan || $text instanceof StatusUsulan) {
            $text = method_exists($text, 'label') ? $text->label() : ($text->value ?? (string) $text);
        } elseif ($text instanceof \BackedEnum) {
            $text = (string) $text->value;
        } elseif ($text instanceof \UnitEnum) {
            $text = (string) $text->name;
        } elseif (is_object($text) && method_exists($text, '__toString')) {
            $text = (string) $text;
        } elseif (! is_scalar($text)) {
            return $default;
        } else {
            $text = (string) $text;
        }

        $trimmed = trim($text);
        return $trimmed !== '' ? $trimmed : $default;
    };

    $nomorUsulan = $val($usulan?->nomor, '-');
    $judulKegiatan = $val($usulan?->judul_kegiatan, 'Rincian Anggaran Biaya (RAB)');
    $namaUnit = $unit?->nama_unit ?? ($unit?->unit_id ?? '-');
    $kodeUnit = $unit?->unit_id ?? '';
    $tahunAnggaran = $tahun?->tahun ?? ($usulan?->tahun?->tahun ?? date('Y'));

    // Status usulan kanonik
    $rawStatus = $usulan?->getRawOriginal('status');
    $enumStatus = $usulan?->status instanceof StatusUsulan ? $usulan->status : StatusUsulan::dariNilai($rawStatus);
    $isDisahkan = ($enumStatus === StatusUsulan::Disahkan)
        || in_array(strtolower(trim((string) $rawStatus)), ['disahkan', 'disetujui', 'sah', 'approved'], true)
        || $pengesahan !== null;

    // Helper terbilang angka Rupiah
    $terbilangHelper = function ($angka) use (&$terbilangHelper) {
        $angka = abs((float) $angka);
        $bilangan = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
        if ($angka < 12) {
            return $bilangan[(int) $angka];
        } elseif ($angka < 20) {
            return $terbilangHelper($angka - 10) . ' Belas';
        } elseif ($angka < 100) {
            return $terbilangHelper((int) ($angka / 10)) . ' Puluh ' . $terbilangHelper(fmod($angka, 10));
        } elseif ($angka < 200) {
            return 'Seratus ' . $terbilangHelper($angka - 100);
        } elseif ($angka < 1000) {
            return $terbilangHelper((int) ($angka / 100)) . ' Ratus ' . $terbilangHelper(fmod($angka, 100));
        } elseif ($angka < 2000) {
            return 'Seribu ' . $terbilangHelper($angka - 1000);
        } elseif ($angka < 1000000) {
            return $terbilangHelper((int) ($angka / 1000)) . ' Ribu ' . $terbilangHelper(fmod($angka, 1000));
        } elseif ($angka < 1000000000) {
            return $terbilangHelper((int) ($angka / 1000000)) . ' Juta ' . $terbilangHelper(fmod($angka, 1000000));
        } elseif ($angka < 1000000000000) {
            return $terbilangHelper((int) ($angka / 1000000000)) . ' Miliar ' . $terbilangHelper(fmod($angka, 1000000000));
        }
        return '';
    };

    $terbilangTeks = $grandTotal > 0 ? trim($terbilangHelper($grandTotal)) . ' Rupiah' : 'Nol Rupiah';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RAB {{ $nomorUsulan }} — {{ $judulKegiatan }}</title>
    <style>
        /* === STANDAR HALAMAN CETAK A4 PORTRAIT === */
        @page {
            size: a4 portrait;
            margin: 20mm 15mm 20mm 15mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: DejaVu Sans, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
            font-size: 9.5pt;
            line-height: 1.45;
            color: #0f172a;
            margin: 0;
            padding: 0;
            background-color: #ffffff;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* === RUNNING FOOTER OTOMATIS (DomPDF & Print) === */
        footer {
            position: fixed;
            bottom: -14mm;
            left: 0;
            right: 0;
            height: 10mm;
            border-top: 0.5pt solid #cbd5e1;
            padding-top: 4px;
        }

        .footer-table {
            width: 100%;
            border-collapse: collapse;
        }

        .footer-table td {
            border: none;
            padding: 0;
            vertical-align: middle;
            font-size: 8pt;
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

        /* === LAYOUT SCREEN (TAMPILAN WEB BROWSER) === */
        @media screen {
            body {
                background-color: #f1f5f9;
                padding: 24px 16px 40px 16px;
            }

            .toolbar-container {
                max-width: 210mm;
                margin: 0 auto 16px auto;
                display: flex;
                flex-wrap: wrap;
                justify-content: space-between;
                align-items: center;
                gap: 12px;
                background: #ffffff;
                padding: 12px 18px;
                border-radius: 8px;
                border: 1px solid #e2e8f0;
                box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
            }

            .toolbar-title {
                font-size: 13px;
                font-weight: 600;
                color: #334155;
            }

            .toolbar-actions {
                display: flex;
                align-items: center;
                gap: 8px;
            }

            .btn {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                padding: 7px 14px;
                font-size: 12px;
                font-weight: 500;
                border-radius: 6px;
                text-decoration: none;
                cursor: pointer;
                border: 1px solid transparent;
                transition: background-color 0.15s ease-in-out, border-color 0.15s ease-in-out;
            }

            .btn-primary {
                background-color: #2563eb;
                color: #ffffff;
                border-color: #1d4ed8;
            }
            .btn-primary:hover {
                background-color: #1d4ed8;
            }

            .btn-secondary {
                background-color: #ffffff;
                color: #334155;
                border-color: #cbd5e1;
            }
            .btn-secondary:hover {
                background-color: #f8fafc;
                border-color: #94a3b8;
            }

            .print-container {
                max-width: 210mm;
                margin: 0 auto;
                background-color: #ffffff;
                padding: 20mm 18mm;
                box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1);
                border: 1px solid #e2e8f0;
                border-radius: 4px;
            }
        }

        /* === ATURAN CETAK (@media print) === */
        @media print {
            .no-print {
                display: none !important;
            }

            body {
                background-color: #ffffff !important;
                padding: 0 !important;
                font-size: 9.5pt;
            }

            .print-container {
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
                border: none !important;
            }

            thead {
                display: table-header-group !important;
            }

            /* Mencegah pemotongan canggung antar baris dan area pengesahan */
            tr,
            table.tabel-rab tr,
            .ttd-container,
            .pengesahan,
            .avoid-break {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }

            .page-break-before {
                page-break-before: always !important;
                break-before: page !important;
            }
        }

        /* DomPDF compatibility untuk display thead dan page-break */
        thead {
            display: table-header-group;
        }

        tr,
        table.tabel-rab tr,
        .ttd-container,
        .pengesahan,
        .avoid-break {
            page-break-inside: avoid;
            break-inside: avoid;
        }

        /* === KOP & HEADER DOKUMEN === */
        .header-doc {
            text-align: center;
            margin-bottom: 12px;
        }

        .header-doc .institution {
            font-size: 10pt;
            font-weight: 600;
            color: #475569;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 3px;
        }

        .header-doc h1 {
            font-size: 13.5pt;
            font-weight: bold;
            margin: 0 0 3px 0;
            letter-spacing: 0.03em;
            color: #0f172a;
            text-transform: uppercase;
        }

        .header-doc .sub {
            font-size: 10.5pt;
            font-weight: 600;
            margin: 0;
            color: #334155;
        }

        .divider {
            border-bottom: 1.8pt solid #0f172a;
            margin: 8px 0 16px 0;
        }

        /* === TABEL METADATA USULAN === */
        table.meta-info {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
            font-size: 9pt;
            page-break-inside: avoid;
        }

        table.meta-info td {
            padding: 3px 4px;
            vertical-align: top;
            border: none;
        }

        table.meta-info td.label {
            width: 175px;
            color: #475569;
            font-weight: 500;
            white-space: nowrap;
        }

        table.meta-info td.sep {
            width: 12px;
            text-align: center;
            color: #64748b;
        }

        table.meta-info td.value {
            color: #0f172a;
        }

        /* === TABEL RINCIAN ITEM BELANJA (RAB) === */
        table.tabel-rab {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
            margin-bottom: 14px;
            font-size: 9pt;
            page-break-inside: auto;
        }

        table.tabel-rab thead {
            display: table-header-group;
        }

        table.tabel-rab th,
        table.tabel-rab td {
            border: 0.8pt solid #94a3b8;
            padding: 5px 6px;
            vertical-align: middle;
        }

        table.tabel-rab th {
            background-color: #f1f5f9;
            color: #1e293b;
            font-size: 8.5pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.02em;
            text-align: center;
        }

        /* Baris Pengelompokan Akun Belanja (Tingkat 1) */
        table.tabel-rab tr.row-akun {
            background-color: #f8fafc;
            font-weight: bold;
            page-break-inside: avoid;
        }

        table.tabel-rab tr.row-akun td {
            border-top: 1pt solid #64748b;
            border-bottom: 1pt solid #64748b;
            padding: 6px;
            color: #0f172a;
        }

        /* Baris Rincian Item Belanja (Tingkat 2) */
        table.tabel-rab tr.row-item {
            page-break-inside: avoid;
        }

        table.tabel-rab tr.row-item td {
            background-color: #ffffff;
            color: #1e293b;
        }

        table.tabel-rab td.uraian-col {
            word-wrap: break-word;
            overflow-wrap: break-word;
            word-break: break-word;
            line-height: 1.4;
        }

        /* Perataan Kolom */
        .center {
            text-align: center;
        }

        .num {
            text-align: right;
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }

        .font-mono {
            font-family: DejaVu Sans, monospace;
        }

        .font-bold {
            font-weight: bold;
        }

        /* Baris Subtotal per Akun */
        table.tabel-rab tr.row-subtotal-akun {
            background-color: #f8fafc;
            font-weight: 600;
            page-break-inside: avoid;
        }

        table.tabel-rab tr.row-subtotal-akun td {
            border-top: 0.8pt solid #cbd5e1;
            border-bottom: 1pt solid #94a3b8;
            color: #334155;
            font-size: 8.5pt;
        }

        /* Baris Grand Total */
        table.tabel-rab tr.row-grand-total {
            background-color: #e2e8f0;
            font-weight: bold;
            font-size: 9.5pt;
            page-break-inside: avoid;
        }

        table.tabel-rab tr.row-grand-total td {
            border-top: 1.5pt solid #475569;
            border-bottom: 1.5pt solid #475569;
            padding: 7px 6px;
            color: #0f172a;
        }

        /* Terbilang Box */
        .terbilang-box {
            margin-top: 6px;
            margin-bottom: 16px;
            padding: 8px 12px;
            background-color: #f8fafc;
            border: 1px dashed #cbd5e1;
            border-radius: 4px;
            font-size: 8.5pt;
            color: #334155;
            page-break-inside: avoid;
        }

        .terbilang-box strong {
            color: #0f172a;
        }

        /* Empty State */
        .empty-state-row td {
            background-color: #ffffff;
            padding: 24px 16px;
            text-align: center;
        }

        .empty-state-box {
            display: block;
            text-align: center;
            color: #64748b;
        }

        .empty-state-icon {
            display: inline-block;
            margin-bottom: 6px;
            color: #94a3b8;
        }

        .empty-state-title {
            font-size: 10pt;
            font-weight: 600;
            color: #475569;
            margin-bottom: 3px;
        }

        .empty-state-desc {
            font-size: 8.5pt;
            color: #64748b;
        }

        /* === LEMBAR PENGESAHAN / TANDA TANGAN === */
        .ttd-container {
            width: 100%;
            margin-top: 24px;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        table.ttd-table {
            width: 100%;
            border-collapse: collapse;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        table.ttd-table td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            border: none;
            padding: 0 12px;
            font-size: 9pt;
        }

        .stempel-box {
            margin: 8px auto;
            display: inline-block;
            border: 1.5px solid #15803d;
            color: #15803d;
            padding: 3px 12px;
            font-weight: bold;
            font-size: 8.5pt;
            letter-spacing: 0.05em;
            text-transform: uppercase;
        }

        .stempel-box.draft {
            border-color: #64748b;
            color: #64748b;
        }

        .pejabat-nama {
            font-weight: bold;
            text-decoration: underline;
            color: #0f172a;
        }

        .pejabat-nip {
            font-size: 8.5pt;
            color: #475569;
            margin-top: 2px;
        }

        .pejabat-jabatan {
            font-size: 8.5pt;
            color: #334155;
            margin-top: 1px;
        }
    </style>
</head>
<body>

    {{-- TOOLBAR NAVIGASI WEB (HANYA DITAMPILKAN DI BROWSER) --}}
    <div class="toolbar-container no-print">
        <div class="toolbar-title">
            Pratinjau Rincian Anggaran Biaya (RAB) &bull; <strong>{{ $nomorUsulan }}</strong>
        </div>
        <div class="toolbar-actions">
            @if ($usulan && $usulan->exists && Route::has('usulan.show'))
                <a href="{{ route('usulan.show', $usulan) }}" class="btn btn-secondary">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="19" y1="12" x2="5" y2="12"></line>
                        <polyline points="12 19 5 12 12 5"></polyline>
                    </svg>
                    Kembali
                </a>
            @endif
            <a href="{{ request()->fullUrlWithQuery(['pdf' => 1]) }}" class="btn btn-secondary" target="_blank">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                Unduh PDF
            </a>
            <button type="button" onclick="window.print()" class="btn btn-primary">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="6 9 6 2 18 2 18 9"></polyline>
                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                    <rect x="6" y="14" width="12" height="8"></rect>
                </svg>
                Cetak Dokumen
            </button>
        </div>
    </div>

    {{-- CONTAINER UTAMA CETAK --}}
    <div class="print-container">

        {{-- RUNNING FOOTER DOKUMEN RESMI --}}
        <footer>
            <table class="footer-table">
                <tr>
                    <td class="footer-left">
                        SIPUA &bull; Rincian Anggaran Biaya (RAB) — {{ $nomorUsulan }}
                    </td>
                    <td class="footer-right">
                        <span class="page-number"></span>
                    </td>
                </tr>
            </table>
        </footer>

        {{-- KOP / HEADER RESMI --}}
        <div class="header-doc">
            <div class="institution">Sistem Informasi Pengajuan Usulan Anggaran (SIPUA)</div>
            <h1>RINCIAN ANGGARAN BIAYA (RAB)</h1>
            <div class="sub">TAHUN ANGGARAN {{ $tahunAnggaran }}</div>
        </div>
        <div class="divider"></div>

        {{-- METADATA / GAMBARAN UMUM USULAN --}}
        <table class="meta-info">
            <tr>
                <td class="label">Nomor Usulan</td>
                <td class="sep">:</td>
                <td class="value"><strong>{{ $nomorUsulan }}</strong></td>
            </tr>
            <tr>
                <td class="label">Unit Kerja Pengusul</td>
                <td class="sep">:</td>
                <td class="value">
                    @if ($kodeUnit)
                        <strong>{{ $kodeUnit }}</strong> —
                    @endif
                    {{ $namaUnit }}
                </td>
            </tr>
            <tr>
                <td class="label">Nama / Judul Kegiatan</td>
                <td class="sep">:</td>
                <td class="value"><strong>{{ $judulKegiatan }}</strong></td>
            </tr>
            <tr>
                <td class="label">Program</td>
                <td class="sep">:</td>
                <td class="value">{{ $val($usulan?->program, '-') }}</td>
            </tr>
            <tr>
                <td class="label">Hasil (Outcome)</td>
                <td class="sep">:</td>
                <td class="value">{{ $val($usulan?->hasil, '-') }}</td>
            </tr>
            <tr>
                <td class="label">Target Output / Keluaran</td>
                <td class="sep">:</td>
                <td class="value">
                    @php
                        $jenisOutput = $val($usulan?->jenis_output, '');
                        $volumeOutput = $usulan?->volume_output ? Format::angka($usulan->volume_output) : '';
                        $satuanOutput = $val($usulan?->satuan_output, '');
                    @endphp
                    @if ($jenisOutput || $volumeOutput)
                        {{ $jenisOutput }}
                        @if ($volumeOutput || $satuanOutput)
                            ({{ $volumeOutput }} {{ $satuanOutput }})
                        @endif
                    @else
                        -
                    @endif
                </td>
            </tr>
            <tr>
                <td class="label">Waktu Pelaksanaan</td>
                <td class="sep">:</td>
                <td class="value">
                    @if ($usulan?->waktu_mulai && $usulan?->waktu_selesai)
                        {{ Format::tanggal($usulan->waktu_mulai) }} s.d. {{ Format::tanggal($usulan->waktu_selesai) }}
                    @elseif ($usulan?->waktu_mulai)
                        Mulai: {{ Format::tanggal($usulan->waktu_mulai) }}
                    @else
                        -
                    @endif
                </td>
            </tr>
            <tr>
                <td class="label">Total Usulan Anggaran</td>
                <td class="sep">:</td>
                <td class="value"><strong style="color: #0f172a;">{{ Format::rupiah($grandTotal) }}</strong></td>
            </tr>
        </table>

        {{-- TABEL RINCIAN ITEM BELANJA (RAB) --}}
        <table class="tabel-rab">
            <thead>
                <tr>
                    <th style="width: 32px;" class="center">No</th>
                    <th style="width: 90px;" class="center">Kode Akun</th>
                    <th>Uraian Belanja</th>
                    <th style="width: 60px;" class="center">Volume</th>
                    <th style="width: 60px;" class="center">Satuan</th>
                    <th style="width: 110px;" class="num">Harga Satuan</th>
                    <th style="width: 120px;" class="num">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                @php $nomorUrut = 1; @endphp
                @forelse ($perAkun as $kode => $items)
                    @php
                        $namaAkun = $items->first()?->akun?->nama_akun ?? ($kode ? 'Akun Belanja ' . $kode : 'Belanja Tanpa Akun');
                        $subtotalAkun = (float) $items->sum(function ($i) {
                            if (isset($i->jumlah) && is_numeric($i->jumlah) && (float) $i->jumlah > 0) {
                                return (float) $i->jumlah;
                            }
                            $v = is_numeric($i->volume ?? null) ? (float) $i->volume : 0;
                            $h = is_numeric($i->harga_satuan ?? null) ? (float) $i->harga_satuan : 0;
                            return $v * $h;
                        });
                    @endphp

                    {{-- Baris Induk Akun Belanja (Tingkat 1) --}}
                    <tr class="row-akun">
                        <td class="center font-bold" style="color: #64748b;">&bull;</td>
                        <td class="center font-mono font-bold">{{ $kode ?: '-' }}</td>
                        <td colspan="4" class="font-bold">
                            {{ $namaAkun }}
                            <span style="font-weight: normal; font-size: 8pt; color: #64748b; margin-left: 6px;">({{ $items->count() }} item)</span>
                        </td>
                        <td class="num font-bold">{{ Format::rupiah($subtotalAkun) }}</td>
                    </tr>

                    {{-- Baris Rincian Item Belanja (Tingkat 2) --}}
                    @foreach ($items as $item)
                        @php
                            $vol = is_numeric($item->volume ?? null) ? (float) $item->volume : 0;
                            $hrg = is_numeric($item->harga_satuan ?? null) ? (float) $item->harga_satuan : 0;
                            $subtotalItem = (isset($item->jumlah) && is_numeric($item->jumlah) && (float) $item->jumlah > 0)
                                ? (float) $item->jumlah
                                : ($vol * $hrg);
                        @endphp
                        <tr class="row-item">
                            <td class="center" style="color: #64748b;">{{ $nomorUrut++ }}</td>
                            <td class="center font-mono" style="font-size: 8.5pt;">{{ $item->kode_akun ?: '-' }}</td>
                            <td class="uraian-col">{{ $item->uraian ?: '-' }}</td>
                            <td class="num">{{ Format::angka($vol) }}</td>
                            <td class="center">{{ $item->satuan ?: '-' }}</td>
                            <td class="num">{{ Format::rupiah($hrg) }}</td>
                            <td class="num font-bold">{{ Format::rupiah($subtotalItem) }}</td>
                        </tr>
                    @endforeach

                    {{-- Baris Subtotal per Akun Belanja --}}
                    @if ($items->count() > 1)
                        <tr class="row-subtotal-akun">
                            <td colspan="6" style="text-align: right; padding-right: 12px;">
                                Subtotal Akun {{ $kode ?: '-' }}
                            </td>
                            <td class="num font-bold">{{ Format::rupiah($subtotalAkun) }}</td>
                        </tr>
                    @endif
                @empty
                    {{-- Empty State jika belum ada item belanja --}}
                    <tr class="empty-state-row">
                        <td colspan="7" class="center">
                            <div class="empty-state-box">
                                <div class="empty-state-title">Belum Ada Item Belanja</div>
                                <div class="empty-state-desc">Rincian Anggaran Biaya (RAB) untuk usulan ini belum diinputkan atau belum tersedia.</div>
                            </div>
                        </td>
                    </tr>
                @endforelse

                {{-- Baris Grand Total --}}
                <tr class="row-grand-total">
                    <td colspan="6" style="text-align: right; padding-right: 12px; font-weight: bold; letter-spacing: 0.02em;">
                        GRAND TOTAL ANGGARAN
                    </td>
                    <td class="num font-bold" style="font-size: 10pt;">
                        {{ Format::rupiah($grandTotal) }}
                    </td>
                </tr>
            </tbody>
        </table>

        {{-- Keterangan Terbilang --}}
        <div class="terbilang-box avoid-break">
            <strong>Terbilang:</strong> <em>{{ $terbilangTeks }}</em>
        </div>

        {{-- LEMBAR PENGESAHAN / TANDA TANGAN --}}
        <div class="ttd-container avoid-break">
            <table class="ttd-table">
                <tr>
                    <td>
                        Diusulkan oleh,<br>
                        <strong>{{ $namaUnit }}</strong>
                        <br><br><br><br>
                        <div class="pejabat-nama">{{ $pembuat?->nama_lengkap ?: ($pembuat?->name ?: 'Penanggung Jawab Usulan') }}</div>
                        <div class="pejabat-nip">
                            @if ($pembuat?->nip)
                                NIP {{ $pembuat->nip }}
                            @else
                                NIP. —
                            @endif
                        </div>
                        @if ($pembuat?->jabatan)
                            <div class="pejabat-jabatan">{{ $pembuat->jabatan }}</div>
                        @endif
                    </td>
                    <td>
                        Mengetahui / Menyetujui,<br>
                        <strong>{{ $isDisahkan ? 'Direktur' : 'Verifikator Perencanaan' }}</strong>
                        <br>
                        @if ($isDisahkan)
                            <div style="height: 10px;"></div>
                            <span class="stempel-box">DISAHKAN DI SIPUA</span>
                            <div style="height: 10px;"></div>
                        @else
                            <div style="height: 10px;"></div>
                            <span class="stempel-box draft">DOKUMEN USULAN</span>
                            <div style="height: 10px;"></div>
                        @endif
                        <div class="pejabat-nama">
                            {{ $pengesahan?->user?->nama_lengkap ?: ($pengesahan?->user?->name ?: ($isDisahkan ? 'Direktur' : 'Tim Perencanaan')) }}
                        </div>
                        <div class="pejabat-nip">
                            @if ($pengesahan?->user?->nip)
                                NIP {{ $pengesahan->user->nip }}
                            @else
                                NIP. —
                            @endif
                        </div>
                    </td>
                </tr>
            </table>
        </div>

    </div>

</body>
</html>
