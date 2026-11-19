<?php

namespace IndustryManager\Sde;

/**
 * Where an import's rows go. The database in production; a plain list in the
 * tests, so the whole import can run without one.
 */
interface RowWriter
{
    public function begin(): void;

    public function clear(string $table): void;

    /** @param  array[]  $rows */
    public function insert(string $table, array $rows): void;

    public function commit(): void;

    public function rollBack(): void;
}
