<?php

namespace IndustryManager\Helpers;

/**
 * Decryptor — the eight invention decryptors and their modifiers, plus the
 * base outcome of an invented T2 BPC.
 *
 * Type ids and modifiers (stable CCP values):
 *   prob  = multiplier on invention success chance
 *   runs  = added to the invented BPC's licensed run count
 *   me    = added to the invented BPC's Material Efficiency
 *   te    = added to the invented BPC's Time Efficiency
 *
 * A vanilla invented BPC (no decryptor) is ME 2 / TE 4.
 */
class Decryptor
{
    public const BASE_ME = 2;
    public const BASE_TE = 4;

    /**
     * Keyed by a stable internal id (0 = none).
     */
    public const LIST = [
        0 => ['name' => 'No Decryptor', 'type_id' => null, 'prob' => 1.0, 'runs' => 0, 'me' => 0, 'te' => 0],
        1 => ['name' => 'Accelerant Decryptor', 'type_id' => 34201, 'prob' => 1.2, 'runs' => 1, 'me' => 2, 'te' => 10],
        2 => ['name' => 'Attainment Decryptor', 'type_id' => 34202, 'prob' => 1.8, 'runs' => 4, 'me' => -1, 'te' => 4],
        3 => ['name' => 'Augmentation Decryptor', 'type_id' => 34203, 'prob' => 0.6, 'runs' => 9, 'me' => -2, 'te' => 2],
        4 => ['name' => 'Optimized Attainment Decryptor', 'type_id' => 34207, 'prob' => 1.9, 'runs' => 2, 'me' => 1, 'te' => -2],
        5 => ['name' => 'Optimized Augmentation Decryptor', 'type_id' => 34208, 'prob' => 0.9, 'runs' => 7, 'me' => 2, 'te' => 0],
        6 => ['name' => 'Parity Decryptor', 'type_id' => 34204, 'prob' => 1.5, 'runs' => 3, 'me' => 1, 'te' => -2],
        7 => ['name' => 'Process Decryptor', 'type_id' => 34205, 'prob' => 1.1, 'runs' => 0, 'me' => 3, 'te' => 6],
        8 => ['name' => 'Symmetry Decryptor', 'type_id' => 34206, 'prob' => 1.0, 'runs' => 2, 'me' => 1, 'te' => 8],
    ];

    /**
     * Skill multiplier at all level 5 (Encryption Methods + two datacore skills):
     *   1 + 5/40 + (5+5)/30 = 1.4583…
     * Exposed for the "skills at V" convenience toggle.
     */
    public const SKILL_MULTIPLIER_AT_V = 1.4583;

    /**
     * The decryptors that leave a copy at this ME and TE. Two of them give
     * the same pair, and a copy none of them would give (from before a
     * change of CCP's, say) counts as invented without one.
     *
     * @return int[]  LIST keys
     */
    public static function leaving(int $me, int $te): array
    {
        $found = array_keys(array_filter(
            self::LIST,
            fn (array $d) => self::BASE_ME + $d['me'] === $me && self::BASE_TE + $d['te'] === $te
        ));

        return $found !== [] ? $found : [0];
    }

    /**
     * The skills' share of the success chance, from the skills the invention
     * requires: 1, plus Encryption Methods over 40, plus each datacore skill
     * over 30.
     *
     * @param  array  $required  ['skill_id' => ..., 'name' => ...] as the recipe lists them
     * @param  array<int,int>  $levels  trained level by skill id
     */
    public static function skillMultiplier(array $required, array $levels): float
    {
        $multiplier = 1.0;
        foreach ($required as $skill) {
            $level = max(0, min(5, (int) ($levels[(int) $skill['skill_id']] ?? 0)));
            $multiplier += $level / (str_contains((string) $skill['name'], 'Encryption') ? 40 : 30);
        }

        return $multiplier;
    }
}
