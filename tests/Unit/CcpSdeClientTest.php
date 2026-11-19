<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Sde\CcpSdeClient;
use IndustryManager\Sde\SdeException;
use PHPUnit\Framework\TestCase;

/** What CCP's site sends, as it sent it for build 3714173. */
class CcpSdeClientTest extends TestCase
{
    /** latest.jsonl, with the space after each colon that a plain text search trips on. */
    public function test_the_latest_build_is_read_as_ccp_writes_it(): void
    {
        $this->assertSame(
            ['build' => 3714173, 'release_date' => '2026-11-18T11:22:46Z'],
            CcpSdeClient::parseLatest('{"_key": "sde", "buildNumber": 3714173, "releaseDate": "2026-11-18T11:22:46Z"}' . "\n")
        );
    }

    public function test_an_answer_that_names_no_build_is_an_error(): void
    {
        $this->expectException(SdeException::class);

        CcpSdeClient::parseLatest('<html>Service unavailable</html>');
    }

    public function test_a_change_list_gives_its_build_the_one_before_and_the_ids_per_dataset(): void
    {
        $body = implode("\n", [
            '{"_key":"_meta","buildNumber":3714173,"lastBuildNumber":3707965,"releaseDate":"2026-11-18T11:22:46Z"}',
            '{"_key":"blueprints","added":[98846]}',
            '{"_key":"typeDogma","added":[98845,98846],"changed":[97955]}',
            '{"_key":"types","added":[98845,98846],"changed":[97955],"changedLocalization":[29003,29011]}',
            '',
        ]);

        $changes = CcpSdeClient::parseChanges($body);

        $this->assertSame(3714173, $changes['build']);
        $this->assertSame(3707965, $changes['previous']);
        $this->assertSame(['added' => [98846]], $changes['datasets']['blueprints']);
        $this->assertSame(['added' => [98845, 98846], 'changed' => [97955]], $changes['datasets']['typeDogma']);
        $this->assertSame([29003, 29011], $changes['datasets']['types']['changedLocalization']);
    }

    public function test_a_change_list_with_no_meta_line_is_an_error(): void
    {
        $this->expectException(SdeException::class);

        CcpSdeClient::parseChanges('{"_key":"blueprints","added":[98846]}');
    }

    public function test_the_zip_address_follows_ccps_naming(): void
    {
        $this->assertSame(
            'https://developers.eveonline.com/static-data/tranquility/eve-online-static-data-3714173-jsonl.zip',
            CcpSdeClient::zipUrl(3714173)
        );
    }
}
