<?php

namespace App\Game;

use App\Models\AwayEntry;
use App\Models\BattleLog;
use App\Models\Message;
use App\Models\Planet;
use App\Models\User;
use Carbon\Carbon;

/**
 * Remembers what has happened while the player was away.
 */
class AwayManager
{
    /**
     * The absence after which the player gets a summary, in seconds.
     */
    const MIN_ABSENCE = 1800;

    /**
     * Without a sign for so long the player is not there anymore.
     */
    const GONE_AFTER = 180;

    /**
     * The time is not written with every request.
     */
    const TOUCH_INTERVAL = 60;

    const TYPES = ['build', 'research', 'heart'];

    const LIMIT = 12;

    const BATTLE_LIMIT = 6;

    const KEEP_DAYS = 30;

    /**
     * The player is here.
     */
    public function touch(User $user)
    {
        $now = Carbon::now();
        $values = [];

        if (! $user->seen_at || $user->seen_at->diffInSeconds($now) >= static::TOUCH_INTERVAL) {
            $values['seen_at'] = $now;
        }

        if ($user->seen_at && ! $user->away_since && $user->seen_at->diffInSeconds($now) >= static::MIN_ABSENCE) {
            $values['away_since'] = $user->seen_at;
        }

        if ($values) {
            // Nobody has to load anything again because of this.
            User::whereKey($user->id)->toBase()->update($values);
            $user->forceFill($values)->syncOriginal();
        }
    }

    /**
     * Remember something which was finished.
     */
    public function log(User $user, $type, $title, $text = '')
    {
        if ($user->is_bot || ! $user->seen_at || ! in_array($type, static::TYPES, true)
            || $user->seen_at->diffInSeconds(Carbon::now()) < static::GONE_AFTER) {
            return;
        }

        AwayEntry::create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => mb_substr($title, 0, 200),
            'text' => mb_substr($text, 0, 500),
        ]);
    }

    /**
     * Get the summary.
     *
     * @return array|null
     */
    public function summary(User $user)
    {
        // Beginners are guided by the introduction.
        if (! $user->away_since || ! $user->isStarted() || app(TaskManager::class)->isGuided($user)) {
            return null;
        }

        $since = $user->away_since;
        $entries = AwayEntry::where('user_id', $user->id)->where('created_at', '>=', $since);
        $battles = BattleLog::where('created_at', '>=', $since)
            ->where(fn ($query) => $query->where('attacker_id', $user->id)->orWhere('defender_id', $user->id));
        $planets = $user->planets()->with('resource')->get();
        $seconds = (int) $since->diffInSeconds(Carbon::now());

        return [
            'seconds' => $seconds,
            'energy' => (int) round(max(0, $user->production_rate - $user->upkeep_rate) / 3600 * $seconds),
            'resources' => $this->mined($planets, $seconds),
            'entry_count' => (clone $entries)->count(),
            'entries' => $entries->latest('id')->limit(static::LIMIT)->get()->map(fn (AwayEntry $entry) => [
                'id' => $entry->id,
                'type' => $entry->type,
                'title' => $entry->title,
                'text' => $entry->text,
            ])->all(),
            'battle_count' => (clone $battles)->count(),
            'battles' => $battles->with(['attacker', 'defender'])->latest('id')->limit(static::BATTLE_LIMIT)->get()
                ->map(fn (BattleLog $log) => $this->battle($log, $user))->all(),
            'message_count' => Message::where('recipient_id', $user->id)->where('created_at', '>=', $since)->count(),
            'idle_count' => $planets->filter(fn (Planet $planet) => ! $planet->constructions()->exists()
                && ! $planet->upgrades()->exists())->count(),
            'full_count' => $planets->filter(fn (Planet $planet) => $planet->mining_rate > 0 && $planet->free_capacity < 1)->count(),
        ];
    }

    /**
     * The player has read the summary.
     */
    public function clear(User $user)
    {
        AwayEntry::where('user_id', $user->id)->delete();
        User::whereKey($user->id)->toBase()->update(['away_since' => null, 'seen_at' => Carbon::now()]);
    }

    /**
     * Delete the entries of the players who do not come back.
     */
    public function clearOld()
    {
        AwayEntry::where('created_at', '<', Carbon::now()->subDays(static::KEEP_DAYS))->delete();
    }

    /**
     * About how much was mined? There can not be more than in the storage.
     *
     * @return array
     */
    protected function mined($planets, $seconds)
    {
        return $planets->filter(fn (Planet $planet) => $planet->mining_rate > 0)
            ->map(function (Planet $planet) use ($seconds) {
                $stock = $planet->stocks()->where('resource_id', $planet->resource_id)->first()?->setRelation('planet', $planet);

                return [
                    'id' => $planet->resource_id,
                    'name' => $planet->resource->translation('name'),
                    'quantity' => (int) min($planet->mining_rate / 3600 * $seconds, $stock->quantity ?? 0),
                ];
            })
            ->groupBy('id')
            ->map(fn ($items) => ['quantity' => $items->sum('quantity')] + $items->first())
            ->filter(fn ($item) => $item['quantity'] > 0)
            ->values()
            ->all();
    }

    /**
     * @return array
     */
    protected function battle(BattleLog $log, User $user)
    {
        $isAttacker = $log->attacker_id == $user->id;

        return [
            'id' => $log->id,
            'planet' => $log->end_name,
            'enemy' => $isAttacker ? $log->defender?->username : $log->attacker?->username,
            'is_attack' => ! $isAttacker,
            'is_won' => ($log->winner === BattleLog::WINNER_ATTACKER) === $isAttacker,
        ];
    }
}
