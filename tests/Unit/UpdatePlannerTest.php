<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Sde\UpdatePlanner;
use PHPUnit\Framework\TestCase;

class UpdatePlannerTest extends TestCase
{
    private const NOW = 1_795_000_000;
    private const DAY = 86400;

    /** Structures and rigs the plugin holds. */
    private const SOURCES = [35825, 43920];

    /** @var int[] builds whose change list was asked for */
    private array $asked = [];

    /**
     * A chain of change lists, newest first: build => [previous, datasets].
     *
     * @param  array<int,array{0:?int,1:array}>  $chain
     */
    private function changes(array $chain): callable
    {
        return function (int $build) use ($chain): ?array {
            $this->asked[] = $build;
            if (! array_key_exists($build, $chain)) {
                return null;
            }

            return ['build' => $build, 'previous' => $chain[$build][0], 'datasets' => $chain[$build][1]];
        };
    }

    private function decide(?int $imported, ?int $pinned, ?int $checked, ?int $latest, array $chain = [], ?int $importedAt = null): array
    {
        return UpdatePlanner::decide($imported, $importedAt ?? self::NOW - self::DAY, $pinned, $checked, $latest, $this->changes($chain), self::SOURCES, self::NOW);
    }

    public function test_a_new_install_imports_the_latest_build(): void
    {
        $decision = $this->decide(null, null, null, 3714173);

        $this->assertTrue($decision['import']);
        $this->assertSame(3714173, $decision['build']);
        $this->assertSame([], $this->asked);
    }

    public function test_a_pinned_build_is_imported_until_it_is_loaded(): void
    {
        $this->assertSame(['import' => true, 'build' => 3707965], array_intersect_key($this->decide(3714173, 3707965, null, null), ['import' => 0, 'build' => 0]));
        $this->assertFalse($this->decide(3707965, 3707965, null, 3714173)['import']);
        $this->assertSame([], $this->asked, 'A pinned install never walks the change lists');
    }

    public function test_nothing_happens_when_ccp_does_not_say_which_build_is_latest(): void
    {
        $this->assertFalse($this->decide(3707965, null, null, null)['import']);
    }

    public function test_the_loaded_build_being_the_latest_needs_nothing(): void
    {
        $decision = $this->decide(3714173, null, null, 3714173);

        $this->assertFalse($decision['import']);
        $this->assertSame([], $this->asked);
    }

    public function test_a_build_already_looked_at_is_not_walked_again(): void
    {
        $this->assertFalse($this->decide(3707965, null, 3714173, 3714173)['import']);
        $this->assertSame([], $this->asked);
    }

    public function test_a_change_to_a_dataset_it_holds_leads_to_an_import(): void
    {
        $decision = $this->decide(3707965, null, null, 3714173, [
            3714173 => [3707965, ['blueprints' => ['added' => [98846]], 'mapRegions' => ['changedLocalization' => [10000042]]]],
        ]);

        $this->assertTrue($decision['import']);
        $this->assertSame(3714173, $decision['build']);
        $this->assertStringContainsString('blueprints', $decision['reason']);
    }

    public function test_changes_to_datasets_it_does_not_hold_are_skipped_and_remembered(): void
    {
        $decision = $this->decide(3707965, null, null, 3714173, [
            3714173 => [3710000, ['mapRegions' => ['changedLocalization' => [10000042]]]],
            3710000 => [3707965, ['typeMaterials' => ['added' => [98845]], 'types' => ['changed' => []]]],
        ]);

        $this->assertFalse($decision['import']);
        $this->assertSame(3707965, $decision['build']);
        $this->assertSame(3714173, $decision['checked']);
        $this->assertSame([3714173, 3710000], $this->asked);
    }

    /** typeDogma holds every type in the game; only the structures and rigs matter. */
    public function test_type_dogma_counts_only_for_structures_and_rigs_it_holds(): void
    {
        $other = $this->decide(3707965, null, null, 3714173, [
            3714173 => [3707965, ['typeDogma' => ['added' => [98845, 98846], 'changed' => [97955]]]],
        ]);
        $rig = $this->decide(3707965, null, null, 3714173, [
            3714173 => [3707965, ['typeDogma' => ['changed' => [97955, 43920]]]],
        ]);

        $this->assertFalse($other['import']);
        $this->assertTrue($rig['import']);
        $this->assertStringContainsString('typeDogma', $rig['reason']);
    }

    public function test_the_walk_stops_at_the_newest_build_already_looked_at(): void
    {
        $this->decide(3700000, null, 3707965, 3714173, [
            3714173 => [3707965, []],
            3707965 => [3700000, ['blueprints' => ['added' => [1]]]],
        ]);

        $this->assertSame([3714173], $this->asked);
    }

    public function test_a_missing_change_list_leads_to_an_import(): void
    {
        $decision = $this->decide(3707965, null, null, 3714173, [
            3714173 => [3710000, []],
        ]);

        $this->assertTrue($decision['import']);
        $this->assertSame([3714173, 3710000], $this->asked);
    }

    public function test_a_change_list_that_does_not_name_its_previous_build_leads_to_an_import(): void
    {
        $this->assertTrue($this->decide(3707965, null, null, 3714173, [3714173 => [null, []]])['import']);
    }

    public function test_too_long_a_chain_is_imported_rather_than_walked(): void
    {
        $chain = [];
        for ($build = 2000; $build > 1000; $build--) {
            $chain[$build] = [$build - 1, []];
        }

        $decision = $this->decide(1000, null, null, 2000, $chain);

        $this->assertTrue($decision['import']);
        $this->assertCount(UpdatePlanner::MAX_CHAIN, $this->asked);
    }

    public function test_an_import_older_than_the_refresh_window_is_done_again(): void
    {
        $old = self::NOW - (UpdatePlanner::REFRESH_DAYS + 1) * self::DAY;

        $this->assertTrue($this->decide(3714173, null, null, 3714173, [], $old)['import']);
        $this->assertFalse($this->decide(3714173, null, null, 3714173, [], self::NOW - (UpdatePlanner::REFRESH_DAYS - 1) * self::DAY)['import']);
    }

    /** CCP rolling back to an older build is no reason to re-import the one loaded. */
    public function test_the_refresh_does_not_go_back_to_an_older_build(): void
    {
        $old = self::NOW - (UpdatePlanner::REFRESH_DAYS + 1) * self::DAY;

        $this->assertFalse($this->decide(3714173, null, null, 3707965, [], $old)['import']);
    }
}
