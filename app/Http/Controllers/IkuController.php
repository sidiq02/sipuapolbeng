<?php

namespace App\Http\Controllers;

use App\Models\Iku;
use App\Models\Tahun;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class IkuController extends Controller
{
    public function index(Request $request): View
    {
        // Default: tampilkan IKU tahun anggaran aktif.
        $tahun = $request->has('tahun') ? $request->tahun : Tahun::aktif()?->tahun;

        $ikus = Iku::query()
            ->when($tahun, fn ($q, $t) => $q->where('tahun', $t))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('kode_iku', 'like', "%{$s}%")
                ->orWhere('nama_iku', 'like', "%{$s}%")))
            ->when($request->sifat, fn ($q, $s) => $q->where('sifat', $s))
            ->orderBy('tahun', 'desc')->orderBy('kode_iku')
            ->paginate(15)->withQueryString();

        return view('iku.index', ['ikus' => $ikus, 'tahun' => $tahun, 'tahunOptions' => Tahun::options()]);
    }

    public function create(): View
    {
        return view('iku.form', [
            'iku' => new Iku(['sifat' => 'Wajib', 'tahun' => Tahun::aktif()?->tahun]),
            'tahunOptions' => Tahun::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateIku($request);

        try {
            $iku = DB::transaction(function () use ($data) {
                // Cek ulang di dalam transaksi + kunci baris untuk cegah submit ganda.
                $this->assertKodeUnik($data['kode_iku']);

                return Iku::create($data);
            });
        } catch (QueryException $e) {
            return $this->duplicateError($e);
        }

        return redirect()->route('iku.index', ['tahun' => $iku->tahun])
            ->with('success', "{$iku->kode_iku} berhasil ditambahkan.");
    }

    public function edit(Iku $iku): View
    {
        return view('iku.form', ['iku' => $iku, 'tahunOptions' => Tahun::options()]);
    }

    public function update(Request $request, Iku $iku): RedirectResponse
    {
        $data = $this->validateIku($request, $iku);

        try {
            DB::transaction(function () use ($iku, $data) {
                // Kunci baris dan cek ulang, mengabaikan baris yang sedang diubah.
                $this->assertKodeUnik($data['kode_iku'], $iku->id);

                $iku->update($data);
            });
        } catch (QueryException $e) {
            return $this->duplicateError($e);
        }

        return redirect()->route('iku.index', ['tahun' => $iku->tahun])
            ->with('success', "{$iku->kode_iku} berhasil diperbarui.");
    }

    public function destroy(Iku $iku): RedirectResponse
    {
        if (DB::table('iku_usulan')->where('iku_id', $iku->id)->exists()) {
            return back()->with('error', "{$iku->kode_iku} sudah dipilih di usulan dan tidak bisa dihapus.");
        }

        $iku->delete();

        return back()->with('success', "{$iku->kode_iku} berhasil dihapus.");
    }

    /**
     * Validasi field wajib dan keunikan kode IKU yang tidak peka huruf
     * besar/kecil dan spasi. Memakai Validator sehingga request HTML
     * menerima error di session dan request API menerima respons 422.
     */
    private function validateIku(Request $request, ?Iku $iku = null): array
    {
        $kode = Iku::normalizeKode($request->input('kode_iku'));

        $validator = Validator::make(
            array_merge($request->all(), ['kode_iku' => $kode]),
            [
                'kode_iku' => [
                    'required', 'string', 'max:20',
                    function (string $attribute, mixed $value, \Closure $fail) use ($iku) {
                        if ($value === '') {
                            return;
                        }

                        $exists = Iku::query()
                            ->whereKodeNormalized($value)
                            ->when($iku, fn ($q) => $q->where('id', '!=', $iku->id))
                            ->exists();

                        if ($exists) {
                            $fail('Kode IKU ini sudah dipakai.');
                        }
                    },
                ],
                'nama_iku' => ['required', 'string', 'max:255'],
                'sifat' => ['required', Rule::in(Iku::SIFAT)],
                'tahun' => ['required', 'integer', Rule::exists('tahuns', 'tahun')],
                'target' => ['required', 'string', 'max:100'],
                'deskripsi' => ['nullable', 'string', 'max:5000'],
                'kriteria' => ['nullable', 'string', 'max:5000'],
            ],
            [
                'required' => ':attribute wajib diisi.',
                'string' => ':attribute harus berupa teks.',
                'integer' => ':attribute harus berupa angka.',
                'max' => ':attribute maksimal :max karakter.',
                'kode_iku.max' => 'Kode IKU maksimal 20 karakter.',
                'sifat.in' => 'Sifat IKU harus Wajib atau Pilihan.',
                'tahun.exists' => 'Tahun belum terdaftar di Tahun Anggaran.',
            ],
            [
                'kode_iku' => 'kode IKU',
                'nama_iku' => 'nama IKU',
                'sifat' => 'sifat',
                'tahun' => 'tahun',
                'target' => 'target',
            ]
        );

        $data = $validator->validate();
        $data['kode_iku'] = $kode;

        return $data;
    }

    /**
     * Cek ulang kode di dalam transaksi dengan penguncian baris.
     */
    private function assertKodeUnik(string $kode, ?int $ignoreId = null): void
    {
        $exists = Iku::query()
            ->whereKodeNormalized($kode)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->lockForUpdate()
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'kode_iku' => 'Kode IKU ini sudah dipakai.',
            ]);
        }
    }

    /**
     * Tangani pelanggaran unique saat submit ganda/race condition agar tetap
     * menampilkan pesan error yang jelas (bukan error server).
     */
    private function duplicateError(QueryException $e): RedirectResponse
    {
        if ($e->getCode() === '23000') {
            return back()->withInput()
                ->withErrors(['kode_iku' => 'Kode IKU ini sudah dipakai.']);
        }

        throw $e;
    }
}
