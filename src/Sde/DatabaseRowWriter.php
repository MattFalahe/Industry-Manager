<?php

namespace IndustryManager\Sde;

use Illuminate\Support\Facades\DB;

/**
 * Writes an import in one transaction. DELETE rather than TRUNCATE: TRUNCATE
 * commits on its own in MySQL, which would leave the tables empty if the
 * import then failed. Inside the transaction, pages keep reading the previous
 * build until the commit.
 */
class DatabaseRowWriter implements RowWriter
{
    public function begin(): void
    {
        DB::connection()->disableQueryLog();
        DB::beginTransaction();
    }

    public function clear(string $table): void
    {
        DB::table($table)->delete();
    }

    public function insert(string $table, array $rows): void
    {
        if ($rows !== []) {
            DB::table($table)->insert($rows);
        }
    }

    public function commit(): void
    {
        DB::commit();
    }

    public function rollBack(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }
}
