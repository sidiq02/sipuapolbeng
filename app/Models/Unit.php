<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class Unit extends Model
{
    public const JENIS = ['Jurusan', 'Bagian', 'Unit'];

    public const WADIR_BIDANG = [
        'wadir_1' => 'Wadir I',
        'wadir_2' => 'Wadir II',
        'wadir_3' => 'Wadir III',
    ];

    public const WADIR_PILIHAN = ['wadir_1', 'wadir_2', 'wadir_3'];

    protected $fillable = [
        'unit_id',
        'nama_unit',
        'jenis',
        'keterangan',
        'is_active',
        'wadir_bidang',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected ?string $wadirBidangRuntime = null;

    protected static ?bool $hasWadirBidangColumn = null;

    public static function hasWadirBidangColumn(): bool
    {
        if (static::$hasWadirBidangColumn === null) {
            static::$hasWadirBidangColumn = Schema::hasColumn('units', 'wadir_bidang');
        }

        return static::$hasWadirBidangColumn;
    }

    public function getFillable(): array
    {
        $fillable = $this->fillable;

        if (! static::hasWadirBidangColumn()) {
            return array_values(array_diff($fillable, ['wadir_bidang']));
        }

        return $fillable;
    }

    public function setWadirBidangAttribute(?string $value): void
    {
        if (static::hasWadirBidangColumn()) {
            $this->attributes['wadir_bidang'] = $value;
        } else {
            $this->wadirBidangRuntime = $value;
        }
    }

    public function getWadirBidangAttribute(?string $value = null): ?string
    {
        if (! empty($value)) {
            return $value;
        }

        if (! empty($this->wadirBidangRuntime)) {
            return $this->wadirBidangRuntime;
        }

        if ($this->exists) {
            $cacheKey = "unit_wadir_bidang_{$this->id}";
            $cached = Cache::get($cacheKey);
            if (! empty($cached)) {
                return $cached;
            }

            return $this->resolveDefaultWadirBidang();
        }

        return null;
    }

    public function simpanWadirBidang(?string $bidang): void
    {
        $this->wadirBidangRuntime = $bidang;

        if (static::hasWadirBidangColumn()) {
            $this->attributes['wadir_bidang'] = $bidang;
            if ($this->exists) {
                $this->saveQuietly();
            }
        } elseif ($this->exists) {
            $cacheKey = "unit_wadir_bidang_{$this->id}";
            if ($bidang === null) {
                Cache::forget($cacheKey);
            } else {
                Cache::forever($cacheKey, $bidang);
            }
        }
    }

    public function hapusWadirBidang(): void
    {
        if ($this->exists) {
            Cache::forget("unit_wadir_bidang_{$this->id}");
        }
    }

    public function resolveDefaultWadirBidang(): ?string
    {
        $unitId = strtoupper(trim((string) $this->unit_id));
        $jenis = trim((string) $this->jenis);
        $nama = strtolower(trim((string) $this->nama_unit));

        if ($unitId === '' && $nama === '') {
            return null;
        }

        // Wadir III: Kemahasiswaan, Kerjasama, Riset / P3M, Senat
        if (in_array($unitId, ['P3M', 'SNT'], true)
            || str_contains($nama, 'kemahasiswaan')
            || str_contains($nama, 'alumni')
            || str_contains($nama, 'kerjasama')
            || str_contains($nama, 'penelitian')
            || str_contains($nama, 'pengabdian')
            || str_contains($nama, 'senat')) {
            return 'wadir_3';
        }

        // Wadir II: Administrasi Umum, Keuangan, Sarana Prasarana
        if (strcasecmp($jenis, 'Bagian') === 0
            || in_array($unitId, ['PRC', 'UPKJ', 'UPPP'], true)
            || str_contains($nama, 'perencanaan')
            || str_contains($nama, 'keuangan')
            || str_contains($nama, 'kepegawaian')
            || str_contains($nama, 'umum')
            || str_contains($nama, 'sarana')
            || str_contains($nama, 'perawatan')
            || str_contains($nama, 'komputer')) {
            return 'wadir_2';
        }

        // Wadir I: Akademik, Kurikulum, Pembelajaran, Penjaminan Mutu, Perpustakaan, Jurusan
        return 'wadir_1';
    }

    public function wadirBidangLabel(): ?string
    {
        $bidang = $this->wadir_bidang;

        return self::WADIR_BIDANG[$bidang] ?? null;
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function paguUnits(): HasMany
    {
        return $this->hasMany(PaguUnit::class);
    }

    public function paguFor(?Tahun $tahun = null): ?PaguUnit
    {
        $tahun ??= Tahun::aktif();

        if (! $tahun) {
            return null;
        }

        return $this->paguUnits()->where('tahun_id', $tahun->id)->first();
    }

    public function statusPagu(?Tahun $tahun = null): string
    {
        $pagu = $this->paguFor($tahun);

        if (! $pagu || is_null($pagu->nominal) || (float) $pagu->nominal <= 0) {
            return 'Belum Ditetapkan / Fleksibel';
        }

        return (string) $pagu->nominal;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Pilihan untuk <select>: [id => "TI — Teknik Informatika"]. */
    public static function options(bool $activeOnly = true): array
    {
        return static::query()
            ->when($activeOnly, fn ($q) => $q->active())
            ->orderBy('nama_unit')
            ->get()
            ->mapWithKeys(fn (Unit $u) => [$u->id => "{$u->unit_id} — {$u->nama_unit}"])
            ->all();
    }
}
