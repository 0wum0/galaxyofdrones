<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ListeningPost extends Model
{
    use Relations\BelongsToUser;

    /**
     * The target looks harmless.
     */
    const MODE_WEAK = 'weak';

    /**
     * The target looks dangerous.
     */
    const MODE_STRONG = 'strong';

    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id', 'created_at', 'updated_at',
    ];

    /**
     * {@inheritdoc}
     */
    protected $attributes = [
        'is_found' => false,
    ];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'strength' => 'int',
        'is_found' => 'bool',
        'report_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /**
     * Get the planet.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function planet()
    {
        return $this->belongsTo(Planet::class);
    }

    /**
     * Get the player who is watched.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function target()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the reports.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function reports()
    {
        return $this->hasMany(ListeningReport::class);
    }
}
