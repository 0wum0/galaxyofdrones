<?php

namespace Tests\Feature\Api;

use App\Models\Message;
use App\Models\Report;
use App\Models\Ticket;
use App\Models\User;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class TicketTest extends AdminTestCase
{
    protected $other;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('de');

        $this->other = $this->start(User::factory()->create(['username' => 'helferin']), 3000);

        Passport::actingAs($this->player);
    }

    protected function ticket($category = 'game')
    {
        return $this->postJson('/api/ticket', ['category' => $category, 'subject' => 'Eine Frage', 'body' => 'Wie geht das?'])
            ->assertOk()->json('id');
    }

    protected function moderator()
    {
        $this->other->forceFill(['role' => User::ROLE_MODERATOR])->save();

        Passport::actingAs($this->other);
    }

    public function testConversation()
    {
        $id = $this->ticket();

        // Other players do not see it.
        Passport::actingAs($this->other);
        $this->getJson("/api/ticket/{$id}")->assertNotFound();
        $this->getJson('/api/ticket/team')->assertStatus(403);

        $this->moderator();
        $this->assertSame(1, $this->getJson('/api/sync')->json('forum.team'));
        $this->getJson('/api/ticket/team')->assertJsonPath('tickets.data.0.id', $id);
        $this->postJson("/api/ticket/{$id}", ['body' => 'So geht das.'])->assertOk();
        $this->assertSame(Ticket::STATUS_ANSWERED, Ticket::find($id)->status);
        $this->assertSame(0, $this->getJson('/api/sync')->json('forum.team'));

        Passport::actingAs($this->player);
        $this->assertSame(1, $this->getJson('/api/sync')->json('forum.support'));
        $this->getJson("/api/ticket/{$id}")->assertOk()->assertJsonPath('messages.1.text', 'So geht das.')->assertJsonPath('messages.1.is_team', true);
        $this->assertSame(0, $this->getJson('/api/sync')->json('forum.support'));
        $this->putJson("/api/ticket/{$id}", ['status' => 'closed'])->assertOk();
        $this->assertTrue(Message::where('recipient_id', $this->player->id)->exists());
    }

    public function testPrivateCategories()
    {
        $id = $this->ticket('payment');

        $this->moderator();
        $this->getJson("/api/ticket/{$id}")->assertNotFound();
        $this->getJson('/api/ticket/team')->assertJsonCount(0, 'tickets.data');

        Passport::actingAs($this->start($this->admin, 5000));
        $this->getJson("/api/ticket/{$id}")->assertOk();
    }

    public function testLimitAndValidation()
    {
        $this->postJson('/api/ticket', ['category' => 'x', 'subject' => '', 'body' => ''])->assertJsonValidationErrors(['category', 'subject', 'body']);

        for ($i = 0; $i < 20; $i++) {
            $response = $this->postJson('/api/ticket', ['category' => 'bug', 'subject' => 'Fehler', 'body' => 'Text']);

            if ($response->status() !== 200) {
                break;
            }
        }

        $this->assertContains($response->status(), [422, 429]);
        $this->assertLessThan(20, Ticket::count());
    }

    public function testReports()
    {
        $this->postJson('/api/report', ['type' => 'profile', 'target' => 'helferin', 'reason' => 'insult'])->assertOk();
        $this->getJson('/api/team/report')->assertStatus(403);

        $bad = $this->start(User::factory()->create(['username' => 'boeser-kerl']), 5000);
        $this->postJson('/api/report', ['type' => 'profile', 'target' => 'boeser-kerl', 'reason' => 'insult'])->assertOk();

        $this->moderator();
        $reports = collect($this->getJson('/api/team/report')->assertOk()->json('reports'))->keyBy('username');
        $this->assertTrue($reports['boeser-kerl']['can_decide']);

        $ids = array_column($reports['boeser-kerl']['items'], 'id');
        $this->putJson('/api/team/report/boeser-kerl', ['ids' => $ids, 'action' => 'ban'])->assertStatus(422);
        $this->putJson('/api/team/report/boeser-kerl', ['ids' => $ids, 'action' => 'ban_1', 'note' => 'Bitte freundlich'])->assertOk();

        $this->assertSame($this->other->id, (int) Report::find($ids[0])->closed_by);
        $this->assertTrue($bad->fresh()->banned_until?->isFuture() ?? false);
        // Nobody decides about reports against oneself.
        $own = Report::where('user_id', $this->other->id)->first();
        $this->putJson('/api/team/report/helferin', ['ids' => [$own->id], 'action' => 'dismiss']);
        $this->assertNull($own->fresh()->closed_by);
    }
}
