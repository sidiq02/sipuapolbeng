<?php

namespace App\Http\Controllers;

use App\Models\Iku;
use App\Models\Usulan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** US-11: keterkaitan usulan dengan IKU tahun anggaran yang sama. */
class UsulanIkuController extends Controller
{
    public static function untukLangkah(Usulan $usulan): array
    {
        return [
            'ikus' => Iku::forTahun($usulan->tahun->tahun)->orderBy('sifat')->orderBy('kode_iku')->get(),
            'terpilih' => $usulan->ikus()->pluck('ikus.id')->all(),
        ];
    }

    public function update(Request $request, Usulan $usulan): RedirectResponse
    {
        Gate::authorize('update', $usulan);

        $data = $request->validate([
            'ikus' => ['array'],
            'ikus.*' => ['integer', Rule::exists('ikus', 'id')->where('tahun', $usulan->tahun->tahun)],
        ], ['ikus.*.exists' => 'IKU yang dipilih bukan IKU tahun anggaran usulan ini.']);

        $usulan->ikus()->sync($data['ikus'] ?? []);

        if (method_exists(UsulanController::class, 'next')) {
            return UsulanController::next($request, $usulan, 'iku');
        }

        return redirect()->route('usulan.edit', [$usulan, 'iku'])->with('success', 'IKU usulan berhasil diperbarui.');
    }
}
