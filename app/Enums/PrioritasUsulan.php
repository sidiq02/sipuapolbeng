<?php

namespace App\Enums;

/**
 * Tingkat prioritas usulan (US-20).
 *
 * Nilai kanonik yang disimpan adalah huruf kecil (tinggi/sedang/rendah),
 * sedangkan data lama dapat berisi nama tampilan ("Tinggi") atau nilai tak
 * baku. Gunakan namaPrioritas() untuk memetakan nilai tersimpan ke nama
 * tampilan yang aman, dan dariNilai() untuk memetakan nilai tersimpan ke case
 * enum (null bila tidak dikenali) tanpa memicu ValueError.
 */
enum PrioritasUsulan: string
{
    case TINGGI = 'tinggi';
    case SEDANG = 'sedang';
    case RENDAH = 'rendah';

    public function label(): string
    {
        return match ($this) {
            self::TINGGI => 'Prioritas Tinggi',
            self::SEDANG => 'Prioritas Sedang',
            self::RENDAH => 'Prioritas Rendah',
        };
    }

    /** Nama singkat tanpa awalan "Prioritas", sama dengan kunci lama Usulan::PRIORITAS. */
    public function nama(): string
    {
        return match ($this) {
            self::TINGGI => 'Tinggi',
            self::SEDANG => 'Sedang',
            self::RENDAH => 'Rendah',
        };
    }

    /** Warna badge (lihat x-ui.badge). */
    public function color(): string
    {
        return match ($this) {
            self::TINGGI => 'red',
            self::SEDANG => 'amber',
            self::RENDAH => 'slate',
        };
    }

    /**
     * Petakan nilai mentah (nilai kanonik, nama tampilan, atau teks bebas) ke
     * case enum. Mengembalikan null untuk nilai kosong/tak dikenal.
     */
    public static function dariNilai(mixed $nilai): ?self
    {
        if ($nilai instanceof self) {
            return $nilai;
        }

        if (! is_string($nilai)) {
            return null;
        }

        $normal = strtolower(trim($nilai));
        $normal = preg_replace('/^prioritas\s+/', '', $normal);

        if ($normal === '') {
            return null;
        }

        return self::tryFrom($normal)
            ?? match ($normal) {
                'tinggi', 'high' => self::TINGGI,
                'sedang', 'medium' => self::SEDANG,
                'rendah', 'low' => self::RENDAH,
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

    /** Nama tampilan yang dikenal untuk nilai tersimpan, atau null bila tidak dikenal. */
    public static function namaDari(mixed $nilai): ?string
    {
        return self::dariNilai($nilai)?->nama();
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $p) => [$p->value => $p->label()])->all();
    }
}
