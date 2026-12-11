<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\HangarStock;
use PHPUnit\Framework\TestCase;

class HangarStockTest extends TestCase
{
    private const STATION = 60003760;
    private const STRUCTURE = 1035466617946;

    private static function item(int $location, string $flag): array
    {
        return ['location_id' => $location, 'location_flag' => $flag];
    }

    public function test_a_personal_hangar_item_sits_where_the_hangar_is(): void
    {
        $this->assertSame(['location_id' => self::STATION, 'division' => null], HangarStock::locate(self::item(self::STATION, 'Hangar'), []));
    }

    public function test_an_item_in_a_container_sits_where_the_container_is(): void
    {
        $parents = [500 => self::item(self::STRUCTURE, 'Hangar')];

        $this->assertSame(['location_id' => self::STRUCTURE, 'division' => null], HangarStock::locate(self::item(500, 'Unlocked'), $parents));
    }

    public function test_a_corporation_item_takes_its_division_and_the_office_location(): void
    {
        $parents = [900 => self::item(self::STRUCTURE, 'OfficeFolder')];

        $this->assertSame(['location_id' => self::STRUCTURE, 'division' => 3], HangarStock::locate(self::item(900, 'CorpSAG3'), $parents));
    }

    public function test_a_container_in_a_corporation_division_passes_its_division_on(): void
    {
        $parents = [
            500 => self::item(900, 'CorpSAG5'),
            900 => self::item(self::STATION, 'OfficeFolder'),
        ];

        $this->assertSame(['location_id' => self::STATION, 'division' => 5], HangarStock::locate(self::item(500, 'Locked'), $parents));
    }

    public function test_cargo_deliveries_and_unknown_containers_do_not_count(): void
    {
        $this->assertNull(HangarStock::locate(self::item(700, 'Cargo'), []));
        $this->assertNull(HangarStock::locate(self::item(self::STATION, 'CorpDeliveries'), []));
        $this->assertNull(HangarStock::locate(self::item(self::STATION, 'AssetSafety'), []));
        $this->assertNull(HangarStock::locate(self::item(500, 'Unlocked'), []));
        // A container in a ship's cargo hold.
        $this->assertNull(HangarStock::locate(self::item(500, 'Unlocked'), [500 => self::item(700, 'Cargo')]));
    }

    public function test_only_the_seven_hangar_divisions_are_divisions(): void
    {
        $this->assertSame(1, HangarStock::division('CorpSAG1'));
        $this->assertSame(7, HangarStock::division('CorpSAG7'));
        $this->assertNull(HangarStock::division('CorpSAG8'));
        $this->assertNull(HangarStock::division('Hangar'));
    }
}
