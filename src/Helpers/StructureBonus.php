<?php

namespace IndustryManager\Helpers;

/**
 * What one row of the structure bonuses table is worth where the structure
 * stands. Structures carry a multiplier (0.99 saves 1%); rigs carry a percent
 * (-2.0) that their security attributes scale per band: an engineering rig
 * 1.0 / 1.9 / 2.1, a Thukker rig 0.1 / 1.9 / 0.1, a reaction rig 1.0 / 1.0 / 1.1.
 */
class StructureBonus
{
    /**
     * The multiplier the row applies to materials, time or cost: 0.99 for a
     * Raitaru's material bonus, 0.962 for a -2% rig in low-sec. Null when the
     * rig scales with security and the band is not known.
     *
     * @param  array|object  $row
     */
    public static function modifier($row, ?string $band): ?float
    {
        $row = (array) $row;

        if ($row['kind'] === 'multiplier') {
            return (float) $row['value'];
        }

        $scale = self::scale($row, $band);

        return $scale === null ? null : 1.0 + ((float) $row['value'] * $scale) / 100.0;
    }

    /** The same as a saving, in percent: 1.0 for the Raitaru, 3.8 for that rig. */
    public static function saving($row, ?string $band): ?float
    {
        $modifier = self::modifier($row, $band);

        return $modifier === null ? null : round((1.0 - $modifier) * 100.0, 2);
    }

    private static function scale(array $row, ?string $band): ?float
    {
        if ($row['high_sec'] === null && $row['low_sec'] === null && $row['null_sec'] === null) {
            return 1.0;
        }

        $value = [
            SecurityBand::HIGH => $row['high_sec'],
            SecurityBand::LOW => $row['low_sec'],
            SecurityBand::NULL => $row['null_sec'],
        ][$band] ?? null;

        return $value === null ? null : (float) $value;
    }
}
