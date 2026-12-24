<?php

namespace IndustryManager\Services;

use IndustryManager\Helpers\Decryptor;

/**
 * What inventing a copy cost, per unit it goes on to make. A copy carries no
 * record of how it was invented, but its ME and TE give away the decryptor.
 *
 * Failed attempts count: an attempt's datacores and decryptor over the
 * chance of success, spread across what the copy makes. An ancient relic is
 * used up by the attempt and has a price, so it counts too. The T1 copy an
 * attempt uses doesn't, since most people copy their own.
 *
 * Like the other costing classes it reads nothing itself.
 */
class InventionCosting
{
    private array $map;

    private array $levels;

    /** @var callable(int):?float */
    private $price;

    /**
     * @param  array  $map  InventionCalculator::byProduct
     * @param  array<int,int>  $levels  the inventing character's skill levels
     * @param  callable(int):?float  $price  what one datacore, decryptor or relic costs
     */
    public function __construct(array $map, array $levels, callable $price)
    {
        $this->map = $map;
        $this->levels = $levels;
        $this->price = $price;
    }

    /** Whether copies of this blueprint come from invention. */
    public function makes(int $blueprint): bool
    {
        return ! empty($this->map['products'][$blueprint]);
    }

    /**
     * Everything inventing these copies could use, to be priced.
     *
     * @param  array<int,array{0:int,1:int,2:int}>  $copies  [blueprint, ME, TE]
     * @return int[]
     */
    public static function typesFor(array $map, array $copies): array
    {
        $types = [];
        foreach ($copies as [$blueprint, $me, $te]) {
            $sources = $map['products'][$blueprint] ?? [];
            if ($sources === []) {
                continue;
            }
            foreach (Decryptor::leaving($me, $te) as $id) {
                $types[(int) Decryptor::LIST[$id]['type_id']] = true;
            }
            foreach ($sources as $s) {
                foreach ($map['sources'][$s['source']]['datacores'] ?? [] as $d) {
                    $types[$d['type_id']] = true;
                }
                if (! empty($map['sources'][$s['source']]['relic'])) {
                    $types[$s['source']] = true;
                }
            }
        }
        // No decryptor has no type.
        unset($types[0]);

        return array_keys($types);
    }

    /**
     * Invention's share of one unit's cost, by the cheapest way that ends in
     * a copy at this ME and TE, or null while none of them is priced.
     */
    public function perUnit(int $blueprint, int $me, int $te, int $perRun): ?float
    {
        $cheapest = null;
        foreach ($this->map['products'][$blueprint] ?? [] as $s) {
            $source = $this->map['sources'][$s['source']] ?? ['relic' => false, 'datacores' => [], 'skills' => []];
            $materials = $source['relic'] ? ($this->price)($s['source']) : 0.0;
            foreach ($source['datacores'] as $d) {
                $price = ($this->price)($d['type_id']);
                $materials = $materials === null || $price === null ? null : $materials + $price * $d['quantity'];
            }
            if ($materials === null) {
                continue;
            }

            $skill = Decryptor::skillMultiplier($source['skills'], $this->levels);
            foreach (Decryptor::leaving($me, $te) as $id) {
                $decryptor = Decryptor::LIST[$id];
                $price = $decryptor['type_id'] === null ? 0.0 : ($this->price)($decryptor['type_id']);
                $chance = min(1.0, $s['chance'] * $skill * $decryptor['prob']);
                if ($price === null || $chance <= 0) {
                    continue;
                }

                $units = max(1, $s['runs'] + $decryptor['runs']) * max(1, $perRun);
                $cost = ($materials + $price) / $chance / $units;
                $cheapest = $cheapest === null ? $cost : min($cheapest, $cost);
            }
        }

        return $cheapest;
    }
}
