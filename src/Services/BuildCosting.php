<?php

namespace IndustryManager\Services;

use IndustryManager\Helpers\IndustryActivity;

/**
 * Buy or build for every part of a build, from market prices. A part is
 * built unless buying it is known to be cheaper. While one of its inputs has
 * no price its build cost isn't known, and it is built, as it was before
 * prices existed. The user can force either way for any part.
 *
 * Costs are per unit and leave stock out: what a part is worth, not what a
 * hangar happens to hold. Like the planner it reads nothing itself.
 */
class BuildCosting
{
    public const AUTO = 'auto';
    public const BUY = 'buy';
    public const BUILD = 'build';

    /** @var callable(int,int):?array */
    private $recipe;

    /** @var callable(int):?array */
    private $buildable;

    /** @var callable(int,array):array */
    private $bonus;

    /** @var callable(int):?float  type => what one costs to buy */
    private $price;

    private int $componentMe;

    private int $maxDepth;

    /** @var array<int,string> */
    private array $overrides;

    private array $memo = [];

    private array $open = [];

    public function __construct(callable $recipe, callable $buildable, callable $bonus, callable $price, array $options = [])
    {
        $this->recipe = $recipe;
        $this->buildable = $buildable;
        $this->bonus = $bonus;
        $this->price = $price;
        $this->componentMe = max(0, min(10, (int) ($options['component_me'] ?? 10)));
        $this->maxDepth = max(0, (int) ($options['max_depth'] ?? 10));
        $this->overrides = array_filter((array) ($options['overrides'] ?? []), fn ($v) => $v === self::BUY || $v === self::BUILD);
    }

    /**
     * @return array{buy:?float, build:?float, choice:string, forced:bool, buildable:bool}
     */
    public function part(int $type): array
    {
        return $this->resolve($type, 1);
    }

    /** True when the planner should buy this part rather than build it. */
    public function buys(int $type): bool
    {
        return $this->part($type)['choice'] === self::BUY;
    }

    /**
     * What one unit costs to make from this recipe at the chosen buy or
     * build for each input, or null while an input has no cost.
     */
    public function perUnit(array $recipe, int $activity, int $me, int $depth = 0): ?float
    {
        $material = (float) (($this->bonus)($activity, $recipe)['material'] ?? 1.0);
        $total = 0.0;

        foreach ($recipe['materials'] as $mat) {
            $part = $this->resolve((int) $mat['type_id'], $depth + 1);
            $unit = $part['choice'] === self::BUY ? $part['buy'] : $part['build'];
            if ($unit === null) {
                return null;
            }
            // A run never takes less than one of anything, whatever the bonuses.
            $total += max(1.0, (int) $mat['base_quantity'] * (1 - $me / 100) * $material) * $unit;
        }

        return $total / max(1, (int) $recipe['product_quantity']);
    }

    private function resolve(int $type, int $depth): array
    {
        if (isset($this->memo[$type])) {
            return $this->memo[$type];
        }

        $buy = ($this->price)($type);

        // An input that leads back to itself is bought, as the planner does.
        if (isset($this->open[$type])) {
            return ['buy' => $buy, 'build' => null, 'choice' => self::BUY, 'forced' => false, 'buildable' => false];
        }

        $how = $depth <= $this->maxDepth ? ($this->buildable)($type) : null;
        $recipe = $how ? ($this->recipe)((int) $how[0], (int) $how[1]) : null;
        if (! $recipe || (int) ($recipe['product_type_id'] ?? 0) !== $type) {
            $how = null;
        }

        $build = null;
        if ($how !== null) {
            $this->open[$type] = true;
            $me = (int) $how[1] === IndustryActivity::REACTIONS ? 0 : $this->componentMe;
            $build = $this->perUnit($recipe, (int) $how[1], $me, $depth);
            unset($this->open[$type]);
        }

        $override = $how !== null ? ($this->overrides[$type] ?? null) : null;
        if ($how === null) {
            $choice = self::BUY;
        } elseif ($override !== null) {
            $choice = $override;
        } else {
            $choice = $buy !== null && $build !== null && $build > $buy ? self::BUY : self::BUILD;
        }

        return $this->memo[$type] = [
            'buy' => $buy,
            'build' => $build,
            'choice' => $choice,
            'forced' => $override !== null,
            'buildable' => $how !== null,
        ];
    }
}
