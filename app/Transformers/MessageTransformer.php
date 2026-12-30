<?php

namespace App\Transformers;

use App\Game\AnnouncementManager;
use App\Game\StorageManager;
use App\Models\Message;
use App\Models\Mission;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory as Auth;

class MessageTransformer extends Transformer
{
    /**
     * The auth instance.
     *
     * @var Auth
     */
    protected $auth;

    /**
     * Constructor.
     */
    public function __construct(Auth $auth)
    {
        $this->auth = $auth;
    }

    /**
     * {@inheritdoc}
     *
     * @param Message $item
     */
    public function transform($item)
    {
        /** @var \App\Models\User $user */
        $user = $this->auth->guard()->user();

        return [
            'id' => $item->id,
            'type' => $item->type,
            'message' => nl2br(e($item->message)),
            'created_at' => $item->created_at->toDateTimeString(),
            'sender' => $item->sender ? [
                'id' => $item->sender->id,
                'username' => $item->sender->username,
                'is_own' => $item->sender->id === $user->id,
                'is_blocked' => ! empty($user->findByBlocked($item->sender)),
                'is_blocked_by' => ! empty($item->sender->findByBlocked($user)),
            ] : null,
            'announcement' => $item->announcement
                ? app(AnnouncementManager::class)->show($item->announcement)
                : null,
            'mission' => $item->mission
                ? $this->mission($user, $item->mission)
                : null,
        ];
    }

    /**
     * Get the current progress of the mission.
     *
     * @return array
     */
    protected function mission(User $user, Mission $mission)
    {
        $quantities = app(StorageManager::class)->resourceQuantities($user);

        $resources = $mission->resources->map(function (Resource $resource) use ($quantities) {
            $quantity = $quantities['storage']->get($resource->id, 0) + $quantities['planet']->get($resource->id, 0);

            return [
                'id' => $resource->id,
                'name' => $resource->translation('name'),
                'quantity' => $resource->pivot->quantity,
                'delivered' => min($quantity, $resource->pivot->quantity),
                'is_complete' => $quantity >= $resource->pivot->quantity,
            ];
        });

        return [
            'energy' => $mission->energy,
            'experience' => $mission->experience,
            'ended_at' => $mission->ended_at->toDateTimeString(),
            'is_completable' => $resources->every('is_complete'),
            'resources' => $resources,
        ];
    }
}
