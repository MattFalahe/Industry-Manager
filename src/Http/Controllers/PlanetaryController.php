<?php

namespace IndustryManager\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use IndustryManager\Helpers\IndustryData;
use IndustryManager\Helpers\MarketTax;
use IndustryManager\Helpers\QueryParam;
use IndustryManager\Services\CharacterResolver;
use IndustryManager\Services\PiCosting;
use IndustryManager\Services\PiSchematicService;
use IndustryManager\Services\PlanetaryService;
use IndustryManager\Services\PriceService;
use IndustryManager\Services\SetupService;
use IndustryManager\Services\SkillService;

/**
 * PlanetaryController — Planetary Industry pages.
 *
 * Pure read-only consumer of SeAT's synced character_planet_* tables (live
 * colony/extractor/factory data) plus the registered PI schematic SDE
 * (factory recipes). No ESI. Inspired by hermesdj/seat-planetary-industry but
 * reimplemented from the public data sources to keep Industry Manager uniformly
 * GPL-2.0-or-later.
 */
class PlanetaryController extends Controller
{
    /**
     * PI Overview — colonies, extractors (with expiry), factories, storage,
     * plus an "attention needed" panel of soon-to-expire extractors.
     */
    public function overview(PlanetaryService $pi)
    {
        // The live colony tables are SeAT-core and always present; only the
        // schematic NAMES/recipes need the PI SDE. So the page renders either
        // way; piReady just controls the schematic-name enrichment + notice.
        $piReady = IndustryData::isPiInstalled();

        return view('industry-manager::pi.overview', [
            'piReady' => $piReady,
            'colonies' => $pi->colonies(),
            'extractors' => $pi->extractors(),
            'factories' => $pi->factories(),
            'storage' => $pi->storage(),
            'expiring' => $pi->expiringExtractors(24),
        ]);
    }

    /**
     * PI Schematics — searchable schematic catalogue + recursive P4->P0 input
     * tree for a chosen output.
     */
    public function schematics(Request $request, PiSchematicService $svc, SetupService $setups, PriceService $prices, SkillService $skills, CharacterResolver $resolver)
    {
        $piReady = IndustryData::isPiInstalled();

        $out = QueryParam::wholeNumber($request->query('out'));
        $qty = QueryParam::wholeNumber($request->query('qty'));
        $qty = $qty !== null && $qty > 0 ? min($qty, PiSchematicService::MAX_QUANTITY) : null;
        $tree = null;
        $recipe = null;

        if ($piReady && $out !== null) {
            $recipe = $svc->recipeForOutput($out);
            if ($recipe) {
                $tree = $svc->tree($out, $qty);
            }
        }

        // Customs offices charge what their owner sets; 10% is high sec's
        // own share before the owner adds theirs.
        $customs = is_numeric($request->query('customs')) ? max(0.0, min(100.0, (float) $request->query('customs'))) : 10.0;
        $market = null;
        $costs = [];
        if ($tree !== null) {
            $setup = $setups->get();
            $market = $prices->marketFor($setup['market']);
            if ($market !== null) {
                $types = [];
                $walk = function (array $node) use (&$walk, &$types) {
                    $types[$node['type_id']] = $node;
                    foreach ($node['children'] as $child) {
                        $walk($child);
                    }
                };
                $walk($tree['root']);

                $quotes = $prices->quotes(array_keys($types), $market['key']);
                $prices->hold(array_keys($types), $market['key']);
                $side = $setup['material_price'];
                $taxCharacter = $setup['seller_character_id'] ?? $setup['character_id'] ?? $resolver->mainCharacterId();
                $buy = PriceService::buyer($quotes, $side, MarketTax::rates($taxCharacter ? $skills->levels($taxCharacter) : [], $setup, $market['structure']));
                // Raw materials are extracted, not bought, so no fee goes on theirs.
                $price = fn (int $t) => (int) ($types[$t]['tier'] ?? 0) > 0 ? $buy($t) : PriceService::unit($quotes[$t] ?? null, $side);
                $costing = new PiCosting(fn (int $t) => $svc->recipeForOutput($t), $price, $customs);

                // Highest tier first: the product, then what goes into it.
                uasort($types, fn ($a, $b) => ($b['tier'] ?? -1) <=> ($a['tier'] ?? -1) ?: strcmp($a['name'], $b['name']));
                foreach ($types as $id => $node) {
                    $costs[$id] = ['name' => $node['name'], 'tier' => $node['tier']] + $costing->unit($id);
                }
            }
        }

        return view('industry-manager::pi.schematics', [
            'piReady' => $piReady,
            'out' => $out,
            'qty' => $qty,
            'recipe' => $recipe,
            'tree' => $tree,
            'schematics' => $piReady ? $svc->allSchematics() : collect(),
            'market' => $market,
            'costs' => $costs,
            'customs' => $customs,
            'pricesAvailable' => $prices->available(),
        ]);
    }
}
