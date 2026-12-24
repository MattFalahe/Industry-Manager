<?php

namespace IndustryManager\Services;

use Illuminate\Support\Facades\DB;

/**
 * SkillService — a character's skill levels, from what SeAT last synced.
 *
 * Skills affect TIME and ELIGIBILITY only — never material quantities.
 */
class SkillService
{
    /** Per-request memo of skill levels keyed by character_id. */
    private array $levelMemo = [];

    /**
     * Level by skill_id for a character: the level that works right now. A
     * lapsed account keeps its Omega levels trained, but the game doesn't
     * apply them until it is Omega again.
     *
     * @return array<int,int>
     */
    public function levels(int $characterId): array
    {
        if (isset($this->levelMemo[$characterId])) {
            return $this->levelMemo[$characterId];
        }

        return $this->levelMemo[$characterId] = DB::table('character_skills')
            ->where('character_id', $characterId)
            ->pluck('active_skill_level', 'skill_id')
            ->map(fn ($v) => (int) $v)
            ->toArray();
    }
}
