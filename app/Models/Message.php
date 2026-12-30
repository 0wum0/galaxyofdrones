<?php

namespace App\Models;

use App\Game\VoiceManager;
use App\Support\Language;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Message.
 *
 * @property int                             $id
 * @property int|null                        $sender_id
 * @property int                             $recipient_id
 * @property int|null                        $mission_id
 * @property string                          $message
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \App\Models\User                $recipient
 * @property \App\Models\User                $sender
 *
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Message newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Message newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Message query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Message whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Message whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Message whereMessage($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Message whereRecipientId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Message whereSenderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Message whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class Message extends Model
{
    use HasFactory;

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
        'link' => 'array',
    ];

    /**
     * {@inheritdoc}
     */
    protected static function booted()
    {
        // The game does not always speak the language of the reader.
        static::creating(function (self $message) {
            if (! $message->sender_id || $message->sender?->is_bot) {
                $message->message = Language::for($message->recipient, $message->message);
            }
        });

        static::created(function (self $message) {
            if ($message->sender_id != $message->recipient_id) {
                app(VoiceManager::class)->say(
                    $message->recipient, VoiceManager::MESSAGE, $message->sender ? 'message_from' : 'message', ['name' => $message->sender?->username]
                );
            }
        });
    }

    /**
     * Get the sender.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * Get what is new in the game.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function announcement()
    {
        return $this->belongsTo(Announcement::class);
    }

    /**
     * Get the mission.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function mission()
    {
        return $this->belongsTo(Mission::class);
    }

    /**
     * Only the messages between the two players.
     */
    public function scopeBetween(Builder $query, User $first, User $second)
    {
        $query->where(function (Builder $query) use ($first, $second) {
            $query->where(fn ($query) => $query->where('sender_id', $first->id)->where('recipient_id', $second->id))
                ->orWhere(fn ($query) => $query->where('sender_id', $second->id)->where('recipient_id', $first->id));
        });
    }

    /**
     * Get the recipient.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function recipient()
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }
}
