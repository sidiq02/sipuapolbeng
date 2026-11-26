<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usulans', function (Blueprint $table) {
            if (! Schema::hasColumn('usulans', 'prioritas')) {
                $table->string('prioritas')->nullable()->index()->after('status');
            }

            if (! Schema::hasColumn('usulans', 'prioritas_dinilai_oleh')) {
                $table->foreignId('prioritas_dinilai_oleh')->nullable()->after('prioritas')
                    ->constrained('users')->nullOnDelete();
            }

            if (! Schema::hasColumn('usulans', 'prioritas_dinilai_pada')) {
                $table->timestamp('prioritas_dinilai_pada')->nullable()->after('prioritas_dinilai_oleh');
            }
        });

        if (! Schema::hasIndex('usulans', 'usulans_prioritas_index')) {
            Schema::table('usulans', function (Blueprint $table) {
                $table->index('prioritas');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('usulans', 'usulans_prioritas_index')) {
            Schema::table('usulans', function (Blueprint $table) {
                $table->dropIndex('usulans_prioritas_index');
            });
        }

        Schema::table('usulans', function (Blueprint $table) {
            if (Schema::hasColumn('usulans', 'prioritas_dinilai_oleh')) {
                $table->dropConstrainedForeignId('prioritas_dinilai_oleh');
            }

            if (Schema::hasColumn('usulans', 'prioritas_dinilai_pada')) {
                $table->dropColumn('prioritas_dinilai_pada');
            }
        });
    }
};
