<?php

namespace Tests\Feature\Api;

use App\Game\AllianceManager;
use App\Game\BotManager;
use App\Game\MovementManager;
use App\Models\Alliance;
use App\Models\AllianceMessage;
use App\Models\AllianceRequest;
use App\Models\Movement;
use App\Models\Population;
use App\Models\Stock;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class AllianceTest extends AdminTestCase
{
    protected $other;

    protected $third;

    protected function setUp(): void
    {
        parent::setUp();

        $this->other = $this->start(User::factory()->create(['username' => 'anna']), 1100);
        $this->third = $this->start(User::factory()->create(['username' => 'ben']), 1200);
        $this->player->update(['energy' => 5000]);
    }

    protected function by(User $user)
    {
        Passport::actingAs($user->fresh());

        return $this;
    }

    protected function found($isOpen = true)
    {
        $this->by($this->player)->postJson('/api/alliance', [
            'name' => 'Sternenbund', 'tag' => 'stb', 'description' => 'Hallo', 'is_open' => $isOpen,
        ])->assertOk();

        return Alliance::first();
    }

    public function testFoundAndEdit()
    {
        $this->by($this->other)->postJson('/api/alliance', ['name' => 'Arm', 'tag' => 'ARM', 'is_open' => true])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->by($this->player)->postJson('/api/alliance', ['name' => 'x', 'tag' => 'a b', 'is_open' => true])->assertJsonValidationErrors(['name', 'tag']);
        $this->getJson('/api/alliance/own')->assertOk()->assertJsonPath('alliance', null);

        $alliance = $this->found();
        $this->assertSame('STB', $alliance->tag);
        $this->assertEqualsWithDelta(2500, $this->player->fresh()->energy, 10);

        $this->by($this->player)->postJson('/api/alliance', ['name' => 'Zwei', 'tag' => 'ZWEI', 'is_open' => true])->assertStatus(400);
        $this->getJson('/api/alliance/own')->assertJsonPath('alliance.members.0.role', 2)->assertJsonPath('role', 2);
        $this->putJson('/api/alliance', ['name' => 'Sternenbund', 'tag' => 'NEU', 'is_open' => false])->assertOk();

        $this->other->update(['energy' => 9000]);
        $this->by($this->other)->postJson('/api/alliance', ['name' => 'Sternenbund', 'tag' => 'NEU', 'is_open' => true])->assertJsonValidationErrors(['name', 'tag']);
        $this->getJson('/api/alliance?q=neu')->assertJsonPath('total', 1)->assertJsonPath('data.0.member_count', 1);
        $this->getJson('/api/alliance?q=%25')->assertJsonPath('total', 0);
        $this->putJson('/api/alliance', ['name' => 'Hack', 'tag' => 'NEU', 'is_open' => true])->assertStatus(403);
        $this->deleteJson('/api/alliance')->assertStatus(403);
        $this->getJson('/api/alliance/message')->assertStatus(403);
    }

    public function testRequestsAndInvitations()
    {
        $alliance = $this->found(false);

        $this->by($this->other)->postJson("/api/alliance/{$alliance->id}/join")->assertOk();
        $this->assertNull($this->other->fresh()->alliance_id);
        $this->getJson('/api/alliance')->assertJsonPath('data.0.is_requested', true);
        $request = AllianceRequest::first();
        $this->postJson("/api/alliance/request/{$request->id}")->assertStatus(403);

        $this->by($this->player)->getJson('/api/user')->assertJsonPath('alliance_notification_count', 1);
        $this->postJson("/api/alliance/request/{$request->id}")->assertOk();
        $this->assertSame($alliance->id, $this->other->fresh()->alliance_id);

        $this->postJson('/api/alliance/invite', ['username' => 'niemand'])->assertJsonValidationErrors('username');
        $this->postJson('/api/alliance/invite', ['username' => 'anna'])->assertJsonValidationErrors('username');
        $this->postJson('/api/alliance/invite', ['username' => 'ben'])->assertOk();
        $invitation = AllianceRequest::first();
        $this->postJson("/api/alliance/request/{$invitation->id}")->assertStatus(400);

        $this->by($this->third)->getJson('/api/alliance/own')->assertJsonPath('invitations.0.tag', 'STB');
        $this->getJson('/api/user')->assertJsonPath('alliance_notification_count', 1);
        $this->deleteJson("/api/alliance/{$alliance->id}/join")->assertOk();
        $this->assertSame(0, AllianceRequest::count());

        $this->by($this->player)->postJson('/api/alliance/invite', ['username' => 'ben'])->assertOk();
        config()->set('game.alliance.member_limit', 2);
        $this->by($this->third)->postJson("/api/alliance/{$alliance->id}/join")->assertJsonValidationErrors('alliance');
        config()->set('game.alliance.member_limit', 3);
        $this->postJson("/api/alliance/{$alliance->id}/join")->assertOk();
        $this->assertSame($alliance->id, $this->third->fresh()->alliance_id);
    }

    public function testRolesAndLeaving()
    {
        $alliance = $this->found();

        foreach ([$this->other, $this->third] as $user) {
            $this->by($user)->postJson("/api/alliance/{$alliance->id}/join")->assertOk();
        }

        $this->by($this->other)->deleteJson('/api/alliance/member/ben')->assertStatus(403);
        $this->putJson('/api/alliance/member/ben', ['role' => 1])->assertStatus(403);

        $this->by($this->player)->putJson('/api/alliance/member/anna', ['role' => 1])->assertOk();
        $this->by($this->other)->deleteJson('/api/alliance/member/spieler-zwei')->assertStatus(400);
        $this->deleteJson('/api/alliance/member/ben')->assertOk();
        $this->assertNull($this->third->fresh()->alliance_id);

        $this->by($this->player)->putJson('/api/alliance/member/anna', ['role' => 2])->assertOk();
        $this->assertSame([1, 2], [$this->player->fresh()->alliance_role, $this->other->fresh()->alliance_role]);

        // The next one gets the lead, the last one closes the door.
        $this->by($this->other)->postJson('/api/alliance/leave')->assertOk();
        $this->assertSame(2, $this->player->fresh()->alliance_role);
        $this->by($this->player)->postJson('/api/alliance/leave')->assertOk();
        $this->assertSame(0, Alliance::count() + AllianceMessage::count());
        $this->postJson('/api/alliance/leave')->assertStatus(400);
    }

    public function testDeletedLeaderAndDissolving()
    {
        $alliance = $this->found();
        $this->by($this->other)->postJson("/api/alliance/{$alliance->id}/join")->assertOk();

        $this->actingAs($this->admin);
        $this->player->fresh()->delete();
        $this->assertNull($this->player->fresh());
        $this->assertSame(2, $this->other->fresh()->alliance_role);

        $this->by($this->other)->deleteJson('/api/alliance')->assertOk();
        $this->assertSame([null, 0], [$this->other->fresh()->alliance_id, $this->other->fresh()->alliance_role]);
        $this->assertSame(0, Alliance::count());
    }

    public function testChat()
    {
        $alliance = $this->found();
        $this->by($this->other)->postJson("/api/alliance/{$alliance->id}/join")->assertOk();
        $version = $this->player->fresh()->sync_version;
        $this->by($this->other);

        $this->postJson('/api/alliance/message', ['message' => ''])->assertStatus(422);
        $this->postJson('/api/alliance/message', ['message' => 'Hallo <b>'])->assertOk();
        $this->assertGreaterThan($version, $this->player->fresh()->sync_version);
        $this->by($this->other)->getJson('/api/user')->assertJsonPath('alliance_notification_count', 0);

        $this->by($this->player)->getJson('/api/user')->assertJsonPath('alliance_notification_count', 1);
        $messages = $this->getJson('/api/alliance/message')->assertOk()->json('data');
        $this->assertSame(['Hallo <b>', 'anna', false], [$messages[0]['message'], $messages[0]['username'], $messages[0]['is_own']]);
        $this->assertStringContainsString('anna', $messages[1]['event']);
        $this->assertStringNotContainsString('messages.', $messages[1]['event']);
        $this->by($this->player)->getJson('/api/user')->assertJsonPath('alliance_notification_count', 0);
    }

    public function testAlliesHelpButDoNotFight()
    {
        $alliance = $this->found();
        $target = $this->other->capital;
        $fighter = Unit::where('type', Unit::TYPE_FIGHTER)->first();
        $transporter = Unit::where('type', Unit::TYPE_TRANSPORTER)->first();

        foreach ([$fighter, $transporter] as $unit) {
            Population::create(['planet_id' => $this->player->capital_id, 'unit_id' => $unit->id, 'quantity' => 50]);
        }

        $stock = Stock::where('planet_id', $this->player->capital_id)->first();
        $stock->forceFill(['quantity' => 500])->save();

        $this->by($this->player)->postJson("/api/movement/transport/{$target->id}", ['quantity' => [1 => 100]])->assertStatus(403);

        // The attack started before the alliance.
        Queue::fake();
        $this->postJson("/api/movement/attack/{$target->id}", ['quantity' => [$fighter->id => 10]])->assertOk();
        $this->by($this->other)->postJson("/api/alliance/{$alliance->id}/join")->assertOk();
        Queue::swap(app('queue'));
        Movement::first()->update(['ended_at' => now()]);
        app(MovementManager::class)->finish(Movement::first());
        $this->assertDatabaseCount('battle_logs', 0);
        $this->assertSame(Movement::TYPE_SUPPORT, Movement::first()->type);

        foreach (['scout', 'attack', 'occupy'] as $type) {
            $this->by($this->player)->postJson("/api/movement/{$type}/{$target->id}", ['quantity' => [$fighter->id => 1]])->assertStatus(403);
        }

        $this->getJson("/api/planet/{$target->id}")->assertJsonPath('is_ally', true)->assertJsonPath('alliance', 'STB')->assertJsonPath('can_help', true);

        $this->postJson("/api/movement/transport/{$target->id}", ['quantity' => [1 => 100]])->assertOk();
        $this->postJson("/api/movement/support/{$target->id}", ['quantity' => [$fighter->id => 5]])->assertOk();

        foreach (Movement::where('end_id', $target->id)->get() as $movement) {
            app(MovementManager::class)->finish($movement);
        }

        $this->assertGreaterThanOrEqual(100, Stock::where('planet_id', $target->id)->where('resource_id', 1)->first()->quantity);
        $this->assertSame(5, (int) $this->other->units()->find($fighter->id)->pivot->quantity);
        $this->assertSame(0, (int) $this->player->units()->find($fighter->id)?->pivot->quantity);

        config()->set('game.alliance.can_help', false);
        $this->postJson("/api/movement/transport/{$target->id}", ['quantity' => [1 => 1]])->assertStatus(403);
    }

    public function testBotAcceptsInvitation()
    {
        foreach (range(1, 22) as $i) {
            $this->planet(60000 + $i * 30);
        }

        $bot = app(BotManager::class)->create(3, 1, 1);
        $alliance = $this->found(false);
        $this->by($this->player)->postJson('/api/alliance/invite', ['username' => $bot->username])->assertOk();

        app(BotManager::class)->act($bot->id);
        $this->assertSame($alliance->id, $bot->fresh()->alliance_id);

        // Bots do not lead an alliance.
        $this->by($this->player)->putJson("/api/alliance/member/{$bot->username}", ['role' => 2])->assertStatus(400);
        app(AllianceManager::class)->leave($this->player->fresh());
        $this->assertNull($bot->fresh()->alliance_id);
        $this->assertSame(0, Alliance::count());
    }
}
