<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ListeningReport extends Model
{
    const VERDICT_REAL = 'real';
    const VERDICT_FAKE = 'fake';
    const VERDICT_UNCLEAR = 'unclear';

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
        'data' => 'array',
        'is_fake' => 'bool',
    ];

    /**
     * Get the post.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function post()
    {
        return $this->belongsTo(ListeningPost::class, 'listening_post_id');
    }
}
