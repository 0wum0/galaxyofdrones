<?php

namespace App\Http\Controllers\Api;

use App\Game\ContractManager;
use App\Game\FairnessManager;
use App\Game\MarketManager;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\Planet;
use App\Models\Resource;
use App\Models\Unit;
use App\Models\User;
use App\Transformers\ContractTransformer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ContractController extends Controller
{
    const PER_PAGE = 10;

    public function __construct(protected ContractManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the contracts.
     */
    public function index(Request $request, ContractTransformer $transformer, MarketManager $marketManager)
    {
        $data = $request->validate([
            'type' => 'nullable|in:delivery,scout,escort',
            'page' => 'nullable|integer|min:1',
            'own' => 'nullable|boolean',
        ]);

        $user = $request->user()->fresh();

        $contracts = Contract::with('user', 'resource', 'unit', 'planet.user', 'movement.start', 'movement.end', 'movement.resources')
            ->when($data['own'] ?? false,
                fn ($query) => $query->where('user_id', $user->id),
                fn ($query) => $query->open()->where('user_id', '!=', $user->id)->visibleTo($user)
            )
            ->when($data['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->orderByDesc('id')
            ->paginate(static::PER_PAGE);

        return [
            'is_enabled' => (bool) config('game.contract.is_enabled'),
            'is_bounty_enabled' => (bool) config('game.fairness.is_bounty_enabled'),
            'energy' => $user->energy,
            'fee' => (float) $marketManager->fee($user),
            'min_factor' => (float) config('game.market.min_factor'),
            'max_factor' => (float) config('game.market.max_factor'),
            'scout_min' => (int) config('game.contract.scout_min'),
            'scout_max' => (int) config('game.contract.scout_max'),
            'bounty_min' => FairnessManager::MIN_BOUNTY,
            'limit' => (int) config('game.contract.limit'),
            'own_count' => Contract::where('user_id', $user->id)->count(),
            'contracts' => $transformer->transformCollection($contracts),
            'items' => $marketManager->items($user),
        ];
    }

    /**
     * Create a contract or place a bounty.
     */
    public function store(Request $request, FairnessManager $fairnessManager)
    {
        $data = $request->validate([
            'type' => 'required|in:delivery,scout,bounty,escort',
            'reward' => 'required|integer|min:1|max:9000000000000000',
            'kind' => 'required_if:type,delivery|in:resource,unit',
            'id' => ['required_if:type,delivery', 'integer', Rule::exists($request->input('kind') === 'unit' ? 'units' : 'resources', 'id')],
            'movement_id' => 'required_if:type,escort|integer',
            'quantity' => 'required_if:type,delivery,escort|integer|min:1|max:4000000000',
            'planet_id' => 'required_if:type,scout|integer|exists:planets,id',
            'username' => 'required_if:type,bounty|string',
        ]);

        $user = $request->user()->fresh();
        $reward = (int) $data['reward'];

        if ($data['type'] === 'delivery') {
            $item = $data['kind'] === 'unit' ? Unit::find($data['id']) : Resource::find($data['id']);

            $this->manager->requestDelivery($user, $item, (int) $data['quantity'], $reward);
        } elseif ($data['type'] === 'scout') {
            $this->manager->requestScout($user, Planet::find($data['planet_id']), $reward);
        } elseif ($data['type'] === 'escort') {
            $this->manager->requestEscort($user, $data['movement_id'], (int) $data['quantity'], $reward);
        } else {
            if (! config('game.contract.is_enabled')) {
                throw ValidationException::withMessages(['contract' => trans('messages.contract.disabled')]);
            }

            $target = User::where('username', $data['username'])->whereNotNull('started_at')->where('is_enabled', true)->first();

            $this->manager->checkTarget($user, $target, 'username');
            $fairnessManager->place($user, $target, $reward);
        }
    }

    /**
     * Deliver the wanted item.
     */
    public function deliver(Request $request, $contract)
    {
        $data = $request->validate(['quantity' => 'required|integer|min:1|max:4000000000']);

        $this->manager->deliver($request->user(), $contract, (int) $data['quantity']);
    }

    /**
     * Take back the own contract.
     */
    public function destroy(Request $request, $contract)
    {
        $this->manager->cancel($request->user(), $contract);
    }
}
