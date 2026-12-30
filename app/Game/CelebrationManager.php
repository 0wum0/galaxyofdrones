<?php

namespace App\Game;

use App\Models\Unit;
use App\Models\User;
use App\Support\Language;
use App\Support\Universe;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The big moments which are celebrated with a scene over the whole screen.
 */
class CelebrationManager
{
    const LEVEL = 'level';
    const DRONE = 'drone';
    const BOSS = 'boss';
    const CHAPTER = 'chapter';
    const WAR = 'war';
    const CUP = 'cup';
    const BEAUTY = 'beauty';
    const COMMANDER_LEVEL = 'commander_level';

    /**
     * Who was away sees it on the next visit.
     */
    const LIFETIME = 43200;

    const MAX_COUNT = 5;

    /**
     * The player has a new level.
     */
    public function level(User $user)
    {
        $this->celebrate($user, static::LEVEL, ['level' => $user->level]);
    }

    /**
     * The player can build a new drone.
     */
    public function drone(User $user, Unit $unit)
    {
        $this->celebrate($user, static::DRONE, ['name' => $unit->translation('name')], [
            'unit_id' => $unit->id,
        ]);
    }

    /**
     * The alliance has defeated a boss.
     */
    public function boss(User $user, $name)
    {
        $this->celebrate($user, static::BOSS, ['name' => $name]);
    }

    /**
     * The alliance has won a war.
     */
    public function war(User $user, $name)
    {
        $this->celebrate($user, static::WAR, ['name' => $name], ['image' => NewsManager::image('news-war-won')]);
    }

    /**
     * The player has finished a chapter of the story.
     */
    public function chapter(User $user, $number)
    {
        $this->celebrate($user, static::CHAPTER, [
            'number' => $number,
            'name' => trans("messages.campaign.chapters.{$number}.title"),
            'text' => trans("messages.campaign.chapters.{$number}.end"),
        ], ['image' => NewsManager::image("campaign-{$number}")]);
    }

    /**
     * The player has won a cup in the tournament of the week.
     */
    public function cup(User $user, $place, $name)
    {
        $this->celebrate($user, static::CUP, [
            'cup' => trans("messages.tournament.cups.{$place}"),
            'place' => $place,
            'name' => $name,
        ], ['image' => NewsManager::image("cup-{$place}")]);
    }

    /**
     * A planet of the player is one of the most beautiful ones of the week.
     */
    public function beauty(User $user, $place, $planet)
    {
        $this->celebrate($user, static::BEAUTY, ['place' => $place, 'planet' => $planet], ['image' => NewsManager::image('beauty')]);
    }

    /**
     * A commander has a new level.
     */
    public function commander(User $user, $type, $level)
    {
        $figure = trans("messages.commander.figures.{$type}");

        $this->celebrate($user, static::COMMANDER_LEVEL, ['name' => $figure['name'], 'number' => $level], [
            'image' => NewsManager::image("commander-{$type}"),
            'voice' => $figure['up'],
        ]);
    }

    /**
     * Get the current moments, the oldest first.
     *
     * @return array
     */
    public function get(User $user)
    {
        $oldest = (microtime(true) - static::LIFETIME) * 1000;

        return array_values(array_filter(
            Cache::get($this->key($user), []), fn ($item) => $item['id'] >= $oldest
        ));
    }

    protected function celebrate(User $user, $type, array $replace, array $values = [])
    {
        if ($user->is_bot) {
            return;
        }

        $item = $values + [
            'type' => $type,
            'level' => $replace['level'] ?? null,
            'title' => trans("messages.celebration.{$type}.title", $replace),
            'text' => trans("messages.celebration.{$type}.text", $replace),
            'voice' => trans("messages.celebration.{$type}.voice", $replace),
            'clips' => app(VoiceManager::class)->clips($type),
        ];

        foreach (['title', 'text', 'voice'] as $part) {
            $item[$part] = Language::for($user, $item[$part]);
        }

        $item['clips'] = array_map(fn ($text) => Language::for($user, $text), $item['clips']);

        // A cancelled transaction has nothing to celebrate.
        DB::afterCommit(fn () => Cache::lock("{$this->key($user)}-lock", 5)->get(function () use ($user, $type, $item) {
            // Only the highest of several new levels is interesting.
            $items = array_values(array_filter(
                $this->get($user), fn ($other) => $type !== static::LEVEL || $other['type'] !== $type
            ));

            $item['id'] = max((int) (microtime(true) * 1000), (end($items)['id'] ?? 0) + 1);
            $items[] = $item;

            Cache::put($this->key($user), array_slice($items, -static::MAX_COUNT), static::LIFETIME);
        }));
    }

    protected function key(User $user)
    {
        return 'celebration-'.(Universe::isSeason() ? Universe::SEASON : Universe::MAIN)."-{$user->id}";
    }
}
