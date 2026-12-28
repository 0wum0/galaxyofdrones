<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A waiting push message.
 *
 * @property int                             $id
 * @property int                             $user_id
 * @property string                          $type
 * @property string                          $title
 * @property string                          $text
 * @property int                             $attempts
 * @property \Illuminate\Support\Carbon|null $created_at
 *
 * @mixin \Eloquent
 */
class PushMessage extends Model
{
    const UPDATED_AT = null;

    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id', 'created_at',
    ];
}
