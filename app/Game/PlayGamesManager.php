<?php

namespace App\Game;

use App\Models\Rank;
use App\Models\User;
use App\Models\UserAchievement;
use App\Support\AppleApp;
use App\Support\Universe;

/**
 * Tells the app what the player has reached, so it can be shown in Google Play
 * Games. Google has its own number for every achievement and leaderboard. In
 * Game Center of Apple we choose the names ourselves.
 */
class PlayGamesManager
{
    /**
     * The leaderboards with their name in the Play Console.
     */
    const BOARDS = ['experience', 'won_battles', 'planets'];

    /**
     * @return bool
     */
    public static function isEnabled()
    {
        return ! Universe::isSeason() && (AppleApp::isRequest() || static::ids());
    }

    /**
     * Read the resources of the Play Console. The names come from the English
     * titles, but Google changes some characters.
     *
     * @return array the number of Google for every name
     */
    public static function ids()
    {
        preg_match_all('/name="((?:achievement|leaderboard)_[^"]+)"[^>]*>\s*([\w-]{10,50})\s*</', (string) config('game.play.games_ids'), $matches, PREG_SET_ORDER);

        $ids = [];

        foreach ($matches as [, $name, $id]) {
            $ids[static::normalize($name)] = $id;
        }

        return $ids;
    }

    /**
     * Get the names of all tiers, for example "Governor" for "planet-2".
     *
     * @return array
     */
    public static function titles()
    {
        $titles = [];

        foreach (AchievementManager::ACHIEVEMENTS as $type => [, $targets]) {
            foreach (array_keys($targets) as $i) {
                $titles[$type.'-'.($i + 1)] = trans("messages.achievement.types.{$type}.titles.".($i + 1), [], 'en');
            }
        }

        return $titles;
    }

    /**
     * What is still missing in the Play Console?
     *
     * @return array
     */
    public static function missing()
    {
        $ids = static::ids();

        return [
            ...array_values(array_filter(static::titles(), fn ($title) => ! isset($ids[static::normalize("achievement_{$title}")]))),
            ...array_values(array_filter(static::BOARDS, fn ($board) => ! isset($ids[static::normalize("leaderboard_{$board}")]))),
        ];
    }

    /**
     * @return array
     */
    public function state(User $user)
    {
        abort_unless(static::isEnabled(), 404);

        $isApple = AppleApp::isRequest();
        $ids = static::ids();
        $titles = static::titles();
        $achievements = [];

        foreach (UserAchievement::where('user_id', $user->id)->pluck('tier', 'type') as $type => $tier) {
            for ($i = 1; $i <= $tier; ++$i) {
                $achievements[] = $isApple ? static::appleName($type, $i) : $ids[static::normalize('achievement_'.($titles["{$type}-{$i}"] ?? ''))] ?? null;
            }
        }

        $rank = Rank::where('user_id', $user->id)->first();
        $scores = [];

        foreach ([
            'experience' => $user->experience,
            'won_battles' => $rank?->winning_battle_count,
            'planets' => $rank?->planet_count,
        ] as $board => $score) {
            $id = $isApple ? static::appleName('board', $board) : $ids[static::normalize("leaderboard_{$board}")] ?? null;

            if ($id && $score) {
                $scores[$id] = (int) $score;
            }
        }

        return ['achievements' => array_values(array_filter($achievements)), 'scores' => (object) $scores];
    }

    /**
     * The name in Game Center, ios/Tools/store.py creates the same.
     *
     * @return string
     */
    public static function appleName($type, $name)
    {
        return "galaxy.{$type}.{$name}";
    }

    protected static function normalize($name)
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($name));
    }
}
