<?php

namespace App\Admin\Sections;

use App\Admin\Field;
use App\Admin\Section;
use App\Game\SeasonManager;
use App\Models\Season;
use App\Models\SeasonResult;
use Carbon\Carbon;

/**
 * The seasons. These sections always show the main game.
 */
class Seasons
{
    const GROUP = 'Saisons';

    const STATES = [
        Season::STATE_PLANNED => 'geplant',
        Season::STATE_BUILDING => 'wird vorbereitet',
        Season::STATE_RUNNING => 'läuft',
        Season::STATE_FINISHED => 'beendet',
    ];

    /**
     * Get the sections.
     *
     * @return Section[]
     */
    public static function sections()
    {
        return [
            static::seasons(),
            static::results(),
        ];
    }

    protected static function seasons()
    {
        $default = fn ($name) => fn () => app(SeasonManager::class)->defaults(Carbon::now()->startOfMinute()->addHour())[$name];

        return new Section(
            key: 'saisons',
            group: static::GROUP,
            title: 'Saisons',
            singular: 'Saison',
            icon: 'fa-hourglass-half',
            model: Season::class,
            label: fn ($season) => "Saison {$season->number}",
            help: 'Saisons beginnen und enden von selbst. Die Regeln für neue Saisons stehen unter „Einstellungen“. Die Galaxie der laufenden Saison verwaltest du oben über „Saison verwalten“.',
            columns: [
                'Nummer' => 'number',
                'Zustand' => fn ($season) => static::STATES[$season->state],
                'Beginn' => 'starts_at',
                'Ende' => 'ended_at',
                'Artefakt bei' => fn ($season) => $season->state === Season::STATE_RUNNING ? $season->holder_name : null,
                'Sieger' => 'winner_name',
            ],
            fields: [
                Field::int('number', 'Nummer', 1)->default($default('number'))->rules('unique:seasons,number')->readonlyOnEdit(),
                Field::select('state', 'Zustand', static::STATES)->readonly(),
                Field::datetime('starts_at', 'Beginn')->default($default('starts_at'))
                    ->help('Eine geplante Saison beginnt erst, wenn die laufende beendet ist.'),
                Field::datetime('artifact_at', 'Das Artefakt erscheint')->default($default('artifact_at')),
                Field::datetime('ended_at', 'Ende')->default($default('ended_at'))
                    ->help('Stelle „jetzt“ ein, um die Saison zu beenden. Die Belohnungen werden dann sofort verteilt.'),
                Field::decimal('speed', 'Tempo gegenüber dem Hauptspiel', 1, 100)->default($default('speed')),
                Field::int('hold_time', 'So lange muss man das Artefakt halten (Sekunden)', 600, 31536000)->default($default('hold_time')),
                Field::int('size', 'Größe der Galaxie (Prozent)', 2, 100)->default($default('size'))->readonlyOnEdit(),
                Field::int('bot_count', 'Bots', 0, 50)->default($default('bot_count'))->readonlyOnEdit(),
            ],
            check: function (Season $season, array $values) {
                if ($season->state === Season::STATE_FINISHED) {
                    $isSame = collect($values)->only(['starts_at', 'artifact_at', 'ended_at'])->every(
                        fn ($value, $name) => Carbon::parse($value, config('game.admin_timezone'))->equalTo($season->{$name})
                    );

                    return $isSame ? [] : ['ended_at' => 'Diese Saison ist schon beendet.'];
                }

                return Carbon::parse($values['ended_at']) <= Carbon::parse($values['starts_at'])
                    ? ['ended_at' => 'Das Ende muss nach dem Beginn liegen.']
                    : [];
            },
            blocker: fn (Season $season) => in_array($season->state, [Season::STATE_BUILDING, Season::STATE_RUNNING], true)
                ? 'Diese Saison läuft noch. Beende sie zuerst.'
                : null,
            related: [
                'Ergebnisse' => ['saison-ergebnisse', 'season_id'],
            ],
        );
    }

    protected static function results()
    {
        return new Section(
            key: 'saison-ergebnisse',
            group: static::GROUP,
            title: 'Saison-Ergebnisse',
            singular: 'Ergebnis',
            icon: 'fa-medal',
            model: SeasonResult::class,
            canCreate: false,
            search: ['user.username'],
            filters: ['season_id', 'user_id'],
            with: ['season', 'user'],
            help: 'Aus den Ergebnissen entstehen die Erfolge „Beendete Saisons“ und „Gewonnene Saisons“.',
            columns: [
                'Saison' => fn ($result) => $result->season->number,
                'Spieler' => fn ($result) => $result->user->username,
                'Platz' => 'place',
                'Stufe' => 'level',
                'Planeten' => 'planet_count',
                'Energie' => 'energy',
                'Solarion' => 'solarion',
            ],
            fields: [
                Field::relation('season_id', 'Saison', 'saisons')->readonly(),
                Field::relation('user_id', 'Spieler', 'spieler')->readonly(),
                Field::int('place', 'Platz', 1),
                Field::int('level', 'Stufe')->readonly(),
                Field::int('planet_count', 'Planeten')->readonly(),
                Field::int('energy', 'Energie')->readonly(),
                Field::int('solarion', 'Solarion')->readonly(),
            ],
        );
    }
}
