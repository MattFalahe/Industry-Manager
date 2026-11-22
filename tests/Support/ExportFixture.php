<?php

namespace IndustryManager\Tests\Support;

/**
 * A small CCP export, written as a real JSONL zip. The records are CCP's own
 * from build 3714173, cut down to the fields the import reads: the Raitaru,
 * a Standup M-Set material rig, the Caracal Blueprint and the Superconductors
 * schematic.
 */
class ExportFixture
{
    /** @var string[] */
    private static array $made = [];

    /** @return array<string,array[]> dataset => records */
    public static function datasets(): array
    {
        return [
            '_sde' => [
                ['_key' => 'sde', 'buildNumber' => 3714173, 'releaseDate' => '2026-11-18T11:22:46Z'],
            ],
            'categories' => [
                ['_key' => 4, 'name' => ['en' => 'Material', 'de' => 'Material'], 'published' => true],
                ['_key' => 6, 'name' => ['en' => 'Ship'], 'published' => true],
                ['_key' => 9, 'name' => ['en' => 'Blueprint'], 'published' => true],
                ['_key' => 65, 'name' => ['en' => 'Structure'], 'published' => true],
                ['_key' => 66, 'name' => ['en' => 'Structure Module'], 'published' => true],
            ],
            'groups' => [
                ['_key' => 18, 'categoryID' => 4, 'name' => ['en' => 'Mineral'], 'published' => true],
                ['_key' => 26, 'categoryID' => 6, 'name' => ['en' => 'Cruiser'], 'published' => true],
                ['_key' => 106, 'categoryID' => 9, 'name' => ['en' => 'Cruiser Blueprint'], 'published' => true],
                ['_key' => 1404, 'categoryID' => 65, 'name' => ['en' => 'Engineering Complex'], 'published' => true],
                ['_key' => 1816, 'categoryID' => 66, 'name' => ['en' => 'Structure Engineering Rig M - Equipment ME'], 'published' => true],
            ],
            'types' => [
                ['_key' => 34, 'groupID' => 18, 'marketGroupID' => 1857, 'name' => ['en' => 'Tritanium'], 'portionSize' => 1, 'published' => true, 'volume' => 0.01, 'packagedVolume' => 0.01],
                ['_key' => 35, 'groupID' => 18, 'marketGroupID' => 1857, 'name' => ['en' => 'Pyerite'], 'portionSize' => 1, 'published' => true, 'volume' => 0.01, 'packagedVolume' => 0.01],
                ['_key' => 621, 'groupID' => 26, 'marketGroupID' => 74, 'metaGroupID' => 1, 'name' => ['en' => 'Caracal'], 'portionSize' => 1, 'published' => true, 'volume' => 92000, 'packagedVolume' => 10000],
                ['_key' => 687, 'groupID' => 106, 'marketGroupID' => 275, 'name' => ['en' => 'Caracal Blueprint'], 'portionSize' => 1, 'published' => true, 'volume' => 0.01, 'packagedVolume' => 0.01],
                ['_key' => 35825, 'groupID' => 1404, 'marketGroupID' => 2324, 'name' => ['en' => 'Raitaru'], 'portionSize' => 1, 'published' => true, 'volume' => 8000, 'packagedVolume' => 8000],
                ['_key' => 43920, 'groupID' => 1816, 'marketGroupID' => 2347, 'metaGroupID' => 54, 'name' => ['en' => 'Standup M-Set Equipment Manufacturing Material Efficiency I'], 'portionSize' => 1, 'published' => true, 'volume' => 10, 'packagedVolume' => 10],
            ],
            'blueprints' => [
                [
                    '_key' => 687,
                    'blueprintTypeID' => 687,
                    'maxProductionLimit' => 10,
                    'activities' => [
                        'copying' => ['time' => 9600],
                        'invention' => [
                            'materials' => [['quantity' => 8, 'typeID' => 20411], ['quantity' => 8, 'typeID' => 25887]],
                            'products' => [['probability' => 0.26, 'quantity' => 1, 'typeID' => 11994]],
                            'skills' => [['level' => 1, 'typeID' => 11433], ['level' => 1, 'typeID' => 11454], ['level' => 1, 'typeID' => 21790]],
                            'time' => 128100,
                        ],
                        'manufacturing' => [
                            'materials' => [['quantity' => 540000, 'typeID' => 34], ['quantity' => 180000, 'typeID' => 35]],
                            'products' => [['quantity' => 1, 'typeID' => 621]],
                            'skills' => [['level' => 1, 'typeID' => 3380]],
                            'time' => 12000,
                        ],
                        'research_material' => ['time' => 4200],
                        'research_time' => ['time' => 4200],
                    ],
                ],
            ],
            'planetSchematics' => [
                [
                    '_key' => 65,
                    'cycleTime' => 3600,
                    'name' => ['en' => 'Superconductors'],
                    'pins' => [2470, 2472],
                    'types' => [
                        ['_key' => 2389, 'isInput' => true, 'quantity' => 40],
                        ['_key' => 3645, 'isInput' => true, 'quantity' => 40],
                        ['_key' => 9838, 'isInput' => false, 'quantity' => 5],
                    ],
                ],
            ],
            'industryTargetFilters' => [
                ['_key' => 1, 'categoryIDs' => [18, 87], 'name' => 'Drones/Fighters'],
                ['_key' => 2, 'categoryIDs' => [7, 20, 22], 'groupIDs' => [12, 340, 448, 649], 'name' => 'Equipment'],
            ],
            'industryModifierSources' => [
                [
                    '_key' => 35825,
                    'copying' => ['cost' => [['dogmaAttributeID' => 2601]], 'time' => [['dogmaAttributeID' => 2602]]],
                    'manufacturing' => [
                        'cost' => [['dogmaAttributeID' => 2601]],
                        'material' => [['dogmaAttributeID' => 2600]],
                        'time' => [['dogmaAttributeID' => 2602]],
                    ],
                ],
                ['_key' => 43920, 'manufacturing' => ['material' => [['dogmaAttributeID' => 2538, 'filterID' => 2]]]],
            ],
            'dogmaAttributes' => [
                ['_key' => 2355, 'defaultValue' => 1, 'name' => 'hiSecModifier'],
                ['_key' => 2356, 'defaultValue' => 1, 'name' => 'lowSecModifier'],
                ['_key' => 2357, 'defaultValue' => 1, 'name' => 'nullSecModifier'],
                ['_key' => 2358, 'defaultValue' => 0, 'name' => 'securityModifier'],
                ['_key' => 2538, 'defaultValue' => 1, 'name' => 'attributeEquipmentManufactureMaterialMultiplier'],
                ['_key' => 2594, 'defaultValue' => 0, 'name' => 'attributeEngRigMatBonus'],
                ['_key' => 2600, 'defaultValue' => 1, 'name' => 'strEngMatBonus'],
                ['_key' => 2601, 'defaultValue' => 1, 'name' => 'strEngCostBonus'],
                ['_key' => 2602, 'defaultValue' => 1, 'name' => 'strEngTimeBonus'],
            ],
            'dogmaEffects' => [
                ['_key' => 2663, 'name' => 'rigSlot'],
                ['_key' => 6805, 'name' => 'rigEquipmentManufactureMaterialBonus', 'modifierInfo' => [
                    ['domain' => 'structureID', 'func' => 'ItemModifier', 'modifiedAttributeID' => 2538, 'modifyingAttributeID' => 2594, 'operation' => 6],
                ]],
                ['_key' => 6842, 'name' => 'structureEngineeringRigSecurityModification', 'modifierInfo' => [
                    ['domain' => 'itemID', 'func' => 'ItemModifier', 'modifiedAttributeID' => 2595, 'modifyingAttributeID' => 2358, 'operation' => 4],
                    ['domain' => 'itemID', 'func' => 'ItemModifier', 'modifiedAttributeID' => 2594, 'modifyingAttributeID' => 2358, 'operation' => 4],
                ]],
            ],
            'typeDogma' => [
                ['_key' => 34, 'dogmaAttributes' => [['attributeID' => 2600, 'value' => 0.5]], 'dogmaEffects' => []],
                ['_key' => 35825, 'dogmaAttributes' => [
                    ['attributeID' => 2600, 'value' => 0.99],
                    ['attributeID' => 2601, 'value' => 0.97],
                    ['attributeID' => 2602, 'value' => 0.85],
                ], 'dogmaEffects' => []],
                ['_key' => 43920, 'dogmaAttributes' => [
                    ['attributeID' => 2355, 'value' => 1],
                    ['attributeID' => 2356, 'value' => 1.9],
                    ['attributeID' => 2357, 'value' => 2.1],
                    ['attributeID' => 2358, 'value' => 1],
                    ['attributeID' => 2594, 'value' => -2],
                ], 'dogmaEffects' => [
                    ['effectID' => 2663, 'isDefault' => true],
                    ['effectID' => 6805, 'isDefault' => false],
                    ['effectID' => 6842, 'isDefault' => false],
                ]],
            ],
        ];
    }

    /**
     * Writes the datasets as a zip and returns its path. A dataset given as a
     * string is written as it is, for files that are broken on purpose.
     *
     * @param  array<string,array[]|string>  $datasets
     */
    public static function zip(array $datasets, string $folder = ''): string
    {
        $stub = tempnam(sys_get_temp_dir(), 'im-sde-');
        $path = $stub . '.zip';
        unlink($stub);
        self::$made[] = $path;

        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Cannot write $path");
        }

        foreach ($datasets as $name => $records) {
            $body = is_string($records)
                ? $records
                : implode("\n", array_map(fn ($r) => json_encode($r, JSON_UNESCAPED_SLASHES), $records)) . "\n";
            $zip->addFromString($folder . $name . '.jsonl', $body);
        }
        $zip->close();

        return $path;
    }

    public static function removeAll(): void
    {
        foreach (self::$made as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        self::$made = [];
    }
}
