<?php

namespace Tests\Unit\Game;

use App\Game\MenuManager;
use App\Models\Announcement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\TestCase;

class MenuManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Announcement::create(['image' => 'banner-update', 'content' => [], 'published_at' => now()]);
    }

    public function testGroups()
    {
        foreach (['en', 'de'] as $locale) {
            app()->setLocale($locale);

            foreach (app(MenuManager::class)->groups() as $group) {
                $this->assertStringNotContainsString('messages.', $group['name']);
                $this->assertNotEmpty($group['items']);

                foreach ($group['items'] as $item) {
                    $this->assertStringNotContainsString('messages.', $item['name'].$item['hint']);
                    $this->assertFileExists(public_path(ltrim(strtok(parse_url($item['image'], PHP_URL_PATH), '?'), '/')));
                }
            }
        }

        $this->assertSame(
            MenuManager::DEFAULT_PINS,
            array_values(array_intersect($this->keys(), MenuManager::DEFAULT_PINS))
        );
    }

    /**
     * Every item of the menu opens a window.
     */
    public function testEvents()
    {
        $scripts = implode('', array_map('file_get_contents', glob(resource_path('js/app/*.js'))));

        foreach (Arr::flatten(array_column(app(MenuManager::class)->groups(), 'items'), 1) as $item) {
            $this->assertStringContainsString("EventBus.\$on('{$item['event']}'", $scripts);
        }
    }

    /**
     * The introduction can only show the items which exist.
     */
    public function testTour()
    {
        $known = [...$this->keys(), 'mailbox', 'forum'];

        $this->assertSame([], array_diff(array_keys(trans('messages.task.guide.tour')), $known));
    }

    public function testDisabled()
    {
        config(['game.skin.is_enabled' => false, 'game.friend.is_enabled' => false]);

        $this->assertNotContains('skins', $this->keys());
        $this->assertNotContains('friends', $this->keys());
        $this->assertContains('alliance', $this->keys());
    }

    public function testUpdates()
    {
        $this->assertContains('updates', $this->keys());

        Announcement::query()->update(['published_at' => null]);

        $this->assertNotContains('updates', $this->keys());
    }

    protected function keys()
    {
        return array_column(Arr::flatten(array_column(app(MenuManager::class)->groups(), 'items'), 1), 'key');
    }
}
