<?php

namespace App\Http\Controllers\Api;

use App\Game\TechnologyManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class TechnologyController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected TechnologyManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the technology tree.
     *
     * @return array
     */
    public function index()
    {
        return $this->manager->state(auth()->user()->fresh());
    }

    /**
     * Research the next level.
     *
     * @return array
     */
    public function store($type)
    {
        $this->manager->create(auth()->user(), $type);

        return $this->index();
    }

    /**
     * Cancel the research.
     *
     * @return array
     */
    public function destroy()
    {
        $this->manager->cancel(auth()->user());

        return $this->index();
    }

    /**
     * Choose the path.
     *
     * @return array
     */
    public function updatePath(Request $request)
    {
        $data = $request->validate(['path' => 'required|string|max:20']);

        $this->manager->choose(auth()->user(), $data['path']);

        return $this->index();
    }
}
