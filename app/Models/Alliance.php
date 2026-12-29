<?php

namespace App\Models;

use App\Game\MegastructureManager;
use App\Game\PictureManager;
use App\Game\StationManager;
use App\Game\WarManager;
use Illuminate\Database\Eloquent\Model;

class Alliance extends Model
{
    /**
     * The member role.
     *
     * @var int
     */
    const ROLE_MEMBER = 0;

    /**
     * The officer role.
     *
     * @var int
     */
    const ROLE_OFFICER = 1;

    /**
     * The leader role.
     *
     * @var int
     */
    const ROLE_LEADER = 2;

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
        'is_open' => 'bool',
        'boss_level' => 'int',
        'boss_summoned_at' => 'datetime',
        'energy' => 'int',
        'alert_until' => 'datetime',
    ];

    /**
     * {@inheritdoc}
     */
    protected static function booted()
    {
        static::deleting(function (Alliance $alliance) {
            app(WarManager::class)->dissolve($alliance);
            app(StationManager::class)->dissolve($alliance);

            foreach ($alliance->members as $member) {
                $member->update([
                    'alliance_id' => null,
                    'alliance_role' => static::ROLE_MEMBER,
                    'alliance_joined_at' => null,
                ]);

                app(MegastructureManager::class)->syncMember($member, $alliance->id);
            }
        });

        static::deleted(fn (Alliance $alliance) => app(PictureManager::class)->forget($alliance->logo));
    }

    /**
     * Get the members.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function members()
    {
        return $this->hasMany(User::class);
    }

    /**
     * Get the requests and invitations.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function requests()
    {
        return $this->hasMany(AllianceRequest::class);
    }

    /**
     * Get the messages.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function enemies()
    {
        return $this->hasMany(Enemy::class);
    }

    public function messages()
    {
        return $this->hasMany(AllianceMessage::class);
    }

    /**
     * Get everything the members have given each other.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function transfers()
    {
        return $this->hasMany(AllianceTransfer::class);
    }

    /**
     * Get the open wishes of the members.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function wishes()
    {
        return $this->hasMany(AllianceWish::class);
    }

    /**
     * The method below has the same name, so Laravel would look for a relation.
     *
     * @return string|null
     */
    public function getLogoAttribute($value)
    {
        return $value;
    }

    /**
     * Get the address of the logo.
     *
     * @return string
     */
    public function logo()
    {
        return PictureManager::url($this->logo) ?: PictureManager::url(PictureManager::DEFAULT_LOGO);
    }

    /**
     * Do all members defend themselves better at the moment?
     *
     * @return bool
     */
    public function isAlerted()
    {
        return $this->alert_until !== null && $this->alert_until->isFuture();
    }
}
