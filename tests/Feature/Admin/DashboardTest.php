<?php

namespace Tests\Feature\Admin;

use App\Game\InsightManager;
use App\Models\CheatCase;
use App\Models\CheatSignal;
use App\Models\PlayerDay;
use App\Models\User;
use Carbon\Carbon;
use Laravel\Passport\Passport;

class DashboardTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2030-06-10 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function testInsights()
    {
        $today = Carbon::today()->toDateString();
        PlayerDay::create(['user_id' => $this->player->id, 'day' => $today])->forceFill(['seconds' => 5400])->save();
        PlayerDay::create(['user_id' => $this->admin->id, 'day' => $today])->forceFill(['seconds' => 1800])->save();
        $this->player->forceFill(['play_seconds' => 90000])->save();
        $this->admin->forceFill(['play_seconds' => 3600])->save();
        User::factory()->create(['username' => 'roboter'])->forceFill(['is_bot' => true, 'play_seconds' => 999999])->save();

        $insights = app(InsightManager::class);
        $this->assertEquals(120, array_sum($insights->minutesPerDay(7)));
        $names = collect($insights->ranking())->map(fn ($row) => data_get($row, 'user.username') ?? data_get($row, 'username'))->all();
        $this->assertSame(['spieler-zwei', 'chef'], array_values($names));

        $this->get(route('admin'))->assertOk()
            ->assertSee('Meiste Spielstunden')->assertSee('25 Std.')->assertDontSee('roboter</');
    }

    public function testOnline()
    {
        $this->get(route('admin_online'))->assertOk()->assertDontSee('spieler-zwei');
        Passport::actingAs($this->player);
        $this->get('/api/sync')->assertOk();
        $this->actingAs($this->admin, 'web');
        $this->get(route('admin_online'))->assertOk()->assertSee('spieler-zwei');
        $this->travel(1)->hours();
        $this->get(route('admin_online'))->assertOk()->assertDontSee('spieler-zwei');
    }

    public function testAntiCheat()
    {
        $case = new CheatCase;
        $case->forceFill(['user_id' => $this->player->id, 'score' => 120, 'status' => CheatCase::OPEN])->save();
        (new CheatSignal)->forceFill(['user_id' => $this->player->id, 'rule' => 'clock', 'points' => 50, 'data' => ['count' => 40, 'seconds' => 10]])->save();

        $this->get(route('admin_watch'))->assertOk()->assertSee('spieler-zwei')->assertSee('Wie eine Uhr');
        $this->get(route('admin'))->assertOk()->assertSee('wartet auf dich');

        $this->post(route('admin_watch_update', $case), ['action' => 'quatsch'])->assertSessionHasErrors('action');
        $this->post(route('admin_watch_update', $case), ['action' => 'ban_3', 'note' => 'Autoklicker'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertFalse((bool) $this->player->fresh()->is_enabled);
        $this->assertSame(CheatCase::PUNISHED, $case->fresh()->status);
        $this->post(route('admin_watch_run'))->assertRedirect();

        // Nobody else can open it.
        $this->actingAs(User::factory()->create());
        $this->get(route('admin_watch'))->assertNotFound();
        $this->get(route('admin_online'))->assertNotFound();
    }
}
