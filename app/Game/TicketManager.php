<?php

namespace App\Game;

use App\Models\Message;
use App\Models\TeamLog;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Notifications\MessageSended;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The questions of the players to the team. Only the player and the team can
 * read them.
 */
class TicketManager
{
    const PER_PAGE = 10;

    /**
     * Nobody needs more at the same time.
     */
    const MAX_OPEN = 5;

    /**
     * Get the own tickets, or the ones of all players for the team.
     *
     * @return array
     */
    public function state(User $user, $isTeam = false)
    {
        $query = $isTeam ? $this->visible($user)->with('user') : Ticket::where('user_id', $user->id);

        if ($isTeam) {
            // What has to be answered is first, and the oldest one of it.
            $query->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'answered' THEN 1 ELSE 2 END")
                ->orderByRaw("CASE status WHEN 'open' THEN id ELSE -id END");
        } else {
            $query->orderByDesc('is_unread')->orderByDesc('updated_at')->orderByDesc('id');
        }

        $tickets = $query->paginate(static::PER_PAGE);

        return $this->own($user) + [
            'tickets' => $tickets->setCollection($tickets->getCollection()->map(fn (Ticket $ticket) => $this->ticket($user, $ticket))),
        ];
    }

    /**
     * Get the messages of a ticket.
     *
     * @return array
     */
    public function show(User $user, Ticket $ticket)
    {
        if ($ticket->user_id === $user->id && $ticket->is_unread) {
            // It is not a change of the ticket.
            Ticket::whereKey($ticket->id)->toBase()->update(['is_unread' => false]);
            $ticket->is_unread = false;
        }

        return $this->own($user) + [
            'ticket' => $this->ticket($user, $ticket),
            'messages' => $ticket->messages()->with('user')->orderBy('id')->get()->map(fn (TicketMessage $message) => [
                'id' => $message->id,
                'text' => $message->body,
                'is_team' => $message->is_team,
                'is_own' => $message->user_id === $user->id,
                'author' => $message->user?->username ?? trans('messages.forum.deleted_player'),
                'created_at' => $message->created_at->toDateTimeString(),
            ]),
        ];
    }

    /**
     * Ask the team.
     *
     * @return Ticket
     */
    public function create(User $user, $category, $subject, $body)
    {
        if (Ticket::where('user_id', $user->id)->where('status', '!=', Ticket::STATUS_CLOSED)->count() >= static::MAX_OPEN) {
            throw ValidationException::withMessages(['subject' => trans('messages.ticket.too_many', ['count' => static::MAX_OPEN])]);
        }

        $ticket = DB::transaction(function () use ($user, $category, $subject, $body) {
            $ticket = Ticket::create(['user_id' => $user->id, 'category' => $category, 'subject' => $subject]);
            $ticket->messages()->create(['user_id' => $user->id, 'body' => $body]);

            return $ticket;
        });

        $admin = User::find(User::ADMIN_ID);

        if ($admin && ! $user->is($admin)) {
            $this->notify($admin, trans('messages.ticket.message.new', ['name' => $user->username, 'subject' => $subject]));
        }

        return $ticket;
    }

    /**
     * Write another message.
     */
    public function reply(User $user, Ticket $ticket, $body)
    {
        $isTeam = $ticket->user_id !== $user->id;

        if (! $isTeam && $ticket->status === Ticket::STATUS_CLOSED && $ticket->updated_at->lt(Carbon::now()->subDays(30))) {
            throw ValidationException::withMessages(['body' => trans('messages.ticket.is_closed')]);
        }

        DB::transaction(function () use ($user, $ticket, $body, $isTeam) {
            $ticket->messages()->create(['user_id' => $user->id, 'is_team' => $isTeam, 'body' => $body]);
            $ticket->update([
                'status' => $isTeam ? Ticket::STATUS_ANSWERED : Ticket::STATUS_OPEN,
                'is_unread' => $isTeam,
            ] + ($isTeam ? ['answered_at' => Carbon::now()] : []));
        });

        if ($isTeam) {
            $this->notify($ticket->user, trans('messages.ticket.message.answered', ['subject' => $ticket->subject]));
        }
    }

    /**
     * Close a ticket or open it again.
     */
    public function update(User $user, Ticket $ticket, $status)
    {
        $ticket->update(['status' => $status]);

        if ($ticket->user_id !== $user->id) {
            TeamLog::write($user, 'ticket_'.$status, "#{$ticket->id} {$ticket->subject}");
        }
    }

    /**
     * Get the ticket if the player can read it.
     *
     * @return Ticket
     */
    public function find(User $user, $id)
    {
        $ticket = Ticket::with('user')->findOrFail($id);

        abort_unless($ticket->user_id === $user->id || $this->visible($user)->whereKey($ticket->id)->exists(), 404);

        return $ticket;
    }

    /**
     * Count the new answers.
     *
     * @return int
     */
    public function unreadCount(User $user)
    {
        return Ticket::where('user_id', $user->id)->where('is_unread', true)->count();
    }

    /**
     * Count what the team has to answer.
     *
     * @return int
     */
    public function openCount(User $user)
    {
        return $user->isTeam()
            ? $this->visible($user)->where('status', Ticket::STATUS_OPEN)->count()
            : 0;
    }

    /**
     * Nobody in the team answers the own questions, and the moderators do not
     * see the ones about accounts and payments.
     *
     * @return Builder
     */
    protected function visible(User $user)
    {
        return Ticket::query()
            ->when(! $user->isTeam(), fn ($query) => $query->whereRaw('1 = 0'))
            ->when(! $user->isTeamAdmin(), fn ($query) => $query->whereNotIn('category', Ticket::PRIVATE_CATEGORIES))
            ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', '!=', $user->id));
    }

    protected function own(User $user)
    {
        return [
            'is_team' => $user->isTeam(),
            'open_count' => $this->openCount($user),
            'watch_count' => $user->isTeamAdmin() ? app(WatchManager::class)->openCount() : 0,
            'report_count' => $user->isTeam() ? app(ModerationManager::class)->openCount() : 0,
        ];
    }

    protected function ticket(User $user, Ticket $ticket)
    {
        return [
            'id' => $ticket->id,
            'category' => $ticket->category,
            'subject' => $ticket->subject,
            'status' => $ticket->status,
            'is_own' => $ticket->user_id === $user->id,
            'is_unread' => $ticket->user_id === $user->id && $ticket->is_unread,
            'username' => $ticket->user_id === $user->id ? $user->username : $ticket->user->username,
            'created_at' => $ticket->created_at->toDateTimeString(),
            'updated_at' => $ticket->updated_at->toDateTimeString(),
        ];
    }

    protected function notify(User $user, $text)
    {
        $message = Message::create(['recipient_id' => $user->id, 'message' => $text]);

        rescue(fn () => $user->notify(new MessageSended($message->id)));
    }
}
