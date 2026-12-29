<?php

namespace App\Http\Controllers\Admin;

use App\Game\MailboxManager;
use App\Game\TicketManager;
use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\TeamLog;
use App\Models\User;
use App\Notifications\MessageSended;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The administrators and moderators in the game.
 */
class TeamController extends Controller
{
    const ROLES = [
        User::ROLE_MODERATOR => 'Moderator/in',
        User::ROLE_ADMIN => 'Spiel-Admin',
    ];

    const ACTIONS = [
        'post_edit' => 'Beitrag geändert',
        'post_delete' => 'Beitrag gelöscht',
        'chat_delete' => 'Chat-Nachricht gelöscht',
        'topic_change' => 'Thema geändert',
        'mute' => 'Schreibpause (Tage)',
        'report' => 'Meldung entschieden',
        'ticket_open' => 'Anfrage wieder geöffnet',
        'ticket_closed' => 'Anfrage geschlossen',
        'role' => 'Rolle geändert',
        'picture' => 'Bild entfernt',
        'account' => 'Konto geändert',
        'watch' => 'Anti-Cheat entschieden',
    ];

    /**
     * Show the team.
     */
    public function index(Request $request, TicketManager $manager)
    {
        return view('admin.team', [
            'members' => User::whereIn('role', User::ROLES)->orderBy('role')->orderBy('username')->get(),
            'logs' => TeamLog::with('user')->orderByDesc('id')->limit(100)->get(),
            'openCount' => $manager->openCount($request->user()),
        ]);
    }

    /**
     * Give a player a role.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'username' => 'required|string|max:255',
            'role' => ['required', Rule::in(User::ROLES)],
        ], [], ['username' => 'Spielername', 'role' => 'Rolle']);

        $user = User::where('username', trim($data['username']))->first();

        if (! $user || $user->is_bot) {
            return back()->withInput()->with('admin_error', 'Diesen Spieler gibt es nicht.');
        }

        if ($user->id === User::ADMIN_ID) {
            return back()->with('admin_error', 'Du darfst im Spiel schon alles.');
        }

        if ($user->role !== $data['role']) {
            $this->change($request, $user, $data['role']);
        }

        return back()->with('admin_success', "{$user->username} ist jetzt ".static::ROLES[$data['role']].'.');
    }

    /**
     * Take the role back.
     */
    public function destroy(Request $request, User $user)
    {
        if ($user->role) {
            $this->change($request, $user, null);
        }

        return back()->with('admin_success', "{$user->username} gehört nicht mehr zum Team.");
    }

    /**
     * Send the welcome message to the administrator, to have a look at it.
     */
    public function welcome(Request $request, MailboxManager $manager)
    {
        $manager->welcome($request->user());

        return back()->with('admin_success', 'Die Willkommensnachricht liegt jetzt in deinem Postfach im Spiel.');
    }

    protected function change(Request $request, User $user, $role)
    {
        $user->forceFill(['role' => $role])->save();

        TeamLog::write($request->user(), 'role', "{$user->username}: ".(static::ROLES[$role] ?? 'kein Team'));

        if ($role) {
            $message = Message::create(['recipient_id' => $user->id, 'message' => trans("messages.team.message.{$role}")]);

            rescue(fn () => $user->notify(new MessageSended($message->id)));
        }
    }
}
