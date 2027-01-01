<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Field;
use App\Game\AdManager;
use App\Game\DiscordManager;
use App\Game\PlayGamesManager;
use App\Game\StateManager;
use App\Game\StoryManager;
use App\Http\Controllers\Controller;
use App\Mail\Letter;
use App\Models\Setting;
use App\Support\GameConfig;
use App\Support\LanguageModel;
use App\Support\ApplePush;
use App\Support\Payments\GooglePlay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class SettingController extends Controller
{
    const MAILERS = [
        'phpmail' => 'PHP-Mail (ohne Postfach-Passwort)',
        'smtp' => 'SMTP (über ein Postfach)',
        'array' => 'Aus – keine E-Mails senden',
    ];

    /**
     * The icons of the groups.
     */
    const ICONS = [
        'rechtliches' => 'fa-balance-scale', 'google' => 'fa-search', 'chat' => 'fa-satellite-dish', 'lackierungen' => 'fa-paint-roller', 'kommandanten' => 'fa-user-astronaut', 'ueberspringen' => 'fa-forward', 'android' => 'fa-mobile-alt', 'googleplay' => 'fa-play', 'appstore' => 'fa-gamepad', 'werbung' => 'fa-ad', 'shop' => 'fa-shopping-cart',
        'sicherung' => 'fa-database', 'server' => 'fa-server', 'mail' => 'fa-envelope', 'bots' => 'fa-robot', 'aufgaben' => 'fa-tasks',
        'teilen' => 'fa-chart-line', 'vorschau' => 'fa-crosshairs', 'geschichte' => 'fa-book-open', 'urlaub' => 'fa-umbrella-beach',
        'kriege' => 'fa-fire', 'einladungen' => 'fa-user-plus', 'freunde' => 'fa-user-friends', 'zeitung' => 'fa-newspaper', 'push' => 'fa-mobile-alt',
        'schlachtberichte' => 'fa-microphone', 'fairness' => 'fa-balance-scale', 'technologien' => 'fa-sitemap', 'ereignisse' => 'fa-calendar-alt',
        'allianzen' => 'fa-handshake', 'bilder' => 'fa-image', 'anticheat' => 'fa-user-secret', 'gegner' => 'fa-skull-crossbones',
        'markt' => 'fa-store', 'auftraege' => 'fa-file-signature', 'konvois' => 'fa-truck', 'sensoren' => 'fa-satellite-dish',
        'spionage' => 'fa-eye', 'saisons' => 'fa-hourglass-half', 'turniere' => 'fa-trophy', 'grossprojekte' => 'fa-dungeon', 'entdecken' => 'fa-compass', 'regeln' => 'fa-gem',
    ];

    const SETTINGS = [
        'title' => 'Name des Spiels',
        'description' => 'Beschreibung für Suchmaschinen',
        'author' => 'Autor',
    ];

    /**
     * Show the settings.
     */
    public function index()
    {
        return view('admin.settings', [
            'settings' => Setting::whereIn('key', array_keys(static::SETTINGS))->get()->keyBy('key'),
            'groups' => $this->groups(),
        ]);
    }

    /**
     * Save the texts.
     */
    public function texts(Request $request)
    {
        $data = $request->validate([
            'title.en' => 'required|string|max:100',
            'title.de' => 'nullable|string|max:100',
            'description.*' => 'nullable|string|max:500',
            'author.*' => 'nullable|string|max:100',
        ], [], ['title.en' => 'Name des Spiels (Englisch)', 'title.de' => 'Name des Spiels (Deutsch)']);

        foreach (array_keys(static::SETTINGS) as $key) {
            Setting::firstOrNew(['key' => $key])
                ->fill(['value' => array_filter(array_intersect_key($data[$key] ?? [], ['en' => 1, 'de' => 1]))])
                ->save();
        }

        return $this->saved();
    }

    /**
     * Save a group of the configuration.
     */
    public function update(Request $request, StateManager $stateManager, $group)
    {
        $groups = $this->groups();

        abort_unless(isset($groups[$group]), 404);

        $rules = [];
        $labels = [];

        foreach ($groups[$group]['fields'] as $field) {
            $name = static::inputName($field->name);
            $rules[$name] = $field->validation()[$field->name];
            $labels[$name] = $field->label;
        }

        $data = Validator::make($request->all(), $rules, [], $labels)->validate();
        $values = [];

        foreach ($groups[$group]['fields'] as $field) {
            $value = $data[static::inputName($field->name)] ?? null;

            // The password is never shown, an empty input keeps it.
            if ($field->type === 'password' && $value === null) {
                continue;
            }

            $values[$field->name] = match ($field->type) {
                'bool' => (bool) $value,
                'int' => (int) $value,
                'decimal' => (float) $value,
                default => $value,
            };
        }

        $this->check($group, $values);

        if ($group === 'mail') {
            $values['mail.mailers.smtp.require_tls'] = $values['mail.mailers.smtp.port'] !== 465;
        }

        $speed = config('app.speed');

        GameConfig::save($values);

        if ($group === 'schlachtberichte') {
            app(StoryManager::class)->resume();
        }

        if (! empty($values['game.news.discord_url'])) {
            app(DiscordManager::class)->write(null, setting('title'), trans('messages.discord.connected_text'), 'news-discord');
        }

        // The rates of the planets are saved with the speed and the bonuses.
        if (in_array($group, ['meisterwerke', 'planeten']) || ($group === 'server' && (float) $speed !== (float) config('app.speed'))) {
            @set_time_limit(300);

            $stateManager->syncAll();
        }

        return $this->saved();
    }

    /**
     * Send a test mail.
     */
    public function mail(Request $request)
    {
        $data = $request->validate(['to' => 'required|email|max:255'], [], ['to' => 'Empfänger']);

        if (config('mail.default') === 'array') {
            return back()->with('admin_error', 'Der E-Mail-Versand ist ausgeschaltet. Wähle zuerst eine Versandart und speichere.');
        }

        try {
            Mail::to($data['to'])->send(new Letter('Test: '.setting('title'), [
                'image' => 'mail-welcome',
                'kicker' => 'Test-E-Mail',
                'title' => 'Verbindung steht!',
                'lines' => ['Der E-Mail-Versand von „'.setting('title').'“ funktioniert. So sehen ab jetzt alle E-Mails des Spiels aus.'],
                'button' => ['Zum Spiel', route('home')],
            ]));
        } catch (Throwable $e) {
            return back()->with('admin_error', 'Die E-Mail wurde nicht verschickt: '.$e->getMessage());
        }

        return back()->with('admin_success', "Die Test-E-Mail an {$data['to']} wurde an den Mail-Server übergeben. Schau auch im Spam-Ordner nach.");
    }

    /**
     * The name of a input can not contain a dot.
     *
     * @return string
     */
    public static function inputName($name)
    {
        return str_replace('.', '__', $name);
    }

    protected function saved()
    {
        return redirect()->route('admin_settings')->with('admin_success', 'Die Einstellungen wurden gespeichert.');
    }

    /**
     * Does the language model have to be checked?
     *
     * @return bool
     */
    protected function isStoryChanged($provider, array $values)
    {
        $keys = [LanguageModel::PROVIDERS[$provider]['key'], LanguageModel::PROVIDERS[$provider]['model']];

        if ($provider === 'cloudflare') {
            $keys[] = 'game.story.cloudflare_account';
        }

        return ! config('game.story.is_enabled')
            || collect($keys)->contains(fn ($key) => isset($values[$key]) && $values[$key] !== config($key));
    }

    /**
     * Get the inputs for one language model.
     *
     * @return array
     */
    protected function storyFields($provider, $help)
    {
        ['title' => $title, 'key' => $key, 'model' => $model, 'models' => $models] = LanguageModel::PROVIDERS[$provider];
        $state = config($key) ? 'Ein Schlüssel ist gespeichert.' : 'Noch kein Schlüssel gespeichert.';

        return [
            (new Field('password', $key, "{$title}: API-Schlüssel"))->rules('string', 'regex:/^[\x21-\x7E]{20,255}$/D')->optional()
                ->help("{$help} {$state} Die Anleitung steht oben. Leer = nicht ändern."),
            Field::select($model, "{$title}: Modell", $models),
        ];
    }

    /**
     * Get the input for a secret key. It is never shown again.
     *
     * @return Field
     */
    protected static function secret($name, $label, $pattern, $help)
    {
        $state = config($name) ? 'Ist gespeichert.' : 'Noch nicht gespeichert.';

        return (new Field('password', $name, $label))->rules('string', "regex:{$pattern}")->optional()
            ->help("{$help} {$state} Leer = nicht ändern.");
    }

    /**
     * Check the values which depend on each other.
     */
    protected function check($group, array $values)
    {
        $errors = [];

        if ($group === 'appstore') {
            $key = $values['game.apple.push_key'] ?? null;

            if ($key || ($values['game.apple.push_key_id'] && config('game.apple.push_key'))) {
                $problem = $values['game.apple.team'] && $values['game.apple.push_key_id']
                    ? app(ApplePush::class)->problem($values['game.apple.team'], $values['game.apple.push_key_id'], $key ?: config('game.apple.push_key'))
                    : 'Dazu gehören auch die Team-ID und die Schlüssel-ID.';

                if ($problem) {
                    $errors['game__apple__push_key'] = $problem;
                }
            }
        }

        if ($group === 'mail' && $values['mail.default'] === 'smtp') {
            foreach (['host' => 'den Mail-Server', 'username' => 'das Postfach'] as $name => $label) {
                if (! $values["mail.mailers.smtp.{$name}"]) {
                    $errors[static::inputName("mail.mailers.smtp.{$name}")] = "Bitte gib {$label} an.";
                }
            }

            if (! ($values['mail.mailers.smtp.password'] ?? config('mail.mailers.smtp.password'))) {
                $errors['mail__mailers__smtp__password'] = 'Bitte gib das Passwort des Postfachs an.';
            }
        }

        if ($json = $values['game.play.service_account'] ?? null) {
            if ($problem = app(GooglePlay::class)->problem($json)) {
                $errors['game__play__service_account'] = $problem;
            }
        }

        if ($group === 'mail' && $values['mail.default'] === 'array' && config('auth.verify_email')) {
            $errors['mail__default'] = 'Schalte zuerst die Bestätigung der E-Mail-Adresse aus. Neue Spieler kämen sonst nicht ins Spiel.';
        }

        if ($group === 'server' && $values['auth.verify_email'] && config('mail.default') === 'array') {
            $errors['auth__verify_email'] = 'Dafür muss zuerst der E-Mail-Versand eingerichtet sein.';
        }

        if ($group === 'schlachtberichte' && $values['game.story.is_enabled']) {
            $model = app(LanguageModel::class);
            $providers = $model->providers($values);

            if (! $providers) {
                $errors['game__story__is_enabled'] = 'Bitte gib mindestens einen API-Schlüssel an und wähle dazu ein Modell.';
            }

            foreach ($providers as $provider) {
                // A saved service with a problem must not block the other settings.
                if (! $this->isStoryChanged($provider, $values)) {
                    continue;
                }

                if ($problem = $model->check($provider, $values)) {
                    $errors[static::inputName(LanguageModel::PROVIDERS[$provider]['key'])] = $problem;
                }
            }
        }

        foreach (['game.mission.min_capacity' => 'game.mission.max_capacity', 'game.expedition.min_supply' => 'game.expedition.max_supply', 'game.contract.scout_min' => 'game.contract.scout_max', 'game.contract.escort_min' => 'game.contract.escort_max'] as $min => $max) {
            if (isset($values[$min]) && $values[$min] > $values[$max]) {
                $errors[static::inputName($min)] = 'Der kleinste Wert darf nicht über dem größten liegen.';
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Tell what is not yet in the resources of Play Games.
     *
     * @return string
     */
    protected function missingGames()
    {
        if (! config('game.play.games_ids')) {
            return '';
        }

        $missing = PlayGamesManager::missing();

        return $missing ? ' Es fehlen noch: '.implode(', ', $missing).'.' : ' Alles ist zugeordnet.';
    }

    /**
     * Get the groups of the configuration.
     *
     * @return array
     */
    protected function groups()
    {
        return [
            'rechtliches' => [
                'title' => 'Impressum und Datenschutz',
                'fields' => [
                    Field::text('game.legal.name', 'Vor- und Nachname')->optional()->help('Der volle Name, kein Spielername.'),
                    Field::text('game.legal.street', 'Straße und Hausnummer')->optional()->help('Ein Postfach reicht nicht.'),
                    Field::text('game.legal.city', 'Postleitzahl und Ort')->optional(),
                    Field::text('game.legal.country', 'Land')->optional(),
                    Field::text('game.legal.email', 'E-Mail-Adresse')->rules('email')->optional()->help('Leer = die Absender-Adresse des Spiels.'),
                    Field::text('game.legal.phone', 'Telefon')->optional()->help('Empfohlen, damit man dich schnell erreicht.'),
                    Field::textarea('game.legal.imprint_text', 'Zusatz im Impressum')->optional()->help('Zum Beispiel eine Umsatzsteuer-Nummer.'),
                    Field::textarea('game.legal.privacy_text', 'Zusatz in der Datenschutzerklärung')->optional(),
                ],
            ],
            'ueberspringen' => [
                'title' => 'Zeit überspringen',
                'fields' => [
                    Field::bool('game.speedup.is_enabled', 'Spieler können Wartezeit mit Solarion überspringen')
                        ->help('Gilt für Bau, Ausbau, Produktion und Forschung. Flotten fliegen immer in normaler Zeit.'),
                    Field::int('game.speedup.seconds', 'So viele Sekunden werden übersprungen', 60, 604800)->help('3600 = eine Stunde'),
                    Field::int('game.speedup.cost', 'Kosten (Solarion)', 1, 1000),
                ],
            ],
            'google' => [
                'title' => 'Bei Google gefunden werden',
                'fields' => [
                    Field::text('game.seo.google', 'Bestätigungscode der Google Search Console')->rules('regex:/^[\w-]{20,100}$/')->optional()
                        ->help('Wähle dort „HTML-Tag“ und trage nur den Teil zwischen den Anführungszeichen hinter „content“ ein. Eine Anleitung steht links im Menü unter „Bekannter werden“.'),
                ],
            ],
            'android' => [
                'title' => 'Android-App',
                'fields' => [
                    Field::bool('game.android.is_enabled', 'Die App allen Spielern anbieten')
                        ->help('Dann ist die Seite /android für alle offen, und Android-Handys bekommen einen Hinweis darauf. Vorher siehst nur du die Seite.'),
                ],
            ],
            'googleplay' => [
                'title' => 'Google Play: Käufe und Play Games',
                'fields' => [
                    static::secret('game.play.service_account', 'Dienstkonto für Käufe (ganzer Inhalt der JSON-Datei)', '/^\{.+\}$/sD',
                        'Öffne die Datei mit einem Texteditor, markiere alles und füge es hier ein. Es wird verschlüsselt gespeichert.'),
                    Field::text('game.play.fingerprint', 'Fingerabdruck von Google Play (SHA-256)')
                        ->rules('regex:/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/D')->optional()
                        ->help('Play Console → „App-Integrität“ → „App-Signatur“ → Schlüsselzertifikat der App-Signatur. Damit öffnen sich Links zum Spiel direkt in der App.'),
                    Field::textarea('game.play.games_ids', 'Play Games: Ressourcen', 30000)->optional()
                        ->help('Play Console → „Play-Spieldienste“ → „Erfolge“ → „Ressourcen abrufen“ → Android (XML). Füge alles hier ein.'.$this->missingGames()),
                ],
            ],
            'appstore' => [
                'title' => 'App Store: iPhone und iPad',
                'fields' => [
                    Field::text('game.apple.team', 'Team-ID', 10)->rules('regex:/^[A-Z0-9]{10}$/D')->optional()
                        ->help('developer.apple.com → „Account“ → „Membership details“. Zehn Zeichen. Damit gehen Käufe in der App und Links zum Spiel öffnen sich dort.'),
                    Field::text('game.apple.app_id', 'App-ID im App Store', 15)->rules('regex:/^\d{6,15}$/D')->optional()
                        ->help('App Store Connect → deine App → „App-Informationen“ → „Apple-ID“. Erst eintragen, wenn die App veröffentlicht ist: Dann bekommen iPhones auf der Website einen Hinweis darauf.'),
                    Field::text('game.apple.push_key_id', 'Push: Schlüssel-ID', 10)->rules('regex:/^[A-Z0-9]{10}$/D')->optional()
                        ->help('developer.apple.com → „Certificates, Identifiers & Profiles“ → „Keys“ → Schlüssel mit „Apple Push Notifications service (APNs)“.'),
                    static::secret('game.apple.push_key', 'Push: Schlüssel (ganzer Inhalt der .p8-Datei)', '/^-----BEGIN PRIVATE KEY-----.+-----END PRIVATE KEY-----\s*$/sD',
                        'Öffne die Datei mit einem Texteditor, markiere alles und füge es hier ein. Es wird verschlüsselt gespeichert.'),
                    Field::bool('game.apple.is_sandbox', 'Testkäufe über TestFlight annehmen')
                        ->help('Tester aus deinem Team und die Prüfer von Apple bekommen das Solarion ohne Bezahlung. Muss für die Prüfung der App an sein.'),
                ],
            ],
            'werbung' => [
                'title' => 'Werbung gegen Solarion',
                'fields' => [
                    Field::bool('game.ads.app_enabled', 'Android: Werbung von Google zeigen')
                        ->help('Gilt nur in der Android-App ab Version 1.1. Die Werbung läuft nur, wenn ein Spieler sie ansehen will.'),
                    Field::bool('game.ads.app_is_test', 'Android: Nur Test-Werbung zeigen')
                        ->help('Läuft sofort, auch ohne AdMob-Konto. Nur du als Administrator siehst sie. Schalte das aus, sobald die beiden Nummern eingetragen sind.'),
                    Field::text('game.ads.app_id', 'Android: AdMob-App-ID')->rules('regex:'.AdManager::APP_PATTERN)->optional()
                        ->help('Sieht so aus: ca-app-pub-1234567890123456~1234567890 (mit ~).'),
                    Field::text('game.ads.app_unit', 'Android: AdMob-Anzeigenblock-ID')->rules('regex:'.AdManager::UNIT_PATTERN)->optional()
                        ->help('Sieht so aus: ca-app-pub-1234567890123456/1234567890 (mit /). Wähle in AdMob die Art „Mit Prämie“.'),
                    Field::bool('game.ads.ios_enabled', 'iPhone: Werbung von Google zeigen')
                        ->help('Gilt nur in der App für iPhone und iPad.'),
                    Field::bool('game.ads.ios_is_test', 'iPhone: Nur Test-Werbung zeigen')
                        ->help('Nur du als Administrator siehst sie. Schalte das aus, sobald die beiden Nummern eingetragen sind.'),
                    Field::text('game.ads.ios_id', 'iPhone: AdMob-App-ID')->rules('regex:'.AdManager::APP_PATTERN)->optional()
                        ->help('AdMob gibt der iOS-App eine eigene Nummer. Dieselbe muss auch in der App stehen (ADMOB_APP).'),
                    Field::text('game.ads.ios_unit', 'iPhone: AdMob-Anzeigenblock-ID')->rules('regex:'.AdManager::UNIT_PATTERN)->optional()
                        ->help('Ein eigener Anzeigenblock der Art „Mit Prämie“.'),
                    Field::bool('game.ads.house_enabled', 'Eigene Werbung zeigen')
                        ->help('Die Anzeigen bearbeitest du links im Menü unter „Handel“ → „Eigene Werbung“. Sie laufen ohne Google.'),
                    Field::int('game.ads.house_percent', 'Anteil der eigenen Werbung in Prozent', 0, 100)
                        ->help('Gilt, wenn auch Google Werbung hat, in den Apps und auf der Website. 50 = immer abwechselnd, 0 = eigene Werbung nur als Ersatz, 100 = nur eigene Werbung.'),
                    Field::bool('game.ads.is_enabled', 'Website: Werbung von Google zeigen')
                        ->help('Läuft erst, wenn das Impressum ausgefüllt ist und Google deine Website freigegeben hat.'),
                    Field::text('game.ads.client', 'Website: Google-AdSense-Nummer')->rules('regex:/^ca-pub-\d{10,20}$/D')->optional()
                        ->help('Sieht so aus: ca-pub-1234567890123456. Du findest sie bei Google AdSense unter „Konto“ → „Kontoinformationen“. Davor kommt „ca-“.'),
                    Field::bool('game.ads.is_test', 'Website: Nur Test-Werbung zeigen')->help('Zum Ausprobieren. Klicke echte Werbung auf deiner eigenen Website nie selbst an.'),
                    Field::int('game.ads.reward', 'Solarion je Werbung', 1, 100),
                    Field::int('game.ads.daily_limit', 'Höchstens so viele am Tag je Spieler', 1, 100),
                ],
            ],
            'shop' => [
                'title' => 'Shop',
                'fields' => [
                    Field::bool('game.shop.is_enabled', 'Der Shop ist geöffnet')->help('Öffnet erst, wenn Impressum, Steuer und eine Zahlungsart eingetragen sind.'),
                    Field::select('game.shop.tax', 'Umsatzsteuer', ['' => 'Noch nicht gewählt', 'small' => 'Kleinunternehmer (§ 19 UStG)', 'vat' => 'Preise enthalten Umsatzsteuer'])
                        ->optional()->help('Steht bei jedem Preis. Frag im Zweifel dein Finanzamt.'),
                    Field::int('game.shop.monthly_limit', 'Höchstens so viel Euro in 30 Tagen je Spieler', 0, 100000)->help('Schützt vor zu hohen Ausgaben. 0 = keine Grenze'),
                    ...collect(['handful' => 'Paket 1', 'pouch' => 'Paket 2', 'crate' => 'Paket 3', 'vault' => 'Paket 4', 'treasure' => 'Paket 5'])
                        ->flatMap(fn ($title, $key) => [
                            Field::int("game.shop.{$key}_solarion", "{$title}: Solarion", 0, 1000000)->help('0 = Paket ausblenden'),
                            Field::decimal("game.shop.{$key}_price", "{$title}: Preis in Euro", 0.5, 1000),
                        ])->all(),
                    static::secret('game.shop.stripe_secret', 'Stripe: geheimer Schlüssel', '/^(sk|rk)_(live|test)_\w+$/D',
                        'Stripe → „Entwickler“ → „API-Schlüssel“. Beginnt mit sk_live_. Mit sk_test_ siehst nur du als Administrator den Knopf.'),
                    static::secret('game.shop.stripe_webhook_secret', 'Stripe: Webhook-Geheimnis', '/^whsec_\w+$/D',
                        'Stripe → „Entwickler“ → „Webhooks“ → Endpunkt hinzufügen: '.route('shop_webhook', 'stripe').' mit den Ereignissen checkout.session.completed, checkout.session.async_payment_succeeded, charge.refunded und charge.dispute.created. Danach „Signaturgeheimnis“ kopieren.'),
                    Field::text('game.shop.paypal_client', 'PayPal: Client-ID')->optional()->help('developer.paypal.com → „Apps & Credentials“ → „Live“ → App anlegen.'),
                    static::secret('game.shop.paypal_secret', 'PayPal: Secret', '/^[\w-]+$/D','Steht direkt unter der Client-ID.'),
                    Field::text('game.shop.paypal_webhook', 'PayPal: Webhook-ID')->optional()
                        ->help('In derselben App unten „Add Webhook“: '.route('shop_webhook', 'paypal').' mit „Checkout order approved“, „Payment capture completed“, „Payment capture refunded“ und „Payment capture reversed“.'),
                    Field::bool('game.shop.paypal_is_test', 'PayPal: Testmodus (Sandbox)')->help('Nur du als Administrator siehst dann den Knopf.'),
                ],
            ],
            'sicherung' => [
                'title' => 'Datensicherung',
                'fields' => [
                    Field::bool('game.backup.is_enabled', 'Jeden Tag die Datenbank sichern'),
                    Field::int('game.backup.hour', 'Uhrzeit (Stunde)', 0, 23),
                    Field::int('game.backup.keep_days', 'Aufbewahrung in Tagen', 1, 60)->help('Steht auch in der Datenschutzerklärung.'),
                ],
            ],
            'server' => [
                'title' => 'Spielbetrieb',
                'fields' => [
                    Field::decimal('app.speed', 'Geschwindigkeit', 0.5, 1000)
                        ->help('Gilt für Bau, Forschung, Produktion, Abbau und Flotten. Laufende Vorgänge behalten ihre Zeit.'),
                    Field::int('app.sync_interval', 'Hintergrund-Abfrage (Sekunden)', 2, 300)
                        ->help('So oft fragt der Browser nach Änderungen. Kleiner = schneller, aber mehr Last.'),
                    Field::bool('auth.verify_email', 'Neue Spieler müssen ihre E-Mail-Adresse bestätigen')
                        ->help('Erst einschalten, wenn eine Test-E-Mail angekommen ist.'),
                ],
            ],
            'mail' => [
                'title' => 'E-Mail-Versand',
                'fields' => [
                    Field::select('mail.default', 'Versandart', static::MAILERS),
                    Field::text('mail.from.address', 'Absender-Adresse')->rules('email')
                        ->help('Sollte ein vorhandenes Postfach der Domain sein, sonst landen E-Mails im Spam.'),
                    Field::text('mail.from.name', 'Absender-Name', 100),
                    Field::text('mail.mailers.smtp.host', 'SMTP: Mail-Server')->optional()->rules('regex:/^[A-Za-z0-9.\-]+$/')
                        ->help('Bei Hostinger: smtp.hostinger.com'),
                    Field::int('mail.mailers.smtp.port', 'SMTP: Port', 1, 65535)->help('Bei Hostinger: 465'),
                    Field::text('mail.mailers.smtp.username', 'SMTP: Postfach')->optional(),
                    (new Field('password', 'mail.mailers.smtp.password', 'SMTP: Passwort des Postfachs'))->rules('string', 'max:255')->optional()
                        ->help('Wird verschlüsselt gespeichert. Leer = nicht ändern.'),
                    Field::int('game.announcement.mail_minute', 'Neuigkeiten: E-Mails pro Minute', 1, 60),
                    Field::int('game.announcement.mail_day', 'Neuigkeiten: E-Mails pro Tag', 1, 100000)
                        ->help('Jedes Postfach darf nur eine bestimmte Zahl am Tag verschicken. Der Rest folgt am nächsten Tag.'),
                ],
            ],
            'bots' => [
                'title' => 'Bots',
                'fields' => [
                    Field::bool('game.bot.is_enabled', 'Bots spielen')->help('Aus = alle Bots stehen still.'),
                    Field::bool('game.bot.is_visible', 'Bots kennzeichnen')->help('Spieler sehen dann im Profil und in der Rangliste, wer ein Bot ist.'),
                    Field::bool('game.bot.can_attack', 'Bots dürfen echte Spieler angreifen')
                        ->help('Bots greifen nur Spieler an, die mindestens halb so weit sind wie sie selbst. Schutzschilde gelten immer.'),
                    Field::int('game.bot.attack_cooldown', 'Ruhe nach einem Bot-Angriff (Sekunden)', 0, 31536000)
                        ->help('So lange greift kein Bot denselben Spieler noch einmal an. 86400 = ein Tag'),
                    Field::bool('game.bot.can_reply', 'Bots antworten auf Nachrichten')->help('Mit kurzen, vorbereiteten Sätzen.'),
                    Field::int('game.bot.interval', 'Zeit zwischen zwei Zügen (Sekunden)', 60, 86400)
                        ->help('Anfänger brauchen doppelt so lange, Profis halb so lange.'),
                ],
            ],
            'aufgaben' => [
                'title' => 'Aufgaben und Einführung',
                'fields' => [
                    Field::bool('game.task.is_tutorial_enabled', 'Einführung für neue Spieler')
                        ->help('Dreizehn Schritte vom ersten Gebäude bis zur Allianz, jeder mit Belohnung.'),
                    Field::bool('game.task.is_enabled', 'Tägliche Aufgaben und tägliche Belohnung')
                        ->help('Die Belohnung wächst mit jedem Tag in Folge. Alle sieben Tage gibt es eine Truhe mit Solarion und einem Serien-Schutz.'),
                    Field::bool('game.task.is_reminder_enabled', 'Abends an die tägliche Belohnung erinnern')
                        ->help('Nur Spieler mit einer laufenden Serie, die diese Push-Nachricht eingeschaltet haben. Höchstens einmal am Tag.'),
                    Field::int('game.task.reminder_hour', 'Uhrzeit der Erinnerung (Stunde)', 8, 21),
                    Field::bool('game.task.is_achievement_enabled', 'Erfolge und Titel'),
                    Field::decimal('game.task.reward_factor', 'Belohnungs-Faktor', 0, 1000)
                        ->help('Gilt für Energie und Erfahrung. 2 = doppelte Belohnung'),
                ],
            ],
            'teilen' => [
                'title' => 'Auswertung und geteilte Schlachten',
                'fields' => [
                    Field::bool('game.share.is_enabled', 'Spieler können Schlachten mit einem Link teilen')
                        ->help('Ausgeschaltet funktionieren auch die alten Links nicht mehr.'),
                    Field::bool('game.statistic.is_enabled', 'Spieltage und Spielzeit speichern')
                        ->help('Das brauchen die Übersicht, die Auswertung und der Anti-Cheat. Gespeichert werden je Tag Spielzeit, Stunden, Zahl der Aktionen und Art des Geräts, nach 100 Tagen wird das gelöscht.'),
                ],
            ],
            'vorschau' => [
                'title' => 'Kampf-Vorschau',
                'fields' => [
                    Field::bool('game.forecast.is_enabled', 'Vor einem Angriff zeigen, wie er wahrscheinlich ausgeht')
                        ->help('Die Vorschau kennt nur, was der Spieler selbst ausgespäht hat.'),
                    Field::int('game.forecast.max_hours', 'So viele Stunden gilt ein Spähbericht', 1, 720),
                    Field::int('game.forecast.uncertainty', 'Unsicherheit der Schätzung in Prozent', 0, 200)
                        ->help('Die Verteidigung kann um so viel höher sein, zum Beispiel durch Technologien des Gegners.'),
                ],
            ],
            'geschichte' => [
                'title' => 'Geschichte',
                'fields' => [
                    Field::bool('game.campaign.is_enabled', 'Spieler können die Geschichte spielen')
                        ->help('Fünf Kapitel mit Aufgaben und je einem Endgegner. Der Fortschritt bleibt auch nach dem Ausschalten erhalten.'),
                    Field::decimal('game.campaign.strength_factor', 'Stärke der Endgegner', 0.1, 100)
                        ->help('1 = passend zur Stufe des Spielers, 2 = doppelt so stark'),
                    Field::decimal('game.campaign.reward_factor', 'Belohnungs-Faktor', 0, 1000),
                    Field::int('game.campaign.boss_lifetime', 'So lange bleibt ein Endgegner (Sekunden)', 3600, 2592000)
                        ->help('Danach kann ihn der Spieler neu suchen.'),
                ],
            ],
            'urlaub' => [
                'title' => 'Urlaubsmodus',
                'fields' => [
                    Field::bool('game.vacation.is_enabled', 'Spieler können in den Urlaub gehen')
                        ->help('Ihre Planeten sind geschützt, dafür steht die Produktion still. Ein laufender Urlaub geht auch nach dem Ausschalten weiter.'),
                    Field::int('game.vacation.min_days', 'Kürzester Urlaub in Tagen', 1, 30),
                    Field::int('game.vacation.max_days', 'Längster Urlaub in Tagen', 1, 365),
                    Field::int('game.vacation.pause_days', 'Tage bis zum nächsten Urlaub', 0, 365)
                        ->help('Eine Pause verhindert, dass sich jemand immer nur versteckt.'),
                ],
            ],
            'kriege' => [
                'title' => 'Allianzkriege',
                'fields' => [
                    Field::bool('game.war.is_enabled', 'Allianzen können sich den Krieg erklären')
                        ->help('Nach dem Ausschalten zählen keine Punkte mehr. Laufende Kriege enden zur geplanten Zeit.'),
                    Field::int('game.war.warning_hours', 'Vorwarnzeit in Stunden', 0, 168)
                        ->help('So lange können sich beide Seiten vorbereiten, bevor Punkte zählen.'),
                    Field::int('game.war.days', 'Dauer eines Krieges in Tagen', 1, 30),
                    Field::int('game.war.pause_days', 'Frieden nach einem Krieg in Tagen', 0, 365),
                    Field::decimal('game.war.max_factor', 'So viel stärker darf der Angreifer höchstens sein', 1, 1000)
                        ->help('Verglichen werden die Stufen aller Mitglieder ohne Bots. 3 = höchstens dreimal so stark'),
                    Field::int('game.war.loot_rate', 'Beute in Prozent der Energie jedes Verlierers', 0, 50)
                        ->help('Neulinge, Urlauber und lange Abwesende verlieren nichts.'),
                    Field::int('game.war.loot_max', 'Höchste Beute je Stufe des Verlierers (Energie)', 0, 1000000),
                    Field::decimal('game.war.reward_factor', 'Belohnungs-Faktor', 0, 1000)
                        ->help('Die Belohnung bekommt jeder Kämpfer der Sieger zusätzlich zur Beute. 2 = doppelte Energie und Erfahrung'),
                ],
            ],
            'kommandanten' => [
                'title' => 'Kommandanten',
                'fields' => [
                    Field::bool('game.commander.is_enabled', 'Spieler können Kommandanten sammeln und mitschicken'),
                    Field::decimal('game.commander.trace_factor', 'Spuren-Faktor', 0, 1000)
                        ->help('Spuren gibt es für Besuche, Missionen, Expeditionen, Piraten und Bosse. 2 = doppelt so viele'),
                    Field::int('game.commander.rest_hours', 'Pause nach dem Verlust der ganzen Flotte in Stunden', 0, 168),
                ],
            ],
            'chat' => [
                'title' => 'Chat',
                'fields' => [
                    Field::bool('game.chat.is_enabled', 'Unten im Spiel gibt es die Konsole mit dem globalen Chat und dem Allianz-Chat'),
                    Field::int('game.chat.keep_days', 'Globale Nachrichten löschen nach (Tagen)', 1, 365),
                    Field::int('game.chat.translation_limit', 'Höchstens so viele Übersetzungen am Tag', 0, 100000)
                        ->help('Übersetzt wird nur mit den kostenlosen Diensten (Groq, Cloudflare, OpenRouter), die du bei „Schlachtberichte mit Sprach-KI“ eingetragen hast. 0 = keine Übersetzung.'),
                ],
            ],
            'meisterwerke' => [
                'title' => 'Meisterwerke',
                'fields' => [
                    Field::bool('game.masterwork.is_enabled', 'Gebäude lassen sich nach der höchsten Stufe zu Meisterwerken ausbauen')
                        ->help('Jedes Meisterwerk hat bis zu 5 Sterne. Fertige Sterne bleiben erhalten, wenn du es ausschaltest, wirken dann aber nicht.'),
                    Field::decimal('game.masterwork.bonus', 'Vorteil je Stern (Prozent)', 0, 50),
                    Field::decimal('game.masterwork.cost_factor', 'Kosten-Faktor', 0.01, 1000)
                        ->help('Der erste Stern kostet normal 10-mal so viel Energie wie Stufe 10, der fünfte 2500-mal. 2 = doppelt so teuer'),
                ],
            ],
            'planeten' => [
                'title' => 'Planeten gestalten',
                'fields' => [
                    Field::bool('game.focus.is_enabled', 'Jeder Planet kann Festung, Handelszentrum oder Forschungswelt werden'),
                    Field::int('game.focus.cost', 'Kosten für den ersten Planeten (Energie)', 0, 1000000000)
                        ->help('Der zweite Planet kostet doppelt so viel, der dritte dreimal so viel.'),
                    Field::int('game.focus.days', 'Wechsel erst wieder nach (Tage)', 0, 365),
                    Field::int('game.focus.defense', 'Festung: mehr Verteidigung (Prozent)', 0, 200),
                    Field::int('game.focus.storage', 'Handelszentrum: mehr Lager (Prozent)', 0, 200),
                    Field::int('game.focus.mining', 'Handelszentrum: mehr Abbau (Prozent)', 0, 200),
                    Field::int('game.focus.trade_time', 'Handelszentrum: Fracht zum Mutterschiff schneller (Prozent)', 0, 90),
                    Field::int('game.focus.energy', 'Forschungswelt: mehr Energie (Prozent)', 0, 200),
                    Field::int('game.focus.research', 'Forschungswelt: Forschung schneller (Prozent je Planet)', 0, 90),
                    Field::int('game.focus.research_limit', 'Alle Forschungswelten zusammen höchstens (Prozent)', 0, 90),
                    Field::bool('game.decor.is_enabled', 'Spieler können ihre Planeten mit Denkmälern, Lichtern und Flaggen schmücken')
                        ->help('Schmuck macht niemanden stärker.'),
                    Field::bool('game.visit.is_enabled', 'Spieler können fremde Planeten besuchen')
                        ->help('Genaue Stufen, Drohnen, Vorräte und die Verteidigung bleiben geheim.'),
                    Field::decimal('game.decor.price_factor', 'Schmuck: Preis-Faktor', 0.1, 100)
                        ->help('Die Preise liegen bei 3 bis 30 Solarion oder 50.000 bis 5.000.000 Energie. 2 = doppelt so teuer'),
                ],
            ],
            'offiziere' => [
                'title' => 'Offiziere',
                'fields' => [
                    Field::bool('game.officer.is_enabled', 'Spieler können Offiziere anheuern')
                        ->help('Neun Offiziere nehmen den Spielern Arbeit ab: Energie, Fracht, Bau, Werft, Wache, Forschung, Missionen, Handel und Verteilung. Sie arbeiten nur im Hauptspiel.'),
                    Field::bool('game.officer.has_trial', 'Kostenloser Probetag')
                        ->help('Jeder Spieler darf jeden Offizier einmal einen Tag lang kostenlos testen.'),
                    Field::decimal('game.officer.price_factor', 'Preis-Faktor', 0.1, 100)
                        ->help('1 Tag kostet 2 Solarion, 3 Tage 6, 7 Tage 12, 14 Tage 20 und 30 Tage 36. 2 = doppelt so teuer'),
                    Field::int('game.officer.interval', 'Sie arbeiten alle (Minuten)', 1, 1440),
                ],
            ],
            'lackierungen' => [
                'title' => 'Lackierungen',
                'fields' => [
                    Field::bool('game.skin.is_enabled', 'Spieler können Drohnen, Planeten und ihre Spielerkarte verschönern')
                        ->help('Lackierungen machen niemanden stärker.'),
                    Field::decimal('game.skin.price_factor', 'Preis-Faktor', 0.1, 100)
                        ->help('Die Preise liegen bei 5 bis 15 Solarion. 2 = doppelt so teuer'),
                ],
            ],
            'rueckkehr' => [
                'title' => 'Rückhol-Nachrichten',
                'fields' => [
                    Field::bool('game.return.is_enabled', 'Abwesende Spieler einladen, zurückzukommen')
                        ->help('E-Mails gehen nur an Spieler, die zugestimmt haben. Das Spiel fragt sie einmal, ändern können sie es in ihren Einstellungen und über den Abmeldelink. Push-Nachrichten bekommt, wer sie dafür eingeschaltet hat.'),
                    Field::int('game.return.first_days', 'Erste Nachricht nach (Tage)', 2, 365),
                    Field::int('game.return.second_days', 'Zweite und letzte Nachricht nach (Tage)', 4, 730),
                    Field::int('game.return.solarion', 'Solarion im Geschenk', 0, 1000)
                        ->help('Bei der zweiten Nachricht doppelt so viel. Dazu gibt es Energie, je nach Level.'),
                ],
            ],
            'titan' => [
                'title' => 'Event-Abend mit dem Titan',
                'fields' => [
                    Field::bool('game.titan.is_enabled', 'Jede Woche greift ein Titan an')
                        ->help('Alle kämpfen gemeinsam. Vorher gibt es einen Countdown und eine Push-Nachricht. Sofort starten kannst du ihn unter „Werkzeuge“.'),
                    Field::select('game.titan.day', 'Wochentag', ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag']),
                    Field::int('game.titan.hour', 'Beginn (Uhr)', 0, 23),
                    Field::int('game.titan.duration', 'Dauer (Minuten)', 10, 1440),
                    Field::decimal('game.titan.strength_factor', 'Stärke-Faktor', 0.01, 1000)
                        ->help('Die Stärke richtet sich nach den aktiven Spielern. Nach einem Sieg wird der nächste Titan stärker, nach einer Niederlage schwächer.'),
                    Field::decimal('game.titan.reward_factor', 'Belohnungs-Faktor', 0, 1000),
                ],
            ],
            'gebiete' => [
                'title' => 'Allianz-Gebiete',
                'fields' => [
                    Field::bool('game.territory.is_enabled', 'Allianzen beherrschen Gebiete auf der Sternenkarte')
                        ->help('Wer in einem Feld die meisten Planeten hat, dem gehört es. Gezählt wird alle fünf Minuten.'),
                    Field::int('game.territory.bonus', 'Bonus im eigenen Gebiet (Prozent)', 0, 100)->help('Für Abbau und Energie der Mitglieder.'),
                    Field::int('game.territory.minimum', 'So viele Punkte braucht ein Gebiet mindestens', 1, 1000)
                        ->help('Ein Planet zählt einen Punkt, ein Heimatplanet zwei.'),
                ],
            ],
            'pass' => [
                'title' => 'Galaxie-Pass',
                'fields' => [
                    Field::bool('game.pass.is_enabled', 'Es läuft immer ein Galaxie-Pass')
                        ->help('Tägliche Aufgaben bringen Punkte, die Stufen schalten neues Aussehen frei. Niemand wird dadurch stärker.'),
                    Field::int('game.pass.days', 'Dauer (Tage)', 7, 180)->help('Er endet immer an einem Montag. Änderungen gelten ab dem nächsten Pass.'),
                    Field::int('game.pass.price', 'Preis der Gold-Reihe (Solarion)', 1, 10000)->help('Gilt ab dem nächsten Pass.'),
                    Field::int('game.pass.stage_points', 'Punkte je Stufe', 1, 10000)
                        ->help('Es gibt acht Stufen, und ein Spieler schafft höchstens 100 Punkte am Tag. Gilt ab dem nächsten Pass.'),
                ],
            ],
            'freunde' => [
                'title' => 'Freundesliste',
                'fields' => [
                    Field::bool('game.friend.is_enabled', 'Spieler können Freunde hinzufügen'),
                    Field::int('game.friend.limit', 'Freunde je Spieler', 1, 500)
                        ->help('Offene Anfragen, die jemand gestellt hat, zählen mit.'),
                    Field::bool('game.friend.can_help', 'Freunde helfen sich wie eine Allianz')
                        ->help('Sie sehen ihre Flotten, können sich beschützen, beliefern und gemeinsam angreifen, aber nicht bekämpfen.'),
                    Field::bool('game.friend.has_gifts', 'Freunde können sich täglich etwas schenken'),
                    Field::int('game.friend.gift_energy', 'Energie je Geschenk und Stufe des Spielers', 0, 100000),
                    Field::int('game.friend.gift_limit', 'Geschenke, die ein Spieler am Tag auspacken kann', 0, 500),
                ],
            ],
            'einladungen' => [
                'title' => 'Freunde einladen',
                'fields' => [
                    Field::bool('game.referral.is_enabled', 'Spieler können Freunde einladen'),
                    Field::int('game.referral.gift_energy', 'Startgeschenk für den Freund (Energie)', 0, 1000000)
                        ->help('Kommt zur normalen Start-Energie dazu.'),
                    Field::int('game.referral.gift_solarion', 'Startgeschenk für den Freund (Solarion)', 0, 1000),
                    Field::decimal('game.referral.reward_factor', 'Belohnungs-Faktor', 0, 1000)
                        ->help('Die Belohnung gibt es erst, wenn der Freund Stufe 3, 7 und 15 erreicht. 2 = doppelte Energie und Erfahrung'),
                    Field::int('game.referral.limit', 'Höchstzahl der Freunde je Spieler', 1, 10000)
                        ->help('Eine Grenze verhindert, dass sich Spieler mit Zweitkonten beschenken.'),
                ],
            ],
            'zeitung' => [
                'title' => 'Galaktische Zeitung und Discord',
                'fields' => [
                    Field::bool('game.news.is_enabled', 'Die Zeitung schreibt neue Artikel'),
                    Field::bool('game.news.is_public', 'Die neuesten Artikel stehen auf der Anmeldeseite')
                        ->help('Dort sieht sie jeder, auch ohne Konto.'),
                    Field::int('game.news.min_losses', 'Nötige Verluste für einen Artikel über eine Schlacht', 1, 1000000000)
                        ->help('Einheiten beider Seiten zusammen. Schlachten zwischen zwei Bots brauchen fünfmal so viele.'),
                    Field::int('game.news.keep_days', 'So viele Tage bleiben Artikel stehen', 1, 3650),
                    Field::bool('game.news.is_discord_enabled', 'Neue Artikel auch in deinen Discord-Kanal schreiben'),
                    (new Field('password', 'game.news.discord_url', 'Discord: Webhook-Adresse'))->rules('string', 'regex:'.DiscordManager::PATTERN)->optional()
                        ->help('In Discord: Kanal bearbeiten → Integrationen → Webhooks → Neuer Webhook → URL kopieren. Wird verschlüsselt gespeichert. Leer = nicht ändern.'),
                ],
            ],
            'push' => [
                'title' => 'App und Push-Nachrichten',
                'fields' => [
                    Field::bool('game.push.is_enabled', 'Spieler können Push-Nachrichten einschalten')
                        ->help('Der Cronjob verschickt sie jede Minute über die Dienste von Google, Apple, Mozilla und Microsoft. Der Inhalt ist verschlüsselt, nur das Gerät des Spielers kann ihn lesen.'),
                ],
            ],
            'schlachtberichte' => [
                'title' => 'Schlachtberichte mit Sprach-KI',
                'note' => app(StoryManager::class)->problem(),
                'fields' => [
                    Field::bool('game.story.is_enabled', 'Eine Sprach-KI erzählt die Schlachten im Logbuch')
                        ->help('Der Cronjob schreibt die Texte im Hintergrund auf Deutsch und Englisch. Ausgeschaltet gelten nur die eingebauten Texte.'),
                    ...$this->storyFields('groq', 'Kostenlos. Beginnt mit „gsk_“.'),
                    ...$this->storyFields('cloudflare', 'Kostenlos. Braucht auch die Konto-ID.'),
                    Field::text('game.story.cloudflare_account', 'Cloudflare: Konto-ID', 32)->rules('regex:/^[a-f0-9]{32}$/D')->optional()
                        ->help('Heißt bei Cloudflare „Account ID“ und steht auf derselben Seite wie der Schlüssel.'),
                    ...$this->storyFields('openrouter', 'Kostenlos. Beginnt mit „sk-or-v1-“.'),
                    ...$this->storyFields('anthropic', 'Kostet Geld und ist nicht nötig. Beginnt mit „sk-ant-“.'),
                    Field::int('game.story.daily_limit', 'Höchstzahl der Texte am Tag', 1, 10000)
                        ->help('Je Galaxie. Jeder beteiligte Spieler bekommt seinen eigenen Text, Bots und Spähflüge bekommen keinen. Übertragen werden die Angaben des Berichts mit Spieler- und Planetennamen, keine E-Mail-Adressen.'),
                ],
            ],
            'fairness' => [
                'title' => 'Fairness',
                'fields' => [
                    Field::int('game.fairness.protection_days', 'Neulingsschutz (Tage)', 0, 365)
                        ->help('Neue Spieler können so lange nicht angegriffen werden. Greifen sie selbst jemanden an, endet der Schutz. 0 = aus. Gilt für alle, die ab jetzt beginnen.'),
                    Field::int('game.fairness.protection_level', 'Der Neulingsschutz endet mit Stufe', 1, 1000),
                    Field::decimal('game.fairness.level_ratio', 'Schutz vor Stärkeren: Stufen-Verhältnis', 0, 1000)
                        ->help('2 = niemand kann Spieler angreifen, die weniger als die halbe Stufe haben. 0 = aus. Bots sind davon ausgenommen.'),
                    Field::bool('game.fairness.is_bounty_enabled', 'Kopfgeld auf übermächtige Spieler'),
                    Field::int('game.fairness.bounty_level', 'Kopfgeld ab Stufe', 1, 1000),
                    Field::decimal('game.fairness.bounty_ratio', 'Kopfgeld ab diesem Vielfachen der durchschnittlichen Stufe', 1, 1000),
                    Field::int('game.fairness.bounty_daily', 'Kopfgeld je Stufe und Tag (Energie)', 0, 1000000),
                    Field::int('game.fairness.bounty_days', 'Höchstens so viele Tage ansammeln', 1, 1000),
                    Field::bool('game.fairness.is_upkeep_enabled', 'Unterhalt für große Flotten'),
                    Field::int('game.fairness.upkeep_free', 'Flottengröße ohne Unterhalt', 0, 1000000000)
                        ->help('Gezählt wird der Platz aller Einheiten, zum Beispiel braucht ein leichter Jäger 1 Platz.'),
                    Field::decimal('game.fairness.upkeep_rate', 'Energie pro Stunde für jeden Platz darüber', 0, 1000),
                    Field::decimal('game.fairness.upkeep_max', 'Höchster Anteil an der Energie-Produktion', 0, 1)
                        ->help('0,5 = mindestens die Hälfte der Produktion bleibt immer übrig.'),
                ],
            ],
            'technologien' => [
                'title' => 'Technologien',
                'fields' => [
                    Field::bool('game.technology.is_enabled', 'Technologien können erforscht werden')
                        ->help('Schon erforschte Stufen wirken weiter, auch wenn dieser Schalter aus ist.'),
                    Field::decimal('game.technology.cost_factor', 'Kosten-Faktor', 0, 1000)->help('2 = doppelt so teuer'),
                    Field::decimal('game.technology.time_factor', 'Zeit-Faktor', 0, 1000)->help('0,5 = halb so lange'),
                    Field::int('game.technology.path_level', 'Nötige Stufen in den Grundlagen für die Wahl des Pfades', 0, 30),
                    Field::int('game.technology.change_cost', 'Kosten für einen Wechsel des Pfades (Solarion)', 0, 1000000)
                        ->help('Die erste Wahl ist kostenlos.'),
                ],
            ],
            'ereignisse' => [
                'title' => 'Galaxie-Ereignisse',
                'fields' => [
                    Field::bool('game.event.is_enabled', 'Ereignisse starten von selbst')
                        ->help('Eigene Ereignisse legst du links unter „Ereignisse“ an. Das geht auch, wenn dieser Schalter aus ist.'),
                    Field::int('game.event.interval', 'Pause zwischen zwei Ereignissen (Sekunden)', 0, 31536000)->help('172800 = zwei Tage'),
                    Field::int('game.event.duration', 'Dauer (Sekunden)', 600, 2592000)->help('86400 = ein Tag'),
                    Field::int('game.event.bonus', 'Bonus in Prozent', 1, 900)->help('50 = anderthalbmal so viel, 100 = doppelt so viel'),
                    Field::int('game.event.eclipse_days', 'Tage zwischen zwei Mondfinsternissen', 0, 365)
                        ->help('0 = keine von selbst. Sie wird mindestens einen Tag vorher angekündigt und beginnt um 18 Uhr.'),
                    Field::int('game.event.eclipse_duration', 'Dauer der Mondfinsternis (Sekunden)', 600, 2592000)->help('21600 = sechs Stunden'),
                    Field::int('game.event.eclipse_bonus', 'Stärke der Monde während der Finsternis (Prozent mehr)', 1, 900)->help('100 = doppelt so stark'),
                ],
            ],
            'allianzen' => [
                'title' => 'Allianzen',
                'fields' => [
                    Field::int('game.alliance.cost', 'Energie für die Gründung', 0, 4000000000),
                    Field::int('game.alliance.member_limit', 'Höchstzahl der Mitglieder', 1, 1000),
                    Field::bool('game.alliance.can_help', 'Mitglieder dürfen sich Einheiten und Rohstoffe schicken'),
                    Field::bool('game.alliance.can_send_energy', 'Mitglieder dürfen sich Energie schicken und die Allianz-Kasse benutzen'),
                    Field::int('game.alliance.energy_per_level', 'So viel Energie darf ein Spieler am Tag bekommen (je Stufe)', 0, 1000000000),
                    Field::int('game.alliance.trust_hours', 'Neue Mitglieder warten mit Energie (Stunden)', 0, 8760)->help('Schützt vor Zweitkonten.'),
                    Field::bool('game.alliance.can_station', 'Mitglieder dürfen Schutzflotten bei Verbündeten stationieren'),
                    Field::int('game.alliance.station_limit', 'Höchstens so viele Schutzflotten je Spieler', 1, 1000),
                    Field::bool('game.alliance.can_shield', 'Mitglieder dürfen Verbündeten einen Schild schenken'),
                    Field::int('game.alliance.alert_cost', 'Kosten für den Allianz-Alarm (Energie je Mitglied)', 0, 4000000000),
                    Field::int('game.alliance.alert_bonus', 'Mehr Verteidigung beim Allianz-Alarm (Prozent)', 0, 500),
                    Field::int('game.alliance.alert_hours', 'Dauer des Allianz-Alarms (Stunden)', 1, 720),
                    Field::bool('game.bot.can_join_alliance', 'Bots nehmen Einladungen an'),
                ],
            ],
            'bilder' => [
                'title' => 'Profilbilder und Logos',
                'fields' => [
                    Field::bool('game.picture.can_upload', 'Spieler dürfen eigene Bilder hochladen')
                        ->help('Ist es aus, gibt es nur die Bilder des Spiels. Schon hochgeladene Bilder bleiben. Unpassende Bilder entfernst du im Profil des Spielers im Spiel.'),
                ],
            ],
            'anticheat' => [
                'title' => 'Anti-Cheat',
                'fields' => [
                    Field::bool('game.watch.is_enabled', 'Auffällige Spieler erkennen')->help('Sammelt Hinweise und benachrichtigt dich. Gesperrt wird nie von selbst.'),
                    Field::int('game.watch.limit', 'Ab so vielen Punkten bekommst du eine Nachricht', 30, 500)->help('60 ist ein guter Wert. Kleiner = mehr Nachrichten, auch falsche.'),
                    Field::int('game.watch.max_actions', 'So viele Aktionen in 20 Sekunden sind zu schnell', 10, 1000),
                    Field::int('game.watch.max_hours', 'In so vielen Stunden eines Tages darf jemand spielen', 12, 24),
                    Field::int('game.watch.gift_limit', 'Ab diesem Wert fällt einseitige Hilfe in 7 Tagen auf (Energie)', 1, 4000000000),
                ],
            ],
            'gegner' => [
                'title' => 'Piraten und Bosse',
                'fields' => [
                    Field::bool('game.enemy.is_pirate_enabled', 'Piraten tauchen auf'),
                    Field::int('game.enemy.pirate_interval', 'Zeit zwischen zwei Piratennestern (Sekunden)', 60, 31536000)
                        ->help('Je Spieler. 14400 = vier Stunden'),
                    Field::int('game.enemy.pirate_limit', 'Höchstzahl der Piratennester je Spieler', 1, 100),
                    Field::int('game.enemy.pirate_lifetime', 'Piraten verschwinden nach (Sekunden)', 600, 31536000),
                    Field::bool('game.enemy.is_boss_enabled', 'Allianzen können Weltraum-Bosse rufen'),
                    Field::int('game.enemy.boss_cooldown', 'Zeit zwischen zwei Bossen (Sekunden)', 0, 31536000)
                        ->help('Je Allianz. 86400 = ein Tag'),
                    Field::int('game.enemy.boss_lifetime', 'Bosse verschwinden nach (Sekunden)', 600, 31536000),
                    Field::decimal('game.enemy.strength_factor', 'Stärke-Faktor', 0.01, 1000)
                        ->help('Gilt für neue Gegner. 2 = doppelt so stark, bei gleicher Belohnung'),
                    Field::decimal('game.enemy.reward_factor', 'Belohnungs-Faktor', 0, 1000)
                        ->help('Gilt für neue Gegner. 2 = doppelte Energie und Erfahrung'),
                    Field::bool('game.bot.can_fight_boss', 'Bots kämpfen gegen den Boss ihrer Allianz mit'),
                ],
            ],
            'markt' => [
                'title' => 'Marktplatz',
                'fields' => [
                    Field::bool('game.market.is_enabled', 'Marktplatz ist geöffnet')
                        ->help('Geschlossen kann niemand kaufen oder verkaufen. Eigene Angebote lassen sich weiter zurückziehen'),
                    Field::decimal('game.market.fee', 'Gebühr für den Verkäufer', 0, 1)->help('0,05 = 5 % des Preises'),
                    Field::decimal('game.market.min_factor', 'Kleinster Preis', 0, 1000)
                        ->help('Faktor auf den Wert der Ware (Umwandeln oder Produktion). Ein Mindestpreis verhindert, dass sich Spieler mit Zweitkonten beschenken'),
                    Field::decimal('game.market.max_factor', 'Größter Preis', 0, 100000)->help('Faktor auf den Wert der Ware'),
                    Field::int('game.market.offer_limit', 'Angebote je Spieler', 1, 1000),
                    Field::int('game.market.lifetime', 'Angebote laufen ab nach (Sekunden)', 600, 31536000)->help('259200 = drei Tage'),
                    Field::bool('game.market.has_delivery', 'Gekaufte Ware wird mit Frachtern geliefert')
                        ->help('Die Frachter fliegen sichtbar durchs All und können überfallen oder begleitet werden. Ausgeschaltet ist die Ware sofort da.'),
                    Field::int('game.market.max_delivery_time', 'Längste Lieferzeit (Sekunden)', 1, 31536000)->help('14400 = vier Stunden'),
                    Field::bool('game.bot.can_trade', 'Bots kaufen und verkaufen'),
                ],
            ],
            'auftraege' => [
                'title' => 'Söldner-Börse',
                'fields' => [
                    Field::bool('game.contract.is_enabled', 'Söldner-Börse ist geöffnet')
                        ->help('Geschlossen gibt es keine neuen Aufträge und Lieferungen. Eigene Aufträge lassen sich weiter zurückziehen.'),
                    Field::int('game.contract.limit', 'Aufträge je Spieler', 1, 1000),
                    Field::int('game.contract.lifetime', 'Aufträge laufen ab nach (Sekunden)', 600, 31536000)->help('259200 = drei Tage'),
                    Field::int('game.contract.scout_min', 'Kleinster Lohn für einen Spähauftrag', 1, 1000000000),
                    Field::int('game.contract.scout_max', 'Größter Lohn für einen Spähauftrag', 1, 1000000000)
                        ->help('Eine Grenze verhindert, dass sich Spieler mit Zweitkonten Energie schenken.'),
                    Field::int('game.contract.escort_min', 'Kleinster Lohn für Begleitschutz', 1, 1000000000),
                    Field::int('game.contract.escort_max', 'Größter Lohn für Begleitschutz', 1, 1000000000),
                    Field::int('game.contract.bounty_max', 'Höchstes Kopfgeld je Stufe des Gesuchten', 0, 1000000000)
                        ->help('Gilt für Kopfgelder, die Spieler aussetzen. 0 = Spieler können kein Kopfgeld aussetzen.'),
                ],
            ],
            'konvois' => [
                'title' => 'Konvois und Flottenkämpfe',
                'fields' => [
                    Field::bool('game.convoy.is_enabled', 'Flotten können im All abgefangen und begleitet werden')
                        ->help('Ausgeschaltet bleiben die Flotten auf der Karte sichtbar. Wer schon unterwegs ist, kehrt am Treffpunkt um.'),
                    Field::int('game.convoy.loot_share', 'Höchste Beute je Überfall in Prozent der Ladung', 0, 100)
                        ->help('Der Rest entkommt mit den übrigen Transportern.'),
                    Field::bool('game.group.is_enabled', 'Spieler können Planeten im Verband angreifen'),
                    Field::int('game.group.limit', 'Flotten, die sich einem Angriff anschließen können', 1, 50),
                    Field::int('game.group.wait', 'So lange wartet ein Angriff auf langsamere Flotten (Sekunden)', 0, 86400)
                        ->help('Gilt je Angriff für alle zusammen. 0 = nur wer rechtzeitig ankommt, kann mitmachen.'),
                ],
            ],
            'sensoren' => [
                'title' => 'Sensoren',
                'fields' => [
                    Field::bool('game.sensor.is_enabled', 'Fremde Flotten sind nur in Reichweite der Sensoren sichtbar')
                        ->help('Ausgeschaltet sieht jeder alle Flotten der Galaxie. Vor Angriffen wird immer gewarnt.'),
                    Field::int('game.sensor.base_range', 'Reichweite ohne Sensorturm', 0, 200000)
                        ->help('In Punkten der Sternenkarte. Benachbarte Planeten sind etwa 1000 bis 2000 voneinander entfernt.'),
                    Field::int('game.sensor.level_range', 'Zusätzliche Reichweite je Stufe des Sensorturms', 0, 200000),
                    Field::int('game.sensor.drone_range', 'Zusätzliche Reichweite je Wächterdrohne', 0, 200000),
                    Field::int('game.sensor.max_drones', 'So viele Wächterdrohnen zählen je Planet', 0, 1000),
                ],
            ],
            'spionage' => [
                'title' => 'Drohnenwerkstatt und Horchposten',
                'fields' => [
                    Field::bool('game.design.is_enabled', 'Spieler können ihre Drohnen mit Modulen ausrüsten')
                        ->help('Ausgeschaltet wirken auch eingebaute Module nicht.'),
                    Field::int('game.design.cost', 'Energie für das Modul im ersten Platz', 0, 1000000000)
                        ->help('Der zweite Platz kostet das Doppelte, der dritte das Dreifache.'),
                    Field::int('game.design.cooldown', 'Pause zwischen zwei Umbauten derselben Drohne (Sekunden)', 0, 31536000),
                    Field::bool('game.espionage.is_enabled', 'Späher können Horchposten verstecken'),
                    Field::int('game.espionage.cost', 'Energie für einen Horchposten', 0, 1000000000),
                    Field::int('game.espionage.max_count', 'Horchposten je Spieler', 1, 100),
                    Field::int('game.espionage.interval', 'Zeit zwischen zwei Berichten (Sekunden)', 60, 31536000),
                    Field::int('game.espionage.duration', 'Laufzeit eines Horchpostens (Sekunden)', 60, 31536000),
                    Field::int('game.espionage.check_cost', 'Energie für die Echtheitsprüfung eines Berichts', 0, 1000000000),
                    Field::int('game.espionage.sweep_cost', 'Energie für die Suche nach Horchposten je Planet', 0, 1000000000),
                    Field::int('game.espionage.sweep_cooldown', 'Pause zwischen zwei Suchen (Sekunden)', 0, 31536000),
                ],
            ],
            'saisons' => [
                'title' => 'Saisons',
                'fields' => [
                    Field::bool('game.season.is_enabled', 'Neue Saisons beginnen von selbst')
                        ->help('Eine laufende Saison geht auch ausgeschaltet normal zu Ende.'),
                    Field::decimal('game.season.speed', 'Tempo gegenüber dem Hauptspiel', 1, 100)
                        ->help('4 = viermal so schnell. Alle Werte hier gelten für die nächste geplante Saison.'),
                    Field::int('game.season.duration', 'Dauer einer Saison (Sekunden)', 3600, 31536000),
                    Field::int('game.season.pause', 'Pause bis zur nächsten Saison (Sekunden)', 0, 31536000),
                    Field::int('game.season.size', 'Größe der Galaxie (Prozent des Hauptspiels)', 2, 100),
                    Field::int('game.season.bot_count', 'Bots in der Saison', 0, 50),
                    Field::int('game.season.artifact_after', 'Das Artefakt erscheint nach (Prozent der Dauer)', 1, 99),
                    Field::int('game.season.hold_time', 'So lange muss man das Artefakt halten (Sekunden)', 600, 31536000),
                    Field::decimal('game.season.reward_factor', 'Belohnungen', 0, 1000)
                        ->help('1 = normal, 2 = doppelt so viel'),
                ],
            ],
            'turniere' => [
                'title' => 'Wochen-Turniere',
                'fields' => [
                    Field::bool('game.tournament.is_enabled', 'Jede Woche beginnt von selbst ein Turnier')
                        ->help('Ein laufendes Turnier geht auch ausgeschaltet normal zu Ende.'),
                    Field::decimal('game.tournament.reward_factor', 'Belohnungen', 0, 1000)
                        ->help('1 = normal, 2 = doppelt so viel'),
                ],
            ],
            'herzen' => [
                'title' => 'Schönster Planet',
                'fields' => [
                    Field::bool('game.beauty.is_enabled', 'Besucher können Planeten ein Herz geben')
                        ->help('Jeden Montag gewinnen die drei schönsten Planeten 10, 6 und 3 Solarion. Dafür müssen Spieler fremde Planeten besuchen dürfen.'),
                    Field::int('game.beauty.hearts', 'So viele Herzen kann jeder in einer Woche geben', 1, 100),
                    Field::decimal('game.beauty.reward_factor', 'Belohnungen', 0, 1000)
                        ->help('1 = normal, 2 = doppelt so viel'),
                ],
            ],
            'monde' => [
                'title' => 'Monde',
                'fields' => [
                    Field::bool('game.moon.is_enabled', 'Planeten können Monde haben')
                        ->help('Ausgeschaltet verschwinden sie von der Sternenkarte, wirken nicht mehr, und die Wachen fliegen nach Hause.'),
                    Field::int('game.moon.chance_value', 'Zerstörter Wert für 1 Prozent Chance auf einen Mond (Energie)', 1, 4000000000)
                        ->help('Nach jeder großen Schlacht um einen Planeten können die Trümmer einen Mond bilden.'),
                    Field::int('game.moon.max_chance', 'Höchste Chance auf einen Mond in Prozent', 0, 100),
                    Field::int('game.moon.max_per_player', 'So viele Monde darf ein Spieler besitzen', 1, 100),
                    Field::int('game.moon.defense', 'Verteidigung eines Mondes ohne Mondfestung', 0, 1000000000)
                        ->help('Jede Stufe der Mondfestung verteidigt ihn 80 % stärker.'),
                    Field::decimal('game.moon.cost_factor', 'Kosten der Mondgebäude', 0.01, 1000)
                        ->help('1 = normal, 2 = doppelt so teuer'),
                    Field::int('game.moon.protection', 'Schutz nach der Eroberung (Sekunden)', 0, 31536000),
                ],
            ],
            'grossprojekte' => [
                'title' => 'Großbauten, Schwarm und Rat',
                'fields' => [
                    Field::bool('game.megastructure.is_enabled', 'Allianzen können Großbauten errichten')
                        ->help('Ausgeschaltet wirken auch die fertigen Stufen nicht. Danach unter „Werkzeuge“ alles neu berechnen.'),
                    Field::decimal('game.megastructure.cost_factor', 'Kosten der Großbauten', 0.01, 1000)
                        ->help('1 = normal, 2 = doppelt so teuer'),
                    Field::bool('game.megastructure.has_sieges', 'Großbauten stehen im All und können angegriffen werden')
                        ->help('Ausgeschaltet verschwinden sie von der Sternenkarte, und die Wachen fliegen nach Hause.'),
                    Field::int('game.megastructure.defense', 'Verteidigung eines Großbaus der Stufe 1', 0, 1000000000)
                        ->help('Jede weitere Stufe verteidigt sich 80 % stärker.'),
                    Field::int('game.megastructure.siege_damage', 'Schaden je verlorener Verteidigung in Prozent', 1, 100)
                        ->help('Fällt der Zustand auf 0, verliert der Großbau eine Stufe.'),
                    Field::int('game.megastructure.loot_share', 'Beute der Angreifer in Prozent der Stufenkosten', 0, 100),
                    Field::int('game.megastructure.protection', 'Schutz nach einem Angriff (Sekunden)', 0, 31536000),
                    Field::bool('game.invasion.is_enabled', 'Der Schwarm greift an'),
                    Field::int('game.invasion.interval', 'Pause zwischen zwei Invasionen (Sekunden)', 60, 31536000),
                    Field::int('game.invasion.duration', 'Dauer einer Invasion (Sekunden)', 600, 31536000),
                    Field::int('game.invasion.nest_count', 'Nester je aktivem Spieler', 1, 10)
                        ->help('Insgesamt höchstens 40.'),
                    Field::int('game.invasion.blueprint_chance', 'Chance auf einen seltenen Bauplan nach einem Sieg in Prozent', 0, 100)
                        ->help('Die beste Allianz hat die doppelte Chance.'),
                    Field::int('game.invasion.mining_penalty', 'Weniger Rohstoffabbau in der Nähe eines Nests in Prozent', 0, 100),
                    Field::decimal('game.invasion.reward_factor', 'Energie je Schadenspunkt nach einem Sieg', 0, 1000),
                    Field::bool('game.council.is_enabled', 'Der Galaktische Rat stimmt über Gesetze ab'),
                    Field::int('game.council.min_members', 'Mitglieder, ab denen eine Allianz im Rat sitzt', 1, 100),
                    Field::int('game.council.voting_time', 'Dauer der Abstimmung (Sekunden)', 60, 31536000),
                    Field::int('game.council.law_time', 'So lange gilt ein Gesetz (Sekunden)', 60, 31536000),
                    Field::int('game.council.core_radius', 'Größe des Kernsektors', 0, 65536)
                        ->help('Entfernung von der Mitte der Galaxie. Hier gilt der Waffenstillstand, wenn der Rat ihn beschließt.'),
                ],
            ],
            'entdecken' => [
                'title' => 'Entdecken',
                'fields' => [
                    Field::bool('game.discovery.is_enabled', 'Planetentypen, Sektoren, Wurmlöcher und Trümmerfelder sind aktiv')
                        ->help('Änderungen an den Boni gelten nach etwa einer Minute.'),
                    Field::int('game.discovery.world_bonus', 'Bonus der Planetentypen in Prozent', 0, 500),
                    Field::int('game.discovery.sector_bonus', 'Bonus in Asteroidenfeldern und bei Pulsaren in Prozent', 0, 500),
                    Field::int('game.discovery.nebula_penalty', 'Schwächere Verteidigung im Nebel in Prozent', 0, 90),
                    Field::int('game.discovery.wormhole_count', 'Wurmlöcher gleichzeitig', 0, 20),
                    Field::int('game.discovery.wormhole_interval', 'Abstand zwischen zwei neuen Wurmlöchern (Sekunden)', 60, 31536000)
                        ->help('Jedes Wurmloch bleibt 24 bis 48 Stunden offen.'),
                    Field::int('game.discovery.wreck_interval', 'Abstand treibender Wracks je Spieler (Sekunden)', 600, 31536000),
                    Field::int('game.discovery.wreck_lifetime', 'Lebensdauer eines Trümmerfelds (Sekunden)', 600, 31536000),
                    Field::int('game.discovery.wreck_min_value', 'Trümmerfeld ab diesem zerstörten Wert (Energie)', 1, 4000000000),
                    Field::int('game.discovery.wreck_share', 'Rohstoffe im Trümmerfeld in Prozent des zerstörten Werts', 0, 100),
                    Field::int('game.discovery.asteroid_count', 'Asteroiden je Asteroidenfeld', 0, 20)->help('Nur Bergbaudrohnen können sie abbauen.'),
                ],
            ],
            'regeln' => [
                'title' => 'Spielregeln',
                'fields' => [
                    Field::int('game.user.start_energy', 'Startenergie neuer Spieler', 0, 4000000000),
                    Field::int('game.user.start_solarion', 'Start-Solarion neuer Spieler', 0, 1000000),
                    Field::decimal('game.user.level_factor', 'Stufen-Faktor', 0.0001, 10)
                        ->help('Stufe = Faktor × Wurzel der Erfahrung + 1'),
                    Field::int('game.user.capital_change_cooldown', 'Sperre nach Wechsel des Hauptplaneten (Sekunden)', 0, 31536000),
                    Field::int('game.planet.settler_count', 'Siedler für eine Besetzung', 1, 100000),
                    Field::int('game.planet.penalty_step', 'Umkreis des Hauptplaneten ohne Strafe', 0, 131072),
                    Field::decimal('game.planet.penalty_rate', 'Nötiger Anteil der Planeten im Umkreis', 0, 1)
                        ->help('Liegen weniger Planeten im Umkreis, werden Bauten und Einheiten teurer. 0 = keine Strafe'),
                    Field::int('game.movement.time_offset', 'Flugzeit-Faktor', 1, 1000000)->help('Größer = langsamere Flotten'),
                    Field::int('game.upgrade.solarion_count', 'Solarion für „Alles ausbauen“', 0, 1000000),
                    Field::int('game.shield.solarion_count', 'Solarion für einen Schutzschild', 0, 1000000),
                    Field::int('game.shield.expiration_time', 'Dauer des Schutzschilds (Sekunden)', 1, 31536000),
                    Field::int('game.shield.start_expiration_time', 'Anfängerschutz (Sekunden)', 1, 31536000),
                    Field::decimal('game.mission.min_capacity', 'Mission: kleinster Anteil am Lager', 0.001, 100),
                    Field::decimal('game.mission.max_capacity', 'Mission: größter Anteil am Lager', 0.001, 100),
                    Field::decimal('game.mission.energy_bonus', 'Mission: Energie-Faktor', 0, 1000),
                    Field::decimal('game.mission.experience_bonus', 'Mission: Erfahrungs-Faktor', 0, 1000),
                    Field::int('game.mission.expiration_time', 'Mission: Dauer (Sekunden)', 60, 31536000),
                    Field::decimal('game.expedition.min_supply', 'Expedition: kleinster Anteil der Einheiten', 0.0001, 100),
                    Field::decimal('game.expedition.max_supply', 'Expedition: größter Anteil der Einheiten', 0.0001, 100),
                    Field::int('game.expedition.solarion_count', 'Expedition: Solarion', 0, 1000000),
                    Field::decimal('game.expedition.experience_bonus', 'Expedition: Erfahrungs-Faktor', 0, 1000),
                    Field::int('game.expedition.expiration_time', 'Expedition: Dauer (Sekunden)', 60, 31536000),
                ],
            ],
        ];
    }
}
