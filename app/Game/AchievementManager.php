<?php

namespace App\Game;

use App\Models\BattleLog;
use App\Models\Grid;
use App\Models\Population;
use App\Models\Referral;
use App\Models\SeasonResult;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\UserActivity;
use App\Support\Universe;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The achievements. Every tier has a reward and a title.
 */
class AchievementManager
{
    /**
     * The achievements with the icon and the targets of the tiers.
     */
    const ACHIEVEMENTS = [
        'level' => ['fa-star', [5, 15, 30]],
        'planet' => ['fa-globe-americas', [3, 10, 25]],
        'build' => ['fa-hammer', [25, 150, 500]],
        'train' => ['fa-industry', [100, 2500, 25000]],
        'transmute' => ['fa-bolt', [10000, 250000, 5000000]],
        'trade' => ['fa-dolly', [5000, 100000, 2000000]],
        'scout' => ['fa-binoculars', [10, 75, 300]],
        'battle' => ['fa-crosshairs', [5, 50, 250]],
        'mission' => ['fa-clipboard-check', [5, 50, 250]],
        'expedition' => ['fa-compass', [3, 25, 100]],
        'pirate' => ['fa-skull-crossbones', [5, 50, 250]],
        'boss' => ['fa-dragon', [1, 10, 40]],
        'campaign' => ['fa-book-open', [1, 3, 5]],
        'market' => ['fa-store', [5, 50, 250]],
        'login' => ['fa-calendar-check', [7, 30, 100]],
        'season' => ['fa-hourglass-half', [1, 5, 15]],
        'artifact' => ['fa-gem', [1, 3, 5]],
        'friend' => ['fa-user-plus', [1, 5, 15]],
    ];

    /**
     * The energy, experience and solarion of the tiers.
     */
    const REWARDS = [
        [1000, 200, 0],
        [5000, 1000, 1],
        [25000, 5000, 3],
    ];

    public function __construct(protected TaskManager $taskManager)
    {
    }

    /**
     * Get the text of a title, for example of "planet-2".
     *
     * @return string|null
     */
    public static function title($title)
    {
        [$type, $tier] = explode('-', (string) $title) + [1 => 0];

        // The titles of the galaxy pass.
        if ($type === 'pass') {
            return isset(SkinManager::SKINS[SkinManager::TITLE][$tier]) ? trans("messages.skin.names.title.{$tier}") : null;
        }

        return isset(static::ACHIEVEMENTS[$type][1][(int) $tier - 1])
            ? trans("messages.achievement.types.{$type}.titles.{$tier}")
            : null;
    }

    /**
     * Get all titles.
     *
     * @return array
     */
    public static function titles()
    {
        $titles = [];

        foreach (static::ACHIEVEMENTS as $type => [, $targets]) {
            foreach (array_keys($targets) as $i) {
                $title = $type.'-'.($i + 1);
                $titles[$title] = static::title($title);
            }
        }

        return $titles;
    }

    /**
     * Get the achievements of the player.
     *
     * @return array
     */
    public function state(User $user)
    {
        if (! config('game.task.is_achievement_enabled')) {
            return [];
        }

        $counts = $this->counts($user);
        $tiers = UserAchievement::where('user_id', $user->id)->pluck('tier', 'type');
        $items = [];

        foreach (static::ACHIEVEMENTS as $type => [$icon, $targets]) {
            $tier = (int) $tiers->get($type, 0);
            $isDone = $tier >= count($targets);
            $target = $targets[min($tier, count($targets) - 1)];
            $titles = [];

            for ($i = 1; $i <= $tier; ++$i) {
                $titles[] = ['key' => "{$type}-{$i}", 'name' => static::title("{$type}-{$i}")];
            }

            $items[] = [
                'type' => $type,
                'icon' => $icon,
                'image' => NewsManager::image("achievement-{$type}"),
                'name' => trans("messages.achievement.types.{$type}.name"),
                'tier' => $tier,
                'tier_count' => count($targets),
                'count' => $isDone ? $target : min($counts[$type], $target),
                'target' => $target,
                'titles' => $titles,
                'next_title' => $isDone ? null : static::title($type.'-'.($tier + 1)),
                'is_done' => $isDone,
                'is_claimable' => ! $isDone && $counts[$type] >= $target,
                'reward' => $isDone ? null : $this->taskManager->reward(...static::REWARDS[$tier]),
            ];
        }

        return $items;
    }

    /**
     * Claim the reward of the next tier.
     */
    public function claim(User $user, $type)
    {
        $this->taskManager->claim($user, 'is_achievement_enabled', function (User $user) use ($type) {
            $item = collect($this->state($user))->firstWhere('type', $type);

            if (! $item || ! $item['is_claimable']) {
                throw new BadRequestHttpException();
            }

            $tier = $item['tier'] + 1;
            $isFirst = ! UserAchievement::where('user_id', $user->id)->exists();

            UserAchievement::updateOrCreate(['user_id' => $user->id, 'type' => $type], ['tier' => $tier]);

            if ($tier === count(static::REWARDS)) {
                app(NewsManager::class)->title($user, $type, $tier);
            }

            // The first title is shown at once, then the player can choose.
            return ['reward' => $item['reward']] + ($isFirst && ! $user->title ? ['title' => "{$type}-{$tier}"] : []);
        });
    }

    /**
     * Choose the title which is shown to the other players.
     */
    public function choose(User $user, $title)
    {
        if ($title !== null) {
            [$type, $tier] = explode('-', $title) + [1 => 0];

            $isOwned = static::title($title) !== null
                && UserAchievement::where('user_id', $user->id)->where('type', $type)->where('tier', '>=', (int) $tier)->exists();

            if (! $isOwned) {
                throw new BadRequestHttpException();
            }
        }

        $user->update(['title' => $title]);
    }

    /**
     * Get the progress. The players who played before the activities were
     * counted also get what can still be seen.
     *
     * @return array
     */
    protected function counts(User $user)
    {
        $activities = UserActivity::where('user_id', $user->id)->pluck('count', 'type');
        $count = fn ($type, $minimum = 0) => (int) max($activities->get($type, 0), $minimum);
        $planets = $user->planets()->select('id');

        return [
            'level' => $user->level,
            'planet' => $user->planets()->count(),
            'build' => $count(TaskManager::BUILD, Grid::whereIn('planet_id', $planets)->sum('level')),
            'train' => $count(TaskManager::TRAIN, Population::whereIn('planet_id', $planets)->sum('quantity')),
            'transmute' => $count(TaskManager::TRANSMUTE),
            'trade' => $count(TaskManager::TRADE),
            'scout' => $count(TaskManager::SCOUT, $user->attackBattleLogs()->where('type', BattleLog::TYPE_SCOUT)->count()),
            'battle' => $user->winningBattleLogCount(),
            'mission' => $user->missionLogs()->count(),
            'expedition' => $user->expeditionLogs()->count(),
            'pirate' => $count(TaskManager::PIRATE),
            'boss' => $count(TaskManager::BOSS),
            'campaign' => CampaignManager::finishedChapters($user),
            'market' => $count(TaskManager::MARKET),
            'season' => SeasonResult::where('user_id', $user->id)->count(),
            'artifact' => SeasonResult::where('user_id', $user->id)->where('place', 1)->count(),
            // The invitations belong to the main game.
            'friend' => Universe::isSeason() ? 0 : Referral::where('user_id', $user->id)->where('claimed', '>', 0)->count(),
            'login' => $count(TaskManager::LOGIN, $user->login_streak),
        ];
    }
}
