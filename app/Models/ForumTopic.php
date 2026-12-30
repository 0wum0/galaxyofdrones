<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A topic of the forum.
 *
 * @property int                             $id
 * @property int                             $category_id
 * @property int|null                        $user_id
 * @property string                          $title
 * @property string|null                     $status
 * @property bool                            $is_official
 * @property bool                            $is_pinned
 * @property bool                            $is_closed
 * @property int                             $post_count
 * @property int                             $last_post_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property ForumCategory                   $category
 * @property User|null                       $user
 * @property ForumPost|null                  $lastPost
 *
 * @mixin \Eloquent
 */
class ForumTopic extends Model
{
    /**
     * What becomes of an idea or a bug.
     */
    const STATUSES = ['open', 'planned', 'working', 'done', 'rejected'];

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
        'is_pinned' => 'bool',
        'is_closed' => 'bool',
        'post_count' => 'int',
        'last_post_id' => 'int',
    ];

    public function category()
    {
        return $this->belongsTo(ForumCategory::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function posts()
    {
        return $this->hasMany(ForumPost::class, 'topic_id');
    }

    public function lastPost()
    {
        return $this->belongsTo(ForumPost::class, 'last_post_id');
    }

    /**
     * Get the page with everything that is new, if it is this topic.
     */
    public function chronicle()
    {
        return $this->hasOne(Announcement::class);
    }

    /**
     * Count the posts again.
     */
    public function recount()
    {
        $this->update([
            'post_count' => $this->posts()->count(),
            'last_post_id' => (int) $this->posts()->max('id'),
        ]);
    }
}
