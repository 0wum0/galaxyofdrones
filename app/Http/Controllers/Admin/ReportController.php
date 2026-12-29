<?php

namespace App\Http\Controllers\Admin;

use App\Game\ModerationManager;
use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Models\TeamLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    const ACTIONS = [
        'dismiss' => 'Kein Verstoß, nichts tun',
        'warn' => 'Verwarnen',
        'ban_1' => '1 Tag sperren',
        'ban_3' => '3 Tage sperren',
        'ban_7' => '7 Tage sperren',
        'ban_30' => '30 Tage sperren',
        'ban' => 'Dauerhaft sperren',
    ];

    const TYPES = [
        'profile' => 'Profil',
        'message' => 'Private Nachricht',
        'chat' => 'Allianz-Chat',
        'global' => 'Globaler Chat',
        'post' => 'Beitrag im Forum',
    ];

    const REASONS = [
        'insult' => 'Beleidigung',
        'hate' => 'Hass oder Hetze',
        'threat' => 'Drohung',
        'spam' => 'Werbung oder Spam',
        'cheating' => 'Betrug im Spiel',
        'name' => 'Unpassender Name',
        'other' => 'Etwas anderes',
    ];

    /**
     * Show the reports.
     */
    public function index(ModerationManager $manager)
    {
        return view('admin.reports', [
            'open' => $manager->open(),
            'closed' => Report::with(['user', 'reporter', 'closer'])->whereNotNull('closed_at')->orderByDesc('closed_at')->limit(50)->get(),
            'measures' => Report::whereNotNull('closed_at')->where('action', '!=', 'dismiss')
                ->selectRaw('user_id, count(distinct closed_at) as total')->groupBy('user_id')->pluck('total', 'user_id'),
            'blocked' => User::where('is_enabled', false)->orderBy('username')->limit(100)->get(),
        ]);
    }

    /**
     * Decide about the reports of a player.
     */
    public function update(Request $request, ModerationManager $manager, User $user)
    {
        $data = $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'integer',
            'action' => ['required', Rule::in(array_keys(static::ACTIONS))],
            'note' => 'nullable|string|max:255',
        ], [], ['action' => 'Entscheidung', 'note' => 'Begründung']);

        abort_unless($request->user()->isAdmin() || $request->user()->canModerate($user), 403);

        if ($user->id === User::ADMIN_ID && str_starts_with($data['action'], 'ban')) {
            return back()->with('admin_error', 'Dein eigenes Konto kann nicht gesperrt werden.');
        }

        if (! $manager->close($user, $data['ids'], $data['action'], $data['note'] ?? null, $request->user())) {
            return back()->with('admin_error', 'Diese Meldungen sind schon erledigt.');
        }

        TeamLog::write($request->user(), 'report', "{$user->username}: {$data['action']}");

        return back()->with('admin_success', "{$user->username}: ".static::ACTIONS[$data['action']].'. Wer gemeldet hat, bekommt eine Nachricht.');
    }

    /**
     * End the block of a player.
     */
    public function release(Request $request, ModerationManager $manager, User $user)
    {
        abort_unless($request->user()->canModerate($user), 403);

        $manager->release($user);
        TeamLog::write($request->user(), 'account', "{$user->username}: entsperrt");

        return back()->with('admin_success', "{$user->username} kann sich wieder anmelden.");
    }
}
