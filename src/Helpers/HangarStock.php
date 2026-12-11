<?php

namespace IndustryManager\Helpers;

/**
 * Where an asset sits as far as building goes: the station or structure
 * whose hangar holds it, and the corporation hangar division, if any.
 *
 * SeAT keeps assets the way ESI hands them over: an item in a container
 * points at the container, and an item in a corporation hangar points at
 * the corporation's office, which is what sits in the station or structure.
 * Anything outside a hangar (ship cargo, deliveries, asset safety, fitted
 * modules) can't go into a job without being moved, so it doesn't count.
 */
class HangarStock
{
    public const CONTAINER_FLAGS = ['Unlocked', 'Locked'];

    /**
     * @param  array{location_id:int|string,location_flag:string}  $item
     * @param  array<int,array{location_id:int|string,location_flag:string}>  $parents  by item id
     * @return array{location_id:int,division:?int}|null
     */
    public static function locate(array $item, array $parents, int $depth = 0): ?array
    {
        $flag = (string) $item['location_flag'];
        $location = (int) $item['location_id'];

        if ($flag === 'Hangar') {
            return ['location_id' => $location, 'division' => null];
        }

        $division = self::division($flag);
        if ($division !== null) {
            $office = $parents[$location] ?? null;
            if ($office !== null && (string) $office['location_flag'] === 'OfficeFolder') {
                return ['location_id' => (int) $office['location_id'], 'division' => $division];
            }

            return ['location_id' => $location, 'division' => $division];
        }

        // Containers don't nest, so two steps up is already one more than needed.
        if (in_array($flag, self::CONTAINER_FLAGS, true) && $depth < 2) {
            $container = $parents[$location] ?? null;

            return $container === null ? null : self::locate($container, $parents, $depth + 1);
        }

        return null;
    }

    /** CorpSAG3 is the third hangar division. */
    public static function division(string $flag): ?int
    {
        return preg_match('/^CorpSAG([1-7])$/', $flag, $m) ? (int) $m[1] : null;
    }
}
