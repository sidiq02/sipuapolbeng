<?php

namespace App\Http\Controllers;

use App\Http\Requests\TahunRequest;
use App\Models\Iku;
use App\Models\PaguUnit;
use App\Models\Tahun;
use App\Models\Unit;
use App\Models\Usulan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TahunController extends Controller
{
    public function index(): View
    {
        $tahuns = Tahun::ordered()->get();

        return view('tahun.index', compact('tahuns'));
    }

    public function create(): View
    {
        return view('tahun.form', ['tahun' => new Tahun(['tahun' => (Tahun::max('tahun') ?? now()->year) + 1, 'status' => false])]);
    }

    public function store(TahunRequest $request): RedirectResponse
    {
        $tahun = (new Tahun)->saveExclusive($request->validated());

        return redirect()->route('tahun.index')->with('success', "Tahun anggaran {$tahun->tahun} berhasil ditambahkan.");
    }

    public function edit(Tahun $tahun): View
    {
        return view('tahun.form', compact('tahun'));
    }

    public function update(TahunRequest $request, Tahun $tahun): RedirectResponse
    {
        $tahun->saveExclusive($request->validated());

        return redirect()->route('tahun.index')->with('success', "Tahun anggaran {$tahun->tahun} berhasil diperbarui.");
    }

    public function activate(Tahun $tahun): RedirectResponse
    {
        $tahun->activate();

        return back()->with('success', "Tahun anggaran {$tahun->tahun} sekarang aktif.");
    }

    public function destroy(Tahun $tahun): RedirectResponse
    {
        if ($tahun->status) {
            return back()->with('error', "Tahun {$tahun->tahun} sedang aktif. Aktifkan tahun lain dulu sebelum menghapus.");
        }

        if (Usulan::withTrashed()->where('tahun_id', $tahun->id)->exists()) {
            return back()->with('error', "Tahun {$tahun->tahun} sudah memiliki usulan dan tidak bisa dihapus.");
        }

        if (Iku::where('tahun', $tahun->tahun)->exists()) {
            return back()->with('error', "Tahun {$tahun->tahun} masih memiliki data IKU. Hapus IKU tahun ini dulu sebelum menghapus tahun anggaran.");
        }

        $tahun->delete();

        return redirect()->route('tahun.index')->with('success', "Tahun anggaran {$tahun->tahun} berhasil dihapus.");
    }

    public function storePaguUnit(Request $request, Tahun $tahun): RedirectResponse
    {
        $data = $request->validate([
            'unit_id' => [
                'required',
                'exists:units,id',
                Rule::unique('pagu_units')->where(fn ($query) => $query->where('tahun_id', $tahun->id)),
            ],
            'nominal' => ['required', 'numeric', 'min:0'],
        ], [
            'unit_id.unique' => 'Satu unit kerja hanya memiliki satu active baseline pagu untuk setiap tahun anggaran yang berjalan.',
        ]);

        PaguUnit::updateOrCreate(
            ['tahun_id' => $tahun->id, 'unit_id' => $data['unit_id']],
            ['nominal' => $data['nominal']]
        );

        return back()->with('success', 'Pagu unit berhasil disimpan.');
    }

    public function updatePaguUnit(Request $request, Tahun $tahun, PaguUnit $paguUnit): RedirectResponse
    {
        $data = $request->validate([
            'unit_id' => [
                'required',
                'exists:units,id',
                Rule::unique('pagu_units')->where(fn ($query) => $query->where('tahun_id', $tahun->id))->ignore($paguUnit->id),
            ],
            'nominal' => ['required', 'numeric', 'min:0'],
        ], [
            'unit_id.unique' => 'Satu unit kerja hanya memiliki satu active baseline pagu untuk setiap tahun anggaran yang berjalan.',
        ]);

        $paguUnit->update([
            'unit_id' => $data['unit_id'],
            'nominal' => $data['nominal'],
        ]);

        return back()->with('success', 'Pagu unit berhasil diperbarui.');
    }

    public function destroyPaguUnit(Tahun $tahun, PaguUnit $paguUnit): RedirectResponse
    {
        $paguUnit->delete();

        return back()->with('success', 'Pagu unit berhasil dihapus.');
    }
}
