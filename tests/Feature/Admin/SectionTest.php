<?php

namespace Tests\Feature\Admin;

use App\Admin\Sections;
use App\Game\AllianceManager;
use App\Game\EnemyManager;
use App\Models\AllianceWar;
use App\Models\BattleLog;
use App\Models\BattleShare;
use App\Models\Block;
use App\Models\Building;
use App\Models\ChatMessage;
use App\Models\Construction;
use App\Models\Contract;
use App\Models\CouncilSession;
use App\Models\Expedition;
use App\Models\ExpeditionLog;
use App\Models\GalaxyEvent;
use App\Models\Grid;
use App\Models\HouseAd;
use App\Models\Invasion;
use App\Models\ListeningPost;
use App\Models\MarketOffer;
use App\Models\Megastructure;
use App\Models\Message;
use App\Models\Mission;
use App\Models\MissionLog;
use App\Models\Movement;
use App\Models\News;
use App\Models\Pass;
use App\Models\Planet;
use App\Models\PlanetHeart;
use App\Models\Population;
use App\Models\Purchase;
use App\Models\Referral;
use App\Models\Research;
use App\Models\Season;
use App\Models\Sector;
use App\Models\Shield;
use App\Models\Star;
use App\Models\Stock;
use App\Models\Titan;
use App\Models\Tournament;
use App\Models\Unit;
use App\Models\UnitDesign;
use App\Models\Upgrade;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\UserTechnology;
use App\Models\Wormhole;
use App\Models\Wreck;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;

class SectionTest extends AdminTestCase
{
    public function testAllSectionsAreShown()
    {
        $other = $this->start(User::factory()->create(), 3000);
        $star = Star::factory()->create(['x' => 1, 'y' => 2]);
        $central = $this->grid($this->player, Grid::TYPE_CENTRAL);
        $plain = $this->grid($this->player, Grid::TYPE_PLAIN);
        $time = Carbon::now()->addHour();
        $user = ['user_id' => $this->player->id];

        $log = BattleLog::factory()->create([
            'start_id' => $this->player->capital_id, 'end_id' => $other->capital_id,
            'attacker_id' => $this->player->id, 'defender_id' => $other->id,
        ]);
        $log->attackerUnits()->attach(1, ['owner' => 0, 'quantity' => 1234, 'losses' => 34]);
        $log->resources()->attach(1, ['quantity' => 5, 'losses' => 2]);
        $log->buildings()->attach(1, ['level' => 3, 'losses' => 1]);
        MissionLog::factory()->create($user);
        ExpeditionLog::factory()->create($user + ['star_id' => $star->id]);
        $this->artisan('rank:update');

        $this->player->bookmarks()->create(['star_id' => $star->id, 'name' => 'Ziel']);
        Block::create($user + ['blocked_id' => $other->id]);
        Message::create(['sender_id' => $other->id, 'recipient_id' => $this->player->id, 'message' => 'Hallo <b>']);
        Construction::create(['grid_id' => $plain->id, 'building_id' => 3, 'level' => 1, 'ended_at' => $time]);
        Upgrade::create(['grid_id' => $central->id, 'level' => 2, 'ended_at' => $time]);
        $trainer = $this->grid($other, Grid::TYPE_PLAIN);
        $trainer->update(['building_id' => Building::where('type', Building::TYPE_TRAINER)->value('id'), 'level' => 1]);
        $trainer->training()->create(['unit_id' => 1, 'quantity' => 5, 'ended_at' => $time]);
        Shield::create(['planet_id' => $other->capital_id, 'ended_at' => $time]);
        Population::create(['planet_id' => $other->capital_id, 'unit_id' => 1, 'quantity' => 5]);
        Research::create($user + ['researchable_type' => Unit::class, 'researchable_id' => 3, 'ended_at' => $time]);
        Mission::create($user + ['energy' => 1, 'experience' => 2, 'ended_at' => $time])->resources()->attach(1, ['quantity' => 5]);
        Expedition::create($user + ['star_id' => $star->id, 'solarion' => 1, 'experience' => 2, 'ended_at' => $time])->units()->attach(1, ['quantity' => 5]);
        Movement::create($user + ['start_id' => $this->player->capital_id, 'end_id' => $other->capital_id, 'type' => 0, 'ended_at' => $time])->units()->attach(1, ['quantity' => 5]);

        $this->player->update(['energy' => 9000]);
        app(AllianceManager::class)->create($this->player, ['name' => 'Sternenbund', 'tag' => 'STB', 'is_open' => true]);
        $this->planet(4000);
        app(EnemyManager::class)->summonBoss($this->player->fresh(), 1);
        Contract::create($user + ['type' => 'delivery', 'resource_id' => 1, 'quantity' => 5, 'reward' => 10, 'expires_at' => $time]);
        MarketOffer::create($user + ['resource_id' => 1, 'quantity' => 5, 'price' => 10, 'expires_at' => $time]);
        GalaxyEvent::create(['type' => 'mining', 'bonus' => 50, 'starts_at' => $time, 'ended_at' => $time->copy()->addHour()]);
        Pass::create(['theme' => 'fire', 'price' => 30, 'stage_points' => 350, 'starts_at' => $time, 'ended_at' => $time->copy()->addHour()])
            ->scores()->create(['user_id' => $this->player->id, 'points' => 5]);
        Titan::create(['level' => 1, 'health' => 5, 'max_health' => 10, 'ended_at' => $time])
            ->scores()->create($user + ['damage' => 5]);
        Tournament::create(['type' => 'build', 'starts_at' => $time, 'ended_at' => $time->copy()->addHour()])
            ->scores()->create($user + ['points' => 5, 'place' => 1]);
        Megastructure::create(['alliance_id' => 1, 'type' => 'gate', 'level' => 2, 'energy' => 5]);
        Invasion::create(['ended_at' => $time, 'nest_count' => 2]);
        CouncilSession::create(['laws' => ['trade', 'hunt', 'build'], 'voting_ended_at' => $time, 'ended_at' => $time]);
        UnitDesign::create(['user_id' => $this->player->id, 'unit_id' => 1, 'slot_1' => 'engine']);
        ListeningPost::create([
            'user_id' => $this->player->id, 'planet_id' => 1, 'target_id' => $this->admin->id, 'report_at' => $time, 'expires_at' => $time,
        ]);
        Sector::create(['type' => 'nebula', 'x' => 100, 'y' => 100, 'radius' => 500]);
        Wormhole::create(['x' => 1, 'y' => 2, 'end_x' => 3, 'end_y' => 4, 'ended_at' => $time]);
        Wreck::create($user + ['x' => 5, 'y' => 6, 'resources' => [1 => 7, 2 => 8], 'has_blackbox' => true, 'ended_at' => $time]);
        HouseAd::create(['name' => 'leiu', 'title' => 'Titel', 'text' => 'Text', 'button' => 'Los', 'url' => 'https://example.com/', 'image' => 'banner-shop']);
        News::create(['type' => 'path', 'image' => 'path-trader', 'data' => ['user' => 'X', 'path' => 'Y']]);
        UserAchievement::create($user + ['type' => 'planet', 'tier' => 2]);
        Season::create([
            'number' => 1, 'speed' => 4, 'size' => 10, 'bot_count' => 2, 'hold_time' => 3600,
            'starts_at' => $time, 'artifact_at' => $time, 'ended_at' => $time->copy()->addHour(),
        ])->results()->create($user + ['place' => 1, 'level' => 3, 'planet_count' => 2]);
        UserTechnology::create($user + ['type' => 'mining', 'level' => 2]);
        Purchase::create($user + ['token' => 'a', 'provider' => 'stripe', 'pack' => 'crate', 'solarion' => 62, 'amount' => 999, 'currency' => 'EUR', 'status' => 'paid']);
        Referral::create($user + ['friend_id' => $other->id]);
        ChatMessage::create($user + ['message' => 'Hallo']);
        BattleShare::create(['battle_log_id' => BattleLog::first()->id, 'user_id' => $this->player->id, 'token' => 'abc']);

        PlanetHeart::create($user + ['week' => $time->toDateString(), 'planet_id' => $other->capital_id ?: $this->player->capital_id, 'owner_id' => $other->id]);

        AllianceWar::create([
            'attacker_id' => 1, 'attacker_name' => '[STB] Sternenbund', 'defender_name' => '[ABC] Gegner', 'started_at' => $time, 'ended_at' => $time->copy()->addDay(),
        ]);

        foreach (Sections::all() as $key => $section) {
            $model = $section->query()->first();

            $this->assertNotNull($model, $key);
            $this->get("/admin/{$key}")->assertOk()->assertSee($section->title);
            $this->get("/admin/{$key}?q=1")->assertOk();
            $this->get("/admin/{$key}?q=abc")->assertOk();
            $this->get("/admin/{$key}/suche?q=a")->assertOk();
            $this->get("/admin/{$key}/{$model->id}")->assertOk();
            $this->get("/admin/{$key}/999999")->assertNotFound();
            $this->get("/admin/{$key}/neu")->assertStatus($section->canCreate ? 200 : 404);

            foreach ($section->filters as $name) {
                $this->get("/admin/{$key}?{$name}=1")->assertOk();
            }

            foreach (array_filter($section->columns, 'is_string') as $column) {
                $this->get("/admin/{$key}?sort={$column}&richtung=desc")->assertOk();
            }

            // Nothing is changed if the form is saved without a change.
            if ($section->canEdit) {
                $before = $model->fresh()->getRawOriginal();
                $this->submit($key, $model->id, [])->assertSessionHasNoErrors()->assertRedirect("/admin/{$key}/{$model->id}");
                unset($before['updated_at'], $before['sync_version'], $before['last_energy_changed'], $before['last_quantity_changed']);
                $this->assertEquals($before, array_intersect_key($model->fresh()->getRawOriginal(), $before), $key);
            } else {
                $this->put("/admin/{$key}/{$model->id}")->assertNotFound();
            }

            if (! $section->canDelete) {
                $this->delete("/admin/{$key}/{$model->id}")->assertNotFound();
            }
        }

        $this->get("/admin/kampfberichte/{$log->id}")->assertSee('1.234')->assertSee('davon 34 verloren');
        $this->get('/admin')->assertOk()->assertSee('spieler-zwei');
        $this->get('/admin/nachrichten')->assertDontSee('Hallo <b>', false);
        $this->get('/admin/unbekannt')->assertNotFound();

        // Every kind of activity can be deleted.
        foreach (['bauten', 'ausbauten', 'produktion', 'forschungen', 'flotten', 'missionen', 'expeditionen', 'schilde', 'truppen',
            'lesezeichen', 'blockierungen', 'nachrichten', 'kampfberichte', 'missionsberichte', 'expeditionsberichte', 'sterne'] as $key) {
            $model = Sections::get($key)->query()->first();
            $this->delete("/admin/{$key}/{$model->id}")->assertSessionHas('admin_success')->assertRedirect("/admin/{$key}");
            $this->assertNull($model->fresh(), $key);
        }
    }

    public function testCreateActivities()
    {
        $other = $this->start(User::factory()->create(), 3000);
        $star = Star::factory()->create(['x' => 1, 'y' => 2]);
        $plain = $this->grid($this->player, Grid::TYPE_PLAIN);
        $central = $this->grid($this->player, Grid::TYPE_CENTRAL);
        $time = '2030-06-01T12:00:00';

        $this->post('/admin/bauten', ['grid_id' => $central->id, 'building_id' => 3, 'ended_at' => $time])->assertSessionHasErrors('grid_id');
        $this->post('/admin/bauten', ['grid_id' => $plain->id, 'building_id' => 2, 'ended_at' => $time])->assertSessionHasErrors('building_id');
        $this->post('/admin/bauten', ['grid_id' => $plain->id, 'building_id' => 3, 'ended_at' => $time])->assertSessionHasNoErrors();

        $construction = Construction::first();
        $this->assertSame('2030-06-01 10:00:00', $construction->getRawOriginal('ended_at'));
        $this->post("/admin/bauten/{$construction->id}/abschliessen")->assertRedirect('/admin/bauten');
        $this->assertSame(3, $plain->fresh()->building_id);
        $this->assertNull($construction->fresh());

        $this->post('/admin/ausbauten', ['grid_id' => $central->id, 'ended_at' => $time])->assertSessionHasNoErrors();
        $this->assertSame(2, Upgrade::first()->level);
        $this->post('/admin/ausbauten/'.Upgrade::first()->id.'/abschliessen');
        $this->assertSame(2, $central->fresh()->level);

        $this->post('/admin/produktion', ['grid_id' => $plain->id, 'unit_id' => 1, 'quantity' => 5, 'ended_at' => $time])->assertSessionHasErrors('grid_id');

        $this->post('/admin/forschungen', ['user_id' => $this->player->id, 'researchable' => 'einheit-4', 'ended_at' => $time])->assertSessionHasNoErrors();
        $this->post('/admin/forschungen/'.Research::first()->id.'/abschliessen');
        $this->assertTrue((bool) $this->player->units()->find(4)->pivot->is_researched);

        $this->post('/admin/missionen', [
            'user_id' => $this->player->id, 'energy' => 10, 'experience' => 20, 'ended_at' => $time,
            'resources' => [1 => ['quantity' => '5'], 2 => ['quantity' => '6'], 3 => ['quantity' => '']],
        ])->assertSessionHasNoErrors();
        $this->assertSame([1, 2], Mission::first()->resources()->orderBy('id')->get()->modelKeys());
        $this->assertSame(0, (int) $this->player->resources()->find(2)->pivot->quantity);

        $expedition = ['user_id' => $this->player->id, 'star_id' => $star->id, 'solarion' => 1, 'experience' => 20, 'ended_at' => $time, 'units' => [5 => ['quantity' => '5']]];
        $this->post('/admin/expeditionen', $expedition)->assertSessionHasNoErrors();
        $this->post('/admin/expeditionen', $expedition)->assertSessionHasErrors('star_id');
        $this->assertNotNull($this->player->units()->find(5));

        $movement = ['user_id' => $this->player->id, 'type' => Movement::TYPE_TRANSPORT, 'start_id' => $this->player->capital_id, 'end_id' => $other->capital_id, 'ended_at' => $time];
        $this->post('/admin/flotten', $movement)->assertSessionHasErrors('units');
        $movement['units'] = [1 => ['quantity' => '3']];
        $movement['resources'] = [1 => ['quantity' => '7']];
        $this->post('/admin/flotten', ['type' => Movement::TYPE_TRADE] + $movement)->assertSessionHasErrors('end_id');
        $this->post('/admin/flotten', ['start_id' => $other->capital_id, 'end_id' => $this->player->capital_id] + $movement)->assertSessionHasErrors('start_id');
        $this->post('/admin/flotten', $movement)->assertSessionHasNoErrors();
        $this->post('/admin/flotten/'.Movement::first()->id.'/abschliessen');
        $this->assertGreaterThanOrEqual(7, Stock::where('planet_id', $other->capital_id)->where('resource_id', 1)->first()->quantity);

        $this->post('/admin/nachrichten', ['sender_id' => 1, 'recipient_id' => $this->player->id, 'message' => 'Hallo'])->assertSessionHasNoErrors();
        // The message and the new mission.
        $this->assertSame(2, $this->player->notifications()->count());
        $this->post('/admin/blockierungen', ['user_id' => 1, 'blocked_id' => 1])->assertSessionHasErrors('blocked_id');
        $this->post('/admin/lager', ['planet_id' => $other->capital_id, 'resource_id' => 4, 'quantity' => 9])->assertSessionHasNoErrors();
        $this->post('/admin/lager', ['planet_id' => $other->capital_id, 'resource_id' => 4, 'quantity' => 9])->assertSessionHasErrors('resource_id');
    }

    public function testUsers()
    {
        $data = [
            'username' => 'neuer', 'email' => 'neuer@example.com', 'password' => 'geheim123', 'is_enabled' => '1', 'email_verified_at' => '1',
            'is_notification_enabled' => '1', 'energy' => 500, 'solarion' => 5, 'experience' => 0, 'bounty' => 0,
            'units' => [1 => ['quantity' => '7', 'is_researched' => '0']],
        ];

        $this->post('/admin/spieler', ['password' => ''] + $data)->assertSessionHasErrors('password');
        $this->post('/admin/spieler', ['username' => 'spieler-zwei'] + $data)->assertSessionHasErrors('username');
        $this->post('/admin/spieler', $data)->assertSessionHasNoErrors();

        $user = User::where('username', 'neuer')->first();
        $this->assertTrue(Hash::check('geheim123', $user->password));
        $this->assertNotNull($user->email_verified_at);
        $this->assertFalse((bool) $user->is_admin);

        // The player can still start the game.
        $this->planet(5000);
        $this->actingAs($user)->post('/start')->assertRedirect();
        $user = $user->fresh();
        $this->assertTrue($user->isStarted());
        $this->assertSame(7, (int) $user->units()->find(1)->pivot->quantity);
        $this->assertTrue((bool) $user->units()->find(1)->pivot->is_researched);
        $this->assertGreaterThan(0, $user->production_rate);

        $this->actingAs($this->admin);
        $password = $user->password;
        $this->submit('spieler', $user->id, ['energy' => '1000', 'is_enabled' => '0', 'email_verified_at' => '0'])->assertSessionHasNoErrors();
        $user = $user->fresh();
        $this->assertGreaterThanOrEqual(1000, $user->energy);
        $this->assertFalse((bool) $user->is_enabled);
        $this->assertNull($user->email_verified_at);
        $this->assertSame($password, $user->password);

        $this->submit('spieler', $user->id, ['capital_id' => (string) $this->player->capital_id])->assertSessionHasErrors('capital_id');
        $this->submit('spieler', 1, ['is_enabled' => '0'])->assertSessionHasErrors('is_enabled');
        $this->delete('/admin/spieler/1')->assertSessionHas('admin_error');
        $this->assertNotNull(User::find(1));

        $this->delete("/admin/spieler/{$user->id}")->assertSessionHas('admin_success');
        $this->assertNull($user->fresh());
    }

    /**
     * The game goes on while the form is open.
     */
    public function testUntouchedValuesAreNotOverwritten()
    {
        $original = $this->original($this->get("/admin/spieler/{$this->player->id}")->getContent());

        User::whereKey($this->player->id)->toBase()->update(['solarion' => 777]);

        $this->put("/admin/spieler/{$this->player->id}", ['experience' => '50', '_original' => json_encode($original)] + $original)
            ->assertSessionHasNoErrors();

        $this->assertSame(777, $this->player->fresh()->solarion);
        $this->assertSame(50, $this->player->fresh()->experience);
    }

    public function testBuildings()
    {
        $data = [
            'name' => ['en' => 'Fusion', 'de' => 'Fusionsreaktor'], 'description' => ['en' => '', 'de' => ''],
            'type' => Building::TYPE_PRODUCER, 'parent_id' => 1, 'end_level' => 5,
            'construction_cost' => 100, 'construction_time' => 60, 'construction_experience' => 10, 'production_rate' => 500,
        ];

        $this->post('/admin/gebaeude', ['parent_id' => ''] + $data)->assertSessionHasErrors('parent_id');
        $this->post('/admin/gebaeude', ['type' => Building::TYPE_CENTRAL, 'parent_id' => ''] + $data)->assertSessionHasErrors('type');
        $this->post('/admin/gebaeude', $data)->assertSessionHasNoErrors();

        $building = Building::orderByDesc('id')->first();
        $this->assertSame('Fusionsreaktor', $building->translation('name', 'de'));
        $this->assertSame(1, $building->parent_id);
        $this->assertFalse(Building::isBroken());
        $this->assertTrue(Building::find(1)->descendants()->pluck('id')->contains($building->id));

        $grid = $this->grid($this->player, Grid::TYPE_PLAIN);
        $this->submit('felder', $grid->id, ['building_id' => (string) $building->id, 'level' => '9'])->assertSessionHasErrors('level');
        $this->submit('felder', $grid->id, ['building_id' => (string) $building->id, 'level' => '5'])->assertSessionHasNoErrors();
        $rate = $this->player->fresh()->production_rate;
        $this->assertGreaterThan($this->player->production_rate, $rate);

        // A lower limit also changes the existing buildings.
        $this->submit('gebaeude', $building->id, ['end_level' => '3', 'production_rate' => '50'])->assertSessionHasNoErrors();
        $this->assertSame(3, $grid->fresh()->level);
        $this->assertLessThan($rate, $this->player->fresh()->production_rate);

        $this->delete("/admin/gebaeude/{$building->id}")->assertSessionHas('admin_error');
        $this->submit('felder', $grid->id, ['building_id' => '', 'level' => ''])->assertSessionHasNoErrors();
        $this->delete("/admin/gebaeude/{$building->id}")->assertSessionHas('admin_success');
        $this->assertFalse(Building::isBroken());

        $this->delete('/admin/gebaeude/1')->assertSessionHas('admin_error');
        $child = Building::where('parent_id', 1)->first();
        $this->submit('gebaeude', $child->id, ['parent_id' => (string) $child->id])->assertSessionHasErrors('parent_id');

        $central = $this->grid($this->player, Grid::TYPE_CENTRAL);
        $this->submit('felder', $central->id, ['building_id' => '', 'level' => ''])->assertSessionHasErrors('building_id');
        $this->submit('felder', $central->id, ['building_id' => '3', 'level' => '1'])->assertSessionHasErrors('building_id');
    }

    public function testUnitsAndResources()
    {
        $unit = [
            'name' => ['en' => 'Laser', 'de' => ''], 'type' => Unit::TYPE_FIGHTER, 'sprite_id' => 4, 'is_unlocked' => '0', 'attack' => 5, 'defense' => 5,
            'speed' => 10, 'supply' => 1, 'train_cost' => 5, 'train_time' => 5,
        ];
        $this->post('/admin/einheiten', $unit)->assertSessionHasErrors('research_cost');
        $this->post('/admin/einheiten', ['is_unlocked' => '1'] + $unit)->assertSessionHasNoErrors();

        $model = Unit::orderByDesc('id')->first();
        $this->assertSame(Unit::max('sort_order'), $model->sort_order);
        $this->assertTrue((bool) $this->player->units()->find($model->id)->pivot->is_researched);
        $this->actingAs($this->player)->get('/')->assertSee('"'.$model->id.'":4', false);
        $this->actingAs($this->admin);
        $this->delete("/admin/einheiten/{$model->id}")->assertSessionHas('admin_success');
        $this->delete('/admin/einheiten/'.Unit::where('type', Unit::TYPE_SETTLER)->value('id'))->assertSessionHas('admin_error');

        $this->post('/admin/rohstoffe', [
            'name' => ['en' => 'Gold', 'de' => 'Gold'], 'is_unlocked' => '0', 'frequency' => '0.2', 'efficiency' => '2.5',
            'research_cost' => 1, 'research_time' => 1, 'research_experience' => 1,
        ])->assertSessionHasNoErrors();
        $this->submit('rohstoffe', 1, ['is_unlocked' => '0', 'research_cost' => '1', 'research_time' => '1', 'research_experience' => '1'])->assertSessionHasErrors('is_unlocked');
        $this->delete('/admin/rohstoffe/1')->assertSessionHas('admin_error');
    }

    public function testPlanets()
    {
        $data = ['name' => 'Terra', 'resource_id' => 2, 'size' => Planet::SIZE_MEDIUM, 'x' => 50, 'y' => 60, 'user_id' => $this->player->id];

        $this->post('/admin/planeten', ['x' => 1000, 'y' => 1000] + $data)->assertSessionHasErrors('x');
        $this->post('/admin/planeten', ['user_id' => $this->admin->id] + $data)->assertSessionHasErrors('user_id');
        $this->post('/admin/planeten', $data)->assertSessionHasNoErrors();

        $planet = Planet::where('name', 'Terra')->first();
        $this->assertSame(25, $planet->grids()->count());
        $this->assertSame($this->player->id, $planet->user_id);
        $this->assertSame(1, $planet->grids()->where('type', Grid::TYPE_CENTRAL)->first()->level);
        $this->assertGreaterThan($this->player->production_rate, $this->player->fresh()->production_rate);

        $this->submit('planeten', $this->player->capital_id, ['user_id' => ''])->assertSessionHasErrors('user_id');
        $this->delete("/admin/planeten/{$planet->id}")->assertSessionHas('admin_error');
        $this->submit('planeten', $planet->id, ['user_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($planet->fresh()->user_id);
        $this->assertSame(0, $planet->grids()->whereNotNull('building_id')->count());
        $this->delete("/admin/planeten/{$planet->id}")->assertSessionHas('admin_success');
        $this->assertSame(0, Grid::where('planet_id', $planet->id)->count());
    }
}
