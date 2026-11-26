<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Tahun anggaran. Hanya satu tahun yang boleh aktif (status = true).
 */
class Tahun extends Model
{
    protected $table = 'tahuns';

    protected $fillable = [
        'tahun',
        'status',
        'pagu',
    ];

    protected $casts = [
        'tahun' => 'integer',
        'status' => 'boolean',
        'pagu' => 'decimal:2',
    ];

    public function paguUnits(): HasMany
    {
        return $this->hasMany(PaguUnit::class);
    }

    public static function aktif(): ?self
    {
        return static::where('status', true)->first();
    }

    /** Urutkan daftar tahun dari yang terbaru. */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByDesc('tahun');
    }

    /** Simpan data; jika tahun ini diaktifkan, tahun lain otomatis dinonaktifkan. */
    public function saveExclusive(array $attributes): self
    {
        DB::transaction(function () use ($attributes) {
            $aktifkan = ! empty($attributes['status']);

            $this->fill($attributes)->save();

            if ($aktifkan) {
                $this->deactivateOthers();
            }
        });

        return $this;
    }

    /** Aktifkan tahun ini dan pastikan hanya tahun ini yang berstatus aktif. */
    public function activate(): self
    {
        return $this->saveExclusive(['status' => true]);
    }

    /** Nonaktifkan tahun ini tanpa mengubah tahun lain. */
    public function deactivate(): self
    {
        return $this->saveExclusive(['status' => false]);
    }

    /** Nonaktifkan seluruh tahun lain selain tahun ini. */
    public function deactivateOthers(): int
    {
        if (! $this->exists) {
            return static::where('status', true)->update(['status' => false]);
        }

        return static::where('status', true)
            ->whereKeyNot($this->getKey())
            ->update(['status' => false]);
    }

    /** Pilihan untuk <select>: [2026 => "2026 (aktif)"]. */
    public static function options(): array
    {
        return static::ordered()->get()
            ->mapWithKeys(fn (Tahun $t) => [$t->tahun => $t->tahun.($t->status ? ' (aktif)' : '')])
            ->all();
    }
}
