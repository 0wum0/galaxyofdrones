<?php

namespace App\Transformers;

use App\Game\StorageManager;
use Illuminate\Contracts\Auth\Factory as Auth;

class UnitExpeditionTransformer extends Transformer
{
    /**
     * The auth instance.
     *
     * @var Auth
     */
    protected $auth;

    /**
     * The quantities on the mothership and the capital.
     *
     * @var array|null
     */
    protected $quantities;

    /**
     * Constructor.
     */
    public function __construct(Auth $auth)
    {
        $this->auth = $auth;
    }

    /**
     * {@inheritdoc}
     *
     * @param \App\Models\Unit $item
     */
    public function transform($item)
    {
        /** @var \App\Models\User $user */
        $this->quantities ??= app(StorageManager::class)->unitQuantities($this->auth->guard()->user());

        return [
            'id' => $item->id,
            'name' => $item->translation('name'),
            'description' => $item->translation('description'),
            'quantity' => $this->quantities['storage']->get($item->id, 0),
            'planet_quantity' => $this->quantities['planet']->get($item->id, 0),
        ];
    }
}
