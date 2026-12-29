<?php

namespace App\Models;

use App\Game\TerritoryManager;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * A square of the starmap which belongs to an alliance.
 *
 * @property int      $id
 * @property int      $x           the column, not a coordinate
 * @property int      $y
 * @property int      $alliance_id
 * @property int      $points
 * @property Carbon   $taken_at
 * @property Alliance $alliance
 *
 * @mixin \Eloquent
 */
class Territory extends Model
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
    protected $casts = [
        'x' => 'int',
        'y' => 'int',
        'alliance_id' => 'int',
        'points' => 'int',
        'taken_at' => 'datetime',
    ];

    public function alliance()
    {
        return $this->belongsTo(Alliance::class);
    }

    /**
     * Get the name, for example "C-7".
     *
     * @return string
     */
    public function getNameAttribute()
    {
        return TerritoryManager::name($this->x, $this->y);
    }
}
