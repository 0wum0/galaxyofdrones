<?php

namespace App\Support;

use App\Game\AccountManager;
use App\Models\Season;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Saves the whole database in a compressed file and brings it back. Many
 * providers do not allow to start "mysqldump", so everything is done with PHP.
 */
class BackupManager
{
    const AUTO = 'auto';
    const MANUAL = 'manual';
    const BEFORE = 'before';

    const PATTERN = '/^backup-(\d{4}-\d\d-\d\d-\d{6})-(auto|manual|before)-[0-9a-f]{16}\.sql\.gz$/';

    const HEADER = '-- Galaxy of Drones backup 1';
    const FOOTER = '-- Complete';

    /**
     * The length of an insert in bytes.
     */
    const INSERT_BYTES = 400000;

    const MAX_ATTEMPTS = 2;

    /**
     * Make a backup now.
     *
     * @return string|null
     */
    public function create()
    {
        return $this->lock(function () {
            $name = $this->dump(static::MANUAL);

            $this->purge();

            return $name;
        });
    }

    /**
     * Do everything that is due. A big database takes too long for the browser,
     * so also a restoration is done here.
     */
    public function run()
    {
        $this->lock(function () {
            if ($job = $this->job()) {
                $this->restore($job);
            } elseif ($this->isDue()) {
                $this->dump(static::AUTO);
                $this->purge();
            }
        });
    }

    /**
     * Get the backups, the newest one is first.
     *
     * @return array
     */
    public function all()
    {
        $backups = [];

        foreach (scandir($this->directory()) as $name) {
            if (preg_match(static::PATTERN, $name, $match)) {
                $backups[] = [
                    'name' => $name,
                    'type' => $match[2],
                    'size' => (int) @filesize($this->path($name)),
                    'time' => Carbon::createFromFormat('Y-m-d-His', $match[1], 'UTC'),
                ];
            }
        }

        usort($backups, fn ($first, $second) => strcmp($second['name'], $first['name']));

        return $backups;
    }

    /**
     * Get the file of a backup.
     *
     * @return string|null
     */
    public function find($name)
    {
        return preg_match(static::PATTERN, $name) && is_file($this->path($name)) ? $this->path($name) : null;
    }

    public function delete($name)
    {
        if (($this->job()['name'] ?? null) !== $name && $file = $this->find($name)) {
            unlink($file);
        }
    }

    /**
     * Ask for a restoration, the next cronjob does it.
     */
    public function request($name)
    {
        abort_unless($file = $this->find($name), 404);

        if (! $this->isComplete($file)) {
            throw new RuntimeException('The backup is not complete.');
        }

        $this->save('restore.json', ['name' => $name, 'before' => null, 'attempts' => 0]);
    }

    /**
     * Get the waiting restoration.
     *
     * @return array|null
     */
    public function job()
    {
        return $this->read('restore.json');
    }

    /**
     * Get the result of the last restoration.
     *
     * @return array|null
     */
    public function result()
    {
        return $this->read('restored.json');
    }

    /**
     * Is it time for the daily backup?
     *
     * @return bool
     */
    protected function isDue()
    {
        if (! config('game.backup.is_enabled')) {
            return false;
        }

        $time = Carbon::now(config('game.admin_timezone'))->startOfDay()->addHours((int) config('game.backup.hour'));

        if ($time->isFuture()) {
            $time->subDay();
        }

        $last = collect($this->all())->firstWhere('type', static::AUTO);

        return ! $last || $last['time']->lt($time);
    }

    /**
     * Delete the old backups, but never the newest one.
     */
    protected function purge()
    {
        $time = Carbon::now()->subDays(max(1, (int) config('game.backup.keep_days')));

        foreach (array_slice($this->all(), 1) as $backup) {
            if ($backup['time']->lt($time)) {
                $this->delete($backup['name']);
            }
        }

        // The server stopped these ones.
        array_map('unlink', glob($this->path('*.part')) ?: []);
    }

    /**
     * Bring back a backup. It can be repeated if the server stopped it.
     */
    protected function restore(array $job)
    {
        @set_time_limit(0);

        app()->maintenanceMode()->activate(['status' => 503, 'retry' => 30, 'refresh' => 15]);

        if (! app()->runningUnitTests()) {
            // The last requests have to end.
            sleep(3);
        }

        if (! $job['before']) {
            $job['before'] = $this->dump(static::BEFORE);
        }

        ++$job['attempts'];
        $this->save('restore.json', $job);

        $isRestored = $job['attempts'] <= static::MAX_ATTEMPTS;

        try {
            $this->load($isRestored ? $job['name'] : $job['before']);
        } catch (Throwable $e) {
            if (! $isRestored) {
                throw $e;
            }

            Log::error('Backup could not be restored', ['exception' => $e]);

            $isRestored = false;
            $this->load($job['before']);
        }

        if ($this->isMysql()) {
            // The server can close a connection that has been waiting for so long.
            DB::reconnect();
        }

        // The backup can be older than the last update.
        Artisan::call('migrate', ['--force' => true]);

        if ($season = Season::running()) {
            Universe::inSeason($season, function () {
                Cache::flush();
                Artisan::call('migrate', ['--force' => true]);
            });
        }

        Cache::flush();

        if ($isRestored) {
            app(AccountManager::class)->repeat();
        }

        $this->save('restored.json', [
            'name' => $job['name'], 'is_restored' => $isRestored, 'time' => Carbon::now()->timestamp,
        ]);

        unlink($this->path('restore.json'));

        app()->maintenanceMode()->deactivate();
    }

    /**
     * Write all tables into a file.
     *
     * @return string
     */
    protected function dump($type)
    {
        @set_time_limit(0);

        $pdo = $this->connect(false);
        $isMysql = $this->isMysql();
        $tables = $this->tables($pdo);

        if ($isMysql) {
            // All tables are from the same moment while the game goes on.
            $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        }

        $name = 'backup-'.Carbon::now('UTC')->format('Y-m-d-His')."-{$type}-".bin2hex(random_bytes(8)).'.sql.gz';
        $part = $this->path("{$name}.part");
        $file = gzopen($part, 'wb6');

        if (! $file) {
            throw new RuntimeException('The backup can not be written.');
        }

        chmod($part, 0600);

        $write = function ($text) use ($file) {
            if (gzwrite($file, $text) !== strlen($text)) {
                throw new RuntimeException('The backup can not be written.');
            }
        };

        $write(static::HEADER."\n");

        if ($isMysql) {
            $write("SET NAMES utf8mb4;\nSET time_zone='+00:00';\nSET sql_mode='NO_AUTO_VALUE_ON_ZERO';\nSET foreign_key_checks=0;\n");
        }

        foreach ($tables as $table) {
            $write("DROP TABLE IF EXISTS `{$table}`;\n");

            foreach ($this->schema($pdo, $table) as $sql) {
                $write("{$sql};\n");
            }

            $this->dumpRows($pdo, $table, $write);
        }

        $write(static::FOOTER."\n");

        if ($isMysql) {
            $pdo->exec('COMMIT');
        }

        if (! gzclose($file) || ! $this->isComplete($part) || ! rename($part, $this->path($name))) {
            throw new RuntimeException('The backup is not complete.');
        }

        return $name;
    }

    protected function dumpRows(PDO $pdo, $table, callable $write)
    {
        $rows = $pdo->query("SELECT * FROM `{$table}`");
        $insert = '';

        while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
            $values = '('.implode(',', array_map(
                fn ($value) => $value === null ? 'NULL' : $this->quote($pdo, $value), $row
            )).')';

            if ($insert !== '' && strlen($insert) + strlen($values) > static::INSERT_BYTES) {
                $write("{$insert};\n");
                $insert = '';
            }

            $insert .= $insert === ''
                ? "INSERT INTO `{$table}` (`".implode('`,`', array_keys($row)).'`) VALUES '.$values
                : ",{$values}";
        }

        $rows->closeCursor();

        if ($insert !== '') {
            $write("{$insert};\n");
        }
    }

    /**
     * Quote a value. A line break in it must not look like the end of the
     * statement, only MySQL escapes it.
     *
     * @return string
     */
    protected function quote(PDO $pdo, $value)
    {
        $text = $pdo->quote((string) $value);

        return $this->isMysql() ? $text : str_replace("\n", "'||char(10)||'", $text);
    }

    /**
     * Run the statements of a backup.
     */
    protected function load($name)
    {
        $path = $this->find($name);

        if (! $path || ! $this->isComplete($path)) {
            throw new RuntimeException('The backup is not complete.');
        }

        $pdo = $this->connect(true);
        $isMysql = $this->isMysql();

        $pdo->exec($isMysql ? 'SET foreign_key_checks=0' : 'PRAGMA foreign_keys=OFF');

        // A season which started after the backup.
        foreach ($this->tables($pdo) as $table) {
            if (str_starts_with($table, Universe::PREFIX)) {
                $pdo->exec("DROP TABLE `{$table}`");
            }
        }

        $file = gzopen($path, 'rb');
        $sql = '';

        while (($line = gzgets($file)) !== false) {
            if ($sql === '' && str_starts_with($line, '-- ')) {
                continue;
            }

            $sql .= $line;

            if (str_ends_with($line, ";\n")) {
                $pdo->exec($sql);
                $sql = '';
            }
        }

        gzclose($file);

        $pdo->exec($isMysql ? 'SET foreign_key_checks=1' : 'PRAGMA foreign_keys=ON');
    }

    /**
     * Has the file its last line?
     *
     * @return bool
     */
    protected function isComplete($path)
    {
        $file = @gzopen($path, 'rb');

        if (! $file) {
            return false;
        }

        $start = (string) gzread($file, 100);
        $end = $start;

        while (! gzeof($file)) {
            $data = gzread($file, 262144);

            if ($data === false || $data === '') {
                break;
            }

            $end = substr($end.$data, -100);
        }

        gzclose($file);

        return str_starts_with($start, static::HEADER."\n") && str_ends_with($end, "\n".static::FOOTER."\n");
    }

    /**
     * @return string[]
     */
    protected function tables(PDO $pdo)
    {
        return $pdo->query($this->isMysql()
            ? "SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"
            : "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Get the statements that create the table.
     *
     * @return string[]
     */
    protected function schema(PDO $pdo, $table)
    {
        if ($this->isMysql()) {
            return [$pdo->query("SHOW CREATE TABLE `{$table}`")->fetchAll(PDO::FETCH_NUM)[0][1]];
        }

        return $pdo->query('SELECT sql FROM sqlite_master WHERE sql IS NOT NULL AND tbl_name = '.$pdo->quote($table).' ORDER BY type DESC')
            ->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * The rows are read one by one, so the memory is enough for every size.
     *
     * @return PDO
     */
    protected function connect($isBuffered)
    {
        if (! $this->isMysql()) {
            return DB::connection()->getPdo();
        }

        $config = DB::connection()->getConfig();
        $option = PHP_VERSION_ID >= 80500 ? \Pdo\Mysql::ATTR_USE_BUFFERED_QUERY : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;

        $config['prefix'] = '';
        $config['options'] = [$option => $isBuffered, PDO::ATTR_STRINGIFY_FETCHES => true] + ($config['options'] ?? []);

        $pdo = DB::connectUsing('backup', $config, true)->getPdo();
        $pdo->exec("SET time_zone='+00:00'");

        return $pdo;
    }

    protected function isMysql()
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }

    /**
     * Only one process can work with the backups.
     */
    protected function lock(callable $callback)
    {
        $lock = fopen($this->path('lock'), 'c');

        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            return null;
        }

        try {
            return $callback();
        } finally {
            flock($lock, LOCK_UN);
        }
    }

    protected function save($name, array $data)
    {
        file_put_contents($this->path("{$name}.new"), json_encode($data));
        rename($this->path("{$name}.new"), $this->path($name));
    }

    protected function read($name)
    {
        return json_decode((string) @file_get_contents($this->path($name)), true) ?: null;
    }

    protected function path($name)
    {
        return $this->directory()."/{$name}";
    }

    /**
     * @return string
     */
    protected function directory()
    {
        $directory = config('game.backup.directory');

        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }

        return $directory;
    }
}
