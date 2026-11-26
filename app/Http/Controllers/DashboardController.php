<?php

namespace App\Http\Controllers;

use App\Enums\StatusUsulan as S;
use App\Models\AkunBelanja;
use App\Models\Iku;
use App\Models\PaguUnit;
use App\Models\Tahun;
use App\Models\Unit;
use App\Models\User;
use App\Models\Usulan;
use App\Services\StatistikUsulan;
use App\Support\Format;
use App\Support\PenilaianPrioritas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dashboard per peran (US-26 s.d. US-32).
 * Kartu KPI: [label, jumlah, nilai (Rp, opsional), tautan (opsional), warna aksen].
 */
class DashboardController extends Controller
{
    public function __construct(private StatistikUsulan $stat) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return $this->admin($request);
        }

        if ($user->isPengusul()) {
            return $this->pengusul($request);
        }

        if ($user->hasRole(User::ROLE_WADIR) || str_starts_with((string) $user->role, 'wadir')) {
            return $this->wadir($request);
        }

        if ($user->hasRole(User::ROLE_SPI) || $user->role === 'spi') {
            return $this->spi($request);
        }

        if ($user->hasRole(User::ROLE_DIREKTUR) || $user->role === User::ROLE_DIREKTUR || strtolower((string) $user->role) === 'direktur') {
            return $this->direktur($request);
        }

        return $this->verifikator($request);
    }

    /**
     * Dashboard Pengusul (US-27). Diarahkan oleh route dashboard.pengusul
     * yang dilindungi middleware role:pengusul.
     */
    public function pengusul(Request $request): View
    {
        $user = $request->user();
        $tahunAktif = Tahun::aktif();
        $tahun = $request->filled('tahun') ? Tahun::find($request->integer('tahun')) : $tahunAktif;
        $lingkup = $this->stat->lingkup($user, $tahun?->id);

        $data = $this->dataDasar($user, $tahun, $tahunAktif, $lingkup);

        $antrean = fn (S $s) => (clone $lingkup)->where('usulans.status', $s->value);
        $kartu = fn (string $label, $q, ?string $link = null, string $warna = 'slate') => ['label' => $label, 'link' => $link, 'warna' => $warna] + $this->stat->hitung($q);

        $data['kpi'] = [
            $kartu('Total usulan', $lingkup, route('usulan.index'), 'blue'),
            $kartu('Draft', $antrean(S::Draft), route('usulan.index', ['status' => 'draft'])),
            $kartu('Diproses', (clone $lingkup)->whereIn('usulans.status', StatistikUsulan::DIPROSES), null, 'blue'),
            $kartu('Perlu perbaikan', $antrean(S::PerluPerbaikan), route('usulan.index', ['status' => 'perlu_perbaikan']), 'amber'),
            $kartu('Disahkan', $antrean(S::Disahkan), route('usulan.index', ['status' => 'disahkan']), 'green'),
            $kartu('Ditolak', $antrean(S::Ditolak), route('usulan.index', ['status' => 'ditolak']), 'red'),
        ];
        $data['tren'] = $this->stat->trenTahunan($user?->unit_id ?? null);
        $data['ikus'] = $tahun ? Iku::forTahun($tahun->tahun)->orderBy('kode_iku')->get() : collect();
        $data['menunggu'] = (clone $lingkup)->whereIn('usulans.status', ['draft', 'perlu_perbaikan'])->latest('updated_at')->limit(5)->get();

        // Agregasi data dashboard pengusul berdasarkan unit kerja dan tahun anggaran aktif
        $unit = $user?->unit ?? ($user?->unit_id ? Unit::find($user->unit_id) : null);

        $tahunAktifId = $tahunAktif?->id;
        $usulanQuery = Usulan::query()
            ->when($user?->unit_id, fn ($q) => $q->where('unit_id', $user->unit_id), fn ($q) => $q->whereRaw('1 = 0'))
            ->when($tahunAktifId, fn ($q) => $q->where('tahun_id', $tahunAktifId), fn ($q) => $q->whereNull('tahun_id'));

        $totalUsulan = (clone $usulanQuery)->count();
        $totalAnggaran = (float) (clone $usulanQuery)->sum('total_rab');

        $rawCounts = (clone $usulanQuery)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $draftCount = 0;
        $diajukanCount = 0;
        $perluPerbaikanCount = 0;
        $diprosesCount = 0;
        $disetujuiCount = 0;
        $ditolakCount = 0;

        foreach ($rawCounts as $st => $cnt) {
            $c = (int) $cnt;
            $statusEnum = S::dariNilai($st);
            match ($statusEnum) {
                S::Draft => $draftCount += $c,
                S::Diajukan => $diajukanCount += $c,
                S::PerluPerbaikan => $perluPerbaikanCount += $c,
                S::DiWadir, S::DiSpi, S::DiDirektur => $diprosesCount += $c,
                S::Disahkan => $disetujuiCount += $c,
                S::Ditolak => $ditolakCount += $c,
                default => null,
            };
        }

        $perluPerbaikanDiprosesCount = $perluPerbaikanCount + $diprosesCount;

        $statusCounts = [
            'draft' => $draftCount,
            'diajukan' => $diajukanCount,
            'perlu_perbaikan' => $perluPerbaikanCount,
            'diproses' => $diprosesCount,
            'perlu_perbaikan_diproses' => $perluPerbaikanDiprosesCount,
            'disetujui' => $disetujuiCount,
            'disahkan' => $disetujuiCount,
            'diterima' => $disetujuiCount,
            'ditolak' => $ditolakCount,

            'Draft' => $draftCount,
            'Diajukan' => $diajukanCount,
            'Perlu Perbaikan' => $perluPerbaikanCount,
            'Diproses' => $diprosesCount,
            'Perlu Perbaikan/Diproses' => $perluPerbaikanDiprosesCount,
            'Perlu Perbaikan / Diproses' => $perluPerbaikanDiprosesCount,
            'Disetujui' => $disetujuiCount,
            'Disahkan' => $disetujuiCount,
            'Diterima' => $disetujuiCount,
            'Disetujui/Diterima' => $disetujuiCount,
            'Disetujui / Diterima' => $disetujuiCount,
            'Ditolak' => $ditolakCount,
        ];

        $paguData = ($user?->unit_id && $tahunAktifId)
            ? PaguUnit::where('unit_id', $user->unit_id)->where('tahun_id', $tahunAktifId)->first()
            : null;

        $daftarIku = $tahunAktif
            ? Iku::forTahun($tahunAktif->tahun)->orderBy('kode_iku')->get()
            : collect();

        $kriteriaPrioritas = PenilaianPrioritas::KRITERIA;

        $data['tahunAktif'] = $tahunAktif;
        $data['unit'] = $unit;
        $data['totalUsulan'] = $totalUsulan;
        $data['statusCounts'] = $statusCounts;
        $data['totalAnggaran'] = $totalAnggaran;
        $data['paguData'] = $paguData;
        $data['daftarIku'] = $daftarIku;
        $data['kriteriaPrioritas'] = $kriteriaPrioritas;

        return view('dashboard', $data);
    }

    /**
     * Dashboard Verifikator: Perencanaan, Wadir, SPI, dan Direktur (US-29 s.d. US-32).
     * Diarahkan oleh route dashboard.verifikator yang dilindungi middleware
     * role:perencanaan,wadir,spi,direktur.
     */
    public function verifikator(Request $request): View
    {
        $user = $request->user();

        if ($user && ($user->hasRole(User::ROLE_DIREKTUR) || $user->role === User::ROLE_DIREKTUR || strtolower((string) $user->role) === 'direktur')) {
            return $this->direktur($request);
        }

        $tahunAktif = Tahun::aktif();
        $tahun = null;

        if ($request->filled('tahun')) {
            $paramTahun = $request->input('tahun');
            if (is_numeric($paramTahun)) {
                $tahun = Tahun::find((int) $paramTahun) ?? Tahun::where('tahun', (int) $paramTahun)->first();
            }
        } else {
            $tahun = $tahunAktif;
        }

        $tahunId = $tahun?->id ?? ($request->filled('tahun') ? -1 : null);
        $lingkup = $this->stat->lingkup($user, $tahunId);

        $data = $this->dataDasar($user, $tahun, $tahunAktif, $lingkup);

        $antrean = fn (S $s) => (clone $lingkup)->where('usulans.status', $s->value);
        $kartu = fn (string $label, $q, ?string $link = null, string $warna = 'slate') => ['label' => $label, 'link' => $link, 'warna' => $warna] + $this->stat->hitung($q);

        switch ($user->role) {
            case User::ROLE_PERENCANAAN: // US-29
                $totalUsulan = (int) (clone $lingkup)->count();
                $totalAnggaran = (float) (clone $lingkup)->sum('total_rab');

                $belumDiverifikasiCount = (int) (clone $lingkup)->where('usulans.status', S::Diajukan->value)->count();
                $belumDiverifikasiNilai = (float) (clone $lingkup)->where('usulans.status', S::Diajukan->value)->sum('total_rab');

                $sedangProsesCount = (int) (clone $lingkup)->whereIn('usulans.status', ['di_wadir', 'di_spi', 'di_direktur'])->count();
                $sedangProsesNilai = (float) (clone $lingkup)->whereIn('usulans.status', ['di_wadir', 'di_spi', 'di_direktur'])->sum('total_rab');

                $dikembalikanCount = (int) (clone $lingkup)->where('usulans.status', S::PerluPerbaikan->value)->count();
                $dikembalikanNilai = (float) (clone $lingkup)->where('usulans.status', S::PerluPerbaikan->value)->sum('total_rab');

                $diteruskanQuery = $this->stat->diputuskan(clone $lingkup, 'perencanaan', ['teruskan']);
                $diteruskanCount = (int) (clone $diteruskanQuery)->count();
                $diteruskanNilai = (float) (clone $diteruskanQuery)->sum('total_rab');

                $rincianStatus = [
                    'belum_diverifikasi' => [
                        'label' => 'Belum Diverifikasi',
                        'jumlah' => $belumDiverifikasiCount,
                        'nilai' => $belumDiverifikasiNilai,
                    ],
                    'diajukan' => [
                        'label' => 'Diajukan',
                        'jumlah' => $belumDiverifikasiCount,
                        'nilai' => $belumDiverifikasiNilai,
                    ],
                    'sedang_proses' => [
                        'label' => 'Sedang Proses',
                        'jumlah' => $sedangProsesCount,
                        'nilai' => $sedangProsesNilai,
                    ],
                    'proses' => [
                        'label' => 'Sedang Proses',
                        'jumlah' => $sedangProsesCount,
                        'nilai' => $sedangProsesNilai,
                    ],
                    'diproses' => [
                        'label' => 'Sedang Proses',
                        'jumlah' => $sedangProsesCount,
                        'nilai' => $sedangProsesNilai,
                    ],
                    'dikembalikan' => [
                        'label' => 'Dikembalikan',
                        'jumlah' => $dikembalikanCount,
                        'nilai' => $dikembalikanNilai,
                    ],
                    'perlu_perbaikan' => [
                        'label' => 'Perlu Perbaikan',
                        'jumlah' => $dikembalikanCount,
                        'nilai' => $dikembalikanNilai,
                    ],
                    'diteruskan' => [
                        'label' => 'Diteruskan',
                        'jumlah' => $diteruskanCount,
                        'nilai' => $diteruskanNilai,
                    ],
                ];

                $statusCounts = [
                    'belum_diverifikasi' => $belumDiverifikasiCount,
                    'diajukan' => $belumDiverifikasiCount,
                    'sedang_proses' => $sedangProsesCount,
                    'proses' => $sedangProsesCount,
                    'diproses' => $sedangProsesCount,
                    'dikembalikan' => $dikembalikanCount,
                    'perlu_perbaikan' => $dikembalikanCount,
                    'diteruskan' => $diteruskanCount,
                    'total' => $totalUsulan,
                ];

                $rekapUnit = $this->stat->perUnit($lingkup);
                if ($tahun) {
                    $paguMap = PaguUnit::where('tahun_id', $tahun->id)->pluck('nominal', 'unit_id');
                    $rekapUnit->transform(function ($item) use ($paguMap) {
                        $pagu = (float) ($paguMap[$item->id] ?? 0);
                        $item->pagu = $pagu;
                        $item->pagu_unit = $pagu;
                        $item->nominal_pagu = $pagu;
                        $item->total_usulan = (int) $item->jumlah;
                        $item->total_anggaran = (float) $item->nilai;
                        return $item;
                    });
                }

                $perPrioritas = $this->stat->perPrioritas($lingkup);
                $distribusiPrioritas = collect([
                    'Tinggi' => $perPrioritas['Tinggi'] ?? ['jumlah' => 0, 'nilai' => 0.0],
                    'Sedang' => $perPrioritas['Sedang'] ?? ['jumlah' => 0, 'nilai' => 0.0],
                    'Rendah' => $perPrioritas['Rendah'] ?? ['jumlah' => 0, 'nilai' => 0.0],
                    'Belum' => $perPrioritas['Belum'] ?? ['jumlah' => 0, 'nilai' => 0.0],
                    'tinggi' => $perPrioritas['Tinggi'] ?? ['jumlah' => 0, 'nilai' => 0.0],
                    'sedang' => $perPrioritas['Sedang'] ?? ['jumlah' => 0, 'nilai' => 0.0],
                    'rendah' => $perPrioritas['Rendah'] ?? ['jumlah' => 0, 'nilai' => 0.0],
                    'belum' => $perPrioritas['Belum'] ?? ['jumlah' => 0, 'nilai' => 0.0],
                ]);

                $data['kpi'] = [
                    $kartu('Usulan masuk', $lingkup, null, 'blue'),
                    $kartu('Belum diverifikasi', $antrean(S::Diajukan), route('verifikasi.index'), 'amber'),
                    $kartu('Dalam proses Wadir–Direktur', (clone $lingkup)->whereIn('usulans.status', ['di_wadir', 'di_spi', 'di_direktur'])),
                    $kartu('Dikembalikan', $antrean(S::PerluPerbaikan)),
                    $kartu('Diteruskan', $diteruskanQuery, route('verifikasi.index', ['tab' => 'riwayat']), 'green'),
                ];
                $data['perPrioritas'] = $perPrioritas;
                $data['distribusiPrioritas'] = $distribusiPrioritas;
                $data['distribusi_prioritas'] = $distribusiPrioritas;
                $data['perUnit'] = $rekapUnit;
                $data['rekapUnit'] = $rekapUnit;
                $data['rekap_unit'] = $rekapUnit;
                $data['totalUsulan'] = $totalUsulan;
                $data['total_usulan'] = $totalUsulan;
                $data['totalAnggaran'] = $totalAnggaran;
                $data['total_anggaran'] = $totalAnggaran;
                $data['rincianStatus'] = $rincianStatus;
                $data['rincian_status'] = $rincianStatus;
                $data['statusCounts'] = $statusCounts;
                $data['tren'] = $this->stat->trenTahunan();
                $data['menunggu'] = $antrean(S::Diajukan)->with('unit')->oldest('submitted_at')->limit(5)->get();
                break;

            case User::ROLE_WADIR: // US-30
                return $this->wadir($request);

            case User::ROLE_SPI: // US-31
                return $this->spi($request);

            case User::ROLE_DIREKTUR: // US-32
                return $this->direktur($request);
        }

        return view('dashboard', $data);
    }

    /**
     * Dashboard Wadir (US-30).
     * Diarahkan untuk pengguna berhak akses Wadir yang memverifikasi usulan
     * yang telah lolos verifikasi Perencanaan.
     */
    public function wadir(Request $request): View
    {
        $user = $request->user();
        $tahunAktif = Tahun::aktif();
        $tahun = null;

        if ($request->filled('tahun')) {
            $paramTahun = $request->input('tahun');
            if (is_numeric($paramTahun)) {
                $tahun = Tahun::find((int) $paramTahun) ?? Tahun::where('tahun', (int) $paramTahun)->first();
            }
        } else {
            $tahun = $tahunAktif;
        }

        $tahun = $tahun ?? $tahunAktif;

        $data = $this->agregasiDashboardWadir($user, $tahun, $tahunAktif);

        return view('dashboard', $data);
    }

    /**
     * Logika agregasi data dashboard khusus peran Wadir yang memfilter
     * usulan berdasarkan tahun anggaran aktif dan usulan yang telah lolos
     * verifikasi Perencanaan.
     */
    public function agregasiDashboardWadir(User $user, ?Tahun $tahun, ?Tahun $tahunAktif): array
    {
        $tahunId = $tahun?->id ?? $tahunAktif?->id;

        // Usulan yang telah lolos verifikasi Perencanaan (berstatus DiWadir ke atas
        // atau tercatat dalam log pernah diteruskan oleh Perencanaan).
        $lingkup = Usulan::query()
            ->when($tahunId, fn ($q) => $q->where('usulans.tahun_id', $tahunId))
            ->where(function (Builder $query) {
                $query->where('usulans.status', S::DiWadir->value)
                    ->orWhereIn('usulans.status', [S::DiSpi->value, S::DiDirektur->value, S::Disahkan->value])
                    ->orWhereHas('logs', function (Builder $lq) {
                        $lq->where('status_ke', S::DiWadir->value)
                            ->orWhere(function (Builder $sub) {
                                $sub->where('tahap', User::ROLE_PERENCANAAN)
                                    ->whereIn('aksi', ['teruskan', 'disetujui']);
                            });
                    });
            });

        $data = $this->dataDasar($user, $tahun, $tahunAktif, $lingkup);

        // Perhitungan kartu metrik antrean Wadir
        $antreanBelumVerifikasi = (clone $lingkup)->where('usulans.status', S::DiWadir->value);
        $disetujuiQuery = $this->stat->diputuskan(clone $lingkup, 'wadir', ['teruskan']);
        $dikembalikanQuery = $this->stat->diputuskan(clone $lingkup, 'wadir', ['kembalikan']);
        $ditolakQuery = $this->stat->diputuskan(clone $lingkup, 'wadir', ['tolak']);

        $masukCount = (int) (clone $lingkup)->count();
        $masukNilai = (float) (clone $lingkup)->sum('total_rab');

        $belumDiverifikasiCount = (int) (clone $antreanBelumVerifikasi)->count();
        $belumDiverifikasiNilai = (float) (clone $antreanBelumVerifikasi)->sum('total_rab');

        $disetujuiCount = (int) (clone $disetujuiQuery)->count();
        $disetujuiNilai = (float) (clone $disetujuiQuery)->sum('total_rab');

        $dikembalikanCount = (int) (clone $dikembalikanQuery)->count();
        $dikembalikanNilai = (float) (clone $dikembalikanQuery)->sum('total_rab');

        $ditolakCount = (int) (clone $ditolakQuery)->count();
        $ditolakNilai = (float) (clone $ditolakQuery)->sum('total_rab');

        $kartu = fn (string $label, $q, ?string $link = null, string $warna = 'slate') => ['label' => $label, 'link' => $link, 'warna' => $warna] + $this->stat->hitung($q);

        $kpi = [
            $kartu('Masuk ke Wadir', $lingkup, null, 'blue'),
            $kartu('Belum diverifikasi', $antreanBelumVerifikasi, route('verifikasi.index'), 'amber'),
            $kartu('Disetujui', $disetujuiQuery, null, 'green'),
            $kartu('Dikembalikan', $dikembalikanQuery),
            $kartu('Ditolak', $ditolakQuery, null, 'red'),
        ];

        $kartuMetrik = [
            'masuk' => [
                'label' => 'Masuk ke Wadir',
                'jumlah' => $masukCount,
                'nilai' => $masukNilai,
                'nominal' => $masukNilai,
                'formatted_nominal' => Format::rupiah($masukNilai),
            ],
            'belum_diverifikasi' => [
                'label' => 'Belum Diverifikasi',
                'jumlah' => $belumDiverifikasiCount,
                'nilai' => $belumDiverifikasiNilai,
                'nominal' => $belumDiverifikasiNilai,
                'formatted_nominal' => Format::rupiah($belumDiverifikasiNilai),
            ],
            'disetujui' => [
                'label' => 'Disetujui',
                'jumlah' => $disetujuiCount,
                'nilai' => $disetujuiNilai,
                'nominal' => $disetujuiNilai,
                'formatted_nominal' => Format::rupiah($disetujuiNilai),
            ],
            'dikembalikan' => [
                'label' => 'Dikembalikan',
                'jumlah' => $dikembalikanCount,
                'nilai' => $dikembalikanNilai,
                'nominal' => $dikembalikanNilai,
                'formatted_nominal' => Format::rupiah($dikembalikanNilai),
            ],
            'ditolak' => [
                'label' => 'Ditolak',
                'jumlah' => $ditolakCount,
                'nilai' => $ditolakNilai,
                'nominal' => $ditolakNilai,
                'formatted_nominal' => Format::rupiah($ditolakNilai),
            ],
        ];

        $statusCounts = [
            'masuk_ke_wadir' => $masukCount,
            'masuk' => $masukCount,
            'belum_diverifikasi' => $belumDiverifikasiCount,
            'disetujui' => $disetujuiCount,
            'dikembalikan' => $dikembalikanCount,
            'ditolak' => $ditolakCount,
            'total' => $masukCount,
        ];

        // Agregasi jumlah usulan beserta total nilai anggaran per tingkat prioritas
        $perPrioritas = $this->stat->perPrioritas($lingkup);

        $agregasiPrioritas = collect([
            'Tinggi' => [
                'label' => 'Tinggi',
                'tingkat' => 'Tinggi',
                'badge' => 'red',
                'jumlah' => (int) ($perPrioritas['Tinggi']['jumlah'] ?? 0),
                'nilai' => (float) ($perPrioritas['Tinggi']['nilai'] ?? 0.0),
                'nominal' => (float) ($perPrioritas['Tinggi']['nilai'] ?? 0.0),
                'total_anggaran' => (float) ($perPrioritas['Tinggi']['nilai'] ?? 0.0),
                'formatted_nominal' => Format::rupiah((float) ($perPrioritas['Tinggi']['nilai'] ?? 0.0)),
                'nominal_formatted' => Format::rupiah((float) ($perPrioritas['Tinggi']['nilai'] ?? 0.0)),
            ],
            'Sedang' => [
                'label' => 'Sedang',
                'tingkat' => 'Sedang',
                'badge' => 'amber',
                'jumlah' => (int) ($perPrioritas['Sedang']['jumlah'] ?? 0),
                'nilai' => (float) ($perPrioritas['Sedang']['nilai'] ?? 0.0),
                'nominal' => (float) ($perPrioritas['Sedang']['nilai'] ?? 0.0),
                'total_anggaran' => (float) ($perPrioritas['Sedang']['nilai'] ?? 0.0),
                'formatted_nominal' => Format::rupiah((float) ($perPrioritas['Sedang']['nilai'] ?? 0.0)),
                'nominal_formatted' => Format::rupiah((float) ($perPrioritas['Sedang']['nilai'] ?? 0.0)),
            ],
            'Rendah' => [
                'label' => 'Rendah',
                'tingkat' => 'Rendah',
                'badge' => 'slate',
                'jumlah' => (int) ($perPrioritas['Rendah']['jumlah'] ?? 0),
                'nilai' => (float) ($perPrioritas['Rendah']['nilai'] ?? 0.0),
                'nominal' => (float) ($perPrioritas['Rendah']['nilai'] ?? 0.0),
                'total_anggaran' => (float) ($perPrioritas['Rendah']['nilai'] ?? 0.0),
                'formatted_nominal' => Format::rupiah((float) ($perPrioritas['Rendah']['nilai'] ?? 0.0)),
                'nominal_formatted' => Format::rupiah((float) ($perPrioritas['Rendah']['nilai'] ?? 0.0)),
            ],
            'Belum' => [
                'label' => 'Belum dinilai',
                'tingkat' => 'Belum',
                'badge' => 'slate',
                'jumlah' => (int) ($perPrioritas['Belum']['jumlah'] ?? 0),
                'nilai' => (float) ($perPrioritas['Belum']['nilai'] ?? 0.0),
                'nominal' => (float) ($perPrioritas['Belum']['nilai'] ?? 0.0),
                'total_anggaran' => (float) ($perPrioritas['Belum']['nilai'] ?? 0.0),
                'formatted_nominal' => Format::rupiah((float) ($perPrioritas['Belum']['nilai'] ?? 0.0)),
                'nominal_formatted' => Format::rupiah((float) ($perPrioritas['Belum']['nilai'] ?? 0.0)),
            ],
        ]);

        $distribusiPrioritas = clone $agregasiPrioritas;
        $distribusiPrioritas['tinggi'] = $distribusiPrioritas['Tinggi'];
        $distribusiPrioritas['sedang'] = $distribusiPrioritas['Sedang'];
        $distribusiPrioritas['rendah'] = $distribusiPrioritas['Rendah'];
        $distribusiPrioritas['belum'] = $distribusiPrioritas['Belum'];

        // Rekap usulan per unit kerja
        $rekapUnit = $this->stat->perUnit($lingkup);
        if ($tahun) {
            $paguMap = PaguUnit::where('tahun_id', $tahun->id)->pluck('nominal', 'unit_id');
            $rekapUnit->transform(function ($item) use ($paguMap) {
                $pagu = (float) ($paguMap[$item->id] ?? 0);
                $item->pagu = $pagu;
                $item->pagu_unit = $pagu;
                $item->nominal_pagu = $pagu;
                $item->total_usulan = (int) $item->jumlah;
                $item->total_anggaran = (float) $item->nilai;
                $item->total_anggaran_formatted = Format::rupiah((float) $item->nilai);
                return $item;
            });
        }

        $menunggu = (clone $antreanBelumVerifikasi)->with('unit')->oldest('submitted_at')->limit(5)->get();

        $data['user'] = $user;
        $data['kpi'] = $kpi;
        $data['kartuMetrik'] = $kartuMetrik;
        $data['kartuMetrikWadir'] = $kartuMetrik;
        $data['metrikWadir'] = $kartuMetrik;
        $data['masukCount'] = $masukCount;
        $data['belumDiverifikasiCount'] = $belumDiverifikasiCount;
        $data['disetujuiCount'] = $disetujuiCount;
        $data['dikembalikanCount'] = $dikembalikanCount;
        $data['ditolakCount'] = $ditolakCount;

        $data['perPrioritas'] = $perPrioritas;
        $data['distribusiPrioritas'] = $distribusiPrioritas;
        $data['distribusi_prioritas'] = $distribusiPrioritas;
        $data['agregasiPrioritas'] = $agregasiPrioritas;
        $data['agregasi_prioritas'] = $agregasiPrioritas;
        $data['prioritas'] = $agregasiPrioritas;

        $data['perUnit'] = $rekapUnit;
        $data['rekapUnit'] = $rekapUnit;
        $data['rekap_unit'] = $rekapUnit;
        $data['rekapitulasiUnit'] = $rekapUnit;
        $data['rekapitulasi_unit'] = $rekapUnit;
        $data['rekapUnitKerja'] = $rekapUnit;
        $data['rekapitulasiUnitKerja'] = $rekapUnit;

        $data['totalUsulan'] = $masukCount;
        $data['total_usulan'] = $masukCount;
        $data['totalAnggaran'] = $masukNilai;
        $data['total_anggaran'] = $masukNilai;
        $data['total'] = ['jumlah' => $masukCount, 'nilai' => $masukNilai];

        $data['statusCounts'] = $statusCounts;
        $data['menunggu'] = $menunggu;
        $data['tren'] = $this->stat->trenTahunan();
        $data['tahunAktif'] = $tahunAktif;
        $data['tahunAnggaranAktif'] = $tahunAktif;
        $data['tahun'] = $tahun;

        return $data;
    }

    /**
     * Dashboard SPI (US-31).
     * Diarahkan untuk pengguna berhak akses SPI yang memverifikasi usulan
     * yang masuk ke tahap kewenangan SPI.
     */
    public function spi(Request $request): View
    {
        $user = $request->user();

        if (! $user || (! $user->hasRole(User::ROLE_SPI) && $user->role !== 'spi')) {
            abort(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        $tahunAktif = Tahun::aktif();
        $tahun = null;

        if ($request->filled('tahun')) {
            $paramTahun = $request->input('tahun');
            if (is_numeric($paramTahun)) {
                $tahun = Tahun::find((int) $paramTahun) ?? Tahun::where('tahun', (int) $paramTahun)->first();
            }
        } else {
            $tahun = $tahunAktif;
        }

        $tahun = $tahun ?? $tahunAktif;

        $data = $this->agregasiDashboardSpi($user, $tahun, $tahunAktif);

        return view('dashboard', $data);
    }

    /**
     * Logika agregasi data dashboard khusus peran SPI yang membatasi kueri
     * usulan hanya pada usulan yang masuk ke tahap kewenangan SPI
     * (status tahap verifikasi SPI dan status setelahnya).
     */
    public function agregasiDashboardSpi(User $user, ?Tahun $tahun, ?Tahun $tahunAktif): array
    {
        $tahunId = $tahun?->id ?? $tahunAktif?->id;

        // Pembatasan lingkup hanya pada usulan yang masuk ke tahap kewenangan SPI:
        // status tahap verifikasi SPI (di_spi) dan status setelahnya (di_direktur, disahkan),
        // serta usulan yang pernah masuk ke tahap verifikasi SPI (tercatat di log status_ke di_spi atau log tahap spi).
        $lingkup = Usulan::query()
            ->when($tahunId, fn ($q) => $q->where('usulans.tahun_id', $tahunId))
            ->where(function (Builder $query) {
                $query->where('usulans.status', S::DiSpi->value)
                    ->orWhereIn('usulans.status', [S::DiDirektur->value, S::Disahkan->value])
                    ->orWhereHas('logs', function (Builder $lq) {
                        $lq->where('status_ke', S::DiSpi->value)
                            ->orWhere('tahap', User::ROLE_SPI);
                    });
            });

        $data = $this->dataDasar($user, $tahun, $tahunAktif, $lingkup);

        // Kueri antrean dan status verifikasi SPI
        $antreanBelumVerifikasi = (clone $lingkup)->where('usulans.status', S::DiSpi->value);
        $telahDiverifikasiQuery = (clone $lingkup)->where(function (Builder $q) {
            $q->whereHas('logs', fn ($l) => $l->where('tahap', User::ROLE_SPI)->whereIn('aksi', ['teruskan', 'kembalikan', 'tolak', 'disetujui']))
                ->orWhereIn('usulans.status', [S::DiDirektur->value, S::Disahkan->value]);
        });

        $disetujuiQuery = (clone $lingkup)->where(function (Builder $q) {
            $q->whereHas('logs', fn ($l) => $l->where('tahap', User::ROLE_SPI)->whereIn('aksi', ['teruskan', 'disetujui']))
                ->orWhereIn('usulans.status', [S::DiDirektur->value, S::Disahkan->value]);
        });
        $dikembalikanQuery = (clone $lingkup)->whereHas('logs', fn ($l) => $l->where('tahap', User::ROLE_SPI)->whereIn('aksi', ['kembalikan', 'perbaikan']));
        $ditolakQuery = (clone $lingkup)->whereHas('logs', fn ($l) => $l->where('tahap', User::ROLE_SPI)->whereIn('aksi', ['tolak']));

        $masukCount = (int) (clone $lingkup)->count();
        $masukNilai = (float) (clone $lingkup)->sum('total_rab');

        $belumDiverifikasiCount = (int) (clone $antreanBelumVerifikasi)->count();
        $belumDiverifikasiNilai = (float) (clone $antreanBelumVerifikasi)->sum('total_rab');

        $telahDiverifikasiCount = (int) (clone $telahDiverifikasiQuery)->count();
        $telahDiverifikasiNilai = (float) (clone $telahDiverifikasiQuery)->sum('total_rab');

        $disetujuiCount = (int) (clone $disetujuiQuery)->count();
        $disetujuiNilai = (float) (clone $disetujuiQuery)->sum('total_rab');

        $dikembalikanCount = (int) (clone $dikembalikanQuery)->count();
        $dikembalikanNilai = (float) (clone $dikembalikanQuery)->sum('total_rab');

        $ditolakCount = (int) (clone $ditolakQuery)->count();
        $ditolakNilai = (float) (clone $ditolakQuery)->sum('total_rab');

        $kartu = fn (string $label, $q, ?string $link = null, string $warna = 'slate') => ['label' => $label, 'link' => $link, 'warna' => $warna] + $this->stat->hitung($q);

        $kpi = [
            $kartu('Masuk ke SPI', $lingkup, null, 'blue'),
            $kartu('Belum diverifikasi', $antreanBelumVerifikasi, route('verifikasi.index'), 'amber'),
            $kartu('Sudah diverifikasi', $telahDiverifikasiQuery, route('verifikasi.index', ['tab' => 'riwayat']), 'green'),
        ];

        $kartuMetrik = [
            'masuk' => [
                'label' => 'Masuk ke SPI',
                'jumlah' => $masukCount,
                'nilai' => $masukNilai,
                'nominal' => $masukNilai,
                'formatted_nominal' => Format::rupiah($masukNilai),
            ],
            'belum_diverifikasi' => [
                'label' => 'Belum Diverifikasi',
                'jumlah' => $belumDiverifikasiCount,
                'nilai' => $belumDiverifikasiNilai,
                'nominal' => $belumDiverifikasiNilai,
                'formatted_nominal' => Format::rupiah($belumDiverifikasiNilai),
            ],
            'sudah_diverifikasi' => [
                'label' => 'Sudah Diverifikasi',
                'jumlah' => $telahDiverifikasiCount,
                'nilai' => $telahDiverifikasiNilai,
                'nominal' => $telahDiverifikasiNilai,
                'formatted_nominal' => Format::rupiah($telahDiverifikasiNilai),
            ],
            'telah_diverifikasi' => [
                'label' => 'Telah Diverifikasi',
                'jumlah' => $telahDiverifikasiCount,
                'nilai' => $telahDiverifikasiNilai,
                'nominal' => $telahDiverifikasiNilai,
                'formatted_nominal' => Format::rupiah($telahDiverifikasiNilai),
            ],
            'disetujui' => [
                'label' => 'Disetujui',
                'jumlah' => $disetujuiCount,
                'nilai' => $disetujuiNilai,
                'nominal' => $disetujuiNilai,
                'formatted_nominal' => Format::rupiah($disetujuiNilai),
            ],
            'dikembalikan' => [
                'label' => 'Dikembalikan',
                'jumlah' => $dikembalikanCount,
                'nilai' => $dikembalikanNilai,
                'nominal' => $dikembalikanNilai,
                'formatted_nominal' => Format::rupiah($dikembalikanNilai),
            ],
            'ditolak' => [
                'label' => 'Ditolak',
                'jumlah' => $ditolakCount,
                'nilai' => $ditolakNilai,
                'nominal' => $ditolakNilai,
                'formatted_nominal' => Format::rupiah($ditolakNilai),
            ],
        ];

        // Pengelompokan breakdown jumlah usulan per status
        $rawCounts = (clone $lingkup)
            ->selectRaw('usulans.status, count(*) as total, coalesce(sum(usulans.total_rab), 0) as total_rab')
            ->groupBy('usulans.status')
            ->get()
            ->keyBy('status');

        $statusCounts = [
            'masuk' => $masukCount,
            'masuk_ke_spi' => $masukCount,
            'belum_diverifikasi' => $belumDiverifikasiCount,
            'sudah_diverifikasi' => $telahDiverifikasiCount,
            'telah_diverifikasi' => $telahDiverifikasiCount,
            'di_spi' => $belumDiverifikasiCount,
            'di_direktur' => (int) ($rawCounts[S::DiDirektur->value]->total ?? 0),
            'disahkan' => (int) ($rawCounts[S::Disahkan->value]->total ?? 0),
            'disetujui' => $disetujuiCount,
            'dikembalikan' => $dikembalikanCount,
            'perlu_perbaikan' => (int) ($rawCounts[S::PerluPerbaikan->value]->total ?? 0),
            'ditolak' => $ditolakCount,
            'total' => $masukCount,
        ];

        $breakdownStatus = [
            'di_spi' => [
                'status' => S::DiSpi,
                'label' => 'Belum Diverifikasi',
                'keterangan' => 'Menunggu verifikasi SPI',
                'jumlah' => $belumDiverifikasiCount,
                'nilai' => $belumDiverifikasiNilai,
                'nominal' => $belumDiverifikasiNilai,
                'formatted_nominal' => Format::rupiah($belumDiverifikasiNilai),
                'persen' => $masukCount > 0 ? round(($belumDiverifikasiCount / $masukCount) * 100, 1) : 0,
            ],
            'di_direktur' => [
                'status' => S::DiDirektur,
                'label' => 'Menunggu Pengesahan',
                'keterangan' => 'Dalam proses Direktur',
                'jumlah' => (int) ($rawCounts[S::DiDirektur->value]->total ?? 0),
                'nilai' => (float) ($rawCounts[S::DiDirektur->value]->total_rab ?? 0.0),
                'nominal' => (float) ($rawCounts[S::DiDirektur->value]->total_rab ?? 0.0),
                'formatted_nominal' => Format::rupiah((float) ($rawCounts[S::DiDirektur->value]->total_rab ?? 0.0)),
                'persen' => $masukCount > 0 ? round(((int) ($rawCounts[S::DiDirektur->value]->total ?? 0) / $masukCount) * 100, 1) : 0,
            ],
            'disahkan' => [
                'status' => S::Disahkan,
                'label' => 'Disahkan',
                'keterangan' => 'Telah disahkan Direktur',
                'jumlah' => (int) ($rawCounts[S::Disahkan->value]->total ?? 0),
                'nilai' => (float) ($rawCounts[S::Disahkan->value]->total_rab ?? 0.0),
                'nominal' => (float) ($rawCounts[S::Disahkan->value]->total_rab ?? 0.0),
                'formatted_nominal' => Format::rupiah((float) ($rawCounts[S::Disahkan->value]->total_rab ?? 0.0)),
                'persen' => $masukCount > 0 ? round(((int) ($rawCounts[S::Disahkan->value]->total ?? 0) / $masukCount) * 100, 1) : 0,
            ],
            'dikembalikan' => [
                'status' => S::PerluPerbaikan,
                'label' => 'Dikembalikan',
                'keterangan' => 'Perlu perbaikan pengusul',
                'jumlah' => (int) ($rawCounts[S::PerluPerbaikan->value]->total ?? 0),
                'nilai' => (float) ($rawCounts[S::PerluPerbaikan->value]->total_rab ?? 0.0),
                'nominal' => (float) ($rawCounts[S::PerluPerbaikan->value]->total_rab ?? 0.0),
                'formatted_nominal' => Format::rupiah((float) ($rawCounts[S::PerluPerbaikan->value]->total_rab ?? 0.0)),
                'persen' => $masukCount > 0 ? round(((int) ($rawCounts[S::PerluPerbaikan->value]->total ?? 0) / $masukCount) * 100, 1) : 0,
            ],
            'ditolak' => [
                'status' => S::Ditolak,
                'label' => 'Ditolak',
                'keterangan' => 'Usulan ditolak',
                'jumlah' => (int) ($rawCounts[S::Ditolak->value]->total ?? 0),
                'nilai' => (float) ($rawCounts[S::Ditolak->value]->total_rab ?? 0.0),
                'nominal' => (float) ($rawCounts[S::Ditolak->value]->total_rab ?? 0.0),
                'formatted_nominal' => Format::rupiah((float) ($rawCounts[S::Ditolak->value]->total_rab ?? 0.0)),
                'persen' => $masukCount > 0 ? round(((int) ($rawCounts[S::Ditolak->value]->total ?? 0) / $masukCount) * 100, 1) : 0,
            ],
        ];

        $perStatus = $this->stat->perStatus($lingkup);

        // Pengelompokan usulan berdasarkan tingkat prioritas
        $perPrioritas = $this->stat->perPrioritas($lingkup);

        $agregasiPrioritas = collect([
            'Tinggi' => [
                'label' => 'Tinggi',
                'tingkat' => 'Tinggi',
                'badge' => 'red',
                'jumlah' => (int) ($perPrioritas['Tinggi']['jumlah'] ?? 0),
                'nilai' => (float) ($perPrioritas['Tinggi']['nilai'] ?? 0.0),
                'nominal' => (float) ($perPrioritas['Tinggi']['nilai'] ?? 0.0),
                'total_anggaran' => (float) ($perPrioritas['Tinggi']['nilai'] ?? 0.0),
                'formatted_nominal' => Format::rupiah((float) ($perPrioritas['Tinggi']['nilai'] ?? 0.0)),
                'nominal_formatted' => Format::rupiah((float) ($perPrioritas['Tinggi']['nilai'] ?? 0.0)),
            ],
            'Sedang' => [
                'label' => 'Sedang',
                'tingkat' => 'Sedang',
                'badge' => 'amber',
                'jumlah' => (int) ($perPrioritas['Sedang']['jumlah'] ?? 0),
                'nilai' => (float) ($perPrioritas['Sedang']['nilai'] ?? 0.0),
                'nominal' => (float) ($perPrioritas['Sedang']['nilai'] ?? 0.0),
                'total_anggaran' => (float) ($perPrioritas['Sedang']['nilai'] ?? 0.0),
                'formatted_nominal' => Format::rupiah((float) ($perPrioritas['Sedang']['nilai'] ?? 0.0)),
                'nominal_formatted' => Format::rupiah((float) ($perPrioritas['Sedang']['nilai'] ?? 0.0)),
            ],
            'Rendah' => [
                'label' => 'Rendah',
                'tingkat' => 'Rendah',
                'badge' => 'slate',
                'jumlah' => (int) ($perPrioritas['Rendah']['jumlah'] ?? 0),
                'nilai' => (float) ($perPrioritas['Rendah']['nilai'] ?? 0.0),
                'nominal' => (float) ($perPrioritas['Rendah']['nilai'] ?? 0.0),
                'total_anggaran' => (float) ($perPrioritas['Rendah']['nilai'] ?? 0.0),
                'formatted_nominal' => Format::rupiah((float) ($perPrioritas['Rendah']['nilai'] ?? 0.0)),
                'nominal_formatted' => Format::rupiah((float) ($perPrioritas['Rendah']['nilai'] ?? 0.0)),
            ],
            'Belum' => [
                'label' => 'Belum dinilai',
                'tingkat' => 'Belum',
                'badge' => 'slate',
                'jumlah' => (int) ($perPrioritas['Belum']['jumlah'] ?? 0),
                'nilai' => (float) ($perPrioritas['Belum']['nilai'] ?? 0.0),
                'nominal' => (float) ($perPrioritas['Belum']['nilai'] ?? 0.0),
                'total_anggaran' => (float) ($perPrioritas['Belum']['nilai'] ?? 0.0),
                'formatted_nominal' => Format::rupiah((float) ($perPrioritas['Belum']['nilai'] ?? 0.0)),
                'nominal_formatted' => Format::rupiah((float) ($perPrioritas['Belum']['nilai'] ?? 0.0)),
            ],
        ]);

        $distribusiPrioritas = clone $agregasiPrioritas;
        $distribusiPrioritas['tinggi'] = $distribusiPrioritas['Tinggi'];
        $distribusiPrioritas['sedang'] = $distribusiPrioritas['Sedang'];
        $distribusiPrioritas['rendah'] = $distribusiPrioritas['Rendah'];
        $distribusiPrioritas['belum'] = $distribusiPrioritas['Belum'];

        // Rekapitulasi usulan per unit kerja
        $rekapUnit = $this->stat->perUnit($lingkup);
        if ($tahun) {
            $paguMap = PaguUnit::where('tahun_id', $tahun->id)->pluck('nominal', 'unit_id');
            $rekapUnit->transform(function ($item) use ($paguMap) {
                $pagu = (float) ($paguMap[$item->id] ?? 0);
                $item->pagu = $pagu;
                $item->pagu_unit = $pagu;
                $item->nominal_pagu = $pagu;
                $item->total_usulan = (int) $item->jumlah;
                $item->total_anggaran = (float) $item->nilai;
                $item->total_anggaran_formatted = Format::rupiah((float) $item->nilai);
                return $item;
            });
        }

        $menunggu = (clone $antreanBelumVerifikasi)->with('unit')->oldest('submitted_at')->limit(5)->get();

        $data['user'] = $user;
        $data['kpi'] = $kpi;
        $data['kartuMetrik'] = $kartuMetrik;
        $data['kartuMetrikSpi'] = $kartuMetrik;
        $data['metrikSpi'] = $kartuMetrik;

        $data['masukCount'] = $masukCount;
        $data['belumDiverifikasiCount'] = $belumDiverifikasiCount;
        $data['sudahDiverifikasiCount'] = $telahDiverifikasiCount;
        $data['telahDiverifikasiCount'] = $telahDiverifikasiCount;
        $data['disetujuiCount'] = $disetujuiCount;
        $data['dikembalikanCount'] = $dikembalikanCount;
        $data['ditolakCount'] = $ditolakCount;

        $data['totalUsulan'] = $masukCount;
        $data['total_usulan'] = $masukCount;
        $data['totalAnggaran'] = $masukNilai;
        $data['total_anggaran'] = $masukNilai;
        $data['totalAnggaranFormatted'] = Format::rupiah($masukNilai);
        $data['formattedNominal'] = Format::rupiah($masukNilai);
        $data['total'] = ['jumlah' => $masukCount, 'nilai' => $masukNilai];

        $data['perStatus'] = $perStatus;
        $data['statusCounts'] = $statusCounts;
        $data['rincianStatus'] = $breakdownStatus;
        $data['rincian_status'] = $breakdownStatus;
        $data['breakdownStatus'] = $breakdownStatus;
        $data['breakdown_status'] = $breakdownStatus;

        $data['perPrioritas'] = $perPrioritas;
        $data['distribusiPrioritas'] = $distribusiPrioritas;
        $data['distribusi_prioritas'] = $distribusiPrioritas;
        $data['agregasiPrioritas'] = $agregasiPrioritas;
        $data['agregasi_prioritas'] = $agregasiPrioritas;
        $data['prioritas'] = $agregasiPrioritas;

        $data['perUnit'] = $rekapUnit;
        $data['rekapUnit'] = $rekapUnit;
        $data['rekap_unit'] = $rekapUnit;
        $data['rekapitulasiUnit'] = $rekapUnit;
        $data['rekapitulasi_unit'] = $rekapUnit;

        $data['menunggu'] = $menunggu;
        $data['tren'] = $this->stat->trenTahunan();
        $data['tahunAktif'] = $tahunAktif;
        $data['tahunAnggaranAktif'] = $tahunAktif;
        $data['tahun'] = $tahun;

        return $data;
    }

    /**
     * Dashboard Eksekutif Direktur (US-32).
     * Diarahkan untuk pengguna berhak akses Direktur untuk melihat ringkasan
     * seluruh usulan anggaran institusi.
     */
    public function direktur(?Request $request = null): View
    {
        return $this->eksekutif($request);
    }

    /**
     * Dashboard eksekutif Direktur.
     */
    public function eksekutif(?Request $request = null): View
    {
        $req = $request ?? (app()->bound('request') ? request() : new Request());
        $user = $req->user() ?? auth()->user();

        if (! $user || (! $user->hasRole(User::ROLE_DIREKTUR) && strtolower((string) $user->role) !== 'direktur' && $user->role !== User::ROLE_DIREKTUR)) {
            abort(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        $tahunAktif = Tahun::aktif();
        $tahun = null;

        if ($req->filled('tahun')) {
            $paramTahun = $req->input('tahun');
            if (is_numeric($paramTahun)) {
                $tahun = Tahun::find((int) $paramTahun) ?? Tahun::where('tahun', (int) $paramTahun)->first();
            }
        } else {
            $tahun = $tahunAktif;
        }

        $tahun = $tahun ?? $tahunAktif;

        $data = $this->agregasiDashboardDirektur($user, $tahun, $tahunAktif, $req);

        return view('dashboard', $data);
    }

    /**
     * Alias method agregasi dashboard eksekutif Direktur.
     */
    public function agregasiDashboardEksekutif(?User $user = null, ?Tahun $tahun = null, ?Tahun $tahunAktif = null, ?Request $request = null): array
    {
        $req = $request ?? (app()->bound('request') ? request() : new Request());
        $user = $user ?? $req->user() ?? auth()->user();

        return $this->agregasiDashboardDirektur($user, $tahun, $tahunAktif, $req);
    }

    /**
     * Logika agregasi data dashboard eksekutif Direktur yang memfilter
     * usulan berdasarkan tahun anggaran aktif/dipilih, menghitung kalkulasi
     * finansial, status, prioritas, rekapitulasi unit kerja, serta daftar usulan.
     */
    public function agregasiDashboardDirektur(?User $user = null, ?Tahun $tahun = null, ?Tahun $tahunAktif = null, ?Request $request = null): array
    {
        if (! app()->bound('request')) {
            app()->instance('request', Request::create('/'));
        }

        $req = $request ?? (app()->bound('request') ? request() : new Request());
        $user = $user ?? $req->user() ?? auth()->user();

        $tahunAktif = $tahunAktif ?? Tahun::aktif();
        if ($tahun === null) {
            if ($req->filled('tahun')) {
                $paramTahun = $req->input('tahun');
                if (is_numeric($paramTahun)) {
                    $tahun = Tahun::find((int) $paramTahun) ?? Tahun::where('tahun', (int) $paramTahun)->first();
                }
            } else {
                $tahun = $tahunAktif;
            }
        }
        $tahun = $tahun ?? $tahunAktif;

        $tahunId = $tahun?->id ?? ($req->filled('tahun') ? -1 : null);

        // Penanganan akun Direktur aman terhadap unit_id null dengan null-safe operator dan fallback
        $unitId = $user?->unit_id;
        $unit = $user?->unit ?? ($unitId ? Unit::find($unitId) : null);
        $namaUnit = $unit?->nama_unit ?? 'Direktorat / Pimpinan Institusi';
        $kodeUnit = $unit?->unit_id ?? 'DIR';

        $lingkup = $user ? $this->stat->lingkup($user, $tahunId) : Usulan::query()->whereNotNull('submitted_at')->when($tahunId, fn ($q) => $q->where('tahun_id', $tahunId));
        $data = $this->dataDasar($user, $tahun, $tahunAktif, $lingkup);

        $antrean = fn (S $s) => (clone $lingkup)->where('usulans.status', $s->value);
        $kartu = fn (string $label, $q, ?string $link = null, string $warna = 'slate') => ['label' => $label, 'link' => $link, 'warna' => $warna] + $this->stat->hitung($q);

        // Finansial agregasi seluruh usulan institusi (COUNT total usulan dan SUM total akumulasi anggaran)
        $totalUsulan = (int) (clone $lingkup)->count();
        $totalAnggaran = (float) (clone $lingkup)->sum('total_rab');

        // Kueri usulan terkait tahapan Direktur
        $telahDiverifikasiQuery = $this->stat->pernahSampai(clone $lingkup, S::DiDirektur);
        $menungguPengesahanQuery = $antrean(S::DiDirektur);
        $disahkanQuery = $antrean(S::Disahkan);
        $ditolakQuery = $antrean(S::Ditolak);

        $telahDiverifikasiCount = (int) (clone $telahDiverifikasiQuery)->count();
        $telahDiverifikasiNilai = (float) (clone $telahDiverifikasiQuery)->sum('total_rab');

        $menungguPengesahanCount = (int) (clone $menungguPengesahanQuery)->count();
        $menungguPengesahanNilai = (float) (clone $menungguPengesahanQuery)->sum('total_rab');

        $disahkanCount = (int) (clone $disahkanQuery)->count();
        $disahkanNilai = (float) (clone $disahkanQuery)->sum('total_rab');

        $ditolakCount = (int) (clone $ditolakQuery)->count();
        $ditolakNilai = (float) (clone $ditolakQuery)->sum('total_rab');

        // KPI eksekutif Direktur (sesuai kontrak US-32)
        $kpi = [
            $kartu('Seluruh usulan', $lingkup, null, 'blue'),
            $kartu('Telah melalui verifikasi', $telahDiverifikasiQuery),
            $kartu('Menunggu pengesahan', $menungguPengesahanQuery, route('verifikasi.index'), 'amber'),
            $kartu('Disahkan', $disahkanQuery, null, 'green'),
            $kartu('Ditolak', $ditolakQuery, null, 'red'),
        ];

        // Agregasi jumlah usulan berdasarkan status
        $perStatus = $this->stat->perStatus($lingkup);

        $rawCounts = (clone $lingkup)
            ->selectRaw('usulans.status, count(*) as total, coalesce(sum(usulans.total_rab), 0) as total_rab')
            ->groupBy('usulans.status')
            ->get()
            ->keyBy('status');

        $diajukanCount = (int) ($rawCounts[S::Diajukan->value]->total ?? 0);
        $diajukanNilai = (float) ($rawCounts[S::Diajukan->value]->total_rab ?? 0.0);
        $diWadirCount = (int) ($rawCounts[S::DiWadir->value]->total ?? 0);
        $diWadirNilai = (float) ($rawCounts[S::DiWadir->value]->total_rab ?? 0.0);
        $diSpiCount = (int) ($rawCounts[S::DiSpi->value]->total ?? 0);
        $diSpiNilai = (float) ($rawCounts[S::DiSpi->value]->total_rab ?? 0.0);
        $diDirekturCount = $menungguPengesahanCount;
        $diDirekturNilai = $menungguPengesahanNilai;
        $perluPerbaikanCount = (int) ($rawCounts[S::PerluPerbaikan->value]->total ?? 0);
        $perluPerbaikanNilai = (float) ($rawCounts[S::PerluPerbaikan->value]->total_rab ?? 0.0);
        $draftCount = (int) ($rawCounts[S::Draft->value]->total ?? 0);
        $diprosesCount = $diajukanCount + $diWadirCount + $diSpiCount + $diDirekturCount;

        $statusCounts = [
            'total' => $totalUsulan,
            'seluruh_usulan' => $totalUsulan,
            'telah_diverifikasi' => $telahDiverifikasiCount,
            'menunggu_pengesahan' => $menungguPengesahanCount,
            'di_direktur' => $menungguPengesahanCount,
            'disahkan' => $disahkanCount,
            'ditolak' => $ditolakCount,
            'di_spi' => $diSpiCount,
            'di_wadir' => $diWadirCount,
            'diajukan' => $diajukanCount,
            'perlu_perbaikan' => $perluPerbaikanCount,
            'draft' => $draftCount,
            'diproses' => $diprosesCount,
            'disetujui' => $disahkanCount,
        ];

        // Rincian / rekapitulasi status usulan eksekutif
        $rincianStatus = [
            'diajukan' => [
                'status' => S::Diajukan,
                'label' => 'Diajukan',
                'badge' => 'blue',
                'bar' => 'bg-blue-500',
                'border' => 'border-blue-200',
                'bg' => 'bg-blue-50/60',
                'text' => 'text-blue-700',
                'keterangan' => 'Menunggu telaah Perencanaan',
                'jumlah' => $diajukanCount,
                'nilai' => $diajukanNilai,
                'nominal' => $diajukanNilai,
                'persen' => $totalUsulan > 0 ? round(($diajukanCount / $totalUsulan) * 100, 1) : 0,
                'formatted' => Format::rupiah($diajukanNilai),
                'formatted_nominal' => Format::rupiah($diajukanNilai),
            ],
            'di_wadir' => [
                'status' => S::DiWadir,
                'label' => 'Telaah Wadir',
                'badge' => 'amber',
                'bar' => 'bg-amber-500',
                'border' => 'border-amber-200',
                'bg' => 'bg-amber-50/60',
                'text' => 'text-amber-700',
                'keterangan' => 'Dalam proses Wadir Bidang',
                'jumlah' => $diWadirCount,
                'nilai' => $diWadirNilai,
                'nominal' => $diWadirNilai,
                'persen' => $totalUsulan > 0 ? round(($diWadirCount / $totalUsulan) * 100, 1) : 0,
                'formatted' => Format::rupiah($diWadirNilai),
                'formatted_nominal' => Format::rupiah($diWadirNilai),
            ],
            'di_spi' => [
                'status' => S::DiSpi,
                'label' => 'Telaah SPI',
                'badge' => 'purple',
                'bar' => 'bg-purple-500',
                'border' => 'border-purple-200',
                'bg' => 'bg-purple-50/60',
                'text' => 'text-purple-700',
                'keterangan' => 'Dalam telaah kepatuhan SPI',
                'jumlah' => $diSpiCount,
                'nilai' => $diSpiNilai,
                'nominal' => $diSpiNilai,
                'persen' => $totalUsulan > 0 ? round(($diSpiCount / $totalUsulan) * 100, 1) : 0,
                'formatted' => Format::rupiah($diSpiNilai),
                'formatted_nominal' => Format::rupiah($diSpiNilai),
            ],
            'di_direktur' => [
                'status' => S::DiDirektur,
                'label' => 'Menunggu Pengesahan',
                'badge' => 'amber',
                'bar' => 'bg-sky-500',
                'border' => 'border-sky-200',
                'bg' => 'bg-sky-50/60',
                'text' => 'text-sky-800',
                'keterangan' => 'Menunggu keputusan Direktur',
                'jumlah' => $menungguPengesahanCount,
                'nilai' => $menungguPengesahanNilai,
                'nominal' => $menungguPengesahanNilai,
                'persen' => $totalUsulan > 0 ? round(($menungguPengesahanCount / $totalUsulan) * 100, 1) : 0,
                'formatted' => Format::rupiah($menungguPengesahanNilai),
                'formatted_nominal' => Format::rupiah($menungguPengesahanNilai),
            ],
            'disahkan' => [
                'status' => S::Disahkan,
                'label' => 'Disahkan',
                'badge' => 'green',
                'bar' => 'bg-emerald-500',
                'border' => 'border-emerald-200',
                'bg' => 'bg-emerald-50/60',
                'text' => 'text-emerald-700',
                'keterangan' => 'Telah resmi disahkan Direktur',
                'jumlah' => $disahkanCount,
                'nilai' => $disahkanNilai,
                'nominal' => $disahkanNilai,
                'persen' => $totalUsulan > 0 ? round(($disahkanCount / $totalUsulan) * 100, 1) : 0,
                'formatted' => Format::rupiah($disahkanNilai),
                'formatted_nominal' => Format::rupiah($disahkanNilai),
            ],
            'perlu_perbaikan' => [
                'status' => S::PerluPerbaikan,
                'label' => 'Perlu Perbaikan',
                'badge' => 'slate',
                'bar' => 'bg-rose-400',
                'border' => 'border-rose-200',
                'bg' => 'bg-rose-50/60',
                'text' => 'text-rose-700',
                'keterangan' => 'Dikembalikan ke unit pengusul',
                'jumlah' => $perluPerbaikanCount,
                'nilai' => $perluPerbaikanNilai,
                'nominal' => $perluPerbaikanNilai,
                'persen' => $totalUsulan > 0 ? round(($perluPerbaikanCount / $totalUsulan) * 100, 1) : 0,
                'formatted' => Format::rupiah($perluPerbaikanNilai),
                'formatted_nominal' => Format::rupiah($perluPerbaikanNilai),
            ],
            'ditolak' => [
                'status' => S::Ditolak,
                'label' => 'Ditolak',
                'badge' => 'red',
                'bar' => 'bg-red-500',
                'border' => 'border-red-200',
                'bg' => 'bg-red-50/60',
                'text' => 'text-red-700',
                'keterangan' => 'Usulan ditolak institusi',
                'jumlah' => $ditolakCount,
                'nilai' => $ditolakNilai,
                'nominal' => $ditolakNilai,
                'persen' => $totalUsulan > 0 ? round(($ditolakCount / $totalUsulan) * 100, 1) : 0,
                'formatted' => Format::rupiah($ditolakNilai),
                'formatted_nominal' => Format::rupiah($ditolakNilai),
            ],
        ];

        // Agregasi jumlah usulan beserta total nilai anggaran per tingkat prioritas
        $perPrioritas = $this->stat->perPrioritas($lingkup);

        $prioTinggiJml = (int) ($perPrioritas['Tinggi']['jumlah'] ?? 0);
        $prioTinggiNilai = (float) ($perPrioritas['Tinggi']['nilai'] ?? 0.0);
        $prioSedangJml = (int) ($perPrioritas['Sedang']['jumlah'] ?? 0);
        $prioSedangNilai = (float) ($perPrioritas['Sedang']['nilai'] ?? 0.0);
        $prioRendahJml = (int) ($perPrioritas['Rendah']['jumlah'] ?? 0);
        $prioRendahNilai = (float) ($perPrioritas['Rendah']['nilai'] ?? 0.0);
        $prioBelumJml = (int) ($perPrioritas['Belum']['jumlah'] ?? 0);
        $prioBelumNilai = (float) ($perPrioritas['Belum']['nilai'] ?? 0.0);

        $totalPrioJml = $prioTinggiJml + $prioSedangJml + $prioRendahJml + $prioBelumJml;

        $agregasiPrioritas = collect([
            'Tinggi' => [
                'label' => 'Tinggi',
                'tingkat' => 'Tinggi',
                'prioritas' => 'Tinggi',
                'badge' => 'red',
                'barColor' => 'bg-red-500',
                'bg' => 'bg-red-50/70',
                'border' => 'border-red-200',
                'textBadge' => 'text-red-700',
                'keterangan' => 'Skor terbobot ≥ 4.00 · Kebutuhan mendesak / IKU wajib',
                'jumlah' => $prioTinggiJml,
                'nilai' => $prioTinggiNilai,
                'nominal' => $prioTinggiNilai,
                'total_anggaran' => $prioTinggiNilai,
                'persen' => $totalPrioJml > 0 ? round(($prioTinggiJml / $totalPrioJml) * 100, 1) : 0,
                'formatted' => Format::rupiah($prioTinggiNilai),
                'formatted_nominal' => Format::rupiah($prioTinggiNilai),
                'nominal_formatted' => Format::rupiah($prioTinggiNilai),
            ],
            'Sedang' => [
                'label' => 'Sedang',
                'tingkat' => 'Sedang',
                'prioritas' => 'Sedang',
                'badge' => 'amber',
                'barColor' => 'bg-amber-500',
                'bg' => 'bg-amber-50/70',
                'border' => 'border-amber-200',
                'textBadge' => 'text-amber-700',
                'keterangan' => 'Skor terbobot 3.00 – 3.99 · Peningkatan mutu layanan',
                'jumlah' => $prioSedangJml,
                'nilai' => $prioSedangNilai,
                'nominal' => $prioSedangNilai,
                'total_anggaran' => $prioSedangNilai,
                'persen' => $totalPrioJml > 0 ? round(($prioSedangJml / $totalPrioJml) * 100, 1) : 0,
                'formatted' => Format::rupiah($prioSedangNilai),
                'formatted_nominal' => Format::rupiah($prioSedangNilai),
                'nominal_formatted' => Format::rupiah($prioSedangNilai),
            ],
            'Rendah' => [
                'label' => 'Rendah',
                'tingkat' => 'Rendah',
                'prioritas' => 'Rendah',
                'badge' => 'slate',
                'barColor' => 'bg-slate-400',
                'bg' => 'bg-slate-50/80',
                'border' => 'border-slate-200',
                'textBadge' => 'text-slate-700',
                'keterangan' => 'Skor terbobot < 3.00 · Dapat ditunda ke tahun berikutnya',
                'jumlah' => $prioRendahJml,
                'nilai' => $prioRendahNilai,
                'nominal' => $prioRendahNilai,
                'total_anggaran' => $prioRendahNilai,
                'persen' => $totalPrioJml > 0 ? round(($prioRendahJml / $totalPrioJml) * 100, 1) : 0,
                'formatted' => Format::rupiah($prioRendahNilai),
                'formatted_nominal' => Format::rupiah($prioRendahNilai),
                'nominal_formatted' => Format::rupiah($prioRendahNilai),
            ],
            'Belum' => [
                'label' => 'Belum dinilai',
                'tingkat' => 'Belum',
                'prioritas' => 'Belum dinilai',
                'badge' => 'slate',
                'barColor' => 'bg-slate-300',
                'bg' => 'bg-slate-50/50',
                'border' => 'border-slate-200',
                'textBadge' => 'text-slate-500',
                'keterangan' => 'Belum diverifikasi skor prioritas',
                'jumlah' => $prioBelumJml,
                'nilai' => $prioBelumNilai,
                'nominal' => $prioBelumNilai,
                'total_anggaran' => $prioBelumNilai,
                'persen' => $totalPrioJml > 0 ? round(($prioBelumJml / $totalPrioJml) * 100, 1) : 0,
                'formatted' => Format::rupiah($prioBelumNilai),
                'formatted_nominal' => Format::rupiah($prioBelumNilai),
                'nominal_formatted' => Format::rupiah($prioBelumNilai),
            ],
        ]);

        $distribusiPrioritas = clone $agregasiPrioritas;
        $distribusiPrioritas['tinggi'] = $distribusiPrioritas['Tinggi'];
        $distribusiPrioritas['sedang'] = $distribusiPrioritas['Sedang'];
        $distribusiPrioritas['rendah'] = $distribusiPrioritas['Rendah'];
        $distribusiPrioritas['belum'] = $distribusiPrioritas['Belum'];

        // Rekapitulasi per unit kerja
        $rekapUnit = $this->stat->perUnit($lingkup);
        $paguMap = ($tahun && $tahun->id) ? PaguUnit::where('tahun_id', $tahun->id)->pluck('nominal', 'unit_id') : collect();
        $rekapUnit->transform(function ($item) use ($paguMap) {
            $pagu = (float) ($paguMap[$item->id] ?? 0.0);
            $item->pagu = $pagu;
            $item->pagu_unit = $pagu;
            $item->nominal_pagu = $pagu;
            $item->total_usulan = (int) ($item->jumlah ?? 0);
            $item->total_anggaran = (float) ($item->nilai ?? 0.0);
            $item->total_anggaran_formatted = Format::rupiah((float) ($item->nilai ?? 0.0));
            $item->diproses = (int) ($item->diproses ?? 0);
            $item->disahkan = (int) ($item->disahkan ?? 0);
            $item->ditolak = (int) ($item->ditolak ?? 0);
            return $item;
        });

        // Daftar usulan institusi: menunggu pengesahan Direktur, telah diverifikasi, dan seluruh usulan
        $daftarMenungguPengesahan = (clone $menungguPengesahanQuery)->with(['unit', 'pembuat'])->orderByDesc('submitted_at')->orderByDesc('id')->get();
        $daftarTelahDiverifikasi = (clone $telahDiverifikasiQuery)->with(['unit', 'pembuat'])->orderByDesc('updated_at')->orderByDesc('id')->get();
        $daftarUsulan = (clone $lingkup)->with(['unit', 'pembuat'])->orderByDesc('submitted_at')->orderByDesc('id')->get();
        $menunggu = (clone $menungguPengesahanQuery)->with('unit')->orderBy('submitted_at')->orderBy('id')->limit(5)->get();

        // Finansial dan pagu anggaran institusi serta unit kerja
        $paguInstitusi = $tahun?->pagu !== null ? (float) $tahun->pagu : (float) ($tahun?->id ? PaguUnit::where('tahun_id', $tahun->id)->sum('nominal') : 0.0);
        $paguDataUnit = ($unitId && $tahunId && $tahunId > 0) ? PaguUnit::where('unit_id', $unitId)->where('tahun_id', $tahunId)->first() : null;
        $paguData = $paguDataUnit;

        // Tren tahunan usulan institusi (seluruh institusi tanpa batasan unit)
        $tren = $this->stat->trenTahunan(null);
        if (! $tren instanceof \Illuminate\Support\Collection) {
            $tren = collect($tren ?? []);
        }

        // Data akun dan fallback unit kerja institusi
        $data['user'] = $user;
        $data['unit'] = $unit;
        $data['unit_id'] = $unitId;
        $data['unitKerja'] = $unit;
        $data['unit_kerja'] = $unit;
        $data['unitKerjaAkun'] = $unit;
        $data['unit_kerja_akun'] = $unit;
        $data['namaUnit'] = $namaUnit;
        $data['kodeUnit'] = $kodeUnit;

        // Data pagu anggaran aman terhadap unit_id bernilai null
        $data['paguData'] = $paguData;
        $data['pagu_data'] = $paguData;
        $data['pagu'] = $paguData;
        $data['paguInstitusi'] = $paguInstitusi;
        $data['pagu_institusi'] = $paguInstitusi;
        $data['totalPagu'] = $paguInstitusi;
        $data['total_pagu'] = $paguInstitusi;
        $data['totalPaguInstitusi'] = $paguInstitusi;
        $data['total_pagu_institusi'] = $paguInstitusi;
        $data['nominalPagu'] = $paguDataUnit?->nominal ?? $paguInstitusi;
        $data['nominal_pagu'] = $paguDataUnit?->nominal ?? $paguInstitusi;
        $data['paguNominal'] = $paguDataUnit?->nominal ?? $paguInstitusi;
        $data['pagu_nominal'] = $paguDataUnit?->nominal ?? $paguInstitusi;
        $data['paguFormatted'] = $paguDataUnit?->nominal !== null ? Format::rupiah((float) $paguDataUnit->nominal) : ($paguInstitusi > 0 ? Format::rupiah($paguInstitusi) : 'Tidak terikat pagu unit');
        $data['pagu_formatted'] = $data['paguFormatted'];

        $data['kpi'] = $kpi;

        // Finansial dan ringkasan eksekutif seluruh usulan institusi
        $data['totalUsulan'] = $totalUsulan;
        $data['total_usulan'] = $totalUsulan;
        $data['totalAnggaran'] = $totalAnggaran;
        $data['total_anggaran'] = $totalAnggaran;
        $data['totalAnggaranFormatted'] = Format::rupiah($totalAnggaran);
        $data['total_anggaran_formatted'] = Format::rupiah($totalAnggaran);
        $data['formattedNominal'] = Format::rupiah($totalAnggaran);
        $data['total'] = ['jumlah' => $totalUsulan, 'nilai' => $totalAnggaran];

        // Usulan institusi
        $data['daftarUsulan'] = $daftarUsulan;
        $data['daftar_usulan'] = $daftarUsulan;
        $data['usulanInstitusi'] = $daftarUsulan;
        $data['usulan_institusi'] = $daftarUsulan;
        $data['seluruhUsulan'] = $daftarUsulan;
        $data['seluruh_usulan'] = $daftarUsulan;
        $data['daftarUsulanInstitusi'] = $daftarUsulan;
        $data['daftar_usulan_institusi'] = $daftarUsulan;
        $data['totalUsulanInstitusi'] = $totalUsulan;
        $data['total_usulan_institusi'] = $totalUsulan;
        $data['totalAnggaranInstitusi'] = $totalAnggaran;
        $data['total_anggaran_institusi'] = $totalAnggaran;

        // Rekapitulasi status
        $data['status'] = $perStatus;
        $data['perStatus'] = $perStatus;
        $data['per_status'] = $perStatus;
        $data['statusCounts'] = $statusCounts;
        $data['status_counts'] = $statusCounts;
        $data['rekapStatus'] = $rincianStatus;
        $data['rekap_status'] = $rincianStatus;
        $data['rekapitulasiStatus'] = $rincianStatus;
        $data['rekapitulasi_status'] = $rincianStatus;
        $data['rincianStatus'] = $rincianStatus;
        $data['rincian_status'] = $rincianStatus;
        $data['breakdownStatus'] = $rincianStatus;
        $data['breakdown_status'] = $rincianStatus;

        // Distribusi prioritas
        $data['prioritas'] = $agregasiPrioritas;
        $data['perPrioritas'] = $perPrioritas;
        $data['per_prioritas'] = $perPrioritas;
        $data['distribusiPrioritas'] = $distribusiPrioritas;
        $data['distribusi_prioritas'] = $distribusiPrioritas;
        $data['agregasiPrioritas'] = $agregasiPrioritas;
        $data['agregasi_prioritas'] = $agregasiPrioritas;
        $data['rekapPrioritas'] = $agregasiPrioritas;
        $data['rekap_prioritas'] = $agregasiPrioritas;
        $data['rekapitulasiPrioritas'] = $agregasiPrioritas;
        $data['rekapitulasi_prioritas'] = $agregasiPrioritas;

        // Rekapitulasi unit kerja
        $data['perUnit'] = $rekapUnit;
        $data['rekapUnit'] = $rekapUnit;
        $data['rekap_unit'] = $rekapUnit;
        $data['rekapitulasiUnit'] = $rekapUnit;
        $data['rekapitulasi_unit'] = $rekapUnit;
        $data['rekapUnitKerja'] = $rekapUnit;
        $data['rekapitulasiUnitKerja'] = $rekapUnit;

        // Antrean & daftar khusus Direktur
        $data['daftarUsulanMenunggu'] = $daftarMenungguPengesahan;
        $data['daftar_usulan_menunggu'] = $daftarMenungguPengesahan;
        $data['usulanMenungguPengesahan'] = $daftarMenungguPengesahan;
        $data['menungguPengesahan'] = $daftarMenungguPengesahan;
        $data['daftarUsulanDiverifikasi'] = $daftarTelahDiverifikasi;
        $data['daftar_usulan_diverifikasi'] = $daftarTelahDiverifikasi;
        $data['usulanTelahDiverifikasi'] = $daftarTelahDiverifikasi;
        $data['telahDiverifikasi'] = $daftarTelahDiverifikasi;
        $data['menunggu'] = $menunggu;

        // Tren & tahun anggaran
        $data['tren'] = $tren;
        $data['grafikTren'] = $tren;
        $data['grafik_tren'] = $tren;
        $data['trenTahunan'] = $tren;
        $data['tren_tahunan'] = $tren;
        $data['tahunAktif'] = $tahunAktif;
        $data['tahunAnggaranAktif'] = $tahunAktif;
        $data['tahun'] = $tahun;

        return $data;
    }

    /** Data umum yang dibutuhkan view dashboard. */
    private function dataDasar(?User $user, ?Tahun $tahun, ?Tahun $tahunAktif, $lingkup): array
    {
        $total = $this->stat->hitung($lingkup);
        $unit = $user?->unit ?? ($user?->unit_id ? Unit::find($user->unit_id) : null);

        return [
            'user' => $user,
            'unit' => $unit,
            'unitKerja' => $unit,
            'tahun' => $tahun,
            'tahunAktif' => $tahunAktif,
            'tahunOptions' => Tahun::orderByDesc('tahun')->pluck('tahun', 'id')->all(),
            'kpi' => [],
            'perStatus' => $this->stat->perStatus($lingkup),
            'perPrioritas' => null,
            'distribusiPrioritas' => null,
            'distribusi_prioritas' => null,
            'perUnit' => null,
            'rekapUnit' => null,
            'rekap_unit' => null,
            'totalUsulan' => $total['jumlah'],
            'total_usulan' => $total['jumlah'],
            'totalAnggaran' => $total['nilai'],
            'total_anggaran' => $total['nilai'],
            'rincianStatus' => [],
            'rincian_status' => [],
            'tren' => null,
            'menunggu' => collect(),
            'ikus' => collect(),
            'total' => $total,
        ];
    }

    /** US-26: ringkasan jumlah data master. */
    public function admin(Request|User|null $request = null): View
    {
        $req = $request instanceof Request ? $request : request();
        $user = $request instanceof User ? $request : $req->user();

        if (! $user || ! $user->isAdmin()) {
            abort(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        $jumlahUser = User::count();
        $jumlahUnit = Unit::count();
        $jumlahIku = Iku::count();

        return view('dashboard-admin', [
            'user' => $user,
            'tahunAktif' => Tahun::aktif(),
            'jumlahUser' => $jumlahUser,
            'jumlahUnit' => $jumlahUnit,
            'jumlahIku' => $jumlahIku,
            'totalUser' => $jumlahUser,
            'totalUnit' => $jumlahUnit,
            'totalIku' => $jumlahIku,
            'jumlahPengguna' => $jumlahUser,
            'jumlahUnitKerja' => $jumlahUnit,
            'stats' => [
                ['label' => 'Pengguna', 'value' => $jumlahUser, 'sub' => User::where('is_active', false)->count().' nonaktif', 'icon' => 'users', 'route' => 'users.index'],
                ['label' => 'Unit kerja', 'value' => $jumlahUnit, 'sub' => Unit::where('is_active', true)->count().' aktif', 'icon' => 'building', 'route' => 'unit.index'],
                ['label' => 'IKU', 'value' => $jumlahIku, 'sub' => Iku::where('sifat', 'Wajib')->count().' wajib', 'icon' => 'target', 'route' => 'iku.index'],
                ['label' => 'Akun belanja', 'value' => AkunBelanja::count(), 'sub' => AkunBelanja::where('is_active', true)->count().' aktif', 'icon' => 'wallet', 'route' => 'akun-belanja.index'],
            ],
            'perPeran' => User::selectRaw('role, count(*) as jumlah')->groupBy('role')->pluck('jumlah', 'role'),
            'jumlahUsulan' => Usulan::count(),
        ]);
    }
}
