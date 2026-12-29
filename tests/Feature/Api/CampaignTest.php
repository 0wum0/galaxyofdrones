<?php

namespace Tests\Feature\Api;

use App\Game\BattleReporter;
use App\Game\CampaignManager;
use App\Game\EnemyManager;
use App\Game\TaskManager;
use App\Models\Enemy;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class CampaignTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Passport::actingAs($this->player);
        Planet::factory()->create(['user_id' => null, 'x' => 2100, 'y' => 2100, 'size' => 1]);
    }

    protected function track($type, $count = 1)
    {
        app(TaskManager::class)->track($this->player->fresh(), $type, $count);
    }

    protected function defeat(Enemy $enemy, User $user)
    {
        $unit = Unit::where('type', Unit::TYPE_FIGHTER)->orderBy('id')->first();
        $movement = Movement::create([
            'start_id' => $user->capital_id, 'end_id' => $enemy->planet_id, 'user_id' => $user->id,
            'type' => Movement::TYPE_ATTACK, 'ended_at' => now(), 'enemy_id' => $enemy->id,
        ]);
        $movement->units()->attach($unit->id, ['quantity' => 100000]);

        $log = app(EnemyManager::class)->attack($movement->fresh(), $enemy);
        $movement->delete();

        return $log;
    }

    public function testOnlyTheStepCounts()
    {
        $this->track(TaskManager::BUILD, 50);

        $this->getJson('/api/campaign')->assertOk()->assertJson(['is_started' => false, 'chapter' => 1])
            ->assertJsonPath('chapters.0.steps', [])->assertJsonPath('chapters.1.text', null);
        $this->postJson('/api/campaign/claim')->assertStatus(400);

        $this->postJson('/api/campaign')->assertOk()
            ->assertJsonPath('chapters.0.steps.0.count', 0)->assertJsonPath('chapters.0.steps.0.lines.0.figure', 'voss');
        $this->postJson('/api/campaign/claim')->assertStatus(400);
        $this->postJson('/api/campaign/boss')->assertStatus(400);

        $this->track(TaskManager::BUILD, 3);
        $this->getJson('/api/task')->assertOk()->assertJsonPath('campaign.is_claimable', true);

        // A second begin does not reset anything.
        $this->postJson('/api/campaign')->assertJsonPath('chapters.0.steps.0.count', 3);

        $energy = $this->player->fresh()->energy;
        $this->postJson('/api/campaign/claim')->assertOk()->assertJsonCount(2, 'chapters.0.steps');
        $this->assertGreaterThan($energy, $this->player->fresh()->energy);
        $this->postJson('/api/campaign/claim')->assertStatus(400);
    }

    public function testWholeStory()
    {
        $this->postJson('/api/campaign')->assertOk();

        foreach (CampaignManager::CHAPTERS as $chapter => $steps) {
            foreach ($steps as [$type, $target]) {
                if ($type !== TaskManager::CAMPAIGN) {
                    $this->track($type, $target);
                } else {
                    $this->postJson('/api/campaign/boss')->assertOk()->assertJsonPath('boss.level', $chapter);
                    $this->postJson('/api/campaign/boss')->assertStatus(400);
                    $this->postJson('/api/campaign/claim')->assertStatus(400);

                    $boss = Enemy::where('type', Enemy::TYPE_CAMPAIGN)->sole();
                    $this->assertSame(trans("messages.campaign.chapters.{$chapter}.boss"), $boss->name);

                    $log = $this->defeat($boss, $this->player->fresh());
                    $this->assertSame(0, Enemy::where('type', Enemy::TYPE_CAMPAIGN)->count());
                    $this->assertStringContainsString("campaign-boss-{$chapter}", app(BattleReporter::class)->report($log->fresh(), $this->player->fresh(), $log->enemy_type)['image']);
                }

                $this->postJson('/api/campaign/claim')->assertOk();
            }

            $this->assertSame($chapter, CampaignManager::finishedChapters($this->player->fresh()));
        }

        $this->getJson('/api/campaign')->assertOk()->assertJson(['is_finished' => true, 'chapter' => 5]);
        $this->getJson('/api/task')->assertJsonPath('campaign.is_finished', true);
        $this->postJson('/api/campaign/claim')->assertStatus(400);
        $this->postJson('/api/campaign/boss')->assertStatus(400);

        $celebrations = collect($this->getJson('/api/sync')->assertOk()->json('celebrations'));
        $this->assertCount(1, $celebrations->where('type', 'chapter')->filter(fn ($item) => str_contains($item['title'], '5')));
    }

    public function testBossBelongsToThePlayer()
    {
        $this->postJson('/api/campaign');
        $this->player->fresh()->update(['campaign_step' => 3, 'campaign_base' => 0]);
        $this->postJson('/api/campaign/boss')->assertOk();

        $boss = Enemy::where('type', Enemy::TYPE_CAMPAIGN)->sole();
        $other = $this->start(User::factory()->create(), 900);

        $this->assertTrue($boss->isAttackableBy($this->player));
        $this->assertFalse($boss->isAttackableBy($other));

        // It is not one of the pirates.
        $this->getJson('/api/enemy')->assertOk()->assertJsonCount(0, 'pirates');
        $this->getJson("/api/planet/{$boss->planet_id}")->assertOk()->assertJsonPath('enemy.is_campaign', true);

        // If it is gone the player can find it again.
        $boss->update(['expires_at' => now()->subSecond()]);
        app(EnemyManager::class)->run();
        $this->getJson('/api/campaign')->assertJsonPath('boss', null);
        $this->postJson('/api/campaign/boss')->assertOk()->assertJsonPath('boss.level', 1);
    }

    public function testDisabled()
    {
        config(['game.campaign.is_enabled' => false]);

        $this->getJson('/api/campaign')->assertNotFound();
        $this->postJson('/api/campaign')->assertNotFound();
        $this->getJson('/api/task')->assertOk()->assertJsonPath('campaign', null);
    }
}
