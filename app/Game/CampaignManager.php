<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\Enemy;
use App\Models\User;
use App\Models\UserActivity;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The story for a single player. Every chapter has some tasks and a boss at
 * the end, and the figures tell what happens.
 */
class CampaignManager
{
    /**
     * The steps of the chapters: the activity and how often it has to be done.
     * The last step is always the boss.
     */
    const CHAPTERS = [
        1 => [[TaskManager::BUILD, 3], [TaskManager::SCOUT, 1], [TaskManager::TRAIN, 10], [TaskManager::CAMPAIGN, 1]],
        2 => [[TaskManager::PIRATE, 1], [TaskManager::MISSION, 2], [TaskManager::TRAIN, 20], [TaskManager::CAMPAIGN, 1]],
        3 => [[TaskManager::EXPEDITION, 1], [TaskManager::SCOUT, 3], [TaskManager::BUILD, 6], [TaskManager::CAMPAIGN, 1]],
        4 => [[TaskManager::PIRATE, 3], [TaskManager::MISSION, 4], [TaskManager::TRAIN, 40], [TaskManager::CAMPAIGN, 1]],
        5 => [[TaskManager::EXPEDITION, 2], [TaskManager::ATTACK, 4], [TaskManager::TRAIN, 60], [TaskManager::CAMPAIGN, 1]],
    ];

    /**
     * The number of the steps of each chapter.
     */
    const STEP_COUNT = 4;

    /**
     * Where the player can do the tasks.
     */
    const PLACES = [
        TaskManager::BUILD => 'home',
        TaskManager::TRAIN => 'home',
        TaskManager::SCOUT => 'starmap',
        TaskManager::ATTACK => 'starmap',
        TaskManager::MISSION => 'mothership',
        TaskManager::EXPEDITION => 'mothership',
        TaskManager::PIRATE => 'enemy',
        TaskManager::CAMPAIGN => 'boss',
    ];

    public function __construct(protected EnemyManager $enemyManager, protected TaskManager $taskManager)
    {
    }

    /**
     * The story is only told in the main game.
     *
     * @return bool
     */
    public static function isEnabled()
    {
        return config('game.campaign.is_enabled') && ! Universe::isSeason();
    }

    /**
     * How many chapters are finished?
     *
     * @return int
     */
    public static function finishedChapters(User $user)
    {
        return intdiv((int) $user->campaign_step, static::STEP_COUNT);
    }

    /**
     * Begin the story.
     */
    public function begin(User $user)
    {
        DB::transaction(function () use ($user) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();

            if ($user->campaign_step === null) {
                $this->enter($user, 0);
            }
        });
    }

    /**
     * Claim the reward of the current step and go to the next one.
     */
    public function claim(User $user)
    {
        DB::transaction(function () use ($user) {
            // The lock prevents that a reward is claimed twice.
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            $step = $this->current($user);

            if (! $step || $step['count'] < $step['target']) {
                throw new BadRequestHttpException();
            }

            $reward = $this->reward($user, $step['chapter'], $step['number']);

            $user->update([
                'energy' => $user->energy + $reward['energy'],
                'last_energy_changed' => Carbon::now(),
                'experience' => $user->experience + $reward['experience'],
                'solarion' => $user->solarion + $reward['solarion'],
            ]);

            $this->enter($user, $user->campaign_step + 1);

            if ($step['number'] === static::STEP_COUNT) {
                app(CelebrationManager::class)->chapter($user, $step['chapter']);
            }
        });

        event(new UserUpdated($user->id));
    }

    /**
     * Call the boss of the current chapter.
     *
     * @return Enemy
     */
    public function summon(User $user)
    {
        return DB::transaction(function () use ($user) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            $step = $this->current($user);

            if (! $step || $step['type'] !== TaskManager::CAMPAIGN || $step['count'] >= $step['target'] || $this->boss($user)) {
                throw new BadRequestHttpException();
            }

            return $this->enemyManager->spawnCampaignBoss($user, $step['chapter']);
        });
    }

    /**
     * Get the current step without the texts, for the note beside the game.
     *
     * @return array|null
     */
    public function summary(User $user)
    {
        if (! static::isEnabled()) {
            return null;
        }

        $step = $this->current($user);
        $chapter = $step['chapter'] ?? 1;

        return [
            'is_started' => $user->campaign_step !== null,
            'is_finished' => $user->campaign_step !== null && ! $step,
            'chapter' => $chapter,
            'chapter_title' => trans("messages.campaign.chapters.{$chapter}.title"),
            'title' => $step ? $this->title($step) : null,
            'count' => $step['count'] ?? 0,
            'target' => $step['target'] ?? 1,
            'is_claimable' => $step && $step['count'] >= $step['target'],
        ];
    }

    /**
     * Get everything the player sees.
     *
     * @return array
     */
    public function state(User $user)
    {
        $current = $this->current($user);
        $boss = $this->boss($user);
        $chapters = [];

        foreach (static::CHAPTERS as $number => $steps) {
            $first = ($number - 1) * static::STEP_COUNT;
            $isOpen = $user->campaign_step === null ? $number === 1 : $user->campaign_step >= $first;

            $chapters[] = [
                'number' => $number,
                'title' => trans("messages.campaign.chapters.{$number}.title"),
                'text' => $isOpen ? trans("messages.campaign.chapters.{$number}.text") : null,
                'image' => NewsManager::image("campaign-{$number}"),
                'boss' => $isOpen ? [
                    'name' => Enemy::nameOf(Enemy::TYPE_CAMPAIGN, $number),
                    'image' => NewsManager::image("campaign-boss-{$number}"),
                ] : null,
                'is_open' => $isOpen,
                'is_done' => $user->campaign_step >= $first + static::STEP_COUNT,
                'steps' => $isOpen && $user->campaign_step !== null
                    ? $this->steps($user, $number, $current)
                    : [],
            ];
        }

        return [
            'is_started' => $user->campaign_step !== null,
            'is_finished' => $user->campaign_step !== null && ! $current,
            'chapter' => $current['chapter'] ?? ($user->campaign_step === null ? 1 : count(static::CHAPTERS)),
            'chapters' => $chapters,
            'boss' => $boss ? $this->enemyManager->transform($boss, $user) : null,
        ];
    }

    /**
     * Get the steps of a chapter. What comes later stays a secret.
     *
     * @return array
     */
    protected function steps(User $user, $chapter, $current)
    {
        $steps = [];

        foreach (static::CHAPTERS[$chapter] as $i => [$type, $target]) {
            $number = $i + 1;
            $index = ($chapter - 1) * static::STEP_COUNT + $i;

            if ($index > $user->campaign_step) {
                break;
            }

            $isCurrent = $current && $index === $user->campaign_step;
            $count = $isCurrent ? min($current['count'], $target) : $target;

            $steps[] = [
                'number' => $number,
                'title' => $this->title(['type' => $type, 'target' => $target, 'chapter' => $chapter]),
                'lines' => array_map(function ($line) {
                    [$figure, $text] = explode(': ', $line, 2);

                    return [
                        'figure' => $figure,
                        'name' => trans("messages.campaign.figures.{$figure}"),
                        'image' => NewsManager::image("campaign-{$figure}"),
                        'text' => $text,
                    ];
                }, trans("messages.campaign.chapters.{$chapter}.steps.{$number}")),
                'place' => static::PLACES[$type],
                'count' => $count,
                'target' => $target,
                'is_current' => $isCurrent,
                'is_claimable' => $isCurrent && $count >= $target,
                'reward' => $isCurrent ? $this->reward($user, $chapter, $number) : null,
            ];
        }

        return $steps;
    }

    /**
     * Get the current step.
     *
     * @return array|null
     */
    protected function current(User $user)
    {
        if ($user->campaign_step === null) {
            return null;
        }

        $chapter = intdiv($user->campaign_step, static::STEP_COUNT) + 1;
        $i = $user->campaign_step % static::STEP_COUNT;

        if (! isset(static::CHAPTERS[$chapter])) {
            return null;
        }

        [$type, $target] = static::CHAPTERS[$chapter][$i];

        return [
            'chapter' => $chapter,
            'number' => $i + 1,
            'type' => $type,
            'target' => $target,
            // Only what happens during the step counts.
            'count' => max(0, $this->activity($user, $type) - $user->campaign_base),
        ];
    }

    protected function title(array $step)
    {
        return trans("messages.campaign.tasks.{$step['type']}", [
            'count' => $step['target'],
            'boss' => Enemy::nameOf(Enemy::TYPE_CAMPAIGN, $step['chapter']),
        ]);
    }

    protected function enter(User $user, $step)
    {
        $type = array_merge(...array_values(static::CHAPTERS))[$step][0] ?? null;

        $user->update([
            'campaign_step' => $step,
            'campaign_base' => $type ? $this->activity($user, $type) : 0,
        ]);
    }

    protected function activity(User $user, $type)
    {
        return (int) UserActivity::where('user_id', $user->id)->where('type', $type)->value('count');
    }

    /**
     * Get the boss which is waiting for the player.
     *
     * @return Enemy|null
     */
    protected function boss(User $user)
    {
        return Enemy::where('user_id', $user->id)
            ->where('type', Enemy::TYPE_CAMPAIGN)
            ->where('expires_at', '>', Carbon::now())
            ->first();
    }

    /**
     * Get the reward. The boss brings its own, after it the chapter counts.
     *
     * @return array
     */
    protected function reward(User $user, $chapter, $number)
    {
        $factor = config('game.campaign.reward_factor') * (1 + ($chapter - 1) / 2) * ($number === static::STEP_COUNT ? 2 : 1);

        return [
            'energy' => (int) round((400 + 150 * $user->level) * $factor),
            'experience' => (int) round((80 + 30 * $user->level) * $factor),
            'solarion' => $number === static::STEP_COUNT ? $chapter : 0,
        ];
    }
}
