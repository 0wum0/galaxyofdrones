<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * The competition of one week.
 *
 * @property int         $id
 * @property string      $type
 * @property Carbon      $starts_at
 * @property Carbon      $ended_at
 * @property Carbon|null $finished_at
 *
 * @mixin \Eloquent
 */
class Tournament extends Model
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
        'starts_at' => 'datetime',
        'ended_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function scores()
    {
        return $this->hasMany(TournamentScore::class);
    }

    /**
     * Get the name.
     *
     * @return string
     */
    public function getNameAttribute()
    {
        return trans("messages.tournament.types.{$this->type}.name");
    }

    /**
     * Is it active at the moment?
     *
     * @return bool
     */
    public function isRunning()
    {
        return ! $this->finished_at && $this->starts_at <= Carbon::now() && $this->ended_at > Carbon::now();
    }
}
