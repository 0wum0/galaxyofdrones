<?php

namespace App\Admin\Sections;

use App\Admin\Field;
use App\Admin\Section;
use App\Contracts\Starmap\Renderer;
use App\Game\StateManager;
use App\Models\Building;
use App\Models\Construction;
use App\Models\Grid;
use App\Models\Planet;
use App\Models\Resource;
use App\Models\Unit;
use App\Models\Upgrade;
use App\Models\User;
use App\Support\Appearance;
use Illuminate\Database\Eloquent\Model;

class Content
{
    const GROUP = 'Spielinhalte';

    const BUILDING_TYPES = [
        Building::TYPE_CENTRAL => 'Zentrale',
        Building::TYPE_MINER => 'Mine (auf Rohstofffeldern)',
        Building::TYPE_PRODUCER => 'Energieproduktion',
        Building::TYPE_CONTAINER => 'Lager',
        Building::TYPE_TRADER => 'Handel',
        Building::TYPE_TRAINER => 'Einheitenproduktion',
        Building::TYPE_SCOUT => 'Aufklärung',
        Building::TYPE_DEFENSIVE => 'Verteidigung',
        Building::TYPE_SUPPORT => 'Unterstützung',
    ];

    const UNIT_TYPES = [
        Unit::TYPE_TRANSPORTER => 'Transporter',
        Unit::TYPE_SCOUT => 'Aufklärer',
        Unit::TYPE_FIGHTER => 'Jäger',
        Unit::TYPE_HEAVY_FIGHTER => 'Schwerer Jäger',
        Unit::TYPE_SETTLER => 'Siedler',
        Unit::TYPE_MINER => 'Bergbaudrohne',
        Unit::TYPE_SENTRY => 'Wächter (bleibt auf dem Planeten)',
    ];

    /**
     * Get the sections.
     *
     * @return Section[]
     */
    public static function sections()
    {
        return [
            static::buildings(),
            static::units(),
            static::resources(),
        ];
    }

    protected static function buildings()
    {
        return new Section(
            key: 'gebaeude',
            group: static::GROUP,
            title: 'Gebäude',
            singular: 'Gebäude',
            icon: 'fa-building',
            model: Building::class,
            label: fn ($building) => $building->translation('name'),
            isSmall: true,
            sort: ['_lft', 'asc'],
            filters: ['type'],
            help: 'Alle Werte gelten für die höchste Stufe, niedrigere Stufen werden daraus berechnet. Zeiten sind in Sekunden bei Geschwindigkeit 1×. Nach dem Speichern werden alle Planeten neu berechnet.',
            columns: [
                'Name' => fn ($building) => $building->translation('name'),
                'Art' => fn ($building) => static::BUILDING_TYPES[$building->type] ?? $building->type,
                'Stufen' => 'end_level',
                'Kosten' => 'construction_cost',
                'Bauzeit' => fn ($building) => static::duration($building->getRawOriginal('construction_time')),
            ],
            fields: [
                Field::translated('name', 'Name'),
                Field::translated('description', 'Beschreibung', true)->optional(),
                Field::select('type', 'Art', static::BUILDING_TYPES)
                    ->help('Bestimmt, welche der Werte unten eine Wirkung haben.'),
                Field::relation('parent_id', 'Voraussetzung', 'gebaeude')->optional()
                    ->help('Dieses Gebäude muss auf dem Planeten stehen. Nur die Zentrale hat keine Voraussetzung.'),
                static::spriteField('building'),
                Field::int('end_level', 'Höchste Stufe', 1, 1000)->default(10),
                Field::int('limit', 'Höchstzahl pro Planet', 1, 25)->optional()->help('Leer = unbegrenzt'),
                Field::int('construction_cost', 'Kosten (Energie)')->default(5000),
                Field::int('construction_time', 'Bauzeit (Sekunden)')->default(100000),
                Field::int('construction_experience', 'Erfahrung')->default(1000),
                Field::int('capacity', 'Lagerplatz für Rohstoffe')->optional(),
                Field::int('supply', 'Platz für Einheiten')->optional(),
                Field::int('mining_rate', 'Abbau pro Stunde')->optional(),
                Field::int('production_rate', 'Energie pro Stunde')->optional(),
                Field::int('defense', 'Verteidigung')->optional(),
                Field::int('detection', 'Aufklärung')->optional(),
                Field::decimal('defense_bonus', 'Verteidigungsbonus', 0, 100)->optional()->help('0,5 = 50 %'),
                Field::decimal('construction_time_bonus', 'Bauzeit-Bonus', 0, 1)->optional()->help('0,5 = 50 % kürzere Bauzeit'),
                Field::decimal('trade_time_bonus', 'Handelszeit-Bonus', 0, 1)->optional()->help('0,5 = 50 % kürzere Flugzeit'),
                Field::decimal('train_time_bonus', 'Produktionszeit-Bonus', 0, 1)->optional()->help('0,5 = 50 % kürzere Produktion'),
                Field::decimal('mining_bonus', 'Abbau-Bonus (Unterstützung)', 0, 10)->optional()->help('0,2 = alle Minen des Planeten fördern 20 % mehr'),
                Field::decimal('repair_bonus', 'Reparatur-Bonus (Unterstützung)', 0, 1)->optional()->help('0,2 = 20 % der verlorenen Drohnen werden nach einer gewonnenen Verteidigung gerettet'),
                Field::decimal('research_time_bonus', 'Forschungszeit-Bonus (Unterstützung)', 0, 1)->optional()->help('0,05 = 5 % kürzere Forschung im ganzen Reich'),
            ],
            check: function (Building $building, array $values) {
                $errors = [];

                if ($values['type'] == Building::TYPE_CENTRAL) {
                    if ($values['parent_id']) {
                        $errors['parent_id'] = 'Die Zentrale darf keine Voraussetzung haben.';
                    }

                    if (Building::where('type', Building::TYPE_CENTRAL)->whereKeyNot($building->id)->exists()) {
                        $errors['type'] = 'Es kann nur eine Zentrale geben.';
                    }
                } else {
                    if (! $values['parent_id']) {
                        $errors['parent_id'] = 'Ohne Voraussetzung kann das Gebäude nie gebaut werden.';
                    }

                    if ($building->exists && $building->type == Building::TYPE_CENTRAL) {
                        $errors['type'] = 'Das Spiel braucht genau eine Zentrale.';
                    }
                }

                if ($building->exists && $values['parent_id']) {
                    if ($building->descendants()->pluck('id')->push($building->id)->contains($values['parent_id'])) {
                        $errors['parent_id'] = 'Ein Gebäude kann nicht von sich selbst abhängen.';
                    }
                }

                if ($building->exists && $building->type != $values['type'] && $building->grids()->exists()) {
                    $isMiner = $building->type == Building::TYPE_MINER || $values['type'] == Building::TYPE_MINER;

                    if ($isMiner) {
                        $errors['type'] = 'Das Gebäude steht bereits auf Planeten und kann nicht zur Mine oder zu etwas anderem werden.';
                    }
                }

                return $errors;
            },
            saved: function (Building $building) {
                // The state of the planets can not have a level which no longer exists.
                Grid::where('building_id', $building->id)
                    ->where('level', '>', $building->end_level)
                    ->toBase()
                    ->update(['level' => $building->end_level]);

                Upgrade::whereIn('grid_id', Grid::where('building_id', $building->id)
                    ->where('level', '>=', $building->end_level)
                    ->select('id'))->delete();

                app(StateManager::class)->syncAll();
            },
            blocker: function (Building $building) {
                if ($building->type == Building::TYPE_CENTRAL) {
                    return 'Das Spiel braucht genau eine Zentrale.';
                }

                if ($building->children()->exists()) {
                    return 'Andere Gebäude haben dieses Gebäude als Voraussetzung. Ändere sie zuerst.';
                }

                if (Grid::where('building_id', $building->id)->exists() || Construction::where('building_id', $building->id)->exists()) {
                    return 'Das Gebäude steht auf Planeten oder wird gerade gebaut.';
                }
            },
            related: ['Felder mit diesem Gebäude' => ['felder', 'building_id']],
        );
    }

    protected static function units()
    {
        return new Section(
            key: 'einheiten',
            group: static::GROUP,
            title: 'Einheiten',
            singular: 'Einheit',
            icon: 'fa-fighter-jet',
            model: Unit::class,
            label: fn ($unit) => $unit->translation('name'),
            isSmall: true,
            sort: ['sort_order', 'asc'],
            filters: ['type', 'is_unlocked'],
            help: 'Zeiten sind in Sekunden bei Geschwindigkeit 1×.',
            columns: [
                'Name' => fn ($unit) => $unit->translation('name'),
                'Art' => fn ($unit) => static::UNIT_TYPES[$unit->type] ?? $unit->type,
                'Angriff' => 'attack',
                'Verteidigung' => 'defense',
                'Kosten' => 'train_cost',
                'Von Anfang an' => 'is_unlocked',
            ],
            fields: [
                Field::translated('name', 'Name'),
                Field::translated('description', 'Beschreibung', true)->optional(),
                Field::select('type', 'Art', static::UNIT_TYPES),
                static::spriteField('unit'),
                Field::bool('is_unlocked', 'Von Anfang an freigeschaltet')
                    ->help('Sonst muss die Einheit erforscht werden.'),
                static::sortField(),
                Field::int('attack', 'Angriff'),
                Field::int('defense', 'Verteidigung'),
                Field::int('speed', 'Geschwindigkeit', 1, 100000),
                Field::int('supply', 'Platzbedarf', 1, 1000000),
                Field::int('capacity', 'Ladung', 0)->optional(),
                Field::int('detection', 'Aufklärung', 0)->optional(),
                Field::select('ability', 'Besondere Fähigkeit', [
                    Unit::ABILITY_MINING => 'Bergbau: baut Asteroiden ab',
                    Unit::ABILITY_SENSOR => 'Sensor: der Planet sieht Flotten weiter entfernt',
                    Unit::ABILITY_STEALTH => 'Tarnung: für Fremde unsichtbar',
                    Unit::ABILITY_REPAIR => 'Reparatur: rettet Drohnen nach einem Sieg',
                    Unit::ABILITY_BREAKER => 'Schildbrecher: schwächt Verteidigungsgebäude',
                ])->optional(),
                Field::int('train_cost', 'Kosten (Energie)')->default(100),
                Field::int('train_time', 'Produktionszeit (Sekunden)')->default(1000),
                Field::int('research_cost', 'Forschungskosten')->optional(),
                Field::int('research_time', 'Forschungszeit (Sekunden)')->optional(),
                Field::int('research_experience', 'Erfahrung für die Forschung')->optional(),
            ],
            check: function (Unit $unit, array $values) {
                $errors = static::checkResearch($values);

                if ($unit->exists && $unit->type != $values['type'] && static::isLastUnit($unit)) {
                    $errors['type'] = 'Das Spiel braucht mindestens eine Einheit dieser Art.';
                }

                return $errors;
            },
            saved: fn (Unit $unit) => static::unlock($unit, 'units'),
            blocker: function (Unit $unit) {
                if (static::isLastUnit($unit)) {
                    return 'Das Spiel braucht mindestens eine Einheit dieser Art.';
                }

                if ($unit->populations()->exists() || $unit->trainings()->exists() || $unit->users()->wherePivot('quantity', '>', 0)->exists()) {
                    return 'Spieler besitzen diese Einheit oder produzieren sie gerade.';
                }
            },
            related: ['Einheiten auf Planeten' => ['truppen', 'unit_id']],
        );
    }

    protected static function resources()
    {
        return new Section(
            key: 'rohstoffe',
            group: static::GROUP,
            title: 'Rohstoffe',
            singular: 'Rohstoff',
            icon: 'fa-gem',
            model: Resource::class,
            label: fn ($resource) => $resource->translation('name'),
            isSmall: true,
            sort: ['sort_order', 'asc'],
            help: 'Neue Spieler starten auf kleinen Planeten mit dem ersten freigeschalteten Rohstoff.',
            columns: [
                'Name' => fn ($resource) => $resource->translation('name'),
                'Häufigkeit' => 'frequency',
                'Wert' => 'efficiency',
                'Planeten' => fn ($resource) => $resource->planets()->count(),
                'Von Anfang an' => 'is_unlocked',
            ],
            fields: [
                Field::translated('name', 'Name'),
                Field::translated('description', 'Beschreibung', true)->optional(),
                static::spriteField('resource'),
                Field::bool('is_unlocked', 'Von Anfang an freigeschaltet')
                    ->help('Sonst muss der Rohstoff erforscht werden.'),
                static::sortField(),
                Field::decimal('frequency', 'Häufigkeit', 0.0001, 1000)->default(0.1)
                    ->help('Anteil an den Planeten, wenn die Galaxie erzeugt wird, und Menge in Missionen.'),
                Field::decimal('efficiency', 'Wert (Energie pro Stück)', 0, 100000)->default(1),
                Field::int('research_cost', 'Forschungskosten')->optional(),
                Field::int('research_time', 'Forschungszeit (Sekunden)')->optional(),
                Field::int('research_experience', 'Erfahrung für die Forschung')->optional(),
            ],
            check: function (Resource $resource, array $values) {
                $errors = static::checkResearch($values);

                if (! $values['is_unlocked'] && static::isLastResource($resource)) {
                    $errors['is_unlocked'] = 'Mindestens ein Rohstoff muss von Anfang an freigeschaltet sein.';
                }

                return $errors;
            },
            saved: function (Resource $resource, array $changed) {
                static::unlock($resource, 'resources');

                if (in_array('sprite_id', $changed)) {
                    app(Renderer::class)->clear();
                }
            },
            blocker: function (Resource $resource) {
                if (static::isLastResource($resource)) {
                    return 'Mindestens ein Rohstoff muss von Anfang an freigeschaltet sein.';
                }

                if ($resource->planets()->exists()) {
                    return 'Es gibt Planeten mit diesem Rohstoff. Gib ihnen zuerst einen anderen.';
                }

                if ($resource->stocks()->where('quantity', '>', 0)->exists() || $resource->users()->wherePivot('quantity', '>', 0)->exists()) {
                    return 'Spieler besitzen diesen Rohstoff noch.';
                }
            },
            related: ['Planeten mit diesem Rohstoff' => ['planeten', 'resource_id']],
        );
    }

    /**
     * Get the field of the image.
     */
    protected static function spriteField($name)
    {
        $model = ['building' => Building::class, 'unit' => Unit::class, 'resource' => Resource::class][$name];

        return Field::select('sprite_id', 'Aussehen', function () use ($name, $model) {
            $names = $model::all()
                ->reverse()
                ->mapWithKeys(fn ($item) => [Appearance::image($name, $item) => $item->translation('name')]);

            $options = [];

            for ($i = 1; $i <= Appearance::COUNTS[$name]; ++$i) {
                $options[$i] = 'Bild '.$i.(isset($names[$i]) ? " ({$names[$i]})" : '');
            }

            return $options;
        })->optional()->help('Leer = Standardbild');
    }

    protected static function sortField()
    {
        return Field::int('sort_order', 'Reihenfolge', 1, 100000)->optional()
            ->help('Leer = am Ende')
            ->write(function (Model $model, $value) {
                $model->sort_order = $value ?? $model->newQuery()->max('sort_order') + 1;
            });
    }

    protected static function checkResearch(array $values)
    {
        $errors = [];

        if (! $values['is_unlocked']) {
            foreach (['research_cost', 'research_time', 'research_experience'] as $name) {
                if ($values[$name] === null) {
                    $errors[$name] = 'Bitte ausfüllen, wenn die Freischaltung erforscht werden muss.';
                }
            }
        }

        return $errors;
    }

    /**
     * The players who already play get the unlocked item too.
     */
    protected static function unlock(Model $item, $relation)
    {
        if (! $item->is_unlocked) {
            return;
        }

        User::whereNotNull('started_at')
            ->whereDoesntHave($relation, fn ($query) => $query->whereKey($item->getKey()))
            ->chunkById(500, function ($users) use ($item) {
                $item->users()->attach($users->modelKeys(), ['is_researched' => true, 'quantity' => 0]);
            });

        $item->users()->newPivotStatement()
            ->where($item->users()->getForeignPivotKeyName(), $item->getKey())
            ->update(['is_researched' => true]);
    }

    protected static function isLastUnit(Unit $unit)
    {
        return in_array($unit->type, [Unit::TYPE_TRANSPORTER, Unit::TYPE_SCOUT, Unit::TYPE_SETTLER])
            && ! Unit::where('type', $unit->type)->whereKeyNot($unit->id)->exists();
    }

    protected static function isLastResource(Resource $resource)
    {
        return ($resource->is_unlocked || ! $resource->exists)
            && ! Resource::where('is_unlocked', true)->whereKeyNot($resource->id)->exists();
    }

    /**
     * Format the seconds.
     *
     * @return string
     */
    public static function duration($seconds)
    {
        $days = intdiv((int) $seconds, 86400);

        return ($days ? "{$days} T " : '').gmdate('H:i:s', (int) $seconds % 86400);
    }
}
