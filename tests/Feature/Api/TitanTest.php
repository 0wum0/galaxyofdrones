<?php

namespace Tests\Feature\Api;

use App\Game\PushManager;
use App\Game\TitanManager;
use App\Models\Enemy;
use App\Models\Message;
use App\Models\Movement;
use App\Models\News;
use App\Models\PushMessage;
use App\Models\Titan;
use App\Models\TitanScore;
use App\Models\User;
use Carbon\Carbon;

class TitanTest extends EnemyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        User::query()->update(['last_login' => now()]);
        config(['game.enemy.is_pirate_enabled' => false]);
    }

    /**
     * Go to a time of the timezone of the players.
     */
    protected function at($time)
    {
        $this->travelTo(Carbon::parse($time, config('game.admin_timezone')));
        User::query()->update(['last_login' => now()]);
    }

    public function testEvening()
    {
        app(PushManager::class)->subscribe($this->player, 'https://example.com/a', 'a', 'b', ['event']);

        // 2027-01-09 is a Saturday.
        $this->at('2027-01-08 19:00');
        $this->artisan('titan:run');
        $this->assertSame(0, Titan::count());
        $this->by($this->player)->getJson('/api/task')->assertJsonMissing(['is_note' => true]);

        $this->at('2027-01-09 19:00');
        $this->by($this->player)->getJson('/api/task')->assertJsonFragment(['is_note' => true, 'is_running' => false]);
        $this->getJson('/api/enemy')->assertOk()->assertJsonPath('titan.is_running', false)->assertJsonPath('titan.seconds', 3600);

        $this->at('2027-01-09 19:35');
        $this->artisan('titan:run');
        $this->artisan('titan:run');
        $this->assertSame(1, PushMessage::where('type', 'event')->count());

        $this->at('2027-01-09 20:00');
        $this->artisan('titan:run');
        $this->artisan('titan:run');

        $titan = Titan::sole();
        $this->assertSame(1, $titan->level);
        $this->assertSame('2027-01-09 21:00:00', $titan->ended_at->toDateTimeString());
        $this->assertSame(2, PushMessage::where('type', 'event')->count());
        $this->assertSame(User::where('is_bot', false)->whereNotNull('started_at')->count(), $titan->rifts()->count());
        $this->assertSame(1, News::where('type', 'titan')->count());

        // Nobody has fought, so it escapes and does not come back on the same evening.
        $this->at('2027-01-09 22:00');
        $this->artisan('titan:run');
        $this->artisan('titan:run');
        $this->assertSame(Titan::STATE_LOST, $titan->fresh()->state);
        $this->assertSame(0, Enemy::count());
        $this->assertSame(1, Titan::count());

        $this->at('2027-01-16 20:05');
        $this->artisan('titan:run');
        $this->assertSame(2, Titan::count());
        $this->assertSame('2027-01-16 21:00:00', Titan::latest('id')->first()->ended_at->toDateTimeString());
    }

    public function testFightTogether()
    {
        $manager = app(TitanManager::class);
        $titan = $manager->start();
        $titan->update(['health' => 1000000, 'max_health' => 1000000]);
        $this->assertNull($manager->start());

        $state = $this->by($this->player)->getJson('/api/enemy')->assertOk()
            ->assertJsonPath('titan.is_running', true)->assertJsonPath('pirates', [])->json('titan');
        $this->assertSame(1000000, $state['rift']['health']);
        $this->assertNull($state['rift']['reward']);

        $own = Enemy::find($state['rift']['id']);
        $other = Enemy::where('user_id', $this->other->id)->sole();

        $this->finish($this->attack($this->player, $own, 100));
        $damage = $titan->scores()->where('user_id', $this->player->id)->value('damage');
        $this->assertGreaterThan(0, $damage);
        $this->assertSame(1000000 - $damage, $titan->fresh()->health);

        // Everybody sees the same strength.
        $this->by($this->other)->getJson('/api/enemy')->assertJsonPath('titan.rift.health', 1000000 - $damage);

        // The last hit is limited to the rest.
        $titan->fresh()->update(['health' => 10]);
        $this->finish($this->attack($this->other, $other, 100));
        $this->assertSame(0, $titan->fresh()->health);
        $this->assertSame(10, TitanScore::where('user_id', $this->other->id)->value('damage'));

        // A late fleet does not lose anything.
        $late = $this->attack($this->player, $own->fresh(), 50);
        $back = $this->finish($late);
        $this->assertEquals(50, $back->units->sum('pivot.quantity'));
        $this->assertSame($damage, $titan->scores()->where('user_id', $this->player->id)->value('damage'));

        TitanScore::where('user_id', $this->player->id)->update(['damage' => 5000]);
        $before = [$this->player->fresh(), $this->other->fresh()];
        $this->artisan('titan:run');
        $this->artisan('titan:run');

        $this->assertSame(Titan::STATE_WON, $titan->fresh()->state);
        $this->assertEquals(20000, $this->player->fresh()->energy - $before[0]->energy);
        $this->assertSame(6, $this->player->fresh()->solarion - $before[0]->solarion);
        // Too little damage is only worth energy.
        $this->assertEquals(40, $this->other->fresh()->energy - $before[1]->energy);
        $this->assertSame(0, $this->other->fresh()->solarion - $before[1]->solarion);
        $this->assertSame(0, Enemy::count());
        $this->assertSame(1, News::where('type', 'titan_won')->count());
        $this->assertStringContainsString('(place 1)', Message::where('recipient_id', $this->player->id)->latest('id')->first()->message);
        $this->by($this->player)->getJson('/api/enemy')->assertJsonPath('titan.last.is_won', true)->assertJsonPath('titan.ranking.0.is_own', true);

        // The next one is stronger.
        $this->travel(1)->minutes();
        $this->assertSame(2, $manager->start()->level);
    }

    public function testNewRift()
    {
        $titan = app(TitanManager::class)->start();
        $enemy = Enemy::where('user_id', $this->player->id)->sole();
        $enemy->delete();

        $this->by($this->player)->getJson('/api/enemy')->assertOk();
        $this->assertSame(1, $titan->rifts()->where('user_id', $this->player->id)->count());
        $this->getJson('/api/enemy')->assertOk();
        $this->assertSame(1, $titan->rifts()->where('user_id', $this->player->id)->count());
        $this->assertSame(0, Movement::count());

        config(['game.titan.is_enabled' => false]);
        $titan->update(['ended_at' => now()]);
        $this->artisan('titan:run');
        $this->getJson('/api/enemy')->assertJsonPath('titan.is_running', false)->assertJsonPath('titan.seconds', null);
    }
}
