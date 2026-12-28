<?php

namespace App\Http\Controllers\Api;

use App\Game\EspionageManager;
use App\Http\Controllers\Controller;
use App\Models\ListeningPost;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EspionageController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected EspionageManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the own posts and the found ones.
     *
     * @return array
     */
    public function index()
    {
        return $this->manager->state(auth()->user()->fresh());
    }

    /**
     * Search the own planets.
     *
     * @return array
     */
    public function sweep()
    {
        $count = $this->manager->sweep(auth()->user());

        return ['new_count' => $count] + $this->index();
    }

    /**
     * Check the last report.
     *
     * @return array
     */
    public function check($post)
    {
        $this->manager->check(auth()->user(), $post);

        return $this->index();
    }

    /**
     * Remove an own post.
     *
     * @return array
     */
    public function destroy($post)
    {
        $this->manager->dismantle(auth()->user(), $post);

        return $this->index();
    }

    /**
     * Destroy or use a found post.
     *
     * @return array
     */
    public function respond(Request $request, $post)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['destroy', 'silent', ListeningPost::MODE_WEAK, ListeningPost::MODE_STRONG])],
        ]);

        $this->manager->respond(auth()->user(), $post, $data['action']);

        return $this->index();
    }
}
