<?php

namespace IndustryManager\Services;

use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Helpers\MaterialQuantity;

/**
 * Works out a whole build: every step, how much of each thing it needs in
 * total, what hangars and running jobs already cover, and what is left to
 * build or buy.
 *
 * Demand for a part is added up from everything that uses it before its runs
 * are rounded, so two branches needing 30 each of a 100-per-run part share
 * one run, the way a person would build it. Each job's materials still round
 * on their own, as the game rounds them.
 *
 * It reads nothing itself. Recipes, what can be built, facility bonuses,
 * skills and stock are handed in, so a page and a test get the same plan.
 */
class BuildPlanner
{
    public const READY = 'ready';
    public const WAITING_JOB = 'waiting_job';
    public const WAITING_STEP = 'waiting_step';
    public const MISSING = 'missing';
    public const COVERED = 'covered';

    /** Worst first: a step shows the worst state among its inputs. */
    private const SEVERITY = [self::MISSING => 3, self::WAITING_STEP => 2, self::WAITING_JOB => 1, self::READY => 0];

    /** @var callable(int,int):?array  (blueprint, activity) => recipe */
    private $recipe;

    /** @var callable(int):?array  type => [blueprint, activity], or null to buy it */
    private $buildable;

    /** @var callable(int,array):array  (activity, recipe) => ['material' => x, 'time' => y] */
    private $bonus;

    /** @var callable(int,array):float  (activity, recipe) => skill time multiplier */
    private $skillTime;

    /** @var array<int,array{hangar:int,pending:int}> */
    private array $stock;

    private int $maxDepth;

    private int $componentMe;

    private int $componentTe;

    private int $maxJobSeconds;

    public function __construct(callable $recipe, callable $buildable, callable $bonus, callable $skillTime, array $stock = [], array $options = [])
    {
        $this->recipe = $recipe;
        $this->buildable = $buildable;
        $this->bonus = $bonus;
        $this->skillTime = $skillTime;
        $this->stock = $stock;
        $this->maxDepth = max(0, (int) ($options['max_depth'] ?? 10));
        $this->componentMe = max(0, min(10, (int) ($options['component_me'] ?? 10)));
        $this->componentTe = max(0, min(20, (int) ($options['component_te'] ?? 20)));
        $this->maxJobSeconds = max(0, (int) ($options['max_job_seconds'] ?? 30 * 86400));
    }

    /**
     * @return array{steps:array, materials:array, root:array}|null
     */
    public function plan(int $blueprintTypeId, int $activityId, int $runs, int $me, int $te, ?string $name = null): ?array
    {
        $rootRecipe = ($this->recipe)($blueprintTypeId, $activityId);
        if (! $rootRecipe || empty($rootRecipe['product_type_id'])) {
            return null;
        }

        $runs = max(1, $runs);
        $root = (int) $rootRecipe['product_type_id'];
        $names = [$root => $name ?? $rootRecipe['blueprint_name']];

        // Which parts get built: anything buildable within reach of the root,
        // found breadth-first so each part sits at its shallowest depth.
        $steps = [$root => ['blueprint' => $blueprintTypeId, 'activity' => $activityId, 'recipe' => $rootRecipe, 'depth' => 0]];
        $queue = [$root];
        while ($queue !== []) {
            $type = array_shift($queue);
            foreach ($steps[$type]['recipe']['materials'] as $mat) {
                $t = (int) $mat['type_id'];
                $names[$t] = $names[$t] ?? $mat['name'];
                if (isset($steps[$t]) || $steps[$type]['depth'] >= $this->maxDepth) {
                    continue;
                }

                $how = ($this->buildable)($t);
                $recipe = $how ? ($this->recipe)((int) $how[0], (int) $how[1]) : null;
                if ($recipe && (int) ($recipe['product_type_id'] ?? 0) === $t) {
                    $steps[$t] = ['blueprint' => (int) $how[0], 'activity' => (int) $how[1], 'recipe' => $recipe, 'depth' => $steps[$type]['depth'] + 1];
                    $queue[] = $t;
                }
            }
        }

        [$order, $cut] = $this->order($root, $steps);

        $left = $this->stock;
        $demand = [$root => $runs * max(1, (int) $rootRecipe['product_quantity'])];
        $bought = [];
        $out = [];

        foreach ($order as $t) {
            $step = $steps[$t];
            $recipe = $step['recipe'];
            $perRun = max(1, (int) $recipe['product_quantity']);
            $gross = $demand[$t] ?? 0;

            if ($t === $root) {
                // The root is what was asked for, so stock of it never shrinks the job.
                [$fromHangar, $fromPending, $net, $stepRuns] = [0, 0, $gross, $runs];
            } else {
                [$fromHangar, $fromPending] = self::take($left, $t, $gross);
                $net = $gross - $fromHangar - $fromPending;
                $stepRuns = (int) ceil($net / $perRun);
            }

            $reaction = $step['activity'] === IndustryActivity::REACTIONS;
            $stepMe = $t === $root ? $me : ($reaction ? 0 : $this->componentMe);
            $stepTe = $t === $root ? $te : ($reaction ? 0 : $this->componentTe);
            $bonus = ($this->bonus)($step['activity'], $recipe);
            $perRunSeconds = (int) $recipe['time'] * (1 - $stepTe / 100) * $bonus['time'] * ($this->skillTime)($step['activity'], $recipe);
            $jobs = self::split($stepRuns, $perRunSeconds, $this->maxJobSeconds);

            foreach ($jobs as $jobRuns) {
                foreach ($recipe['materials'] as $mat) {
                    $c = (int) $mat['type_id'];
                    $qty = MaterialQuantity::of((int) $mat['base_quantity'], $jobRuns, $stepMe / 100, $bonus['material']);
                    if (isset($steps[$c]) && ! isset($cut[$t][$c])) {
                        $demand[$c] = ($demand[$c] ?? 0) + $qty;
                    } else {
                        $bought[$c] = ($bought[$c] ?? 0) + $qty;
                    }
                }
            }

            $out[$t] = [
                'type_id' => $t,
                'name' => $names[$t] ?? ('Type #' . $t),
                'blueprint_type_id' => $step['blueprint'],
                'activity_id' => $step['activity'],
                'need' => $gross,
                'hangar' => $fromHangar,
                'pending' => $fromPending,
                'build' => $net,
                'runs' => $stepRuns,
                'per_run' => $perRun,
                'surplus' => $stepRuns * $perRun - $net,
                'jobs' => $jobs,
                'per_run_seconds' => $perRunSeconds,
                'longest_job_seconds' => $jobs === [] ? 0 : (int) ceil(max($jobs) * $perRunSeconds),
                'me' => $stepMe,
                'te' => $stepTe,
                'material_multiplier' => $bonus['material'],
                'time_multiplier' => $bonus['time'],
                'is_root' => $t === $root,
            ];
        }

        $materials = [];
        foreach ($bought as $t => $gross) {
            [$fromHangar, $fromPending] = self::take($left, $t, $gross);
            $materials[$t] = [
                'type_id' => $t,
                'name' => $names[$t] ?? ('Type #' . $t),
                'need' => $gross,
                'hangar' => $fromHangar,
                'pending' => $fromPending,
                'missing' => $gross - $fromHangar - $fromPending,
            ];
        }

        $this->settle($out, $materials, $steps, $cut, $order);

        // A part whose only users are already covered by stock isn't needed at all.
        $stepList = array_values(array_filter($out, fn ($s) => $s['is_root'] || $s['need'] > 0));
        usort($stepList, fn ($a, $b) => [$a['stage'], $a['name']] <=> [$b['stage'], $b['name']]);
        $materialList = array_values($materials);
        usort($materialList, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return ['steps' => $stepList, 'materials' => $materialList, 'root' => $out[$root]];
    }

    /**
     * Runs split into jobs no longer than the cap, as evenly as they go.
     *
     * @return int[]
     */
    public static function split(int $runs, float $perRunSeconds, int $maxJobSeconds): array
    {
        if ($runs <= 0) {
            return [];
        }

        $cap = $perRunSeconds > 0 && $maxJobSeconds > 0 ? max(1, (int) floor($maxJobSeconds / $perRunSeconds)) : $runs;
        $count = (int) ceil($runs / $cap);
        $each = intdiv($runs, $count);
        $extra = $runs % $count;

        return array_merge(array_fill(0, $extra, $each + 1), array_fill(0, $count - $extra, $each));
    }

    /**
     * Takes from hangar stock first, then from running jobs' output.
     *
     * @return array{0:int,1:int}
     */
    private static function take(array &$left, int $type, int $want): array
    {
        $hangar = min($want, max(0, (int) ($left[$type]['hangar'] ?? 0)));
        $pending = min($want - $hangar, max(0, (int) ($left[$type]['pending'] ?? 0)));

        if (isset($left[$type])) {
            $left[$type]['hangar'] = ($left[$type]['hangar'] ?? 0) - $hangar;
            $left[$type]['pending'] = ($left[$type]['pending'] ?? 0) - $pending;
        }

        return [$hangar, $pending];
    }

    /**
     * Every part after everything that uses it, so its demand is complete
     * before its runs are worked out. An input that would loop back on its
     * own chain is bought instead.
     *
     * @return array{0:int[], 1:array<int,array<int,bool>>}
     */
    private function order(int $root, array $steps): array
    {
        $order = [];
        $cut = [];
        $state = [];

        $visit = function (int $t) use (&$visit, &$order, &$cut, &$state, $steps): void {
            $state[$t] = 1;
            foreach ($steps[$t]['recipe']['materials'] as $mat) {
                $c = (int) $mat['type_id'];
                if (! isset($steps[$c])) {
                    continue;
                }
                if (($state[$c] ?? 0) === 1) {
                    $cut[$t][$c] = true;
                } elseif (($state[$c] ?? 0) === 0) {
                    $visit($c);
                }
            }
            $state[$t] = 2;
            $order[] = $t;
        };
        $visit($root);

        return [array_reverse($order), $cut];
    }

    /** Stage and readiness for every step, once all the stock is shared out. */
    private function settle(array &$out, array $materials, array $steps, array $cut, array $order): void
    {
        $building = fn (int $c, int $from): bool => isset($out[$c]) && ! isset($cut[$from][$c]) && $out[$c]['runs'] > 0;

        foreach (array_reverse($order) as $t) {
            $stage = 1;
            $worst = self::READY;

            foreach ($steps[$t]['recipe']['materials'] as $mat) {
                $c = (int) $mat['type_id'];

                if ($building($c, $t)) {
                    $stage = max($stage, $out[$c]['stage'] + 1);
                    $state = self::WAITING_STEP;
                } elseif (isset($materials[$c]) && $materials[$c]['missing'] > 0) {
                    $state = self::MISSING;
                } elseif (($materials[$c]['pending'] ?? 0) > 0 || (isset($out[$c]) && $out[$c]['pending'] > 0)) {
                    $state = self::WAITING_JOB;
                } else {
                    $state = self::READY;
                }

                if (self::SEVERITY[$state] > self::SEVERITY[$worst]) {
                    $worst = $state;
                }
            }

            $out[$t]['stage'] = $stage;
            $out[$t]['status'] = $out[$t]['runs'] > 0 ? $worst : self::COVERED;
        }
    }
}
