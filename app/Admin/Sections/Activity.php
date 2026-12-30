<?php

namespace App\Admin\Sections;

use App\Admin\Field;
use App\Admin\Section;
use App\Game\MissionManager;
use App\Models\Building;
use App\Models\Construction;
use App\Models\Expedition;
use App\Models\Grid;
use App\Models\Mission;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Research;
use App\Models\Resource;
use App\Models\Training;
use App\Models\Unit;
use App\Models\Upgrade;
use App\Models\User;
use Carbon\Carbon;

class Activity
{
    const GROUP = 'Laufendes';

    const MOVEMENT_TYPES = [
        Movement::TYPE_SCOUT => 'Aufklärung',
        Movement::TYPE_ATTACK => 'Angriff',
        Movement::TYPE_OCCUPY => 'Besetzung',
        Movement::TYPE_SUPPORT => 'Verlegung',
        Movement::TYPE_TRANSPORT => 'Transport',
        Movement::TYPE_TRADE => 'Handel (zum Mutterschiff)',
        Movement::TYPE_PATROL => 'Patrouille (zum Mutterschiff)',
        Movement::TYPE_INTERCEPT => 'Abfangen im All',
        Movement::TYPE_ESCORT => 'Begleitschutz',
        Movement::TYPE_SALVAGE => 'Bergung',
        Movement::TYPE_SIEGE => 'Belagerung',
        Movement::TYPE_GUARD => 'Wache am Großbau',
        Movement::TYPE_STATION => 'Schutzflotte bei Verbündeten',
        Movement::TYPE_JOIN => 'Angriff im Verband',
        Movement::TYPE_MOON => 'Flug zu einem Mond',
        Movement::TYPE_DELIVERY => 'Lieferung vom Marktplatz',
    ];

    /**
     * Get the sections.
     *
     * @return Section[]
     */
    public static function sections()
    {
        return [
            static::movements(),
            static::constructions(),
            static::upgrades(),
            static::trainings(),
            static::researches(),
            static::missions(),
            static::expeditions(),
        ];
    }

    protected static function movements()
    {
        return new Section(
            key: 'flotten',
            group: static::GROUP,
            title: 'Flotten',
            singular: 'Flotte',
            icon: 'fa-rocket',
            model: Movement::class,
            search: ['user.username', 'start.name', 'end.name'],
            filters: ['user_id', 'type', 'start_id', 'end_id'],
            with: ['user', 'start', 'end'],
            sort: ['ended_at', 'asc'],
            canFinish: true,
            help: 'Die Einheiten einer hier angelegten Flotte werden dem Spieler nicht abgezogen. Beim Löschen verschwinden Einheiten und Ladung ersatzlos.',
            columns: [
                'Spieler' => fn ($movement) => $movement->user?->username,
                'Art' => fn ($movement) => static::MOVEMENT_TYPES[$movement->type] ?? $movement->type,
                'Von' => fn ($movement) => $movement->start?->display_name,
                'Nach' => fn ($movement) => $movement->end?->display_name,
                'Ankunft' => 'ended_at',
            ],
            fields: [
                Field::relation('user_id', 'Spieler', 'spieler'),
                Field::select('type', 'Art', static::MOVEMENT_TYPES),
                Field::relation('start_id', 'Von', 'planeten'),
                Field::relation('end_id', 'Nach', 'planeten')->rules('different:start_id'),
                static::endedAt('Ankunft'),
                Field::quantities('units', 'Einheiten', 'einheiten'),
                Field::quantities('resources', 'Ladung', 'rohstoffe'),
            ],
            check: function (Movement $movement, array $values) {
                $errors = [];
                $user = User::find($values['user_id']);

                if (in_array($values['type'], [Movement::TYPE_INTERCEPT, Movement::TYPE_ESCORT, Movement::TYPE_SALVAGE, Movement::TYPE_DELIVERY, Movement::TYPE_SIEGE, Movement::TYPE_GUARD, Movement::TYPE_STATION, Movement::TYPE_JOIN, Movement::TYPE_MOON])) {
                    return ['type' => 'Diese Flotten starten nur im Spiel.'];
                }

                $end = Planet::find($values['end_id']);

                // A returning fleet starts at a foreign planet.
                if ($values['type'] != Movement::TYPE_SUPPORT && Planet::find($values['start_id'])->user_id != $user->id) {
                    $errors['start_id'] = 'Der Startplanet muss dem Spieler gehören.';
                }

                if (in_array($values['type'], [Movement::TYPE_TRADE, Movement::TYPE_PATROL]) && $end->id != $user->capital_id) {
                    $errors['end_id'] = 'Handel und Patrouille führen immer zum Hauptplaneten des Spielers.';
                }

                if (in_array($values['type'], [Movement::TYPE_SUPPORT, Movement::TYPE_TRANSPORT]) && ! $end->user_id) {
                    $errors['end_id'] = 'Der Zielplanet braucht einen Besitzer.';
                }

                if (! collect($values['units'])->contains(fn ($unit) => (int) ($unit['quantity'] ?? 0) > 0)) {
                    $errors['units'] = 'Eine Flotte braucht mindestens eine Einheit.';
                }

                return $errors;
            },
        );
    }

    protected static function constructions()
    {
        return new Section(
            key: 'bauten',
            group: static::GROUP,
            title: 'Bauten',
            singular: 'Bau',
            icon: 'fa-wrench',
            model: Construction::class,
            filters: ['building_id'],
            with: ['building', 'grid.planet.user'],
            sort: ['ended_at', 'asc'],
            canFinish: true,
            columns: [
                'Spieler' => fn ($construction) => $construction->grid?->planet?->user?->username,
                'Planet' => fn ($construction) => $construction->grid?->planet?->display_name,
                'Gebäude' => fn ($construction) => $construction->building?->translation('name'),
                'Fertig' => 'ended_at',
            ],
            fields: [
                Field::relation('grid_id', 'Feld', 'felder')->rules('unique:constructions')->readonlyOnEdit(),
                Field::relation('building_id', 'Gebäude', 'gebaeude')->write(fn ($construction, $value) => $construction->fill(['building_id' => $value, 'level' => 1])),
                static::endedAt('Fertig'),
            ],
            check: function (Construction $construction, array $values) {
                $grid = $construction->exists ? $construction->grid : Grid::find($values['grid_id']);
                $building = Building::find($values['building_id']);

                if (! $grid->planet->user_id || $grid->building_id) {
                    return ['grid_id' => 'Das Feld muss frei sein und einem Spieler gehören.'];
                }

                if ($building->type == Building::TYPE_CENTRAL || $grid->type == Grid::TYPE_CENTRAL
                    || ($building->type == Building::TYPE_MINER) !== ($grid->type == Grid::TYPE_RESOURCE)) {
                    return ['building_id' => 'Dieses Gebäude passt nicht auf das Feld.'];
                }

                return [];
            },
        );
    }

    protected static function upgrades()
    {
        return new Section(
            key: 'ausbauten',
            group: static::GROUP,
            title: 'Ausbauten',
            singular: 'Ausbau',
            icon: 'fa-arrow-circle-up',
            model: Upgrade::class,
            with: ['grid.planet.user', 'grid.building'],
            sort: ['ended_at', 'asc'],
            canFinish: true,
            columns: [
                'Spieler' => fn ($upgrade) => $upgrade->grid?->planet?->user?->username,
                'Planet' => fn ($upgrade) => $upgrade->grid?->planet?->display_name,
                'Gebäude' => fn ($upgrade) => $upgrade->grid?->building?->translation('name'),
                'Neue Stufe' => 'level',
                'Fertig' => 'ended_at',
            ],
            fields: [
                Field::relation('grid_id', 'Feld', 'felder')->rules('unique:upgrades')->readonlyOnEdit()
                    ->write(fn ($upgrade, $value) => $upgrade->fill(['grid_id' => $value, 'level' => Grid::find($value)->level + 1])),
                static::endedAt('Fertig'),
            ],
            check: function (Upgrade $upgrade, array $values) {
                $grid = $upgrade->exists ? $upgrade->grid : Grid::find($values['grid_id']);

                return ! $grid->planet->user_id || ! $grid->building || $grid->level >= $grid->building->end_level
                    ? ['grid_id' => 'Auf dem Feld muss ein Gebäude stehen, das noch ausgebaut werden kann.']
                    : [];
            },
        );
    }

    protected static function trainings()
    {
        return new Section(
            key: 'produktion',
            group: static::GROUP,
            title: 'Einheitenproduktion',
            singular: 'Produktion',
            icon: 'fa-industry',
            model: Training::class,
            filters: ['unit_id'],
            with: ['unit', 'grid.planet.user'],
            sort: ['ended_at', 'asc'],
            canFinish: true,
            columns: [
                'Spieler' => fn ($training) => $training->grid?->planet?->user?->username,
                'Planet' => fn ($training) => $training->grid?->planet?->display_name,
                'Einheit' => fn ($training) => $training->unit?->translation('name'),
                'Anzahl' => 'quantity',
                'Fertig' => 'ended_at',
            ],
            fields: [
                Field::relation('grid_id', 'Feld', 'felder')->rules('unique:trainings')->readonlyOnEdit(),
                Field::relation('unit_id', 'Einheit', 'einheiten'),
                Field::int('quantity', 'Anzahl', 1),
                static::endedAt('Fertig'),
            ],
            check: function (Training $training, array $values) {
                $grid = $training->exists ? $training->grid : Grid::find($values['grid_id']);

                return ! $grid->planet->user_id || $grid->building?->type != Building::TYPE_TRAINER
                    ? ['grid_id' => 'Auf dem Feld muss ein Gebäude für die Einheitenproduktion stehen.']
                    : [];
            },
        );
    }

    protected static function researches()
    {
        return new Section(
            key: 'forschungen',
            group: static::GROUP,
            title: 'Forschungen',
            singular: 'Forschung',
            icon: 'fa-flask',
            model: Research::class,
            search: ['user.username'],
            filters: ['user_id'],
            with: ['user', 'researchable'],
            sort: ['ended_at', 'asc'],
            canFinish: true,
            columns: [
                'Spieler' => fn ($research) => $research->user?->username,
                'Forschung' => fn ($research) => $research->researchable?->translation('name'),
                'Fertig' => 'ended_at',
            ],
            fields: [
                Field::relation('user_id', 'Spieler', 'spieler')->readonlyOnEdit(),
                Field::select('researchable', 'Forschung', function () {
                    $options = [];

                    foreach (['einheit' => Unit::class, 'rohstoff' => Resource::class] as $key => $class) {
                        foreach ($class::orderBy('sort_order')->get() as $item) {
                            $options["{$key}-{$item->id}"] = $item->translation('name');
                        }
                    }

                    return $options;
                })->read(function (Research $research) {
                    return ($research->researchable_type === Unit::class ? 'einheit-' : 'rohstoff-').$research->researchable_id;
                })->write(function (Research $research, $value) {
                    [$key, $id] = explode('-', $value);

                    $research->researchable()->associate($key === 'einheit' ? Unit::find($id) : Resource::find($id));
                }),
                static::endedAt('Fertig'),
            ],
        );
    }

    protected static function missions()
    {
        return new Section(
            key: 'missionen',
            group: static::GROUP,
            title: 'Missionen',
            singular: 'Mission',
            icon: 'fa-tasks',
            model: Mission::class,
            search: ['user.username'],
            filters: ['user_id'],
            with: ['user', 'resources'],
            help: 'Alle 6 Stunden bekommt jeder Spieler automatisch eine neue Mission.',
            columns: [
                'Spieler' => fn ($mission) => $mission->user?->username,
                'Verlangt' => fn ($mission) => static::summary($mission->resources),
                'Energie' => 'energy',
                'Erfahrung' => 'experience',
                'Endet' => 'ended_at',
            ],
            fields: [
                Field::relation('user_id', 'Spieler', 'spieler')->readonlyOnEdit(),
                Field::int('energy', 'Belohnung: Energie'),
                Field::int('experience', 'Belohnung: Erfahrung'),
                static::endedAt('Endet', 259200),
                Field::quantities('resources', 'Verlangte Rohstoffe', 'rohstoffe'),
            ],
            saved: function (Mission $mission) {
                static::attachMissing($mission->user, 'resources', $mission->resources()->get());

                if ($mission->wasRecentlyCreated && ! $mission->user->is_bot) {
                    app(MissionManager::class)->createMessage($mission);
                }
            },
        );
    }

    protected static function expeditions()
    {
        return new Section(
            key: 'expeditionen',
            group: static::GROUP,
            title: 'Expeditionen',
            singular: 'Expedition',
            icon: 'fa-compass',
            model: Expedition::class,
            search: ['user.username', 'star.name'],
            filters: ['user_id', 'star_id'],
            with: ['user', 'star', 'units'],
            help: 'Alle 6 Stunden bekommt jeder Spieler automatisch eine neue Expedition.',
            columns: [
                'Spieler' => fn ($expedition) => $expedition->user?->username,
                'Stern' => fn ($expedition) => $expedition->star?->name,
                'Verlangt' => fn ($expedition) => static::summary($expedition->units),
                'Solarion' => 'solarion',
                'Endet' => 'ended_at',
            ],
            fields: [
                Field::relation('user_id', 'Spieler', 'spieler')->readonlyOnEdit(),
                Field::relation('star_id', 'Stern', 'sterne')->readonlyOnEdit(),
                Field::int('solarion', 'Belohnung: Solarion')->default(1),
                Field::int('experience', 'Belohnung: Erfahrung'),
                static::endedAt('Endet', 259200),
                Field::quantities('units', 'Verlangte Einheiten', 'einheiten'),
            ],
            check: fn (Expedition $expedition, array $values) => Galaxy::checkPair(Expedition::class, $expedition, $values, 'user_id', 'star_id'),
            saved: fn (Expedition $expedition) => static::attachMissing($expedition->user, 'units', $expedition->units()->get()),
        );
    }

    /**
     * Get the time in the timezone of the admin panel.
     *
     * @return string
     */
    public static function in($seconds)
    {
        return Carbon::now(config('game.admin_timezone'))->addSeconds($seconds)->format('Y-m-d\TH:i:s');
    }

    protected static function endedAt($label, $seconds = 3600)
    {
        return Field::datetime('ended_at', $label)->default(fn () => static::in($seconds));
    }

    /**
     * The game expects an entry of the player for every required item.
     */
    protected static function attachMissing(User $user, $relation, $items)
    {
        $missing = $items->modelKeys();
        $missing = array_diff($missing, $user->{$relation}()->get()->modelKeys());

        if ($missing) {
            $user->{$relation}()->attach($missing, ['is_researched' => false, 'quantity' => 0]);
        }
    }

    protected static function summary($items)
    {
        return $items->map(fn ($item) => number_format($item->pivot->quantity, 0, ',', '.')." {$item->translation('name')}")->implode(', ');
    }
}
