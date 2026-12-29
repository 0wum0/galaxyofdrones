<?php

namespace Tests\Feature\Api;

use App\Game\SkinManager;
use App\Models\Skin;
use App\Models\UserAchievement;

class SkinTest extends FleetTestCase
{
    public function testBuy()
    {
        $this->by($this->player);
        $this->player->update(['solarion' => 12]);

        $this->getJson('/api/skin')->assertOk()
            ->assertJsonPath('solarion', 12)
            ->assertJsonPath('slots.drone.2.type', 'toxic')
            ->assertJsonPath('slots.drone.2.is_owned', false);

        // The price has to be the one which the player has seen.
        $this->postJson('/api/skin/drone/toxic', ['price' => 1])->assertStatus(409);

        $this->postJson('/api/skin/drone/toxic', ['price' => 5])->assertOk()
            ->assertJsonPath('solarion', 7)
            ->assertJsonPath('slots.drone.2.is_active', true);

        // A second tap does not cost anything.
        $this->postJson('/api/skin/drone/toxic', ['price' => 5])->assertOk()->assertJsonPath('solarion', 7);
        $this->postJson('/api/skin/drone/gold', ['price' => 15])->assertStatus(402);

        $this->assertSame(1, Skin::count());
        $this->assertSame('toxic', SkinManager::chosen($this->player->fresh(), 'drone'));
    }

    public function testChoose()
    {
        $this->by($this->player);
        $this->putJson('/api/skin/card/nebula')->assertForbidden();
        $this->putJson('/api/skin/drone/toxic')->assertForbidden();
        // An achievement can not be bought.
        $this->postJson('/api/skin/card/nebula', ['price' => 0])->assertNotFound();
        $this->putJson('/api/skin/card/unknown')->assertNotFound();
        $this->putJson('/api/skin/unknown')->assertNotFound();

        UserAchievement::create(['user_id' => $this->player->id, 'type' => 'level', 'tier' => 1]);
        UserAchievement::create(['user_id' => $this->player->id, 'type' => 'planet', 'tier' => 2]);

        $this->putJson('/api/skin/card/nebula')->assertOk()->assertJsonPath('slots.card.0.is_active', true);
        $this->putJson('/api/skin/planet/stars')->assertOk();
        $this->assertEquals(['card' => 'nebula', 'planet' => 'stars'], $this->player->fresh()->skins);

        $this->getJson("/api/user/{$this->player->username}")->assertOk()->assertJsonPath('card.type', 'nebula');

        $this->putJson('/api/skin/card')->assertOk();
        $this->assertEquals(['planet' => 'stars'], $this->player->fresh()->skins);
    }

    public function testDisabled()
    {
        $this->by($this->player);
        $this->player->update(['skins' => ['drone' => 'gold']]);
        $this->assertSame('gold', SkinManager::chosen($this->player, 'drone'));

        config(['game.skin.is_enabled' => false]);

        $this->assertNull(SkinManager::chosen($this->player, 'drone'));
        $this->getJson('/api/skin')->assertNotFound();
        $this->postJson('/api/skin/drone/toxic', ['price' => 5])->assertNotFound();
    }
}
