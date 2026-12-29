<?php

namespace Tests\Feature\Api;

use App\Game\FriendManager;
use App\Models\Friendship;
use App\Models\Message;
use App\Models\PushMessage;
use App\Models\Rank;
use App\Models\Referral;
use App\Models\User;
use Carbon\Carbon;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class FriendTest extends AdminTestCase
{
    protected $other;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
        $this->other = $this->user('kumpel');
        Passport::actingAs($this->player);
    }

    protected function user($username, array $values = [])
    {
        return $this->start(User::factory()->create(['username' => $username] + $values), 2000 + 500 * User::count());
    }

    protected function ask($username)
    {
        return $this->postJson(route('api_friend_store'), ['username' => $username]);
    }

    protected function befriend(User $other)
    {
        return Friendship::create(['user_id' => $other->id, 'friend_id' => $this->player->id, 'accepted_at' => Carbon::now()]);
    }

    public function testRequestAndAnswer()
    {
        $this->ask('kumpel')->assertOk()->assertJsonPath('sent.0.username', 'kumpel')->assertJsonCount(0, 'friends');
        $this->ask('kumpel')->assertOk();

        // The second request is not a new one.
        $id = Friendship::sole()->id;
        $this->assertSame(1, Message::where('recipient_id', $this->other->id)->count());
        $this->assertSame(1, PushMessage::where(['user_id' => $this->other->id, 'type' => 'message'])->count());
        $this->assertSame('sent', $this->getJson(route('api_user_show', 'kumpel'))->json('friend.state'));

        // Only the other player can accept it.
        $this->putJson(route('api_friend_update', $id))->assertNotFound();

        Passport::actingAs($this->other);
        $this->getJson(route('api_friend'))->assertJsonPath('requests.0.username', $this->player->username);
        $this->assertSame(1, app(FriendManager::class)->note($this->other)['requests']);
        $this->assertSame('received', $this->getJson(route('api_user_show', $this->player->username))->json('friend.state'));
        $this->putJson(route('api_friend_update', $id))->assertOk()->assertJsonCount(1, 'friends')->assertJsonCount(0, 'requests');
        $this->putJson(route('api_friend_update', $id))->assertOk();
        $this->assertSame(1, Message::where('recipient_id', $this->player->id)->count());
        $this->assertSame(0, app(FriendManager::class)->note($this->other)['requests']);

        // A stranger cannot end it.
        Passport::actingAs($this->user('fremder'));
        $this->deleteJson(route('api_friend_destroy', $id))->assertNotFound();

        Passport::actingAs($this->player);
        $this->deleteJson(route('api_friend_destroy', $id))->assertOk()->assertJsonCount(0, 'friends');
        $this->assertSame(0, Friendship::count());

        // Asking again and again does not send more messages.
        $this->ask('kumpel')->assertOk();
        $this->assertSame(1, Message::where('recipient_id', $this->other->id)->count());
    }

    public function testBothAsk()
    {
        $this->ask('kumpel');

        Passport::actingAs($this->other);
        $this->ask($this->player->username)->assertOk()->assertJsonCount(1, 'friends');
        $this->assertNotNull(Friendship::sole()->accepted_at);
    }

    public function testErrors()
    {
        config(['game.friend.limit' => 1, 'game.bot.is_visible' => true]);
        $this->user('roboter', ['is_bot' => true]);
        $this->user('gesperrt', ['is_enabled' => false]);

        foreach (['niemand' => 'unknown', 'gesperrt' => 'unknown', $this->player->username => 'self', 'roboter' => 'bot'] as $name => $error) {
            $this->ask($name)->assertStatus(422)->assertJsonPath('errors.username.0', trans("messages.friend.errors.{$error}"));
        }

        $this->ask('kumpel')->assertOk();
        $this->user('zweiter');
        $this->ask('zweiter')->assertStatus(422);

        // The request cannot be accepted when the list is full.
        Friendship::create(['user_id' => $this->other->id, 'friend_id' => User::firstWhere('username', 'zweiter')->id, 'accepted_at' => Carbon::now()]);
        Passport::actingAs($this->other);
        $this->putJson(route('api_friend_update', Friendship::whereNull('accepted_at')->sole()->id))->assertStatus(422);

        config(['game.friend.is_enabled' => false]);
        $this->getJson(route('api_friend'))->assertNotFound();
    }

    public function testBlockEndsTheFriendship()
    {
        $this->befriend($this->other);
        $this->putJson(route('api_block_update', 'kumpel'))->assertOk();
        $this->assertSame(0, Friendship::count());
        $this->ask('kumpel')->assertStatus(422);

        Passport::actingAs($this->other);
        $this->ask($this->player->username)->assertStatus(422);
    }

    public function testOnline()
    {
        $hidden = $this->user('geheim', ['is_online_visible' => false]);
        $away = $this->user('weg');
        User::whereKey([$this->other->id, $hidden->id])->update(['seen_at' => Carbon::now()]);
        User::whereKey($away->id)->update(['seen_at' => Carbon::now()->subDay()]);
        array_map([$this, 'befriend'], [$hidden, $away, $this->other]);

        $friends = $this->getJson(route('api_friend'))->assertOk()->json('friends');

        $this->assertSame(['kumpel', 'weg', 'geheim'], array_column($friends, 'username'));
        $this->assertSame([true, false, false], array_column($friends, 'is_online'));
        $this->assertNotNull($friends[1]['seen_at']);
        $this->assertNull($friends[2]['seen_at']);
        $this->assertSame(1, app(FriendManager::class)->note($this->player)['online']);
    }

    public function testGifts()
    {
        config(['game.friend.gift_energy' => 100, 'game.friend.gift_limit' => 1]);
        $third = $this->user('dritter');
        $friendship = $this->befriend($this->other);
        $this->befriend($third);
        User::whereKey($this->player->id)->update(['energy' => 0, 'production_rate' => 0, 'last_energy_changed' => Carbon::now(), 'experience' => 0]);
        $level = $this->player->fresh()->level;

        foreach ([$this->other, $third] as $user) {
            Passport::actingAs($user);
            $this->postJson(route('api_friend_gift'))->assertOk()->assertJsonPath('friends.0.can_gift', false);
        }

        Passport::actingAs($this->player->fresh());
        $this->assertSame(2, app(FriendManager::class)->note($this->player)['gifts']);
        $this->getJson(route('api_friend'))->assertJsonPath('friends.0.has_gift', true)->assertJsonPath('gifts_left', 1);
        $this->putJson(route('api_friend_gift_open'))->assertOk()->assertJsonPath('energy', 100 * $level)->assertJsonPath('gifts_left', 0);
        $this->putJson(route('api_friend_gift_open'))->assertOk()->assertJsonPath('energy', 0);
        $this->assertEquals(100 * $level, $this->player->fresh()->energy);

        // The other one is still there on the next day.
        $this->travel(1)->days();
        $this->putJson(route('api_friend_gift_open'))->assertOk()->assertJsonPath('energy', 100 * $level);
        $this->travelBack();

        // A new friendship does not bring a second present on the same day.
        $friendship->delete();
        $friendship = $this->befriend($this->other);
        Passport::actingAs($this->other);
        $this->postJson(route('api_friend_gift', $friendship->id))->assertOk();
        $this->assertFalse($friendship->fresh()->user_gift_open);

        // Nobody can use the friendship of others.
        Passport::actingAs($third);
        $this->postJson(route('api_friend_gift', $friendship->id))->assertNotFound();
        config(['game.friend.has_gifts' => false]);
        $this->postJson(route('api_friend_gift'))->assertNotFound();
    }

    public function testRankingOfTheFriends()
    {
        $this->user('fremder')->update(['experience' => 9000]);
        $this->other->update(['experience' => 5000]);
        $this->befriend($this->other);

        foreach (User::all() as $user) {
            Rank::factory()->create(['user_id' => $user->id]);
        }

        $names = $this->getJson(route('api_rank', 'pve').'?friends=1')->assertOk()->assertJsonPath('me.place', 2)->json('data');
        $this->assertSame(['kumpel', $this->player->username], array_column($names, 'username'));
        $this->assertGreaterThan(2, count($this->getJson(route('api_rank', 'pve'))->json('data')));
    }

    public function testSuggestions()
    {
        Referral::create(['user_id' => $this->player->id, 'friend_id' => $this->other->id]);
        $this->user('fremder');

        $this->getJson(route('api_friend'))
            ->assertJsonCount(1, 'suggestions')
            ->assertJsonPath('suggestions.0.username', 'kumpel')
            ->assertJsonPath('suggestions.0.is_invited', true);

        $this->getJson(route('api_friend_search', ['q' => 'kum']))->assertExactJson(['kumpel']);
        $this->getJson(route('api_friend_search', ['q' => '%']))->assertExactJson([]);
        $this->ask('kumpel')->assertJsonCount(0, 'suggestions');
    }
}
