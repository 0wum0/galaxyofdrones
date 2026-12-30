<?php

namespace Tests\Feature\Api;

use App\Game\BattleReporter;
use App\Models\BattleLog;
use App\Models\Building;
use App\Models\Enemy;
use App\Models\User;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class BattleReportTest extends AdminTestCase
{
    protected function log(array $values, array $own = [], array $foes = [], $loot = 0)
    {
        $battleLog = BattleLog::factory()->create($values + [
            'attacker_id' => $this->player->id, 'defender_id' => $this->enemy()->id,
            'start_name' => 'Alpha', 'end_name' => 'Beta:start', 'winner' => BattleLog::WINNER_ATTACKER,
        ]);

        foreach ([BattleLog::OWNER_ATTACKER => $own, BattleLog::OWNER_DEFENDER => $foes] as $owner => $units) {
            if ($units) {
                $battleLog->units()->attach(3, ['owner' => $owner, 'quantity' => $units[0], 'losses' => $units[1]]);
            }
        }

        if ($loot) {
            $battleLog->resources()->attach(1, ['quantity' => 9000, 'losses' => $loot]);
        }

        return $battleLog->fresh();
    }

    protected function enemy()
    {
        return User::firstWhere('username', 'gegner') ?: User::factory()->create(['username' => 'gegner']);
    }

    protected function report(BattleLog $battleLog, ?User $user = null)
    {
        $report = app(BattleReporter::class)->report($battleLog, $user ?: $this->player, 'gegner');
        $report['texts'] = array_column($report['entries'], 'text', 'phase');

        return $report;
    }

    protected function assertText($key, $text, array $values = [])
    {
        $texts = array_map(fn ($item) => strtr($item, $values), trans("messages.battle_log.{$key}"));

        $this->assertContains($text, $texts, $key);
    }

    public function testBothSidesGetTheirOwnStory()
    {
        config()->set('app.default_locale', 'de');
        app()->setLocale('de');

        $log = $this->log(['type' => BattleLog::TYPE_ATTACK], [2000, 100], [500, 500], 1234);
        $log->buildings()->attach(Building::first(), ['level' => 3, 'losses' => 1]);
        $log = $log->fresh();
        $won = $this->report($log);
        $lost = $this->report($log, $this->enemy());

        $this->assertSame(['start', 'contact', 'losses', 'buildings', 'loot', 'result', 'comment'], array_keys($won['texts']));
        $this->assertSame('good', $won['mood']);
        $this->assertSame('bad', $lost['mood']);

        // A name is never filled with other values.
        $end = [':end' => 'Beta:start'];
        $this->assertText('title.attack_won', $won['title'], $end);
        $this->assertText('title.defense_lost', $lost['title'], $end);
        $this->assertText('contact.easy', $won['texts']['contact'], [':foes' => '500 Einheiten', ':destroyed' => '500 Einheiten']);
        $this->assertText('contact.close', $this->report($this->log(['type' => BattleLog::TYPE_ATTACK, 'winner' => BattleLog::WINNER_DEFENDER], [5, 5], [9, 7]))['texts']['contact'], [':foes' => '9 Einheiten', ':destroyed' => '7 Einheiten']);
        $this->assertStringContainsString('1.234', $won['texts']['loot']);
        $this->assertStringContainsString('1.234', $lost['texts']['loot']);
        $this->assertNotSame($won['texts']['loot'], $lost['texts']['loot']);
        $this->assertStringContainsString('100 × ', $won['texts']['losses']);
        $this->assertStringContainsString('spieler-zwei', $lost['texts']['start']);

        // The story does not change.
        $this->assertSame($won, $this->report($log->fresh()));
    }

    public function testEveryResultIsComplete()
    {
        $results = [];

        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);

            foreach ([BattleLog::TYPE_SCOUT, BattleLog::TYPE_ATTACK, BattleLog::TYPE_OCCUPY, BattleLog::TYPE_SPACE] as $type) {
                foreach ([BattleLog::WINNER_ATTACKER, BattleLog::WINNER_DEFENDER] as $winner) {
                    foreach ([[[], []], [[9, 0], []], [[9, 9], []], [[9, 1], [9, 9]], [[9, 9], [9, 8]], [[1, 1], [900, 1]]] as [$own, $foes]) {
                        $log = $this->log(['type' => $type, 'winner' => $winner], $own, $foes, $own ? 7 : 0);

                        foreach ([$this->player, $this->enemy()] as $user) {
                            $results[] = $this->report($log, $user);
                        }
                    }
                }
            }

            foreach ([Enemy::TYPE_PIRATE, Enemy::TYPE_BOSS, Enemy::TYPE_SWARM] as $type) {
                foreach ([BattleLog::WINNER_ATTACKER, BattleLog::WINNER_DEFENDER] as $winner) {
                    $results[] = $report = $this->report($this->log([
                        'type' => BattleLog::TYPE_ATTACK, 'winner' => $winner, 'defender_id' => null,
                        'enemy_type' => $type, 'enemy_level' => 2, 'enemy_damage' => 50, 'enemy_health' => 7,
                    ], [9, 1]));

                    $this->assertStringContainsString('50', $report['texts']['contact']);
                }
            }
        }

        foreach ($results as $report) {
            $text = $report['title'].implode(' ', $report['texts']).implode(' ', array_column($report['entries'], 'title'));

            $this->assertDoesNotMatchRegularExpression('/messages\.|(?<!Beta):[a-z]/', $text);
            $this->assertFileExists(public_path('images/art/'.basename(parse_url($report['image'], PHP_URL_PATH))));
        }
    }

    public function testScouts()
    {
        $seen = $this->report($this->log(['type' => BattleLog::TYPE_SCOUT], [5, 0], [70, 0]));
        $this->assertStringContainsString('70 units', $seen['texts']['contact']);
        $this->assertArrayNotHasKey('losses', $seen['texts']);

        $caught = $this->log(['type' => BattleLog::TYPE_SCOUT, 'winner' => BattleLog::WINNER_DEFENDER], [5, 5]);
        $this->assertText('result.scout_lost', $this->report($caught)['texts']['result'], [':end' => 'Beta:start']);
        $this->assertText('contact.guns', $this->report($caught, $this->enemy())['texts']['contact'], [':destroyed' => '5 units']);
    }

    public function testApi()
    {
        $this->log(['type' => BattleLog::TYPE_ATTACK], [1, 1], [500, 1]);
        Passport::actingAs($this->player);

        $this->getJson('/api/battle-log')->assertOk()
            ->assertJsonStructure(['data' => [['report' => ['title', 'image', 'mood', 'entries' => [['phase', 'title', 'icon', 'text']]]]]])
            ->assertJsonPath('data.0.attacker_units.0.losses', 1);
    }
}
