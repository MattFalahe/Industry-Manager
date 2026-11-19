<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Sde\JsonlReader;
use IndustryManager\Sde\SdeException;
use PHPUnit\Framework\TestCase;

class JsonlReaderTest extends TestCase
{
    /** @return resource */
    private static function stream(string $text)
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $text);
        rewind($stream);

        return $stream;
    }

    private static function read(string $text, ?array $onlyKeys = null): array
    {
        return iterator_to_array(JsonlReader::records(self::stream($text), 'types', $onlyKeys), false);
    }

    public function test_each_line_is_one_record(): void
    {
        $this->assertSame(
            [['_key' => 34, 'name' => ['en' => 'Tritanium']], ['_key' => 35]],
            self::read("{\"_key\":34,\"name\":{\"en\":\"Tritanium\"}}\n{\"_key\":35}\n")
        );
    }

    public function test_a_byte_order_mark_blank_lines_and_windows_line_ends_are_ignored(): void
    {
        $this->assertSame([['_key' => 34], ['_key' => 35]], self::read("\xEF\xBB\xBF{\"_key\":34}\r\n\r\n{\"_key\":35}"));
    }

    /** typeDogma holds every type; the few hundred wanted are picked out before decoding. */
    public function test_records_outside_the_wanted_keys_are_skipped(): void
    {
        $this->assertSame(
            [['_key' => 43920, 'x' => 1]],
            self::read("{\"_key\":34,\"x\":1}\n{\"_key\": 43920, \"x\": 1}\n{\"_key\":35825}\n", [43920 => true])
        );
    }

    public function test_a_broken_line_names_the_file_and_the_line(): void
    {
        $this->expectException(SdeException::class);
        $this->expectExceptionMessage('types line 2 is not valid JSON');

        self::read("{\"_key\":34}\n{\"_key\":35,\n");
    }
}
