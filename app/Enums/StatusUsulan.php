<?php

namespace App\Enums;

/**
 * Status usulan. Alur lengkap: lihat PRD bagian "Alur & status usulan".
 *
 * Nilai kanonik disimpan dalam huruf kecil. Data lama dapat berisi nama
 * tampilan (mis. "Di Wadir") atau variasi kapitalisasi; gunakan dariNilai()
 * agar nilai tersebut tetap dipetakan ke case yang sah tanpa ValueError.
 */
enum StatusUsulan: string
{
    case Draft = 'draft';
    case Diajukan = 'diajukan';             // menunggu Perencanaan
    case PerluPerbaikan = 'perlu_perbaikan';
    case DiWadir = 'di_wadir';
    case DiSpi = 'di_spi';
    case DiDirektur = 'di_direktur';
    case Disahkan = 'disahkan';
    case Ditolak = 'ditolak';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Diajukan => 'Diajukan',
            self::PerluPerbaikan => 'Perlu perbaikan',
            self::DiWadir => 'Verifikasi Wadir',
            self::DiSpi => 'Verifikasi SPI',
            self::DiDirektur => 'Menunggu pengesahan',
            self::Disahkan => 'Disahkan',
            self::Ditolak => 'Ditolak',
        };
    }

    /** Warna badge (lihat x-ui.badge). */
    public function color(): string
    {
        return match ($this) {
            self::Draft => 'slate',
            self::Diajukan, self::DiWadir, self::DiSpi, self::DiDirektur => 'blue',
            self::PerluPerbaikan => 'amber',
            self::Disahkan => 'green',
            self::Ditolak => 'red',
        };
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
            'draft' => self::Draft,
            'diajukan', 'menunggu_perencanaan', 'menunggu_verifikasi_perencanaan' => self::Diajukan,
            'perlu_perbaikan', 'perbaikan', 'dikembalikan' => self::PerluPerbaikan,
            'di_wadir', 'verifikasi_wadir', 'wadir' => self::DiWadir,
            'di_spi', 'verifikasi_spi', 'spi' => self::DiSpi,
            'di_direktur', 'menunggu_pengesahan', 'direktur' => self::DiDirektur,
            'disahkan', 'sah' => self::Disahkan,
            'ditolak', 'tolak' => self::Ditolak,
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

    /** Pengusul hanya boleh mengubah isi usulan pada status ini. */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::PerluPerbaikan], true);
    }

    /** Sedang di salah satu tahap verifikasi. */
    public function isInProcess(): bool
    {
        return in_array($this, [self::Diajukan, self::DiWadir, self::DiSpi, self::DiDirektur], true);
    }

    /** Peran yang sedang memegang usulan pada status ini (null = bukan tahap verifikasi). */
    public function tahapVerifikasi(): ?string
    {
        return match ($this) {
            self::Diajukan => 'perencanaan',
            self::DiWadir => 'wadir',
            self::DiSpi => 'spi',
            self::DiDirektur => 'direktur',
            default => null,
        };
    }

    /** Status antrean untuk peran verifikator. */
    public static function antreanUntuk(string $role): ?self
    {
        return collect(self::cases())->first(fn (self $s) => $s->tahapVerifikasi() === $role);
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
