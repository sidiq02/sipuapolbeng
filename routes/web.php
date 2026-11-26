<?php

use App\Http\Controllers\AkunBelanjaController;
use App\Http\Controllers\DashboardController;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Controllers\DokumenCetakController;
use App\Http\Controllers\IkuController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TahunController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UsulanController;
use App\Http\Controllers\UsulanDokumenController;
use App\Http\Controllers\UsulanIkuController;
use App\Http\Controllers\UsulanRabController;
use App\Http\Controllers\VerifikasiController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

Route::aliasMiddleware('active', EnsureUserIsActive::class);
Route::aliasMiddleware('role', RoleMiddleware::class);

// Menegakkan skema HTTPS pada URL generator ketika request memakai HTTPS, di balik proxy/tunnel, atau environment produksi
if (request()->isSecure() || request()->header('X-Forwarded-Proto') === 'https' || request()->server('HTTP_X_FORWARDED_PROTO') === 'https' || str_starts_with((string) config('app.url'), 'https://') || app()->environment('production')) {
    URL::forceScheme('https');
}

Route::get('/', function () {
    try {
        return redirect('/dashboard');
    } catch (\Throwable $e) {
        report($e);

        return redirect('/login');
    }
});

Route::middleware(['auth', 'active'])->group(function () {
    // Semua peran
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Dashboard terpisah per peran, dilindungi middleware role.
    Route::get('/dashboard/admin', [DashboardController::class, 'admin'])
        ->middleware('role:admin')->name('dashboard.admin');
    Route::get('/dashboard/pengusul', [DashboardController::class, 'pengusul'])
        ->middleware('role:pengusul')->name('dashboard.pengusul');
    Route::get('/dashboard/spi', [DashboardController::class, 'spi'])
        ->middleware('role:spi')->name('dashboard.spi');
    Route::get('/dashboard/verifikator', [DashboardController::class, 'verifikator'])
        ->middleware('role:perencanaan,wadir,spi,direktur')->name('dashboard.verifikator');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    // Administrator: master data & pengguna
    Route::middleware('role:admin')->group(function () {
        Route::resource('users', UserController::class)->except('show');
        Route::resource('unit', UnitController::class)->except('show');
        Route::resource('tahun', TahunController::class)->except('show');
        Route::patch('tahun/{tahun}/aktifkan', [TahunController::class, 'activate'])->name('tahun.activate');
        Route::post('tahun/{tahun}/pagu-unit', [TahunController::class, 'storePaguUnit'])->name('tahun.pagu-unit.store');
        Route::put('tahun/{tahun}/pagu-unit/{paguUnit}', [TahunController::class, 'updatePaguUnit'])->name('tahun.pagu-unit.update');
        Route::delete('tahun/{tahun}/pagu-unit/{paguUnit}', [TahunController::class, 'destroyPaguUnit'])->name('tahun.pagu-unit.destroy');
        Route::resource('akun-belanja', AkunBelanjaController::class)->except('show');
        Route::resource('iku', IkuController::class)->except('show')->middleware('role:admin');
    });

    // Pengusul: menyusun dan mengirim usulan (Sprint 2)
    Route::middleware('role:pengusul')->prefix('usulan')->name('usulan.')->group(function () {
        Route::get('/', [UsulanController::class, 'index'])->name('index');
        Route::get('/buat', [UsulanController::class, 'create'])->name('create');
        Route::get('/rkt', [DokumenCetakController::class, 'cetakRkt'])->name('rkt');
        Route::get('/cetak-rkt', [DokumenCetakController::class, 'cetakRkt'])->name('cetak-rkt');
        Route::post('/cetak-massal-rkakl', [DokumenCetakController::class, 'cetakMassalRkakl'])->name('cetak-massal-rkakl');
        Route::post('/cetak-rkt-terpilih', [DokumenCetakController::class, 'cetakRktTerpilih'])->name('cetak-rkt-terpilih');
        Route::post('/rkakl/massal', [DokumenCetakController::class, 'cetakMassalRkakl'])->name('rkakl.massal');
        Route::post('/rkt/terpilih', [DokumenCetakController::class, 'cetakRktTerpilih'])->name('rkt.terpilih');
        Route::get('/{usulan}/rkakl', [DokumenCetakController::class, 'cetakRkakl'])->name('rkakl');
        Route::get('/{usulan}/cetak-rkakl', [DokumenCetakController::class, 'cetakRkakl'])->name('cetak-rkakl');
        Route::get('/{usulan}/rkt', [DokumenCetakController::class, 'cetakRkt'])->name('usulan-rkt');
        Route::get('/{usulan}/tor', [DokumenCetakController::class, 'cetakTor'])->name('tor');
        Route::get('/{usulan}/cetak-tor', [DokumenCetakController::class, 'cetakTor'])->name('cetak-tor');
        Route::get('/{usulan}/rab/cetak', [DokumenCetakController::class, 'cetakRab'])->name('rab.cetak');
        Route::get('/{usulan}/cetak-rab', [DokumenCetakController::class, 'cetakRab'])->name('cetak-rab');
        Route::post('/', [UsulanController::class, 'store'])->name('store');
        Route::get('/{usulan}/ubah/{step?}', [UsulanController::class, 'edit'])->name('edit');
        Route::put('/{usulan}/info', [UsulanController::class, 'updateInfo'])->name('info');
        Route::put('/{usulan}/kak', [UsulanController::class, 'updateKak'])->name('kak');
        Route::put('/{usulan}/rab', [UsulanController::class, 'updateRab'])->name('rab');
        Route::get('/{usulan}/rab/template', [UsulanRabController::class, 'template'])->name('rab.template');
        Route::post('/{usulan}/rab/import', [UsulanRabController::class, 'import'])->name('rab.import');
        Route::put('/{usulan}/iku', [UsulanIkuController::class, 'update'])->name('iku');
        Route::post('/{usulan}/dokumen', [UsulanDokumenController::class, 'store'])->name('dokumen.store');
        Route::delete('/{usulan}/dokumen/{dokumen}', [UsulanDokumenController::class, 'destroy'])->name('dokumen.destroy')->scopeBindings();
        Route::post('/{usulan}/kirim', [UsulanController::class, 'kirim'])->name('kirim');
        Route::delete('/{usulan}', [UsulanController::class, 'destroy'])->name('destroy');
    });

    // Detail usulan: pengusul membuka usulan unitnya, Perencanaan memantau
    // usulan yang sudah diajukan, dan verifikator membuka usulan pada tahapnya
    // (Wadir/SPI/Direktur). Hak akses sesungguhnya tetap dijaga Gate "view" di
    // UsulanController sehingga usulan di luar tahapnya tetap ditolak 403.
    Route::middleware('role:pengusul,perencanaan,wadir,spi,direktur')->prefix('usulan')->name('usulan.')->group(function () {
        Route::get('/{usulan}', [UsulanController::class, 'show'])->name('show');
    });

    // Daftar usulan berstatus Diajukan untuk Perencanaan (baca-saja).
    Route::middleware(['auth', 'verified', 'role:perencanaan'])->group(function () {
        Route::get('/verifikasi/usulan', [VerifikasiController::class, 'usulanDiajukan'])->name('verifikasi.usulan.index');
    });

    // Verifikator: antrean dan keputusan verifikasi (Sprint 3).
    //
    // Satu grup memuat seluruh jalur verifikasi: halaman verifikasi
    // (GET /verifikasi/{usulan}/periksa dengan alias GET /usulan/{usulan}/verifikasi)
    // dan aksi keputusan (POST /usulan/{usulan}/verifikasi serta
    // POST /verifikasi/{usulan}/keputusan). Daftar peran sengaja tidak pernah
    // memuat unit kerja; hanya Perencanaan, Wadir, SPI, dan Direktur. Peran
    // yang membuka tahap lain tetap ditolak 403 oleh VerifikasiController.
    //
    // EnsureUserIsActive ('active') selalu didaftarkan lebih dulu daripada
    // RoleMiddleware ('role') agar akun nonaktif ditolak sebagai tamu sebelum
    // pemeriksaan peran dijalankan.
    Route::middleware(['active', 'role:perencanaan,wadir,spi,direktur'])->group(function () {
        Route::get('/verifikasi', [VerifikasiController::class, 'index'])->name('verifikasi.index');
        // Detail baca-saja usulan yang telah diteruskan Wadir (DiSpi ke atas)
        // untuk Wadir, SPI, Direktur, dan Perencanaan. Wajib dideklarasikan
        // sebelum /verifikasi/{usulan}/periksa agar tidak tertukar dengan
        // parameter rute periksa.
        Route::get('/verifikasi/{usulan}', [VerifikasiController::class, 'show'])
            ->whereNumber('usulan')->name('verifikasi.show');
        Route::get('/verifikasi/{usulan}/periksa', [VerifikasiController::class, 'periksa'])->name('verifikasi.periksa');
        // Alias halaman verifikasi pada jalur usulan. Middleware peran pada
        // grup ini menyaring lebih dulu, lalu VerifikasiController@periksa
        // memastikan hanya pemilik tahap aktif (Perencanaan saat Diajukan)
        // yang boleh membukanya.
        Route::get('/usulan/{usulan}/verifikasi', [VerifikasiController::class, 'periksa'])
            ->name('verifikasi.usulan.periksa');
        Route::post('/verifikasi/{usulan}/keterangan', [VerifikasiController::class, 'simpanKeterangan'])->name('verifikasi.keterangan');
        // Keputusan final Direktur (Approve/Reject). Grup sudah membatasi ke
        // empat peran verifikator; middleware tambahan mempersempit ke Direktur
        // tanpa melonggarkan daftar peran grup.
        Route::post('/verifikasi/{usulan}/keputusan', [VerifikasiController::class, 'putuskanDirektur'])
            ->middleware('role:direktur')->name('verifikasi.keputusan');
        // Aksi keputusan verifikasi (US: hasil verifikasi + rekomendasi). Rute
        // ini dipakai form panel Perencanaan, Wadir, dan SPI; nama rute
        // verifikasi.proses juga menjadi jalur keputusan tahap Direktur.
        // Izin tahap aktif dicek di VerifikasiController@proses (peran pemilik
        // tahap + Perencanaan pada status diajukan) sehingga peran di luar
        // tahapnya tetap ditolak 403.
        Route::post('/usulan/{usulan}/verifikasi', [VerifikasiController::class, 'proses'])->name('verifikasi.proses');
    });

    // Penilaian prioritas usulan (US-20), khusus Perencanaan.
    // Satu-satunya jalur penyimpanan: tepat satu GET form (verifikasi.prioritas)
    // dan tepat satu POST simpan (verifikasi.prioritas.store). Tidak ada rute POST
    // lama bernama verifikasi.prioritas.
    Route::middleware('role:perencanaan')->group(function () {
        Route::get('/verifikasi/{usulan}/prioritas', [VerifikasiController::class, 'formPrioritas'])->name('verifikasi.prioritas');
        Route::post('/usulan/{usulan}/prioritas', [VerifikasiController::class, 'simpanPrioritas'])->name('verifikasi.prioritas.store');

        // Penilaian skor K1–K5 (bobot 30/25/20/15/10) dengan validasi 1–5 dan
        // total skor terbobot 2 desimal, disimpan ke kolom prioritas_skor_*.
        Route::post('/usulan/{usulan}/penilaian', [VerifikasiController::class, 'simpanPenilaian'])->name('verifikasi.penilaian.store');
    });

    // Laporan usulan final untuk Pengusul (serta Perencanaan dan Direktur)
    Route::get('/laporan/usulan', [LaporanController::class, 'usulan'])
        ->middleware('role:pengusul,perencanaan,direktur')
        ->name('laporan.usulan');

    // Laporan (Sprint 4). Hak akses per jenis laporan dicek di LaporanController.
    Route::middleware('role:pengusul,perencanaan,wadir,direktur')->group(function () {
        Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
        Route::get('/laporan/filter', [LaporanController::class, 'index'])->name('laporan.filter');
        Route::get('/laporan/{jenis}/filter', [LaporanController::class, 'show'])->name('laporan.show.filter');
        Route::get('/laporan/{jenis}/ekspor/{format?}', [LaporanController::class, 'ekspor'])->name('laporan.ekspor');
        Route::get('/laporan/{jenis}/export/{format?}', [LaporanController::class, 'export'])->name('laporan.export');
        Route::get('/laporan/{jenis}/pdf', [LaporanController::class, 'eksporPdf'])->name('laporan.pdf');
        Route::get('/laporan/{jenis}/excel', [LaporanController::class, 'eksporExcel'])->name('laporan.excel');
        Route::get('/laporan/{jenis}/csv', [LaporanController::class, 'eksporCsv'])->name('laporan.csv');
        Route::get('/laporan/{jenis}', [LaporanController::class, 'show'])->name('laporan.show');
    });

    // Rute cetak dokumen RKAKL, RKT, TOR, & RAB
    Route::middleware('role:pengusul')->group(function () {
        Route::get('/cetak/rkakl/{usulan}', [DokumenCetakController::class, 'cetakRkakl'])->name('cetak.rkakl');
        Route::post('/cetak/rkakl/massal', [DokumenCetakController::class, 'cetakMassalRkakl'])->name('cetak.rkakl.massal');
        Route::post('/cetak/rkakl-massal', [DokumenCetakController::class, 'cetakMassalRkakl'])->name('cetak.rkakl-massal');
        Route::post('/cetak/massal-rkakl', [DokumenCetakController::class, 'cetakMassalRkakl'])->name('cetak.massal-rkakl');
        Route::post('/cetak/rkakl', [DokumenCetakController::class, 'cetakMassalRkakl'])->name('cetak.rkakl.post');

        Route::get('/cetak/rkt', [DokumenCetakController::class, 'cetakRkt'])->name('cetak.rkt');
        Route::post('/cetak/rkt/terpilih', [DokumenCetakController::class, 'cetakRktTerpilih'])->name('cetak.rkt.terpilih');
        Route::post('/cetak/rkt-terpilih', [DokumenCetakController::class, 'cetakRktTerpilih'])->name('cetak.rkt-terpilih');
        Route::post('/cetak/rkt/massal', [DokumenCetakController::class, 'cetakRktTerpilih'])->name('cetak.rkt.massal');
        Route::post('/cetak/massal-rkt', [DokumenCetakController::class, 'cetakRktTerpilih'])->name('cetak.massal-rkt');
        Route::post('/cetak/rkt-massal', [DokumenCetakController::class, 'cetakRktTerpilih'])->name('cetak.rkt-massal');
        Route::post('/cetak/rkt', [DokumenCetakController::class, 'cetakRktTerpilih'])->name('cetak.rkt.post');

        Route::get('/cetak/tor/{usulan}', [DokumenCetakController::class, 'cetakTor'])->name('cetak.tor');
        Route::get('/cetak/rab/{usulan}', [DokumenCetakController::class, 'cetakRab'])->name('cetak.rab');

        // Cetak massal pada laporan usulan final
        Route::post('/laporan/usulan/cetak-rkakl', [DokumenCetakController::class, 'cetakMassalRkakl'])->name('laporan.usulan.cetak-rkakl');
        Route::post('/laporan/usulan/cetak-rkt', [DokumenCetakController::class, 'cetakRktTerpilih'])->name('laporan.usulan.cetak-rkt');
        Route::post('/laporan/cetak-rkakl', [DokumenCetakController::class, 'cetakMassalRkakl'])->name('laporan.cetak-rkakl');
        Route::post('/laporan/cetak-rkt', [DokumenCetakController::class, 'cetakRktTerpilih'])->name('laporan.cetak-rkt');
    });
    Route::get('/usulan/{usulan}/dokumen/{dokumen}', [UsulanDokumenController::class, 'download'])
        ->name('usulan.dokumen.download')->scopeBindings();
});

require __DIR__.'/auth.php';