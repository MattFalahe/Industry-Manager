<?php

namespace IndustryManager\Services;

use Illuminate\Support\Facades\DB;
use IndustryManager\Helpers\IndustryData;

/**
 * Each user's production setup: where they build, whose skills count, what
 * ME and TE their components have, and which hangars hold their stock.
 * Until a user saves one, the defaults stand.
 */
class SetupService
{
    public const KINDS = ['station', 'structure', 'facility'];

    public const DEFAULTS = [
        'facility_kind' => 'station',
        'facility_id' => null,
        'solar_system_id' => null,
        'character_id' => null,
        'component_me' => 10,
        'component_te' => 20,
        'build_reactions' => true,
        'count_personal' => true,
        'corporation_divisions' => [],
        'stock_in_system_only' => false,
        'max_job_days' => 30,
    ];

    /** The longest job the game takes is 30 days; a planner may want shorter. */
    public const MAX_JOB_DAYS = 30;

    private CharacterResolver $resolver;

    private ?array $memo = null;

    public function __construct(?CharacterResolver $resolver = null)
    {
        $this->resolver = $resolver ?? new CharacterResolver();
    }

    public function get(): array
    {
        if ($this->memo !== null) {
            return $this->memo;
        }

        $userId = $this->userId();
        $row = $userId !== null ? DB::table(IndustryData::TABLE_SETUPS)->where('user_id', $userId)->first() : null;

        $setup = self::DEFAULTS;
        if ($row) {
            $setup = self::normalise((array) $row);
        }

        // A character the user no longer owns, or a corporation whose hangars
        // they may no longer count, drops out here rather than on save, so
        // losing a permission takes effect at once.
        if ($setup['character_id'] !== null && ! in_array($setup['character_id'], $this->resolver->characterIds(), true)) {
            $setup['character_id'] = null;
        }
        $allowed = $this->resolver->hangarCorporationIds();
        $setup['corporation_divisions'] = array_intersect_key($setup['corporation_divisions'], array_flip($allowed));

        return $this->memo = $setup + ['saved' => (bool) $row];
    }

    public function save(array $input): array
    {
        $userId = $this->userId();
        if ($userId === null) {
            return $this->get();
        }

        $setup = self::normalise($input);
        $allowed = $this->resolver->hangarCorporationIds();
        $setup['corporation_divisions'] = array_intersect_key($setup['corporation_divisions'], array_flip($allowed));
        if ($setup['character_id'] !== null && ! in_array($setup['character_id'], $this->resolver->characterIds(), true)) {
            $setup['character_id'] = null;
        }

        $row = $setup;
        $row['corporation_divisions'] = json_encode((object) $setup['corporation_divisions']);
        $row['updated_at'] = now();

        $exists = DB::table(IndustryData::TABLE_SETUPS)->where('user_id', $userId)->exists();
        if ($exists) {
            DB::table(IndustryData::TABLE_SETUPS)->where('user_id', $userId)->update($row);
        } else {
            DB::table(IndustryData::TABLE_SETUPS)->insert($row + ['user_id' => $userId, 'created_at' => now()]);
        }

        $this->memo = null;

        return $this->get();
    }

    /**
     * The setup with every value in range, from a stored row or a form.
     */
    public static function normalise(array $in): array
    {
        $kind = in_array($in['facility_kind'] ?? null, self::KINDS, true) ? $in['facility_kind'] : 'station';
        $whole = fn ($v) => is_numeric($v) && (int) $v > 0 ? (int) $v : null;

        $divisions = $in['corporation_divisions'] ?? [];
        if (is_string($divisions)) {
            $divisions = json_decode($divisions, true) ?: [];
        }
        $clean = [];
        foreach ((array) $divisions as $corp => $list) {
            $list = array_values(array_unique(array_filter(array_map('intval', (array) $list), fn ($d) => $d >= 1 && $d <= 7)));
            sort($list);
            if ((int) $corp > 0 && $list !== []) {
                $clean[(int) $corp] = $list;
            }
        }

        return [
            'facility_kind' => $kind,
            'facility_id' => $whole($in['facility_id'] ?? null),
            'solar_system_id' => $whole($in['solar_system_id'] ?? null),
            'character_id' => $whole($in['character_id'] ?? null),
            'component_me' => max(0, min(10, (int) ($in['component_me'] ?? self::DEFAULTS['component_me']))),
            'component_te' => max(0, min(20, (int) ($in['component_te'] ?? self::DEFAULTS['component_te']))),
            'build_reactions' => self::flag($in['build_reactions'] ?? false),
            'count_personal' => self::flag($in['count_personal'] ?? false),
            'corporation_divisions' => $clean,
            'stock_in_system_only' => self::flag($in['stock_in_system_only'] ?? false),
            'max_job_days' => max(1, min(self::MAX_JOB_DAYS, (int) ($in['max_job_days'] ?? self::DEFAULTS['max_job_days']))),
        ];
    }

    private static function flag($value): bool
    {
        return in_array($value, [true, 1, '1', 'on', 'true'], true);
    }

    private function userId(): ?int
    {
        $id = auth()->id();

        return $id !== null ? (int) $id : null;
    }
}
