<?php

namespace IndustryManager\Helpers;

/**
 * QueryParam — reads a whole number out of a query string value.
 *
 * Query values arrive as anything: `?bp[]=1` makes an array, and casting
 * that to text is a 500. A long run of digits casts to a float, or to
 * PHP_INT_MAX, and breaks the int-typed code further down. EVE type ids and
 * every quantity the pages accept fit in ten digits, so anything else is
 * treated as not given.
 */
class QueryParam
{
    public const MAX_DIGITS = 10;

    public static function wholeNumber(mixed $value): ?int
    {
        if (! is_string($value) || $value === '' || strlen($value) > self::MAX_DIGITS || ! ctype_digit($value)) {
            return null;
        }

        return (int) $value;
    }
}
