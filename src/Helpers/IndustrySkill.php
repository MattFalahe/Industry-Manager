<?php

namespace IndustryManager\Helpers;

/**
 * IndustrySkill — type IDs of the skills that affect industry time, plus the
 * per-level multipliers used to compute job duration from a blueprint's base
 * time.
 *
 * IMPORTANT: skills affect TIME and ELIGIBILITY only. They do NOT affect
 * material quantities (ME). Material reduction comes from blueprint ME +
 * structure role bonus + rig bonus only. Keep that separation strict so the
 * calculator never double-counts.
 *
 * Type IDs are stable CCP constants (the skill's typeID in invTypes).
 */
class IndustrySkill
{
    /** Industry — 4% manufacturing time reduction per level. */
    public const INDUSTRY = 3380;
    public const INDUSTRY_TIME_PER_LEVEL = 0.04;

    /** Advanced Industry: 3% off manufacturing and science job time per level. Reactions don't get it. */
    public const ADVANCED_INDUSTRY = 3388;
    public const ADVANCED_INDUSTRY_TIME_PER_LEVEL = 0.03;

    /** Research: 5% off TE research time per level. */
    public const RESEARCH = 3403;

    /** Metallurgy: 5% off ME research time per level. */
    public const METALLURGY = 3409;

    /** Science: 5% off copying time per level. */
    public const SCIENCE = 3402;

    public const SCIENCE_TIME_PER_LEVEL = 0.05;

    /** Reactions: 4% off reaction time per level. */
    public const REACTIONS = 45746;
    public const REACTIONS_TIME_PER_LEVEL = 0.04;

    /** Mass Reactions / Advanced Mass Reactions: parallel reaction slots. */
    public const MASS_REACTIONS = 45748;
    public const ADVANCED_MASS_REACTIONS = 45749;

    /**
     * The science and ship construction skills. Each cuts the manufacturing
     * time of the blueprints that require it, by this share a level: CCP's
     * manufactureTimePerLevel attribute (1982), carried by these skills alone.
     */
    public const REQUIRED_SKILL_TIME_PER_LEVEL = [
        3395 => 0.01,  // Advanced Small Ship Construction
        3396 => 0.01,  // Advanced Industrial Ship Construction
        3397 => 0.01,  // Advanced Medium Ship Construction
        3398 => 0.01,  // Advanced Large Ship Construction
        3400 => 0.01,  // Outpost Construction
        11433 => 0.01, // High Energy Physics
        11441 => 0.01, // Plasma Physics
        11442 => 0.01, // Nanite Engineering
        11443 => 0.01, // Hydromagnetic Physics
        11444 => 0.01, // Amarr Starship Engineering
        11445 => 0.01, // Minmatar Starship Engineering
        11446 => 0.01, // Graviton Physics
        11447 => 0.01, // Laser Physics
        11448 => 0.01, // Electromagnetic Physics
        11449 => 0.01, // Rocket Science
        11450 => 0.01, // Gallente Starship Engineering
        11451 => 0.01, // Nuclear Physics
        11452 => 0.01, // Mechanical Engineering
        11453 => 0.01, // Electronic Engineering
        11454 => 0.01, // Caldari Starship Engineering
        11455 => 0.01, // Quantum Physics
        11529 => 0.01, // Molecular Engineering
        52307 => 0.01, // Triglavian Quantum Engineering
        77725 => 0.01, // Advanced Capital Ship Construction
        81050 => 0.01, // Upwell Starship Engineering
        81896 => 0.02, // Mutagenic Stabilization
    ];

    /** Laboratory Operation / Advanced Laboratory Operation — parallel job slots. */
    public const LABORATORY_OPERATION = 3406;
    public const ADVANCED_LABORATORY_OPERATION = 24624;

    /** Mass Production / Advanced Mass Production — parallel manufacturing slots. */
    public const MASS_PRODUCTION = 3387;
    public const ADVANCED_MASS_PRODUCTION = 24625;

    /**
     * Compute the manufacturing time multiplier from skill levels.
     * Returns a factor in (0, 1]; multiply base time by it.
     *
     * time = baseTime * (1 - 0.04*Industry) * (1 - 0.03*AdvancedIndustry)
     * (TE and structure/rig time bonuses are applied separately by the caller.)
     *
     * @param  int  $industryLevel  0-5
     * @param  int  $advancedIndustryLevel  0-5
     */
    public static function manufacturingTimeMultiplier(int $industryLevel, int $advancedIndustryLevel): float
    {
        $industryLevel = max(0, min(5, $industryLevel));
        $advancedIndustryLevel = max(0, min(5, $advancedIndustryLevel));

        return (1 - self::INDUSTRY_TIME_PER_LEVEL * $industryLevel)
            * (1 - self::ADVANCED_INDUSTRY_TIME_PER_LEVEL * $advancedIndustryLevel);
    }

    /**
     * What a character's skills do to one job's time, by activity.
     *
     * @param  array<int,int>  $levels  level by skill id
     * @param  array  $required  the skills the blueprint asks for, as a recipe lists them; some
     *         of them make its manufacturing faster too
     */
    public static function timeMultiplier(int $activityId, array $levels, array $required = []): float
    {
        $level = fn (int $skill): int => max(0, min(5, (int) ($levels[$skill] ?? 0)));
        $advanced = 1 - self::ADVANCED_INDUSTRY_TIME_PER_LEVEL * $level(self::ADVANCED_INDUSTRY);

        switch ($activityId) {
            case IndustryActivity::MANUFACTURING:
                $multiplier = self::manufacturingTimeMultiplier($level(self::INDUSTRY), $level(self::ADVANCED_INDUSTRY));
                foreach ($required as $skill) {
                    $id = (int) ($skill['skill_id'] ?? 0);
                    $multiplier *= 1 - (self::REQUIRED_SKILL_TIME_PER_LEVEL[$id] ?? 0.0) * $level($id);
                }

                return $multiplier;
            case IndustryActivity::REACTIONS:
                return 1 - self::REACTIONS_TIME_PER_LEVEL * $level(self::REACTIONS);
            case IndustryActivity::RESEARCH_TE:
                return (1 - self::SCIENCE_TIME_PER_LEVEL * $level(self::RESEARCH)) * $advanced;
            case IndustryActivity::RESEARCH_ME:
                return (1 - self::SCIENCE_TIME_PER_LEVEL * $level(self::METALLURGY)) * $advanced;
            case IndustryActivity::COPYING:
                return (1 - self::SCIENCE_TIME_PER_LEVEL * $level(self::SCIENCE)) * $advanced;
            default:
                return $advanced;
        }
    }

    /**
     * Jobs a character can run at once: one of each kind, plus one per
     * level of the two skills for that kind.
     *
     * @param  array<int,int>  $levels
     * @return array{manufacturing:int, science:int, reactions:int}
     */
    public static function slots(array $levels): array
    {
        $level = fn (int $skill): int => max(0, min(5, (int) ($levels[$skill] ?? 0)));

        return [
            'manufacturing' => 1 + $level(self::MASS_PRODUCTION) + $level(self::ADVANCED_MASS_PRODUCTION),
            'science' => 1 + $level(self::LABORATORY_OPERATION) + $level(self::ADVANCED_LABORATORY_OPERATION),
            'reactions' => 1 + $level(self::MASS_REACTIONS) + $level(self::ADVANCED_MASS_REACTIONS),
        ];
    }

    /** Which kind of slot a job takes, from a recipe's activity or a job's. */
    public static function slotKind(int $activityId): string
    {
        if ($activityId === IndustryActivity::MANUFACTURING) {
            return 'manufacturing';
        }
        if ($activityId === IndustryActivity::REACTIONS || $activityId === IndustryActivity::JOB_REACTIONS) {
            return 'reactions';
        }

        return 'science';
    }
}
