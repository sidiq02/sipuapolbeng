<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Memastikan struktur tabel `usulan_dokumens` mendukung pencatatan kategori
 * tanpa file (kolom kategori, nama_asli, path, ukuran, uploaded_by) sekaligus
 * index (usulan_id, nama_asli) yang dipakai saat mencari/menyimpan satu baris
 * catatan kategori per usulan.
 */
return new class extends Migration
{
    private const INDEX_NAME = 'usulan_dokumens_usulan_id_nama_asli_index';

    public function up(): void
    {
        if (! Schema::hasTable('usulan_dokumens')) {
            Schema::create('usulan_dokumens', function (Blueprint $table) {
                $table->id();
                $table->foreignId('usulan_id')->constrained('usulans')->cascadeOnDelete();
                $table->string('kategori', 50);
                $table->string('nama_asli');
                $table->string('path')->default('');
                $table->unsignedInteger('ukuran')->default(0);
                $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
                $table->timestamps();
                $table->index(['usulan_id', 'nama_asli'], self::INDEX_NAME);
            });

            return;
        }

        $kolom = [
            'kategori' => fn (Blueprint $table) => $table->string('kategori', 50)->default(''),
            'nama_asli' => fn (Blueprint $table) => $table->string('nama_asli')->default(''),
            'path' => fn (Blueprint $table) => $table->string('path')->default(''),
            'ukuran' => fn (Blueprint $table) => $table->unsignedInteger('ukuran')->default(0),
            'uploaded_by' => fn (Blueprint $table) => $table->unsignedBigInteger('uploaded_by')->default(0),
        ];

        foreach ($kolom as $nama => $tambah) {
            if (! Schema::hasColumn('usulan_dokumens', $nama)) {
                Schema::table('usulan_dokumens', $tambah);
            }
        }

        if (! Schema::hasIndex('usulan_dokumens', ['usulan_id', 'nama_asli'])) {
            Schema::table('usulan_dokumens', function (Blueprint $table) {
                $table->index(['usulan_id', 'nama_asli'], self::INDEX_NAME);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('usulan_dokumens')
            && Schema::hasIndex('usulan_dokumens', self::INDEX_NAME)) {
            Schema::table('usulan_dokumens', function (Blueprint $table) {
                $table->dropIndex(self::INDEX_NAME);
            });
        }
    }
};
