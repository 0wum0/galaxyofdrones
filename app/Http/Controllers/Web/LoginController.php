<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    use AuthenticatesUsers;

    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }

    /**
     * {@inheritdoc}
     */
    public function username()
    {
        return 'username_or_email';
    }

    /**
     * {@inheritdoc}
     */
    public function redirectPath()
    {
        return route('home');
    }

    /**
     * A blocked player gets the reason, but only with the right password.
     */
    protected function sendFailedLoginResponse(Request $request)
    {
        $name = $request->input($this->username());

        $user = User::where('is_enabled', false)
            ->where('is_bot', false)
            ->where(fn ($query) => $query->where('username', $name)->orWhere('email', $name))
            ->first();

        $text = trans('auth.failed');

        if ($user && Hash::check($request->input('password'), $user->password)) {
            $text = $user->banned_until
                ? trans('auth.banned_until', [
                    'time' => $user->banned_until->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i'),
                ])
                : trans('auth.banned');

            if ($user->ban_reason) {
                $text .= ' '.trans('auth.ban_reason', ['reason' => $user->ban_reason]);
            }
        }

        throw ValidationException::withMessages([$this->username() => $text]);
    }

    /**
     * {@inheritdoc}
     */
    public function logout(Request $request)
    {
        $this->guard()->logout();

        $request->session()->invalidate();

        flash()->success(
            trans('messages.success.logout')
        );

        return redirect()->route('login');
    }
}
