<?php

use App\Models\AkunBelanja;
use App\Models\PaguUnit;
use App\Models\Tahun;
use App\Models\Unit;
use App\Models\User;
use App\Models\Usulan;

beforeEach(function () {
    $this->tahun = Tahun::create(['tahun' => 2026, 'status' => true]);
    $this->unit = Unit::create(['unit_id' => 'TI', 'nama_unit' => 'Teknik Informatika', 'jenis' => 'Jurusan']);
    $this->pengusul = User::factory()->role('pengusul')->create(['unit_id' => $this->unit->id]);
    AkunBelanja::create(['kode_akun' => '521211', 'nama_akun' => 'Belanja Bahan', 'jenis_belanja' => 'Barang']);
});

test('validasi batas pagu diaktifkan jika pagu > 0 dan diblokir jika melebihi', function () {
    PaguUnit::create(['tahun_id' => $this->tahun->id, 'unit_id' => $this->unit->id, 'nominal' => 1000000]);

    $this->actingAs($this->pengusul)->post('/usulan', ['judul_kegiatan' => 'Kegiatan 1']);
    $usulan = Usulan::first();

    // Melebihi pagu (1.000.000)
    $this->put("/usulan/{$usulan->id}/rab", ['items' => [
        ['kode_akun' => '521211', 'uraian' => 'Alat', 'volume' => 1, 'satuan' => 'Unit', 'harga_satuan' => 1500000],
    ]])->assertSessionHasErrors('items');
});

test('validasi batas pagu dinonaktifkan jika pagu bernilai 0 atau null', function () {
    // Pagu null atau 0
    PaguUnit::create(['tahun_id' => $this->tahun->id, 'unit_id' => $this->unit->id, 'nominal' => 0]);

    $this->actingAs($this->pengusul)->post('/usulan', ['judul_kegiatan' => 'Kegiatan 2']);
    $usulan = Usulan::first();

    // RAB besar melebihi 0 tetapi pagu 0/null, sehingga lolos validasi batas pagu
    $this->put("/usulan/{$usulan->id}/rab", ['items' => [
        ['kode_akun' => '521211', 'uraian' => 'Alat Mahal', 'volume' => 1, 'satuan' => 'Unit', 'harga_satuan' => 50000000],
    ]])->assertSessionHasNoErrors()->assertRedirect();

    expect((float) $usulan->fresh()->total_rab)->toBe(50000000.0);
});
