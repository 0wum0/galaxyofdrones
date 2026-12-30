<?php

namespace App\Transformers;

use App\Game\CommanderManager;
use App\Game\ContractManager;
use App\Game\FairnessManager;
use App\Game\FleetManager;
use App\Game\GroupManager;
use App\Game\SkinManager;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Unit;
use Illuminate\Contracts\Auth\Factory as Auth;

class FleetTransformer extends Transformer
{
    public function __construct(protected Auth $auth, protected FleetManager $manager)
    {
    }

    /**
     * Transform the item. The exact numbers are only for the owner and the allies.
     *
     * @param  Movement  $item
     * @return array
     */
    public function transform($item)
    {
        $user = $this->auth->guard()->user();
        $status = $this->manager->status($user, $item);
        $isKnown = in_array($status, ['own', 'ally']);
        [$action, $reason] = $this->manager->action($user, $item);
        $contract = $item->isConvoy() ? app(ContractManager::class)->escortOf($item) : null;

        return [
            'id' => $item->id,
            'type' => $item->type,
            'status' => $status,
            'is_convoy' => $item->isConvoy(),
            'commander' => $isKnown ? app(CommanderManager::class)->portrait($item->commander) : null,
            'remaining' => $item->remaining,
            'arrives_at' => $item->ended_at->toDateTimeString(),
            'user' => [
                'username' => $item->user->username,
                'alliance' => $item->user->alliance?->tag,
            ],
            'skin' => SkinManager::chosen($item->user, SkinManager::DRONE),
            'unit_id' => $this->manager->leader($item)?->id,
            'start' => $this->planet($item->start),
            'end' => $this->planet($item->end),
            'target' => $item->target ? [
                'id' => $item->target->id,
                'username' => $item->target->user->username,
            ] : null,
            'guarded' => $item->type == Movement::TYPE_STATION && $item->guarded ? $this->planet($item->guarded) : null,
            'structure' => $item->megastructure?->name ?? $item->moon?->name,
            'is_salvage' => $item->type == Movement::TYPE_SALVAGE,
            'has_passage' => (bool) $item->passage(),
            'is_joined' => $item->is_joined,
            'quantity' => $isKnown ? $item->units->sum('pivot.quantity') : static::estimate($item->units->sum('pivot.quantity')),
            'units' => $this->units($item, $isKnown),
            'resources' => $item->resources->map(fn ($resource) => [
                'id' => $resource->id,
                'name' => $resource->translation('name'),
                'quantity' => $isKnown ? $resource->pivot->quantity : null,
            ])->values(),
            'action' => $action,
            'reason' => $reason,
            'ends_protection' => ($action === 'raid' && $this->fairnessEnds($user, $item->user)) || ($action === 'join' && $this->fairnessEnds($user, $item->end->user)),
            'partner_count' => $item->isAttack() ? $item->partners()->count() : 0,
            'wait' => $action === 'join' ? app(GroupManager::class)->wait($item) : 0,
            'partners' => $isKnown && $item->isAttack() ? $this->fleets($item, Movement::TYPE_JOIN) : [],
            'interceptors' => $this->fleets($item, Movement::TYPE_INTERCEPT),
            // Strangers have to find out themselves who protects the convoy.
            'escorts' => $isKnown ? $this->fleets($item, Movement::TYPE_ESCORT) : [],
            'has_escort' => $this->hasEscort($item),
            'contract' => $contract ? [
                'reward' => $contract->reward,
                'quantity' => $contract->quantity,
            ] : null,
            'can_hire' => $status === 'own' && ! $contract && $item->isConvoy() && $item->remaining >= ContractManager::ESCORT_TIME
                && config('game.contract.is_enabled') && config('game.convoy.is_enabled'),
            'planets' => $action || $contract ? $this->manager->hangars($user, $item) : [],
        ];
    }

    protected function fairnessEnds($user, $other)
    {
        return app(FairnessManager::class)->endsProtection($user, $other);
    }

    protected function hasEscort(Movement $item)
    {
        return $item->units->contains(fn (Unit $unit) => in_array($unit->type, FleetManager::COMBAT_TYPES))
            || $this->manager->followers($item, Movement::TYPE_ESCORT)->contains('is_joined', true);
    }

    /**
     * Get the fleets of the user and the allies which follow the fleet.
     */
    protected function fleets(Movement $item, $type)
    {
        $user = $this->auth->guard()->user();

        return $this->manager->followers($item, $type)
            ->filter(fn (Movement $movement) => in_array($this->manager->status($user, $movement), ['own', 'ally']))
            ->map(fn (Movement $movement) => [
                'id' => $movement->id,
                'username' => $movement->user->username,
                'is_joined' => $movement->is_joined,
                'remaining' => $movement->remaining,
                'units' => $this->units($movement, true),
            ])
            ->values();
    }

    protected function units(Movement $item, $isKnown)
    {
        return $item->units->sortBy('sort_order')->map(fn (Unit $unit) => [
            'id' => $unit->id,
            'name' => $unit->translation('name'),
            'quantity' => $isKnown ? $unit->pivot->quantity : null,
        ])->values();
    }

    /**
     * Round to one digit, so the strength can only be guessed.
     */
    public static function estimate($quantity)
    {
        $step = 10 ** max(0, strlen((string) (int) $quantity) - 1);

        return (int) max(1, round($quantity / $step) * $step);
    }

    protected function planet(Planet $planet)
    {
        return [
            'id' => $planet->id,
            'name' => $planet->display_name,
            'resource_id' => $planet->resource_id,
            'username' => $planet->user?->username,
            'x' => $planet->x,
            'y' => $planet->y,
        ];
    }
}
