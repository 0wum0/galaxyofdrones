<?php

namespace App\Http\Controllers\Api;

use App\Game\MailboxManager;
use App\Http\Controllers\Controller;
use App\Transformers\ExpeditionLogTransformer;

class ExpeditionLogController extends Controller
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
     * Get the expedition logs in json format.
     *
     * @return mixed|\Illuminate\Http\JsonResponse
     */
    public function index(ExpeditionLogTransformer $transformer, MailboxManager $manager)
    {
        /** @var \App\Models\User $user */
        $user = auth()->user();

        $newIds = $manager->read($user, MailboxManager::EXPEDITIONS);

        return $transformer->transformCollection($user->paginateExpeditionLogs())->toArray() + ['new_ids' => $newIds];
    }
}
