<?php

/*
 * Cronjob für Webhosting: jede Minute mit der Kommandozeilen-Version von PHP
 * aufrufen. Entspricht "php artisan schedule:run", startet aber keine weiteren
 * Prozesse und braucht keine Argumente.
 */

use Illuminate\Contracts\Console\Kernel;

if (isset($_SERVER['REQUEST_METHOD'])) {
    http_response_code(404);
    exit;
}

chdir(__DIR__);

// Vor und während der Installation gibt es noch nichts zu tun.
if (! is_file(__DIR__.'/.env') || is_file(__DIR__.'/storage/app/installer.json')) {
    exit;
}

require __DIR__.'/vendor/autoload.php';

$app = require __DIR__.'/bootstrap/app.php';

$kernel = $app->make(Kernel::class);

// Nach einem Update über den Dateimanager fehlen der Datenbank neue Spalten.
$migrations = md5(implode('|', array_map('basename', glob(__DIR__.'/database/migrations/*.php'))));
$migrationsFile = __DIR__.'/storage/app/migrations';

if (@file_get_contents($migrationsFile) !== $migrations && $kernel->call('migrate', ['--force' => true]) === 0) {
    file_put_contents($migrationsFile, $migrations);
}

$status = $kernel->call('schedule:run');

touch(__DIR__.'/storage/app/cron-heartbeat');

exit($status);
