<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * The stages with new looks which the players climb for some weeks.
 *
 * @property int         $id
 * @property string      $theme
 * @property int         $price        the price of the golden row in Solarion
 * @property int         $stage_points
 * @property Carbon      $starts_at
 * @property Carbon      $ended_at
 * @property Carbon|null $finished_at
 *
 * @mixin \Eloquent
 */
class Pass extends Model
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
        'price' => 'int',
        'stage_points' => 'int',
        'starts_at' => 'datetime',
        'ended_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function scores()
    {
        return $this->hasMany(PassScore::class);
    }

    /**
     * Get the name.
     *
     * @return string
     */
    public function getNameAttribute()
    {
        return trans("messages.pass.themes.{$this->theme}.name");
    }
}
