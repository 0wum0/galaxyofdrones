<?php

/*
 * Web-Installer: richtet das Spiel ohne Kommandozeile im Browser ein.
 *
 * Er arbeitet nur, solange es keine ".env" gibt. Sobald die Einrichtung
 * begonnen hat, kann nur noch der Browser weitermachen, der sie gestartet hat.
 * Danach ist er dauerhaft gesperrt.
 */

use App\Contracts\Starmap\Generator;
use App\Contracts\Starmap\Renderer;
use App\Models\Resource;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

final class InstallerException extends RuntimeException
{
}

final class Installer
{
    const COOKIE = 'galaxy_installer';

    const MIN_PHP = '8.3.0';

    const EXTENSIONS = [
        'ctype', 'curl', 'dom', 'fileinfo', 'gd', 'json', 'mbstring', 'openssl', 'pdo_mysql', 'tokenizer', 'xml',
    ];

    const WRITABLE = [
        'storage', 'storage/app', 'storage/logs', 'storage/framework', 'storage/framework/cache',
        'storage/framework/sessions', 'storage/framework/views', 'bootstrap/cache', 'public',
    ];

    const DENSITIES = ['0.1', '0.3', '1'];

    const SPEEDS = ['1', '2', '5', '10'];

    const TASKS = [
        'migrate' => 'Datenbank-Tabellen anlegen',
        'seed' => 'Gebäude, Einheiten und Rohstoffe laden',
        'keys' => 'Sicherheitsschlüssel erzeugen',
        'starmap' => 'Galaxie erzeugen',
        'admin' => 'Administrator anlegen',
        'finish' => 'Installation abschließen',
    ];

    const STARMAP_STEP = 2500;

    private $base;

    private $envFile;

    private $stateFile;

    private $installedFile;

    public function __construct($base)
    {
        $this->base = $base;
        $this->envFile = "{$base}/.env";
        $this->stateFile = "{$base}/storage/app/installer.json";
        $this->installedFile = "{$base}/storage/app/installed.json";
    }

    public function isRunning()
    {
        return is_file($this->stateFile);
    }

    public function isInstalled()
    {
        return is_file($this->envFile) && ! $this->isRunning();
    }

    public function ownsState()
    {
        return $this->matches($this->readJson($this->stateFile));
    }

    /**
     * Die Prüfung des Servers.
     */
    public function checks()
    {
        $checks = [];

        $checks[] = [
            'PHP-Version '.PHP_VERSION,
            version_compare(PHP_VERSION, self::MIN_PHP, '>='),
            'Benötigt wird mindestens PHP '.self::MIN_PHP.', empfohlen ist 8.4. Einstellbar in hPanel unter „PHP-Konfiguration“.',
        ];

        $missing = array_filter(self::EXTENSIONS, function ($extension) {
            return ! extension_loaded($extension);
        });

        $checks[] = [
            'PHP-Erweiterungen',
            ! $missing,
            'Es fehlen: '.implode(', ', $missing).'. Einstellbar in hPanel unter „PHP-Konfiguration → PHP-Erweiterungen“.',
        ];

        $checks[] = [
            'Programmbibliotheken (Ordner „vendor“)',
            is_file("{$this->base}/vendor/autoload.php"),
            'Der Ordner fehlt. Lade das fertige ZIP-Paket hoch oder führe „composer install --no-dev“ aus.',
        ];

        $checks[] = [
            'Spieloberfläche',
            is_file("{$this->base}/public/mix-manifest.json") && is_file("{$this->base}/public/js/app.js"),
            'Die Dateien in „public/js“ und „public/css“ fehlen. Bitte vollständig hochladen.',
        ];

        $locked = array_filter(self::WRITABLE, function ($dir) {
            $path = "{$this->base}/{$dir}";

            return ! (is_dir($path) || @mkdir($path, 0755, true)) || ! is_writable($path);
        });

        if (! is_writable($this->base)) {
            $locked[] = '(Hauptordner)';
        }

        $checks[] = [
            'Schreibrechte',
            ! $locked,
            'Nicht beschreibbar: '.implode(', ', $locked).'. Bitte die Rechte dieser Ordner auf 755 setzen.',
        ];

        $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['REQUEST_URI'] ?? '/install.php')), '/');

        $checks[] = [
            'Adresse',
            $dir === '',
            'Das Spiel muss direkt unter einer Domain oder Subdomain liegen, nicht in einem Unterordner.',
        ];

        return $checks;
    }

    /**
     * Prüft die Eingaben, schreibt die ".env" und beginnt die Installation.
     */
    public function configure(array $input)
    {
        if ($this->isInstalled() || $this->isRunning()) {
            throw new InstallerException('Die Installation wurde bereits begonnen.');
        }

        foreach ($this->checks() as [$name, $passed, $hint]) {
            if (! $passed) {
                throw new InstallerException("{$name}: {$hint}");
            }
        }

        $data = $this->validate($input);

        $this->checkDatabase($data);

        require_once "{$this->base}/vendor/autoload.php";

        if ($data['mailer'] === 'smtp') {
            $this->checkMail($data);
        }

        $token = bin2hex(random_bytes(32));

        // Zuerst der Status: Ohne ihn würde die ".env" als fertige Installation gelten.
        $this->writeJson($this->stateFile, [
            'token' => hash('sha256', $token),
            'task' => 'migrate',
            'title' => $data['title'],
            'admin' => [
                'username' => $data['username'],
                'email' => $data['email'],
                'password' => password_hash($data['password'], PASSWORD_BCRYPT, ['cost' => 10]),
            ],
        ]);

        try {
            $this->write($this->envFile, $this->env($data));
        } catch (InstallerException $e) {
            @unlink($this->stateFile);

            throw $e;
        }

        setcookie(self::COOKIE, $token, [
            'expires' => time() + 7 * 86400,
            'path' => '/install.php',
            'secure' => $this->isSecure(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);

        return ['tasks' => self::TASKS];
    }

    /**
     * Führt den nächsten Schritt aus. Große Schritte sind aufgeteilt, damit
     * das Zeitlimit des Webhostings nicht erreicht wird.
     */
    public function step()
    {
        $lock = fopen("{$this->base}/storage/app/installer.lock", 'c');

        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            return ['busy' => true];
        }

        $state = $this->readJson($this->stateFile);

        if (! $this->matches($state)) {
            throw new InstallerException('Diese Installation wurde in einem anderen Browser begonnen. Um neu zu beginnen, lösche im Dateimanager die Dateien „.env“ und „storage/app/installer.json“ und leere die Datenbank.');
        }

        @set_time_limit(300);

        require_once "{$this->base}/vendor/autoload.php";

        // Sonst fehlen die Befehle der eingebundenen Pakete.
        $_ENV['APP_RUNNING_IN_CONSOLE'] = $_SERVER['APP_RUNNING_IN_CONSOLE'] = 'true';

        $app = require "{$this->base}/bootstrap/app.php";
        $kernel = $app->make(Kernel::class);
        $kernel->bootstrap();

        $task = $state['task'];
        $progress = null;
        $isDone = true;

        switch ($task) {
            case 'migrate':
                $this->artisan($kernel, 'migrate', ['--force' => true]);
                break;
            case 'seed':
                $this->seed($app, $state['title']);
                break;
            case 'keys':
                if (! is_file("{$this->base}/storage/oauth-private.key")) {
                    $this->artisan($kernel, 'passport:keys');
                    @chmod("{$this->base}/storage/oauth-private.key", 0600);
                    @chmod("{$this->base}/storage/oauth-public.key", 0600);
                }
                break;
            case 'starmap':
                $generator = $app->make(Generator::class);
                $isDone = $generator->advance(self::STARMAP_STEP);
                $progress = min(1, $generator->count() / $generator->total());
                break;
            case 'admin':
                $this->createAdmin($state['admin']);
                break;
            case 'finish':
                $app->make(Renderer::class)->clear();
                $this->artisan($kernel, 'cache:clear');
                break;
        }

        if ($isDone) {
            $tasks = array_keys(self::TASKS);
            $next = $tasks[array_search($task, $tasks, true) + 1] ?? null;

            if (! $next) {
                $this->writeJson($this->installedFile, [
                    'token' => $state['token'],
                    'installed_at' => date('c'),
                ]);

                unlink($this->stateFile);

                return ['task' => $task, 'done' => true, 'completed' => true, 'cron' => $this->cronCommand()];
            }

            $state['task'] = $next;

            if ($task === 'admin') {
                unset($state['admin']);
            }

            $this->writeJson($this->stateFile, $state);
        }

        return ['task' => $task, 'done' => $isDone, 'progress' => $progress];
    }

    /**
     * Prüft, ob der Cronjob in den letzten Minuten gelaufen ist.
     */
    public function cron()
    {
        if (! $this->matches($this->readJson($this->installedFile))) {
            throw new InstallerException('Kein Zugriff.');
        }

        $time = @filemtime("{$this->base}/storage/app/cron-heartbeat");

        return ['running' => $time && $time > time() - 180];
    }

    /**
     * Die Adresse der Seite.
     */
    public function url()
    {
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

        if (! preg_match('/^[a-z0-9.\-]+(:\d+)?$/i', $host)) {
            $host = 'localhost';
        }

        return ($this->isSecure() ? 'https://' : 'http://').$host;
    }

    private function isSecure()
    {
        return (! empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
            || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    }

    private function validate(array $input)
    {
        $data = [];

        $labels = [
            'db_host' => 'Datenbank-Server', 'db_port' => 'Datenbank-Port', 'db_name' => 'Datenbankname',
            'db_user' => 'Datenbank-Benutzer', 'db_password' => 'Datenbank-Passwort', 'title' => 'Name des Spiels',
            'url' => 'Adresse', 'density' => 'Größe der Galaxie', 'speed' => 'Geschwindigkeit',
            'username' => 'Benutzername', 'email' => 'E-Mail-Adresse', 'password' => 'Passwort',
            'password_confirmation' => 'Passwort wiederholen', 'mail_host' => 'Mail-Server', 'mail_port' => 'Mail-Port',
            'mail_user' => 'Mail-Benutzer', 'mail_password' => 'Mail-Passwort', 'mail_from' => 'Absender-Adresse',
        ];

        $data['mailer'] = $input['mailer'] ?? 'array';

        if (! in_array($data['mailer'], ['array', 'phpmail', 'smtp'], true)) {
            throw new InstallerException('Bitte wähle, wie E-Mails verschickt werden.');
        }

        $isSmtp = $data['mailer'] === 'smtp';

        foreach ($labels as $key => $label) {
            $value = $input[$key] ?? '';

            if (! is_string($value) || preg_match('/[\x00-\x1F\x7F]/', $value) || ! preg_match('//u', $value)) {
                throw new InstallerException("„{$label}“ enthält ungültige Zeichen.");
            }

            $data[$key] = strpos($key, 'password') === false ? trim($value) : $value;

            $isOptional = $key === 'db_password'
                || ($key === 'mail_from' && $data['mailer'] !== 'phpmail')
                || (strpos($key, 'mail_') === 0 && $key !== 'mail_from' && ! $isSmtp);

            if ($data[$key] === '' && ! $isOptional) {
                throw new InstallerException("Bitte fülle „{$label}“ aus.");
            }
        }

        if (! preg_match('/^[A-Za-z0-9._:\-]+$/', $data['db_host'])) {
            throw new InstallerException('Der Datenbank-Server ist ungültig. Bei Hostinger ist es „localhost“.');
        }

        if (! ctype_digit($data['db_port']) || ($isSmtp && ! ctype_digit($data['mail_port']))) {
            throw new InstallerException('Die Ports müssen Zahlen sein.');
        }

        if ($data['mailer'] === 'phpmail' && ! filter_var($data['mail_from'], FILTER_VALIDATE_EMAIL)) {
            throw new InstallerException('Die Absender-Adresse ist ungültig.');
        }

        if (strpos($data['db_name'], ';') !== false) {
            throw new InstallerException('Der Datenbankname ist ungültig.');
        }

        if (! filter_var($data['url'], FILTER_VALIDATE_URL) || ! preg_match('#^https?://[^/?\#]+/?$#i', $data['url'])) {
            throw new InstallerException('Die Adresse muss so aussehen: https://deine-domain.de');
        }

        $data['url'] = rtrim($data['url'], '/');

        if (! in_array($data['density'], self::DENSITIES, true) || ! in_array($data['speed'], self::SPEEDS, true)) {
            throw new InstallerException('Die Spieleinstellungen sind ungültig.');
        }

        if (! preg_match('/^[a-zA-Z0-9.\-_]{3,20}$/', $data['username'])) {
            throw new InstallerException('Der Benutzername braucht 3 bis 20 Zeichen: Buchstaben, Zahlen, Punkt, Binde- oder Unterstrich.');
        }

        // Das Komma trennt in der ".env" mehrere Administratoren.
        if (! filter_var($data['email'], FILTER_VALIDATE_EMAIL) || strpos($data['email'], ',') !== false || strlen($data['email']) > 255) {
            throw new InstallerException('Die E-Mail-Adresse ist ungültig.');
        }

        if (strlen($data['password']) < 8 || strlen($data['password']) > 72) {
            throw new InstallerException('Das Passwort braucht 8 bis 72 Zeichen.');
        }

        if ($data['password'] !== $data['password_confirmation']) {
            throw new InstallerException('Die beiden Passwörter sind nicht gleich.');
        }

        return $data;
    }

    private function checkDatabase(array $data)
    {
        try {
            $pdo = new PDO(
                "mysql:host={$data['db_host']};port={$data['db_port']};dbname={$data['db_name']};charset=utf8mb4",
                $data['db_user'],
                $data['db_password'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10]
            );

            $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException $e) {
            throw new InstallerException('Keine Verbindung zur Datenbank. Prüfe Name, Benutzer und Passwort (bei Hostinger beginnen Name und Benutzer mit „u123456789_“). Meldung: '.$e->getMessage());
        }

        if ($tables) {
            throw new InstallerException('Die Datenbank ist nicht leer. Bitte lege für das Spiel eine neue, leere Datenbank an.');
        }
    }

    private function checkMail(array $data)
    {
        try {
            $isImplicitTls = $data['mail_port'] === '465';

            $transport = (new EsmtpTransport($data['mail_host'], (int) $data['mail_port'], $isImplicitTls))
                ->setUsername($data['mail_user'])
                ->setPassword($data['mail_password'])
                ->setRequireTls(! $isImplicitTls);

            $transport->getStream()->setTimeout(15);

            $transport->start();
            $transport->stop();
        } catch (Throwable $e) {
            throw new InstallerException('Die Anmeldung am Mail-Server ist fehlgeschlagen. Meldung: '.$e->getMessage());
        }
    }

    private function env(array $data)
    {
        $groups = [
            [
                'APP_NAME' => $data['title'],
                'APP_ENV' => 'production',
                'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
                'APP_DEBUG' => 'false',
                'APP_URL' => $data['url'],
                'APP_LOCALE' => 'de',
                'APP_TIMEZONE' => 'UTC',
                'APP_SPEED' => $data['speed'],
                'APP_SYNC_INTERVAL' => '5',
            ],
            [
                'LOG_CHANNEL' => 'daily',
                'LOG_LEVEL' => 'warning',
            ],
            [
                'DB_CONNECTION' => 'mysql',
                'DB_HOST' => $data['db_host'],
                'DB_PORT' => $data['db_port'],
                'DB_DATABASE' => $data['db_name'],
                'DB_USERNAME' => $data['db_user'],
                'DB_PASSWORD' => $data['db_password'],
            ],
            [
                'BROADCAST_DRIVER' => 'null',
                'CACHE_DRIVER' => 'file',
                'QUEUE_CONNECTION' => 'tick',
                'SESSION_DRIVER' => 'file',
                'SESSION_LIFETIME' => '10080',
                'SESSION_COOKIE' => 'galaxy_session',
                'SESSION_SECURE_COOKIE' => strpos($data['url'], 'https://') === 0 ? 'true' : 'false',
            ],
            $data['mailer'] === 'smtp' ? [
                'MAIL_MAILER' => 'smtp',
                'MAIL_HOST' => $data['mail_host'],
                'MAIL_PORT' => $data['mail_port'],
                'MAIL_USERNAME' => $data['mail_user'],
                'MAIL_PASSWORD' => $data['mail_password'],
                'MAIL_REQUIRE_TLS' => $data['mail_port'] === '465' ? 'false' : 'true',
                'MAIL_FROM_ADDRESS' => $data['mail_user'],
                'MAIL_FROM_NAME' => $data['title'],
                'AUTH_VERIFY_EMAIL' => 'true',
            ] : [
                'MAIL_MAILER' => $data['mailer'],
                'MAIL_FROM_ADDRESS' => $data['mailer'] === 'phpmail' ? $data['mail_from'] : $data['email'],
                'MAIL_FROM_NAME' => $data['title'],
                'AUTH_VERIFY_EMAIL' => 'false',
            ],
            [
                'STARMAP_DENSITY' => $data['density'],
                'STARMAP_RATIO' => '0.2',
            ],
            [
                'DEBUG_EMAILS' => $data['email'],
            ],
        ];

        return implode("\n", array_map(function (array $group) {
            $lines = '';

            foreach ($group as $key => $value) {
                $lines .= $key.'='.(preg_match('/^[A-Za-z0-9.:\/_+=\-]*$/', $value)
                    ? $value
                    : '"'.addcslashes($value, '\\"$').'"')."\n";
            }

            return $lines;
        }, $groups));
    }

    private function seed($app, $title)
    {
        if (Resource::count()) {
            return;
        }

        DB::transaction(function () use ($app, $title) {
            // Der Standardbenutzer mit dem öffentlich bekannten Passwort wird bewusst nicht angelegt.
            foreach (['Settings', 'Resources', 'Buildings', 'Units'] as $name) {
                $app->make("Database\\Seeders\\{$name}TableSeeder")->setContainer($app)->__invoke();
            }

            Setting::where('key', 'title')->first()->update(['value' => ['en' => $title]]);
        });
    }

    private function createAdmin(array $admin)
    {
        if (User::where('email', $admin['email'])->exists()) {
            return;
        }

        // Das Admin-Panel darf nur der erste Spieler mit dieser Berechtigung öffnen.
        (new User($admin + ['email_verified_at' => date('Y-m-d H:i:s')]))
            ->forceFill(['is_admin' => true])
            ->save();
    }

    private function artisan(Kernel $kernel, $command, array $parameters = [])
    {
        if ($kernel->call($command, $parameters) !== 0) {
            throw new InstallerException("Der Befehl „{$command}“ ist fehlgeschlagen: ".trim($kernel->output()));
        }
    }

    private function cronCommand()
    {
        $version = PHP_MAJOR_VERSION.PHP_MINOR_VERSION;

        // Die Kommandozeile hat oft eine andere PHP-Version als die Webseite.
        foreach (["/opt/alt/php{$version}/usr/bin/php", PHP_BINDIR.'/php'.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION, PHP_BINDIR.'/php'] as $php) {
            if (@is_executable($php)) {
                return $php.' '.escapeshellarg(realpath($this->base).'/cron.php');
            }
        }

        return '/usr/bin/php '.escapeshellarg(realpath($this->base).'/cron.php');
    }

    private function matches($state)
    {
        $token = $_COOKIE[self::COOKIE] ?? '';

        return is_string($token) && ! empty($state['token'])
            && hash_equals($state['token'], hash('sha256', $token));
    }

    private function readJson($file)
    {
        return is_file($file) ? json_decode(file_get_contents($file), true) : null;
    }

    private function writeJson($file, array $data)
    {
        $this->write($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    private function write($file, $content)
    {
        $temp = $file.'.'.bin2hex(random_bytes(6));

        if (@file_put_contents($temp, $content) !== strlen($content) || ! @chmod($temp, 0600) || ! @rename($temp, $file)) {
            @unlink($temp);

            throw new InstallerException('Die Datei „'.basename($file).'“ konnte nicht geschrieben werden.');
        }
    }
}

ini_set('display_errors', '0');

header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');

$installer = new Installer(dirname(__DIR__));

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    ob_start();

    try {
        // Diesen Header kann eine fremde Webseite nicht mitschicken.
        if (($_SERVER['HTTP_X_INSTALLER'] ?? '') !== '1') {
            throw new InstallerException('Ungültige Anfrage.');
        }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        switch ($input['action'] ?? '') {
            case 'configure':
                $result = $installer->configure($input);
                break;
            case 'step':
                $result = $installer->step();
                break;
            case 'cron':
                $result = $installer->cron();
                break;
            default:
                throw new InstallerException('Ungültige Anfrage.');
        }
    } catch (Throwable $e) {
        http_response_code(422);
        $result = ['error' => $e->getMessage()];
    }

    ob_end_clean();

    header('Content-Type: application/json');
    echo json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$e = function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};

$isInstalled = $installer->isInstalled();
$isRunning = $installer->isRunning();
$checks = $isInstalled || $isRunning ? [] : $installer->checks();
$isReady = ! in_array(false, array_column($checks, 1), true);

header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="application-name" content="galaxy-installer">
    <title>Installation – Galaxy of Drones Online</title>
    <link rel="icon" href="/favicon.ico">
    <style>
        :root { color-scheme: dark; --bg: #0b0f1c; --card: #151c30; --line: #2b3657; --text: #e7ecf8; --muted: #a3afcb; --accent: #ebb237; --ok: #5fd08f; --bad: #ff8379; }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text); font: 16px/1.55 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        main { max-width: 720px; margin: 0 auto; padding: 32px 16px 64px; }
        .logo { display: block; max-width: 260px; width: 60%; height: auto; margin: 0 auto 24px; }
        h1 { font-size: 1.5rem; margin: 0 0 24px; text-align: center; text-wrap: balance; }
        h2 { font-size: 1.1rem; margin: 0 0 4px; }
        section { background: var(--card); border: 1px solid var(--line); border-radius: 10px; padding: 20px; margin-bottom: 16px; }
        p { margin: 0 0 16px; color: var(--muted); }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
        .wide { grid-column: 1 / -1; }
        label { display: block; font-weight: 600; font-size: .9rem; }
        label small { display: block; font-weight: 400; color: var(--muted); }
        input:not([type=checkbox]), select { width: 100%; margin-top: 4px; padding: 10px 12px; font: inherit; color: var(--text); background: var(--bg); border: 1px solid var(--line); border-radius: 6px; }
        :focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
        .check { display: flex; gap: 10px; align-items: flex-start; }
        .check input { margin: 5px 0 0; width: 18px; height: 18px; accent-color: var(--accent); }
        button, .button { display: inline-block; width: 100%; padding: 13px 20px; font: inherit; font-weight: 700; text-align: center; text-decoration: none; color: #1b1503; background: var(--accent); border: 0; border-radius: 8px; cursor: pointer; }
        button:disabled { opacity: .55; cursor: default; }
        button.small { width: auto; padding: 8px 14px; font-size: .9rem; }
        ul { list-style: none; margin: 12px 0 0; padding: 0; }
        li { padding: 7px 0 7px 30px; position: relative; }
        li::before { content: "○"; position: absolute; left: 4px; color: var(--muted); }
        li.ok::before { content: "✓"; color: var(--ok); }
        li.bad::before { content: "✗"; color: var(--bad); }
        li.active { font-weight: 600; }
        li.active::before { content: "➤"; color: var(--accent); }
        li small { display: block; color: var(--bad); }
        progress { width: 100%; height: 12px; accent-color: var(--accent); }
        .error { border-color: var(--bad); overflow-wrap: anywhere; }
        .error p { color: var(--text); }
        code { display: block; padding: 12px; margin-bottom: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px; overflow-wrap: anywhere; user-select: all; }
        ol { margin: 0 0 16px; padding-left: 22px; }
        ol li { padding: 3px 0; }
        ol li::before { content: none; }
        [hidden] { display: none !important; }
        @media (max-width: 560px) { .grid { grid-template-columns: minmax(0, 1fr); } }
    </style>
</head>
<body>
<main>
    <img class="logo" src="/images/logo.png" alt="Galaxy of Drones Online">

<?php if ($isInstalled) { ?>
    <h1>Das Spiel ist bereits installiert</h1>
    <section>
        <p>Der Installer ist aus Sicherheitsgründen gesperrt.</p>
        <a class="button" href="/">Zum Spiel</a>
    </section>
<?php } elseif ($isRunning && ! $installer->ownsState()) { ?>
    <h1>Die Installation läuft bereits</h1>
    <section>
        <p>Sie wurde in einem anderen Browser begonnen. Bitte mache dort weiter.</p>
        <p>Um neu zu beginnen, lösche im Dateimanager die Dateien „.env“ und „storage/app/installer.json“ und leere die Datenbank.</p>
    </section>
<?php } else { ?>
    <h1 id="title" tabindex="-1">Installation</h1>

    <?php if (! $isRunning) { ?>
    <section id="checks">
        <h2>1. Server-Prüfung</h2>
        <ul>
            <?php foreach ($checks as [$name, $passed, $hint]) { ?>
                <li class="<?php echo $passed ? 'ok' : 'bad'; ?>"><?php echo $e($name); ?><?php if (! $passed) { ?><small><?php echo $e($hint); ?></small><?php } ?></li>
            <?php } ?>
            <li id="rewrite-check">Weiterleitungen (.htaccess)</li>
            <li id="secret-check">Geschützte Dateien</li>
        </ul>
        <?php if (! $isReady) { ?>
            <p style="margin-top: 16px">Bitte behebe die markierten Punkte und lade die Seite neu.</p>
            <button type="button" onclick="location.reload()">Erneut prüfen</button>
        <?php } ?>
    </section>

    <form id="form" <?php echo $isReady ? '' : 'hidden'; ?>>
        <section>
            <h2>2. Datenbank</h2>
            <p>Lege in hPanel unter „Datenbanken → Verwaltung“ eine neue Datenbank an und trage die Daten hier ein.</p>
            <div class="grid">
                <label class="wide">Datenbankname<input name="db_name" placeholder="u123456789_galaxy" autocomplete="off" required></label>
                <label>Benutzer<input name="db_user" placeholder="u123456789_galaxy" autocomplete="off" required></label>
                <label>Passwort<input name="db_password" type="password" autocomplete="off"></label>
                <label>Server<input name="db_host" value="localhost" required></label>
                <label>Port<input name="db_port" value="3306" inputmode="numeric" required></label>
            </div>
        </section>

        <section>
            <h2>3. Spiel</h2>
            <p>Größe und Geschwindigkeit sollten nach dem Start nicht mehr geändert werden.</p>
            <div class="grid">
                <label>Name des Spiels<input name="title" value="Galaxy of Drones Online" maxlength="100" required></label>
                <label>Adresse<input name="url" type="url" value="<?php echo $e($installer->url()); ?>" required></label>
                <label>Größe der Galaxie
                    <select name="density">
                        <option value="1" selected>Groß (Original, ca. 24.500 Objekte)</option>
                        <option value="0.3">Mittel (ca. 7.400 Objekte)</option>
                        <option value="0.1">Klein (ca. 2.500 Objekte)</option>
                    </select>
                </label>
                <label>Geschwindigkeit
                    <select name="speed">
                        <option value="1" selected>1× (Original)</option>
                        <option value="2">2×</option>
                        <option value="5">5×</option>
                        <option value="10">10×</option>
                    </select>
                </label>
            </div>
        </section>

        <section>
            <h2>4. Dein Administrator-Konto</h2>
            <p>Damit meldest du dich im Spiel an.</p>
            <div class="grid">
                <label>Benutzername<input name="username" minlength="3" maxlength="20" pattern="[a-zA-Z0-9._\-]+" autocomplete="username" required></label>
                <label>E-Mail-Adresse<input name="email" type="email" autocomplete="email" required></label>
                <label>Passwort <input name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
                <label>Passwort wiederholen<input name="password_confirmation" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
            </div>
        </section>

        <section>
            <h2>5. E-Mail-Versand</h2>
            <p>E-Mails braucht das Spiel für „Passwort vergessen“ und Benachrichtigungen. Du kannst das später im Admin-Panel ändern.</p>
            <div class="grid">
                <label>Versandart
                    <select name="mailer" id="mailer">
                        <option value="phpmail">PHP-Mail – ohne Postfach-Passwort</option>
                        <option value="smtp">SMTP – über ein Postfach</option>
                        <option value="array">Keine E-Mails senden</option>
                    </select>
                </label>
                <label id="mail-from">Absender-Adresse<input name="mail_from" type="email" value="<?php echo $e('info@'.preg_replace('/^www\.|:\d+$/', '', $_SERVER['HTTP_HOST'] ?? 'deine-domain.de')); ?>">
                    <small>Am besten ein vorhandenes Postfach deiner Domain, sonst landen E-Mails im Spam.</small>
                </label>
            </div>
            <div class="grid" id="mail" style="margin-top: 14px" hidden>
                <label>Postfach (Benutzer)<input name="mail_user" type="email" placeholder="spiel@deine-domain.de" autocomplete="off"></label>
                <label>Passwort des Postfachs<input name="mail_password" type="password" autocomplete="off"></label>
                <label>Mail-Server<input name="mail_host" value="smtp.hostinger.com"></label>
                <label>Port<input name="mail_port" value="465" inputmode="numeric"></label>
            </div>
        </section>

        <button type="submit" id="submit">Jetzt installieren</button>
    </form>
    <?php } ?>

    <section id="progress" <?php echo $isRunning ? '' : 'hidden'; ?>>
        <h2>Installation läuft …</h2>
        <p>Das dauert meist ein bis zwei Minuten. Bitte lass diese Seite geöffnet.</p>
        <progress id="bar" max="1" value="0" aria-label="Fortschritt"></progress>
        <ul id="tasks">
            <?php foreach (Installer::TASKS as $key => $name) { ?>
                <li data-task="<?php echo $e($key); ?>"><?php echo $e($name); ?></li>
            <?php } ?>
        </ul>
    </section>

    <section id="error" class="error" role="alert" hidden>
        <h2>Das hat nicht geklappt</h2>
        <p id="error-text"></p>
        <button type="button" class="small" id="retry" hidden>Erneut versuchen</button>
    </section>

    <div id="done" hidden>
        <section>
            <h2>Letzter Schritt: Cronjob einrichten</h2>
            <p>Er schließt Bauten, Forschung und Flotten auch dann ab, wenn niemand online ist, und erzeugt Missionen und die Rangliste.</p>
            <ol>
                <li>Öffne in hPanel „Erweitert → Cronjobs“ und wähle „Benutzerdefiniert“.</li>
                <li>Füge diesen Befehl ein:</li>
            </ol>
            <code id="cron-command"></code>
            <p>Wähle als Zeitplan „jede Minute“ (<b>* * * * *</b>) und speichere.</p>
            <ul><li id="cron-status" class="active" role="status">Warte auf den ersten Lauf des Cronjobs …</li></ul>
        </section>
        <a class="button" href="/">Zum Spiel</a>
    </div>

    <script>
        const $ = id => document.getElementById(id);
        const form = $('form');
        const tasks = [...document.querySelectorAll('[data-task]')];

        const send = async data => {
            let response;

            try {
                response = await fetch('/install.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-Installer': '1' },
                    body: JSON.stringify(data)
                });
            } catch (e) {
                throw new Error('Der Server ist nicht erreichbar. Bitte prüfe deine Internetverbindung.');
            }

            const text = await response.text();
            let result;

            try {
                result = JSON.parse(text);
            } catch (e) {
                throw new Error(`Der Server hat unerwartet geantwortet (Status ${response.status}). Details stehen im Fehlerprotokoll in hPanel und in „storage/logs“.`);
            }

            if (result.error) {
                throw new Error(result.error);
            }

            return result;
        };

        const showError = (error, canRetry) => {
            $('error-text').textContent = error.message;
            $('retry').hidden = !canRetry;
            $('error').hidden = false;
            $('error').scrollIntoView({ behavior: 'smooth', block: 'center' });
        };

        const showProgress = result => {
            const index = tasks.findIndex(task => task.dataset.task === result.task);
            const part = result.done ? 1 : (result.progress || 0);

            tasks.forEach((task, i) => {
                task.className = i < index || (i === index && result.done) ? 'ok' : '';
            });

            const active = tasks[result.done ? index + 1 : index];

            if (active) {
                active.className = 'active';
            }

            $('bar').value = (index + part) / tasks.length;
        };

        const watchCron = async () => {
            try {
                if ((await send({ action: 'cron' })).running) {
                    $('cron-status').className = 'ok';
                    $('cron-status').textContent = 'Der Cronjob läuft. Alles ist fertig eingerichtet!';
                    return;
                }
            } catch (e) {
            }

            setTimeout(watchCron, 10000);
        };

        const run = async () => {
            $('error').hidden = true;
            $('progress').hidden = false;

            try {
                for (;;) {
                    const result = await send({ action: 'step' });

                    if (result.busy) {
                        await new Promise(resolve => setTimeout(resolve, 2000));
                        continue;
                    }

                    showProgress(result);

                    if (result.completed) {
                        $('progress').hidden = true;
                        $('done').hidden = false;
                        $('cron-command').textContent = result.cron;
                        $('title').textContent = 'Das Spiel ist installiert';
                        $('title').focus();
                        watchCron();
                        return;
                    }
                }
            } catch (error) {
                showError(error, true);
            }
        };

        $('retry').addEventListener('click', run);

        const setCheck = (id, passed, hint) => {
            const item = $(id);

            item.className = passed ? 'ok' : 'bad';

            if (!passed) {
                const small = document.createElement('small');
                small.textContent = hint;
                item.append(small);
                form.hidden = true;
            }
        };

        const checkServer = async () => {
            // Unbekannte Adressen müssen beim Spiel ankommen, das hierher zurückleitet.
            const get = async path => {
                try {
                    const response = await fetch(path, { cache: 'no-store' });
                    return await response.text();
                } catch (e) {
                    return '';
                }
            };

            const [page, secret] = await Promise.all([get('/rewrite-test'), get('/.env.example')]);

            setCheck('rewrite-check', page.includes('galaxy-installer'), 'Die Datei „.htaccess“ fehlt im Hauptordner oder in „public“. Versteckte Dateien müssen mit hochgeladen werden.');
            setCheck('secret-check', !secret.includes('DB_PASSWORD'), 'Interne Dateien sind öffentlich abrufbar. Bitte lade die Datei „.htaccess“ in den Hauptordner hoch.');
        };

        if (form) {
            checkServer();

            const updateMail = () => {
                const mailer = $('mailer').value;

                $('mail').hidden = mailer !== 'smtp';
                $('mail').querySelectorAll('input').forEach(input => { input.required = mailer === 'smtp'; });
                $('mail-from').hidden = mailer !== 'phpmail';
                $('mail-from').querySelector('input').required = mailer === 'phpmail';
            };

            $('mailer').addEventListener('change', updateMail);
            updateMail();

            form.addEventListener('submit', async event => {
                event.preventDefault();

                $('error').hidden = true;
                $('submit').disabled = true;
                $('submit').textContent = 'Eingaben werden geprüft …';

                try {
                    await send({ ...Object.fromEntries(new FormData(form)), action: 'configure' });
                } catch (error) {
                    $('submit').disabled = false;
                    $('submit').textContent = 'Jetzt installieren';
                    showError(error, false);
                    return;
                }

                form.hidden = true;
                $('checks').hidden = true;
                window.scrollTo(0, 0);
                run();
            });
        } else {
            run();
        }
    </script>
<?php } ?>
</main>
</body>
</html>
