<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class UsulanDokumen extends Model
{
    public const KATEGORI = [
        'harga_referensi' => 'Referensi Harga / Penawaran / Kwitansi / E-catalog / RAB Detail, HPS',
        'data_dukung_lain' => 'Data Dukung Lainnya',
        'tanpa_referensi' => 'Referensi Sesuai SBM Secara Keseluruhan / Tidak Memiliki Referensi',
    ];

    public const KATEGORI_TANPA_REFERENSI = 'tanpa_referensi';

    public const KATEGORI_LAMA = [
        'referensi_harga' => 'harga_referensi',
        'kak_ttd' => 'data_dukung_lain',
        'lainnya' => 'data_dukung_lain',
    ];

    /** Penanda internal pada kolom nama_asli untuk catatan kategori tanpa file. */
    public const PENANDA_KATEGORI = '[kategori]';

    /** Awalan nama_asli untuk catatan kategori yang dikunci sebelum unggah (tidak tampil sebagai berkas). */
    public const AWALAN_CATATAN = self::PENANDA_KATEGORI;

    protected $fillable = ['usulan_id', 'kategori', 'nama_asli', 'path', 'ukuran', 'uploaded_by'];

    public function usulan(): BelongsTo
    {
        return $this->belongsTo(Usulan::class);
    }

    public function pengunggah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function kategoriLabel(): string
    {
        return self::label($this->kategori);
    }

    public static function label(?string $kategori): string
    {
        if ($kategori === null || $kategori === '') {
            return '';
        }

        if (isset(self::KATEGORI[$kategori])) {
            return self::KATEGORI[$kategori];
        }

        if (isset(self::KATEGORI_LAMA[$kategori])) {
            return self::KATEGORI[self::KATEGORI_LAMA[$kategori]];
        }

        return $kategori;
    }

    /**
     * Satu-satunya kategori yang bebas berkas adalah KATEGORI_TANPA_REFERENSI.
     * Kategori lain (mis. `harga_referensi`, `data_dukung_lain`) tetap wajib
     * berkas sehingga validasi wajib di sisi server tidak dilonggarkan.
     */
    public static function bebasBerkas(string $kategori): bool
    {
        return self::kategoriBerlaku($kategori) === self::KATEGORI_TANPA_REFERENSI;
    }

    public static function butuhDokumen(string $kategori): bool
    {
        return ! self::bebasBerkas($kategori);
    }

    public static function tanpaReferensi(?string $kategori): bool
    {
        return $kategori !== null && self::bebasBerkas($kategori);
    }

    /**
     * Apakah sebuah nama_asli merupakan penanda/catatan kategori (bukan nama
     * berkas). Baris penanda tidak boleh dihitung sebagai berkas.
     */
    public static function namaMerupakanPenanda(?string $namaAsli): bool
    {
        return $namaAsli === self::PENANDA_KATEGORI
            || str_starts_with((string) $namaAsli, self::AWALAN_CATATAN);
    }

    /**
     * Catatan kategori tanpa file. Baris ini menyimpan pilihan kategori pada
     * usulan meski pengusul tidak mengunggah dokumen apa pun, sehingga penanda
     * "tanpa referensi" tetap terbaca dari record usulan_dokumens terakhir.
     */
    public function isPenandaKategori(): bool
    {
        return self::namaMerupakanPenanda($this->nama_asli);
    }

    public function scopeBerkas(Builder $query): Builder
    {
        return $query
            ->whereNotNull('path')
            ->where('path', '!=', '')
            ->where('nama_asli', '!=', self::PENANDA_KATEGORI)
            ->where('nama_asli', 'not like', self::AWALAN_CATATAN.'%');
    }

    /**
     * Baris penanda kategori: catatan dengan nama_asli berawalan penanda, atau
     * baris tanpa path (mis. pilihan kategori yang disimpan sebelum ada file).
     * Baris seperti ini tidak boleh tampil sebagai berkas.
     */
    public function scopePenandaKategori(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('nama_asli', 'like', self::AWALAN_CATATAN.'%')
                ->orWhereNull('path')
                ->orWhere('path', '');
        });
    }

    /**
     * Simpan pilihan kategori sebagai penanda pada usulan tanpa mengubah skema.
     * Dipakai agar kategori yang dipilih tetap tercatat meski pengusul tidak
     * mengunggah file (khususnya kategori tanpa referensi).
     *
     * Memakai `firstOrNew` pada relasi `dokumens()` dengan kunci nama_asli
     * sehingga hanya ada SATU baris catatan kategori per usulan; pemilihan
     * kategori berikutnya memperbarui baris yang sama, bukan menambah baris
     * baru. `usulan_id` diisi eksplisit agar tidak bergantung pada kunci
     * `updateOrCreate`, sementara kolom NOT NULL (path, ukuran) tetap terisi.
     */
    public static function catatKategori(Usulan $usulan, ?string $kategori, ?int $userId = null): self
    {
        $userId ??= $usulan->user_id;

        $dokumen = $usulan->dokumens()->firstOrNew([
            'nama_asli' => self::AWALAN_CATATAN,
        ]);

        $dokumen->usulan_id = $usulan->getKey();
        $dokumen->kategori = self::kategoriBerlaku($kategori);
        $dokumen->nama_asli = self::AWALAN_CATATAN;
        $dokumen->path = '';
        $dokumen->ukuran = 0;
        $dokumen->uploaded_by = $userId;
        $dokumen->save();

        return $dokumen;
    }

    /** Pembungkus lama: samakan perilakunya dengan `catatKategori()`. */
    public static function simpanKategori(Usulan $usulan, ?string $kategori, ?int $userId = null): self
    {
        return static::catatKategori($usulan, $kategori, $userId);
    }

    /**
     * Catat pilihan kategori pada langkah Data dukung. Method ini SELALU
     * mencatat kategori yang dipilih (termasuk kategori tanpa referensi tanpa
     * file) sebagai penanda pada usulan sehingga pilihan pengusul tidak hilang
     * saat tidak ada dokumen yang diunggah.
     */
    public static function simpanPilihanKategori(Usulan $usulan, ?string $kategori, ?int $userId = null): ?self
    {
        if ($kategori === null || $kategori === '' || ! array_key_exists($kategori, self::KATEGORI)) {
            return null;
        }

        return static::catatKategori($usulan, $kategori, $userId);
    }

    /** Kategori data dukung terakhir yang dipilih pada usulan (termasuk penanda tanpa file). */
    public static function kategoriTerakhir(Usulan $usulan): ?string
    {
        $dokumen = static::query()
            ->where('usulan_id', $usulan->getKey())
            ->latest('id')
            ->first();

        if ($dokumen === null) {
            return null;
        }

        return $dokumen->kategori;
    }

    /**
     * Normalizer kunci kategori lama→baru. Kunci lama (mis. `referensi_harga`)
     * dipetakan lewat `KATEGORI_LAMA` sehingga yang dikembalikan selalu kunci
     * terkini. Hanya menerima string/null; untuk kategori tersimpan terakhir
     * pada usulan gunakan `kategoriBerlaku(kategoriTerakhir($usulan))`.
     */
    public static function kategoriBerlaku(?string $kategori): string
    {
        if ($kategori === null || $kategori === '') {
            return '';
        }

        return self::KATEGORI_LAMA[$kategori] ?? $kategori;
    }

    /** Apakah baris kategori terakhir pada usulan adalah kategori tanpa referensi. */
    public static function usulanTanpaReferensi(Usulan $usulan): bool
    {
        $dokumen = static::query()
            ->where('usulan_id', $usulan->getKey())
            ->latest('id')
            ->first();

        return $dokumen !== null
            && self::kategoriBerlaku($dokumen->kategori) === self::KATEGORI_TANPA_REFERENSI;
    }

    /** Jumlah berkas dokumen data dukung yang benar-benar terlampir. */
    public static function jumlahBerkas(Usulan $usulan): int
    {
        return static::query()->where('usulan_id', $usulan->getKey())->berkas()->count();
    }

    /** Ringkasan nama file untuk tampilan; penanda kategori tidak ditampilkan sebagai dokumen. */
    public function namaTampil(): string
    {
        if ($this->isPenandaKategori()) {
            return $this->kategoriLabel();
        }

        return (string) Str::limit((string) $this->nama_asli, 200, '');
    }

    public function ukuranLabel(): string
    {
        if ($this->isPenandaKategori()) {
            return '-';
        }

        return $this->ukuran >= 1048576
            ? number_format($this->ukuran / 1048576, 1, ',', '.').' MB'
            : number_format(max(1, $this->ukuran / 1024), 0, ',', '.').' KB';
    }
}
