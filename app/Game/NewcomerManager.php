<?php

namespace App\Game;

use App\Models\User;

/**
 * New players start with a small menu. The other windows appear bit by bit,
 * each one with a short explanation.
 */
class NewcomerManager
{
    /**
     * The window => the finished steps of the introduction or the level the
     * player needs, one of them is enough.
     */
    const UNLOCKS = [
        'task' => [4, 3],
        'mothership' => [6, 3],
        'starmap' => [8, 3],
        'fleets' => [10, 3],
        'campaign' => [10, 3],
        'enemy' => [10, 3],
        'lexicon' => [10, 3],
        'market' => [11, 3],
        'alliance' => [11, 3],
        'trophy' => [11, 3],
        'friends' => [12, 4],
        'empire' => [12, 4],
        'commanders' => [12, 4],
        'shop' => [12, 4],
        'news' => [null, 4],
        'tournament' => [null, 4],
        'pass' => [null, 5],
        'espionage' => [null, 5],
        'contract' => [null, 5],
        'officers' => [null, 5],
        'skins' => [null, 6],
        'style' => [null, 5],
        'referral' => [null, 6],
        'season' => [null, 6],
    ];

    /**
     * The introduction already shows these ones.
     */
    const EXPLAINED = ['starmap', 'task', 'mothership'];

    /**
     * Start with the small menu.
     */
    public function start(User $user)
    {
        if (config('game.task.is_tutorial_enabled')) {
            $user->update(['menu_seen' => []]);
        }
    }

    /**
     * Does the player still have the small menu?
     *
     * @return bool
     */
    public function isNewcomer(User $user)
    {
        return $user->menu_seen !== null && ! $user->is_tutorial_hidden && config('game.task.is_tutorial_enabled');
    }

    /**
     * Is there so much to learn that the screen has to be calm?
     *
     * @return bool
     */
    public function isCalm(User $user)
    {
        return $this->isNewcomer($user) && app(TaskManager::class)->isGuided($user);
    }

    /**
     * Get the windows which are not there yet.
     *
     * @return array
     */
    public function locked(User $user)
    {
        if (! $this->isNewcomer($user)) {
            return [];
        }

        return array_keys(array_filter(static::UNLOCKS, fn ($unlock) => $user->level < $unlock[1]
            && ($unlock[0] === null || $user->tutorial_step < $unlock[0])));
    }

    /**
     * Get what the browser needs.
     *
     * @return array
     */
    public function state(User $user)
    {
        $locked = $this->locked($user);

        return [
            'is_calm' => $this->isCalm($user),
            'locked' => $locked,
            'fresh' => $this->isNewcomer($user)
                ? array_values(array_diff(array_keys(static::UNLOCKS), $locked, $user->menu_seen, static::EXPLAINED))
                : [],
        ];
    }

    /**
     * The player has read the explanations.
     */
    public function see(User $user, array $keys)
    {
        if (! $this->isNewcomer($user)) {
            return;
        }

        $fresh = array_diff(array_keys(static::UNLOCKS), $this->locked($user));
        $seen = array_values(array_unique([...$user->menu_seen, ...array_intersect($keys, $fresh)]));
        $isDone = ! array_diff(array_keys(static::UNLOCKS), $seen, static::EXPLAINED);

        $user->update(['menu_seen' => $isDone ? null : $seen]);
    }

    /**
     * Show the whole menu at once.
     */
    public function open(User $user)
    {
        $user->update(['menu_seen' => null]);
    }
}
