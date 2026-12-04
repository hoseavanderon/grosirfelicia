<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class BarangKeluarLog extends Model
{
    use SoftDeletes;

    protected $table = 'barang_keluar_logs';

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
