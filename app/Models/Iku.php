<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Indikator Kinerja Utama. Kode unik (tidak peka huruf besar/kecil dan spasi).
 */
class Iku extends Model
{
    public const SIFAT = ['Wajib', 'Pilihan'];

    protected $fillable = [
        'kode_iku',
        'nama_iku',
        'sifat',
        'tahun',
        'target',
        'deskripsi',
        'kriteria',
    ];

    protected $casts = [
        'tahun' => 'integer',
    ];

    /**
     * Bentuk kanonik kode IKU: tanpa spasi dan huruf besar.
     * Dipakai saat menyimpan maupun membandingkan kode.
     */
    public static function normalizeKode(?string $kode): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $kode));
    }

    public function scopeForTahun(Builder $query, int $tahun): Builder
    {
        return $query->where('tahun', $tahun);
    }

    /**
     * Cari IKU dengan kode yang dinormalkan (abaikan huruf besar/kecil dan spasi).
     */
    public function scopeWhereKodeNormalized(Builder $query, ?string $kode): Builder
    {
        return $query->whereRaw(
            "LOWER(REPLACE(kode_iku, ' ', '')) = ?",
            [strtolower(self::normalizeKode($kode))]
        );
    }
}
