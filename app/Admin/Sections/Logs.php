<?php

namespace App\Admin\Sections;

use App\Admin\Field;
use App\Admin\Section;
use App\Models\BattleLog;
use App\Models\BattleShare;
use App\Models\ExpeditionLog;
use App\Models\MissionLog;
use App\Models\Purchase;
use App\Models\Rank;
use App\Models\Referral;

class Logs
{
    const GROUP = 'Berichte';

    const WINNERS = [
        BattleLog::WINNER_ATTACKER => 'Angreifer',
        BattleLog::WINNER_DEFENDER => 'Verteidiger',
    ];

    const PROVIDERS = ['stripe' => 'Stripe', 'paypal' => 'PayPal'];

    const PURCHASES = [
        Purchase::STATUS_OPEN => 'Offen',
        Purchase::STATUS_PAID => 'Bezahlt',
        Purchase::STATUS_REFUNDED => 'Zurückgezahlt',
    ];

    /**
     * Get the sections.
     *
     * @return Section[]
     */
    public static function sections()
    {
        return [
            new Section(
                key: 'kampfberichte',
                group: static::GROUP,
                title: 'Kampfberichte',
                singular: 'Kampfbericht',
                icon: 'fa-crosshairs',
                model: BattleLog::class,
                search: ['attacker.username', 'defender.username', 'start_name', 'end_name'],
                filters: ['type', 'winner', 'attacker_id', 'defender_id'],
                with: ['attacker', 'defender'],
                canCreate: false,
                canEdit: false,
                columns: [
                    'Zeit' => 'created_at',
                    'Art' => fn ($log) => Activity::MOVEMENT_TYPES[$log->type] ?? $log->type,
                    'Angreifer' => fn ($log) => $log->attacker?->username,
                    'Verteidiger' => fn ($log) => $log->defender?->username,
                    'Ziel' => 'end_name',
                    'Sieger' => fn ($log) => static::WINNERS[$log->winner] ?? $log->winner,
                ],
                fields: [
                    Field::datetime('created_at', 'Zeit'),
                    Field::select('type', 'Art', Activity::MOVEMENT_TYPES),
                    Field::relation('attacker_id', 'Angreifer', 'spieler'),
                    Field::relation('defender_id', 'Verteidiger', 'spieler'),
                    Field::text('start_name', 'Von'),
                    Field::text('end_name', 'Nach'),
                    Field::select('winner', 'Sieger', static::WINNERS),
                    static::losses('attackerUnits', 'Einheiten des Angreifers', 'verloren'),
                    static::losses('defenderUnits', 'Einheiten des Verteidigers', 'verloren'),
                    static::losses('resources', 'Rohstoffe', 'erbeutet'),
                    Field::textarea('building_losses', 'Gebäude')->read(fn ($log) => $log->buildings
                        ->map(fn ($building) => "{$building->translation('name')}: Stufe {$building->pivot->level}, davon {$building->pivot->losses} zerstört")
                        ->implode("\n")),
                ],
            ),
            new Section(
                key: 'missionsberichte',
                group: static::GROUP,
                title: 'Missionsberichte',
                singular: 'Missionsbericht',
                icon: 'fa-clipboard-check',
                model: MissionLog::class,
                search: ['user.username'],
                filters: ['user_id'],
                with: ['user'],
                canCreate: false,
                canEdit: false,
                columns: [
                    'Zeit' => 'created_at',
                    'Spieler' => fn ($log) => $log->user?->username,
                    'Energie' => 'energy',
                    'Erfahrung' => 'experience',
                ],
                fields: [
                    Field::datetime('created_at', 'Zeit'),
                    Field::relation('user_id', 'Spieler', 'spieler'),
                    Field::int('energy', 'Energie'),
                    Field::int('experience', 'Erfahrung'),
                    static::losses('resources', 'Rohstoffe'),
                ],
            ),
            new Section(
                key: 'expeditionsberichte',
                group: static::GROUP,
                title: 'Expeditionsberichte',
                singular: 'Expeditionsbericht',
                icon: 'fa-map-marked-alt',
                model: ExpeditionLog::class,
                search: ['user.username', 'star.name'],
                filters: ['user_id'],
                with: ['user', 'star'],
                canCreate: false,
                canEdit: false,
                columns: [
                    'Zeit' => 'created_at',
                    'Spieler' => fn ($log) => $log->user?->username,
                    'Stern' => fn ($log) => $log->star?->name,
                    'Solarion' => 'solarion',
                    'Erfahrung' => 'experience',
                ],
                fields: [
                    Field::datetime('created_at', 'Zeit'),
                    Field::relation('user_id', 'Spieler', 'spieler'),
                    Field::relation('star_id', 'Stern', 'sterne'),
                    Field::int('solarion', 'Solarion'),
                    Field::int('experience', 'Erfahrung'),
                    static::losses('units', 'Einheiten'),
                ],
            ),
            new Section(
                key: 'geteilte-schlachten',
                group: static::GROUP,
                title: 'Geteilte Schlachten',
                singular: 'Geteilte Schlacht',
                icon: 'fa-share-alt',
                model: BattleShare::class,
                search: ['user.username', 'token'],
                filters: ['user_id'],
                with: ['user', 'battleLog.attacker', 'battleLog.defender'],
                canCreate: false,
                canEdit: false,
                help: 'Diese Schlachten kann jeder mit dem Link ansehen. Löschst du eine Zeile, funktioniert der Link nicht mehr. Der Kampfbericht bleibt.',
                columns: [
                    'Zeit' => 'created_at',
                    'Geteilt von' => fn ($share) => $share->user?->username,
                    'Angreifer' => fn ($share) => $share->battleLog?->attacker?->username,
                    'Verteidiger' => fn ($share) => $share->battleLog?->defender?->username ?? '–',
                    'Aufrufe' => 'views',
                ],
                fields: [
                    Field::datetime('created_at', 'Zeit'),
                    Field::relation('user_id', 'Geteilt von', 'spieler'),
                    Field::int('views', 'Aufrufe'),
                    Field::text('link', 'Link')->read(fn ($share) => route('battle_share', $share->token)),
                ],
            ),
            new Section(
                key: 'einladungen',
                group: static::GROUP,
                title: 'Einladungen',
                singular: 'Einladung',
                icon: 'fa-user-plus',
                model: Referral::class,
                search: ['user.username', 'friend.username'],
                filters: ['user_id'],
                with: ['user', 'friend'],
                canCreate: false,
                canEdit: false,
                help: 'Wer hat wen eingeladen? Gelöschte Freunde bleiben ohne Namen stehen, damit es die Belohnung nicht mehrfach gibt. Löschst du eine Zeile, ist für den Spieler wieder ein Platz frei.',
                columns: [
                    'Zeit' => 'created_at',
                    'Eingeladen von' => fn ($referral) => $referral->user?->username,
                    'Freund' => fn ($referral) => $referral->friend?->username ?? '–',
                    'Stufe des Freundes' => fn ($referral) => $referral->friend?->level,
                    'Abgeholte Belohnungen' => 'claimed',
                ],
                fields: [
                    Field::datetime('created_at', 'Zeit'),
                    Field::relation('user_id', 'Eingeladen von', 'spieler'),
                    Field::relation('friend_id', 'Freund', 'spieler'),
                    Field::int('claimed', 'Abgeholte Belohnungen'),
                ],
            ),
            new Section(
                key: 'kaeufe',
                group: static::GROUP,
                title: 'Käufe',
                singular: 'Kauf',
                icon: 'fa-shopping-cart',
                model: Purchase::class,
                search: ['user.username', 'reference', 'payment'],
                filters: ['status', 'provider', 'user_id'],
                with: ['user'],
                canCreate: false,
                canEdit: false,
                canDelete: false,
                help: 'Alle Käufe im Shop. Geld zurück gibst du direkt bei Stripe oder PayPal, das Solarion zieht das Spiel dann selbst ab. „Offen“ heißt: Die Zahlung wurde nicht abgeschlossen. Hebe die Belege von Stripe und PayPal für das Finanzamt auf.',
                columns: [
                    'Nummer' => 'id',
                    'Zeit' => 'created_at',
                    'Spieler' => fn ($purchase) => $purchase->user?->username ?? '–',
                    'Solarion' => 'solarion',
                    'Preis' => fn ($purchase) => $purchase->price(),
                    'Zahlungsart' => fn ($purchase) => static::PROVIDERS[$purchase->provider] ?? $purchase->provider,
                    'Status' => fn ($purchase) => static::PURCHASES[$purchase->status] ?? $purchase->status,
                ],
                fields: [
                    Field::datetime('created_at', 'Zeit'),
                    Field::relation('user_id', 'Spieler', 'spieler'),
                    Field::int('solarion', 'Solarion'),
                    Field::int('amount', 'Preis in Cent'),
                    Field::select('provider', 'Zahlungsart', static::PROVIDERS),
                    Field::select('status', 'Status', static::PURCHASES),
                    Field::text('reference', 'Nummer beim Anbieter'),
                    Field::text('payment', 'Zahlungsnummer'),
                    Field::datetime('consented_at', 'Zustimmung zur sofortigen Lieferung'),
                    Field::datetime('paid_at', 'Bezahlt'),
                    Field::datetime('refunded_at', 'Zurückgezahlt'),
                ],
            ),
            new Section(
                key: 'rangliste',
                group: static::GROUP,
                title: 'Rangliste',
                singular: 'Rang',
                icon: 'fa-trophy',
                model: Rank::class,
                search: ['user.username'],
                with: ['user'],
                sort: ['planet_count', 'desc'],
                canCreate: false,
                canEdit: false,
                canDelete: false,
                help: 'Das Spiel berechnet die Rangliste jede Stunde neu.',
                columns: [
                    'Spieler' => fn ($rank) => $rank->user?->username,
                    'Planeten' => 'planet_count',
                    'Siege' => 'winning_battle_count',
                    'Niederlagen' => 'losing_battle_count',
                    'Missionen' => 'mission_count',
                    'Expeditionen' => 'expedition_count',
                ],
                fields: [
                    Field::relation('user_id', 'Spieler', 'spieler'),
                    Field::int('planet_count', 'Planeten'),
                    Field::int('winning_battle_count', 'Siege'),
                    Field::int('losing_battle_count', 'Niederlagen'),
                    Field::int('mission_count', 'Missionen'),
                    Field::int('expedition_count', 'Expeditionen'),
                ],
            ),
        ];
    }

    /**
     * A list of the items of a report.
     */
    protected static function losses($relation, $label, $lossLabel = null)
    {
        return Field::textarea("{$relation}_list", $label)->read(fn ($log) => $log->{$relation}
            ->map(function ($item) use ($lossLabel) {
                $text = "{$item->translation('name')}: ".number_format($item->pivot->quantity, 0, ',', '.');

                return $lossLabel
                    ? "{$text}, davon ".number_format($item->pivot->losses, 0, ',', '.')." {$lossLabel}"
                    : $text;
            })
            ->implode("\n"));
    }
}
