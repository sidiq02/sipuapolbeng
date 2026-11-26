<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaguUnit extends Model
{
    protected $table = 'pagu_units';

    protected $fillable = [
        'tahun_id',
        'unit_id',
        'nominal',
    ];

    protected $casts = [
        'nominal' => 'decimal:2',
    ];

    /**
     * Ringkasan pagu unit kerja: nominal pagu, total RAB usulan unit yang sudah
     * terpakai, dan sisa pagu pada tahun anggaran terkait. Menjadi satu-satunya
     * sumber perhitungan fleksibel/tidak fleksibel pagu untuk seluruh jalur simpan.
     *
     * @return array{pagu: ?float, terpakai: float, sisa: ?float, fleksibel: bool, tahun: ?int, unit: ?string}
     */
    public static function ringkasanSisa(?int $unitId, ?int $tahunId, ?int $kecualiUsulanId = null): array
    {
        $tahun = $tahunId ? Tahun::find($tahunId) : Tahun::aktif();

        $pagu = null;

        if ($unitId) {
            $nominal = static::query()
                ->where('unit_id', $unitId)
                ->where('tahun_id', $tahun?->id)
                ->value('nominal');

            $pagu = $nominal === null ? null : (float) $nominal;
        }

        $terpakai = 0.0;

        if ($unitId && $tahun) {
            $usulanUnit = Usulan::query()
                ->select('id')
                ->where('unit_id', $unitId)
                ->where('tahun_id', $tahun->id)
                ->whereNotIn('status', ['draft', 'ditolak'])
                ->when($kecualiUsulanId !== null, fn ($q) => $q->whereKeyNot($kecualiUsulanId));

            $terpakai = (float) RabItem::query()
                ->whereIn('usulan_id', $usulanUnit)
                ->sum('jumlah');
        }

        $fleksibel = $pagu === null || $pagu <= 0;
        $sisa = $fleksibel ? null : $pagu - $terpakai;

        return [
            'pagu' => $pagu,
            'terpakai' => $terpakai,
            'sisa' => $sisa,
            'fleksibel' => $fleksibel,
            'tahun' => $tahun?->tahun,
            'unit' => $unitId ? Unit::find($unitId)?->nama_unit : null,
        ];
    }

    /**
     * Apakah total RAB melampaui sisa pagu. Selalu false ketika pagu fleksibel
     * (record tidak ada, pagu null, atau pagu <= 0).
     */
    public static function melebihiPagu(array $ringkasan, float $totalRab): bool
    {
        return ($ringkasan['fleksibel'] ?? true) === false
            && ($ringkasan['sisa'] ?? null) !== null
            && $totalRab > (float) $ringkasan['sisa'];
    }

    public static function sisaPagu(null|int|float|string $pagu, null|int|float|string $terpakai = 0): ?float
    {
        if ($pagu === null) {
            return null;
        }

        return max(0, (float) $pagu - (float) $terpakai);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function tahun(): BelongsTo
    {
        return $this->belongsTo(Tahun::class);
    }
}
