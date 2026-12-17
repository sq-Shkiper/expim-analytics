<?php

namespace Tests\Feature;

use App\Models\Marketplace;
use App\Models\PriceChange;
use App\Models\PricingRule;
use App\Models\Product;
use App\Models\ProductMarketplace;
use App\Support\Money;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17');
        $this->seed(TestDataSeeder::class);
    }

    public function test_rates_come_from_sales_history_and_preview_recalculates(): void
    {
        $listing = $this->listing('A-001', 'ozon');

        // Товар А на Ozon: комиссия 300 / 3000 = 10%, реклама 150 / 3000 = 5%, логистика 100 / 2 шт = 50 ₽.
        $this->get(route('pricing.show', $listing))
            ->assertOk()
            ->assertSee('по продажам товара: 2 шт.');

        $this->get(route('pricing.preview', [$listing, 'mode' => 'margin', 'margin' => 25]))
            ->assertOk()
            ->assertSeeInOrder(['Цена', Money::format(1750_00), 'Прибыль с 1 шт.', Money::format(437_50), 'Маржа', '25,0%']);

        $this->get(route('pricing.preview', [$listing, 'mode' => 'margin', 'margin' => 90]))
            ->assertSee('недостижима');
    }

    public function test_individual_rule_applies_price_and_is_protected_from_mass_change(): void
    {
        $individual = $this->listing('A-001', 'ozon');
        $other = $this->listing('B-001', 'ozon');

        $this->post(route('pricing.rule.save', $individual), [
            'mode' => 'margin', 'margin' => 35, 'commission' => 12, 'advertising' => 5, 'logistics' => 50, 'other' => 0, 'unit_cost' => 1000,
        ])->assertRedirect();

        $rule = PricingRule::first();
        $this->assertSame(12.0, $rule->commission_rate);
        $this->assertNull($rule->advertising_rate, 'Неизменённая ставка продолжает браться из истории');
        // (1000 + 50) / (1 - (12 + 5 + 35) / 100) = 2187,5 -> вверх до 10 ₽
        $this->assertSame(2190_00, $individual->fresh()->price);

        $this->post(route('pricing.mass'), ['margin' => 30, 'listings' => [$individual->id, $other->id]])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'обновлены: 1') && str_contains($s, 'индивидуальным расчётом: 1'));

        $this->assertSame(2190_00, $individual->fresh()->price);
        $this->assertNotNull($other->fresh()->price);
        $this->assertSame(['individual', 'mass'], PriceChange::orderBy('id')->pluck('source')->all());
    }

    public function test_manual_price_is_logged_once(): void
    {
        $listing = $this->listing('B-001', 'wb');

        $this->post(route('pricing.apply', $listing), ['mode' => 'price', 'price' => 1290])->assertRedirect();
        $this->post(route('pricing.apply', $listing), ['mode' => 'price', 'price' => 1290])->assertRedirect();

        $this->assertSame(1290_00, $listing->fresh()->price);
        $this->assertSame(1, PriceChange::count());
    }

    private function listing(string $sku, string $marketplace): ProductMarketplace
    {
        return ProductMarketplace::where('product_id', Product::where('sku', $sku)->value('id'))
            ->where('marketplace_id', Marketplace::where('code', $marketplace)->value('id'))
            ->firstOrFail();
    }
}
