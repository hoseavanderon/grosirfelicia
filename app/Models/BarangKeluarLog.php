<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Throwable;

class BarangKeluarLog extends Model
{
    use SoftDeletes;

    protected $table = 'barang_keluar_logs';

    public static function ensureTable(): void
    {
        if (Schema::hasTable('barang_keluar_logs')) {
            return;
        }

        try {
            Schema::create('barang_keluar_logs', function (Blueprint $table) {
                self::defineTable($table, true);
            });
        } catch (Throwable) {
            Schema::dropIfExists('barang_keluar_logs');

            Schema::create('barang_keluar_logs', function (Blueprint $table) {
                self::defineTable($table, false);
            });
        }
    }

    private static function defineTable(Blueprint $table, bool $withForeignKeys): void
    {
        $table->id();

        if ($withForeignKeys) {
            $table->foreignId('detail_product_id')->constrained('detail_products')->cascadeOnDelete();
        } else {
            $table->unsignedBigInteger('detail_product_id')->index();
        }

        $table->unsignedInteger('jumlah_keluar');
        $table->string('nomor_nota')->nullable();
        $table->boolean('kembali_ke_pusat')->default(false);
        $table->date('tanggal_keluar');

        if ($withForeignKeys) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
        } else {
            $table->unsignedBigInteger('user_id')->index();
        }

        $table->timestamps();
        $table->softDeletes();
    }

    protected $fillable = [
        'detail_product_id',
        'jumlah_keluar',
        'nomor_nota',
        'kembali_ke_pusat',
        'tanggal_keluar',
        'user_id',
    ];

    protected $casts = [
        'tanggal_keluar' => 'date',
        'kembali_ke_pusat' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function detailProduct(): BelongsTo
    {
        return $this->belongsTo(DetailProduct::class);
    }
}
