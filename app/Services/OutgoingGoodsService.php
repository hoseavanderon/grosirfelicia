<?php

namespace App\Services;

use App\Models\BarangKeluarLog;
use App\Models\DetailProduct;
use App\Models\Product;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OutgoingGoodsService
{
    public function __construct(
        private readonly JejakProdukService $jejakProdukService,
        private readonly ProductStockService $productStockService,
    ) {}

    /**
     * @param  array<int, array{product_id: int, expired: string, quantity: int, kembali_ke_pusat: bool}>  $rows
     * @return Collection<int, BarangKeluarLog>
     */
    public function process(int $userId, array $rows): Collection
    {
        $tanggalKeluar = now()->toDateString();

        return DB::transaction(function () use ($userId, $rows, $tanggalKeluar) {
            $logs = collect();

            foreach ($rows as $row) {
                $product = Product::query()
                    ->where('user_id', $userId)
                    ->lockForUpdate()
                    ->findOrFail($row['product_id']);

                $detailProduct = $this->deductFromExpiry(
                    $product,
                    $row['expired'],
                    (int) $row['quantity'],
                );

                $kembaliKePusat = (bool) ($row['kembali_ke_pusat'] ?? false);
                $nomorNota = $this->jejakProdukService->generateGoodsIssueNota();

                $this->jejakProdukService->logKeluarEntry(
                    $userId,
                    $product->id,
                    (int) $row['quantity'],
                    $nomorNota,
                    $kembaliKePusat ? 'Pusat' : null,
                );

                $this->productStockService->markNeedsStockCheck($product->id);

                $logs->push(
                    BarangKeluarLog::create([
                        'detail_product_id' => $detailProduct->id,
                        'jumlah_keluar' => $row['quantity'],
                        'nomor_nota' => $nomorNota,
                        'kembali_ke_pusat' => $kembaliKePusat,
                        'tanggal_keluar' => $tanggalKeluar,
                        'user_id' => $userId,
                    ]),
                );
            }

            return $logs;
        });
    }

    public function deleteLog(int $userId, int $logId): array
    {
        return DB::transaction(function () use ($userId, $logId) {
            $log = BarangKeluarLog::query()
                ->with(['detailProduct'])
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->findOrFail($logId);

            $detailProduct = DetailProduct::query()
                ->where('id', $log->detail_product_id)
                ->lockForUpdate()
                ->firstOrFail();

            $detailProduct->increment('stok', $log->jumlah_keluar);

            $this->jejakProdukService->logBatalKeluarEntry(
                $userId,
                (int) $detailProduct->product_id,
                (int) $log->jumlah_keluar,
                $log->nomor_nota,
                $log->kembali_ke_pusat ? 'Pusat' : null,
            );

            $this->productStockService->markNeedsStockCheck((int) $detailProduct->product_id);

            $dateKey = $log->tanggal_keluar->toDateString();

            $log->delete();

            $remaining = BarangKeluarLog::query()
                ->where('user_id', $userId)
                ->whereDate('tanggal_keluar', $dateKey)
                ->count();

            return [
                'date_key' => $dateKey,
                'remaining_count' => $remaining,
            ];
        });
    }

    public function formatExpired(?Carbon $date): string
    {
        return $date?->format('d/m/Y') ?? '-';
    }

    private function deductFromExpiry(Product $product, string $expired, int $quantity): DetailProduct
    {
        $details = DetailProduct::query()
            ->where('product_id', $product->id)
            ->whereDate('expired', $expired)
            ->lockForUpdate()
            ->orderBy('id')
            ->get();

        $available = (int) $details->sum('stok');

        if ($details->isEmpty() || $available <= 0) {
            throw ValidationException::withMessages([
                'rows' => "Stok {$product->nama_produk} untuk tanggal expired ini tidak ditemukan.",
            ]);
        }

        if ($available < $quantity) {
            throw ValidationException::withMessages([
                'rows' => "Stok {$product->nama_produk} tidak cukup. Sisa stok {$available} pcs.",
            ]);
        }

        $remaining = $quantity;
        $primary = null;

        foreach ($details as $detail) {
            if ($remaining <= 0) {
                break;
            }

            $take = min((int) $detail->stok, $remaining);

            if ($take <= 0) {
                continue;
            }

            $detail->decrement('stok', $take);
            $remaining -= $take;
            $primary ??= $detail;
        }

        return $primary;
    }
}
