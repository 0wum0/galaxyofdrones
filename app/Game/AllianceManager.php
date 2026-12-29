<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\Alliance;
use App\Models\AllianceMessage;
use App\Models\AllianceRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class AllianceManager
{
    /**
     * Found a new alliance.
     *
     * @return Alliance
     */
    public function create(User $user, array $values)
    {
        return DB::transaction(function () use ($user, $values) {
            $user = $this->lock($user);
            $cost = config('game.alliance.cost');

            if ($user->alliance_id) {
                throw new BadRequestHttpException();
            }

            if (! $user->hasEnergy($cost)) {
                $this->fail('name', 'energy');
            }

            $user->decrementEnergy($cost);

            $alliance = Alliance::create($values);

            $this->addMember($alliance, $user, Alliance::ROLE_LEADER, 'founded');
            app(NewsManager::class)->alliance($alliance, $user);

            return $alliance;
        });
    }

    /**
     * Join the alliance or ask for it.
     */
    public function join(User $user, Alliance $alliance)
    {
        DB::transaction(function () use ($user, $alliance) {
            $alliance = Alliance::whereKey($alliance->id)->lockForUpdate()->firstOrFail();
            $user = $this->lock($user);

            if ($user->alliance_id) {
                throw new BadRequestHttpException();
            }

            $isInvited = $alliance->requests()
                ->where('user_id', $user->id)
                ->where('is_invitation', true)
                ->exists();

            if ($alliance->is_open || $isInvited) {
                $this->addMember($alliance, $user);
            } else {
                $alliance->requests()->firstOrCreate(['user_id' => $user->id]);
                $this->refresh($alliance->members()->where('alliance_role', '>=', Alliance::ROLE_OFFICER)->pluck('id'));
            }
        });
    }

    /**
     * Invite a player.
     */
    public function invite(Alliance $alliance, User $user)
    {
        DB::transaction(function () use ($alliance, $user) {
            $alliance = Alliance::whereKey($alliance->id)->lockForUpdate()->firstOrFail();
            $user = $this->lock($user);

            if ($user->alliance_id) {
                $this->fail('username', 'has_alliance');
            }

            $request = $alliance->requests()->firstOrCreate(['user_id' => $user->id], ['is_invitation' => true]);

            if ($request->is_invitation) {
                $this->refresh([$user->id]);
            } else {
                $this->addMember($alliance, $user);
            }
        });
    }

    /**
     * Accept the request of a player.
     */
    public function accept(AllianceRequest $request)
    {
        DB::transaction(function () use ($request) {
            $alliance = Alliance::whereKey($request->alliance_id)->lockForUpdate()->firstOrFail();
            $user = $this->lock($request->user);

            if ($request->is_invitation || $user->alliance_id || ! $request->newQuery()->whereKey($request->id)->exists()) {
                throw new BadRequestHttpException();
            }

            $this->addMember($alliance, $user);
        });
    }

    /**
     * Remove the request or the invitation.
     */
    public function reject(AllianceRequest $request)
    {
        $request->delete();

        $this->refresh(
            $request->alliance->members()->pluck('id')->push($request->user_id)
        );
    }

    /**
     * Leave the alliance.
     */
    public function leave(User $user, $event = 'left')
    {
        DB::transaction(function () use ($user, $event) {
            $alliance = Alliance::whereKey($user->alliance_id)->lockForUpdate()->first();
            $user = $this->lock($user);

            if (! $alliance || $user->alliance_id != $alliance->id) {
                throw new BadRequestHttpException();
            }

            $isLeader = $user->alliance_role == Alliance::ROLE_LEADER;

            $user->update([
                'alliance_id' => null,
                'alliance_role' => Alliance::ROLE_MEMBER,
                'alliance_joined_at' => null,
            ]);

            app(MegastructureManager::class)->syncMember($user, $alliance->id);

            $members = $alliance->members()
                ->orderBy('is_bot')
                ->orderByDesc('alliance_role')
                ->orderBy('alliance_joined_at')
                ->orderBy('id')
                ->get();

            // There is nobody left who could manage it.
            if ($members->where('is_bot', false)->isEmpty()) {
                $alliance->delete();

                return;
            }

            $this->log($alliance, $user, $event);

            if ($isLeader) {
                $members->first()->update(['alliance_role' => Alliance::ROLE_LEADER]);
                $this->log($alliance, $members->first(), 'leader');
            }

            $this->refresh($members->modelKeys());
        });
    }

    /**
     * Change the role of the member.
     */
    public function changeRole(User $leader, User $member, $role)
    {
        DB::transaction(function () use ($leader, $member, $role) {
            $alliance = Alliance::whereKey($leader->alliance_id)->lockForUpdate()->firstOrFail();
            $leader = $this->lock($leader);
            $member = $this->lock($member);

            if ($leader->alliance_id != $alliance->id
                || $leader->alliance_role != Alliance::ROLE_LEADER
                || $member->alliance_id != $alliance->id
                || $member->id == $leader->id
                || $member->is_bot) {
                throw new BadRequestHttpException();
            }

            // There is always exactly one leader.
            if ($role == Alliance::ROLE_LEADER) {
                $leader->update(['alliance_role' => Alliance::ROLE_OFFICER]);
            }

            $member->update(['alliance_role' => $role]);

            $this->log($alliance, $member, ['member', 'officer', 'leader'][$role]);
            $this->refresh($alliance->members()->pluck('id'));
        });
    }

    /**
     * Write a message to all members.
     *
     * @return AllianceMessage
     */
    public function write(User $user, $message, ?array $link = null)
    {
        $alliance = $user->alliance;

        $created = $alliance->messages()->create([
            'user_id' => $user->id,
            'message' => $message,
            'link' => $link,
        ]);

        User::whereKey($user->id)->toBase()->update(['alliance_read_id' => $created->id]);

        $this->refresh($alliance->members()->where('is_bot', false)->pluck('id'));

        return $created;
    }

    /**
     * Get the number of things the player has not seen yet.
     *
     * @return int
     */
    public function notificationCount(User $user)
    {
        if (! $user->alliance_id) {
            return AllianceRequest::where('user_id', $user->id)->where('is_invitation', true)->count();
        }

        $count = AllianceMessage::where('alliance_id', $user->alliance_id)
            ->where('id', '>', $user->alliance_read_id)
            ->whereNull('event')
            ->count();

        if ($user->alliance_role >= Alliance::ROLE_OFFICER) {
            $count += AllianceRequest::where('alliance_id', $user->alliance_id)->where('is_invitation', false)->count();
        }

        return $count;
    }

    /**
     * Add the player to the alliance.
     */
    protected function addMember(Alliance $alliance, User $user, $role = Alliance::ROLE_MEMBER, $event = 'joined')
    {
        if ($alliance->members()->count() >= config('game.alliance.member_limit')) {
            $this->fail('alliance', 'full');
        }

        AllianceRequest::where('user_id', $user->id)->delete();

        $user->update([
            'alliance_id' => $alliance->id,
            'alliance_role' => $role,
            'alliance_joined_at' => Carbon::now(),
            'alliance_read_id' => (int) $alliance->messages()->max('id'),
        ]);

        app(MegastructureManager::class)->syncMember($user, $alliance->id);

        $this->log($alliance, $user, $event);
        $this->refresh($alliance->members()->pluck('id'));
    }

    /**
     * Write the event to the chat.
     */
    protected function log(Alliance $alliance, User $user, $event)
    {
        $alliance->messages()->create([
            'user_id' => $user->id,
            'event' => $event,
            'message' => $user->username,
        ]);
    }

    /**
     * Refresh the pages of the players.
     */
    protected function refresh($ids)
    {
        foreach ($ids as $id) {
            event(new UserUpdated($id));
        }
    }

    /**
     * Get the current state of the user.
     *
     * @return User
     */
    protected function lock(User $user)
    {
        return User::whereKey($user->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Show an error to the player.
     *
     * @throws ValidationException
     */
    protected function fail($name, $error)
    {
        throw ValidationException::withMessages([
            $name => trans("messages.alliance.error.{$error}", [
                'cost' => number_format(config('game.alliance.cost'), 0, ',', app()->getLocale() === 'de' ? '.' : ','),
            ]),
        ]);
    }
}
