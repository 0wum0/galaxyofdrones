<?php

namespace App\Transformers;

use App\Game\SkinManager;
use App\Game\AllianceManager;
use App\Game\EnemyManager;
use App\Game\EventManager;
use App\Game\MailboxManager;
use App\Game\ReferralManager;

class UserTransformer extends Transformer
{
    /**
     * {@inheritdoc}
     *
     * @param \App\Models\User $item
     */
    public function transform($item)
    {
        $mailbox = app(MailboxManager::class)->counts($item);

        return [
            'id' => $item->id,
            'sync_version' => (int) $item->sync_version,
            'username' => $item->username,
            'email' => $item->email,
            'energy' => $item->energy,
            'solarion' => (int) $item->solarion,
            'production_rate' => (int) round(($item->production_rate - $item->upkeep_rate) * app(EventManager::class)->factor(EventManager::ENERGY)),
            'level' => $item->level,
            'experience' => $item->experience,
            'level_experience' => $item->level_experience,
            'next_level_experience' => $item->next_level_experience,
            'notification_count' => array_sum($mailbox),
            'mailbox' => $mailbox,
            'alliance_id' => $item->alliance_id,
            'alliance_notification_count' => app(AllianceManager::class)->notificationCount($item),
            'referral_count' => app(ReferralManager::class)->claimableCount($item),
            'enemy_ids' => app(EnemyManager::class)->findByUser($item)->reject->isCampaign()->modelKeys(),
            'is_notification_enabled' => $item->is_notification_enabled,
            'is_online_visible' => $item->is_online_visible,
            'has_two_factor' => $item->two_factor_at !== null,
            'is_return_enabled' => (bool) $item->return_consent_at,
            'avatar' => $item->avatar(),
            'frame' => SkinManager::chosen($item, SkinManager::FRAME),
            'picture' => $item->avatar,
        ];
    }
}
