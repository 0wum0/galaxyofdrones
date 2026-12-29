<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\Block;
use App\Models\Friendship;
use App\Models\Message;
use App\Models\Referral;
use App\Models\Season;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The friends of a player. They belong to the account, so they are the same in
 * the main game and in the season.
 */
class FriendManager
{
    const SENT = 'sent';
    const RECEIVED = 'received';
    const FRIENDS = 'friends';

    const SUGGESTION_COUNT = 8;

    /**
     * The seconds for which the number of the online friends is kept.
     */
    const NOTE_TIME = 30;

    /**
     * Asking again and again does not send more messages.
     */
    const MESSAGE_PAUSE = 86400;

    /**
     * The friends of the players who were already asked for.
     *
     * @var array
     */
    protected $friends = [];

    /**
     * Get the ids of the friends.
     *
     * @return int[]
     */
    public function ids($userId)
    {
        return ! config('game.friend.is_enabled') ? [] : $this->friends[$userId] ??= Universe::inMain(
            fn () => Friendship::of($userId)->whereNotNull('accepted_at')->get()
                ->map(fn (Friendship $friendship) => $friendship->otherId($userId))
                ->all()
        );
    }

    /**
     * Get the ids of the friends who help each other like an alliance.
     *
     * @return int[]
     */
    public function helperIds($userId)
    {
        return config('game.friend.can_help') ? $this->ids($userId) : [];
    }

    public function forget()
    {
        $this->friends = [];
    }

    /**
     * Get everything the player sees.
     *
     * @return array
     */
    public function state(User $user)
    {
        // Who has not joined the season cannot get messages there.
        $isSeason = Universe::isSeason();

        $state = Universe::inMain(function () use ($user) {
            $items = Friendship::of($user->id)->with(['user.alliance', 'friend.alliance'])->orderByDesc('id')->get()
                ->map(fn (Friendship $friendship) => [
                    $friendship, $friendship->user_id === $user->id ? $friendship->friend : $friendship->user,
                ])
                ->filter(fn ($item) => $item[1]->is_enabled);

            $friends = $items->filter(fn ($item) => $item[0]->accepted_at);
            $seen = $this->seen($friends->map(fn ($item) => $item[1])->all());
            $open = $items->reject(fn ($item) => $item[0]->accepted_at);

            return [
                'friends' => $friends
                    ->map(fn ($item) => $this->player($item[1]) + $seen[$item[1]->id] + $this->gifts($user, $item[0]) + ['id' => $item[0]->id])
                    ->sortBy([['is_online', 'desc'], ['seen_at', 'desc'], ['username', 'asc']])
                    ->values()->all(),
                'requests' => $open->filter(fn ($item) => $item[0]->friend_id === $user->id)
                    ->map(fn ($item) => $this->player($item[1]) + ['id' => $item[0]->id])->values()->all(),
                'sent' => $open->filter(fn ($item) => $item[0]->user_id === $user->id)
                    ->map(fn ($item) => $this->player($item[1]) + ['id' => $item[0]->id])->values()->all(),
                'suggestions' => $this->suggestions($user),
                'limit' => (int) config('game.friend.limit'),
                'gift_energy' => $this->giftEnergy(User::find($user->id)),
                'gifts_left' => $this->giftsLeft($user),
            ];
        });

        $ids = array_column($state['friends'], 'user_id');
        $reachable = $isSeason ? User::whereKey($ids)->whereNotNull('started_at')->pluck('id')->all() : $ids;

        $state['friends'] = array_map(fn ($friend) => $friend + [
            'can_write' => in_array($friend['user_id'], $reachable),
        ], $state['friends']);

        return $state;
    }

    /**
     * Get what is between two players, for the card of a player.
     *
     * @return array|null
     */
    public function status(User $user, User $other)
    {
        if (! config('game.friend.is_enabled') || $user->is($other) || $other->isVisibleBot()) {
            return null;
        }

        return Universe::inMain(function () use ($user, $other) {
            // The bots of the season do not exist in the main game.
            if (! User::whereKey($other->id)->exists()) {
                return null;
            }

            $friendship = $this->between($user->id, $other->id);

            return [
                'id' => $friendship?->id,
                'state' => match (true) {
                    ! $friendship => null,
                    $friendship->accepted_at !== null => static::FRIENDS,
                    default => $friendship->user_id === (int) $user->id ? static::SENT : static::RECEIVED,
                },
            ];
        });
    }

    /**
     * Get the numbers for the menu.
     *
     * @return array
     */
    public function note(User $user)
    {
        if (! config('game.friend.is_enabled')) {
            return ['requests' => 0, 'online' => 0, 'gifts' => 0];
        }

        return Universe::inMain(fn () => [
            'requests' => Friendship::where('friend_id', $user->id)
                ->whereNull('accepted_at')
                ->whereHas('user', fn ($query) => $query->where('is_enabled', true))
                ->count(),
            'gifts' => $this->giftsLeft($user) ? $this->unopened($user)->count() : 0,
            'online' => Cache::remember("friends-online-{$user->id}", static::NOTE_TIME, function () use ($user) {
                $ids = Friendship::of($user->id)->whereNotNull('accepted_at')->get()
                    ->map(fn (Friendship $friendship) => $friendship->otherId($user->id));

                return $ids->isEmpty() ? 0 : count(array_filter(array_column(
                    $this->seen(User::whereKey($ids)->where('is_enabled', true)->get()->all()), 'is_online'
                )));
            }),
        ]);
    }

    /**
     * Find players by the beginning of the name, also from the season.
     *
     * @return array
     */
    public function search(User $user, $query)
    {
        $query = trim($query);

        return $query === '' ? [] : Universe::inMain(fn () => User::whereNotNull('started_at')
            ->where('is_enabled', true)
            ->whereKeyNot($user->id)
            ->when(config('game.bot.is_visible'), fn ($builder) => $builder->where('is_bot', false))
            ->where('username', 'like', addcslashes($query, '%_\\').'%')
            ->whereNotIn('id', Block::where('user_id', $user->id)->select('blocked_id'))
            ->whereNotIn('id', Block::where('blocked_id', $user->id)->select('user_id'))
            ->orderBy('username')
            ->limit(static::SUGGESTION_COUNT)
            ->pluck('username')
            ->all());
    }

    /**
     * Ask a player. If this player has asked before, they are friends at once.
     */
    public function request(User $user, $username)
    {
        Universe::inMain(function () use ($user, $username) {
            $other = User::where('username', $username)->where('is_enabled', true)->whereNotNull('started_at')->first();

            if (! $other) {
                $this->fail('unknown');
            }

            if ($other->is($user)) {
                $this->fail('self');
            }

            if ($other->isVisibleBot()) {
                $this->fail('bot');
            }

            if ($this->isBlocked($user->id, $other->id)) {
                $this->fail('blocked');
            }

            [$friendship, $isNew] = DB::transaction(function () use ($user, $other) {
                $this->lock($user->id, $other->id);
                $friendship = $this->between($user->id, $other->id);

                if ($friendship && $friendship->friend_id === (int) $user->id && ! $friendship->accepted_at) {
                    $this->checkLimit($user);
                    $this->checkLimit($other, 'full_other');
                    $friendship->update(['accepted_at' => Carbon::now()]);

                    return [$friendship, true];
                }

                if ($friendship) {
                    return [$friendship, false];
                }

                $this->checkLimit($user);

                return [Friendship::create(['user_id' => $user->id, 'friend_id' => $other->id]), true];
            });

            if ($isNew) {
                $this->tell($other, $user, $friendship->accepted_at ? 'accepted' : 'request');
                $this->refresh($user->id, $other->id);
            }
        });
    }

    /**
     * Accept a request.
     */
    public function accept(User $user, $id)
    {
        Universe::inMain(function () use ($user, $id) {
            $friendship = Friendship::where('friend_id', $user->id)->findOrFail($id);
            $other = $friendship->user;

            $isNew = DB::transaction(function () use ($user, $other, $id) {
                $this->lock($user->id, $other->id);

                $friendship = Friendship::findOrFail($id);

                if ($friendship->accepted_at) {
                    return false;
                }

                $this->checkLimit($user);
                $this->checkLimit($other, 'full_other');

                return $friendship->update(['accepted_at' => Carbon::now()]);
            });

            if ($isNew) {
                $this->tell($other, $user, 'accepted');
                $this->refresh($user->id, $other->id);
            }
        });
    }

    /**
     * Decline or withdraw a request, or end a friendship. The other player gets
     * no message about it.
     */
    public function remove(User $user, $id)
    {
        Universe::inMain(function () use ($user, $id) {
            $friendship = Friendship::of($user->id)->findOrFail($id);

            $friendship->delete();
            $this->refresh($friendship->user_id, $friendship->friend_id);
        });
    }

    /**
     * Send a present to one friend or to all of them. It costs nothing, but
     * everybody only gets one every day.
     *
     * @return int
     */
    public function gift(User $user, $id = null)
    {
        abort_unless((bool) config('game.friend.has_gifts'), 404);

        return Universe::inMain(function () use ($user, $id) {
            $today = $this->today();
            $friendships = Friendship::of($user->id)->whereNotNull('accepted_at')->when($id, fn ($query) => $query->whereKey($id))->get();

            abort_if($id && $friendships->isEmpty(), 404);

            return $friendships->filter(function (Friendship $friendship) use ($user, $today) {
                $side = $friendship->side($user->id);
                $otherId = $friendship->otherId($user->id);

                // A new friendship with the same player does not bring another one.
                if ($friendship->{"{$side}_gift_on"} === $today
                    || ! Cache::add("friend-gift-{$user->id}-{$otherId}-{$today}", 1, static::MESSAGE_PAUSE)) {
                    return false;
                }

                $friendship->update(["{$side}_gift_on" => $today, "{$side}_gift_open" => true]);
                event(new UserUpdated($otherId));

                return true;
            })->count();
        });
    }

    /**
     * Open the presents of the friends. The energy always belongs to the main game.
     *
     * @return int the energy
     */
    public function open(User $user)
    {
        abort_unless((bool) config('game.friend.has_gifts'), 404);

        return Universe::inMain(fn () => DB::transaction(function () use ($user) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $friendships = $this->unopened($user)->orderBy('id')->limit($this->giftsLeft($user))->get();

            foreach ($friendships as $friendship) {
                $friendship->update([($friendship->side($user->id) === 'user' ? 'friend' : 'user').'_gift_open' => false]);
            }

            if ($friendships->isEmpty()) {
                return 0;
            }

            $key = $this->giftKey($user);
            Cache::put($key, (int) Cache::get($key) + $friendships->count(), static::MESSAGE_PAUSE);

            $energy = $friendships->count() * $this->giftEnergy($user);
            $user->incrementEnergy($energy);

            return $energy;
        }));
    }

    /**
     * Get the presents which wait for the player.
     */
    protected function unopened(User $user)
    {
        return Friendship::whereNotNull('accepted_at')->where(fn ($query) => $query
            ->where(fn ($query) => $query->where('user_id', $user->id)->where('friend_gift_open', true))
            ->orWhere(fn ($query) => $query->where('friend_id', $user->id)->where('user_gift_open', true)));
    }

    protected function gifts(User $user, Friendship $friendship)
    {
        $side = $friendship->side($user->id);

        return [
            'can_gift' => config('game.friend.has_gifts') && $friendship->{"{$side}_gift_on"} !== $this->today(),
            'has_gift' => config('game.friend.has_gifts') && $friendship->{($side === 'user' ? 'friend' : 'user').'_gift_open'},
        ];
    }

    protected function giftEnergy(User $user)
    {
        return (int) config('game.friend.gift_energy') * max(1, $user->level);
    }

    protected function giftsLeft(User $user)
    {
        return config('game.friend.has_gifts')
            ? max(0, (int) config('game.friend.gift_limit') - (int) Cache::get($this->giftKey($user)))
            : 0;
    }

    protected function giftKey(User $user)
    {
        return "friend-gifts-{$user->id}-{$this->today()}";
    }

    protected function today()
    {
        return app(StatisticManager::class)->today()->toDateString();
    }

    /**
     * Nobody is a friend of a blocked player.
     */
    public function block($userId, $otherId)
    {
        Universe::inMain(function () use ($userId, $otherId) {
            if ($friendship = $this->between($userId, $otherId)) {
                $friendship->delete();
                $this->refresh($userId, $otherId);
            }
        });
    }

    /**
     * @return Friendship|null
     */
    protected function between($userId, $otherId)
    {
        return Friendship::of($userId)->of($otherId)->first();
    }

    protected function isBlocked($userId, $otherId)
    {
        return Block::where(['user_id' => $userId, 'blocked_id' => $otherId])
            ->orWhere(fn ($query) => $query->where(['user_id' => $otherId, 'blocked_id' => $userId]))
            ->exists();
    }

    /**
     * Two requests at the same time must not create two rows.
     */
    protected function lock(...$ids)
    {
        User::whereKey($ids)->orderBy('id')->lockForUpdate()->get('id');
    }

    /**
     * The open requests of the player count too, so nobody can ask everybody.
     */
    protected function checkLimit(User $user, $error = 'full')
    {
        $count = Friendship::where(fn ($query) => $query->where('user_id', $user->id)
            ->orWhere(fn ($query) => $query->where('friend_id', $user->id)->whereNotNull('accepted_at')))->count();

        if ($count >= config('game.friend.limit')) {
            $this->fail($error);
        }
    }

    protected function fail($error)
    {
        throw ValidationException::withMessages([
            'username' => trans("messages.friend.errors.{$error}", ['limit' => config('game.friend.limit')]),
        ]);
    }

    /**
     * Write to a player about a request or a new friend.
     */
    protected function tell(User $recipient, User $user, $type)
    {
        if (! Cache::add("friend-{$type}-{$recipient->id}-{$user->id}", 1, static::MESSAGE_PAUSE)) {
            return;
        }

        $values = ['name' => $user->username];
        $message = Message::create(['recipient_id' => $recipient->id, 'message' => trans("messages.friend.message.{$type}", $values)]);

        $recipient->notify(new MessageSended($message->id, false));
        app(PushManager::class)->notify($recipient, 'message', trans("messages.friend.push.{$type}", $values));
    }

    protected function refresh(...$ids)
    {
        foreach ($ids as $id) {
            Cache::forget("friends-online-{$id}");
            event(new UserUpdated($id));
        }
    }

    /**
     * Get who is online and when the others were here. Who does not want to be
     * seen is never shown.
     *
     * @param User[] $users
     *
     * @return array
     */
    protected function seen(array $users)
    {
        $ids = array_map(fn (User $user) => $user->id, $users);
        $season = $ids ? Season::running() : null;

        // The friends can be in the other galaxy at the moment.
        $times = $season
            ? Universe::inSeason($season, fn () => User::whereKey($ids)->whereNotNull('seen_at')->pluck('seen_at', 'id')->all())
            : [];
        $result = [];

        foreach ($users as $user) {
            $isInSeason = isset($times[$user->id]) && (! $user->seen_at || $times[$user->id] > $user->seen_at);
            $time = $user->is_online_visible ? ($isInSeason ? $times[$user->id] : $user->seen_at) : null;
            $isOnline = $time && $time->diffInSeconds(Carbon::now()) < PresenceManager::ONLINE;

            $result[$user->id] = [
                'is_online' => $isOnline,
                'is_in_season' => $isOnline && $isInSeason,
                'seen_at' => $time?->toDateTimeString(),
            ];
        }

        return $result;
    }

    /**
     * Get players the user already knows: from the invitations and from the
     * alliance.
     *
     * @return array
     */
    protected function suggestions(User $user)
    {
        // The alliance of the season is another one.
        $user = User::find($user->id);
        $known = Friendship::of($user->id)->get()->map(fn (Friendship $friendship) => $friendship->otherId($user->id))->push($user->id);
        $invited = Referral::where('user_id', $user->id)->whereNotNull('friend_id')->pluck('friend_id')
            ->merge(Referral::where('friend_id', $user->id)->pluck('user_id'));

        return User::with('alliance')
            ->where(fn ($query) => $query->whereKey($invited)->when(
                $user->alliance_id, fn ($query) => $query->orWhere('alliance_id', $user->alliance_id)
            ))
            ->whereKeyNot($known)
            ->where('is_enabled', true)
            ->where('is_bot', false)
            ->whereNotNull('started_at')
            ->whereNotIn('id', Block::where('user_id', $user->id)->select('blocked_id'))
            ->whereNotIn('id', Block::where('blocked_id', $user->id)->select('user_id'))
            ->orderByDesc('last_login')
            ->limit(static::SUGGESTION_COUNT)
            ->get()
            ->map(fn (User $other) => $this->player($other) + ['is_invited' => $invited->contains($other->id)])
            ->all();
    }

    /**
     * @return array
     */
    protected function player(User $user)
    {
        return [
            'user_id' => $user->id,
            'username' => $user->username,
            'avatar' => $user->avatar(),
            'frame' => SkinManager::chosen($user, SkinManager::FRAME),
            'level' => $user->level,
            'title' => AchievementManager::title($user->title),
            'alliance' => $user->alliance?->tag,
        ];
    }
}
