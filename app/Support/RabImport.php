<?php

namespace App\Support;

use App\Models\AkunBelanja;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;

/**
 * Pembaca berkas impor RAB (.xlsx). Berkas dibaca dari sheet pertama, header
 * baris pertama wajib sama persis dengan template RAB, lalu setiap baris data
 * divalidasi sebelum disimpan oleh controller.
 */
class RabImport
{
    /** Header kolom yang wajib ada pada baris pertama. */
    public const HEADER = [
        'Kode Akun Belanja',
        'Uraian',
        'Volume',
        'Satuan',
        'Harga Satuan',
    ];

    /** Batas maksimum baris data yang boleh diimpor dalam satu berkas. */
    public const MAKS_BARIS = 200;

    public const PESAN_HEADER = 'Header berkas tidak sesuai';

    public const PESAN_BATAS = 'Jumlah baris data melebihi 200 baris';

    public const PESAN_TIDAK_TERBACA = 'Berkas RAB tidak dapat dibaca';

    /**
     * Membaca sheet pertama dan memvalidasi setiap barisnya.
     *
     * Baris valid dikembalikan pada kunci "valid", galat per baris pada kunci
     * "errors" (['baris' => nomor baris Excel, 'alasan' => pesan]), sedangkan
     * galat yang membatalkan seluruh berkas (header/batas baris) pada kunci
     * "message".
     *
     * @return array{
     *     valid: array<int, array{kode_akun: string, uraian: string, volume: float, satuan: string, harga_satuan: float}>,
     *     errors: array<int, array{baris: int, alasan: string}>,
     *     message: ?string
     * }
     */
    public static function baca(string $path): array
    {
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;

        $reader = new Reader($options);

        try {
            $reader->open($path);
        } catch (Throwable) {
            return ['valid' => [], 'errors' => [], 'message' => self::PESAN_TIDAK_TERBACA];
        }

        try {
            $sheet = null;

            foreach ($reader->getSheetIterator() as $kandidat) {
                $sheet = $kandidat;
                break;
            }

            if ($sheet === null) {
                return ['valid' => [], 'errors' => [], 'message' => self::PESAN_HEADER];
            }

            $akunAktif = array_fill_keys(
                AkunBelanja::query()
                    ->where('is_active', true)
                    ->pluck('kode_akun')
                    ->map(fn ($kode) => self::normalisasiKode($kode))
                    ->all(),
                true
            );

            $valid = [];
            $errors = [];
            $headerDiperiksa = false;
            $jumlahData = 0;

            foreach ($sheet->getRowIterator() as $nomor => $row) {
                if (! $row instanceof Row) {
                    continue;
                }

                if (! $headerDiperiksa) {
                    $headerDiperiksa = true;

                    if (! self::headerSesuai($row)) {
                        return ['valid' => [], 'errors' => [], 'message' => self::PESAN_HEADER];
                    }

                    continue;
                }

                $nilai = self::nilai($row);

                if (self::barisKosong($nilai)) {
                    continue;
                }

                $jumlahData++;

                if ($jumlahData > self::MAKS_BARIS) {
                    return ['valid' => [], 'errors' => [], 'message' => self::PESAN_BATAS];
                }

                $nomorBaris = (int) $nomor;
                $alasan = [];
                $kodeAkun = self::normalisasiKode(self::nilaiSel($row, 0));
                $uraian = trim($nilai[1]);
                $satuan = trim($nilai[3]);
                $volume = self::angka($nilai[2]);
                $hargaSatuan = self::angka($nilai[4]);

                if ($kodeAkun === '') {
                    $alasan[] = 'Kode akun tidak boleh kosong.';
                } elseif (! isset($akunAktif[$kodeAkun])) {
                    $alasan[] = "Kode akun '{$kodeAkun}' tidak terdaftar pada akun belanja aktif.";
                }

                if ($uraian === '') {
                    $alasan[] = 'Uraian tidak boleh kosong.';
                }

                if ($volume === null || $volume < 0) {
                    $alasan[] = 'Volume harus berupa angka dan tidak kurang dari 0.';
                }

                if ($satuan === '') {
                    $alasan[] = 'Satuan tidak boleh kosong.';
                }

                if ($hargaSatuan === null || $hargaSatuan < 0) {
                    $alasan[] = 'Harga satuan harus berupa angka dan tidak kurang dari 0.';
                }

                if ($alasan !== []) {
                    $errors[] = ['baris' => $nomorBaris, 'alasan' => implode(' ', $alasan)];

                    continue;
                }

                $valid[] = [
                    'kode_akun' => $kodeAkun,
                    'uraian' => $uraian,
                    'volume' => $volume,
                    'satuan' => $satuan,
                    'harga_satuan' => $hargaSatuan,
                ];
            }
        } catch (Throwable) {
            return ['valid' => [], 'errors' => [], 'message' => self::PESAN_TIDAK_TERBACA];
        } finally {
            $reader->close();
        }

        return ['valid' => $valid, 'errors' => $errors, 'message' => null];
    }

    /**
     * Nilai asli (belum diubah menjadi teks) dari satu cell, dipakai saat tipe
     * asli cell (numerik/teks) masih dibutuhkan untuk normalisasi.
     */
    private static function nilaiSel(Row $row, int $indeks): mixed
    {
        $cell = $row->getCellAtIndex($indeks);

        return $cell instanceof Cell ? $cell->getValue() : null;
    }

    /**
     * Menyeragamkan kode akun sebelum dibandingkan dengan master. Cell numerik
     * dari Excel dibaca OpenSpout sebagai angka sehingga bila dijadikan teks
     * bisa berbentuk "5251121.0"; nilai seperti itu dipetakan ke representasi
     * integer-string tanpa desimal ("5251121").
     */
    private static function normalisasiKode(mixed $nilai): string
    {
        if (is_int($nilai)) {
            return (string) $nilai;
        }

        if (is_float($nilai)) {
            if (is_finite($nilai) && floor($nilai) === $nilai) {
                return number_format($nilai, 0, '', '');
            }

            return rtrim(rtrim(number_format($nilai, 6, '.', ''), '0'), '.');
        }

        $teks = trim((string) $nilai);

        if (preg_match('/^([+-]?\d+)\.0+$/', $teks, $cocok) === 1) {
            return $cocok[1];
        }

        if ($teks !== '' && is_numeric($teks) && preg_match('/[eE]/', $teks) === 1) {
            $angka = (float) $teks;

            if (is_finite($angka) && floor($angka) === $angka) {
                return number_format($angka, 0, '', '');
            }
        }

        return $teks;
    }

    private static function headerSesuai(Row $row): bool
    {
        $sel = array_slice(self::nilai($row), 0, count(self::HEADER));

        if (count($sel) < count(self::HEADER)) {
            return false;
        }

        foreach (self::HEADER as $indeks => $judul) {
            if ($sel[$indeks] !== $judul) {
                return false;
            }
        }

        return true;
    }

    /**
     * Nilai lima kolom pertama pada satu baris, sudah diubah menjadi teks
     * dengan spasi di tepi dibuang.
     *
     * @return array<int, string>
     */
    private static function nilai(Row $row): array
    {
        $hasil = [];

        for ($i = 0; $i < count(self::HEADER); $i++) {
            $cell = $row->getCellAtIndex($i);
            $hasil[$i] = trim($cell instanceof Cell ? self::teks($cell->getValue()) : '');
        }

        return $hasil;
    }

    /**
     * @param  array<int, string>  $nilai
     */
    private static function barisKosong(array $nilai): bool
    {
        foreach ($nilai as $sel) {
            if ($sel !== '') {
                return false;
            }
        }

        return true;
    }

    private static function angka(string $nilai): ?float
    {
        if ($nilai === '' || ! is_numeric($nilai)) {
            return null;
        }

        return (float) $nilai;
    }

    private static function teks(mixed $nilai): string
    {
        if ($nilai === null) {
            return '';
        }

        if (is_bool($nilai)) {
            return $nilai ? '1' : '0';
        }

        if ($nilai instanceof \DateTimeInterface) {
            return $nilai->format('Y-m-d');
        }

        return (string) $nilai;
    }
}
