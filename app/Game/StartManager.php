<?php

namespace App\Game;

use App\Models\ForumPost;
use App\Models\Planet;
use App\Models\Resource;
use App\Models\Unit;
use App\Models\User;
use App\Support\Universe;
use Carbon\Carbon;

class StartManager
{
    /**
     * The shield manager instance.
     *
     * @var ShieldManager
     */
    protected $shieldManager;

    /**
     * Constructor.
     */
    public function __construct(ShieldManager $shieldManager)
    {
        $this->shieldManager = $shieldManager;
    }

    /**
     * Start the game on the planet.
     *
     * @param bool $withShield
     */
    public function start(User $user, Planet $capital, $withShield = true)
    {
        $user->occupy($capital);

        $user->update([
            'capital_id' => $capital->id,
            'current_id' => $capital->id,
            'started_at' => Carbon::now(),
        ]);

        app(FairnessManager::class)->start($user);

        foreach (['resources' => Resource::class, 'units' => Unit::class] as $relation => $model) {
            $unlocked = $model::where('is_unlocked', true)->pluck('id');
            $existing = $user->{$relation}()->get()->modelKeys();

            $user->{$relation}()->attach($unlocked->diff($existing), [
                'is_researched' => true,
                'quantity' => 0,
            ]);

            foreach ($unlocked->intersect($existing) as $id) {
                $user->{$relation}()->updateExistingPivot($id, ['is_researched' => true]);
            }
        }

        if ($withShield) {
            $this->shieldManager->create(
                $capital, config('game.shield.start_expiration_time')
            );
        }

        if (! Universe::isSeason() && ! $user->is_bot) {
            // The old posts of the forum are not new for anybody.
            $user->update(['forum_read_id' => (int) ForumPost::max('id')]);

            app(MailboxManager::class)->welcome($user);
        }
    }
}
