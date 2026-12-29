<?php

namespace App\Game;

use App\Models\Construction;
use App\Models\Grid;
use App\Models\QueueItem;
use App\Models\Research;
use App\Models\Training;
use App\Models\Upgrade;
use App\Models\User;
use App\Models\UserTechnology;

/**
 * Collects everything which is built and researched right now, so the player
 * sees it without opening the buildings.
 */
class ProgressManager
{
    /**
     * @return array
     */
    public function state(User $user)
    {
        return [
            'builds' => $this->builds($user),
            'researches' => $this->researches($user),
            'trainings' => $this->trainings($user),
        ];
    }

    /**
     * Get the constructions and the upgrades of all planets.
     *
     * @return array
     */
    protected function builds(User $user)
    {
        $grids = Grid::whereIn('planet_id', $user->planets()->select('id'));
        $constructions = Construction::whereIn('grid_id', $grids->clone()->select('id'))->with('building')->get()->keyBy('grid_id');
        $upgrades = Upgrade::whereIn('grid_id', $grids->clone()->select('id'))->get()->keyBy('grid_id');
        $queue = QueueItem::whereIn('grid_id', $grids->clone()->select('id'))->whereNull('unit_id')->get()->countBy('grid_id');

        return $grids->whereIn('id', $constructions->keys()->merge($upgrades->keys())->merge($queue->keys())->unique())
            ->with('building', 'planet')
            ->get()
            ->filter(fn (Grid $grid) => $grid->building_id || $constructions->has($grid->id))
            ->map(function (Grid $grid) use ($constructions, $upgrades, $queue) {
                $running = $constructions->get($grid->id) ?? $upgrades->get($grid->id);
                $building = $grid->building ?? $running->building;
                $count = $queue->get($grid->id, 0);

                return [
                    'id' => $grid->id,
                    'planet_id' => $grid->planet_id,
                    'planet' => $grid->planet->display_name,
                    'building_id' => $building->id,
                    'name' => $building->translation('name'),
                    'level' => $running ? $running->level : $grid->level + 1,
                    // Without a time it waits for energy.
                    'remaining' => $running?->remaining,
                    'queue_count' => $running ? $count : $count - 1,
                ];
            })
            ->sortBy(fn ($build) => $build['remaining'] ?? PHP_INT_MAX)
            ->values()
            ->all();
    }

    /**
     * Get the researches of the laboratory and the technologies.
     *
     * @return array
     */
    protected function researches(User $user)
    {
        $researches = $user->researches()->with('researchable')->get()
            ->filter(fn (Research $research) => $research->researchable)
            ->map(fn (Research $research) => [
                'id' => "research-{$research->id}",
                'type' => strtolower(class_basename($research->researchable)),
                'item_id' => $research->researchable_id,
                'image' => null,
                'name' => $research->researchable->translation('name'),
                'level' => null,
                'remaining' => $research->remaining,
            ]);

        $technologies = $user->technologies()->whereNotNull('ended_at')->get()
            ->map(fn (UserTechnology $technology) => [
                'id' => "technology-{$technology->id}",
                'type' => 'technology',
                'item_id' => null,
                'image' => NewsManager::image("technology-{$technology->type}"),
                'name' => trans("messages.technology.types.{$technology->type}.name"),
                'level' => $technology->level + 1,
                'remaining' => $technology->remaining,
            ]);

        return $researches->toBase()->concat($technologies)->sortBy('remaining')->values()->all();
    }

    /**
     * Get the units of the current planet, first the running ones.
     *
     * @return array
     */
    protected function trainings(User $user)
    {
        $grids = Grid::where('planet_id', $user->current_id)->select('id');

        $transform = fn ($item, $remaining) => [
            'id' => ($item instanceof Training ? 'training' : 'queue')."-{$item->id}",
            'grid_id' => $item->grid_id,
            'unit_id' => $item->unit_id,
            'quantity' => $item->quantity,
            'remaining' => $remaining,
        ];

        return Training::whereIn('grid_id', $grids)->orderBy('ended_at')->get()
            ->toBase()
            ->map(fn (Training $training) => $transform($training, $training->remaining))
            ->concat(QueueItem::whereIn('grid_id', $grids)->whereNotNull('unit_id')->orderBy('id')->get()
                ->toBase()
                ->map(fn (QueueItem $item) => $transform($item, null)))
            ->values()
            ->all();
    }
}
