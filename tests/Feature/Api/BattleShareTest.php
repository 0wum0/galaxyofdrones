<?php

namespace Tests\Feature\Api;

use App\Models\BattleLog;
use App\Models\BattleShare;
use App\Models\Enemy;
use App\Models\User;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class BattleShareTest extends AdminTestCase
{
    protected $enemy;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
        $this->enemy = User::factory()->create(['username' => 'gegner']);
    }

    protected function battle(array $values = [])
    {
        $log = BattleLog::factory()->create($values + [
            'attacker_id' => $this->player->id, 'defender_id' => $this->enemy->id, 'type' => BattleLog::TYPE_ATTACK,
            'start_name' => 'Geheimstern', 'end_name' => 'Zielplanet', 'winner' => BattleLog::WINNER_ATTACKER,
        ]);

        $log->units()->attach(3, ['owner' => BattleLog::OWNER_ATTACKER, 'quantity' => 200, 'losses' => 20]);
        $log->units()->attach(4, ['owner' => BattleLog::OWNER_DEFENDER, 'quantity' => 100, 'losses' => 100]);

        return $log;
    }

    protected function share(BattleLog $log, ?User $user = null)
    {
        Passport::actingAs($user ?: $this->player);
        $response = $this->post("/api/battle-log/{$log->id}/share");
        $this->app['auth']->forgetGuards();

        return $response;
    }

    protected function page($link)
    {
        return $this->withHeader('User-Agent', 'Mozilla/5.0')->get($link);
    }

    public function testShare()
    {
        config()->set('app.default_locale', 'de');
        app()->setLocale('de');
        $log = $this->battle();
        $link = $this->share($log)->assertOk()->json('link');

        // The link stays the same.
        $this->assertSame($link, $this->share($log)->json('link'));
        $share = BattleShare::sole();
        $this->assertSame(route('battle_share', $share->token), $link);

        // A guest neither sees the opponent nor the planets.
        $this->page($link)->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertSee('spieler-zwei')
            ->assertDontSee('gegner')
            ->assertDontSee('Geheimstern')
            ->assertDontSee('Zielplanet')
            ->assertSee(route('invite', 'spieler-zwei'));
        $this->assertSame(1, $share->fresh()->views);

        // Previews do not count, and neither does the player.
        $this->withHeader('User-Agent', 'WhatsApp/2.23')->get($link)->assertOk();
        $this->actingAs($this->player);
        $this->page($link)->assertOk()->assertSee('gegner')->assertDontSee(route('invite', 'spieler-zwei'));
        $this->assertSame(1, $share->fresh()->views);

        Passport::actingAs($this->player);
        $this->get('/api/battle-log')->assertOk()
            ->assertJsonPath('data.0.can_share', true)
            ->assertJsonPath('data.0.share.link', $link);

        // The opponent does not see the link of the other player.
        Passport::actingAs($this->start($this->enemy, 3000));
        $this->get('/api/battle-log')->assertOk()->assertJsonPath('data.0.share', null);
        $this->delete("/api/battle-log/{$log->id}/share")->assertNoContent();
        $this->assertNotNull($share->fresh());

        Passport::actingAs($this->player);
        $this->delete("/api/battle-log/{$log->id}/share")->assertNoContent();
        $this->page($link)->assertNotFound();
    }

    public function testOnlyOwnBattles()
    {
        $foreign = $this->battle(['attacker_id' => $this->enemy->id, 'defender_id' => $this->admin->id]);
        $this->share($foreign)->assertNotFound();

        // The player does not know that somebody was here.
        $hidden = $this->battle(['attacker_id' => $this->enemy->id, 'defender_id' => $this->player->id, 'type' => BattleLog::TYPE_SCOUT]);
        $this->share($hidden)->assertNotFound();

        config()->set('game.share.is_enabled', false);
        $this->share($this->battle())->assertNotFound();
        $this->assertSame(0, BattleShare::count());
    }

    public function testDefenderAndPirates()
    {
        $log = $this->battle(['attacker_id' => $this->enemy->id, 'defender_id' => $this->player->id]);
        $this->page($this->share($log)->json('link'))->assertOk()->assertDontSee('gegner');

        $log = $this->battle(['defender_id' => null, 'enemy_type' => Enemy::TYPE_PIRATE, 'enemy_level' => 3, 'enemy_damage' => 50, 'enemy_health' => 0]);
        $this->page($this->share($log)->json('link'))->assertOk()
            ->assertSee(Enemy::nameOf(Enemy::TYPE_PIRATE, 3))
            ->assertDontSee(trans('messages.battle_share.hidden'));

        // The links of a banned player do not work.
        $this->player->update(['is_enabled' => false]);
        $this->page(route('battle_share', BattleShare::first()->token))->assertNotFound();
    }
}
