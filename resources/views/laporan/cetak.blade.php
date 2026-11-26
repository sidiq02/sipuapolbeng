@php
    use App\Support\Format;
    $judul = $judul ?? 'Laporan Usulan Final';
    $thn = $tahunAnggaran ?? $tahun?->tahun ?? 'Semua';
    $jenis = $jenis ?? 'usulan';
    $isLandscape = $jenis === 'usulan';
    $filterLabel = $filterLabel ?? [];
    $rows = $rows ?? $usulans ?? $usulan ?? $items ?? collect();
    $total = $total ?? (is_numeric($total ?? null) ? $total : (method_exists($rows, 'sum') ? (float) $rows->sum('total_rab') : 0));
    $dicetak = $dicetak ?? now();
    $dicetakOleh = $dicetakOleh ?? auth()->user()?->name ?? 'Sistem';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $judul }} — {{ config('app.name', 'SIPUA') }}</title>
    <style>
        body {
            font-family: DejaVu Sans, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background-color: #f8fafc;
            color: #0f172a;
            margin: 0;
            padding: 24px;
        }

        .dokumen-container {
            max-width: {{ $isLandscape ? '1080px' : '820px' }};
            margin: 0 auto;
            background: #ffffff;
            padding: 28px 32px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.08), 0 2px 4px -2px rgba(0, 0, 0, 0.06);
            border-radius: 8px;
            box-sizing: border-box;
        }

        .aksi {
            max-width: {{ $isLandscape ? '1080px' : '820px' }};
            margin: 0 auto 16px auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            background: #ffffff;
            padding: 12px 18px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.05);
            box-sizing: border-box;
        }

        .aksi-info {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: #475569;
        }

        .aksi-info svg {
            width: 18px;
            height: 18px;
            color: #0284c7;
            flex-shrink: 0;
        }

        .aksi-buttons {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .btn {
            font-family: inherit;
            font-size: 13px;
            font-weight: 500;
            padding: 7px 16px;
            border-radius: 6px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.15s ease-in-out;
            text-decoration: none;
            line-height: 1.4;
        }

        .btn-primary {
            background-color: #0284c7;
            color: #ffffff;
            border: 1px solid #0284c7;
        }

        .btn-primary:hover {
            background-color: #0369a1;
            border-color: #0369a1;
        }

        .btn-secondary {
            background-color: #ffffff;
            color: #334155;
            border: 1px solid #cbd5e1;
        }

        .btn-secondary:hover {
            background-color: #f1f5f9;
            color: #0f172a;
        }

        @media screen and (max-width: 768px) {
            body {
                padding: 12px;
            }
            .aksi {
                flex-direction: column;
                align-items: stretch;
            }
            .aksi-buttons {
                justify-content: flex-end;
            }
            .dokumen-container {
                padding: 16px;
                overflow-x: auto;
            }
        }

        @media print {
            body {
                background: #ffffff !important;
                padding: 0 !important;
                margin: 0 !important;
            }

            .aksi {
                display: none !important;
            }

            .dokumen-container {
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
                border: none !important;
                border-radius: 0 !important;
                overflow: visible !important;
            }

            @page {
                size: A4 {{ $isLandscape ? 'landscape' : 'portrait' }};
                margin: 15mm 12mm 15mm 12mm;
            }
        }
    </style>
    @include('laporan._style')
</head>
<body onload="window.print()">
    <div class="aksi no-print">
        <div class="aksi-info">
            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span>Pratinjau Dokumen Cetak Standar A4 ({{ $isLandscape ? 'Landscape' : 'Portrait' }}).</span>
        </div>
        <div class="aksi-buttons">
            <button type="button" class="btn btn-primary" onclick="window.print()">
                <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                <span>Cetak Dokumen</span>
            </button>
            <button type="button" class="btn btn-secondary" onclick="window.close()">
                <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
                <span>Tutup</span>
            </button>
        </div>
    </div>

    <div class="dokumen-container">
        @include('laporan._kop')

        @include('laporan._tabel')

        <footer class="footer-cetak">
            <table class="footer-table">
                <tr>
                    <td class="footer-left">
                        SIPUA &bull; {{ $judul }} &mdash; Tahun Anggaran {{ $thn }}
                    </td>
                    <td class="footer-right">
                        Waktu cetak: {{ Format::tanggal($dicetak, true) }} WIB oleh {{ $dicetakOleh }}
                    </td>
                </tr>
            </table>
        </footer>
    </div>

    {{-- Skrip JavaScript otomatis untuk memicu dialog cetak browser saat halaman selesai dimuat --}}
    <script>
        (function () {
            function triggerPrint() {
                if (typeof window.print === 'function') {
                    setTimeout(function () {
                        window.print();
                    }, 300);
                }
            }

            if (document.readyState === 'complete') {
                triggerPrint();
            } else {
                window.addEventListener('load', triggerPrint);
            }
        })();
    </script>
</body>
</html>
