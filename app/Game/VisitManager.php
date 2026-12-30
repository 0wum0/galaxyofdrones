<?php

namespace App\Game;

use App\Models\Building;
use App\Models\Grid;
use App\Models\Planet;
use App\Models\User;

/**
 * A look at the surface of another player. It must not replace a scout, so the
 * exact levels, the units, the stock and the defense stay secret.
 */
class VisitManager
{
    /**
     * The levels with another picture, the same as in Sprites.js.
     */
    const LEVELS = [10, 8, 4];

    /**
     * @return bool
     */
    public static function isEnabled()
    {
        return (bool) config('game.visit.is_enabled');
    }

    /**
     * Get what a visitor sees.
     *
     * @return array
     */
    public function state(User $visitor, Planet $planet)
    {
        abort_unless(static::isEnabled() && $planet->user, 404);

        $isFriend = $visitor->id === $planet->user_id || (bool) $visitor->isCompanionOf($planet->user);

        return [
            'id' => $planet->id,
            'name' => $planet->display_name,
            'resource_id' => $planet->resource_id,
            'x' => $planet->x,
            'y' => $planet->y,
            'username' => $planet->user->username,
            'avatar' => $planet->user->avatar(),
            'alliance' => $planet->user->alliance?->tag,
            'is_friend' => $isFriend,
            'focus' => FocusManager::badge($planet),
            'decor' => DecorManager::of($planet),
            'heart' => app(BeautyManager::class)->heart($visitor, $planet),
            'grids' => $planet->grids()->with('building')->get()->map(fn (Grid $grid) => $this->grid($grid, $isFriend))->all(),
        ];
    }

    /**
     * @return array
     */
    protected function grid(Grid $grid, $isFriend)
    {
        // The defense is camouflaged, it looks like a free field.
        $building = ! $isFriend && $grid->building?->type === Building::TYPE_DEFENSIVE ? null : $grid->building;
        $level = $building ? collect(static::LEVELS)->first(fn ($level) => $grid->level >= $level, 1) : null;

        return [
            'id' => $grid->id,
            'x' => $grid->x,
            'y' => $grid->y,
            'type' => $grid->type,
            'building_id' => $building?->id,
            'name' => $building?->translation('name'),
            'level' => $level,
            'masterwork' => $building && MasterworkManager::isEnabled() && $grid->level >= $building->end_level ? (int) $grid->masterwork : 0,
            'construction' => null,
            'upgrade' => null,
            'training' => null,
        ];
    }
}
