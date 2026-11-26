<?php

namespace App\Http\Controllers;

use App\Enums\PrioritasUsulan;
use App\Enums\StatusUsulan;
use App\Models\Iku;
use App\Models\Tahun;
use App\Models\Unit;
use App\Models\User;
use App\Models\Usulan;
use App\Services\LaporanExport;
use App\Services\StatistikUsulan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanUsulanPaginator extends LengthAwarePaginator implements Responsable
{
    public array $extra = [];

    public function offsetExists($key): bool
    {
        return array_key_exists($key, $this->extra) || parent::offsetExists($key);
    }

    public function offsetGet($key): mixed
    {
        if (array_key_exists($key, $this->extra)) {
            return $this->extra[$key];
        }

        return parent::offsetGet($key);
    }

    public function __get(string $name): mixed
    {
        if (array_key_exists($name, $this->extra)) {
            return $this->extra[$name];
        }

        return null;
    }

    public function __isset(string $name): bool
    {
        return array_key_exists($name, $this->extra);
    }

    public function toResponse($request): Response
    {
        $user = $request->user();

        if ($request->wantsJson() || $request->ajax() || $request->query('output') === 'json') {
            return response()->json([
                'status' => 'success',
                'jenis' => $this->extra['jenis'] ?? 'usulan',
                'judul' => $this->extra['judul'] ?? 'Laporan Usulan',
                'metadata' => [
                    'tahun_anggaran' => $this->extra['tahunAnggaran'] ?? ($this->extra['tahun']?->tahun ?? 'Semua'),
                    'timestamp' => now()->toIso8601String(),
                    'waktu_pembuatan' => now()->translatedFormat('d F Y H:i:s'),
                    'waktu_unduh' => \App\Support\Format::tanggal(now(), true).' WIB',
                    'tanggal_dibuat' => now()->format('Y-m-d H:i:s'),
                    'dibuat_oleh' => $user?->name ?? 'Sistem',
                ],
                'filter' => $this->extra['filterLabel'] ?? [],
                'total' => $this->extra['total'] ?? 0,
                'data' => $this->items(),
            ]);
        }

        if (! view()->shared('errors')) {
            view()->share('errors', session('errors', new \Illuminate\Support\ViewErrorBag));
        }

        if (view()->exists('laporan.usulan')) {
            $view = 'laporan.usulan';
        } elseif ($user && ($user->hasRole('pengusul') || $user->role === 'pengusul') && view()->exists('laporan.index')) {
            $view = 'laporan.index';
        } else {
            $view = 'laporan.show';
        }

        $data = array_merge([
            'jenis' => $this->extra['jenis'] ?? 'usulan',
            'judul' => $this->extra['judul'] ?? 'Rekapitulasi Usulan Anggaran',
            'rows' => $this,
            'usulan' => $this,
            'usulans' => $this,
            'dicetak' => now(),
            'dicetakOleh' => $user?->name ?? 'Sistem',
            'timestamp' => now()->toIso8601String(),
            'waktuPembuatan' => now()->translatedFormat('d F Y H:i:s'),
            'waktuUnduh' => \App\Support\Format::tanggal(now(), true).' WIB',
            'tanggalDibuat' => now()->format('Y-m-d H:i:s'),
            'tersedia' => collect(LaporanController::JENIS)->filter(fn ($j) => $user && $user->hasRole(...$j[1]))->map(fn ($j) => $j[0]),
            'tahunOptions' => Tahun::orderByDesc('tahun')->pluck('tahun', 'id')->all(),
            'unitOptions' => Unit::orderBy('nama_unit')->pluck('nama_unit', 'id')->all(),
            'statusOptions' => StatusUsulan::options(),
            'prioritasOptions' => array_combine(array_keys(Usulan::PRIORITAS), array_keys(Usulan::PRIORITAS)),
            'opsiTahun' => Tahun::orderByDesc('tahun')->pluck('tahun', 'id')->all(),
            'opsiUnit' => Unit::orderBy('nama_unit')->pluck('nama_unit', 'id')->all(),
            'opsiStatus' => StatusUsulan::options(),
            'opsiPrioritas' => array_combine(array_keys(Usulan::PRIORITAS), array_keys(Usulan::PRIORITAS)),
            'errors' => session('errors') ?? view()->shared('errors') ?? new \Illuminate\Support\ViewErrorBag,
        ], $this->extra);

        return response()->view($view, $data);
    }
}

/**
 * Laporan usulan (US-33), per prioritas (US-34), keterkaitan IKU (US-35),
 * serta cetak/unduh PDF dan Excel (US-36). Layar, PDF, dan Excel memakai data yang sama.
 */
class LaporanController extends Controller
{
    public const JENIS = [
        'usulan' => ['Rekapitulasi Usulan Anggaran', ['perencanaan', 'direktur', 'pengusul']],
        'prioritas' => ['Usulan Berdasarkan Tingkat Prioritas', ['perencanaan', 'wadir', 'direktur']],
        'iku' => ['Keterkaitan Usulan dengan IKU', ['perencanaan', 'direktur']],
    ];

    public function __construct(private StatistikUsulan $stat) {}

    public function index(Request $request): View|Response|StreamedResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 401);

        if ($user->hasRole('pengusul') || $user->role === 'pengusul') {
            return redirect()->route('laporan.usulan', $request->query());
        }

        $bolehAkses = collect(self::JENIS)->contains(fn ($j) => $user->hasRole(...$j[1]));
        abort_unless($bolehAkses, 403);

        $jenis = $request->query('jenis');
        if ($jenis && isset(self::JENIS[$jenis])) {
            return $this->show($request, $jenis);
        }

        $pertama = collect(self::JENIS)->search(fn ($j) => $user->hasRole(...$j[1]));
        abort_unless($pertama, 403);

        if ($request->hasAny(['tahun', 'tahun_id', 'tahun_anggaran', 'unit', 'unit_id', 'unit_kerja', 'status', 'status_usulan', 'prioritas', 'tingkat_prioritas', 'format', 'output']) || $request->wantsJson() || $request->ajax()) {
            return $this->show($request, $pertama);
        }

        return redirect()->route('laporan.show', array_merge(['jenis' => $pertama], $request->query()));
    }

    public function show(Request $request, string $jenis): View|Response|StreamedResponse|RedirectResponse
    {
        abort_unless(isset(self::JENIS[$jenis]), 404);
        abort_unless(
            $request->user() && (
                $request->user()->hasRole(...self::JENIS[$jenis][1]) ||
                in_array($request->user()->role, self::JENIS[$jenis][1], true)
            ),
            403
        );

        $format = $request->query('format') ?? $request->input('format');
        if (! $request->attributes->get('_laporan_fetching_data') && $format && in_array(strtolower($format), ['pdf', 'xlsx', 'excel', 'csv', 'cetak'], true)) {
            return $this->ekspor($request, $jenis, $format);
        }

        $data = $this->ambilDataLaporan($request, $jenis);

        if ($request->wantsJson() || $request->ajax() || $request->query('output') === 'json') {
            return response()->json([
                'status' => 'success',
                'jenis' => $jenis,
                'judul' => $data['judul'],
                'metadata' => [
                    'tahun_anggaran' => $data['tahunAnggaran'],
                    'timestamp' => $data['timestamp'],
                    'waktu_pembuatan' => $data['waktuPembuatan'],
                    'waktu_unduh' => $data['waktuUnduh'],
                    'tanggal_dibuat' => $data['tanggalDibuat'],
                    'dibuat_oleh' => $data['dicetakOleh'],
                ],
                'filter' => $data['filterLabel'],
                'total' => $data['total'],
                'data' => $data['rows'],
            ]);
        }

        return view('laporan.show', $data + [
            'tersedia' => collect(self::JENIS)->filter(fn ($j) => $request->user()->hasRole(...$j[1]))->map(fn ($j) => $j[0]),
            'tahunOptions' => $data['tahunOptions'] ?? Tahun::orderByDesc('tahun')->pluck('tahun', 'id')->all(),
            'unitOptions' => $data['unitOptions'] ?? Unit::orderBy('nama_unit')->pluck('nama_unit', 'id')->all(),
            'statusOptions' => $data['statusOptions'] ?? StatusUsulan::options(),
            'prioritasOptions' => $data['prioritasOptions'] ?? array_combine(array_keys(Usulan::PRIORITAS), array_keys(Usulan::PRIORITAS)),
            'opsiTahun' => $data['opsiTahun'] ?? ($data['tahunOptions'] ?? Tahun::orderByDesc('tahun')->pluck('tahun', 'id')->all()),
            'opsiUnit' => $data['opsiUnit'] ?? ($data['unitOptions'] ?? Unit::orderBy('nama_unit')->pluck('nama_unit', 'id')->all()),
            'opsiStatus' => $data['opsiStatus'] ?? ($data['statusOptions'] ?? StatusUsulan::options()),
            'opsiPrioritas' => $data['opsiPrioritas'] ?? ($data['prioritasOptions'] ?? array_combine(array_keys(Usulan::PRIORITAS), array_keys(Usulan::PRIORITAS))),
        ]);
    }

    /**
     * Endpoint ekspor unduhan dokumen resmi (PDF, Excel/XLSX, dan CSV stream)
     * yang menyertakan metadata resmi (tahun anggaran dan timestamp pembuatan)
     * serta menggunakan dataset yang sama dengan data pratinjau.
     */
    public function ekspor(Request $request, string $jenis, ?string $format = null): Response|StreamedResponse|RedirectResponse
    {
        abort_unless(isset(self::JENIS[$jenis]), 404);
        abort_unless(
            $request->user() && (
                $request->user()->hasRole(...self::JENIS[$jenis][1]) ||
                in_array($request->user()->role, self::JENIS[$jenis][1], true)
            ),
            403
        );

        $format = strtolower($format ?: (string) ($request->query('format') ?? $request->input('format', 'pdf')));
        if (! $request->filled('format')) {
            $request->merge(['format' => $format]);
        }

        try {
            $data = $this->ambilDataLaporan($request, $jenis);

            if ($this->dataUsulanKosong($jenis, $data)) {
                $fallback = ($request->user() && ($request->user()->hasRole('pengusul') || $request->user()->role === 'pengusul'))
                    ? route('laporan.usulan')
                    : route('laporan.show', $jenis);

                return redirect()->back(fallback: $fallback)
                    ->with('warning', 'Tidak ada data usulan yang memenuhi kriteria untuk dicetak atau diekspor.')
                    ->with('error', 'Tidak ada data usulan yang memenuhi kriteria untuk dicetak atau diekspor.')
                    ->with('alert', 'Tidak ada data usulan yang memenuhi kriteria untuk dicetak atau diekspor.');
            }

            $data = $this->siapkanDataUntukEkspor($data);

            return match ($format) {
                'pdf' => Pdf::loadView('laporan.pdf', $data)
                    ->setPaper('a4', $jenis === 'usulan' ? 'landscape' : 'portrait')
                    ->setOptions(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => true])
                    ->download($this->namaFile($data, 'pdf')),
                'xlsx', 'excel' => app(LaporanExport::class)->xlsx($data, $this->namaFile($data, 'xlsx')),
                'csv' => $this->streamCsv($data, $this->namaFile($data, 'csv')),
                'cetak' => response()->view('laporan.cetak', $data),
                default => Pdf::loadView('laporan.pdf', $data)
                    ->setPaper('a4', $jenis === 'usulan' ? 'landscape' : 'portrait')
                    ->setOptions(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => true])
                    ->download($this->namaFile($data, 'pdf')),
            };
        } catch (\Throwable $e) {
            report($e);
            $fallback = ($request->user() && ($request->user()->hasRole('pengusul') || $request->user()->role === 'pengusul'))
                ? route('laporan.usulan')
                : route('laporan.show', $jenis);

            return redirect()->back(fallback: $fallback)
                ->with('warning', 'Terjadi kendala saat memproses dokumen laporan: '.$e->getMessage())
                ->with('error', 'Terjadi kendala saat memproses dokumen laporan: '.$e->getMessage())
                ->with('alert', 'Terjadi kendala saat memproses dokumen laporan: '.$e->getMessage());
        }
    }

    public function export(Request $request, string $jenis, ?string $format = null): Response|StreamedResponse|RedirectResponse
    {
        return $this->ekspor($request, $jenis, $format);
    }

    public function eksporPdf(Request $request, string $jenis): Response|RedirectResponse
    {
        return $this->ekspor($request, $jenis, 'pdf');
    }

    public function eksporExcel(Request $request, string $jenis): Response|StreamedResponse|RedirectResponse
    {
        return $this->ekspor($request, $jenis, 'xlsx');
    }

    public function eksporCsv(Request $request, string $jenis): StreamedResponse|RedirectResponse
    {
        return $this->ekspor($request, $jenis, 'csv');
    }

    /**
     * Ekspor CSV stream dengan metadata resmi dan dataset terfilter.
     */
    public function streamCsv(array $data, string $namaFile): StreamedResponse
    {
        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');
            fputs($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [$data['judul']]);
            foreach ($data['filterLabel'] as $k => $v) {
                fputcsv($handle, [$k, (string) $v]);
            }
            fputcsv($handle, ['Tahun Anggaran', (string) ($data['tahunAnggaran'] ?? ($data['tahun']?->tahun ?? 'Semua'))]);
            fputcsv($handle, ['Waktu Pembuatan', ($data['timestamp'] ?? now()->toIso8601String()).' ('.\App\Support\Format::tanggal($data['dicetak'], true).' WIB)']);
            fputcsv($handle, ['Dibuat Oleh', (string) $data['dicetakOleh']]);
            fputcsv($handle, []);

            match ($data['jenis']) {
                'usulan' => $this->csvUsulan($handle, $data),
                'prioritas' => $this->csvPrioritas($handle, $data),
                'iku' => $this->csvIku($handle, $data),
                default => null,
            };

            fclose($handle);
        }, $namaFile, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$namaFile}\"",
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    private function csvUsulan($handle, array $data): void
    {
        fputcsv($handle, ['No', 'Nomor Usulan', 'Unit Kerja', 'Kegiatan', 'IKU', 'Prioritas', 'Status', 'Nilai (Rp)']);
        $i = 1;
        foreach ($data['rows'] as $u) {
            $prioritas = $u->prioritas instanceof PrioritasUsulan ? $u->prioritas->nama() : ($u->prioritas ?? '-');
            $status = $u->status instanceof StatusUsulan ? $u->status->label() : StatusUsulan::labelDari($u->status);
            fputcsv($handle, [
                $i++,
                $u->nomor,
                $u->unit?->nama_unit ?? '-',
                $u->judul_kegiatan,
                $u->ikus->pluck('kode_iku')->implode(', ') ?: '-',
                $prioritas,
                $status,
                (float) $u->total_rab,
            ]);
        }
        fputcsv($handle, ['', '', '', '', '', '', 'Total', (float) $data['total']]);
    }

    private function csvPrioritas($handle, array $data): void
    {
        fputcsv($handle, ['Prioritas', 'No', 'Nomor Usulan', 'Unit Kerja', 'Kegiatan', 'IKU', 'Nilai (Rp)']);
        foreach ($data['kelompok'] as $p => $rows) {
            $i = 1;
            foreach ($rows as $u) {
                fputcsv($handle, [
                    $p,
                    $i++,
                    $u->nomor,
                    $u->unit?->nama_unit ?? '-',
                    $u->judul_kegiatan,
                    $u->ikus->pluck('kode_iku')->implode(', ') ?: '-',
                    (float) $u->total_rab,
                ]);
            }
            fputcsv($handle, ["Subtotal {$p}", '', $rows->count().' usulan', '', '', '', (float) $rows->sum('total_rab')]);
        }
        fputcsv($handle, ['Total', '', '', '', '', '', (float) $data['total']]);
    }

    private function csvIku($handle, array $data): void
    {
        fputcsv($handle, ['Kode IKU', 'Indikator', 'Sifat', 'Nomor Usulan', 'Unit Kerja', 'Kegiatan', 'Nilai (Rp)']);
        foreach ($data['perIku'] as $r) {
            if ($r['usulans']->isEmpty()) {
                fputcsv($handle, [$r['iku']->kode_iku, $r['iku']->nama_iku, $r['iku']->sifat, 'Belum ada usulan', '', '', 0.0]);
            } else {
                foreach ($r['usulans'] as $u) {
                    fputcsv($handle, [
                        $r['iku']->kode_iku,
                        $r['iku']->nama_iku,
                        $r['iku']->sifat,
                        $u->nomor,
                        $u->unit?->nama_unit ?? '-',
                        $u->judul_kegiatan,
                        (float) $u->total_rab,
                    ]);
                }
            }
            fputcsv($handle, ["Subtotal {$r['iku']->kode_iku}", '', '', $r['jumlah'].' usulan', '', '', (float) $r['nilai']]);
        }
        fputcsv($handle, ['Total', '', '', '', '', '', (float) $data['total']]);
    }

    private function ambilDataLaporan(Request $request, string $jenis): array
    {
        $request->attributes->set('_laporan_fetching_data', true);
        try {
            $hasil = $this->{$jenis}($request);
        } finally {
            $request->attributes->remove('_laporan_fetching_data');
        }

        $tahunObj = $hasil instanceof LengthAwarePaginator ? ($hasil->extra['tahun'] ?? null) : ($hasil['tahun'] ?? null);
        $paramTahun = $request->input('tahun') ?? $request->input('tahun_id') ?? $request->input('tahun_anggaran');
        $tahunAnggaran = $tahunObj?->tahun ?? (! empty($paramTahun) ? $paramTahun : 'Semua');

        $now = now();
        $waktuUnduhFormatted = \App\Support\Format::tanggal($now, true).' WIB';

        $dataTambahan = [
            'jenis' => $jenis,
            'judul' => ($request->user() && ($request->user()->hasRole('pengusul') || $request->user()->role === 'pengusul')) ? 'Laporan Usulan Final' : self::JENIS[$jenis][0],
            'dicetak' => $now,
            'dicetakOleh' => $request->user()?->name ?? 'Sistem',
            'tahun' => $tahunObj,
            'tahunAnggaran' => $tahunAnggaran,
            'timestamp' => $now->toIso8601String(),
            'waktuPembuatan' => $now->translatedFormat('d F Y H:i:s'),
            'waktuUnduh' => $waktuUnduhFormatted,
            'tanggalDibuat' => $now->format('Y-m-d H:i:s'),
        ];

        if ($hasil instanceof LengthAwarePaginator) {
            $extra = property_exists($hasil, 'extra') ? $hasil->extra : [];
            $data = array_merge([
                'rows' => $hasil,
                'usulan' => $hasil,
                'usulans' => $hasil,
            ], $extra, $dataTambahan);
        } else {
            $data = $hasil + $dataTambahan;
        }

        if (! isset($data['filterLabel']['Tahun anggaran'])) {
            $data['filterLabel']['Tahun anggaran'] = $tahunAnggaran;
        }

        return $data;
    }

    /**
     * Memeriksa apakah data usulan pada laporan kosong.
     */
    private function dataUsulanKosong(string $jenis, array $data): bool
    {
        if ($jenis === 'usulan') {
            $rows = $data['rows'] ?? null;
            if ($rows === null) {
                return true;
            }
            if (method_exists($rows, 'total')) {
                return $rows->total() === 0;
            }
            if (method_exists($rows, 'isEmpty')) {
                return $rows->isEmpty();
            }
            if (is_countable($rows)) {
                return count($rows) === 0;
            }

            return empty($rows);
        }

        if ($jenis === 'prioritas') {
            $rows = $data['rows'] ?? null;
            if ($rows === null) {
                return true;
            }
            if (method_exists($rows, 'isEmpty')) {
                return $rows->isEmpty();
            }
            if (is_countable($rows)) {
                return count($rows) === 0;
            }

            return empty($rows);
        }

        if ($jenis === 'iku') {
            $perIku = $data['perIku'] ?? null;
            if ($perIku === null) {
                return true;
            }
            if (method_exists($perIku, 'isEmpty') && $perIku->isEmpty()) {
                return true;
            }
            if (method_exists($perIku, 'sum')) {
                return (int) $perIku->sum('jumlah') === 0;
            }

            return false;
        }

        $rows = $data['rows'] ?? null;

        return empty($rows);
    }

    /**
     * Menyiapkan objek data usulan agar null-safe untuk DomPDF dan Excel.
     */
    private function siapkanDataUntukEkspor(array $data): array
    {
        $pastikanUsulanValid = function (mixed $u) {
            if ($u instanceof Usulan) {
                if (! $u->relationLoaded('unit') || $u->unit === null) {
                    $u->setRelation('unit', $u->unit ?? new Unit(['nama_unit' => '-']));
                }
                if (! ($u->status instanceof StatusUsulan)) {
                    $rawStatus = $u->getRawOriginal('status');
                    $u->status = StatusUsulan::dariNilai($rawStatus) ?? StatusUsulan::tryFrom((string) $rawStatus) ?? StatusUsulan::Draft;
                }
            }
        };

        if (isset($data['rows']) && (is_iterable($data['rows']))) {
            foreach ($data['rows'] as $u) {
                $pastikanUsulanValid($u);
            }
        }

        if (isset($data['kelompok']) && is_iterable($data['kelompok'])) {
            foreach ($data['kelompok'] as $rows) {
                if (is_iterable($rows)) {
                    foreach ($rows as $u) {
                        $pastikanUsulanValid($u);
                    }
                }
            }
        }

        if (isset($data['perIku']) && is_iterable($data['perIku'])) {
            foreach ($data['perIku'] as $r) {
                if (isset($r['usulans']) && is_iterable($r['usulans'])) {
                    foreach ($r['usulans'] as $u) {
                        $pastikanUsulanValid($u);
                    }
                }
            }
        }

        return $data;
    }

    // ---------- Penyusun data ----------

    /** Filter umum + label filter untuk kop laporan. */
    private function filter(Request $request, array $izinkan): array
    {
        $tahun = null;
        $paramTahun = $request->input('tahun') ?? $request->input('tahun_id') ?? $request->input('tahun_anggaran');
        if ($request->hasAny(['tahun', 'tahun_id', 'tahun_anggaran'])) {
            if (! empty($paramTahun)) {
                $tahun = is_numeric($paramTahun)
                    ? (Tahun::find($paramTahun) ?? Tahun::where('tahun', (int) $paramTahun)->first())
                    : Tahun::where('tahun', $paramTahun)->first();
            }
        } else {
            $tahun = Tahun::aktif();
        }

        $q = $this->stat->lingkup($request->user(), $tahun?->id)->with(['unit', 'ikus']);
        $label = ['Tahun anggaran' => $tahun?->tahun ?? ($paramTahun ?: 'Semua')];

        $unitParam = $request->input('unit') ?? $request->input('unit_id') ?? $request->input('unit_kerja');
        if (in_array('unit', $izinkan) && ! empty($unitParam)) {
            $unit = is_numeric($unitParam) ? Unit::find($unitParam) : null;
            if (! $unit) {
                $unit = Unit::where('unit_id', $unitParam)->orWhere('nama_unit', $unitParam)->first();
            }
            if ($unit) {
                $q->where('usulans.unit_id', $unit->id);
                $label['Unit kerja'] = $unit->nama_unit;
            } else {
                $q->whereRaw('1 = 0');
                $label['Unit kerja'] = (string) $unitParam;
            }
        }

        $statusParam = $request->input('status') ?? $request->input('status_usulan');
        if (in_array('status', $izinkan) && ! empty($statusParam)) {
            $status = StatusUsulan::dariNilai($statusParam) ?? StatusUsulan::tryFrom((string) $statusParam);
            if ($status) {
                $q->where('usulans.status', $status->value);
                $label['Status'] = $status->label();
            } else {
                $q->whereRaw('1 = 0');
                $label['Status'] = (string) $statusParam;
            }
        }

        $s = trim((string) ($request->input('q') ?? $request->input('search') ?? $request->input('kata_kunci') ?? $request->input('keyword') ?? ''));
        if ($s !== '') {
            $q->where(function ($w) use ($s) {
                $w->where('usulans.judul_kegiatan', 'like', "%{$s}%")
                    ->orWhere('usulans.nomor', 'like', "%{$s}%");
            });
            $label['Kata kunci'] = $s;
        }

        $prioritasParam = $request->input('prioritas') ?? $request->input('tingkat_prioritas');
        if (in_array('prioritas', $izinkan) && ! empty($prioritasParam)) {
            $pVal = (string) $prioritasParam;
            $pEnum = PrioritasUsulan::dariNilai($pVal);
            $pNama = $pEnum ? $pEnum->nama() : (array_key_exists($pVal, Usulan::PRIORITAS) ? $pVal : null);

            $q->where(function ($sub) use ($pVal, $pNama, $pEnum) {
                if ($pNama) {
                    $sub->where('usulans.prioritas', $pNama)
                        ->orWhere('usulans.prioritas', strtolower($pNama));
                }
                $sub->orWhere('usulans.prioritas', $pVal);
                if ($pEnum) {
                    $sub->orWhere('usulans.prioritas', $pEnum->value);
                }
            });
            $label['Prioritas'] = $pNama ?? $pVal;
        }

        return [$q, $tahun, $label];
    }

    /** US-33 & Laporan Usulan Final Pengusul */
    public function usulan(Request $request): LengthAwarePaginator|Response|StreamedResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 401);

        $isPengusul = $user->hasRole('pengusul') || $user->role === 'pengusul';
        $isPerencanaanOrDirektur = $user->hasRole('perencanaan', 'direktur') || in_array($user->role, ['perencanaan', 'direktur'], true);

        abort_unless($isPengusul || $isPerencanaanOrDirektur, 403);

        $format = $request->query('format') ?? $request->input('format');
        if (! $request->attributes->get('_laporan_fetching_data') && $format && in_array(strtolower($format), ['pdf', 'xlsx', 'excel', 'csv', 'cetak'], true)) {
            return $this->ekspor($request, 'usulan', $format);
        }

        if ($isPengusul) {
            $unitId = $user->unit_id;
            abort_unless($unitId, 403, 'Pengguna belum terhubung dengan unit kerja.');

            // Membatasi akses agar pengusul tidak dapat mengambil data unit kerja lain
            $paramUnit = $request->input('unit') ?? $request->input('unit_id') ?? $request->input('unit_kerja');
            if (! empty($paramUnit)) {
                $unitDiminta = is_numeric($paramUnit)
                    ? Unit::find($paramUnit)
                    : Unit::where('unit_id', $paramUnit)->orWhere('nama_unit', $paramUnit)->first();

                if ($unitDiminta && (int) $unitDiminta->id !== (int) $unitId) {
                    abort(403, 'Anda tidak memiliki akses ke data unit kerja lain.');
                }
            }

            // Usulan berstatus Disahkan milik unit_id pengusul yang sedang login
            $q = Usulan::query()
                ->where('usulans.unit_id', $unitId)
                ->where(function ($sq) {
                    $sq->where('usulans.status', StatusUsulan::Disahkan->value)
                        ->orWhere('usulans.status', 'Disahkan')
                        ->orWhere('usulans.status', 'disahkan');
                })
                ->with(['unit', 'tahun', 'ikus', 'rabItems']);

            // Jika status lain diminta selain disahkan, pastikan tidak ada data yang kembali
            $paramStatus = $request->input('status') ?? $request->input('status_usulan');
            if (! empty($paramStatus)) {
                $stObj = StatusUsulan::dariNilai($paramStatus);
                if ($stObj !== StatusUsulan::Disahkan) {
                    $q->whereRaw('1 = 0');
                }
            }

            // Dukungan query pencarian kata kunci
            $s = trim((string) ($request->input('q') ?? $request->input('search') ?? $request->input('kata_kunci') ?? $request->input('keyword') ?? ''));
            if ($s !== '') {
                $q->where(function ($w) use ($s) {
                    $w->where('usulans.judul_kegiatan', 'like', "%{$s}%")
                        ->orWhere('usulans.nomor', 'like', "%{$s}%");
                });
            }

            // Dukungan filter tahun anggaran
            $paramTahun = $request->input('tahun') ?? $request->input('tahun_id') ?? $request->input('tahun_anggaran');
            $tahun = null;
            if ($request->hasAny(['tahun', 'tahun_id', 'tahun_anggaran'])) {
                if (! empty($paramTahun)) {
                    $tahun = is_numeric($paramTahun)
                        ? (Tahun::find($paramTahun) ?? Tahun::where('tahun', (int) $paramTahun)->first())
                        : Tahun::where('tahun', $paramTahun)->first();
                }
            } else {
                $tahun = Tahun::aktif();
            }

            if ($tahun) {
                $q->where('usulans.tahun_id', $tahun->id);
            }

            $total = (float) (clone $q)->sum('usulans.total_rab');
            $isExport = $request->filled('format') || $request->attributes->get('_laporan_fetching_data') || $request->routeIs('*.ekspor*', '*.export*', '*.pdf', '*.excel', '*.csv');
            $perPage = $isExport ? 10000 : $request->integer('per_page', 15);
            $page = $isExport ? 1 : null;
            $paginated = $q->orderBy('usulans.nomor')->paginate($perPage, ['*'], 'page', $page)->withQueryString();

            $unitModel = $user->unit ?? Unit::find($unitId);
            $label = [
                'Tahun anggaran' => $tahun?->tahun ?? ($paramTahun ?: 'Semua'),
                'Unit kerja' => $unitModel?->nama_unit ?? '-',
                'Status' => StatusUsulan::Disahkan->label(),
            ];
            if ($s !== '') {
                $label['Kata kunci'] = $s;
            }

            $tahunOptions = Tahun::orderByDesc('tahun')->pluck('tahun', 'id')->all();
            $unitOptions = $unitModel ? [$unitModel->id => $unitModel->nama_unit] : [];
            $statusOptions = [StatusUsulan::Disahkan->value => StatusUsulan::Disahkan->label()];
            $prioritasOptions = array_combine(array_keys(Usulan::PRIORITAS), array_keys(Usulan::PRIORITAS));

            $res = new LaporanUsulanPaginator(
                $paginated->items(),
                $paginated->total(),
                $paginated->perPage(),
                $paginated->currentPage(),
                [
                    'path' => LengthAwarePaginator::resolveCurrentPath(),
                    'pageName' => $paginated->getPageName(),
                ]
            );
            $res->appends($request->query());

            $res->extra = [
                'jenis' => 'usulan',
                'judul' => 'Laporan Usulan Final',
                'tahun' => $tahun,
                'tahunAnggaran' => $tahun?->tahun ?? ($paramTahun ?: 'Semua'),
                'filterLabel' => $label,
                'rows' => $res,
                'usulan' => $res,
                'usulans' => $res,
                'total' => $total,
                'filters' => ['tahun', 'q'],
                'tahunOptions' => $tahunOptions,
                'unitOptions' => $unitOptions,
                'statusOptions' => $statusOptions,
                'prioritasOptions' => $prioritasOptions,
                'opsiTahun' => $tahunOptions,
                'opsiUnit' => $unitOptions,
                'opsiStatus' => $statusOptions,
                'opsiPrioritas' => $prioritasOptions,
                'q' => $s,
                'keyword' => $s,
                'unit' => $unitModel,
            ];

            return $res;
        }

        [$q, $tahun, $label] = $this->filter($request, ['unit', 'status', 'prioritas']);
        $q->with(['unit', 'ikus']);

        $total = (float) (clone $q)->sum('usulans.total_rab');
        $isExport = $request->filled('format') || $request->attributes->get('_laporan_fetching_data') || $request->routeIs('*.ekspor*', '*.export*', '*.pdf', '*.excel', '*.csv');
        $perPage = $isExport ? 10000 : $request->integer('per_page', 15);
        $page = $isExport ? 1 : null;
        $paginated = $q->orderBy('usulans.unit_id')->orderBy('usulans.nomor')->paginate($perPage, ['*'], 'page', $page)->withQueryString();

        $tahunOptions = Tahun::orderByDesc('tahun')->pluck('tahun', 'id')->all();
        $unitOptions = Unit::orderBy('nama_unit')->pluck('nama_unit', 'id')->all();
        $statusOptions = StatusUsulan::options();
        $prioritasOptions = array_combine(array_keys(Usulan::PRIORITAS), array_keys(Usulan::PRIORITAS));

        $res = new LaporanUsulanPaginator(
            $paginated->items(),
            $paginated->total(),
            $paginated->perPage(),
            $paginated->currentPage(),
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'pageName' => $paginated->getPageName(),
            ]
        );
        $res->appends($request->query());

        $res->extra = [
            'tahun' => $tahun,
            'filterLabel' => $label,
            'rows' => $res,
            'usulan' => $res,
            'usulans' => $res,
            'total' => $total,
            'filters' => ['tahun', 'unit', 'status', 'prioritas'],
            'tahunOptions' => $tahunOptions,
            'unitOptions' => $unitOptions,
            'statusOptions' => $statusOptions,
            'prioritasOptions' => $prioritasOptions,
            'opsiTahun' => $tahunOptions,
            'opsiUnit' => $unitOptions,
            'opsiStatus' => $statusOptions,
            'opsiPrioritas' => $prioritasOptions,
        ];

        return $res;
    }

    public function usulanFinal(Request $request): mixed
    {
        return $this->usulan($request);
    }

    /** US-34: dikelompokkan per prioritas (Tinggi → Rendah) dengan subtotal. */
    public function prioritas(Request $request): array
    {
        abort_unless(
            $request->user() && (
                $request->user()->hasRole('perencanaan', 'wadir', 'direktur') ||
                in_array($request->user()->role, ['perencanaan', 'wadir', 'direktur'], true)
            ),
            403
        );

        [$q, $tahun, $label] = $this->filter($request, ['unit']);
        $q->with(['unit', 'ikus']);

        $rows = $q->whereNotNull('usulans.prioritas')
            ->where('usulans.prioritas', '!=', '')
            ->get();

        $resolveNamaPrioritas = function ($prioritas): ?string {
            if ($prioritas instanceof PrioritasUsulan) {
                return $prioritas->nama();
            }
            if (is_string($prioritas)) {
                return PrioritasUsulan::namaDari($prioritas) ?? (array_key_exists(ucfirst(strtolower($prioritas)), Usulan::PRIORITAS) ? ucfirst(strtolower($prioritas)) : null);
            }

            return null;
        };

        $urutan = array_keys(Usulan::PRIORITAS);
        $kelompok = collect($urutan)->mapWithKeys(function ($p) use ($rows, $resolveNamaPrioritas) {
            $daftar = $rows->filter(function ($u) use ($p, $resolveNamaPrioritas) {
                return $resolveNamaPrioritas($u->prioritas) === $p;
            })->sortByDesc('total_rab')->values();

            return [$p => $daftar];
        });

        $subtotals = [];
        foreach ($kelompok as $p => $daftar) {
            $subtotals[$p] = (float) $daftar->sum('total_rab');
        }

        $semuaBerprioritas = $kelompok->flatten(1)->values();
        $total = (float) array_sum($subtotals);

        $tahunOptions = Tahun::orderByDesc('tahun')->pluck('tahun', 'id')->all();
        $unitOptions = Unit::orderBy('nama_unit')->pluck('nama_unit', 'id')->all();

        return [
            'tahun' => $tahun,
            'filterLabel' => $label,
            'kelompok' => $kelompok,
            'subtotal' => $subtotals,
            'subtotals' => $subtotals,
            'rows' => $semuaBerprioritas,
            'total' => $total,
            'filters' => ['tahun', 'unit'],
            'tahunOptions' => $tahunOptions,
            'opsiTahun' => $tahunOptions,
            'unitOptions' => $unitOptions,
            'opsiUnit' => $unitOptions,
        ];
    }

    /** US-35: tiap IKU tahun itu beserta usulan terkait; IKU tanpa usulan ikut tampil. */
    public function iku(Request $request): array
    {
        abort_unless(
            $request->user() && (
                $request->user()->hasRole('perencanaan', 'direktur') ||
                in_array($request->user()->role, ['perencanaan', 'direktur'], true)
            ),
            403
        );

        if (! method_exists(Iku::class, 'usulans')) {
            Iku::resolveRelationUsing('usulans', function (Iku $iku) {
                return $iku->belongsToMany(Usulan::class, 'iku_usulan', 'iku_id', 'usulan_id');
            });
        }

        $paramTahun = $request->input('tahun') ?? $request->input('tahun_id') ?? $request->input('tahun_anggaran');
        $tahunModel = null;
        if ($request->hasAny(['tahun', 'tahun_id', 'tahun_anggaran']) && ! empty($paramTahun)) {
            if (is_numeric($paramTahun)) {
                $tahunModel = Tahun::find($paramTahun) ?? Tahun::where('tahun', (int) $paramTahun)->first();
            } else {
                $tahunModel = Tahun::where('tahun', $paramTahun)->first();
            }
            if ($tahunModel) {
                $tahunAngka = (int) $tahunModel->tahun;
            } elseif (is_numeric($paramTahun)) {
                $tahunAngka = (int) $paramTahun;
            } else {
                $tahunAngka = null;
            }
        } elseif (! $request->hasAny(['tahun', 'tahun_id', 'tahun_anggaran'])) {
            $tahunModel = Tahun::aktif() ?? Tahun::orderByDesc('tahun')->first();
            $tahunAngka = $tahunModel ? (int) $tahunModel->tahun : (int) date('Y');
        } else {
            $tahunAngka = null;
        }

        $label = [
            'Tahun anggaran' => $tahunModel ? $tahunModel->tahun : ($tahunAngka ?? ($paramTahun ?: 'Semua')),
        ];

        $unitParam = $request->input('unit') ?? $request->input('unit_id') ?? $request->input('unit_kerja');
        $unitId = null;
        if (! empty($unitParam)) {
            $unit = is_numeric($unitParam) ? Unit::find($unitParam) : null;
            if (! $unit) {
                $unit = Unit::where('unit_id', $unitParam)->orWhere('nama_unit', $unitParam)->first();
            }
            if ($unit) {
                $unitId = $unit->id;
                $label['Unit kerja'] = $unit->nama_unit;
            }
        }

        $statusParam = $request->input('status') ?? $request->input('status_usulan');
        $statusModel = null;
        if (! empty($statusParam)) {
            $statusModel = StatusUsulan::dariNilai($statusParam) ?? StatusUsulan::tryFrom((string) $statusParam);
            if ($statusModel) {
                $label['Status'] = $statusModel->label();
            }
        }

        $daftarIku = Iku::query()
            ->when($tahunAngka, fn ($q) => $q->where('tahun', $tahunAngka))
            ->with([
                'usulans' => function ($qu) use ($request, $tahunModel, $unitId, $statusModel) {
                    if ($tahunModel) {
                        $qu->where('usulans.tahun_id', $tahunModel->id);
                    }
                    if ($unitId) {
                        $qu->where('usulans.unit_id', $unitId);
                    }
                    if ($statusModel) {
                        $qu->where('usulans.status', $statusModel->value);
                    }
                    if ($request->user()) {
                        match ($request->user()->role) {
                            User::ROLE_PENGUSUL => $qu->where('usulans.unit_id', $request->user()->unit_id),
                            User::ROLE_WADIR => $this->stat->pernahSampai($qu, StatusUsulan::DiWadir),
                            User::ROLE_SPI => $this->stat->pernahSampai($qu, StatusUsulan::DiSpi),
                            default => $qu->whereNotNull('usulans.submitted_at'),
                        };
                    } else {
                        $qu->whereNotNull('usulans.submitted_at');
                    }
                    $qu->with(['unit', 'rabItems'])->orderByDesc('usulans.total_rab');
                },
                'usulans.unit',
                'usulans.rabItems',
            ])
            ->orderBy('kode_iku')
            ->get();

        $perIku = $daftarIku->map(function (Iku $iku) {
            $usulans = $iku->usulans->sortByDesc('total_rab')->values();

            return [
                'iku' => $iku,
                'usulans' => $usulans,
                'jumlah' => $usulans->count(),
                'nilai' => (float) $usulans->sum('total_rab'),
            ];
        });

        $tanpaUsulan = $perIku->where('jumlah', 0)->count();
        $total = (float) $perIku->flatMap(fn ($r) => $r['usulans'])->unique('id')->sum('total_rab');

        $tahunOptions = Tahun::orderByDesc('tahun')->pluck('tahun', 'id')->all();
        $unitOptions = Unit::orderBy('nama_unit')->pluck('nama_unit', 'id')->all();

        return [
            'tahun' => $tahunModel,
            'filterLabel' => $label,
            'perIku' => $perIku,
            'tanpaUsulan' => $tanpaUsulan,
            'total' => $total,
            'filters' => ['tahun', 'unit'],
            'tahunOptions' => $tahunOptions,
            'opsiTahun' => $tahunOptions,
            'unitOptions' => $unitOptions,
            'opsiUnit' => $unitOptions,
            'rows' => $perIku,
        ];
    }

    private function namaFile(array $data, string $ext): string
    {
        $tahun = $data['tahunAnggaran'] ?? ($data['tahun']?->tahun ?? 'semua');

        return Str::slug('laporan '.$data['jenis'].' '.$tahun.' '.now()->format('Ymd-His')).'.'.$ext;
    }
}

