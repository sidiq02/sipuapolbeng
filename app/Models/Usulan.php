<?php

namespace App\Models;

use App\Enums\PrioritasUsulan;
use App\Enums\StatusUsulan;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

class Usulan extends Model
{
    use SoftDeletes;

    /** Field langkah 1 yang wajib terisi sebelum usulan dikirim. */
    public const WAJIB_INFO = [
        'program' => 'Program',
        'hasil' => 'Hasil (outcome)',
        'judul_kegiatan' => 'Nama/judul kegiatan',
        'jenis_output' => 'Jenis output',
        'volume_output' => 'Volume output',
        'satuan_output' => 'Satuan output',
        'waktu_mulai' => 'Waktu mulai',
        'waktu_selesai' => 'Waktu selesai',
    ];

    /** Field KAK/TOR (langkah 2) yang wajib terisi sebelum usulan dikirim. */
    public const WAJIB_KAK = [
        'dasar_hukum' => 'Dasar hukum',
        'latar_belakang' => 'Latar belakang',
        'tujuan' => 'Tujuan',
        'penerima_manfaat' => 'Penerima manfaat',
        'metode_pelaksanaan' => 'Metode pelaksanaan',
        'uraian_kebutuhan' => 'Uraian kebutuhan',
    ];

    /** Tingkat prioritas (US-20) => warna badge. */
    public const PRIORITAS = [
        'Tinggi' => 'red',
        'Sedang' => 'amber',
        'Rendah' => 'slate',
    ];

    /** Kode bidang Wakil Direktur */
    public const WADIR_I = 'wadir_1';
    public const WADIR_II = 'wadir_2';
    public const WADIR_III = 'wadir_3';

    /** Label nama tampilan per bidang Wakil Direktur */
    public const LABEL_WADIR = [
        self::WADIR_I => 'Wadir I (Bidang Akademik)',
        self::WADIR_II => 'Wadir II (Bidang Umum dan Keuangan)',
        self::WADIR_III => 'Wadir III (Bidang Kemahasiswaan dan Kerjasama)',
    ];

    protected $fillable = [
        'status', 'prioritas', 'prioritas_dinilai_oleh', 'prioritas_dinilai_pada',
        'prioritas_skor_k1', 'prioritas_skor_k2', 'prioritas_skor_k3', 'prioritas_skor_k4', 'prioritas_skor_k5',
        'prioritas_skor_total',
        'program', 'hasil', 'judul_kegiatan', 'jenis_output', 'volume_output', 'satuan_output',
        'waktu_mulai', 'waktu_selesai',
        'dasar_hukum', 'latar_belakang', 'tujuan', 'penerima_manfaat', 'metode_pelaksanaan', 'uraian_kebutuhan',
    ];

    /**
     * Kolom status/prioritas dapat berisi nilai lama yang tidak baku (mis.
     * "Tinggi" atau "Di Wadir"). Cast enum bawaan akan melempar ValueError,
     * sehingga keduanya memakai cast toleran di bawah ini: nilai yang tidak
     * dikenali dibaca sebagai null, bukan exception.
     */
    protected $casts = [
        'status' => CastStatusUsulan::class,
        'prioritas' => CastPrioritasUsulan::class,
        'prioritas_dinilai_pada' => 'datetime',
        'prioritas_skor_k1' => 'integer',
        'prioritas_skor_k2' => 'integer',
        'prioritas_skor_k3' => 'integer',
        'prioritas_skor_k4' => 'integer',
        'prioritas_skor_k5' => 'integer',
        'prioritas_skor_total' => 'decimal:2',
        'waktu_mulai' => 'date',
        'waktu_selesai' => 'date',
        'volume_output' => 'decimal:2',
        'total_rab' => 'decimal:2',
        'submitted_at' => 'datetime',
    ];

    protected $attributes = [
        'status' => 'draft',
        'total_rab' => 0,
    ];

    // ---------- Relasi ----------

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function tahun(): BelongsTo
    {
        return $this->belongsTo(Tahun::class);
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Pengguna Perencanaan yang menetapkan prioritas (US-20, US-27). */
    public function penilaiPrioritas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prioritas_dinilai_oleh');
    }

    /**
     * Skor penilaian prioritas K1–K5 beserta total skor terbobot.
     *
     * Nilai yang belum pernah dinilai dikembalikan sebagai null sehingga form
     * penilaian dapat membedakan kriteria kosong dari skor yang tersimpan.
     *
     * @return array{skor: array<string, ?int>, total: ?float}
     */
    public function skorPrioritas(): array
    {
        $skor = [];

        foreach (['K1', 'K2', 'K3', 'K4', 'K5'] as $kode) {
            $kolom = 'prioritas_skor_'.strtolower($kode);
            $skor[$kode] = $this->{$kolom} !== null ? (int) $this->{$kolom} : null;
        }

        return [
            'skor' => $skor,
            'total' => $this->prioritas_skor_total !== null ? (float) $this->prioritas_skor_total : null,
        ];
    }

    /** Label tingkat prioritas, mis. "Prioritas Tinggi". */
    protected function labelPrioritas(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->prioritas?->label());
    }

    public function rabItems(): HasMany
    {
        return $this->hasMany(RabItem::class)->orderBy('urutan')->orderBy('id');
    }

    public function dokumens(): HasMany
    {
        return $this->hasMany(UsulanDokumen::class)->latest();
    }

    public function ikus(): BelongsToMany
    {
        return $this->belongsToMany(Iku::class)->orderBy('kode_iku');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(UsulanLog::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * Relasi log khusus keterangan kelengkapan dokumen verifikator (aksi 'keterangan').
     */
    public function keteranganDokumenLogs(): HasMany
    {
        return $this->hasMany(UsulanLog::class)
            ->where('aksi', UsulanLog::AKSI_KETERANGAN)
            ->orderBy('id');
    }

    /**
     * Alias relasi keterangan kelengkapan dokumen.
     */
    public function keteranganDokumen(): HasMany
    {
        return $this->keteranganDokumenLogs();
    }

    /**
     * Alias relasi log keterangan kelengkapan dokumen.
     */
    public function logsKeterangan(): HasMany
    {
        return $this->keteranganDokumenLogs();
    }

    /**
     * Relasi log khusus perubahan status usulan (mengecualikan keterangan dokumen dan prioritas).
     */
    public function statusLogs(): HasMany
    {
        return $this->hasMany(UsulanLog::class)
            ->whereNotIn('aksi', [UsulanLog::AKSI_KETERANGAN, UsulanLog::AKSI_PRIORITAS])
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /**
     * Rekam jejak keterangan kelengkapan dokumen verifikator (aksi 'keterangan')
     * yang terpisah dari log perubahan status.
     *
     * @return Collection<int, UsulanLog>
     */
    public function riwayatKeteranganDokumen(): Collection
    {
        return UsulanLog::riwayatKeteranganDokumen($this);
    }

    /**
     * Alias riwayat keterangan dokumen verifikator.
     *
     * @return Collection<int, UsulanLog>
     */
    public function riwayatKeterangan(): Collection
    {
        return $this->riwayatKeteranganDokumen();
    }

    /**
     * Alias riwayat keterangan kelengkapan dokumen.
     *
     * @return Collection<int, UsulanLog>
     */
    public function keteranganKelengkapanDokumen(): Collection
    {
        return $this->riwayatKeteranganDokumen();
    }

    /**
     * Keterangan kelengkapan dokumen terkelompok per kategori dokumen.
     *
     * @return Collection<string, UsulanLog>
     */
    public function kelompokkanKeteranganDokumen(): Collection
    {
        return UsulanLog::kelompokkanKeteranganDokumen($this);
    }

    /**
     * Pemetaan kategori dokumen => isi catatan verifikator.
     *
     * @return array<string, string>
     */
    public function petaKeteranganDokumen(): array
    {
        return UsulanLog::petaKeteranganDokumen($this);
    }

    /**
     * Data keterangan kelengkapan dokumen terparsing rapi per kategori dokumen.
     *
     * @return Collection<string, array>
     */
    public function parsingKeteranganDokumen(): Collection
    {
        return UsulanLog::parsingKeteranganDokumen($this);
    }

    /**
     * Rekam jejak perubahan status usulan (terpisah dari keterangan dokumen dan prioritas).
     *
     * @return Collection<int, UsulanLog>
     */
    public function riwayatPerubahanStatus(): Collection
    {
        if ($this->relationLoaded('logs')) {
            return $this->logs
                ->filter(fn (UsulanLog $log) => ! $log->isKeterangan() && ! $log->isPrioritas())
                ->values();
        }

        return $this->statusLogs()->with('user')->get();
    }

    /**
     * Alias riwayat perubahan status usulan.
     *
     * @return Collection<int, UsulanLog>
     */
    public function logsPerubahanStatus(): Collection
    {
        return $this->riwayatPerubahanStatus();
    }

    // ---------- Scope ----------

    public function scopeMilikUnit(Builder $query, ?int $unitId): Builder
    {
        return $query->where('unit_id', $unitId);
    }

    /** Batasi query pada usulan yang memakai periode tahun anggaran aktif. */
    public function scopeTahunAktif(Builder $query): Builder
    {
        return $query->whereHas('tahun', fn (Builder $q) => $q->where('status', true));
    }

    // ---------- Aturan ----------

    public function isEditable(): bool
    {
        return $this->status?->isEditable() ?? false;
    }

    /** Apakah usulan berstatus Draft. */
    public function isDraft(): bool
    {
        $status = StatusUsulan::dariNilai($this->getRawOriginal('status')) ?? $this->status;

        return $status === StatusUsulan::Draft;
    }

    /** Apakah usulan berstatus Perlu Perbaikan. */
    public function isPerluPerbaikan(): bool
    {
        $status = StatusUsulan::dariNilai($this->getRawOriginal('status')) ?? $this->status;

        return $status === StatusUsulan::PerluPerbaikan;
    }

    /** Apakah usulan berstatus Diajukan. */
    public function isDiajukan(): bool
    {
        $status = StatusUsulan::dariNilai($this->getRawOriginal('status')) ?? $this->status;

        return $status === StatusUsulan::Diajukan;
    }

    /**
     * Memeriksa apakah usulan dapat dikirim atau dikirim ulang.
     * Menerima usulan berstatus Draft maupun Perlu Perbaikan.
     */
    public function bisaDikirim(): bool
    {
        $status = StatusUsulan::dariNilai($this->getRawOriginal('status')) ?? $this->status;

        return in_array($status, [StatusUsulan::Draft, StatusUsulan::PerluPerbaikan], true);
    }

    /** Alias bisaDikirim(). */
    public function canSubmit(): bool
    {
        return $this->bisaDikirim();
    }

    /** Alias bisaDikirim(). */
    public function isSubmittable(): bool
    {
        return $this->bisaDikirim();
    }

    /** Memeriksa apakah usulan berstatus Perlu Perbaikan dan dapat dikirim ulang. */
    public function bisaDikirimUlang(): bool
    {
        return $this->isPerluPerbaikan();
    }

    /**
     * Helper transisi status usulan menjadi Diajukan saat dikirim atau dikirim ulang.
     */
    public function transisiKeDiajukan(?User $user = null, ?string $catatan = null): self
    {
        $dari = StatusUsulan::dariNilai($this->getRawOriginal('status')) ?? $this->status;
        $this->status = StatusUsulan::Diajukan;
        $this->submitted_at = now();
        $this->save();

        if ($user) {
            $isKirimUlang = $dari === StatusUsulan::PerluPerbaikan;
            $catatanLog = $catatan ?? ($isKirimUlang ? 'Dikirim ulang setelah perbaikan.' : null);

            $this->logs()->forceCreate([
                'user_id' => $user->id,
                'tahap' => 'pengusul',
                'aksi' => 'kirim',
                'status_dari' => $dari instanceof StatusUsulan ? $dari->value : (string) $dari,
                'status_ke' => StatusUsulan::Diajukan->value,
                'catatan' => blank($catatanLog) ? null : trim($catatanLog),
                'created_at' => now(),
            ]);
        }

        return $this;
    }

    /** Kirim ulang usulan berstatus Perlu Perbaikan. */
    public function kirimUlang(?User $user = null, ?string $catatan = null): self
    {
        return $this->transisiKeDiajukan($user, $catatan ?? 'Dikirim ulang setelah perbaikan.');
    }

    /** Apakah usulan terikat pada periode tahun anggaran yang aktif. */
    public function tahunAktif(): bool
    {
        return $this->tahun?->status === true;
    }

    /** Hitung ulang total RAB dari item. */
    public function hitungTotalRab(): void
    {
        $this->total_rab = $this->rabItems()->sum('jumlah');
        $this->saveQuietly();
    }

    /**
     * Sinkronkan kolom total_rab dengan akumulasi volume × harga satuan seluruh
     * item RAB yang tersimpan. Bernilai 0 bila usulan belum punya item, sehingga
     * menyimpan draft RAB kosong tetap memperbarui total.
     */
    public function syncTotalRab(): void
    {
        $this->load('rabItems');

        $this->total_rab = $this->rabItems
            ->sum(fn (RabItem $item) => (float) $item->volume * (float) $item->harga_satuan);

        $this->saveQuietly();
    }

    /**
     * Daftar syarat kelengkapan sebelum dikirim (US-13, US-16).
     *
     * @return list<array{label: string, ok: bool, step: string, detail: ?string}>
     */
    public function kelengkapan(): array
    {
        $kosong = fn (array $fields) => collect($fields)->filter(fn ($label, $f) => blank($this->{$f}))->values()->all();

        $info = $kosong(self::WAJIB_INFO);
        $kak = $kosong(self::WAJIB_KAK);
        $tanggalValid = ! $this->waktu_mulai || ! $this->waktu_selesai || $this->waktu_selesai->gte($this->waktu_mulai);
        $jumlahRab = $this->rabItems()->count();
        $jumlahIku = $this->ikus()->count();
        $jumlahDok = $this->dokumens()->count();

        return [
            ['label' => 'Informasi kegiatan', 'ok' => $info === [] && $tanggalValid, 'step' => 'info',
                'detail' => $info ? 'Belum diisi: '.implode(', ', $info) : (! $tanggalValid ? 'Waktu selesai sebelum waktu mulai' : null)],
            ['label' => 'Keterkaitan IKU', 'ok' => $jumlahIku > 0, 'step' => 'iku', 'detail' => null],
            ['label' => 'KAK/TOR', 'ok' => $kak === [], 'step' => 'kak',
                'detail' => $kak ? 'Belum diisi: '.implode(', ', $kak) : null],
            ['label' => 'Rencana anggaran', 'ok' => $jumlahRab > 0 && $this->total_rab > 0, 'step' => 'rab',
                'detail' => $jumlahRab ? null : 'Belum ada item RAB'],
            ['label' => 'Data dukung & kirim', 'ok' => $jumlahDok > 0, 'step' => 'dokumen', 'detail' => null],
        ];
    }

    public function isLengkap(): bool
    {
        return collect($this->kelengkapan())->every('ok');
    }

    /** Nomor otomatis: USL/2026/TI/0001 (urut per unit per tahun). */
    public static function nomorBaru(Unit $unit, Tahun $tahun): string
    {
        return DB::transaction(function () use ($unit, $tahun) {
            $prefix = "USL/{$tahun->tahun}/{$unit->unit_id}/";
            $last = static::withTrashed()->where('nomor', 'like', $prefix.'%')->lockForUpdate()->max('nomor');
            $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

            return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        });
    }

    // ---------- Alur Verifikasi Multi-Wadir & Penentuan Status ----------

    /**
     * Menentukan kode Wadir bidang yang membidangi unit kerja pengusul.
     *
     * - Wadir I (Bidang Akademik): Jurusan (TI, KPL, TE, ADM, TM, KMR, BHS, TS),
     *   P4MP, UPA Perpustakaan (UPPS), UPA Uji Kompetensi (UPUJ).
     * - Wadir II (Bidang Umum & Keuangan): Bagian (PRC / Bagian Perencanaan),
     *   UPA Komputer & Jaringan (UPKJ), UPA Perawatan & Perbaikan (UPPP).
     * - Wadir III (Bidang Kemahasiswaan & Kerjasama): P3M, Senat (SNT),
     *   unit kemahasiswaan, alumni, kerjasama, dan riset.
     *
     * @return string self::WADIR_I | self::WADIR_II | self::WADIR_III
     */
    public function wadirBidang(): string
    {
        $unit = $this->relationLoaded('unit') ? $this->unit : $this->unit()->first();

        if (! $unit) {
            return self::WADIR_I;
        }

        // Prioritaskan konfigurasi wadir_bidang dari relasi unit kerja
        if (! empty($unit->wadir_bidang)) {
            return $unit->wadir_bidang;
        }

        $unitId = strtoupper(trim((string) $unit->unit_id));
        $jenis = trim((string) $unit->jenis);
        $nama = strtolower(trim((string) $unit->nama_unit));

        // Wadir III: Kemahasiswaan, Kerjasama, Riset / P3M, Senat
        if (in_array($unitId, ['P3M', 'SNT'], true)
            || str_contains($nama, 'kemahasiswaan')
            || str_contains($nama, 'alumni')
            || str_contains($nama, 'kerjasama')
            || str_contains($nama, 'penelitian')
            || str_contains($nama, 'pengabdian')
            || str_contains($nama, 'senat')) {
            return self::WADIR_III;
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
            return self::WADIR_II;
        }

        // Wadir I: Akademik, Kurikulum, Pembelajaran, Penjaminan Mutu, Perpustakaan, Jurusan
        return self::WADIR_I;
    }

    /**
     * Label nama tampilan Wadir bidang unit kerja pengusul.
     */
    public function wadirBidangLabel(): string
    {
        $wadir = $this->wadirBidang();

        return self::LABEL_WADIR[$wadir] ?? 'Wadir Bidang Terkait';
    }

    /**
     * Menentukan tujuan verifikator berikutnya untuk usulan ini.
     *
     * - Dari Perencanaan: dialihkan ke Wadir bidang unit kerja pengusul.
     * - Dari Wadir I atau Wadir III: dialihkan ke Wadir II (belum ke SPI).
     * - Dari Wadir II: dialihkan ke SPI.
     * - Dari SPI: dialihkan ke Direktur.
     */
    public function tujuanVerifikator(?string $tahap = null, ?User $user = null): string
    {
        $statusKanonik = StatusUsulan::dariNilai($this->getRawOriginal('status'))?->value
            ?? (string) $this->getRawOriginal('status');

        $tahapAktif = $tahap ?? $this->status?->tahapVerifikasi();

        if ($tahapAktif === User::ROLE_PERENCANAAN || $statusKanonik === StatusUsulan::Diajukan->value) {
            return $this->wadirBidang();
        }

        if ($tahapAktif === User::ROLE_WADIR || $statusKanonik === StatusUsulan::DiWadir->value) {
            $bidangUser = $user ? self::identifikasiBidangWadir($user) : null;

            if ($bidangUser === self::WADIR_II) {
                return User::ROLE_SPI;
            }

            if (in_array($bidangUser, [self::WADIR_I, self::WADIR_III], true)) {
                return self::WADIR_II;
            }

            $wadirBidangAsal = $this->wadirBidang();

            if ($wadirBidangAsal === self::WADIR_II) {
                return User::ROLE_SPI;
            }

            // Cek apakah sudah pernah ditelaah oleh Wadir I / Wadir III
            $sudahDitelaahWadirBidang = $this->logs()
                ->where('tahap', User::ROLE_WADIR)
                ->whereIn('aksi', ['teruskan', 'disetujui'])
                ->when($this->submitted_at, fn ($q) => $q->where('created_at', '>=', $this->submitted_at))
                ->exists();

            if ($sudahDitelaahWadirBidang) {
                return User::ROLE_SPI;
            }

            return self::WADIR_II;
        }

        if ($tahapAktif === User::ROLE_SPI || $statusKanonik === StatusUsulan::DiSpi->value) {
            return User::ROLE_DIREKTUR;
        }

        return $this->wadirBidang();
    }

    /**
     * Alias method penentuan tujuan verifikator.
     */
    public function verifikatorTujuan(?string $tahap = null, ?User $user = null): string
    {
        return $this->tujuanVerifikator($tahap, $user);
    }

    /**
     * Method penentuan status berikutnya berdasarkan aksi verifikasi dan tahap alur.
     */
    public function penentuanStatus(string $aksi = 'teruskan', ?User $user = null): StatusUsulan
    {
        if (in_array($aksi, ['kembalikan', 'perbaikan'], true)) {
            return StatusUsulan::PerluPerbaikan;
        }

        if (in_array($aksi, ['tolak'], true)) {
            return StatusUsulan::Ditolak;
        }

        if (in_array($aksi, ['sahkan'], true)) {
            return StatusUsulan::Disahkan;
        }

        if (in_array($aksi, ['kirim', 'ajukan', 'kirim_ulang'], true)) {
            return StatusUsulan::Diajukan;
        }

        $statusSaatIni = StatusUsulan::dariNilai($this->getRawOriginal('status'));

        if ($statusSaatIni === StatusUsulan::Draft || $statusSaatIni === StatusUsulan::PerluPerbaikan) {
            return StatusUsulan::Diajukan;
        }

        if ($statusSaatIni === StatusUsulan::Diajukan) {
            // Perencanaan meneruskan: dialihkan ke verifikasi Wadir
            return StatusUsulan::DiWadir;
        }

        if ($statusSaatIni === StatusUsulan::DiWadir) {
            $tujuan = $this->tujuanVerifikator(User::ROLE_WADIR, $user);

            if ($tujuan === User::ROLE_SPI) {
                return StatusUsulan::DiSpi;
            }

            // Wadir I atau Wadir III meneruskan ke Wadir II: status tetap DiWadir
            return StatusUsulan::DiWadir;
        }

        if ($statusSaatIni === StatusUsulan::DiSpi) {
            return StatusUsulan::DiDirektur;
        }

        return StatusUsulan::DiWadir;
    }

    /**
     * Alias method penentuan status.
     */
    public function statusTujuan(string $aksi = 'teruskan', ?User $user = null): StatusUsulan
    {
        return $this->penentuanStatus($aksi, $user);
    }

    /**
     * Alias method status berikutnya.
     */
    public function statusBerikutnya(string $aksi = 'teruskan', ?User $user = null): StatusUsulan
    {
        return $this->penentuanStatus($aksi, $user);
    }

    /**
     * Mengidentifikasi bidang Wadir dari akun User: 'wadir_1' | 'wadir_2' | 'wadir_3' | null.
     */
    public static function identifikasiBidangWadir(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        if (! empty($user->wadir_bidang)) {
            $wb = strtolower(trim((string) $user->wadir_bidang));
            if (in_array($wb, ['1', 'i', self::WADIR_I, 'wadir_i', 'wadir1'], true)) {
                return self::WADIR_I;
            }
            if (in_array($wb, ['2', 'ii', self::WADIR_II, 'wadir_ii', 'wadir2'], true)) {
                return self::WADIR_II;
            }
            if (in_array($wb, ['3', 'iii', self::WADIR_III, 'wadir_iii', 'wadir3'], true)) {
                return self::WADIR_III;
            }
        }

        if (! empty($user->bidang)) {
            $b = strtolower(trim((string) $user->bidang));
            if (in_array($b, ['1', 'i', self::WADIR_I, 'wadir_i', 'wadir1'], true)) {
                return self::WADIR_I;
            }
            if (in_array($b, ['2', 'ii', self::WADIR_II, 'wadir_ii', 'wadir2'], true)) {
                return self::WADIR_II;
            }
            if (in_array($b, ['3', 'iii', self::WADIR_III, 'wadir_iii', 'wadir3'], true)) {
                return self::WADIR_III;
            }
        }

        $role = strtolower(trim((string) $user->role));
        $jabatan = strtolower(trim((string) $user->jabatan));
        $name = strtolower(trim((string) $user->name));
        $email = strtolower(trim((string) $user->email));

        $teks = "{$role} {$jabatan} {$name} {$email}";

        // Cek Wadir 3 / III / Kemahasiswaan / Kerjasama terlebih dahulu (menghindari substring collision)
        if (in_array($role, ['wadir_3', 'wadir_iii', 'wadir3'], true)
            || preg_match('/\b(wadir|wakil\s+direktur)[\s_.\-]*(iii|3)\b/i', $teks)
            || str_contains($email, 'wadir3')
            || str_contains($email, 'wadir_3')
            || str_contains($email, 'wadir.3')
            || str_contains($email, 'wadir-3')
            || str_contains($email, 'wadir-iii')
            || str_contains($jabatan, 'kemahasiswaan')
            || str_contains($jabatan, 'kerjasama')) {
            return self::WADIR_III;
        }

        // Cek Wadir 2 / II / Keuangan / Umum
        if (in_array($role, ['wadir_2', 'wadir_ii', 'wadir2'], true)
            || preg_match('/\b(wadir|wakil\s+direktur)[\s_.\-]*(ii|2)\b/i', $teks)
            || str_contains($email, 'wadir2')
            || str_contains($email, 'wadir_2')
            || str_contains($email, 'wadir.2')
            || str_contains($email, 'wadir-2')
            || str_contains($email, 'wadir-ii')
            || str_contains($jabatan, 'keuangan')
            || str_contains($jabatan, 'umum')
            || str_contains($jabatan, 'sarana')) {
            return self::WADIR_II;
        }

        // Cek Wadir 1 / I / Akademik
        if (in_array($role, ['wadir_1', 'wadir_i', 'wadir1'], true)
            || preg_match('/\b(wadir|wakil\s+direktur)[\s_.\-]*(i|1)\b/i', $teks)
            || str_contains($email, 'wadir1')
            || str_contains($email, 'wadir_1')
            || str_contains($email, 'wadir.1')
            || str_contains($email, 'wadir-1')
            || str_contains($email, 'wadir-i')
            || str_contains($jabatan, 'akademik')
            || str_contains($jabatan, 'pembelajaran')) {
            return self::WADIR_I;
        }

        return null;
    }

    /**
     * Memeriksa apakah usulan ini sedang berada di antrean verifikasi Wadir pengguna.
     */
    public function masukAntreanWadir(?User $user = null): bool
    {
        $status = StatusUsulan::dariNilai($this->getRawOriginal('status'));

        if ($status !== StatusUsulan::DiWadir) {
            return false;
        }

        if (! $user) {
            return true;
        }

        $bidangUser = self::identifikasiBidangWadir($user);

        // Jika pengguna adalah wadir umum tanpa bidang spesifik, dapat memproses semua
        if ($bidangUser === null) {
            return true;
        }

        $wadirBidangUsulan = $this->wadirBidang();

        // Usulan dari unit kerja Wadir II
        if ($wadirBidangUsulan === self::WADIR_II) {
            return $bidangUser === self::WADIR_II;
        }

        // Usulan dari Wadir I atau Wadir III
        $pernahDiteruskanWadirBidang = $this->logs()
            ->where('tahap', User::ROLE_WADIR)
            ->whereIn('aksi', ['teruskan', 'disetujui'])
            ->when($this->submitted_at, fn ($q) => $q->where('created_at', '>=', $this->submitted_at))
            ->exists();

        if (! $pernahDiteruskanWadirBidang) {
            // Menunggu verifikasi Wadir bidang asal
            return $bidangUser === $wadirBidangUsulan;
        }

        // Sudah diverifikasi Wadir bidang asal, sekarang antrean Wadir II
        return $bidangUser === self::WADIR_II;
    }

    /**
     * Scope untuk menyaring usulan berdasarkan bidang Wadir pembina unit kerja (Task 1: wadir_bidang).
     */
    public function scopeWadirBidang(Builder $query, string $bidang): Builder
    {
        return $query->whereHas('unit', function (Builder $uq) use ($bidang) {
            $uq->where('wadir_bidang', $bidang);
        });
    }

    /**
     * Scope untuk menyaring usulan pada antrean Wadir sesuai bidang pengguna
     * berdasarkan wadir_bidang dari relasi unit.
     */
    public function scopeUntukWadir(Builder $query, ?User $user = null): Builder
    {
        if (! $user) {
            return $query;
        }

        $bidang = self::identifikasiBidangWadir($user);

        if ($bidang === null) {
            return $query;
        }

        $hasCol = \Illuminate\Support\Facades\Schema::hasColumn('units', 'wadir_bidang');

        if ($bidang === self::WADIR_I) {
            return $query->whereHas('unit', function (Builder $uq) use ($hasCol) {
                if ($hasCol) {
                    $uq->where('wadir_bidang', self::WADIR_I)
                        ->orWhere(function (Builder $fb) {
                            $fb->whereNull('wadir_bidang')
                                ->where(function (Builder $sub) {
                                    $sub->where('jenis', 'Jurusan')
                                        ->orWhereIn('unit_id', ['TI', 'KPL', 'TE', 'ADM', 'TM', 'KMR', 'BHS', 'TS', 'P4MP', 'UPPS', 'UPUJ'])
                                        ->orWhere('nama_unit', 'like', '%akademik%')
                                        ->orWhere('nama_unit', 'like', '%pembelajaran%')
                                        ->orWhere('nama_unit', 'like', '%mutu%')
                                        ->orWhere('nama_unit', 'like', '%perpustakaan%')
                                        ->orWhere('nama_unit', 'like', '%kompetensi%');
                                });
                        });
                } else {
                    $uq->where('jenis', 'Jurusan')
                        ->orWhereIn('unit_id', ['TI', 'KPL', 'TE', 'ADM', 'TM', 'KMR', 'BHS', 'TS', 'P4MP', 'UPPS', 'UPUJ'])
                        ->orWhere('nama_unit', 'like', '%akademik%')
                        ->orWhere('nama_unit', 'like', '%pembelajaran%')
                        ->orWhere('nama_unit', 'like', '%mutu%')
                        ->orWhere('nama_unit', 'like', '%perpustakaan%')
                        ->orWhere('nama_unit', 'like', '%kompetensi%');
                }
            })->whereDoesntHave('logs', function (Builder $lq) {
                $lq->where('tahap', User::ROLE_WADIR)->whereIn('aksi', ['teruskan', 'disetujui']);
            });
        }

        if ($bidang === self::WADIR_III) {
            return $query->whereHas('unit', function (Builder $uq) use ($hasCol) {
                if ($hasCol) {
                    $uq->where('wadir_bidang', self::WADIR_III)
                        ->orWhere(function (Builder $fb) {
                            $fb->whereNull('wadir_bidang')
                                ->where(function (Builder $sub) {
                                    $sub->whereIn('unit_id', ['P3M', 'SNT'])
                                        ->orWhere('nama_unit', 'like', '%kemahasiswaan%')
                                        ->orWhere('nama_unit', 'like', '%penelitian%')
                                        ->orWhere('nama_unit', 'like', '%pengabdian%')
                                        ->orWhere('nama_unit', 'like', '%alumni%')
                                        ->orWhere('nama_unit', 'like', '%kerjasama%')
                                        ->orWhere('nama_unit', 'like', '%senat%');
                                });
                        });
                } else {
                    $uq->whereIn('unit_id', ['P3M', 'SNT'])
                        ->orWhere('nama_unit', 'like', '%kemahasiswaan%')
                        ->orWhere('nama_unit', 'like', '%penelitian%')
                        ->orWhere('nama_unit', 'like', '%pengabdian%')
                        ->orWhere('nama_unit', 'like', '%alumni%')
                        ->orWhere('nama_unit', 'like', '%kerjasama%')
                        ->orWhere('nama_unit', 'like', '%senat%');
                }
            })->whereDoesntHave('logs', function (Builder $lq) {
                $lq->where('tahap', User::ROLE_WADIR)->whereIn('aksi', ['teruskan', 'disetujui']);
            });
        }

        if ($bidang === self::WADIR_II) {
            return $query->where(function (Builder $sub) use ($hasCol) {
                // Unit Wadir II sendiri berdasarkan wadir_bidang (atau fallback)
                $sub->whereHas('unit', function (Builder $uq) use ($hasCol) {
                    if ($hasCol) {
                        $uq->where('wadir_bidang', self::WADIR_II)
                            ->orWhere(function (Builder $fb) {
                                $fb->whereNull('wadir_bidang')
                                    ->where(function (Builder $sub2) {
                                        $sub2->where('jenis', 'Bagian')
                                            ->orWhereIn('unit_id', ['PRC', 'UPKJ', 'UPPP'])
                                            ->orWhere('nama_unit', 'like', '%perencanaan%')
                                            ->orWhere('nama_unit', 'like', '%keuangan%')
                                            ->orWhere('nama_unit', 'like', '%kepegawaian%')
                                            ->orWhere('nama_unit', 'like', '%umum%')
                                            ->orWhere('nama_unit', 'like', '%sarana%')
                                            ->orWhere('nama_unit', 'like', '%perawatan%')
                                            ->orWhere('nama_unit', 'like', '%komputer%');
                                    });
                            });
                    } else {
                        $uq->where('jenis', 'Bagian')
                            ->orWhereIn('unit_id', ['PRC', 'UPKJ', 'UPPP'])
                            ->orWhere('nama_unit', 'like', '%perencanaan%')
                            ->orWhere('nama_unit', 'like', '%keuangan%')
                            ->orWhere('nama_unit', 'like', '%kepegawaian%')
                            ->orWhere('nama_unit', 'like', '%umum%')
                            ->orWhere('nama_unit', 'like', '%sarana%')
                            ->orWhere('nama_unit', 'like', '%perawatan%')
                            ->orWhere('nama_unit', 'like', '%komputer%');
                    }
                })
                // ATAU usulan dari Wadir I / Wadir III yang sudah diteruskan
                ->orWhere(function (Builder $sub2) {
                    $sub2->whereHas('logs', function (Builder $lq) {
                        $lq->where('tahap', User::ROLE_WADIR)->whereIn('aksi', ['teruskan', 'disetujui']);
                    });
                });
            });
        }

        return $query;
    }

    /**
     * Scope antrean verifikator umum.
     */
    public function scopeAntreanVerifikator(Builder $query, User $user): Builder
    {
        if ($user->hasRole(User::ROLE_WADIR) || str_starts_with($user->role, 'wadir')) {
            return $this->scopeUntukWadir($query, $user);
        }

        return $query;
    }
}

/**
 * Cast toleran untuk kolom usulans.status.
 *
 * Menerima nilai enum valid, nilai kanonik ("draft"), maupun nilai lama
 * ("Di Wadir"). Nilai yang tidak dikenali dibaca sebagai null sehingga akses
 * atribut tidak pernah melempar ValueError.
 */
class CastStatusUsulan implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?StatusUsulan
    {
        $status = StatusUsulan::dariNilai($value);

        if ($status === null && is_string($value)) {
            $normal = strtolower(preg_replace('/[\s\-]+/', '_', trim($value)));
            if (in_array($normal, ['di_wadir_1', 'di_wadir_2', 'di_wadir_3', 'di_wadir_i', 'di_wadir_ii', 'di_wadir_iii'], true)) {
                return StatusUsulan::DiWadir;
            }
        }

        return $status;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof StatusUsulan) {
            return $value->value;
        }

        $status = StatusUsulan::dariNilai($value);

        if ($status === null) {
            $normal = strtolower(preg_replace('/[\s\-]+/', '_', trim((string) $value)));
            if (in_array($normal, ['di_wadir_1', 'di_wadir_2', 'di_wadir_3', 'di_wadir_i', 'di_wadir_ii', 'di_wadir_iii'], true)) {
                return StatusUsulan::DiWadir->value;
            }

            throw new LogicException("Nilai status usulan tidak valid: ".(is_scalar($value) ? (string) $value : get_debug_type($value)));
        }

        return $status->value;
    }
}

/**
 * Cast toleran untuk kolom usulans.prioritas.
 *
 * Menerima nilai enum valid, nilai kanonik ("tinggi"), maupun nama lama
 * ("Tinggi"). Nilai kosong/tak dikenal dibaca sebagai null, bukan ValueError.
 */
class CastPrioritasUsulan implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?PrioritasUsulan
    {
        return PrioritasUsulan::dariNilai($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof PrioritasUsulan) {
            return $value->value;
        }

        $prioritas = PrioritasUsulan::dariNilai($value);

        if ($prioritas === null) {
            throw new LogicException("Nilai prioritas usulan tidak valid: ".(is_scalar($value) ? (string) $value : get_debug_type($value)));
        }

        return $prioritas->value;
    }
}
