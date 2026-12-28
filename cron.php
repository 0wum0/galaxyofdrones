<?php

/*
 * Cronjob für Webhosting: jede Minute mit der Kommandozeilen-Version von PHP
 * aufrufen. Entspricht "php artisan schedule:run", startet aber keine weiteren
 * Prozesse und braucht keine Argumente.
 */

use App\Models\Season;
use App\Support\Universe;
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

$migrations = md5(implode('|', array_map('basename', glob(__DIR__.'/database/migrations/*.php'))));

$run = function (Kernel $kernel, $migrationsFile) use ($migrations) {
    // Nach einem Update über den Dateimanager fehlen der Datenbank neue Spalten.
    if (@file_get_contents($migrationsFile) !== $migrations && $kernel->call('migrate', ['--force' => true]) === 0) {
        file_put_contents($migrationsFile, $migrations);
    }

    return $kernel->call('schedule:run');
};

$kernel = (require __DIR__.'/bootstrap/app.php')->make(Kernel::class);
$status = $run($kernel, __DIR__.'/storage/app/migrations');

touch(__DIR__.'/storage/app/cron-heartbeat');

// Die laufende Saison hat eine eigene Galaxie. Eine neue Anwendung sorgt
// dafür, dass nichts aus dem Hauptspiel übrig bleibt.
if ($season = Season::running()) {
    $kernel = (require __DIR__.'/bootstrap/app.php')->make(Kernel::class);
    $kernel->bootstrap();

    Universe::enter($season->fresh());

    $status = max($status, $run($kernel, __DIR__.'/storage/app/migrations-season'));
}

exit($status);
