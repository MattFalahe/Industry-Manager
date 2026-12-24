<?php

namespace IndustryManager\Services;

/**
 * Buy or make for Planetary Industry: what a unit costs to buy, against
 * what it costs to make from its inputs, each input bought or made
 * whichever is cheaper, plus customs office tax.
 *
 * A factory planet imports what it processes and exports what it makes.
 * Raw materials are extracted on the planet that processes them, so they
 * pay no import; they are valued at what they'd sell for, since that is
 * what processing them gives up.
 */
class PiCosting
{
    /**
     * CCP's fixed value per unit that customs tax is a percentage of, by
     * tier. Import pays half the export rate.
     */
    public const TAX_BASE = [0 => 5.0, 1 => 400.0, 2 => 7200.0, 3 => 60000.0, 4 => 1200000.0];

    /** @var callable(int):?array */
    private $recipe;

    /** @var callable(int):?float */
    private $price;

    private float $rate;

    private array $memo = [];

    private array $open = [];

    /**
     * @param  callable(int):?array  $recipe  PiSchematicService::recipeForOutput
     * @param  callable(int):?float  $price  what one unit costs to buy
     * @param  float  $rate  the customs office's export tax, in percent
     */
    public function __construct(callable $recipe, callable $price, float $rate)
    {
        $this->recipe = $recipe;
        $this->price = $price;
        $this->rate = max(0.0, $rate);
    }

    public static function exportTax(?int $tier, float $rate): float
    {
        return (self::TAX_BASE[$tier] ?? 0.0) * $rate / 100;
    }

    public static function importTax(?int $tier, float $rate): float
    {
        return self::exportTax($tier, $rate) / 2;
    }

    /**
     * @return array{buy:?float, make:?float, cost:?float, choice:string, compared:bool, tax:float, made:bool}
     *         cost is the cheaper of the two, or the only one known; compared is whether both are;
     *         made is whether a schematic makes it
     */
    public function unit(int $type): array
    {
        if (isset($this->memo[$type])) {
            return $this->memo[$type];
        }

        $buy = ($this->price)($type);
        $recipe = isset($this->open[$type]) ? null : ($this->recipe)($type);
        if (! $recipe || empty($recipe['output'])) {
            return $this->memo[$type] = ['buy' => $buy, 'make' => null, 'cost' => $buy, 'choice' => 'buy', 'compared' => false, 'tax' => 0.0, 'made' => false];
        }

        $this->open[$type] = true;
        $perCycle = max(1, (int) $recipe['output']['qty']);
        $make = 0.0;
        $tax = self::exportTax($recipe['output']['tier'], $this->rate) * $perCycle;
        foreach ($recipe['inputs'] as $in) {
            $cost = $this->unit((int) $in['type_id'])['cost'];
            if ((int) ($in['tier'] ?? 0) > 0) {
                $tax += self::importTax($in['tier'], $this->rate) * (int) $in['qty'];
            }
            $make = $make === null || $cost === null ? null : $make + $cost * (int) $in['qty'];
        }
        unset($this->open[$type]);

        $make = $make === null ? null : ($make + $tax) / $perCycle;
        $choice = $buy !== null && ($make === null || $buy < $make) ? 'buy' : 'make';

        return $this->memo[$type] = [
            'buy' => $buy,
            'make' => $make,
            'cost' => $choice === 'buy' ? $buy : $make,
            'choice' => $choice,
            'compared' => $buy !== null && $make !== null,
            'tax' => $tax / $perCycle,
            'made' => true,
        ];
    }
}
