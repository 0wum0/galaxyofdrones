<?php

namespace App\Transformers;

use App\Game\SensorManager;

class ScoutTransformer extends Transformer
{
    /**
     * The movement transformer instance.
     *
     * @var MovementScoutTransformer
     */
    protected $movementTransformer;

    /**
     * Constructor.
     */
    public function __construct(MovementScoutTransformer $movementTransformer)
    {
        $this->movementTransformer = $movementTransformer;
    }

    /**
     * {@inheritdoc}
     *
     * @param \App\Models\Grid $item
     */
    public function transform($item)
    {
        $sensorManager = app(SensorManager::class);
        $range = $sensorManager->rangeOf($item->planet);
        $user = $item->planet->user;

        return [
            'sensor' => $sensorManager->isEnabled() ? [
                'range' => $range,
                'levels' => array_map(fn ($level) => [
                    'level' => $level,
                    'range' => $sensorManager->range($user, $level),
                ], range(0, max($item->level, $item->building->end_level))),
            ] : null,
            'incoming_movements' => $this->movementTransformer->transformCollection(
                $item->planet->findIncomingMovements()
            ),
            'outgoing_movements' => $this->movementTransformer->transformCollection(
                $item->planet->findOutgoingMovements()
            ),
        ];
    }
}
