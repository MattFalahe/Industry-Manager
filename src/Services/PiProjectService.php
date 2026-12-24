<?php

namespace IndustryManager\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use IndustryManager\Helpers\TypeNames;
use IndustryManager\Models\PiProject;
use IndustryManager\Models\PiProjectObjective;
use IndustryManager\Models\PiProjectPlanet;

/**
 * PiProjectService — account-level PI production planning.
 *
 * CRUD for projects / objectives / assigned planets, plus the read-time
 * compute that turns objectives into a full PI material requirement (via the
 * schematic tree) and matches it against the output rates of the project's
 * assigned planets.
 *
 * All scoped to the current user: projects belong to a user_id, and only the
 * user's own planets may be assigned.
 */
class PiProjectService
{
    private CharacterResolver $resolver;
    private PiSchematicService $schematics;
    private PlanetaryService $planetary;

    public function __construct(
        ?CharacterResolver $resolver = null,
        ?PiSchematicService $schematics = null,
        ?PlanetaryService $planetary = null
    ) {
        $this->resolver = $resolver ?? new CharacterResolver();
        $this->schematics = $schematics ?? new PiSchematicService();
        $this->planetary = $planetary ?? new PlanetaryService($this->resolver);
    }

    private function userId(): ?int
    {
        $u = $this->resolver->user();

        return $u ? (int) $u->id : null;
    }

    public function userProjects(): Collection
    {
        $uid = $this->userId();
        if (! $uid) {
            return collect();
        }

        return PiProject::where('user_id', $uid)
            ->withCount(['objectives', 'planets'])
            ->orderBy('name')
            ->get();
    }

    public function find(int $id): ?PiProject
    {
        $uid = $this->userId();
        if (! $uid) {
            return null;
        }

        return PiProject::where('user_id', $uid)->where('id', $id)->first();
    }

    public function create(string $name, ?string $description): PiProject
    {
        return PiProject::create([
            'user_id' => $this->userId(),
            'name' => $name,
            'description' => $description,
        ]);
    }

    public function delete(PiProject $project): void
    {
        $project->objectives()->delete();
        $project->planets()->delete();
        $project->delete();
    }

    public function addObjective(PiProject $project, int $typeId, int $quantity): void
    {
        PiProjectObjective::create([
            'project_id' => $project->id,
            'type_id' => $typeId,
            'target_quantity' => max(1, min(PiSchematicService::MAX_QUANTITY, $quantity)),
        ]);
    }

    public function removeObjective(PiProject $project, int $objectiveId): void
    {
        PiProjectObjective::where('project_id', $project->id)->where('id', $objectiveId)->delete();
    }

    /** @return bool  false when it isn't one of the user's own colonies */
    public function assignPlanet(PiProject $project, int $characterId, int $planetId): bool
    {
        if (! $this->planetary->hasColony($characterId, $planetId)) {
            return false;
        }

        PiProjectPlanet::firstOrCreate([
            'project_id' => $project->id,
            'character_id' => $characterId,
            'planet_id' => $planetId,
        ]);

        return true;
    }

    public function unassignPlanet(PiProject $project, int $id): void
    {
        PiProjectPlanet::where('project_id', $project->id)->where('id', $id)->delete();
    }

    /**
     * Compute the project plan: required materials (all tiers) vs the output
     * rates of assigned planets.
     *
     * @return array{project:PiProject, objectives:array, required:array, slowest:?array, assigned_planets:array, available_planets:array}
     */
    public function overview(PiProject $project): array
    {
        $objectives = $project->objectives()->get();

        $required = [];
        $objList = [];
        foreach ($objectives as $o) {
            $name = TypeNames::nameOf((int) $o->type_id) ?? ('Type #' . $o->type_id);
            $objList[] = [
                'id' => $o->id,
                'type_id' => (int) $o->type_id,
                'name' => $name,
                'target' => (int) $o->target_quantity,
            ];

            // tree() reads a missing quantity as one cycle's output, which
            // would invent a requirement for an objective nobody set.
            if ((int) $o->target_quantity < 1) {
                continue;
            }

            $tree = $this->schematics->tree((int) $o->type_id, (int) $o->target_quantity);
            if ($tree) {
                $this->flatten($tree['root'], $required);
            } else {
                $this->addRequired($required, (int) $o->type_id, $name, null, (int) $o->target_quantity);
            }
        }

        // Supply rates (per hour) from assigned planets.
        $assigned = $project->planets()->get();
        $assignedSet = $assigned->map(fn ($a) => $a->character_id . ':' . $a->planet_id)->all();

        $mine = fn (array $line) => in_array($line['character_id'] . ':' . $line['planet_id'], $assignedSet, true);
        $reqList = self::coverage(
            array_values($required),
            $this->planetary->extractors()->filter($mine),
            $this->planetary->factories()->filter($mine),
            time()
        );
        usort($reqList, fn ($a, $b) => [$b['tier'] ?? -1, $a['name']] <=> [$a['tier'] ?? -1, $b['name']]);

        // Everything runs side by side, so the project takes as long as its slowest line.
        $slowest = null;
        foreach ($reqList as $r) {
            if ($r['hours'] !== null && ($slowest === null || $r['hours'] > $slowest['hours'])) {
                $slowest = $r;
            }
        }

        // Assigned planet display + the user's still-unassigned planets.
        $charNames = DB::table('character_infos')
            ->whereIn('character_id', $this->resolver->characterIds() ?: [0])
            ->pluck('name', 'character_id');

        $assignedList = $assigned->map(function ($a) use ($charNames) {
            $pl = DB::table('planets')->where('planet_id', $a->planet_id)->value('name');

            return [
                'id' => $a->id,
                'character_id' => (int) $a->character_id,
                'character_name' => $charNames[$a->character_id] ?? ('Character #' . $a->character_id),
                'planet_id' => (int) $a->planet_id,
                'planet_name' => $pl ?? ('Planet #' . $a->planet_id),
            ];
        })->all();

        $available = $this->planetary->colonies()->filter(function ($c) use ($assignedSet) {
            return ! in_array($c['character_id'] . ':' . $c['planet_id'], $assignedSet, true);
        })->values()->all();

        return [
            'project' => $project,
            'objectives' => $objList,
            'required' => $reqList,
            'slowest' => $slowest,
            'assigned_planets' => $assignedList,
            'available_planets' => $available,
        ];
    }

    /**
     * How long the assigned planets take to make each required amount. An
     * extractor makes nothing once its program has run out, so only running
     * ones count. SeAT can't see whether a factory has its inputs, so those
     * count as running.
     *
     * @param  array[]  $required  with type_id and quantity
     * @param  iterable<array>  $extractors  PlanetaryService::extractors rows on assigned planets
     * @param  iterable<array>  $factories  PlanetaryService::factories rows on assigned planets
     * @return array[]  each with supplied_rate an hour, hours to make it all (null when nothing
     *         makes it) and how many of its extractors have stopped
     */
    public static function coverage(array $required, iterable $extractors, iterable $factories, int $now): array
    {
        $rate = [];
        $stopped = [];
        foreach ($extractors as $e) {
            $type = $e['product_type_id'];
            // SeAT keeps the expiry in UTC, as 'Y-m-d H:i:s', which sorts as text.
            if ($e['expiry_time'] !== null && $e['expiry_time'] > gmdate('Y-m-d H:i:s', $now)) {
                $rate[$type] = ($rate[$type] ?? 0) + $e['qty_per_hour'];
            } else {
                $stopped[$type] = ($stopped[$type] ?? 0) + 1;
            }
        }
        foreach ($factories as $f) {
            if ($f['output_type_id'] && $f['cycle_time']) {
                $rate[$f['output_type_id']] = ($rate[$f['output_type_id']] ?? 0) + $f['output_qty'] * $f['factory_count'] * (3600 / $f['cycle_time']);
            }
        }

        return array_map(function (array $r) use ($rate, $stopped) {
            $perHour = $rate[$r['type_id']] ?? 0;

            return $r + [
                'supplied_rate' => $perHour,
                'hours' => $perHour > 0 ? $r['quantity'] / $perHour : null,
                'stopped' => $stopped[$r['type_id']] ?? 0,
            ];
        }, $required);
    }

    private function flatten(array $node, array &$acc): void
    {
        $this->addRequired($acc, (int) $node['type_id'], $node['name'], $node['tier'] ?? null, (int) $node['quantity']);
        foreach (($node['children'] ?? []) as $c) {
            $this->flatten($c, $acc);
        }
    }

    private function addRequired(array &$acc, int $typeId, string $name, ?int $tier, int $qty): void
    {
        if (! isset($acc[$typeId])) {
            $acc[$typeId] = ['type_id' => $typeId, 'name' => $name, 'tier' => $tier, 'quantity' => 0];
        }
        $acc[$typeId]['quantity'] += $qty;
    }
}
