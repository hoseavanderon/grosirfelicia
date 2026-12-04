<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('jejak_produk', 'keterangan')) {
            return;
        }

        Schema::table('jejak_produk', function (Blueprint $table) {
            $table->string('keterangan')->nullable()->after('nomor_nota');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('jejak_produk', 'keterangan')) {
            return;
        }

        Schema::table('jejak_produk', function (Blueprint $table) {
            $table->dropColumn('keterangan');
        });
    }
};
