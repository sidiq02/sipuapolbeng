@php
    use App\Support\Format;
    use App\Enums\PrioritasUsulan;
    use App\Enums\StatusUsulan;

    // Inisialisasi variabel dengan fallback aman bila dipanggil tanpa seluruh data
    $usulan = $usulan ?? null;
    $unit = $unit ?? $usulan?->unit ?? null;
    $tahun = $tahun ?? $usulan?->tahun ?? null;
    $pembuat = $pembuat ?? $usulan?->pembuat ?? null;
    $ikus = $ikus ?? $usulan?->ikus ?? collect();
    $rabItems = $rabItems ?? $usulan?->rabItems ?? collect();
    $perAkun = $perAkun ?? $rabItems->groupBy('kode_akun');
    $calculatedTotal = (float) $rabItems->sum(fn ($i) => (float) ($i->jumlah ?? ((float) ($i->volume ?? 0) * (float) ($i->harga_satuan ?? 0))));
    $totalRab = $totalRab ?? (((float) ($usulan?->total_rab ?? 0) > 0) ? (float) $usulan->total_rab : $calculatedTotal);
    $pengesahan = $pengesahan ?? $usulan?->logs?->where('aksi', 'sahkan')->last() ?? null;
    $dicetak = $dicetak ?? now();

    // Helper teks pembersih & penanganan data kosong
    $val = function (mixed $text, string $default = '-'): string {
        if ($text === null) {
            return $default;
        }
        if ($text instanceof PrioritasUsulan) {
            $text = method_exists($text, 'label') ? $text->label() : ($text->value ?? (string) $text);
        } elseif ($text instanceof StatusUsulan) {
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
    $judulKegiatan = $val($usulan?->judul_kegiatan, 'Usulan Kegiatan');
    $namaUnit = $unit?->nama_unit ?? ($unit?->unit_id ?? '-');
    $kodeUnit = $unit?->unit_id ?? '';
    $tahunAnggaran = $tahun?->tahun ?? ($usulan?->tahun?->tahun ?? date('Y'));

    // Status usulan kanonik
    $rawStatus = $usulan?->getRawOriginal('status');
    $enumStatus = $usulan?->status instanceof StatusUsulan ? $usulan->status : StatusUsulan::dariNilai($rawStatus);
    $isDisahkan = ($enumStatus === StatusUsulan::Disahkan)
        || in_array(strtolower(trim((string) $rawStatus)), ['disahkan', 'disetujui', 'sah', 'approved'], true)
        || $pengesahan !== null;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TOR {{ $nomorUsulan }} — {{ $judulKegiatan }}</title>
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

            /* Mencegah pemotongan canggung antar bagian / baris */
            tr,
            .section-block,
            .avoid-break {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }

            .page-break-before {
                page-break-before: always !important;
                break-before: page !important;
            }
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

        /* === SEKSI KAK / TOR === */
        .section-block {
            margin-bottom: 14px;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .section-title {
            font-size: 10pt;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 5px 0;
            padding-bottom: 2px;
            border-bottom: 0.8pt solid #cbd5e1;
            text-transform: uppercase;
            letter-spacing: 0.02em;
        }

        .section-content {
            font-size: 9pt;
            line-height: 1.5;
            color: #1e293b;
            text-align: justify;
            white-space: pre-line;
            word-wrap: break-word;
            overflow-wrap: break-word;
            word-break: break-word;
            margin-top: 4px;
        }

        .empty-indicator {
            color: #94a3b8;
            font-style: italic;
        }

        /* List & Badge IKU */
        .iku-list {
            margin: 4px 0 0 0;
            padding-left: 18px;
        }

        .iku-item {
            margin-bottom: 4px;
            font-size: 9pt;
        }

        .iku-code {
            font-family: DejaVu Sans, monospace;
            font-weight: bold;
            color: #0f172a;
        }

        .iku-badge {
            display: inline-block;
            font-size: 7.5pt;
            padding: 1px 5px;
            background-color: #f1f5f9;
            border: 0.5pt solid #cbd5e1;
            border-radius: 3px;
            margin-left: 4px;
            color: #475569;
        }

        /* === TABEL RINGKASAN ANGGARAN === */
        table.tabel-biaya {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
            font-size: 8.5pt;
            page-break-inside: auto;
        }

        table.tabel-biaya thead {
            display: table-header-group;
        }

        table.tabel-biaya th,
        table.tabel-biaya td {
            border: 0.8pt solid #94a3b8;
            padding: 5px 6px;
            vertical-align: middle;
        }

        table.tabel-biaya th {
            background-color: #f1f5f9;
            color: #1e293b;
            font-weight: bold;
            text-align: center;
            text-transform: uppercase;
            font-size: 8pt;
            letter-spacing: 0.02em;
        }

        table.tabel-biaya tr {
            page-break-inside: avoid;
        }

        table.tabel-biaya td.center {
            text-align: center;
        }

        table.tabel-biaya td.num {
            text-align: right;
            white-space: nowrap;
        }

        table.tabel-biaya tr.total-row td {
            background-color: #e2e8f0;
            font-weight: bold;
            font-size: 9pt;
            border-top: 1.2pt solid #475569;
            border-bottom: 1.2pt solid #475569;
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
            Pratinjau Dokumen TOR &bull; <strong>{{ $nomorUsulan }}</strong>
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
                        SIPUA &bull; Kerangka Acuan Kerja (TOR) — {{ $nomorUsulan }}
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
            <h1>KERANGKA ACUAN KERJA (KAK)</h1>
            <div class="sub">TERM OF REFERENCE (TOR) TAHUN ANGGARAN {{ $tahunAnggaran }}</div>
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
                <td class="label">Estimasi Kebutuhan Biaya</td>
                <td class="sep">:</td>
                <td class="value">
                    <strong>{{ Format::rupiah($totalRab) }}</strong>
                </td>
            </tr>
            <tr>
                <td class="label">Tingkat Prioritas</td>
                <td class="sep">:</td>
                <td class="value">
                    @if ($usulan?->prioritas)
                        {{ $usulan->prioritas instanceof PrioritasUsulan ? $usulan->prioritas->label() : $usulan->prioritas }}
                    @else
                        -
                    @endif
                </td>
            </tr>
            <tr>
                <td class="label">Keterkaitan IKU</td>
                <td class="sep">:</td>
                <td class="value">
                    @if ($ikus && $ikus->isNotEmpty())
                        {{ $ikus->map(fn ($i) => $i->kode_iku . ' - ' . $i->nama_iku)->implode('; ') }}
                    @else
                        -
                    @endif
                </td>
            </tr>
        </table>

        {{-- RINCIAN KAK (ISI POKOK KERANGKA ACUAN KERJA) --}}

        {{-- A. DASAR HUKUM --}}
        <div class="section-block">
            <div class="section-title">A. Dasar Hukum</div>
            <div class="section-content">
                @if (filled(trim((string) $usulan?->dasar_hukum)))
                    {{ trim((string) $usulan->dasar_hukum) }}
                @else
                    <span class="empty-indicator">-</span>
                @endif
            </div>
        </div>

        {{-- B. LATAR BELAKANG --}}
        <div class="section-block">
            <div class="section-title">B. Latar Belakang</div>
            <div class="section-content">
                @if (filled(trim((string) $usulan?->latar_belakang)))
                    {{ trim((string) $usulan->latar_belakang) }}
                @else
                    <span class="empty-indicator">-</span>
                @endif
            </div>
        </div>

        {{-- C. MAKSUD DAN TUJUAN --}}
        <div class="section-block">
            <div class="section-title">C. Maksud dan Tujuan</div>
            <div class="section-content">
                @if (filled(trim((string) $usulan?->tujuan)))
                    {{ trim((string) $usulan->tujuan) }}
                @else
                    <span class="empty-indicator">-</span>
                @endif
            </div>
        </div>

        {{-- D. PENERIMA MANFAAT --}}
        <div class="section-block">
            <div class="section-title">D. Penerima Manfaat</div>
            <div class="section-content">
                @if (filled(trim((string) $usulan?->penerima_manfaat)))
                    {{ trim((string) $usulan->penerima_manfaat) }}
                @else
                    <span class="empty-indicator">-</span>
                @endif
            </div>
        </div>

        {{-- E. METODE DAN TAHAPAN PELAKSANAAN --}}
        <div class="section-block">
            <div class="section-title">E. Metode dan Tahapan Pelaksanaan</div>
            <div class="section-content">
                @if (filled(trim((string) $usulan?->metode_pelaksanaan)))
                    {{ trim((string) $usulan->metode_pelaksanaan) }}
                @else
                    <span class="empty-indicator">-</span>
                @endif
            </div>
        </div>

        {{-- F. WAKTU DAN JADWAL PELAKSANAAN --}}
        <div class="section-block">
            <div class="section-title">F. Waktu dan Jadwal Pelaksanaan</div>
            <div class="section-content">
                @if ($usulan?->waktu_mulai && $usulan?->waktu_selesai)
                    Kegiatan ini direncanakan terlaksana pada periode:
                    <strong>{{ Format::tanggal($usulan->waktu_mulai) }}</strong> s.d. <strong>{{ Format::tanggal($usulan->waktu_selesai) }}</strong>.
                @elseif ($usulan?->waktu_mulai)
                    Kegiatan direncanakan mulai: <strong>{{ Format::tanggal($usulan->waktu_mulai) }}</strong>.
                @else
                    <span class="empty-indicator">-</span>
                @endif
            </div>
        </div>

        {{-- G. URAIAN KEBUTUHAN DAN ESTIMASI BIAYA --}}
        <div class="section-block">
            <div class="section-title">G. Uraian Kebutuhan dan Gambaran Alokasi Anggaran</div>
            <div class="section-content">
                @if (filled(trim((string) $usulan?->uraian_kebutuhan)))
                    {{ trim((string) $usulan->uraian_kebutuhan) }}
                @else
                    <span class="empty-indicator">-</span>
                @endif
            </div>

            {{-- Ringkasan Alokasi Anggaran Belanja --}}
            <table class="tabel-biaya">
                <thead>
                    <tr>
                        <th style="width: 35px;">No</th>
                        <th style="width: 100px;">Kode Akun</th>
                        <th>Akun Belanja / Kelompok Pengeluaran</th>
                        <th style="width: 130px;" class="num">Alokasi Anggaran (Rp)</th>
                    </tr>
                </thead>
                <tbody>
                    @php $no = 1; @endphp
                    @forelse ($perAkun as $kode => $items)
                        @php
                            $subtotal = (float) $items->sum(fn ($i) => (float) ($i->jumlah ?? ((float) ($i->volume ?? 0) * (float) ($i->harga_satuan ?? 0))));
                            $namaAkun = $items->first()?->akun?->nama_akun ?? ('Akun Belanja ' . $kode);
                        @endphp
                        <tr>
                            <td class="center">{{ $no++ }}</td>
                            <td class="center" style="font-family: DejaVu Sans, monospace; font-weight: bold;">{{ $kode ?: '-' }}</td>
                            <td>{{ $namaAkun }}</td>
                            <td class="num">{{ number_format($subtotal, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="center" style="padding: 12px; color: #64748b;">
                                <span class="empty-indicator">Belum ada rincian belanja anggaran.</span>
                            </td>
                        </tr>
                    @endforelse
                    <tr class="total-row">
                        <td colspan="3" style="text-align: right; padding-right: 10px;">TOTAL KEBUTUHAN ANGGARAN</td>
                        <td class="num">{{ number_format((float) $totalRab, 0, ',', '.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        {{-- BLOK TANDA TANGAN / PENGESAHAN DOKUMEN --}}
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
                                -
                            @endif
                        </div>
                        @if ($pembuat?->jabatan)
                            <div class="pejabat-jabatan">{{ $pembuat->jabatan }}</div>
                        @endif
                    </td>
                    <td>
                        @if ($isDisahkan)
                            Disahkan pada {{ $pengesahan?->created_at ? Format::tanggal($pengesahan->created_at) : ($usulan?->verified_at ? Format::tanggal($usulan->verified_at) : Format::tanggal(now())) }}<br>
                            <strong>Direktur</strong>
                            <br>
                            <div style="height: 10px;"></div>
                            <span class="stempel-box">DISAHKAN DI SIPUA</span>
                            <br>
                            <div style="height: 10px;"></div>
                            <div class="pejabat-nama">{{ $pengesahan?->user?->nama_lengkap ?: ($pengesahan?->user?->name ?: 'Direktur') }}</div>
                            <div class="pejabat-nip">
                                @if ($pengesahan?->user?->nip)
                                    NIP {{ $pengesahan->user->nip }}
                                @else
                                    -
                                @endif
                            </div>
                            <div class="pejabat-jabatan">Direktur</div>
                        @else
                            Mengetahui,<br>
                            <strong>Pimpinan / Verifikator</strong>
                            <br>
                            <div style="height: 10px;"></div>
                            <span class="stempel-box draft">{{ strtoupper($enumStatus?->label() ?? ($usulan?->status ?: 'DRAFT')) }}</span>
                            <br>
                            <div style="height: 10px;"></div>
                            <div class="pejabat-nama">Direktur / Tim Verifikasi</div>
                            <div class="pejabat-nip">-</div>
                            <div class="pejabat-jabatan">Pejabat Yang Berwenang</div>
                        @endif
                    </td>
                </tr>
            </table>
        </div>

    </div>

</body>
</html>
