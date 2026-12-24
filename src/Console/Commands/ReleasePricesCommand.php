<?php

namespace IndustryManager\Console\Commands;

use Illuminate\Console\Command;
use IndustryManager\Services\PriceHolds;
use IndustryManager\Services\PriceService;

class ReleasePricesCommand extends Command
{
    protected $signature = 'industry-manager:release-prices';

    protected $description = 'Tell Manager Core to stop refreshing prices no Industry Manager page has used for two weeks';

    public function handle(PriceHolds $holds, PriceService $prices): int
    {
        $done = $holds->release($prices);

        switch ($done['state']) {
            case 'unavailable':
                $this->line('Manager Core isn\'t installed, so there are no prices to release.');
                break;
            case 'learning':
                $this->line('Still learning which prices are in use. The first release comes after ' . PriceHolds::KEEP_DAYS . ' days.');
                break;
            case 'failed':
                $this->error('Manager Core couldn\'t release the prices. Its log says why, and the next run tries again.');

                return self::FAILURE;
            default:
                $this->info('Released ' . number_format($done['released']) . ' prices and kept ' . number_format($done['kept']) . '.');
        }

        return self::SUCCESS;
    }
}
