<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\Message;
use App\Models\Referral;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\ShareLink;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The players invite their friends with a link. The friend starts with a gift,
 * and the player gets a reward if the friend really plays. The invitations
 * belong to the main game, because the accounts are there.
 */
class ReferralManager
{
    /**
     * The levels of the friend with the energy, experience and solarion.
     */
    const MILESTONES = [
        3 => [2000, 200, 0],
        7 => [6000, 600, 1],
        15 => [20000, 2000, 3],
    ];

    /**
     * Find the player who can invite others.
     *
     * @return User|null
     */
    public function recruiter($username)
    {
        if (! $username || ! config('game.referral.is_enabled')) {
            return null;
        }

        return User::where('username', $username)
            ->where('is_bot', false)
            ->where('is_enabled', true)
            ->whereNotNull('started_at')
            ->first();
    }

    /**
     * Get the gift of the invited player.
     *
     * @return array
     */
    public function gift()
    {
        return [
            'energy' => (int) config('game.referral.gift_energy'),
            'experience' => 0,
            'solarion' => (int) config('game.referral.gift_solarion'),
        ];
    }

    /**
     * Give the gift to the new player and remember who has invited.
     */
    public function register(User $friend, User $recruiter)
    {
        DB::transaction(function () use ($friend, $recruiter) {
            // The lock keeps the limit.
            User::whereKey($recruiter->id)->lockForUpdate()->first();

            if (! $this->hasRoom($recruiter)) {
                return;
            }

            Referral::create(['user_id' => $recruiter->id, 'friend_id' => $friend->id]);

            $gift = $this->gift();

            $friend->update([
                'energy' => $friend->energy + $gift['energy'],
                'solarion' => $friend->solarion + $gift['solarion'],
            ]);
        });
    }

    /**
     * Get the player who has invited, also in a season.
     *
     * @return int|null
     */
    public function inviterId(User $friend)
    {
        return Universe::inMain(fn () => Referral::where('friend_id', $friend->id)->value('user_id'));
    }

    /**
     * Can the player invite one more?
     *
     * @return bool
     */
    public function hasRoom(User $user)
    {
        return Referral::where('user_id', $user->id)->count() < config('game.referral.limit');
    }

    /**
     * Get everything the player sees.
     *
     * @return array
     */
    public function state(User $user)
    {
        return Universe::inMain(function () use ($user) {
            $referrals = $this->referrals($user);
            $link = route('invite', $user->username);
            $text = trans('messages.referral.share_text', ['title' => setting('title')]);

            return [
                'share' => ShareLink::make($link, $text),
                'count' => $referrals->count(),
                'limit' => (int) config('game.referral.limit'),
                'gift' => $this->gift(),
                'milestones' => $this->milestones(),
                'claimable_count' => $referrals->sum(fn (Referral $referral) => $this->claimable($referral)),
                'friends' => $referrals->filter(fn (Referral $referral) => $referral->friend)
                    ->map(fn (Referral $referral) => [
                        'id' => $referral->id,
                        'username' => $referral->friend->username,
                        'avatar' => $referral->friend->avatar(),
                        'is_started' => $referral->friend->isStarted(),
                        'level' => $referral->friend->level,
                        'claimed' => $referral->claimed,
                        'reached' => $this->reached($referral->friend),
                        'is_claimable' => $this->claimable($referral) > 0,
                    ])->values()->all(),
            ];
        });
    }

    /**
     * Get the number of the rewards which are waiting.
     *
     * @return int
     */
    public function claimableCount(User $user)
    {
        if (! config('game.referral.is_enabled') || Universe::isSeason()) {
            return 0;
        }

        return $this->referrals($user)->sum(fn (Referral $referral) => $this->claimable($referral));
    }

    /**
     * Claim the next reward for a friend.
     */
    public function claim(User $user, $referralId)
    {
        Universe::inMain(fn () => DB::transaction(function () use ($user, $referralId) {
            // The lock prevents that a reward is claimed twice.
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            $referral = Referral::with('friend')->where('user_id', $user->id)->findOrFail($referralId);

            if (! $this->claimable($referral)) {
                throw new BadRequestHttpException();
            }

            $reward = $this->milestones()[$referral->claimed]['reward'];

            $referral->update(['claimed' => $referral->claimed + 1]);

            $user->update([
                'energy' => $user->energy + $reward['energy'],
                'last_energy_changed' => Carbon::now(),
                'experience' => $user->experience + $reward['experience'],
                'solarion' => $user->solarion + $reward['solarion'],
            ]);
        }));

        event(new UserUpdated($user->id));
    }

    /**
     * Tell the players that a friend has started or reached a level.
     */
    public function run()
    {
        if (! config('game.referral.is_enabled')) {
            return;
        }

        Referral::with(['user', 'friend'])
            ->where('notified', '<=', count(static::MILESTONES))
            ->whereHas('friend', fn ($query) => $query->whereNotNull('started_at'))
            ->eachById(function (Referral $referral) {
                $reached = $this->reached($referral->friend);

                // The first message is about the start of the friend.
                if ($reached + 1 <= $referral->notified) {
                    return;
                }

                $isNew = ! $referral->notified;
                $referral->update(['notified' => $reached + 1]);

                if ($isNew) {
                    $this->write($referral->friend, trans('messages.referral.message.welcome', [
                        'name' => $referral->user->username,
                    ]));
                }

                $this->write($referral->user, trans('messages.referral.message.'.($reached ? 'level' : 'started'), [
                    'name' => $referral->friend->username,
                    'level' => $reached ? array_keys(static::MILESTONES)[$reached - 1] : 1,
                ]));
            });
    }

    /**
     * Get the milestones with the rewards.
     *
     * @return array
     */
    protected function milestones()
    {
        $factor = config('game.referral.reward_factor');
        $milestones = [];

        foreach (static::MILESTONES as $level => [$energy, $experience, $solarion]) {
            $milestones[] = [
                'level' => $level,
                'reward' => [
                    'energy' => (int) round($energy * $factor),
                    'experience' => (int) round($experience * $factor),
                    'solarion' => $solarion,
                ],
            ];
        }

        return $milestones;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection|Referral[]
     */
    protected function referrals(User $user)
    {
        return Referral::with('friend')->where('user_id', $user->id)->orderByDesc('id')->get();
    }

    /**
     * Get the number of the milestones the friend has reached.
     *
     * @return int
     */
    protected function reached(User $friend)
    {
        if (! $friend->isStarted()) {
            return 0;
        }

        return count(array_filter(array_keys(static::MILESTONES), fn ($level) => $friend->level >= $level));
    }

    /**
     * @return int
     */
    protected function claimable(Referral $referral)
    {
        return $referral->friend ? max(0, $this->reached($referral->friend) - $referral->claimed) : 0;
    }

    protected function write(User $user, $text)
    {
        $message = Message::create(['recipient_id' => $user->id, 'message' => $text]);

        $user->notify(new MessageSended($message->id));
    }
}
