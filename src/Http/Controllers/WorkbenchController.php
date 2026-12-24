<?php

namespace IndustryManager\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Helpers\IndustryData;
use IndustryManager\Helpers\IndustrySkill;
use IndustryManager\Helpers\MarketTax;
use IndustryManager\Helpers\QueryParam;
use IndustryManager\Helpers\ResearchLevels;
use IndustryManager\Services\BlueprintRepository;
use IndustryManager\Services\BuildTools;
use IndustryManager\Services\CharacterResolver;
use IndustryManager\Services\FacilityService;
use IndustryManager\Services\InventionCalculator;
use IndustryManager\Services\InventionCosting;
use IndustryManager\Services\OpportunityService;
use IndustryManager\Services\PriceService;
use IndustryManager\Services\ProductionCalculator;
use IndustryManager\Services\SetupService;
use IndustryManager\Services\SkillService;

/**
 * The production setup every calculation starts from, the research planner,
 * the ranked list of what to build, and the facilities admins add for
 * structures the corporation uses but doesn't own.
 */
class WorkbenchController extends Controller
{
    /** How few sell orders a product may have and still be ranked, unless the user asks otherwise. */
    public const MINIMUM_SELL_ORDERS = 5;

    public function setup(SetupService $setups, FacilityService $facilities, CharacterResolver $resolver, PriceService $prices)
    {
        $setup = $setups->get();

        return view('industry-manager::setup.index', [
            'setup' => $setup,
            'facility' => $facilities->resolve($setup),
            'options' => $facilities->options(),
            'characters' => $this->characterNames($resolver->characterIds()),
            'mainCharacterId' => $resolver->mainCharacterId(),
            'hangarCorporations' => $this->hangarCorporations($resolver->hangarCorporationIds()),
            'markets' => $prices->markets(),
            'market' => $prices->marketFor($setup['market']),
        ]);
    }

    public function saveSetup(Request $request, SetupService $setups)
    {
        $input = $request->only([
            'component_me', 'component_te', 'build_reactions', 'count_personal',
            'stock_in_system_only', 'max_job_days', 'character_id', 'corporation_divisions',
            'market', 'material_price', 'product_price', 'seller_character_id', 'broker_fee',
        ]);

        // The facility picker sends "kind:id", one list for all three kinds.
        [$kind, $id] = array_pad(explode(':', (string) $request->input('facility', '')), 2, null);
        $input['facility_kind'] = $kind;
        $input['facility_id'] = $id;

        $setups->save($input);

        return redirect()->route('industry-manager.setup')->with('success', 'Setup saved.');
    }

    public function research(Request $request, BlueprintRepository $blueprints, SetupService $setups, FacilityService $facilities, SkillService $skills, CharacterResolver $resolver, ProductionCalculator $calc, PriceService $prices)
    {
        $bp = QueryParam::wholeNumber($request->query('bp'));
        $owned = $bp !== null ? $blueprints->forUser()->where('type_id', $bp) : collect();
        // Only an original can be researched, whatever ME its copies are at.
        $best = BlueprintRepository::best($owned->where('is_bpo', true));

        $fromMe = max(0, min(10, (int) $request->query('from_me', $best['me'] ?? 0)));
        $toMe = max(0, min(10, (int) $request->query('to_me', 10)));
        $fromTe = max(0, min(20, (int) $request->query('from_te', $best['te'] ?? 0)));
        $toTe = max(0, min(20, (int) $request->query('to_te', 20)));

        $setup = $setups->get();
        $facility = $facilities->resolve($setup);
        $characterId = $setup['character_id'] ?? $resolver->mainCharacterId();
        $levels = $characterId ? $skills->levels($characterId) : [];

        $plan = null;
        if ($bp !== null && IndustryData::isInstalled()) {
            $type = DB::table(IndustryData::TABLE_TYPES)->where('type_id', $bp)->first(['name', 'group_id', 'category_id']);
            $times = DB::table(IndustryData::TABLE_ACTIVITIES)
                ->where('blueprint_type_id', $bp)
                ->whereIn('activity_id', [IndustryActivity::RESEARCH_ME, IndustryActivity::RESEARCH_TE])
                ->pluck('time', 'activity_id')
                ->all();

            if ($type && $times !== []) {
                $plan = ['name' => $type->name, 'lines' => []];
                // TE goes up 2% a level, so TE 14 is level 7.
                foreach ([[IndustryActivity::RESEARCH_ME, $fromMe, $toMe, 1], [IndustryActivity::RESEARCH_TE, intdiv($fromTe, 2), intdiv($toTe, 2), 2]] as [$activity, $from, $to, $step]) {
                    if (! isset($times[$activity])) {
                        continue;
                    }
                    $bonus = FacilityService::multipliers($facility, $activity, (int) $type->group_id, (int) $type->category_id);
                    $multiplier = $bonus['time'] * IndustrySkill::timeMultiplier($activity, $levels);
                    $plan['lines'][$activity] = [
                        'name' => $activity === IndustryActivity::RESEARCH_ME ? 'Material Efficiency' : 'Time Efficiency',
                        'step' => $step,
                        'base' => (int) $times[$activity],
                        'multiplier' => $multiplier,
                        'facility' => $bonus['time'],
                        'levels' => ResearchLevels::span((int) $times[$activity], $from, $to, $multiplier),
                    ];
                }

                $market = $prices->marketFor($setup['market']);
                if ($market !== null && isset($plan['lines'][IndustryActivity::RESEARCH_ME])) {
                    $taxCharacter = $setup['seller_character_id'] ?? $characterId;
                    $rates = MarketTax::rates($taxCharacter ? $skills->levels($taxCharacter) : [], $setup, $market['structure']);
                    $plan['savings'] = $this->researchSavings($calc, $prices, $market, $setup, $facility, $levels, $rates, $bp, $fromMe, $plan['lines'][IndustryActivity::RESEARCH_ME]['levels']);
                    $plan['market'] = $market;
                }
            }
        }

        return view('industry-manager::research.index', [
            'sdeReady' => IndustryData::isInstalled(),
            'bp' => $bp,
            'fromMe' => $fromMe,
            'toMe' => $toMe,
            'fromTe' => $fromTe,
            'toTe' => $toTe,
            'owned' => $owned->values(),
            'plan' => $plan,
            'facility' => $facility,
            'characterName' => $characterId ? ($this->characterNames([$characterId])[$characterId] ?? null) : null,
            'picker' => $blueprints->groupByType($blueprints->forUser()->where('is_bpo', true)),
        ]);
    }

    /**
     * What a run's materials cost at each researched ME level, against the
     * level the blueprint starts from. Research itself costs only its install
     * fee, so this is what it buys.
     *
     * @return array<int, ?float> ISK saved a run, by ME level
     */
    private function researchSavings(ProductionCalculator $calc, PriceService $prices, array $market, array $setup, array $facility, array $levels, array $rates, int $bp, int $fromMe, array $rows): array
    {
        $tools = new BuildTools($calc, $setup, $facility, $levels);
        $recipe = $tools->recipe($bp, IndustryActivity::MANUFACTURING);
        if (! $recipe) {
            return [];
        }

        $draft = $tools->plan(fn (int $t) => $tools->how($t), $bp, IndustryActivity::MANUFACTURING, 1, $fromMe, 0);
        $types = BuildTools::typesOf($draft);
        $quotes = $prices->quotes($types, $market['key']);
        $prices->hold($types, $market['key']);
        $costing = $tools->costing(PriceService::buyer($quotes, $setup['material_price'], $rates));

        $perRun = max(1, (int) ($recipe['product_quantity'] ?? 1));
        $start = $costing->perUnit($recipe, IndustryActivity::MANUFACTURING, $fromMe);
        $savings = [];
        foreach ($rows as $row) {
            $at = $costing->perUnit($recipe, IndustryActivity::MANUFACTURING, (int) $row['level']);
            $savings[(int) $row['level']] = $start !== null && $at !== null ? ($start - $at) * $perRun : null;
        }

        return $savings;
    }

    public function opportunities(
        Request $request,
        BlueprintRepository $blueprints,
        ProductionCalculator $calc,
        SetupService $setups,
        FacilityService $facilities,
        SkillService $skills,
        CharacterResolver $resolver,
        PriceService $prices,
        InventionCalculator $inventions
    ) {
        $minimumOrders = self::minimumOrders($request);
        $setup = $setups->get();
        $market = $prices->marketFor($setup['market']);
        $result = null;

        if ($market !== null && IndustryData::isInstalled()) {
            $characterId = $setup['character_id'] ?? $resolver->mainCharacterId();
            $levels = $characterId ? $skills->levels($characterId) : [];
            $tools = new BuildTools($calc, $setup, $facilities->resolve($setup), $levels);
            $opportunities = new OpportunityService($tools);

            $owned = $blueprints->groupByType($blueprints->forUser());
            $map = $inventions->byProduct();
            $types = array_values(array_unique(array_merge(
                $opportunities->typesFor($owned->pluck('type_id')->all()),
                InventionCosting::typesFor($map, OpportunityService::inventedCopies($owned))
            )));
            $quotes = $prices->quotes($types, $market['key']);
            $prices->hold($types, $market['key']);

            $sellSide = $setup['product_price'];
            $taxCharacter = $setup['seller_character_id'] ?? $characterId;
            $rates = MarketTax::rates($taxCharacter ? $skills->levels($taxCharacter) : [], $setup, $market['structure']);
            $keep = MarketTax::keep($rates);
            $buy = PriceService::buyer($quotes, $setup['material_price'], $rates);
            $seeded = $blueprints->seeded($owned->pluck('type_id')->all());
            // Selling straight away is selling to the buy orders, so those are what can run out.
            $volume = $sellSide === 'buy' ? 'buy_volume' : 'sell_volume';

            $result = $opportunities->rank($owned, [
                'costing' => $tools->costing($buy),
                'sell' => fn (int $type) => PriceService::unit($quotes[$type] ?? null, $sellSide),
                'orders' => fn (int $type) => $quotes[$type]['sell_orders'] ?? null,
                'listed' => fn (int $type) => $quotes[$type][$volume] ?? null,
                'keep' => $keep,
                'invention' => new InventionCosting($map, $levels, $buy),
                'seeded' => fn (int $blueprint) => isset($seeded[$blueprint]),
                'minimum_orders' => $minimumOrders,
            ]);
            $result['keep'] = $keep;
        }

        // The table is built in the browser from bare values: a page of
        // finished markup for every blueprint runs to megabytes.
        $round = fn (?float $v) => $v === null ? null : round($v, abs($v) < 1000 ? 2 : 0);
        $rows = array_map(fn ($r) => [
            $r['blueprint_type_id'],
            $r['blueprint'],
            $r['me'],
            $r['te'],
            $r['runs_left'],
            $r['origin'],
            $round($r['cost']),
            $round($r['invention']),
            $round($r['price']),
            $round($r['profit']),
            $r['roi'] === null ? null : round($r['roi'], 1),
            $r['units_a_day'] === null ? null : round($r['units_a_day'], 1),
            $r['limit'],
            $round($r['per_day']),
            (int) $r['orders'],
        ], $result['ranked'] ?? []);

        return view('industry-manager::opportunities.index', [
            'market' => $market,
            'result' => $result,
            'rows' => $rows,
            'sellingToBuyOrders' => $setup['product_price'] === 'buy',
            'minimumOrders' => $minimumOrders,
            'pricesAvailable' => $prices->available(),
            'sdeReady' => IndustryData::isInstalled(),
        ]);
    }

    /** The fewest sell orders a product may have and still be ranked, from ?orders=. */
    public static function minimumOrders(Request $request): int
    {
        $asked = $request->query('orders');

        return is_numeric($asked) ? max(0, min(1000, (int) $asked)) : self::MINIMUM_SELL_ORDERS;
    }

    public function addFacility(Request $request, FacilityService $facilities)
    {
        $error = $facilities->addFacility($request->only(['name', 'structure_type_id', 'system_name', 'rig_type_ids', 'facility_tax']), auth()->id());

        return $error === null
            ? redirect()->route('industry-manager.settings')->with('success', 'Facility added.')
            : redirect()->route('industry-manager.settings')->withInput()->with('error', $error);
    }

    public function deleteFacility(int $facility_id, FacilityService $facilities)
    {
        $facilities->deleteFacility($facility_id);

        return redirect()->route('industry-manager.settings')->with('success', 'Facility removed.');
    }

    /** @return array<int,string> */
    private function characterNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $names = DB::table('character_infos')->whereIn('character_id', $ids)->pluck('name', 'character_id')->all();
        asort($names);

        return $names;
    }

    /**
     * The corporations whose hangars the user may count, with the names
     * their directors gave the seven divisions.
     */
    private function hangarCorporations(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $names = DB::table('corporation_infos')->whereIn('corporation_id', $ids)->pluck('name', 'corporation_id')->all();
        $divisions = DB::table('corporation_divisions')
            ->whereIn('corporation_id', $ids)
            ->where('type', 'hangar')
            ->get(['corporation_id', 'division', 'name'])
            ->groupBy('corporation_id');

        $out = [];
        foreach ($ids as $id) {
            $named = ($divisions[$id] ?? collect())->pluck('name', 'division')->all();
            $out[$id] = [
                'name' => $names[$id] ?? ('Corporation #' . $id),
                'divisions' => array_map(fn ($d) => $named[$d] ?? ('Division ' . $d), array_combine(range(1, 7), range(1, 7))),
            ];
        }

        return $out;
    }
}
