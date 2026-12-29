<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A category of the forum. The categories without a parent are the headings.
 *
 * @property int         $id
 * @property int|null    $parent_id
 * @property array       $name
 * @property array|null  $description
 * @property string      $image
 * @property int         $sort_order
 * @property string      $read_access
 * @property string      $topic_access
 * @property string      $reply_access
 * @property bool        $has_status
 *
 * @mixin \Eloquent
 */
class ForumCategory extends Model
{
    use Behaviors\Translatable;

    const ACCESS_ALL = 'all';
    const ACCESS_TEAM = 'team';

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
        'name' => 'json',
        'description' => 'json',
        'has_status' => 'bool',
    ];

    /**
     * Get the heading.
     */
    public function parent()
    {
        return $this->belongsTo(static::class, 'parent_id');
    }

    /**
     * Get the categories below the heading.
     */
    public function children()
    {
        return $this->hasMany(static::class, 'parent_id');
    }

    /**
     * Get the topics.
     */
    public function topics()
    {
        return $this->hasMany(ForumTopic::class, 'category_id');
    }

    /**
     * Can the player do it?
     *
     * @param string $access read, topic or reply
     *
     * @return bool
     */
    public function allows(User $user, $access)
    {
        if ($user->isTeam()) {
            return true;
        }

        return ! in_array(static::ACCESS_TEAM, [
            $this->{"{$access}_access"}, $this->read_access, $this->parent?->read_access,
        ], true);
    }
}
