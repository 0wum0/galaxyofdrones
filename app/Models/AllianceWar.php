<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class AllianceWar extends Model
{
    /**
     * The sides, also used for the winner.
     */
    const ATTACKER = 'attacker';
    const DEFENDER = 'defender';
    const DRAW = 'draw';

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
        'attacker_id' => 'int',
        'defender_id' => 'int',
        'attacker_points' => 'int',
        'defender_points' => 'int',
        'loot' => 'int',
        'is_announced' => 'bool',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function attacker()
    {
        return $this->belongsTo(Alliance::class, 'attacker_id');
    }

    public function defender()
    {
        return $this->belongsTo(Alliance::class, 'defender_id');
    }

    public function scores()
    {
        return $this->hasMany(AllianceWarScore::class);
    }

    /**
     * Get the wars of an alliance.
     */
    public function scopeOfAlliance($query, $allianceId)
    {
        return $query->where(fn ($query) => $query->where('attacker_id', $allianceId)->orWhere('defender_id', $allianceId));
    }

    /**
     * Get the side of the alliance.
     *
     * @return string|null
     */
    public function sideOf($allianceId)
    {
        return match (true) {
            ! $allianceId => null,
            $this->attacker_id === (int) $allianceId => static::ATTACKER,
            $this->defender_id === (int) $allianceId => static::DEFENDER,
            default => null,
        };
    }

    /**
     * Do the battles count at the moment?
     *
     * @return bool
     */
    public function isRunning()
    {
        return ! $this->finished_at && $this->started_at->lte(Carbon::now()) && $this->ended_at->isFuture();
    }

    /**
     * Get the other side.
     *
     * @return string
     */
    public static function opposite($side)
    {
        return $side === static::ATTACKER ? static::DEFENDER : static::ATTACKER;
    }
}
