<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A skin which the player has bought.
 *
 * @property int    $id
 * @property int    $user_id
 * @property string $slot
 * @property string $type
 * @property int    $solarion the paid price
 *
 * @mixin \Eloquent
 */
class Skin extends Model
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
        'solarion' => 'int',
    ];
}
