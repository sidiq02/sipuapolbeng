<?php

use App\Enums\KeputusanVerifikasi as K;
use App\Enums\PrioritasUsulan;
use App\Enums\StatusUsulan as S;
use App\Http\Middleware\RoleMiddleware;
use App\Models\AkunBelanja;
use App\Models\Iku;
use App\Models\Tahun;
use App\Models\Unit;
use App\Models\User;
use App\Models\Usulan;
use App\Services\UsulanWorkflow;

beforeEach(function () {
    $this->withoutMiddleware(RoleMiddleware::class);

    $this->tahun = Tahun::create(['tahun' => 2026, 'status' => true]);
    $this->unit = Unit::create(['unit_id' => 'TI', 'nama_unit' => 'Teknik Informatika', 'jenis' => 'Jurusan']);
    AkunBelanja::create(['kode_akun' => '521211', 'nama_akun' => 'Belanja Bahan', 'jenis_belanja' => 'Barang']);
    $this->iku = Iku::create(['kode_iku' => 'IKU1', 'nama_iku' => 'Lulusan bekerja', 'sifat' => 'Wajib', 'tahun' => 2026]);

    $this->pengusul = User::factory()->role(User::ROLE_PENGUSUL)->create(['unit_id' => $this->unit->id]);
    $this->perencanaan = User::factory()->role(User::ROLE_PERENCANAAN)->create();
    $this->wadir = User::factory()->role(User::ROLE_WADIR)->create();
    $this->spi = User::factory()->role(User::ROLE_SPI)->create();
    $this->direktur = User::factory()->role(User::ROLE_DIREKTUR)->create();
});

function verifikasiKeputusanUsulan($test, S $status, bool $denganPrioritas = false): Usulan
{
    $usulan = app(UsulanWorkflow::class)->buat($test->pengusul, [
        'program' => 'Pendidikan',
        'hasil' => 'Lulusan kompeten',
        'judul_kegiatan' => 'Pelatihan Sertifikasi',
        'jenis_output' => 'Mahasiswa',
        'volume_output' => 40,
        'satuan_output' => 'Orang',
        'waktu_mulai' => '2026-03-01',
        'waktu_selesai' => '2026-03-31',
    ] + collect(Usulan::WAJIB_KAK)->map(fn (string $label) => "Isi {$label}")->all());

    $usulan->rabItems()->create([
        'kode_akun' => '521211',
        'uraian' => 'ATK',
        'volume' => 1,
        'satuan' => 'Paket',
        'harga_satuan' => 500000,
        'jumlah' => 500000,
    ]);
    $usulan->hitungTotalRab();
    $usulan->ikus()->attach($test->iku);
    $usulan->dokumens()->create([
        'kategori' => 'lainnya',
        'nama_asli' => 'a.pdf',
        'path' => 'x/a.pdf',
        'ukuran' => 1000,
        'uploaded_by' => $test->pengusul->id,
    ]);

    $usulan->status = $status;
    $usulan->submitted_at = now();

    if ($denganPrioritas) {
        $usulan->prioritas = PrioritasUsulan::TINGGI;
    }

    $usulan->save();

    return $usulan->fresh();
}

function verifikasiKeputusanKirim($test, string $peran, Usulan $usulan, K $keputusan, ?string $catatan = null)
{
    $payload = array_filter([
        'keputusan' => $keputusan->value,
        'catatan' => $catatan,
    ], fn ($nilai) => $nilai !== null);

    if ($peran === User::ROLE_DIREKTUR) {
        return $test->actingAs($test->direktur)->post(route('verifikasi.keputusan', $usulan), $payload);
    }

    $payload['status'] = $usulan->status->value;

    return $test->actingAs($test->{$peran})->post(route('verifikasi.proses', $usulan), $payload);
}

function verifikasiKeputusanPesan(string $peran, K $keputusan, Usulan $usulan): array
{
    return match ($peran) {
        User::ROLE_PERENCANAAN => match ($keputusan) {
            K::Teruskan => ['success', "Usulan {$usulan->nomor} diteruskan ke tahap Verifikasi Wadir."],
            K::Kembalikan => ['status', 'Usulan dikembalikan untuk perbaikan.'],
            default => ['success', "Usulan {$usulan->nomor} ditolak."],
        },
        User::ROLE_WADIR => match ($keputusan) {
            K::Teruskan => ['success', "Usulan {$usulan->nomor} disetujui dan diteruskan ke SPI."],
            K::Kembalikan => ['success', "Usulan {$usulan->nomor} dikembalikan untuk perbaikan."],
            default => ['success', "Usulan {$usulan->nomor} ditolak."],
        },
        User::ROLE_SPI => match ($keputusan) {
            K::Teruskan => ['success', "Usulan {$usulan->nomor} disetujui dan diteruskan ke Direktur."],
            K::Kembalikan => ['success', "Usulan {$usulan->nomor} dikembalikan untuk perbaikan."],
            default => ['success', "Usulan {$usulan->nomor} ditolak."],
        },
        default => match ($keputusan) {
            K::Sahkan => ['success', "Usulan {$usulan->nomor} disetujui dan disahkan."],
            default => ['success', "Usulan {$usulan->nomor} ditolak."],
        },
    };
}

function verifikasiKeputusanPastikanPesan($response, array $pesan): void
{
    [$kunci, $teks] = $pesan;
    $response->assertSessionHas($kunci, $teks);
}

test('setiap nilai KeputusanVerifikasi terpetakan ke tepat satu aksi workflow yang sah', function () {
    $peta = K::aksiWorkflow();

    expect($peta)->toHaveCount(count(K::cases()));

    $aksiTerdaftar = collect(UsulanWorkflow::TRANSISI)
        ->flatMap(fn (array $transisi) => array_keys($transisi))
        ->unique();

    foreach (K::cases() as $keputusan) {
        expect($peta)->toHaveKey($keputusan->value);
        expect($peta[$keputusan->value])->toBe($keputusan->aksi());
        expect($aksiTerdaftar->contains($keputusan->aksi()))->toBeTrue();
    }
});

test('keputusan valid di tahap Perencanaan berpindah status dan menampilkan pesan', function (K $keputusan) {
    $asal = S::Diajukan;
    $usulan = verifikasiKeputusanUsulan($this, $asal, true);
    $tujuan = UsulanWorkflow::TRANSISI[$asal->value][$keputusan->aksi()];

    $response = verifikasiKeputusanKirim($this, User::ROLE_PERENCANAAN, $usulan, $keputusan, 'Catatan verifikasi perencanaan yang memadai.');

    $response->assertRedirect(route('verifikasi.index'));
    $usulan->refresh();

    expect($usulan->status)->toBe($tujuan);
    verifikasiKeputusanPastikanPesan($response, verifikasiKeputusanPesan(User::ROLE_PERENCANAAN, $keputusan, $usulan));

    $log = $usulan->logs()->where('aksi', $keputusan->aksi())->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and($log->tahap)->toBe(User::ROLE_PERENCANAAN)
        ->and($log->status_dari)->toBe($asal)
        ->and($log->status_ke)->toBe($tujuan);
})->with([
    'teruskan' => [K::Teruskan],
    'kembalikan' => [K::Kembalikan],
    'tolak' => [K::Tolak],
]);

test('keputusan valid di tahap Wadir berpindah status dan menampilkan pesan', function (K $keputusan) {
    $asal = S::DiWadir;
    $usulan = verifikasiKeputusanUsulan($this, $asal);
    $tujuan = UsulanWorkflow::TRANSISI[$asal->value][$keputusan->aksi()];

    $response = verifikasiKeputusanKirim($this, User::ROLE_WADIR, $usulan, $keputusan, 'Catatan verifikasi wadir yang memadai.');

    $response->assertRedirect(route('verifikasi.index'));
    $usulan->refresh();

    expect($usulan->status)->toBe($tujuan);
    verifikasiKeputusanPastikanPesan($response, verifikasiKeputusanPesan(User::ROLE_WADIR, $keputusan, $usulan));

    $log = $usulan->logs()->where('aksi', $keputusan->aksi())->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and($log->tahap)->toBe(User::ROLE_WADIR)
        ->and($log->status_dari)->toBe($asal)
        ->and($log->status_ke)->toBe($tujuan);
})->with([
    'teruskan' => [K::Teruskan],
    'kembalikan' => [K::Kembalikan],
    'tolak' => [K::Tolak],
]);

test('keputusan valid di tahap SPI berpindah status dan menampilkan pesan', function (K $keputusan) {
    $asal = S::DiSpi;
    $usulan = verifikasiKeputusanUsulan($this, $asal);
    $tujuan = UsulanWorkflow::TRANSISI[$asal->value][$keputusan->aksi()];

    $response = verifikasiKeputusanKirim($this, User::ROLE_SPI, $usulan, $keputusan, 'Catatan verifikasi SPI yang memadai.');

    $response->assertRedirect(route('verifikasi.index'));
    $usulan->refresh();

    expect($usulan->status)->toBe($tujuan);
    verifikasiKeputusanPastikanPesan($response, verifikasiKeputusanPesan(User::ROLE_SPI, $keputusan, $usulan));

    $log = $usulan->logs()->where('aksi', $keputusan->aksi())->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and($log->tahap)->toBe(User::ROLE_SPI)
        ->and($log->status_dari)->toBe($asal)
        ->and($log->status_ke)->toBe($tujuan);
})->with([
    'teruskan' => [K::Teruskan],
    'kembalikan' => [K::Kembalikan],
    'tolak' => [K::Tolak],
]);

test('keputusan valid di tahap Direktur berpindah status dan menampilkan pesan', function (K $keputusan) {
    $asal = S::DiDirektur;
    $usulan = verifikasiKeputusanUsulan($this, $asal);
    $tujuan = UsulanWorkflow::TRANSISI[$asal->value][$keputusan->aksi()];

    $response = verifikasiKeputusanKirim($this, User::ROLE_DIREKTUR, $usulan, $keputusan, 'Catatan keputusan final direktur.');

    $response->assertRedirect(route('verifikasi.index'));
    $usulan->refresh();

    expect($usulan->status)->toBe($tujuan);
    verifikasiKeputusanPastikanPesan($response, verifikasiKeputusanPesan(User::ROLE_DIREKTUR, $keputusan, $usulan));

    $log = $usulan->logs()->where('aksi', $keputusan->aksi())->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and($log->tahap)->toBe(User::ROLE_DIREKTUR)
        ->and($log->status_dari)->toBe($asal)
        ->and($log->status_ke)->toBe($tujuan);
})->with([
    'sahkan' => [K::Sahkan],
    'tolak' => [K::Tolak],
]);

test('kembalikan atau tolak tanpa catatan selalu gagal validasi pada field catatan', function (string $peran, S $asal, K $keputusan) {
    $usulan = verifikasiKeputusanUsulan($this, $asal, $asal === S::Diajukan);

    $response = verifikasiKeputusanKirim($this, $peran, $usulan, $keputusan);

    $response->assertSessionHasErrors('catatan');
    $usulan->refresh();

    expect($usulan->status)->toBe($asal);
    expect($usulan->logs()->where('aksi', $keputusan->aksi())->exists())->toBeFalse();
})->with([
    'perencanaan-kembalikan' => [User::ROLE_PERENCANAAN, S::Diajukan, K::Kembalikan],
    'perencanaan-tolak' => [User::ROLE_PERENCANAAN, S::Diajukan, K::Tolak],
    'wadir-kembalikan' => [User::ROLE_WADIR, S::DiWadir, K::Kembalikan],
    'wadir-tolak' => [User::ROLE_WADIR, S::DiWadir, K::Tolak],
    'spi-kembalikan' => [User::ROLE_SPI, S::DiSpi, K::Kembalikan],
    'spi-tolak' => [User::ROLE_SPI, S::DiSpi, K::Tolak],
    'direktur-tolak' => [User::ROLE_DIREKTUR, S::DiDirektur, K::Tolak],
]);

test('keputusan yang tidak berlaku pada suatu tahap gagal validasi pada field keputusan', function (string $peran, S $asal, K $keputusan) {
    $usulan = verifikasiKeputusanUsulan($this, $asal, $asal === S::Diajukan);

    $response = verifikasiKeputusanKirim($this, $peran, $usulan, $keputusan, 'Catatan verifikasi yang memadai.');

    $response->assertSessionHasErrors('keputusan');
    $usulan->refresh();

    expect($usulan->status)->toBe($asal);
    expect($usulan->logs()->where('aksi', $keputusan->aksi())->exists())->toBeFalse();
})->with([
    'perencanaan-sahkan' => [User::ROLE_PERENCANAAN, S::Diajukan, K::Sahkan],
    'wadir-sahkan' => [User::ROLE_WADIR, S::DiWadir, K::Sahkan],
    'spi-sahkan' => [User::ROLE_SPI, S::DiSpi, K::Sahkan],
    'direktur-teruskan' => [User::ROLE_DIREKTUR, S::DiDirektur, K::Teruskan],
    'direktur-kembalikan' => [User::ROLE_DIREKTUR, S::DiDirektur, K::Kembalikan],
]);

test('alur keputusan meneruskan dari Diajukan sampai Disahkan sesuai UsulanWorkflow', function () {
    $usulan = verifikasiKeputusanUsulan($this, S::Diajukan, true);

    $tahapan = [
        [User::ROLE_PERENCANAAN, K::Teruskan, S::DiWadir],
        [User::ROLE_WADIR, K::Teruskan, S::DiSpi],
        [User::ROLE_SPI, K::Teruskan, S::DiDirektur],
        [User::ROLE_DIREKTUR, K::Sahkan, S::Disahkan],
    ];

    foreach ($tahapan as [$peran, $keputusan, $tujuan]) {
        verifikasiKeputusanKirim($this, $peran, $usulan->fresh(), $keputusan, 'Lolos verifikasi berjenjang.')
            ->assertRedirect(route('verifikasi.index'));

        $usulan->refresh();
        expect($usulan->status)->toBe($tujuan);
    }

    expect($usulan->logs()->pluck('status_ke')->map(fn ($status) => $status?->value)->all())
        ->toBe(['draft', 'di_wadir', 'di_spi', 'di_direktur', 'disahkan']);
});
