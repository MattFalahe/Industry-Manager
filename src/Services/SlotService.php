<?php

namespace IndustryManager\Services;

use Illuminate\Support\Facades\DB;
use IndustryManager\Helpers\IndustrySkill;
use IndustryManager\Helpers\OpenJobs;

/**
 * Each of the user's characters: how many jobs of each kind their skills
 * allow, and how many are taken. A job holds its slot until it is
 * delivered, so finished jobs waiting in the industry window count too,
 * but not ones SeAT simply never saw closed (OpenJobs).
 */
class SlotService
{
    private CharacterResolver $resolver;

    private SkillService $skills;

    public function __construct(?CharacterResolver $resolver = null, ?SkillService $skills = null)
    {
        $this->resolver = $resolver ?? new CharacterResolver();
        $this->skills = $skills ?? new SkillService();
    }

    /**
     * @return array<int,array{character_id:int, name:string, slots:array, used:array, free:array}>
     */
    public function forUser(): array
    {
        $chars = $this->resolver->characterIds();
        if ($chars === []) {
            return [];
        }

        $names = DB::table('character_infos')->whereIn('character_id', $chars)->pluck('name', 'character_id')->all();

        // A corporation job a character installed takes that character's slot,
        // so both tables count, each job once.
        $jobs = [];
        foreach (OpenJobs::only(DB::table('character_industry_jobs')->whereIn('character_id', $chars))
            ->get(['job_id', 'installer_id', 'activity_id']) as $j) {
            $jobs[(int) $j->job_id] = $j;
        }
        $corps = $this->resolver->ownCorporationIds();
        if ($corps !== []) {
            foreach (OpenJobs::only(DB::table('corporation_industry_jobs')->whereIn('corporation_id', $corps)->whereIn('installer_id', $chars))
                ->get(['job_id', 'installer_id', 'activity_id']) as $j) {
                $jobs[(int) $j->job_id] = $j;
            }
        }

        $used = [];
        foreach ($jobs as $j) {
            $kind = IndustrySkill::slotKind((int) $j->activity_id);
            $used[(int) $j->installer_id][$kind] = ($used[(int) $j->installer_id][$kind] ?? 0) + 1;
        }

        $out = [];
        foreach ($chars as $id) {
            $slots = IndustrySkill::slots($this->skills->levels($id));
            $taken = [
                'manufacturing' => $used[$id]['manufacturing'] ?? 0,
                'science' => $used[$id]['science'] ?? 0,
                'reactions' => $used[$id]['reactions'] ?? 0,
            ];
            $out[$id] = [
                'character_id' => $id,
                'name' => $names[$id] ?? ('Character #' . $id),
                'slots' => $slots,
                'used' => $taken,
                'free' => array_map(fn ($kind) => max(0, $slots[$kind] - $taken[$kind]), array_combine(array_keys($slots), array_keys($slots))),
            ];
        }

        uasort($out, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return $out;
    }
}
