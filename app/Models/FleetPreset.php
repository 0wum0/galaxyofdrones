<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A fleet which the player has put together once to send it again and again.
 *
 * @property int    $id
 * @property int    $user_id
 * @property string $name
 * @property array  $quantity the number of ships by the id of the unit
 *
 * @mixin \Eloquent
 */
class FleetPreset extends Model
{
    use Relations\BelongsToUser;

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
        'user_id' => 'int',
        'quantity' => 'array',
    ];
}
