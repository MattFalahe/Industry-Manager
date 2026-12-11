<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Services\BuildPlanner;
use PHPUnit\Framework\TestCase;

class BuildPlannerTest extends TestCase
{
    /**
     * A ship (100) from a component (110) and a reaction product (200),
     * where the component needs the same reaction product: 30 each, made
     * 100 per run.
     */
    private const RECIPES = [
        1000 => ['product' => 100, 'qty' => 1, 'time' => 3600, 'materials' => [110 => 1, 200 => 30, 300 => 100]],
        1100 => ['product' => 110, 'qty' => 1, 'time' => 600, 'materials' => [200 => 30, 300 => 50]],
        2000 => ['product' => 200, 'qty' => 100, 'time' => 10800, 'materials' => [400 => 100]],
    ];

    private const BUILDABLE = [110 => [1100, IndustryActivity::MANUFACTURING], 200 => [2000, IndustryActivity::REACTIONS]];

    private static function recipe(int $bp, int $activity): ?array
    {
        $r = self::RECIPES[$bp] ?? null;
        if ($r === null) {
            return null;
        }

        $materials = [];
        foreach ($r['materials'] as $type => $qty) {
            $materials[] = ['type_id' => $type, 'name' => 'Type ' . $type, 'base_quantity' => $qty];
        }

        return [
            'blueprint_type_id' => $bp,
            'blueprint_name' => 'Blueprint ' . $bp,
            'activity_id' => $activity,
            'product_type_id' => $r['product'],
            'product_quantity' => $r['qty'],
            'time' => $r['time'],
            'materials' => $materials,
        ];
    }

    private static function planner(array $stock = [], array $options = [], ?callable $bonus = null, array $buildable = self::BUILDABLE): BuildPlanner
    {
        return new BuildPlanner(
            fn (int $bp, int $activity) => self::recipe($bp, $activity),
            fn (int $type) => $buildable[$type] ?? null,
            $bonus ?? fn () => ['material' => 1.0, 'time' => 1.0],
            fn () => 1.0,
            $stock,
            $options + ['component_me' => 0, 'component_te' => 0]
        );
    }

    private static function byType(array $rows): array
    {
        return array_column($rows, null, 'type_id');
    }

    public function test_demand_from_every_branch_is_added_up_before_runs_are_rounded(): void
    {
        $plan = self::planner()->plan(1000, IndustryActivity::MANUFACTURING, 1, 0, 0);
        $steps = self::byType($plan['steps']);

        // 30 for the ship and 30 for the component: one 100-unit run, not two.
        $this->assertSame(60, $steps[200]['need']);
        $this->assertSame(1, $steps[200]['runs']);
        $this->assertSame(40, $steps[200]['surplus']);

        $materials = self::byType($plan['materials']);
        $this->assertSame(150, $materials[300]['need']);
        $this->assertSame(100, $materials[400]['need']);
    }

    public function test_steps_come_in_build_order_with_the_root_last(): void
    {
        $plan = self::planner()->plan(1000, IndustryActivity::MANUFACTURING, 1, 0, 0);

        $this->assertSame([200, 110, 100], array_column($plan['steps'], 'type_id'));
        $this->assertSame([1, 2, 3], array_column($plan['steps'], 'stage'));
        $this->assertTrue($plan['root']['is_root']);
    }

    public function test_hangars_go_first_then_running_jobs_and_the_rest_is_missing(): void
    {
        $plan = self::planner([300 => ['hangar' => 120, 'pending' => 10], 400 => ['hangar' => 0, 'pending' => 100]])
            ->plan(1000, IndustryActivity::MANUFACTURING, 1, 0, 0);
        $materials = self::byType($plan['materials']);

        $this->assertSame(['need' => 150, 'hangar' => 120, 'pending' => 10, 'missing' => 20], array_intersect_key($materials[300], array_flip(['need', 'hangar', 'pending', 'missing'])));
        $this->assertSame(0, $materials[400]['missing']);
    }

    public function test_each_step_shows_its_worst_input(): void
    {
        $plan = self::planner([300 => ['hangar' => 120, 'pending' => 0], 400 => ['hangar' => 0, 'pending' => 100]])
            ->plan(1000, IndustryActivity::MANUFACTURING, 1, 0, 0);
        $steps = self::byType($plan['steps']);

        $this->assertSame(BuildPlanner::WAITING_JOB, $steps[200]['status']);
        $this->assertSame(BuildPlanner::MISSING, $steps[110]['status']);
        $this->assertSame(BuildPlanner::MISSING, $steps[100]['status']);

        $ready = self::planner([300 => ['hangar' => 500, 'pending' => 0], 400 => ['hangar' => 500, 'pending' => 0]])
            ->plan(1000, IndustryActivity::MANUFACTURING, 1, 0, 0);
        $steps = self::byType($ready['steps']);
        $this->assertSame(BuildPlanner::READY, $steps[200]['status']);
        $this->assertSame(BuildPlanner::WAITING_STEP, $steps[110]['status']);
    }

    public function test_a_part_already_in_the_hangar_is_not_built_and_its_inputs_are_not_needed(): void
    {
        $plan = self::planner([200 => ['hangar' => 60, 'pending' => 0]])->plan(1000, IndustryActivity::MANUFACTURING, 1, 0, 0);
        $steps = self::byType($plan['steps']);

        $this->assertSame(BuildPlanner::COVERED, $steps[200]['status']);
        $this->assertSame(0, $steps[200]['runs']);
        $this->assertArrayNotHasKey(400, self::byType($plan['materials']));
        $this->assertSame(1, $steps[110]['stage']);
    }

    public function test_stock_of_the_thing_asked_for_does_not_shrink_the_job(): void
    {
        $plan = self::planner([100 => ['hangar' => 5, 'pending' => 0]])->plan(1000, IndustryActivity::MANUFACTURING, 3, 0, 0);

        $this->assertSame(3, $plan['root']['runs']);
        $this->assertSame(0, $plan['root']['hangar']);
    }

    public function test_without_reactions_the_reaction_product_is_bought(): void
    {
        $plan = self::planner([], [], null, [110 => [1100, IndustryActivity::MANUFACTURING]])
            ->plan(1000, IndustryActivity::MANUFACTURING, 1, 0, 0);

        $this->assertArrayNotHasKey(200, self::byType($plan['steps']));
        $this->assertSame(60, self::byType($plan['materials'])[200]['need']);
    }

    public function test_a_long_build_is_split_into_even_jobs_that_round_on_their_own(): void
    {
        // 5 runs of an hour each, at most 2 hours a job.
        $plan = self::planner([], ['max_job_seconds' => 7200])->plan(1000, IndustryActivity::MANUFACTURING, 5, 10, 0);

        $this->assertSame([2, 2, 1], $plan['root']['jobs']);
        // 100 a run at ME 10: 180 + 180 + 90.
        $this->assertSame(450, self::byType($plan['materials'])[300]['need'] - 5 * 50);
    }

    public function test_the_facility_and_te_shape_time_and_materials(): void
    {
        $bonus = fn (int $activity) => $activity === IndustryActivity::MANUFACTURING
            ? ['material' => 0.99, 'time' => 0.85]
            : ['material' => 1.0, 'time' => 1.0];

        $plan = self::planner([], [], $bonus)->plan(1000, IndustryActivity::MANUFACTURING, 10, 10, 20);

        // 3600 s x 0.8 TE x 0.85 structure.
        $this->assertEqualsWithDelta(2448.0, $plan['root']['per_run_seconds'], 1e-9);
        // 100 x 10 runs x 0.9 x 0.99 = 891 for the ship, plus 50 x 10 runs x 0.99 = 495 for the component.
        $this->assertSame(891 + 495, self::byType($plan['materials'])[300]['need']);
    }

    public function test_split_never_makes_an_empty_job(): void
    {
        $this->assertSame([], BuildPlanner::split(0, 60, 3600));
        $this->assertSame([7], BuildPlanner::split(7, 60, 0));
        $this->assertSame([1, 1, 1], BuildPlanner::split(3, 5000, 3600));
        $this->assertSame([34, 33, 33], BuildPlanner::split(100, 100, 3400));
    }
}
