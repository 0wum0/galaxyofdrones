<?php

namespace Tests\Feature\Api;

use App\Game\AdviceManager;
use App\Models\Building;
use App\Models\Grid;
use App\Models\Movement;
use App\Models\Resource;
use App\Models\Unit;
use App\Models\Upgrade;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class AdviceTest extends AdminTestCase
{
    protected function advices()
    {
        return collect(app(AdviceManager::class)->state($this->player->fresh()))
            ->keyBy(fn ($advice) => strtok($advice['id'], '-'));
    }

    public function testBuildings()
    {
        Passport::actingAs($this->player);
        $capital = $this->player->capital_id;
        $this->player->update(['energy' => 1000000]);

        $advice = collect($this->getJson('/api/advice')->assertOk()->json())->firstWhere('target.planet_id', $capital);
        $this->assertStringStartsWith('build-', $advice['id']);
        $this->assertStringNotContainsString('messages.', $advice['title'].$advice['text']);
        $this->assertStringNotContainsString(':', $advice['text']);
        $grid = Grid::findOrFail($advice['target']['grid']);
        $this->assertSame($capital, $grid->planet_id);
        $this->assertNull($grid->building_id);

        // Everything is built, so the cheapest building grows.
        $container = Building::where('type', Building::TYPE_CONTAINER)->firstOrFail();
        Grid::where('planet_id', $capital)->whereNull('building_id')->update(['building_id' => $container->id, 'level' => 1]);
        $this->assertSame($capital, $this->advices()['upgrade']['target']['planet_id']);

        // Somebody works there already.
        Upgrade::create(['grid_id' => $grid->id, 'level' => 2, 'ended_at' => now()->addHour()]);
        $this->assertArrayNotHasKey('upgrade', $this->advices());
    }

    public function testStorage()
    {
        $capital = $this->player->capital;
        [$first, $second] = Grid::where('planet_id', $capital->id)->where('type', Grid::TYPE_PLAIN)->whereNull('building_id')->take(2)->get()->all();
        $first->update(['building_id' => Building::where('type', Building::TYPE_CONTAINER)->value('id'), 'level' => 1]);
        $stock = $capital->stocks()->updateOrCreate(['resource_id' => Resource::value('id')], ['quantity' => 0, 'last_quantity_changed' => now()]);
        $fill = fn () => DB::table('stocks')->where('id', $stock->id)->update(['quantity' => 10000000]);

        $this->assertArrayNotHasKey('full', $this->advices());
        $fill();

        $this->assertSame($first->id, $this->advices()['full']['target']['grid']);

        // To transmute is better than to build.
        $second->update(['building_id' => Building::where('type', Building::TYPE_PRODUCER)->value('id'), 'level' => 1]);
        $fill();
        $this->assertSame($second->id, $this->advices()['full']['target']['grid']);
    }

    public function testWindows()
    {
        $this->player->update(['energy' => 0]);
        $advices = $this->advices();
        $this->assertSame('alliance-click', $advices['alliance']['target']['event']);
        $this->assertArrayNotHasKey('technology', $advices);
        $this->assertArrayNotHasKey('threat', $advices);

        $enemy = User::where('id', '!=', $this->player->id)->first() ?? $this->user();
        Movement::create(['start_id' => $this->planet(2000)->id, 'end_id' => $this->player->capital_id, 'user_id' => $enemy->id, 'type' => Movement::TYPE_ATTACK, 'ended_at' => now()->addHour()]);
        $this->player->update(['energy' => 10000000]);
        $advices = $this->advices();
        $this->assertSame('threat', $advices->keys()->first());
        $this->assertLessThanOrEqual(AdviceManager::LIMIT, $advices->count());
        $this->assertSame('technology', $advices['technology']['target']['value']);

        $this->player->update(['vacation_started_at' => now(), 'vacation_until' => now()->addDay()]);
        $this->assertEmpty($this->advices());
    }

    /**
     * All texts exist and are complete.
     */
    public function testTexts()
    {
        foreach (['en', 'de'] as $locale) {
            $types = trans('messages.advice.types', [], $locale);

            foreach (array_keys(AdviceManager::IMAGES) as $key) {
                $this->assertArrayHasKey($key, $types);
                $this->assertFileExists(public_path('images/art/'.AdviceManager::IMAGES[$key].'.jpg'));
            }
        }
    }
}
