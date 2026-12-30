<?php

namespace Tests\Feature\Admin;

use App\Game\StatisticManager;
use App\Models\BattleLog;
use App\Models\PlayerDay;
use App\Models\User;
use Carbon\Carbon;
use Laravel\Passport\Passport;

class StatisticTest extends AdminTestCase
{
    protected function manager()
    {
        return app(StatisticManager::class);
    }

    protected function days(User $user, array $days)
    {
        foreach ($days as $day) {
            PlayerDay::create(['user_id' => $user->id, 'day' => $day]);
        }
    }

    public function testVisit()
    {
        Carbon::setTestNow('2030-06-10 23:30:00');
        Passport::actingAs($this->player);
        $this->get('/api/sync')->assertOk();
        $this->get('/api/sync')->assertOk();

        // The day belongs to the timezone of the game.
        $this->assertSame('2030-06-11', PlayerDay::sole()->day);

        $this->player->forceFill(['is_bot' => true])->save();
        cache()->flush();
        Carbon::setTestNow('2030-06-12 12:00:00');
        $this->manager()->visit($this->player);
        config()->set('game.statistic.is_enabled', false);
        $this->manager()->visit($this->admin);
        $this->assertSame(1, PlayerDay::count());

        Carbon::setTestNow('2030-10-01 12:00:00');
        $this->artisan('statistic:clear');
        $this->assertSame(0, PlayerDay::count());
    }

    public function testReturning()
    {
        Carbon::setTestNow('2030-06-20 12:00:00');
        User::query()->toBase()->update(['created_at' => '2030-01-01 00:00:00']);
        $this->days($this->admin, ['2030-06-01', '2030-06-20']);

        $stays = User::factory()->create(['created_at' => '2030-06-10 10:00:00']);
        $this->days($stays, ['2030-06-10', '2030-06-14']);
        $leaves = User::factory()->create(['created_at' => '2030-06-10 10:00:00']);
        $this->days($leaves, ['2030-06-10']);
        // Too new for every question.
        User::factory()->create(['created_at' => '2030-06-19 10:00:00']);
        User::factory()->create(['created_at' => '2030-06-10 10:00:00'])->forceFill(['is_bot' => true])->save();

        $returning = $this->manager()->returning(30);
        $this->assertSame(['total' => 2, 'count' => 1], $returning[1]);
        $this->assertSame(['total' => 2, 'count' => 1], $returning[3]);
        $this->assertSame(['total' => 2, 'count' => 0], $returning[7]);
        $this->assertSame(0, $returning[14]['total']);

        $this->assertSame(1, $this->manager()->active(1));
        $this->assertSame(2, $this->manager()->active(7));
        $this->assertSame(3, $this->manager()->active(30));
        $this->assertSame([3, 0], $this->manager()->registrations(30));

        $perDay = $this->manager()->activePerDay(30);
        $this->assertCount(30, $perDay);
        $this->assertSame(2, $perDay['10.06.']);
        $this->assertSame(1, $perDay['20.06.']);
    }

    public function testProgress()
    {
        $level = fn ($level) => (int) ceil((($level - 1) / config('game.user.level_factor')) ** 2);
        $this->player->update(['experience' => $level(5), 'started_at' => Carbon::now()->subDays(20), 'tutorial_step' => 2]);
        $this->assertSame(5, $this->player->fresh()->level);

        $progress = $this->manager()->progress();
        $this->assertSame(2, $progress['Konto angelegt']);
        $this->assertSame(1, $progress['Stufe 5 erreicht']);
        $this->assertSame(0, $progress['Stufe 10 erreicht']);

        $steps = array_values($this->manager()->tutorialSteps(30));
        $this->assertSame([1, 1, 1, 0], array_slice($steps, 0, 4));
        $this->assertSame(0, array_sum($this->manager()->tutorialSteps(7)));

        $this->assertNull($this->manager()->lostInTutorial());
        $this->days($this->admin, [Carbon::now()->subDays(8)->toDateString()]);

        $lost = $this->manager()->lostInTutorial();
        $this->assertSame([1], array_values($lost));
        $this->assertStringStartsWith('3. ', array_key_first($lost));

        $this->days($this->player, [Carbon::now(config('game.admin_timezone'))->toDateString()]);
        $this->assertSame([], $this->manager()->lostInTutorial());
    }

    public function testLostStages()
    {
        $this->assertNull($this->manager()->lostStages());
        $this->days($this->player, [Carbon::now()->subDays(12)->toDateString()]);
        User::whereIn('id', [$this->admin->id, $this->player->id])->update(['created_at' => Carbon::now()->subDays(20), 'tutorial_step' => 10]);
        $this->days($this->admin, [Carbon::now()->toDateString()]);

        $this->assertSame(['Vor dem zweiten Planeten' => 1], $this->manager()->lostStages());

        BattleLog::unguarded(fn () => BattleLog::create([
            'start_id' => $this->player->capital_id, 'end_id' => $this->player->capital_id,
            'start_name' => 'A', 'end_name' => 'B', 'attacker_id' => $this->admin->id, 'defender_id' => $this->player->id,
            'type' => BattleLog::TYPE_ATTACK, 'winner' => BattleLog::WINNER_ATTACKER, 'created_at' => Carbon::now()->subDays(12),
        ]));
        $this->assertSame(['Kurz nach einem verlorenen Angriff' => 1], $this->manager()->lostStages());

        $this->player->update(['tutorial_step' => 2]);
        $this->assertSame(['In der Einführung' => 1], $this->manager()->lostStages());
        $this->get('/admin/auswertung')->assertOk()->assertSee('An welcher Stelle');
    }

    public function testPage()
    {
        $this->get('/admin/auswertung')->assertOk()->assertSee('Auswertung');
        $this->days($this->player, [Carbon::now(config('game.admin_timezone'))->toDateString()]);

        foreach ([7, 30, 90, 5] as $days) {
            $this->get("/admin/auswertung?tage={$days}")->assertOk()->assertSee('Was wird gespielt?');
        }

        $this->actingAs($this->player)->get('/admin/auswertung')->assertNotFound();
    }
}
