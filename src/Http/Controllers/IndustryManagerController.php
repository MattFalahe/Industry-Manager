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
use IndustryManager\Services\BuildTools;
use IndustryManager\Services\CharacterResolver;
use IndustryManager\Services\CostLedger;
use IndustryManager\Services\FacilityService;
use IndustryManager\Services\InventionCalculator;
use IndustryManager\Services\InventionMatrix;
use IndustryManager\Services\JobsService;
use IndustryManager\Services\PriceService;
use IndustryManager\Services\ProductionCalculator;
use IndustryManager\Services\ReactionMatrix;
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

        // The table is built in the browser from bare values: a page of
        // finished markup for every type owned runs to megabytes.
        $rows = $grouped->map(fn ($g) => [
            $g['type_id'],
            $g['type_name'],
            (int) $g['bpo_count'],
            (int) $g['bpc_count'],
            (int) $g['best_me'],
            (int) $g['best_te'],
            implode(', ', array_slice($g['owners'], 0, 3)) . (count($g['owners']) > 3 ? ' +' . (count($g['owners']) - 3) : ''),
        ])->values()->all();

        return view('industry-manager::blueprints.index', [
            'sdeReady' => $sdeReady,
            'rows' => $rows,
            'ownerFilter' => $ownerType,
            'totalBlueprints' => $flat->sum('units'),
        ]);
    }

    /**
     * Production calculator + tree visualizer.
     *
     * Query params: bp (blueprint type id), me (0-10), te (0-20), runs, activity,
     * buy[] and build[] (parts the user chose to buy or build) with chosen_for
     * (the blueprint those choices were made on).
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
        $ownedLevels = [];
        $matches = [];
        $slotRows = [];
        $rootBonus = FacilityBonus::NONE;
        $costing = null;
        $pricing = null;
        $overrides = self::overrides($request, $bp);

        if ($sdeReady && $bp !== null) {
            $recipe = $calc->recipe($bp, $activity);

            if ($recipe) {
                $levels = $characterId ? $skills->levels($characterId) : [];
                $tools = new BuildTools($calc, $setup, $facility, $levels);
                $how = fn (int $type) => $tools->how($type);
                $planWith = fn (callable $buildable, array $stockByType = []) => $tools->plan($buildable, $bp, $activity, $runs, $me, $te, $stockByType);

                // Every part built and nothing in stock is the widest the build
                // gets, so this names every type it can touch. Prices and stock
                // are read for those alone, then the build is planned around them.
                $draft = $planWith($how);
                if ($draft !== null) {
                    $types = BuildTools::typesOf($draft);
                    $market = $prices->marketFor($setup['market']);
                    $quotes = $market !== null ? $prices->quotes($types, $market['key']) : [];
                    if ($market !== null) {
                        $prices->hold($types, $market['key']);
                    }

                    // Buying a part through a buy order pays the broker fee, so
                    // the fee has a say in whether buying is the cheaper way.
                    $taxCharacter = $setup['seller_character_id'] ?? $characterId;
                    $taxLevels = $taxCharacter ? $skills->levels($taxCharacter) : [];
                    $taxes = MarketTax::rates($taxLevels, $setup, $market['structure'] ?? false);
                    $costing = $tools->costing(PriceService::buyer($quotes, $setup['material_price'], $taxes), $overrides);
                    $chosen = fn (int $type) => $costing->buys($type) ? null : $how($type);

                    $plan = $planWith($chosen, $stock->forTypes($types, $setup, $facility['system_id']));
                    if ($plan !== null && $market !== null) {
                        $pricing = $this->priceBuild($market, $setup, $quotes, $costing, $planWith, $chosen, $draft, $plan, $taxes, $taxLevels, $taxCharacter);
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

                // Offer the ME and TE pairs the user actually owns for this
                // blueprint, so they can match the calc to a real copy/original.
                $ownedLevels = BlueprintRepository::pool($owned->where('type_id', $bp)->sortBy([['me', 'desc'], ['te', 'desc']]));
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
            'ownedLevels' => $ownedLevels,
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
    private function priceBuild(array $market, array $setup, array $quotes, BuildCosting $costing, callable $planWith, callable $chosen, array $buildAll, array $stocked, array $taxes, array $levels, ?int $taxCharacter): array
    {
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
     * They belong to the blueprint they were chosen on (chosen_for), so
     * looking up another one in the same form starts without them.
     *
     * @return array<int,string>
     */
    public static function overrides(Request $request, ?int $blueprint = null): array
    {
        $for = QueryParam::wholeNumber($request->query('chosen_for'));
        if ($for !== null && $for !== $blueprint) {
            return [];
        }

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
            // An original is what the step shows when there is one, so the levels are its own.
            $best = BlueprintRepository::best($originals->isNotEmpty() ? $originals : $copies);

            $out[$step['type_id']] = [
                'originals' => (int) $originals->sum('units'),
                'best_me' => $best !== null ? (int) $best['me'] : null,
                'best_te' => $best !== null ? (int) $best['te'] : null,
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

    public function jobs(Request $request, JobsService $jobs)
    {
        $everything = $request->query('history') === 'all';
        $data = $jobs->forUser($everything);

        // The table is built in the browser from bare values: a page of
        // finished markup for every job runs to megabytes.
        $activities = [];
        $rows = [];
        foreach ($data['jobs'] as $job) {
            $activities[$job['activity_name']] ??= $job['activity_icon'];
            $rows[] = [
                $job['activity_name'],
                $job['blueprint_name'],
                $job['product_name'],
                (int) $job['runs'],
                $job['installer_name'],
                $job['facility_name'],
                $job['state'],
                $job['end_date'],
            ];
        }

        return view('industry-manager::jobs.index', [
            'rows' => $rows,
            'activities' => $activities,
            'counts' => $data['counts'],
            'everything' => $everything,
            'historyDays' => JobsService::HISTORY_DAYS,
        ]);
    }

    public function invention(
        Request $request,
        BlueprintRepository $blueprints,
        InventionCalculator $inv,
        ProductionCalculator $calc,
        SetupService $setups,
        FacilityService $facilities,
        SkillService $skills,
        CharacterResolver $resolver,
        PriceService $prices
    ) {
        $sdeReady = IndustryData::isInstalled();
        $bp = QueryParam::wholeNumber($request->query('bp'));
        $skillsAtV = $request->query('skills') === 'v';
        $data = null;
        $matrices = [];
        $market = null;
        $skillMultiplier = 1.0;
        $characterName = null;

        if ($sdeReady && $bp !== null) {
            $data = $inv->invent($bp);
        }

        if ($data) {
            $setup = $setups->get();
            $characterId = $setup['character_id'] ?? $resolver->mainCharacterId();
            $levels = $characterId ? $skills->levels($characterId) : [];
            $characterName = $characterId ? DB::table('character_infos')->where('character_id', $characterId)->value('name') : null;
            $skillMultiplier = $skillsAtV ? Decryptor::SKILL_MULTIPLIER_AT_V : Decryptor::skillMultiplier($data['skills'], $levels);

            $tools = new BuildTools($calc, $setup, $facilities->resolve($setup), $levels);
            $market = $prices->marketFor($setup['market']);

            // Each outcome's T2 blueprint, and every type building it touches.
            $recipes = [];
            $types = array_column($data['datacores'], 'type_id');
            if ($data['relic']) {
                $types[] = $bp;
            }
            foreach (Decryptor::LIST as $d) {
                if ($d['type_id'] !== null) {
                    $types[] = $d['type_id'];
                }
            }
            foreach ($data['outcomes'] as $i => $oc) {
                $recipes[$i] = $tools->recipe($oc['product_type_id'], IndustryActivity::MANUFACTURING);
                if ($recipes[$i]) {
                    $draft = $tools->plan(fn (int $t) => $tools->how($t), $oc['product_type_id'], IndustryActivity::MANUFACTURING, 1, Decryptor::BASE_ME, Decryptor::BASE_TE);
                    $types = array_merge($types, BuildTools::typesOf($draft));
                }
            }

            $quotes = [];
            if ($market !== null) {
                $quotes = $prices->quotes($types, $market['key']);
                $prices->hold($types, $market['key']);
            }
            $taxCharacter = $setup['seller_character_id'] ?? $characterId;
            $rates = MarketTax::rates($taxCharacter ? $skills->levels($taxCharacter) : [], $setup, $market['structure'] ?? false);
            $unit = PriceService::buyer($quotes, $setup['material_price'], $rates);
            $costing = $tools->costing($unit);

            // An attempt uses up a relic the way it uses up datacores.
            $datacores = $data['relic'] ? $unit($bp) : 0.0;
            foreach ($data['datacores'] as $dc) {
                $price = $unit($dc['type_id']);
                $datacores = $datacores === null || $price === null ? null : $datacores + $price * $dc['quantity'];
            }
            $decryptorPrice = [];
            foreach (Decryptor::LIST as $id => $d) {
                if ($d['type_id'] !== null) {
                    $decryptorPrice[$id] = $unit($d['type_id']);
                }
            }

            foreach ($data['outcomes'] as $i => $oc) {
                $recipe = $recipes[$i];
                $priced = $market !== null && $recipe;
                $matrices[$i] = InventionMatrix::rows($oc, [
                    'skill' => $skillMultiplier,
                    'datacores' => $market !== null ? $datacores : null,
                    'decryptor_price' => $decryptorPrice,
                    'per_run' => (int) ($recipe['product_quantity'] ?? 1),
                    'build' => fn (int $me) => $priced ? $costing->perUnit($recipe, IndustryActivity::MANUFACTURING, $me) : null,
                    'price' => $priced ? PriceService::unit($quotes[(int) $recipe['product_type_id']] ?? null, $setup['product_price']) : null,
                    'keep' => $market !== null ? MarketTax::keep($rates) : null,
                ]);
            }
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
            'matrices' => $matrices,
            'market' => $market,
            'skillsAtV' => $skillsAtV,
            'skillMultiplier' => $skillMultiplier,
            'characterName' => $characterName,
            'pricesAvailable' => $prices->available(),
            'baseMe' => Decryptor::BASE_ME,
            'baseTe' => Decryptor::BASE_TE,
        ]);
    }

    public function reactions(
        Request $request,
        ReactionService $reactions,
        ProductionCalculator $calc,
        SetupService $setups,
        FacilityService $facilities,
        SkillService $skills,
        CharacterResolver $resolver,
        PriceService $prices
    ) {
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

        $setup = $setups->get();
        $facility = $facilities->resolve($setup);
        $characterId = $setup['character_id'] ?? $resolver->mainCharacterId();
        $levels = $characterId ? $skills->levels($characterId) : [];
        $market = $prices->marketFor($setup['market']);

        // The one formula asked for, or every formula for the list.
        $recipes = [];
        if ($recipe) {
            $recipes[$formula] = $recipe;
        } else {
            $calc->load($formulas->pluck('formula_type_id')->all(), IndustryActivity::REACTIONS);
            foreach ($formulas as $f) {
                $r = $calc->recipe($f['formula_type_id'], IndustryActivity::REACTIONS);
                if ($r) {
                    $recipes[$f['formula_type_id']] = $r;
                }
            }
        }

        // The structure's own reprocessing yield is 50% before rigs and
        // skills; anyone refining better enters theirs.
        $yield = is_numeric($request->query('yield')) ? max(0.0, min(100.0, (float) $request->query('yield'))) : 50.0;
        $outputs = array_map(fn ($r) => (int) $r['product_type_id'], $recipes);
        $unrefined = array_keys(array_filter(TypeNames::names($outputs), fn ($name) => str_starts_with((string) $name, 'Unrefined ')));
        $refining = $reactions->reprocessing($unrefined);

        $quotes = [];
        $taxCharacter = $setup['seller_character_id'] ?? $characterId;
        $rates = MarketTax::rates($taxCharacter ? $skills->levels($taxCharacter) : [], $setup, $market['structure'] ?? false);
        if ($market !== null && $recipes !== []) {
            $types = [];
            foreach ($recipes as $r) {
                $types[] = (int) $r['product_type_id'];
                foreach ($r['materials'] as $m) {
                    $types[] = (int) $m['type_id'];
                }
            }
            foreach ($refining as $gives) {
                $types = array_merge($types, array_column($gives, 'type_id'));
            }
            $types = array_values(array_unique($types));
            $quotes = $prices->quotes($types, $market['key']);
            $prices->hold($types, $market['key']);
        }

        $keep = MarketTax::keep($rates);
        $buy = PriceService::buyer($quotes, $setup['material_price'], $rates);
        $sellSide = $setup['product_price'];
        $skillTime = IndustrySkill::timeMultiplier(IndustryActivity::REACTIONS, $levels);
        $cycles = [];
        $orders = [];
        foreach ($recipes as $id => $r) {
            // Alchemy sells what its output refines into, so the thinnest of those decides.
            $sold = array_column($refining[(int) $r['product_type_id']] ?? [], 'type_id') ?: [(int) $r['product_type_id']];
            $orders[$id] = min(array_map(fn (int $type) => (int) ($quotes[$type]['sell_orders'] ?? 0), $sold));
            $bonus = FacilityService::multipliers($facility, IndustryActivity::REACTIONS, $r['product_group_id'] ?? null, $r['product_category_id'] ?? null);
            $cycles[$id] = ReactionMatrix::cycle(
                $r,
                $bonus['material'],
                $bonus['time'] * $skillTime,
                $buy,
                PriceService::unit($quotes[(int) $r['product_type_id']] ?? null, $sellSide),
                $keep,
                $refining[(int) $r['product_type_id']] ?? null,
                $yield / 100,
                fn (int $type) => PriceService::unit($quotes[$type] ?? null, $sellSide)
            );
        }

        return view('industry-manager::reactions.index', [
            'sdeReady' => $sdeReady,
            'formula' => $formula,
            'recipe' => $recipe,
            'productName' => $productName,
            'formulas' => $formulas,
            'cycles' => $cycles,
            'orders' => $orders,
            'minimumOrders' => WorkbenchController::minimumOrders($request),
            'feesKnown' => MarketTax::known($rates),
            'market' => $market,
            'priced' => $market !== null && collect($cycles)->contains(fn ($c) => $c['profit'] !== null),
            'pricesAvailable' => $prices->available(),
            'setup' => $setup,
            'facility' => $facility,
            'yield' => $yield,
            'alchemy' => array_map(fn ($id) => true, array_flip(array_keys($refining))),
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
     * Diagnostics page — SeAT admins only, tabbed:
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
