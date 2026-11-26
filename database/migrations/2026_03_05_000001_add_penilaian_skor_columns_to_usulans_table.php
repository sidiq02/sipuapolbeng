<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menambah kolom penilaian skor prioritas (K1–K5) beserta total skor terbobot
 * pada tabel `usulans`. Skor per kriteria berupa integer 1–5 dan total disimpan
 * dengan presisi 2 desimal, sesuai output PenilaianPrioritas::hitung().
 *
 * Identitas penilai dan waktu penilaian memakai kolom yang sudah ada
 * (prioritas_dinilai_oleh, prioritas_dinilai_pada) sehingga tidak diduplikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usulans', function (Blueprint $table) {
            foreach (['k1', 'k2', 'k3', 'k4', 'k5'] as $kode) {
                $kolom = 'prioritas_skor_'.$kode;
                if (! Schema::hasColumn('usulans', $kolom)) {
                    $table->unsignedTinyInteger($kolom)->nullable();
                }
            }

            if (! Schema::hasColumn('usulans', 'prioritas_skor_total')) {
                $table->decimal('prioritas_skor_total', 5, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('usulans', function (Blueprint $table) {
            foreach (['k1', 'k2', 'k3', 'k4', 'k5'] as $kode) {
                $kolom = 'prioritas_skor_'.$kode;
                if (Schema::hasColumn('usulans', $kolom)) {
                    $table->dropColumn($kolom);
                }
            }

            if (Schema::hasColumn('usulans', 'prioritas_skor_total')) {
                $table->dropColumn('prioritas_skor_total');
            }
        });
    }
};
