<?php

namespace App\Transformers;

use App\Game\EventManager;
use App\Game\TechnologyManager;
use App\Models\Expedition;
use App\Models\Unit;

class ExpeditionTransformer extends Transformer
{
    /**
     * {@inheritdoc}
     *
     * @param Expedition $item
     */
    public function transform($item)
    {
        $factor = app(EventManager::class)->factor(EventManager::MISSION)
            * app(TechnologyManager::class)->factor($item->user, TechnologyManager::FIELDWORK);

        return [
            'id' => $item->id,
            'star' => $item->star->name,
            'solarion' => $item->solarion,
            'experience' => (int) round($item->experience * $factor),
            'remaining' => $item->remaining,
            'units' => $this->units($item),
        ];
    }

    /**
     * Get the units.
     *
     * @return array
     */
    protected function units(Expedition $expedition)
    {
        return $expedition->units->transform(function (Unit $unit) {
            return [
                'id' => $unit->id,
                'name' => $unit->translation('name'),
                'description' => $unit->translation('description'),
                'quantity' => $unit->pivot->quantity,
            ];
        });
    }
}
