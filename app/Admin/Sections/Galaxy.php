<?php

namespace App\Admin\Sections;

use App\Admin\Field;
use App\Admin\Section;
use App\Contracts\Starmap\NameGenerator;
use App\Contracts\Starmap\Renderer;
use App\Game\CouncilManager;
use App\Game\DiscoveryManager;
use App\Game\EventManager;
use App\Game\MasterworkManager;
use App\Game\StateManager;
use App\Models\Building;
use App\Models\CouncilSession;
use App\Models\GalaxyEvent;
use App\Models\Grid;
use App\Models\Invasion;
use App\Models\News;
use App\Models\Planet;
use App\Models\QueueItem;
use App\Models\Population;
use App\Models\Sector;
use App\Models\Shield;
use App\Models\Star;
use App\Models\Stock;
use App\Models\User;
use App\Models\Wormhole;
use App\Models\Wreck;
use App\Starmap\Generator;
use Carbon\Carbon;

class Galaxy
{
    const GROUP = 'Galaxie';

    const SIZES = [
        Planet::SIZE_SMALL => 'Klein',
        Planet::SIZE_MEDIUM => 'Mittel',
        Planet::SIZE_LARGE => 'Groß',
    ];

    const GRID_TYPES = [
        Grid::TYPE_PLAIN => 'Baufeld',
        Grid::TYPE_RESOURCE => 'Rohstofffeld',
        Grid::TYPE_CENTRAL => 'Zentrum',
    ];

    /**
     * Get the sections.
     *
     * @return Section[]
     */
    public static function sections()
    {
        return [
            static::events(),
            static::news(),
            static::invasions(),
            static::council(),
            static::sectors(),
            static::wormholes(),
            static::wrecks(),
            static::planets(),
            static::grids(),
            static::stocks(),
            static::populations(),
            static::shields(),
            static::stars(),
        ];
    }

    protected static function news()
    {
        return new Section(
            key: 'zeitung',
            group: static::GROUP,
            title: 'Zeitung',
            singular: 'Artikel',
            icon: 'fa-newspaper',
            model: News::class,
            label: fn ($news) => $news->title,
            canCreate: false,
            canEdit: false,
            help: 'Die Artikel schreibt das Spiel selbst. Hier kannst du einzelne löschen. Was die Zeitung darf, steht in den Einstellungen.',
            columns: [
                'Überschrift' => fn ($news) => $news->title,
                'Text' => fn ($news) => $news->body,
                'Zeit' => 'created_at',
            ],
        );
    }

    protected static function events()
    {
        $names = fn () => array_map(
            fn ($type) => trans("messages.event.types.{$type}.name"),
            array_combine($types = array_keys(EventManager::TYPES), $types)
        );

        $local = fn ($value) => Carbon::parse($value, config('game.admin_timezone'));

        return new Section(
            key: 'ereignisse',
            group: static::GROUP,
            title: 'Ereignisse',
            singular: 'Ereignis',
            icon: 'fa-calendar-alt',
            model: GalaxyEvent::class,
            label: fn ($event) => $event->name,
            filters: ['type'],
            sort: ['id', 'desc'],
            help: 'Ein Ereignis gibt allen Spielern einen Bonus. Zum Beginn bekommt jeder aktive Spieler eine Nachricht. Willst du ein laufendes Ereignis beenden, stelle „Ende“ auf jetzt.',
            columns: [
                'Ereignis' => fn ($event) => $event->name,
                'Bonus' => fn ($event) => "+{$event->bonus} %",
                'Beginn' => 'starts_at',
                'Ende' => 'ended_at',
                'Zustand' => fn ($event) => $event->isRunning() ? 'läuft' : ($event->ended_at > Carbon::now() ? 'geplant' : 'beendet'),
            ],
            fields: [
                Field::select('type', 'Ereignis', $names)->readonlyOnEdit(),
                Field::int('bonus', 'Bonus in Prozent', 1, 900)->default('50')->readonlyOnEdit()
                    ->help('50 = anderthalbmal so viel, 100 = doppelt so viel'),
                Field::datetime('starts_at', 'Beginn')->readonlyOnEdit()
                    ->default(fn () => Carbon::now(config('game.admin_timezone'))->format('Y-m-d\TH:i:s'))
                    ->write(fn ($event, $value) => $event->starts_at = $value->max(Carbon::now())),
                Field::datetime('ended_at', 'Ende')
                    ->default(fn () => Carbon::now(config('game.admin_timezone'))->addDay()->format('Y-m-d\TH:i:s'))
                    ->write(fn ($event, $value) => $event->ended_at = $value->max(Carbon::now())),
            ],
            check: function (GalaxyEvent $event, array $values) use ($local) {
                $end = $local($values['ended_at']);

                // The bonus is already in the storages, so the past can not be changed.
                if ($event->exists && $event->ended_at <= Carbon::now()) {
                    return $end->equalTo($event->ended_at) ? [] : ['ended_at' => 'Dieses Ereignis ist schon vorbei.'];
                }

                if ($event->exists && $event->isRunning()) {
                    return [];
                }

                return $end->lessThanOrEqualTo($local($values['starts_at'])->max(Carbon::now()))
                    ? ['ended_at' => 'Das Ende muss nach dem Beginn und in der Zukunft liegen.']
                    : [];
            },
            saved: fn () => app(EventManager::class)->run(),
            blocker: fn (GalaxyEvent $event) => $event->starts_at <= Carbon::now()
                ? 'Dieses Ereignis hat schon begonnen, der Bonus steckt in den Lagern der Spieler. Du kannst es beenden: Stelle „Ende“ auf jetzt.'
                : null,
        );
    }

    protected static function invasions()
    {
        $states = [
            Invasion::STATE_RUNNING => 'läuft',
            Invasion::STATE_WON => 'gewonnen',
            Invasion::STATE_LOST => 'verloren',
        ];

        return new Section(
            key: 'invasionen',
            group: static::GROUP,
            title: 'Schwarm-Invasionen',
            singular: 'Invasion',
            icon: 'fa-bug',
            model: Invasion::class,
            label: fn ($invasion) => "Invasion vom {$invasion->created_at->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y')}",
            canCreate: false,
            help: 'Invasionen beginnen von selbst, sofort geht es unter „Werkzeuge“. Die Nester stehen unter „Piraten, Bosse und Nester“.',
            columns: [
                'Beginn' => 'created_at',
                'Ende' => 'ended_at',
                'Zustand' => fn ($invasion) => $states[$invasion->state],
                'Zerstörte Nester' => fn ($invasion) => "{$invasion->defeated_count} / {$invasion->nest_count}",
                'Helfer' => fn ($invasion) => $invasion->scores()->count(),
            ],
            fields: [
                Field::select('state', 'Zustand', $states)->readonly(),
                Field::int('nest_count', 'Nester')->readonly(),
                Field::int('defeated_count', 'Zerstörte Nester')->readonly(),
                Field::datetime('ended_at', 'Ende')->help('Stelle „jetzt“ ein, um die Invasion zu beenden. Überlebende Nester bedeuten eine Niederlage.'),
            ],
            check: fn (Invasion $invasion, array $values) => $invasion->state !== Invasion::STATE_RUNNING
                && ! Carbon::parse($values['ended_at'], config('game.admin_timezone'))->equalTo($invasion->ended_at)
                    ? ['ended_at' => 'Diese Invasion ist schon vorbei.']
                    : [],
            saved: fn (Invasion $invasion) => $invasion->nests()->update(['expires_at' => $invasion->ended_at]),
            blocker: fn (Invasion $invasion) => $invasion->state === Invasion::STATE_RUNNING
                ? 'Diese Invasion läuft noch. Beende sie zuerst.'
                : null,
        );
    }

    protected static function council()
    {
        $laws = fn () => array_map(
            fn ($law) => trans("messages.council.laws.{$law}.name"),
            array_combine($types = array_keys(CouncilManager::LAWS), $types)
        );

        return new Section(
            key: 'rat',
            group: static::GROUP,
            title: 'Galaktischer Rat',
            singular: 'Sitzung',
            icon: 'fa-gavel',
            model: CouncilSession::class,
            label: fn ($session) => "Sitzung {$session->id}",
            canCreate: false,
            help: 'Die Allianzen stimmen über drei Gesetze ab. Neue Sitzungen beginnen von selbst.',
            columns: [
                'Zur Wahl' => fn ($session) => implode(', ', array_map(fn ($law) => $laws()[$law] ?? $law, $session->laws)),
                'Gesetz' => fn ($session) => $session->law ? $laws()[$session->law] : null,
                'Abstimmung bis' => 'voting_ended_at',
                'Gilt bis' => 'ended_at',
            ],
            fields: [
                Field::select('law', 'Gesetz', $laws)->optional()->help('Wirkt erst nach der Auszählung.'),
                Field::datetime('voting_ended_at', 'Abstimmung bis'),
                Field::datetime('ended_at', 'Gesetz gilt bis'),
            ],
        );
    }

    protected static function sectors()
    {
        $names = fn () => array_map(
            fn ($type) => trans("messages.discovery.sectors.{$type}.name"),
            array_combine(Sector::TYPES, Sector::TYPES)
        );

        return new Section(
            key: 'sektoren',
            group: static::GROUP,
            title: 'Besondere Sektoren',
            singular: 'Sektor',
            icon: 'fa-cloud',
            model: Sector::class,
            label: fn ($sector) => $sector->name,
            filters: ['type'],
            help: 'Nebel, Asteroidenfelder und Pulsare verändern alle Planeten in ihrem Umkreis. In der Nähe aktiver Spieler legt das Spiel fehlende Sektoren selbst an. Änderungen gelten nach spätestens einer Minute.',
            columns: [
                'Art' => fn ($sector) => $sector->name,
                'Position' => fn ($sector) => "{$sector->x} / {$sector->y}",
                'Radius' => 'radius',
            ],
            fields: [
                Field::select('type', 'Art', $names),
                ...static::position(),
                Field::int('radius', 'Radius', 100, 5000)->default('700')
                    ->help('Zwischen zwei Planeten liegen im Schnitt etwa 900.'),
            ],
            saved: fn () => app(DiscoveryManager::class)->forget(),
            deleted: fn () => app(DiscoveryManager::class)->forget(),
        );
    }

    protected static function wormholes()
    {
        return new Section(
            key: 'wurmloecher',
            group: static::GROUP,
            title: 'Wurmlöcher',
            singular: 'Wurmloch',
            icon: 'fa-bullseye',
            model: Wormhole::class,
            help: 'Flotten nehmen die Abkürzung von selbst. Wer schon unterwegs ist, kommt auch an, wenn du das Wurmloch löschst.',
            columns: [
                'Eingang' => fn ($wormhole) => "{$wormhole->x} / {$wormhole->y}",
                'Ausgang' => fn ($wormhole) => "{$wormhole->end_x} / {$wormhole->end_y}",
                'Bis' => 'ended_at',
            ],
            fields: [
                ...static::position(),
                ...static::position('end_', 'Ausgang '),
                Field::datetime('ended_at', 'Offen bis')->default(fn () => Activity::in(86400)),
            ],
        );
    }

    protected static function wrecks()
    {
        return new Section(
            key: 'truemmerfelder',
            group: static::GROUP,
            title: 'Trümmerfelder',
            singular: 'Trümmerfeld',
            icon: 'fa-meteor',
            model: Wreck::class,
            filters: ['user_id'],
            with: ['user'],
            help: 'Trümmerfelder entstehen nach Schlachten und treiben ab und zu in der Nähe aktiver Spieler vorbei. Die erste Flotte bekommt die Blackbox.',
            columns: [
                'Position' => fn ($wreck) => "{$wreck->x} / {$wreck->y}",
                'Rohstoffe' => fn ($wreck) => number_format(array_sum($wreck->resources), 0, ',', '.'),
                'Blackbox' => fn ($wreck) => $wreck->has_blackbox ? 'ja' : 'nein',
                'Nur sichtbar für' => fn ($wreck) => $wreck->user?->username,
                'Bis' => 'ended_at',
            ],
            fields: [
                ...static::position(),
                Field::relation('resource_id', 'Rohstoff', 'rohstoffe')->readonlyOnEdit()
                    ->read(fn ($wreck) => array_key_first($wreck->resources ?? []))
                    ->write(fn () => null),
                Field::int('quantity', 'Menge', 1)->default('1000')->readonlyOnEdit()
                    ->read(fn ($wreck) => array_sum($wreck->resources ?? []))
                    ->write(fn ($wreck, $value) => $wreck->resources = [(int) request('resource_id') => (int) $value]),
                Field::bool('has_blackbox', 'Mit Blackbox'),
                Field::relation('user_id', 'Nur sichtbar für', 'spieler')->optional()->help('Leer = für alle'),
                Field::datetime('ended_at', 'Sichtbar bis')->default(fn () => Activity::in(172800)),
            ],
        );
    }

    /**
     * Get the fields of a position.
     *
     * @return Field[]
     */
    protected static function position($prefix = '', $label = '')
    {
        return array_map(
            fn ($axis) => Field::int($prefix.$axis, $label.strtoupper($axis), 0, Generator::SIZE - 1)
                ->default(fn () => mt_rand(0, Generator::SIZE - 1)),
            ['x', 'y']
        );
    }

    protected static function planets()
    {
        return new Section(
            key: 'planeten',
            group: static::GROUP,
            title: 'Planeten',
            singular: 'Planet',
            icon: 'fa-globe-americas',
            model: Planet::class,
            label: fn ($planet) => $planet->display_name,
            search: ['name', 'custom_name', 'user.username'],
            filters: ['resource_id', 'size', 'user_id'],
            with: ['resource', 'user'],
            help: 'Bei einem Besitzerwechsel werden alle Gebäude des Planeten entfernt. Der neue Besitzer bekommt eine Zentrale auf Stufe 1.',
            columns: [
                'Name' => fn ($planet) => $planet->display_name,
                'Besitzer' => fn ($planet) => $planet->user?->username,
                'Rohstoff' => fn ($planet) => $planet->resource?->translation('name'),
                'Größe' => fn ($planet) => static::SIZES[$planet->size] ?? $planet->size,
                'Position' => fn ($planet) => "{$planet->x} / {$planet->y}",
            ],
            fields: [
                Field::text('name', 'Name')->default(fn () => app(NameGenerator::class)->generate()),
                Field::text('custom_name', 'Name durch den Spieler')->optional(),
                Field::relation('user_id', 'Besitzer', 'spieler')->optional()
                    ->write(fn () => null)->help('Leer = frei'),
                Field::relation('resource_id', 'Rohstoff', 'rohstoffe'),
                Field::select('size', 'Größe', static::SIZES)->default(Planet::SIZE_SMALL)
                    ->help('Neue Spieler starten nur auf kleinen Planeten.'),
                Field::int('x', 'X', 0, Generator::SIZE - 1)->default(fn () => mt_rand(0, Generator::SIZE - 1)),
                Field::int('y', 'Y', 0, Generator::SIZE - 1)->default(fn () => mt_rand(0, Generator::SIZE - 1)),
                Field::int('capacity', 'Lagerplatz')->readonly(),
                Field::int('supply', 'Platz für Einheiten')->readonly(),
                Field::int('mining_rate', 'Abbau pro Stunde')->readonly(),
                Field::int('production_rate', 'Energie pro Stunde')->readonly(),
            ],
            check: function (Planet $planet, array $values) {
                $errors = static::checkPosition(Planet::class, $planet, $values);

                if ($values['user_id'] != $planet->user_id) {
                    if ($planet->exists && User::where('capital_id', $planet->id)->exists()) {
                        $errors['user_id'] = 'Das ist der Hauptplanet eines Spielers. Gib ihm zuerst einen anderen Hauptplaneten.';
                    } elseif ($values['user_id'] && ! User::find($values['user_id'])->isStarted()) {
                        $errors['user_id'] = 'Dieser Spieler hat noch nicht mit dem Spiel begonnen.';
                    }
                }

                return $errors;
            },
            create: function (Planet $planet) {
                app(Generator::class)->createGrids($planet->refresh());
            },
            saved: function (Planet $planet, array $changed, array $values) {
                if ($values['user_id'] != $planet->user_id) {
                    static::changeOwner($planet, $values['user_id']);
                } elseif ($planet->user_id && array_intersect(['resource_id', 'x', 'y'], $changed)) {
                    app(StateManager::class)->syncPlanet($planet);
                    app(StateManager::class)->syncUser($planet->user()->first());
                }

                if (array_intersect(['resource_id', 'x', 'y', 'size'], $changed)) {
                    app(Renderer::class)->clear();
                }
            },
            blocker: function (Planet $planet) {
                if ($planet->user_id) {
                    return 'Der Planet hat einen Besitzer. Gib ihn zuerst frei.';
                }

                if ($planet->incomingMovements()->exists() || $planet->outgoingMovements()->exists()) {
                    return 'Es sind noch Flotten von oder zu diesem Planeten unterwegs.';
                }
            },
            deleted: fn () => app(Renderer::class)->clear(),
            related: [
                'Felder und Gebäude' => ['felder', 'planet_id'],
                'Rohstoffe im Lager' => ['lager', 'planet_id'],
                'Einheiten' => ['truppen', 'planet_id'],
                'Schutzschild' => ['schilde', 'planet_id'],
                'Ankommende Flotten' => ['flotten', 'end_id'],
                'Abfliegende Flotten' => ['flotten', 'start_id'],
            ],
        );
    }

    protected static function grids()
    {
        return new Section(
            key: 'felder',
            group: static::GROUP,
            title: 'Felder und Gebäude',
            singular: 'Feld',
            icon: 'fa-th',
            model: Grid::class,
            label: fn ($grid) => "{$grid->planet?->display_name}, Feld {$grid->x}/{$grid->y}"
                .($grid->building ? " ({$grid->building->translation('name')})" : ''),
            search: ['planet.name', 'planet.custom_name'],
            filters: ['planet_id', 'type', 'building_id'],
            with: ['planet', 'building'],
            sort: ['id', 'asc'],
            canCreate: false,
            canDelete: false,
            help: 'Jeder Planet hat 25 Felder. Hier änderst du Gebäude und Stufen sofort und ohne Bauzeit.',
            columns: [
                'Planet' => fn ($grid) => $grid->planet?->display_name,
                'Feld' => fn ($grid) => "{$grid->x} / {$grid->y}",
                'Art' => fn ($grid) => static::GRID_TYPES[$grid->type] ?? $grid->type,
                'Gebäude' => fn ($grid) => $grid->building?->translation('name'),
                'Stufe' => 'level',
            ],
            fields: [
                Field::relation('planet_id', 'Planet', 'planeten')->readonly(),
                Field::int('x', 'Spalte')->readonly(),
                Field::int('y', 'Zeile')->readonly(),
                Field::select('type', 'Art', static::GRID_TYPES),
                Field::relation('building_id', 'Gebäude', 'gebaeude')->optional(),
                Field::int('level', 'Stufe', 1, 1000)->optional(),
                Field::int('masterwork', 'Sterne des Meisterwerks', 0, MasterworkManager::MAX_STARS)->help('Wirken nur auf der höchsten Stufe.'),
            ],
            check: function (Grid $grid, array $values) {
                $errors = [];
                $building = $values['building_id'] ? Building::find($values['building_id']) : null;
                $isCentral = $values['type'] == Grid::TYPE_CENTRAL;

                if ($values['type'] != $grid->type && ($isCentral || $grid->type == Grid::TYPE_CENTRAL)) {
                    $errors['type'] = 'Das Zentrum kann nicht verschoben werden.';
                }

                if (! $building) {
                    if ($isCentral && $grid->planet->user_id) {
                        $errors['building_id'] = 'Ein Planet mit Besitzer braucht seine Zentrale.';
                    }

                    if ($values['level']) {
                        $errors['level'] = 'Ohne Gebäude gibt es keine Stufe.';
                    }

                    if ($values['masterwork']) {
                        $errors['masterwork'] = 'Ohne Gebäude gibt es keine Sterne.';
                    }

                    return $errors;
                }

                if (! $grid->planet->user_id) {
                    $errors['building_id'] = 'Auf einem freien Planeten können keine Gebäude stehen.';
                }

                if (! $values['level'] || $values['level'] > $building->end_level) {
                    $errors['level'] = "Die Stufe muss zwischen 1 und {$building->end_level} liegen.";
                }

                if ($isCentral !== ($building->type == Building::TYPE_CENTRAL)) {
                    $errors['building_id'] = 'Die Zentrale steht immer im Zentrum und nur dort.';
                } elseif (($values['type'] == Grid::TYPE_RESOURCE) !== ($building->type == Building::TYPE_MINER)) {
                    $errors['building_id'] = 'Minen stehen immer auf Rohstofffeldern und nur dort.';
                }

                return $errors;
            },
            saved: function (Grid $grid, array $changed) {
                if ($changed) {
                    $grid->construction()->delete();
                    $grid->upgrade()->delete();
                    QueueItem::where('grid_id', $grid->id)->delete();
                }

                if (in_array('building_id', $changed)) {
                    $grid->training()->delete();
                }
            },
        );
    }

    protected static function stocks()
    {
        return new Section(
            key: 'lager',
            group: static::GROUP,
            title: 'Rohstoffe im Lager',
            singular: 'Lagerbestand',
            icon: 'fa-warehouse',
            model: Stock::class,
            search: ['planet.name', 'planet.custom_name'],
            filters: ['planet_id', 'resource_id'],
            with: ['planet', 'resource'],
            columns: [
                'Planet' => fn ($stock) => $stock->planet?->display_name,
                'Rohstoff' => fn ($stock) => $stock->resource?->translation('name'),
                'Menge' => 'quantity',
            ],
            fields: [
                Field::relation('planet_id', 'Planet', 'planeten')->readonlyOnEdit(),
                Field::relation('resource_id', 'Rohstoff', 'rohstoffe')->readonlyOnEdit(),
                Field::int('quantity', 'Menge')
                    ->read(fn ($stock) => $stock->quantity)
                    ->write(fn ($stock, $value) => $stock->fill(['quantity' => $value, 'last_quantity_changed' => Carbon::now()])),
            ],
            check: fn (Stock $stock, array $values) => static::checkPair(Stock::class, $stock, $values, 'planet_id', 'resource_id'),
            blocker: function (Stock $stock) {
                if ($stock->planet->user_id && $stock->planet->resource_id == $stock->resource_id) {
                    return 'Der eigene Rohstoff des Planeten kann nicht gelöscht werden. Setze die Menge auf 0.';
                }
            },
        );
    }

    protected static function populations()
    {
        return new Section(
            key: 'truppen',
            group: static::GROUP,
            title: 'Einheiten auf Planeten',
            singular: 'Bestand',
            icon: 'fa-users',
            model: Population::class,
            search: ['planet.name', 'planet.custom_name'],
            filters: ['planet_id', 'unit_id'],
            with: ['planet', 'unit'],
            columns: [
                'Planet' => fn ($population) => $population->planet?->display_name,
                'Einheit' => fn ($population) => $population->unit?->translation('name'),
                'Anzahl' => 'quantity',
            ],
            fields: [
                Field::relation('planet_id', 'Planet', 'planeten')->readonlyOnEdit(),
                Field::relation('unit_id', 'Einheit', 'einheiten')->readonlyOnEdit(),
                Field::int('quantity', 'Anzahl'),
            ],
            check: fn (Population $population, array $values) => static::checkPair(Population::class, $population, $values, 'planet_id', 'unit_id'),
        );
    }

    protected static function shields()
    {
        return new Section(
            key: 'schilde',
            group: static::GROUP,
            title: 'Schutzschilde',
            singular: 'Schutzschild',
            icon: 'fa-shield-alt',
            model: Shield::class,
            search: ['planet.name', 'planet.custom_name'],
            filters: ['planet_id'],
            with: ['planet.user'],
            columns: [
                'Planet' => fn ($shield) => $shield->planet?->display_name,
                'Besitzer' => fn ($shield) => $shield->planet?->user?->username,
                'Bis' => 'ended_at',
            ],
            fields: [
                Field::relation('planet_id', 'Planet', 'planeten')->rules('unique:shields')->readonlyOnEdit(),
                Field::datetime('ended_at', 'Aktiv bis')->default(fn () => Activity::in(86400)),
            ],
        );
    }

    protected static function stars()
    {
        return new Section(
            key: 'sterne',
            group: static::GROUP,
            title: 'Sterne',
            singular: 'Stern',
            icon: 'fa-star',
            model: Star::class,
            label: fn ($star) => $star->name,
            search: ['name'],
            help: 'Sterne sind die Ziele der Expeditionen.',
            columns: [
                'Name' => 'name',
                'Position' => fn ($star) => "{$star->x} / {$star->y}",
            ],
            fields: [
                Field::text('name', 'Name')->default(fn () => app(NameGenerator::class)->generate()),
                Field::int('x', 'X', 0, Generator::SIZE - 1)->default(fn () => mt_rand(0, Generator::SIZE - 1)),
                Field::int('y', 'Y', 0, Generator::SIZE - 1)->default(fn () => mt_rand(0, Generator::SIZE - 1)),
            ],
            check: fn (Star $star, array $values) => static::checkPosition(Star::class, $star, $values),
            saved: function (Star $star, array $changed) {
                if (array_intersect(['x', 'y'], $changed)) {
                    app(Renderer::class)->clear();
                }
            },
            deleted: fn () => app(Renderer::class)->clear(),
            related: ['Expeditionen' => ['expeditionen', 'star_id']],
        );
    }

    /**
     * Change the owner like the game does it.
     */
    public static function changeOwner(Planet $planet, $userId)
    {
        $planet->update(['user_id' => $userId ?: null]);

        if (! $userId) {
            return;
        }

        $planet = Planet::find($planet->id);

        $planet->grids()->where('type', Grid::TYPE_CENTRAL)->first()?->update([
            'building_id' => Building::where('type', Building::TYPE_CENTRAL)->value('id'),
            'level' => 1,
        ]);
    }

    protected static function checkPosition($class, $model, array $values)
    {
        $errors = [];

        foreach ([Planet::class, Star::class] as $other) {
            $query = $other::where('x', $values['x'])->where('y', $values['y']);

            if ($other === $class) {
                $query->whereKeyNot($model->id);
            }

            if ($query->exists()) {
                $errors['x'] = 'An dieser Position gibt es bereits einen Himmelskörper.';
            }
        }

        return $errors;
    }

    /**
     * An entry can exist only once.
     */
    public static function checkPair($class, $model, array $values, $first, $second)
    {
        if ($model->exists) {
            return [];
        }

        return $class::where($first, $values[$first])->where($second, $values[$second])->exists()
            ? [$second => 'Diesen Eintrag gibt es schon. Bitte bearbeite den vorhandenen.']
            : [];
    }
}
