<?php

// The tests run without SeAT or a database, so only code that needs neither is
// loaded: the import, the rules it follows and the source files themselves.

require __DIR__ . '/vendor/autoload.php';

spl_autoload_register(function (string $class): void {
    $roots = [
        'IndustryManager\\Tests\\' => __DIR__ . '/',
        // composer.json maps the seeders to a lower-case folder.
        'IndustryManager\\Database\\Seeders\\' => dirname(__DIR__) . '/src/Database/seeders/',
        'IndustryManager\\' => dirname(__DIR__) . '/src/',
    ];

    foreach ($roots as $prefix => $root) {
        if (strncmp($class, $prefix, strlen($prefix)) === 0) {
            $file = $root . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});
