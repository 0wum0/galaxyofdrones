<?php

namespace Tests\Feature\Api;

use App\Game\AccountManager;
use App\Game\WearManager;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Population;
use App\Models\PushSubscription;
use App\Models\Shield;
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
        return Planet::factory()->create(['user_id' => $this->player->id, 'x' => 5000, 'y' => 5000]);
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

    public function testSettings()
    {
        $this->actingAs($this->player, 'web')->get('/')->assertOk()->assertSee('wear-setting', false);
        $this->assertFileExists(public_path('images/art/wear.jpg'));
    }
}
