<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SeasonResult extends Model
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
        'place' => 'int',
        'level' => 'int',
        'planet_count' => 'int',
        'energy' => 'int',
        'solarion' => 'int',
    ];

    public function season()
    {
        return $this->belongsTo(Season::class);
    }
}
