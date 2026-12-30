<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What is new in the game: a window with the short texts and a message with
 * the long ones.
 *
 * @property int                             $id
 * @property string                          $image
 * @property array                           $content
 * @property array|null                      $translations
 * @property \Illuminate\Support\Carbon|null $published_at
 * @property string|null                     $mail_scope
 * @property \Illuminate\Support\Carbon|null $mailed_at
 * @property int|null                        $forum_topic_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Announcement extends Model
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
        'content' => 'array',
        'translations' => 'array',
        'published_at' => 'datetime',
        'mailed_at' => 'datetime',
    ];

    /**
     * Get the topic of the forum. It has everything that was ever new and is
     * never published as news.
     */
    public function topic()
    {
        return $this->belongsTo(ForumTopic::class, 'forum_topic_id');
    }
}
