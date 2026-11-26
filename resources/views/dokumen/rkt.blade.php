@php
use App\Support\Format;

$cleanText = function (mixed $text): string {
    if ($text === null) {
        return '';
    }
    if ($text instanceof \App\Enums\PrioritasUsulan) {
        $text = method_exists($text, 'label') ? $text->label() : ($text->value ?? (string) $text);
    } elseif ($text instanceof \BackedEnum) {
        $text = (string) $text->value;
    } elseif ($text instanceof \UnitEnum) {
        $text = (string) $text->name;
    } elseif (is_object($text) && method_exists($text, '__toString')) {
        $text = (string) $text;
    } elseif (! is_scalar($text)) {
        return '';
    } else {
        $text = (string) $text;
    }

    if ($text === '') {
        return '';
    }

    // Hapus tag HTML jika ada
    $text = strip_tags($text);
    // Bersihkan karakter non-breaking space dan entitas spasi
    $text = str_replace(["\xc2\xa0", "\u{00a0}", '&nbsp;'], ' ', $text);
    // Hapus karakter kontrol non-printable yang dapat merusak rendering PDF
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
    // Normalisasi spasi dan tab berlebih
    $text = preg_replace('/[ \t]+/u', ' ', $text);

    return trim($text);
};
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>RKT {{ $unit->unit_id ?? 'Unit' }} {{ $tahun->tahun ?? '' }}</title>
    <style>
        /* Standar halaman cetak PDF RKT Resmi (Landscape A4) */
        @page {
            size: a4 landscape;
            margin: 15mm 12mm 15mm 12mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 8.5pt;
            line-height: 1.35;
            color: #0f172a;
            margin: 0;
            padding: 0;
        }

        /* Running footer untuk cetak PDF resmi */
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

        /* Kop & Judul Dokumen Cetak Resmi */
        .header-doc {
            text-align: center;
            margin-bottom: 8px;
        }

        h1,
        .header-doc h1 {
            font-size: 13pt;
            font-weight: bold;
            margin: 0 0 2px 0;
            letter-spacing: 0.04em;
            color: #0f172a;
            text-transform: uppercase;
        }

        .sub,
        .header-doc .sub {
            font-size: 9.5pt;
            font-weight: 600;
            margin: 0;
            color: #334155;
        }

        .divider {
            border-bottom: 1.2pt solid #0f172a;
            margin: 6px 0 10px 0;
        }

        /* Aturan pengulangan baris header tabel otomatis pada setiap halaman baru PDF */
        thead {
            display: table-header-group;
        }

        tfoot {
            display: table-footer-group;
        }

        tr {
            page-break-inside: avoid;
        }

        /* Tabel RKT Utama */
        table.rkt {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-top: 4px;
        }

        table.rkt thead {
            display: table-header-group;
        }

        table.rkt tfoot {
            display: table-footer-group;
        }

        table.rkt tr {
            page-break-inside: avoid;
        }

        /* Penanganan pemecah kata (word-wrap/word-break) untuk mencegah overflow teks panjang */
        table.rkt th,
        table.rkt td {
            border: 0.8pt solid #94a3b8;
            padding: 5px 6px;
            vertical-align: top;
            word-wrap: break-word;
            overflow-wrap: break-word;
            word-break: break-word;
        }

        table.rkt th {
            background-color: #e2e8f0;
            color: #1e293b;
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.02em;
            text-align: center;
        }

        /* Styling cetak resmi untuk Target dan Indikator Kinerja Tahunan (IKU) */
        .iku-block {
            margin-bottom: 5px;
            padding-bottom: 5px;
            word-wrap: break-word;
            overflow-wrap: break-word;
            word-break: break-word;
        }

        .iku-block:last-child {
            margin-bottom: 0;
            padding-bottom: 0;
        }

        .iku-block + .iku-block {
            border-top: 0.5pt dashed #cbd5e1;
            padding-top: 5px;
        }

        .iku-header {
            margin-bottom: 2px;
        }

        .iku-kode {
            font-family: DejaVu Sans, monospace;
            font-size: 8pt;
            font-weight: bold;
            color: #0f172a;
            display: inline-block;
        }

        .iku-sifat {
            display: inline-block;
            font-size: 7pt;
            color: #475569;
            background: #f1f5f9;
            padding: 0 3px;
            border-radius: 2px;
            margin-left: 3px;
        }

        .iku-nama {
            font-size: 8pt;
            color: #334155;
            margin-top: 2px;
            line-height: 1.25;
            word-wrap: break-word;
            overflow-wrap: break-word;
            word-break: break-word;
        }

        .iku-target {
            margin-top: 3px;
            padding: 2px 4px;
            background-color: #f0fdf4;
            border-left: 2pt solid #16a34a;
            font-size: 7.5pt;
            color: #14532d;
            word-wrap: break-word;
            overflow-wrap: break-word;
            word-break: break-word;
        }

        .target-label {
            font-weight: bold;
            color: #15803d;
        }

        .target-val {
            word-wrap: break-word;
            overflow-wrap: break-word;
            word-break: break-word;
        }

        /* Kolom angka dan perataan teks */
        .num {
            text-align: right;
            white-space: nowrap;
        }

        .center {
            text-align: center;
        }

        .wrap-text {
            word-wrap: break-word;
            overflow-wrap: break-word;
            word-break: break-word;
        }

        .judul-kegiatan {
            font-weight: bold;
            color: #0f172a;
            font-size: 8.5pt;
            word-wrap: break-word;
            overflow-wrap: break-word;
            word-break: break-word;
        }

        .sub-kegiatan {
            color: #64748b;
            font-size: 7.5pt;
            margin-top: 2px;
            word-wrap: break-word;
            overflow-wrap: break-word;
            word-break: break-word;
        }

        .prioritas-badge {
            display: inline-block;
            font-size: 7.5pt;
            font-weight: 600;
            padding: 1px 4px;
            border-radius: 2px;
            background-color: #f1f5f9;
            color: #334155;
            text-align: center;
        }

        .total td {
            font-weight: bold;
            background-color: #e2e8f0;
            color: #0f172a;
            border-top: 1.2pt solid #475569;
            border-bottom: 1.2pt solid #475569;
            padding: 6px;
        }

        .kosong {
            text-align: center;
            color: #64748b;
            padding: 18px;
            font-style: italic;
        }

        .meta {
            margin-top: 10px;
            font-size: 7.5pt;
            color: #64748b;
        }
    </style>
</head>
<body>
    <footer>
        <table class="footer-table">
            <tr>
                <td class="footer-left">SIPUA &mdash; Rencana Kerja Tahunan {{ $tahun->tahun ?? '' }} ({{ $unit->nama_unit ?? '' }})</td>
                <td class="footer-right"><span class="page-number"></span></td>
            </tr>
        </table>
    </footer>

    <div class="header-doc">
        <h1>RENCANA KERJA TAHUNAN (RKT)</h1>
        <p class="sub">{{ $unit->nama_unit ?? '' }} &middot; Tahun Anggaran {{ $tahun->tahun ?? '' }}</p>
    </div>
    <div class="divider"></div>

    <table class="rkt">
        <thead>
            <tr>
                <th style="width: 28px;" class="center">No</th>
                <th style="width: 22%;">Program / Kegiatan</th>
                <th style="width: 13%;">Output</th>
                <th style="width: 26%;">Indikator &amp; Target Kinerja (IKU)</th>
                <th style="width: 12%;" class="center">Waktu</th>
                <th style="width: 9%;" class="center">Prioritas</th>
                <th style="width: 14%;" class="num">Anggaran (Rp)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($usulans as $u)
                <tr>
                    <td class="center">{{ $loop->iteration }}</td>
                    <td class="wrap-text">
                        <div class="judul-kegiatan">{{ $cleanText($u->judul_kegiatan) }}</div>
                        <div class="sub-kegiatan">
                            {{ $cleanText($u->program) }} &middot; {{ $cleanText($u->nomor) }}
                        </div>
                    </td>
                    <td class="wrap-text">
                        {{ $cleanText($u->jenis_output) }}
                        @if ($u->volume_output || $u->satuan_output)
                            <br><span style="color: #475569; font-size: 7.5pt;">({{ Format::angka($u->volume_output) }} {{ $cleanText($u->satuan_output) }})</span>
                        @endif
                    </td>
                    <td class="wrap-text">
                        @if ($u->ikus && $u->ikus->isNotEmpty())
                            @foreach ($u->ikus as $iku)
                                <div class="iku-block">
                                    <div class="iku-header">
                                        <span class="iku-kode">{{ $cleanText($iku->kode_iku) }}</span>
                                        @if ($iku->sifat)
                                            <span class="iku-sifat">{{ $cleanText($iku->sifat) }}</span>
                                        @endif
                                    </div>
                                    @if ($iku->nama_iku)
                                        <div class="iku-nama">{{ $cleanText($iku->nama_iku) }}</div>
                                    @endif
                                    @if ($iku->target)
                                        <div class="iku-target">
                                            <span class="target-label">Target:</span>
                                            <span class="target-val">{{ $cleanText($iku->target) }}</span>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        @else
                            <span style="color: #94a3b8;">—</span>
                        @endif
                    </td>
                    <td class="center" style="font-size: 7.5pt;">
                        {{ Format::tanggal($u->waktu_mulai) }}<br>&ndash;<br>{{ Format::tanggal($u->waktu_selesai) }}
                    </td>
                    <td class="center">
                        @if ($u->prioritas)
                            <span class="prioritas-badge">{{ $cleanText($u->prioritas) }}</span>
                        @else
                            <span style="color: #94a3b8;">—</span>
                        @endif
                    </td>
                    <td class="num">{{ number_format((float) $u->total_rab, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="kosong">Belum ada usulan yang disahkan untuk tahun {{ $tahun->tahun ?? '' }}.</td>
                </tr>
            @endforelse
            <tr class="total">
                <td colspan="6" style="text-align: right; padding-right: 10px;">TOTAL {{ $usulans->count() }} KEGIATAN</td>
                <td class="num">{{ number_format((float) $usulans->sum('total_rab'), 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <p class="meta">Dibuat {{ Format::tanggal($dicetak, true) }} WIB oleh {{ $user->name }} melalui SIPUA. Hanya memuat usulan berstatus Disahkan.</p>
</body>
</html>
