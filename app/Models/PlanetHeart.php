<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A heart which a visitor has given to a planet in one week.
 *
 * @property int    $id
 * @property string $week
 * @property int    $planet_id
 * @property int    $owner_id
 * @property int    $user_id
 * @property bool   $is_counted
 *
 * @mixin \Eloquent
 */
class PlanetHeart extends Model
{
    use Relations\BelongsToPlanet,
        Relations\BelongsToUser;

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
        'is_counted' => 'bool',
    ];

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
