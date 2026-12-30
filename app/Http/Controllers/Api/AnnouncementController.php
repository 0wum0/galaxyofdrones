<?php

namespace App\Http\Controllers\Api;

use App\Game\AnnouncementManager;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Support\Universe;

class AnnouncementController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected AnnouncementManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the newest one.
     *
     * @return array
     */
    public function index()
    {
        $announcement = Universe::isSeason() ? null : $this->manager->latest();

        return ['announcement' => $announcement ? $this->manager->show($announcement) : null];
    }

    /**
     * Show a special one.
     *
     * @return array
     */
    public function show($id)
    {
        return ['announcement' => $this->manager->show($this->find($id))];
    }

    /**
     * The player has seen it.
     */
    public function update($id)
    {
        $this->manager->see(auth()->user(), $this->find($id));
    }

    /**
     * Get the place of the explanations in the mailbox.
     *
     * @return array
     */
    public function message($id)
    {
        return $this->manager->place(auth()->user(), $this->find($id));
    }

    /**
     * Only the administrator can see the drafts.
     *
     * @return Announcement
     */
    protected function find($id)
    {
        abort_if(Universe::isSeason(), 404);

        $announcement = Announcement::findOrFail($id);

        abort_unless($announcement->published_at || auth()->user()->isAdmin(), 404);

        return $announcement;
    }
}
