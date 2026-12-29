<?php

namespace App\Game;

use App\Models\FleetPreset;
use App\Models\Unit;
use App\Models\User;
use App\Support\Universe;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The saved fleets of a player.
 */
class PresetManager
{
    const LIMIT = 10;

    /**
     * Get the saved fleets.
     *
     * @return array
     */
    public function all(User $user)
    {
        return Universe::inMain(fn () => FleetPreset::where('user_id', $user->id)->orderBy('name')->orderBy('id')->get()
            ->map(fn (FleetPreset $preset) => [
                'id' => $preset->id,
                'name' => $preset->name,
                // An empty list would be an array for the browser.
                'quantity' => (object) $preset->quantity,
            ])
            ->all());
    }

    /**
     * Save a fleet. The same name replaces the old one.
     */
    public function store(User $user, $name, Collection $quantities)
    {
        $quantities = $quantities->only(Unit::whereKey($quantities->keys())->pluck('id'))->all();

        if (! $quantities) {
            throw ValidationException::withMessages(['quantity' => trans('messages.preset.empty')]);
        }

        Universe::inMain(function () use ($user, $name, $quantities) {
            $presets = FleetPreset::where('user_id', $user->id);

            if ($presets->clone()->where('name', '!=', $name)->count() >= static::LIMIT) {
                throw ValidationException::withMessages(['name' => trans('messages.preset.full', ['count' => static::LIMIT])]);
            }

            FleetPreset::updateOrCreate(['user_id' => $user->id, 'name' => $name], ['quantity' => $quantities]);
        });
    }

    public function destroy(User $user, $id)
    {
        Universe::inMain(fn () => FleetPreset::where('user_id', $user->id)->findOrFail($id)->delete());
    }
}
