<?php

namespace App\Models;

use App\Enums\KeputusanVerifikasi;
use App\Enums\StatusUsulan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * Riwayat perubahan status usulan. Hanya ditambah, tidak pernah diubah atau dihapus.
 */
class UsulanLog extends Model
{
    public const UPDATED_AT = null;

    /** Aksi penanda satu baris keterangan kelengkapan per kategori dokumen. */
    public const AKSI_KETERANGAN = 'keterangan';

    /** Aksi penanda penetapan/penimpaan tingkat prioritas usulan. */
    public const AKSI_PRIORITAS = 'prioritas';

    public const PERAN_PERENCANAAN = User::ROLE_PERENCANAAN;
    public const PERAN_WADIR = User::ROLE_WADIR;
    public const PERAN_SPI = User::ROLE_SPI;
    public const PERAN_DIREKTUR = User::ROLE_DIREKTUR;

    public const PERAN_VERIFIKATOR = [
        User::ROLE_PERENCANAAN => 'Perencanaan',
        User::ROLE_WADIR => 'Wadir',
        User::ROLE_SPI => 'SPI',
        User::ROLE_DIREKTUR => 'Direktur',
    ];

    public const AKSI = [
        'buat' => 'Membuat usulan',
        'kirim' => 'Mengirim usulan',
        'teruskan' => 'Meneruskan',
        'kembalikan' => 'Mengembalikan untuk perbaikan',
        'tolak' => 'Menolak',
        'sahkan' => 'Mengesahkan',
        'prioritas' => 'Menetapkan prioritas',
        'keterangan' => 'Keterangan kelengkapan',
    ];

    protected $fillable = ['usulan_id', 'user_id', 'tahap', 'aksi', 'status_dari', 'status_ke', 'catatan'];

    protected $appends = ['kategori', 'kategori_label'];

    protected $casts = [
        'status_dari' => StatusUsulan::class,
        'status_ke' => StatusUsulan::class,
        'created_at' => 'datetime',
    ];

    public function usulan(): BelongsTo
    {
        return $this->belongsTo(Usulan::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Baris keterangan kelengkapan dokumen (bukan riwayat perubahan status). */
    public function scopeKeterangan(Builder $query): Builder
    {
        return $query->where('aksi', self::AKSI_KETERANGAN);
    }

    /** Alias query scope baris keterangan kelengkapan dokumen. */
    public function scopeKeteranganDokumen(Builder $query): Builder
    {
        return $this->scopeKeterangan($query);
    }

    /** Log perubahan status (mengecualikan keterangan dokumen dan penetapan prioritas). */
    public function scopePerubahanStatus(Builder $query): Builder
    {
        return $query->whereNotIn('aksi', [self::AKSI_KETERANGAN, self::AKSI_PRIORITAS]);
    }

    /** Alias scope perubahan status usulan. */
    public function scopeStatus(Builder $query): Builder
    {
        return $this->scopePerubahanStatus($query);
    }

    /** Baris penetapan/penimpaan tingkat prioritas (bukan perubahan status). */
    public function scopePrioritas(Builder $query): Builder
    {
        return $query->where('aksi', self::AKSI_PRIORITAS);
    }

    public function isPrioritas(): bool
    {
        return $this->aksi === self::AKSI_PRIORITAS;
    }

    /**
     * Nilai prioritas baru yang direkam pada kolom catatan baris prioritas
     * (mis. "Prioritas baru: Prioritas Tinggi."). Null bila bukan baris prioritas.
     */
    public function prioritasBaru(): ?string
    {
        return $this->ekstrakCatatanPrioritas('Prioritas baru:');
    }

    /**
     * Nilai prioritas lama sebelum ditimpa, bila ada. Null bila belum pernah
     * bernilai (dicatat sebagai "-") atau bukan baris prioritas.
     */
    public function prioritasLama(): ?string
    {
        $nilai = $this->ekstrakCatatanPrioritas('Prioritas lama:');

        return $nilai === '-' ? null : $nilai;
    }

    private function ekstrakCatatanPrioritas(string $penanda): ?string
    {
        if (! $this->isPrioritas() || ! is_string($this->catatan)) {
            return null;
        }

        // Ambil teks setelah penanda hingga titik yang mengakhiri kalimat
        // (titik diikuti spasi atau akhir string), menjaga spasi internal label.
        $pola = '/'.preg_quote($penanda, '/').'\s*(.+?)\.(?:\s|$)/u';

        if (preg_match($pola, $this->catatan, $m) !== 1) {
            return null;
        }

        $nilai = trim($m[1]);

        return $nilai === '' ? null : $nilai;
    }

    /**
     * Log pengembalian terakhir (aksi "kembalikan") beserta rekomendasi
     * perbaikan per kategori dokumen yang disimpan setelahnya.
     *
     * Atribut tambahan `keterangan` berisi pemetaan kategori => catatan,
     * sehingga Pengusul dapat melihat apa yang harus diperbaiki. Bernilai
     * null bila usulan belum pernah dikembalikan.
     */
    public static function rekomendasiPerbaikan(Usulan $usulan): ?self
    {
        $log = $usulan->logs()
            ->where('aksi', 'kembalikan')
            ->reorder()
            ->latest('id')
            ->first();

        if (! $log) {
            return null;
        }

        $log->setAttribute('keterangan', $usulan->logs()
            ->keterangan()
            ->where('id', '>=', $log->id)
            ->reorder('id')
            ->pluck('catatan', 'tahap')
            ->all());

        return $log;
    }

    public function isKeterangan(): bool
    {
        return $this->aksi === self::AKSI_KETERANGAN;
    }

    public function isPerubahanStatus(): bool
    {
        return ! $this->isKeterangan() && ! $this->isPrioritas();
    }

    /** Kategori dokumen untuk baris keterangan kelengkapan (tersimpan pada kolom tahap). */
    public function kategoriKeterangan(): ?string
    {
        return $this->isKeterangan() ? $this->tahap : null;
    }

    /** Accessor atribut kategori dokumen untuk entri keterangan. */
    public function getKategoriAttribute(): ?string
    {
        return $this->kategoriKeterangan() ?? ($this->isKeterangan() ? $this->tahap : null);
    }

    /** Label manusiawi untuk kategori dokumen keterangan. */
    public function kategoriLabel(): string
    {
        $kategori = $this->kategoriKeterangan() ?? ($this->isKeterangan() ? $this->tahap : null);
        if (! $kategori) {
            return '';
        }

        $peta = [
            'tor_kak' => 'TOR/KAK',
            'rab' => 'RAB',
            'data_dukung' => 'Data Dukung',
            'dokumen' => 'Data Dukung',
        ];

        return $peta[$kategori] ?? UsulanDokumen::label($kategori);
    }

    /** Accessor untuk label kategori dokumen. */
    public function getKategoriLabelAttribute(): string
    {
        return $this->kategoriLabel();
    }

    /** Accessor nama kategori dokumen. */
    public function getNamaKategoriAttribute(): string
    {
        return $this->kategoriLabel();
    }

    /** Accessor isi catatan keterangan. */
    public function getIsiCatatanAttribute(): ?string
    {
        return $this->catatan;
    }

    public function aksiLabel(): string
    {
        return self::AKSI[$this->aksi] ?? ucfirst($this->aksi);
    }

    /**
     * Query scope untuk memfilter entri log verifikasi (bukan keterangan dokumen, prioritas, buat, kirim).
     */
    public function scopeVerifikasi(Builder $query): Builder
    {
        return $query->whereNotIn('aksi', [
            self::AKSI_KETERANGAN,
            self::AKSI_PRIORITAS,
            'buat',
            'kirim',
            'draft',
        ]);
    }

    /**
     * Query scope untuk memfilter log berdasarkan peran verifikator.
     */
    public function scopeUntukPeran(Builder $query, string $peran): Builder
    {
        $peranKanonik = self::normalisasiPeran($peran) ?? strtolower(trim($peran));

        if ($peranKanonik === User::ROLE_WADIR) {
            return $query->where(function ($q) {
                $q->whereRaw('LOWER(tahap) LIKE ?', ['%wadir%'])
                    ->orWhereHas('user', fn ($u) => $u->whereRaw('LOWER(role) LIKE ?', ['%wadir%']));
            });
        }

        return $query->where(function ($q) use ($peranKanonik) {
            $q->whereRaw('LOWER(tahap) = ?', [$peranKanonik])
                ->orWhereHas('user', fn ($u) => $u->whereRaw('LOWER(role) = ?', [$peranKanonik]));
        });
    }

    /**
     * Alias untuk scopeUntukPeran.
     */
    public function scopePeran(Builder $query, string $peran): Builder
    {
        return $this->scopeUntukPeran($query, $peran);
    }

    /**
     * Memeriksa apakah baris log ini merupakan aksi keputusan verifikasi.
     */
    public function isVerifikasi(): bool
    {
        if ($this->isKeterangan() || $this->isPrioritas()) {
            return false;
        }

        $aksi = strtolower(trim((string) $this->aksi));
        if (in_array($aksi, ['buat', 'kirim', 'draft', 'hapus'], true)) {
            return false;
        }

        return $this->peranVerifikator() !== null
            || in_array($aksi, ['teruskan', 'kembalikan', 'tolak', 'sahkan', 'verifikasi', 'approve', 'reject'], true);
    }

    /**
     * Mendeteksi dan menormalisasi peran verifikator dari baris log (tahap atau user->role).
     */
    public function peranVerifikator(): ?string
    {
        $tahap = strtolower(trim((string) $this->tahap));

        if (str_contains($tahap, 'perencanaan')) {
            return User::ROLE_PERENCANAAN;
        }
        if (str_contains($tahap, 'wadir')) {
            return User::ROLE_WADIR;
        }
        if ($tahap === 'spi') {
            return User::ROLE_SPI;
        }
        if (str_contains($tahap, 'direktur')) {
            return User::ROLE_DIREKTUR;
        }

        if ($this->relationLoaded('user') || $this->user_id) {
            $userRole = strtolower(trim((string) ($this->user?->role ?? '')));
            if (str_contains($userRole, 'perencanaan')) {
                return User::ROLE_PERENCANAAN;
            }
            if (str_contains($userRole, 'wadir')) {
                return User::ROLE_WADIR;
            }
            if ($userRole === 'spi') {
                return User::ROLE_SPI;
            }
            if (str_contains($userRole, 'direktur')) {
                return User::ROLE_DIREKTUR;
            }
        }

        return null;
    }

    /**
     * Label manusia untuk peran verifikator.
     */
    public function peranVerifikatorLabel(): ?string
    {
        $peran = $this->peranVerifikator();

        return self::PERAN_VERIFIKATOR[$peran] ?? null;
    }

    /**
     * Label keputusan kanonik.
     */
    public function keputusanLabel(): string
    {
        $keputusan = KeputusanVerifikasi::dariNilai($this->aksi);
        if ($keputusan !== null) {
            return $keputusan->label();
        }

        return $this->aksiLabel();
    }

    /**
     * Normalisasi string peran verifikator menjadi salah satu nilai peran kanonik.
     */
    public static function normalisasiPeran(?string $peran): ?string
    {
        if ($peran === null) {
            return null;
        }

        $p = strtolower(trim($peran));

        if (str_contains($p, 'perencanaan')) {
            return User::ROLE_PERENCANAAN;
        }
        if (str_contains($p, 'wadir')) {
            return User::ROLE_WADIR;
        }
        if ($p === 'spi') {
            return User::ROLE_SPI;
        }
        if (str_contains($p, 'direktur')) {
            return User::ROLE_DIREKTUR;
        }

        return $p;
    }

    /**
     * Mengelompokkan riwayat catatan verifikasi berdasarkan peran verifikator (Perencanaan, Wadir, SPI, Direktur).
     *
     * @return Collection<string, Collection<int, UsulanLog>>
     */
    public static function kelompokkanCatatanVerifikasi(Usulan|iterable $usulan, bool $hanyaDenganCatatan = false): Collection
    {
        $logs = $usulan instanceof Usulan
            ? ($usulan->relationLoaded('logs') ? $usulan->logs : $usulan->logs()->with('user')->orderBy('id')->get())
            : collect($usulan);

        $kelompok = collect([
            User::ROLE_PERENCANAAN => collect(),
            User::ROLE_WADIR => collect(),
            User::ROLE_SPI => collect(),
            User::ROLE_DIREKTUR => collect(),
        ]);

        foreach ($logs as $log) {
            if (! $log instanceof self || ! $log->isVerifikasi()) {
                continue;
            }

            if ($hanyaDenganCatatan && blank($log->catatan)) {
                continue;
            }

            $peran = $log->peranVerifikator();
            if ($peran !== null && $kelompok->has($peran)) {
                $kelompok[$peran]->push($log);
            }
        }

        return $kelompok;
    }

    /**
     * Helper riwayat catatan verifikasi terkelompok per peran (alias pemisah catatan per peran).
     *
     * @return Collection<string, Collection<int, UsulanLog>>
     */
    public static function riwayatCatatanPerPeran(Usulan|iterable $usulan, bool $hanyaDenganCatatan = false): Collection
    {
        return self::kelompokkanCatatanVerifikasi($usulan, $hanyaDenganCatatan);
    }

    /**
     * Helper pemisah catatan per peran.
     *
     * @return Collection<string, Collection<int, UsulanLog>>
     */
    public static function pemisahCatatanPerPeran(Usulan|iterable $usulan, bool $hanyaDenganCatatan = false): Collection
    {
        return self::kelompokkanCatatanVerifikasi($usulan, $hanyaDenganCatatan);
    }

    /**
     * Alias untuk kelompokkanCatatanVerifikasi.
     *
     * @return Collection<string, Collection<int, UsulanLog>>
     */
    public static function catatanVerifikasiPerPeran(Usulan|iterable $usulan, bool $hanyaDenganCatatan = false): Collection
    {
        return self::kelompokkanCatatanVerifikasi($usulan, $hanyaDenganCatatan);
    }

    /**
     * Alias catatan per peran.
     *
     * @return Collection<string, Collection<int, UsulanLog>>
     */
    public static function catatanPerPeran(Usulan|iterable $usulan, bool $hanyaDenganCatatan = false): Collection
    {
        return self::kelompokkanCatatanVerifikasi($usulan, $hanyaDenganCatatan);
    }

    /**
     * Alias riwayat verifikasi per peran.
     *
     * @return Collection<string, Collection<int, UsulanLog>>
     */
    public static function riwayatVerifikasiPerPeran(Usulan|iterable $usulan, bool $hanyaDenganCatatan = false): Collection
    {
        return self::kelompokkanCatatanVerifikasi($usulan, $hanyaDenganCatatan);
    }

    /**
     * Mengambil riwayat catatan verifikasi untuk peran tertentu.
     *
     * @return Collection<int, UsulanLog>
     */
    public static function catatanVerifikasiPeran(Usulan|iterable $usulan, string $peran, bool $hanyaDenganCatatan = false): Collection
    {
        $kanonik = self::normalisasiPeran($peran);
        $terkelompok = self::kelompokkanCatatanVerifikasi($usulan, $hanyaDenganCatatan);

        return $terkelompok->get($kanonik, collect());
    }

    /**
     * Menyaring riwayat catatan verifikasi, opsional per peran verifikator.
     *
     * @return Collection<int, UsulanLog>
     */
    public static function filterCatatanVerifikasi(Usulan|iterable $usulan, ?string $peran = null, bool $hanyaDenganCatatan = false): Collection
    {
        if ($peran !== null) {
            return self::catatanVerifikasiPeran($usulan, $peran, $hanyaDenganCatatan);
        }

        $logs = $usulan instanceof Usulan
            ? ($usulan->relationLoaded('logs') ? $usulan->logs : $usulan->logs()->with('user')->orderBy('id')->get())
            : collect($usulan);

        return collect($logs)->filter(function ($log) use ($hanyaDenganCatatan) {
            return $log instanceof self
                && $log->isVerifikasi()
                && (! $hanyaDenganCatatan || filled($log->catatan));
        })->values();
    }

    /**
     * Alias untuk filterCatatanVerifikasi.
     *
     * @return Collection<int, UsulanLog>
     */
    public static function riwayatVerifikasi(Usulan|iterable $usulan, ?string $peran = null, bool $hanyaDenganCatatan = false): Collection
    {
        return self::filterCatatanVerifikasi($usulan, $peran, $hanyaDenganCatatan);
    }

    /**
     * Mencatat entri UsulanLog baru secara mandiri untuk aksi verifikasi peran tertentu.
     */
    public static function catatVerifikasi(
        Usulan $usulan,
        User $user,
        string $peran,
        string $aksi,
        string|StatusUsulan|null $statusDari,
        string|StatusUsulan $statusKe,
        ?string $catatan = null,
    ): self {
        $dariValue = $statusDari instanceof StatusUsulan ? $statusDari->value : $statusDari;
        $keValue = $statusKe instanceof StatusUsulan ? $statusKe->value : $statusKe;
        $peranKanonik = self::normalisasiPeran($peran) ?? $peran;

        return self::forceCreate([
            'usulan_id' => $usulan->getKey(),
            'user_id' => $user->getKey(),
            'tahap' => $peranKanonik,
            'aksi' => strtolower(trim($aksi)),
            'status_dari' => $dariValue,
            'status_ke' => $keValue,
            'catatan' => filled($catatan) ? trim((string) $catatan) : null,
            'created_at' => now(),
        ]);
    }

    /**
     * Mengambil rekam jejak keterangan kelengkapan dokumen verifikator untuk sebuah usulan,
     * terpisah dari log perubahan status.
     *
     * @return Collection<int, UsulanLog>
     */
    public static function riwayatKeteranganDokumen(Usulan|iterable $usulan): Collection
    {
        if ($usulan instanceof Usulan) {
            if ($usulan->relationLoaded('logs')) {
                return $usulan->logs
                    ->filter(fn ($log) => $log instanceof self && $log->isKeterangan())
                    ->values();
            }

            return $usulan->logs()
                ->keterangan()
                ->with('user')
                ->orderBy('id')
                ->get();
        }

        return collect($usulan)
            ->filter(fn ($log) => $log instanceof self && $log->isKeterangan())
            ->values();
    }

    /**
     * Alias untuk riwayatKeteranganDokumen.
     *
     * @return Collection<int, UsulanLog>
     */
    public static function riwayatKeterangan(Usulan|iterable $usulan): Collection
    {
        return self::riwayatKeteranganDokumen($usulan);
    }

    /**
     * Alias untuk riwayatKeteranganDokumen.
     *
     * @return Collection<int, UsulanLog>
     */
    public static function keteranganDokumen(Usulan|iterable $usulan): Collection
    {
        return self::riwayatKeteranganDokumen($usulan);
    }

    /**
     * Mengelompokkan keterangan kelengkapan dokumen berdasarkan kategori dokumen.
     *
     * @return Collection<string, UsulanLog>
     */
    public static function kelompokkanKeteranganDokumen(Usulan|iterable $usulan): Collection
    {
        return self::riwayatKeteranganDokumen($usulan)->keyBy(function (UsulanLog $log) {
            return $log->kategoriKeterangan() ?? (string) $log->tahap;
        });
    }

    /**
     * Memetakan kategori dokumen ke isi keterangan (kategori => catatan).
     *
     * @return array<string, string>
     */
    public static function petaKeteranganDokumen(Usulan|iterable $usulan): array
    {
        return self::riwayatKeteranganDokumen($usulan)
            ->pluck('catatan', 'tahap')
            ->filter(fn ($catatan) => filled($catatan))
            ->all();
    }

    /**
     * Memparsing rekam jejak keterangan kelengkapan dokumen verifikator menjadi struktur
     * terformat per kategori dokumen yang siap dirender di view.
     *
     * @return Collection<string, array{kategori: string, label: string, catatan: ?string, isi_catatan: ?string, verifikator: string, user: ?User, created_at: mixed, log: UsulanLog}>
     */
    public static function parsingKeteranganDokumen(Usulan|iterable $usulan): Collection
    {
        return self::riwayatKeteranganDokumen($usulan)->mapWithKeys(function (UsulanLog $log) {
            $kategori = $log->kategoriKeterangan() ?? (string) $log->tahap;

            return [$kategori => [
                'kategori' => $kategori,
                'kategori_label' => $log->kategoriLabel(),
                'label' => $log->kategoriLabel(),
                'catatan' => $log->catatan,
                'isi_catatan' => $log->catatan,
                'verifikator' => $log->user?->nama_lengkap ?: ($log->user?->name ?? 'Verifikator'),
                'user' => $log->user,
                'created_at' => $log->created_at,
                'log' => $log,
            ]];
        });
    }
}
