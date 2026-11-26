<?php

namespace App\Http\Controllers;

use App\Models\PaguUnit;
use App\Models\RabItem;
use App\Models\Tahun;
use App\Models\Unit;
use App\Models\Usulan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UnitController extends Controller
{
    public function index(Request $request): View
    {
        $tahunAktif = Tahun::aktif();

        $units = Unit::query()
            ->withCount('users')
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('unit_id', 'like', "%{$s}%")
                ->orWhere('nama_unit', 'like', "%{$s}%")))
            ->when($request->jenis, fn ($q, $j) => $q->where('jenis', $j))
            ->when($request->filled('status'), fn ($q) => $q->where('is_active', $request->status === 'aktif'))
            ->orderBy('jenis')->orderBy('nama_unit')
            ->paginate(15)->withQueryString();

        // Pagu per unit diambil dari tabel pagu_units untuk tahun aktif,
        // lalu dikurangi akumulasi total usulan RAB unit tersebut pada tahun yang sama.
        $paguUnit = $tahunAktif
            ? PaguUnit::query()
                ->where('tahun_id', $tahunAktif->id)
                ->whereIn('unit_id', $units->pluck('id'))
                ->pluck('nominal', 'unit_id')
            : collect();

        // Akumulasi total usulan RAB per unit pada tahun aktif, dihitung dari
        // relasi RabItem (usulans -> rab_items) agar selalu mengikuti data terbaru.
        $terpakai = $tahunAktif
            ? RabItem::query()
                ->whereHas('usulan', fn ($q) => $q->where('tahun_id', $tahunAktif->id)->whereIn('unit_id', $units->pluck('id')))
                ->join('usulans', 'usulans.id', '=', 'rab_items.usulan_id')
                ->whereNull('usulans.deleted_at')
                ->groupBy('usulans.unit_id')
                ->selectRaw('usulans.unit_id as unit_id, COALESCE(SUM(rab_items.jumlah), 0) as total')
                ->pluck('total', 'unit_id')
            : collect();

        $units->getCollection()->each(function (Unit $unit) use ($paguUnit, $terpakai) {
            $used = (float) ($terpakai[$unit->id] ?? 0);
            $pagu = $paguUnit->has($unit->id) ? (float) $paguUnit[$unit->id] : null;
            $unit->setAttribute('pagu_anggaran', $pagu);
            $unit->setAttribute('pagu_terpakai', $used);
            $unit->setAttribute('sisa_pagu', $pagu !== null ? $pagu - $used : null);
        });

        return view('unit.index', compact('units', 'tahunAktif'));
    }

    public function create(): View
    {
        return view('unit.form', [
            'unit' => new Unit(['is_active' => true, 'jenis' => 'Jurusan']),
            'paguAnggaran' => null,
            'tahunAktif' => Tahun::aktif(),
            'opsiWadir' => Unit::WADIR_BIDANG,
        ]);
    }

    /**
     * Daftar unit kerja berstatus aktif untuk dikonsumsi modul usulan.
     *
     * @return array<int, string> [id => "TI — Teknik Informatika"]
     */
    public static function aktif(): array
    {
        return Unit::query()
            ->active()
            ->orderBy('nama_unit')
            ->get()
            ->mapWithKeys(fn (Unit $unit) => [$unit->id => "{$unit->unit_id} — {$unit->nama_unit}"])
            ->all();
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateUnit($request);
        $tahunAktif = Tahun::aktif();
        $nominal = $this->nominalPagu($request);
        $wadirBidang = $data['wadir_bidang'] ?? null;

        $saveData = $this->filterUnitData($data);

        $unit = DB::transaction(function () use ($saveData, $tahunAktif, $nominal, $wadirBidang) {
            $unit = Unit::create($saveData);

            if ($wadirBidang !== null) {
                $unit->simpanWadirBidang($wadirBidang);
            }

            if ($tahunAktif && $nominal !== null) {
                $this->simpanPagu($unit, $tahunAktif, $nominal);
            }

            return $unit;
        });

        return redirect()->route('unit.index')->with('success', "Unit {$unit->nama_unit} berhasil ditambahkan.");
    }

    public function edit(Unit $unit): View
    {
        $tahunAktif = Tahun::aktif();
        $paguAnggaran = $tahunAktif
            ? PaguUnit::query()->where('unit_id', $unit->id)->where('tahun_id', $tahunAktif->id)->value('nominal')
            : null;
        $opsiWadir = Unit::WADIR_BIDANG;

        return view('unit.form', compact('unit', 'paguAnggaran', 'tahunAktif', 'opsiWadir'));
    }

    public function update(Request $request, Unit $unit): RedirectResponse
    {
        $data = $this->validateUnit($request, $unit);
        $tahunAktif = Tahun::aktif();
        $nominal = $this->nominalPagu($request);
        $wadirBidang = array_key_exists('wadir_bidang', $data) ? $data['wadir_bidang'] : null;

        $saveData = $this->filterUnitData($data);

        DB::transaction(function () use ($unit, $saveData, $tahunAktif, $nominal, $wadirBidang, $request) {
            $unit->update($saveData);

            if ($wadirBidang !== null || $request->has('wadir_bidang')) {
                $unit->simpanWadirBidang($wadirBidang);
            }

            if ($tahunAktif && $nominal !== null) {
                $this->simpanPagu($unit, $tahunAktif, $nominal);
            }
        });

        return redirect()->route('unit.index')->with('success', "Unit {$unit->nama_unit} berhasil diperbarui.");
    }

    public function destroy(Unit $unit): RedirectResponse
    {
        if (Usulan::withTrashed()->where('unit_id', $unit->id)->exists()) {
            return back()->with('error', "Unit {$unit->nama_unit} sudah memiliki usulan. Nonaktifkan unit ini, jangan dihapus.");
        }

        if ($jumlah = $unit->users()->count()) {
            return back()->with('error', "Unit {$unit->nama_unit} masih dipakai {$jumlah} pengguna. Nonaktifkan unit ini, jangan dihapus.");
        }

        $unit->hapusWadirBidang();
        $unit->delete();

        return redirect()->route('unit.index')->with('success', "Unit {$unit->nama_unit} berhasil dihapus.");
    }

    /**
     * Saring data agar sesuai dengan skema tabel units di database.
     * Kolom wadir_bidang dan pagu_anggaran tidak ditulis langsung ke tabel units
     * jika kolom belum ada pada skema database saat ini.
     */
    private function filterUnitData(array $data): array
    {
        unset($data['pagu_anggaran']);

        if (! Unit::hasWadirBidangColumn()) {
            unset($data['wadir_bidang']);
        }

        return $data;
    }

    /**
     * Validasi data unit kerja. Kode (unit_id) wajib unik; saat update,
     * baris yang sedang diubah dikecualikan agar tidak dianggap duplikat.
     */
    private function validateUnit(Request $request, ?Unit $unit = null): array
    {
        $tahunAktif = Tahun::aktif();

        if ($request->has('wadir_bidang') && $request->input('wadir_bidang') === '') {
            $request->merge(['wadir_bidang' => null]);
        }

        $request->merge([
            'unit_id' => strtoupper(trim((string) $request->unit_id)),
            'is_active' => $request->boolean('is_active'),
            'pagu_anggaran' => $this->normalisasiNominal($request->input('pagu_anggaran')),
        ]);

        return $request->validate([
            'unit_id' => [
                'required',
                'string',
                'max:20',
                'regex:/^[A-Z0-9\-]+$/',
                Rule::unique('units', 'unit_id')->ignore($unit),
            ],
            'nama_unit' => ['required', 'string', 'max:255'],
            'jenis' => ['required', Rule::in(Unit::JENIS)],
            'wadir_bidang' => ['nullable', 'string', Rule::in(['wadir_1', 'wadir_2', 'wadir_3'])],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
            'pagu_anggaran' => array_filter([
                $tahunAktif ? 'required' : 'nullable',
                'numeric',
                'min:0',
            ]),
        ], [
            'unit_id.unique' => 'Kode unit sudah digunakan.',
            'unit_id.regex' => 'Kode unit hanya boleh huruf, angka, dan tanda hubung (mis. TI, P3M).',
            'wadir_bidang.in' => 'Pilihan Wadir bidang harus wadir_1, wadir_2, atau wadir_3.',
            'pagu_anggaran.required' => 'Nominal pagu anggaran wajib diisi.',
            'pagu_anggaran.numeric' => 'Nominal pagu anggaran harus berupa angka.',
            'pagu_anggaran.min' => 'Nominal pagu anggaran tidak boleh negatif (minimal 0).',
        ], [
            'unit_id' => 'kode unit',
            'jenis' => 'jenis unit',
            'wadir_bidang' => 'bidang Wadir pembina',
            'pagu_anggaran' => 'nominal pagu anggaran',
        ]);
    }

    /**
     * Bersihkan format nominal (mis. "1.500.000,00" atau "Rp 1.500.000")
     * menjadi angka murni yang bisa divalidasi dan disimpan.
     */
    private function normalisasiNominal(mixed $value): mixed
    {
        if ($value === null || is_int($value) || is_float($value)) {
            return $value;
        }

        $bersih = preg_replace('/[^\d,.\-]/', '', (string) $value);

        if ($bersih === '' || $bersih === null) {
            return null;
        }

        if (str_contains($bersih, ',')) {
            $bersih = str_replace('.', '', $bersih);
            $bersih = str_replace(',', '.', $bersih);
        } else {
            $bersih = str_replace('.', '', $bersih);
        }

        return $bersih;
    }

    /** Nominal pagu yang sudah divalidasi, atau null jika tidak dikirim. */
    private function nominalPagu(Request $request): ?float
    {
        $nominal = $request->input('pagu_anggaran');

        return $nominal === null || $nominal === '' ? null : (float) $nominal;
    }

    /** Simpan/update pagu unit pada tahun anggaran tertentu. */
    private function simpanPagu(Unit $unit, Tahun $tahun, float $nominal): PaguUnit
    {
        return PaguUnit::updateOrCreate(
            ['unit_id' => $unit->id, 'tahun_id' => $tahun->id],
            ['nominal' => $nominal]
        );
    }
}
