<?php

namespace App\Http\Controllers\Api;

use App\Game\MailboxManager;
use App\Http\Controllers\Controller;
use App\Notifications\BattleLogCreated;
use App\Transformers\BattleLogTransformer;
use Illuminate\Http\Request;

class BattleLogController extends Controller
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
     * Get the battle logs in json format. The type is scout or battle.
     *
     * @return mixed|\Illuminate\Http\JsonResponse
     */
    public function index(Request $request, BattleLogTransformer $transformer, MailboxManager $manager)
    {
        /** @var \App\Models\User $user */
        $user = auth()->user();

        $type = $request->query('type');
        $newIds = [];

        foreach (['scout' => MailboxManager::ESPIONAGE, 'battle' => MailboxManager::BATTLES] as $name => $category) {
            if (! $type || $type === $name) {
                $newIds = array_merge($newIds, $manager->read($user, $category, BattleLogCreated::class));
            }
        }

        $logs = $transformer->transformCollection($user->paginateBattleLogs($type ? $type === 'scout' : null));

        return $logs->toArray() + ['new_ids' => $newIds];
    }
}
