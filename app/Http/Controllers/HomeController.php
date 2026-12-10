<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Product;
use App\Services\PriceListService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class HomeController extends Controller
{
    public function index()
    {
        $userId = Auth::id();

        $categories = Product::query()
            ->select(
                'products.category_id',
                'products.brand_id',
                'categories.category',
                'brands.brand'
            )
            ->join(
                'categories',
                'categories.id',
                '=',
                'products.category_id'
            )
            ->join(
                'brands',
                'brands.id',
                '=',
                'products.brand_id'
            )
            ->where(
                'products.user_id',
                $userId
            )
            ->distinct()
            ->orderBy('categories.category')
            ->orderBy('brands.brand')
            ->get()
            ->map(function ($item) {
                return [
                    'category_id' => $item->category_id,
                    'brand_id' => $item->brand_id,
                    'label' => $item->category . ' ' . $item->brand,
                ];
            })
            ->values();

        $expiryStart = now()->startOfDay();
        $expiryEnd = $expiryStart->copy()->addMonths(2);

        $products = Product::query()
            ->with([
                'detailProducts' => function ($query) {
                    $query->where('stok', '>', 0)
                        ->orderBy('expired');
                },
                'category',
                'brand',
            ])
            ->withSum('detailProducts as total_stock_sum', 'stok')
            ->where('user_id', $userId)
            ->orderBy('sort_order')
            ->get()
            ->map(function ($product) use ($expiryStart, $expiryEnd) {

                return [

                    'product_id' => $product->id,

                    'category_id' => $product->category_id,

                    'brand_id' => $product->brand_id,

                    'sort_order' => (int) $product->sort_order,

                    'name' => $product->nama_produk,

                    'price' => $product->harga_jual,

                    'total_batch' => $product
                        ->detailProducts
                        ->count(),

                    'total_stock' => (int) ($product->total_stock_sum ?? $product->stok),

                    'details' => $product
                        ->detailProducts
                        ->map(function ($detail) use ($expiryStart, $expiryEnd) {
                            $expired = $detail->expired;
                            $expiredDay = $expired?->copy()->startOfDay();

                            return [

                                'id' => $detail->id,

                                'stock' => $detail->stok,

                                'exp' => optional($expired)->format('d/m'),

                                'exp_label' => optional($expired)->format('d/m/Y'),

                                'expired_at' => optional($expired)->format('Y-m-d'),

                                'expiring_soon' => $expiredDay !== null
                                    && $expiredDay->greaterThanOrEqualTo($expiryStart)
                                    && $expiredDay->lessThanOrEqualTo($expiryEnd),

                            ];

                        })
                        ->values(),

                ];

            })
            ->filter(
                fn($product) =>
                $product['details']->count()
            )
            ->values();

        $employeeId = session('employee_id');
        $identifiedEmployee = null;

        if ($employeeId) {
            $identifiedEmployee = Employee::query()
                ->whereKey($employeeId)
                ->where('is_active', true)
                ->first();

            if (! $identifiedEmployee) {
                session()->forget('employee_id');
            }
        }

        $employees = Employee::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $employeeIdentityReady = $identifiedEmployee !== null;

        return view(
            'pages.kasir.index',
            compact(
                'categories',
                'products',
                'employees',
                'employeeIdentityReady'
            )
        );
    }

    public function priceList(PriceListService $priceList): JsonResponse
    {
        return response()->json([
            'text' => $priceList->forUser((int) Auth::id()),
        ]);
    }

    public function reorder(Request $request)
    {
        $validated = $request->validate([
            'products' => ['required', 'array', 'min:1'],
            'products.*' => ['integer', 'exists:products,id'],
            'category_id' => ['required', 'integer'],
            'brand_id' => ['required', 'integer'],
        ]);

        $userId = Auth::id();

        $baseOrder = Product::query()
            ->where('user_id', $userId)
            ->where('category_id', $validated['category_id'])
            ->where('brand_id', $validated['brand_id'])
            ->min('sort_order') ?? 1;

        foreach ($validated['products'] as $index => $productId) {
            Product::query()
                ->where('user_id', $userId)
                ->where('id', $productId)
                ->where('category_id', $validated['category_id'])
                ->where('brand_id', $validated['brand_id'])
                ->update([
                    'sort_order' => $baseOrder + $index,
                ]);
        }

        return response()->json([
            'success' => true,
        ]);
    }
}
