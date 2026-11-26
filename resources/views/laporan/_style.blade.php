<style>
    /* ==========================================================================
       Stylesheet Cetak Laporan Resmi SIPUA
       Mendukung Pratinjau Cetak Browser (@media print) & Ekspor DomPDF (A4)
       ========================================================================== */

    /* Pengaturan Ukuran Kertas & Margin Standar A4 */
    @page {
        size: A4 {{ (isset($jenis) && $jenis === 'usulan') ? 'landscape' : 'portrait' }};
        margin: 15mm 12mm 15mm 12mm;
    }

    /* Penataan Umum Tabel Laporan */
    .lap {
        width: 100%;
        border-collapse: collapse;
        font-size: 9pt;
        color: #0f172a;
        page-break-inside: auto;
        break-inside: auto;
        margin-top: 6px;
        margin-bottom: 8px;
    }

    /* Pengulangan Baris Header dan Footer Tabel pada Setiap Halaman Cetak Baru */
    thead,
    .lap thead {
        display: table-header-group;
    }

    tfoot,
    .lap tfoot {
        display: table-footer-group;
    }

    /* Pemisahan Halaman Rapi: Hindari Pemotongan Baris Tabel (Page-Break Avoid) */
    tr,
    .lap tr,
    .lap tr.grup,
    .lap tr.subtotal,
    .lap tbody tr {
        page-break-inside: avoid !important;
        break-inside: avoid !important;
    }

    .lap th {
        background-color: #f1f5f9;
        text-align: left;
        font-weight: 700;
        font-size: 8pt;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        color: #334155;
        border: 1px solid #94a3b8;
        padding: 6px 8px;
        vertical-align: middle;
    }

    .lap th,
    .lap td {
        border: 1px solid #cbd5e1;
        padding: 5px 8px;
        vertical-align: top;
        line-height: 1.35;
    }

    .lap .num {
        text-align: right;
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }

    .lap .mono {
        font-family: DejaVu Sans Mono, ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 8pt;
        white-space: nowrap;
    }

    .lap .muted {
        color: #64748b;
    }

    .lap .grup td {
        background-color: #f8fafc;
        font-weight: 700;
        color: #0f172a;
        border-top: 1.5px solid #94a3b8;
        border-bottom: 1.5px solid #94a3b8;
    }

    .lap .peringatan td {
        background-color: #fffbeb;
        color: #92400e;
    }

    .lap .subtotal td {
        font-weight: 700;
        background-color: #f8fafc;
        border-top: 1px solid #cbd5e1;
        border-bottom: 1.5px solid #94a3b8;
    }

    .lap tfoot td {
        font-weight: 700;
        background-color: #e2e8f0;
        color: #0f172a;
        border-top: 1.5px solid #64748b;
        border-bottom: 1.5px solid #64748b;
        font-size: 8.5pt;
    }

    .lap .kosong {
        text-align: center;
        color: #64748b;
        padding: 16px;
        font-style: italic;
    }

    /* Struktur Kop Surat Resmi Instansi */
    .kop,
    .kop-resmi {
        margin-bottom: 16px;
        page-break-inside: avoid;
        break-inside: avoid;
    }

    .kop-instansi {
        text-align: center;
        margin-bottom: 6px;
    }

    .kop-instansi .instansi-nama {
        font-size: 13pt;
        font-weight: 800;
        letter-spacing: 0.04em;
        color: #0f172a;
        text-transform: uppercase;
        margin: 0;
        line-height: 1.25;
    }

    .kop-instansi .instansi-sub {
        font-size: 9.5pt;
        font-weight: 600;
        color: #334155;
        letter-spacing: 0.02em;
        margin: 2px 0 0 0;
    }

    .kop-instansi .instansi-alamat {
        font-size: 8pt;
        color: #64748b;
        margin: 2px 0 0 0;
    }

    /* Garis Pembatas Kop Resmi Instansi */
    .kop-divider {
        border-top: 2px solid #0f172a;
        border-bottom: 0.8px solid #0f172a;
        height: 2px;
        margin: 6px 0 10px 0;
    }

    .kop-judul {
        text-align: center;
        margin-bottom: 10px;
    }

    .kop-judul h1,
    .kop h1 {
        font-size: 12pt;
        font-weight: 700;
        margin: 0 0 3px 0;
        letter-spacing: 0.03em;
        color: #0f172a;
        text-transform: uppercase;
    }

    .kop-judul .kop-subjudul,
    .kop .subjudul,
    .kop p {
        font-size: 9pt;
        font-weight: 600;
        color: #334155;
        margin: 0;
    }

    /* Tabel Metadata Parameter Filter Laporan */
    .kop-meta,
    .kop table {
        font-size: 8.5pt;
        margin-top: 6px;
        border-collapse: collapse;
        width: 100%;
        page-break-inside: avoid;
        break-inside: avoid;
    }

    .kop-meta td,
    .kop td {
        padding: 2px 4px;
        border: none;
        vertical-align: top;
    }

    .kop-meta td.meta-label {
        width: 130px;
        color: #475569;
        font-weight: 500;
        white-space: nowrap;
    }

    .kop-meta td.meta-sep {
        width: 10px;
        text-align: center;
        color: #475569;
    }

    .kop-meta td.meta-val {
        color: #0f172a;
    }

    /* Footer Dokumen Metadata Resmi */
    .footer-cetak {
        margin-top: 20px;
        padding-top: 8px;
        border-top: 1px solid #cbd5e1;
        font-size: 8pt;
        color: #64748b;
        page-break-inside: avoid;
        break-inside: avoid;
    }

    .footer-table {
        width: 100%;
        border-collapse: collapse;
    }

    .footer-table td {
        border: none !important;
        padding: 0 !important;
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

    /* ==========================================================================
       Aturan Khusus Media Print (@media print)
       ========================================================================== */
    @media print {
        *,
        *:before,
        *:after {
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            color-adjust: exact !important;
        }

        body {
            margin: 0 !important;
            padding: 0 !important;
            background: #ffffff !important;
            font-size: 9pt;
            color: #000000;
        }

        /* Sembunyikan kontrol tombol aksi cetak saat dicetak */
        .aksi,
        .no-print,
        .print\:hidden,
        button {
            display: none !important;
        }

        /* Hilangkan box shadow dan margin container layar saat diprint */
        .dokumen-container,
        .container {
            width: 100% !important;
            max-width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            box-shadow: none !important;
            border: none !important;
        }

        /* Pastikan baris tabel tidak terpotong canggung di antara halaman */
        .lap tr,
        table.lap tr {
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }

        /* Pengulangan header tabel di setiap halaman baru cetak */
        .lap thead {
            display: table-header-group !important;
        }

        .lap tfoot {
            display: table-footer-group !important;
        }
    }
</style>