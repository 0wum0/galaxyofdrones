<?php

namespace App\Game;

use App\Models\BattleLog;
use App\Models\RankDay;
use App\Models\User;
use App\Models\UserAchievement;

/**
 * The charts and the achievements on the card of a player. They only show what
 * the other players could count themselves.
 */
class ProfileManager
{
    const DAYS = 14;

    const HISTORY_DAYS = 30;

    public function __construct(protected RankManager $rankManager, protected StatisticManager $statisticManager)
    {
    }

    /**
     * @return array
     */
    public function state(User $user, User $viewer)
    {
        $achievements = $this->achievements($user);

        return [
            'places' => ['pve' => $this->rankManager->place('pve', $user), 'pvp' => $this->rankManager->place('pvp', $user)],
            'achievements' => $achievements,
            'tier_count' => array_sum(array_column($achievements, 'tier')),
            'tier_total' => array_sum(array_column($achievements, 'tier_count')),
            'friend' => app(FriendManager::class)->status($viewer, $user),
            'cups' => app(TournamentManager::class)->cups($user->id),
            'history' => $this->history($user),
            'battles' => $this->battles($user),
            'strengths' => $this->strengths($user),
            'own_strengths' => $viewer->is($user) ? null : $this->strengths($viewer),
        ];
    }

    /**
     * Get all achievements, the reached ones are first.
     *
     * @return array
     */
    public function achievements(User $user)
    {
        if (! config('game.task.is_achievement_enabled')) {
            return [];
        }

        $tiers = $this->tiers($user);

        return collect(AchievementManager::ACHIEVEMENTS)->map(fn ($item, $type) => [
            'type' => $type,
            'image' => NewsManager::image("achievement-{$type}"),
            'name' => trans("messages.achievement.types.{$type}.name"),
            'tier' => min((int) $tiers->get($type, 0), count($item[1])),
            'tier_count' => count($item[1]),
            'title' => $tiers->get($type) ? AchievementManager::title("{$type}-{$tiers->get($type)}") : null,
        ])->sortByDesc('tier')->values()->all();
    }

    protected function tiers(User $user)
    {
        return UserAchievement::where('user_id', $user->id)->pluck('tier', 'type');
    }

    /**
     * Get the experience and the place of the last days.
     *
     * @return array
     */
    protected function history(User $user)
    {
        return RankDay::where('user_id', $user->id)
            ->where('day', '>', $this->statisticManager->today()->subDays(static::HISTORY_DAYS)->toDateString())
            ->orderBy('day')
            ->get()
            ->map(fn (RankDay $day) => [
                'day' => substr($day->day, 8, 2).'.'.substr($day->day, 5, 2).'.',
                'experience' => $day->experience,
                'place' => $day->pve,
            ])->all();
    }

    /**
     * Get the won and lost battles of the last days.
     *
     * @return array
     */
    protected function battles(User $user)
    {
        $query = fn ($attacker, $defender) => BattleLog::where(fn ($query) => $query
            ->where(fn ($query) => $query->where('attacker_id', $user->id)->whereNull('enemy_type')->where('winner', $attacker))
            ->orWhere(fn ($query) => $query->where('defender_id', $user->id)->where('winner', $defender)));

        $won = $this->statisticManager->perDay($query(BattleLog::WINNER_ATTACKER, BattleLog::WINNER_DEFENDER), static::DAYS);
        $lost = $this->statisticManager->perDay($query(BattleLog::WINNER_DEFENDER, BattleLog::WINNER_ATTACKER), static::DAYS);

        return collect($won)->map(fn ($count, $day) => ['day' => $day, 'won' => $count, 'lost' => $lost[$day]])->values()->all();
    }

    /**
     * Compare the player with the highest targets of the achievements. The
     * steps get bigger, so that new players are seen too.
     *
     * @return array
     */
    protected function strengths(User $user)
    {
        $targets = array_map(fn ($item) => max($item[1]), AchievementManager::ACHIEVEMENTS);

        $values = [
            'level' => [$user->level, $targets['level']],
            'battle' => [$user->winningBattleLogCount(), $targets['battle']],
            'planet' => [$user->planets()->count(), $targets['planet']],
            'mission' => [$user->missionLogs()->count(), $targets['mission']],
            'expedition' => [$user->expeditionLogs()->count(), $targets['expedition']],
            'achievement' => [(int) $this->tiers($user)->sum(), count($targets) * count(AchievementManager::REWARDS)],
        ];

        return array_map(fn ($value) => (int) round(min(1, log(1 + $value[0]) / log(1 + $value[1])) * 100), $values);
    }
}
