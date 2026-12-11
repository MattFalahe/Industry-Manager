<?php

namespace IndustryManager\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use IndustryManager\Helpers\Decryptor;
use IndustryManager\Helpers\FacilityBonus;
use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Helpers\IndustryData;
use IndustryManager\Helpers\IndustrySkill;
use IndustryManager\Helpers\MarketTax;
use IndustryManager\Helpers\QueryParam;
use IndustryManager\Helpers\TypeNames;
use IndustryManager\Services\BlueprintRepository;
use IndustryManager\Services\BuildCosting;
use IndustryManager\Services\BuildPlanner;
use IndustryManager\Services\CharacterResolver;
use IndustryManager\Services\CostLedger;
use IndustryManager\Services\FacilityService;
use IndustryManager\Services\InventionCalculator;
use IndustryManager\Services\JobsService;
use IndustryManager\Services\PriceService;
use IndustryManager\Services\ProductionCalculator;
use IndustryManager\Services\ReactionService;
use IndustryManager\Services\SetupService;
use IndustryManager\Services\SkillService;
use IndustryManager\Services\SlotService;
use IndustryManager\Services\StatusService;
use IndustryManager\Services\StockService;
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
            $stats['total_blueprints'] = $rows->sum('units');
            $stats['blueprint_types'] = $rows->pluck('type_id')->unique()->count();
            $stats['bpo_count'] = $rows->where('is_bpo', true)->sum('units');
            $stats['bpc_count'] = $rows->where('is_bpo', false)->sum('units');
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

        $ownerType = $request->query('owner');
        $ownerType = in_array($ownerType, ['character', 'corporation'], true) ? $ownerType : null;
        $grouped = collect();
        $flat = collect();

        try {
            $flat = $blueprints->forUser(array_filter([
                'owner_type' => $ownerType,
            ]));
            $grouped = $blueprints->groupByType($flat);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[Industry Manager] blueprint list failed: ' . $e->getMessage());
        }

        return view('industry-manager::blueprints.index', [
            'sdeReady' => $sdeReady,
            'groups' => $grouped,
            'ownerFilter' => $ownerType,
            'totalBlueprints' => $flat->sum('units'),
        ]);
    }

    /**
     * Production calculator + tree visualizer.
     *
     * Query params: bp (blueprint type id), me (0-10), runs, sub_me, activity.
     * Without bp, shows the picker (the user's blueprints) and an empty state.
     */
    public function calculator(
        Request $request,
        BlueprintRepository $blueprints,
        ProductionCalculator $calc,
        SetupService $setups,
        FacilityService $facilities,
        StockService $stock,
        SlotService $slots,
        SkillService $skills,
        CharacterResolver $resolver,
        PriceService $prices
    ) {
        $sdeReady = IndustryData::isInstalled();

        $bp = QueryParam::wholeNumber($request->query('bp'));
        $activity = (int) $request->query('activity', IndustryActivity::MANUFACTURING) === IndustryActivity::REACTIONS
            ? IndustryActivity::REACTIONS
            : IndustryActivity::MANUFACTURING;
        $runs = max(1, min(100000, (int) $request->query('runs', 1)));
        // Formulas have no ME or TE to research.
        $me = $activity === IndustryActivity::REACTIONS ? 0 : max(0, min(10, (int) $request->query('me', 0)));
        $te = $activity === IndustryActivity::REACTIONS ? 0 : max(0, min(20, (int) $request->query('te', 0)));

        $setup = $setups->get();
        $facility = $facilities->resolve($setup);
        $characterId = $setup['character_id'] ?? $resolver->mainCharacterId();

        $tree = null;
        $recipe = null;
        $plan = null;
        $productName = null;
        $ownedMeOptions = [];
        $matches = [];
        $slotRows = [];
        $rootBonus = FacilityBonus::NONE;
        $costing = null;
        $pricing = null;
        $overrides = self::overrides($request);

        if ($sdeReady && $bp !== null) {
            $recipe = $calc->recipe($bp, $activity);

            if ($recipe) {
                $levels = $characterId ? $skills->levels($characterId) : [];
                $manufacturing = $calc->buildableMap(IndustryActivity::MANUFACTURING);
                $reactions = $setup['build_reactions'] ? $calc->buildableMap(IndustryActivity::REACTIONS) : [];

                $recipeOf = fn (int $blueprint, int $act) => $calc->recipe($blueprint, $act);
                $how = fn (int $type) => isset($manufacturing[$type])
                    ? [$manufacturing[$type], IndustryActivity::MANUFACTURING]
                    : (isset($reactions[$type]) ? [$reactions[$type], IndustryActivity::REACTIONS] : null);
                $bonusOf = fn (int $act, array $r) => FacilityService::multipliers($facility, $act, $r['product_group_id'] ?? null, $r['product_category_id'] ?? null);
                $planWith = fn (callable $buildable, array $stockByType = []) => (new BuildPlanner(
                    $recipeOf,
                    $buildable,
                    $bonusOf,
                    fn (int $act) => IndustrySkill::timeMultiplier($act, $levels),
                    $stockByType,
                    [
                        'component_me' => $setup['component_me'],
                        'component_te' => $setup['component_te'],
                        'max_job_seconds' => $setup['max_job_days'] * 86400,
                    ]
                ))->plan($bp, $activity, $runs, $me, $te);

                // Every part built and nothing in stock is the widest the build
                // gets, so this names every type it can touch. Prices and stock
                // are read for those alone, then the build is planned around them.
                $draft = $planWith($how);
                if ($draft !== null) {
                    $types = array_values(array_unique(array_merge(array_column($draft['steps'], 'type_id'), array_column($draft['materials'], 'type_id'))));
                    $market = $prices->marketFor($setup['market']);
                    $quotes = $market !== null ? $prices->quotes($types, $market['key']) : [];
                    if ($market !== null) {
                        $prices->hold($types, $market['key']);
                    }

                    $materialSide = $setup['material_price'];
                    $costing = new BuildCosting(
                        $recipeOf,
                        $how,
                        $bonusOf,
                        fn (int $type) => PriceService::unit($quotes[$type] ?? null, $materialSide),
                        ['component_me' => $setup['component_me'], 'overrides' => $overrides]
                    );
                    $chosen = fn (int $type) => $costing->buys($type) ? null : $how($type);

                    $plan = $planWith($chosen, $stock->forTypes($types, $setup, $facility['system_id']));
                    if ($plan !== null && $market !== null) {
                        $pricing = $this->priceBuild($market, $setup, $quotes, $costing, $planWith, $chosen, $draft, $plan, $skills, $characterId);
                    }
                }

                $rootBonus = FacilityService::multipliers($facility, $activity, $recipe['product_group_id'] ?? null, $recipe['product_category_id'] ?? null);

                $tree = $calc->tree($bp, [
                    'me' => $me,
                    'runs' => $runs,
                    'sub_component_me' => $setup['component_me'],
                    'activity_id' => $activity,
                ]);

                if (! empty($recipe['product_type_id'])) {
                    $productName = TypeNames::nameOf((int) $recipe['product_type_id']);
                }

                $owned = $blueprints->forUser();

                // Offer the ME levels the user actually owns for this blueprint,
                // so they can match the calc to a real copy/original.
                $ownedMeOptions = $owned->where('type_id', $bp)->pluck('me')->unique()->sortDesc()->values()->all();
                $matches = $plan ? self::blueprintMatches($plan['steps'], $owned) : [];
                $slotRows = $slots->forUser();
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
            'te' => $te,
            'runs' => $runs,
            'activity' => $activity,
            'recipe' => $recipe,
            'tree' => $tree,
            'plan' => $plan,
            'productName' => $productName,
            'ownedMeOptions' => $ownedMeOptions,
            'picker' => $picker,
            'setup' => $setup,
            'facility' => $facility,
            'rootBonus' => $rootBonus,
            'characterName' => $characterId ? DB::table('character_infos')->where('character_id', $characterId)->value('name') : null,
            'matches' => $matches,
            'slots' => $slotRows,
            'costing' => $costing,
            'pricing' => $pricing,
            'overrides' => $overrides,
            'pricesAvailable' => $prices->available(),
        ]);
    }

    /**
     * What the build costs and earns at the user's market: the plan as
     * chosen, and beside it every part built and every part bought, so the
     * gap between them is in plain sight.
     */
    private function priceBuild(array $market, array $setup, array $quotes, BuildCosting $costing, callable $planWith, callable $chosen, array $buildAll, array $stocked, SkillService $skills, ?int $characterId): array
    {
        $taxCharacter = $setup['seller_character_id'] ?? $characterId;
        $levels = $taxCharacter ? $skills->levels($taxCharacter) : [];
        $taxes = [
            'sales' => MarketTax::salesTax($levels),
            'broker' => MarketTax::brokerFee($levels, $setup['broker_fee'], $market['structure']),
            'buy_orders' => $setup['material_price'] !== 'sell',
            'sell_order' => $setup['product_price'] !== 'buy',
        ];

        $materialPrice = [];
        $partValue = [];
        $updated = null;
        foreach ($quotes as $type => $quote) {
            $materialPrice[$type] = PriceService::unit($quote, $setup['material_price']);
            $partValue[$type] = $materialPrice[$type] ?? $costing->part($type)['build'];
            if ($quote['updated_at'] !== null && ($quote['sell'] !== null || $quote['buy'] !== null)) {
                $updated = $updated === null ? $quote['updated_at'] : max($updated, $quote['updated_at']);
            }
        }

        $root = (int) $buildAll['root']['type_id'];
        $productPrice = PriceService::unit($quotes[$root] ?? null, $setup['product_price']);
        $ledger = fn (?array $plan) => $plan !== null ? CostLedger::of($plan, $materialPrice, $partValue, $productPrice, $taxes) : null;

        return [
            'market' => $market,
            'taxes' => $taxes,
            'accounting' => (int) ($levels[MarketTax::ACCOUNTING] ?? 0),
            'broker_relations' => (int) ($levels[MarketTax::BROKER_RELATIONS] ?? 0),
            'tax_character' => $taxCharacter ? DB::table('character_infos')->where('character_id', $taxCharacter)->value('name') : null,
            'material_price' => $materialPrice,
            'product_price' => $productPrice,
            'updated' => $updated,
            'ledger' => $ledger($planWith($chosen)),
            'build_all' => $ledger($buildAll),
            'buy_all' => $ledger($planWith(fn () => null)),
            'cash' => CostLedger::cash($stocked, $materialPrice, $taxes),
        ];
    }

    /**
     * Parts the user chose to buy or to build, from ?buy[]= and ?build[]=.
     *
     * @return array<int,string>
     */
    public static function overrides(Request $request): array
    {
        $out = [];
        foreach (['buy' => BuildCosting::BUY, 'build' => BuildCosting::BUILD] as $param => $choice) {
            $list = $request->query($param, []);
            foreach (array_slice(is_array($list) ? $list : [$list], 0, 200) as $raw) {
                $type = QueryParam::wholeNumber($raw);
                if ($type !== null) {
                    $out[$type] = $choice;
                }
            }
        }

        return $out;
    }

    /**
     * For each step, the blueprints the user owns for it: an original covers
     * any number of runs, copies only the runs they have left.
     *
     * @return array<int,array{originals:int, best_me:?int, best_te:?int, copies:int, copy_runs:int, enough:bool}>
     */
    public static function blueprintMatches(array $steps, Collection $owned): array
    {
        $out = [];
        foreach ($steps as $step) {
            if ($step['runs'] <= 0) {
                continue;
            }

            $mine = $owned->where('type_id', $step['blueprint_type_id']);
            $originals = $mine->where('is_bpo', true);
            $copies = $mine->where('is_bpo', false);
            $copyRuns = (int) $copies->sum(fn ($c) => max(0, (int) $c['runs']) * max(1, (int) $c['units']));

            $out[$step['type_id']] = [
                'originals' => (int) $originals->sum('units'),
                'best_me' => $mine->isEmpty() ? null : (int) $mine->max('me'),
                'best_te' => $mine->isEmpty() ? null : (int) $mine->max('te'),
                'copies' => (int) $copies->sum('units'),
                'copy_runs' => $copyRuns,
                'enough' => $originals->isNotEmpty() || $copyRuns >= $step['runs'],
            ];
        }

        return $out;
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
        $bp = QueryParam::wholeNumber($request->query('bp'));
        $data = null;

        if ($sdeReady && $bp !== null) {
            $data = $inv->invent($bp);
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
        $formula = QueryParam::wholeNumber($request->query('formula'));
        $recipe = null;
        $productName = null;

        if ($sdeReady && $formula !== null) {
            $recipe = $calc->recipe($formula, IndustryActivity::REACTIONS);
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

    public function settings(StatusService $status, FacilityService $facilities)
    {
        return view('industry-manager::settings.index', [
            'sde' => $status->sdeStatus(),
            'imports' => $status->importState(),
            'coverage' => $status->recipeCoverage(),
            'cacheDriver' => $status->cacheDriver(),
            'facilities' => $facilities->facilityList(),
            'structureTypes' => $facilities->structureTypeChoices(),
            'rigTypes' => $facilities->rigChoices(),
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
    public function diagnostic(Request $request, StatusService $status, ProductionCalculator $calc, SetupService $setups, FacilityService $facilities)
    {
        // --- Health / Data Integrity / Imports ---
        $sde = $status->sdeStatus();
        $coverage = $status->recipeCoverage();
        $cacheDriver = $status->cacheDriver();
        $checks = $status->importChecks();
        $imports = $status->recentImports();

        // --- Industry Trace ---
        $traceBp = QueryParam::wholeNumber($request->query('trace_bp'));
        $traceMe = max(0, min(10, (int) $request->query('trace_me', 0)));
        $traceRuns = max(1, min(100000, (int) $request->query('trace_runs', 1)));
        $trace = null;
        $traceFacility = null;
        if (IndustryData::isInstalled() && $traceBp !== null) {
            $facility = $facilities->resolve($setups->get());
            $recipe = $calc->recipe($traceBp);
            $modifier = $recipe
                ? FacilityService::multipliers($facility, IndustryActivity::MANUFACTURING, $recipe['product_group_id'] ?? null, $recipe['product_category_id'] ?? null)['material']
                : 1.0;
            $trace = $calc->trace($traceBp, $traceMe, $traceRuns, IndustryActivity::MANUFACTURING, $modifier);
            $traceFacility = $facility['found'] ? $facility['name'] : null;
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
            'traceFacility' => $traceFacility,
        ]);
    }
}
