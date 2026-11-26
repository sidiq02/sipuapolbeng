<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Penyusun berkas template RAB (.xlsx) tanpa dependensi pustaka spreadsheet.
 *
 * Berkas dibentuk langsung sebagai paket OOXML minimal yang terdiri atas lima
 * bagian wajib: [Content_Types].xml, _rels/.rels, xl/workbook.xml,
 * xl/_rels/workbook.xml.rels, dan xl/worksheets/sheet1.xml.
 */
class RabTemplate
{
    /** Header kolom template RAB, berurutan dari kiri ke kanan. */
    public const HEADER = [
        'Kode Akun Belanja',
        'Uraian',
        'Volume',
        'Satuan',
        'Harga Satuan',
    ];

    /** Baris contoh agar pengguna memahami isi tiap kolom. */
    public const CONTOH = ['5.2.1.01.01', 'Belanja ATK', 10, 'rim', 50000];

    /** Keterangan singkat format angka yang wajib diikuti pengisi template. */
    public const KETERANGAN = 'Volume dan Harga Satuan ditulis sebagai angka tanpa pemisah ribuan dan tanpa titik desimal.';

    /**
     * Menyusun berkas template RAB dan mengembalikan path sementaranya.
     * Pemanggil bertanggung jawab menghapus berkas setelah dikirim.
     */
    public static function simpan(?string $path = null): string
    {
        if ($path === null) {
            $base = tempnam(sys_get_temp_dir(), 'template-rab-');

            if ($base === false) {
                throw new RuntimeException('Tidak dapat membuat berkas sementara template RAB.');
            }

            @unlink($base);
            $path = $base.'.xlsx';
        }

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Tidak dapat membuat berkas template RAB.');
        }

        try {
            $zip->addFromString('[Content_Types].xml', self::contentTypes());
            $zip->addFromString('_rels/.rels', self::relsUtama());
            $zip->addFromString('xl/workbook.xml', self::workbook());
            $zip->addFromString('xl/_rels/workbook.xml.rels', self::relsWorkbook());
            $zip->addFromString('xl/worksheets/sheet1.xml', self::sheet());
        } finally {
            $zip->close();
        }

        return $path;
    }

    private static function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'</Types>';
    }

    private static function relsUtama(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private static function workbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            .' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="RAB" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    private static function relsWorkbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'</Relationships>';
    }

    private static function sheet(): string
    {
        $baris = self::baris(1, self::HEADER)
            .self::baris(2, self::CONTOH)
            .self::baris(3, [self::KETERANGAN]);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols>'
            .'<col min="1" max="1" width="20" customWidth="1"/>'
            .'<col min="2" max="2" width="35" customWidth="1"/>'
            .'<col min="3" max="3" width="12" customWidth="1"/>'
            .'<col min="4" max="4" width="12" customWidth="1"/>'
            .'<col min="5" max="5" width="16" customWidth="1"/>'
            .'</cols>'
            .'<sheetData>'.$baris.'</sheetData>'
            .'</worksheet>';
    }

    /**
     * @param  array<int, string|int|float>  $nilai
     */
    private static function baris(int $nomor, array $nilai): string
    {
        $xml = '<row r="'.$nomor.'">';

        foreach (array_values($nilai) as $i => $sel) {
            $ref = self::kolom($i + 1).$nomor;

            $xml .= is_int($sel) || is_float($sel)
                ? '<c r="'.$ref.'"><v>'.$sel.'</v></c>'
                : '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.self::teks((string) $sel).'</t></is></c>';
        }

        return $xml.'</row>';
    }

    private static function kolom(int $indeks): string
    {
        $hasil = '';

        while ($indeks > 0) {
            $indeks--;
            $hasil = chr(65 + ($indeks % 26)).$hasil;
            $indeks = intdiv($indeks, 26);
        }

        return $hasil;
    }

    private static function teks(string $nilai): string
    {
        return htmlspecialchars($nilai, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
