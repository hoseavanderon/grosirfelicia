<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOutgoingGoodsRequest;
use App\Models\BarangKeluarLog;
use App\Models\DetailProduct;
use App\Models\Product;
use App\Services\OutgoingGoodsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

class BarangKeluarController extends Controller
{
    private const DRAFT_KEY = 'outgoing_goods_draft';

    public function __construct(
        private readonly OutgoingGoodsService $outgoingGoodsService,
    ) {}

    public function index()
    {
        return view('pages.barang-keluar.index', [
            'draft' => Session::get(self::draftKey(), []),
            'products' => $this->productChoices(),
        ]);
    }

    public function history()
    {
        return view('pages.barang-keluar.history', [
            'records' => $this->historyRecords(),
        ]);
    }

    public function products(): JsonResponse
    {
        return response()->json([
            'products' => $this->productChoices(),
        ]);
    }

    protected function productChoices()
    {
        $products = Product::query()
            ->where('user_id', Auth::id())
            ->orderBy('sort_order')
            ->get(['id', 'nama_produk']);

        $batches = DetailProduct::query()
            ->whereIn('product_id', $products->pluck('id'))
            ->where('stok', '>', 0)
            ->orderBy('expired')
            ->get(['product_id', 'expired', 'stok'])
            ->groupBy('product_id');

        return $products
            ->map(function (Product $product) use ($batches) {
                $productBatches = ($batches->get($product->id) ?? collect())
                    ->groupBy(fn (DetailProduct $detail) => $detail->expired?->format('Y-m-d'))
                    ->map(function ($group, $expired) {
                        $date = $group->first()->expired;

                        return [
                            'expired' => $expired,
                            'expired_label' => $date?->format('d/m/Y') ?? '-',
                            'stock' => (int) $group->sum('stok'),
                        ];
                    })
                    ->filter(fn (array $batch) => $batch['expired'] && $batch['stock'] > 0)
                    ->values();

                return [
                    'id' => $product->id,
                    'name' => $product->nama_produk,
                    'batches' => $productBatches,
                ];
            })
            ->values();
    }

    public function saveDraft(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'rows' => ['present', 'array'],
            'rows.*.uid' => ['required', 'string'],
            'rows.*.product_id' => ['nullable', 'integer'],
            'rows.*.product_name' => ['nullable', 'string'],
            'rows.*.expired' => ['nullable', 'date'],
            'rows.*.quantity' => ['nullable', 'integer', 'min:0'],
            'rows.*.kembali_ke_pusat' => ['nullable', 'boolean'],
        ]);

        Session::put(self::draftKey(), $validated['rows']);

        return response()->json([
            'success' => true,
        ]);
    }

    public function discardDraft(): JsonResponse
    {
        Session::forget(self::draftKey());

        return response()->json([
            'success' => true,
        ]);
    }

    public function store(StoreOutgoingGoodsRequest $request): JsonResponse
    {
        $rows = collect($request->validated('rows'))
            ->map(fn (array $row) => [
                'product_id' => (int) $row['product_id'],
                'expired' => $row['expired'],
                'quantity' => (int) $row['quantity'],
                'kembali_ke_pusat' => (bool) ($row['kembali_ke_pusat'] ?? false),
            ])
            ->all();

        $this->outgoingGoodsService->process(Auth::id(), $rows);
        Session::forget(self::draftKey());

        return response()->json([
            'success' => true,
            'redirect' => route('barang.keluar.history'),
        ]);
    }

    public function historyList(): JsonResponse
    {
        return response()->json([
            'records' => $this->historyRecords(),
        ]);
    }

    protected function historyRecords()
    {
        return BarangKeluarLog::query()
            ->where('user_id', Auth::id())
            ->select([
                DB::raw('DATE(tanggal_keluar) as date_key'),
                DB::raw('COUNT(*) as item_count'),
                DB::raw('SUM(kembali_ke_pusat) as pusat_count'),
                DB::raw('MAX(created_at) as last_created_at'),
            ])
            ->groupBy(DB::raw('DATE(tanggal_keluar)'))
            ->orderByDesc('date_key')
            ->get()
            ->map(function ($record) {
                $date = \Illuminate\Support\Carbon::parse($record->date_key);

                return [
                    'date_key' => $record->date_key,
                    'date_label' => $date->translatedFormat('d F Y'),
                    'item_count' => (int) $record->item_count,
                    'pusat_count' => (int) $record->pusat_count,
                    'datetime_label' => $date->format('d/m/Y'),
                ];
            })
            ->values();
    }

    public function showByDate(string $date): JsonResponse
    {
        $parsedDate = \Illuminate\Support\Carbon::parse($date)->toDateString();

        $logs = BarangKeluarLog::query()
            ->where('user_id', Auth::id())
            ->whereDate('tanggal_keluar', $parsedDate)
            ->with([
                'detailProduct.product',
            ])
            ->orderByDesc('created_at')
            ->get();

        abort_if($logs->isEmpty(), 404);

        return response()->json([
            'record' => $this->formatHistoryRecord($parsedDate, $logs),
        ]);
    }

    public function destroyLog(int $id): JsonResponse
    {
        $result = $this->outgoingGoodsService->deleteLog(Auth::id(), $id);

        if ($result['remaining_count'] === 0) {
            return response()->json([
                'success' => true,
                'deleted_date' => true,
                'date_key' => $result['date_key'],
            ]);
        }

        $logs = BarangKeluarLog::query()
            ->where('user_id', Auth::id())
            ->whereDate('tanggal_keluar', $result['date_key'])
            ->with([
                'detailProduct.product',
            ])
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'success' => true,
            'deleted_date' => false,
            'record' => $this->formatHistoryRecord($result['date_key'], $logs),
        ]);
    }

    private function formatHistoryRecord(string $dateKey, $logs): array
    {
        $date = \Illuminate\Support\Carbon::parse($dateKey);

        return [
            'date_key' => $dateKey,
            'datetime_label' => $date->format('d/m/Y'),
            'items' => $logs->map(fn (BarangKeluarLog $log) => [
                'id' => $log->id,
                'product_name' => $log->detailProduct?->product?->nama_produk ?? 'Produk',
                'expired_label' => $this->outgoingGoodsService->formatExpired(
                    $log->detailProduct?->expired,
                ),
                'quantity' => (int) $log->jumlah_keluar,
                'kembali_ke_pusat' => (bool) $log->kembali_ke_pusat,
            ])->values(),
        ];
    }

    private static function draftKey(): string
    {
        return self::DRAFT_KEY . '_' . Auth::id();
    }
}
