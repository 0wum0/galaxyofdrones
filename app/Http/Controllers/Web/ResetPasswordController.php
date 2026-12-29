<?php

namespace App\Http\Controllers\Web;

use App\Game\TwoFactorManager;
use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Auth\ResetsPasswords;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ResetPasswordController extends Controller
{
    use ResetsPasswords {
        resetPassword as protected savePassword;
    }

    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->middleware('guest');
    }

    /**
     * {@inheritdoc}
     */
    public function showResetForm(Request $request, $token = null)
    {
        return view('auth.reset')->with(
            ['token' => $token, 'email' => $request->email]
        );
    }

    /**
     * Whoever can read the emails still needs the second code.
     */
    protected function resetPassword($user, $password)
    {
        if (! app(TwoFactorManager::class)->isActive($user->id)) {
            $this->savePassword($user, $password);

            return;
        }

        $this->setUserPassword($user, $password);
        $user->setRememberToken(Str::random(60));
        $user->save();
        event(new PasswordReset($user));

        TwoFactorController::challenge(request(), $user, false);
    }

    /**
     * {@inheritdoc}
     */
    public function redirectPath()
    {
        return route(session()->has(TwoFactorController::SESSION) ? 'two_factor' : 'home');
    }
}
