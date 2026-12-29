<?php

namespace App\Game;

use App\Models\BattleLog;
use App\Models\BattleShare;
use App\Models\Building;
use App\Models\Unit;
use App\Models\User;
use App\Support\ShareLink;
use App\Support\Universe;
use Illuminate\Support\Str;

/**
 * The players can show a battle to everybody with a link. The page only has
 * the fight: no planets, no resources, and guests do not see the opponent.
 */
class BattleShareManager
{
    /**
     * The programs that only load the preview of a link.
     */
    const PREVIEWS = '/bot|crawl|spider|slurp|preview|whatsapp|telegram|facebookexternalhit|curl|wget/i';

    public function __construct(protected BattleReporter $reporter)
    {
    }

    /**
     * The battles of the season are deleted at its end, so their links would
     * not work for long.
     *
     * @return bool
     */
    public function isEnabled()
    {
        return config('game.share.is_enabled') && ! Universe::isSeason();
    }

    /**
     * Can the battle be shared? There must be something to see.
     *
     * @return bool
     */
    public function canShare(BattleLog $battleLog)
    {
        return $this->isEnabled() && $battleLog->attackerUnits->isNotEmpty();
    }

    /**
     * Create the link of the player.
     *
     * @return array
     */
    public function share(User $user, $battleLogId)
    {
        abort_unless($this->isEnabled(), 404);

        /** @var BattleLog $battleLog */
        $battleLog = $user->battleLogs()->findOrFail($battleLogId);

        abort_unless($this->canShare($battleLog), 400);

        return $this->link(BattleShare::firstOrCreate(
            ['battle_log_id' => $battleLog->id, 'user_id' => $user->id],
            ['token' => Str::random(16)]
        ));
    }

    /**
     * The link stops working at once.
     */
    public function revoke(User $user, $battleLogId)
    {
        BattleShare::where('user_id', $user->id)->where('battle_log_id', $battleLogId)->delete();
    }

    /**
     * Find the shared battle.
     *
     * @return BattleShare|null
     */
    public function find($token)
    {
        if (! config('game.share.is_enabled')) {
            return null;
        }

        return BattleShare::with('user', 'battleLog.attacker', 'battleLog.defender')
            ->where('token', $token)
            ->whereHas('user', fn ($query) => $query->where('is_enabled', true))
            ->first();
    }

    /**
     * Count the visitors, but not the player and the previews.
     */
    public function visit(BattleShare $share, ?User $viewer, $userAgent)
    {
        if ($viewer?->id === $share->user_id || ! $userAgent || preg_match(static::PREVIEWS, $userAgent)) {
            return;
        }

        BattleShare::whereKey($share->id)->toBase()->increment('views');
    }

    /**
     * @return bool
     */
    public function isWon(BattleShare $share)
    {
        return ($share->battleLog->attacker_id == $share->user_id)
            === ($share->battleLog->winner == BattleLog::WINNER_ATTACKER);
    }

    /**
     * Get the battle for the page.
     *
     * @return array
     */
    public function battle(BattleShare $share, $isGuest)
    {
        $battleLog = $share->battleLog;
        $isAttack = $battleLog->attacker_id == $share->user_id;
        $defender = $this->reporter->defenderName($battleLog);
        $hidden = trans('messages.battle_share.hidden');

        // Only a player is hidden, not a pirate.
        $isHidden = $isGuest && (! $isAttack || $battleLog->defender_id);

        return [
            'id' => $battleLog->id,
            'is_attack' => $isAttack,
            'winner' => (int) $battleLog->winner,
            'result' => trans('messages.battle_share.'.($this->isWon($share) ? 'won' : 'lost'), [
                'name' => $share->user->username,
            ]),
            'attacker' => ['username' => $isHidden && ! $isAttack ? $hidden : $battleLog->attacker->username],
            'defender' => ['username' => $isHidden && $isAttack ? $hidden : $defender],
            'enemy' => $battleLog->enemy_type === null ? null : [
                'type' => (int) $battleLog->enemy_type,
                'damage' => (int) $battleLog->enemy_damage,
                'health' => (int) $battleLog->enemy_health,
            ],
            'buildings' => $battleLog->buildings->map(fn (Building $building) => [
                'id' => $building->id,
                'level' => (int) $building->pivot->level,
                'losses' => (int) $building->pivot->losses,
            ])->all(),
            'attacker_units' => $this->units($battleLog->attackerUnits),
            'defender_units' => $this->units($battleLog->defenderUnits),
        ];
    }

    /**
     * Get the link with the text for the messengers.
     *
     * @return array
     */
    public function link(BattleShare $share)
    {
        return ShareLink::make(
            route('battle_share', $share->token),
            trans('messages.battle_share.'.($this->isWon($share) ? 'text_won' : 'text_lost'), [
                'title' => setting('title'),
            ])
        );
    }

    protected function units($units)
    {
        return $units->map(fn (Unit $unit) => [
            'id' => $unit->id,
            'name' => $unit->translation('name'),
            'quantity' => (int) $unit->pivot->quantity,
            'losses' => (int) $unit->pivot->losses,
            'supply' => $unit->supply,
        ])->all();
    }
}
