<?php

namespace App\Services;

use App\Models\Product;
use App\Support\CopyNameSuggester;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class PriceListService
{
    public function __construct(
        private readonly CopyNameSuggester $names,
    ) {}

    public function forUser(int $userId, ?CarbonInterface $date = null): string
    {
        return $this->render($this->groupsForUser($userId), $date);
    }

    /**
     * @param  array<int, array{title?: string, items?: array<int, array{name?: string, price?: int|float|string, stock?: int|float|string}>}>  $groups
     */
    public function render(array $groups, ?CarbonInterface $date = null): string
    {
        $lines = [
            'Felicia (F.F)😊😊😊',
            '',
            $this->formatDate($date ?? now()),
            '',
        ];

        $blocks = [];

        foreach ($groups as $group) {
            $block = $this->formatGroup($group);

            if ($block !== []) {
                $blocks[] = implode("\n", $block);
            }
        }

        if ($blocks !== []) {
            $lines[] = implode("\n\n", $blocks);
            $lines[] = '';
        }

        $lines[] = 'Terimakasih🙏🙏👌';

        return implode("\n", $lines);
    }

    /**
     * @return array<int, array{title: string, category: string, brand: string, items: array<int, array{name: string, price: int, stock: int}>}>
     */
    public function groupsForUser(int $userId): array
    {
        $products = Product::query()
            ->with([
                'category:id,category',
                'brand:id,brand',
            ])
            ->withSum('detailProducts as total_stock_sum', 'stok')
            ->where('user_id', $userId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return $products
            ->groupBy(fn (Product $product) => $product->category_id.'-'.$product->brand_id)
            ->map(function ($items) {
                /** @var Product $first */
                $first = $items->first();
                $category = trim((string) ($first->category->category ?? ''));
                $brand = trim((string) ($first->brand->brand ?? ''));

                return [
                    'title' => trim($category.' '.$brand),
                    'category' => $category,
                    'brand' => $brand,
                    'items' => $items
                        ->sortBy([
                            ['sort_order', 'asc'],
                            ['id', 'asc'],
                        ])
                        ->map(fn (Product $product) => [
                            'name' => $this->displayName($product),
                            'price' => (int) round((float) ($product->harga_jual ?? 0)),
                            'stock' => (int) ($product->total_stock_sum ?? 0),
                        ])
                        ->values()
                        ->all(),
                ];
            })
            ->pipe(fn ($groups) => collect($this->sortGroups($groups->all())))
            ->values()
            ->all();
    }

    /**
     * VCR dulu, lalu SP, kelompok lain di belakang. Di dalam kelompok yang sama, urut provider.
     *
     * @param  array<int, array{title?: string, category?: string, brand?: string}>  $groups
     * @return array<int, array{title?: string, category?: string, brand?: string}>
     */
    public function sortGroups(array $groups): array
    {
        return collect($groups)
            ->sortBy(fn (array $group) => [
                $this->categoryRank((string) ($group['category'] ?? '')),
                mb_strtolower((string) ($group['brand'] ?? '')),
                mb_strtolower((string) ($group['category'] ?? '')),
            ])
            ->values()
            ->all();
    }

    private function categoryRank(string $category): int
    {
        $name = mb_strtoupper(trim(ltrim(trim($category), '#')));

        if (preg_match('/^VCR\b/u', $name) || preg_match('/^VC\b/u', $name)) {
            return 0;
        }

        if (preg_match('/^SP\b/u', $name)) {
            return 1;
        }

        return 2;
    }

    private function displayName(Product $product): string
    {
        $name = trim((string) $product->nama_copy);

        if ($name === '') {
            $name = $this->names->suggest($product->nama_produk);
        }

        if ($name === '') {
            $name = trim((string) $product->nama_produk);
        }

        return $name !== '' ? $name : 'Produk';
    }

    /**
     * @param  array{title?: string, items?: array<int, array{name?: string, price?: int|float|string, stock?: int|float|string}>}  $group
     * @return array<int, string>
     */
    private function formatGroup(array $group): array
    {
        $items = array_values($group['items'] ?? []);

        if ($items === []) {
            return [];
        }

        $width = 0;

        foreach ($items as $item) {
            $width = max($width, mb_strlen($this->itemName($item)));
        }

        $lines = [];
        $title = trim((string) ($group['title'] ?? ''));

        if ($title !== '') {
            $lines[] = $title;
        }

        foreach ($items as $item) {
            $name = $this->itemName($item);
            $pad = max(0, $width - mb_strlen($name));
            $lines[] = $name.str_repeat(' ', $pad).'  '.$this->formatPrice($item);
        }

        return $lines;
    }

    /**
     * @param  array{name?: string}  $item
     */
    private function itemName(array $item): string
    {
        $name = trim((string) ($item['name'] ?? ''));

        return $name !== '' ? $name : 'Produk';
    }

    /**
     * @param  array{price?: int|float|string, stock?: int|float|string}  $item
     */
    private function formatPrice(array $item): string
    {
        $price = number_format((int) round((float) ($item['price'] ?? 0)), 0, ',', '.');
        $stock = (int) ($item['stock'] ?? 0);

        return $stock <= 0 ? $price.'*' : $price;
    }

    private function formatDate(CarbonInterface $date): string
    {
        $date = Carbon::parse($date);

        $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $months = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        return $days[$date->dayOfWeek].', '.$date->day.' '.$months[$date->month].' '.$date->year;
    }
}
