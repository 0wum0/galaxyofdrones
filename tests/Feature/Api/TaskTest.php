<?php

namespace Tests\Feature\Api;

use App\Game\TaskManager;
use App\Models\Building;
use App\Models\DailyTask;
use App\Models\Grid;
use App\Models\Population;
use App\Models\Stock;
use App\Models\UserActivity;
use Carbon\Carbon;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class TaskTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-28 12:00:00'));
        $this->player->update(['energy' => 100, 'last_energy_changed' => Carbon::now()]);

        Passport::actingAs($this->player->fresh());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function build($type, $level = 1)
    {
        $building = Building::where('type', $type)->first();
        $grid = Grid::where('planet_id', $this->player->capital_id)->whereNull('building_id')
            ->where('type', $type === Building::TYPE_MINER ? Grid::TYPE_RESOURCE : Grid::TYPE_PLAIN)->first();
        $grid->update(['building_id' => $building->id, 'level' => $level]);

        return $grid;
    }

    public function testTutorial()
    {
        $state = $this->get('/api/task')->assertOk()->json();
        $this->assertCount(12, $state['tutorial']);
        $this->assertSame([0, 1, false], [$state['tutorial'][0]['count'], $state['tutorial'][0]['target'], $state['tutorial'][0]['is_claimable']]);

        foreach ($state['tutorial'] as $step) {
            $this->assertStringNotContainsString('messages.', $step['title'].$step['description']);
            $this->assertDoesNotMatchRegularExpression('/:[a-z]/', $step['title'].$step['description']);
        }

        $this->post('/api/task/tutorial')->assertStatus(400);

        $this->build(Building::TYPE_MINER);
        $this->build(Building::TYPE_PRODUCER);
        $this->post('/api/task/tutorial')->assertOk()->assertJsonPath('tutorial.0.is_claimed', true)->assertJsonPath('tutorial.1.is_claimable', true);

        $player = $this->player->fresh();
        $this->assertSame([400, 50, 1], [(int) $player->getRawOriginal('energy'), $player->experience, $player->tutorial_step]);

        $this->post('/api/task/tutorial')->assertOk();
        $this->post('/api/task/tutorial')->assertStatus(400);

        // Nobody can hide it, and only the long steps do not remind again and again.
        $this->put('/api/task/tutorial', ['is_hidden' => true])->assertStatus(405);
        $this->assertSame(['mission', 'planet', 'alliance'], array_column(array_filter($state['tutorial'], fn ($step) => $step['is_long']), 'key'));

        config()->set('game.task.is_tutorial_enabled', false);
        $this->get('/api/task')->assertOk()->assertJsonPath('tutorial', []);
        $this->post('/api/task/tutorial')->assertStatus(400);
    }

    public function testTransmuteAndTrainAreCounted()
    {
        $producer = $this->build(Building::TYPE_PRODUCER);
        Stock::where('planet_id', $this->player->capital_id)->first()->forceFill(['quantity' => 500, 'last_quantity_changed' => Carbon::now()])->save();
        $task = DailyTask::create([
            'user_id' => $this->player->id, 'day' => '2026-12-28', 'type' => TaskManager::TRANSMUTE, 'target' => 30, 'energy' => 10, 'experience' => 5,
        ]);

        $this->post("/api/producer/{$producer->id}/1", ['quantity' => 20])->assertOk();
        $this->post("/api/task/daily/{$task->id}")->assertStatus(400);
        $this->post("/api/producer/{$producer->id}/1", ['quantity' => 20])->assertOk();

        $this->assertSame(40, $task->fresh()->count);
        $this->assertSame(40, UserActivity::first()->count);
        $this->assertSame(1, $this->get('/api/task')->json('tutorial.2.count'));

        // It is the only task of the day, so the bonus is given, but only once.
        $this->post("/api/task/daily/{$task->id}")->assertOk()->assertJsonPath('daily.0.is_claimed', true);
        $this->assertSame(1, $this->player->fresh()->solarion);
        $this->post("/api/task/daily/{$task->id}")->assertStatus(400);

        $trainer = $this->build(Building::TYPE_TRAINER);
        $this->player->update(['energy' => 100000]);
        $this->player->capital->update(['supply' => 1000]);
        $this->post("/api/trainer/{$trainer->id}/3", ['quantity' => 6]);
        $units = Population::where('planet_id', $this->player->capital_id)->sum('quantity');
        $this->assertSame((int) $units, (int) UserActivity::where('type', TaskManager::TRAIN)->sum('count'));
    }

    public function testDailyTasks()
    {
        $daily = $this->get('/api/task')->assertOk()->json('daily');
        $this->assertCount(3, $daily);
        $this->assertSame(array_column($daily, 'id'), array_column($this->get('/api/task')->json('daily'), 'id'));

        foreach ([Building::TYPE_PRODUCER, Building::TYPE_TRADER, Building::TYPE_TRAINER] as $type) {
            $this->build($type);
        }

        $types = [];

        foreach (range(1, 12) as $day) {
            Carbon::setTestNow(Carbon::now()->addDay());
            $tasks = $this->get('/api/task')->json('daily');
            $this->assertCount(3, $tasks);

            foreach ($tasks as $task) {
                $types[$task['type']] = true;
                $this->assertGreaterThan(0, $task['target']);
                $this->assertStringNotContainsString('messages.', $task['title']);
            }
        }

        $this->assertArrayNotHasKey('mission', $types);
        $this->assertLessThanOrEqual(24, DailyTask::where('user_id', $this->player->id)->count());

        // A task of another player or of another day can not be claimed.
        $old = DailyTask::where('user_id', $this->player->id)->orderBy('id')->first();
        $old->update(['count' => 999999]);
        $this->post("/api/task/daily/{$old->id}")->assertStatus(400);

        config()->set('game.task.is_enabled', false);
        $this->get('/api/task')->assertOk()->assertJsonPath('daily', [])->assertJsonPath('login', null);
        $this->post('/api/task/login')->assertStatus(400);
    }

    public function testLoginBonus()
    {
        $this->post('/api/task/login')->assertOk()->assertJsonPath('login.streak', 1)->assertJsonPath('login.is_claimable', false);
        $this->post('/api/task/login')->assertStatus(400);
        $this->assertSame(300, (int) $this->player->fresh()->getRawOriginal('energy'));

        // The new day starts at midnight in Germany.
        Carbon::setTestNow(Carbon::parse('2026-12-28 22:59:00'));
        $this->post('/api/task/login')->assertStatus(400);
        Carbon::setTestNow(Carbon::parse('2026-12-28 23:01:00'));

        foreach (range(2, 7) as $day) {
            $this->post('/api/task/login')->assertOk()->assertJsonPath('login.streak', $day);
            Carbon::setTestNow(Carbon::now()->addDay());
        }

        $this->assertSame(1, $this->player->fresh()->solarion);
        $this->get('/api/task')->assertJsonPath('login.days.0.is_claimable', true)->assertJsonPath('login.days.1.is_claimed', false);
        $this->post('/api/task/login')->assertJsonPath('login.streak', 8);

        Carbon::setTestNow(Carbon::now()->addDays(2));
        $this->get('/api/task')->assertJsonPath('login.streak', 0)->assertJsonPath('login.days.0.is_claimable', true);
        $this->post('/api/task/login')->assertJsonPath('login.streak', 1);
    }

    public function testBotsHaveNoTasks()
    {
        $this->player->forceFill(['is_bot' => true])->save();
        app(TaskManager::class)->track($this->player, TaskManager::BUILD);

        $this->assertSame(0, DailyTask::count() + UserActivity::count());
    }
}
