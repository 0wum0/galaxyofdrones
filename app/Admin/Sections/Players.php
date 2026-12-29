<?php

namespace App\Admin\Sections;

use App\Admin\Field;
use App\Admin\Section;
use App\Game\PresenceManager;
use App\Game\AchievementManager;
use App\Game\ContractManager;
use App\Game\DesignManager;
use App\Game\MegastructureManager;
use App\Game\StateManager;
use App\Game\TechnologyManager;
use App\Game\TwoFactorManager;
use App\Models\Alliance;
use App\Models\AllianceMessage;
use App\Models\AllianceWar;
use App\Models\Block;
use App\Models\Bookmark;
use App\Models\Contract;
use App\Models\Enemy;
use App\Models\MarketOffer;
use App\Models\ListeningPost;
use App\Models\Megastructure;
use App\Models\ChatMessage;
use App\Models\Message;
use App\Models\Planet;
use App\Models\UnitDesign;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\UserTechnology;
use App\Notifications\MessageSended;
use Carbon\Carbon;

class Players
{
    const GROUP = 'Spieler';

    const ALLIANCE_EVENTS = [
        'founded' => '(hat die Allianz gegründet)',
        'joined' => '(ist beigetreten)',
        'left' => '(ist ausgetreten)',
        'kicked' => '(wurde entfernt)',
        'member' => '(ist jetzt Mitglied)',
        'officer' => '(ist jetzt Offizier)',
        'leader' => '(ist jetzt Anführer)',
        'boss_summoned' => '(Boss gerufen)',
        'boss_defeated' => '(Boss besiegt)',
        'boss_fled' => '(Boss entkommen)',
        'war_declared' => '(Krieg erklärt)',
        'war_started' => '(Krieg hat begonnen)',
        'war_won' => '(Krieg gewonnen)',
        'war_lost' => '(Krieg verloren)',
        'war_draw' => '(Krieg unentschieden)',
    ];

    /**
     * Get the sections.
     *
     * @return Section[]
     */
    public static function sections()
    {
        return [
            static::users(),
            static::messages(),
            static::alliances(),
            static::allianceMessages(),
            static::chatMessages(),
            static::wars(),
            static::megastructures(),
            static::enemies(),
            static::marketOffers(),
            static::contracts(),
            static::achievements(),
            static::technologies(),
            static::designs(),
            static::posts(),
            static::blocks(),
            static::bookmarks(),
        ];
    }

    protected static function users()
    {
        return new Section(
            key: 'spieler',
            group: static::GROUP,
            title: 'Spieler',
            singular: 'Spieler',
            icon: 'fa-user',
            model: User::class,
            label: fn ($user) => $user->username,
            search: ['username', 'email'],
            filters: ['is_enabled', 'is_bot', 'alliance_id'],
            with: ['alliance'],
            help: 'Einen Planeten bekommt ein neuer Spieler, sobald er sich anmeldet und das Spiel startet.',
            columns: [
                'Benutzername' => 'username',
                'E-Mail' => 'email',
                'Allianz' => fn ($user) => $user->alliance?->tag,
                'Stufe' => fn ($user) => $user->level,
                'Planeten' => fn ($user) => $user->planets()->count(),
                'Spielzeit' => fn ($user) => PresenceManager::text($user->play_seconds),
                'Zuletzt da' => 'last_login',
                'Aktiv' => 'is_enabled',
                'Bot' => 'is_bot',
            ],
            fields: [
                Field::text('username', 'Benutzername', 20)->rules('min:3', 'regex:/^[a-zA-Z0-9\.\-_]+$/u'),
                Field::text('email', 'E-Mail')->rules('email'),
                Field::password('password', 'Passwort')->optional()
                    ->help('Mindestens 8 Zeichen. Leer = nicht ändern.'),
                Field::bool('is_enabled', 'Aktiv')->default('1')
                    ->help('Gesperrte Spieler können sich nicht mehr anmelden.'),
                Field::datetime('banned_until', 'Gesperrt bis')->optional()
                    ->help('Nur bei gesperrten Spielern. Leer = bis du die Sperre selbst aufhebst.'),
                Field::text('ban_reason', 'Grund der Sperre')->optional()
                    ->help('Steht beim Anmelden.'),
                Field::bool('is_bot', 'Bot')->readonly(),
                Field::relation('alliance_id', 'Allianz', 'allianzen')->readonly(),
                Field::bool('email_verified_at', 'E-Mail bestätigt')->default('1')
                    ->read(fn ($user) => $user->email_verified_at !== null)
                    ->write(fn () => null),
                Field::bool('is_notification_enabled', 'E-Mail-Benachrichtigungen')->default('1'),
                Field::bool('two_factor_at', 'Zwei-Faktor-Anmeldung')->optional()
                    ->read(fn ($user) => $user->two_factor_at !== null)
                    ->write(fn ($user, $value) => $value ? null : $user->forceFill(TwoFactorManager::emptyValues()))
                    ->help('Einschalten kann sie nur der Spieler selbst. Ausschalten hilft, wenn er sein Handy und die Notfall-Codes verloren hat. Prüfe vorher, ob er es wirklich ist.'),
                Field::datetime('return_consent_at', 'Rückhol-E-Mails erlaubt seit')->readonly()
                    ->help('Das kann nur der Spieler selbst einschalten.'),
                Field::int('energy', 'Energie', 0, 9000000000000000)->default(fn () => config('game.user.start_energy'))
                    ->read(fn ($user) => (int) $user->energy)
                    ->write(fn ($user, $value) => $user->fill(['energy' => $value, 'last_energy_changed' => Carbon::now()])),
                Field::int('solarion', 'Solarion', 0, 9000000000000000)->default(fn () => config('game.user.start_solarion')),
                Field::int('experience', 'Erfahrung', 0, 9000000000000000),
                Field::select('title', 'Titel', fn () => AchievementManager::titles())->optional(),
                Field::select('technology_path', 'Technologie-Pfad', fn () => TechnologyManager::pathNames())->optional(),
                Field::relation('capital_id', 'Hauptplanet', 'planeten')->optional()
                    ->help('Muss dem Spieler gehören.'),
                Field::relation('current_id', 'Gerade gewählter Planet', 'planeten')->optional(),
                Field::datetime('protected_until', 'Neulingsschutz bis')->optional(),
                Field::int('bounty', 'Kopfgeld (Energie)', 0, 9000000000000000)->default('0'),
                Field::datetime('donated_at', 'Unterstützer seit')->optional(),
                Field::datetime('started_at', 'Spielstart')->readonly(),
                Field::datetime('last_login', 'Letzte Anmeldung')->readonly(),
                Field::quantities('resources', 'Forschung und Rohstoffe im Mutterschiff', 'rohstoffe', true),
                Field::quantities('units', 'Forschung und Einheiten im Mutterschiff', 'einheiten', true),
            ],
            check: function (User $user, array $values) {
                $errors = [];

                foreach (['username', 'email'] as $name) {
                    if (User::where($name, $values[$name])->whereKeyNot($user->id)->exists()) {
                        $errors[$name] = $name === 'email'
                            ? 'Diese E-Mail-Adresse wird schon verwendet.'
                            : 'Diesen Benutzernamen gibt es schon.';
                    }
                }

                if (! $user->exists && $values['password'] === null) {
                    $errors['password'] = 'Bitte lege ein Passwort fest.';
                }

                if ($user->id === User::ADMIN_ID && ! $values['is_enabled']) {
                    $errors['is_enabled'] = 'Dein eigenes Konto kann nicht gesperrt werden.';
                }

                foreach (['capital_id', 'current_id'] as $name) {
                    if ($values[$name] && ! Planet::whereKey($values[$name])->where('user_id', $user->id ?: 0)->exists()) {
                        $errors[$name] = 'Der Planet gehört diesem Spieler nicht.';
                    } elseif (! $values[$name] && $user->isStarted()) {
                        $errors[$name] = 'Ein Spieler braucht nach dem Spielstart einen Planeten.';
                    }
                }

                return $errors;
            },
            saved: function (User $user, array $changed, array $values) {
                if ($user->is_enabled) {
                    $user->update(['banned_until' => null, 'ban_reason' => null]);
                }

                // The game resets it if the address is changed.
                if ((bool) $values['email_verified_at'] !== ($user->email_verified_at !== null)) {
                    $user->forceFill([
                        'email_verified_at' => $values['email_verified_at'] ? Carbon::now() : null,
                    ])->save();
                }

                if (in_array('capital_id', $changed)) {
                    app(StateManager::class)->syncUser($user->fresh());
                }
            },
            blocker: function (User $user) {
                if ($user->id === User::ADMIN_ID) {
                    return 'Das Administrator-Konto kann nicht gelöscht werden.';
                }
            },
            related: [
                'Planeten' => ['planeten', 'user_id'],
                'Flotten' => ['flotten', 'user_id'],
                'Forschungen' => ['forschungen', 'user_id'],
                'Technologien' => ['technologien', 'user_id'],
                'Drohnen-Bauweisen' => ['bauweisen', 'user_id'],
                'Eigene Horchposten' => ['horchposten', 'user_id'],
                'Horchposten gegen den Spieler' => ['horchposten', 'target_id'],
                'Missionen' => ['missionen', 'user_id'],
                'Expeditionen' => ['expeditionen', 'user_id'],
                'Nachrichten an den Spieler' => ['nachrichten', 'recipient_id'],
                'Nachrichten vom Spieler' => ['nachrichten', 'sender_id'],
                'Kampfberichte als Angreifer' => ['kampfberichte', 'attacker_id'],
                'Kampfberichte als Verteidiger' => ['kampfberichte', 'defender_id'],
            ],
        );
    }

    protected static function messages()
    {
        return new Section(
            key: 'nachrichten',
            group: static::GROUP,
            title: 'Nachrichten',
            singular: 'Nachricht',
            icon: 'fa-envelope',
            model: Message::class,
            search: ['message', 'sender.username', 'recipient.username'],
            filters: ['sender_id', 'recipient_id'],
            with: ['sender', 'recipient'],
            help: 'Eine Nachricht an alle Spieler schickst du unter „Werkzeuge“.',
            columns: [
                'Von' => fn ($message) => $message->sender?->username ?? 'Missionszentrale',
                'An' => fn ($message) => $message->recipient?->username,
                'Nachricht' => fn ($message) => mb_strimwidth($message->message, 0, 60, '…'),
                'Zeit' => 'created_at',
            ],
            fields: [
                Field::relation('sender_id', 'Von', 'spieler')->default(User::ADMIN_ID)->optional()
                    ->help('Leer = Nachricht der Missionszentrale'),
                Field::relation('recipient_id', 'An', 'spieler'),
                Field::textarea('message', 'Nachricht'),
            ],
            create: function (Message $message) {
                $message->recipient->notify(new MessageSended($message->id));
            },
        );
    }

    protected static function alliances()
    {
        return new Section(
            key: 'allianzen',
            group: static::GROUP,
            title: 'Allianzen',
            singular: 'Allianz',
            icon: 'fa-users',
            model: Alliance::class,
            label: fn ($alliance) => "[{$alliance->tag}] {$alliance->name}",
            search: ['name', 'tag'],
            canCreate: false,
            help: 'Allianzen gründen die Spieler selbst. Beim Löschen verlieren alle Mitglieder ihre Allianz.',
            columns: [
                'Kürzel' => 'tag',
                'Name' => 'name',
                'Mitglieder' => fn ($alliance) => $alliance->members()->count(),
                'Anführer' => fn ($alliance) => $alliance->members()->where('alliance_role', Alliance::ROLE_LEADER)->value('username'),
                'Offen' => 'is_open',
                'Gegründet' => 'created_at',
            ],
            fields: [
                Field::text('name', 'Name', 30)->rules('min:3'),
                Field::text('tag', 'Kürzel', 5)->rules('min:2', 'regex:/^[A-Z0-9]+$/')->help('2 bis 5 Großbuchstaben oder Ziffern'),
                Field::textarea('description', 'Beschreibung')->optional(),
                Field::bool('is_open', 'Jeder kann sofort beitreten'),
                Field::int('boss_level', 'Höchste besiegte Boss-Stufe', 0, 20),
                Field::datetime('boss_summoned_at', 'Letzter Boss gerufen')->optional()->help('Leer = die Allianz kann sofort wieder einen Boss rufen.'),
            ],
            check: function (Alliance $alliance, array $values) {
                $errors = [];

                foreach (['name' => 'Diesen Namen', 'tag' => 'Dieses Kürzel'] as $name => $label) {
                    if (Alliance::where($name, $values[$name])->whereKeyNot($alliance->id)->exists()) {
                        $errors[$name] = "{$label} gibt es schon.";
                    }
                }

                return $errors;
            },
            related: [
                'Mitglieder' => ['spieler', 'alliance_id'],
                'Allianz-Chat' => ['allianz-chat', 'alliance_id'],
                'Bosse' => ['gegner', 'alliance_id'],
                'Großbauten' => ['grossbauten', 'alliance_id'],
            ],
        );
    }

    protected static function megastructures()
    {
        $names = fn () => array_map(
            fn ($type) => trans("messages.megastructure.types.{$type}.name"),
            array_combine($types = array_keys(MegastructureManager::TYPES), $types)
        );

        return new Section(
            key: 'grossbauten',
            group: static::GROUP,
            title: 'Großbauten',
            singular: 'Großbau',
            icon: 'fa-dungeon',
            model: Megastructure::class,
            label: fn ($structure) => "{$structure->name} von {$structure->alliance?->name}",
            search: ['alliance.name', 'alliance.tag'],
            filters: ['alliance_id', 'type'],
            with: ['alliance'],
            help: 'Großbauten wirken für alle Mitglieder der Allianz. Die Mitglieder spenden Energie und Rohstoffe für die nächste Stufe.',
            columns: [
                'Allianz' => fn ($structure) => $structure->alliance?->name,
                'Großbau' => fn ($structure) => $structure->name,
                'Stufe' => 'level',
                'Zustand' => fn ($structure) => "{$structure->current_health} %",
                'Energie' => 'energy',
                'Material' => 'material',
            ],
            fields: [
                Field::relation('alliance_id', 'Allianz', 'allianzen')->readonlyOnEdit(),
                Field::select('type', 'Großbau', $names)->readonlyOnEdit(),
                Field::int('level', 'Stufe', 0, MegastructureManager::MAX_LEVEL),
                Field::int('health', 'Zustand in Prozent', 1, 100),
                Field::int('energy', 'Gespendete Energie für die nächste Stufe'),
                Field::int('material', 'Gespendetes Material für die nächste Stufe'),
            ],
            check: fn (Megastructure $structure, array $values) => Galaxy::checkPair(Megastructure::class, $structure, $values, 'alliance_id', 'type'),
            saved: fn (Megastructure $structure) => app(MegastructureManager::class)->syncAlliance($structure->alliance),
        );
    }

    protected static function enemies()
    {
        return new Section(
            key: 'gegner',
            group: static::GROUP,
            title: 'Piraten, Bosse und Nester',
            singular: 'Gegner',
            icon: 'fa-skull-crossbones',
            model: Enemy::class,
            label: fn ($enemy) => "{$enemy->name} (Stufe {$enemy->level})",
            search: ['user.username', 'alliance.name', 'planet.name'],
            filters: ['type', 'user_id', 'alliance_id'],
            with: ['user', 'alliance', 'planet'],
            canCreate: false,
            help: 'Piraten und Schwarmnester erscheinen von selbst, neue auch unter „Werkzeuge“. Bosse rufen die Allianzen.',
            columns: [
                'Name' => fn ($enemy) => $enemy->name,
                'Stufe' => 'level',
                'Stärke' => fn ($enemy) => number_format($enemy->health, 0, ',', '.').' / '.number_format($enemy->max_health, 0, ',', '.'),
                'Gehört zu' => fn ($enemy) => $enemy->alliance ? "[{$enemy->alliance->tag}]" : $enemy->user?->username,
                'Planet' => fn ($enemy) => $enemy->planet?->display_name,
                'Bis' => 'expires_at',
            ],
            fields: [
                Field::select('type', 'Art', [Enemy::TYPE_PIRATE => 'Piraten', Enemy::TYPE_BOSS => 'Boss', Enemy::TYPE_SWARM => 'Schwarmnest', Enemy::TYPE_CAMPAIGN => 'Endgegner der Geschichte', Enemy::TYPE_TITAN => 'Riss zum Titan'])->readonly(),
                Field::relation('planet_id', 'Planet', 'planeten')->readonly(),
                Field::relation('user_id', 'Spieler', 'spieler')->readonly(),
                Field::relation('alliance_id', 'Allianz', 'allianzen')->readonly(),
                Field::int('level', 'Stufe', 1, 65535),
                Field::int('health', 'Verbleibende Stärke', 1, 9000000000000000),
                Field::int('max_health', 'Volle Stärke', 1, 9000000000000000),
                Field::int('energy', 'Belohnung: Energie', 0, 9000000000000000),
                Field::int('experience', 'Belohnung: Erfahrung', 0, 9000000000000000),
                Field::int('solarion', 'Belohnung: Solarion', 0, 1000000),
                Field::datetime('expires_at', 'Verschwindet am'),
            ],
            check: fn (Enemy $enemy, array $values) => $values['health'] > $values['max_health']
                ? ['health' => 'Höchstens so viel wie die volle Stärke.']
                : [],
        );
    }

    protected static function marketOffers()
    {
        return new Section(
            key: 'marktplatz',
            group: static::GROUP,
            title: 'Marktplatz',
            singular: 'Angebot',
            icon: 'fa-store',
            model: MarketOffer::class,
            label: fn ($offer) => number_format($offer->quantity, 0, ',', '.').' '.$offer->item?->translation('name'),
            search: ['user.username'],
            filters: ['user_id', 'resource_id', 'unit_id'],
            with: ['user', 'resource', 'unit'],
            canCreate: false,
            help: 'Beim Löschen verfällt die Ware. Soll der Verkäufer sie zurückbekommen, stelle „Läuft ab am“ auf einen vergangenen Zeitpunkt.',
            columns: [
                'Ware' => fn ($offer) => $offer->item?->translation('name'),
                'Menge' => 'quantity',
                'Preis' => fn ($offer) => number_format($offer->price, 0, ',', '.').' Energie',
                'Verkäufer' => fn ($offer) => $offer->user?->username,
                'Bis' => 'expires_at',
            ],
            fields: [
                Field::relation('user_id', 'Verkäufer', 'spieler')->readonly(),
                Field::relation('resource_id', 'Rohstoff', 'rohstoffe')->readonly(),
                Field::relation('unit_id', 'Einheit', 'einheiten')->readonly(),
                Field::int('quantity', 'Menge', 1, 4000000000),
                Field::int('price', 'Preis in Energie', 1, 9000000000000000),
                Field::datetime('expires_at', 'Läuft ab am'),
            ],
        );
    }

    protected static function contracts()
    {
        return new Section(
            key: 'auftraege',
            group: static::GROUP,
            title: 'Söldner-Börse',
            singular: 'Auftrag',
            icon: 'fa-handshake',
            model: Contract::class,
            label: fn ($contract) => app(ContractManager::class)->title($contract),
            search: ['user.username'],
            filters: ['user_id', 'resource_id', 'unit_id'],
            with: ['user', 'resource', 'unit', 'planet'],
            canCreate: false,
            help: 'Beim Löschen verfällt der hinterlegte Lohn. Soll der Auftraggeber ihn zurückbekommen, stelle „Läuft ab am“ auf einen vergangenen Zeitpunkt.',
            columns: [
                'Auftrag' => fn ($contract) => app(ContractManager::class)->title($contract),
                'Hinterlegt' => fn ($contract) => number_format($contract->deposit, 0, ',', '.').' Energie',
                'Auftraggeber' => fn ($contract) => $contract->user?->username,
                'Bis' => 'expires_at',
            ],
            fields: [
                Field::relation('user_id', 'Auftraggeber', 'spieler')->readonly(),
                Field::relation('resource_id', 'Rohstoff', 'rohstoffe')->readonly(),
                Field::relation('unit_id', 'Einheit', 'einheiten')->readonly(),
                Field::relation('planet_id', 'Planet', 'planeten')->readonly(),
                Field::int('quantity', 'Menge')->readonly(),
                Field::int('delivered', 'Schon geliefert')->readonly(),
                Field::int('reward', 'Lohn insgesamt (Energie)')->readonly(),
                Field::int('paid', 'Schon bezahlt (Energie)')->readonly(),
                Field::datetime('expires_at', 'Läuft ab am'),
            ],
        );
    }

    protected static function allianceMessages()
    {
        return new Section(
            key: 'allianz-chat',
            group: static::GROUP,
            title: 'Allianz-Chat',
            singular: 'Chat-Nachricht',
            icon: 'fa-comments',
            model: AllianceMessage::class,
            search: ['message', 'user.username', 'alliance.name'],
            filters: ['alliance_id', 'user_id'],
            with: ['alliance', 'user'],
            canCreate: false,
            canEdit: false,
            columns: [
                'Allianz' => fn ($message) => $message->alliance?->tag,
                'Spieler' => fn ($message) => $message->user?->username,
                'Nachricht' => fn ($message) => $message->event
                    ? static::ALLIANCE_EVENTS[$message->event] ?? $message->event
                    : mb_strimwidth($message->message, 0, 60, '…'),
                'Zeit' => 'created_at',
            ],
            fields: [
                Field::relation('alliance_id', 'Allianz', 'allianzen'),
                Field::relation('user_id', 'Spieler', 'spieler')->optional(),
                Field::textarea('message', 'Nachricht'),
            ],
        );
    }

    protected static function chatMessages()
    {
        return new Section(
            key: 'chat',
            group: static::GROUP,
            title: 'Globaler Chat',
            singular: 'Chat-Nachricht',
            icon: 'fa-satellite-dish',
            model: ChatMessage::class,
            search: ['message', 'user.username'],
            filters: ['user_id'],
            with: ['user'],
            canCreate: false,
            canEdit: false,
            help: 'Was alle Spieler unten in der Konsole schreiben. Alte Nachrichten werden von selbst gelöscht, die Zahl der Tage steht in den Einstellungen.',
            columns: [
                'Spieler' => fn ($message) => $message->user?->username,
                'Nachricht' => fn ($message) => mb_strimwidth($message->message, 0, 80, '…'),
                'Zeit' => 'created_at',
            ],
            fields: [
                Field::relation('user_id', 'Spieler', 'spieler'),
                Field::textarea('message', 'Nachricht'),
            ],
        );
    }

    protected static function wars()
    {
        $winner = fn (AllianceWar $war) => match (true) {
            $war->winner === AllianceWar::DRAW => 'Unentschieden',
            (bool) $war->winner => $war->{"{$war->winner}_name"},
            default => $war->isRunning() ? '(läuft)' : '(angekündigt)',
        };

        return new Section(
            key: 'allianzkriege',
            group: static::GROUP,
            title: 'Allianzkriege',
            singular: 'Krieg',
            icon: 'fa-fire',
            model: AllianceWar::class,
            label: fn ($war) => "{$war->attacker_name} gegen {$war->defender_name}",
            search: ['attacker_name', 'defender_name'],
            canCreate: false,
            columns: [
                'Angreifer' => 'attacker_name',
                'Verteidiger' => 'defender_name',
                'Punkte' => fn ($war) => "{$war->attacker_points} : {$war->defender_points}",
                'Sieger' => $winner,
                'Ende' => 'ended_at',
            ],
            fields: [
                Field::int('attacker_points', 'Punkte der Angreifer', 0, 1000000000),
                Field::int('defender_points', 'Punkte der Verteidiger', 0, 1000000000),
                Field::datetime('ended_at', 'Ende'),
            ],
            help: 'Der Krieg endet von selbst. Wer hier einen laufenden Krieg löscht, bricht ihn ohne Sieger und ohne Beute ab.',
        );
    }

    protected static function achievements()
    {
        $names = fn () => array_map(
            fn ($type) => trans("messages.achievement.types.{$type}.name"),
            array_combine($types = array_keys(AchievementManager::ACHIEVEMENTS), $types)
        );

        return new Section(
            key: 'erfolge',
            group: static::GROUP,
            title: 'Erfolge',
            singular: 'Erfolg',
            icon: 'fa-medal',
            model: UserAchievement::class,
            search: ['user.username'],
            filters: ['user_id', 'type'],
            with: ['user'],
            help: 'Hier stehen die Stufen, deren Belohnung schon abgeholt wurde. Wer eine Stufe von Hand bekommt, erhält den Titel, aber keine Belohnung.',
            columns: [
                'Spieler' => fn ($achievement) => $achievement->user?->username,
                'Erfolg' => fn ($achievement) => $names()[$achievement->type] ?? $achievement->type,
                'Stufe' => 'tier',
                'Titel' => fn ($achievement) => AchievementManager::title("{$achievement->type}-{$achievement->tier}"),
                'Zuletzt' => 'updated_at',
            ],
            fields: [
                Field::relation('user_id', 'Spieler', 'spieler')->readonlyOnEdit(),
                Field::select('type', 'Erfolg', $names)->readonlyOnEdit(),
                Field::int('tier', 'Stufe', 1, count(AchievementManager::REWARDS)),
            ],
            check: fn (UserAchievement $achievement, array $values) => Galaxy::checkPair(UserAchievement::class, $achievement, $values, 'user_id', 'type'),
        );
    }

    protected static function designs()
    {
        $names = fn () => DesignManager::names();
        $name = fn ($module) => $module ? ($names()[$module] ?? $module) : '–';

        return new Section(
            key: 'bauweisen',
            group: static::GROUP,
            title: 'Drohnen-Bauweisen',
            singular: 'Bauweise',
            icon: 'fa-drafting-compass',
            model: UnitDesign::class,
            label: fn ($design) => "{$design->unit?->translation('name')} von {$design->user?->username}",
            search: ['user.username'],
            filters: ['user_id', 'unit_id'],
            with: ['user', 'unit'],
            help: 'Die Module, die ein Spieler in der Werkstatt in seine Drohnen eingebaut hat. Plätze wirken erst ab der nötigen Spielerstufe ('.implode(', ', DesignManager::LEVELS).').',
            columns: [
                'Spieler' => fn ($design) => $design->user?->username,
                'Einheit' => fn ($design) => $design->unit?->translation('name'),
                'Platz 1' => fn ($design) => $name($design->slot_1),
                'Platz 2' => fn ($design) => $name($design->slot_2),
                'Platz 3' => fn ($design) => $name($design->slot_3),
                'Letzter Umbau' => 'changed_at',
            ],
            fields: [
                Field::relation('user_id', 'Spieler', 'spieler')->readonlyOnEdit(),
                Field::relation('unit_id', 'Einheit', 'einheiten')->readonlyOnEdit(),
                Field::select('slot_1', 'Platz 1', $names)->optional(),
                Field::select('slot_2', 'Platz 2', $names)->optional(),
                Field::select('slot_3', 'Platz 3', $names)->optional(),
                Field::datetime('changed_at', 'Letzter Umbau')->optional()->help('Leer = der Spieler kann sofort umbauen.'),
            ],
            check: fn (UnitDesign $design, array $values) => Galaxy::checkPair(UnitDesign::class, $design, $values, 'user_id', 'unit_id'),
        );
    }

    protected static function posts()
    {
        return new Section(
            key: 'horchposten',
            group: static::GROUP,
            title: 'Horchposten',
            singular: 'Horchposten',
            icon: 'fa-user-secret',
            model: ListeningPost::class,
            label: fn ($post) => "Horchposten {$post->id}",
            search: ['user.username', 'target.username'],
            filters: ['user_id', 'target_id', 'planet_id'],
            with: ['user', 'target', 'planet'],
            canCreate: false,
            help: 'Späher verstecken Horchposten auf fremden Planeten. Der Gegner kann sie finden und falsche Zahlen senden lassen.',
            columns: [
                'Spieler' => fn ($post) => $post->user?->username,
                'Planet' => fn ($post) => $post->planet?->display_name,
                'Gegner' => fn ($post) => $post->target?->username,
                'Gefunden' => fn ($post) => $post->is_found ? 'ja' : 'nein',
                'Nächster Bericht' => 'report_at',
                'Ende' => 'expires_at',
            ],
            fields: [
                Field::relation('user_id', 'Spieler', 'spieler')->readonly(),
                Field::relation('planet_id', 'Planet', 'planeten')->readonly(),
                Field::relation('target_id', 'Gegner', 'spieler')->readonly(),
                Field::int('strength', 'Stärke der Tarnung', 0, 4000000000),
                Field::bool('is_found', 'Vom Gegner gefunden'),
                Field::select('mode', 'Falsche Zahlen', [
                    ListeningPost::MODE_WEAK => 'Gegner wirkt schwächer',
                    ListeningPost::MODE_STRONG => 'Gegner wirkt stärker',
                ])->optional()->help('Leer = der Horchposten sendet echte Zahlen.'),
                Field::datetime('report_at', 'Nächster Bericht'),
                Field::datetime('expires_at', 'Ende'),
            ],
        );
    }

    protected static function technologies()
    {
        $names = fn () => TechnologyManager::names();

        return new Section(
            key: 'technologien',
            group: static::GROUP,
            title: 'Technologien',
            singular: 'Technologie',
            icon: 'fa-sitemap',
            model: UserTechnology::class,
            search: ['user.username'],
            filters: ['user_id', 'type'],
            with: ['user'],
            help: 'Eine Technologie aus einem Pfad wirkt nur, wenn der Spieler diesen Pfad gewählt hat. Den Pfad änderst du beim Spieler. Zum Zurücksetzen stellst du die Stufe auf 0.',
            columns: [
                'Spieler' => fn ($technology) => $technology->user?->username,
                'Technologie' => fn ($technology) => $names()[$technology->type] ?? $technology->type,
                'Stufe' => 'level',
                'Nächste Stufe fertig' => 'ended_at',
            ],
            fields: [
                Field::relation('user_id', 'Spieler', 'spieler')->readonlyOnEdit(),
                Field::select('type', 'Technologie', $names)->readonlyOnEdit(),
                Field::int('level', 'Stufe', 0, TechnologyManager::MAX_LEVEL),
                Field::datetime('ended_at', 'Nächste Stufe fertig')->optional()->help('Leer = es wird gerade nicht geforscht.'),
            ],
            canDelete: false,
            check: fn (UserTechnology $technology, array $values) => Galaxy::checkPair(UserTechnology::class, $technology, $values, 'user_id', 'type'),
            saved: fn (UserTechnology $technology) => app(TechnologyManager::class)->sync($technology->user_id),
        );
    }

    protected static function blocks()
    {
        return new Section(
            key: 'blockierungen',
            group: static::GROUP,
            title: 'Blockierungen',
            singular: 'Blockierung',
            icon: 'fa-ban',
            model: Block::class,
            search: ['user.username', 'blocked.username'],
            filters: ['user_id', 'blocked_id'],
            with: ['user', 'blocked'],
            canEdit: false,
            columns: [
                'Spieler' => fn ($block) => $block->user?->username,
                'Blockiert' => fn ($block) => $block->blocked?->username,
                'Seit' => 'created_at',
            ],
            fields: [
                Field::relation('user_id', 'Spieler', 'spieler'),
                Field::relation('blocked_id', 'Blockiert', 'spieler')->rules('different:user_id'),
            ],
            check: fn (Block $block, array $values) => Galaxy::checkPair(Block::class, $block, $values, 'user_id', 'blocked_id'),
        );
    }

    protected static function bookmarks()
    {
        return new Section(
            key: 'lesezeichen',
            group: static::GROUP,
            title: 'Lesezeichen',
            singular: 'Lesezeichen',
            icon: 'fa-bookmark',
            model: Bookmark::class,
            search: ['name', 'user.username'],
            filters: ['user_id', 'star_id'],
            with: ['user', 'star'],
            columns: [
                'Name' => 'name',
                'Spieler' => fn ($bookmark) => $bookmark->user?->username,
                'Stern' => fn ($bookmark) => $bookmark->star?->name,
            ],
            fields: [
                Field::relation('user_id', 'Spieler', 'spieler'),
                Field::relation('star_id', 'Stern', 'sterne'),
                Field::text('name', 'Name'),
            ],
        );
    }
}
