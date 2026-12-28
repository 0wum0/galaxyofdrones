<?php

namespace Tests\Feature\Api;

use App\Game\AllianceManager;
use App\Game\CompletionManager;
use App\Game\CouncilManager;
use App\Game\DesignManager;
use App\Game\DiscoveryManager;
use App\Game\InvasionManager;
use App\Game\MarketManager;
use App\Game\MegastructureManager;
use App\Game\StorageManager;
use App\Game\TechnologyManager;
use App\Models\Alliance;
use App\Models\AllianceDonation;
use App\Models\BattleLog;
use App\Models\Building;
use App\Models\CouncilSession;
use App\Models\Enemy;
use App\Models\Invasion;
use App\Models\Megastructure;
use App\Models\Message;
use App\Models\Movement;
use App\Models\News;
use App\Models\Planet;
use App\Models\Population;
use App\Models\Resource;
use App\Models\Stock;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class AllianceProjectTest extends AdminTestCase
{
    protected $alliance;

    protected $friend;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->freezeSecond();

        // The other parts of the game must not change the values.
        config(['game.discovery.is_enabled' => false]);

        $this->player->update(['energy' => 1000000, 'last_energy_changed' => now(), 'last_login' => now()]);
        $this->alliance = $this->found($this->player, 'Sternenbund', 'STB');
        $this->friend = $this->start(User::factory()->create(), 5000);
        app(AllianceManager::class)->join($this->friend, $this->alliance);
    }

    protected function found(User $user, $name, $tag)
    {
        $user->update(['energy' => 1000000, 'last_energy_changed' => now()]);

        return app(AllianceManager::class)->create($user, ['name' => $name, 'tag' => $tag, 'is_open' => true]);
    }

    protected function by(User $user)
    {
        Passport::actingAs($user->fresh());

        return $this;
    }

    protected function level($type, $level)
    {
        return Megastructure::updateOrCreate(['alliance_id' => $this->alliance->id, 'type' => $type], ['level' => $level]);
    }

    protected function law($law)
    {
        CouncilSession::query()->delete();

        return CouncilSession::create([
            'laws' => [$law], 'law' => $law, 'voting_ended_at' => now(), 'counted_at' => now(), 'ended_at' => now()->addDay(),
        ]);
    }

    public function testDonations()
    {
        $resource = Resource::orderBy('sort_order')->first();
        app(StorageManager::class)->give($this->player, $resource, 10000000);
        $cost = app(MegastructureManager::class)->cost('gate', 1);

        $this->by($this->player)->getJson('/api/alliance/works')->assertOk()
            ->assertJsonPath('items.0.type', 'gate')
            ->assertJsonPath('items.0.level', 0)
            ->assertJsonPath('items.0.cost', $cost)
            ->assertJsonPath('resources.0.id', $resource->id);

        $this->postJson('/api/alliance/works', ['type' => 'moon', 'energy' => 5])->assertStatus(422);
        $this->postJson('/api/alliance/works', ['type' => 'gate'])->assertStatus(422);
        $this->postJson('/api/alliance/works', ['type' => 'gate', 'energy' => 4000000000])->assertOk();

        // Only the needed part is taken.
        $before = 1000000 - config('game.alliance.cost');
        $this->assertSame($before, (int) $this->player->fresh()->energy + $cost['energy']);
        $structure = Megastructure::sole();
        $this->assertSame([0, $cost['energy'], 0], [$structure->level, $structure->energy, $structure->material]);
        $this->postJson('/api/alliance/works', ['type' => 'gate', 'energy' => 5])->assertStatus(422);

        $this->by($this->friend)->postJson('/api/alliance/works', ['type' => 'gate', 'resource_id' => $resource->id, 'quantity' => 999999999])
            ->assertStatus(422);

        $quantity = (int) ceil($cost['material'] / app(MarketManager::class)->value($resource));
        $this->by($this->player)->postJson('/api/alliance/works', ['type' => 'gate', 'resource_id' => $resource->id, 'quantity' => 9000000])
            ->assertOk()
            ->assertJsonPath('items.0.level', 1)
            ->assertJsonPath('items.0.energy', 0)
            ->assertJsonPath('donations.0.is_own', true);

        $this->assertSame(10000000 - $quantity, (int) $this->player->resources()->where('resource_id', $resource->id)->first()->pivot->quantity);
        $this->assertSame('megastructure', News::orderByDesc('id')->first()->type);
        $this->assertSame([$cost['energy'], $cost['material']], [(int) AllianceDonation::sole()->energy, (int) AllianceDonation::sole()->material]);
        $this->getJson('/api/alliance/message')->assertOk()->assertJsonPath('data.0.event', trans('messages.alliance.event.megastructure', [
            'username' => trans('messages.megastructure.title', ['name' => $structure->name, 'level' => 1]),
        ]));

        $this->level('gate', 5);
        $this->postJson('/api/alliance/works', ['type' => 'gate', 'energy' => 5])->assertStatus(422);

        $this->by($this->start(User::factory()->create(), 9000))->getJson('/api/alliance/works')->assertForbidden();
        $this->postJson('/api/alliance/works', ['type' => 'gate', 'energy' => 5])->assertForbidden();
    }

    public function testMegastructuresWorkForTheAlliance()
    {
        $start = $this->player->fresh()->capital;
        $friend = $this->friend->fresh()->capital;
        $stranger = $this->start(User::factory()->create(), 9000)->capital;
        $time = $start->travelTimeTo($friend);
        $other = $start->travelTimeTo($stranger);
        $this->level('gate', 3);

        $this->assertEqualsWithDelta($time * 0.7, $start->fresh()->travelTimeTo($friend->fresh()), 1);
        $this->assertEquals($other, $start->fresh()->travelTimeTo($stranger->fresh()));

        $unit = fn (User $user) => app(TechnologyManager::class)->tune($user->fresh(), Unit::findByType(Unit::TYPE_TRANSPORTER))->train_time;
        $train = $unit($this->player);
        $this->level('shipyard', 4);
        $this->assertEqualsWithDelta($train * 0.8, $unit($this->player), 1);
        $this->assertEquals($train, $unit($stranger->user));

        // The energy follows the membership.
        $grid = $friend->grids()->whereNull('building_id')->first();
        $grid->update(['building_id' => Building::where('type', Building::TYPE_PRODUCER)->first()->id, 'level' => 5]);
        app(TechnologyManager::class)->sync($this->friend->id);
        $rate = Planet::find($friend->id)->production_rate;
        $this->assertGreaterThan(0, $rate);

        $structure = $this->level('dyson', 5);
        app(MegastructureManager::class)->syncAlliance($this->alliance);
        $this->assertSame((int) round($rate * 1.2), (int) Planet::find($friend->id)->production_rate);

        app(AllianceManager::class)->leave($this->friend->fresh());
        $this->assertSame((int) $rate, (int) Planet::find($friend->id)->production_rate);
        app(AllianceManager::class)->join($this->friend->fresh(), $this->alliance);
        $this->assertSame((int) round($rate * 1.2), (int) Planet::find($friend->id)->production_rate);

        config(['game.megastructure.is_enabled' => false]);
        $this->assertEquals(0, app(MegastructureManager::class)->bonus($this->friend->fresh(), 'dyson'));
        config(['game.megastructure.is_enabled' => true]);

        $this->alliance->fresh()->delete();
        $this->assertSame((int) $rate, (int) Planet::find($friend->id)->production_rate);
        $this->assertNull($structure->fresh());
    }

    public function testCouncil()
    {
        $this->artisan('council:run')->assertSuccessful();
        $session = CouncilSession::sole();
        $this->assertCount(3, array_unique($session->laws));
        [$first, $second] = $session->laws;

        // A small alliance has no seat.
        $loner = $this->start(User::factory()->create(), 9000);
        $this->found($loner, 'Einzelgänger', 'ONE');
        $this->by($loner)->getJson('/api/alliance/council')->assertOk()->assertJsonPath('weight', 0)->assertJsonPath('can_vote', false);
        $this->postJson('/api/alliance/council', ['law' => $first])->assertStatus(422);

        $partner = $this->start(User::factory()->create(), 12000);
        app(AllianceManager::class)->join($partner, $loner->fresh()->alliance);
        $loner->update(['experience' => 1000000]);
        $this->by($partner)->postJson('/api/alliance/council', ['law' => $first])->assertForbidden();
        $this->by($loner)->postJson('/api/alliance/council', ['law' => $second])->assertOk()->assertJsonPath('laws.1.votes', 3);
        $this->postJson('/api/alliance/council', ['law' => 'chaos'])->assertStatus(422);

        $this->by($this->player)->postJson('/api/alliance/council', ['law' => $second])->assertOk()->assertJsonPath('laws.1.votes', 5);
        $this->postJson('/api/alliance/council', ['law' => $first])->assertOk()
            ->assertJsonPath('laws.0.votes', 2)->assertJsonPath('laws.0.is_own', true)->assertJsonPath('laws.0.alliances', ['STB']);

        $this->travel(3)->days();
        $this->artisan('council:run');
        $this->assertSame($second, $session->fresh()->law);
        $this->assertSame('law', News::orderByDesc('id')->first()->type);
        $this->assertGreaterThan(0, app(CouncilManager::class)->bonus($second));
        $this->assertEquals(0, app(CouncilManager::class)->bonus($first));
        $this->getJson('/api/alliance/council')->assertJsonPath('law', $second)->assertJsonPath('is_voting', false);
        $this->postJson('/api/alliance/council', ['law' => $first])->assertStatus(422);
        $this->getJson('/api/task')->assertOk()->assertJsonPath('events.0.name', trans("messages.council.laws.{$second}.name"));

        // The next session starts afterwards, without a vote there is no law.
        $this->travel(5)->days();
        $this->artisan('council:run');
        $this->assertSame(2, CouncilSession::count());
        $this->assertEquals(0, app(CouncilManager::class)->bonus($second));
        $this->assertNotContains($second, CouncilSession::orderByDesc('id')->first()->laws);
        $this->travel(3)->days();
        $this->artisan('council:run');
        $this->assertSame(3, CouncilSession::count());
        $this->assertNull(CouncilSession::find(2)->law);
    }

    public function testLaws()
    {
        $building = Building::first();
        $unit = Unit::findByType(Unit::TYPE_TRANSPORTER);
        $planet = $this->player->fresh()->capital;
        $values = fn () => [
            'trade' => app(MarketManager::class)->fee(),
            'flight' => $unit->speed,
            'build' => $building->construction_time,
            'training' => $unit->train_time,
            'defense' => 1 + app(DiscoveryManager::class)->defenseBonus($planet),
        ];
        $before = $values();

        foreach (['trade' => 0, 'flight' => 1.2, 'build' => 0.85, 'training' => 0.85, 'defense' => 1.2] as $law => $factor) {
            $this->law($law);

            foreach ($values() as $name => $value) {
                $this->assertEqualsWithDelta($before[$name] * ($name === $law ? $factor : 1), $value, 1, "{$law} {$name}");
            }
        }

        $sum = fn () => array_sum(app(DiscoveryManager::class)->debris(100000, 500, 500)->resources);
        config(['game.discovery.is_enabled' => true]);
        $debris = $sum();
        $this->law('salvage');
        $this->assertGreaterThan(0, $debris);
        $this->assertGreaterThan(0, $sum());

        config(['game.council.is_enabled' => false]);
        $this->assertEquals(0, app(CouncilManager::class)->bonus('salvage'));
    }

    public function testMiningLaw()
    {
        $planet = $this->player->fresh()->capital;
        Planet::whereKey($planet->id)->toBase()->update(['mining_rate' => 100, 'capacity' => 100000]);
        $stock = Stock::firstOrCreate(['planet_id' => $planet->id, 'resource_id' => $planet->resource_id], ['quantity' => 10, 'last_quantity_changed' => now()]);
        $stock->update(['quantity' => 10, 'last_quantity_changed' => now()]);
        $quantity = fn () => $stock->fresh()->quantity;
        $start = $quantity();
        $this->travel(1)->hours();
        $normal = $quantity() - $start;
        $this->assertGreaterThan(0, $normal);

        // The law doubles only the time in which it is in force.
        $this->law('mining')->update(['ended_at' => now()->addHour()]);
        $this->travel(2)->hours();
        $this->assertEqualsWithDelta(4 * $normal, $quantity() - $start, 2);

        $version = $planet->fresh()->sync_version;
        $this->artisan('council:run');
        $this->assertGreaterThan($version, $planet->fresh()->sync_version);
    }

    public function testTaxLaw()
    {
        $manager = app(MarketManager::class);
        $fee = $manager->fee();
        $session = $this->law('tax');
        $this->assertEqualsWithDelta($fee + 0.1, $manager->fee(), 0.0001);
        $manager->tax(5000);
        $this->assertSame(500, (int) $session->fresh()->pot);

        $this->friend->update(['last_login' => now()]);
        $energy = $this->friend->fresh()->energy;
        $this->travel(2)->days();
        $messages = Message::count();
        $this->artisan('council:run');
        $this->artisan('council:run');
        $this->assertSame(0, (int) $session->fresh()->pot);
        $this->assertSame($messages + 2, Message::count());
        $this->assertGreaterThanOrEqual($energy + 250, $this->friend->fresh()->energy);
    }

    public function testTruceLaw()
    {
        $council = app(CouncilManager::class);
        $target = $this->start(User::factory()->create(), 9000);
        $target->capital->update(['x' => $council->center() + 500, 'y' => $council->center()]);
        $fighter = Unit::where('type', Unit::TYPE_FIGHTER)->first();
        Population::updateOrCreate(['planet_id' => $this->player->capital_id, 'unit_id' => $fighter->id], ['quantity' => 50]);
        $attack = fn () => $this->by($this->player)->postJson("/api/movement/attack/{$target->capital_id}", ['quantity' => [$fighter->id => 5]]);

        $attack()->assertOk();
        $movement = Movement::sole();
        $law = $this->law('truce');
        $law->update(['ended_at' => now()->addYear()]);
        $attack()->assertForbidden();
        $this->getJson('/api/discovery/core/0')->assertOk()->assertJsonPath('kind', 'core');

        // The fleet on the way turns around.
        $this->travelTo($movement->ended_at->copy()->addSecond());
        app(CompletionManager::class)->finishExpired(100);
        $this->assertSame(0, BattleLog::count());

        $target->capital->update(['x' => 9000, 'y' => 1000]);
        $attack()->assertOk();
    }

    public function testBlueprints()
    {
        config(['game.invasion.blueprint_chance' => 100]);
        $manager = app(DesignManager::class);
        $this->player->update(['experience' => 1000000]);
        $fighter = Unit::where('type', Unit::TYPE_FIGHTER)->first();
        $this->player->units()->syncWithoutDetaching([$fighter->id => ['is_researched' => true, 'quantity' => 0]]);
        $this->by($this->player)->putJson("/api/design/{$fighter->id}", ['modules' => ['claw']])->assertStatus(422);

        foreach (range(1, 3) as $i) {
            $this->assertNotNull($manager->giveBlueprint($this->player));
        }

        $this->assertNull($manager->giveBlueprint($this->player));
        $this->putJson("/api/design/{$fighter->id}", ['modules' => ['claw']])->assertOk();
        $this->assertEqualsWithDelta(1.14, $manager->factors($this->player->fresh())[$fighter->id]['attack'], 0.001);
    }

    public function testInvasion()
    {
        config(['game.invasion.blueprint_chance' => 0]);

        foreach (range(1, 8) as $i) {
            $this->planet(20000 + $i * 300);
        }

        $this->friend->update(['last_login' => now()]);
        $this->artisan('invasion:run')->assertSuccessful();

        $invasion = Invasion::sole();
        $nests = Enemy::where('type', Enemy::TYPE_SWARM)->get();
        $this->assertGreaterThan(1, $nests->count());
        $this->assertSame($nests->count(), $invasion->nest_count);
        $this->assertSame('invasion', News::orderByDesc('id')->first()->type);
        $this->assertSame(1, Message::where('recipient_id', $this->player->id)->count());

        $this->by($this->player)->getJson('/api/enemy')->assertOk()
            ->assertJsonPath('invasion.is_running', true)
            ->assertJsonCount($nests->count(), 'invasion.nests')
            ->assertJsonPath('invasion.nests.0.is_swarm', true)
            ->assertJsonCount(0, 'pirates');
        $this->getJson('/api/task')->assertJsonPath('events.0.id', "invasion-{$invasion->id}");

        // Nests weaken the mines near them.
        $nest = $nests->first();
        $manager = app(InvasionManager::class);
        $planet = new Planet(['x' => $nest->planet->x, 'y' => $nest->planet->y]);
        $this->assertSame(85, $manager->apply($planet, ['mining_rate' => 100])['mining_rate']);
        $far = new Planet(['x' => 100000, 'y' => 100000]);
        $this->assertSame(100, $manager->apply($far, ['mining_rate' => 100])['mining_rate']);

        Enemy::whereKeyNot($nest->id)->delete();
        $invasion->update(['nest_count' => 1]);
        $nest->update(['health' => 1000, 'max_health' => 1000, 'level' => 1]);
        $fighter = Unit::where('type', Unit::TYPE_FIGHTER)->orderByDesc('attack')->first();
        Population::create(['planet_id' => $this->player->capital_id, 'unit_id' => $fighter->id, 'quantity' => 5000]);

        $this->postJson("/api/movement/attack/{$nest->planet_id}", ['quantity' => [$fighter->id => 5000]])->assertOk();
        $movement = Movement::sole();
        $this->travelTo($movement->ended_at->copy()->addSecond());
        app(CompletionManager::class)->finishExpired(100);

        $this->assertNull($nest->fresh());
        $this->assertSame(1, $invasion->fresh()->defeated_count);
        $this->assertSame([1000, $this->alliance->id], [$invasion->scores()->sole()->damage, (int) $invasion->scores()->sole()->alliance_id]);
        $this->getJson('/api/enemy')->assertJsonPath('invasion.alliances.0.tag', 'STB');

        $solarion = $this->player->fresh()->solarion;
        $energy = $this->player->fresh()->energy;
        $this->artisan('invasion:run');
        $this->assertSame(Invasion::STATE_WON, $invasion->fresh()->state);
        $this->assertSame($solarion + 3, $this->player->fresh()->solarion);
        $this->assertEqualsWithDelta($energy + 1000, $this->player->fresh()->energy, 5);
        $this->assertSame('invasion_won', News::orderByDesc('id')->first()->type);
        $this->assertFalse($manager->isInfested($planet->x, $planet->y));
        $this->getJson('/api/enemy')->assertJsonPath('invasion.is_running', false)->assertJsonPath('invasion.is_won', true);

        // The next one comes after the break and wins, because nobody fights.
        $this->artisan('invasion:run');
        $this->assertSame(1, Invasion::count());
        $this->travel(5)->days();
        User::query()->update(['last_login' => now()]);
        $this->artisan('invasion:run');
        $this->assertSame(2, Invasion::count());
        $this->travel(3)->days();
        $this->artisan('enemy:run');
        $this->artisan('invasion:run');
        $this->assertSame(Invasion::STATE_LOST, Invasion::find(2)->state);
        $this->assertSame(0, Enemy::where('type', Enemy::TYPE_SWARM)->count());
        $this->assertSame('invasion_lost', News::orderByDesc('id')->first()->type);
    }

    public function testBotsHelp()
    {
        $bot = $this->friend;
        $bot->update(['is_bot' => true, 'energy' => 100000, 'last_energy_changed' => now()]);
        $structure = $this->level('gate', 0);
        $manager = app(MegastructureManager::class);

        foreach (range(1, 60) as $i) {
            $manager->donateAsBot($bot->fresh());
        }

        // They only help with projects of the players.
        $this->assertSame(0, $structure->fresh()->energy);
        $structure->update(['energy' => 10]);

        for ($i = 0; $i < 300 && $structure->fresh()->energy == 10; $i++) {
            $manager->donateAsBot($bot->fresh());
        }

        $this->assertGreaterThan(10, $structure->fresh()->energy);
        $this->assertNotNull(Alliance::find($this->alliance->id));
    }

    public function testAdmin()
    {
        $this->actingAs($this->admin);
        $this->post('/admin/grossbauten', ['alliance_id' => $this->alliance->id, 'type' => 'dyson', 'level' => 3, 'energy' => 0, 'material' => 0])
            ->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(0.12, app(MegastructureManager::class)->bonus($this->player->fresh(), 'dyson'), 0.0001);

        $this->delete('/admin/grossbauten/'.Megastructure::sole()->id)->assertRedirect();
        $this->assertSame(0, Megastructure::count());

        $this->planet(20000);
        $this->post('/admin/werkzeuge/schwarm')->assertSessionHas('admin_success');
        $this->assertSame(1, Invasion::count());
        $this->delete('/admin/invasionen/1')->assertSessionHas('admin_error');
    }
}
