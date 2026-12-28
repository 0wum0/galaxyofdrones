<?php

namespace Tests\Feature\Api;

use App\Game\CompletionManager;
use App\Game\FairnessManager;
use App\Game\FleetManager;
use App\Models\Alliance;
use App\Models\BattleLog;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Population;
use App\Models\Resource;
use App\Models\Stock;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class FleetTest extends AdminTestCase
{
    protected $ally;

    protected $enemy;

    protected $fighter;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->freezeSecond();
        config(['game.sensor.is_enabled' => false]);

        $this->ally = $this->start(User::factory()->create(['username' => 'anna']), 1100);
        $this->enemy = $this->start(User::factory()->create(['username' => 'boese']), 3000);

        // The fastest fighter has the speed 4.
        $this->fighter = Unit::where('type', Unit::TYPE_FIGHTER)->orderByDesc('attack')->orderByDesc('speed')->first();

        foreach ([$this->player, $this->ally, $this->enemy] as $user) {
            Population::updateOrCreate(['planet_id' => $user->capital_id, 'unit_id' => $this->fighter->id], ['quantity' => 100]);
        }
    }

    protected function by(User $user)
    {
        Passport::actingAs($user->fresh());

        return $this;
    }

    protected function unite(User ...$users)
    {
        $alliance = Alliance::create(['name' => 'Bund', 'tag' => 'BND']);

        foreach ($users as $user) {
            $user->update(['alliance_id' => $alliance->id]);
        }
    }

    protected function fleet(User $user, $endId, $type, array $units, $seconds = 5000, array $resources = [])
    {
        $movement = Movement::create([
            'start_id' => $user->capital_id, 'end_id' => $endId, 'user_id' => $user->id, 'type' => $type, 'ended_at' => now()->addSeconds($seconds),
        ]);

        foreach ($units as $id => $quantity) {
            $movement->units()->attach($id, ['quantity' => $quantity]);
        }

        foreach ($resources as $id => $quantity) {
            $movement->resources()->attach($id, ['quantity' => $quantity]);
        }

        return $movement->fresh();
    }

    protected function send(User $user, Movement $movement, $quantity, $unit = null)
    {
        return $this->by($user)->postJson("/api/fleet/{$movement->id}", [
            'planet_id' => $user->capital_id, 'quantity' => [($unit ?: $this->fighter)->id => $quantity],
        ]);
    }

    protected function finishAll()
    {
        app(CompletionManager::class)->finishExpired(100);
    }

    protected function quantity(User $user)
    {
        return (int) Population::where('planet_id', $user->capital_id)->where('unit_id', $this->fighter->id)->value('quantity')
            + (int) $user->units()->where('unit_id', $this->fighter->id)->first()?->pivot->quantity;
    }

    protected function transporter()
    {
        return Unit::findByType(Unit::TYPE_TRANSPORTER);
    }

    protected function relation(User $user, Movement $movement)
    {
        return app(FleetManager::class)->status($user->fresh(), $movement->fresh());
    }

    public function testStarmapShowsTheFleetsOfAll()
    {
        $neutral = $this->start(User::factory()->create(['username' => 'neutral']), 5000);
        $this->unite($this->player, $this->ally);

        $own = $this->fleet($this->player, $this->ally->capital_id, Movement::TYPE_SUPPORT, [$this->fighter->id => 1]);
        $ally = $this->fleet($this->ally, $this->player->capital_id, Movement::TYPE_SUPPORT, [$this->fighter->id => 1]);
        $attack = $this->fleet($this->enemy, $this->ally->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 33]);
        $other = $this->fleet($neutral, $this->enemy->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 1]);
        $scout = $this->fleet($this->enemy, $this->player->capital_id, Movement::TYPE_SCOUT, [Unit::findByType(Unit::TYPE_SCOUT)->id => 1]);

        $path = collect(app('router')->getRoutes())->first(fn ($route) => str_ends_with($route->getName() ?? '', 'starmap_geo_json'))->uri();
        $url = '/'.str_replace(['{zoom}', '{bounds}'], ['9', '0,0,16384,16384'], $path);

        $fleets = collect($this->by($this->player)->getJson($url)->assertOk()->json('features'))
            ->where('properties.type', 'fleet')->pluck('properties')->keyBy('id');

        $this->assertSame('own', $fleets[$own->id]['status']);
        $this->assertSame('ally', $fleets[$ally->id]['status']);
        $this->assertSame('hostile', $fleets[$attack->id]['status']);
        $this->assertSame('neutral', $fleets[$other->id]['status']);
        $this->assertSame($this->fighter->id, $fleets[$attack->id]['unit_id']);
        // A bigger fleet flies as a formation.
        $this->assertSame([$this->fighter->id], $fleets[$own->id]['ships']);
        $this->assertCount(5, $fleets[$attack->id]['ships']);
        $this->assertArrayNotHasKey($scout->id, $fleets);

        // Nothing starts, ends or passes here.
        $far = '/'.str_replace(['{zoom}', '{bounds}'], ['9', '60000,60000,60001,60001'], $path);
        $this->assertEmpty(collect($this->getJson($far)->json('features'))->where('properties.type', 'fleet'));

        // The strength is only an estimate.
        $this->getJson("/api/fleet/{$attack->id}")->assertOk()
            ->assertJsonPath('quantity', 30)
            ->assertJsonPath('units.0.quantity', null)
            ->assertJsonPath('action', 'defend');
        $this->getJson("/api/fleet/{$other->id}")->assertJsonPath('reason', 'foreign')->assertJsonPath('planets', []);
        $this->getJson("/api/fleet/{$own->id}")->assertJsonPath('units.0.quantity', 1);
        $this->getJson("/api/fleet/{$scout->id}")->assertNotFound();

        // Who fought against me stays an enemy for a while.
        BattleLog::create(['attacker_id' => $neutral->id, 'defender_id' => $this->player->id, 'start_id' => $neutral->capital_id, 'end_id' => $this->player->capital_id, 'start_name' => 'a', 'end_name' => 'b', 'type' => 1, 'winner' => 0]);
        app()->forgetInstance(FleetManager::class);
        $this->assertSame('hostile', $this->relation($this->player, $other));
    }

    public function testMeetingPoint()
    {
        // From x = 3000 to x = 1000 in 2000 seconds, so one pixel per second.
        $movement = $this->fleet($this->enemy, $this->player->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 1], 2000);
        [$startX, $startY] = $movement->origin();
        [$endX, $endY] = $movement->destination();
        $manager = app(FleetManager::class);

        foreach ([0.6, 1, 2, 4, 50] as $speed) {
            $seconds = $manager->secondsToMeet($movement, $endX, $endY, $speed);
            $this->assertNotNull($seconds);
            [$x, $y] = $movement->position(now()->addSeconds($seconds));
            $distance = hypot($x - $endX, $y - $endY);
            $perSecond = $speed / (500 / 256);
            // The positions are rounded to pixels.
            $this->assertEqualsWithDelta($distance / $perSecond, $seconds, 2 + 1.5 / $perSecond);
        }

        // Behind the fleet only the faster ships catch it.
        $this->travel(500)->seconds();
        $length = hypot($endX - $startX, $endY - $startY) / 2000;
        $this->assertNull($manager->secondsToMeet($movement, $startX, $startY, $length * 500 / 256 * 0.99));
        $this->assertNull($manager->secondsToMeet($movement, $startX, $startY, $length * 500 / 256 * 1.1));
        $this->assertNotNull($manager->secondsToMeet($movement, $startX, $startY, $length * 500 / 256 * 2));
    }

    public function testDefend()
    {
        $attack = $this->fleet($this->enemy, $this->player->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 10]);

        $this->send($this->player, $attack, 101)->assertStatus(422)->assertJsonValidationErrors('fleet');
        $this->send($this->player, $attack, 1, $this->transporter())->assertStatus(422);
        $this->send($this->ally, $attack, 10)->assertStatus(422);
        $this->by($this->ally)->postJson("/api/fleet/{$attack->id}", ['planet_id' => $this->player->capital_id, 'quantity' => [$this->fighter->id => 1]])->assertStatus(422);

        $this->send($this->player, $attack, 100)->assertOk();
        $this->assertSame(0, $this->quantity($this->player));

        $interceptor = Movement::where('type', Movement::TYPE_INTERCEPT)->sole();
        $this->assertTrue($interceptor->ended_at < $attack->ended_at);
        $this->assertSame('hostile', $this->relation($this->enemy, $interceptor));

        $this->travelTo($interceptor->ended_at->copy()->addSecond());
        $this->finishAll();

        // The attack never arrives.
        $this->assertNull($attack->fresh());
        $log = BattleLog::sole();
        $this->assertSame(BattleLog::TYPE_SPACE, (int) $log->type);
        $this->assertSame(BattleLog::WINNER_ATTACKER, (int) $log->winner);
        $this->assertSame(10, (int) $log->defenderUnits->sole()->pivot->losses);
        $losses = (int) $log->attackerUnits->sole()->pivot->losses;

        $return = Movement::sole();
        $this->assertSame([$interceptor->end_x, $interceptor->end_y], $return->origin());
        $this->travelTo($return->ended_at->copy()->addSecond());
        $this->finishAll();

        $this->assertSame(0, Movement::count());
        $this->assertSame(100 - $losses, $this->quantity($this->player));
        $this->by($this->player)->getJson('/api/battle-log')->assertOk();
    }

    public function testTooLate()
    {
        $attack = $this->fleet($this->enemy, $this->player->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 10], 5);
        // The ships are far away from the attacked planet.
        $this->unite($this->player, $far = $this->start(User::factory()->create(), 9000));
        Population::updateOrCreate(['planet_id' => $far->capital_id, 'unit_id' => $this->fighter->id], ['quantity' => 5]);

        $this->by($far)->getJson("/api/fleet/{$attack->id}")
            ->assertJsonPath('action', 'defend')
            ->assertJsonPath('planets.0.units.0.seconds', null);
        $this->send($far, $attack, 5)->assertStatus(422)
            ->assertJsonPath('errors.fleet.0', trans('messages.fleet.too_late'));
        $this->assertSame(5, $this->quantity($far));
    }

    public function testWeakFleetsLoseAloneButWinTogether()
    {
        $this->unite($this->player, $this->ally);
        $attack = $this->fleet($this->enemy, $this->player->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => (int) floor($this->fighter->attack * 150 / $this->fighter->defense)], 20000);

        $this->send($this->player, $attack, 100)->assertOk();
        $this->send($this->ally, $attack, 100)->assertOk();

        $fleets = Movement::where('type', Movement::TYPE_INTERCEPT)->get();
        $this->assertCount(2, $fleets);
        $this->assertCount(1, $fleets->pluck('ended_at')->map->timestamp->unique());
        $this->getJson("/api/fleet/{$attack->id}")->assertJsonCount(2, 'interceptors');

        $this->travelTo($fleets[0]->ended_at->copy()->addSecond());
        $this->finishAll();

        $this->assertNull($attack->fresh());
        $this->assertSame(2, BattleLog::where('winner', BattleLog::WINNER_ATTACKER)->count());
        $this->assertSame(2, Movement::where('type', Movement::TYPE_SUPPORT)->count());

        // One alone would only weaken the attack.
        $attack = $this->fleet($this->enemy, $this->player->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 1000], 20000);
        Population::where('planet_id', $this->player->capital_id)->where('unit_id', $this->fighter->id)->update(['quantity' => 100]);
        $this->send($this->player, $attack, 100)->assertOk();
        $this->travelTo(Movement::where('type', Movement::TYPE_INTERCEPT)->sole()->ended_at->copy()->addSecond());
        $this->finishAll();
        $left = $attack->fresh()->units->sole()->pivot->quantity;
        $this->assertGreaterThan(0, $left);
        $this->assertLessThan(1000, $left);
        $this->assertSame(0, Movement::where('type', Movement::TYPE_INTERCEPT)->count());
    }

    public function testRaid()
    {
        $resource = Resource::orderBy('id')->first();
        $transporter = $this->transporter();
        $convoy = $this->fleet($this->enemy, $this->ally->capital_id, Movement::TYPE_TRANSPORT, [$transporter->id => 10], 5000, [$resource->id => 1000]);

        app(FairnessManager::class)->start($this->enemy);
        $this->send($this->player, $convoy, 100)->assertStatus(422)->assertJsonPath('errors.fleet.0', trans('messages.fleet.reason_newcomer'));
        $this->enemy->update(['protected_until' => null]);

        app(FairnessManager::class)->start($this->player);
        $this->by($this->player)->getJson("/api/fleet/{$convoy->id}")
            ->assertJsonPath('action', 'raid')->assertJsonPath('ends_protection', true)->assertJsonPath('resources.0.quantity', null);
        $this->send($this->player, $convoy, 100)->assertOk();
        $this->assertNull($this->player->fresh()->protected_until);

        // The owner is warned.
        $this->by($this->enemy)->getJson('/api/monitor')->assertJsonPath('incoming', 1);
        $this->getJson('/api/monitor/show')->assertOk()->assertJsonCount(1, 'incoming_movements');

        $this->travelTo(Movement::where('type', Movement::TYPE_INTERCEPT)->sole()->ended_at->copy()->addSecond());
        $this->finishAll();

        // Half of the cargo escapes with half of the transporters.
        $convoy = $convoy->fresh();
        $this->assertSame(500, (int) $convoy->resources->sole()->pivot->quantity);
        $this->assertSame(5, (int) $convoy->units->sole()->pivot->quantity);

        $return = Movement::where('user_id', $this->player->id)->sole();
        $this->assertSame(500, (int) $return->resources->sole()->pivot->quantity);
        $this->assertSame(500, (int) BattleLog::sole()->resources->sole()->pivot->losses);

        // The loot can be raided again, but not by a friend.
        $this->by($this->enemy)->getJson("/api/fleet/{$return->id}")->assertJsonPath('action', 'raid')->assertJsonPath('status', 'hostile');
        $this->by($this->player)->getJson("/api/fleet/{$return->id}")->assertJsonPath('action', 'escort');
    }

    public function testEscort()
    {
        $this->unite($this->enemy, $this->ally);
        $resource = Resource::orderBy('id')->first();
        $convoy = $this->fleet($this->enemy, $this->ally->capital_id, Movement::TYPE_TRANSPORT, [$this->transporter()->id => 10], 8000, [$resource->id => 1000]);

        $this->send($this->ally, $convoy, 100)->assertOk();
        $escort = Movement::where('type', Movement::TYPE_ESCORT)->sole();
        $this->travelTo($escort->ended_at->copy()->addSecond());
        $this->finishAll();
        $this->assertTrue($escort->fresh()->is_joined);

        $this->by($this->player)->getJson("/api/fleet/{$convoy->id}")
            ->assertJsonPath('has_escort', true)->assertJsonPath('escorts', []);
        $response = $this->send($this->player, $convoy, 10);

        if ($response->status() === 200) {
            $this->travelTo(Movement::where('type', Movement::TYPE_INTERCEPT)->sole()->ended_at->copy()->addSecond());
            $this->finishAll();
            $this->assertSame(BattleLog::WINNER_DEFENDER, (int) BattleLog::sole()->winner);
            $this->assertSame(1, Message::where('recipient_id', $this->ally->id)->count());
            $this->assertSame(1000, (int) $convoy->fresh()->resources->sole()->pivot->quantity);
        } else {
            $this->fail('The raiders should reach the convoy.');
        }

        $left = (int) $escort->fresh()->units->sole()->pivot->quantity;
        $this->travelTo($convoy->ended_at->copy()->addSecond());
        $this->finishAll();

        // The escort flies home after the arrival.
        $this->assertNull($escort->fresh());
        $return = Movement::where('user_id', $this->ally->id)->sole();
        $this->travelTo($return->ended_at->copy()->addSecond());
        $this->finishAll();
        $this->assertSame($left, $this->quantity($this->ally));
    }

    public function testTargetIsGone()
    {
        $attack = $this->fleet($this->enemy, $this->player->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 10]);
        $this->send($this->player, $attack, 50)->assertOk();
        $attack->delete();
        $this->travelTo(Movement::sole()->ended_at->copy()->addSecond());
        $this->finishAll();
        $this->assertSame(0, BattleLog::count());
        $this->travelTo(Movement::sole()->ended_at->copy()->addSecond());
        $this->finishAll();
        $this->assertSame(100, $this->quantity($this->player));

        config(['game.convoy.is_enabled' => false]);
        $attack = $this->fleet($this->enemy, $this->player->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 10]);
        $this->send($this->player, $attack, 50)->assertStatus(422)->assertJsonPath('errors.fleet.0', trans('messages.fleet.reason_disabled'));
    }

    public function testTransportWithEscort()
    {
        $this->unite($this->player, $this->ally);
        $resource = $this->player->capital->resource;
        Stock::updateOrCreate(['planet_id' => $this->player->capital_id, 'resource_id' => $resource->id], ['quantity' => 200]);
        Population::updateOrCreate(['planet_id' => $this->player->capital_id, 'unit_id' => $this->transporter()->id], ['quantity' => 5]);

        $url = "/api/movement/transport/{$this->ally->capital_id}";
        $this->by($this->player)->postJson($url, ['quantity' => [$resource->id => 100], 'escort' => [$this->fighter->id => 101]])->assertStatus(400);
        $this->postJson($url, ['quantity' => [$resource->id => 100], 'escort' => [$this->transporter()->id => 1]])->assertStatus(400);
        $this->postJson($url, ['quantity' => [$resource->id => 100], 'escort' => [$this->fighter->id => 40]])->assertOk();

        $movement = Movement::sole();
        $this->assertSame(40, (int) $movement->units->firstWhere('id', $this->fighter->id)->pivot->quantity);
        $this->assertSame(60, $this->quantity($this->player));

        $this->travelTo($movement->ended_at->copy()->addSecond());
        $this->finishAll();
        $this->travelTo(Movement::sole()->ended_at->copy()->addSecond());
        $this->finishAll();
        $this->assertSame(100, $this->quantity($this->player));
    }
}
