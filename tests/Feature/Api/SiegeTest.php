<?php

namespace Tests\Feature\Api;

use App\Game\AllianceManager;
use App\Game\CompletionManager;
use App\Game\FairnessManager;
use App\Game\SiegeManager;
use App\Models\BattleLog;
use App\Models\Megastructure;
use App\Models\Message;
use App\Models\Movement;
use App\Models\News;
use App\Models\Planet;
use App\Models\Population;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class SiegeTest extends AdminTestCase
{
    protected $enemy;

    protected $friend;

    protected $fighter;

    protected $structure;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->freezeSecond();
        config(['game.discovery.is_enabled' => false]);

        $this->enemy = $this->start(User::factory()->create(), 3000);
        $this->friend = $this->start(User::factory()->create(), 5000);
        $manager = app(AllianceManager::class);

        foreach ([[$this->player, 'STB'], [$this->enemy, 'BAD']] as [$user, $tag]) {
            $user->update(['energy' => 1000000, 'last_energy_changed' => now(), 'last_login' => now()]);
            $manager->create($user, ['name' => "Allianz {$tag}", 'tag' => $tag, 'is_open' => true]);
        }

        $manager->join($this->friend, $this->player->fresh()->alliance);
        User::query()->update(['protected_until' => null]);

        $this->fighter = Unit::where('type', Unit::TYPE_FIGHTER)->where('attack', 25)->first();

        foreach ([$this->player, $this->enemy, $this->friend] as $user) {
            Population::updateOrCreate(['planet_id' => $user->capital_id, 'unit_id' => $this->fighter->id], ['quantity' => 1000]);
        }

        $this->structure = Megastructure::create(['alliance_id' => $this->player->fresh()->alliance_id, 'type' => 'gate', 'level' => 2]);
        $this->artisan('discovery:run')->assertSuccessful();
        $this->structure->refresh();
    }

    protected function by(User $user)
    {
        Passport::actingAs($user->fresh());

        return $this;
    }

    protected function send(User $user, $quantity)
    {
        return $this->by($user)->postJson("/api/discovery/works/{$this->structure->id}", [
            'planet_id' => $user->capital_id, 'quantity' => [$this->fighter->id => $quantity],
        ]);
    }

    protected function arrive($type)
    {
        $this->travelTo(Movement::where('type', $type)->where('is_joined', false)->max('ended_at'));
        $this->travel(1)->seconds();
        app(CompletionManager::class)->finishExpired(100);
        $this->structure->refresh();
    }

    public function testPlace()
    {
        $capital = $this->player->fresh()->capital;
        $this->assertNotNull($this->structure->x);
        $this->assertLessThan(3000, hypot($this->structure->x - $capital->x, $this->structure->y - $capital->y));
        $this->assertTrue($this->structure->protected_until->isFuture());

        $size = 4000;
        $bounds = implode(',', [max(0, $this->structure->x - $size), max(0, $this->structure->y - $size), $this->structure->x + $size, $this->structure->y + $size]);
        $features = collect($this->by($this->enemy)->getJson("/api/starmap/geo-json/9/{$bounds}")->assertOk()->json('features'));
        $this->assertSame('foreign', $features->first(fn ($feature) => ($feature['properties']['kind'] ?? '') === 'works')['properties']['status']);

        $this->getJson('/api/discovery')->assertOk()->assertJsonPath('works.0.is_own', false);
        $this->getJson("/api/discovery/works/{$this->structure->id}")->assertOk()
            ->assertJsonPath('reason', 'protected')->assertJsonPath('guards', [])->assertJsonPath('health', 100);
        $this->send($this->enemy, 10)->assertStatus(422);

        config(['game.megastructure.has_sieges' => false]);
        $this->getJson("/api/discovery/works/{$this->structure->id}")->assertNotFound();
    }

    public function testGuards()
    {
        $supply = app(FairnessManager::class)->fleetSupply($this->friend->fresh());
        $this->send($this->friend, 100)->assertOk();
        $this->arrive(Movement::TYPE_GUARD);

        $guard = Movement::sole();
        $this->assertTrue($guard->is_joined);
        $this->assertSame($supply, app(FairnessManager::class)->fleetSupply($this->friend->fresh()));
        $this->assertSame(0, $this->friend->fresh()->capital->outgoingMovementCount());
        $this->by($this->player)->getJson("/api/discovery/works/{$this->structure->id}")->assertOk()
            ->assertJsonPath('action', 'guard')->assertJsonPath('guards.0.units.0.quantity', 100);
        $this->getJson('/api/alliance/works')->assertOk()->assertJsonPath('items.0.place.guards', 100);

        // Nobody can call the guards of others back.
        $this->deleteJson("/api/discovery/works/{$this->structure->id}")->assertOk();
        $this->assertSame(Movement::TYPE_GUARD, Movement::sole()->type);
        $this->by($this->friend)->deleteJson("/api/discovery/works/{$this->structure->id}")->assertOk();
        $this->assertSame(Movement::TYPE_SUPPORT, Movement::sole()->type);
        $this->arrive(Movement::TYPE_SUPPORT);
        $this->assertSame($supply, app(FairnessManager::class)->fleetSupply($this->friend->fresh()));

        // Who leaves the alliance also calls the guards back.
        $this->send($this->friend, 100)->assertOk();
        $this->arrive(Movement::TYPE_GUARD);
        app(AllianceManager::class)->leave($this->friend->fresh());
        $this->artisan('discovery:run');
        $this->assertSame(Movement::TYPE_SUPPORT, Movement::sole()->type);
    }

    public function testSiege()
    {
        $this->travel(1)->days();
        $messages = Message::where('recipient_id', $this->player->id)->count();
        $this->send($this->enemy, 1000)->assertOk();
        $this->assertSame($messages + 1, Message::where('recipient_id', $this->player->id)->count());
        $this->assertSame(1, $this->player->fresh()->incomingUserAttackMovementCount());

        $siege = Movement::sole();
        $this->by($this->friend)->getJson("/api/fleet/{$siege->id}")->assertOk()
            ->assertJsonPath('status', 'hostile')->assertJsonPath('action', 'defend')->assertJsonPath('structure', $this->structure->name);
        $this->getJson("/api/discovery/works/{$this->structure->id}")->assertJsonCount(1, 'sieges');

        $energy = $this->enemy->fresh()->energy;
        $this->arrive(Movement::TYPE_SIEGE);
        $this->assertSame([2, 50], [$this->structure->level, $this->structure->current_health]);
        $this->assertTrue($this->structure->protected_until->isFuture());
        $this->assertGreaterThan($energy, $this->enemy->fresh()->energy);
        $this->assertSame(Movement::TYPE_SUPPORT, Movement::sole()->type);

        $battleLog = BattleLog::sole();
        $this->assertSame([BattleLog::TYPE_SIEGE, $this->player->id], [(int) $battleLog->type, (int) $battleLog->defender_id]);
        $this->by($this->player)->getJson('/api/battle-log')->assertOk()->assertJsonPath('data.0.end.name', $battleLog->end_name);
        $this->by($this->enemy)->getJson('/api/battle-log')->assertOk();

        // It repairs itself, the next defeat costs a level.
        $this->travel(10)->hours();
        $this->assertSame(70, $this->structure->fresh()->current_health);
        $this->structure->update(['health' => 40, 'damaged_at' => now()]);
        Population::where('planet_id', $this->enemy->capital_id)->update(['quantity' => 1000]);
        $this->send($this->enemy, 1000)->assertOk();
        $this->arrive(Movement::TYPE_SIEGE);
        $this->assertSame([1, 100], [$this->structure->level, $this->structure->current_health]);
        $this->assertSame('siege', News::orderByDesc('id')->first()->type);
        $this->assertNotEmpty(News::orderByDesc('id')->first()->body);
    }

    public function testGuardsWin()
    {
        $this->travel(1)->days();
        $this->send($this->friend, 1000)->assertOk();
        $this->arrive(Movement::TYPE_GUARD);
        $this->send($this->enemy, 200)->assertOk();
        $this->arrive(Movement::TYPE_SIEGE);

        $this->assertSame(100, $this->structure->current_health);
        $guard = Movement::sole();
        $this->assertSame(Movement::TYPE_GUARD, $guard->type);
        $this->assertLessThan(1000, $guard->units->sum('pivot.quantity'));
        $this->assertGreaterThan(500, $guard->units->sum('pivot.quantity'));
        $this->assertSame(BattleLog::WINNER_DEFENDER, (int) BattleLog::sole()->winner);
    }

    public function testNewcomersAreProtected()
    {
        $this->travel(1)->days();
        $this->enemy->update(['protected_until' => now()->addDay()]);
        $this->send($this->enemy, 10)->assertStatus(422)->assertJsonPath('errors.discovery.0', trans('messages.siege.reason_newcomer_own'));
        $this->enemy->update(['protected_until' => null]);
        User::whereIn('id', [$this->player->id, $this->friend->id])->update(['protected_until' => now()->addDay()]);
        $this->send($this->enemy, 10)->assertStatus(422);
        $this->assertSame(0, Movement::count());
        $this->assertSame(1, app(SiegeManager::class)->structures()->count());
    }
}
