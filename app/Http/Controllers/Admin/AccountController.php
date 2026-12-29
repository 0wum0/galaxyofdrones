<?php

namespace App\Http\Controllers\Admin;

use App\Game\ModerationManager;
use App\Http\Controllers\Controller;
use App\Models\TeamLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The accounts for the game admins. They can warn and block, but they do not
 * see the address and can not change anything else.
 */
class AccountController extends Controller
{
    const ACTIONS = [
        'warn' => 'Verwarnen',
        'ban_1' => '1 Tag sperren',
        'ban_3' => '3 Tage sperren',
        'ban_7' => '7 Tage sperren',
        'ban_30' => '30 Tage sperren',
        'ban' => 'Dauerhaft sperren',
        'release' => 'Entsperren',
    ];

    /**
     * Show the accounts.
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->string('q'));
        $isBlocked = $request->boolean('gesperrt');

        return view('admin.accounts', [
            'search' => $search,
            'isBlocked' => $isBlocked,
            'users' => User::with('alliance')
                ->where('is_bot', false)
                ->when($search !== '', fn ($query) => $query->where('username', 'like', '%'.addcslashes($search, '%_\\').'%'))
                ->when($isBlocked, fn ($query) => $query->where('is_enabled', false))
                ->orderByDesc('last_login')
                ->orderBy('id')
                ->paginate(20)
                ->withQueryString(),
        ]);
    }

    /**
     * Warn, block or release a player.
     */
    public function update(Request $request, ModerationManager $manager, User $user)
    {
        abort_unless(! $user->is_bot && $request->user()->canModerate($user), 403);

        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(static::ACTIONS))],
            'note' => 'required_unless:action,release|nullable|string|max:255',
        ], ['note.required_unless' => 'Bitte schreib eine Begründung dazu.'], ['action' => 'Entscheidung', 'note' => 'Begründung']);

        $data['action'] === 'release'
            ? $manager->release($user)
            : $manager->punish($user, $data['action'], $data['note']);

        TeamLog::write($request->user(), 'account', trim("{$user->username}: ".static::ACTIONS[$data['action']].'. '.($data['note'] ?? '')));

        return back()->with('admin_success', "{$user->username}: ".static::ACTIONS[$data['action']].'.');
    }
}
