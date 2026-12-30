<?php

namespace App\Transformers;

use App\Game\CommanderManager;
use App\Game\FleetManager;
use App\Game\SkinManager;
use App\Models\Movement;
use App\Models\Unit;
use Illuminate\Contracts\Auth\Factory as Auth;

/**
 * One line in the list of the fleets.
 */
class FleetRowTransformer extends Transformer
{
    public function __construct(protected Auth $auth, protected FleetManager $manager)
    {
    }

    /**
     * {@inheritdoc}
     *
     * @param Movement $item
     */
    public function transform($item)
    {
        $user = $this->auth->guard()->user();
        $status = $this->manager->status($user, $item);
        $isKnown = in_array($status, ['own', 'ally']);
        $quantity = $item->units->sum('pivot.quantity');
        $target = $this->target($item);
        $isAttack = $item->isAttack();
        [$x, $y] = $item->is_joined ? $item->destination() : $item->position();

        return [
            'id' => $item->id,
            'type' => $item->type,
            'status' => $status,
            'is_return' => $this->isReturn($item),
            'is_joined' => $item->is_joined,
            'is_convoy' => $item->isConvoy(),
            'username' => $item->user->username,
            'skin' => SkinManager::chosen($item->user, SkinManager::DRONE),
            'unit_id' => $this->manager->leader($item)?->id,
            'quantity' => $isKnown ? $quantity : FleetTransformer::estimate($quantity),
            'units' => $isKnown ? $item->units->sortBy('sort_order')->map(fn (Unit $unit) => [
                'id' => $unit->id, 'name' => $unit->translation('name'), 'quantity' => (int) $unit->pivot->quantity,
            ])->values() : [],
            'commander' => $isKnown ? app(CommanderManager::class)->portrait($item->commander) : null,
            'remaining' => $item->is_joined ? 0 : $item->remaining,
            'duration' => max(1, (int) $item->created_at->diffInSeconds($item->ended_at, true)),
            'from' => $item->start->display_name,
            'to' => $target,
            'to_user' => $item->type == Movement::TYPE_STATION ? $item->guarded?->user?->username : ($isAttack ? $item->end->user?->username : null),
            'partners' => $isAttack ? $item->partners_count : 0,
            'x' => $x,
            'y' => $y,
            'action' => $item->is_joined ? null : $this->manager->action($user, $item)[0],
            'is_mine' => $isAttack && $item->end->user_id == $user->id,
            'guard' => $isAttack && ! $isKnown && config('game.alliance.can_station') && $user->isCompanionOf($item->end->user) ? [
                'id' => $item->end_id, 'name' => $item->end->display_name, 'username' => $item->end->user->username,
            ] : null,
        ];
    }

    /**
     * Get the name of the target.
     */
    protected function target(Movement $item)
    {
        return match (true) {
            $item->type == Movement::TYPE_STATION => $item->guarded?->display_name,
            $item->type == Movement::TYPE_JOIN => $item->target?->end->display_name,
            in_array($item->type, [Movement::TYPE_INTERCEPT, Movement::TYPE_ESCORT]) => $item->target
                ? trans('messages.fleet.title').' '.$item->target->user->username
                : null,
            $item->type == Movement::TYPE_SALVAGE => trans('messages.discovery.wreck'),
            $item->megastructure_id !== null => $item->megastructure?->name,
            $item->moon_id !== null => $item->moon?->name,
            default => $item->end->display_name,
        };
    }

    /**
     * The way home has the same type as reinforcements.
     */
    protected function isReturn(Movement $item)
    {
        return $item->type == Movement::TYPE_SUPPORT && $item->end->user_id == $item->user_id
            && ($item->start_x !== null || $item->start->user_id != $item->user_id);
    }
}
