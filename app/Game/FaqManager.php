<?php

namespace App\Game;

/**
 * The help which explains the whole game. The texts are in lang/faq.php.
 */
class FaqManager
{
    /**
     * area: [image, the window to show or a page]
     */
    const AREAS = [
        'start' => ['faq-start', ['task', 'daily']],
        'resources' => ['technology-energy', ['page', 'home']],
        'buildings' => ['technology-construction', ['page', 'home']],
        'drones' => ['fleet-group', ['mothership', 'laboratory']],
        'starmap' => ['discovery-map', ['page', 'starmap']],
        'planets' => ['news-conquest', ['page', 'starmap']],
        'battle' => ['news-battle', ['mailbox', 'battles']],
        'defense' => ['log-defense', ['mothership', 'shield']],
        'espionage' => ['log-scout', ['mailbox', 'espionage']],
        'mothership' => ['technology-network', ['mothership', 'laboratory']],
        'alliance' => ['news-alliance', ['alliance', null]],
        'trade' => ['news-market', ['market', null]],
        'rewards' => ['invite-gift', ['task', 'daily']],
        'account' => ['forum-question', ['setting', null]],
    ];

    /**
     * Get the areas with their texts.
     *
     * @return array
     */
    public function areas()
    {
        $areas = [];

        foreach (static::AREAS as $key => [$image, $target]) {
            $text = trans("faq.areas.{$key}");

            $areas[] = [
                'key' => $key,
                'image' => NewsManager::image($image),
                'target' => $target,
                'title' => $text['title'],
                'intro' => $text['intro'],
                'items' => array_map(fn ($item) => ['question' => $item[0], 'answer' => $item[1]], $text['items']),
            ];
        }

        return $areas;
    }

    /**
     * Get everything which can be read aloud. A question and its answer are
     * one sentence, the same as in Faq.js.
     *
     * @return string[]
     */
    public function voices()
    {
        $texts = [];

        foreach ($this->areas() as $area) {
            $texts[] = "{$area['title']}. {$area['intro']}";

            foreach ($area['items'] as $item) {
                $texts[] = "{$item['question']} {$item['answer']}";
            }
        }

        return $texts;
    }
}
