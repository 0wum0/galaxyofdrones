<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sector extends Model
{
    const NEBULA = 'nebula';
    const ASTEROIDS = 'asteroids';
    const PULSAR = 'pulsar';

    const TYPES = [self::NEBULA, self::ASTEROIDS, self::PULSAR];

    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id', 'created_at', 'updated_at',
    ];

    /**
     * Is the position inside of the sector?
     *
     * @return bool
     */
    public function contains($x, $y)
    {
        return ($this->x - $x) ** 2 + ($this->y - $y) ** 2 <= $this->radius ** 2;
    }

    /**
     * Get the name attribute.
     *
     * @return string
     */
    public function getNameAttribute()
    {
        return trans("messages.discovery.sectors.{$this->type}.name");
    }
}
