<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A sign where an account was used. The address can not be read out of it.
 */
class AccountTrace extends Model
{
    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id', 'created_at', 'updated_at',
    ];
}
