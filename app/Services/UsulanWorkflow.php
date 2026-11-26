<?php

namespace App\Services;

use App\Enums\PrioritasUsulan;
use App\Enums\StatusUsulan as S;
use App\Models\Tahun;
use App\Models\User;
use App\Models\Usulan;
use App\Models\UsulanLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya tempat yang boleh mengubah status usulan.
 * Setiap perubahan dicek terhadap tabel transisi dan dicatat di usulan_logs.
 */
class UsulanWorkflow
{
    /** status asal => [aksi => status tujuan] */
    public const TRANSISI = [
        'draft' => ['kirim' => S::Diajukan],
        'perlu_perbaikan' => ['kirim' => S::Diajukan],
        'diajukan' => ['teruskan' => S::DiWadir, 'kembalikan' => S::PerluPerbaikan, 'tolak' => S::Ditolak],
        'di_wadir' => ['teruskan' => S::DiSpi, 'kembalikan' => S::PerluPerbaikan, 'tolak' => S::Ditolak],
        'di_spi' => ['teruskan' => S::DiDirektur, 'kembalikan' => S::PerluPerbaikan, 'tolak' => S::Ditolak],
        'di_direktur' => ['sahkan' => S::Disahkan, 'tolak' => S::Ditolak],
    ];

    /** Membuat draft baru untuk unit kerja pengguna pada tahun anggaran aktif (US-08). */
    public function buat(User $user, array $data): Usulan
    {
        $tahun = Tahun::aktif();

        if (! $tahun) {
            throw ValidationException::withMessages(['judul_kegiatan' => 'Belum ada tahun anggaran aktif. Hubungi Administrator.']);
        }
        if (! $user->unit) {
            throw ValidationException::withMessages(['judul_kegiatan' => 'Akun Anda belum terhubung ke unit kerja. Hubungi Administrator.']);
        }

        return DB::transaction(function () use ($user, $tahun, $data) {
            $usulan = new Usulan($data);
            $usulan->nomor = Usulan::nomorBaru($user->unit, $tahun);
            $usulan->unit()->associate($user->unit);
            $usulan->tahun()->associate($tahun);
            $usulan->pembuat()->associate($user);
            $usulan->status = S::Draft;
            $usulan->save();

            $this->log($usulan, $user, 'pengusul', 'buat', null, S::Draft);

            return $usulan;
        });
    }

    /** Mengirim usulan untuk diverifikasi Perencanaan (US-13, US-18 kirim ulang). */
    public function kirim(Usulan $usulan, User $user): Usulan
    {
        return DB::transaction(function () use ($usulan, $user) {
            $usulan = Usulan::lockForUpdate()->findOrFail($usulan->id);

            if (! $usulan->isLengkap()) {
                throw ValidationException::withMessages(['kirim' => 'Usulan belum lengkap. Lengkapi semua syarat di daftar periksa.']);
            }

            $kirimUlang = $usulan->status === S::PerluPerbaikan;
            $this->pindah($usulan, $user, 'pengusul', 'kirim', $kirimUlang ? 'Dikirim ulang setelah perbaikan.' : null);
            $usulan->submitted_at = now();
            $usulan->save();

            return $usulan;
        });
    }

    /**
     * Mengembalikan usulan ke Pengusul untuk diperbaiki (US-18).
     *
     * Wajib menyertakan alasan perbaikan. Rekomendasi per kategori dokumen
     * disimpan sebagai baris keterangan agar dapat dilihat Pengusul.
     *
     * @param  array<string, string>  $rekomendasi  kategori => catatan perbaikan
     */
    public function kembalikan(Usulan $usulan, User $user, string $alasan, array $rekomendasi = []): Usulan
    {
        return DB::transaction(function () use ($usulan, $user, $alasan, $rekomendasi) {
            $usulan = Usulan::lockForUpdate()->findOrFail($usulan->id);

            if (! isset(self::TRANSISI[$usulan->status->value]['kembalikan'])) {
                throw ValidationException::withMessages([
                    'kembalikan' => "Usulan berstatus {$usulan->status->label()} tidak dapat dikembalikan.",
                ]);
            }

            if (trim($alasan) === '') {
                throw ValidationException::withMessages([
                    'alasan' => 'Alasan perbaikan wajib diisi.',
                ]);
            }

            $this->pindah($usulan, $user, 'perencanaan', 'kembalikan', $alasan);

            foreach ($rekomendasi as $kategori => $catatan) {
                if (blank($catatan)) {
                    continue;
                }

                $usulan->logs()->forceCreate([
                    'user_id' => $user->id,
                    'tahap' => $kategori,
                    'aksi' => UsulanLog::AKSI_KETERANGAN,
                    'status_dari' => null,
                    'status_ke' => $usulan->status->value,
                    'catatan' => trim((string) $catatan),
                    'created_at' => now(),
                ]);
            }

            return $usulan;
        });
    }

    /**
     * Keputusan verifikator (US-17, 18, 22, 24, 25).
     *
     * $statusDiharapkan = status saat halaman dibuka; jika berbeda, usulan sudah diproses orang lain.
     */
    public function verifikasi(Usulan $usulan, User $user, string $aksi, ?string $catatan, string $statusDiharapkan): Usulan
    {
        return DB::transaction(function () use ($usulan, $user, $aksi, $catatan, $statusDiharapkan) {
            $usulan = Usulan::lockForUpdate()->findOrFail($usulan->id);
            $tahap = $usulan->status->tahapVerifikasi();

            if ($usulan->status->value !== $statusDiharapkan || $tahap !== $user->role) {
                throw ValidationException::withMessages([
                    'keputusan' => 'Usulan ini sudah diproses atau bukan di tahap Anda. Muat ulang halaman.',
                ]);
            }

            if (in_array($aksi, ['kembalikan', 'tolak'], true) && blank($catatan)) {
                throw ValidationException::withMessages([
                    'catatan' => $aksi === 'kembalikan'
                        ? 'Tuliskan apa yang harus diperbaiki Pengusul.'
                        : 'Tuliskan alasan penolakan.',
                ]);
            }

            // US-20: prioritas ditetapkan Perencanaan sebelum usulan diteruskan ke Wadir.
            if ($tahap === User::ROLE_PERENCANAAN && $aksi === 'teruskan' && ! $usulan->prioritas) {
                throw ValidationException::withMessages(['prioritas' => 'Tetapkan prioritas usulan sebelum meneruskan ke Wadir.']);
            }

            return $this->pindah($usulan, $user, $tahap, $aksi, $catatan ?: null);
        });
    }

    /**
     * US-20: Perencanaan menetapkan atau mengubah tingkat prioritas.
     *
     * Hanya peran Perencanaan yang diizinkan; nilai harus salah satu dari
     * PrioritasUsulan. Penetapan dan penimpaan nilai lama sama-sama dicatat
     * pada usulan_logs lengkap dengan nilai lama, nilai baru, pengguna, dan waktu.
     * Keterkaitan IKU hanya dipakai sebagai konteks catatan, tidak diubah.
     */
    public function tetapkanPrioritas(Usulan $usulan, User $user, PrioritasUsulan $prioritas, ?string $catatan = null): Usulan
    {
        if (! $user->hasRole(User::ROLE_PERENCANAAN)) {
            throw new AuthorizationException('Hanya perencanaan yang dapat menetapkan prioritas usulan.');
        }

        // Validasi nilai: parameter bertipe PrioritasUsulan sehingga nilai di luar
        // tiga kategori sah (tinggi/sedang/rendah) sudah ditolak saat pemanggilan.
        if (! PrioritasUsulan::tryFrom($prioritas->value)) {
            throw ValidationException::withMessages([
                'prioritas' => 'Nilai prioritas tidak sah. Pilih Prioritas Tinggi, Sedang, atau Rendah.',
            ]);
        }

        return DB::transaction(function () use ($usulan, $user, $prioritas, $catatan) {
            $usulan = Usulan::lockForUpdate()->findOrFail($usulan->id);

            $sebelum = $this->prioritasTersimpan($usulan);
            $statusSaatIni = $usulan->status;

            $usulan->prioritas = $prioritas;
            $usulan->prioritas_dinilai_oleh = $user->id;
            $usulan->prioritas_dinilai_pada = now();
            $usulan->save();

            // Prioritas adalah atribut usulan, bukan status alur. Nilai lama dan
            // baru ditulis ke kolom catatan; status_dari/status_ke tetap berisi
            // status alur usulan (bukan nilai prioritas) agar konsisten.
            $this->logPrioritas(
                $usulan,
                $user,
                $statusSaatIni,
                $sebelum,
                $prioritas,
                $catatan
            );

            return $usulan;
        });
    }

    /**
     * Susun keterangan penetapan prioritas: nilai lama, nilai baru, dan konteks IKU.
     *
     * Nilai lama dan baru selalu dituliskan lebih dulu agar penimpaan nilai
     * prioritas (acceptance criteria 7) tetap terekam pada kolom keterangan
     * usulan_logs, terlepas dari isi catatan tambahan pengguna.
     */
    private function catatanPrioritas(Usulan $usulan, PrioritasUsulan|string|null $sebelum, PrioritasUsulan $baru, ?string $catatan): string
    {
        $iku = $usulan->ikus()->pluck('kode_iku')->filter()->values();
        $konteksIku = $iku->isEmpty()
            ? 'Tanpa keterkaitan IKU.'
            : 'Keterkaitan IKU: '.$iku->implode(', ').'.';

        $bagian = [
            'Prioritas lama: '.$this->labelPrioritas($sebelum).'.',
            'Prioritas baru: '.$baru->label().'.',
            $konteksIku,
        ];

        if (! blank($catatan)) {
            $bagian[] = trim($catatan);
        }

        return implode(' ', $bagian);
    }

    /** Label prioritas yang aman untuk nilai lama (null maupun nilai enum tak terduga). */
    private function labelPrioritas(PrioritasUsulan|string|null $prioritas): string
    {
        if ($prioritas instanceof PrioritasUsulan) {
            return $prioritas->label();
        }

        if (is_string($prioritas) && trim($prioritas) !== '') {
            return trim($prioritas);
        }

        return '-';
    }

    /**
     * Nilai prioritas tersimpan tanpa memicu ValueError dari cast enum.
     *
     * Nilai lama yang tidak baku (mis. "Tinggi" dari data lama) tetap dibaca
     * sebagai string agar penimpaan tetap dapat dicatat pada kolom catatan
     * (acceptance criteria 7).
     */
    private function prioritasTersimpan(Usulan $usulan): PrioritasUsulan|string|null
    {
        $mentah = $usulan->getRawOriginal('prioritas');

        if ($mentah === null || $mentah === '') {
            return null;
        }

        if ($mentah instanceof PrioritasUsulan) {
            return $mentah;
        }

        return PrioritasUsulan::tryFrom((string) $mentah) ?? trim((string) $mentah);
    }

    /**
     * Catat baris log penetapan/penimpaan prioritas.
     *
     * Prioritas bukan transisi status, sehingga kolom status_dari dan status_ke
     * sama-sama berisi status alur usulan saat ini (bukan nilai prioritas).
     * Nilai prioritas lama dan baru ditulis eksplisit ke kolom catatan oleh
     * catatanPrioritas() sebagai "Prioritas lama: ..." dan "Prioritas baru: ...".
     * Pengguna dan waktu penetapan ikut tersimpan pada user_id dan created_at.
     */
    private function logPrioritas(Usulan $usulan, User $user, S $status, PrioritasUsulan|string|null $sebelum, PrioritasUsulan $baru, ?string $catatanUser): void
    {
        $statusValue = $status->value;

        // Nilai lama dan baru selalu ditulis ke kolom catatan agar penimpaan
        // prioritas tetap terekam (acceptance criteria 7). status_dari/status_ke
        // tetap berisi status alur usulan, bukan nilai prioritas.
        $catatan = $this->catatanPrioritas($usulan, $sebelum, $baru, $catatanUser);

        $usulan->logs()->forceCreate([
            'user_id' => $user->id,
            'tahap' => User::ROLE_PERENCANAAN,
            'aksi' => UsulanLog::AKSI_PRIORITAS,
            'status_dari' => $statusValue,
            'status_ke' => $statusValue,
            'catatan' => trim($catatan),
            'created_at' => now(),
        ]);
    }

    /** Ubah status sesuai tabel transisi, lalu catat log. */
    public function pindah(Usulan $usulan, User $user, string $tahap, string $aksi, ?string $catatan = null): Usulan
    {
        $dari = $usulan->status;
        $ke = self::TRANSISI[$dari->value][$aksi] ?? null;

        if (! $ke) {
            throw ValidationException::withMessages([
                'status' => "Aksi \"{$aksi}\" tidak berlaku untuk usulan berstatus {$dari->label()}.",
            ]);
        }

        $usulan->status = $ke;
        $usulan->save();

        $this->log($usulan, $user, $tahap, $aksi, $dari, $ke, $catatan);

        return $usulan;
    }

    private function log(Usulan $usulan, User $user, string $tahap, string $aksi, ?S $dari, S $ke, ?string $catatan = null): void
    {
        // Jejak audit: pengguna pemroses, tahap, catatan, dan waktu transaksi ikut tersimpan.
        $usulan->logs()->forceCreate([
            'user_id' => $user->id,
            'tahap' => $tahap,
            'aksi' => $aksi,
            'status_dari' => $dari?->value,
            'status_ke' => $ke->value,
            'catatan' => blank($catatan) ? null : trim($catatan),
            'created_at' => now(),
        ]);
    }
}
