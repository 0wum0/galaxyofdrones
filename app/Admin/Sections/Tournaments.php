<?php

namespace App\Admin\Sections;

use App\Admin\Field;
use App\Admin\Section;
use App\Game\TournamentManager;
use App\Models\Tournament;
use App\Models\TournamentScore;
use Carbon\Carbon;

/**
 * The tournaments of the week.
 */
class Tournaments
{
    const GROUP = 'Turniere';

    /**
     * Get the sections.
     *
     * @return Section[]
     */
    public static function sections()
    {
        return [
            static::tournaments(),
            static::scores(),
        ];
    }

    protected static function tournaments()
    {
        $names = collect(TournamentManager::TYPES)->map(fn ($item, $type) => trans("messages.tournament.types.{$type}.name"))->all();

        return new Section(
            key: 'turniere',
            group: static::GROUP,
            title: 'Wochen-Turniere',
            singular: 'Turnier',
            icon: 'fa-trophy',
            model: Tournament::class,
            label: fn ($tournament) => "{$tournament->name} bis {$tournament->ended_at->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y')}",
            canCreate: false,
            filters: ['type'],
            sort: ['id', 'desc'],
            help: 'Jeden Montag beginnt von selbst ein Turnier mit einem anderen Ziel. Pokale und Belohnungen werden am Ende automatisch verteilt. Ein- und ausschalten kannst du es unter „Einstellungen“.',
            columns: [
                'Ziel' => fn ($tournament) => $tournament->name,
                'Beginn' => 'starts_at',
                'Ende' => 'ended_at',
                'Zustand' => fn ($tournament) => $tournament->finished_at ? 'beendet' : 'läuft',
                'Spieler' => fn ($tournament) => $tournament->scores()->where('points', '>', 0)->count(),
                'Sieger' => fn ($tournament) => $tournament->scores()->where('place', 1)->first()?->user->username,
            ],
            fields: [
                Field::select('type', 'Ziel', $names)->readonly(),
                Field::datetime('starts_at', 'Beginn')->readonly(),
                Field::datetime('ended_at', 'Ende')
                    ->help('Stelle „jetzt“ ein, um das Turnier zu beenden. Der Cronjob verteilt dann in der nächsten Minute die Belohnungen und startet das nächste Turnier.'),
            ],
            check: fn (Tournament $tournament, array $values) => $tournament->finished_at
                && ! Carbon::parse($values['ended_at'], config('game.admin_timezone'))->equalTo($tournament->ended_at)
                    ? ['ended_at' => 'Dieses Turnier ist schon beendet.']
                    : [],
            related: [
                'Punkte' => ['turnier-punkte', 'tournament_id'],
            ],
        );
    }

    protected static function scores()
    {
        return new Section(
            key: 'turnier-punkte',
            group: static::GROUP,
            title: 'Turnier-Punkte',
            singular: 'Ergebnis',
            icon: 'fa-medal',
            model: TournamentScore::class,
            canCreate: false,
            search: ['user.username'],
            filters: ['tournament_id', 'user_id'],
            sort: ['id', 'desc'],
            with: ['tournament', 'user'],
            help: 'Hat jemand betrogen, kannst du hier die Punkte ändern oder das Ergebnis löschen. Gesperrte Spieler werden bei der Auswertung ausgelassen. Aus den Plätzen 1 bis 3 entstehen die Pokale auf der Spielerkarte.',
            columns: [
                'Turnier' => fn ($score) => $score->tournament->name,
                'Spieler' => fn ($score) => $score->user->username,
                'Punkte' => 'points',
                'Etappe' => 'stage',
                'Platz' => 'place',
            ],
            fields: [
                Field::relation('tournament_id', 'Turnier', 'turniere')->readonly(),
                Field::relation('user_id', 'Spieler', 'spieler')->readonly(),
                Field::int('points', 'Punkte', 0),
                Field::int('stage', 'Abgeholte Etappen')->readonly(),
                Field::int('place', 'Platz')->readonly(),
            ],
        );
    }
}
