<?php

namespace Tests\Feature\Api;

use App\Game\DecorManager;
use App\Game\FocusManager;
use App\Game\StateManager;
use App\Game\TechnologyManager;
use App\Models\Building;
use App\Models\Grid;
use App\Models\News;
use App\Models\Skin;
use App\Models\User;
use Illuminate\Support\Facades\Lang;

class PlanetStyleTest extends FleetTestCase
{
    protected $planet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->planet = $this->player->capital;
        $this->player->update(['energy' => 10000000, 'solarion' => 10]);
        $this->by($this->player);
    }

    protected function url($path)
    {
        return "/api/planet/{$this->planet->id}/{$path}";
    }

    protected function build($type)
    {
        $grid = $this->planet->grids()->where('type', Grid::TYPE_PLAIN)->whereNull('building_id')->first();
        $grid->update(['building_id' => Building::where('type', $type)->first()->id, 'level' => 3]);

        return $grid->fresh();
    }

    public function testFocus()
    {
        app(StateManager::class)->syncPlanet($this->planet);
        $capacity = $this->planet->fresh()->capacity;
        $defense = $this->planet->fresh()->defense_bonus;

        $this->getJson($this->url('style'))->assertOk()
            ->assertJsonPath('focus.type', null)
            ->assertJsonPath('focus.cost', 25000)
            ->assertJsonPath('focus.types.0.effects.first', '+25% defense for buildings and drones');

        $this->putJson($this->url('focus/trade'), ['price' => 1])->assertStatus(409);
        $this->putJson($this->url('focus/unknown'), ['price' => 25000])->assertNotFound();

        $energy = $this->player->fresh()->energy;
        $this->putJson($this->url('focus/trade'), ['price' => 25000])->assertOk()->assertJsonPath('focus.type', 'trade');
        $this->assertEqualsWithDelta($energy - 25000, $this->player->fresh()->energy, 2);
        $this->assertEqualsWithDelta($capacity * 1.25, $this->planet->fresh()->capacity, 1);

        // The second tap is free, but another focus has to wait.
        $this->putJson($this->url('focus/trade'), ['price' => 25000])->assertOk();
        $this->assertEqualsWithDelta($energy - 25000, $this->player->fresh()->energy, 2);
        $this->putJson($this->url('focus/fortress'), ['price' => 25000])->assertBadRequest();

        $this->assertStringContainsString('Trade center', News::where('type', 'focus')->sole()->title);

        $this->travel(4)->days();
        $this->putJson($this->url('focus/fortress'), ['price' => 25000])->assertOk();
        $this->assertEqualsWithDelta($capacity, $this->planet->fresh()->capacity, 1);
        $this->assertEqualsWithDelta((1 + $defense) * 1.25 - 1, $this->planet->fresh()->defense_bonus, 0.01);

        $this->getJson("/api/planet/{$this->planet->id}")->assertOk()->assertJsonPath('focus.name', 'Fortress');
        $this->getJson('/api/planet/empire')->assertOk()->assertJsonPath('planets.0.focus.type', 'fortress');
    }

    public function testTradeTime()
    {
        $grid = $this->build(Building::TYPE_TRADER);
        $before = $grid->building->applyModifiers($grid->modifiers())->trade_time_bonus;

        $this->planet->update(['focus' => FocusManager::TRADE]);
        $grid = $grid->fresh();
        $after = $grid->building->applyModifiers($grid->modifiers())->trade_time_bonus;

        $this->assertEqualsWithDelta(1 - (1 - $before) * 0.8, $after, 0.001);
    }

    public function testResearch()
    {
        $saving = fn () => app(TechnologyManager::class)->saving($this->player->fresh(), TechnologyManager::LABORATORY);
        $before = $saving();

        $this->planet->update(['focus' => FocusManager::RESEARCH]);
        $this->assertEqualsWithDelta($before * 0.96, $saving(), 0.0001);

        config(['game.focus.research_limit' => 2]);
        $this->assertEqualsWithDelta($before * 0.98, $saving(), 0.0001);

        config(['game.focus.is_enabled' => false]);
        $this->assertEqualsWithDelta($before, $saving(), 0.0001);
    }

    public function testTeamDecor()
    {
        $user = $this->planet->user;
        $user->forceFill(['role' => User::ROLE_MODERATOR])->save();
        $this->by($user->fresh());

        $this->getJson('/api/planet')->assertOk()
            ->assertJsonPath('decor', ['monument' => 'team-moderator', 'light' => 'team-moderator', 'flag' => 'team-moderator']);
        $this->getJson($this->url('style'))->assertOk()
            ->assertJsonPath('decor.slots.flag.0.type', 'team-moderator')
            ->assertJsonPath('decor.slots.flag.0.is_active', true)
            ->assertJsonPath('decor.slots.light.0.is_owned', true)
            ->assertJsonPath('decor.slots.monument.1.type', "world-{$this->planet->resource_id}");

        // Everything can be changed and comes back.
        $this->putJson($this->url('decor/light'))->assertOk()->assertJsonMissingPath('decor.chosen.light');
        $this->putJson($this->url("decor/monument/world-{$this->planet->resource_id}"))->assertOk()
            ->assertJsonPath('decor.chosen.monument', "world-{$this->planet->resource_id}");
        $this->putJson($this->url('decor/flag/star'))->assertOk()->assertJsonPath('decor.chosen.flag', 'star');
        $this->putJson($this->url('decor/light/team-moderator'))->assertOk()->assertJsonPath('decor.chosen.light', 'team-moderator');
        $this->putJson($this->url('decor/flag/team-moderator'))->assertOk()->assertJsonPath('decor.chosen.flag', 'team-moderator');
        $this->putJson($this->url('decor/flag/team-owner'))->assertNotFound();
        $this->putJson($this->url('decor/flag/none'))->assertNotFound();

        $this->by($this->enemy)->getJson("/api/planet/{$this->planet->id}")->assertOk()->assertJsonPath('decor.flag', 'team-moderator');

        // Nobody keeps them without the role.
        $user->forceFill(['role' => null])->save();
        $this->by($user->fresh())->getJson('/api/planet')->assertOk()
            ->assertJsonPath('decor', ['monument' => "world-{$this->planet->resource_id}"]);
        $this->putJson($this->url('decor/flag/team-moderator'))->assertNotFound();
        $this->postJson($this->url('decor/flag/team-moderator'), ['price' => 0])->assertMethodNotAllowed();
        $this->assertStringNotContainsString('team-', $this->getJson($this->url('style'))->getContent());
    }

    public function testImagesOfTheTeam()
    {
        foreach ([User::RANK_OWNER, User::ROLE_ADMIN, User::ROLE_MODERATOR] as $rank) {
            foreach (['monument', 'flag', 'light', 'glow', 'thumb', 'emblem', 'banner'] as $name) {
                $this->assertFileExists(public_path("images/team/{$name}-{$rank}.webp"));
                // A copy outside of the folder would be packed into the apps.
                $this->assertFileDoesNotExist(public_path("images/{$name}-{$rank}.webp"));
            }

            foreach (array_keys(DecorManager::ITEMS) as $slot) {
                $this->assertTrue(Lang::hasForLocale("messages.decor.names.{$slot}.team-{$rank}", 'pl'));
            }
        }

        // The apps load them from the website.
        $this->assertStringContainsString('(mail|team)', file_get_contents(base_path('ios/Tools/site.py')));
        $this->assertStringContainsString('(mail|team)', file_get_contents(base_path('android/app/build.gradle.kts')));
    }

    public function testDecor()
    {
        $world = "world-{$this->planet->resource_id}";

        $this->getJson($this->url('style'))->assertOk()
            ->assertJsonPath('decor.chosen.monument', $world)
            ->assertJsonPath('decor.slots.monument.0.is_active', true)
            ->assertJsonPath('decor.slots.monument.1.is_owned', true)
            ->assertJsonPath('decor.slots.monument.2.price', 4)
            ->assertJsonPath('decor.slots.monument.7.is_epic', true);
        $this->putJson($this->url("decor/monument/{$world}"))->assertOk()->assertJsonPath('decor.chosen.monument', $world);
        $this->assertNull($this->planet->fresh()->decor);
        $this->putJson($this->url('decor/monument/world-9'))->assertNotFound();

        $this->putJson($this->url('decor/monument/statue'))->assertOk()->assertJsonPath('decor.chosen.monument', 'statue');
        $this->putJson($this->url('decor/monument/obelisk'))->assertForbidden();
        $this->putJson($this->url('decor/monument/unknown'))->assertNotFound();
        $this->putJson($this->url('decor/unknown/statue'))->assertNotFound();

        // The price has to be the one which the player has seen.
        $this->postJson($this->url('decor/monument/obelisk'), ['price' => 1])->assertStatus(409);
        $this->postJson($this->url('decor/monument/statue'), ['price' => 0])->assertNotFound();
        $this->postJson($this->url('decor/monument/obelisk'), ['price' => 4])->assertOk()
            ->assertJsonPath('decor.solarion', 6)
            ->assertJsonPath('decor.chosen.monument', 'obelisk');
        $this->postJson($this->url('decor/monument/obelisk'), ['price' => 4])->assertOk()->assertJsonPath('decor.solarion', 6);
        $this->postJson($this->url('decor/monument/guardian'), ['price' => 12])->assertStatus(402);

        $energy = $this->player->fresh()->energy;
        $this->postJson($this->url('decor/flag/rocket'), ['price' => 50000])->assertOk();
        $this->assertEqualsWithDelta($energy - 50000, $this->player->fresh()->energy, 2);
        $this->assertSame(2, Skin::count());

        $this->putJson($this->url('decor/monument'))->assertOk();
        $this->assertSame(['flag' => 'rocket'], $this->planet->fresh()->decor);
        $this->getJson('/api/planet')->assertOk()->assertJsonPath('decor.monument', $world);
        $this->getJson('/api/planet')->assertOk()->assertJsonPath('decor.flag', 'rocket');

        // Only the bought monument is news, and only once.
        $this->assertStringContainsString('Obelisk', News::where('type', 'monument')->sole()->body);

        // The skins of the player do not change because of it.
        $this->getJson('/api/skin')->assertOk();
    }

    public function testVisitors()
    {
        $this->putJson($this->url('decor/flag/star'))->assertOk();

        $this->by($this->enemy)->getJson("/api/planet/{$this->planet->id}")->assertOk()->assertJsonPath('decor.flag', 'star');
        $this->getJson($this->url('style'))->assertForbidden();
        $this->putJson($this->url('decor/flag'))->assertForbidden();
        $this->putJson($this->url('focus/trade'), ['price' => 25000])->assertForbidden();
        $this->postJson($this->url('decor/flag/rocket'), ['price' => 50000])->assertForbidden();
    }

    public function testNewOwner()
    {
        $this->planet->update(['focus' => FocusManager::TRADE, 'focus_at' => now(), 'decor' => ['flag' => 'star']]);
        $this->planet->fresh()->update(['user_id' => $this->enemy->id]);

        $planet = $this->planet->fresh();
        $this->assertNull($planet->focus);
        $this->assertNull($planet->focus_at);
        $this->assertNull($planet->decor);
    }

    public function testDisabled()
    {
        $this->planet->update(['focus' => FocusManager::TRADE, 'decor' => ['flag' => 'star']]);
        config(['game.focus.is_enabled' => false, 'game.decor.is_enabled' => false]);

        $this->assertNull(FocusManager::of($this->planet->fresh()));
        $this->assertNull(DecorManager::of($this->planet->fresh()));
        $this->getJson($this->url('style'))->assertOk()->assertJsonPath('focus', null)->assertJsonPath('decor', null);
        $this->putJson($this->url('decor/flag/star'))->assertNotFound();
        $this->putJson($this->url('focus/trade'), ['price' => 25000])->assertNotFound();
    }
}
