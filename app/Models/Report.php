<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The report of a player about another one.
 *
 * @property int                             $id
 * @property int                             $user_id
 * @property int|null                        $reporter_id
 * @property string                          $type
 * @property string                          $reason
 * @property string|null                     $text
 * @property string|null                     $content
 * @property int|null                        $content_id
 * @property bool                            $is_season
 * @property string|null                     $action
 * @property string|null                     $note
 * @property int|null                        $closed_by
 * @property \Illuminate\Support\Carbon|null $closed_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property User                            $user
 * @property User|null                       $reporter
 *
 * @mixin \Eloquent
 */
class Report extends Model
{
    const TYPES = ['profile', 'message', 'chat', 'global', 'post'];
    const REASONS = ['insult', 'hate', 'threat', 'spam', 'cheating', 'name', 'other'];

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
        'is_season' => 'bool',
        'closed_at' => 'datetime',
    ];

    /**
     * Get the reported player.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the player who has written the report.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function reporter()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the member of the team who has decided it.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function closer()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
