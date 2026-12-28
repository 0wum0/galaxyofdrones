<?php

namespace App\Transformers;

use App\Game\AchievementManager;

class RankTransformer extends Transformer
{
    /**
     * {@inheritdoc}
     *
     * @param \App\Models\Rank $item
     */
    public function transform($item)
    {
        return [
            'id' => $item->id,
            'username' => $item->username,
            'alliance' => $item->alliance_tag,
            'title' => AchievementManager::title($item->title),
            'is_bot' => $item->is_bot && config('game.bot.is_visible'),
            'experience' => $item->experience,
            'mission_count' => $item->mission_count,
            'expedition_count' => $item->expedition_count,
            'planet_count' => $item->planet_count,
            'winning_battle_count' => $item->winning_battle_count,
            'losing_battle_count' => $item->losing_battle_count,
        ];
    }
}
