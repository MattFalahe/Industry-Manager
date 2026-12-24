<?php

namespace IndustryManager\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use IndustryManager\Helpers\MarketTax;

/**
 * Market prices through Manager Core. Without it every answer is empty and
 * the pages show no ISK; nothing else changes.
 *
 * A quote holds both sides of the book: 'sell' is the cheapest sell order,
 * 'buy' the highest buy order, the same pair Manager Core reduces a price to
 * for every other plugin.
 */
class PriceService
{
    public const PLUGIN_KEY = 'industry-manager';

    public const DEFAULT_MARKET = 'jita';

    /** Which side of the book a price is read from: sell orders, buy orders, or halfway. */
    public const SIDES = ['sell', 'buy', 'split'];

    /** How long before a type that still has no price is asked for again. */
    private const ASK_AGAIN_SECONDS = 21600;

    private ?array $marketMemo = null;

    /** @var array<string,array<int,array>> */
    private array $quoteMemo = [];

    public function available(): bool
    {
        return class_exists(\ManagerCore\ManagerCore::class)
            && class_exists(\ManagerCore\Services\PluginBridge::class);
    }

    /**
     * Manager Core's enabled markets, keyed by market key.
     *
     * @return array<string,array{key:string,name:string,structure:bool}>
     */
    public function markets(): array
    {
        if ($this->marketMemo !== null) {
            return $this->marketMemo;
        }

        $list = [];
        if ($this->available()) {
            try {
                $raw = $this->bridge()->call('ManagerCore', 'pricing.listMarkets', true);
                foreach ((array) $raw as $key => $market) {
                    $list[(string) $key] = [
                        'key' => (string) $key,
                        'name' => (string) ($market['name'] ?? $key),
                        'structure' => (string) ($market['market_type'] ?? 'hub') !== 'hub',
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('[Industry Manager] Could not list Manager Core markets: ' . $e->getMessage());
            }
        }

        return $this->marketMemo = $list;
    }

    /**
     * The market a user picked, while Manager Core still has it; otherwise
     * Jita, or the first market it has.
     */
    public function marketFor(?string $chosen): ?array
    {
        $markets = $this->markets();
        if ($markets === []) {
            return null;
        }

        return $markets[(string) $chosen] ?? $markets[self::DEFAULT_MARKET] ?? reset($markets);
    }

    /**
     * @param  int[]  $typeIds
     * @return array<int,array{sell:?float,buy:?float,sell_volume:?int,buy_volume:?int,updated_at:?string}>
     */
    public function quotes(array $typeIds, string $market): array
    {
        $typeIds = self::ids($typeIds);
        $todo = array_values(array_diff($typeIds, array_keys($this->quoteMemo[$market] ?? [])));

        if ($todo !== [] && $this->available()) {
            try {
                $raw = $this->bridge()->call('ManagerCore', 'pricing.getPrices', $todo, $market, 'both', self::PLUGIN_KEY);
                foreach ($todo as $typeId) {
                    $this->quoteMemo[$market][$typeId] = self::quote(is_array($raw) ? ($raw[$typeId] ?? null) : null);
                }
            } catch (\Throwable $e) {
                Log::warning('[Industry Manager] Could not read prices from Manager Core: ' . $e->getMessage());
            }
        }

        return array_intersect_key($this->quoteMemo[$market] ?? [], array_flip($typeIds));
    }

    /**
     * Keeps these types priced at the market: Manager Core refreshes what a
     * plugin holds on its own schedule. A first fetch is asked for only while
     * some still have no price, and the same set not again for six hours, so
     * an item nobody trades doesn't queue a fetch on every page view.
     *
     * @param  int[]  $typeIds
     */
    public function hold(array $typeIds, string $market): void
    {
        $typeIds = self::ids($typeIds);
        if ($typeIds === [] || ! $this->available()) {
            return;
        }

        $quotes = $this->quotes($typeIds, $market);
        $unpriced = array_values(array_filter($typeIds, fn ($t) => ($quotes[$t]['sell'] ?? null) === null && ($quotes[$t]['buy'] ?? null) === null));
        sort($unpriced);
        $ask = $unpriced !== [] && Cache::add('im:price-ask:' . $market . ':' . md5(implode(',', $unpriced)), 1, self::ASK_AGAIN_SECONDS);

        $this->subscribe($typeIds, $market, $ask);
        (new PriceHolds())->note($typeIds, $market);
    }

    /** @param  int[]  $typeIds */
    public function subscribe(array $typeIds, string $market, bool $fetchNow = false): void
    {
        try {
            $this->bridge()->call('ManagerCore', 'pricing.subscribeTypes', self::PLUGIN_KEY, $typeIds, $market, 1, $fetchNow);
        } catch (\Throwable $e) {
            Log::warning('[Industry Manager] Could not subscribe prices with Manager Core: ' . $e->getMessage());
        }
    }

    /**
     * Tells Manager Core to stop refreshing these types for this plugin, or
     * everything it holds when no market is named. Another plugin's hold on
     * the same type is its own.
     *
     * @param  int[]|null  $typeIds
     * @return int|null  how many it was holding, or null when it didn't work
     */
    public function letGo(?string $market = null, ?array $typeIds = null): ?int
    {
        try {
            $held = $this->bridge()->call('ManagerCore', 'pricing.unsubscribeTypes', self::PLUGIN_KEY, $market, $typeIds);

            return $held === null ? null : (int) $held;
        } catch (\Throwable $e) {
            Log::warning('[Industry Manager] Could not release prices with Manager Core: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * One entry of Manager Core's getPrices answer, reduced to a quote. A
     * zero is a book with no orders on that side, not a price.
     */
    public static function quote($row): array
    {
        $side = fn (string $name) => is_array($row) && is_array($row[$name] ?? null) ? $row[$name] : null;
        $positive = fn ($v) => is_numeric($v) && (float) $v > 0 ? (float) $v : null;
        $count = fn ($v) => is_numeric($v) ? (int) $v : null;
        $sell = $side('sell');
        $buy = $side('buy');
        $when = $sell['updated_at'] ?? $buy['updated_at'] ?? null;

        return [
            'sell' => $sell ? $positive($sell['min'] ?? null) : null,
            'buy' => $buy ? $positive($buy['max'] ?? null) : null,
            'sell_volume' => $sell ? $count($sell['volume'] ?? null) : null,
            'buy_volume' => $buy ? $count($buy['volume'] ?? null) : null,
            'sell_orders' => $sell ? $count($sell['order_count'] ?? null) : null,
            'updated_at' => $when instanceof \DateTimeInterface ? $when->format(\DateTimeInterface::ATOM) : ($when !== null ? (string) $when : null),
        ];
    }

    /**
     * One price from a quote: 'sell' reads the sell orders, 'buy' the buy
     * orders, 'split' halfway between, or the one side there is.
     */
    public static function unit(?array $quote, string $side): ?float
    {
        if ($quote === null) {
            return null;
        }

        $sell = $quote['sell'] ?? null;
        $buy = $quote['buy'] ?? null;

        if ($side === 'split') {
            return $sell !== null && $buy !== null ? ($sell + $buy) / 2 : ($sell ?? $buy);
        }

        return $side === 'buy' ? $buy : $sell;
    }

    /**
     * What one of a type costs to buy: its price on the side materials are
     * bought from, with the broker fee when that is a buy order.
     *
     * @param  array<int,array>  $quotes
     * @param  array  $rates  MarketTax::rates
     * @return callable(int):?float
     */
    public static function buyer(array $quotes, string $side, array $rates): callable
    {
        $fee = MarketTax::buying($rates);

        return function (int $type) use ($quotes, $side, $fee): ?float {
            $price = self::unit($quotes[$type] ?? null, $side);

            return $price === null ? null : $price * $fee;
        };
    }

    public static function side($value, string $default = 'sell'): string
    {
        return in_array($value, self::SIDES, true) ? $value : $default;
    }

    /** @return int[] */
    private static function ids(array $typeIds): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $typeIds), fn ($t) => $t > 0)));
    }

    private function bridge()
    {
        return app(\ManagerCore\Services\PluginBridge::class);
    }
}
