<?php

namespace Tests\Feature;

use App\Game\TwoFactorManager;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\Feature\Admin\AdminTestCase;

class TwoFactorTest extends AdminTestCase
{
    const PASSWORD = 'secret-password';

    protected $url = '/account/two-factor';

    protected function setUp(): void
    {
        parent::setUp();

        $this->player->update(['password' => Hash::make(static::PASSWORD)]);
        $this->player = $this->player->fresh();
        Auth::guard('web')->logout();
    }

    protected function code($seconds = 0)
    {
        return Totp::code($this->player->fresh()->two_factor_secret, intdiv(now()->getTimestamp() + $seconds, 30));
    }

    /**
     * @return array the codes for an emergency
     */
    protected function enable()
    {
        app(TwoFactorManager::class)->prepare($this->player);
        $codes = app(TwoFactorManager::class)->activate($this->player, $this->code());
        $this->travel(1)->minutes();

        return $codes;
    }

    protected function login()
    {
        return $this->post('/login', ['username_or_email' => $this->player->username, 'password' => static::PASSWORD]);
    }

    public function testExamplesOfTheStandard()
    {
        // The secret "12345678901234567890" of RFC 6238.
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 2000000000 => '279037', 20000000000 => '353130'] as $time => $code) {
            $this->assertSame($code, Totp::code($secret, intdiv($time, 30)));
            $this->assertNotNull(Totp::verify($secret, $code, $time + 30));
            $this->assertNull(Totp::verify($secret, $code, $time + 90));
            $this->assertNull(Totp::verify($secret, $code, $time, intdiv($time, 30)));
        }
    }

    public function testSetUp()
    {
        $this->postJson($this->url, ['password' => static::PASSWORD])->assertUnauthorized();

        $this->actingAs($this->player);

        $this->postJson($this->url, ['password' => 'wrong'])->assertJsonValidationErrors('password');
        $data = $this->postJson($this->url, ['password' => static::PASSWORD])->assertOk()->json();
        $this->assertStringContainsString("secret={$data['secret']}", $data['url']);

        // Without the first code nothing changes.
        $this->assertFalse(app(TwoFactorManager::class)->isActive($this->player->id));
        $this->putJson($this->url, ['code' => '000000'])->assertJsonValidationErrors('code');
        $codes = $this->putJson($this->url, ['code' => $this->code()])->assertOk()->json('codes');
        $this->assertCount(8, array_unique($codes));
        $this->assertTrue(app(TwoFactorManager::class)->isActive($this->player->id));
        $this->postJson($this->url, ['password' => static::PASSWORD])->assertStatus(409);

        // Nothing is stored in plain text or sent to anybody.
        $row = DB::table('users')->where('id', $this->player->id)->first();
        $this->assertStringNotContainsString($data['secret'], $row->two_factor_secret);
        $this->assertStringNotContainsString(str_replace('-', '', $codes[0]), json_encode($this->player->fresh()->two_factor_codes));
        $this->assertArrayNotHasKey('two_factor_secret', $this->player->fresh()->toArray());

        // New ones replace the old ones.
        $new = $this->putJson($this->url, ['code' => $codes[0]])->assertOk()->json('codes');
        $this->assertFalse(app(TwoFactorManager::class)->verify($this->player->id, $codes[1]));

        $this->deleteJson($this->url, ['password' => 'wrong', 'code' => $new[0]])->assertJsonValidationErrors('password');
        $this->deleteJson($this->url, ['password' => static::PASSWORD, 'code' => 'wrong'])->assertJsonValidationErrors('code');
        $this->deleteJson($this->url, ['password' => static::PASSWORD, 'code' => $new[0]])->assertNoContent();
        $this->assertNull($this->player->fresh()->two_factor_secret);
    }

    public function testLogin()
    {
        $this->login()->assertRedirect(route('home'));
        $this->assertAuthenticated();
        $this->get('/logout');

        $codes = $this->enable();
        $this->get('/login/code')->assertRedirect(route('login'));

        $this->login()->assertRedirect(route('two_factor'));
        $this->assertGuest();
        $this->get('/login/code')->assertOk()->assertSee(trans('messages.two_factor.login'));
        $this->post('/login/code', ['code' => '12345'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $code = $this->code();
        $this->post('/login/code', ['code' => substr($code, 0, 3).' '.substr($code, 3)])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($this->player);
        $this->get('/logout');

        // Nobody can use the same code again, but one for an emergency once.
        $this->login();
        $this->post('/login/code', ['code' => $code])->assertSessionHasErrors('code');
        $this->post('/login/code', ['code' => strtoupper($codes[3])])->assertRedirect(route('home'));
        $this->assertAuthenticated();
        $this->get('/logout');
        $this->login();
        $this->post('/login/code', ['code' => $codes[3]])->assertSessionHasErrors('code');

        // The second step ends after some minutes.
        $this->travel(11)->minutes();
        $this->post('/login/code', ['code' => $this->code()])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function testTooManyCodes()
    {
        $this->enable();
        $this->login();

        foreach (range(1, 5) as $ignored) {
            $this->post('/login/code', ['code' => '000000']);
        }

        $this->post('/login/code', ['code' => $this->code()])
            ->assertSessionHasErrors(['code' => trans('messages.two_factor.locked', ['minutes' => 15])]);
        $this->assertGuest();

        // Another player is not affected, and the password alone still shows nothing.
        $this->assertSame(0, app(TwoFactorManager::class)->lockedMinutes($this->admin->id));

        $this->travel(16)->minutes();
        $this->login();
        $this->post('/login/code', ['code' => $this->code()])->assertRedirect(route('home'));
        $this->assertAuthenticated();
    }

    public function testForgottenPassword()
    {
        $this->enable();

        $this->post('/password/reset', $data = [
            'token' => Password::createToken($this->player), 'email' => $this->player->email,
            'password' => 'another-password', 'password_confirmation' => 'another-password',
        ])->assertRedirect(route('two_factor'));
        $this->assertGuest();
        $this->assertTrue(Hash::check('another-password', $this->player->fresh()->password));
        $this->post('/login/code', ['code' => $this->code()])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($this->player);
    }

    public function testBlockedMeanwhile()
    {
        $this->enable();
        $this->login();
        User::whereKey($this->player->id)->update(['is_enabled' => false]);
        $this->post('/login/code', ['code' => $this->code()])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function testAdminHelps()
    {
        $this->enable();
        $this->actingAs($this->admin);
        $this->get('/admin')->assertOk()->assertSee('Zwei-Faktor-Anmeldung');

        // Another change does not turn it off.
        $this->submit('spieler', $this->player->id, ['solarion' => '5'])->assertSessionHasNoErrors();
        $this->assertTrue(app(TwoFactorManager::class)->isActive($this->player->id));
        $this->submit('spieler', $this->player->id, ['two_factor_at' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse(app(TwoFactorManager::class)->isActive($this->player->id));
        $this->assertNull($this->player->fresh()->two_factor_secret);

        $this->submit('spieler', $this->player->id, ['two_factor_at' => '1']);
        $this->assertFalse(app(TwoFactorManager::class)->isActive($this->player->id));
    }
}
