<?php

use App\Support\CopyNameSuggester;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('nama_copy')->nullable()->after('nama_produk');
        });

        $suggester = new CopyNameSuggester();

        DB::table('products')
            ->select(['id', 'nama_produk'])
            ->orderBy('id')
            ->chunkById(200, function ($products) use ($suggester) {
                foreach ($products as $product) {
                    $suggested = $suggester->suggest($product->nama_produk);

                    DB::table('products')
                        ->where('id', $product->id)
                        ->update([
                            'nama_copy' => $suggested !== '' ? $suggested : null,
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('nama_copy');
        });
    }
};
