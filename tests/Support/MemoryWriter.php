<?php

namespace IndustryManager\Tests\Support;

use IndustryManager\Sde\RowWriter;

/** Keeps what an import writes, and the order it did it in. */
class MemoryWriter implements RowWriter
{
    /** @var string[] begin, clear <table>, insert <table> <rows>, commit, rollback */
    public array $log = [];

    /** @var array<string,array[]> */
    public array $rows = [];

    public function begin(): void
    {
        $this->log[] = 'begin';
    }

    public function clear(string $table): void
    {
        $this->log[] = "clear $table";
        $this->rows[$table] = [];
    }

    public function insert(string $table, array $rows): void
    {
        $this->log[] = "insert $table " . count($rows);
        foreach ($rows as $row) {
            $this->rows[$table][] = $row;
        }
    }

    public function commit(): void
    {
        $this->log[] = 'commit';
    }

    public function rollBack(): void
    {
        $this->log[] = 'rollback';
    }
}
