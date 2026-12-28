<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UnitDesign extends Model
{
    use Relations\BelongsToUser;

    const SLOTS = ['slot_1', 'slot_2', 'slot_3'];

    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id', 'created_at', 'updated_at',
    ];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'changed_at' => 'datetime',
    ];

    /**
     * Get the modules of all slots.
     *
     * @return array
     */
    public function modules()
    {
        return array_map(fn ($slot) => $this->{$slot}, static::SLOTS);
    }

    /**
     * Get the unit.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }
}
