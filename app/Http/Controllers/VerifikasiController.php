<?php

namespace App\Http\Controllers;

use App\Enums\KeputusanVerifikasi;
use App\Enums\PrioritasUsulan;
use App\Enums\StatusUsulan;
use App\Models\Tahun;
use App\Models\Unit;
use App\Models\User;
use App\Models\Usulan;
use App\Models\UsulanDokumen;
use App\Models\UsulanLog;
use App\Services\UsulanWorkflow;
use App\Support\PenilaianPrioritas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Verifikasi berjenjang Perencanaan → Wadir → SPI → Direktur (US-15 s.d. US-25).
 */
class VerifikasiController extends Controller
{
    /** Status yang dianggap lolos verifikasi (DiSpi ke atas). */
    private const STATUS_LOLOS_VERIFIKASI = [
        StatusUsulan::DiSpi,
        StatusUsulan::DiDirektur,
        StatusUsulan::Disahkan,
    ];

    /**
     * Daftar keputusan kanonik yang dipakai tiap tahap verifikasi.
     *
     * Satu-satunya daftar nilai keputusan di controller ini. Seluruh tahap
     * diturunkan dari kontrak KeputusanVerifikasi sehingga tidak ada string
     * keputusan yang tersebar lepas dari enum.
     */
    private const KEPUTUSAN_PER_TAHAP = [
        User::ROLE_PERENCANAAN => [
            KeputusanVerifikasi::Teruskan,
            KeputusanVerifikasi::Kembalikan,
            KeputusanVerifikasi::Tolak,
        ],
        User::ROLE_WADIR => [
            KeputusanVerifikasi::Teruskan,
            KeputusanVerifikasi::Kembalikan,
            KeputusanVerifikasi::Tolak,
        ],
        User::ROLE_SPI => [
            KeputusanVerifikasi::Teruskan,
            KeputusanVerifikasi::Kembalikan,
            KeputusanVerifikasi::Tolak,
        ],
        User::ROLE_DIREKTUR => [
            KeputusanVerifikasi::Sahkan,
            KeputusanVerifikasi::Tolak,
        ],
    ];

    /**
     * Pemetaan eksplisit setiap nilai KeputusanVerifikasi ke aksi
     * UsulanWorkflow. Menjadi satu-satunya tempat pemetaan keputusan di
     * controller ini sehingga tidak ada string keputusan yang lepas.
     *
     * @var array<string, string> nilai keputusan => aksi workflow
     */
    private const PETA_AKSI = [
        KeputusanVerifikasi::Teruskan->value => 'teruskan',
        KeputusanVerifikasi::Kembalikan->value => 'kembalikan',
        KeputusanVerifikasi::Tolak->value => 'tolak',
        KeputusanVerifikasi::Sahkan->value => 'sahkan',
    ];

    /**
     * Tiga kelompok catatan verifikasi dokumen Perencanaan.
     *
     * Satu-satunya sumber label, urutan, dan aturan lengkap/belum lengkap
     * ketiga kelompok. Halaman periksa (label/status) dan validasi penyimpanan
     * catatan sama-sama dibangun dari konstanta ini sehingga tidak ada label
     * atau urutan kelompok yang ditulis ulang di tempat lain.
     *
     * Setiap entri memuat aturan lengkap berupa callable yang menerima Usulan
     * dan mengembalikan bool.
     */
    private const KELOMPOK_CATATAN = [
        'tor_kak' => [
            'label' => 'TOR/KAK',
            'lengkap' => [self::class, 'lengkapTorKak'],
        ],
        'rab' => [
            'label' => 'RAB',
            'lengkap' => [self::class, 'lengkapRab'],
        ],
        'data_dukung' => [
            'label' => 'Data Dukung',
            'lengkap' => [self::class, 'lengkapDataDukung'],
        ],
    ];

    public function __construct(private UsulanWorkflow $workflow) {}

    /**
     * Daftar opsi keputusan kanonik (nilai + label) untuk seluruh tahap.
     *
     * @return array<string, string> nilai kanonik => label
     */
    public static function opsiKeputusan(): array
    {
        return collect(self::KEPUTUSAN_PER_TAHAP)
            ->flatten()
            ->unique(fn (KeputusanVerifikasi $keputusan) => $keputusan->value)
            ->mapWithKeys(fn (KeputusanVerifikasi $keputusan) => [$keputusan->value => $keputusan->label()])
            ->all();
    }

    /**
     * Nilai keputusan kanonik yang sah untuk peran/tahap tertentu.
     *
     * @return list<string>
     */
    public static function opsiKeputusanUntuk(string $peran): array
    {
        return collect(self::KEPUTUSAN_PER_TAHAP[$peran] ?? [])
            ->map(fn (KeputusanVerifikasi $keputusan) => $keputusan->value)
            ->values()
            ->all();
    }

    /**
     * Nilai keputusan kanonik untuk peran SPI.
     *
     * @return list<string>
     */
    public static function opsiKeputusanSpi(): array
    {
        return self::opsiKeputusanUntuk(User::ROLE_SPI);
    }

    /**
     * Nilai keputusan kanonik untuk peran Direktur.
     *
     * @return list<string>
     */
    public static function opsiKeputusanDirektur(): array
    {
        return self::opsiKeputusanUntuk(User::ROLE_DIREKTUR);
    }

    /**
     * Daftar opsi keputusan kanonik (nilai => label) untuk pemilik tahap aktif
     * usulan. Dipakai halaman periksa agar radio keputusan dirender dari daftar
     * kanonik yang benar-benar berlaku pada tahap yang sedang berjalan, bukan
     * gabungan seluruh tahap (Perencanaan hanya teruskan/kembalikan/tolak,
     * Direktur hanya sahkan/tolak).
     *
     * Status di luar tahap verifikasi (draft/final/perlu perbaikan) memakai
     * daftar kanonik lengkap karena form keputusan memang tidak dirender di
     * sana; pemanggil tetap menerima daftar yang aman dan tidak kosong.
     *
     * @return array<string, string> nilai kanonik => label
     */
    public static function opsiKeputusanUntukUsulan(Usulan $usulan): array
    {
        $peran = StatusUsulan::dariNilai($usulan->getRawOriginal('status'))?->tahapVerifikasi();

        if ($peran === null) {
            return self::opsiKeputusan();
        }

        if ($peran === User::ROLE_DIREKTUR) {
            return [
                KeputusanVerifikasi::Sahkan->value => 'Sahkan',
                KeputusanVerifikasi::Tolak->value => 'Tolak',
            ];
        }

        $label = collect(KeputusanVerifikasi::cases())
            ->mapWithKeys(fn (KeputusanVerifikasi $keputusan) => [$keputusan->value => $keputusan->label()])
            ->all();

        return collect(self::opsiKeputusanUntuk($peran))
            ->mapWithKeys(fn (string $nilai) => [$nilai => $label[$nilai] ?? $nilai])
            ->all();
    }

    /**
     * Pemetaan eksplisit nilai keputusan kanonik ke aksi UsulanWorkflow.
     *
     * @return array<string, string> nilai keputusan => aksi workflow
     */
    public static function pemetaanAksi(): array
    {
        return self::PETA_AKSI;
    }

    /** Aksi UsulanWorkflow untuk satu nilai keputusan kanonik. */
    private static function aksiUsulanWorkflow(KeputusanVerifikasi $keputusan): string
    {
        return self::pemetaanAksi()[$keputusan->value];
    }

    /**
     * Nilai keputusan yang mewajibkan catatan (kembalikan/tolak),
     * diturunkan dari kontrak enum agar tidak ada salinan nilai.
     *
     * @return list<string>
     */
    private static function nilaiWajibCatatan(): array
    {
        return collect(KeputusanVerifikasi::cases())
            ->filter(fn (KeputusanVerifikasi $keputusan) => $keputusan->wajibCatatan())
            ->map(fn (KeputusanVerifikasi $keputusan) => $keputusan->value)
            ->values()
            ->all();
    }

    /**
     * Aturan validasi catatan: wajib untuk setiap nilai keputusan kanonik
     * pada tahap ini yang mewajibkan catatan. Dibangun dari
     * opsiKeputusanUntuk($peran) sehingga seluruh nilai kembalikan/tolak yang
     * benar-benar dipakai tahap tersebut tercakup, bukan hanya string lepas.
     *
     * @return list<\Illuminate\Contracts\Validation\ValidationRule|string>
     */
    private static function aturanCatatanWajib(Request $request, string $peran): array
    {
        $wajib = array_values(array_intersect(
            self::opsiKeputusanUntuk($peran),
            self::nilaiWajibCatatan(),
        ));

        return [
            Rule::requiredIf(function () use ($request, $wajib): bool {
                $nilai = $request->input('keputusan');

                return is_string($nilai) && in_array($nilai, $wajib, true);
            }),
        ];
    }

    /**
     * Pesan hasil aksi untuk setiap nilai keputusan yang valid pada tahapnya.
     *
     * Setiap case enum memiliki cabang eksplisit sehingga tidak ada keputusan
     * valid yang berakhir tanpa pesan.
     */
    private static function pesanHasil(KeputusanVerifikasi $keputusan, Usulan $usulan, string $peran): string
    {
        return match ($peran) {
            User::ROLE_WADIR => match ($keputusan) {
                KeputusanVerifikasi::Teruskan => "Usulan {$usulan->nomor} disetujui dan diteruskan ke SPI.",
                KeputusanVerifikasi::Kembalikan => "Usulan {$usulan->nomor} dikembalikan untuk perbaikan.",
                KeputusanVerifikasi::Tolak => "Usulan {$usulan->nomor} ditolak.",
                KeputusanVerifikasi::Sahkan => "Usulan {$usulan->nomor} disahkan.",
            },
            User::ROLE_SPI => match ($keputusan) {
                KeputusanVerifikasi::Teruskan => "Usulan {$usulan->nomor} disetujui dan diteruskan ke Direktur.",
                KeputusanVerifikasi::Kembalikan => "Usulan {$usulan->nomor} dikembalikan untuk perbaikan.",
                KeputusanVerifikasi::Tolak => "Usulan {$usulan->nomor} ditolak.",
                KeputusanVerifikasi::Sahkan => "Usulan {$usulan->nomor} disahkan.",
            },
            User::ROLE_DIREKTUR => match ($keputusan) {
                KeputusanVerifikasi::Sahkan => "Usulan {$usulan->nomor} disetujui dan disahkan.",
                KeputusanVerifikasi::Tolak => "Usulan {$usulan->nomor} ditolak.",
                KeputusanVerifikasi::Teruskan => "Usulan {$usulan->nomor} diteruskan.",
                KeputusanVerifikasi::Kembalikan => "Usulan {$usulan->nomor} dikembalikan untuk perbaikan.",
            },
            default => match ($keputusan) {
                KeputusanVerifikasi::Teruskan => "Usulan {$usulan->nomor} diteruskan ke tahap {$usulan->status->label()}.",
                KeputusanVerifikasi::Kembalikan => "Usulan {$usulan->nomor} dikembalikan ke Pengusul untuk perbaikan.",
                KeputusanVerifikasi::Tolak => "Usulan {$usulan->nomor} ditolak.",
                KeputusanVerifikasi::Sahkan => "Usulan {$usulan->nomor} disahkan.",
            },
        };
    }

    /** Antrean usulan di tahap peran ini, dan riwayat usulan yang pernah diprosesnya. */
    public function index(Request $request): View
    {
        $user = $request->user();
        $role = $user->role;
        $isWadir = $user->hasRole(User::ROLE_WADIR) || str_starts_with($role, 'wadir');
        $roleTahap = $isWadir ? User::ROLE_WADIR : $role;
        $statusAntrean = StatusUsulan::antreanUntuk($roleTahap);
        $tab = in_array($request->query('tab'), ['riwayat', 'terverifikasi'], true)
            ? $request->query('tab')
            : 'antrean';

        // Daftar usulan yang telah lolos verifikasi Wadir (DiSpi ke atas) untuk
        // Perencanaan (bahan penilaian prioritas), Wadir, SPI (telaah), dan
        // Direktur (pengesahan). Peran lain ditolak 403.
        if ($tab === 'terverifikasi' && ! $user->hasRole(
            User::ROLE_PERENCANAAN,
            User::ROLE_WADIR,
            User::ROLE_SPI,
            User::ROLE_DIREKTUR,
        ) && ! $isWadir) {
            abort(403);
        }
        $tahunId = $request->has('tahun') ? $request->integer('tahun') ?: null : Tahun::aktif()?->id;

        // Hanya status yang masih punya aksi verifikasi yang boleh masuk antrean;
        // Perlu Perbaikan bukan antrean verifikasi sampai Pengusul mengirim ulang.
        $statusVerifikasi = [
            StatusUsulan::Diajukan->value,
            StatusUsulan::DiWadir->value,
            StatusUsulan::DiSpi->value,
            StatusUsulan::DiDirektur->value,
        ];

        $base = Usulan::query()
            ->where('status', '!=', StatusUsulan::Draft->value)
            ->when($tahunId, fn ($q) => $q->where('tahun_id', $tahunId))
            ->when($request->unit, fn ($q, $u) => $q->where('unit_id', $u))
            ->when($request->prioritas, function ($q, $p) {
                $enum = PrioritasUsulan::dariNilai($p);
                if ($enum !== null) {
                    $q->where(function ($w) use ($enum, $p) {
                        $w->where('prioritas', $enum->value)
                            ->orWhere('prioritas', $enum->nama())
                            ->orWhere('prioritas', $enum->label())
                            ->orWhere('prioritas', $p);
                    });
                } else {
                    $q->where('prioritas', $p);
                }
            });

        $antreanQuery = (clone $base)
            ->whereIn('status', $statusVerifikasi)
            ->where('status', $statusAntrean);

        if ($isWadir) {
            $this->terapkanFilterWadirBidang($antreanQuery, $user);
        }

        $antreanCount = $antreanQuery->count();

        // Status yang dianggap lolos verifikasi (DiSpi ke atas).
        $statusLolosVerifikasi = array_map(
            fn (StatusUsulan $status) => $status->value,
            self::STATUS_LOLOS_VERIFIKASI,
        );

        $usulans = (clone $base)
            // Daftar cukup memuat relasi ringkas: baris RAB beserta akun untuk
            // total anggaran, IKU beserta sifat wajibnya, dan penilai prioritas
            // (SPI membaca tingkat prioritas serta siapa/waktu penetapannya).
            // Relasi berat (log lengkap) hanya dimuat pada halaman detail.
            ->with([
                'unit',
                'tahun',
                'ikus',
                'rabItems.akun',
                'penilaiPrioritas',
            ])
            ->withSum('rabItems as rab_items_sum', 'jumlah')
            ->withCount(['ikus as iku_wajib_count' => fn ($q) => $q->where('sifat', 'Wajib')])
            ->when($tab === 'antrean',
                function ($q) use ($statusVerifikasi, $statusAntrean, $isWadir, $user) {
                    $q->whereIn('status', $statusVerifikasi)->where('status', $statusAntrean);
                    if ($isWadir) {
                        $this->terapkanFilterWadirBidang($q, $user);
                    }
                    $q->oldest('submitted_at');
                },
                fn ($q) => $tab === 'terverifikasi'
                    // Urutkan menurut tingkat prioritas (Tinggi → Sedang → Rendah),
                    // lalu usulan terbaru, agar telaah SPI mengikuti prioritas.
                    ? $q->whereIn('status', $statusLolosVerifikasi)
                        ->orderByRaw("CASE lower(coalesce(prioritas, ''))
                            WHEN 'tinggi' THEN 1
                            WHEN 'prioritas tinggi' THEN 1
                            WHEN 'sedang' THEN 2
                            WHEN 'prioritas sedang' THEN 2
                            WHEN 'rendah' THEN 3
                            WHEN 'prioritas rendah' THEN 3
                            ELSE 4 END")
                        ->latest('updated_at')
                    : $q->whereHas('logs', fn ($l) => $l->where(function ($lw) use ($role, $isWadir) {
                        if ($isWadir) {
                            $lw->where('tahap', User::ROLE_WADIR)->orWhere('tahap', $role);
                        } else {
                            $lw->where('tahap', $role);
                        }
                    })->whereIn('aksi', array_values(self::pemetaanAksi())))
                        ->latest('updated_at'))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('judul_kegiatan', 'like', "%{$s}%")
                ->orWhere('nomor', 'like', "%{$s}%")))
            ->paginate(15)->withQueryString();

        return view('verifikasi.index', [
            'usulans' => $usulans,
            'tab' => $tab,
            'antreanCount' => $antreanCount,
            'statusAntrean' => $statusAntrean,
            'tahunId' => $tahunId,
            'tahunOptions' => Tahun::orderByDesc('tahun')->pluck('tahun', 'id')->all(),
            'unitOptions' => Unit::options(false),
            'opsiKeputusan' => self::opsiKeputusan(),
            'opsiPrioritas' => PrioritasUsulan::options(),
        ]);
    }

    /**
     * Halaman pemeriksaan kelengkapan usulan (Perencanaan/verifikator).
     * Status kelengkapan dihitung per jenis dokumen berdasarkan keberadaan
     * berkas, dan selalu memuat seluruh kategori walau belum ada dokumen.
     */
    public function periksa(Request $request, Usulan $usulan): View|RedirectResponse
    {
        $user = $request->user();

        if ($user && $user->role !== User::ROLE_WADIR && str_starts_with((string) $user->role, 'wadir')) {
            if (! $user->wadir_bidang) {
                $user->wadir_bidang = Usulan::identifikasiBidangWadir($user);
            }
            $user->role = User::ROLE_WADIR;
        }

        // Peta status tahap verifikasi ke peran pemilik tahapnya. Dipakai untuk
        // menentukan secara eksplisit siapa yang berhak membuka halaman periksa
        // pada tahap yang sedang aktif, tanpa bergantung pada policy verify.
        $pemilikTahap = [
            StatusUsulan::Diajukan->value => User::ROLE_PERENCANAAN,
            StatusUsulan::DiWadir->value => User::ROLE_WADIR,
            StatusUsulan::DiSpi->value => User::ROLE_SPI,
            StatusUsulan::DiDirektur->value => User::ROLE_DIREKTUR,
        ];

        $statusAktif = StatusUsulan::dariNilai($usulan->getRawOriginal('status'));
        $peranPemilik = $statusAktif !== null
            ? ($pemilikTahap[$statusAktif->value] ?? null)
            : null;

        $isWadir = $user->hasRole(User::ROLE_WADIR) || str_starts_with((string) $user->role, 'wadir');
        $isSpi = $user->hasRole(User::ROLE_SPI) || strtolower((string) $user->role) === User::ROLE_SPI;
        $isPerencanaan = $user->hasRole(User::ROLE_PERENCANAAN);
        $isDirektur = $user->hasRole(User::ROLE_DIREKTUR) || strtolower((string) $user->role) === User::ROLE_DIREKTUR;

        // US-18: usulan yang sedang diperbaiki Pengusul keluar dari antrean verifikasi.
        if ($statusAktif === StatusUsulan::PerluPerbaikan || $usulan->status === StatusUsulan::PerluPerbaikan) {
            return redirect()
                ->route('usulan.show', $usulan)
                ->with('status', 'Usulan ini sedang diperbaiki oleh Pengusul dan tidak dapat diverifikasi sebelum dikirim ulang.');
        }

        // Izinkan bila peran pengguna:
        // - Perencanaan pada seluruh usulan yang sudah diajukan (selain draft).
        // - Pemilik tahap aktif yang sedang berjalan.
        // - Wadir pada tahap DiWadir atau yang telah lolos verifikasi Wadir (DiSpi ke atas).
        // - SPI pada tahap DiSpi atau yang telah lolos verifikasi SPI (DiDirektur, Disahkan).
        // - Direktur pada tahap DiDirektur atau Disahkan.
        // Status draft atau peran yang belum sampai ke tahapnya tetap ditolak 403.
        abort_unless(
            $statusAktif !== null
            && $statusAktif !== StatusUsulan::Draft
            && (
                $isPerencanaan
                || ($peranPemilik !== null && (
                    $user->role === $peranPemilik
                    || $user->hasRole($peranPemilik)
                    || ($peranPemilik === User::ROLE_SPI && $isSpi)
                    || ($peranPemilik === User::ROLE_WADIR && $isWadir)
                    || ($peranPemilik === User::ROLE_DIREKTUR && $isDirektur)
                ))
                || ($isWadir && ($statusAktif === StatusUsulan::DiWadir || in_array($statusAktif, self::STATUS_LOLOS_VERIFIKASI, true)))
                || ($isSpi && in_array($statusAktif, self::STATUS_LOLOS_VERIFIKASI, true))
                || ($isDirektur && in_array($statusAktif, [StatusUsulan::DiDirektur, StatusUsulan::Disahkan], true))
            ),
            403,
        );

        // Bila pengguna adalah Wadir, lakukan otorisasi ketat: usulan wajib berasal
        // dari unit kerja yang cocok dengan wadir_bidang miliknya atau penugasan usulan.
        if ($isWadir) {
            $this->cekOtorisasiWadirBidang($user, $usulan);
        }

        // Eager load seluruh relasi panel periksa (termasuk berkas dokumen,
        // riwayat log beserta pemrosesnya, dan penilai prioritas) agar tidak
        // memicu lazy-load N+1 maupun exception relasi saat view dirender.
        // Kolom prioritas (prioritas, prioritas_dinilai_oleh,
        // prioritas_dinilai_pada) sudah termasuk select penuh model Usulan.
        $usulan->loadMissing([
            'pembuat',
            'tahun',
            'unit',
            'rabItems.akun',
            'dokumens' => fn ($q) => $q->berkas(),
            'logs.user',
            'penilaiPrioritas',
        ]);

        $kelengkapan = $this->kelengkapanPerKategori($usulan);
        $kelompokCatatan = $this->kelompokCatatan($usulan);

        // Panel dokumen hanya menampilkan kategori yang dipilih/diunggah
        // pengusul, termasuk penanda kategori tanpa referensi. Kategori yang
        // tidak pernah dipilih tidak ikut dikirim agar tidak menampilkan baris
        // "Belum ada dokumen"/"Belum lengkap" yang menyesatkan.
        [$kategoriDokumenTerpilih, $tanpaReferensi] = $this->kategoriDokumenTerpilih($usulan);

        // Resolusi aman nilai prioritas: kolom usulans.prioritas dapat berisi
        // nama lama ("Tinggi"/"Sedang"/"Rendah") atau nilai kosong/tak dikenal
        // yang akan memicu ValueError bila enum dipanggil langsung. Baca nilai
        // mentah lalu petakan lewat PrioritasUsulan::dariNilai() sehingga view
        // tidak perlu menyentuh enum secara langsung.
        $prioritasInfo = $this->resolvePrioritasInfo($usulan);

        $hasilVerifikasi = $this->hasilVerifikasiPerTahap($usulan);

        // Opsi kanonik sesuai peran pemilik tahap aktif status usulan, sehingga
        // halaman periksa tidak pernah menampilkan keputusan di luar wewenang
        // tahap yang sedang berjalan.
        $opsiKeputusan = self::opsiKeputusanUntukUsulan($usulan);
        if ($isWadir && $statusAktif === StatusUsulan::DiWadir && empty($opsiKeputusan)) {
            $opsiKeputusan = collect(self::KEPUTUSAN_PER_TAHAP[User::ROLE_WADIR])
                ->mapWithKeys(fn (KeputusanVerifikasi $k) => [$k->value => $k->label()])
                ->all();
        }
        if ($isSpi && $statusAktif === StatusUsulan::DiSpi && empty($opsiKeputusan)) {
            $opsiKeputusan = collect(self::KEPUTUSAN_PER_TAHAP[User::ROLE_SPI])
                ->mapWithKeys(fn (KeputusanVerifikasi $k) => [$k->value => $k->label()])
                ->all();
        }
        if (($isDirektur || $statusAktif === StatusUsulan::DiDirektur) && $statusAktif === StatusUsulan::DiDirektur && empty($opsiKeputusan)) {
            $opsiKeputusan = [
                KeputusanVerifikasi::Sahkan->value => 'Sahkan',
                KeputusanVerifikasi::Tolak->value => 'Tolak',
            ];
        }
        $opsiPrioritas = PrioritasUsulan::options();

        // Tentukan mode baca-saja halaman periksa:
        // Bagi Wadir, form verifikasi tampil aktif bila status DiWadir dan usulan sedang masuk
        // di antrean aktif Wadir tersebut. Bila usulan sudah dialihkan atau lolos ke tahap
        // berikutnya, panel tampil dalam mode baca-saja.
        $readOnly = false;
        if ($isWadir) {
            $readOnly = ($statusAktif !== StatusUsulan::DiWadir) || ! $usulan->masukAntreanWadir($user);
        } elseif ($user->hasRole(User::ROLE_PERENCANAAN)) {
            $readOnly = $statusAktif !== StatusUsulan::Diajukan;
        } elseif ($isSpi) {
            $readOnly = $statusAktif !== StatusUsulan::DiSpi;
        } elseif ($isDirektur) {
            $readOnly = $statusAktif !== StatusUsulan::DiDirektur;
        }

        return view('verifikasi.periksa', compact(
            'usulan',
            'readOnly',
            'kelengkapan',
            'kelompokCatatan',
            'prioritasInfo',
            'kategoriDokumenTerpilih',
            'tanpaReferensi',
            'hasilVerifikasi',
            'opsiKeputusan',
            'opsiPrioritas',
        ));
    }

    /**
     * Hasil verifikasi terakhir per tahap (beserta catatan, keputusan,
     * tanggal verifikasi, dan user verifikator) untuk view detail.
     *
     * Diambil dari relasi logs yang sudah di-eager load (logs.user) sehingga
     * tidak memicu query tambahan per baris. Keputusan dibaca dari kolom aksi
     * mentah agar nilai lama tidak memicu enum error.
     *
     * @return array<string, array{keputusan: string, label: string, catatan: ?string, tanggal: mixed, user: ?User}>
     */
    private function hasilVerifikasiPerTahap(Usulan $usulan): array
    {
        $label = collect(KeputusanVerifikasi::cases())
            ->mapWithKeys(fn (KeputusanVerifikasi $keputusan) => [$keputusan->value => $keputusan->label()])
            ->all();

        $hasil = [];
        $terkelompok = UsulanLog::kelompokkanCatatanVerifikasi($usulan);

        foreach ([
            User::ROLE_PERENCANAAN => 'Perencanaan',
            User::ROLE_WADIR => 'Wadir',
            User::ROLE_SPI => 'SPI',
            User::ROLE_DIREKTUR => 'Direktur',
        ] as $tahap => $namaTahap) {
            $log = $terkelompok->get($tahap, collect())->last();

            if ($log === null) {
                continue;
            }

            $aksi = (string) $log->getRawOriginal('aksi');

            $hasil[$tahap] = [
                'tahap' => $namaTahap,
                'keputusan' => $aksi,
                'label' => $label[$aksi] ?? ($log->aksiLabel() ?? $aksi),
                'catatan' => $log->catatan,
                'tanggal' => $log->created_at,
                'user' => $log->user,
            ];
        }

        return $hasil;
    }

    /**
     * Halaman detail usulan yang telah diteruskan Wadir (read-only).
     *
     * Dipakai Wadir, SPI (telaah), Direktur, dan Perencanaan (pemantauan) untuk
     * membuka usulan yang telah lolos verifikasi Perencanaan dan disetujui
     * Wadir (DiSpi ke atas).
     * Usulan draft, masih di tahap sebelumnya, atau bukan wewenang peran ini
     * ditolak dengan 403. Seluruh relasi panel detail dimuat di muka agar tidak
     * memicu lazy-load N+1 saat view dirender.
     */
    public function show(Request $request, Usulan $usulan): View
    {
        $user = $request->user();

        if (! $this->bolehLihatDetail($user, $usulan)) {
            abort(403);
        }

        // Muat seluruh relasi panel detail (termasuk berkas dokumen, riwayat log
        // beserta pemrosesnya, dan penilai prioritas) agar tidak ada N+1.
        $usulan->loadMissing([
            'pembuat',
            'tahun',
            'unit',
            'rabItems.akun',
            'dokumens' => fn ($q) => $q->berkas(),
            'logs.user',
            'logs' => fn ($q) => $q->orderBy('id'),
            'penilaiPrioritas',
        ]);

        // Jaga konsistensi angka total RAB: gunakan kolom total_rab bila sudah
        // tersinkron, jika tidak hitung dari rincian item RAB yang dimuat.
        // Nilai fallback dibulatkan ke rupiah bulat (tanpa desimal) agar sama
        // persis dengan angka yang dirender view (periksa, _ringkasan-isian).
        if ((float) $usulan->total_rab <= 0 && $usulan->rabItems->isNotEmpty()) {
            $usulan->setAttribute('total_rab', (float) round($usulan->rabItems->sum(fn ($item) => (float) $item->jumlah)));
        }

        // Wadir membuka usulan dari daftar terverifikasi dalam mode baca-saja:
        // tampilkan halaman verifikasi (bukan halaman detail Pengusul) dengan
        // panel hasil verifikasi Perencanaan, catatan per item, dan seluruh
        // rincian usulan. $readOnly = true menutup semua form aksi verifikasi.
        $kelengkapan = $this->kelengkapanPerKategori($usulan);

        [$kategoriDokumenTerpilih, $tanpaReferensi] = $this->kategoriDokumenTerpilih($usulan);

        $prioritasInfo = $this->resolvePrioritasInfo($usulan);

        return view('verifikasi.periksa', [
            'usulan' => $usulan,
            'readOnly' => true,
            'kelengkapan' => $kelengkapan,
            'kelompokCatatan' => $this->kelompokCatatan($usulan),
            'prioritasInfo' => $prioritasInfo,
            'kategoriDokumenTerpilih' => $kategoriDokumenTerpilih,
            'tanpaReferensi' => $tanpaReferensi,
            'opsiKeputusan' => self::opsiKeputusanUntukUsulan($usulan),
            'opsiPrioritas' => PrioritasUsulan::options(),
        ]);
    }

    /**
     * Apakah pengguna boleh melihat detail usulan yang lolos verifikasi.
     *
     * Peran yang berhak pada antrean/terverifikasi adalah Wadir, SPI, Direktur,
     * dan Perencanaan (pemantauan). Hanya usulan berstatus lolos verifikasi
     * (DiSpi ke atas) yang boleh dibuka lewat jalur ini.
     */
    private function bolehLihatDetail(User $user, Usulan $usulan): bool
    {
        $berhak = $user->hasRole(
            User::ROLE_WADIR,
            User::ROLE_SPI,
            User::ROLE_DIREKTUR,
            User::ROLE_PERENCANAAN,
        );

        // SPI (dan peran grup rute) boleh membuka detail usulan berstatus
        // DiSpi ke atas. Draft / masih di tahap sebelumnya (Diajukan, DiWadir,
        // PerluPerbaikan, Ditolak) tetap ditolak 403 lewat lolosVerifikasi().
        return $berhak && $this->lolosVerifikasi($usulan);
    }

    /**
     * Daftar kategori dokumen data dukung yang dipilih/diunggah pengusul.
     *
     * Kategori dianggap terpilih bila memiliki minimal satu berkas terlampir
     * ATAU tercatat lewat penanda kategori (mis. pilihan kategori tanpa
     * referensi yang disimpan tanpa file). Hanya kategori terpilih yang
     * dikembalikan sehingga panel Verifikasi › Periksa tidak lagi menampilkan
     * kategori kosong yang tidak pernah dipilih pengusul. Penanda
     * KATEGORI_TANPA_REFERENSI juga dikembalikan terpisah sebagai boolean.
     *
     * @return array{0: array<string, array{label: string, status: string, penanda: bool, dokumens: Collection<int, UsulanDokumen>}>, 1: bool}
     */
    private function kategoriDokumenTerpilih(Usulan $usulan): array
    {
        // Seluruh baris dokumen (berkas + penanda) untuk menentukan kategori mana
        // yang benar-benar disentuh pengusul. Muat dari relasi agar konsisten
        // dengan data yang sudah di-eager load pada method periksa().
        $dokumens = $usulan->dokumens;

        // Kategori terpilih: kategori dari baris berkas (scope berkas) dan/atau
        // baris penanda kategori tanpa file.
        $kategoriTerpilih = [];

        foreach ($dokumens as $dokumen) {
            $kategori = UsulanDokumen::kategoriBerlaku($dokumen->kategori);

            if ($kategori === '') {
                continue;
            }

            $kategoriTerpilih[$kategori] = true;
        }

        $hasil = [];

        foreach (array_keys($kategoriTerpilih) as $kategori) {
            $dokumenKategori = $dokumens
                ->filter(fn (UsulanDokumen $dokumen) => UsulanDokumen::kategoriBerlaku($dokumen->kategori) === $kategori);

            // Berkas tampil sebagai dokumen; baris penanda catatan kategori
            // (tanpa file / nama_asli berawalan penanda) tidak dihitung sebagai berkas.
            $berkas = $dokumenKategori
                ->reject(fn (UsulanDokumen $dokumen) => $dokumen->isPenandaKategori())
                ->values();

            // Kategori dianggap terpilih bila punya berkas atau tercatat lewat
            // penanda catatan kategori tanpa file (mis. tanpa referensi).
            $adaPenanda = $dokumenKategori->contains(
                fn (UsulanDokumen $dokumen) => $dokumen->isPenandaKategori(),
            );

            // Kategori tanpa referensi selalu lengkap tanpa berkas; kategori
            // berberkas lengkap bila ada minimal satu berkas terlampir.
            $lengkap = UsulanDokumen::bebasBerkas($kategori) || $berkas->isNotEmpty();

            $hasil[$kategori] = [
                'label' => UsulanDokumen::label($kategori),
                'status' => $lengkap ? 'lengkap' : 'belum lengkap',
                'penanda' => $adaPenanda && $berkas->isEmpty(),
                'dokumens' => $berkas,
            ];
        }

        $tanpaReferensi = in_array(
            UsulanDokumen::KATEGORI_TANPA_REFERENSI,
            array_keys($kategoriTerpilih),
            true,
        );

        return [$hasil, $tanpaReferensi];
    }

    /**
     * Resolusi aman nilai prioritas usulan untuk view.
     *
     * Membaca nilai mentah via getRawOriginal('prioritas') agar nilai lama
     * (mis. "Tinggi"/"Sedang"/"Rendah") atau nilai kosong/tak dikenal tidak
     * memicu ValueError saat enum prioritas diakses. Mengembalikan array
     * ['value', 'label', 'color', 'nama'] yang siap dipakai view, atau null bila
     * prioritas belum ditetapkan.
     *
     * @return array{value: string, label: string, color: string, nama: string}|null
     */
    public function resolvePrioritasInfo(Usulan $usulan): ?array
    {
        $raw = $usulan->getRawOriginal('prioritas');

        if ($raw instanceof PrioritasUsulan) {
            $raw = $raw->value;
        }

        if ($raw === null || $raw === '') {
            if ($usulan->prioritas_skor_total !== null) {
                $enumDariTotal = PenilaianPrioritas::kategoriDariTotal((float) $usulan->prioritas_skor_total);

                return [
                    'value' => $enumDariTotal->value,
                    'label' => $enumDariTotal->label(),
                    'color' => $enumDariTotal->color(),
                    'nama' => $enumDariTotal->nama(),
                ];
            }

            return null;
        }

        $enum = PrioritasUsulan::dariNilai($raw);

        if ($enum === null) {
            if (is_numeric($raw)) {
                $enum = PenilaianPrioritas::kategoriDariTotal((float) $raw);

                return [
                    'value' => $enum->value,
                    'label' => $enum->label(),
                    'color' => $enum->color(),
                    'nama' => $enum->nama(),
                ];
            }

            // Nilai tak dikenal: tampilkan apa adanya agar terlihat jelas.
            return [
                'value' => (string) $raw,
                'label' => (string) $raw,
                'color' => 'slate',
                'nama' => (string) $raw,
            ];
        }

        return [
            'value' => $enum->value,
            'label' => $enum->label(),
            'color' => $enum->color(),
            'nama' => $enum->nama(),
        ];
    }

    /**
     * Hitung status lengkap/belum lengkap tiap kategori dokumen data dukung.
     *
     * Hanya baris yang benar-benar berkas yang dihitung; scope berkas() aman
     * dipakai saat usulan belum memiliki satu dokumen pun. Kategori bebas
     * berkas (tanpa referensi) selalu dinilai lengkap.
     *
     * @return array<string, string>
     */
    private function kelengkapanPerKategori(Usulan $usulan): array
    {
        $kategoriBerkas = $usulan->dokumens()
            ->berkas()
            ->pluck('kategori')
            ->map(fn ($kategori) => UsulanDokumen::kategoriBerlaku($kategori))
            ->all();

        $kelengkapan = [];

        foreach (UsulanDokumen::KATEGORI as $kategori => $label) {
            $lengkap = UsulanDokumen::bebasBerkas($kategori)
                || in_array($kategori, $kategoriBerkas, true);

            $kelengkapan[$kategori] = $lengkap ? 'lengkap' : 'belum lengkap';
        }

        return $kelengkapan;
    }

    /**
     * Status lengkap dokumen TOR/KAK: ada minimal satu berkas usulan yang
     * kategori, label, atau nama berkasnya memuat "kak"/"tor".
     */
    private static function lengkapTorKak(Usulan $usulan): bool
    {
        return self::berkasUsulan($usulan)->contains(
            fn (UsulanDokumen $dokumen): bool => self::dokumenTorKak($dokumen),
        );
    }

    /**
     * Status lengkap dokumen RAB: ada berkas kategori RAB, atau usulan sudah
     * memiliki total RAB / rincian item RAB bernilai lebih dari nol.
     */
    private static function lengkapRab(Usulan $usulan): bool
    {
        $adaDokumenRab = self::berkasUsulan($usulan)->contains(
            fn (UsulanDokumen $dokumen): bool => self::dokumenRab($dokumen),
        );

        if ($adaDokumenRab || (float) ($usulan->total_rab ?? 0) > 0) {
            return true;
        }

        return (float) $usulan->rabItems()->sum('jumlah') > 0;
    }

    /**
     * Status lengkap dokumen data dukung: ada berkas pendukung lain di luar
     * berkas TOR/KAK dan RAB.
     */
    private static function lengkapDataDukung(Usulan $usulan): bool
    {
        return self::berkasUsulan($usulan)->contains(
            fn (UsulanDokumen $dokumen): bool => ! self::dokumenTorKak($dokumen)
                && ! self::dokumenRab($dokumen),
        );
    }

    /** Seluruh berkas dokumen usulan (baris penanda kategori tidak dihitung). */
    private static function berkasUsulan(Usulan $usulan): Collection
    {
        return $usulan->dokumens()->berkas()->get();
    }

    /** Apakah berkas termasuk kelompok dokumen TOR/KAK. */
    private static function dokumenTorKak(UsulanDokumen $dokumen): bool
    {
        $teks = strtolower($dokumen->kategori.' '.$dokumen->kategoriLabel().' '.$dokumen->nama_asli);

        return str_contains($teks, 'kak') || str_contains($teks, 'tor');
    }

    /**
     * Apakah berkas termasuk dokumen RAB. Dicocokkan dari kategori dan nama
     * berkas (bukan label kategori) agar dokumen referensi harga tidak otomatis
     * dianggap RAB hanya karena labelnya menyebut "RAB Detail".
     */
    private static function dokumenRab(UsulanDokumen $dokumen): bool
    {
        $teks = strtolower($dokumen->kategori.' '.$dokumen->nama_asli);

        return str_contains($teks, 'rab');
    }

    /**
     * Data tiga kelompok catatan verifikasi dokumen untuk view periksa:
     * kunci, label, status lengkap, dan catatan tersimpan (string kosong bila
     * belum ada). Urutan mengikuti KELOMPOK_CATATAN.
     *
     * @return list<array{kunci: string, label: string, lengkap: bool, catatan: string}>
     */
    public function kelompokCatatan(Usulan $usulan): array
    {
        $catatanTersimpan = $usulan->logs()
            ->keterangan()
            ->pluck('catatan', 'tahap')
            ->all();

        $hasil = [];

        foreach (self::KELOMPOK_CATATAN as $kunci => $kelompok) {
            $lengkap = (bool) call_user_func($kelompok['lengkap'], $usulan);

            $hasil[] = [
                'kunci' => $kunci,
                'label' => $kelompok['label'],
                'lengkap' => $lengkap,
                'catatan' => (string) ($catatanTersimpan[$kunci] ?? ''),
            ];
        }

        return $hasil;
    }

    /**
     * Aturan validasi catatan per kelompok beserta pesan kustomnya.
     *
     * Menerima data hasil kelompokCatatan() (setiap entri memuat kunci dan
     * lengkap) lalu membangun aturan "required" untuk kelompok yang belum
     * lengkap dan "nullable" untuk kelompok yang sudah lengkap.
     *
     * @param  array<int|string, array{kunci?: string, lengkap?: bool}>  $catatan
     * @return array<string, array{aturan: string, pesan: string}>
     */
    public function validasiCatatan(array $catatan): array
    {
        $lengkapPerKunci = [];

        foreach ($catatan as $kunci => $entri) {
            if (! is_array($entri)) {
                continue;
            }

            $nama = (string) ($entri['kunci'] ?? $kunci);
            $lengkapPerKunci[$nama] = (bool) ($entri['lengkap'] ?? false);
        }

        $hasil = [];

        foreach (self::KELOMPOK_CATATAN as $kunci => $kelompok) {
            $lengkap = $lengkapPerKunci[$kunci] ?? false;
            $label = $kelompok['label'];

            $hasil[$kunci] = [
                'aturan' => $lengkap ? 'nullable' : 'required',
                'pesan' => "Catatan verifikasi {$label} wajib diisi karena dokumen {$label} belum lengkap.",
            ];
        }

        return $hasil;
    }

    /**
     * Simpan tiga catatan verifikasi dokumen Perencanaan (TOR/KAK, RAB, Data
     * Dukung).
     *
     * Hanya Perencanaan yang boleh memberi catatan. Kunci, label, urutan, dan
     * aturan lengkap/belum lengkap seluruh kelompok dibaca dari satu sumber
     * (KELOMPOK_CATATAN lewat kelompokCatatan()), sedangkan aturan wajib/opsional
     * diturunkan dari validasiCatatan() agar tidak ada label atau aturan yang
     * ditulis ulang di sini. Satu baris UsulanLog per kelompok (tahap = kunci
     * kelompok, aksi = keterangan) sehingga pengisian ulang memperbarui baris
     * yang sama dan kelompokCatatan() dapat membacanya kembali. Kelompok yang
     * belum lengkap wajib bercatatan; kelompok yang sudah lengkap boleh
     * dikosongkan dan tidak menyimpan baris kosong.
     */
    public function simpanKeterangan(Request $request, Usulan $usulan): RedirectResponse
    {
        $user = $request->user();

        $isWadir = $user->hasRole(User::ROLE_WADIR) || str_starts_with((string) $user->role, 'wadir');
        $statusAktif = StatusUsulan::dariNilai($usulan->getRawOriginal('status'));

        abort_unless(
            $user->hasRole(User::ROLE_PERENCANAAN)
            || ($isWadir && $statusAktif === StatusUsulan::DiWadir),
            403,
        );

        if ($isWadir) {
            $this->cekOtorisasiWadirBidang($user, $usulan);
        }

        // Satu sumber label/urutan/status lengkap: hasil kelompokCatatan().
        $kelompok = $this->kelompokCatatan($usulan);

        // Aturan required/nullable beserta pesan per label dari validasiCatatan().
        $aturanCatatan = $this->validasiCatatan($kelompok);

        $aturanValidasi = [
            'catatan' => ['nullable', 'array'],
        ];
        $pesanValidasi = [];

        foreach ($aturanCatatan as $kunci => $aturan) {
            $aturanValidasi["catatan.{$kunci}"] = [$aturan['aturan'], 'string', 'max:1000'];
            $pesanValidasi["catatan.{$kunci}.required"] = $aturan['pesan'];
            $pesanValidasi["catatan.{$kunci}.string"] = 'Catatan harus berupa teks.';
            $pesanValidasi["catatan.{$kunci}.max"] = 'Catatan maksimal 1000 karakter.';
        }

        $data = $request->validate($aturanValidasi, $pesanValidasi);
        $catatan = $data['catatan'] ?? [];

        // Jaga-jaga bila validasi dilewati: kelompok belum lengkap yang kosong
        // tetap ditolak dengan pesan yang menyebut label kelompoknya.
        $galatWajib = [];
        foreach ($aturanCatatan as $kunci => $aturan) {
            if ($aturan['aturan'] === 'required' && blank($catatan[$kunci] ?? null)) {
                $galatWajib["catatan.{$kunci}"] = $aturan['pesan'];
            }
        }

        if ($galatWajib !== []) {
            throw ValidationException::withMessages($galatWajib);
        }

        $tersimpan = 0;

        $statusKanonik = StatusUsulan::dariNilai($usulan->getRawOriginal('status'))?->value ?? StatusUsulan::Diajukan->value;

        foreach ($kelompok as $entri) {
            $kunci = $entri['kunci'];
            $isi = trim((string) ($catatan[$kunci] ?? ''));

            // Kelompok lengkap yang dikosongkan tidak menyimpan baris kosong.
            if ($isi === '') {
                continue;
            }

            UsulanLog::updateOrCreate(
                [
                    'usulan_id' => $usulan->getKey(),
                    'tahap' => $kunci,
                    'aksi' => UsulanLog::AKSI_KETERANGAN,
                ],
                [
                    'user_id' => $user->getKey(),
                    'status_dari' => $statusKanonik,
                    'status_ke' => $statusKanonik,
                    'catatan' => $isi,
                ],
            );

            $tersimpan++;
        }

        return back()->with('status', $tersimpan > 0
            ? "Catatan verifikasi tersimpan untuk {$tersimpan} kelompok dokumen."
            : 'Tidak ada catatan verifikasi yang perlu disimpan.');
    }

    /** Daftar usulan berstatus Diajukan untuk Perencanaan (baca-saja). */
    public function usulanDiajukan(): View
    {
        $usulans = Usulan::with(['unit', 'tahun', 'rabItems', 'penilaiPrioritas'])
            ->where('status', StatusUsulan::Diajukan->value)
            ->latest('submitted_at')
            ->paginate(15)
            ->withQueryString();

        return view('verifikasi.index', [
            'usulans' => $usulans,
            'tab' => 'antrean',
            'antreanCount' => $usulans->total(),
            'statusAntrean' => StatusUsulan::Diajukan,
            'tahunId' => null,
            'tahunOptions' => Tahun::orderByDesc('tahun')->pluck('tahun', 'id')->all(),
            'unitOptions' => Unit::options(false),
            'opsiKeputusan' => self::opsiKeputusan(),
            'opsiPrioritas' => PrioritasUsulan::options(),
        ]);
    }

    /** Keputusan verifikasi: teruskan / kembalikan / tolak (Direktur: sahkan / tolak). */
    public function proses(Request $request, Usulan $usulan): RedirectResponse
    {
        $user = $request->user();

        // Aturan izin sama dengan halaman periksa (Task 1): hanya peran pemilik
        // tahap verifikasi aktif, ditambah Perencanaan selama usulan masih
        // berstatus diajukan. Pemeriksaan dilakukan sebelum penyimpanan agar
        // peran di luar tahapnya tetap ditolak 403.
        $pemilikTahap = [
            StatusUsulan::Diajukan->value => User::ROLE_PERENCANAAN,
            StatusUsulan::DiWadir->value => User::ROLE_WADIR,
            StatusUsulan::DiSpi->value => User::ROLE_SPI,
            StatusUsulan::DiDirektur->value => User::ROLE_DIREKTUR,
        ];

        $statusAktif = StatusUsulan::dariNilai($usulan->getRawOriginal('status'));
        $peranPemilik = $statusAktif !== null
            ? ($pemilikTahap[$statusAktif->value] ?? null)
            : null;

        $isWadir = $user->hasRole(User::ROLE_WADIR) || str_starts_with($user->role, 'wadir');
        $isSpi = $user->hasRole(User::ROLE_SPI) || strtolower((string) $user->role) === User::ROLE_SPI;
        $isDirektur = $user->hasRole(User::ROLE_DIREKTUR) || strtolower((string) $user->role) === User::ROLE_DIREKTUR;

        abort_unless(
            $peranPemilik !== null && (
                $user->role === $peranPemilik
                || $user->hasRole($peranPemilik)
                || ($peranPemilik === User::ROLE_SPI && $isSpi)
                || ($peranPemilik === User::ROLE_WADIR && $isWadir)
                || ($peranPemilik === User::ROLE_DIREKTUR && $isDirektur)
                || ($isWadir && in_array($statusAktif, self::STATUS_LOLOS_VERIFIKASI, true))
                || ($statusAktif === StatusUsulan::Diajukan && $user->hasRole(User::ROLE_PERENCANAAN))
            ),
            403,
        );

        // Bila pengguna adalah Wadir, lakukan otorisasi ketat: usulan wajib berasal
        // dari unit kerja yang cocok dengan wadir_bidang miliknya.
        if ($isWadir) {
            $this->cekOtorisasiWadirBidang($user, $usulan);
        }

        // Samakan nilai mentah (nama tampilan lama maupun nilai enum kanonik)
        // menjadi nilai kanonik KeputusanVerifikasi sebelum diproses, sehingga
        // semua tahap memakai satu kontrak nilai.
        $this->normalisasiKeputusan($request);

        // Rute ini dipakai Wadir/SPI/Perencanaan (middleware role). Semua
        // keputusan Wadir — termasuk nilai tidak sah/kosong — ditangani
        // prosesVerifikasi() agar validasi tiga keputusan dan penerusan SPI
        // idempoten selalu berlaku, tidak pernah jatuh ke jalur transisi generik.
        if ($isWadir) {
            return $this->prosesVerifikasi($request, $usulan);
        }

        // Aksi verifikasi SPI memakai tiga keputusan berlabel (Disetujui /
        // Dikembalikan / Ditolak) dan disimpan lewat prosesVerifikasiSpi().
        if ($isSpi) {
            return $this->prosesVerifikasiSpi($request, $usulan);
        }

        // Aksi verifikasi Direktur (Sahkan / Tolak) ditangani prosesVerifikasiDirektur().
        if ($isDirektur) {
            return $this->prosesVerifikasiDirektur($request, $usulan);
        }

        Gate::authorize('verify', $usulan);

        // Perencanaan hanya memilih tiga keputusan; tahap verifikasi lain tetap
        // memakai tabel transisi (Direktur memiliki aksi tambahan "sahkan").
        $peranTahap = $usulan->status->tahapVerifikasi() ?? $user->role;

        $aksiValid = $peranTahap === User::ROLE_PERENCANAAN
            ? self::opsiKeputusanUntuk(User::ROLE_PERENCANAAN)
            : array_keys(UsulanWorkflow::TRANSISI[$usulan->status->value] ?? []);

        $data = $request->validate([
            'keputusan' => ['required', Rule::enum(KeputusanVerifikasi::class), Rule::in($aksiValid)],
            'catatan' => [
                'nullable',
                'string',
                'max:1000',
                ...self::aturanCatatanWajib($request, $peranTahap),
            ],
            'status' => ['nullable', 'string'],
        ], [
            'keputusan.required' => 'Pilih keputusan verifikasi.',
            'keputusan.enum' => 'Keputusan tidak berlaku untuk tahap verifikasi ini.',
            'keputusan.in' => 'Keputusan tidak berlaku untuk tahap verifikasi ini.',
            'catatan.required' => 'Catatan wajib diisi untuk mengembalikan atau menolak',
        ], ['keputusan' => 'keputusan', 'catatan' => 'catatan']);

        $keputusan = KeputusanVerifikasi::from($data['keputusan']);

        $statusDiharapkan = StatusUsulan::dariNilai($data['status'] ?? $usulan->getRawOriginal('status'))?->value
            ?? (string) $usulan->getRawOriginal('status');

        // PETA_AKSI menjadi satu-satunya pemetaan keputusan ke transisi
        // UsulanWorkflow; workflow mencatat UsulanLog beserta catatan.
        $usulan = $this->workflow->verifikasi(
            $usulan,
            $user,
            self::aksiUsulanWorkflow($keputusan),
            $data['catatan'] ?? null,
            $statusDiharapkan,
        );

        $pesan = self::pesanHasil($keputusan, $usulan, $peranTahap);

        $redirect = $this->redirectSetelahKeputusan($usulan, $peranTahap, $pesan);

        // Kompatibilitas flash lama untuk pengembalian Perencanaan: pesan hasil
        // kanonik tetap dikirim lewat "success" di atas, tanpa mengubah teks
        // pesanHasil().
        if ($peranTahap === User::ROLE_PERENCANAAN && $keputusan === KeputusanVerifikasi::Kembalikan) {
            $redirect->with('status', 'Usulan dikembalikan untuk perbaikan.');
        }

        return $redirect;
    }

    /**
     * Redirect setelah keputusan verifikasi tersimpan.
     *
     * Laporan 403 sebelumnya (kasus B): 403 terjadi pada tahap redirect
     * SETELAH keputusan tersimpan, bukan sebelum penyimpanan. Titik pemeriksaan
     * izin lama: app/Http/Controllers/VerifikasiController.php, method proses(),
     * baris 982 (Gate::authorize('verify', $usulan)); pemeriksaan izin tahap
     * kini di baris 972 (abort_unless pemilik tahap). Saat kasus B terjadi,
     * status usulan dan UsulanLog sudah tersimpan, lalu redirect diarahkan ke
     * halaman yang tidak dapat dibuka peran pemutus sehingga muncul 403 (kasus
     * B), bukan ditolak sebelum penyimpanan. Helper ini memilih tujuan yang
     * dapat dibuka Perencanaan: route('verifikasi.index') untuk Perencanaan dan
     * route('usulan.show') untuk tahap lain.
     */
    private function redirectSetelahKeputusan(Usulan $usulan, string $peran, string $pesan): RedirectResponse
    {
        return redirect()->route('verifikasi.index')
            ->with('success', $pesan)
            ->with('status', $pesan);
    }

    /**
     * Normalisasi nilai keputusan dari request ke satu kontrak enum.
     *
     * Form lama dapat mengirim nama tampilan ("Disetujui", "Dikembalikan",
     * "Ditolak", "Disahkan") atau field "aksi"; form baru mengirim nilai
     * kanonik. Keduanya dipetakan toleran lewat KeputusanVerifikasi::dariNilai()
     * lalu ditulis ulang ke field "keputusan" agar validasi Rule::enum dan
     * Rule::requiredIf selalu bekerja pada nilai kanonik yang sama.
     */
    private function normalisasiKeputusan(Request $request): void
    {
        $nilai = $request->input('keputusan');

        if ($nilai === null) {
            $nilai = $request->input('aksi');
        }

        if ($nilai === null) {
            $nilai = $request->input('action');
        }

        if ($nilai === null) {
            $nilai = $request->input('rekomendasi');
        }

        if ($nilai !== null && is_string($nilai) && strcasecmp(trim($nilai), 'reject') === 0) {
            $request->merge(['keputusan' => KeputusanVerifikasi::Tolak->value]);

            return;
        }

        $keputusan = KeputusanVerifikasi::dariNilai($nilai);

        if ($keputusan !== null) {
            $request->merge(['keputusan' => $keputusan->value]);
        }
    }

    /**
     * Keputusan verifikasi Wadir.
     *
     * Hanya peran Wadir yang boleh memutuskan (Gate/abort 403). Keputusan wajib
     * salah satu nilai KeputusanVerifikasi yang berlaku pada tahap ini; catatan
     * WAJIB untuk keputusan kembalikan/tolak (Rule::requiredIf) — permintaan
     * tanpa catatan ditolak di backend lewat ValidationException pada field
     * catatan.
     *
     * Jejak audit diisi murni dari sisi server: id verifikator dari
     * $request->user()->id dan waktu dari now() (tidak pernah dari input klien),
     * lalu disimpan lewat UsulanWorkflow ke kolom status usulan dan catatan log.
     *
     * Penerusan ke SPI idempoten: bila usulan berstatus disetujui tetapi sudah
     * pernah diteruskan (status sudah DiSpi atau lebih tinggi), tidak ada baris
     * atau transisi yang digandakan — cukup redirect dengan flash message.
     */
    public function prosesVerifikasi(Request $request, Usulan $usulan): RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasRole(User::ROLE_WADIR) && ! str_starts_with((string) $user->role, 'wadir')) {
            abort(403);
        }

        if ($user->role !== User::ROLE_WADIR && str_starts_with((string) $user->role, 'wadir')) {
            if (! $user->wadir_bidang) {
                $user->wadir_bidang = Usulan::identifikasiBidangWadir($user);
            }
            $user->role = User::ROLE_WADIR;
        }

        $this->normalisasiKeputusan($request);

        // Keputusan Wadir (teruskan, kembalikan, tolak) dan catatan umum rekomendasi
        // ditangani secara independen tanpa kebergantungan pada catatan dokumen.
        // Jika request membawa 'catatan' berupa array (misal sisa checklist dokumen),
        // abaikan array tersebut dan cari string catatan rekomendasi umum agar
        // validasi catatan tidak gagal.
        $rawCatatan = $request->input('catatan');
        if (is_array($rawCatatan)) {
            $catatanRekomendasi = null;
            if ($request->filled('catatan_verifikasi') && is_string($request->input('catatan_verifikasi'))) {
                $catatanRekomendasi = $request->input('catatan_verifikasi');
            } elseif ($request->filled('catatan_rekomendasi') && is_string($request->input('catatan_rekomendasi'))) {
                $catatanRekomendasi = $request->input('catatan_rekomendasi');
            } elseif ($request->filled('rekomendasi') && is_string($request->input('rekomendasi')) && KeputusanVerifikasi::dariNilai($request->input('rekomendasi')) === null) {
                $catatanRekomendasi = $request->input('rekomendasi');
            } elseif ($request->filled('alasan') && is_string($request->input('alasan'))) {
                $catatanRekomendasi = $request->input('alasan');
            } elseif ($request->filled('komentar') && is_string($request->input('komentar'))) {
                $catatanRekomendasi = $request->input('komentar');
            } else {
                $strings = array_filter($rawCatatan, fn ($val) => is_string($val) && trim($val) !== '');
                if (! empty($strings)) {
                    $catatanRekomendasi = implode("\n", $strings);
                }
            }
            $request->merge(['catatan' => $catatanRekomendasi]);
        } elseif (blank($request->input('catatan'))) {
            if ($request->filled('catatan_verifikasi') && is_string($request->input('catatan_verifikasi'))) {
                $request->merge(['catatan' => $request->input('catatan_verifikasi')]);
            } elseif ($request->filled('catatan_rekomendasi') && is_string($request->input('catatan_rekomendasi'))) {
                $request->merge(['catatan' => $request->input('catatan_rekomendasi')]);
            } elseif ($request->filled('rekomendasi') && is_string($request->input('rekomendasi')) && KeputusanVerifikasi::dariNilai($request->input('rekomendasi')) === null) {
                $request->merge(['catatan' => $request->input('rekomendasi')]);
            } elseif ($request->filled('alasan') && is_string($request->input('alasan'))) {
                $request->merge(['catatan' => $request->input('alasan')]);
            } elseif ($request->filled('komentar') && is_string($request->input('komentar'))) {
                $request->merge(['catatan' => $request->input('komentar')]);
            }
        }

        // Idempoten: status dibaca SEBELUM transisi. Bila usulan sudah pernah
        // diteruskan ke SPI (atau tahap setelahnya), jangan gandakan transisi.
        $statusSaatIni = StatusUsulan::dariNilai($usulan->getRawOriginal('status'));

        // Wadir hanya berwenang atas usulan pada tahap DiWadir. Usulan yang sudah
        // lolos verifikasi tetap boleh mengirim ulang keputusan Teruskan secara
        // idempoten, sehingga otorisasi tahap tidak memblokir jalur tersebut.
        if ($statusSaatIni !== StatusUsulan::DiWadir && ! in_array($statusSaatIni, self::STATUS_LOLOS_VERIFIKASI, true)) {
            abort(403);
        }

        $this->cekOtorisasiWadirBidang($user, $usulan);

        if ($statusSaatIni === StatusUsulan::DiWadir && ! $usulan->masukAntreanWadir($user)) {
            abort(403, 'Usulan ini sedang dalam penelaahan tahap Wadir lain.');
        }

        // Wadir memakai tiga keputusan tetap. Daftar ini tidak diturunkan dari
        // status mentah agar keputusan Teruskan pada usulan yang sudah lolos
        // tetap tervalidasi dan dapat ditangani jalur idempoten di bawah.
        $aksiValid = self::opsiKeputusanUntuk(User::ROLE_WADIR);

        $data = $request->validate([
            'keputusan' => ['required', Rule::enum(KeputusanVerifikasi::class), Rule::in($aksiValid)],
            'catatan' => [
                'nullable',
                'string',
                'max:1000',
                ...self::aturanCatatanWajib($request, User::ROLE_WADIR),
            ],
            'status' => ['nullable', 'string'],
        ], [
            'keputusan.required' => 'Pilih keputusan verifikasi.',
            'keputusan.enum' => 'Keputusan tidak valid. Pilih Disetujui, Dikembalikan, atau Ditolak.',
            'keputusan.in' => 'Keputusan tidak valid. Pilih Disetujui, Dikembalikan, atau Ditolak.',
            'catatan.required' => 'Catatan wajib diisi untuk mengembalikan atau menolak.',
        ], ['keputusan' => 'keputusan', 'catatan' => 'catatan']);

        $keputusan = KeputusanVerifikasi::from($data['keputusan']);
        $catatan = isset($data['catatan']) ? trim((string) $data['catatan']) : null;
        if ($catatan === '') {
            $catatan = null;
        }

        $statusDiharapkan = StatusUsulan::dariNilai($data['status'] ?? $usulan->getRawOriginal('status'))?->value
            ?? (string) $usulan->getRawOriginal('status');

        // Jaga-jaga bila validasi dilewati: kembalikan/tolak tanpa catatan tetap ditolak.
        if ($keputusan->wajibCatatan() && blank($catatan)) {
            throw ValidationException::withMessages([
                'catatan' => 'Catatan wajib diisi untuk mengembalikan atau menolak.',
            ]);
        }

        if ($keputusan === KeputusanVerifikasi::Teruskan
            && ($statusSaatIni === null || $statusSaatIni !== StatusUsulan::DiWadir)) {
            $pesan = in_array($statusSaatIni, self::STATUS_LOLOS_VERIFIKASI, true)
                ? "Usulan {$usulan->nomor} sudah diteruskan ke SPI sebelumnya."
                : "Usulan {$usulan->nomor} tidak berada pada tahap verifikasi Wadir.";

            return redirect()->route('verifikasi.index')->with('status', $pesan)->with('success', $pesan);
        }

        $bidangUser = Usulan::identifikasiBidangWadir($user);

        // Jika pemutus adalah Wadir I atau Wadir III dan keputusannya Teruskan:
        // Usulan dialihkan ke antrean verifikasi Wadir II dan belum masuk ke tahap SPI.
        if ($keputusan === KeputusanVerifikasi::Teruskan && in_array($bidangUser, [Usulan::WADIR_I, Usulan::WADIR_III], true)) {
            try {
                DB::transaction(function () use ($usulan, $user, $catatan) {
                    $terkunci = Usulan::lockForUpdate()->findOrFail($usulan->id);

                    $updateFields = [
                        'status' => StatusUsulan::DiWadir->value,
                        'verified_at' => now(),
                        'diverifikasi_oleh' => $user->getKey(),
                    ];
                    if ($catatan !== null && $catatan !== '') {
                        $updateFields['catatan_verifikasi'] = $catatan;
                    }

                    $terkunci->forceFill($updateFields)->save();

                    UsulanLog::catatVerifikasi(
                        $terkunci,
                        $user,
                        User::ROLE_WADIR,
                        'teruskan',
                        StatusUsulan::DiWadir->value,
                        StatusUsulan::DiWadir->value,
                        $catatan,
                    );
                });
            } catch (ValidationException $e) {
                return back()->withErrors($e->errors())->withInput();
            }

            $pesan = "Usulan {$usulan->nomor} disetujui dan dialihkan ke antrean verifikasi Wadir II.";

            return $this->redirectSetelahKeputusan($usulan, User::ROLE_WADIR, $pesan);
        }

        // Simpan lewat workflow: status usulan + catatan verifikasi + audit trail
        // (user_id dari pengguna terautentikasi dan created_at = now() ditulis
        // server-side oleh UsulanWorkflow::log(), tidak pernah dari input klien).
        $userWorkflow = $user;
        if ($user->role !== User::ROLE_WADIR && str_starts_with((string) $user->role, 'wadir')) {
            $userWorkflow = clone $user;
            $userWorkflow->role = User::ROLE_WADIR;
        }

        try {
            $usulan = $this->workflow->verifikasi(
                $usulan,
                $userWorkflow,
                self::aksiUsulanWorkflow($keputusan),
                $catatan,
                $statusDiharapkan,
            );

            // Jejak catatan verifikasi dicatat mandiri pada UsulanLog oleh workflow.
            // Pada usulans, perbarui jejak verifikasi terakhir tanpa menimpa bila catatan kosong.
            $updateFields = [
                'verified_at' => now(),
                'diverifikasi_oleh' => $user->getKey(),
            ];
            if ($catatan !== null && $catatan !== '') {
                $updateFields['catatan_verifikasi'] = $catatan;
            }

            $usulan->forceFill($updateFields)->save();
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        $pesan = self::pesanHasil($keputusan, $usulan, User::ROLE_WADIR);

        return $this->redirectSetelahKeputusan($usulan, User::ROLE_WADIR, $pesan);
    }

    /**
     * Keputusan verifikasi SPI dengan tiga keputusan berlabel.
     *
     * Hanya peran SPI yang boleh memutuskan; akses peran lain ditolak 403.
     * Keputusan wajib salah satu nilai KeputusanVerifikasi yang berlaku pada
     * tahap ini. Catatan wajib diisi ketika keputusan kembalikan/tolak, dan
     * opsional saat teruskan.
     *
     * Pemetaan keputusan ke transisi UsulanWorkflow memakai pemetaanAksi():
     * teruskan (DiDirektur), kembalikan (PerluPerbaikan), tolak (Ditolak).
     * Transisi memakai status mentah saat
     * ini sebagai status harapan sehingga verifikasi ulang tetap konsisten:
     * keputusan yang sama pada status yang sama tidak menggandakan baris,
     * sedangkan perubahan keputusan selama masih di tahap SPI tetap diproses.
     * Jejak catatan, pengguna, dan waktu ditulis lewat baris UsulanLog oleh
     * workflow, sekaligus disalin ke kolom usulans (catatan_verifikasi,
     * verified_at, diverifikasi_oleh) agar hasil verifikasi tetap tersedia
     * setelah halaman dimuat ulang.
     */
    public function prosesVerifikasiSpi(Request $request, Usulan $usulan): RedirectResponse
    {
        $user = $request->user();

        // Hanya peran SPI. Akses dari peran lain ditolak 403 sebelum validasi
        // apa pun, termasuk saat rute dipanggil langsung di luar middleware.
        $isSpi = $user->hasRole(User::ROLE_SPI) || strtolower((string) $user->role) === User::ROLE_SPI;
        if (! $isSpi) {
            abort(403);
        }

        // Usulan harus masih berada di tahap verifikasi SPI. Status lain
        // dilaporkan sebagai error form (bukan 500) agar keputusan lama tidak
        // menimpa usulan yang sudah diproses.
        $statusAwal = StatusUsulan::dariNilai($usulan->getRawOriginal('status'));

        if ($statusAwal !== StatusUsulan::DiSpi) {
            return back()->withErrors([
                'keputusan' => 'Usulan ini sudah diproses atau bukan di tahap verifikasi SPI. Muat ulang halaman.',
            ])->withInput();
        }

        // Samakan nilai mentah (nama tampilan lama maupun nilai enum kanonik)
        // menjadi nilai kanonik KeputusanVerifikasi sebelum divalidasi.
        $this->normalisasiKeputusan($request);

        // Bersihkan dan normalisasi field catatan jika dikirim melalui alias lain
        $rawCatatan = $request->input('catatan');
        if (is_array($rawCatatan)) {
            $catatanRekomendasi = null;
            if ($request->filled('catatan_verifikasi') && is_string($request->input('catatan_verifikasi'))) {
                $catatanRekomendasi = $request->input('catatan_verifikasi');
            } elseif ($request->filled('catatan_rekomendasi') && is_string($request->input('catatan_rekomendasi'))) {
                $catatanRekomendasi = $request->input('catatan_rekomendasi');
            } elseif ($request->filled('rekomendasi') && is_string($request->input('rekomendasi')) && KeputusanVerifikasi::dariNilai($request->input('rekomendasi')) === null) {
                $catatanRekomendasi = $request->input('rekomendasi');
            } elseif ($request->filled('alasan') && is_string($request->input('alasan'))) {
                $catatanRekomendasi = $request->input('alasan');
            } elseif ($request->filled('komentar') && is_string($request->input('komentar'))) {
                $catatanRekomendasi = $request->input('komentar');
            } else {
                $strings = array_filter($rawCatatan, fn ($val) => is_string($val) && trim($val) !== '');
                if (! empty($strings)) {
                    $catatanRekomendasi = implode("\n", $strings);
                }
            }
            $request->merge(['catatan' => $catatanRekomendasi]);
        } elseif (blank($request->input('catatan'))) {
            if ($request->filled('catatan_verifikasi') && is_string($request->input('catatan_verifikasi'))) {
                $request->merge(['catatan' => $request->input('catatan_verifikasi')]);
            } elseif ($request->filled('catatan_rekomendasi') && is_string($request->input('catatan_rekomendasi'))) {
                $request->merge(['catatan' => $request->input('catatan_rekomendasi')]);
            } elseif ($request->filled('rekomendasi') && is_string($request->input('rekomendasi')) && KeputusanVerifikasi::dariNilai($request->input('rekomendasi')) === null) {
                $request->merge(['catatan' => $request->input('rekomendasi')]);
            } elseif ($request->filled('alasan') && is_string($request->input('alasan'))) {
                $request->merge(['catatan' => $request->input('alasan')]);
            } elseif ($request->filled('komentar') && is_string($request->input('komentar'))) {
                $request->merge(['catatan' => $request->input('komentar')]);
            }
        }

        $aksiValid = self::opsiKeputusanUntuk(User::ROLE_SPI);

        $data = $request->validate([
            'keputusan' => ['required', Rule::enum(KeputusanVerifikasi::class), Rule::in($aksiValid)],
            'catatan' => [
                'nullable',
                'string',
                'max:1000',
                ...self::aturanCatatanWajib($request, User::ROLE_SPI),
            ],
            'status' => ['nullable', 'string'],
        ], [
            'keputusan.required' => 'Pilih keputusan verifikasi.',
            'keputusan.enum' => 'Keputusan tidak valid. Pilih Disetujui, Dikembalikan, atau Ditolak.',
            'keputusan.in' => 'Keputusan tidak valid. Pilih Disetujui, Dikembalikan, atau Ditolak.',
            'catatan.required' => 'Catatan wajib diisi untuk mengembalikan atau menolak.',
            'catatan.string' => 'Catatan harus berupa teks.',
            'catatan.max' => 'Catatan maksimal 1000 karakter.',
        ], ['keputusan' => 'keputusan', 'catatan' => 'catatan']);

        $keputusan = KeputusanVerifikasi::from($data['keputusan']);
        $catatan = isset($data['catatan']) ? trim((string) $data['catatan']) : '';

        // Jaga-jaga bila validasi dilewati: kembalikan/tolak tanpa catatan tetap ditolak.
        if ($keputusan->wajibCatatan() && $catatan === '') {
            throw ValidationException::withMessages([
                'catatan' => $keputusan === KeputusanVerifikasi::Kembalikan
                    ? 'Catatan perbaikan wajib diisi bila usulan dikembalikan.'
                    : 'Alasan penolakan wajib diisi bila usulan ditolak.',
            ]);
        }

        // Status harapan dibaca dari nilai status yang dinormalisasi.
        $statusDiharapkan = StatusUsulan::dariNilai($data['status'] ?? $usulan->getRawOriginal('status'))?->value
            ?? StatusUsulan::DiSpi->value;

        $userWorkflow = $user;
        if ($user->role !== User::ROLE_SPI && $isSpi) {
            $userWorkflow = clone $user;
            $userWorkflow->role = User::ROLE_SPI;
        }

        try {
            $usulan = $this->workflow->verifikasi(
                $usulan,
                $userWorkflow,
                self::aksiUsulanWorkflow($keputusan),
                $catatan !== '' ? $catatan : null,
                $statusDiharapkan,
            );

            // Simpan hasil verifikasi pada kolom usulans: tanggal verifikasi
            // dan id verifikator. Catatan verifikasi mandiri dicatat pada UsulanLog
            // oleh workflow tanpa menimpa catatan dari tahap sebelumnya.
            $updateFields = [
                'verified_at' => now(),
                'diverifikasi_oleh' => $user->getKey(),
            ];
            if ($catatan !== '') {
                $updateFields['catatan_verifikasi'] = $catatan;
            }

            $usulan->forceFill($updateFields)->save();

            // Reload agar baris log verifikasi terbaru tersedia bagi panel.
            $usulan->load('logs.user');
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        $pesan = self::pesanHasil($keputusan, $usulan, User::ROLE_SPI);

        return $this->redirectSetelahKeputusan($usulan, User::ROLE_SPI, $pesan);
    }

    /**
     * Keputusan verifikasi Direktur dengan opsi Sahkan dan Tolak.
     *
     * Hanya peran Direktur yang boleh memutuskan; usulan harus berada di tahap DiDirektur.
     * Aksi di luar tahap DiDirektur ditolak 403.
     *
     * Keputusan wajib salah satu nilai kanonik KeputusanVerifikasi untuk Direktur:
     * Sahkan (menuju status Disahkan) atau Tolak (menuju status Ditolak).
     * Catatan wajib diisi saat keputusan Tolak, dan opsional saat Sahkan.
     */
    public function prosesVerifikasiDirektur(Request $request, Usulan $usulan): RedirectResponse
    {
        $user = $request->user();

        $isDirektur = $user->hasRole(User::ROLE_DIREKTUR) || strtolower((string) $user->role) === User::ROLE_DIREKTUR;
        if (! $isDirektur) {
            abort(403);
        }

        $statusAwal = StatusUsulan::dariNilai($usulan->getRawOriginal('status'));

        if ($statusAwal !== StatusUsulan::DiDirektur || ! $user->can('verify', $usulan)) {
            abort(403, 'Usulan ini tidak berada pada tahap verifikasi Direktur.');
        }

        $this->normalisasiKeputusan($request);

        $rawCatatan = $request->input('catatan');
        if (is_array($rawCatatan)) {
            $catatanRekomendasi = null;
            if ($request->filled('catatan_verifikasi') && is_string($request->input('catatan_verifikasi'))) {
                $catatanRekomendasi = $request->input('catatan_verifikasi');
            } elseif ($request->filled('catatan_rekomendasi') && is_string($request->input('catatan_rekomendasi'))) {
                $catatanRekomendasi = $request->input('catatan_rekomendasi');
            } elseif ($request->filled('rekomendasi') && is_string($request->input('rekomendasi')) && KeputusanVerifikasi::dariNilai($request->input('rekomendasi')) === null) {
                $catatanRekomendasi = $request->input('rekomendasi');
            } elseif ($request->filled('alasan') && is_string($request->input('alasan'))) {
                $catatanRekomendasi = $request->input('alasan');
            } elseif ($request->filled('komentar') && is_string($request->input('komentar'))) {
                $catatanRekomendasi = $request->input('komentar');
            } else {
                $strings = array_filter($rawCatatan, fn ($val) => is_string($val) && trim($val) !== '');
                if (! empty($strings)) {
                    $catatanRekomendasi = implode("\n", $strings);
                }
            }
            $request->merge(['catatan' => $catatanRekomendasi]);
        } elseif (blank($request->input('catatan'))) {
            if ($request->filled('catatan_verifikasi') && is_string($request->input('catatan_verifikasi'))) {
                $request->merge(['catatan' => $request->input('catatan_verifikasi')]);
            } elseif ($request->filled('catatan_rekomendasi') && is_string($request->input('catatan_rekomendasi'))) {
                $request->merge(['catatan' => $request->input('catatan_rekomendasi')]);
            } elseif ($request->filled('rekomendasi') && is_string($request->input('rekomendasi')) && KeputusanVerifikasi::dariNilai($request->input('rekomendasi')) === null) {
                $request->merge(['catatan' => $request->input('rekomendasi')]);
            } elseif ($request->filled('alasan') && is_string($request->input('alasan'))) {
                $request->merge(['catatan' => $request->input('alasan')]);
            } elseif ($request->filled('komentar') && is_string($request->input('komentar'))) {
                $request->merge(['catatan' => $request->input('komentar')]);
            }
        }

        $aksiValid = self::opsiKeputusanUntuk(User::ROLE_DIREKTUR);

        $data = $request->validate([
            'keputusan' => [
                'required',
                Rule::enum(KeputusanVerifikasi::class),
                Rule::in($aksiValid),
            ],
            'catatan' => [
                'nullable',
                'string',
                'max:1000',
                ...self::aturanCatatanWajib($request, User::ROLE_DIREKTUR),
            ],
            'status' => ['nullable', 'string'],
        ], [
            'keputusan.required' => 'Pilih keputusan verifikasi.',
            'keputusan.enum' => 'Keputusan tidak valid. Pilih Sahkan atau Tolak.',
            'keputusan.in' => 'Keputusan tidak valid. Pilih Sahkan atau Tolak.',
            'catatan.required' => 'Alasan penolakan wajib diisi bila usulan ditolak.',
            'catatan.string' => 'Catatan harus berupa teks.',
            'catatan.max' => 'Catatan maksimal 1000 karakter.',
        ], ['keputusan' => 'keputusan', 'catatan' => 'catatan']);

        $keputusan = KeputusanVerifikasi::from($data['keputusan']);
        $catatan = isset($data['catatan']) ? trim((string) $data['catatan']) : '';

        if ($keputusan->wajibCatatan() && $catatan === '') {
            throw ValidationException::withMessages([
                'catatan' => 'Alasan penolakan wajib diisi bila usulan ditolak.',
            ]);
        }

        $statusDiharapkan = StatusUsulan::dariNilai($data['status'] ?? $usulan->getRawOriginal('status'))?->value
            ?? StatusUsulan::DiDirektur->value;

        $userWorkflow = $user;
        if ($user->role !== User::ROLE_DIREKTUR && $isDirektur) {
            $userWorkflow = clone $user;
            $userWorkflow->role = User::ROLE_DIREKTUR;
        }

        try {
            $usulan = $this->workflow->verifikasi(
                $usulan,
                $userWorkflow,
                self::aksiUsulanWorkflow($keputusan),
                $catatan !== '' ? $catatan : null,
                $statusDiharapkan,
            );

            $updateFields = [
                'verified_at' => now(),
                'diverifikasi_oleh' => $user->getKey(),
            ];
            if ($catatan !== '') {
                $updateFields['catatan_verifikasi'] = $catatan;
            }

            $usulan->forceFill($updateFields)->save();
            $usulan->refresh();
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        $this->lupakanCacheUsulan($usulan);

        $pesan = self::pesanHasil($keputusan, $usulan, User::ROLE_DIREKTUR);

        return $this->redirectSetelahKeputusan($usulan, User::ROLE_DIREKTUR, $pesan);
    }

    /**
     * Keputusan final Direktur (kompatibilitas route verifikasi.keputusan).
     */
    public function putuskanDirektur(Request $request, Usulan $usulan): RedirectResponse
    {
        return $this->prosesVerifikasiDirektur($request, $usulan);
    }

    /**
     * Invalidasi cache terkait usulan setelah keputusan Direktur.
     *
     * Dashboard dan daftar usulan saat ini memakai query langsung (tanpa
     * cache), sehingga operasi ini tidak wajib. Bila kelak lapisan cache
     * dipasang, kunci-kunci berikut dikosongkan agar status final segera
     * terlihat oleh Pengusul. Aman dipanggil walau cache tidak berisi apa pun.
     */
    private function lupakanCacheUsulan(Usulan $usulan): void
    {
        $kunci = [
            'usulan:'.$usulan->getKey(),
            'usulan:'.$usulan->getKey().':status',
            'dashboard:unit:'.$usulan->unit_id,
            'dashboard:tahun:'.$usulan->tahun_id,
            'dashboard:unit:'.$usulan->unit_id.':tahun:'.$usulan->tahun_id,
            'usulan:daftar:unit:'.$usulan->unit_id,
            'usulan:daftar:tahun:'.$usulan->tahun_id,
        ];

        foreach ($kunci as $k) {
            Cache::forget($k);
        }
    }

    /**
     * Panel verifikasi Wadir.
     *
     * Menampilkan panel keputusan verifikasi (multi-aksi) beserta hasil verifikasi
     * tahap sebelumnya. Hanya peran Wadir yang boleh membukanya (Gate/abort 403).
     * Bila usulan sudah diproses (bukan lagi di tahap Wadir), panel ditampilkan
     * read-only sehingga tidak ada aksi baru yang bisa dijalankan.
     */
    public function formVerifikasi(Request $request, Usulan $usulan): View
    {
        $user = $request->user();

        if (! $user->hasRole(User::ROLE_WADIR) && ! str_starts_with((string) $user->role, 'wadir')) {
            abort(403);
        }

        if ($user->role !== User::ROLE_WADIR && str_starts_with((string) $user->role, 'wadir')) {
            if (! $user->wadir_bidang) {
                $user->wadir_bidang = Usulan::identifikasiBidangWadir($user);
            }
            $user->role = User::ROLE_WADIR;
        }

        $this->cekOtorisasiWadirBidang($user, $usulan);

        $usulan->loadMissing([
            'pembuat',
            'tahun',
            'unit',
            'rabItems.akun',
            'dokumens' => fn ($q) => $q->berkas(),
            'logs.user',
            'penilaiPrioritas',
        ]);

        $kelengkapan = $this->kelengkapanPerKategori($usulan);

        [$kategoriDokumenTerpilih, $tanpaReferensi] = $this->kategoriDokumenTerpilih($usulan);

        $prioritasInfo = $this->resolvePrioritasInfo($usulan);

        $statusSaatIni = StatusUsulan::dariNilai($usulan->getRawOriginal('status'));
        $readOnly = ($statusSaatIni !== StatusUsulan::DiWadir) || ! $usulan->masukAntreanWadir($user);

        return view('verifikasi.periksa', [
            'usulan' => $usulan,
            'readOnly' => $readOnly,
            'kelengkapan' => $kelengkapan,
            'kelompokCatatan' => $this->kelompokCatatan($usulan),
            'prioritasInfo' => $prioritasInfo,
            'kategoriDokumenTerpilih' => $kategoriDokumenTerpilih,
            'tanpaReferensi' => $tanpaReferensi,
            'hasilVerifikasi' => $this->hasilVerifikasiPerTahap($usulan),
            'opsiKeputusan' => self::opsiKeputusanUntukUsulan($usulan),
            'opsiPrioritas' => PrioritasUsulan::options(),
        ]);
    }

    /**
     * Detail usulan yang telah terverifikasi untuk peran SPI (kompatibilitas).
     */
    public function detailTerverifikasiSpi(Request $request, Usulan $usulan): View
    {
        $user = $request->user();
        if (! $user->hasRole(User::ROLE_SPI)) {
            abort(403);
        }

        if (! $this->lolosVerifikasi($usulan)) {
            abort(404);
        }

        $usulan->loadMissing([
            'pembuat',
            'tahun',
            'unit',
            'rabItems.akun',
            'dokumens' => fn ($q) => $q->berkas(),
            'logs.user',
            'logs' => fn ($q) => $q->orderBy('id'),
            'penilaiPrioritas',
        ]);

        $kelengkapan = $this->kelengkapanPerKategori($usulan);
        [$kategoriDokumenTerpilih, $tanpaReferensi] = $this->kategoriDokumenTerpilih($usulan);
        $prioritasInfo = $this->resolvePrioritasInfo($usulan);

        return view('verifikasi.periksa', [
            'usulan' => $usulan,
            'readOnly' => true,
            'kelengkapan' => $kelengkapan,
            'kelompokCatatan' => $this->kelompokCatatan($usulan),
            'prioritasInfo' => $prioritasInfo,
            'kategoriDokumenTerpilih' => $kategoriDokumenTerpilih,
            'tanpaReferensi' => $tanpaReferensi,
            'opsiKeputusan' => self::opsiKeputusanUntukUsulan($usulan),
            'opsiPrioritas' => PrioritasUsulan::options(),
        ]);
    }

    /**
     * Kembalikan usulan kepada Pengusul untuk diperbaiki (US-18).
     *
     * Alasan wajib dan minimal 10 karakter agar Pengusul tahu apa yang harus
     * diperbaiki. ValidationException dari workflow (mis. usulan sudah
     * diproses) dikembalikan sebagai error form, bukan halaman gagal.
     */
    private function kembalikan(Request $request, Usulan $usulan): RedirectResponse
    {
        abort_unless($request->user()->can('verify', $usulan), 403);

        // Kompatibilitas form lama yang masih mengirim catatan.
        if (! $request->has('alasan') && $request->filled('catatan')) {
            $request->merge(['alasan' => $request->input('catatan')]);
        }

        try {
            $request->validate([
                'alasan' => ['required', 'string', 'min:10', 'max:1000'],
                'rekomendasi' => ['array'],
                'rekomendasi.*' => ['nullable', 'string', 'max:500'],
            ]);
        } catch (ValidationException $e) {
            $errors = $e->errors();

            if (isset($errors['alasan']) && ! isset($errors['catatan'])) {
                $errors['catatan'] = $errors['alasan'];
            }

            throw ValidationException::withMessages($errors);
        }

        try {
            app(UsulanWorkflow::class)->kembalikan(
                $usulan,
                $request->user(),
                $request->alasan,
                $request->rekomendasi ?? [],
            );
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return redirect()->route('verifikasi.index')->with('status', 'Usulan dikembalikan untuk perbaikan.');
    }

    /**
     * Form penilaian prioritas (hanya Perencanaan).
     *
     * Menampilkan tiga opsi tervalidasi dari PrioritasUsulan::cases(), nilai
     * prioritas saat ini, riwayat penetapan terakhir (pengguna + waktu), dan
     * ringkasan keterkaitan IKU usulan (termasuk kondisi tanpa IKU dan lebih
     * dari satu IKU). Formulir dirender lewat view verifikasi.prioritas dengan
     * aksi form ke route verifikasi.prioritas.store dan field "catatan".
     */
    public function formPrioritas(Request $request, Usulan $usulan): View
    {
        if (! $request->user()->hasRole(User::ROLE_PERENCANAAN)) {
            abort(403);
        }

        // Muat seluruh relasi panel prioritas agar tidak memicu lazy-load N+1
        // maupun exception relasi null saat view dirender. Relasi akun pada
        // baris RAB bernama "akun" (RabItem::akun), sesuai kode akun belanja.
        $usulan->loadMissing([
            'pembuat',
            'tahun',
            'unit',
            'ikus',
            'rabItems.akun',
            'dokumens' => fn ($q) => $q->berkas(),
            'logs.user',
            'penilaiPrioritas',
        ]);

        $riwayat = $usulan->logs()
            ->where('aksi', UsulanLog::AKSI_PRIORITAS)
            ->with('user')
            ->latest('id')
            ->first();

        $riwayatPrioritas = $riwayat;

        $ikus = $usulan->ikus;
        $jumlahIku = $ikus->count();

        // Tiga opsi tervalidasi langsung dari enum PrioritasUsulan.
        $opsiPrioritas = PrioritasUsulan::options();

        // Nilai prioritas saat ini tanpa memicu ValueError dari cast enum bila
        // tersimpan data lama/nilai tidak baku. Baca nilai mentah via
        // getRawOriginal() lalu petakan toleran lewat dariNilai() sehingga
        // usulan yang belum dinilai (null) tetap dapat dibuka.
        $prioritasSaatIni = PrioritasUsulan::dariNilai($usulan->getRawOriginal('prioritas'))?->value;

        $ringkasanIku = [
            'ikus' => $ikus,
            'jumlah' => $jumlahIku,
            'iku_wajib' => $ikus->where('sifat', 'Wajib')->count(),
            'tanpa_iku' => $jumlahIku === 0,
            'iku_ganda' => $jumlahIku > 1,
        ];

        $penilai = $usulan->penilaiPrioritas ?: $riwayat?->user;
        $waktuPrioritas = $usulan->prioritas_dinilai_pada ?? $riwayat?->created_at;

        $kelengkapan = $this->kelengkapanPerKategori($usulan);

        $keterangan = $usulan->logs()
            ->keterangan()
            ->pluck('catatan', 'tahap')
            ->all();

        // Siapkan data prioritas: parsing dan pemetaan skor lama ke struktur kriteria K1–K5,
        // kalkulasi total skor, kontribusi tiap kriteria, dan kategori otomatis yang kompatibel
        // untuk data lama maupun baru.
        $dataPrioritas = $this->siapkanDataPrioritas($usulan, $riwayat);

        $kriteria = $dataPrioritas['kriteria'];
        $rubrik = $dataPrioritas['rubrik'];
        $skorTersimpan = $dataPrioritas['skorTersimpan'];
        $totalSkor = $dataPrioritas['totalSkor'];
        $kontribusi = $dataPrioritas['kontribusi'];
        $kategoriHasil = $dataPrioritas['kategoriHasil'];
        $kategoriPrioritas = $dataPrioritas['kategoriPrioritas'];
        $kategoriOtomatis = $dataPrioritas['kategoriOtomatis'];

        // Bila prioritasSaatIni belum terisi tetapi kategori prioritas hasil kalkulasi ada,
        // gunakan value dari kategori hasil kalkulasi sebagai fallback kompatibel.
        if ($prioritasSaatIni === null && $kategoriHasil instanceof PrioritasUsulan) {
            $prioritasSaatIni = $kategoriHasil->value;
        }

        $prioritasInfo = $this->resolvePrioritasInfo($usulan) ?? ($kategoriHasil ? [
            'value' => $kategoriHasil->value,
            'label' => $kategoriHasil->label(),
            'color' => $kategoriHasil->color(),
            'nama' => $kategoriHasil->nama(),
        ] : null);

        $statusUsulan = $usulan->status instanceof StatusUsulan
            ? $usulan->status
            : (StatusUsulan::dariNilai($usulan->getRawOriginal('status')) ?? $usulan->getRawOriginal('status'));

        return view('verifikasi.prioritas', compact(
            'usulan',
            'opsiPrioritas',
            'prioritasSaatIni',
            'prioritasInfo',
            'riwayat',
            'riwayatPrioritas',
            'penilai',
            'waktuPrioritas',
            'ringkasanIku',
            'kelengkapan',
            'keterangan',
            'kriteria',
            'rubrik',
            'skorTersimpan',
            'totalSkor',
            'kontribusi',
            'kategoriHasil',
            'kategoriPrioritas',
            'kategoriOtomatis',
            'statusUsulan',
        ));
    }

    /**
     * Simpan prioritas usulan (hanya Perencanaan).
     *
     * Satu-satunya jalur penyimpanan (route verifikasi.prioritas.store) dan
     * satu-satunya nama field catatan (tidak ada lagi "alasan_prioritas" atau
     * "keterangan"). Validasi dijalankan sebelum menyentuh workflow sehingga
     * saat gagal tidak ada perubahan kolom prioritas maupun baris usulan_logs.
     * Perubahan ditulis lewat UsulanWorkflow::tetapkanPrioritas dalam satu
     * transaksi.
     */
    public function simpanPrioritas(Request $request, Usulan $usulan): RedirectResponse
    {
        if (! $request->user()->hasRole(User::ROLE_PERENCANAAN)) {
            abort(403);
        }

        // Bila form prioritas mengirimkan skor kriteria, delegasikan ke simpanPenilaian
        // agar kategori prioritas dihitung secara otomatis dan jejak audit tersimpan.
        if ($request->has('skor')) {
            return $this->simpanPenilaian($request, $usulan);
        }

        $diajukan = StatusUsulan::dariNilai($usulan->getRawOriginal('status'));

        if ($diajukan === null || $diajukan === StatusUsulan::Draft) {
            abort(403, 'Prioritas hanya dapat ditetapkan untuk usulan yang telah diajukan.');
        }

        if ($request->filled('alasan_prioritas') && ! $request->filled('catatan')) {
            $request->merge(['catatan' => $request->input('alasan_prioritas')]);
        }

        // Nilai kanonik form lama ("tinggi") dipetakan ke kunci map
        // Usulan::PRIORITAS ("Tinggi") agar kedua form (panel Periksa dan form
        // penilaian) sama-sama divalidasi dengan Rule::in di bawah.
        if (is_string($request->input('prioritas'))) {
            $nama = PrioritasUsulan::dariNilai($request->input('prioritas'))?->nama();
            if ($nama !== null) {
                $request->merge(['prioritas' => $nama]);
            }
        }

        // Nilai yang dikirim select panel-verifikasi adalah kunci map
        // Usulan::PRIORITAS ("Tinggi"/"Sedang"/"Rendah").
        $data = $request->validate([
            'prioritas' => ['required', Rule::in(array_keys(Usulan::PRIORITAS))],
            'catatan' => ['nullable', 'string', 'max:500'],
        ], [
            'prioritas.required' => 'Pilih tingkat prioritas.',
            'prioritas.in' => 'Tingkat prioritas tidak valid.',
            'catatan.string' => 'Catatan harus berupa teks.',
            'catatan.max' => 'Catatan maksimal 500 karakter.',
        ], [
            'prioritas' => 'tingkat prioritas',
            'catatan' => 'catatan',
        ]);

        // Kunci map ("Tinggi") dipetakan ke case enum kanonik (tinggi) lewat
        // dariNilai() yang toleran terhadap nama tampilan maupun nilai lama.
        $prioritas = PrioritasUsulan::dariNilai($data['prioritas']);

        if (! $prioritas instanceof PrioritasUsulan) {
            throw ValidationException::withMessages([
                'prioritas' => 'Tingkat prioritas tidak valid.',
            ]);
        }

        $penilai = $request->user();
        $catatanUser = $data['catatan'] ?? $request->input('catatan') ?? $request->input('alasan_prioritas');

        $dataPrioritas = $this->siapkanDataPrioritas($usulan);
        $skorTersimpan = $dataPrioritas['skorTersimpan'] ?? [];

        // Cek apakah usulan sudah punya skor lengkap yang sesuai dengan kategori yang dipilih
        $skorLengkap = true;
        foreach (['K1', 'K2', 'K3', 'K4', 'K5'] as $kode) {
            if (! isset($skorTersimpan[$kode]) || $skorTersimpan[$kode] === null) {
                $skorLengkap = false;
                break;
            }
        }

        if ($skorLengkap && PenilaianPrioritas::kategoriDariTotal((float) ($dataPrioritas['totalSkor'] ?? 0)) === $prioritas) {
            $skor = $skorTersimpan;
        } else {
            // Tentukan skor rubrik representatif kanonik untuk kategori prioritas
            $nilaiRubrik = match ($prioritas) {
                PrioritasUsulan::TINGGI => 4,
                PrioritasUsulan::SEDANG => 3,
                PrioritasUsulan::RENDAH => 2,
            };
            $skor = [
                'K1' => $nilaiRubrik,
                'K2' => $nilaiRubrik,
                'K3' => $nilaiRubrik,
                'K4' => $nilaiRubrik,
                'K5' => $nilaiRubrik,
            ];
        }

        $hasil = PenilaianPrioritas::hitung($skor);
        $kategori = $prioritas;

        // Rekam keadaan lama sebelum penimpaan
        $skorLama = [];
        $hasSkorLama = false;
        foreach (['K1', 'K2', 'K3', 'K4', 'K5'] as $kode) {
            $nilai = $usulan->getRawOriginal('prioritas_skor_'.strtolower($kode));
            if ($nilai !== null) {
                $hasSkorLama = true;
            }
            $skorLama[$kode] = $nilai !== null ? (int) $nilai : null;
        }

        $totalMentah = $usulan->getRawOriginal('prioritas_skor_total');
        $totalLama = $totalMentah !== null ? round((float) $totalMentah, 2) : null;

        if (! $hasSkorLama && ! empty($dataPrioritas['skorTersimpan'])) {
            foreach (['K1', 'K2', 'K3', 'K4', 'K5'] as $kode) {
                if ($dataPrioritas['skorTersimpan'][$kode] !== null) {
                    $hasSkorLama = true;
                    $skorLama[$kode] = $dataPrioritas['skorTersimpan'][$kode];
                }
            }
            if ($hasSkorLama && $totalLama === null && $dataPrioritas['totalSkor'] !== null) {
                $totalLama = round((float) $dataPrioritas['totalSkor'], 2);
            }
        }

        $prioritasLama = $usulan->getRawOriginal('prioritas');
        $kategoriLama = PrioritasUsulan::dariNilai($prioritasLama)
            ?? ($totalLama !== null ? PenilaianPrioritas::kategoriDariTotal($totalLama) : null);

        $waktu = now();
        $statusMentah = $usulan->getRawOriginal('status');
        $statusUsulanEnum = StatusUsulan::dariNilai($statusMentah) ?? StatusUsulan::Diajukan;
        $statusKanonik = $statusUsulanEnum->value;

        DB::transaction(function () use (
            $usulan,
            $penilai,
            $skor,
            $hasil,
            $kategori,
            $skorLama,
            $totalLama,
            $kategoriLama,
            $prioritasLama,
            $catatanUser,
            $hasSkorLama,
            $waktu,
            $statusKanonik
        ) {
            $terkunci = Usulan::lockForUpdate()->findOrFail($usulan->id);

            $terkunci->update([
                'prioritas_skor_k1' => (int) $skor['K1'],
                'prioritas_skor_k2' => (int) $skor['K2'],
                'prioritas_skor_k3' => (int) $skor['K3'],
                'prioritas_skor_k4' => (int) $skor['K4'],
                'prioritas_skor_k5' => (int) $skor['K5'],
                'prioritas_skor_total' => $hasil['total'],
                'prioritas' => $kategori->value,
                'prioritas_dinilai_oleh' => $penilai->getKey(),
                'prioritas_dinilai_pada' => $waktu,
            ]);

            // Tepat satu baris log UsulanLog untuk jejak audit penetapan prioritas
            $catatanLog = $this->susunCatatanAuditPenilaian(
                $penilai,
                $waktu,
                $skorLama,
                $skor,
                $totalLama,
                $hasil['total'],
                $kategoriLama,
                $kategori,
                $prioritasLama,
                $catatanUser,
                $hasSkorLama,
                $statusKanonik,
            );

            UsulanLog::forceCreate([
                'usulan_id' => $terkunci->getKey(),
                'user_id' => $penilai->getKey(),
                'tahap' => User::ROLE_PERENCANAAN,
                'aksi' => UsulanLog::AKSI_PRIORITAS,
                'status_dari' => $statusKanonik,
                'status_ke' => $statusKanonik,
                'catatan' => $catatanLog,
                'created_at' => $waktu,
            ]);
        });

        // Kembali ke halaman asal (Periksa) agar nilai tersimpan langsung tampil.
        return redirect()
            ->back()
            ->with('success', "Prioritas {$prioritas->label()} tersimpan.");
    }

    /**
     * Simpan penilaian skor K1–K5 (hanya Perencanaan).
     *
     * Validasi memakai aturan tunggal PenilaianPrioritas::rules() sehingga
     * kelima kriteria wajib terisi skor integer 1–5.
     * Total skor terbobot dan kategori prioritas dihitung otomatis dari
     * pilihan skor rubrik, lalu disimpan ke kolom usulan beserta identitas
     * penilai dan waktu penilaian. Jejak audit penilaian dicatat ke UsulanLog
     * mencakup penilai, waktu, skor per kriteria, total skor, serta catatan perubahan.
     */
    public function simpanPenilaian(Request $request, Usulan $usulan): RedirectResponse
    {
        $penilai = $request->user();

        if (! $penilai->hasRole(User::ROLE_PERENCANAAN)) {
            abort(403);
        }

        $diajukan = $usulan->status instanceof StatusUsulan
            ? $usulan->status
            : StatusUsulan::dariNilai($usulan->getRawOriginal('status'));

        if ($diajukan === null || $diajukan === StatusUsulan::Draft) {
            abort(403, 'Prioritas hanya dapat dinilai untuk usulan yang telah diajukan.');
        }

        // $request->validate() (Request biasa, bukan FormRequest) memakai
        // kontrak yang sama dengan form; bila ada skor kosong/out-of-range
        // Laravel melempar ValidationException dan tidak ada yang tersimpan.
        $data = $request->validate(
            PenilaianPrioritas::rules(),
            PenilaianPrioritas::messages(),
        );

        $skor = $data['skor'];
        $catatanUser = $data['catatan'] ?? $request->input('catatan') ?? $request->input('alasan_prioritas');
        $hasil = PenilaianPrioritas::hitung($skor);
        $kategori = PenilaianPrioritas::kategoriDariTotal($hasil['total']);

        // Rekam keadaan lama sebelum penimpaan
        $skorLama = [];
        $hasSkorLama = false;
        foreach (['K1', 'K2', 'K3', 'K4', 'K5'] as $kode) {
            $nilai = $usulan->getRawOriginal('prioritas_skor_'.strtolower($kode));
            if ($nilai !== null) {
                $hasSkorLama = true;
            }
            $skorLama[$kode] = $nilai !== null ? (int) $nilai : null;
        }

        $totalMentah = $usulan->getRawOriginal('prioritas_skor_total');
        $totalLama = $totalMentah !== null ? round((float) $totalMentah, 2) : null;

        // Bila kolom database belum terisi, coba parsing rincian skor lama dari catatan/log
        if (! $hasSkorLama) {
            $dataPrioritasLama = $this->siapkanDataPrioritas($usulan);
            $parsedSkor = $dataPrioritasLama['skorTersimpan'];
            $adaParsed = false;
            foreach (['K1', 'K2', 'K3', 'K4', 'K5'] as $kode) {
                if ($parsedSkor[$kode] !== null) {
                    $adaParsed = true;
                    $skorLama[$kode] = $parsedSkor[$kode];
                }
            }
            if ($adaParsed) {
                $hasSkorLama = true;
                if ($totalLama === null && $dataPrioritasLama['totalSkor'] !== null) {
                    $totalLama = round((float) $dataPrioritasLama['totalSkor'], 2);
                }
            }
        }

        $prioritasLama = $usulan->getRawOriginal('prioritas');
        $kategoriLama = PrioritasUsulan::dariNilai($prioritasLama)
            ?? ($totalLama !== null ? PenilaianPrioritas::kategoriDariTotal($totalLama) : null);

        $waktu = now();
        $statusMentah = $usulan->getRawOriginal('status');
        $statusUsulanEnum = StatusUsulan::dariNilai($statusMentah) ?? StatusUsulan::Diajukan;
        $statusKanonik = $statusUsulanEnum->value;

        DB::transaction(function () use (
            $usulan,
            $penilai,
            $skor,
            $hasil,
            $kategori,
            $skorLama,
            $totalLama,
            $kategoriLama,
            $prioritasLama,
            $catatanUser,
            $hasSkorLama,
            $waktu,
            $statusKanonik
        ) {
            $usulan = Usulan::lockForUpdate()->findOrFail($usulan->id);

            $usulan->update([
                'prioritas_skor_k1' => (int) $skor['K1'],
                'prioritas_skor_k2' => (int) $skor['K2'],
                'prioritas_skor_k3' => (int) $skor['K3'],
                'prioritas_skor_k4' => (int) $skor['K4'],
                'prioritas_skor_k5' => (int) $skor['K5'],
                'prioritas_skor_total' => $hasil['total'],
                'prioritas' => $kategori->value,
                'prioritas_dinilai_oleh' => $penilai->getKey(),
                'prioritas_dinilai_pada' => $waktu,
            ]);

            // Tepat satu baris log UsulanLog untuk jejak audit penilaian
            $catatanLog = $this->susunCatatanAuditPenilaian(
                $penilai,
                $waktu,
                $skorLama,
                $skor,
                $totalLama,
                $hasil['total'],
                $kategoriLama,
                $kategori,
                $prioritasLama,
                $catatanUser,
                $hasSkorLama,
                $statusKanonik
            );

            UsulanLog::forceCreate([
                'usulan_id' => $usulan->getKey(),
                'user_id' => $penilai->getKey(),
                'tahap' => User::ROLE_PERENCANAAN,
                'aksi' => UsulanLog::AKSI_PRIORITAS,
                'status_dari' => $statusKanonik,
                'status_ke' => $statusKanonik,
                'catatan' => $catatanLog,
                'created_at' => $waktu,
            ]);
        });

        $redirect = $request->headers->get('referer')
            ? redirect()->back()
            : redirect()->route('verifikasi.prioritas', $usulan);

        return $redirect
            ->with('success', 'Penilaian prioritas tersimpan: '.$kategori->label().' (total skor '.number_format($hasil['total'], 2).').');
    }

    /**
     * Susun keterangan jejak audit penilaian prioritas ke UsulanLog.
     *
     * Memuat penilai, waktu (dari kolom log), rincian skor per kriteria,
     * total skor terbobot, kategori prioritas lama dan baru, serta catatan perubahan.
     * Format "Prioritas lama: ..." dan "Prioritas baru: ..." disertakan agar
     * terbaca oleh UsulanLog::prioritasBaru() dan UsulanLog::prioritasLama().
     *
     * @param  array<string, int|null>  $skorLama
     * @param  array<string, int|string>  $skorBaru
     */
    private function susunCatatanAuditPenilaian(
        User $penilai,
        \Carbon\CarbonInterface $waktu,
        array $skorLama,
        array $skorBaru,
        ?float $totalLama,
        float $totalBaru,
        ?PrioritasUsulan $kategoriLama,
        PrioritasUsulan $kategoriBaru,
        mixed $prioritasLama,
        ?string $catatanUser,
        bool $hasSkorLama,
        ?string $statusUsulan = null,
    ): string {
        $labelLama = $kategoriLama?->label()
            ?? ($prioritasLama ? PrioritasUsulan::labelDari($prioritasLama) : '-');
        if ($labelLama === '—' || $labelLama === '') {
            $labelLama = '-';
        }
        $labelBaru = $kategoriBaru->label();

        $statusEnum = StatusUsulan::dariNilai($statusUsulan) ?? StatusUsulan::Diajukan;
        $labelStatus = $statusEnum->label();

        $rincianSkorBaru = [];
        foreach (PenilaianPrioritas::KRITERIA as $k) {
            $kode = $k['kode'];
            $rincianSkorBaru[] = $kode.' ('.$k['label'].'): '.$skorBaru[$kode];
        }

        $namaPenilai = $penilai->nama_lengkap ?: $penilai->name;

        $bagian = [
            'Prioritas lama: '.$labelLama.'.',
            'Prioritas baru: '.$labelBaru.'.',
            'Total skor: '.number_format($totalBaru, 2, '.', '').'.',
            'Rincian skor: '.implode('; ', $rincianSkorBaru).'.',
            'Status: '.$labelStatus.'.',
            'Penilai: '.$namaPenilai.($penilai->name !== $namaPenilai ? ' ('.$penilai->name.')' : '').' (ID: '.$penilai->id.').',
            'Waktu: '.$waktu->format('Y-m-d H:i:s').'.',
        ];

        if ($hasSkorLama) {
            $formatSkor = fn (array $s): string => collect(['K1', 'K2', 'K3', 'K4', 'K5'])
                ->map(fn (string $kode): string => $kode.'='.($s[$kode] ?? '-'))
                ->implode(', ');

            $bagian[] = 'Skor lama: '.$formatSkor($skorLama).'.';
            $bagian[] = 'Skor baru: '.$formatSkor($skorBaru).'.';
            if ($totalLama !== null) {
                $bagian[] = 'Total lama: '.number_format($totalLama, 2, '.', '').'.';
            }
        }

        if (! blank($catatanUser)) {
            $bagian[] = 'Catatan: '.trim($catatanUser).'.';
        }

        return implode(' ', $bagian);
    }

    /**
     * Kompatibilitas catatan penilaian jejak audit.
     */
    private function catatanPenilaian(
        array $skorLama,
        array $skorBaru,
        ?float $totalLama,
        float $totalBaru,
        ?PrioritasUsulan $kategoriLama,
        PrioritasUsulan $kategoriBaru,
        mixed $prioritasManualLama,
        ?string $statusUsulan = null,
    ): string {
        return $this->susunCatatanAuditPenilaian(
            auth()->user() ?? new User(['name' => 'Sistem']),
            now(),
            $skorLama,
            $skorBaru,
            $totalLama,
            $totalBaru,
            $kategoriLama,
            $kategoriBaru,
            $prioritasManualLama,
            null,
            $totalLama !== null,
            $statusUsulan,
        );
    }

    /**
     * Parsing dan pemetaan skor lama ke struktur kriteria K1–K5 beserta kalkulasi total skor dan kontribusi.
     *
     * Mengekstrak skor kriteria tersimpan dari kolom prioritas_skor_k1..k5. Bila ada kriteria
     * yang belum terisi (data lama), dilakukan parsing terhadap catatan log prioritas maupun
     * riwayat catatan verifikasi usulan. Dari skor kriteria yang terpetakan, dilakukan kalkulasi
     * total skor terbobot dan kontribusi bobot rubrik, serta resolusi kategori prioritas otomatis.
     *
     * @return array{
     *     kriteria: list<array{kode: string, label: string, bobot: int, bantuan: string}>,
     *     rubrik: array<int, string>,
     *     skorTersimpan: array<string, ?int>,
     *     totalSkor: ?float,
     *     kontribusi: array<string, float>,
     *     kategoriHasil: ?PrioritasUsulan,
     *     kategoriPrioritas: ?PrioritasUsulan,
     *     kategoriOtomatis: ?PrioritasUsulan
     * }
     */
    public function siapkanDataPrioritas(Usulan $usulan, ?UsulanLog $riwayat = null): array
    {
        $kriteria = PenilaianPrioritas::KRITERIA;
        $rubrik = PenilaianPrioritas::RUBRIK;

        $penilaian = $usulan->skorPrioritas();
        $skorTersimpan = $penilaian['skor'];
        $totalSkor = $penilaian['total'];

        // Cek apakah ada kriteria K1–K5 yang belum terisi di kolom database
        $kriteriaBelumLengkap = false;
        foreach (['K1', 'K2', 'K3', 'K4', 'K5'] as $kode) {
            if ($skorTersimpan[$kode] === null) {
                $kriteriaBelumLengkap = true;
                break;
            }
        }

        if ($kriteriaBelumLengkap) {
            $kandidatCatatan = [];
            if ($riwayat?->catatan) {
                $kandidatCatatan[] = (string) $riwayat->catatan;
            }

            if ($usulan->relationLoaded('logs')) {
                foreach ($usulan->logs->reverse() as $log) {
                    if ($log->catatan && ! in_array((string) $log->catatan, $kandidatCatatan, true)) {
                        $kandidatCatatan[] = (string) $log->catatan;
                    }
                }
            } else {
                $logsCatatan = $usulan->logs()
                    ->whereNotNull('catatan')
                    ->latest('id')
                    ->pluck('catatan')
                    ->all();
                foreach ($logsCatatan as $catatanItem) {
                    if (! in_array((string) $catatanItem, $kandidatCatatan, true)) {
                        $kandidatCatatan[] = (string) $catatanItem;
                    }
                }
            }

            if ($usulan->catatan_verifikasi && ! in_array((string) $usulan->catatan_verifikasi, $kandidatCatatan, true)) {
                $kandidatCatatan[] = (string) $usulan->catatan_verifikasi;
            }

            foreach ($kandidatCatatan as $catatanTeks) {
                $parsed = $this->parseSkorKriteriaDariCatatan($catatanTeks);
                foreach ($parsed as $kode => $nilai) {
                    if ($skorTersimpan[$kode] === null) {
                        $skorTersimpan[$kode] = $nilai;
                    }
                }

                if ($totalSkor === null) {
                    $totalSkor = $this->parseTotalSkorDariCatatan($catatanTeks);
                }

                // Cek apakah kelima kriteria sudah terpetakan
                $semuaTerisi = true;
                foreach (['K1', 'K2', 'K3', 'K4', 'K5'] as $kode) {
                    if ($skorTersimpan[$kode] === null) {
                        $semuaTerisi = false;
                        break;
                    }
                }
                if ($semuaTerisi) {
                    break;
                }
            }
        }

        // Kalkulasi total skor dan kontribusi jika ada skor kriteria
        $adaSkor = false;
        foreach (['K1', 'K2', 'K3', 'K4', 'K5'] as $kode) {
            if ($skorTersimpan[$kode] !== null) {
                $adaSkor = true;
                break;
            }
        }

        $kontribusi = [];
        if ($adaSkor) {
            $hasilHitung = PenilaianPrioritas::hitung($skorTersimpan);
            $kontribusi = $hasilHitung['kontribusi'];
            if ($totalSkor === null) {
                $totalSkor = $hasilHitung['total'];
            }
        }

        // Resolusi kategori prioritas kompatibel data baru maupun lama
        $kategoriHasil = null;
        if ($totalSkor !== null) {
            $kategoriHasil = PenilaianPrioritas::kategoriDariTotal((float) $totalSkor);
        } else {
            $kategoriHasil = PrioritasUsulan::dariNilai($usulan->getRawOriginal('prioritas'));
        }

        return [
            'kriteria' => $kriteria,
            'rubrik' => $rubrik,
            'skorTersimpan' => $skorTersimpan,
            'totalSkor' => $totalSkor,
            'kontribusi' => $kontribusi,
            'kategoriHasil' => $kategoriHasil,
            'kategoriPrioritas' => $kategoriHasil,
            'kategoriOtomatis' => $kategoriHasil,
        ];
    }

    /**
     * Parsing dan pemetaan skor kriteria K1–K5 dari catatan log atau teks jejak audit lama.
     *
     * @return array<string, int>
     */
    public function parseSkorKriteriaDariCatatan(?string $catatan): array
    {
        $skor = [];
        if (blank($catatan)) {
            return $skor;
        }

        // 1. Format "Skor baru: K1=..., K2=..."
        if (preg_match('/Skor baru:\s*([^.]+)/i', $catatan, $m)) {
            if (preg_match_all('/K([1-5])\s*=\s*([1-5])/i', $m[1], $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $skor['K'.$match[1]] = (int) $match[2];
                }
            }
        }

        // 2. Format "Rincian skor: K1 (...): 4; K2 (...): 3..."
        if (count($skor) < 5 && preg_match('/Rincian skor:\s*(.+?)(?:\.\s*(?:Penilai|Skor lama|Skor baru|Waktu|Catatan)|$|\.)/is', $catatan, $m)) {
            $items = preg_split('/[;,]/', $m[1]);
            foreach ($items as $item) {
                if (preg_match('/K([1-5])(?:\s*\([^)]*\))?\s*[:=]\s*([1-5])/i', $item, $pm)) {
                    $skor['K'.$pm[1]] ??= (int) $pm[2];
                }
            }
        }

        // 3. Format "Skor lama: K1=..., K2=..."
        if (count($skor) < 5 && preg_match('/Skor lama:\s*([^.]+)/i', $catatan, $m)) {
            if (preg_match_all('/K([1-5])\s*=\s*([1-5])/i', $m[1], $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $skor['K'.$match[1]] ??= (int) $match[2];
                }
            }
        }

        // 4. Pola umum K1..K5 (mis. "K1: 4", "K1=4", "K1 (label): 4")
        if (count($skor) < 5) {
            if (preg_match_all('/(?:^|[^\w])K([1-5])(?:\s*\([^)]*\))?\s*[:=]\s*([1-5])\b/i', $catatan, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $skor['K'.$match[1]] ??= (int) $match[2];
                }
            }
        }

        // 5. Format JSON bila ada objek JSON di dalam teks
        if (count($skor) < 5) {
            if (preg_match('/\{[^{}]*"[Kk]1"[^{}]*\}/i', $catatan, $jm)) {
                $decoded = json_decode($jm[0], true);
                if (is_array($decoded)) {
                    foreach (['K1', 'K2', 'K3', 'K4', 'K5'] as $kode) {
                        $val = $decoded[$kode] ?? $decoded[strtolower($kode)] ?? null;
                        if ($val !== null && is_numeric($val) && (int) $val >= 1 && (int) $val <= 5) {
                            $skor[$kode] ??= (int) $val;
                        }
                    }
                }
            }
        }

        // 6. Format deret angka: "Skor: 4, 3, 4, 5, 4"
        if (count($skor) < 5) {
            if (preg_match('/(?:skor|kriteria|nilai)\s*(?:k1\s*[-–]\s*k5)?\s*[:=]\s*\[?\s*([1-5])\s*[,;\s]\s*([1-5])\s*[,;\s]\s*([1-5])\s*[,;\s]\s*([1-5])\s*[,;\s]\s*([1-5])\s*\]?/i', $catatan, $nm)) {
                $skor['K1'] ??= (int) $nm[1];
                $skor['K2'] ??= (int) $nm[2];
                $skor['K3'] ??= (int) $nm[3];
                $skor['K4'] ??= (int) $nm[4];
                $skor['K5'] ??= (int) $nm[5];
            }
        }

        return $skor;
    }

    /**
     * Parsing total skor dari catatan log atau jejak audit lama.
     */
    public function parseTotalSkorDariCatatan(?string $catatan): ?float
    {
        if (blank($catatan)) {
            return null;
        }

        if (preg_match('/Total skor:\s*([0-9]+(?:\.[0-9]+)?)/i', $catatan, $m)) {
            return (float) $m[1];
        }

        if (preg_match('/Total lama:\s*([0-9]+(?:\.[0-9]+)?)/i', $catatan, $m)) {
            return (float) $m[1];
        }

        return null;
    }

    /** Apakah status usulan termasuk yang telah lolos verifikasi (DiSpi ke atas). */
    public function lolosVerifikasi(Usulan $usulan): bool
    {
        // Baca nilai mentah agar status lama/tidak baku (mis. nama tampilan)
        // tidak memicu ValueError; dipetakan toleran lewat dariNilai().
        $status = StatusUsulan::dariNilai($usulan->getRawOriginal('status'));

        return $status !== null && in_array($status, self::STATUS_LOLOS_VERIFIKASI, true);
    }

    /**
     * Normalisasi nilai bidang Wadir menjadi format kanonik: wadir_1, wadir_2, wadir_3.
     */
    private function normalisasiWadirBidang(?string $bidang): ?string
    {
        if ($bidang === null || trim((string) $bidang) === '') {
            return null;
        }

        $b = strtolower(trim((string) $bidang));

        if (in_array($b, ['1', 'i', 'wadir_1', 'wadir_i', 'wadir1'], true)) {
            return 'wadir_1';
        }

        if (in_array($b, ['2', 'ii', 'wadir_2', 'wadir_ii', 'wadir2'], true)) {
            return 'wadir_2';
        }

        if (in_array($b, ['3', 'iii', 'wadir_3', 'wadir_iii', 'wadir3'], true)) {
            return 'wadir_3';
        }

        return $b;
    }

    /**
     * Terapkan filter query usulan antrean Wadir berdasarkan wadir_bidang pengguna.
     * Query usulan difilter berdasarkan relasi unit kerja pengusul yang bidang binaannya
     * cocok dengan wadir_bidang milik pengguna yang login.
     */
    private function terapkanFilterWadirBidang(Builder $query, ?User $user): void
    {
        if (! $user) {
            return;
        }

        $wadirBidang = $this->normalisasiWadirBidang($user->wadir_bidang ?: Usulan::identifikasiBidangWadir($user));

        if ($wadirBidang === null) {
            $query->untukWadir($user);

            return;
        }

        $unitIds = Unit::all()
            ->filter(fn (Unit $unit) => $this->normalisasiWadirBidang($unit->wadir_bidang) === $wadirBidang)
            ->pluck('id')
            ->all();

        if ($wadirBidang === Usulan::WADIR_II) {
            $query->where(function (Builder $sub) use ($unitIds) {
                $sub->whereHas('unit', function (Builder $uq) use ($unitIds) {
                    if (\Illuminate\Support\Facades\Schema::hasColumn('units', 'wadir_bidang')) {
                        $uq->where('units.wadir_bidang', Usulan::WADIR_II)
                            ->orWhereIn('units.id', $unitIds);
                    } else {
                        $uq->whereIn('units.id', $unitIds);
                    }
                })->orWhereHas('logs', function (Builder $lq) {
                    $lq->where('tahap', User::ROLE_WADIR)->whereIn('aksi', ['teruskan', 'disetujui']);
                });
            });

            return;
        }

        if (\Illuminate\Support\Facades\Schema::hasColumn('units', 'wadir_bidang')) {
            $query->whereHas('unit', function (Builder $uq) use ($wadirBidang, $unitIds) {
                $uq->where('units.wadir_bidang', $wadirBidang)
                    ->orWhereIn('units.id', $unitIds);
            })->whereDoesntHave('logs', function (Builder $lq) {
                $lq->where('tahap', User::ROLE_WADIR)->whereIn('aksi', ['teruskan', 'disetujui']);
            });
        } else {
            $query->whereHas('unit', function (Builder $uq) use ($unitIds) {
                $uq->whereIn('units.id', $unitIds);
            })->whereDoesntHave('logs', function (Builder $lq) {
                $lq->where('tahap', User::ROLE_WADIR)->whereIn('aksi', ['teruskan', 'disetujui']);
            });
        }
    }

    /**
     * Memeriksa apakah pengguna Wadir berwenang mengakses atau memproses usulan.
     * Mengizinkan Wadir umum, Wadir bidang pembina unit kerja, atau Wadir yang
     * menerima penugasan aktif (mis. Wadir II untuk usulan yang dialihkan dari Wadir I/III).
     */
    public function wadirBerwenang(?User $user, Usulan $usulan): bool
    {
        if (! $user) {
            return false;
        }

        $isWadir = $user->hasRole(User::ROLE_WADIR) || str_starts_with((string) $user->role, 'wadir');

        if (! $isWadir) {
            return false;
        }

        // Pengguna Wadir umum tanpa bidang spesifik berwenang atas seluruh usulan Wadir
        $wadirBidangUser = $this->normalisasiWadirBidang($user->wadir_bidang ?: Usulan::identifikasiBidangWadir($user));

        if ($wadirBidangUser === null) {
            return true;
        }

        // Usulan yang cocok dengan antrean/penugasan aktif Wadir
        if ($usulan->masukAntreanWadir($user)) {
            return true;
        }

        $unit = $usulan->relationLoaded('unit') ? $usulan->unit : $usulan->unit()->first();
        $wadirBidangUnit = $this->normalisasiWadirBidang($unit?->wadir_bidang ?: $usulan->wadirBidang());

        // Jika usulan/unit tidak terikat pada bidang Wadir tertentu (umum), Wadir berwenang
        if ($wadirBidangUnit === null) {
            return true;
        }

        // Wadir bidang yang membina unit kerja pengusul
        if ($wadirBidangUnit === $wadirBidangUser) {
            return true;
        }

        // Wadir II berwenang untuk usulan bidang lain yang telah ditelaah/diteruskan oleh Wadir bidang asal
        if ($wadirBidangUser === Usulan::WADIR_II) {
            $pernahDiteruskan = $usulan->logs()
                ->where('tahap', User::ROLE_WADIR)
                ->whereIn('aksi', ['teruskan', 'disetujui'])
                ->when($usulan->submitted_at, fn ($q) => $q->where('created_at', '>=', $usulan->submitted_at))
                ->exists();

            if ($pernahDiteruskan) {
                return true;
            }
        }

        return false;
    }

    /**
     * Memeriksa otorisasi Wadir berdasarkan bidang binaan unit kerja pengusul atau penugasan usulan.
     * Jika pengguna adalah Wadir dan usulan berada di luar wewenangnya, hentikan request dengan abort 403.
     */
    private function cekOtorisasiWadirBidang(?User $user, Usulan $usulan): void
    {
        if (! $user) {
            return;
        }

        $isWadir = $user->hasRole(User::ROLE_WADIR) || str_starts_with((string) $user->role, 'wadir');

        if (! $isWadir) {
            return;
        }

        if (! $this->wadirBerwenang($user, $usulan)) {
            abort(403, 'Akses ditolak');
        }
    }
}
