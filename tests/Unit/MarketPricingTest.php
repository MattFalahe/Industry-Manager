<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\Format;
use IndustryManager\Helpers\MarketTax;
use IndustryManager\Services\PriceService;
use IndustryManager\Services\SetupService;
use PHPUnit\Framework\TestCase;

class MarketPricingTest extends TestCase
{
    public function test_sales_tax_falls_with_accounting(): void
    {
        $this->assertSame(7.5, MarketTax::salesTax([]));
        $this->assertEqualsWithDelta(3.375, MarketTax::salesTax([MarketTax::ACCOUNTING => 5]), 1e-9);
        $this->assertEqualsWithDelta(5.85, MarketTax::salesTax([MarketTax::ACCOUNTING => 2]), 1e-9);
        // A level outside the game's range is read as the nearest real one.
        $this->assertEqualsWithDelta(3.375, MarketTax::salesTax([MarketTax::ACCOUNTING => 9]), 1e-9);
    }

    public function test_broker_fee_from_skills_or_as_given(): void
    {
        $this->assertSame(3.0, MarketTax::brokerFee([], null, false));
        $this->assertEqualsWithDelta(1.5, MarketTax::brokerFee([MarketTax::BROKER_RELATIONS => 5], null, false), 1e-9);
        // What the user knows wins, standings included.
        $this->assertSame(0.8, MarketTax::brokerFee([MarketTax::BROKER_RELATIONS => 5], 0.8, false));
        // In a structure the owner sets it, and nothing is guessed.
        $this->assertNull(MarketTax::brokerFee([MarketTax::BROKER_RELATIONS => 5], null, true));
        $this->assertSame(2.5, MarketTax::brokerFee([], 2.5, true));
    }

    public function test_a_quote_from_manager_cores_answer(): void
    {
        $quote = PriceService::quote([
            'buy' => ['min' => 1.0, 'max' => 95.5, 'volume' => 1200, 'updated_at' => '2026-12-11 10:00:00'],
            'sell' => ['min' => 101.25, 'max' => 400.0, 'volume' => 800, 'order_count' => 37, 'updated_at' => '2026-12-11 10:00:00'],
        ]);

        $this->assertSame(101.25, $quote['sell']);
        $this->assertSame(95.5, $quote['buy']);
        $this->assertSame(800, $quote['sell_volume']);
        $this->assertSame(1200, $quote['buy_volume']);
        $this->assertSame(37, $quote['sell_orders']);
        $this->assertSame('2026-12-11 10:00:00', $quote['updated_at']);
    }

    public function test_an_empty_side_of_the_book_has_no_price(): void
    {
        $quote = PriceService::quote(['buy' => ['min' => 0, 'max' => 0, 'volume' => 0], 'sell' => null]);

        $this->assertNull($quote['sell']);
        $this->assertNull($quote['buy']);
        $this->assertSame(['sell' => null, 'buy' => null, 'sell_volume' => null, 'buy_volume' => null, 'sell_orders' => null, 'updated_at' => null], PriceService::quote(null));
    }

    public function test_one_price_from_a_quote(): void
    {
        $both = ['sell' => 110.0, 'buy' => 90.0];
        $this->assertSame(110.0, PriceService::unit($both, 'sell'));
        $this->assertSame(90.0, PriceService::unit($both, 'buy'));
        $this->assertSame(100.0, PriceService::unit($both, 'split'));

        // Halfway needs both sides; with one, that one stands.
        $this->assertSame(90.0, PriceService::unit(['sell' => null, 'buy' => 90.0], 'split'));
        $this->assertNull(PriceService::unit(['sell' => null, 'buy' => 90.0], 'sell'));
        $this->assertNull(PriceService::unit(null, 'sell'));
    }

    public function test_a_buy_order_pays_the_broker_fee_wherever_it_is_priced(): void
    {
        $quotes = [34 => ['sell' => 5.0, 'buy' => 4.0]];
        $rates = fn (?float $broker, bool $buying, bool $selling) => ['sales' => 7.5, 'broker' => $broker, 'buy_orders' => $buying, 'sell_order' => $selling];

        $this->assertEqualsWithDelta(4.06, PriceService::buyer($quotes, 'buy', $rates(1.5, true, true))(34), 1e-9);
        $this->assertSame(5.0, PriceService::buyer($quotes, 'sell', $rates(1.5, false, true))(34));
        $this->assertNull(PriceService::buyer($quotes, 'buy', $rates(1.5, true, true))(35));

        // A fee nobody entered hides the profit on either kind of order.
        $this->assertNull(MarketTax::keep($rates(null, true, false)));
        $this->assertNull(MarketTax::keep($rates(null, false, true)));
        $this->assertEqualsWithDelta(0.925, MarketTax::keep($rates(null, false, false)), 1e-9);
        $this->assertSame(1.0, MarketTax::buying($rates(null, true, false)));
    }

    public function test_without_manager_core_there_are_no_markets(): void
    {
        $prices = new PriceService();

        $this->assertFalse($prices->available());
        $this->assertSame([], $prices->markets());
        $this->assertNull($prices->marketFor('jita'));
        $this->assertSame([], $prices->quotes([34, 35], 'jita'));
    }

    public function test_setup_keeps_pricing_values_in_range(): void
    {
        $clean = SetupService::normalise([
            'market' => 'c-j6mt-c-j6mt-1st-taj-mahgoon',
            'material_price' => 'buy',
            'product_price' => 'nonsense',
            'seller_character_id' => '95000001',
            'broker_fee' => '1.234',
        ]);

        $this->assertSame('c-j6mt-c-j6mt-1st-taj-mahgoon', $clean['market']);
        $this->assertSame('buy', $clean['material_price']);
        $this->assertSame('sell', $clean['product_price']);
        $this->assertSame(95000001, $clean['seller_character_id']);
        $this->assertSame(1.23, $clean['broker_fee']);

        $bad = SetupService::normalise(['market' => "jita'; drop", 'broker_fee' => '150']);
        $this->assertNull($bad['market']);
        $this->assertNull($bad['broker_fee']);
        $this->assertNull(SetupService::normalise(['broker_fee' => ''])['broker_fee']);
        $this->assertSame(0.0, SetupService::normalise(['broker_fee' => '0'])['broker_fee']);
    }

    public function test_isk_is_shortened_like_the_game(): void
    {
        $this->assertSame('1.25B', Format::isk(1250000000));
        $this->assertSame('340.50M', Format::isk(340500000));
        $this->assertSame('12.30K', Format::isk(12300));
        $this->assertSame('5.12', Format::isk(5.123));
        $this->assertSame('-2.00M', Format::isk(-2000000));
    }
}
