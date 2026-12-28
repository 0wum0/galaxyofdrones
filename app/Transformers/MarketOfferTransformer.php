<?php

namespace App\Transformers;

use App\Game\MarketManager;

class MarketOfferTransformer extends Transformer
{
    public function __construct(protected MarketManager $manager)
    {
    }

    /**
     * {@inheritdoc}
     *
     * @param \App\Models\MarketOffer $item
     */
    public function transform($item)
    {
        return [
            'id' => $item->id,
            'kind' => $item->resource_id ? 'resource' : 'unit',
            'item' => [
                'id' => $item->item->id,
                'name' => $item->item->translation('name'),
            ],
            'quantity' => $item->quantity,
            'price' => $item->price,
            'unit_price' => round($item->price / max(1, $item->quantity), 2),
            'income' => $this->manager->income($item->price, $item->user),
            'username' => $item->user->username,
            'is_own' => $item->user_id === auth()->id(),
            'expires_at' => $item->expires_at?->toDateTimeString(),
        ];
    }
}
