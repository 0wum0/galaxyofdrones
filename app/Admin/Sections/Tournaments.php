<?php

namespace App\Admin\Sections;

use App\Admin\Field;
use App\Admin\Section;
use App\Game\TournamentManager;
use App\Models\Pass;
use App\Models\PassScore;
use App\Models\PlanetHeart;
use App\Models\Titan;
use App\Models\TitanScore;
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
            static::passes(),
            static::passScores(),
            static::titans(),
            static::titanScores(),
            static::hearts(),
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

    protected static function passes()
    {
        return new Section(
            key: 'paesse',
            group: static::GROUP,
            title: 'Galaxie-Pässe',
            singular: 'Galaxie-Pass',
            icon: 'fa-ticket-alt',
            model: Pass::class,
            label: fn ($pass) => "{$pass->name} bis {$pass->ended_at->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y')}",
            canCreate: false,
            canDelete: false,
            sort: ['id', 'desc'],
            help: 'Der nächste Pass beginnt von selbst, sobald der alte endet. Was jemand erreicht, aber nicht abgeholt hat, wird dann automatisch verteilt. Dauer und Preis stehen unter „Einstellungen“.',
            columns: [
                'Name' => fn ($pass) => $pass->name,
                'Beginn' => 'starts_at',
                'Ende' => 'ended_at',
                'Zustand' => fn ($pass) => $pass->finished_at ? 'beendet' : 'läuft',
                'Spieler' => fn ($pass) => $pass->scores()->where('points', '>', 0)->count(),
                'Gold-Reihe gekauft' => fn ($pass) => $pass->scores()->where('is_premium', true)->count(),
            ],
            fields: [
                Field::datetime('starts_at', 'Beginn')->readonly(),
                Field::datetime('ended_at', 'Ende')->help('Stelle „jetzt“ ein, um den Pass zu beenden.'),
                Field::int('price', 'Preis der Gold-Reihe', 1),
            ],
            check: fn (Pass $pass, array $values) => $pass->finished_at
                && ! Carbon::parse($values['ended_at'], config('game.admin_timezone'))->equalTo($pass->ended_at)
                    ? ['ended_at' => 'Dieser Pass ist schon beendet.']
                    : [],
            related: [
                'Punkte' => ['pass-punkte', 'pass_id'],
            ],
        );
    }

    protected static function passScores()
    {
        return new Section(
            key: 'pass-punkte',
            group: static::GROUP,
            title: 'Pass-Punkte',
            singular: 'Pass-Stand',
            icon: 'fa-star-half-alt',
            model: PassScore::class,
            canCreate: false,
            canDelete: false,
            search: ['user.username'],
            filters: ['pass_id', 'user_id'],
            sort: ['id', 'desc'],
            with: ['pass', 'user'],
            help: 'Hier kannst du jemandem Punkte geben oder die Gold-Reihe schenken.',
            columns: [
                'Pass' => fn ($score) => $score->pass->name,
                'Spieler' => fn ($score) => $score->user->username,
                'Punkte' => 'points',
                'Gold-Reihe' => 'is_premium',
            ],
            fields: [
                Field::relation('pass_id', 'Pass', 'paesse')->readonly(),
                Field::relation('user_id', 'Spieler', 'spieler')->readonly(),
                Field::int('points', 'Punkte', 0),
                Field::bool('is_premium', 'Gold-Reihe freigeschaltet'),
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

    protected static function hearts()
    {
        return new Section(
            key: 'herzen',
            group: static::GROUP,
            title: 'Herzen für Planeten',
            singular: 'Herz',
            icon: 'fa-heart',
            model: PlanetHeart::class,
            canCreate: false,
            search: ['user.username', 'owner.username'],
            filters: ['planet_id', 'user_id', 'owner_id'],
            sort: ['id', 'desc'],
            with: ['planet', 'owner', 'user'],
            help: 'Jeden Montag gewinnen die drei Planeten mit den meisten Herzen. Hat jemand betrogen, kannst du die Herzen hier vorher löschen. Anzahl und Belohnung stehen unter „Einstellungen“.',
            columns: [
                'Woche ab' => fn ($heart) => Carbon::parse($heart->week)->format('d.m.Y'),
                'Planet' => fn ($heart) => $heart->planet->display_name,
                'Besitzer' => fn ($heart) => $heart->owner->username,
                'Herz von' => fn ($heart) => $heart->user->username,
                'Ausgezählt' => 'is_counted',
            ],
            fields: [
                Field::relation('planet_id', 'Planet', 'planeten')->readonly(),
                Field::relation('owner_id', 'Besitzer', 'spieler')->readonly(),
                Field::relation('user_id', 'Herz von', 'spieler')->readonly(),
            ],
        );
    }

    protected static function titans()
    {
        $states = [Titan::STATE_RUNNING => 'läuft', Titan::STATE_WON => 'besiegt', Titan::STATE_LOST => 'entkommen'];

        return new Section(
            key: 'titanen',
            group: static::GROUP,
            title: 'Titanen',
            singular: 'Titan',
            icon: 'fa-dragon',
            model: Titan::class,
            label: fn ($titan) => "{$titan->name} vom {$titan->created_at->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y')}",
            canCreate: false,
            sort: ['id', 'desc'],
            help: 'Der Titan kommt von selbst zum Event-Abend. Tag und Uhrzeit stehen unter „Einstellungen“, sofort geht es unter „Werkzeuge“.',
            columns: [
                'Name' => fn ($titan) => $titan->name,
                'Stufe' => 'level',
                'Zustand' => fn ($titan) => $states[$titan->state],
                'Stärke' => fn ($titan) => number_format($titan->health, 0, ',', '.').' / '.number_format($titan->max_health, 0, ',', '.'),
                'Kämpfer' => fn ($titan) => $titan->scores()->count(),
                'Ende' => 'ended_at',
            ],
            fields: [
                Field::select('state', 'Zustand', $states)->readonly(),
                Field::int('level', 'Stufe', 1, 65535)->help('Der nächste Titan richtet sich danach.'),
                Field::int('health', 'Verbleibende Stärke', 0, 9000000000000000)->help('Bei 0 ist er besiegt.'),
                Field::int('max_health', 'Volle Stärke', 1, 9000000000000000),
                Field::datetime('ended_at', 'Ende'),
            ],
            check: fn (Titan $titan, array $values) => $titan->state !== Titan::STATE_RUNNING
                && ! Carbon::parse($values['ended_at'], config('game.admin_timezone'))->equalTo($titan->ended_at)
                    ? ['ended_at' => 'Dieser Kampf ist schon vorbei.']
                    : [],
            saved: fn (Titan $titan) => $titan->rifts()->update(['expires_at' => $titan->ended_at, 'max_health' => $titan->max_health]),
            blocker: fn (Titan $titan) => $titan->state === Titan::STATE_RUNNING ? 'Dieser Kampf läuft noch. Beende ihn zuerst.' : null,
            related: [
                'Kämpfer' => ['titan-schaden', 'titan_id'],
            ],
        );
    }

    protected static function titanScores()
    {
        return new Section(
            key: 'titan-schaden',
            group: static::GROUP,
            title: 'Schaden am Titan',
            singular: 'Kämpfer',
            icon: 'fa-crosshairs',
            model: TitanScore::class,
            canCreate: false,
            search: ['user.username'],
            filters: ['titan_id', 'user_id'],
            sort: ['damage', 'desc'],
            with: ['titan', 'user'],
            columns: [
                'Titan' => fn ($score) => $score->titan->name,
                'Spieler' => fn ($score) => $score->user->username,
                'Schaden' => 'damage',
            ],
            fields: [
                Field::relation('titan_id', 'Titan', 'titanen')->readonly(),
                Field::relation('user_id', 'Spieler', 'spieler')->readonly(),
                Field::int('damage', 'Schaden', 0),
            ],
        );
    }
}
