<?php

namespace Tests\Feature\Api;

use App\Game\AccountManager;
use App\Game\ReferralManager;
use App\Models\Message;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class ReferralTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
    }

    protected function register($username = 'freund')
    {
        return $this->post(route('register'), [
            'username' => $username,
            'email' => "{$username}@example.com",
            'password' => 'geheim123',
            'password_confirmation' => 'geheim123',
        ]);
    }

    protected function friend()
    {
        $friend = $this->start(User::factory()->create(['username' => 'freund', 'experience' => 0]), 3000);
        app(ReferralManager::class)->register($friend, $this->player);

        return $friend->fresh();
    }

    public function testInvitationGivesTheGift()
    {
        $this->get(route('invite', $this->player->username))
            ->assertOk()
            ->assertSee(trans('messages.referral.invited', ['name' => $this->player->username]))
            ->assertSee('og:title', false);

        // The player can look at another page before.
        $this->get(route('login'))->assertOk();
        $this->get(route('register'))->assertSee($this->player->username);

        // An error does not lose the invitation.
        $this->register('x')->assertSessionHasErrors('username');
        $this->register()->assertRedirect(route('home'));

        $friend = User::where('username', 'freund')->firstOrFail();

        $this->assertSame(config('game.user.start_energy') + 1000, (int) $friend->energy);
        $this->assertSame(config('game.user.start_solarion') + 2, (int) $friend->solarion);
        $this->assertDatabaseHas('referrals', ['user_id' => $this->player->id, 'friend_id' => $friend->id, 'claimed' => 0]);
    }

    public function testFriendStartsNearThePlayer()
    {
        foreach ([40000, 50000, 60000, 70000, 80000] as $position) {
            $this->planet($position);
        }

        $near = $this->planet(3000);

        $friend = User::factory()->create(['started_at' => null]);
        app(ReferralManager::class)->register($friend, $this->player);

        $this->actingAs($friend)->post('/start')->assertRedirect(route('home'));
        $this->assertSame($near->id, (int) $friend->fresh()->capital_id);
    }

    public function testInvitationIsIgnored()
    {
        $this->get('/einladung/niemand')->assertRedirect(route('register'));

        $bot = $this->start(User::factory()->create(['username' => 'roboter']), 3000);
        $bot->forceFill(['is_bot' => true])->save();
        $this->get(route('invite', 'roboter'))->assertRedirect(route('register'));

        config(['game.referral.is_enabled' => false]);
        $this->get(route('invite', $this->player->username))->assertRedirect(route('register'));

        $this->register();
        $this->assertSame(config('game.user.start_energy'), (int) User::where('username', 'freund')->value('energy'));
        $this->assertSame(0, Referral::count());
    }

    public function testLimit()
    {
        config(['game.referral.limit' => 1]);
        $this->friend();

        $this->get(route('invite', $this->player->username))
            ->assertOk()
            ->assertDontSee(trans('messages.referral.your_gift'));
        $this->register('zweiter');

        $this->assertSame(1, Referral::count());
        $this->assertSame(config('game.user.start_energy'), (int) User::where('username', 'zweiter')->value('energy'));
    }

    public function testRewards()
    {
        $friend = $this->friend();
        $referral = Referral::firstOrFail();
        $this->player->update(['energy' => 0, 'solarion' => 0, 'experience' => 0]);

        Passport::actingAs($this->player->fresh());

        $this->getJson('/api/referral')
            ->assertOk()
            ->assertJsonPath('share.link', route('invite', $this->player->username))
            ->assertJsonPath('friends.0.username', 'freund')
            ->assertJsonPath('friends.0.is_claimable', false);
        $this->postJson("/api/referral/{$referral->id}")->assertStatus(400);

        // The friend reaches level 7.
        $friend->update(['experience' => 22500]);
        $this->assertSame(7, $friend->level);

        $this->getJson('/api/user')->assertJsonPath('referral_count', 2);
        $this->postJson("/api/referral/{$referral->id}")->assertOk()->assertJsonPath('friends.0.claimed', 1);
        $this->postJson("/api/referral/{$referral->id}")->assertOk()->assertJsonPath('claimable_count', 0);
        $this->postJson("/api/referral/{$referral->id}")->assertStatus(400);

        $player = $this->player->fresh();
        $this->assertSame([8000, 800, 1], [(int) $player->energy, (int) $player->experience, (int) $player->solarion]);

        $achievement = collect($this->getJson('/api/task')->json('achievements'))->firstWhere('type', 'friend');
        $this->assertSame(1, $achievement['count']);
        $this->assertTrue($achievement['is_claimable']);

        // Nobody can claim for the friends of others.
        Passport::actingAs($friend->fresh());
        $this->postJson("/api/referral/{$referral->id}")->assertNotFound();
    }

    public function testMessages()
    {
        $friend = $this->friend();
        $friend->update(['started_at' => null]);

        $this->artisan('referral:run');
        $this->assertSame(0, Message::count());

        $friend->update(['started_at' => now()]);
        $this->artisan('referral:run');
        $this->artisan('referral:run');
        $this->assertSame(1, Message::where('recipient_id', $friend->id)->count());
        $this->assertSame(1, Message::where('recipient_id', $this->player->id)->count());

        $friend->update(['experience' => 22500]);
        $this->artisan('referral:run');
        $this->artisan('referral:run');
        $this->assertSame(1, Message::where('recipient_id', $friend->id)->count());
        $this->assertSame(2, Message::where('recipient_id', $this->player->id)->count());
        $this->assertStringContainsString('7', Message::latest('id')->value('message'));
    }

    public function testDeletedFriendKeepsThePlace()
    {
        config(['game.backup.directory' => $directory = sys_get_temp_dir().'/galaxy-referral-'.getmypid()]);
        File::ensureDirectoryExists($directory);

        app(AccountManager::class)->delete($this->friend());

        $this->assertDatabaseHas('referrals', ['user_id' => $this->player->id, 'friend_id' => null]);

        Passport::actingAs($this->player);
        $this->getJson('/api/referral')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('friends', []);

        $this->actingAs($this->admin)->get('/admin/einladungen')->assertOk()->assertSee($this->player->username);

        File::deleteDirectory($directory);
    }
}
