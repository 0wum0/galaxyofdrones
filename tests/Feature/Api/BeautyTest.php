<?php

namespace Tests\Feature\Api;

use App\Game\WatchManager;
use App\Models\Message;
use App\Models\News;
use App\Models\PlanetAward;
use App\Models\PlanetHeart;
use App\Models\User;
use Carbon\Carbon;

class BeautyTest extends FleetTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-30 12:00:00', config('game.admin_timezone')));
        User::whereIn('id', [$this->player->id, $this->ally->id, $this->enemy->id])->update(['last_login' => Carbon::now()]);
    }

    protected function give(User $user, $planet)
    {
        return $this->by($user)->postJson("/api/beauty/{$planet->id}");
    }

    public function testHeart()
    {
        $planet = $this->enemy->capital;

        $this->by($this->player)->getJson("/api/planet/{$planet->id}/visit")->assertOk()
            ->assertJsonPath('heart', ['count' => 0, 'is_given' => false, 'is_own' => false, 'left' => 5, 'title' => null]);
        $this->assertSame([$this->enemy->capital_id, $this->ally->capital_id], collect(
            $this->getJson('/api/beauty')->assertOk()->assertJsonPath('left', 5)->assertJsonCount(0, 'planets')->json('discover')
        )->pluck('id')->sortBy(fn ($id) => $id !== $planet->id)->values()->all());

        $this->give($this->player, $planet)->assertOk()->assertJsonPath('count', 1)->assertJsonPath('is_given', true)->assertJsonPath('left', 4);
        $this->give($this->ally, $planet)->assertOk()->assertJsonPath('count', 2);
        $this->by($this->player)->getJson('/api/beauty')->assertOk()
            ->assertJsonPath('planets.0.id', $planet->id)->assertJsonPath('planets.0.hearts', 2)
            ->assertJsonPath('planets.0.is_given', true)->assertJsonCount(1, 'discover');
        $this->by($this->enemy)->getJson('/api/beauty')->assertOk()
            ->assertJsonPath('own.place', 1)->assertJsonPath('own.planets.0.hearts', 2);

        // The second click takes it back.
        $this->give($this->player, $planet)->assertOk()->assertJsonPath('count', 1)->assertJsonPath('is_given', false)->assertJsonPath('left', 5);

        $this->give($this->player, $this->player->capital)->assertStatus(422);

        config(['game.beauty.hearts' => 1]);
        $this->give($this->player, $planet)->assertOk();
        $this->give($this->player, $this->ally->capital)->assertStatus(422);

        // A new week has new hearts, and a new owner starts without any.
        $this->travel(7)->days();
        $this->give($this->player, $this->ally->capital)->assertOk();

        config(['game.beauty.is_enabled' => false]);
        $this->give($this->player, $planet)->assertNotFound();
        $this->getJson("/api/planet/{$planet->id}/visit")->assertOk()->assertJsonPath('heart', null);
    }

    public function testSecondAccount()
    {
        $manager = app(WatchManager::class);
        $manager->trace($this->player, '10.0.0.1', 'Browser');
        $manager->trace($this->enemy, '10.0.0.1', 'Browser');

        $this->give($this->player, $this->enemy->capital)->assertStatus(422);
        $this->assertSame(0, PlanetHeart::count());
    }

    public function testWeek()
    {
        $planet = $this->enemy->capital;
        User::whereIn('id', [$this->ally->id, $this->enemy->id])->update(['solarion' => 0]);

        $this->give($this->player, $this->ally->capital)->assertOk();
        $this->give($this->player, $planet)->assertOk();
        $this->give($this->ally, $planet)->assertOk();

        $this->artisan('beauty:run');
        $this->assertSame(0, PlanetAward::count());

        $this->travelTo(Carbon::parse('2027-01-04 00:01:00', config('game.admin_timezone')));
        $this->artisan('beauty:run');
        $this->artisan('beauty:run');

        $this->assertSame([$planet->id, $this->ally->capital_id], PlanetAward::orderBy('place')->pluck('planet_id')->all());
        $this->assertEquals(10, $this->enemy->fresh()->solarion);
        $this->assertEquals(6, $this->ally->fresh()->solarion);
        $this->assertSame((string) $planet->id, (string) News::where('type', 'beauty')->sole()->data['planet_id']);
        $this->assertStringContainsString($planet->display_name, Message::where('recipient_id', $this->enemy->id)->latest('id')->first()->message);

        $this->by($this->player)->getJson("/api/planet/{$planet->id}/visit")->assertOk()->assertJsonPath('heart.title', 1)->assertJsonPath('heart.count', 0);
        $this->getJson('/api/beauty')->assertOk()
            ->assertJsonPath('history.0.day', '03.01.2027')->assertJsonPath('history.0.planets.0.id', $planet->id);
    }

    public function testConquered()
    {
        $planet = $this->enemy->capital;
        $this->give($this->player, $planet)->assertOk();

        // The hearts belong to the former owner.
        $planet->newQuery()->whereKey($planet->id)->toBase()->update(['user_id' => $this->ally->id]);
        $this->by($this->player)->getJson('/api/beauty')->assertOk()->assertJsonCount(0, 'planets');
    }
}
