<?php

namespace App\Http\Controllers;

use App\Enums\StatusUsulan;
use App\Http\Requests\UsulanInfoRequest;
use App\Http\Requests\UsulanKakRequest;
use App\Models\Iku;
use App\Models\PaguUnit;
use App\Models\Tahun;
use App\Models\Usulan;
use App\Models\UsulanDokumen;
use App\Services\UsulanWorkflow;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Pengajuan usulan oleh Pengusul (US-07 s.d. US-14).
 */
class UsulanController extends Controller
{
    public const STEPS = [
        'info' => 'Informasi kegiatan',
        'iku' => 'Keterkaitan IKU',
        'kak' => 'KAK/TOR',
        'rab' => 'Rencana anggaran',
        'dokumen' => 'Data dukung & kirim',
    ];

    public function __construct(private UsulanWorkflow $workflow) {}

    /** US-07: daftar usulan milik unit kerja, default tahun anggaran aktif. */
    public function index(Request $request): View
    {
        $user = $request->user();
        $tahunAktif = Tahun::aktif();
        $tahunId = $request->has('tahun') ? $request->integer('tahun') ?: null : $tahunAktif?->id;

        $base = Usulan::milikUnit($user->unit_id)->when($tahunId, fn ($q) => $q->where('tahun_id', $tahunId));

        $usulans = (clone $base)
            ->with(['tahun', 'rabItems'])
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('judul_kegiatan', 'like', "%{$s}%")
                ->orWhere('nomor', 'like', "%{$s}%")))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->latest('updated_at')
            ->paginate(15)->withQueryString();

        $bisaUbah = $usulans->getCollection()->mapWithKeys(fn ($u) => [
            $u->id => in_array($u->status, [StatusUsulan::Draft, StatusUsulan::PerluPerbaikan], true) || Gate::allows('update', $u),
        ]);

        $ringkasan = (clone $base)->selectRaw('status, count(*) as jumlah, sum(total_rab) as nilai')
            ->groupBy('status')->get()->keyBy(fn ($r) => $r->status instanceof StatusUsulan ? $r->status->value : $r->status);

        $paguInfo = $this->ringkasanPaguUnit($user->unit_id, $tahunId) ?? [
            'pagu' => null,
            'terpakai' => 0.0,
            'sisa' => null,
            'fleksibel' => true,
            'tahun' => $tahunAktif?->tahun,
            'unit' => null,
        ];
        $nilaiPaguUnit = $paguInfo['pagu'];

        return view('usulan.index', [
            'usulans' => $usulans,
            'ringkasan' => $ringkasan,
            'tahunId' => $tahunId,
            'tahunOptions' => Tahun::orderByDesc('tahun')->pluck('tahun', 'id')->all(),
            'unit' => $user->unit,
            'pagu' => $paguInfo,
            'nilaiPaguUnit' => $nilaiPaguUnit,
            'bisaUbah' => $bisaUbah,
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        Gate::authorize('create', Usulan::class);

        if (! Tahun::aktif()) {
            return redirect()->route('usulan.index')->with('error', 'Belum ada tahun anggaran aktif. Hubungi Administrator.');
        }

        return $this->wizard(new Usulan, 'info');
    }

    public function store(UsulanInfoRequest $request): RedirectResponse
    {
        Gate::authorize('create', Usulan::class);

        $this->pastikanTahunAktif($request);

        $data = $request->validated();
        // Unit kerja dipaksa dari unit pengguna yang login: nilai unit_id dari
        // input klien tidak pernah dipercaya, walau field-nya dinonaktifkan.
        $data['unit_id'] = $request->user()->unit_id;

        $this->validasiNominalTerhadapPagu($request, $data['unit_id']);

        $data['status'] = 'draft';

        $usulan = $this->workflow->buat($request->user(), $data);

        return redirect()->route('usulan.edit', [$usulan, self::nextStep('info') ?? 'info'])
            ->with('success', "Draft {$usulan->nomor} tersimpan. Lanjutkan mengisi Keterkaitan IKU.");
    }

    public function show(Usulan $usulan): View
    {
        Gate::authorize('view', $usulan);

        $usulan->load([
            'unit',
            'tahun',
            'pembuat',
            'rabItems.akun',
            'ikus',
            'dokumens',
            'logs.user',
        ]);

        return view('usulan.show', [
            'usulan' => $usulan,
            'kategoriBerlaku' => UsulanDokumen::kategoriBerlaku(UsulanDokumen::kategoriTerakhir($usulan)),
            'tanpaReferensi' => UsulanDokumen::usulanTanpaReferensi($usulan),
        ]);
    }

    public function edit(Usulan $usulan, string $step = 'info'): View
    {
        Gate::authorize('update', $usulan);
        abort_unless(array_key_exists($step, self::STEPS), 404);

        return $this->wizard($usulan, $step);
    }

    public function updateInfo(UsulanInfoRequest $request, Usulan $usulan): RedirectResponse
    {
        Gate::authorize('update', $usulan);
        $this->pastikanTahunAktif($request, $usulan);

        $data = $request->validated();
        // unit_id dikeluarkan dari data update: kolom unit_id baris usulan yang
        // sudah ada tidak boleh ditimpa, berapa pun nilai unit_id yang dikirim klien.
        unset($data['unit_id']);

        $this->validasiNominalTerhadapPagu($request, $usulan->unit_id, $usulan);

        $usulan->update($data);

        return $this->next($request, $usulan, 'info');
    }

    public function updateKak(UsulanKakRequest $request, Usulan $usulan): RedirectResponse
    {
        Gate::authorize('update', $usulan);
        $usulan->update($request->validated());

        return $this->next($request, $usulan, 'kak');
    }

    /**
     * US-09/US-14: simpan seluruh item RAB sekaligus. Nominal usulan yang
     * sebenarnya dibebankan adalah akumulasi rab_items.jumlah sehingga validasi
     * pagu dilakukan di sini: SUM(items[].jumlah) dibandingkan dengan sisa pagu
     * unit kerja (ringkasanPaguUnit), bukan input nominal di form info.
     */
    public function updateRab(Request $request, Usulan $usulan): RedirectResponse
    {
        Gate::authorize('update', $usulan);

        $validated = $request->validate([
            'items' => ['array', 'max:200'],
            'items.*.kode_akun' => ['required', Rule::exists('akun_belanjas', 'kode_akun')->where('is_active', true)],
            'items.*.uraian' => ['required', 'string', 'max:255'],
            'items.*.volume' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'items.*.satuan' => ['required', 'string', 'max:50'],
            'items.*.harga_satuan' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ], [], [
            'items.*.kode_akun' => 'akun belanja',
            'items.*.uraian' => 'uraian',
            'items.*.volume' => 'volume',
            'items.*.satuan' => 'satuan',
            'items.*.harga_satuan' => 'harga satuan',
        ]);

        // Draft RAB boleh disimpan tanpa item: normalisasi payload kosong/tidak
        // dikirim menjadi array kosong agar tidak ada akses indeks yang gagal.
        $items = $validated['items'] ?? [];

        // Dihitung ulang di server dari rab_items; angka kiriman browser tidak dipercaya.
        $items = collect($items)->map(fn (array $item) => [
            'kode_akun' => $item['kode_akun'],
            'uraian' => trim($item['uraian']),
            'volume' => $item['volume'],
            'satuan' => trim($item['satuan']),
            'harga_satuan' => $item['harga_satuan'],
            'jumlah' => round((float) $item['volume'] * (float) $item['harga_satuan'], 2),
        ])->values();

        $totalBaru = (float) $items->sum('jumlah');
        $ringkasan = $this->ringkasanPaguUnit($usulan->unit_id, null, $usulan);

        if (! is_array($ringkasan)) {
            throw ValidationException::withMessages([
                'items' => 'Data pagu anggaran unit kerja tidak dapat dibaca. Hubungi Administrator.',
            ]);
        }

        // Sumber keputusan sama dengan seluruh jalur simpan RAB: pagu tidak ada,
        // null, atau 0 dianggap fleksibel; pembatasan hanya berlaku saat pagu
        // ditetapkan > 0 dan total RAB benar-benar melampaui sisa.
        if (PaguUnit::melebihiPagu($ringkasan, $totalBaru)) {
            throw ValidationException::withMessages([
                'items' => 'Total RAB melebihi sisa pagu unit.',
            ]);
        }

        DB::transaction(function () use ($usulan, $items) {
            $usulan->rabItems()->delete();

            if ($items->isNotEmpty()) {
                foreach ($items as $i => $item) {
                    $usulan->rabItems()->create($item + ['urutan' => $i]);
                }
            }

            $usulan->syncTotalRab();
        });

        return self::next($request, $usulan, 'rab');
    }

    /**
     * US-13 / US-18: kirim usulan draft atau kirim ulang usulan berstatus perlu perbaikan ke Perencanaan.
     * Hanya usulan milik unit pengusul berstatus draft atau perlu perbaikan yang boleh dikirim;
     * total RAB tidak boleh melebihi pagu unit kerja pada tahun usulan.
     */
    public function kirim(Request $request, Usulan $usulan): RedirectResponse
    {
        $user = $request->user();

        $milikUnit = Usulan::milikUnit($user->unit_id)
            ->whereKey($usulan->getKey())
            ->exists();

        abort_unless($milikUnit && $usulan->bisaDikirim(), 403);

        // Langkah dokumen dapat mengirim pilihan kategori tanpa referensi tanpa
        // file maupun tanpa mengirim field kategori (form kirim hanya membawa
        // `kirim`/`_token`). Catat pilihan secara eksplisit bila ada; bila tidak,
        // pakai kategori yang sudah tercatat pada usulan agar validasi dan
        // penanda halaman memakai sumber yang sama. Kategori tanpa referensi
        // selalu lolos, termasuk saat tetap ada berkas PDF yang terlampir.
        $kategori = $request->input('kategori');
        if (! is_string($kategori) || ! array_key_exists($kategori, UsulanDokumen::KATEGORI)) {
            $kategori = UsulanDokumen::kategoriBerlaku(UsulanDokumen::kategoriTerakhir($usulan));
        }

        if (is_string($kategori) && array_key_exists($kategori, UsulanDokumen::KATEGORI)) {
            UsulanDokumen::simpanPilihanKategori($usulan, $kategori, $user->id);
        }

        if (! $this->dokumenDukungTerpenuhi($usulan)) {
            return back()->withInput()->withErrors([
                'kirim' => 'Dokumen data dukung wajib diunggah sebelum usulan dikirim ke Perencanaan.',
            ]);
        }

        $totalRab = (float) $usulan->rabItems()->sum('jumlah');

        // Sumber keputusan sama dengan jalur simpan RAB: pagu tidak ada, null,
        // atau 0 dianggap fleksibel sehingga pengiriman tetap dapat dilakukan.
        $ringkasan = $this->ringkasanPaguUnit($usulan->unit_id, $usulan->tahun_id, $usulan);

        if (! is_array($ringkasan)) {
            return back()->withInput()->withErrors([
                'pagu' => 'Data pagu anggaran unit kerja tidak dapat dibaca. Hubungi Administrator.',
            ]);
        }

        if (PaguUnit::melebihiPagu($ringkasan, $totalRab)) {
            return back()->withInput()->withErrors([
                'pagu' => 'Total RAB '.Format::rupiah($totalRab).' melebihi sisa pagu unit '.Format::rupiah((float) ($ringkasan['sisa'] ?? 0)).'.',
            ]);
        }

        $statusSaatIni = StatusUsulan::dariNilai($usulan->getRawOriginal('status')) ?? $usulan->status;
        $isKirimUlang = $statusSaatIni === StatusUsulan::PerluPerbaikan;
        $catatan = $isKirimUlang ? 'Dikirim ulang setelah perbaikan.' : null;

        $usulan = $this->workflow->pindah($usulan, $user, 'pengusul', 'kirim', $catatan);
        $usulan->submitted_at = now();
        $usulan->save();

        $pesan = $isKirimUlang
            ? "Usulan {$usulan->nomor} berhasil dikirim ulang dan menunggu verifikasi Perencanaan."
            : "Usulan {$usulan->nomor} berhasil diajukan dan menunggu verifikasi Perencanaan.";

        return redirect()->route('usulan.show', $usulan)
            ->with('success', $pesan);
    }

    public function destroy(Usulan $usulan): RedirectResponse
    {
        Gate::authorize('delete', $usulan);
        $usulan->delete();

        return redirect()->route('usulan.index')->with('success', "Draft {$usulan->nomor} dihapus.");
    }

    // ---------- Pagu unit ----------

    /**
     * Ringkasan pagu unit: nominal pagu, total usulan terpakai, dan sisa pagu
     * pada tahun anggaran terkait (default tahun aktif). Seluruh perhitungan
     * didelegasikan ke PaguUnit::ringkasanSisa agar halaman RAB, validasi simpan,
     * dan jalur lain memakai satu sumber yang sama.
     * Mengembalikan null bila unit kerja tidak diketahui atau perhitungan gagal
     * sehingga halaman dapat membedakan unit tanpa pagu dari kegagalan data.
     *
     * @return array{pagu: ?float, terpakai: float, sisa: ?float, fleksibel: bool, tahun: ?int, unit: ?string}|null
     */
    public function ringkasanPaguUnit(?int $unitId, ?int $tahunId = null, ?Usulan $kecuali = null): ?array
    {
        if (! $unitId) {
            return null;
        }

        try {
            return PaguUnit::ringkasanSisa($unitId, $tahunId, $kecuali?->getKey());
        } catch (\Throwable $e) {
            $this->catatGagalPagu($e, $unitId, $tahunId, 'ringkasan pagu unit');

            return null;
        }
    }

    /**
     * Catat kegagalan pengambilan/penghitungan pagu unit ke log aplikasi tanpa
     * menampilkan data sensitif dan tanpa menggagalkan halaman usulan.
     */
    private function catatGagalPagu(\Throwable $e, ?int $unitId, ?int $tahunId, string $konteks): void
    {
        Log::error('Gagal mengambil data pagu anggaran unit kerja.', [
            'konteks' => $konteks,
            'user_id' => auth()->id(),
            'unit_id' => $unitId,
            'tahun_id' => $tahunId,
            'exception' => $e->getMessage(),
        ]);
    }

    // ---------- Helper ----------

    /**
     * Tolak penyimpanan usulan bila nominal yang diajukan melebihi sisa pagu
     * unit kerja pada tahun anggaran aktif. Nominal diambil dari input
     * "nominal"/"total_rab" bila dikirim; bila tidak, nominal dihitung dari
     * akumulasi RAB (rab_items.jumlah) usulan yang bersangkutan agar validasi
     * tetap akurat mengikuti isi langkah RAB.
     */
    private function validasiNominalTerhadapPagu(Request $request, ?int $unitId, ?Usulan $kecuali = null): void
    {
        $input = $request->input('nominal', $request->input('total_rab'));

        if ($kecuali?->exists) {
            $nominal = $request->filled('nominal') || $request->filled('total_rab')
                ? (float) $input
                : $this->totalRabUsulan($kecuali);
        } elseif ($input !== null && $input !== '') {
            $nominal = (float) $input;
        } else {
            return;
        }

        if (! $unitId) {
            throw ValidationException::withMessages([
                'nominal' => 'Akun Anda belum terhubung ke unit kerja. Hubungi Administrator.',
            ]);
        }

        $ringkasan = $this->ringkasanPaguUnit($unitId, null, $kecuali);

        if (! is_array($ringkasan)) {
            throw ValidationException::withMessages([
                'nominal' => 'Data pagu anggaran unit kerja tidak dapat dibaca. Hubungi Administrator.',
            ]);
        }

        if (PaguUnit::melebihiPagu($ringkasan, $nominal)) {
            throw ValidationException::withMessages([
                'total_rab' => 'Total RAB ('.number_format($nominal, 2, ',', '.').') melebihi sisa pagu anggaran unit kerja (sisa '.number_format((float) $ringkasan['sisa'], 2, ',', '.').').',
            ]);
        }
    }

    /** Akumulasi jumlah RAB milik satu usulan. */
    private function totalRabUsulan(Usulan $usulan): float
    {
        return (float) $usulan->rabItems()->sum('jumlah');
    }

    private function wizard(Usulan $usulan, string $step): View
    {
        $data = [
            'usulan' => $usulan,
            'step' => $step,
            'steps' => self::STEPS,
            // Navigasi maju/mundur selalu diturunkan dari urutan STEPS agar
            // stepper dan tombol langkah tidak memakai daftar urutan terpisah.
            'prev' => self::previousStep($step),
            'next' => self::nextStep($step),
        ];

        if ($usulan->exists) {
            // Seluruh langkah memakai penanda kelengkapan yang sama agar stepper
            // dan daftar periksa tidak berbeda penilaian, khususnya langkah
            // Data dukung untuk kategori bebas berkas.
            $data['kelengkapan'] = $this->kelengkapanLangkah($usulan);
        }

        $tambahan = match ($step) {
            'info' => [
                'unitOptions' => UnitController::aktif(),
                // Unit kerja pengguna login dikirim ke view langkah Informasi
                // kegiatan (jalur buat usulan baru maupun buka-kembali draft/edit)
                // sebagai satu sumber yang sama dengan paksaan unit_id saat simpan.
                'unitTerkunci' => $this->unitTerkunci(),
            ],
            'rab' => UsulanRabController::untukLangkah($usulan),
            'iku' => UsulanIkuController::untukLangkah($usulan),
            'dokumen' => $this->dataLangkahDokumen($usulan) + [
                // Baris penanda kategori tidak ditampilkan sebagai berkas data dukung.
                'dokumens' => $usulan->dokumens()->berkas()->get(),
                'tanpaReferensi' => UsulanDokumen::usulanTanpaReferensi($usulan),
            ],
            default => [],
        };

        // array_merge (bukan +) agar data langkah dokumen dapat menyegarkan
        // penanda kelengkapan langkah dengan nilai yang dihitung khusus.
        return view("usulan.steps.{$step}", array_merge($data, $tambahan));
    }

    /**
     * Identitas unit kerja pengguna yang login dalam bentuk kode dan nama.
     * Dipakai view langkah Informasi kegiatan untuk menampilkan field Unit kerja
     * yang terkunci, dengan sumber yang sama seperti paksaan unit_id saat simpan
     * (users.unit_id). Null-safe bila akun belum terhubung ke unit kerja.
     *
     * @return array{kode: ?string, nama: ?string}
     */
    private function unitTerkunci(): array
    {
        $user = request()->user();
        $user?->loadMissing('unit');

        return [
            'kode' => $user?->unit?->unit_id,
            'nama' => $user?->unit?->nama_unit,
        ];
    }

    /**
     * Data bersama langkah Data dukung yang dipakai method edit() dan wizard()
     * pada step 'dokumen': peta kategori, kategori baris usulan_dokumens
     * terakhir (berkas maupun catatan kategori), serta penanda kelengkapan
     * langkah. Seluruh akses null-safe agar usulan tanpa dokumen menghasilkan
     * null, bukan Undefined property.
     *
     * @return array{kategori: array<string, string>, kategoriTerpilih: ?string, kelengkapan: Collection<int|string, array<string, mixed>>}
     */
    private function dataLangkahDokumen(Usulan $usulan): array
    {
        // Relasi dimuat lebih dulu agar view langkah dokumen tidak bergantung
        // pada lazy loading dan tetap null-safe untuk usulan tanpa dokumen.
        if ($usulan->exists) {
            $usulan->loadMissing('dokumens');
        }

        // kategoriBerlaku() hanya menerima string/null; kategori mentah dari
        // kategoriTerakhir() dinormalisasi sekali di sini lalu dipakai ulang.
        $kategori = $usulan->exists
            ? UsulanDokumen::kategoriBerlaku(UsulanDokumen::kategoriTerakhir($usulan))
            : '';

        return [
            'kategori' => UsulanDokumen::KATEGORI,
            // Kategori baris terakhir dibaca dari kolom `kategori` lewat
            // kategoriBerlaku(), bukan dari catatan/nama_asli yang mungkin
            // sudah dihapus. Nilai kosong/tidak dikenal dinormalkan menjadi null.
            'kategoriTerpilih' => array_key_exists($kategori, UsulanDokumen::KATEGORI) ? $kategori : null,
            'kelengkapan' => $this->kelengkapanLangkah($usulan),
        ];
    }

    /**
     * Penanda kelengkapan tiap langkah, selalu memuat kunci langkah dokumen.
     * Langkah dokumen dinilai lengkap bila record usulan_dokumens TERAKHIR milik
     * usulan adalah kategori bebas berkas (penanda kategori tanpa file maupun
     * kategori tanpa referensi), terlepas dari ada/tidaknya file yang diunggah.
     * Kategori berberkas (mis. harga_referensi) tetap wajib memiliki berkas.
     * Usulan tanpa dokumen tetap menghasilkan penanda `ok => false`, bukan key
     * yang hilang.
     *
     * @return Collection<int|string, array<string, mixed>>
     */
    private function kelengkapanLangkah(Usulan $usulan): Collection
    {
        $kelengkapan = $usulan->exists
            ? collect($usulan->kelengkapan())->keyBy('step')
            : collect();

        $terakhir = $usulan->exists
            ? $usulan->dokumens()->latest('id')->first()
            : null;

        $kategoriTerakhir = $terakhir !== null
            ? UsulanDokumen::kategoriBerlaku($terakhir->kategori)
            : null;

        $adaBerkas = $usulan->exists && $usulan->dokumens()->berkas()->exists();
        $penandaKategori = $terakhir !== null && $terakhir->isPenandaKategori();
        $bebasBerkas = $kategoriTerakhir !== null
            && UsulanDokumen::bebasBerkas($kategoriTerakhir);

        // Kategori bebas berkas selalu lengkap meski tidak ada file. Baris
        // penanda hanya dihitung lengkap untuk kategori bebas berkas agar
        // penanda lama berkategori berberkas tidak salah dianggap memenuhi.
        $terpenuhi = $penandaKategori
            ? $bebasBerkas
            : ($adaBerkas || $bebasBerkas);

        $kelengkapan->put('dokumen', [
            'label' => 'Minimal 1 dokumen data dukung (PDF)',
            'ok' => $terpenuhi,
            'step' => 'dokumen',
            'detail' => $terpenuhi ? null : 'Belum ada dokumen data dukung',
        ]);

        return $kelengkapan;
    }

    /**
     * Periode anggaran yang dipakai usulan wajib tahun anggaran aktif.
     * Permintaan yang tidak menyertakan tahun aktif — atau mengacu ke tahun
     * non-aktif — ditolak dengan pesan kesalahan.
     */
    private function pastikanTahunAktif(Request $request, ?Usulan $usulan = null): Tahun
    {
        $tahunAktif = Tahun::aktif();

        if (! $tahunAktif) {
            throw ValidationException::withMessages([
                'tahun_id' => 'Belum ada tahun anggaran aktif. Hubungi Administrator.',
            ]);
        }

        $diminta = $request->input('tahun_id', $request->input('tahun'));

        if ($diminta !== null && (int) $diminta !== (int) $tahunAktif->id) {
            throw ValidationException::withMessages([
                'tahun_id' => 'Tahun anggaran yang dipilih tidak aktif. Usulan hanya dapat disimpan pada tahun anggaran aktif.',
            ]);
        }

        if ($usulan && $usulan->exists && ! $usulan->tahunAktif()) {
            throw ValidationException::withMessages([
                'tahun_id' => 'Usulan ini terikat pada tahun anggaran yang tidak aktif sehingga tidak dapat diubah.',
            ]);
        }

        return $tahunAktif;
    }

    /**
     * Kategori dokumen data dukung terakhir yang dipilih pada langkah dokumen.
     * Dipakai untuk mengenali kategori tanpa referensi (US-10) tanpa perlu kolom baru.
     */
    private static function kategoriDokumenTerakhir(Usulan $usulan): ?string
    {
        return UsulanDokumen::kategoriBerlaku(UsulanDokumen::kategoriTerakhir($usulan));
    }

    /** Dokumen data dukung hanya wajib bila kategori terakhir memang membutuhkan dokumen (US-10). */
    private function dokumenDukungTerpenuhi(Usulan $usulan): bool
    {
        $kategori = self::kategoriDokumenTerakhir($usulan);

        if (UsulanDokumen::tanpaReferensi($kategori)) {
            return true;
        }

        if (! UsulanDokumen::jumlahBerkas($usulan)) {
            return false;
        }

        return $kategori === null || UsulanDokumen::butuhDokumen($kategori);
    }

    /** Urutan kunci langkah wizard, satu-satunya sumber urutan maju/mundur. */
    public static function stepKeys(): array
    {
        return array_keys(self::STEPS);
    }

    /** Langkah berikutnya menurut urutan STEPS; null bila sudah di langkah terakhir. */
    public static function nextStep(string $step): ?string
    {
        $keys = self::stepKeys();
        $index = array_search($step, $keys, true);

        return $index === false ? null : ($keys[$index + 1] ?? null);
    }

    /** Langkah sebelumnya menurut urutan STEPS; null bila sudah di langkah pertama. */
    public static function previousStep(string $step): ?string
    {
        $keys = self::stepKeys();
        $index = array_search($step, $keys, true);

        return $index === false || $index === 0 ? null : $keys[$index - 1];
    }

    /** Tombol "Simpan & lanjut" pindah ke langkah berikutnya; "Simpan draft" tetap di langkah ini. */
    public static function next(Request $request, Usulan $usulan, string $step): RedirectResponse
    {
        $nextStep = self::nextStep($step) ?? $step;
        $target = $request->input('aksi') === 'lanjut' ? $nextStep : $step;

        return redirect()->route('usulan.edit', [$usulan, $target])->with('success', 'Perubahan tersimpan.');
    }
}
