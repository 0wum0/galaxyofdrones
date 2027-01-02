<?php

namespace App\Models;

use App\Events\UserUpdated;
use App\Game\FriendManager;
use App\Game\NewsManager;
use App\Game\PictureManager;
use App\Game\WearManager;
use App\Support\Language;
use App\Support\Universe;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Notifications\Dispatcher as NotificationDispatcher;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailerException;
use Symfony\Component\Mime\Exception\ExceptionInterface as MimeException;

/**
 * User.
 *
 * @property int                                                                                                       $id
 * @property int|null                                                                                                  $capital_id
 * @property int|null                                                                                                  $current_id
 * @property string                                                                                                    $username
 * @property string                                                                                                    $email
 * @property \Illuminate\Support\Carbon|null                                                                           $email_verified_at
 * @property string                                                                                                    $password
 * @property string|null                                                                                               $remember_token
 * @property bool                                                                                                      $is_enabled
 * @property int                                                                                                       $energy
 * @property int                                                                                                       $solarion
 * @property int                                                                                                       $experience
 * @property int                                                                                                       $production_rate
 * @property float                                                                                                     $penalty_rate
 * @property bool                                                                                                      $is_notification_enabled
 * @property \Illuminate\Support\Carbon|null                                                                           $last_login
 * @property \Illuminate\Support\Carbon|null                                                                           $last_capital_changed
 * @property \Illuminate\Support\Carbon|null                                                                           $last_energy_changed
 * @property \Illuminate\Support\Carbon|null                                                                           $started_at
 * @property \Illuminate\Support\Carbon|null                                                                           $donated_at
 * @property \Illuminate\Support\Carbon|null                                                                           $created_at
 * @property \Illuminate\Support\Carbon|null                                                                           $updated_at
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\BattleLog[]                                          $attackBattleLogs
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\Block[]                                              $blocks
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\Bookmark[]                                           $bookmarks
 * @property \App\Models\Planet|null                                                                                   $capital
 * @property \Illuminate\Database\Eloquent\Collection|\Laravel\Passport\Client[]                                       $clients
 * @property \App\Models\Planet|null                                                                                   $current
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\BattleLog[]                                          $defenseBattleLogs
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\ExpeditionLog[]                                      $expeditionLogs
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\Expedition[]                                         $expeditions
 * @property int                                                                                                       $capital_change_remaining
 * @property int                                                                                                       $level
 * @property int                                                                                                       $level_experience
 * @property int                                                                                                       $next_level
 * @property int                                                                                                       $next_level_experience
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\Message[]                                            $messages
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\MissionLog[]                                         $missionLogs
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\Mission[]                                            $missions
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\Movement[]                                           $movements
 * @property \Illuminate\Notifications\DatabaseNotificationCollection|\Illuminate\Notifications\DatabaseNotification[] $notifications
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\Planet[]                                             $planets
 * @property \App\Models\Rank                                                                                          $rank
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\Research[]                                           $researches
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\Resource[]                                           $resources
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\Shield[]                                             $shields
 * @property \Illuminate\Database\Eloquent\Collection|\Laravel\Passport\Token[]                                        $tokens
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\Unit[]                                               $units
 *
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereCapitalId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereCurrentId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereDonatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereEmailVerifiedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereEnergy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereExperience($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereIsEnabled($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereIsNotificationEnabled($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereLastCapitalChanged($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereLastEnergyChanged($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereLastLogin($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User wherePenaltyRate($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereProductionRate($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereSolarion($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereStartedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\User whereUsername($value)
 * @mixin \Eloquent
 */
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail, OAuthenticatable
{
    use HasApiTokens,
        HasFactory,
        Notifiable,
        Concerns\CanChangeCapital,
        Concerns\CanOccupy,
        Concerns\HasEnergy,
        Concerns\HasExperience,
        Concerns\HasPenaltyRate,
        Concerns\HasResearchable,
        Concerns\HasSolarion,
        Concerns\HasVacation,
        Queries\FindAvailableResource,
        Queries\FindAvailableUnits,
        Queries\FindByBlocked,
        Queries\FindByIdOrUsername,
        Queries\FindByUsername,
        Queries\FindExpeditionStar,
        Queries\FindFleets,
        Queries\FindIncomingUserAttackMovements,
        Queries\FindMissionResources,
        Queries\FindNotDonated,
        Queries\FindNotExpiredExpeditions,
        Queries\FindNotExpiredMissions,
        Queries\FindNotExpiredShields,
        Queries\FindPlanetsOrderByName,
        Queries\FindResearchedResources,
        Queries\FindUnitsOrderBySortOrder,
        Queries\IncomingUserAttackMovementCount,
        Queries\LosingBattleLogCount,
        Queries\WinningBattleLogCount,
        Queries\PaginateBattleLogs,
        Queries\PaginateExpeditionLogs,
        Queries\PaginateMessages,
        Queries\PaginateMissionLogs,
        Queries\PaginatePlanets,
        Relations\HasOneRank,
        Relations\HasManyBlock,
        Relations\HasManyBookmark,
        Relations\HasManyPlanet,
        Relations\HasManyMovement,
        Relations\HasManyResearch,
        Relations\HasManyMission,
        Relations\HasManyMissionLog,
        Relations\HasManyExpedition,
        Relations\HasManyExpeditionLog;

    /**
     * The only player who can be an administrator.
     *
     * @var int
     */
    const ADMIN_ID = 1;

    /**
     * The roles in the team.
     */
    const ROLE_ADMIN = 'admin';
    const ROLE_MODERATOR = 'moderator';

    /**
     * Only the first player, nobody can get this one.
     */
    const RANK_OWNER = 'owner';
    const ROLES = [self::ROLE_ADMIN, self::ROLE_MODERATOR];

    /**
     * {@inheritdoc}
     */
    protected $attributes = [
        'is_enabled' => true,
        'energy' => 1000,
        'solarion' => 0,
        'experience' => 0,
        'production_rate' => 0,
        'upkeep_rate' => 0,
        'fleet_supply' => 0,
        'bounty' => 0,
        'penalty_rate' => 0,
        'is_notification_enabled' => true,
        'is_online_visible' => true,
        'tutorial_step' => 0,
        'login_streak' => 0,
        'login_record' => 0,
        'login_shields' => 0,
        'alliance_role' => 0,
        'alliance_read_id' => 0,
    ];

    /**
     * {@inheritdoc}
     */
    protected $hidden = [
        'password', 'remember_token', 'discord_webhook', 'two_factor_secret', 'two_factor_codes', 'two_factor_step',
    ];

    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id', 'is_admin', 'role', 'muted_until', 'is_bot', 'bot_skill', 'bot_behavior', 'bot_next_at', 'remember_token', 'created_at', 'updated_at',
        'two_factor_secret', 'two_factor_codes', 'two_factor_step', 'two_factor_at',
    ];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'last_login' => 'datetime',
        'skins' => 'array',
        'seen_at' => 'datetime',
        'away_since' => 'datetime',
        'banned_until' => 'datetime',
        'muted_until' => 'datetime',
        'pirate_spawned_at' => 'datetime',
        'wreck_spawned_at' => 'datetime',
        'swept_at' => 'datetime',
        'last_capital_changed' => 'datetime',
        'last_energy_changed' => 'datetime',
        'started_at' => 'datetime',
        'protected_until' => 'datetime',
        'vacation_started_at' => 'datetime',
        'vacation_until' => 'datetime',
        'return_consent_at' => 'datetime',
        'return_asked_at' => 'datetime',
        'return_sent_at' => 'datetime',
        'return_stage' => 'int',
        'two_factor_secret' => 'encrypted',
        'two_factor_codes' => 'encrypted:array',
        'two_factor_step' => 'int',
        'two_factor_at' => 'datetime',
        'vacation_reminded_at' => 'datetime',
        'bounty' => 'int',
        'bounty_raised_at' => 'datetime',
        'fleet_supply' => 'int',
        'upkeep_rate' => 'int',
        'donated_at' => 'datetime',
        'sync_version' => 'int',
        'is_enabled' => 'bool',
        'is_admin' => 'bool',
        'is_bot' => 'bool',
        'bot_skill' => 'int',
        'bot_behavior' => 'int',
        'bot_next_at' => 'datetime',
        'email_verified_at' => 'datetime',
        'discord_webhook' => 'encrypted',
        'discord_types' => 'array',
        'is_notification_enabled' => 'bool',
        'is_online_visible' => 'bool',
        'tutorial_step' => 'int',
        'menu_seen' => 'array',
        'campaign_step' => 'int',
        'campaign_base' => 'int',
        'is_tutorial_hidden' => 'bool',
        'login_streak' => 'int',
        'login_record' => 'int',
        'login_shields' => 'int',
        'alliance_role' => 'int',
        'alliance_joined_at' => 'datetime',
        'alliance_read_id' => 'int',
    ];

    /**
     * {@inheritdoc}
     */
    protected static function booted()
    {
        // Whoever has a new password wants to lock out the others.
        static::updated(function (self $user) {
            if ($user->wasChanged('password') && ! Universe::isSeason()) {
                app(WearManager::class)->forget($user);
            }
        });
    }

    /**
     * Get the language of the mails.
     *
     * @return string
     */
    public function preferredLocale()
    {
        return Language::of($this);
    }

    /**
     * {@inheritdoc}
     */
    public function hasVerifiedEmail()
    {
        return ! config('auth.verify_email') || parent::hasVerifiedEmail();
    }

    /**
     * {@inheritdoc}
     */
    public function sendEmailVerificationNotification()
    {
        if (config('auth.verify_email')) {
            parent::sendEmailVerificationNotification();
        }
    }

    /**
     * Get the capital.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function capital()
    {
        return $this->belongsTo(Planet::class, 'capital_id');
    }

    /**
     * Get the current.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function current()
    {
        return $this->belongsTo(Planet::class, 'current_id');
    }

    /**
     * Get the attack battle logs.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function attackBattleLogs()
    {
        return $this->hasMany(BattleLog::class, 'attacker_id');
    }

    /**
     * Get the defense battle logs.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function defenseBattleLogs()
    {
        return $this->hasMany(BattleLog::class, 'defender_id');
    }

    /**
     * Get the shields.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasManyThrough
     */
    public function shields()
    {
        return $this->hasManyThrough(Shield::class, Planet::class);
    }

    /**
     * Get the messages.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function messages()
    {
        return $this->hasMany(Message::class, 'recipient_id');
    }

    /**
     * Get the resources.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function resources()
    {
        return $this->belongsToMany(Resource::class)
            ->withPivot('is_researched', 'quantity')
            ->withTimestamps();
    }

    /**
     * Get the units.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function units()
    {
        return $this->belongsToMany(Unit::class)
            ->withPivot('is_researched', 'quantity')
            ->withTimestamps();
    }

    /**
     * {@inheritdoc}
     *
     * The interface uses the username in the urls.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        if ($field === null && $user = static::where('username', $value)->first()) {
            return $user;
        }

        return parent::resolveRouteBinding($value, $field);
    }

    /**
     * Is started?
     *
     * @return bool
     */
    public function isStarted()
    {
        return ! empty($this->started_at);
    }

    /**
     * Is administrator?
     *
     * @return bool
     */
    public function isAdmin()
    {
        return $this->id === static::ADMIN_ID && $this->is_admin && $this->is_enabled;
    }

    /**
     * Get the role in the team. The game admins can open a small part of
     * the admin panel, everything else belongs to the first player.
     *
     * @return string|null
     */
    public function teamRole()
    {
        if ($this->isAdmin()) {
            return static::ROLE_ADMIN;
        }

        return $this->is_enabled && in_array($this->role, static::ROLES, true) ? $this->role : null;
    }

    /**
     * Get what the other players see. The operator is more than a game admin.
     *
     * @return string|null
     */
    public function teamRank()
    {
        // A season does not know the team, its players have the same ids.
        if (Universe::isSeason()) {
            return static::ranksInSeason()[$this->id] ?? null;
        }

        return $this->isAdmin() ? static::RANK_OWNER : $this->teamRole();
    }

    /**
     * Get the whole team, the most important ones first.
     *
     * @return array the ranks by the ids of the players
     */
    public static function teamRanks()
    {
        $order = [static::RANK_OWNER, static::ROLE_ADMIN, static::ROLE_MODERATOR];

        return Universe::inMain(fn () => static::whereKey(static::ADMIN_ID)
            ->orWhereIn('role', static::ROLES)
            ->orderBy('username')
            ->get()
            ->mapWithKeys(fn (self $user) => [$user->id => $user->teamRank()])
            ->filter()
            ->sortBy(fn ($rank) => array_search($rank, $order, true))
            ->all());
    }

    /**
     * Many players are shown at once, but the team is only needed once.
     *
     * @return array
     */
    protected static function ranksInSeason()
    {
        return once(fn () => static::teamRanks());
    }

    /**
     * Does the player belong to the team?
     *
     * @return bool
     */
    public function isTeam()
    {
        return $this->teamRole() !== null;
    }

    /**
     * Can the player do everything the team can do?
     *
     * @return bool
     */
    public function isTeamAdmin()
    {
        return $this->teamRole() === static::ROLE_ADMIN;
    }

    /**
     * Can the player decide about the account of somebody else? Only the
     * administrator decides about the team, also if a member is blocked.
     *
     * @return bool
     */
    public function canModerate(self $user)
    {
        return $this->isTeam()
            && ! $user->is($this)
            && $user->id !== static::ADMIN_ID
            && (! $user->role || $this->isAdmin());
    }

    /**
     * Is the player not allowed to write in the forum at the moment?
     *
     * @return bool
     */
    public function isMuted()
    {
        return $this->muted_until !== null && $this->muted_until->isFuture();
    }

    /**
     * The method below has the same name, so Laravel would look for a relation.
     *
     * @return string|null
     */
    public function getAvatarAttribute($value)
    {
        return $value;
    }

    /**
     * Get the picture of the player. It is one of the game, so the address of
     * the player does not go to another service.
     *
     * @return string
     */
    public function avatar()
    {
        if ($url = PictureManager::url($this->avatar)) {
            return $url;
        }

        return $this->technology_path
            ? NewsManager::image("path-{$this->technology_path}")
            : asset('images/app-icon-apple.png');
    }

    /**
     * The channels the user receives notification broadcasts on.
     *
     * @return string
     */
    public function receivesBroadcastNotificationsOn()
    {
        return "user.{$this->id}";
    }

    /**
     * Has the player connected a channel? The address itself is not decrypted.
     *
     * @return bool
     */
    public function hasDiscord()
    {
        return ! empty($this->attributes['discord_webhook']);
    }

    /**
     * Do the other players see that it is a bot?
     *
     * @return bool
     */
    public function isVisibleBot()
    {
        return $this->is_bot && config('game.bot.is_visible');
    }

    /**
     * Send the notification. A bot does not read anything, neither in the game
     * nor by email.
     *
     * @param mixed $instance
     */
    public function notify($instance)
    {
        if ($this->is_bot) {
            return;
        }

        try {
            app(NotificationDispatcher::class)->send($this, $instance);
        } catch (MailerException|MimeException $e) {
            // A broken mail server must not stop an attack or a mission, but
            // the player has to know that there is no mail for a new password.
            if (! str_starts_with(get_class($instance), 'App\\Notifications\\')) {
                throw $e;
            }

            report($e);
        }
    }

    /**
     * Delete the notifications by type.
     *
     * @param string     $type
     * @param string     $key
     * @param array|null $values Only the notifications with these values
     */
    public function deleteNotificationsByType($type, $key = null, ?array $values = null)
    {
        $notifications = $this->notifications()
            ->where('type', $type)
            ->get();

        if ($values !== null) {
            $notifications = $notifications->filter(
                fn ($notification) => in_array($notification->data[$key] ?? null, $values)
            );
        }

        if ($notifications->isNotEmpty()) {
            $this->notifications()
                ->whereKey($notifications->modelKeys())
                ->delete();

            event(
                new UserUpdated($this->id)
            );
        }
    }

    /**
     * Get the alliance.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function alliance()
    {
        return $this->belongsTo(Alliance::class);
    }

    /**
     * Is the other player in the same alliance?
     *
     * @return bool
     */
    public function isAlliedWith(?self $user)
    {
        return $user
            && $this->alliance_id
            && $this->id != $user->id
            && $this->alliance_id == $user->alliance_id;
    }

    /**
     * Do they help each other? The friends count like the members of the alliance.
     */
    public function isCompanionOf(?self $user)
    {
        return $this->isAlliedWith($user)
            || ($user && $this->id != $user->id && in_array($user->id, app(FriendManager::class)->helperIds($this->id)));
    }

    /**
     * Get the query for the players who help this one.
     */
    public function companions()
    {
        return static::query()->whereKeyNot($this->id)->where(fn ($query) => $query
            ->whereKey(app(FriendManager::class)->helperIds($this->id))
            ->when($this->alliance_id, fn ($query) => $query->orWhere('alliance_id', $this->alliance_id)));
    }
}
