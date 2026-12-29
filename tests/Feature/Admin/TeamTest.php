<?php

namespace Tests\Feature\Admin;

use App\Models\Message;
use App\Models\TeamLog;
use App\Models\User;

class TeamTest extends AdminTestCase
{
    public function testRoles()
    {
        $this->get(route('admin_team'))->assertOk();
        $this->post(route('admin_team_store'), ['username' => 'spieler-zwei', 'role' => 'chef'])->assertSessionHasErrors('role');
        $this->post(route('admin_team_store'), ['username' => 'spieler-zwei', 'role' => 'moderator'])->assertRedirect();

        $this->player->refresh();
        $this->assertSame(User::ROLE_MODERATOR, $this->player->teamRole());
        $this->assertTrue(Message::where('recipient_id', $this->player->id)->exists());
        $this->assertSame(1, TeamLog::count());
        $this->get(route('admin_team'))->assertSee('spieler-zwei');

        // The role never opens the admin panel.
        $this->actingAs($this->player)->get(route('admin_team'))->assertNotFound();
        $this->actingAs($this->admin)->delete(route('admin_team_destroy', $this->player))->assertRedirect();
        $this->assertFalse($this->player->fresh()->isTeam());
    }

    public function testRoleCannotBeFilled()
    {
        $this->player->fill(['role' => User::ROLE_ADMIN])->save();

        $this->assertNull($this->player->fresh()->role);
    }

    public function testWelcome()
    {
        $this->post(route('admin_team_welcome'))->assertRedirect();

        $this->assertSame('welcome', Message::where('recipient_id', $this->admin->id)->first()->type);
    }
}
