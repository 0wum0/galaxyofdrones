<?php

namespace App\Http\Controllers\Web;

use App\Game\NewcomerManager;
use App\Game\ReferralManager;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class RegisterController extends Controller
{
    use RegistersUsers;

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
    public function redirectPath()
    {
        return route('home');
    }

    /**
     * Show the registration.
     *
     * @return \Illuminate\Http\Response
     */
    public function showRegistrationForm(Request $request)
    {
        return $this->form($request->session()->get('recruiter'));
    }

    /**
     * Show the registration to an invited player. The name is kept in the
     * session, because the player can also have a look at the other pages.
     *
     * @return \Illuminate\Http\Response
     */
    public function invite(Request $request, $username)
    {
        $recruiter = app(ReferralManager::class)->recruiter($username);

        if (! $recruiter) {
            return redirect()->route('register');
        }

        $request->session()->put('recruiter', $recruiter->username);

        return $this->form($recruiter->username)->header('X-Robots-Tag', 'noindex');
    }

    protected function form($username)
    {
        $manager = app(ReferralManager::class);
        $recruiter = $manager->recruiter($username);

        return response()->view('auth.register', [
            'recruiter' => $recruiter,
            'gift' => $recruiter && $manager->hasRoom($recruiter) ? $manager->gift() : null,
        ]);
    }

    /**
     * Get a validator for an incoming registration request.
     *
     * @return \Illuminate\Contracts\Validation\Validator
     */
    protected function validator(array $data)
    {
        return Validator::make($data, [
            'username' => 'required|string|min:3|max:20|regex:/^[a-zA-Z0-9\.\-_]+$/u|unique:users',
            'email' => 'required|string|max:255|email|unique:users',
            'password' => 'required|string|min:8|confirmed',
        ]);
    }

    /**
     * Create a new user instance after a valid registration.
     *
     * @return \App\Models\User
     */
    protected function create(array $data)
    {
        $manager = app(ReferralManager::class);
        $recruiter = $manager->recruiter(session()->pull('recruiter'));

        return DB::transaction(function () use ($data, $manager, $recruiter) {
            $user = User::create([
                'username' => $data['username'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'energy' => config('game.user.start_energy'),
                'solarion' => config('game.user.start_solarion'),
                'locale' => app()->getLocale(),
            ]);

            app(NewcomerManager::class)->start($user);

            if ($recruiter) {
                $manager->register($user, $recruiter);
            }

            return $user;
        });
    }
}
