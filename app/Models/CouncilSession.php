<?php

namespace App\Models;

use App\Game\CouncilManager;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class CouncilSession extends Model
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
        'laws' => 'array',
        'voting_ended_at' => 'datetime',
        'counted_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    /**
     * {@inheritdoc}
     */
    protected static function booted()
    {
        $forget = fn () => app(CouncilManager::class)->forget();

        static::saved($forget);
        static::deleted($forget);
    }

    /**
     * Can the alliances vote?
     *
     * @return bool
     */
    public function isVoting()
    {
        return ! $this->counted_at && $this->voting_ended_at > Carbon::now();
    }

    /**
     * Does the law work?
     *
     * @return bool
     */
    public function isActive()
    {
        return $this->law && $this->counted_at && $this->ended_at > Carbon::now();
    }

    /**
     * Get the votes.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function votes()
    {
        return $this->hasMany(CouncilVote::class);
    }
}
