<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\User;
use App\Notifications\MessageSended;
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
    public function show(Request $request, User $user, ConversationTransformer $transformer)
    {
        $messages = Message::between($request->user(), $user)
            ->orderByDesc('id')
            ->paginate(20);

        $request->user()->deleteNotificationsByType(
            MessageSended::class, 'message_id', $messages->getCollection()->modelKeys()
        );

        return $transformer->transformCollection($messages);
    }
}
