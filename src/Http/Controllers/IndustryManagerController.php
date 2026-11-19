<?php

namespace IndustryManager\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use IndustryManager\Helpers\Decryptor;
use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Helpers\IndustryData;
use IndustryManager\Helpers\TypeNames;
use IndustryManager\Services\BlueprintRepository;
use IndustryManager\Services\CharacterResolver;
use IndustryManager\Services\InventionCalculator;
use IndustryManager\Services\JobsService;
use IndustryManager\Services\ProductionCalculator;
use IndustryManager\Services\ReactionService;
use IndustryManager\Services\StatusService;
use IndustryManager\Services\StructureService;

/**
 * Industry Manager — primary controller.
 *
 * Pages built on SeAT live data work from install; the recipe pages wait
 * for the first static data import.
 */
class IndustryManagerController extends Controller
{
    /**
     * Dashboard — at-a-glance counts over the user's own blueprints, plus the
     * SDE-installed status banner.
     */
    public function index(BlueprintRepository $blueprints)
    {
        $sdeReady = IndustryData::isInstalled();

        $stats = [
            'sde_ready' => $sdeReady,
            'blueprint_types' => 0,
            'total_blueprints' => 0,
            'bpo_count' => 0,
            'bpc_count' => 0,
        ];

        try {
            $rows = $blueprints->forUser();
            $stats['total_blueprints'] = $rows->count();
            $stats['blueprint_types'] = $rows->pluck('type_id')->unique()->count();
            $stats['bpo_count'] = $rows->where('is_bpo', true)->count();
            $stats['bpc_count'] = $rows->where('is_bpo', false)->count();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[Industry Manager] dashboard stats failed: ' . $e->getMessage());
        }

        return view('industry-manager::index', compact('stats'));
    }

    /**
     * Blueprint library — the user's own character + corporation blueprints,
     * grouped by type for a compact view. Each row links to the calculator.
     */
    public function blueprints(Request $request, BlueprintRepository $blueprints)
    {
        $sdeReady = IndustryData::isInstalled();

        $ownerType = $request->query('owner'); // 'character' | 'corporation' | null
        $grouped = collect();
        $flat = collect();

        try {
            $flat = $blueprints->forUser(array_filter([
                'owner_type' => in_array($ownerType, ['character', 'corporation'], true) ? $ownerType : null,
            ]));
            $grouped = $blueprints->groupByType($flat);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[Industry Manager] blueprint list failed: ' . $e->getMessage());
        }

        return view('industry-manager::blueprints.index', [
            'sdeReady' => $sdeReady,
            'groups' => $grouped,
            'ownerFilter' => $ownerType,
            'totalBlueprints' => $flat->count(),
        ]);
    }

    /**
     * Production calculator + tree visualizer.
     *
     * Query params: bp (blueprint type id), me (0-10), runs, sub_me, activity.
     * Without bp, shows the picker (the user's blueprints) and an empty state.
     */
    public function calculator(Request $request, BlueprintRepository $blueprints, ProductionCalculator $calc)
    {
        $sdeReady = IndustryData::isInstalled();

        $bp = $request->query('bp');
        $me = (int) $request->query('me', 0);
        $runs = (int) $request->query('runs', 1);
        $subMe = (int) $request->query('sub_me', 0);
        $activity = (int) $request->query('activity', IndustryActivity::MANUFACTURING);

        // Clamp inputs to sane ranges.
        $me = max(0, min(10, $me));
        $subMe = max(0, min(10, $subMe));
        $runs = max(1, min(100000, $runs));

        $tree = null;
        $recipe = null;
        $productName = null;
        $ownedMeOptions = [];

        if ($sdeReady && $bp !== null && ctype_digit((string) $bp)) {
            $bp = (int) $bp;
            $recipe = $calc->recipe($bp, $activity);

            if ($recipe) {
                $tree = $calc->tree($bp, [
                    'me' => $me,
                    'runs' => $runs,
                    'sub_component_me' => $subMe,
                    'activity_id' => $activity,
                ]);

                if (! empty($recipe['product_type_id'])) {
                    $productName = TypeNames::nameOf((int) $recipe['product_type_id']);
                }

                // Offer the ME levels the user actually owns for this blueprint,
                // so they can match the calc to a real copy/original.
                $ownedMeOptions = $blueprints->forUser()
                    ->where('type_id', $bp)
                    ->pluck('me')
                    ->unique()
                    ->sortDesc()
                    ->values()
                    ->all();
            }
        }

        // Picker list (the user's blueprint types) for the empty/selection state.
        $picker = collect();
        try {
            $picker = $blueprints->groupByType($blueprints->forUser());
        } catch (\Throwable $e) {
            // non-fatal
        }

        return view('industry-manager::calculator.index', [
            'sdeReady' => $sdeReady,
            'bp' => $bp,
            'me' => $me,
            'runs' => $runs,
            'subMe' => $subMe,
            'activity' => $activity,
            'recipe' => $recipe,
            'tree' => $tree,
            'productName' => $productName,
            'ownedMeOptions' => $ownedMeOptions,
            'picker' => $picker,
        ]);
    }

    /**
     * Legacy blueprint-detail route now folds into the calculator, which is the
     * richer view of "what does this blueprint need". Kept as a redirect so any
     * existing links / bookmarks to /blueprint/{id} still resolve.
     */
    public function blueprintDetail($type_id)
    {
        return redirect()->route('industry-manager.calculator', ['bp' => (int) $type_id]);
    }

    public function structures(StructureService $structures)
    {
        return view('industry-manager::structures.index', [
            'structures' => $structures->forUser(),
            'bonusesLoaded' => IndustryData::isInstalled(),
        ]);
    }

    public function jobs(JobsService $jobs)
    {
        $data = $jobs->forUser();

        return view('industry-manager::jobs.index', [
            'jobs' => $data['jobs'],
            'counts' => $data['counts'],
        ]);
    }

    public function invention(Request $request, BlueprintRepository $blueprints, InventionCalculator $inv)
    {
        $sdeReady = IndustryData::isInstalled();
        $bp = $request->query('bp');
        $data = null;

        if ($sdeReady && $bp !== null && ctype_digit((string) $bp)) {
            $data = $inv->invent((int) $bp);
        }

        $picker = collect();
        try {
            $picker = $blueprints->groupByType($blueprints->forUser());
        } catch (\Throwable $e) {
            // non-fatal
        }

        return view('industry-manager::invention.index', [
            'sdeReady' => $sdeReady,
            'bp' => $bp,
            'data' => $data,
            'picker' => $picker,
            'decryptors' => Decryptor::LIST,
            'skillMultV' => Decryptor::SKILL_MULTIPLIER_AT_V,
            'baseMe' => Decryptor::BASE_ME,
            'baseTe' => Decryptor::BASE_TE,
        ]);
    }

    public function reactions(Request $request, ReactionService $reactions, ProductionCalculator $calc)
    {
        $sdeReady = IndustryData::isInstalled();
        $formula = $request->query('formula');
        $recipe = null;
        $productName = null;

        if ($sdeReady && $formula !== null && ctype_digit((string) $formula)) {
            $recipe = $calc->recipe((int) $formula, IndustryActivity::REACTIONS);
            if ($recipe && ! empty($recipe['product_type_id'])) {
                $productName = TypeNames::nameOf((int) $recipe['product_type_id']);
            }
        }

        $formulas = collect();
        try {
            $formulas = $reactions->formulas();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[Industry Manager] reaction formulas failed: ' . $e->getMessage());
        }

        return view('industry-manager::reactions.index', [
            'sdeReady' => $sdeReady,
            'formula' => $formula,
            'recipe' => $recipe,
            'productName' => $productName,
            'formulas' => $formulas,
        ]);
    }

    public function settings(StatusService $status)
    {
        return view('industry-manager::settings.index', [
            'sde' => $status->sdeStatus(),
            'imports' => $status->importState(),
            'coverage' => $status->recipeCoverage(),
            'cacheDriver' => $status->cacheDriver(),
        ]);
    }

    public function help()
    {
        return view('industry-manager::help.index');
    }

    /**
     * Diagnostic page — admin-only, tabbed:
     *   Health Checks (default) / Data Integrity / Imports / Industry Trace
     */
    public function diagnostic(Request $request, StatusService $status, ProductionCalculator $calc)
    {
        // --- Health / Data Integrity / Imports ---
        $sde = $status->sdeStatus();
        $coverage = $status->recipeCoverage();
        $cacheDriver = $status->cacheDriver();
        $checks = $status->importChecks();
        $imports = $status->recentImports();

        // --- Industry Trace ---
        // A hand-made address can send a list here, and casting one to text is a 500.
        $traceBp = $request->query('trace_bp');
        $traceBp = is_string($traceBp) && ctype_digit($traceBp) ? $traceBp : null;
        $traceMe = max(0, min(10, (int) $request->query('trace_me', 0)));
        $traceRuns = max(1, (int) $request->query('trace_runs', 1));
        $trace = null;
        if (IndustryData::isInstalled() && $traceBp !== null) {
            $trace = $calc->trace((int) $traceBp, $traceMe, $traceRuns);
        }

        return view('industry-manager::diagnostic.index', [
            'sde' => $sde,
            'coverage' => $coverage,
            'cacheDriver' => $cacheDriver,
            'checks' => $checks,
            'imports' => $imports,
            'trace' => $trace,
            'traceBp' => $traceBp,
            'traceMe' => $traceMe,
            'traceRuns' => $traceRuns,
        ]);
    }
}
