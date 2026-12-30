<?php

namespace App\Game;

use App\Events\PlanetUpdated;
use App\Models\Building;
use App\Models\Message;
use App\Models\Mission;
use App\Models\MissionLog;
use App\Models\Resource;
use App\Models\User;
use App\Support\Language;
use App\Notifications\MessageSended;
use App\Notifications\MissionLogCreated;
use App\Support\Util;
use Carbon\Carbon;

class MissionManager
{
    /**
     * The storage manager instance.
     *
     * @var StorageManager
     */
    protected $storageManager;

    /**
     * Constructor.
     */
    public function __construct(StorageManager $storageManager)
    {
        $this->storageManager = $storageManager;
    }

    /**
     * Create rand.
     *
     * @return Mission
     */
    public function createRand(User $user)
    {
        $mission = Mission::create([
            'user_id' => $user->id,
            'energy' => 0,
            'experience' => 0,
            'ended_at' => Carbon::now()->addSeconds(config('game.mission.expiration_time')),
        ]);

        $resources = $user->findMissionResources();

        $resources = $resources->random(
            mt_rand(1, $resources->count())
        );

        $totalFrequency = $resources->sum('frequency');
        $totalCapacity = $user->planets->sum('capacity') * $this->randCapacityMultiplier();

        foreach ($resources as $resource) {
            $quantity = ceil(
                $resource->frequency / $totalFrequency * $totalCapacity
            );

            $energy = round(
                $quantity * $resource->efficiency
            );

            $mission->energy += round(
                $energy * config('game.mission.energy_bonus')
            );

            $mission->experience += round(
                $energy * config('game.mission.experience_bonus')
            );

            $mission->resources()->attach($resource->id, [
                'quantity' => $quantity,
            ]);
        }

        $mission->save();

        if (! $user->is_bot) {
            $this->createMessage($mission);
        }

        return $mission;
    }

    /**
     * Tell the player what to do. The message is deleted with the mission.
     *
     * @return Message
     */
    public function createMessage(Mission $mission)
    {
        $trader = Building::findByType(Building::TYPE_TRADER);

        $resources = $mission->resources()->orderBy('sort_order')->get()->map(function (Resource $resource) {
            return '- '.Language::number($resource->pivot->quantity).' '.$resource->translation('name');
        });

        $message = Message::create([
            'recipient_id' => $mission->user_id,
            'mission_id' => $mission->id,
            'message' => trans('messages.mission.message', [
                'resources' => $resources->implode("\n"),
                'trader' => $trader ? $trader->translation('name') : '',
            ]),
        ]);

        // There are a few missions a day, too many for an email.
        $mission->user->notify(
            new MessageSended($message->id, false)
        );

        return $message;
    }

    /**
     * Create log.
     *
     * @return MissionLog
     */
    public function createLog(Mission $mission)
    {
        $missionLog = MissionLog::create([
            'user_id' => $mission->user_id,
            'energy' => $mission->energy,
            'experience' => $mission->experience,
        ]);

        foreach ($mission->resources as $resource) {
            $missionLog->resources()->attach($resource->id, [
                'quantity' => $resource->pivot->quantity,
            ]);
        }

        $missionLog->user->notify(
            new MissionLogCreated($missionLog->id)
        );

        return $missionLog;
    }

    /**
     * Finish.
     *
     * @throws \Exception|\Throwable
     */
    public function finish(Mission $mission)
    {
        $factor = app(EventManager::class)->factor(EventManager::MISSION)
            * app(TechnologyManager::class)->factor($mission->user, TechnologyManager::FIELDWORK);

        $mission->energy = (int) round($mission->energy * $factor);
        $mission->experience = (int) round($mission->experience * $factor);

        $mission->user->incrementEnergyAndExperience(
            $mission->energy, $mission->experience
        );

        $this->storageManager->takeAll($mission->user, $mission->resources);

        $this->createLog($mission);

        app(TaskManager::class)->track($mission->user, TaskManager::MISSION);

        $mission->delete();

        event(new PlanetUpdated($mission->user->capital_id));
    }

    /**
     * Get a random capacity multiplier.
     *
     * @return float
     */
    protected function randCapacityMultiplier()
    {
        return config('game.mission.min_capacity') + (config('game.mission.max_capacity') - config('game.mission.min_capacity')) * Util::randFloat();
    }
}
