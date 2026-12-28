<?php

namespace App\Http\Controllers\Api;

use App\Game\TaskManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected TaskManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the introduction and the tasks in json format.
     *
     * @return array
     */
    public function index()
    {
        return $this->manager->state(auth()->user()->fresh());
    }

    /**
     * Claim the reward of the introduction step.
     *
     * @return array
     */
    public function claimTutorial()
    {
        $this->manager->claimTutorial(auth()->user());

        return $this->index();
    }

    /**
     * Show or hide the introduction.
     *
     * @return array
     */
    public function hideTutorial(Request $request)
    {
        auth()->user()->update([
            'is_tutorial_hidden' => $request->boolean('is_hidden'),
        ]);

        return $this->index();
    }

    /**
     * Claim the login bonus.
     *
     * @return array
     */
    public function claimLogin()
    {
        $this->manager->claimLogin(auth()->user());

        return $this->index();
    }

    /**
     * Claim the reward of a daily task.
     *
     * @return array
     */
    public function claimDaily($id)
    {
        $this->manager->claimDaily(auth()->user(), (int) $id);

        return $this->index();
    }
}
