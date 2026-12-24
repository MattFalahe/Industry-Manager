<?php

namespace IndustryManager\Tests\Structure;

use IndustryManager\Helpers\IndustryData;
use IndustryManager\Services\StatusService;
use PHPUnit\Framework\TestCase;

/**
 * Things a mistake in the source would break on a live install that nothing
 * else catches before then, read from the files themselves.
 */
class SourceTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../';
    private const SRC = self::ROOT . 'src/';
    private const PREFIX = 'industry_manager_';

    /** Pages written before the em-dash rule, to sweep when each is next worked on. */
    private const EM_DASHES_LEFT = [
        'blueprints/detail.blade.php',
        'blueprints/index.blade.php',
        'calculator/_tree_node.blade.php',
        'jobs/index.blade.php',
        'pi/overview.blade.php',
        'pi/projects/index.blade.php',
        'pi/projects/show.blade.php',
        'pi/schematics.blade.php',
        'common.php',
    ];

    /** @return string[] paths of the files under src/ with this ending */
    private static function files(string $ending, string $under = ''): array
    {
        $found = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SRC . $under, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with($file->getPathname(), $ending)) {
                $found[] = str_replace('\\', '/', $file->getPathname());
            }
        }
        sort($found);

        return $found;
    }

    private static function migrations(): string
    {
        return implode("\n", array_map('file_get_contents', self::files('.php', 'Database/migrations')));
    }

    /** @return array<string,string> constant => table, for every table IndustryData names */
    private static function tableConstants(): array
    {
        return array_filter((new \ReflectionClass(IndustryData::class))->getConstants(), fn ($v, $k) => str_starts_with($k, 'TABLE_'), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Blade reads a directive with \B@\w+, so counting @if and @endif proves
     * nothing: {{ $h }}h@endif is not a directive, and leaves its @if open.
     */
    public function test_every_blade_directive_is_closed_the_way_blade_reads_it(): void
    {
        $opens = [
            'if' => 'endif', 'unless' => 'endunless', 'isset' => 'endisset', 'foreach' => 'endforeach',
            'forelse' => 'endforelse', 'for' => 'endfor', 'while' => 'endwhile', 'push' => 'endpush',
            'can' => 'endcan', 'switch' => 'endswitch',
        ];
        $closes = array_flip($opens) + ['endsection' => 'section', 'stop' => 'section', 'endphp' => 'php'];

        foreach (self::files('.blade.php') as $path) {
            $source = preg_replace('/\{\{--.*?--\}\}/s', '', file_get_contents($path));
            $source = preg_replace('/\B@php\b(?!\s*\().*?\B@endphp\b/s', '', $source);
            // A section with its content in the call has nothing to close.
            $source = preg_replace("/\B@section\(\s*'[^']*'\s*,.*\)\s*$/m", '', $source);

            preg_match_all('/\B@(\w+)/', $source, $matches);
            $stack = [];
            foreach ($matches[1] as $directive) {
                if ($directive === 'section') {
                    $stack[] = 'section';
                } elseif (isset($opens[$directive])) {
                    $stack[] = $directive;
                } elseif (isset($closes[$directive])) {
                    $this->assertSame($closes[$directive], array_pop($stack), basename($path) . ": @$directive closes the wrong block");
                }
            }

            $this->assertSame([], $stack, basename($path) . ': left open');
        }
    }

    /** A stylesheet that is not there fails without a word: the page loads with half its look gone. */
    public function test_every_asset_a_view_links_ships_with_the_plugin(): void
    {
        $linked = [];
        foreach (self::files('.blade.php') as $path) {
            preg_match_all("/asset\('vendor\/industry-manager\/([^']+)'\)/", file_get_contents($path), $matches);
            foreach ($matches[1] as $asset) {
                $linked[$asset] = basename($path);
            }
        }

        $this->assertNotEmpty($linked, 'No links found, so this pattern no longer matches how views link assets');

        foreach ($linked as $asset => $view) {
            $this->assertFileExists(self::SRC . 'resources/assets/' . $asset, "$view links it");
        }
    }

    public function test_every_language_key_the_code_names_exists(): void
    {
        $lang = [];
        foreach (self::files('.php', 'resources/lang/en') as $path) {
            $lang[basename($path, '.php')] = require $path;
        }

        foreach (self::files('.php') as $path) {
            preg_match_all("/'industry-manager::([a-z_]+)\.([a-zA-Z0-9_.]+)'/", file_get_contents($path), $matches, PREG_SET_ORDER);
            foreach ($matches as [, $file, $key]) {
                if (! isset($lang[$file])) {
                    continue; // a view, not a language file
                }
                $value = $lang[$file];
                foreach (explode('.', $key) as $part) {
                    $value = is_array($value) ? ($value[$part] ?? null) : null;
                }
                $this->assertNotNull($value, basename($path) . " names $file.$key, which is not there");
            }
        }
    }

    public function test_migrations_are_named_classes_matching_their_file(): void
    {
        foreach (self::files('.php', 'Database/migrations') as $path) {
            $source = file_get_contents($path);
            $suffix = preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', basename($path, '.php'));
            $class = str_replace(' ', '', ucwords(str_replace('_', ' ', $suffix)));

            $this->assertStringNotContainsString('return new class', $source, basename($path));
            $this->assertMatchesRegularExpression('/\bclass ' . $class . ' extends Migration\b/', $source, basename($path));
            $this->assertStringContainsString('industry_manager', $suffix, basename($path) . ' has to name the plugin: migrations share one namespace');
        }
    }

    public function test_migrations_share_one_date_and_number_in_order_with_none_repeated(): void
    {
        $names = array_map('basename', self::files('.php', 'Database/migrations'));

        $this->assertSame(['2026_06_08'], array_values(array_unique(array_map(fn ($n) => substr($n, 0, 10), $names))));
        $this->assertSame(range(1, count($names)), array_map(fn ($n) => (int) substr($n, 11, 6), $names));
    }

    /** Laravel's own names for an index over several columns run past what MySQL allows. */
    public function test_every_index_over_several_columns_is_named(): void
    {
        foreach (self::files('.php', 'Database/migrations') as $path) {
            preg_match_all('/->(?:index|unique|primary)\(\[[^\]]*\]\s*(,)?/', file_get_contents($path), $matches);
            foreach ($matches[1] as $i => $comma) {
                $this->assertSame(',', $comma, basename($path) . ': ' . $matches[0][$i]);
            }
        }
    }

    public function test_index_names_fit_in_what_mysql_allows(): void
    {
        foreach (self::files('.php', 'Database/migrations') as $path) {
            $source = file_get_contents($path);

            preg_match_all("/'(im_[a-z_]+)'/", $source, $named);
            foreach ($named[1] as $name) {
                $this->assertLessThanOrEqual(64, strlen($name), $name);
            }

            // An unnamed index on one column is called <table>_<column>_index.
            preg_match_all("/'(" . self::PREFIX . "[a-z_]+)'(?:, function| => function)(.*?)\n\s+\}/s", $source, $tables, PREG_SET_ORDER);
            foreach ($tables as [, $table, $body]) {
                preg_match_all("/\\\$table->\w+\('([a-z_]+)'[^;]*->(index|unique)\(\)/", $body, $columns, PREG_SET_ORDER);
                foreach ($columns as [, $column, $kind]) {
                    $name = "{$table}_{$column}_$kind";
                    $this->assertLessThanOrEqual(64, strlen($name), $name);
                }
            }
        }
    }

    public function test_every_table_the_plugin_names_is_its_own_and_has_a_migration(): void
    {
        $migrations = self::migrations();

        foreach (self::tableConstants() as $constant => $table) {
            $this->assertStringStartsWith(self::PREFIX, $table, "IndustryData::$constant");
            $this->assertStringContainsString("'$table'", $migrations, "IndustryData::$constant has no migration");
        }

        foreach (self::files('.php', 'Models') as $path) {
            if (preg_match("/protected \\\$table = '([a-z_]+)'/", file_get_contents($path), $m)) {
                $this->assertStringStartsWith(self::PREFIX, $m[1], basename($path));
                $this->assertStringContainsString("'{$m[1]}'", $migrations, basename($path) . ' has no migration');
            }
        }
    }

    /** SeAT's tables are read, never written. Our data lives in our own tables. */
    public function test_nothing_writes_a_table_that_is_not_the_plugins(): void
    {
        $constants = self::tableConstants();

        foreach (self::files('.php') as $path) {
            preg_match_all("/DB::table\(([^)]*)\)((?:(?!DB::table|;).)*?)->(insert|insertOrIgnore|insertUsing|insertGetId|update|updateOrInsert|upsert|delete|truncate|increment|decrement)\(/s", file_get_contents($path), $matches, PREG_SET_ORDER);
            foreach ($matches as [, $argument]) {
                $argument = trim($argument);
                if (preg_match("/^'([a-zA-Z_]+)/", $argument, $m)) {
                    $table = $m[1];
                } elseif (preg_match('/^IndustryData::(TABLE_\w+)/', $argument, $m)) {
                    $table = $constants[$m[1]] ?? "unknown constant $m[1]";
                } else {
                    // Only the import's writer takes a table by name, and the
                    // importer hands it IndustryData's tables alone.
                    $this->assertStringEndsWith('Sde/DatabaseRowWriter.php', $path, basename($path) . " writes $argument");
                    continue;
                }
                $this->assertStringStartsWith(self::PREFIX, $table, basename($path) . " writes $table");
            }
        }

        $importer = file_get_contents(self::SRC . 'Sde/SdeImporter.php');
        preg_match_all('/->(?:add|addAll|clear)\(([^,)]+)/', $importer, $targets);
        foreach ($targets[1] as $target) {
            $this->assertMatchesRegularExpression('/^(IndustryData::TABLE_\w+|\$table)$/', trim($target), 'SdeImporter writes ' . $target);
        }
    }

    /** Not a column, not an index: SeAT's schema is SeAT's. */
    public function test_nothing_changes_a_table_that_is_not_the_plugins(): void
    {
        foreach (self::files('.php', 'Database/migrations') as $path) {
            $source = file_get_contents($path);

            preg_match_all("/Schema::(?:create|table|drop|dropIfExists|rename)\(\s*'([a-zA-Z_]+)'/", $source, $named);
            preg_match_all("/^\s*'([a-zA-Z_]+)' => function/m", $source, $defined);
            preg_match_all("/^\s*'([a-zA-Z_]+)' => '([a-zA-Z_]+)',/m", $source, $renamed);
            preg_match_all('/\b(?:ALTER TABLE|CREATE (?:UNIQUE )?INDEX \S+ ON|DROP TABLE(?: IF EXISTS)?)\s+`?([a-zA-Z_]+)/i', $source, $statements);

            foreach (array_merge($named[1], $defined[1], $renamed[2], $statements[1]) as $table) {
                $this->assertStringStartsWith(self::PREFIX, $table, basename($path));
            }
            // The plugin's own tables from before they carried its full name.
            foreach ($renamed[1] as $table) {
                $this->assertStringStartsWith('im_pi_', $table, basename($path));
            }
        }

        foreach (self::files('.php') as $path) {
            if (! str_contains($path, 'Database/migrations')) {
                $this->assertDoesNotMatchRegularExpression('/Schema::(create|table|drop|dropIfExists|rename)\(/', file_get_contents($path), basename($path) . ' changes a schema outside a migration');
            }
        }
    }

    public function test_every_command_is_registered(): void
    {
        $provider = file_get_contents(self::SRC . 'IndustryManagerServiceProvider.php');

        foreach (glob(self::SRC . 'Console/Commands/*Command.php') as $path) {
            $class = basename($path, '.php');
            $this->assertStringContainsString("use IndustryManager\\Console\\Commands\\$class;", $provider, $class);
            $this->assertStringContainsString("$class::class", $provider, $class);
        }
    }

    /** @return array<string,string[]> command => its options */
    private function commands(): array
    {
        $known = [];
        foreach (glob(self::SRC . 'Console/Commands/*Command.php') as $path) {
            $source = file_get_contents($path);
            $this->assertSame(1, preg_match("/signature = 'industry-manager:([a-z-]+)(.*?)';/s", $source, $signature), basename($path));
            preg_match_all('/\{--([a-z-]+)/', $signature[2], $options);
            $known[$signature[1]] = $options[1];
        }

        return $known;
    }

    /** SeAT admins only: a permission of the plugin's own could be handed to anyone. */
    public function test_diagnostics_are_for_seat_admins_and_nobody_else_is_shown_a_link(): void
    {
        $this->assertMatchesRegularExpression(
            "/'as' => 'industry-manager\.diagnostic',[^\]]*'middleware' => 'can:global\.superuser'/",
            file_get_contents(self::SRC . 'Http/routes.php')
        );

        $entries = (require self::SRC . 'Config/Menu/package.sidebar.php')['industry-manager']['entries'];
        $routes = array_column($entries, 'route');
        $at = array_search('industry-manager.diagnostic', $routes, true);
        $this->assertNotFalse($at);
        $this->assertSame('global.superuser', $entries[$at]['permission']);
        $this->assertSame('industry-manager.settings', $routes[$at + 1]);

        foreach (self::files('.blade.php', 'resources/views') as $file) {
            if (str_contains(str_replace('\\', '/', $file), '/views/diagnostic/')) {
                continue;
            }
            $open = preg_replace("/@can\('global\.superuser'\).*?@endcan/s", '', file_get_contents($file));
            $this->assertDoesNotMatchRegularExpression('/diagnostic/i', $open, $file);
        }
    }

    /** The Diagnostics page looks the schedule up by its exact command line. */
    public function test_the_schedule_runs_real_commands_and_diagnostics_look_for_the_same_line(): void
    {
        $known = $this->commands();
        preg_match_all("/'command' => '([^']+)'/", file_get_contents(self::SRC . 'Database/seeders/ScheduleSeeder.php'), $scheduled);

        $this->assertNotEmpty($scheduled[1]);
        foreach ($scheduled[1] as $line) {
            $this->assertSame(1, preg_match('/^industry-manager:([a-z-]+)((?: --[a-z-]+)*)$/', $line, $m), $line);
            $this->assertArrayHasKey($m[1], $known, $line);
            foreach (array_filter(explode(' --', $m[2])) as $option) {
                $this->assertContains($option, $known[$m[1]], $line);
            }
        }

        $this->assertContains(StatusService::SCHEDULED_COMMAND, $scheduled[1]);
    }

    public function test_the_docs_cover_every_command_and_option_and_name_none_that_is_gone(): void
    {
        $known = $this->commands();
        $help = file_get_contents(self::SRC . 'resources/views/help/index.blade.php');

        foreach ($known as $command => $options) {
            $this->assertStringContainsString("php artisan industry-manager:$command", $help, "Help leaves out $command");
            foreach ($options as $option) {
                $this->assertStringContainsString("--$option", $help, "Help leaves out $command --$option");
            }
        }

        foreach (array_merge(self::files('.blade.php'), self::files('.php', 'Services')) as $path) {
            preg_match_all('/industry-manager:([a-z-]+)/', file_get_contents($path), $named);
            foreach (array_unique($named[1]) as $command) {
                $this->assertArrayHasKey($command, $known, basename($path) . " names $command, which is not a command");
            }
        }
    }

    /** SeAT's queue gives a job 960 seconds before handing it to another worker. */
    public function test_every_job_stops_before_the_queue_gives_it_away_and_says_how_often_to_retry(): void
    {
        foreach (self::files('.php', 'Jobs') as $path) {
            $source = file_get_contents($path);

            $this->assertSame(1, preg_match('/public (?:int )?\$timeout = (\d+);/', $source, $timeout), basename($path) . ' has no $timeout');
            $this->assertLessThan(960, (int) $timeout[1], basename($path));
            $this->assertMatchesRegularExpression('/public (?:int )?\$tries = \d+;/', $source, basename($path));
            $this->assertMatchesRegularExpression('/public (?:int |array )?\$backoff = /', $source, basename($path));
        }
    }

    /** A download still going when the job's time runs out gets the worker killed, not the import failed. */
    public function test_the_zip_download_gives_up_before_the_import_job_does(): void
    {
        preg_match('/public (?:int )?\$timeout = (\d+);/', file_get_contents(self::SRC . 'Jobs/ImportSdeJob.php'), $job);
        $client = file_get_contents(self::SRC . 'Sde/CcpSdeClient.php');
        $this->assertSame(1, preg_match('/function download\(.*?->timeout\((\d+)\)/s', $client, $download));

        $this->assertLessThan((int) $job[1], (int) $download[1]);
    }

    /** An id too long for the controllers' int arguments must miss the route, not reach them. */
    public function test_every_route_id_is_bounded(): void
    {
        $routes = file_get_contents(self::SRC . 'Http/routes.php');

        preg_match_all('/\{(\w+)\}/', $routes, $params);
        $this->assertNotEmpty($params[1]);
        foreach (array_unique($params[1]) as $param) {
            $this->assertMatchesRegularExpression("/'$param'\s*(?:=>|,)\s*'\[0-9\]\{1,(?:1[0-8]|[1-9])\}'/", $routes, "{$param} is not bounded");
            $this->assertDoesNotMatchRegularExpression("/'$param'\s*(?:=>|,)\s*'\[0-9\]\+'/", $routes, "{$param} is unbounded somewhere");
        }
    }

    public function test_user_facing_text_has_no_em_dashes(): void
    {
        $paths = array_merge(self::files('.php', 'resources/lang/en'), self::files('.blade.php'));

        foreach ($paths as $path) {
            $relative = preg_replace('#^.*/resources/(?:views|lang/en)/#', '', $path);
            // Help is allowed them.
            if ($relative === 'help/index.blade.php' || in_array($relative, self::EM_DASHES_LEFT, true)) {
                continue;
            }
            $this->assertStringNotContainsString('—', file_get_contents($path), $relative);
        }
    }

    public function test_the_list_of_pages_still_to_sweep_only_shrinks(): void
    {
        foreach (self::EM_DASHES_LEFT as $relative) {
            $path = str_ends_with($relative, '.blade.php') ? self::SRC . "resources/views/$relative" : self::SRC . "resources/lang/en/$relative";
            $this->assertFileExists($path);
            $this->assertStringContainsString('—', file_get_contents($path), "$relative has been swept: take it off the list");
        }
    }
}
