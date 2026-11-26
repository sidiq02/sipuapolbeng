<?php

namespace App\Http\Controllers;

use App\Enums\StatusUsulan;
use App\Models\Tahun;
use App\Models\User;
use App\Models\Usulan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * US-28: Cetak dokumen RKAKL (per usulan yang disahkan) dan RKT (rencana kerja tahunan unit).
 */
class DokumenCetakController extends Controller
{
    /**
     * Cetak dokumen RKAKL (PDF) untuk usulan yang telah disahkan/disetujui.
     * Hanya dapat diakses oleh role Pengusul dari unit kerja yang bersangkutan.
     */
    public function cetakRkakl(Request|Usulan|int|string $requestOrUsulan, Usulan|int|string|null $usulan = null): Response
    {
        $resolved = $this->resolveUsulanDanRequest($requestOrUsulan, $usulan);
        $request = $resolved['request'];
        $usulan = $resolved['usulan'];

        abort_unless($usulan instanceof Usulan && $usulan->exists, 404, 'Usulan tidak ditemukan.');

        $user = $request->user();

        // 1. Validasi otorisasi: hanya role Pengusul yang memiliki hak akses
        if (! $user || ! $user->isPengusul()) {
            abort(403, 'Hanya role Pengusul yang memiliki hak akses untuk mencetak RKAKL.');
        }

        // Pengusul hanya dapat mencetak usulan milik unit kerjanya sendiri
        if (! $user->unit_id || (int) $user->unit_id !== (int) $usulan->unit_id) {
            abort(403, 'Anda tidak memiliki hak akses untuk mencetak usulan unit lain.');
        }

        // 2. Validasi status usulan: wajib dalam kondisi disetujui / sah
        $status = StatusUsulan::dariNilai($usulan->status);
        $rawStatus = $usulan->status instanceof StatusUsulan
            ? $usulan->status->value
            : (is_string($usulan->status) ? $usulan->status : '');
        $isDisetujui = ($status === StatusUsulan::Disahkan)
            || in_array(strtolower(trim($rawStatus)), ['disahkan', 'disetujui', 'sah', 'approved'], true);

        if (! $isDisetujui) {
            abort(404, 'Dokumen RKAKL hanya tersedia untuk usulan yang telah disetujui/disahkan.');
        }

        try {
            // 3. Query pengambilan data usulan, RAB, metadata satker, dan total alokasi secara lengkap
            $data = $this->persiapkanDataRkakl(collect([$usulan]), $usulan->tahun, $user);

            // Opsional mode preview HTML jika diminta
            if ($request->boolean('html') || $request->query('format') === 'html' || $request->query('preview') === 'html') {
                return response()->view('dokumen.rkakl', $data);
            }

            // 4. Integrasikan dengan view cetak PDF untuk mengembalikan response stream PDF inline
            $pdf = Pdf::loadView('dokumen.rkakl', $data)->setPaper('a4', 'portrait');

            $filename = Str::slug('RKAKL '.($usulan->nomor ?: $usulan->id)).'.pdf';
            $isDownload = $request->boolean('download') || $request->query('format') === 'download';

            return $this->securePdfResponse($pdf, $filename, $isDownload);
        } catch (\Throwable $e) {
            Log::error('Gagal mencetak dokumen RKAKL: '.$e->getMessage(), [
                'usulan_id' => $usulan?->id,
                'exception' => $e,
            ]);

            return redirect()->back()->with('error', 'Terjadi kesalahan saat memproses dokumen RKAKL. Silakan coba beberapa saat lagi.');
        }
    }

    /**
     * Cetak dokumen gabungan RKAKL (PDF) untuk kumpulan usulan berstatus Disahkan milik unit pengusul.
     * Memvalidasi seluruh ID usulan wajib berstatus Disahkan dan milik unit pengusul login (abort 403).
     */
    public function cetakMassalRkakl(?Request $request = null): Response
    {
        $request = $request ?? request();
        URL::forceScheme('https');

        [$user, $usulans] = $this->validasiUsulanTerpilih($request);

        $usulans = $usulans->sortBy('nomor')->values();
        $unit = $user->unit ?? $usulans->first()?->unit;

        $tahun = null;
        if ($request->filled('tahun')) {
            $param = $request->input('tahun');
            $tahun = is_numeric($param) ? (Tahun::find($param) ?? Tahun::where('tahun', $param)->first()) : Tahun::where('tahun', $param)->first();
        } elseif ($request->filled('tahun_id')) {
            $tahun = Tahun::find($request->input('tahun_id'));
        }
        if (! $tahun) {
            $tahun = $usulans->first()?->tahun ?? Tahun::aktif() ?? Tahun::latest('tahun')->first();
        }

        try {
            $data = $this->persiapkanDataRkakl($usulans, $tahun, $user);

            if ($request->boolean('html') || $request->query('format') === 'html' || $request->query('preview') === 'html') {
                return response()->view('dokumen.rkakl', $data);
            }

            $pdf = Pdf::loadView('dokumen.rkakl', $data)->setPaper('a4', 'portrait');

            $kodeUnit = $unit?->unit_id ?: ($unit?->id ?: 'unit');
            $tahunAnggaran = $tahun?->tahun ?: date('Y');
            $filename = Str::slug("RKAKL Gabungan {$kodeUnit} {$tahunAnggaran}").'.pdf';

            $isDownload = $request->boolean('download')
                || $request->query('format') === 'download'
                || $request->input('aksi') === 'download'
                || $request->input('mode') === 'download';

            return $this->securePdfResponse($pdf, $filename, $isDownload);
        } catch (\Throwable $e) {
            Log::error('Gagal mencetak dokumen gabungan RKAKL: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return redirect()->back()->with('error', 'Terjadi kesalahan saat memproses dokumen RKAKL gabungan. Silakan coba beberapa saat lagi.');
        }
    }

    /**
     * Cetak dokumen RKT (PDF) tahunan untuk usulan yang telah disahkan/disetujui.
     * Hanya dapat diakses oleh role Pengusul dari unit kerja yang bersangkutan.
     */
    public function cetakRkt(Request|Usulan|int|string|null $requestOrUsulan = null, Usulan|int|string|null $usulan = null): Response
    {
        URL::forceScheme('https');
        if ($requestOrUsulan instanceof Usulan) {
            $usulan = $requestOrUsulan;
            $request = request();
        } elseif ($requestOrUsulan instanceof Request) {
            $request = $requestOrUsulan;
            $usulan = $usulan ?? $request->route('usulan');
        } elseif (is_numeric($requestOrUsulan)) {
            $usulan = Usulan::find($requestOrUsulan);
            $request = request();
        } else {
            $request = request();
            $usulan = $usulan ?? $request->route('usulan');
        }

        if ($request->isMethod('POST') && ($request->filled('ids') || $request->filled('usulan_ids') || $request->filled('selected') || is_array($request->input('usulan')) || is_array($request->input('usulan_id')))) {
            return $this->cetakRktTerpilih($request);
        }

        if (! $usulan && $request->filled('usulan')) {
            $usulanParam = $request->input('usulan');
            $usulan = is_numeric($usulanParam) ? Usulan::find($usulanParam) : null;
        }

        if (! $usulan && $request->filled('usulan_id')) {
            $usulan = Usulan::find($request->input('usulan_id'));
        }

        if (is_numeric($usulan)) {
            $usulan = Usulan::find($usulan);
        }

        $user = $request->user();

        // 1. Validasi otorisasi: hanya role Pengusul yang memiliki hak akses
        if (! $user || ! $user->isPengusul()) {
            abort(403, 'Hanya role Pengusul yang memiliki hak akses untuk mencetak RKT.');
        }

        if (! $user->unit_id || ! $user->unit) {
            abort(403, 'Pengusul tidak memiliki unit kerja yang valid.');
        }

        if ($usulan instanceof Usulan && $usulan->exists) {
            if ((int) $user->unit_id !== (int) $usulan->unit_id) {
                abort(403, 'Anda tidak memiliki hak akses untuk mencetak usulan unit lain.');
            }

            $status = StatusUsulan::dariNilai($usulan->status);
            $rawStatus = $usulan->status instanceof StatusUsulan
                ? $usulan->status->value
                : (is_string($usulan->status) ? $usulan->status : '');
            $isDisetujui = ($status === StatusUsulan::Disahkan)
                || in_array(strtolower(trim($rawStatus)), ['disahkan', 'disetujui', 'sah', 'approved'], true);

            if (! $isDisetujui) {
                abort(404, 'Dokumen RKT hanya memuat usulan yang telah disetujui/disahkan.');
            }
        }

        $tahun = null;
        if ($request->filled('tahun')) {
            $tahunParam = $request->input('tahun');
            $tahun = is_numeric($tahunParam)
                ? (Tahun::find($tahunParam) ?? Tahun::where('tahun', $tahunParam)->first())
                : Tahun::where('tahun', $tahunParam)->first();
        }

        if (! $tahun && $usulan && $usulan->tahun_id) {
            $tahun = $usulan->tahun ?? Tahun::find($usulan->tahun_id);
        }

        if (! $tahun) {
            $tahun = Tahun::aktif() ?? Tahun::latest('tahun')->first();
        }

        abort_unless($tahun, 404, 'Tahun anggaran tidak ditemukan.');

        // 2. Query pengambilan data usulan, RAB, dan IKU secara lengkap (wajib berstatus disetujui/sah)
        $usulans = Usulan::with(['unit', 'tahun', 'ikus', 'rabItems.akun', 'pembuat', 'logs.user'])
            ->where('unit_id', $user->unit_id)
            ->where('tahun_id', $tahun->id)
            ->where(function ($query) {
                $query->where('status', StatusUsulan::Disahkan->value)
                    ->orWhere('status', StatusUsulan::Disahkan)
                    ->orWhereIn('status', ['disahkan', 'disetujui', 'sah', 'approved']);
            })
            ->orderBy('waktu_mulai')
            ->get();

        // 3. Integrasikan dengan view cetak PDF untuk mengembalikan response stream PDF inline
        $unit = $user->unit ?? ($usulan?->unit);
        $pdf = Pdf::loadView('dokumen.rkt', [
            'unit' => $unit,
            'tahun' => $tahun,
            'usulans' => $usulans,
            'dicetak' => now(),
            'user' => $user,
        ])->setPaper('a4', 'landscape');

        $kodeUnit = $unit->unit_id ?: $unit->id;
        $tahunAnggaran = $tahun->tahun ?: date('Y');
        $filename = Str::slug("RKT {$kodeUnit} {$tahunAnggaran}").'.pdf';

        $isDownload = $request->boolean('download')
            || $request->query('format') === 'download'
            || $request->input('aksi') === 'download'
            || $request->input('mode') === 'download';

        return $this->securePdfResponse($pdf, $filename, $isDownload);
    }

    /**
     * Alias method rkakl untuk kompatibilitas.
     */
    public function rkakl(Request|Usulan|int|string $requestOrUsulan, Usulan|int|string|null $usulan = null): Response
    {
        return $this->cetakRkakl($requestOrUsulan, $usulan);
    }

    /**
     * Alias method rkt untuk kompatibilitas.
     */
    public function rkt(Request|Usulan|int|string|null $requestOrUsulan = null, Usulan|int|string|null $usulan = null): Response
    {
        return $this->cetakRkt($requestOrUsulan, $usulan);
    }

    /**
     * Cetak dokumen RKT (PDF) berdasarkan usulan-usulan terpilih yang telah disahkan.
     * Memvalidasi seluruh ID usulan wajib berstatus Disahkan dan milik unit pengusul login (abort 403).
     */
    public function cetakRktTerpilih(?Request $request = null): Response
    {
        $request = $request ?? request();
        URL::forceScheme('https');

        [$user, $usulans] = $this->validasiUsulanTerpilih($request);

        $unit = $user->unit ?? $usulans->first()?->unit;

        $tahun = null;
        if ($request->filled('tahun')) {
            $param = $request->input('tahun');
            $tahun = is_numeric($param) ? (Tahun::find($param) ?? Tahun::where('tahun', $param)->first()) : Tahun::where('tahun', $param)->first();
        } elseif ($request->filled('tahun_id')) {
            $tahun = Tahun::find($request->input('tahun_id'));
        }
        if (! $tahun) {
            $tahun = $usulans->first()?->tahun ?? Tahun::aktif() ?? Tahun::latest('tahun')->first();
        }

        $usulans = $usulans->sortBy('waktu_mulai')->values();

        try {
            $pdf = Pdf::loadView('dokumen.rkt', [
                'unit' => $unit,
                'tahun' => $tahun,
                'usulans' => $usulans,
                'dicetak' => now(),
                'user' => $user,
            ])->setPaper('a4', 'landscape');

            $kodeUnit = $unit?->unit_id ?: ($unit?->id ?: 'unit');
            $tahunAnggaran = $tahun?->tahun ?: date('Y');
            $filename = Str::slug("RKT {$kodeUnit} {$tahunAnggaran}").'.pdf';

            $isDownload = $request->boolean('download')
                || $request->query('format') === 'download'
                || $request->input('aksi') === 'download'
                || $request->input('mode') === 'download';

            return $this->securePdfResponse($pdf, $filename, $isDownload);
        } catch (\Throwable $e) {
            Log::error('Gagal mencetak dokumen RKT terpilih: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return redirect()->back()->with('error', 'Terjadi kesalahan saat memproses dokumen RKT terpilih. Silakan coba beberapa saat lagi.');
        }
    }

    /**
     * Alias method cetakMassalRkakl untuk kompatibilitas.
     */
    public function massalRkakl(?Request $request = null): Response
    {
        return $this->cetakMassalRkakl($request);
    }

    /**
     * Alias method cetakRktTerpilih untuk kompatibilitas.
     */
    public function rktTerpilih(?Request $request = null): Response
    {
        return $this->cetakRktTerpilih($request);
    }

    /**
     * Alias method cetakRktTerpilih dengan nama cetakMassalRkt.
     */
    public function cetakMassalRkt(?Request $request = null): Response
    {
        return $this->cetakRktTerpilih($request);
    }

    /**
     * Cetak dokumen Kerangka Acuan Kerja (TOR) usulan anggaran.
     * Hanya dapat diakses oleh role Pengusul dari unit kerja pemilik usulan (pencegahan IDOR).
     */
    public function cetakTor(Request|Usulan|int|string $requestOrUsulan, Usulan|int|string|null $usulan = null)
    {
        $resolved = $this->resolveUsulanDanRequest($requestOrUsulan, $usulan);
        $request = $resolved['request'];
        $usulan = $resolved['usulan'];

        // 1. Validasi otorisasi: hanya role Pengusul
        $user = $request->user();
        if (! $user || ! $user->isPengusul()) {
            abort(403, 'Hanya role Pengusul yang memiliki hak akses untuk mencetak TOR.');
        }

        // 2. Pencegahan IDOR: hanya usulan milik unit kerja pengguna yang login
        if (! $user->unit_id || (int) $user->unit_id !== (int) $usulan->unit_id) {
            abort(403, 'Anda tidak memiliki hak akses untuk mencetak usulan unit lain.');
        }

        // 3. Pemuatan relasi usulan yang dibutuhkan
        $usulan->loadMissing(['unit', 'tahun', 'rabItems.akun', 'ikus', 'pembuat']);

        // 4. Penanganan kondisi data/item kosong agar tidak menimbulkan error 500
        $rabItems = $usulan->rabItems ?? collect();
        $perAkun = $rabItems->groupBy('kode_akun');
        $calculatedTotal = (float) $rabItems->sum(fn ($i) => (float) ($i->jumlah ?? ((float) ($i->volume ?? 0) * (float) ($i->harga_satuan ?? 0))));
        $totalRab = ((float) ($usulan->total_rab ?? 0) > 0) ? (float) $usulan->total_rab : $calculatedTotal;
        $subtotalPerAkun = $perAkun->map(fn ($items) => (float) $items->sum(fn ($i) => (float) ($i->jumlah ?? ((float) ($i->volume ?? 0) * (float) ($i->harga_satuan ?? 0)))));

        $data = [
            'usulan' => $usulan,
            'unit' => $usulan->unit ?? $user->unit,
            'tahun' => $usulan->tahun ?? Tahun::aktif(),
            'pembuat' => $usulan->pembuat ?? $user,
            'ikus' => $usulan->ikus ?? collect(),
            'rabItems' => $rabItems,
            'perAkun' => $perAkun,
            'subtotalPerAkun' => $subtotalPerAkun,
            'totalRab' => $totalRab,
            'pengesahan' => $usulan->logs?->where('aksi', 'sahkan')->last() ?? null,
            'judul' => 'Kerangka Acuan Kerja (TOR) — ' . ($usulan->nomor ?: 'Usulan Kegiatan'),
            'dicetak' => now(),
            'user' => $user,
        ];

        if ($request->boolean('pdf') || $request->query('format') === 'pdf' || $request->boolean('download')) {
            $viewTarget = view()->exists('dokumen.tor') ? 'dokumen.tor' : 'dokumen.rkakl';
            $pdf = Pdf::loadView($viewTarget, $data)->setPaper('a4', 'portrait');
            $filename = Str::slug('TOR ' . ($usulan->nomor ?: $usulan->id)) . '.pdf';

            return $request->boolean('stream')
                ? $pdf->stream($filename)
                : $pdf->download($filename);
        }

        return $this->renderDokumen('dokumen.tor', $data);
    }

    /**
     * Cetak dokumen Rincian Anggaran Biaya (RAB) usulan anggaran.
     * Hanya dapat diakses oleh role Pengusul dari unit kerja pemilik usulan (pencegahan IDOR).
     */
    public function cetakRab(Request|Usulan|int|string $requestOrUsulan, Usulan|int|string|null $usulan = null)
    {
        $resolved = $this->resolveUsulanDanRequest($requestOrUsulan, $usulan);
        $request = $resolved['request'];
        $usulan = $resolved['usulan'];

        // 1. Validasi otorisasi: hanya role Pengusul
        $user = $request->user();
        if (! $user || ! $user->isPengusul()) {
            abort(403, 'Hanya role Pengusul yang memiliki hak akses untuk mencetak RAB.');
        }

        // 2. Pencegahan IDOR: hanya usulan milik unit kerja pengguna yang login
        if (! $user->unit_id || (int) $user->unit_id !== (int) $usulan->unit_id) {
            abort(403, 'Anda tidak memiliki hak akses untuk mencetak usulan unit lain.');
        }

        // 3. Pemuatan relasi usulan yang dibutuhkan
        $usulan->loadMissing(['unit', 'tahun', 'rabItems.akun', 'ikus', 'pembuat']);

        // 4. Penanganan kondisi data/item kosong agar tidak menimbulkan error 500
        $rabItems = $usulan->rabItems ?? collect();
        $perAkun = $rabItems->groupBy('kode_akun');
        $calculatedTotal = (float) $rabItems->sum(fn ($i) => (float) ($i->jumlah ?? ((float) ($i->volume ?? 0) * (float) ($i->harga_satuan ?? 0))));
        $totalRab = ((float) ($usulan->total_rab ?? 0) > 0) ? (float) $usulan->total_rab : $calculatedTotal;
        $subtotalPerAkun = $perAkun->map(fn ($items) => (float) $items->sum(fn ($i) => (float) ($i->jumlah ?? ((float) ($i->volume ?? 0) * (float) ($i->harga_satuan ?? 0)))));

        $data = [
            'usulan' => $usulan,
            'unit' => $usulan->unit ?? $user->unit,
            'tahun' => $usulan->tahun ?? Tahun::aktif(),
            'pembuat' => $usulan->pembuat ?? $user,
            'rabItems' => $rabItems,
            'perAkun' => $perAkun,
            'subtotalPerAkun' => $subtotalPerAkun,
            'totalRab' => $totalRab,
            'ikus' => $usulan->ikus ?? collect(),
            'pengesahan' => $usulan->logs?->where('aksi', 'sahkan')->last() ?? null,
            'judul' => 'Rincian Anggaran Biaya (RAB) — ' . ($usulan->nomor ?: 'Usulan Kegiatan'),
            'dicetak' => now(),
            'user' => $user,
        ];

        if ($request->boolean('pdf') || $request->query('format') === 'pdf' || $request->boolean('download')) {
            $viewTarget = view()->exists('dokumen.rab') ? 'dokumen.rab' : 'dokumen.rkakl';
            $pdf = Pdf::loadView($viewTarget, $data)->setPaper('a4', 'portrait');
            $filename = Str::slug('RAB ' . ($usulan->nomor ?: $usulan->id)) . '.pdf';

            return $request->boolean('stream')
                ? $pdf->stream($filename)
                : $pdf->download($filename);
        }

        return $this->renderDokumen('dokumen.rab', $data);
    }

    /**
     * Alias method cetakTor untuk kompatibilitas.
     */
    public function tor(Request|Usulan|int|string $requestOrUsulan, Usulan|int|string|null $usulan = null)
    {
        return $this->cetakTor($requestOrUsulan, $usulan);
    }

    /**
     * Alias method cetakRab untuk kompatibilitas.
     */
    public function rab(Request|Usulan|int|string $requestOrUsulan, Usulan|int|string|null $usulan = null)
    {
        return $this->cetakRab($requestOrUsulan, $usulan);
    }

    /**
     * Resolusi request dan objek model Usulan secara aman.
     */
    protected function resolveUsulanDanRequest(Request|Usulan|int|string $requestOrUsulan, Usulan|int|string|null $usulan = null): array
    {
        if ($requestOrUsulan instanceof Usulan) {
            $targetUsulan = $requestOrUsulan;
            $request = request();
        } elseif ($requestOrUsulan instanceof Request) {
            $request = $requestOrUsulan;
            $targetUsulan = $usulan ?? $request->route('usulan');
        } else {
            $request = request();
            $targetUsulan = $requestOrUsulan;
        }

        if (! ($targetUsulan instanceof Usulan)) {
            $id = is_object($targetUsulan) ? ($targetUsulan->id ?? null) : $targetUsulan;
            $targetUsulan = (is_numeric($id) && (int) $id > 0) ? Usulan::find($id) : null;
        }

        abort_unless($targetUsulan instanceof Usulan && $targetUsulan->exists, 404, 'Usulan tidak ditemukan.');

        return [
            'request' => $request,
            'usulan' => $targetUsulan,
        ];
    }

    /**
     * Render view dokumen cetak dengan fallback aman jika file view belum dibuat oleh task view.
     */
    protected function renderDokumen(string $viewName, array $data)
    {
        if (view()->exists($viewName)) {
            return view($viewName, $data);
        }

        $factory = app('view');
        $engine = $factory->getEngineResolver()->resolve('blade');
        $fallbackPath = resource_path('views/dokumen/rkakl.blade.php');

        return new \Illuminate\View\View($factory, $engine, $viewName, $fallbackPath, $data);
    }

    /**
     * Menyiapkan agregasi data usulan, rincian biaya terkelompok, metadata satker,
     * jejak pengesahan, dan total alokasi belanja untuk dikirimkan ke view dokumen.rkakl.
     *
     * @param \Illuminate\Support\Collection<int, Usulan>|array<int, Usulan>|Usulan $usulans
     */
    public function persiapkanDataRkakl(mixed $usulans, ?Tahun $tahun = null, ?User $user = null): array
    {
        if ($usulans instanceof Usulan) {
            $usulans = collect([$usulans]);
        } elseif (is_array($usulans)) {
            $usulans = collect($usulans);
        } elseif (! ($usulans instanceof \Illuminate\Support\Collection)) {
            $usulans = collect($usulans ? [$usulans] : []);
        }

        $usulans = $usulans->filter()->values();

        // 1. Memuat relasi data usulan lengkap (unit, tahun, rabItems.akun, ikus, logs.user, pembuat)
        foreach ($usulans as $u) {
            if ($u instanceof Usulan && $u->exists) {
                $u->loadMissing(['unit', 'tahun', 'rabItems.akun', 'ikus', 'logs.user', 'pembuat']);
            }
        }

        $usulanUtama = $usulans->first();
        $unit = $usulanUtama?->unit ?? $user?->unit;
        $tahunAktif = $tahun
            ?? $usulanUtama?->tahun
            ?? Tahun::aktif()
            ?? Tahun::latest('tahun')->first();
        $tahunAnggaran = $tahunAktif?->tahun ?? (int) date('Y');

        $pembuat = $usulanUtama?->pembuat ?? $user;

        // 2. Kumpulkan seluruh item rincian belanja (rabItems dengan volume, satuan, harga satuan, jumlah, kode akun, dan uraian)
        $semuaRabItems = $usulans->flatMap(function ($u) {
            return $u->rabItems ?? collect();
        });

        // 3. Pengelompokan rincian belanja per kelompok belanja (kode akun)
        $perAkun = $semuaRabItems->groupBy('kode_akun');

        // 4. Kalkulasi subtotal per kelompok belanja
        $subtotalPerAkun = $perAkun->map(function ($items) {
            return (float) $items->sum(function ($item) {
                if (isset($item->jumlah) && is_numeric($item->jumlah) && (float) $item->jumlah > 0) {
                    return (float) $item->jumlah;
                }
                $vol = is_numeric($item->volume ?? null) ? (float) $item->volume : 0;
                $hrg = is_numeric($item->harga_satuan ?? null) ? (float) $item->harga_satuan : 0;
                return $vol * $hrg;
            });
        });

        // 5. Kalkulasi total alokasi belanja untuk seluruh usulan
        $totalAlokasi = (float) $usulans->sum(function ($u) {
            $items = $u->rabItems ?? collect();
            if ($items->isNotEmpty()) {
                $sum = (float) $items->sum(function ($item) {
                    if (isset($item->jumlah) && is_numeric($item->jumlah) && (float) $item->jumlah > 0) {
                        return (float) $item->jumlah;
                    }
                    $vol = is_numeric($item->volume ?? null) ? (float) $item->volume : 0;
                    $hrg = is_numeric($item->harga_satuan ?? null) ? (float) $item->harga_satuan : 0;
                    return $vol * $hrg;
                });
                if ($sum > 0) {
                    return $sum;
                }
            }
            return (float) ($u->total_rab ?? 0);
        });

        // 6. Identitas kementerian dan satker Politeknik Negeri Bengkalis
        $satker = [
            'kementerian' => 'Kementerian Pendidikan Tinggi, Sains, dan Teknologi',
            'nama' => 'Politeknik Negeri Bengkalis',
            'satker' => 'Politeknik Negeri Bengkalis',
            'nama_satker' => 'Politeknik Negeri Bengkalis',
            'kode' => '023.17.677531',
            'alamat' => 'Jl. Bathin Alam, Sungai Alam, Bengkalis, Riau 28711',
            'telepon' => '(0766) 24566',
            'website' => 'www.polbeng.ac.id',
        ];

        // 7. Jejak log pengesahan terakhir
        $pengesahan = null;
        foreach ($usulans as $u) {
            $p = $this->resolvePengesahan($u);
            if ($p) {
                if (! $pengesahan || ($p->created_at && $pengesahan->created_at && $p->created_at->gt($pengesahan->created_at))) {
                    $pengesahan = $p;
                }
            }
        }
        if (! $pengesahan && $usulanUtama) {
            $pengesahan = $this->resolvePengesahan($usulanUtama);
        }

        $pejabatPengesah = $pengesahan?->user ?? User::where('role', User::ROLE_DIREKTUR)->first();
        $pejabatPengusul = $pembuat;

        return [
            'usulans' => $usulans,
            'usulan' => $usulanUtama,
            'unit' => $unit,
            'tahun' => $tahunAktif,
            'tahunAktif' => $tahunAktif,
            'tahunAnggaran' => $tahunAnggaran,
            'satker' => $satker,
            'kementerian' => $satker['kementerian'],
            'namaSatker' => $satker['nama'],
            'identitasSatker' => $satker['nama'],
            'pembuat' => $pejabatPengusul,
            'pejabatPengusul' => $pejabatPengusul,
            'pejabatPengesah' => $pejabatPengesah,
            'rabItems' => $semuaRabItems,
            'semuaRabItems' => $semuaRabItems,
            'perAkun' => $perAkun,
            'subtotalPerAkun' => $subtotalPerAkun,
            'subtotalKelompok' => $subtotalPerAkun,
            'totalAlokasi' => $totalAlokasi,
            'totalAlokasiBelanja' => $totalAlokasi,
            'totalRab' => $totalAlokasi,
            'grandTotal' => $totalAlokasi,
            'pengesahan' => $pengesahan,
            'logPengesahan' => $pengesahan,
            'ikus' => $usulans->flatMap(fn ($u) => $u->ikus ?? collect())->unique('id')->values(),
            'user' => $user ?? auth()->user(),
            'dicetak' => now(),
        ];
    }

    /**
     * Resolusi riwayat pengesahan usulan oleh pimpinan/Direktur.
     */
    protected function resolvePengesahan(?Usulan $usulan)
    {
        if (! $usulan) {
            return null;
        }

        $logs = $usulan->logs ?? collect();

        return $logs?->filter(function ($log) {
            $statusKe = $log?->status_ke instanceof StatusUsulan
                ? $log->status_ke->value
                : (string) ($log?->status_ke?->value ?? $log?->status_ke ?? '');

            return $log?->aksi === 'sahkan'
                || in_array(strtolower(trim($statusKe)), ['disahkan', 'disetujui', 'sah', 'approved'], true);
        })?->last();
    }

    /**
     * Mengekstrak daftar ID usulan dari berbagai format request input.
     */
    protected function resolveUsulanIds(Request $request): array
    {
        $raw = $request->input('ids')
            ?? $request->input('usulan_ids')
            ?? $request->input('usulan_id')
            ?? $request->input('usulan')
            ?? $request->input('selected')
            ?? $request->input('selected_usulan')
            ?? $request->input('pilihan')
            ?? $request->json('ids')
            ?? $request->json('usulan_ids');

        if (empty($raw)) {
            $raw = $request->all('ids')
                ?: ($request->all('usulan_ids')
                ?: ($request->all('selected') ?: []));
            if (isset($raw['ids'])) {
                $raw = $raw['ids'];
            } elseif (isset($raw['usulan_ids'])) {
                $raw = $raw['usulan_ids'];
            } elseif (isset($raw['selected'])) {
                $raw = $raw['selected'];
            }
        }

        if (is_string($raw)) {
            $trimmed = trim($raw);
            if (str_starts_with($trimmed, '[') && str_ends_with($trimmed, ']')) {
                $decoded = json_decode($trimmed, true);
                $raw = is_array($decoded) ? $decoded : explode(',', $trimmed);
            } else {
                $raw = explode(',', $trimmed);
            }
        }

        if (! is_array($raw)) {
            $raw = ($raw !== null && $raw !== '') ? [$raw] : [];
        }

        $ids = [];
        foreach ($raw as $item) {
            if (is_numeric($item) && (int) $item > 0) {
                $ids[] = (int) $item;
            } elseif ($item instanceof Usulan) {
                $ids[] = (int) $item->id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Memvalidasi bahwa usulan-usulan yang dipilih berstatus Disahkan dan milik unit kerja pengusul login.
     * Mengembalikan array [$user, $usulans]. Bila tidak sah, wajib mengembalikan abort 403.
     */
    protected function validasiUsulanTerpilih(Request $request): array
    {
        // Menegakkan skema HTTPS pada URL generator untuk seluruh proses cetak massal
        URL::forceScheme('https');

        // Validasi token CSRF pada request POST jika session ada dan aktif
        if ($request->isMethod('POST')) {
            $request->validate([
                '_token' => ['nullable', 'string'],
            ]);

            if ($request->hasSession() && $request->session()->isStarted()) {
                $sessionToken = $request->session()->token();
                $token = $request->input('_token') ?? $request->header('X-CSRF-TOKEN') ?? $request->header('X-XSRF-TOKEN');

                if ($sessionToken && $token && ! hash_equals($sessionToken, (string) $token)) {
                    abort(419, 'Sesi telah kedaluwarsa atau token CSRF tidak valid. Silakan muat ulang halaman.');
                }
            }
        }

        $user = $request->user() ?? auth()->user();

        // 1. Validasi otorisasi: hanya role Pengusul
        $isPengusul = $user && (
            (method_exists($user, 'isPengusul') && $user->isPengusul())
            || ($user->role === 'pengusul')
            || (method_exists($user, 'hasRole') && $user->hasRole('pengusul'))
        );

        if (! $isPengusul) {
            abort(403, 'Hanya role Pengusul yang memiliki hak akses untuk mencetak dokumen.');
        }

        if (! $user->unit_id) {
            abort(403, 'Pengusul tidak memiliki unit kerja yang valid.');
        }

        $ids = $this->resolveUsulanIds($request);
        if (empty($ids)) {
            abort(403, 'Tidak ada usulan yang dipilih untuk dicetak.');
        }

        $usulans = Usulan::with(['unit', 'tahun', 'rabItems.akun', 'ikus', 'logs.user', 'pembuat'])
            ->whereIn('id', $ids)
            ->get();

        // Jika ada ID yang diminta tidak ditemukan pada database
        if ($usulans->count() !== count($ids)) {
            abort(403, 'Terdapat usulan yang tidak valid atau tidak ditemukan.');
        }

        foreach ($usulans as $usulan) {
            // Validasi kepemilikan unit kerja pengusul (pencegahan IDOR)
            if ((int) $usulan->unit_id !== (int) $user->unit_id) {
                abort(403, 'Anda tidak memiliki hak akses untuk mencetak usulan milik unit kerja lain.');
            }

            // Validasi status usulan: wajib Disahkan
            $status = StatusUsulan::dariNilai($usulan->status);
            $rawStatus = $usulan->status instanceof StatusUsulan
                ? $usulan->status->value
                : (is_string($usulan->status) ? $usulan->status : '');
            $isDisetujui = ($status === StatusUsulan::Disahkan)
                || in_array(strtolower(trim($rawStatus)), ['disahkan', 'disetujui', 'sah', 'approved'], true);

            if (! $isDisetujui) {
                abort(403, 'Seluruh usulan yang dipilih harus berstatus Disahkan.');
            }
        }

        return [$user, $usulans];
    }

    /**
     * Menyiapkan response dokumen PDF aman dengan skema HTTPS, opsi stream/download, dan header keamanan.
     */
    protected function securePdfResponse(\Barryvdh\DomPDF\PDF $pdf, string $filename, bool $isDownload = false): Response
    {
        URL::forceScheme('https');

        $response = $isDownload ? $pdf->download($filename) : $pdf->stream($filename);
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        return $response;
    }
}
