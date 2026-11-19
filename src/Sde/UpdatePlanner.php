<?php

namespace IndustryManager\Sde;

/**
 * Decides whether a check should lead to an import, and of which build.
 *
 * CCP releases about three builds a week, most of them touching nothing the
 * plugin holds. Each build has a small change list naming the datasets and ids
 * it changed, so the planner walks those back to the last build it knows about
 * and downloads the 95 MB zip only when something it holds has changed. A full
 * re-import every 30 days anyway puts right anything a change list missed.
 */
class UpdatePlanner
{
    public const REFRESH_DAYS = 30;

    /** More builds than this since the last look, and walking them costs more than importing. */
    public const MAX_CHAIN = 40;

    /** Datasets where any change matters. */
    public const WATCHED = [
        'categories',
        'groups',
        'types',
        'blueprints',
        'planetSchematics',
        'industryTargetFilters',
        'industryModifierSources',
        'dogmaAttributes',
        'dogmaEffects',
    ];

    /** Holds every type in the game; only changes to structures and rigs matter. */
    public const DOGMA = 'typeDogma';

    /**
     * @param  ?int  $imported  build of the last import that succeeded
     * @param  ?int  $importedAt  when it finished, as a unix time
     * @param  ?int  $pinned  build an admin pinned the plugin to
     * @param  ?int  $checked  newest build already looked at and found to change nothing held
     * @param  ?int  $latest  CCP's latest build; not needed while pinned
     * @param  callable(int):?array  $changes  build => CcpSdeClient::parseChanges() result, or null
     * @param  int[]  $sourceTypes  structures and rigs held
     * @return array{import:bool, build:?int, reason:string, checked:?int}
     */
    public static function decide(?int $imported, ?int $importedAt, ?int $pinned, ?int $checked, ?int $latest, callable $changes, array $sourceTypes, int $now): array
    {
        if ($pinned !== null) {
            return $imported === $pinned
                ? self::result(false, $pinned, "Pinned to build $pinned, which is loaded")
                : self::result(true, $pinned, "Pinned to build $pinned");
        }

        if ($latest === null) {
            return self::result(false, null, 'CCP did not say which build is the latest');
        }

        if ($imported === null) {
            return self::result(true, $latest, 'Nothing has been imported yet');
        }

        if ($importedAt !== null && $now - $importedAt > self::REFRESH_DAYS * 86400 && $latest >= $imported) {
            return self::result(true, $latest, 'The last import is over ' . self::REFRESH_DAYS . ' days old');
        }

        $known = max($imported, $checked ?? 0);
        if ($latest <= $known) {
            return self::result(false, $imported, "Build $latest is the latest");
        }

        $sources = array_flip($sourceTypes);
        $touched = [];
        $build = $latest;
        $steps = 0;

        while ($build > $known) {
            if (++$steps > self::MAX_CHAIN) {
                return self::result(true, $latest, 'More than ' . self::MAX_CHAIN . " builds since build $known");
            }

            $list = $changes($build);
            if ($list === null || $list['previous'] === null) {
                return self::result(true, $latest, "CCP has no change list for build $build");
            }

            foreach ($list['datasets'] as $dataset => $lists) {
                if (in_array($dataset, self::WATCHED, true) && self::anyIds($lists)) {
                    $touched[$dataset] = true;
                } elseif ($dataset === self::DOGMA && self::anyIdIn($lists, $sources)) {
                    $touched[$dataset] = true;
                }
            }

            $build = $list['previous'];
        }

        if ($touched !== []) {
            return self::result(true, $latest, 'Changed since build ' . $known . ': ' . implode(', ', array_keys($touched)));
        }

        return self::result(false, $imported, "Builds since $known change nothing Industry Manager holds", $latest);
    }

    private static function anyIds(array $lists): bool
    {
        foreach ($lists as $ids) {
            if ($ids !== []) {
                return true;
            }
        }

        return false;
    }

    private static function anyIdIn(array $lists, array $set): bool
    {
        foreach ($lists as $ids) {
            foreach ($ids as $id) {
                if (isset($set[$id])) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return array{import:bool, build:?int, reason:string, checked:?int} */
    private static function result(bool $import, ?int $build, string $reason, ?int $checked = null): array
    {
        return ['import' => $import, 'build' => $build, 'reason' => $reason, 'checked' => $checked];
    }
}
