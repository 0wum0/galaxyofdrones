<?php

namespace Tests\Feature\Api;

use App\Game\EnemyManager;
use App\Models\AllianceTransfer;
use App\Models\BattleLog;
use App\Models\Friendship;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Population;
use App\Models\Stock;
use App\Models\User;
use Carbon\Carbon;

/**
 * Friends help each other like the members of an alliance.
 */
class GroupTest extends FleetTestCase
{
    protected $friendship;

    protected function setUp(): void
    {
        parent::setUp();

        $this->friendship = Friendship::create(['user_id' => $this->ally->id, 'friend_id' => $this->player->id, 'accepted_at' => Carbon::now()]);

        // Nobody is protected and nobody has other ships.
        User::query()->update(['started_at' => now()->subYear(), 'protected_until' => null, 'experience' => 100000]);
        config(['game.fairness.protection_days' => 0, 'game.fairness.level_ratio' => 0]);
    }

    protected function defend($quantity)
    {
        Planet::whereKey($this->enemy->capital_id)->first()->grids()->update(['building_id' => null, 'level' => null]);
        Population::where('planet_id', $this->enemy->capital_id)->where('unit_id', $this->fighter->id)->update(['quantity' => $quantity]);
    }

    protected function attack($quantity, $seconds = 50000)
    {
        return $this->fleet($this->ally, $this->enemy->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => $quantity], $seconds);
    }

    public function testFriendsWinTogether()
    {
        // The defense is a bit stronger than one of the fleets.
        $this->defend((int) ceil($this->fighter->attack * 130 / $this->fighter->defense));
        $stock = Stock::firstWhere('planet_id', $this->enemy->capital_id);
        $stock->update(['quantity' => 1000000, 'last_quantity_changed' => now()]);
        $attack = $this->attack(100);

        $this->by($this->player)->getJson("/api/fleet/{$attack->id}")->assertOk()
            ->assertJsonPath('status', 'ally')->assertJsonPath('action', 'join')->assertJsonPath('quantity', 100);
        $this->send($this->player, $attack, 60)->assertOk();
        $this->assertSame(1, Message::where('recipient_id', $this->ally->id)->count());

        $partner = Movement::where('type', Movement::TYPE_JOIN)->sole();
        $this->assertEquals($attack->fresh()->ended_at, $partner->ended_at);
        $this->assertSame(40, $this->quantity($this->player));
        $this->getJson("/api/fleet/{$attack->id}")->assertJsonCount(1, 'partners')->assertJsonPath('partner_count', 1);

        // The defender sees that there is more than one fleet.
        $this->by($this->enemy)->getJson("/api/fleet/{$attack->id}")->assertJsonPath('partner_count', 1)->assertJsonCount(0, 'partners');

        $this->travelTo($attack->ended_at->copy()->addSecond());
        $this->finishAll();

        $log = BattleLog::sole();
        $this->assertSame(BattleLog::WINNER_ATTACKER, $log->winner);
        $this->assertEquals(160, $log->attackerUnits()->sum('quantity'));
        $this->assertSame([$this->player->id, $this->ally->id], Movement::orderBy('user_id')->pluck('user_id')->all());

        // Both bring home the own ships and the own part of the loot.
        $losses = $log->attackerUnits()->sum('losses');
        $this->assertGreaterThan(0, $losses);
        $this->assertEquals(160 - $losses, Movement::with('units')->get()->sum(fn ($item) => $item->units->sum('pivot.quantity')));
        $loot = Movement::with('resources')->orderBy('user_id')->get()->map(fn ($item) => $item->resources->sum('pivot.quantity'));
        $this->assertGreaterThan(0, $loot[0]);
        $this->assertGreaterThan($loot[0], $loot[1]);
        $this->assertEquals($log->resources()->sum('losses'), $loot->sum());

        $this->travel(2)->days();
        $this->finishAll();
        $this->assertSame(0, Movement::count());
        $this->assertGreaterThan(40, $this->quantity($this->player));
        $this->assertLessThan(100, $this->quantity($this->player));
    }

    /**
     * The loot is also divided between more than two fleets.
     */
    public function testManyFleets()
    {
        $this->defend(1);
        Stock::firstWhere('planet_id', $this->enemy->capital_id)->update(['quantity' => 1000000, 'last_quantity_changed' => now()]);
        $attack = $this->attack(50);

        foreach ([20, 30, 10] as $quantity) {
            $this->send($this->player, $attack, $quantity)->assertOk();
        }

        $this->travelTo($attack->ended_at->copy()->addSecond());
        $this->finishAll();

        $log = BattleLog::sole();
        $loot = Movement::with('resources')->orderBy('id')->get()->map(fn ($item) => $item->resources->sum('pivot.quantity'));
        $this->assertCount(4, $loot);
        $this->assertGreaterThan(0, $loot->min());
        $this->assertEquals($log->resources()->sum('losses'), $loot->sum());
    }

    public function testAttackWaits()
    {
        $planet = Planet::find($this->player->capital_id);
        $needed = (int) round(Planet::find($this->enemy->capital_id)->travelTimeTo($planet) / $this->fighter->speed);
        config(['game.group.wait' => 100]);

        $this->send($this->player, $this->attack(10, $needed - 200), 10)->assertStatus(422)->assertJsonPath('errors.fleet.0', trans('messages.fleet.too_late'));

        $attack = $this->attack(10, $needed - 60);
        $this->send($this->player, $attack, 10)->assertOk();
        $this->assertSame(60, $attack->fresh()->waited);
        $this->assertSame(2, Movement::where('ended_at', now()->addSeconds($needed))->count());

        config(['game.group.limit' => 1]);
        $this->send($this->player, $attack, 10)->assertStatus(422)->assertJsonPath('errors.fleet.0', trans('messages.fleet.group_full'));
    }

    public function testWhoCanJoin()
    {
        $attack = $this->attack(10);

        // Strangers and the defender can not.
        $this->send($this->enemy, $attack, 10)->assertOk();
        $this->assertSame(0, Movement::where('type', Movement::TYPE_JOIN)->count());

        // Nobody fights against a friend.
        $friendship = Friendship::create(['user_id' => $this->enemy->id, 'friend_id' => $this->player->id, 'accepted_at' => Carbon::now()]);
        $this->send($this->player, $attack, 10)->assertStatus(422)->assertJsonPath('errors.fleet.0', trans('messages.fleet.reason_friend'));
        $this->by($this->player)->postJson(route('api_movement_attack_store', $this->enemy->capital_id), ['quantity' => [$this->fighter->id => 1]])->assertForbidden();
        $friendship->delete();

        config(['game.friend.can_help' => false]);
        $this->assertSame('neutral', $this->relation($this->player, $attack));
        $this->send($this->player, $attack, 10)->assertStatus(422);
        config(['game.friend.can_help' => true, 'game.group.is_enabled' => false]);
        $this->send($this->player, $attack, 10)->assertStatus(422);
    }

    public function testGroupTurnsAround()
    {
        $attack = $this->attack(10);
        $this->send($this->player, $attack, 10)->assertOk();
        $this->send($this->ally, $attack, 5)->assertOk();

        // The leader does not exist anymore.
        $attack->delete();
        $this->travelTo($attack->ended_at->copy()->addSecond());
        $this->finishAll();
        $this->assertSame(0, BattleLog::count());
        $this->assertSame(2, Movement::where('type', Movement::TYPE_SUPPORT)->count());

        $this->travel(2)->days();
        $this->finishAll();
        $this->assertSame(100, $this->quantity($this->player));
        $this->assertSame(100, $this->quantity($this->ally));

        // The defender is a friend of one of them when they arrive.
        $this->defend(0);
        $attack = $this->attack(10);
        $this->send($this->player, $attack, 10)->assertOk();
        Friendship::create(['user_id' => $this->enemy->id, 'friend_id' => $this->player->id, 'accepted_at' => Carbon::now()]);
        $this->travelTo($attack->ended_at->copy()->addSecond());
        $this->finishAll();
        $this->assertEquals(10, BattleLog::sole()->attackerUnits()->sum('quantity'));
        $this->travel(2)->days();
        $this->finishAll();
        $this->assertSame(100, $this->quantity($this->player));
    }

    public function testOverviewAndHelp()
    {
        config(['game.sensor.is_enabled' => true, 'game.sensor.base_range' => 0]);
        $threat = $this->fleet($this->enemy, $this->player->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 33]);
        $own = $this->fleet($this->player, $this->enemy->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 5]);

        $data = $this->by($this->player)->getJson(route('api_fleet'))->assertOk();
        $data->assertJsonPath('threats.0.id', $threat->id)->assertJsonPath('threats.0.is_mine', true)->assertJsonPath('threats.0.quantity', 30)
            ->assertJsonPath('threats.0.units', [])->assertJsonPath('own.0.id', $own->id)->assertJsonPath('own.0.quantity', 5)->assertJsonCount(0, 'friends');
        $this->getJson(route('api_sync'))->assertJsonPath('fleets', ['own' => 1, 'threats' => 1]);

        // Only the attacked player can call for help, and only once.
        $this->by($this->ally)->postJson(route('api_fleet_call', $threat->id))->assertNotFound();
        $this->by($this->player)->postJson(route('api_fleet_call', $threat->id))->assertOk();
        $this->postJson(route('api_fleet_call', $threat->id))->assertStatus(422);
        $this->assertSame(1, Message::where('recipient_id', $this->ally->id)->count());

        $data = $this->by($this->ally)->getJson(route('api_fleet'))->assertOk();
        $data->assertJsonPath('threats.0.is_mine', false)->assertJsonPath('threats.0.guard.id', $this->player->capital_id)
            ->assertJsonPath('threats.0.action', 'defend')->assertJsonPath('friends.0.id', $own->id)->assertJsonPath('friends.0.action', 'join');

        // The friend sends ships which stay there.
        $this->getJson(route('api_fleet_hangars', $this->player->capital_id))->assertOk()->assertJsonCount(1, 'planets');
        $this->postJson(route('api_fleet_guard', $this->player->capital_id), ['planet_id' => $this->ally->capital_id, 'quantity' => [$this->fighter->id => 20]])->assertOk();
        $this->travelTo(Movement::where('type', Movement::TYPE_STATION)->sole()->ended_at->copy()->addSecond());
        $this->finishAll();
        $guard = Movement::where('type', Movement::TYPE_STATION)->sole();
        $this->assertTrue($guard->is_joined);
        $this->by($this->ally)->getJson(route('api_friend_planets'))->assertOk()
            ->assertJsonPath('members.0.username', $this->player->username)->assertJsonPath('members.0.planets.0.fleets.0.id', $guard->id);
        $this->deleteJson(route('api_fleet_recall', $guard->id))->assertOk()->assertJsonPath('own.0.is_return', true);

        // A stranger can not send anything.
        $this->friendship->delete();
        $this->postJson(route('api_fleet_guard', $this->player->capital_id), ['planet_id' => $this->ally->capital_id, 'quantity' => [$this->fighter->id => 1]])->assertNotFound();
        $this->getJson(route('api_fleet'))->assertJsonCount(0, 'threats')->assertJsonCount(0, 'friends');
    }

    public function testGoodsForFriendsAreWatched()
    {
        $this->by($this->player)->postJson(route('api_movement_support_store', $this->ally->capital_id), ['quantity' => [$this->fighter->id => 3]])->assertOk();

        $this->assertNull(AllianceTransfer::sole()->alliance_id);
    }

    public function testPiratesTogether()
    {
        $this->planet(1300);
        $enemy = app(EnemyManager::class)->spawnPirate($this->player->fresh());
        $enemy->update(['expires_at' => now()->addDays(3), 'experience' => 1000, 'health' => $this->fighter->attack * 90, 'max_health' => $this->fighter->attack * 90]);
        $attack = $this->fleet($this->ally, $enemy->planet_id, Movement::TYPE_ATTACK, [$this->fighter->id => 60], 50000);
        $attack->update(['enemy_id' => $enemy->id]);
        $this->send($this->player, $attack, 40)->assertOk();
        $this->travelTo($attack->ended_at->copy()->addSecond());
        $this->finishAll();

        // Alone nobody of them had won.
        $this->assertSame(BattleLog::WINNER_ATTACKER, BattleLog::sole()->winner);
        $this->assertNull($enemy->fresh());
        $this->assertSame(2, Movement::where('type', Movement::TYPE_SUPPORT)->count());
        $this->assertGreaterThan(0, $this->player->fresh()->experience - 100000);
        $this->assertGreaterThan($this->player->fresh()->experience, $this->ally->fresh()->experience);
    }

    public function testFleetsFromFarAway()
    {
        $this->attack(10);
        $this->fleet($this->enemy, $this->start(User::factory()->create(), 9000)->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 5]);

        // Only the fleet of the friend is important enough.
        $features = $this->by($this->player)->getJson(route('api_starmap_geo_json', [3, '0,0,99999,99999']))->assertOk()->json('features');
        $this->assertSame(['anna'], array_column(array_column($features, 'properties'), 'username'));
    }
}
