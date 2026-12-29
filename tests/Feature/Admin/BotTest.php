<?php

namespace Tests\Feature\Admin;

use App\Game\BotManager;
use App\Models\Building;
use App\Models\Construction;
use App\Models\Contract;
use App\Models\Grid;
use App\Models\Message;
use App\Models\Mission;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Unit;
use App\Models\Upgrade;
use App\Models\User;
use App\Models\UserTechnology;
use App\Starmap\Generator;
use Illuminate\Support\Facades\Queue;

class BotTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $center = Generator::SIZE / 2;

        // The reserved planets are far away, the others are near the center.
        foreach (range(1, 26) as $i) {
            $this->planet((int) $center - 900 + $i * 30);
        }
    }

    protected function bot($skill = 3, $behavior = 3, $level = 6)
    {
        return app(BotManager::class)->create($skill, $behavior, $level);
    }

    public function testCreateAndChange()
    {
        $this->get('/admin/bots')->assertOk()->assertSee('Noch keine Bots');
        $this->post('/admin/bots', ['count' => 10, 'skill' => 0, 'behavior' => 0, 'level' => 0])->assertSessionHas('admin_error');
        $this->post('/admin/bots', ['count' => 2, 'skill' => 0, 'behavior' => 1, 'level' => 3])->assertSessionHas('admin_success');

        $bots = User::where('is_bot', true)->get();
        $this->assertCount(2, $bots);

        foreach ($bots as $bot) {
            $this->assertTrue($bot->isStarted());
            $this->assertSame(1, $bot->planets()->count());
            $this->assertGreaterThan(0, $bot->experience);
            $this->assertGreaterThan(0, $bot->production_rate);
            $this->assertSame(0, $bot->capital->grids()->whereNull('building_id')->count());
            $this->assertFalse($bot->capital->hasShield());
        }

        $this->get('/admin/bots')->assertOk()->assertSee($bots[0]->username);
        $this->get('/admin')->assertOk()->assertSee('Bots');
        $this->get('/admin/spieler?is_bot=1')->assertOk()->assertSee($bots[0]->username)->assertDontSee('spieler-zwei');

        $this->post('/admin/bots/loeschen', [])->assertSessionHasErrors('ids');
        $this->post('/admin/bots/pausieren', ['ids' => [$bots[0]->id, $this->player->id]]);
        $this->assertFalse($bots[0]->fresh()->is_enabled);
        $this->assertTrue($this->player->fresh()->is_enabled);
        $this->post('/admin/bots/aendern', ['ids' => [$bots[0]->id], 'skill' => 3, 'behavior' => '']);
        $this->assertSame([3, 1], [$bots[0]->fresh()->bot_skill, $bots[0]->fresh()->bot_behavior]);

        $this->post('/admin/bots/loeschen', ['ids' => [$bots[0]->id, $this->player->id]]);
        $this->assertNull($bots[0]->fresh());
        $this->assertNotNull($this->player->fresh());
        $this->assertNull(Planet::find($bots[0]->capital_id)->user_id);

        $this->actingAs($this->player)->get('/admin/bots')->assertNotFound();
        $this->actingAs($this->player)->post('/admin/bots', ['count' => 1])->assertNotFound();
    }

    public function testTurn()
    {
        Queue::fake();

        $bot = $this->bot(3, 3, 0);
        $this->assertSame(1, app(BotManager::class)->run(20, 20, true));
        $this->assertSame($this->admin->id, auth()->id());

        $bot->refresh();
        $spent = Construction::with('building')->get()->sum(fn ($item) => $item->building->applyModifiers(['level' => 1])->construction_cost)
            + Upgrade::with('grid.building')->get()->sum(fn ($item) => $item->grid->upgradeBuilding()->construction_cost)
            + Contract::where('user_id', $bot->id)->sum('reward');

        $this->assertGreaterThan(0, Construction::count());
        $this->assertGreaterThan(0, $spent);
        $this->assertEqualsWithDelta(1000 - $spent, $bot->energy, 20);
        $this->assertTrue($bot->bot_next_at->isFuture());
        $this->assertSame(0, app(BotManager::class)->run());

        config()->set('game.bot.is_enabled', false);
        $this->assertSame(0, app(BotManager::class)->run(20, 20, true));
    }

    public function testTechnology()
    {
        Queue::fake();

        $bot = $this->bot(3, 1, 0);

        foreach (['mining' => 5, 'energy' => 5, 'construction' => 5, 'storage' => 5, 'engine' => 5, 'training' => 5] as $type => $level) {
            UserTechnology::create(['user_id' => $bot->id, 'type' => $type, 'level' => $level]);
        }

        // The luck decides, whether a bot thinks about it.
        for ($i = 0; $i < 30 && ! $bot->fresh()->technology_path; ++$i) {
            User::whereKey($bot->id)->toBase()->update(['energy' => 1000000]);
            app(BotManager::class)->run(20, 20, true);
        }

        $this->assertSame('trader', $bot->fresh()->technology_path);
        $this->assertContains(UserTechnology::where('user_id', $bot->id)->whereNotNull('ended_at')->sole()->type, ['cargo', 'refinery']);
    }

    public function testMissionAndReply()
    {
        Queue::fake();

        $bot = $this->bot(3, 1);
        $resource = $bot->capital->resource;
        $bot->capital->stocks()->first()->forceFill(['quantity' => 5000])->save();

        $mission = Mission::factory()->create(['user_id' => $bot->id, 'ended_at' => now()->addDay(), 'experience' => 10, 'energy' => 10]);
        $mission->resources()->attach($resource->id, ['quantity' => 200]);

        Message::create(['sender_id' => $this->player->id, 'recipient_id' => $bot->id, 'message' => 'Hallo']);

        // The stock of the capital counts immediately.
        app(BotManager::class)->act($bot->id);
        $this->assertSame(1, $bot->missionLogs()->count());
        $this->assertSame(0, $bot->notifications()->count());

        $this->assertSame(1, Message::where('sender_id', $bot->id)->where('recipient_id', $this->player->id)->count());
        $this->assertSame(1, $this->player->notifications()->count());
    }

    public function testExpand()
    {
        Queue::fake();

        $bot = $this->bot(3, 1);
        $settler = Unit::findByType(Unit::TYPE_SETTLER);
        $bot->capital->populations()->create(['unit_id' => $settler->id, 'quantity' => 1]);

        app(BotManager::class)->act($bot->id);

        $movement = Movement::where('user_id', $bot->id)->where('type', Movement::TYPE_OCCUPY)->sole();
        $this->assertNull($movement->end->user_id);
    }

    public function testAttack()
    {
        Queue::fake();

        $bot = $this->bot();
        $fighter = Unit::findByType(Unit::TYPE_FIGHTER);
        $bot->capital->populations()->create(['unit_id' => $fighter->id, 'quantity' => 500]);
        $this->player->capital->update(['x' => $bot->capital->x + 100, 'y' => $bot->capital->y]);
        $attacks = fn () => Movement::where('user_id', $bot->id)->where('type', Movement::TYPE_ATTACK)->count();
        $play = function () use ($bot) {
            for ($i = 0; $i < 12; ++$i) {
                app(BotManager::class)->act($bot->id);
            }
        };

        // The player is much weaker.
        $play();
        $this->assertSame(0, $attacks());

        $this->player->update(['experience' => $bot->experience]);
        config()->set('game.bot.can_attack', false);
        $play();
        $this->assertSame(0, $attacks());

        config()->set('game.bot.can_attack', true);
        $play();
        $this->assertSame(1, $attacks());
        $this->assertSame($this->player->capital_id, Movement::where('type', Movement::TYPE_ATTACK)->value('end_id'));
    }

    /**
     * All constructions are finished immediately, so the bots play a long game.
     */
    public function testLongGame()
    {
        $this->withoutExceptionHandling();

        $bots = [$this->bot(3, 3, 3), $this->bot(2, 2, 0), $this->bot(1, 1, 10)];
        $errors = [];
        $this->app->make(\Illuminate\Contracts\Debug\ExceptionHandler::class);
        \Illuminate\Support\Facades\Log::listen(function ($log) use (&$errors) {
            $errors[] = $log->message;
        });

        for ($i = 0; $i < 12; ++$i) {
            foreach ($bots as $bot) {
                User::whereKey($bot->id)->toBase()->increment('energy', 40000);
                app(\App\Game\MissionManager::class)->createRand($bot->fresh());
                app(BotManager::class)->act($bot->id);
            }
        }

        $this->assertSame([], $errors);
        $this->assertGreaterThan(1, $bots[0]->planets()->count());

        foreach ($bots as $bot) {
            // A bot can spend exactly everything.
            $this->assertGreaterThanOrEqual(0, $bot->fresh()->energy);
            $this->assertSame($bot->capital_id, $bot->fresh()->current_id);
            $this->assertSame(0, $bot->notifications()->count());

            foreach (Grid::whereIn('planet_id', $bot->planets()->select('id'))->whereNotNull('building_id')->with('building')->get() as $grid) {
                $this->assertLessThanOrEqual($grid->building->end_level, $grid->level);
                $this->assertSame($grid->type === Grid::TYPE_RESOURCE, $grid->building->type === Building::TYPE_MINER);
            }
        }
    }
}
