<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\QueryParam;
use PHPUnit\Framework\TestCase;

class QueryParamTest extends TestCase
{
    public function test_a_plain_number_is_read(): void
    {
        $this->assertSame(689, QueryParam::wholeNumber('689'));
        $this->assertSame(0, QueryParam::wholeNumber('0'));
        $this->assertSame(9999999999, QueryParam::wholeNumber('9999999999'));
    }

    /** `?bp[]=1` arrives as an array, and casting it to text was a 500. */
    public function test_a_list_is_not_a_number(): void
    {
        $this->assertNull(QueryParam::wholeNumber(['1']));
        $this->assertNull(QueryParam::wholeNumber([]));
    }

    /** A long run of digits would cast to PHP_INT_MAX or a float further down. */
    public function test_more_than_ten_digits_is_not_a_number(): void
    {
        $this->assertNull(QueryParam::wholeNumber('10000000000'));
        $this->assertNull(QueryParam::wholeNumber('9223372036854775807'));
        $this->assertNull(QueryParam::wholeNumber('99999999999999999999'));
    }

    public function test_anything_else_is_not_given(): void
    {
        foreach ([null, '', ' 1', '1 ', '-1', '+1', '1.0', '1e3', '0x1A', 'abc'] as $value) {
            $this->assertNull(QueryParam::wholeNumber($value), var_export($value, true));
        }
    }
}
