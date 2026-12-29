<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\EnsureAdmin;
use App\Models\Message;
use App\Models\TeamLog;
use App\Models\User;
use Illuminate\Support\Facades\Route;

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

        // A moderator never opens the admin panel.
        $this->actingAs($this->player)->get(route('admin_team'))->assertNotFound();
        $this->actingAs($this->admin)->delete(route('admin_team_destroy', $this->player))->assertRedirect();
        $this->assertFalse($this->player->fresh()->isTeam());
    }

    public function testGameAdminSeesOnlyTheOwnPart()
    {
        $other = $this->start(User::factory()->create(['username' => 'spieler-drei', 'email' => 'geheim@example.com']), 3000);
        $member = $this->start(User::factory()->create(['username' => 'spieler-vier']), 4000);
        $member->forceFill(['role' => User::ROLE_MODERATOR])->save();
        $this->player->forceFill(['role' => User::ROLE_ADMIN])->save();
        $this->actingAs($this->player->fresh());

        $this->get('/')->assertSee('href="'.route('admin').'"', false);

        foreach (['admin', 'admin_online', 'admin_accounts', 'admin_reports', 'admin_watch'] as $name) {
            $this->get(route($name))->assertOk()->assertDontSee('geheim@example.com')
                ->assertDontSee(route('admin_settings'))->assertDontSee('/admin/spieler/');
        }

        // Every other page stays closed, also the new ones.
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'admin') && ! in_array($route->getName(), EnsureAdmin::TEAM_ROUTES, true)) {
                $url = preg_replace(['/\{section\}/', '/\{\w+\}/'], ['spieler', '1'], $route->uri());
                $this->call($route->methods()[0], $url)->assertNotFound();
            }
        }

        $url = route('admin_accounts_update', $other);
        $this->post($url, ['action' => 'ban_3'])->assertSessionHasErrors('note');
        $this->post($url, ['action' => 'ban_3', 'note' => 'Spam'])->assertRedirect();
        $this->assertFalse($other->fresh()->is_enabled);
        $this->assertSame('Spam', $other->fresh()->ban_reason);
        $this->post($url, ['action' => 'release'])->assertRedirect();
        $this->assertTrue($other->fresh()->is_enabled);
        $this->assertSame(2, TeamLog::where('user_id', $this->player->id)->where('action', 'account')->count());

        // Nobody decides about the team, the administrator or the own account.
        $member->update(['is_enabled' => false]);

        foreach ([$member, $this->admin, $this->player] as $user) {
            $this->post(route('admin_accounts_update', $user), ['action' => 'ban', 'note' => 'x'])->assertForbidden();
            $this->post(route('admin_reports_release', $user))->assertForbidden();
            $this->post(route('admin_reports_update', $user), ['ids' => [1], 'action' => 'ban'])->assertForbidden();
        }

        $this->assertFalse($member->fresh()->is_enabled);

        // Without the role the door is closed at once.
        $this->player->forceFill(['role' => null])->save();
        $this->actingAs($this->player->fresh())->get(route('admin'))->assertNotFound();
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
