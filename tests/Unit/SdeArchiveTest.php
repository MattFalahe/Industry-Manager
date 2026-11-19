<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Sde\SdeArchive;
use IndustryManager\Sde\SdeException;
use IndustryManager\Tests\Support\ExportFixture;
use PHPUnit\Framework\TestCase;

class SdeArchiveTest extends TestCase
{
    protected function tearDown(): void
    {
        ExportFixture::removeAll();
    }

    public function test_it_reads_the_build_and_the_records_without_extracting_anything(): void
    {
        $archive = new SdeArchive(ExportFixture::zip(ExportFixture::datasets()));

        $this->assertSame(['build' => 3714173, 'release_date' => '2026-11-18T11:22:46Z'], $archive->buildInfo());
        $this->assertSame([34, 35, 621, 687, 35825, 43920], array_column(iterator_to_array($archive->records('types'), false), '_key'));
        $archive->close();
    }

    public function test_datasets_are_found_inside_a_folder_too(): void
    {
        $archive = new SdeArchive(ExportFixture::zip(['_sde' => ExportFixture::datasets()['_sde']], 'sde/'));

        $this->assertTrue($archive->has('_sde'));
        $this->assertSame(3714173, $archive->buildInfo()['build']);
        $archive->close();
    }

    public function test_it_names_the_datasets_it_does_not_have(): void
    {
        $archive = new SdeArchive(ExportFixture::zip(['_sde' => ExportFixture::datasets()['_sde']]));

        $this->assertSame(['types', 'blueprints'], $archive->missing(['_sde', 'types', 'blueprints']));
        $archive->close();
    }

    public function test_reading_a_dataset_it_does_not_have_is_an_error(): void
    {
        $archive = new SdeArchive(ExportFixture::zip(['_sde' => ExportFixture::datasets()['_sde']]));

        $this->expectException(SdeException::class);
        $this->expectExceptionMessage('no types.jsonl');

        try {
            iterator_to_array($archive->records('types'));
        } finally {
            $archive->close();
        }
    }

    public function test_an_export_that_does_not_say_its_build_is_an_error(): void
    {
        $archive = new SdeArchive(ExportFixture::zip(['_sde' => [['_key' => 'sde']]]));

        $this->expectException(SdeException::class);

        try {
            $archive->buildInfo();
        } finally {
            $archive->close();
        }
    }

    /** A download cut short is not a zip. */
    public function test_a_file_that_is_not_a_zip_is_an_error(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'im-sde-');
        file_put_contents($path, '<Error><Code>AccessDenied</Code></Error>');

        $this->expectException(SdeException::class);

        try {
            new SdeArchive($path);
        } finally {
            unlink($path);
        }
    }
}
