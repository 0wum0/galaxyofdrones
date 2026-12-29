<?php

namespace App\Http\Controllers\Api;

use App\Game\MailboxManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\MessageStoreRequest;
use App\Notifications\MessageSended;
use App\Transformers\MessageTransformer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MessageController extends Controller
{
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
     * Get the messages in json format.
     *
     * @return mixed|\Illuminate\Http\JsonResponse
     */
    public function index(Request $request, MessageTransformer $transformer, MailboxManager $manager)
    {
        /** @var \App\Models\User $user */
        $user = auth()->user();

        $categories = [
            'player' => MailboxManager::PLAYERS,
            'mission' => MailboxManager::MISSIONS,
            'spy' => MailboxManager::ESPIONAGE,
            'system' => MailboxManager::SYSTEM,
        ];
        $type = $request->query('type');
        $newIds = [];

        foreach (isset($categories[$type]) ? [$categories[$type]] : $categories as $name) {
            $newIds = array_merge($newIds, $manager->read($user, $name, MessageSended::class));
        }

        $messages = $transformer->transformCollection($user->paginateMessages($type));

        return $messages->toArray() + ['new_ids' => $newIds];
    }

    /**
     * Mark everything in the mailbox as read.
     */
    public function read(Request $request, MailboxManager $manager)
    {
        $manager->read($request->user());
    }

    /**
     * Store a newly created message in storage.
     *
     * @throws \Exception|\Throwable
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function store(MessageStoreRequest $request)
    {
        DB::transaction(function () use ($request) {
            $request->persist();
        });
    }
}
