<?php

namespace App\Models;

use App\Game\EventManager;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * A bonus for all players which is limited in time.
 */
class GalaxyEvent extends Model
{
    const STATE_PLANNED = 0;

    const STATE_RUNNING = 1;

    const STATE_FINISHED = 2;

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
        'bonus' => 'int',
        'state' => 'int',
        'starts_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    /**
     * {@inheritdoc}
     */
    protected static function booted()
    {
        $forget = fn () => app(EventManager::class)->forget();

        static::saved($forget);
        static::deleted(function (self $event) use ($forget) {
            $forget();

            if ($event->type === EventManager::ECLIPSE && $event->state === static::STATE_RUNNING) {
                app(EventManager::class)->syncMoons();
            }
        });
    }

    /**
     * Get the name.
     *
     * @return string
     */
    public function getNameAttribute()
    {
        return trans("messages.event.types.{$this->type}.name");
    }

    /**
     * Get the description.
     *
     * @return string
     */
    public function getDescriptionAttribute()
    {
        return trans("messages.event.types.{$this->type}.description", ['bonus' => $this->bonus]);
    }

    /**
     * Is it active at the moment?
     *
     * @return bool
     */
    public function isRunning()
    {
        return $this->starts_at <= Carbon::now() && $this->ended_at > Carbon::now();
    }
}
