<?php

namespace IndustryManager\Sde;

use Illuminate\Support\Facades\DB;
use IndustryManager\Helpers\IndustryData;

/**
 * What the importer remembers between runs, in the plugin's own table rather
 * than SeAT's settings.
 */
class SdeState
{
    /** Build an admin pinned the plugin to; empty follows CCP's latest. */
    public const PINNED = 'pinned_build';

    /** Newest build looked at and found to change nothing the plugin holds. */
    public const CHECKED = 'checked_build';

    /** CCP's latest build when last asked, and when that was. */
    public const LATEST = 'latest_build';
    public const CHECKED_AT = 'checked_at';

    public static function get(string $name): ?string
    {
        try {
            $value = DB::table(IndustryData::TABLE_STATE)->where('name', $name)->value('value');

            return $value === null || $value === '' ? null : (string) $value;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function int(string $name): ?int
    {
        $value = self::get($name);

        return $value !== null && ctype_digit($value) ? (int) $value : null;
    }

    public static function set(string $name, $value): void
    {
        DB::table(IndustryData::TABLE_STATE)->updateOrInsert(
            ['name' => $name],
            ['value' => $value === null ? null : (string) $value, 'updated_at' => now()]
        );
    }
}
