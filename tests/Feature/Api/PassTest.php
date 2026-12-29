<?php

namespace Tests\Feature\Api;

use App\Game\PassManager;
use App\Models\DailyTask;
use App\Models\Message;
use App\Models\News;
use App\Models\Pass;
use App\Models\PassScore;
use App\Models\Skin;

class PassTest extends FleetTestCase
{
    protected function pass($theme = 'fire')
    {
        return Pass::create([
            'theme' => $theme, 'price' => 30, 'stage_points' => 100, 'starts_at' => now(), 'ended_at' => now()->addDays(40),
        ]);
    }

    protected function points(Pass $pass, $points)
    {
        return PassScore::updateOrCreate(['pass_id' => $pass->id, 'user_id' => $this->player->id], ['points' => $points]);
    }

    public function testPoints()
    {
        $this->by($this->player)->getJson('/api/pass')->assertOk()->assertExactJson(['pass' => null]);
        $this->postJson('/api/pass/claim')->assertNotFound();
        $this->pass();

        $this->postJson('/api/task/login')->assertOk();
        $this->getJson('/api/pass')->assertJsonPath('points', 25)->assertJsonPath('day_points', 25)->assertJsonPath('stage', 0);

        $this->getJson('/api/task');
        DailyTask::query()->update(['count' => 1000000]);

        foreach (DailyTask::pluck('id') as $id) {
            $this->postJson("/api/task/daily/{$id}")->assertOk();
        }

        $this->getJson('/api/task')->assertJsonPath('pass.claimable_count', 0);
        $this->getJson('/api/pass')->assertJsonPath('points', 100)->assertJsonPath('stage', 1);

        // The season brings the same tasks again, but the day is full.
        app(PassManager::class)->score($this->player);
        $this->assertSame(100, PassScore::sole()->points);

        $this->travel(1)->days();
        app(PassManager::class)->score($this->player);
        $this->getJson('/api/pass')->assertJsonPath('points', 125)->assertJsonPath('day_points', 25);
    }

    public function testClaim()
    {
        $this->by($this->player);
        $this->player->update(['solarion' => 35]);
        $pass = $this->pass();
        $this->points($pass, 199);

        $this->postJson('/api/pass/claim')->assertStatus(400);
        $this->points($pass, 450);
        $this->getJson('/api/pass')->assertJsonPath('claimable_count', 2)->assertJsonPath('stages.0.premium.is_locked', true);
        $this->postJson('/api/pass/claim')->assertOk()->assertJsonPath('claimable_count', 0)->assertJsonPath('stages.3.free.is_claimed', true);
        $this->postJson('/api/pass/claim')->assertStatus(400);
        $this->assertSame(['frame-copper', 'title-spark'], Skin::get()->map(fn ($skin) => "{$skin->slot}-{$skin->type}")->sort()->values()->all());

        // The golden row also opens the old stages.
        $this->postJson('/api/pass', ['price' => 1])->assertStatus(409);
        $this->postJson('/api/pass', ['price' => 30])->assertOk()->assertJsonPath('solarion', 5)->assertJsonPath('claimable_count', 4);
        $this->postJson('/api/pass', ['price' => 30])->assertOk()->assertJsonPath('solarion', 5);
        $this->postJson('/api/pass/claim')->assertOk();
        $this->assertSame(6, Skin::count());

        // The looks can be worn.
        $this->putJson('/api/skin/frame/copper')->assertOk();
        $this->putJson('/api/skin/title/firebird')->assertOk()->assertJsonPath('slots.title.1.is_active', true);
        $this->putJson('/api/skin/title/sunlord')->assertForbidden();
        $this->postJson('/api/skin/title/sunlord', ['price' => 0])->assertNotFound();
        $this->getJson("/api/user/{$this->player->username}")->assertJsonPath('frame', 'copper')->assertJsonPath('title', 'Firebird');
        $this->putJson('/api/skin/title')->assertOk();
        $this->assertNull($this->player->fresh()->title);
    }

    public function testPoor()
    {
        $this->pass();
        $this->player->update(['solarion' => 29]);
        $this->by($this->player)->postJson('/api/pass', ['price' => 30])->assertStatus(402);
        $this->assertFalse(PassScore::where('is_premium', true)->exists());
    }

    public function testRun()
    {
        $this->artisan('pass:run');
        $this->artisan('pass:run');
        $first = Pass::sole();
        $this->assertSame(['fire', 30, 350], [$first->theme, $first->price, $first->stage_points]);
        $this->assertTrue($first->ended_at->copy()->setTimezone(config('game.admin_timezone'))->isMonday());
        $this->assertSame(1, News::where('type', 'pass')->count());

        // Nothing is lost, and what the player already has becomes Solarion.
        $this->points($first, 1400);
        Skin::create(['user_id' => $this->player->id, 'slot' => 'title', 'type' => 'spark', 'solarion' => 0]);
        $solarion = $this->player->fresh()->solarion;
        $this->travelTo($first->ended_at);
        $this->artisan('pass:run');

        $this->assertSame($solarion + 1, $this->player->fresh()->solarion);
        $this->assertTrue(Skin::where('type', 'copper')->exists());
        $this->assertStringContainsString('Copper', Message::where('recipient_id', $this->player->id)->latest('id')->first()->message);
        $this->assertSame('deep', Pass::orderByDesc('id')->value('theme'));

        config(['game.pass.is_enabled' => false]);
        $this->by($this->player)->getJson('/api/task')->assertJsonPath('pass', null);
    }

    public function testLooks()
    {
        foreach (PassManager::THEMES as $theme) {
            foreach ($theme as $row) {
                foreach ($row as [$slot, $type]) {
                    $this->assertSame('pass', \App\Game\SkinManager::SKINS[$slot][$type] ?? null, "{$slot} {$type}");
                }
            }
        }
    }
}
