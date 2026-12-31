<?php

namespace App\Game;

use App\Models\Announcement;
use App\Support\Universe;
use Illuminate\Support\Facades\Lang;

/**
 * The windows of the game, sorted into the groups of the menu.
 */
class MenuManager
{
    /**
     * The key of the item => the icon, the picture and the event which opens it.
     */
    const GROUPS = [
        'fleet' => ['fa-space-shuttle', [
            'fleets' => ['fa-space-shuttle', 'banner-fleets'],
            'mothership' => ['fa-rocket', 'banner-mothership'],
            'commanders' => ['fa-user-astronaut', 'banner-commander'],
            'enemy' => ['fa-skull-crossbones', 'banner-enemy'],
            'espionage' => ['fa-user-secret', 'banner-espionage'],
        ]],
        'empire' => ['fa-th-large', [
            'empire' => ['fa-th-large', 'banner-empire'],
            'officers' => ['fa-user-tie', 'banner-officers'],
            'style' => ['fa-flag', 'banner-planet'],
            'task' => ['fa-tasks', 'banner-task'],
            'campaign' => ['fa-book-open', 'campaign-1'],
            'pass' => ['fa-ticket-alt', 'pass'],
            'skins' => ['fa-paint-roller', 'banner-skins'],
        ]],
        'trade' => ['fa-store', [
            'market' => ['fa-store', 'banner-market'],
            'contract' => ['fa-handshake', 'banner-contract'],
            'shop' => ['fa-coins', 'banner-shop'],
        ]],
        'player' => ['fa-users', [
            'alliance' => ['fa-users', 'banner-alliance'],
            'friends' => ['fa-user-friends', 'banner-friends'],
            'trophy' => ['fa-trophy', 'banner-fame'],
            'tournament' => ['fa-medal', 'banner-tournament'],
            'beauty' => ['fa-heart', 'banner-beauty'],
            'news' => ['fa-newspaper', 'banner-news'],
            'season' => ['fa-hourglass-half', 'banner-season'],
            'referral' => ['fa-user-plus', 'banner-invite'],
        ]],
        'help' => ['fa-question-circle', [
            'updates' => ['fa-gift', 'banner-update'],
            'faq' => ['fa-question-circle', 'banner-faq'],
            'lexicon' => ['fa-atlas', 'banner-lexicon'],
            'support' => ['fa-life-ring', 'banner-support', 'helpdesk-click'],
            'bug' => ['fa-bug', 'banner-bug'],
        ]],
    ];

    /**
     * The player can put this many windows directly into the menu.
     */
    const MAX_PINS = 3;

    const DEFAULT_PINS = ['mothership', 'task'];

    /**
     * Get the groups with the items which exist in this galaxy.
     *
     * @return array
     */
    public function groups()
    {
        $groups = [];

        foreach (static::GROUPS as $key => [$icon, $items]) {
            $groups[] = [
                'key' => $key,
                'icon' => $icon,
                'name' => __("messages.menu.groups.{$key}"),
                'items' => collect($items)
                    ->filter(fn ($item, $name) => $this->isEnabled($name))
                    ->map(fn ($item, $name) => [
                        'key' => $name,
                        'icon' => $item[0],
                        'image' => NewsManager::image($item[1]),
                        'event' => $item[2] ?? "{$name}-click",
                        'name' => __("messages.menu.items.{$name}.name"),
                        'short' => __(Lang::has("messages.menu.items.{$name}.short") ? "messages.menu.items.{$name}.short" : "messages.menu.items.{$name}.name"),
                        'hint' => __("messages.menu.items.{$name}.hint"),
                    ])
                    ->values()
                    ->all(),
            ];
        }

        return $groups;
    }

    protected function isEnabled($name)
    {
        return match ($name) {
            'beauty' => BeautyManager::isEnabled(),
            'campaign' => CampaignManager::isEnabled(),
            'commanders' => (bool) config('game.commander.is_enabled'),
            'friends' => (bool) config('game.friend.is_enabled'),
            'officers' => OfficerManager::isEnabled(),
            'pass' => (bool) config('game.pass.is_enabled'),
            'referral' => config('game.referral.is_enabled') && ! Universe::isSeason(),
            'skins' => (bool) config('game.skin.is_enabled'),
            'style' => FocusManager::isEnabled() || DecorManager::isEnabled(),
            'tournament' => ! Universe::isSeason(),
            'updates' => ! Universe::isSeason() && Announcement::whereNotNull('published_at')->exists(),
            default => true,
        };
    }
}
