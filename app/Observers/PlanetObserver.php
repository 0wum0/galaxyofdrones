<?php

namespace App\Observers;

use App\Events\PlanetUpdated;
use App\Game\StateManager;
use App\Models\Planet;
use App\Models\QueueItem;
use App\Models\User;
use Illuminate\Contracts\Events\Dispatcher as Event;

class PlanetObserver
{
    /**
     * The event instance.
     *
     * @var Event
     */
    protected $event;

    /**
     * The state manager instance.
     *
     * @var StateManager
     */
    protected $stateManager;

    /**
     * Constructor.
     */
    public function __construct(Event $event, StateManager $stateManager)
    {
        $this->event = $event;
        $this->stateManager = $stateManager;
    }

    /**
     * Updating.
     */
    public function updating(Planet $planet)
    {
        if ($planet->isDirty('user_id')) {
            $userId = $planet->getOriginal('user_id');

            if ($userId) {
                $user = User::find($userId);

                $planet->custom_name = null;
                $planet->focus = null;
                $planet->focus_at = null;
                $planet->decor = null;
                $planet->capacity = null;
                $planet->supply = null;
                $planet->mining_rate = null;
                $planet->production_rate = null;
                $planet->defense_bonus = null;
                $planet->construction_time_bonus = null;
                $planet->shield()->delete();
                $planet->incomingMovements()->where('user_id', $user->id)->delete();
                $planet->outgoingMovements()->where('user_id', $user->id)->delete();
                $planet->constructions()->delete();
                $planet->upgrades()->delete();
                $planet->trainings()->delete();
                QueueItem::whereIn('grid_id', $planet->grids()->select('id'))->delete();

                $planet->grids()->update([
                    'level' => null,
                    'building_id' => null,
                    'masterwork' => 0,
                ]);

                if ($planet->id == $user->current_id) {
                    $user->update([
                        'current_id' => $user->capital_id,
                    ]);
                }
            }
        }
    }

    /**
     * Updated.
     */
    public function updated(Planet $planet)
    {
        // The production of the user is the sum of the already saved planets.
        $userIds = array_filter(array_unique([
            $planet->getOriginal('user_id'), $planet->user_id,
        ]));

        foreach ($userIds as $userId) {
            $user = $planet->relationLoaded('user') && $planet->user && $planet->user->id == $userId
                ? $planet->user
                : User::find($userId);

            $this->stateManager->syncUser($user);
        }

        $this->event->dispatch(
            new PlanetUpdated($planet->id)
        );
    }
}
