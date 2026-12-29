<?php

namespace App\Http\Controllers\Api;

use App\Game\MailboxManager;
use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\User;
use App\Transformers\ConversationTransformer;
use Illuminate\Http\Request;

class ConversationController extends Controller
{
    const RECIPIENT_LIMIT = 8;

    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Get the last message of every conversation.
     *
     * @return mixed|\Illuminate\Http\JsonResponse
     */
    public function index(Request $request, MailboxManager $manager)
    {
        return $manager->conversations($request->user());
    }

    /**
     * Find the players which can get a message.
     *
     * @return mixed|\Illuminate\Http\JsonResponse
     */
    public function recipients(Request $request)
    {
        $query = $request->query('q');

        if (! is_string($query) || trim($query) === '') {
            return [];
        }

        /** @var User $user */
        $user = $request->user();

        return User::whereNotNull('started_at')
            ->where('is_enabled', true)
            ->whereKeyNot($user->id)
            ->where('username', 'like', addcslashes(trim($query), '%_\\').'%')
            ->whereNotIn('id', $user->blocks()->select('blocked_id'))
            ->whereDoesntHave('blocks', fn ($query) => $query->where('blocked_id', $user->id))
            ->orderBy('username')
            ->limit(static::RECIPIENT_LIMIT)
            ->pluck('username');
    }

    /**
     * Show the conversation with the player.
     *
     * @return mixed|\Illuminate\Http\JsonResponse
     */
    public function show(Request $request, User $user, ConversationTransformer $transformer, MailboxManager $manager)
    {
        $messages = Message::between($request->user(), $user)
            ->orderByDesc('id')
            ->paginate(20);

        $manager->readFrom($request->user(), $user);

        return $transformer->transformCollection($messages)->toArray() + [
            'partner' => ['username' => $user->username, 'avatar' => $user->avatar()],
        ];
    }
}
