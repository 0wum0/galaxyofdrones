<?php

namespace App\Http\Controllers\Api;

use App\Game\EnemyManager;
use App\Game\InvasionManager;
use App\Game\TitanManager;
use App\Http\Controllers\Controller;
use App\Models\Alliance;
use App\Models\Enemy;
use Illuminate\Http\Request;

class EnemyController extends Controller
{
    public function __construct(protected EnemyManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the enemies of the player.
     */
    public function index()
    {
        $user = auth()->user()->fresh();
        $alliance = $user->alliance;
        $enemies = $this->manager->findByUser($user);
        $transform = fn (Enemy $enemy) => $this->manager->transform($enemy, $user);
        $boss = $enemies->first(fn (Enemy $enemy) => $enemy->isBoss());

        return [
            'is_pirate_enabled' => (bool) config('game.enemy.is_pirate_enabled'),
            'is_boss_enabled' => (bool) config('game.enemy.is_boss_enabled'),
            'pirates' => $enemies->reject(fn (Enemy $enemy) => $enemy->isBoss() || $enemy->isSwarm() || $enemy->isCampaign() || $enemy->isTitan())->map($transform)->values(),
            'boss' => $boss ? $transform($boss) : null,
            'invasion' => app(InvasionManager::class)->state($user),
            'titan' => app(TitanManager::class)->state($user),
            'alliance' => $alliance ? [
                'can_summon' => $user->alliance_role >= Alliance::ROLE_OFFICER,
                'defeated_level' => $alliance->boss_level,
                'ready_at' => $this->manager->bossReadyAt($alliance)?->isFuture()
                    ? $this->manager->bossReadyAt($alliance)->toDateTimeString()
                    : null,
                'levels' => collect(range(1, $this->manager->bossLevel($alliance)))->map(fn ($level) => [
                    'level' => $level,
                    'name' => Enemy::nameOf(Enemy::TYPE_BOSS, $level),
                    'health' => (int) round($this->manager->bossStrength($level) * config('game.enemy.strength_factor')),
                ]),
            ] : null,
        ];
    }

    /**
     * Call the boss.
     */
    public function summon(Request $request)
    {
        $user = auth()->user();

        abort_unless($user->alliance_id && $user->alliance_role >= Alliance::ROLE_OFFICER, 403);

        $data = $request->validate(['level' => 'required|integer|between:1,'.EnemyManager::MAX_BOSS_LEVEL]);

        $this->manager->summonBoss($user, (int) $data['level']);
    }
}
