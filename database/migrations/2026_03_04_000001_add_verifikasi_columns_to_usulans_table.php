<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menambah kolom hasil verifikasi terakhir pada tabel `usulans`:
 * catatan verifikasi, tanggal verifikasi, dan pengguna yang memverifikasi.
 * Ketiganya diisi server-side oleh VerifikasiController saat SPI (dan Wadir)
 * menyimpan keputusan, sehingga hasil tetap tersedia setelah halaman dimuat
 * ulang tanpa bergantung pada baris log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usulans', function (Blueprint $table) {
            if (! Schema::hasColumn('usulans', 'catatan_verifikasi')) {
                $table->text('catatan_verifikasi')->nullable();
            }

            if (! Schema::hasColumn('usulans', 'verified_at')) {
                $table->timestamp('verified_at')->nullable();
            }

            if (! Schema::hasColumn('usulans', 'diverifikasi_oleh')) {
                $table->unsignedBigInteger('diverifikasi_oleh')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('usulans', function (Blueprint $table) {
            foreach (['catatan_verifikasi', 'verified_at', 'diverifikasi_oleh'] as $kolom) {
                if (Schema::hasColumn('usulans', $kolom)) {
                    $table->dropColumn($kolom);
                }
            }
        });
    }
};
