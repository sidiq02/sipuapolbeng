<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_PENGUSUL = 'pengusul';

    public const ROLE_PERENCANAAN = 'perencanaan';

    public const ROLE_WADIR = 'wadir';

    public const ROLE_SPI = 'spi';

    public const ROLE_DIREKTUR = 'direktur';

    public const WADIR_1 = 'wadir_1';

    public const WADIR_2 = 'wadir_2';

    public const WADIR_3 = 'wadir_3';

    public const WADIR_I = 'wadir_1';

    public const WADIR_II = 'wadir_2';

    public const WADIR_III = 'wadir_3';

    public const WADIR_BIDANG = [
        self::WADIR_1 => 'Wadir I',
        self::WADIR_2 => 'Wadir II',
        self::WADIR_3 => 'Wadir III',
    ];

    public const WADIR_PILIHAN = [
        self::WADIR_1,
        self::WADIR_2,
        self::WADIR_3,
    ];

    /** Kode peran => label tampilan. */
    public const ROLES = [
        self::ROLE_ADMIN => 'Administrator',
        self::ROLE_PENGUSUL => 'Pengusul',
        self::ROLE_PERENCANAAN => 'Perencanaan',
        self::ROLE_WADIR => 'Wadir',
        self::ROLE_SPI => 'SPI',
        self::ROLE_DIREKTUR => 'Direktur',
    ];

    /** Status akun => label tampilan (kolom: is_active). */
    public const STATUSES = [
        'aktif' => 'Aktif',
        'non-aktif' => 'Nonaktif',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'unit_id',
        'nama_lengkap',
        'nip',
        'jabatan',
        'no_hp',
        'is_active',
        'wadir_bidang',
    ];

    protected ?string $wadirBidangRuntime = null;

    protected static ?bool $hasWadirBidangColumn = null;

    protected static function booted(): void
    {
        static::saved(function (User $user) {
            if (! static::hasWadirBidangColumn() && $user->wadirBidangRuntime !== null) {
                $cacheKey = "user_wadir_bidang_{$user->id}";
                if ($user->wadirBidangRuntime === null) {
                    Cache::forget($cacheKey);
                } else {
                    Cache::forever($cacheKey, $user->wadirBidangRuntime);
                }
            }
        });

        static::deleted(function (User $user) {
            $user->hapusWadirBidang();
        });
    }

    public static function hasWadirBidangColumn(): bool
    {
        if (static::$hasWadirBidangColumn === null) {
            static::$hasWadirBidangColumn = Schema::hasColumn('users', 'wadir_bidang');
        }

        return static::$hasWadirBidangColumn;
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
            $cacheKey = "user_wadir_bidang_{$this->id}";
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
            $cacheKey = "user_wadir_bidang_{$this->id}";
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
            Cache::forget("user_wadir_bidang_{$this->id}");
        }
    }

    public function resolveDefaultWadirBidang(): ?string
    {
        if ($this->role !== self::ROLE_WADIR) {
            return null;
        }

        $jabatan = strtolower(trim((string) $this->jabatan));
        $name = strtolower(trim((string) $this->name));
        $email = strtolower(trim((string) $this->email));
        $teks = "{$jabatan} {$name} {$email}";

        if (preg_match('/\b(wadir|wakil\s+direktur)[\s_.\-]*(iii|3)\b/i', $teks)
            || str_contains($email, 'wadir3')
            || str_contains($email, 'wadir_3')
            || str_contains($email, 'wadir.3')
            || str_contains($email, 'wadir-3')
            || str_contains($email, 'wadir-iii')
            || str_contains($jabatan, 'kemahasiswaan')
            || str_contains($jabatan, 'kerjasama')) {
            return self::WADIR_3;
        }

        if (preg_match('/\b(wadir|wakil\s+direktur)[\s_.\-]*(ii|2)\b/i', $teks)
            || str_contains($email, 'wadir2')
            || str_contains($email, 'wadir_2')
            || str_contains($email, 'wadir.2')
            || str_contains($email, 'wadir-2')
            || str_contains($email, 'wadir-ii')
            || str_contains($jabatan, 'keuangan')
            || str_contains($jabatan, 'umum')
            || str_contains($jabatan, 'sarana')) {
            return self::WADIR_2;
        }

        if (preg_match('/\b(wadir|wakil\s+direktur)[\s_.\-]*(i|1)\b/i', $teks)
            || str_contains($email, 'wadir1')
            || str_contains($email, 'wadir_1')
            || str_contains($email, 'wadir.1')
            || str_contains($email, 'wadir-1')
            || str_contains($email, 'wadir-i')
            || str_contains($jabatan, 'akademik')
            || str_contains($jabatan, 'pembelajaran')) {
            return self::WADIR_1;
        }

        return null;
    }

    public function wadirBidangLabel(): ?string
    {
        $bidang = $this->wadir_bidang;

        return self::WADIR_BIDANG[$bidang] ?? null;
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isPengusul(): bool
    {
        return $this->hasRole(self::ROLE_PENGUSUL);
    }

    /**
     * Peran verifikator: Perencanaan, Wadir, SPI, dan Direktur.
     */
    public function isVerifikator(): bool
    {
        return $this->hasRole(
            self::ROLE_PERENCANAAN,
            self::ROLE_WADIR,
            self::ROLE_SPI,
            self::ROLE_DIREKTUR,
        );
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? ucfirst((string) $this->role);
    }

    public function statusLabel(): string
    {
        return $this->is_active ? self::STATUSES['aktif'] : self::STATUSES['non-aktif'];
    }

    /**
     * Mutator untuk memastikan NIP disimpan tanpa spasi.
     */
    public function setNipAttribute(?string $value): void
    {
        $this->attributes['nip'] = $value !== null ? preg_replace('/\s+/', '', trim($value)) : null;
    }

    /**
     * Cari pengguna berdasarkan NIP.
     */
    public static function findByNip(?string $nip): ?self
    {
        if ($nip === null || trim($nip) === '') {
            return null;
        }

        $cleanNip = preg_replace('/\s+/', '', trim($nip));

        return static::where('nip', $cleanNip)->first();
    }

    /**
     * Scope query untuk memfilter pengguna berdasarkan NIP.
     */
    public function scopeWhereNip($query, ?string $nip)
    {
        if ($nip === null || trim($nip) === '') {
            return $query;
        }

        $cleanNip = preg_replace('/\s+/', '', trim($nip));

        return $query->where('nip', $cleanNip);
    }
}
