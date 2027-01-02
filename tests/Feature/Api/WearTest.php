<?php

namespace Tests\Feature\Api;

use App\Game\AccountManager;
use App\Game\AllianceManager;
use App\Game\WearManager;
use App\Models\Building;
use App\Models\Grid;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Population;
use App\Models\PushSubscription;
use App\Models\Rescue;
use App\Models\Resource;
use App\Models\Shield;
use App\Models\Stock;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wearable;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class WearTest extends FleetTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    protected function connect(?User $user = null)
    {
        $user ??= $this->player;
        $code = $this->postJson('/api/wear/code', ['name' => 'Pixel Watch'])->assertOk()->json();
        app(WearManager::class)->pair($user, $code['code']);

        return $this->postJson('/api/wear/token', $code)->assertOk()->json('token');
    }

    /**
     * A new request of the watch, without the login of the test.
     */
    protected function watch($token, $method, $path, array $data = [])
    {
        Auth::forgetGuards();

        return $this->json($method, "/api/wear/{$path}", $data, ['Authorization' => "Bearer {$token}"]);
    }

    protected function secondPlanet()
    {
        $planet = Planet::factory()->create(['user_id' => $this->player->id, 'x' => 5000, 'y' => 5000, 'supply' => 5000]);
        Grid::factory()->create(['planet_id' => $planet->id, 'building_id' => null, 'level' => null]);

        return $planet;
    }

    public function testPairing()
    {
        $code = $this->postJson('/api/wear/code', ['name' => 'Pixel Watch'])->assertOk()->json();
        $this->assertSame(6, strlen($code['code']));
        $this->postJson('/api/wear/token', $code)->assertOk()->assertExactJson(['token' => null]);
        $this->postJson('/api/wear/token', ['secret' => 'x'] + $code)->assertStatus(410);
        $this->postJson('/api/wearable', $code)->assertStatus(401);

        $this->by($this->player)->getJson('/api/wearable/code?code=AAAAAA')->assertStatus(422);
        $this->getJson('/api/wearable/code?code='.strtolower($code['code']))->assertOk()->assertExactJson(['name' => 'Pixel Watch']);
        $this->assertSame(0, Wearable::count());
        $this->postJson('/api/wearable', $code)->assertNoContent();
        // Nobody else can take the watch.
        $this->by($this->enemy)->postJson('/api/wearable', $code)->assertStatus(422);

        $token = $this->postJson('/api/wear/token', $code)->assertOk()->json('token');
        $this->postJson('/api/wear/token', $code)->assertStatus(410);
        $wearable = Wearable::sole();
        $this->assertSame($this->player->id, $wearable->user_id);
        $this->assertSame(hash('sha256', $token), $wearable->token_hash);

        $this->watch($token, 'GET', 'state')->assertOk()->assertJsonPath('user.username', $this->player->username);
        $this->watch('wrong', 'GET', 'state')->assertStatus(401);

        // The key opens nothing else.
        Auth::forgetGuards();
        $this->getJson('/api/user', ['Authorization' => "Bearer {$token}"])->assertStatus(401);

        $this->by($this->enemy)->deleteJson("/api/wearable/{$wearable->id}")->assertNotFound();
        $this->by($this->player)->getJson('/api/wearable')->assertOk()->assertJsonPath('devices.0.name', 'Pixel Watch')
            ->assertDontSee($wearable->token_hash);
        $this->deleteJson("/api/wearable/{$wearable->id}")->assertOk()->assertExactJson(['devices' => []]);
        $this->watch($token, 'GET', 'state')->assertStatus(401);
    }

    public function testExpiredCode()
    {
        $code = $this->postJson('/api/wear/code', ['name' => 'Uhr'])->json();
        Carbon::setTestNow(now()->addSeconds(WearManager::CODE_SECONDS + 1));
        $this->by($this->player)->postJson('/api/wearable', $code)->assertStatus(422);
        $this->postJson('/api/wear/token', $code)->assertStatus(410);
    }

    public function testDevices()
    {
        $tokens = [];

        foreach (range(1, WearManager::MAX_DEVICES + 1) as $i) {
            Carbon::setTestNow(now()->addMinute());
            $tokens[] = $this->connect();
        }

        $this->assertSame(WearManager::MAX_DEVICES, Wearable::count());
        $this->watch($tokens[0], 'GET', 'state')->assertStatus(401);
        $this->watch($tokens[1], 'GET', 'state')->assertOk();

        // A blocked player and a new password.
        $this->player->update(['is_enabled' => false]);
        $this->watch($tokens[1], 'GET', 'state')->assertStatus(401);
        $this->player->update(['is_enabled' => true]);
        $this->watch($tokens[1], 'DELETE', 'device')->assertNoContent();
        $this->watch($tokens[1], 'GET', 'state')->assertStatus(401);
        $this->player->update(['password' => bcrypt('neues-passwort')]);
        $this->assertSame(0, Wearable::count());

        $this->connect($this->enemy);
        app(AccountManager::class)->delete($this->enemy->fresh());
        $this->assertSame(0, Wearable::count());
    }

    public function testPush()
    {
        $token = $this->connect();
        $this->watch($token, 'PUT', 'push', [
            'endpoint' => PushTest::ENDPOINT.'9', 'public_key' => PushTest::PUBLIC_KEY, 'auth_token' => PushTest::AUTH_TOKEN, 'types' => ['attack'],
        ])->assertNoContent();
        $this->assertSame($this->player->id, PushSubscription::sole()->user_id);
        Wearable::sole()->delete();
        $this->assertSame(0, PushSubscription::count());
    }

    public function testState()
    {
        $token = $this->connect();
        $this->fleet($this->enemy, $this->player->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 37]);
        $state = $this->watch($token, 'GET', 'state')->assertOk()->json();

        $this->assertSame(40, $state['fleets']['threats'][0]['quantity']);
        $this->assertTrue($state['fleets']['threats'][0]['is_mine']);
        $this->assertSame(1, $state['planets'][0]['threats']);
        $this->assertTrue($state['tasks']['login']['is_claimable']);
        $this->assertNotEmpty($state['officers']['officers']);

        foreach (['user', 'planets', 'progress', 'missions', 'expeditions', 'advices', 'prices', 'push_key'] as $key) {
            $this->assertArrayHasKey($key, $state);
        }

        $this->watch($token, 'POST', 'login')->assertOk();
        $this->assertFalse($this->watch($token, 'GET', 'state')->json('tasks.login.is_claimable'));
        $this->watch($token, 'GET', "planet/{$this->player->capital_id}")->assertOk()->assertJsonStructure(['resources', 'buildings']);
        $this->watch($token, 'GET', "planet/{$this->enemy->capital_id}")->assertForbidden();
        $this->watch($token, 'GET', 'conversation')->assertOk();
        $this->watch($token, 'POST', 'message', ['recipient' => 'anna', 'message' => 'Hallo von der Uhr'])->assertOk();
        $this->watch($token, 'GET', 'conversation/anna')->assertOk()->assertJsonPath('data.0.message', 'Hallo von der Uhr');
    }

    public function testDefend()
    {
        $token = $this->connect();
        $attack = $this->fleet($this->enemy, $this->player->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 10], 90000);
        $path = "threat/{$attack->id}";

        $state = $this->watch($token, 'GET', $path)->assertOk()->json();
        $this->assertSame(100, $state['defend']['ships']);
        $this->assertSame('good', $state['defend']['outlook']);
        $this->assertTrue($state['can_call']);

        $this->watch($token, 'POST', "{$path}/defend")->assertNoContent();
        $intercept = Movement::where('type', Movement::TYPE_INTERCEPT)->sole();
        $this->assertSame([$this->player->id, $attack->id], [$intercept->user_id, $intercept->target_id]);
        $this->assertSame(100, (int) $intercept->units->sum('pivot.quantity'));

        // A second tap sends nothing more.
        $this->watch($token, 'POST', "{$path}/defend")->assertStatus(422);
        $this->assertSame(1, Movement::where('type', Movement::TYPE_INTERCEPT)->count());
        $this->assertSame(100, $this->watch($token, 'GET', $path)->json('flying'));

        // Strangers see nothing of it.
        $this->watch($this->connect($this->ally), 'GET', $path)->assertStatus(422);
    }

    public function testHopelessDefense()
    {
        $token = $this->connect();
        $strong = $this->fleet($this->enemy, $this->player->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 5000], 90000);
        $this->assertSame('bad', $this->watch($token, 'GET', "threat/{$strong->id}")->json('defend.outlook'));

        $near = $this->fleet($this->enemy, $this->player->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 5], 90000);
        Population::where('planet_id', $this->player->capital_id)->delete();
        $this->assertNull($this->watch($token, 'GET', "threat/{$near->id}")->json('defend'));
        $this->watch($token, 'POST', "threat/{$near->id}/defend")->assertStatus(422);
        $this->watch($token, 'POST', "threat/{$near->id}/save")->assertStatus(422);
    }

    public function testSave()
    {
        $token = $this->connect();
        $scout = Unit::findByType(Unit::TYPE_SCOUT);
        Population::updateOrCreate(['planet_id' => $this->player->capital_id, 'unit_id' => $scout->id], ['quantity' => 7]);
        $attack = $this->fleet($this->enemy, $this->player->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 900]);
        $path = "threat/{$attack->id}";

        $this->assertSame([], $this->watch($token, 'GET', $path)->json('save.targets'));
        $this->watch($token, 'POST', "{$path}/save")->assertStatus(422);

        $planet = $this->secondPlanet();
        $state = $this->watch($token, 'GET', $path)->json();
        $this->assertSame([107, $planet->id], [$state['save']['ships'], $state['save']['targets'][0]['id']]);
        $this->watch($token, 'POST', "{$path}/save", ['planet_id' => $this->enemy->capital_id])->assertStatus(422);
        $this->watch($token, 'POST', "{$path}/save")->assertNoContent();

        $flight = Movement::where('user_id', $this->player->id)->sole();
        $this->assertSame([$this->player->capital_id, $planet->id, Movement::TYPE_SUPPORT], [$flight->start_id, $flight->end_id, $flight->type]);
        $this->assertSame(107, (int) $flight->units->sum('pivot.quantity'));
        $this->assertSame(0, (int) Population::where('planet_id', $this->player->capital_id)->sum('quantity'));
        $this->watch($token, 'POST', "{$path}/save")->assertStatus(422);

        // An attacked planet is not safe.
        $this->fleet($this->enemy, $planet->id, Movement::TYPE_ATTACK, [$this->fighter->id => 900]);
        Population::updateOrCreate(['planet_id' => $this->player->capital_id, 'unit_id' => $scout->id], ['quantity' => 7]);
        $this->assertSame([], $this->watch($token, 'GET', $path)->json('save.targets'));
    }

    protected function rescue($supply = 5000)
    {
        $token = $this->connect();
        $freighter = Unit::findByType(Unit::TYPE_TRANSPORTER);
        $freighter->update(['speed' => 1, 'capacity' => 100]);
        Population::updateOrCreate(['planet_id' => $this->player->capital_id, 'unit_id' => $freighter->id], ['quantity' => 3]);
        $this->player->capital->update(['capacity' => 5000]);
        $resource = Resource::firstOrFail();
        Stock::where('planet_id', $this->player->capital_id)->delete();
        Stock::insert(['planet_id' => $this->player->capital_id, 'resource_id' => $resource->id, 'quantity' => 1000, 'last_quantity_changed' => now()]);
        $attack = $this->fleet($this->enemy, $this->player->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 900], 60);
        $refuge = $this->secondPlanet();
        $refuge->update(['capacity' => 250, 'supply' => $supply]);

        // The other storage is smaller than the freighters.
        $supply < 5000 || $this->assertSame(250, $this->watch($token, 'GET', "threat/{$attack->id}")->json('save.targets.0.resources'));
        $this->watch($token, 'POST', "threat/{$attack->id}/save")->assertNoContent();

        return [$token, $refuge, $resource, $attack];
    }

    protected function amount($planetId, $resource)
    {
        return (int) Stock::where('planet_id', $planetId)->where('resource_id', $resource->id)->first()?->getRawOriginal('quantity');
    }

    public function testTurnAround()
    {
        [$token, $refuge, $resource, $attack] = $this->rescue();
        $flight = Movement::where('user_id', $this->player->id)->sole();
        $this->assertSame(250, (int) $flight->resources->sum('pivot.quantity'));
        $this->assertSame(750, $this->amount($this->player->capital_id, $resource));

        // Not while the attack is still coming.
        $id = Rescue::sole()->id;
        $this->assertSame([], $this->watch($token, 'GET', 'state')->assertOk()->json('rescues'));
        $this->watch($token, 'POST', "rescue/{$id}")->assertStatus(422);

        Carbon::setTestNow(now()->addSeconds(100));
        $attack->delete();
        $rescue = $this->watch($token, 'GET', 'state')->assertOk()->json('rescues.0');
        $this->assertSame([$id, 103, true, 100], [$rescue['id'], $rescue['ships'], $rescue['is_flying'], $rescue['seconds']]);
        $this->watch($this->connect($this->enemy), 'POST', "rescue/{$id}")->assertStatus(422);

        $before = $flight->fresh()->position();
        $this->watch($token, 'POST', "rescue/{$id}")->assertNoContent();
        $flight = $flight->fresh();
        $this->assertSame([$refuge->id, $this->player->capital_id, 100], [$flight->start_id, $flight->end_id, $flight->remaining]);
        $this->assertEqualsWithDelta($before[0], $flight->position()[0], 2);
        $this->assertSame(0, Rescue::count());
        $this->watch($token, 'POST', "rescue/{$id}")->assertStatus(422);

        Carbon::setTestNow(now()->addSeconds(101));
        $this->finishAll();
        $this->assertSame(0, Movement::count());
        $units = $this->player->units()->get()->pluck('pivot.quantity', 'id');
        $this->assertSame(100, (int) $units[$this->fighter->id]);
    }

    public function testRefugeWithoutRoom()
    {
        [$token, $refuge, , $attack] = $this->rescue(20);
        $this->assertSame(20, (int) Movement::where('user_id', $this->player->id)->sole()->units->sum(fn ($unit) => $unit->pivot->quantity * $unit->supply));

        // The ships on the way have already taken the places.
        $this->assertSame([], $this->watch($token, 'GET', "threat/{$attack->id}")->json('save.targets'));
        $this->watch($token, 'POST', "threat/{$attack->id}/save")->assertStatus(422);

        Movement::where('user_id', $this->player->id)->update(['ended_at' => now()]);
        Carbon::setTestNow(now()->addSeconds(5));
        $this->finishAll();
        $this->assertSame(20, (int) $refuge->fresh()->used_supply);
    }

    public function testHuntedFleet()
    {
        [$token, , , $attack] = $this->rescue();
        $attack->delete();
        $flight = Movement::where('user_id', $this->player->id)->sole();
        $this->fleet($this->enemy, $this->player->capital_id, Movement::TYPE_INTERCEPT, [$this->fighter->id => 5])->update(['target_id' => $flight->id]);
        $this->watch($token, 'POST', 'rescue/'.Rescue::sole()->id)->assertStatus(422);
        $this->assertSame($this->player->capital_id, $flight->fresh()->start_id);
    }

    public function testComeBack()
    {
        [$token, $refuge, $resource, $attack] = $this->rescue();
        $attack->delete();
        Movement::query()->update(['ended_at' => now()]);
        Carbon::setTestNow(now()->addSeconds(5));
        $this->finishAll();
        $this->assertSame(250, $this->amount($refuge->id, $resource));

        // Some ships are lost and some are new.
        Population::where('planet_id', $refuge->id)->where('unit_id', $this->fighter->id)->update(['quantity' => 40]);
        $rescue = $this->watch($token, 'GET', 'state')->json('rescues.0');
        $this->assertSame([43, false], [$rescue['ships'], $rescue['is_flying']]);

        $this->watch($token, 'POST', "rescue/{$rescue['id']}")->assertNoContent();
        $flight = Movement::sole();
        $this->assertSame([$refuge->id, $this->player->capital_id], [$flight->start_id, $flight->end_id]);
        $this->assertSame([43, 250], [(int) $flight->units->sum('pivot.quantity'), (int) $flight->resources->sum('pivot.quantity')]);
        $this->assertSame(0, $this->amount($refuge->id, $resource));
        $this->assertSame([], $this->watch($token, 'GET', 'state')->assertOk()->json('rescues'));
    }

    public function testShield()
    {
        $token = $this->connect();
        $this->player->update(['solarion' => 0]);
        $this->watch($token, 'POST', "shield/{$this->player->capital_id}")->assertStatus(400);
        $this->player->update(['solarion' => 100]);
        Shield::query()->delete();
        $this->watch($token, 'POST', "shield/{$this->player->capital_id}")->assertOk();
        $this->assertSame(1, Shield::count());
        $this->watch($token, 'POST', "shield/{$this->enemy->capital_id}")->assertForbidden();
    }

    public function testBattles()
    {
        $token = $this->connect();
        $attack = $this->fleet($this->enemy, $this->player->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 5], 90000);
        $attack->update(['ended_at' => now()]);
        Carbon::setTestNow(now()->addSeconds(5));
        $this->finishAll();

        $this->assertSame(1, $this->watch($token, 'GET', 'state')->json('user.battles'));
        $battle = $this->watch($token, 'GET', 'battle')->assertOk()->assertJsonCount(1, 'battles')->json('battles.0');
        $this->assertSame([true, true, false, $this->enemy->username], [$battle['is_new'], $battle['is_won'], $battle['is_attack'], $battle['enemy']]);
        $this->assertSame(100, $battle['own'][0]['quantity']);
        $this->assertSame($battle['foes'][0]['quantity'], $battle['foes'][0]['losses']);
        $this->assertNotEmpty($battle['text']);
        $this->assertSame(0, $this->watch($token, 'GET', 'state')->json('user.battles'));
        $this->assertFalse($this->watch($token, 'GET', 'battle')->json('battles.0.is_new'));
        $this->watch($this->connect($this->ally), 'GET', 'battle')->assertOk()->assertJsonCount(0, 'battles');
    }

    public function testYard()
    {
        $token = $this->connect();
        $this->player->update(['energy' => 1000000]);
        $this->player->units()->syncWithoutDetaching([$this->fighter->id => ['is_researched' => true, 'quantity' => 0]]);
        $building = Building::factory()->create(['type' => Building::TYPE_TRAINER, 'train_time_bonus' => 0]);
        $grid = Grid::factory()->create(['planet_id' => $this->player->capital_id, 'building_id' => $building->id, 'level' => 1, 'x' => 77]);

        $this->watch($token, 'GET', 'yard')->assertOk()->assertJsonPath('yards.0.id', $grid->id)->assertJsonPath('yards.0.remaining', null);
        $yard = $this->watch($token, 'GET', "yard/{$grid->id}")->assertOk()->json();
        $this->assertContains($this->fighter->id, array_column($yard['units'], 'id'));
        $this->watch($token, 'POST', "yard/{$grid->id}/{$this->fighter->id}", ['quantity' => 3])->assertOk();
        $this->watch($token, 'POST', "yard/{$grid->id}/{$this->fighter->id}", ['quantity' => 3])->assertStatus(400);
        $this->watch($token, 'POST', "queue/{$grid->id}/{$this->fighter->id}", ['quantity' => 2])->assertOk();

        $yard = $this->watch($token, 'GET', "yard/{$grid->id}")->json();
        $this->assertSame(1, $yard['queue']);
        $this->assertGreaterThan(0, $yard['remaining']);
        $this->assertStringStartsWith('3 × ', $this->watch($token, 'GET', 'yard')->json('yards.0.text'));
        $this->watch($this->connect($this->enemy), 'GET', "yard/{$grid->id}")->assertForbidden();
    }

    public function testTechnology()
    {
        $token = $this->connect();
        $this->player->update(['energy' => 100000000]);
        $type = $this->watch($token, 'GET', 'technology')->assertOk()->json('technologies.0.type');
        $this->watch($token, 'POST', "technology/{$type}")->assertOk();
        $this->watch($token, 'GET', 'technology')->assertOk()->assertExactJson(['technologies' => []]);
        $this->assertContains($type, array_column($this->watch($token, 'GET', 'state')->json('progress'), 'id'));
    }

    public function testAlliance()
    {
        $token = $this->connect();
        $this->player->update(['alliance_id' => null, 'energy' => 1000000]);
        $this->assertNull($this->watch($token, 'GET', 'state')->json('alliance'));

        $alliance = app(AllianceManager::class)->create($this->player->fresh(), ['name' => 'Uhrmacher', 'tag' => 'UHR', 'description' => null]);
        $other = $this->ally->fresh();
        $other->update(['alliance_id' => $alliance->id, 'alliance_role' => 0]);
        $this->watch($token, 'POST', 'alliance', ['message' => 'Angriff um acht'])->assertOk();
        $this->watch($token, 'GET', 'alliance')->assertOk()->assertJsonPath('data.0.message', 'Angriff um acht')->assertJsonPath('data.0.is_own', true);

        $second = $this->connect($other);
        $this->assertSame(['name' => 'Uhrmacher', 'unread' => 1], $this->watch($second, 'GET', 'state')->json('alliance'));
        $this->watch($second, 'GET', 'alliance')->assertOk();
        $this->assertSame(0, $this->watch($second, 'GET', 'state')->json('alliance.unread'));
    }

    public function testSettings()
    {
        $this->actingAs($this->player, 'web')->get('/')->assertOk()->assertSee('wear-setting', false);
        $this->assertFileExists(public_path('images/art/wear.jpg'));
    }
}
