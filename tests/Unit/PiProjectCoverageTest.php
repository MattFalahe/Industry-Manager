<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Services\PiProjectService;
use PHPUnit\Framework\TestCase;

class PiProjectCoverageTest extends TestCase
{
    private const NOW = 1766600000; // 2025-12-24 18:13:20 UTC

    private const RUNNING = '2025-12-25 00:00:00';
    private const EXPIRED = '2025-12-24 18:00:00';

    private static function rows(array $required, array $extractors, array $factories = []): array
    {
        return array_column(PiProjectService::coverage($required, $extractors, $factories, self::NOW), null, 'type_id');
    }

    /** Any output at all used to read as covered, whatever the target. */
    public function test_an_amount_takes_as_long_as_the_rate_makes_it(): void
    {
        $rows = self::rows(
            [['type_id' => 10, 'quantity' => 90000], ['type_id' => 20, 'quantity' => 400]],
            [['product_type_id' => 10, 'qty_per_hour' => 1000, 'expiry_time' => self::RUNNING], ['product_type_id' => 10, 'qty_per_hour' => 500, 'expiry_time' => self::RUNNING]],
            [['output_type_id' => 20, 'output_qty' => 20, 'factory_count' => 2, 'cycle_time' => 1800]]
        );

        $this->assertEqualsWithDelta(60.0, $rows[10]['hours'], 1e-9);
        $this->assertEqualsWithDelta(80.0, $rows[20]['supplied_rate'], 1e-9);
        $this->assertEqualsWithDelta(5.0, $rows[20]['hours'], 1e-9);
    }

    public function test_a_stopped_extractor_makes_nothing(): void
    {
        $rows = self::rows([['type_id' => 10, 'quantity' => 1000]], [
            ['product_type_id' => 10, 'qty_per_hour' => 1000, 'expiry_time' => self::EXPIRED],
            ['product_type_id' => 10, 'qty_per_hour' => 1000, 'expiry_time' => null],
        ]);

        $this->assertSame(0, $rows[10]['supplied_rate']);
        $this->assertNull($rows[10]['hours']);
        $this->assertSame(2, $rows[10]['stopped']);
    }

    public function test_what_no_planet_makes_has_no_time(): void
    {
        $rows = self::rows([['type_id' => 30, 'quantity' => 5]], []);

        $this->assertNull($rows[30]['hours']);
        $this->assertSame(0, $rows[30]['stopped']);
    }
}
