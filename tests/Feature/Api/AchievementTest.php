<?php

namespace Tests\Feature\Api;

use App\Game\AchievementManager;
use App\Game\TaskManager;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\UserActivity;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class AchievementTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        User::whereKey($this->player->id)->toBase()->update(['energy' => 100, 'production_rate' => 0, 'solarion' => 0]);

        Passport::actingAs($this->player->fresh());
    }

    protected function item($type)
    {
        return collect($this->getJson('/api/task')->assertOk()->json('achievements'))->firstWhere('type', $type);
    }

    public function testClaimAndTitle()
    {
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            $this->assertCount(48, array_unique(AchievementManager::titles()));
            $this->assertStringNotContainsString('messages.', implode(AchievementManager::titles()).json_encode($this->getJson('/api/task')->json('achievements')));
        }

        $this->assertSame(0, $this->getJson('/api/task')->json('achievements.10.count'));
        $this->postJson('/api/task/achievement/pirate')->assertStatus(400);
        $this->postJson('/api/task/achievement/unknown')->assertStatus(400);
        $this->putJson('/api/task/title', ['title' => 'pirate-1'])->assertStatus(400);

        UserActivity::create(['user_id' => $this->player->id, 'type' => TaskManager::PIRATE, 'count' => 60]);

        $this->assertTrue($this->item('pirate')['is_claimable']);
        $this->postJson('/api/task/achievement/pirate')->assertOk()->assertJsonPath('title', 'pirate-1');
        $this->assertSame([1100, 200, 0], $this->balance());

        $this->postJson('/api/task/achievement/pirate')->assertOk()->assertJsonPath('title', 'pirate-1');
        $this->assertSame([6100, 1200, 1], $this->balance());

        // The third tier is not reached yet.
        $this->postJson('/api/task/achievement/pirate')->assertStatus(400);
        $this->assertSame([2, 60, 250, false], [($item = $this->item('pirate'))['tier'], $item['count'], $item['target'], $item['is_claimable']]);

        $this->putJson('/api/task/title', ['title' => 'pirate-3'])->assertStatus(400);
        $this->putJson('/api/task/title', ['title' => 'pirate'])->assertStatus(400);
        $this->putJson('/api/task/title', ['title' => 'pirate-2'])->assertOk()->assertJsonPath('title', 'pirate-2');

        $this->getJson("/api/user/{$this->player->username}")->assertOk()->assertJsonPath('title', 'Pirate Hunter');
        $this->artisan('rank:update');
        $this->assertContains('Pirate Hunter', array_column($this->getJson('/api/rank/pve')->json('data'), 'title'));
        $this->assertContains('Pirate Hunter', array_column($this->getJson('/api/rank/pvp')->json('data'), 'title'));

        $this->putJson('/api/task/title', ['title' => null])->assertOk()->assertJsonPath('title', null);

        config(['game.task.is_achievement_enabled' => false]);
        $this->getJson('/api/task')->assertJsonPath('achievements', []);
        $this->postJson('/api/task/achievement/pirate')->assertStatus(400);
    }

    public function testLoginBonusIsCounted()
    {
        $this->postJson('/api/task/login')->assertOk();
        $this->assertSame(1, $this->item('login')['count']);

        UserAchievement::create(['user_id' => $this->player->id, 'type' => 'login', 'tier' => 3]);
        $this->assertTrue($this->item('login')['is_done']);
        $this->postJson('/api/task/achievement/login')->assertStatus(400);
    }

    protected function balance()
    {
        $user = $this->player->fresh();

        return [(int) $user->energy, (int) $user->experience, (int) $user->solarion];
    }
}
