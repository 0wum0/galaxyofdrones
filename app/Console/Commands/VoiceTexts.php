<?php

namespace App\Console\Commands;

use App\Game\FaqManager;
use App\Game\TaskManager;
use App\Game\VoiceManager;
use App\Models\Building;
use App\Models\Unit;
use Illuminate\Console\Command;

class VoiceTexts extends Command
{
    /**
     * The languages with recordings, the same as in VoiceClips.js. There is no
     * voice for Turkish which may be used in a game with a shop.
     */
    const LANGUAGES = ['de', 'en', 'es', 'fr', 'pl'];

    /**
     * The highest level with its own recording.
     */
    const MAX_LEVEL = 60;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'voice:texts';

    /**
     * {@inheritdoc}
     */
    protected $description = 'List all sentences which can be recorded, see resources/voice/record.py';

    /**
     * Execute the console command.
     */
    public function handle(VoiceManager $manager)
    {
        $texts = [];

        foreach (static::LANGUAGES as $locale) {
            app()->setLocale($locale);

            $texts[$locale] = array_merge(
                array_map(fn ($text) => ['voice' => 'computer', 'text' => $text], $this->computer($manager)),
                $this->campaign(),
                $this->tutorial(),
                $this->commanders(),
                array_map(fn ($text) => ['voice' => 'funke', 'text' => $text], app(FaqManager::class)->voices())
            );
        }

        $this->line(json_encode($texts, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * Get the news of the game.
     */
    protected function computer(VoiceManager $manager)
    {
        $texts = [
            ...array_values(trans('messages.voice.simple')),
            ...array_map(fn ($key) => trans("messages.voice.{$key}"), ['test_text', 'raid', 'siege', 'moon', 'message']),
            trans('messages.celebration.war.voice'),
            trans('messages.celebration.beauty.voice'),
        ];

        foreach (Building::orderBy('id')->get() as $building) {
            $texts[] = $manager->clips('building', ['name' => $building->translation('name')])[0];
        }

        foreach (Unit::orderBy('id')->get() as $unit) {
            $name = ['name' => $unit->translation('name')];

            array_push($texts, $manager->clips('drone', $name)[0], $manager->clips('drones', $name)[0]);
            $texts[] = trans('messages.celebration.drone.voice', $name);
        }

        for ($level = 2; $level <= static::MAX_LEVEL; $level++) {
            $texts[] = trans('messages.celebration.level.voice', ['level' => $level]);
        }

        foreach (array_keys(trans('messages.campaign.chapters')) as $number) {
            $texts[] = trans('messages.celebration.chapter.voice', [
                'number' => $number,
                'text' => trans("messages.campaign.chapters.{$number}.end"),
            ]);
        }

        return array_values(array_unique($texts));
    }

    /**
     * Get the explanations of the introduction.
     */
    protected function tutorial()
    {
        return array_map(
            fn ($key) => ['voice' => 'funke', 'text' => app(TaskManager::class)->tutorialVoice($key)],
            array_keys(TaskManager::TUTORIAL)
        );
    }

    /**
     * Get the sentences of the commanders. Everybody has an own voice.
     */
    protected function commanders()
    {
        return collect(trans('messages.commander.figures'))->flatMap(fn ($figure, $voice) => array_map(
            fn ($key) => ['voice' => $voice, 'text' => $figure[$key]], ['hello', 'go', 'up']
        ))->all();
    }

    /**
     * Get the lines of the story. Every figure has its own voice.
     */
    protected function campaign()
    {
        $texts = [];

        foreach (trans('messages.campaign.chapters') as $chapter) {
            foreach ($chapter['steps'] as $lines) {
                foreach ($lines as $line) {
                    [$voice, $text] = explode(': ', $line, 2);
                    $texts[] = compact('voice', 'text');
                }
            }
        }

        return $texts;
    }
}
