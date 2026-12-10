<?php

namespace Tests\Unit;

use App\Services\PriceListService;
use App\Support\CopyNameSuggester;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class PriceListServiceTest extends TestCase
{
    public function test_suggests_a_shorter_copy_name(): void
    {
        $suggester = new CopyNameSuggester();

        $this->assertSame('TC Robot Micro', $suggester->suggest('Tempered Glass Robot Micro USB'));
        $this->assertSame('TC Robot Type C', $suggester->suggest('Tempered Glass Robot Type-C'));
        $this->assertSame('HF Robot Plastik', $suggester->suggest('Handsfree Robot Plastik'));
        $this->assertSame('Happy 5 gb 3 hr', $suggester->suggest('Happy 5 GB 3 Hari'));
        $this->assertSame('Nokia 105', $suggester->suggest('  Nokia   105  '));
        $this->assertSame('', $suggester->suggest('   '));
    }

    public function test_renders_price_list_with_category_brand_and_stock_mark(): void
    {
        $text = (new PriceListService(new CopyNameSuggester()))->render([
            [
                'title' => '#VC TRI DATA',
                'items' => [
                    ['name' => 'Happy 5 gb 3hr', 'price' => 14100, 'stock' => 4],
                    ['name' => 'AON 8 gb', 'price' => 33500, 'stock' => 0],
                ],
            ],
            [
                'title' => 'NOKIA FEATURE',
                'items' => [
                    ['name' => 'Nokia 105', 'price' => 250000, 'stock' => 2],
                ],
            ],
        ], Carbon::parse('2026-12-10'));

        $lines = explode("\n", $text);

        $this->assertSame('Felicia (F.F)😊😊😊', $lines[0]);
        $this->assertSame('', $lines[1]);
        $this->assertSame('Kamis, 10 Desember 2026', $lines[2]);
        $this->assertSame('', $lines[3]);
        $this->assertSame('#VC TRI DATA', $lines[4]);
        $this->assertSame('Happy 5 gb 3hr  14.100', $lines[5]);
        $this->assertMatchesRegularExpression('/^AON 8 gb\s+33\.500\*$/', $lines[6]);
        $this->assertSame(mb_strpos($lines[5], '14.100'), mb_strpos($lines[6], '33.500'));
        $this->assertSame('', $lines[7]);
        $this->assertSame('NOKIA FEATURE', $lines[8]);
        $this->assertSame('Nokia 105  250.000', $lines[9]);
        $this->assertSame('', $lines[10]);
        $this->assertSame('Terimakasih🙏🙏👌', $lines[11]);
        $this->assertStringNotContainsString('*', $lines[5]);
    }

    public function test_puts_vcr_groups_before_sp_groups(): void
    {
        $sorted = (new PriceListService(new CopyNameSuggester()))->sortGroups([
            ['category' => 'SP', 'brand' => 'XL', 'title' => 'SP XL'],
            ['category' => 'VCR', 'brand' => 'TRI', 'title' => 'VCR TRI'],
            ['category' => 'AKSESORIS', 'brand' => 'ROBOT', 'title' => 'AKSESORIS ROBOT'],
            ['category' => '#VC', 'brand' => 'AXIS', 'title' => '#VC AXIS'],
            ['category' => 'SP', 'brand' => 'AXIS', 'title' => 'SP AXIS'],
        ]);

        $this->assertSame(
            ['#VC AXIS', 'VCR TRI', 'SP AXIS', 'SP XL', 'AKSESORIS ROBOT'],
            array_column($sorted, 'title'),
        );
    }
}
