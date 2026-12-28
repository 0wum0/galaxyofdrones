<?php

namespace Tests\Feature\Admin;

use App\Models\Grid;
use App\Models\Planet;
use App\Models\User;
use App\Starmap\Generator;
use Carbon\Carbon;
use Database\Seeders\BuildingsTableSeeder;
use Database\Seeders\ResourcesTableSeeder;
use Database\Seeders\SettingsTableSeeder;
use Database\Seeders\UnitsTableSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

abstract class AdminTestCase extends TestCase
{
    use DatabaseMigrations;

    protected $admin;
    protected $player;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->seed([
            SettingsTableSeeder::class, ResourcesTableSeeder::class, BuildingsTableSeeder::class, UnitsTableSeeder::class,
        ]);

        $this->admin = User::factory()->create(['username' => 'chef']);
        $this->admin->forceFill(['is_admin' => true])->save();
        $this->player = $this->start(User::factory()->create(['username' => 'spieler-zwei']), 1000);

        $this->actingAs($this->admin);
    }

    /**
     * Create a planet with its grids.
     */
    protected function planet($position, $size = Planet::SIZE_SMALL)
    {
        $planet = Planet::factory()->create([
            'user_id' => null, 'resource_id' => 1, 'size' => $size, 'x' => $position, 'y' => $position,
        ]);

        app(Generator::class)->createGrids($planet);

        return $planet;
    }

    /**
     * Start the game like a player.
     */
    protected function start(User $user, $position)
    {
        $planet = $this->planet($position);

        $user->units()->attach([1, 2], ['is_researched' => true, 'quantity' => 0]);
        $user->resources()->attach(1, ['is_researched' => true, 'quantity' => 0]);
        $user->occupy($planet);
        $user->update(['capital_id' => $planet->id, 'current_id' => $planet->id, 'started_at' => Carbon::now()]);

        return $user->fresh();
    }

    protected function grid(User $user, $type)
    {
        return Grid::where('planet_id', $user->capital_id)->where('type', $type)->first();
    }

    /**
     * Send the form like the browser does it: with all shown values.
     */
    protected function submit($section, $id, array $changes)
    {
        // The browser has already shown the errors of the last form.
        session()->forget(['errors', '_old_input']);

        $html = $this->get("/admin/{$section}/{$id}")->assertOk()->getContent();
        $original = $this->original($html);

        $data = array_replace_recursive($original, $changes);
        $data['_original'] = json_encode($original);

        return $this->from("/admin/{$section}/{$id}")->put("/admin/{$section}/{$id}", $data);
    }

    protected function original($html)
    {
        preg_match('/name="_original" value="([^"]*)"/', $html, $match);

        return json_decode(html_entity_decode($match[1], ENT_QUOTES), true);
    }
}
