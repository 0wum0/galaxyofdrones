<?php

namespace Tests\Feature\Admin;

use App\Admin\Sections;
use App\Models\User;

class AccessTest extends AdminTestCase
{
    public function testOnlyTheFirstPlayerWithThePermission()
    {
        $this->start($this->admin, 2000);
        $this->assertSame(1, $this->admin->id);
        $this->get('/admin')->assertOk()->assertHeader('X-Frame-Options', 'DENY');
        $this->get('/')->assertSee('href="'.route('admin').'"', false);

        $this->admin->forceFill(['is_admin' => false])->save();
        $this->assertDenied($this->admin);

        $this->player->forceFill(['is_admin' => true])->save();
        $this->assertDenied($this->player);
        $this->get('/')->assertDontSee('href="'.route('admin').'"', false);

        $this->admin->forceFill(['is_admin' => true, 'is_enabled' => false])->save();
        $this->assertFalse($this->admin->fresh()->isAdmin());
    }

    public function testGuestIsSentToTheLogin()
    {
        auth()->logout();

        $this->get('/admin')->assertRedirect('/login');
        $this->get('/admin/spieler/1')->assertRedirect('/login');
        $this->post('/admin/werkzeuge/cache')->assertRedirect('/login');
    }

    public function testPermissionCanNotBeTakenByAPlayer()
    {
        $user = new User(['username' => 'x', 'is_admin' => true]);

        $this->assertFalse((bool) $user->is_admin);
    }

    protected function assertDenied(User $user)
    {
        $this->actingAs($user->fresh());

        $this->get('/admin')->assertNotFound();
        $this->get('/admin/einstellungen')->assertNotFound();
        $this->get('/admin/werkzeuge')->assertNotFound();
        $this->post('/admin/werkzeuge/geschenk', ['energy' => 5])->assertNotFound();
        $this->post('/admin/einstellungen/server', [])->assertNotFound();

        foreach (array_keys(Sections::all()) as $key) {
            $this->get("/admin/{$key}")->assertNotFound();
            $this->get("/admin/{$key}/suche")->assertNotFound();
            $this->get("/admin/{$key}/1")->assertNotFound();
            $this->put("/admin/{$key}/1")->assertNotFound();
            $this->delete("/admin/{$key}/1")->assertNotFound();
            $this->post("/admin/{$key}")->assertNotFound();
            $this->post("/admin/{$key}/1/abschliessen")->assertNotFound();
        }

        $this->assertNotNull(User::find(1));
    }
}
