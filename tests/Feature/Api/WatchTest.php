<?php

namespace Tests\Feature\Api;

use App\Game\PresenceManager;
use App\Game\WatchManager;
use App\Models\AllianceTransfer;
use App\Models\BattleLog;
use App\Models\CheatCase;
use App\Models\CheatSignal;
use App\Models\Message;
use App\Models\PlayerDay;
use App\Models\User;
use Carbon\Carbon;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class WatchTest extends AdminTestCase
{
    protected $anna;

    protected $ben;

    protected $manager;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.default_locale', 'de');
        app()->setLocale('de');

        $this->anna = $this->start(User::factory()->create(['username' => 'anna']), 1100);
        $this->ben = $this->start(User::factory()->create(['username' => 'ben']), 1200);
        $this->manager = app(WatchManager::class);
        Carbon::setTestNow(Carbon::parse('2027-01-10 12:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function click(User $user, array $gaps, $status = 200)
    {
        foreach ($gaps as $gap) {
            Carbon::setTestNow(Carbon::now()->addMilliseconds((int) ($gap * 1000)));
            $user->seen_at = Carbon::now();
            $this->manager->action($user, $status);
        }
    }

    public function testNormalPlayer()
    {
        // Fast, but like a human.
        $this->click($this->anna, array_map(fn ($i) => [0.8, 2.5, 1.2, 6, 14, 3.1, 0.9][$i % 7], range(1, 200)));
        $this->click($this->anna, array_fill(0, 20, 1), 422);
        $this->manager->run();
        $this->assertSame(0, CheatSignal::count());
    }

    public function testMachine()
    {
        $this->click($this->anna, array_fill(0, 45, 10));
        $this->assertSame(['clock'], CheatSignal::pluck('rule')->all());
        $this->assertSame(0, $this->manager->openCount());

        $this->click($this->anna, array_fill(0, 50, 0.2));
        $this->assertEqualsCanonicalizing(['clock', 'speed'], CheatSignal::pluck('rule')->all());
        $this->assertSame(1, $this->manager->openCount());

        // The operator and the other administrators know about it at once, only one time.
        $text = Message::where('recipient_id', User::ADMIN_ID)->sole()->message;
        $this->assertStringContainsString('anna', $text);
        $this->assertStringContainsString('10 Sekunden', $text);
        $this->manager->run();
        $this->assertSame(1, Message::count());

        $admin = $this->start(User::find(User::ADMIN_ID), 1300);
        Passport::actingAs($admin);
        $this->getJson('/api/sync')->assertOk()->assertJsonPath('forum.watch.0.username', 'anna')->assertJsonPath('forum.team', 1);
        $this->getJson('/api/team/watch')->assertOk()->assertJsonCount(2, 'cases.0.signals');

        $case = CheatCase::sole();
        $this->putJson("/api/team/watch/{$case->id}", ['action' => 'ban_3', 'note' => 'Bot benutzt'])->assertOk()->assertJsonCount(0, 'cases');
        $this->assertFalse($this->anna->fresh()->is_enabled);
        $this->assertSame(CheatCase::PUNISHED, $case->fresh()->status);

        Passport::actingAs($this->ben->fresh());
        $this->getJson('/api/team/watch')->assertForbidden();
        $this->getJson('/api/sync')->assertOk()->assertJsonPath('forum.watch', []);
    }

    public function testScriptAndProbe()
    {
        $this->anna->seen_at = Carbon::now()->subHour();

        foreach (range(1, 15) as $i) {
            Carbon::setTestNow(Carbon::now()->addSeconds($i * 3));
            $this->manager->action($this->anna, 200);
        }

        foreach (range(1, 40) as $i) {
            $this->manager->action($this->ben, 403);
        }

        $this->assertSame(['script'], CheatSignal::where('user_id', $this->anna->id)->pluck('rule')->all());
        $this->assertSame(['probe'], CheatSignal::where('user_id', $this->ben->id)->pluck('rule')->all());

        // Nobody watches the operator.
        $this->click(User::find(User::ADMIN_ID), array_fill(0, 60, 0.1));
        $this->assertSame(0, CheatSignal::where('user_id', User::ADMIN_ID)->count());
    }

    public function testSecondAccount()
    {
        $this->manager->trace($this->anna, '10.0.0.1', 'Browser');
        $this->manager->trace($this->ben, '10.0.0.1', 'Browser');
        $this->manager->run();

        // Brothers and sisters are not suspicious.
        $this->assertSame(2, CheatSignal::where('rule', 'accounts')->count());
        $this->assertSame(0, $this->manager->openCount());
        $this->assertDatabaseMissing('account_traces', ['hash' => '10.0.0.1']);

        $alliance = $this->anna->alliance()->create(['name' => 'Bund', 'tag' => 'BU', 'is_open' => true]);

        foreach (range(1, 4) as $i) {
            AllianceTransfer::create(['alliance_id' => $alliance->id, 'sender_id' => $this->ben->id, 'recipient_id' => $this->anna->id, 'kind' => 'energy', 'value' => 5000]);
            BattleLog::create([
                'attacker_id' => $this->anna->id, 'defender_id' => $this->ben->id, 'start_id' => $this->anna->capital_id, 'end_id' => $this->ben->capital_id,
                'start_name' => 'a', 'end_name' => 'b', 'type' => BattleLog::TYPE_ATTACK, 'winner' => BattleLog::WINNER_ATTACKER,
            ]);
        }

        $this->manager->run();
        $case = CheatCase::where('user_id', $this->anna->id)->sole();
        $this->assertSame(15 + 60 + 55, $case->score);
        $this->assertSame(1, $this->manager->openCount());

        // The points sink, but an innocent player is not reported again.
        Carbon::setTestNow(Carbon::now()->addDays(6));
        $this->assertLessThan(80, $this->manager->score($this->anna->id)->score);
        $this->manager->decide($case->fresh(), User::find(User::ADMIN_ID), 'dismiss');
        $this->manager->run();
        $this->assertSame(0, $this->manager->openCount());
        $this->assertTrue($this->anna->fresh()->is_enabled);
    }

    public function testManyPlayersBehindOneAddress()
    {
        foreach (range(1, 5) as $i) {
            $this->manager->trace($this->start(User::factory()->create(['username' => "x{$i}"]), 1300 + $i * 50), '10.0.0.1', 'Browser');
        }

        $this->manager->run();
        $this->assertSame(0, CheatSignal::count());
    }

    public function testPlayTime()
    {
        Passport::actingAs($this->anna->fresh());
        $presence = app(PresenceManager::class);

        foreach (range(1, 10) as $i) {
            $this->getJson('/api/sync', ['User-Agent' => 'iPhone Mobile'])->assertOk();
            Carbon::setTestNow(Carbon::now()->addSeconds(30));
        }

        $day = PlayerDay::where('user_id', $this->anna->id)->sole();
        $this->assertSame(270, (int) $day->seconds);
        $this->assertSame('mobile', $day->device);
        $this->assertSame(['anna'], $presence->online()->pluck('username')->all());

        // A long pause does not count.
        Carbon::setTestNow(Carbon::now()->addHours(2));
        $this->assertCount(0, $presence->online());
        $this->getJson('/api/sync')->assertOk();
        $this->assertSame(270, (int) $this->anna->fresh()->play_seconds);

        $this->putJson('/api/user/current/'.$this->anna->capital_id)->assertOk();
        $this->assertSame(1, (int) $day->fresh()->actions);

        PlayerDay::where('user_id', $this->anna->id)->update(['action_hours' => (1 << 22) - 1]);
        $this->manager->run();
        $this->assertSame('marathon', CheatSignal::sole()->rule);
        app()->setLocale('de');
        $this->assertStringContainsString('22 verschiedenen Stunden', $this->manager->describe(CheatSignal::sole()));
    }
}
