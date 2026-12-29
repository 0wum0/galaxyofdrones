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
        ]);

        return ['id' => $this->manager->create($request->user(), $data['category'], $data['subject'], $data['body'])->id];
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
