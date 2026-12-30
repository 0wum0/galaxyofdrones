<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\Alliance;
use App\Models\AllianceDonation;
use App\Models\AllianceTransfer;
use App\Models\AllianceWish;
use App\Models\Message;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\Language;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The members of an alliance give each other energy, directly or with the
 * common bank. The limits stop players who feed themselves with a second
 * account.
 */
class AidManager
{
    /**
     * Everybody can receive so much, also a beginner.
     */
    const MIN_LIMIT = 2000;

    /**
     * The gifts are shown and counted for this time.
     */
    const KEEP_DAYS = 60;

    const RANKING_DAYS = 30;

    /**
     * Get the energy the player can receive in one day.
     *
     * @return int
     */
    public function limit(User $user)
    {
        return (int) max(static::MIN_LIMIT, $user->level * config('game.alliance.energy_per_level'));
    }

    /**
     * Get the energy the player can still receive today.
     *
     * @return int
     */
    public function left(User $user)
    {
        $received = AllianceTransfer::where('recipient_id', $user->id)
            ->whereIn('kind', [AllianceTransfer::ENERGY, AllianceTransfer::PAYOUT])
            ->where('created_at', '>', Carbon::now()->subDay())
            ->sum('value');

        return (int) max(0, $this->limit($user) - $received);
    }

    /**
     * Get the seconds until the player can use the gifts. New members wait.
     *
     * @return int
     */
    public function wait(User $user)
    {
        $time = $user->alliance_joined_at?->copy()->addHours((int) config('game.alliance.trust_hours'));

        return $time ? max(0, (int) Carbon::now()->diffInSeconds($time, false)) : 0;
    }

    /**
     * Get everything for the page.
     *
     * @return array
     */
    public function state(User $user)
    {
        $alliance = $user->alliance;
        $since = Carbon::now()->subDays(static::RANKING_DAYS);
        $members = $alliance->members()->where('is_bot', false)->orderBy('username')->get();

        $sums = fn ($column) => $alliance->transfers()
            ->whereIn('kind', [AllianceTransfer::ENERGY, AllianceTransfer::DEPOSIT, AllianceTransfer::RESOURCES, AllianceTransfer::UNITS])
            ->where('created_at', '>', $since)
            ->whereNotNull($column)
            ->toBase()
            ->selectRaw("{$column} as id, sum(value) as total")
            ->groupBy($column)
            ->pluck('total', 'id');

        $given = $sums('sender_id');
        $received = $sums('recipient_id');

        return [
            'is_enabled' => (bool) config('game.alliance.can_send_energy'),
            'energy' => (int) $user->energy,
            'wait' => $this->wait($user),
            'left' => $this->left($user),
            'limit' => $this->limit($user),
            'bank' => $alliance->energy,
            'notice' => $alliance->notice,
            'alert' => [
                'remaining' => $alliance->isAlerted() ? (int) Carbon::now()->diffInSeconds($alliance->alert_until) : 0,
                'cost' => $this->alertCost($alliance),
                'bonus' => (int) config('game.alliance.alert_bonus'),
                'hours' => (int) config('game.alliance.alert_hours'),
            ],
            'members' => $members->map(fn (User $member) => [
                'username' => $member->username,
                'avatar' => $member->avatar(),
                'is_own' => $member->id == $user->id,
                'left' => $this->wait($member) ? 0 : $this->left($member),
                'is_new' => $this->wait($member) > 0,
                'given' => (int) ($given[$member->id] ?? 0),
                'received' => (int) ($received[$member->id] ?? 0),
            ])->sortByDesc('given')->values(),
            'wishes' => $alliance->wishes()->with('user')->orderBy('id')->get()->map(fn (AllianceWish $wish) => [
                'id' => $wish->id,
                'username' => $wish->user->username,
                'avatar' => $wish->user->avatar(),
                'is_own' => $wish->user_id == $user->id,
                'energy' => $wish->energy,
                'received' => $wish->received,
                'text' => $wish->text,
            ]),
            'transfers' => $alliance->transfers()->with('sender', 'recipient')->latest('id')->limit(30)->get()->map(fn (AllianceTransfer $transfer) => [
                'id' => $transfer->id,
                'kind' => $transfer->kind,
                'sender' => $transfer->sender?->username,
                'recipient' => $transfer->recipient?->username,
                'value' => (int) $transfer->value,
                'created_at' => $transfer->created_at->toDateTimeString(),
            ]),
        ];
    }

    /**
     * Give energy to a member.
     */
    public function send(User $user, User $recipient, int $energy)
    {
        $this->transaction($user, function (Alliance $alliance, User $user) use ($recipient, $energy) {
            $recipient = $this->recipient($alliance, $user, $recipient, $energy);
            $this->trust($user);

            if ($recipient->is($user)) {
                $this->fail('self');
            }

            $this->pay($user, $energy);
            $recipient->incrementEnergy($energy);
            $this->log($alliance, AllianceTransfer::ENERGY, $energy, $user, $recipient);

            $wish = $alliance->wishes()->where('user_id', $recipient->id)->first();

            if ($wish) {
                $wish->received += $energy;
                $wish->received >= $wish->energy ? $wish->delete() : $wish->save();
            }

            $this->tell($recipient, trans('messages.aid.message_energy', ['user' => $user->username, 'energy' => $this->number($energy)]));
        });
    }

    /**
     * Put energy into the bank.
     */
    public function deposit(User $user, int $energy)
    {
        $this->transaction($user, function (Alliance $alliance, User $user) use ($energy) {
            $this->pay($user, $energy);
            $alliance->increment('energy', $energy);
            $this->log($alliance, AllianceTransfer::DEPOSIT, $energy, $user);
        });
    }

    /**
     * Give energy of the bank to a member.
     */
    public function payout(User $user, User $recipient, int $energy)
    {
        $this->transaction($user, function (Alliance $alliance, User $user) use ($recipient, $energy) {
            $this->officer($user);
            $recipient = $this->recipient($alliance, $user, $recipient, $energy);
            $this->withdraw($alliance, $energy);

            $recipient->incrementEnergy($energy);
            $this->log($alliance, AllianceTransfer::PAYOUT, $energy, $user, $recipient);
            $this->tell($recipient, trans('messages.aid.message_payout', ['user' => $user->username, 'energy' => $this->number($energy)]));
        });
    }

    /**
     * Pay a megastructure with the bank.
     */
    public function works(User $user, $type, int $energy)
    {
        $this->transaction($user, function (Alliance $alliance, User $user) use ($type, $energy) {
            $this->officer($user);

            if ($alliance->energy < $energy) {
                $this->fail('bank');
            }

            $donation = fn () => AllianceDonation::firstOrNew(['alliance_id' => $alliance->id, 'user_id' => $user->id]);
            $before = (int) $donation()->energy;

            // The officer only carries the energy to the building site.
            $user->incrementEnergy($energy);
            app(MegastructureManager::class)->donate($user, $type, $energy);

            $row = $donation();
            $used = (int) $row->energy - $before;
            $row->update(['energy' => $before]);
            User::whereKey($user->id)->first()->decrementEnergy($energy - $used);

            $this->withdraw($alliance, $used);
            $this->log($alliance, AllianceTransfer::WORKS, $used, $user);
        });
    }

    /**
     * Get the energy for the red alert.
     *
     * @return int
     */
    public function alertCost(Alliance $alliance)
    {
        return (int) config('game.alliance.alert_cost') * $alliance->members()->count();
    }

    /**
     * All planets of the members defend themselves better for some hours.
     */
    public function alert(User $user)
    {
        $this->transaction($user, function (Alliance $alliance, User $user) {
            $this->officer($user);

            if ($alliance->isAlerted()) {
                $this->fail('alerted');
            }

            $cost = $this->alertCost($alliance);

            $this->withdraw($alliance, $cost);
            $alliance->update(['alert_until' => Carbon::now()->addHours((int) config('game.alliance.alert_hours'))]);
            $this->log($alliance, AllianceTransfer::ALERT, $cost, $user);

            $alliance->messages()->create(['user_id' => $user->id, 'event' => 'alert', 'message' => $user->username]);
        });
    }

    /**
     * Get the factor for the defense of the planets.
     *
     * @return float
     */
    public function defenseFactor(?User $user)
    {
        return $user?->alliance?->isAlerted() ? 1 + config('game.alliance.alert_bonus') / 100 : 1;
    }

    /**
     * Ask the others for energy.
     */
    public function wish(User $user, int $energy, $text)
    {
        $this->transaction($user, function (Alliance $alliance, User $user) use ($energy, $text) {
            $this->trust($user);

            AllianceWish::updateOrCreate(['user_id' => $user->id], [
                'alliance_id' => $alliance->id, 'energy' => min($energy, $this->limit($user)), 'received' => 0, 'text' => $text,
            ]);
        });
    }

    public function unwish(User $user)
    {
        $this->transaction($user, fn (Alliance $alliance, User $user) => AllianceWish::where('user_id', $user->id)->delete());
    }

    /**
     * Change the text on the notice board.
     */
    public function notice(User $user, $text)
    {
        $this->transaction($user, function (Alliance $alliance, User $user) use ($text) {
            $this->officer($user);
            $alliance->update(['notice' => $text]);
        });
    }

    /**
     * Write to the mailbox of every member.
     */
    public function circular(User $user, $text)
    {
        $this->officer($user);

        if (! Cache::add("alliance-circular-{$user->alliance_id}", 1, 3600)) {
            $this->fail('circular');
        }

        foreach ($user->alliance->members()->whereKeyNot($user->id)->where('is_bot', false)->get() as $member) {
            $message = Message::create([
                'sender_id' => $user->id, 'recipient_id' => $member->id,
                'message' => Language::for($member, trans('messages.aid.circular_prefix', ['alliance' => $user->alliance->name]))."\n\n{$text}",
            ]);

            $member->notify(new MessageSended($message->id));
        }
    }

    /**
     * Remember goods or ships for an ally, the watch looks for one-way gifts.
     */
    public function track(User $user, ?User $recipient, $kind, $value)
    {
        if ($user->isCompanionOf($recipient)) {
            AllianceTransfer::create([
                'alliance_id' => $user->isAlliedWith($recipient) ? $user->alliance_id : null, 'sender_id' => $user->id, 'recipient_id' => $recipient->id,
                'kind' => $kind, 'value' => max(0, (int) round($value)),
            ]);
        }
    }

    /**
     * Forget the old gifts and the wishes of those who have left.
     */
    public function run()
    {
        AllianceTransfer::where('created_at', '<', Carbon::now()->subDays(static::KEEP_DAYS))->delete();

        AllianceWish::with('user')->get()
            ->filter(fn (AllianceWish $wish) => $wish->user->alliance_id != $wish->alliance_id || $wish->updated_at < Carbon::now()->subDays(7))
            ->each->delete();
    }

    /**
     * Get the current state of the member, who must be able to receive it.
     */
    protected function recipient(Alliance $alliance, User $user, User $recipient, $energy)
    {
        $recipient = $recipient->is($user) ? $user : User::whereKey($recipient->id)->lockForUpdate()->firstOrFail();

        if ($recipient->alliance_id != $alliance->id || $recipient->is_bot) {
            $this->fail('member');
        }

        if ($this->wait($recipient)) {
            $this->fail('new_member');
        }

        if ($energy > $this->left($recipient)) {
            $this->fail('limit', ['energy' => $this->number($this->left($recipient))]);
        }

        return $recipient;
    }

    protected function trust(User $user)
    {
        if ($this->wait($user)) {
            $this->fail('new_own', ['hours' => config('game.alliance.trust_hours')]);
        }
    }

    protected function officer(User $user)
    {
        abort_unless($user->alliance_id && $user->alliance_role >= Alliance::ROLE_OFFICER, 403);
    }

    protected function pay(User $user, $energy)
    {
        if (! $user->hasEnergy($energy)) {
            $this->fail('energy');
        }

        $user->decrementEnergy($energy);
    }

    protected function withdraw(Alliance $alliance, $energy)
    {
        if ($alliance->energy < $energy) {
            $this->fail('bank');
        }

        $alliance->decrement('energy', $energy);
    }

    protected function log(Alliance $alliance, $kind, $value, User $user, ?User $recipient = null)
    {
        $alliance->transfers()->create([
            'sender_id' => $user->id, 'recipient_id' => $recipient?->id, 'kind' => $kind, 'value' => $value,
        ]);
    }

    /**
     * All of it is locked in the same order, so nobody can spend it twice.
     */
    protected function transaction(User $user, callable $callback)
    {
        if (! config('game.alliance.can_send_energy')) {
            $this->fail('disabled');
        }

        DB::transaction(function () use ($user, $callback) {
            $alliance = Alliance::whereKey($user->alliance_id)->lockForUpdate()->firstOrFail();
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            abort_unless($user->alliance_id == $alliance->id, 403);

            $callback($alliance, $user);

            foreach ($alliance->members()->where('is_bot', false)->pluck('id') as $id) {
                event(new UserUpdated($id));
            }
        });
    }

    protected function tell(User $user, $text)
    {
        $message = Message::create(['recipient_id' => $user->id, 'message' => $text]);

        $user->notify(new MessageSended($message->id, false));
    }

    protected function number($number)
    {
        return Language::number($number);
    }

    protected function fail($error, array $values = [])
    {
        throw ValidationException::withMessages(['alliance' => trans("messages.aid.error.{$error}", $values)]);
    }
}
