<?php

namespace App\Http\Controllers;

use App\Models\AkunBelanja;
use App\Models\PaguUnit;
use App\Models\RabItem;
use App\Models\Usulan;
use App\Support\RabImport;
use App\Support\RabTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** US-09: Rencana Anggaran Biaya. Seluruh item disimpan sekaligus dari tabel di layar. */
class UsulanRabController extends Controller
{
    /**
     * Data yang disiapkan untuk merender langkah RAB. Ringkasan pagu dihitung
     * di controller (bukan di view) agar Blade hanya menampilkan nilai jadi.
     *
     * @return array{pagu: array, items: Collection, akunOptions: array}
     */
    public static function untukLangkah(Usulan $usulan): array
    {
        return [
            'pagu' => self::ringkasanAnggaran($usulan),
            'items' => $usulan->rabItems()->get(),
            'akunOptions' => AkunBelanja::active()->orderBy('kode_akun')->get(['kode_akun', 'nama_akun'])
                ->mapWithKeys(fn ($a) => [$a->kode_akun => "{$a->kode_akun} — {$a->nama_akun}"])->all(),
        ];
    }

    /** Mengirim template RAB (.xlsx) untuk diisi lalu diimpor kembali. */
    public function template(Usulan $usulan): BinaryFileResponse
    {
        Gate::authorize('update', $usulan);

        return response()->download(RabTemplate::simpan(), 'template-rab.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function store(Request $request, Usulan $usulan): RedirectResponse
    {
        Gate::authorize('update', $usulan);

        $data = $request->validate([
            'kode_akun' => ['required', Rule::exists('akun_belanjas', 'kode_akun')->where('is_active', true)],
            'uraian' => ['required', 'string', 'max:255'],
            'volume' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'satuan' => ['required', 'string', 'max:50'],
            'harga_satuan' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ], [], [
            'kode_akun' => 'akun belanja',
            'uraian' => 'uraian',
            'volume' => 'volume',
            'satuan' => 'satuan',
            'harga_satuan' => 'harga satuan',
        ]);

        $melebihiPagu = false;

        DB::beginTransaction();

        try {
            $urutan = $usulan->rabItems()->max('urutan') !== null ? $usulan->rabItems()->max('urutan') + 1 : 0;

            $usulan->rabItems()->create([
                'kode_akun' => $data['kode_akun'],
                'uraian' => trim($data['uraian']),
                'volume' => $data['volume'],
                'satuan' => trim($data['satuan']),
                'harga_satuan' => $data['harga_satuan'],
                'jumlah' => round((float) $data['volume'] * (float) $data['harga_satuan'], 2),
                'urutan' => $urutan,
            ]);

            // Total dihitung dari jumlah item yang benar-benar tersimpan agar
            // sama dengan SUM(rab_items.jumlah) yang ditampilkan di halaman RAB.
            $totalRab = self::totalRabTersimpan($usulan);

            if (PaguUnit::melebihiPagu(self::ringkasanAnggaran($usulan), $totalRab)) {
                $melebihiPagu = true;
                DB::rollBack();
            } else {
                $usulan->total_rab = $totalRab;
                $usulan->saveQuietly();
                DB::commit();
            }
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        if ($melebihiPagu) {
            return back()->withInput()->withErrors(['items' => 'Total RAB melebihi sisa pagu unit']);
        }

        return redirect()->route('usulan.edit', [$usulan, 'rab'])->with('success', 'Item RAB berhasil ditambahkan.');
    }

    public function update(Request $request, Usulan $usulan): RedirectResponse
    {
        Gate::authorize('update', $usulan);

        $data = $request->validate([
            'items' => ['array', 'max:200'],
            'items.*.kode_akun' => ['required', Rule::exists('akun_belanjas', 'kode_akun')->where('is_active', true)],
            'items.*.uraian' => ['required', 'string', 'max:255'],
            'items.*.volume' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'items.*.satuan' => ['required', 'string', 'max:50'],
            'items.*.harga_satuan' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ], [], [
            'items.*.kode_akun' => 'akun belanja',
            'items.*.uraian' => 'uraian',
            'items.*.volume' => 'volume',
            'items.*.satuan' => 'satuan',
            'items.*.harga_satuan' => 'harga satuan',
        ]);

        $melebihiPagu = false;

        DB::beginTransaction();

        try {
            $usulan->rabItems()->delete();

            foreach (array_values($data['items'] ?? []) as $i => $item) {
                $usulan->rabItems()->create([
                    'kode_akun' => $item['kode_akun'],
                    'uraian' => trim($item['uraian']),
                    'volume' => $item['volume'],
                    'satuan' => trim($item['satuan']),
                    'harga_satuan' => $item['harga_satuan'],
                    // Dihitung ulang di server, angka dari browser tidak dipercaya.
                    'jumlah' => round((float) $item['volume'] * (float) $item['harga_satuan'], 2),
                    'urutan' => $i,
                ]);
            }

            // Total dihitung dari jumlah item yang benar-benar tersimpan agar
            // sama dengan SUM(rab_items.jumlah) yang ditampilkan di halaman RAB.
            $totalRab = self::totalRabTersimpan($usulan);

            if (PaguUnit::melebihiPagu(self::ringkasanAnggaran($usulan), $totalRab)) {
                $melebihiPagu = true;
                DB::rollBack();
            } else {
                $usulan->total_rab = $totalRab;
                $usulan->saveQuietly();
                DB::commit();
            }
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        if ($melebihiPagu) {
            return back()->withInput()->withErrors(['items' => 'Total RAB melebihi sisa pagu unit']);
        }

        return UsulanController::next($request, $usulan, 'rab');
    }

    /** Mengimpor baris RAB dari berkas .xlsx yang diunggah pengusul. */
    public function import(Request $request, Usulan $usulan): RedirectResponse
    {
        Gate::authorize('update', $usulan);

        $request->validate([
            'berkas' => ['required', 'file', 'mimes:xlsx', 'max:2048'],
        ], [
            'berkas.required' => 'Pilih berkas .xlsx yang akan diimpor.',
            'berkas.mimes' => 'Berkas harus berformat .xlsx.',
            'berkas.max' => 'Ukuran berkas maksimal 2 MB.',
            'berkas.file' => 'Berkas gagal diunggah, coba lagi.',
        ]);

        $hasil = RabImport::baca($request->file('berkas')->getRealPath());

        // Seluruh berkas ditolak bila header tidak sesuai, jumlah baris
        // melebihi batas, atau ada baris yang tidak valid. Tidak ada satu pun
        // item yang disimpan sehingga isi RAB sebelumnya tetap utuh.
        if ($hasil['message'] !== null || $hasil['errors'] !== []) {
            return redirect()->back()
                ->with('import_error', $hasil['message'])
                ->with('import_errors', $hasil['errors'])
                ->withInput();
        }

        if ($hasil['valid'] === []) {
            return redirect()->back()
                ->with('import_error', 'Berkas tidak berisi baris data yang dapat diimpor.')
                ->withInput();
        }

        DB::transaction(function () use ($usulan, $hasil) {
            $urutan = (int) $usulan->rabItems()->max('urutan') + 1;

            foreach ($hasil['valid'] as $baris) {
                $usulan->rabItems()->create([
                    'kode_akun' => $baris['kode_akun'],
                    'uraian' => $baris['uraian'],
                    'volume' => $baris['volume'],
                    'satuan' => $baris['satuan'],
                    'harga_satuan' => $baris['harga_satuan'],
                    'jumlah' => round($baris['volume'] * $baris['harga_satuan'], 2),
                    'urutan' => $urutan++,
                ]);
            }

            // Total dihitung dari jumlah item yang benar-benar tersimpan
            // (SUM rab_items.jumlah) lalu disimpan langsung ke kolom total_rab,
            // sehingga tidak bergantung pada method khusus di model Usulan dan
            // tetap konsisten dengan jalur simpan RAB lainnya.
            $usulan->total_rab = self::totalRabTersimpan($usulan);
            $usulan->saveQuietly();
        });

        return redirect()->back()->with('import_sukses', count($hasil['valid']).' baris RAB berhasil diimpor.');
    }

    public function destroy(Usulan $usulan, RabItem $item): RedirectResponse
    {
        Gate::authorize('update', $usulan);

        abort_unless((int) $item->usulan_id === (int) $usulan->id, 404);

        DB::transaction(function () use ($usulan, $item) {
            $item->delete();
            $usulan->total_rab = self::totalRabTersimpan($usulan);
            $usulan->saveQuietly();
        });

        return redirect()->route('usulan.edit', [$usulan, 'rab'])->with('success', 'Item RAB berhasil dihapus.');
    }

    /**
     * Ringkasan pagu unit untuk satu usulan. Nominal pagu dan status fleksibel
     * (pagu tidak ada, null, atau 0) didelegasikan ke PaguUnit::ringkasanSisa
     * agar seluruh jalur simpan RAB memakai aturan yang sama. Nilai terpakai
     * dihitung ulang dari SUM(rab_items.jumlah) usulan lain yang sudah
     * membebani pagu (draft dan ditolak tidak dihitung) pada unit & tahun yang
     * sama, sehingga tidak bergantung pada total_rab yang mungkin belum
     * tersinkron dan tetap konsisten dengan perhitungan lama.
     *
     * @return array{pagu: ?float, terpakai: float, sisa: ?float, fleksibel: bool, tahun: ?int, unit: ?string}
     */
    private static function ringkasanAnggaran(Usulan $usulan): array
    {
        $ringkasan = PaguUnit::ringkasanSisa($usulan->unit_id, $usulan->tahun_id, $usulan->id);

        $terpakai = 0.0;

        if ($usulan->unit_id && $usulan->tahun_id) {
            $usulanUnit = Usulan::query()
                ->select('id')
                ->where('unit_id', $usulan->unit_id)
                ->where('tahun_id', $usulan->tahun_id)
                ->whereNotIn('status', ['draft', 'ditolak'])
                ->when($usulan->exists, fn ($q) => $q->whereKeyNot($usulan->getKey()));

            $terpakai = (float) RabItem::query()
                ->whereIn('usulan_id', $usulanUnit)
                ->sum('jumlah');
        }

        $ringkasan['terpakai'] = $terpakai;
        $ringkasan['sisa'] = ($ringkasan['fleksibel'] ?? true)
            ? null
            : (float) ($ringkasan['pagu'] ?? 0) - $terpakai;

        return $ringkasan;
    }

    /** Total RAB yang benar-benar tersimpan (SUM rab_items.jumlah). */
    private static function totalRabTersimpan(Usulan $usulan): float
    {
        return (float) $usulan->rabItems()->sum('jumlah');
    }
}
