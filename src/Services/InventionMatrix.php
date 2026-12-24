<?php

namespace IndustryManager\Services;

use IndustryManager\Helpers\Decryptor;

/**
 * Every decryptor side by side for one invention outcome: the chance, the
 * copy it gives, and with prices what a unit of the T2 item costs counting
 * the failed attempts, and what it earns.
 *
 * The T1 copy an attempt uses up isn't priced: most people copy their own.
 * A relic is, by the caller, along with the datacores.
 */
class InventionMatrix
{
    /**
     * @param  array{base_probability:float, base_runs:int}  $outcome
     * @param  array{skill:float, datacores:?float, decryptor_price:array<int,?float>, per_run:int,
     *               build:callable(int):?float, price:?float, keep:?float}  $opts
     *         skill: the skills' multiplier on the chance; datacores: one attempt's datacores
     *         and relic;
     *         per_run: units one run of the T2 blueprint makes; build: materials for one unit
     *         at an ME; price: what one unit sells for; keep: the share left after taxes
     */
    public static function rows(array $outcome, array $opts): array
    {
        $rows = [];
        foreach (Decryptor::LIST as $id => $d) {
            $chance = min(1.0, (float) $outcome['base_probability'] * $opts['skill'] * $d['prob']);
            $runs = max(1, (int) $outcome['base_runs'] + $d['runs']);
            $me = Decryptor::BASE_ME + $d['me'];
            $decryptor = $id === 0 ? 0.0 : ($opts['decryptor_price'][$id] ?? null);
            $attempt = $opts['datacores'] !== null && $decryptor !== null ? $opts['datacores'] + $decryptor : null;
            $units = $runs * max(1, (int) $opts['per_run']);

            $invent = $attempt !== null && $chance > 0 ? $attempt / $chance / $units : null;
            $build = ($opts['build'])($me);
            $total = $invent !== null && $build !== null ? $invent + $build : null;
            $net = $opts['price'] !== null && $opts['keep'] !== null ? $opts['price'] * $opts['keep'] : null;
            $profit = $total !== null && $net !== null ? $net - $total : null;

            $rows[$id] = [
                'id' => $id,
                'name' => $d['name'],
                'chance' => $chance,
                'runs' => $runs,
                'me' => $me,
                'te' => Decryptor::BASE_TE + $d['te'],
                'attempt' => $attempt,
                'invent_per_unit' => $invent,
                'build_per_unit' => $build,
                'total_per_unit' => $total,
                'profit_per_unit' => $profit,
                'profit_per_copy' => $profit !== null ? $profit * $units : null,
            ];
        }

        return $rows;
    }
}
