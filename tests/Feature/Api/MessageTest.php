<?php

namespace Tests\Feature\Api;

use App\Game\MissionManager;
use App\Models\Building;
use App\Models\Message;
use App\Models\Mission;
use App\Models\Resource;
use App\Models\User;
use App\Notifications\MessageSended;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;
use Tests\TestCase;

class MessageTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create([
            'started_at' => Carbon::now(),
        ]);

        Passport::actingAs($user);

        $sender = User::factory()->create([
            'username' => 'Mike',
            'started_at' => Carbon::now(),
        ]);

        $message = Message::factory()->create([
            'recipient_id' => $user->id,
            'sender_id' => $sender->id,
        ]);

        Notification::fake();

        $user->notify(new MessageSended($message->id));

        Notification::assertSentTo($user, MessageSended::class);
    }

    public function testIndex()
    {
        $user = auth()->user();
        $message = $user->messages()->first();

        $this->getJson('/api/message')->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    [
                        'id',
                        'message',
                        'created_at',
                        'sender' => [
                            'id',
                            'username',
                            'is_blocked',
                            'is_blocked_by',
                        ],
                    ],
                ],
            ])->assertJson([
                'data' => [
                    [
                        'id' => $message->id,
                        'message' => nl2br(e($message->message)),
                        'created_at' => $message->created_at->toDateTimeString(),
                        'sender' => [
                            'id' => $message->sender->id,
                            'username' => $message->sender->username,
                            'is_blocked' => false,
                            'is_blocked_by' => false,
                        ],
                    ],
                ],
            ]);
    }

    public function testStore()
    {
        $user = auth()->user();

        $this->assertDatabaseMissing('messages', [
            'sender_id' => $user->id,
        ]);

        $this->post('/api/message', [
            'recipient' => 'Mike',
            'message' => 'Test message',
        ])->assertStatus(200);

        $this->assertDatabaseHas('messages', [
            'sender_id' => $user->id,
        ]);
    }

    public function testStoreInvalid()
    {
        foreach ([auth()->user()->username, 'Nobody'] as $recipient) {
            $this->postJson('/api/message', ['recipient' => $recipient, 'message' => 'Test'])
                ->assertStatus(422)
                ->assertJsonValidationErrors('recipient');
        }

        $this->postJson('/api/message', ['recipient' => 'Mike', 'message' => str_repeat('a', 5001)])
            ->assertJsonValidationErrors('message');
    }

    public function testConversation()
    {
        $user = auth()->user();
        $mike = User::findByUsername('Mike');
        $other = User::factory()->create(['username' => 'Mikado', 'started_at' => Carbon::now()]);

        Message::factory()->create(['sender_id' => $other->id, 'recipient_id' => $user->id]);
        Message::factory()->create(['sender_id' => $other->id, 'recipient_id' => $mike->id]);
        $own = Message::factory()->create(['sender_id' => $user->id, 'recipient_id' => $mike->id, 'message' => '<b>Hi</b>']);

        $this->getJson('/api/message/conversation/Mike')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $own->id)
            ->assertJsonPath('data.0.is_own', true)
            ->assertJsonPath('data.0.message', '<b>Hi</b>')
            ->assertJsonPath('data.1.is_own', false);

        $this->getJson('/api/message/recipient?q=mik')->assertOk()->assertExactJson(['Mikado', 'Mike']);
        $this->getJson('/api/message/recipient?q=%25')->assertOk()->assertExactJson([]);

        // A player who blocked me is not found.
        $other->blocks()->create(['blocked_id' => $user->id]);
        $this->getJson('/api/message/recipient?q=mik')->assertExactJson(['Mike']);
    }

    public function testMission()
    {
        $user = auth()->user();
        $resource = Resource::factory()->create();
        Building::factory()->create(['type' => Building::TYPE_TRADER]);
        $user->resources()->attach($resource->id, ['is_researched' => true, 'quantity' => 40]);

        $mission = Mission::factory()->create(['user_id' => $user->id, 'ended_at' => Carbon::now()->addDay()]);
        $mission->resources()->attach($resource->id, ['quantity' => 100]);

        app(MissionManager::class)->createMessage($mission);

        $this->getJson('/api/message?type=mission')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sender', null)
            ->assertJsonPath('data.0.mission.is_completable', false)
            ->assertJsonPath('data.0.mission.resources.0.delivered', 40)
            ->assertJsonPath('data.0.mission.resources.0.quantity', 100);
        $this->getJson('/api/message?type=player')->assertJsonCount(1, 'data')->assertJsonPath('data.0.mission', null);
        $this->getJson('/api/message')->assertJsonCount(2, 'data');

        // The message disappears with the mission.
        $mission->delete();
        $this->getJson('/api/message?type=mission')->assertJsonCount(0, 'data');
    }
}
