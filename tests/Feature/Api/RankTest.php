<?php

namespace Tests\Feature\Api;

use App\Models\Rank;
use App\Models\RankDay;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Passport\Passport;
use Tests\TestCase;

class RankTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create([
            'started_at' => Carbon::now(),
        ]);

        Passport::actingAs($user);
    }

    public function testPve()
    {
        $user = auth()->user();

        $rank = Rank::factory()->create([
            'user_id' => $user->id,
        ]);

        $this->getJson('/api/rank/pve')->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    [
                        'id',
                        'username',
                        'experience',
                        'mission_count',
                        'expedition_count',
                        'planet_count',
                        'winning_battle_count',
                        'losing_battle_count',
                    ],
                ],
            ])->assertJson([
                'data' => [
                    [
                        'id' => $rank->id,
                        'username' => $user->username,
                        'experience' => $user->experience,
                        'mission_count' => $rank->mission_count,
                        'expedition_count' => $rank->expedition_count,
                        'planet_count' => $rank->planet_count,
                        'winning_battle_count' => $rank->winning_battle_count,
                        'losing_battle_count' => $rank->losing_battle_count,
                    ],
                ],
            ]);
    }

    public function testPlacesAndOnline()
    {
        $user = auth()->user();
        $user->update(['experience' => 50]);

        $first = User::factory()->create(['started_at' => Carbon::now(), 'experience' => 900, 'seen_at' => Carbon::now()]);
        $second = User::factory()->create(['started_at' => Carbon::now(), 'experience' => 500, 'seen_at' => Carbon::now(), 'is_online_visible' => false]);

        foreach ([$user, $first, $second] as $player) {
            Rank::factory()->create(['user_id' => $player->id]);
        }

        RankDay::create(['user_id' => $user->id, 'day' => Carbon::now()->subDays(2)->toDateString(), 'pve' => 5]);

        $this->getJson('/api/rank/pve')->assertOk()
            ->assertJsonPath('data.0.username', $first->username)
            ->assertJsonPath('data.0.is_online', true)
            ->assertJsonPath('data.1.is_online', false)
            ->assertJsonPath('data.2.place', 3)
            ->assertJsonPath('me.place', 3)
            ->assertJsonPath('me.before', 5)
            ->assertJsonPath('best', 900)
            ->assertJsonPath('online_count', 1);

        // Who does not want to be seen is not in the list.
        $this->getJson('/api/rank/online')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.username', $first->username)
            ->assertJsonPath('me', null);

        $this->getJson('/api/rank/geheim')->assertNotFound();
        $this->getJson("/api/user/{$first->username}")->assertJsonPath('is_online', true)->assertJsonPath('places.pve', 1);
        $this->getJson("/api/user/{$second->username}")->assertJsonPath('is_online', false);
    }

    public function testDays()
    {
        $user = auth()->user();
        RankDay::create(['user_id' => $user->id, 'day' => Carbon::now()->subDays(200)->toDateString()]);

        // The day is written once, however often the places are counted.
        $this->artisan('rank:update')->assertSuccessful();
        $user->update(['experience' => 70]);
        $this->artisan('rank:update')->assertSuccessful();

        $this->assertSame(1, RankDay::count());
        $this->assertSame(70, RankDay::first()->experience);
        $this->assertSame(1, RankDay::first()->pve);
        $this->getJson("/api/user/{$user->username}")->assertJsonCount(1, 'history')->assertJsonPath('history.0.place', 1)
            ->assertJsonCount(14, 'battles')->assertJsonPath('own_strengths', null);
    }

    public function testPvp()
    {
        $user = auth()->user();

        $rank = Rank::factory()->create([
            'user_id' => $user->id,
        ]);

        $this->getJson('/api/rank/pvp')->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    [
                        'id',
                        'username',
                        'experience',
                        'mission_count',
                        'expedition_count',
                        'planet_count',
                        'winning_battle_count',
                        'losing_battle_count',
                    ],
                ],
            ])->assertJson([
                'data' => [
                    [
                        'id' => $rank->id,
                        'username' => $user->username,
                        'experience' => $user->experience,
                        'mission_count' => $rank->mission_count,
                        'expedition_count' => $rank->expedition_count,
                        'planet_count' => $rank->planet_count,
                        'winning_battle_count' => $rank->winning_battle_count,
                        'losing_battle_count' => $rank->losing_battle_count,
                    ],
                ],
            ]);
    }
}
