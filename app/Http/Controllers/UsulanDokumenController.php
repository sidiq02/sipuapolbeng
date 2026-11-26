<?php

namespace App\Http\Controllers;

use App\Models\Usulan;
use App\Models\UsulanDokumen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** US-10: data dukung RAB. File disimpan privat dan hanya bisa diunduh lewat route yang dicek policy. */
class UsulanDokumenController extends Controller
{
    public const MAKS_DOKUMEN = 20;

    public function store(Request $request, Usulan $usulan): RedirectResponse
    {
        // Otorisasi pengusul pemilik usulan: izinkan status Draft dan Perlu Perbaikan
        Gate::authorize('update', $usulan);

        $kategoriValid = array_merge(
            array_keys(UsulanDokumen::KATEGORI),
            array_keys(UsulanDokumen::KATEGORI_LAMA),
        );

        // Kunci lama (mis. 'referensi_harga') dinormalkan lebih dulu agar yang
        // tersimpan selalu kunci terkini ('harga_referensi') dan agar aturan
        // wajib-berkas di bawah dinilai dari kategori yang berlaku.
        $kategori = UsulanDokumen::kategoriBerlaku($request->input('kategori'));

        // `file` hanya wajib untuk kategori berberkas. Kategori bebas berkas
        // (tanpa referensi) boleh disimpan tanpa lampiran, sedangkan kategori
        // lain (mis. harga_referensi) tetap ditolak server bila PDF kosong.
        $request->validate([
            'kategori' => ['required', Rule::in($kategoriValid)],
            'file' => [
                Rule::requiredIf(UsulanDokumen::butuhDokumen($kategori)),
                'nullable',
                'file',
                'mimes:pdf',
                'max:5120',
            ],
        ], [
            'file.required' => 'Pilih file PDF yang akan diunggah.',
            'file.mimes' => 'File harus berformat PDF.',
            'file.max' => 'Ukuran file maksimal 5 MB.',
        ], ['kategori' => 'kategori dokumen']);

        $file = $request->file('file');
        $userId = $request->user()->id;

        if ($file === null) {
            // Kategori bebas berkas: simpan penanda kategori tanpa file agar
            // pilihan pengusul tetap terbaca dari record usulan_dokumens.
            UsulanDokumen::catatKategori($usulan, $kategori, $userId);

            return $this->kembaliKeDokumen($usulan, 'Kategori tanpa referensi disimpan.');
        }

        // Hapus baris catatan kategori (nama_asli berawalan AWALAN_CATATAN,
        // atau baris tanpa path) SEBELUM membuat baris berkas. Tanpa ini baris
        // '[kategori]...' lama akan tertinggal dan tampil sebagai baris ganda.
        UsulanDokumen::query()
            ->where('usulan_id', $usulan->getKey())
            ->penandaKategori()
            ->delete();

        $jumlahBerkas = UsulanDokumen::query()
            ->where('usulan_id', $usulan->getKey())
            ->berkas()
            ->count();

        if ($jumlahBerkas >= self::MAKS_DOKUMEN) {
            return back()->withErrors(['file' => 'Maksimal '.self::MAKS_DOKUMEN.' dokumen per usulan.']);
        }

        $path = $file->store("usulan/{$usulan->id}", 'local');

        $usulan->dokumens()->create([
            'kategori' => $kategori,
            'nama_asli' => $file->getClientOriginalName(),
            'path' => $path,
            'ukuran' => $file->getSize(),
            'uploaded_by' => $userId,
        ]);

        return $this->kembaliKeDokumen($usulan, 'Dokumen berhasil diunggah.');
    }

    private function kembaliKeDokumen(Usulan $usulan, string $pesan): RedirectResponse
    {
        return redirect()->route('usulan.edit', [$usulan, 'dokumen'])->with('success', $pesan);
    }

    public function download(Usulan $usulan, UsulanDokumen $dokumen): StreamedResponse
    {
        Gate::authorize('view', $usulan);

        abort_unless(Storage::disk('local')->exists($dokumen->path), 404);

        return Storage::disk('local')->response($dokumen->path, $dokumen->nama_asli, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function destroy(Usulan $usulan, UsulanDokumen $dokumen): RedirectResponse
    {
        // Otorisasi pengusul pemilik usulan: izinkan status Draft dan Perlu Perbaikan
        Gate::authorize('update', $usulan);

        Storage::disk('local')->delete($dokumen->path);
        $dokumen->delete();

        return redirect()->route('usulan.edit', [$usulan, 'dokumen'])->with('success', "Dokumen {$dokumen->nama_asli} dihapus.");
    }
}
