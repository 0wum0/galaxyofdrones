<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What a member of the team has done.
 *
 * @property int                             $id
 * @property int|null                        $user_id
 * @property string                          $action
 * @property string|null                     $text
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property User|null                       $user
 *
 * @mixin \Eloquent
 */
class TeamLog extends Model
{
    const UPDATED_AT = null;

    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id', 'created_at', 'updated_at',
    ];

    /**
     * Remember what has been done.
     */
    public static function write(User $user, $action, $text = null)
    {
        static::create(['user_id' => $user->id, 'action' => $action, 'text' => mb_substr((string) $text, 0, 2000)]);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
