<?php

namespace App\Http\Controllers\Web;

use App\Game\TwoFactorManager;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class TwoFactorController extends Controller
{
    /**
     * The player has so many seconds for the second step.
     */
    const TIME = 600;

    const SESSION = 'two_factor';

    /**
     * Constructor.
     */
    public function __construct(protected TwoFactorManager $manager)
    {
        $this->middleware('guest')->only('show', 'login');
        $this->middleware('auth')->except('show', 'login');
        $this->middleware('throttle:20,1,two-factor');
    }

    /**
     * The password was right, now the code is missing.
     */
    public static function challenge(Request $request, User $user, $isRemembered)
    {
        $request->session()->regenerate();
        $request->session()->put(static::SESSION, [
            'id' => $user->id,
            'is_remembered' => (bool) $isRemembered,
            'time' => now()->getTimestamp(),
            // The password can be changed in the meantime.
            'password' => hash('sha256', $user->password),
        ]);

        return redirect()->route('two_factor');
    }

    /**
     * Ask for the code.
     */
    public function show(Request $request)
    {
        return $this->user($request) ? view('auth.two-factor') : redirect()->route('login');
    }

    /**
     * Log in with the code.
     */
    public function login(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:30']);
        $user = $this->user($request);

        if (! $user) {
            throw ValidationException::withMessages(['username_or_email' => trans('messages.two_factor.expired')])
                ->redirectTo(route('login'));
        }

        // The player can turn it off on another device in the meantime.
        if ($this->manager->isActive($user->id)) {
            $this->verify($user, $data['code']);
        }

        $isRemembered = $request->session()->get(static::SESSION.'.is_remembered');

        $request->session()->forget(static::SESSION);
        Auth::guard('web')->login($user, $isRemembered);
        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }

    /**
     * Create the secret for the app.
     */
    public function store(Request $request)
    {
        $this->checkPassword($request);

        return response()->json($this->manager->prepare($request->user()))->header('Cache-Control', 'no-store, private');
    }

    /**
     * Turn it on, or get new codes for an emergency.
     */
    public function update(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:30']);
        $user = $request->user();

        $codes = $this->manager->isActive($user->id)
            ? $this->manager->renew($user, $data['code'])
            : $this->manager->activate($user, $data['code']);

        if (! $codes) {
            $this->fail($user);
        }

        return response()->json(['codes' => $codes])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Turn it off. A stolen session is not enough for that.
     */
    public function destroy(Request $request)
    {
        $this->checkPassword($request);
        $data = $request->validate(['code' => 'required|string|max:30']);

        $this->verify($request->user(), $data['code']);
        $this->manager->disable($request->user()->id);

        return response()->noContent();
    }

    /**
     * @return User|null
     */
    protected function user(Request $request)
    {
        $data = $request->session()->get(static::SESSION);

        if (! $data || now()->getTimestamp() - $data['time'] > static::TIME) {
            return null;
        }

        $user = User::find($data['id']);

        return $user && $user->is_enabled && hash_equals($data['password'], hash('sha256', $user->password)) ? $user : null;
    }

    protected function verify(User $user, $code)
    {
        if (! $this->manager->verify($user->id, $code)) {
            $this->fail($user);
        }
    }

    protected function fail(User $user)
    {
        $minutes = $this->manager->lockedMinutes($user->id);

        throw ValidationException::withMessages([
            'code' => $minutes
                ? trans('messages.two_factor.locked', ['minutes' => $minutes])
                : trans('messages.two_factor.wrong'),
        ]);
    }

    protected function checkPassword(Request $request)
    {
        $data = $request->validate(['password' => 'required|string']);

        if (! Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages(['password' => trans('auth.password')]);
        }
    }
}
