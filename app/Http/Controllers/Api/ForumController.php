<?php

namespace App\Http\Controllers\Api;

use App\Game\ForumManager;
use App\Http\Controllers\Controller;
use App\Models\ForumTopic;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ForumController extends Controller
{
    const BODY = 'required|string|max:10000';

    /**
     * Constructor.
     */
    public function __construct(protected ForumManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the categories.
     */
    public function index(Request $request)
    {
        return $this->manager->state($request->user());
    }

    /**
     * Show the topics of a category, or the newest and the found ones.
     */
    public function topics(Request $request)
    {
        $data = $request->validate(['category' => 'nullable|integer', 'q' => 'nullable|string|max:100']);
        $user = $request->user();

        return $this->manager->topics(
            $user, isset($data['category']) ? $this->manager->findCategory($user, $data['category']) : null, trim($data['q'] ?? '')
        );
    }

    /**
     * Show the posts of a topic.
     */
    public function show(Request $request, $topic)
    {
        $user = $request->user();

        return $this->manager->show($user, $this->manager->find($user, $topic), max(0, $request->integer('page')));
    }

    /**
     * Start a topic.
     */
    public function store(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'category_id' => 'required|integer', 'title' => 'required|string|min:3|max:120', 'body' => static::BODY,
        ]);

        return ['id' => $this->manager->create(
            $user, $this->manager->findCategory($user, $data['category_id']), $data['title'], $data['body']
        )->id];
    }

    /**
     * Pin, close, move or rename a topic.
     */
    public function update(Request $request, $topic)
    {
        abort_unless($request->user()->isTeam(), 403);

        $this->manager->manage($request->user(), $this->manager->find($request->user(), $topic), $request->validate([
            'title' => 'sometimes|required|string|min:3|max:120',
            'is_pinned' => 'sometimes|boolean',
            'is_closed' => 'sometimes|boolean',
            'status' => ['sometimes', 'required', Rule::in(ForumTopic::STATUSES)],
            'category_id' => 'sometimes|required|integer',
        ]));
    }

    /**
     * Answer in a topic.
     */
    public function reply(Request $request, $topic)
    {
        $data = $request->validate(['body' => static::BODY]);

        $this->manager->reply($request->user(), $this->manager->find($request->user(), $topic), $data['body']);
    }

    /**
     * Change a post.
     */
    public function edit(Request $request, $post)
    {
        $data = $request->validate(['body' => static::BODY]);

        $this->manager->edit($request->user(), $this->manager->findPost($request->user(), $post), $data['body']);
    }

    /**
     * Delete a post.
     */
    public function destroy(Request $request, $post)
    {
        return ['has_topic' => $this->manager->delete($request->user(), $this->manager->findPost($request->user(), $post))];
    }

    /**
     * Like a post.
     */
    public function like(Request $request, $post)
    {
        $this->manager->like($request->user(), $this->manager->findPost($request->user(), $post));
    }

    /**
     * Mark everything as read.
     */
    public function read(Request $request)
    {
        $this->manager->readAll($request->user());
    }

    /**
     * Stop a player from writing.
     */
    public function mute(Request $request, $username)
    {
        abort_unless($request->user()->isTeam(), 403);

        $data = $request->validate(['days' => ['required', 'integer', Rule::in(ForumManager::MUTE_DAYS)]]);

        $this->manager->mute($request->user(), User::where('username', $username)->firstOrFail(), (int) $data['days']);
    }
}
