<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pagu_units')) {
            Schema::create('pagu_units', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tahun_id')->constrained('tahuns')->cascadeOnDelete();
                $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
                $table->decimal('nominal', 18, 2)->default(0);
                $table->timestamps();

                $table->unique(['tahun_id', 'unit_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pagu_units');
    }
};
