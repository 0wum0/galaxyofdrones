<?php

namespace App\Http\Controllers\Api;

use App\Game\TicketManager;
use App\Http\Controllers\Controller;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TicketController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected TicketManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the own tickets.
     */
    public function index(Request $request)
    {
        return $this->manager->state($request->user());
    }

    /**
     * Show the tickets of the players.
     */
    public function team(Request $request)
    {
        abort_unless($request->user()->isTeam(), 403);

        return $this->manager->state($request->user(), true);
    }

    /**
     * Show a ticket.
     */
    public function show(Request $request, $ticket)
    {
        return $this->manager->show($request->user(), $this->manager->find($request->user(), $ticket));
    }

    /**
     * Ask the team.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(Ticket::CATEGORIES)],
            'subject' => 'required|string|min:3|max:120',
            'body' => 'required|string|max:5000',
            'picture' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:8192',
            'device' => 'nullable|array|max:20',
            'device.*' => 'nullable|string|max:2000',
        ]);

        return ['id' => $this->manager->create(
            $request->user(), $data['category'], $data['subject'], $data['body'], $request->file('picture'), $data['device'] ?? []
        )->id];
    }

    /**
     * Show the picture of a message to everybody who can read the ticket.
     */
    public function picture(Request $request, $ticket, $message)
    {
        $message = $this->manager->find($request->user(), $ticket)->messages()->findOrFail($message);
        $path = $this->manager->picturePath($message->picture);

        abort_unless($message->picture && is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Write another message.
     */
    public function reply(Request $request, $ticket)
    {
        $data = $request->validate(['body' => 'required|string|max:5000']);

        $this->manager->reply($request->user(), $this->manager->find($request->user(), $ticket), $data['body']);
    }

    /**
     * Close a ticket or open it again.
     */
    public function update(Request $request, $ticket)
    {
        $data = $request->validate(['status' => ['required', Rule::in([Ticket::STATUS_OPEN, Ticket::STATUS_CLOSED])]]);

        $this->manager->update($request->user(), $this->manager->find($request->user(), $ticket), $data['status']);
    }
}
