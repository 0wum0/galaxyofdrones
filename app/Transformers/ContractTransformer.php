<?php

namespace App\Transformers;

use App\Game\MarketManager;
use App\Models\Contract;

class ContractTransformer extends Transformer
{
    public function __construct(protected MarketManager $marketManager)
    {
    }

    /**
     * {@inheritdoc}
     *
     * @param Contract $item
     */
    public function transform($item)
    {
        return [
            'id' => $item->id,
            'type' => $item->type,
            'username' => $item->user->username,
            'is_own' => $item->user_id === auth()->id(),
            'reward' => $item->deposit,
            'income' => $this->marketManager->income($item->deposit, auth()->user()),
            'quantity' => $item->quantity,
            'delivered' => $item->delivered,
            'remaining' => $item->remaining,
            'item' => $item->item ? [
                'key' => ($item->unit_id ? 'unit-' : 'resource-').$item->item->id,
                'kind' => $item->unit_id ? 'unit' : 'resource',
                'id' => $item->item->id,
                'name' => $item->item->translation('name'),
            ] : null,
            'planet' => $item->planet ? [
                'id' => $item->planet->id,
                'name' => $item->planet->display_name,
                'x' => $item->planet->x,
                'y' => $item->planet->y,
                'resource_id' => $item->planet->resource_id,
                'username' => $item->planet->user?->username,
            ] : null,
            'convoy' => $item->movement ? [
                'id' => $item->movement->id,
                'start' => $item->movement->start->display_name,
                'end' => $item->movement->end->display_name,
                'remaining' => $item->movement->remaining,
            ] : null,
            'expires_at' => $item->expires_at?->toDateTimeString(),
        ];
    }
}
