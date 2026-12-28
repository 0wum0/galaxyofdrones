<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A device which gets push messages.
 *
 * @property int                             $id
 * @property int                             $user_id
 * @property string                          $hash
 * @property string                          $endpoint
 * @property string                          $public_key
 * @property string                          $auth_token
 * @property array                           $types
 * @property int                             $failures
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 *
 * @mixin \Eloquent
 */
class PushSubscription extends Model
{
    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id', 'created_at', 'updated_at',
    ];

    /**
     * {@inheritdoc}
     */
    protected $hidden = [
        'endpoint', 'public_key', 'auth_token',
    ];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'types' => 'array',
    ];
}
