<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Database\Seeders\SettingsTableSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->seed(SettingsTableSeeder::class);
    }

    public function testPagesAreShown()
    {
        foreach (['login', 'register', 'password.request'] as $route) {
            $this->get(route($route))->assertOk();
        }

        $this->get(route('password.reset', 'token'))->assertOk();
    }

    public function testLoginWithUsernameOrEmail()
    {
        $user = User::factory()->create(['is_enabled' => true]);

        foreach ([$user->username, $user->email] as $login) {
            $this->post(route('login'), [
                'username_or_email' => $login,
                'password' => 'secret',
                'remember' => 'on',
            ])->assertRedirect(route('home'));

            $this->assertAuthenticatedAs($user);

            $this->get(route('logout'))->assertRedirect(route('login'));

            $this->assertGuest();
        }
    }

    public function testLoginIsRefused()
    {
        $user = User::factory()->create(['is_enabled' => true]);

        $this->post(route('login'), [
            'username_or_email' => $user->username,
            'password' => 'wrong',
        ])->assertSessionHasErrors('username_or_email');

        $this->assertGuest();

        $user->update(['is_enabled' => false]);

        $this->post(route('login'), [
            'username_or_email' => $user->username,
            'password' => 'secret',
        ])->assertSessionHasErrors('username_or_email');

        $this->assertGuest();
    }

    public function testRegisterAndVerify()
    {
        config(['auth.verify_email' => true]);

        $this->post(route('register'), [
            'username' => 'koodilab',
            'email' => 'support@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('home'));

        $user = User::where('username', 'koodilab')->first();

        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->hasVerifiedEmail());

        Notification::assertSentTo($user, VerifyEmail::class);

        $this->get(route('home'))->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk();

        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]))->assertRedirect(route('home'));

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function testMoved()
    {
        $this->travelTo('2027-01-10');
        $this->get('https://galaxyofdrones.eu/login')->assertOk()->assertSee('banner-move');
        $this->get('https://example.com/login')->assertOk()->assertDontSee('banner-move');

        $this->travelTo('2027-03-01');
        $this->get('https://galaxyofdrones.eu/login')->assertOk()->assertDontSee('banner-move');
    }

    public function testResetPassword()
    {
        $user = User::factory()->create(['is_enabled' => true]);
        $token = null;

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertSessionHasNoErrors()->assertRedirect(route('home'));

        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }
}
