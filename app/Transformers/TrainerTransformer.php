<?php

namespace App\Transformers;

use App\Game\QueueManager;

class TrainerTransformer extends Transformer
{
    /**
     * The unit transformer instance.
     *
     * @var UnitTransformer
     */
    protected $unitTransformer;

    /**
     * Constructor.
     */
    public function __construct(UnitTransformer $unitTransformer)
    {
        $this->unitTransformer = $unitTransformer;
    }

    /**
     * {@inheritdoc}
     *
     * @param \App\Models\Grid $item
     */
    public function transform($item)
    {
        $training = $item->training;

        return [
            'remaining' => $training
                ? $training->remaining
                : null,
            'quantity' => $training
                ? $training->quantity
                : null,
            'unit_id' => $training?->unit_id,
            'unit_name' => $training?->unit->translation('name'),
            'units' => $this->unitTransformer->transformCollection(
                $item->trainingUnits()
            ),
        ] + app(QueueManager::class)->trainingState($item);
    }
}
