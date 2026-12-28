<?php

namespace Tests\Feature\Api;

use App\Game\CelebrationManager;
use App\Game\ResearchManager;
use App\Models\Research;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Admin\AdminTestCase;

class CelebrationTest extends AdminTestCase
{
    protected function celebrations(User $user)
    {
        return $this->actingAs($user, 'api')->getJson('/api/sync')->assertOk()->json('celebrations');
    }

    public function testLevel()
    {
        $this->player->update(['experience' => 0]);
        Cache::flush();
        $this->assertSame([], $this->celebrations($this->player));

        // No new level.
        $this->player->update(['energy' => 5]);
        $this->player->incrementExperience(1);
        $this->assertSame([], $this->celebrations($this->player));

        $this->player->update(['experience' => $this->player->next_level_experience + 5]);
        $this->player->update(['experience' => $this->player->next_level_experience + 5]);

        // Only the highest level is shown.
        $items = $this->celebrations($this->player->fresh());
        $this->assertCount(1, $items);
        $this->assertSame(['level', $this->player->level], [$items[0]['type'], $items[0]['level']]);
        $this->assertStringContainsString((string) $this->player->level, $items[0]['title']);
        $this->assertSame([], app(CelebrationManager::class)->get($this->admin));

        // A lower level is no reason to celebrate.
        $this->player->update(['experience' => 0]);
        $this->assertCount(1, $this->celebrations($this->player->fresh()));
    }

    public function testDrone()
    {
        Cache::flush();
        $unit = Unit::orderByDesc('id')->first();
        $research = new Research(['user_id' => $this->player->id, 'ended_at' => Carbon::now()]);
        $research->researchable()->associate($unit)->save();
        app(ResearchManager::class)->finish($research);

        $item = collect($this->celebrations($this->player->fresh()))->firstWhere('type', 'drone');
        $this->assertSame($unit->id, $item['unit_id']);
        $this->assertStringContainsString($unit->translation('name'), $item['title'].$item['voice']);
    }

    public function testBots()
    {
        Cache::flush();
        $this->player->forceFill(['is_bot' => true])->save();
        app(CelebrationManager::class)->boss($this->player, 'Leviathan');
        $this->assertSame([], app(CelebrationManager::class)->get($this->player));
    }
}
