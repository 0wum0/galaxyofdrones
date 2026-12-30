<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One of the most beautiful planets of a week.
 *
 * @property int    $id
 * @property string $week
 * @property int    $place
 * @property int    $planet_id
 * @property int    $user_id
 * @property string $name
 * @property int    $hearts
 *
 * @mixin \Eloquent
 */
class PlanetAward extends Model
{
    use Relations\BelongsToPlanet,
        Relations\BelongsToUser;

    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id', 'created_at', 'updated_at',
    ];
}
