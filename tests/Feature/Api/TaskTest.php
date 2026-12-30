<?php

namespace Tests\Feature\Api;

use App\Game\LoginBonusManager;
use App\Game\MenuManager;
use App\Game\NewcomerManager;
use App\Game\TaskManager;
use App\Game\TrainingManager;
use App\Models\Building;
use App\Models\Construction;
use App\Models\DailyTask;
use App\Models\Grid;
use App\Models\Population;
use App\Models\PushMessage;
use App\Models\PushSubscription;
use App\Models\Stock;
use App\Models\Unit;
use App\Models\UserActivity;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Queue;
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
        $this->assertCount(13, $state['tutorial']);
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
        $this->assertSame(TaskManager::START_RESOURCES, (int) Stock::where('planet_id', $this->player->capital_id)->sum('quantity'));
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

        // The first chest has a solarion and a shield.
        $this->assertSame([1, 1, 7], [$this->player->fresh()->solarion, $this->player->fresh()->login_shields, $this->player->fresh()->login_record]);
        $this->get('/api/task')->assertJsonPath('login.days.7.is_claimable', true)->assertJsonPath('login.days.6.chest', 1);
        $energy = $this->player->fresh()->energy;
        $this->post('/api/task/login')->assertJsonPath('login.streak', 8);
        $this->assertSame((int) $energy + 250, (int) $this->player->fresh()->getRawOriginal('energy'));
    }

    protected function streak($streak, $days, array $values = [])
    {
        $this->player->forceFill([
            'login_streak' => $streak, 'login_record' => 20, 'login_bonus_on' => Carbon::now()->subDays($days)->toDateString(),
        ] + $values + ['login_shields' => 0])->save();

        return $this->get('/api/task')->assertOk()->json('login');
    }

    public function testLoginShield()
    {
        $login = $this->streak(9, 2);
        $this->assertSame([0, 20, 9, 1], [$login['streak'], $login['record'], $login['lost_streak'], $login['day']]);

        // It is only used if it is enough.
        $login = $this->streak(9, 4, ['login_shields' => 2]);
        $this->assertSame([0, 2, 0], [$login['streak'], $login['shields'], $login['used_shields']]);

        $login = $this->streak(13, 3, ['login_shields' => 2]);
        $this->assertSame([13, 0, 2, 0], [$login['streak'], $login['shields'], $login['used_shields'], $login['lost_streak']]);
        $this->post('/api/task/login')->assertOk()->assertJsonPath('login.streak', 14)->assertJsonPath('login.shields', 1)->assertJsonPath('login.used_shields', 0);
        $this->assertSame(2, $this->player->fresh()->solarion);

        // The days of a vacation are not missed.
        $vacation = ['vacation_started_at' => Carbon::now()->subDays(9), 'vacation_until' => Carbon::now()->subHour()];
        $this->assertSame(5, $this->streak(5, 10, $vacation)['streak']);
        $this->assertSame(0, $this->streak(5, 12, $vacation)['streak']);

        // The calendar starts again, but the player keeps the best week.
        $login = $this->streak(28, 1, ['vacation_started_at' => null, 'vacation_until' => null, 'login_shields' => 2]);
        $this->assertSame([1, 2, 400], [$login['day'], $login['shields'], $login['days'][0]['reward']['energy']]);
    }

    public function testLoginReminder()
    {
        $remind = function ($hour) {
            Carbon::setTestNow(Carbon::parse("2026-12-28 {$hour}:00:00", config('game.admin_timezone')));

            return app(LoginBonusManager::class)->remind();
        };

        $this->player->forceFill(['login_streak' => 4, 'login_bonus_on' => '2026-12-27', 'seen_at' => null])->save();
        $this->assertSame(0, $remind(19));

        PushSubscription::create([
            'user_id' => $this->player->id, 'hash' => 'x', 'endpoint' => 'x', 'public_key' => 'x', 'auth_token' => 'x', 'types' => ['daily'],
        ]);
        $this->assertSame(0, $remind(17));
        $this->assertSame(0, $remind(22));
        $this->assertSame(1, $remind(18));
        $this->assertSame(0, $remind(19));
        $this->assertStringContainsString('4', PushMessage::sole()->text);

        foreach ([['login_bonus_on' => '2026-12-28'], ['login_bonus_on' => '2026-12-25'], ['login_streak' => 0], ['seen_at' => Carbon::now()]] as $values) {
            $this->player->forceFill($values + ['login_streak' => 4, 'login_bonus_on' => '2026-12-27', 'login_reminded_on' => null, 'seen_at' => null])->save();
            $this->assertSame(0, $remind(19));
        }
    }

    public function testBotsHaveNoTasks()
    {
        $this->player->forceFill(['is_bot' => true])->save();
        app(TaskManager::class)->track($this->player, TaskManager::BUILD);

        $this->assertSame(0, DailyTask::count() + UserActivity::count());
    }

    public function testGuide()
    {
        Queue::fake();
        $player = $this->player->fresh();
        $miner = Building::where('type', Building::TYPE_MINER)->first();
        $scout = Unit::findByType(Unit::TYPE_SCOUT);
        $grid = Grid::where('planet_id', $player->capital_id)->whereNull('building_id')->where('type', Grid::TYPE_RESOURCE)->first();
        $seconds = fn ($item) => (int) round(Carbon::now()->diffInSeconds($item->ended_at));

        // The needed building is finished at once, and the browser knows the way.
        $step = $this->get('/api/task')->json('tutorial.0');
        $this->assertSame([[$miner->id], false], [$step['building_ids'], $step['is_running']]);
        $this->assertNotEmpty($step['why']);
        $this->post("/api/construction/{$grid->id}/{$miner->id}")->assertOk();
        $this->assertSame(TaskManager::GUIDED_SECONDS, $seconds(Construction::sole()));
        $this->assertTrue($this->get('/api/task')->json('tutorial.0.is_running'));

        // Another building needs its normal time.
        $time = fn ($steps, $user = null) => app(TaskManager::class)->guidedTime($user ?? $player, 500, $steps);
        $this->assertSame([10, 500], [$time(TaskManager::constructionSteps(Building::TYPE_MINER)), $time(TaskManager::constructionSteps(Building::TYPE_TRADER))]);
        $this->assertSame(500, $time([]));
        $this->assertSame(['producer'], array_values(TaskManager::constructionSteps(Building::TYPE_PRODUCER)));

        $player->is_tutorial_hidden = true;
        $this->assertSame(500, $time('miner'));
        $player = $this->player->fresh();
        $player->tutorial_step = 99;
        $this->assertSame(500, $time('miner'));

        // Not more units than needed are finished at once.
        $trainer = $this->build(Building::TYPE_TRAINER)->load('planet.user');
        $trainer->planet->user->update(['tutorial_step' => 7, 'energy' => 100000]);
        $manager = app(TrainingManager::class);
        $training = $manager->create($trainer, $scout, 5);
        $this->assertSame(10, $seconds($training));
        $training->delete();
        $this->assertEquals(6 * $scout->train_time, $seconds($manager->create($trainer, $scout, 6)));

        // The tour is a step of its own.
        $this->player->fresh()->update(['tutorial_step' => 9]);
        Passport::actingAs($this->player->fresh());
        $this->post('/api/task/tour')->assertOk()->assertJsonPath('tutorial.9.is_claimable', true);
        $this->post('/api/task/tour')->assertOk();
        $this->assertSame(1, (int) UserActivity::where('type', 'tour')->sum('count'));
    }

    /**
     * The menu of a new player grows bit by bit.
     */
    public function testNewcomer()
    {
        $manager = app(NewcomerManager::class);
        $keys = array_column(Arr::flatten(array_column(app(MenuManager::class)->groups(), 'items'), 1), 'key');

        $this->assertSame([], array_diff(array_keys(NewcomerManager::UNLOCKS), $keys, ['starmap']));
        $this->assertSame([], array_diff(array_keys(NewcomerManager::UNLOCKS), array_keys(trans('messages.unlock.items')), ['starmap']));

        // Who played before has everything.
        $this->assertSame(['is_calm' => false, 'locked' => [], 'fresh' => []], $this->get('/api/task')->json('menu'));

        $player = $this->player->fresh();
        $player->update(['tutorial_step' => 0, 'experience' => 0]);
        $manager->start($player);
        $menu = $this->get('/api/task')->json('menu');
        $this->assertTrue($menu['is_calm']);
        $this->assertCount(count(NewcomerManager::UNLOCKS), $menu['locked']);

        $player->update(['tutorial_step' => 8]);
        $menu = $this->get('/api/task')->json('menu');
        $this->assertNotContains('starmap', $menu['locked']);
        $this->assertSame([], $menu['fresh']);

        $player->update(['tutorial_step' => 10]);
        $menu = $this->get('/api/task')->json('menu');
        $this->assertFalse($menu['is_calm']);
        $this->assertSame(['fleets', 'campaign', 'enemy', 'lexicon'], $menu['fresh']);

        // Only what is there can be seen.
        $menu = $this->post('/api/task/menu', ['keys' => ['fleets', 'season', 'quatsch']])->json('menu');
        $this->assertSame(['campaign', 'enemy', 'lexicon'], $menu['fresh']);
        $this->assertContains('season', $menu['locked']);
        $this->assertSame(['fleets'], $player->fresh()->menu_seen);

        // The level opens everything, too.
        $player->update(['experience' => 1000000]);
        $menu = $this->get('/api/task')->json('menu');
        $this->assertSame([], $menu['locked']);
        $this->post('/api/task/menu', ['keys' => $menu['fresh']])->assertJsonPath('menu.fresh', []);
        $this->assertNull($player->fresh()->menu_seen);

        $player->fresh()->update(['menu_seen' => [], 'experience' => 0]);
        $this->post('/api/task/menu/open')->assertJsonPath('menu.locked', []);
    }
}
