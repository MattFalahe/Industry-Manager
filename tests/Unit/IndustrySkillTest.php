<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Helpers\IndustrySkill;
use IndustryManager\Helpers\ResearchLevels;
use PHPUnit\Framework\TestCase;

class IndustrySkillTest extends TestCase
{
    private const ALL_FIVE = [
        IndustrySkill::INDUSTRY => 5, IndustrySkill::ADVANCED_INDUSTRY => 5, IndustrySkill::RESEARCH => 5,
        IndustrySkill::METALLURGY => 5, IndustrySkill::SCIENCE => 5, IndustrySkill::REACTIONS => 5,
        IndustrySkill::MASS_PRODUCTION => 5, IndustrySkill::ADVANCED_MASS_PRODUCTION => 5,
        IndustrySkill::LABORATORY_OPERATION => 5, IndustrySkill::ADVANCED_LABORATORY_OPERATION => 5,
        IndustrySkill::MASS_REACTIONS => 5, IndustrySkill::ADVANCED_MASS_REACTIONS => 5,
    ];

    public function test_each_activity_takes_its_own_skills(): void
    {
        $this->assertEqualsWithDelta(0.8 * 0.85, IndustrySkill::timeMultiplier(IndustryActivity::MANUFACTURING, self::ALL_FIVE), 1e-9);
        $this->assertEqualsWithDelta(0.8, IndustrySkill::timeMultiplier(IndustryActivity::REACTIONS, self::ALL_FIVE), 1e-9);
        $this->assertEqualsWithDelta(0.75 * 0.85, IndustrySkill::timeMultiplier(IndustryActivity::RESEARCH_ME, self::ALL_FIVE), 1e-9);
        $this->assertEqualsWithDelta(0.75 * 0.85, IndustrySkill::timeMultiplier(IndustryActivity::RESEARCH_TE, self::ALL_FIVE), 1e-9);
        $this->assertEqualsWithDelta(0.75 * 0.85, IndustrySkill::timeMultiplier(IndustryActivity::COPYING, self::ALL_FIVE), 1e-9);
        $this->assertEqualsWithDelta(0.85, IndustrySkill::timeMultiplier(IndustryActivity::INVENTION, self::ALL_FIVE), 1e-9);
    }

    public function test_metallurgy_speeds_up_me_research_only(): void
    {
        $levels = [IndustrySkill::METALLURGY => 4];

        $this->assertEqualsWithDelta(0.8, IndustrySkill::timeMultiplier(IndustryActivity::RESEARCH_ME, $levels), 1e-9);
        $this->assertSame(1.0, (float) IndustrySkill::timeMultiplier(IndustryActivity::RESEARCH_TE, $levels));
    }

    public function test_an_untrained_character_runs_one_job_of_each_kind_at_base_speed(): void
    {
        $this->assertSame(['manufacturing' => 1, 'science' => 1, 'reactions' => 1], IndustrySkill::slots([]));
        $this->assertSame(1.0, (float) IndustrySkill::timeMultiplier(IndustryActivity::MANUFACTURING, []));
        $this->assertSame(['manufacturing' => 11, 'science' => 11, 'reactions' => 11], IndustrySkill::slots(self::ALL_FIVE));
    }

    public function test_each_activity_takes_the_right_kind_of_slot(): void
    {
        $this->assertSame('manufacturing', IndustrySkill::slotKind(IndustryActivity::MANUFACTURING));
        $this->assertSame('reactions', IndustrySkill::slotKind(IndustryActivity::REACTIONS));
        $this->assertSame('reactions', IndustrySkill::slotKind(9));
        $this->assertSame('science', IndustrySkill::slotKind(IndustryActivity::INVENTION));
        $this->assertSame('science', IndustrySkill::slotKind(IndustryActivity::RESEARCH_ME));
    }

    public function test_research_levels_follow_the_rank_table(): void
    {
        $this->assertSame(1.0, ResearchLevels::multiplier(1));
        $this->assertEqualsWithDelta(256000 / 105, ResearchLevels::multiplier(10), 1e-9);

        $rows = ResearchLevels::span(105, 3, 5);
        $this->assertSame([4, 5], array_column($rows, 'level'));
        $this->assertSame([1414, 3360], array_column($rows, 'seconds'));
        $this->assertSame([1414, 4774], array_column($rows, 'cumulative'));
        $this->assertSame([], ResearchLevels::span(105, 10, 10));
    }
}
