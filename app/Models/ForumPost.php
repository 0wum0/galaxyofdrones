<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A post in a topic of the forum.
 *
 * @property int                             $id
 * @property int                             $topic_id
 * @property int|null                        $user_id
 * @property string                          $body
 * @property bool                            $is_official
 * @property \Illuminate\Support\Carbon|null $edited_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property ForumTopic                      $topic
 * @property User|null                       $user
 *
 * @mixin \Eloquent
 */
class ForumPost extends Model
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
        'is_official' => 'bool',
        'edited_at' => 'datetime',
    ];

    public function topic()
    {
        return $this->belongsTo(ForumTopic::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the players who like it.
     */
    public function likes()
    {
        return $this->belongsToMany(User::class, 'forum_likes', 'post_id', 'user_id')->withTimestamps();
    }
}
