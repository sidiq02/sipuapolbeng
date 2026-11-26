<?php

namespace App\Support;

use App\Enums\PrioritasUsulan;

/**
 * Sumber tunggal bobot, rubrik, dan rumus skor prioritas usulan.
 *
 * Lima kriteria (K1–K5) dinilai dengan skor 1–5, lalu total skor terbobot
 * dihitung sebagai jumlah (skor × bobot/100) sehingga bila semua kriteria
 * bernilai 5 totalnya tepat 5.00.
 */
class PenilaianPrioritas
{
    /**
     * Daftar kriteria penilaian prioritas beserta bobotnya (dalam persen)
     * dan teks bantuan yang menjelaskan makna tiap label kriteria.
     *
     * @var list<array{kode: string, label: string, bobot: int, bantuan: string}>
     */
    public const KRITERIA = [
        ['kode' => 'K1', 'label' => 'Keterkaitan dengan Indikator Kinerja Utama (IKU)', 'bobot' => 30, 'bantuan' => 'Seberapa erat kegiatan ini mendukung pencapaian Indikator Kinerja Utama (IKU) unit kerja.'],
        ['kode' => 'K2', 'label' => 'Dampak terhadap Institusi', 'bobot' => 25, 'bantuan' => 'Seberapa besar dampak kegiatan ini terhadap kinerja dan citra institusi secara keseluruhan.'],
        ['kode' => 'K3', 'label' => 'Urgensi Kegiatan', 'bobot' => 20, 'bantuan' => 'Seberapa mendesak kegiatan ini untuk segera dilaksanakan pada tahun anggaran berjalan.'],
        ['kode' => 'K4', 'label' => 'Kesesuaian dengan Program Kerja', 'bobot' => 15, 'bantuan' => 'Seberapa sesuai kegiatan ini dengan program kerja dan rencana yang telah ditetapkan.'],
        ['kode' => 'K5', 'label' => 'Manfaat Kegiatan', 'bobot' => 10, 'bantuan' => 'Seberapa besar manfaat kegiatan ini bagi unit kerja dan penerima manfaat.'],
    ];

    /**
     * Rubrik skor 1–5 ('Sangat Rendah' s.d. 'Sangat Tinggi') yang berlaku
     * untuk kelima kriteria baru K1–K5 dan dapat dipilih Perencanaan.
     *
     * @var array<int, string>
     */
    public const RUBRIK = [
        1 => 'Sangat Rendah',
        2 => 'Rendah',
        3 => 'Sedang',
        4 => 'Tinggi',
        5 => 'Sangat Tinggi',
    ];

    /**
     * Deskripsi detail rubrik penilaian skor 1–5 untuk seluruh kriteria K1–K5.
     * Digunakan sebagai acuan resmi pada modal panduan rubrik skor prioritas.
     *
     * @var array<string, array<int, string>>
     */
    public const RUBRIK_DETAIL = [
        'K1' => [
            1 => 'Tidak mendukung pencapaian IKU atau keterkaitan sangat minim dan tidak langsung.',
            2 => 'Mendukung IKU secara tidak langsung dengan kontribusi kecil terhadap target kinerja.',
            3 => 'Mendukung salah satu IKU secara moderat dan memiliki kontribusi yang cukup relevan.',
            4 => 'Mendukung langsung pencapaian target IKU utama unit kerja secara jelas.',
            5 => 'Mendukung langsung dan berdampak signifikan terhadap pencapaian target IKU prioritas institusi.',
        ],
        'K2' => [
            1 => 'Dampak sangat terbatas pada lingkup kecil dan tidak mempengaruhi kinerja institusi.',
            2 => 'Dampak terbatas hanya pada lingkup internal unit kerja pengusul.',
            3 => 'Berdampak pada peningkatan kinerja unit kerja dan sebagian unit kerja terkait.',
            4 => 'Berdampak luas serta berkontribusi nyata terhadap pencapaian kinerja dan citra institusi.',
            5 => 'Berdampak strategis, berskala luas, dan memperkuat keunggulan serta reputasi institusi.',
        ],
        'K3' => [
            1 => 'Tidak mendesak dan dapat ditunda ke tahun anggaran berikutnya tanpa kendala operasional.',
            2 => 'Urgensi rendah, penundaan pelaksanaan hanya berdampak kecil pada operasional rutin.',
            3 => 'Cukup mendesak untuk dilaksanakan pada tahun berjalan dengan batas toleransi tertentu.',
            4 => 'Mendesak untuk segera dilaksanakan agar tidak menghambat operasional atau program kerja.',
            5 => 'Sangat mendesak dan kritikal, harus dilaksanakan segera karena menyangkut kepatuhan atau risiko tinggi.',
        ],
        'K4' => [
            1 => 'Tidak tercantum dan tidak selaras dengan program kerja maupun rencana operasional.',
            2 => 'Kurang selaras dengan prioritas program kerja tahunan unit kerja.',
            3 => 'Cukup selaras dan mendukung salah satu agenda program kerja tahunan unit kerja.',
            4 => 'Sangat selaras dan merupakan bagian dari program kerja prioritas tahunan unit kerja.',
            5 => 'Sangat selaras dan merupakan mandat atau program kerja strategis utama institusi.',
        ],
        'K5' => [
            1 => 'Manfaat sangat minim dan hanya dirasakan oleh segelintir individu di unit kerja.',
            2 => 'Manfaat terbatas bagi internal unit kerja dengan penerima manfaat yang sedikit.',
            3 => 'Memberikan manfaat nyata bagi seluruh anggota unit kerja pengusul.',
            4 => 'Memberikan manfaat luas bagi unit kerja dan civitas akademika atau pemangku kepentingan terkait.',
            5 => 'Memberikan manfaat jangka panjang, strategis, dan berkelanjutan bagi institusi dan masyarakat luas.',
        ],
    ];

    /**
     * Alias konstanta rubrik detail untuk kemudahan akses.
     *
     * @var array<string, array<int, string>>
     */
    public const DESKRIPSI_RUBRIK = self::RUBRIK_DETAIL;

    /**
     * Dapatkan seluruh data rubrik detail, atau rubrik detail kriteria tertentu jika $kode diisi.
     *
     * @param  string|null  $kode
     * @return array<int, string>|array<string, array<int, string>>
     */
    public static function rubrikDetail(?string $kode = null): array
    {
        if ($kode !== null) {
            return self::RUBRIK_DETAIL[$kode] ?? [];
        }

        return self::RUBRIK_DETAIL;
    }

    /**
     * Dapatkan teks deskripsi detail rubrik untuk kriteria dan skor tertentu.
     */
    public static function deskripsiRubrik(string $kode, int $skor): ?string
    {
        return self::RUBRIK_DETAIL[$kode][$skor] ?? null;
    }

    /**
     * Dapatkan daftar acuan panduan rubrik terstruktur per kriteria K1–K5
     * beserta pilihan skor 1–5, label rubrik, dan deskripsi detailnya.
     *
     * @return list<array{kode: string, label: string, bobot: int, bantuan: string, pilihan: array<int, array{skor: int, label: string, deskripsi: string}>}>
     */
    public static function panduanRubrik(): array
    {
        $hasil = [];

        foreach (self::KRITERIA as $kriteria) {
            $kode = $kriteria['kode'];
            $pilihan = [];

            foreach (self::RUBRIK as $skor => $label) {
                $pilihan[$skor] = [
                    'skor' => $skor,
                    'label' => $label,
                    'deskripsi' => self::RUBRIK_DETAIL[$kode][$skor] ?? '',
                ];
            }

            $hasil[] = array_merge($kriteria, [
                'pilihan' => $pilihan,
            ]);
        }

        return $hasil;
    }

    /** Total bobot seluruh kriteria; selalu 100. */
    public static function totalBobot(): int
    {
        return array_sum(array_column(self::KRITERIA, 'bobot'));
    }

    /**
     * Label kriteria berdasarkan kode (K1–K5).
     */
    public static function label(string $kode): string
    {
        foreach (self::KRITERIA as $kriteria) {
            if ($kriteria['kode'] === $kode) {
                return $kriteria['label'];
            }
        }

        return '';
    }

    /**
     * Label kriteria beserta bobotnya, siap tampil
     * (mis. "K1 — Keterkaitan dengan Indikator Kinerja Utama (IKU) (30%)").
     */
    public static function labelDenganBobot(string $kode): string
    {
        foreach (self::KRITERIA as $kriteria) {
            if ($kriteria['kode'] === $kode) {
                return $kriteria['kode'].' — '.$kriteria['label'].' ('.$kriteria['bobot'].'%)';
            }
        }

        return '';
    }

    /**
     * Petakan kontribusi skor per kode menjadi baris siap tampil sesuai
     * urutan KRITERIA, masing-masing dengan kode, label, bobot, dan nilai.
     *
     * @param  array<string, int|float|string|null>  $kontribusi
     * @return list<array{kode: string, label: string, bobot: int, nilai: int|float|string|null}>
     */
    public static function kontribusiTerbaca(array $kontribusi): array
    {
        $hasil = [];

        foreach (self::KRITERIA as $kriteria) {
            $hasil[] = [
                'kode' => $kriteria['kode'],
                'label' => $kriteria['label'],
                'bobot' => $kriteria['bobot'],
                'nilai' => $kontribusi[$kriteria['kode']] ?? 0,
            ];
        }

        return $hasil;
    }

    /**
     * Aturan validasi untuk skor[K1]..skor[K5]: wajib, integer, min 1, max 5,
     * serta catatan opsional bila dikirim bersama form penilaian.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        $rules = [
            'skor' => ['required', 'array'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ];

        foreach (self::KRITERIA as $kriteria) {
            $rules['skor.'.$kriteria['kode']] = ['required', 'integer', 'min:1', 'max:5'];
        }

        return $rules;
    }

    /**
     * Pesan validasi kustom untuk skor kriteria.
     *
     * @return array<string, string>
     */
    public static function messages(): array
    {
        $messages = [
            'skor.required' => 'Skor kriteria penilaian prioritas wajib diisi.',
            'skor.array' => 'Format skor penilaian tidak valid.',
            'catatan.string' => 'Catatan harus berupa teks.',
            'catatan.max' => 'Catatan maksimal 500 karakter.',
        ];

        foreach (self::KRITERIA as $kriteria) {
            $kode = $kriteria['kode'];
            $messages['skor.'.$kode.'.required'] = 'Skor '.$kode.' ('.$kriteria['label'].') wajib dipilih.';
            $messages['skor.'.$kode.'.integer'] = 'Skor '.$kode.' harus berupa bilangan bulat.';
            $messages['skor.'.$kode.'.min'] = 'Skor '.$kode.' minimal 1.';
            $messages['skor.'.$kode.'.max'] = 'Skor '.$kode.' maksimal 5.';
        }

        return $messages;
    }

    /**
     * Hitung total skor terbobot beserta kontribusi tiap kriteria.
     *
     * $skor boleh berupa array ber-key kode kriteria (mis. ['K1' => 5])
     * maupun array berurutan sesuai urutan KRITERIA (mis. [5, 5, 5, 5, 5]).
     *
     * @param  array<int|string, int|float|string|null>  $skor
     * @return array{total: float, kontribusi: array<string, float>}
     */
    public static function hitung(array $skor): array
    {
        $kontribusi = [];
        $total = 0.0;

        foreach (self::KRITERIA as $index => $kriteria) {
            $nilai = $skor[$kriteria['kode']] ?? $skor[$index] ?? 0;
            $nilai = (float) $nilai;

            $bobotKontribusi = round($nilai * $kriteria['bobot'] / 100, 2);
            $kontribusi[$kriteria['kode']] = $bobotKontribusi;
            $total += $bobotKontribusi;
        }

        return [
            'total' => round($total, 2),
            'kontribusi' => $kontribusi,
        ];
    }

    /**
     * Petakan total skor terbobot ke kategori prioritas memakai ambang tetap.
     *
     * Total dibulatkan ke 2 desimal terlebih dahulu, lalu:
     * >= 4.00 Tinggi, 3.00 <= total < 4.00 Sedang, < 3.00 Rendah.
     * Bila input melebihi 5.0 (akumulasi skor mentah 5–25), dinormalkan ke skala 1–5.
     */
    public static function kategoriDariTotal(float $total): PrioritasUsulan
    {
        $total = round($total, 2);

        if ($total > 5.00) {
            $total = round($total / 5, 2);
        }

        if ($total >= 4.00) {
            return PrioritasUsulan::TINGGI;
        }

        if ($total >= 3.00) {
            return PrioritasUsulan::SEDANG;
        }

        return PrioritasUsulan::RENDAH;
    }

    /**
     * Kalkulasi kategori prioritas berdasarkan pilihan skor rubrik (array)
     * atau akumulasi total skor (float/int).
     *
     * @param  array<int|string, int|float|string|null>|float|int  $input
     */
    public static function kategori(array|float|int $input): PrioritasUsulan
    {
        if (is_array($input)) {
            $total = self::hitung($input)['total'];
        } else {
            $total = (float) $input;
        }

        return self::kategoriDariTotal($total);
    }

    /** Alias untuk kategori() */
    public static function kategoriPrioritas(array|float|int $input): PrioritasUsulan
    {
        return self::kategori($input);
    }

    /** Alias untuk kategori() */
    public static function hitungKategori(array|float|int $input): PrioritasUsulan
    {
        return self::kategori($input);
    }

    /** Alias untuk kategori() */
    public static function kalkulasiKategori(array|float|int $input): PrioritasUsulan
    {
        return self::kategori($input);
    }

    /** Alias untuk kategori() */
    public static function tentukanKategori(array|float|int $input): PrioritasUsulan
    {
        return self::kategori($input);
    }

    /** Alias untuk kategori() */
    public static function dariSkor(array|float|int $input): PrioritasUsulan
    {
        return self::kategori($input);
    }

    /** Alias untuk kategori() */
    public static function petakan(array|float|int $input): PrioritasUsulan
    {
        return self::kategori($input);
    }

    public static function labelKategori(array|float|int $input): string
    {
        return self::kategori($input)->label();
    }

    public static function namaKategori(array|float|int $input): string
    {
        return self::kategori($input)->nama();
    }
}
