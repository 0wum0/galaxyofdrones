<?php

namespace App\Transformers;

use App\Game\AchievementManager;
use App\Game\FairnessManager;
use App\Game\NewsManager;
use App\Game\ProfileManager;
use App\Game\RankManager;
use App\Game\SkinManager;
use App\Models\Alliance;
use App\Models\Planet;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Contracts\Translation\Translator;

class UserShowTransformer extends Transformer
{
    /**
     * The auth instance.
     *
     * @var Auth
     */
    protected $auth;

    /**
     * The translator instance.
     *
     * @var Translator
     */
    protected $translator;

    /**
     * Constructor.
     */
    public function __construct(Auth $auth, Translator $translator)
    {
        $this->auth = $auth;
        $this->translator = $translator;
    }

    /**
     * {@inheritdoc}
     *
     * @param \App\Models\User $item
     */
    public function transform($item)
    {
        /** @var \App\Models\User $user */
        $user = $this->auth->guard()->user();

        return [
            'id' => $item->id,
            'username' => $item->username,
            'username_with_level' => $this->translator->get('messages.user.username_with_level', [
                'username' => $item->username,
                'level' => $item->level,
            ]),
            'title' => AchievementManager::title($item->title),
            'role' => $item->teamRole(),
            'is_bot' => $item->isVisibleBot(),
            'avatar' => $item->avatar(),
            'frame' => SkinManager::chosen($item, SkinManager::FRAME),
            'has_own_avatar' => str_starts_with((string) $item->avatar, 'own-'),
            'can_reset' => $user->isTeam() && ! $item->isAdmin(),
            'play_seconds' => $user->isTeam() ? (int) $item->play_seconds : null,
            'alliance' => $item->alliance ? $item->alliance->only(['id', 'name', 'tag']) + [
                'logo' => $item->alliance->logo(), 'has_own_logo' => str_starts_with((string) $item->alliance->logo, 'own-'),
            ] : null,
            'card' => ($card = SkinManager::chosen($item, SkinManager::CARD)) ? ['type' => $card, 'image' => NewsManager::image("card-{$card}")] : null,
            'bounty' => $item->bounty,
            'is_newcomer' => app(FairnessManager::class)->isNewcomer($item),
            'is_on_vacation' => $item->isOnVacation(),
            'can_invite' => $user->alliance_id
                && $user->alliance_role >= Alliance::ROLE_OFFICER
                && ! $item->alliance_id,
            'is_online' => RankManager::isOnline($item),
            'level' => $item->level,
            'level_experience' => $item->level_experience,
            'next_level_experience' => $item->next_level_experience,
            'experience' => $item->experience,
            'mission_count' => $item->missionLogs()->count(),
            'expedition_count' => $item->expeditionLogs()->count(),
            'planet_count' => $item->planets()->count(),
            'winning_battle_count' => $item->winningBattleLogCount(),
            'losing_battle_count' => $item->losingBattleLogCount(),
            'created_at' => $item->created_at->toDateTimeString(),
            'can_block' => $user->id != $item->id,
            'is_blocked' => ! empty($user->findByBlocked($item)),
            'is_blocked_by' => ! empty($item->findByBlocked($user)),
            'planets' => $this->planets($item),
        ] + app(ProfileManager::class)->state($item, $user);
    }

    /**
     * Get the planets.
     *
     * @return array
     */
    public function planets(User $user)
    {
        return $user->findPlanetsOrderByName()
            ->transform(function (Planet $planet) {
                return [
                    'id' => $planet->id,
                    'resource_id' => $planet->resource_id,
                    'name' => $planet->display_name,
                    'x' => $planet->x,
                    'y' => $planet->y,
                ];
            });
    }
}
