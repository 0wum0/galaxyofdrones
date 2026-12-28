<?php

namespace App\Http\Controllers\Api;

use App\Game\MarketManager;
use App\Game\StorageManager;
use App\Http\Controllers\Controller;
use App\Models\MarketOffer;
use App\Models\Resource;
use App\Models\Unit;
use App\Transformers\MarketOfferTransformer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MarketController extends Controller
{
    const PER_PAGE = 10;

    public function __construct(protected MarketManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the offers and the goods of the player.
     */
    public function index(Request $request, MarketOfferTransformer $transformer, StorageManager $storageManager)
    {
        $data = $request->validate([
            'item' => ['nullable', 'string', 'regex:/^(resource|unit)(-\d{1,9})?$/'],
            'sort' => 'nullable|in:new,price',
            'page' => 'nullable|integer|min:1',
            'own' => 'nullable|boolean',
        ]);

        $user = $request->user()->fresh();
        [$kind, $id] = array_pad(explode('-', $data['item'] ?? ''), 2, null);
        $isOwn = (bool) ($data['own'] ?? false);

        $offers = MarketOffer::with('user.technologies', 'resource', 'unit')
            ->when($isOwn, fn ($query) => $query->where('user_id', $user->id))
            ->when(! $isOwn, fn ($query) => $query->open()->where('user_id', '!=', $user->id))
            ->when(! $isOwn && $kind, fn ($query) => $query->whereNotNull("{$kind}_id"))
            ->when(! $isOwn && $id, fn ($query) => $query->where("{$kind}_id", $id))
            ->when(($data['sort'] ?? '') === 'price', fn ($query) => $query->orderByRaw('price / quantity'))
            ->orderByDesc('id')
            ->paginate(static::PER_PAGE);

        $resources = $storageManager->resourceQuantities($user);
        $units = $storageManager->unitQuantities($user);

        return [
            'is_enabled' => (bool) config('game.market.is_enabled'),
            'energy' => $user->energy,
            'fee' => (float) app(MarketManager::class)->fee($user),
            'min_factor' => (float) config('game.market.min_factor'),
            'max_factor' => (float) config('game.market.max_factor'),
            'offer_limit' => app(MarketManager::class)->offerLimit($user),
            'own_count' => MarketOffer::where('user_id', $user->id)->count(),
            'offers' => $transformer->transformCollection($offers),
            'items' => Resource::newModelInstance()->findAllOrderBySortOrder()
                ->map(fn (Resource $resource) => $this->item('resource', $resource, $resources))
                ->toBase()
                ->concat(Unit::newModelInstance()->findAllOrderBySortOrder()->map(fn (Unit $unit) => $this->item('unit', $unit, $units)))
                ->values(),
        ];
    }

    /**
     * Offer something.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'kind' => 'required|in:resource,unit',
            'id' => ['required', 'integer', Rule::exists($request->input('kind') === 'unit' ? 'units' : 'resources', 'id')],
            'quantity' => 'required|integer|min:1|max:4000000000',
            'price' => 'required|integer|min:1|max:9000000000000000',
        ]);

        $item = $data['kind'] === 'unit' ? Unit::find($data['id']) : Resource::find($data['id']);

        $this->manager->create($request->user(), $item, (int) $data['quantity'], (int) $data['price']);
    }

    /**
     * Buy an offer.
     */
    public function buy(Request $request, $offer)
    {
        $this->manager->buy($request->user(), $offer);
    }

    /**
     * Withdraw an offer.
     */
    public function destroy(Request $request, $offer)
    {
        $this->manager->cancel($request->user(), $offer);
    }

    protected function item($kind, $item, array $quantities)
    {
        return [
            'key' => "{$kind}-{$item->id}",
            'kind' => $kind,
            'id' => $item->id,
            'name' => $item->translation('name'),
            'value' => $this->manager->value($item),
            'available' => (int) ($quantities['storage']->get($item->id, 0) + $quantities['planet']->get($item->id, 0)),
        ];
    }
}
