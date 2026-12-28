<?php

namespace App\Http\Controllers\Web;

use App\Game\AccountManager;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('throttle:5,1,account');
    }

    /**
     * Delete the own account.
     */
    public function destroy(Request $request, AccountManager $manager)
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($manager->canDelete($user), 403);

        $data = $request->validate([
            'password' => 'required|string',
            'is_confirmed' => 'accepted',
        ], ['is_confirmed.accepted' => trans('messages.account.not_confirmed')]);

        if (! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => trans('auth.password')]);
        }

        // An account in use can not be deleted.
        Auth::guard('web')->logout();

        $manager->delete($user->fresh());

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        flash()->success(trans('messages.account.deleted'));

        return response()->json(['url' => route('login')]);
    }
}
