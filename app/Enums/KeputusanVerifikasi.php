<?php

namespace App\Enums;

/**
 * Keputusan verifikasi usulan (US-17, US-18, US-22, US-24, US-25).
 *
 * Satu-satunya sumber kebenaran daftar keputusan verifikasi yang dipakai
 * controller maupun view. Nilai kanonik disimpan dalam huruf kecil dan
 * sekaligus menjadi aksi transisi pada UsulanWorkflow::TRANSISI, sehingga
 * aksi yang sama selalu memakai nilai yang sama di semua tahap
 * (Perencanaan → Wadir → SPI → Direktur).
 *
 * Data lama dapat berisi nama tampilan ("Disetujui", "Dikembalikan",
 * "Ditolak", "Disahkan") atau variasi kapitalisasi; gunakan dariNilai()
 * agar nilai tersebut tetap dipetakan ke case yang sah tanpa ValueError.
 */
enum KeputusanVerifikasi: string
{
    case Teruskan = 'teruskan';
    case Kembalikan = 'kembalikan';
    case Tolak = 'tolak';
    case Sahkan = 'sahkan';

    /** Teks tombol/pesan untuk keputusan ini. */
    public function label(): string
    {
        return match ($this) {
            self::Teruskan => 'Disetujui',
            self::Kembalikan => 'Dikembalikan',
            self::Tolak => 'Ditolak',
            self::Sahkan => 'Disahkan',
        };
    }

    /** Kata kerja aksi untuk kalimat hasil (mis. "diteruskan", "disahkan"). */
    public function kataKerja(): string
    {
        return match ($this) {
            self::Teruskan => 'diteruskan',
            self::Kembalikan => 'dikembalikan',
            self::Tolak => 'ditolak',
            self::Sahkan => 'disahkan',
        };
    }

    /** Warna badge (lihat x-ui.badge). */
    public function color(): string
    {
        return match ($this) {
            self::Teruskan, self::Sahkan => 'green',
            self::Kembalikan => 'amber',
            self::Tolak => 'red',
        };
    }

    /**
     * Apakah keputusan ini mewajibkan catatan.
     *
     * Pengembalian dan penolakan selalu memerlukan catatan; penerusan dan
     * pengesahan tidak.
     */
    public function wajibCatatan(): bool
    {
        return in_array($this, [self::Kembalikan, self::Tolak], true);
    }

    /**
     * Pemetaan eksplisit setiap case enum ke aksi workflow UsulanWorkflow.
     *
     * Nilai kanonik tiap case memang sama dengan nama aksi workflow, namun
     * pemetaan ditulis eksplisit agar setiap keputusan memiliki tepat satu
     * aksi dan perubahan salah satunya terlihat di satu tempat.
     *
     * @return array<string, string> nilai keputusan => aksi workflow
     */
    public static function aksiWorkflow(): array
    {
        return [
            self::Teruskan->value => 'teruskan',
            self::Kembalikan->value => 'kembalikan',
            self::Tolak->value => 'tolak',
            self::Sahkan->value => 'sahkan',
        ];
    }

    /**
     * Aksi workflow UsulanWorkflow untuk keputusan ini.
     *
     * Case enum selalu terpetakan eksplisit pada aksiWorkflow(), sehingga
     * method ini tidak pernah mengembalikan nilai kosong.
     */
    public function aksi(): string
    {
        return self::aksiWorkflow()[$this->value];
    }

    /**
     * Petakan nilai mentah dari DB (nilai kanonik, nama tampilan, atau variasi
     * kapitalisasi) ke case enum. Null hanya untuk nilai kosong/tak dikenal.
     */
    public static function dariNilai(mixed $nilai): ?self
    {
        if ($nilai instanceof self) {
            return $nilai;
        }

        if (! is_string($nilai)) {
            return null;
        }

        $normal = trim($nilai);

        if ($normal === '') {
            return null;
        }

        $langsung = self::tryFrom($normal) ?? self::tryFrom(strtolower($normal));

        if ($langsung !== null) {
            return $langsung;
        }

        $normal = strtolower(preg_replace('/[\s\-]+/', '_', $normal));

        return match ($normal) {
            'teruskan', 'disetujui', 'setujui', 'diteruskan' => self::Teruskan,
            'kembalikan', 'dikembalikan', 'kembali', 'perbaikan' => self::Kembalikan,
            'tolak', 'ditolak', 'penolakan' => self::Tolak,
            'sahkan', 'disahkan', 'pengesahan', 'approve' => self::Sahkan,
            default => null,
        };
    }

    /** Label aman untuk nilai mentah apa pun (null/tak dikenal => "—"). */
    public static function labelDari(mixed $nilai): string
    {
        return self::dariNilai($nilai)?->label() ?? '—';
    }

    /** Warna aman untuk nilai mentah apa pun (null/tak dikenal => "slate"). */
    public static function colorDari(mixed $nilai): string
    {
        return self::dariNilai($nilai)?->color() ?? 'slate';
    }

    /**
     * Pilihan keputusan untuk form.
     *
     * @return array<string, string> nilai kanonik => label
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $k) => [$k->value => $k->label()])
            ->all();
    }
}
