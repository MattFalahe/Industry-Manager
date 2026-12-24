<?php

namespace IndustryManager\Services;

use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Helpers\IndustrySkill;

/**
 * What every page that plans a build needs from one user's setup: recipes,
 * what can be built and how, the facility's bonuses, and a planner wired to
 * all of them. The calculator, invention and the build list share it, so a
 * part costs the same wherever it shows.
 */
class BuildTools
{
    private ProductionCalculator $calc;

    private array $setup;

    private array $facility;

    private array $levels;

    private array $manufacturing;

    private array $reactions;

    public function __construct(ProductionCalculator $calc, array $setup, array $facility, array $levels)
    {
        $this->calc = $calc;
        $this->setup = $setup;
        $this->facility = $facility;
        $this->levels = $levels;
        $this->manufacturing = $calc->buildableMap(IndustryActivity::MANUFACTURING);
        $this->reactions = ! empty($setup['build_reactions']) ? $calc->buildableMap(IndustryActivity::REACTIONS) : [];
    }

    public function recipe(int $blueprint, int $activity): ?array
    {
        return $this->calc->recipe($blueprint, $activity);
    }

    /**
     * Reads these recipes together, ahead of recipe() being asked for each.
     *
     * @param  array<int,array{0:int,1:int}>  $wanted  [blueprint, activity]
     */
    public function load(array $wanted): void
    {
        $byActivity = [];
        foreach ($wanted as [$blueprint, $activity]) {
            $byActivity[$activity][] = $blueprint;
        }
        foreach ($byActivity as $activity => $blueprints) {
            $this->calc->load($blueprints, $activity);
        }
    }

    /** The blueprint and activity that make a type, or null when it is bought. */
    public function how(int $type): ?array
    {
        if (isset($this->manufacturing[$type])) {
            return [$this->manufacturing[$type], IndustryActivity::MANUFACTURING];
        }

        return isset($this->reactions[$type]) ? [$this->reactions[$type], IndustryActivity::REACTIONS] : null;
    }

    public function bonus(int $activity, array $recipe): array
    {
        return FacilityService::multipliers($this->facility, $activity, $recipe['product_group_id'] ?? null, $recipe['product_category_id'] ?? null);
    }

    /** What the character's skills do to one job's time. */
    public function skillTime(int $activity, array $recipe): float
    {
        return IndustrySkill::timeMultiplier($activity, $this->levels, $recipe['skills'] ?? []);
    }

    /**
     * @param  callable(int):?array  $buildable  which parts to build; how() builds every one it can
     */
    public function plan(callable $buildable, int $blueprint, int $activity, int $runs, int $me, int $te, array $stock = []): ?array
    {
        return (new BuildPlanner(
            fn (int $bp, int $act) => $this->recipe($bp, $act),
            $buildable,
            fn (int $act, array $recipe) => $this->bonus($act, $recipe),
            fn (int $act, array $recipe) => $this->skillTime($act, $recipe),
            $stock,
            [
                'component_me' => $this->setup['component_me'],
                'component_te' => $this->setup['component_te'],
                'max_job_seconds' => $this->setup['max_job_days'] * 86400,
            ]
        ))->plan($blueprint, $activity, $runs, $me, $te);
    }

    /**
     * @param  callable(int):?float  $price  what one of a type costs to buy
     */
    public function costing(callable $price, array $overrides = []): BuildCosting
    {
        return new BuildCosting(
            fn (int $bp, int $act) => $this->recipe($bp, $act),
            fn (int $type) => $this->how($type),
            fn (int $act, array $recipe) => $this->bonus($act, $recipe),
            $price,
            ['component_me' => $this->setup['component_me'], 'overrides' => $overrides]
        );
    }

    /** Every type a plan touches, its steps and what it buys. */
    public static function typesOf(?array $plan): array
    {
        if ($plan === null) {
            return [];
        }

        return array_values(array_unique(array_merge(array_column($plan['steps'], 'type_id'), array_column($plan['materials'], 'type_id'))));
    }
}
