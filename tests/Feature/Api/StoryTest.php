<?php

namespace Tests\Feature\Api;

use App\Game\StoryManager;
use App\Models\BattleLog;
use App\Models\BattleStory;
use App\Models\User;
use App\Support\LanguageModel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class StoryTest extends AdminTestCase
{
    const KEY = 'test-key-0123456789-abcdef';

    protected User $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->other = $this->start(User::factory()->create(['username' => 'gegner', 'is_bot' => true]), 3000);

        config(['game.story.is_enabled' => true, 'game.story.api_key' => static::KEY]);
        Cache::flush();
    }

    protected function by(User $user)
    {
        Passport::actingAs($user);
        $this->actingAs($user, 'web');

        return $this;
    }

    protected function log(array $values = [])
    {
        $battleLog = BattleLog::factory()->create($values + [
            'attacker_id' => $this->player->id, 'defender_id' => $this->other->id, 'type' => BattleLog::TYPE_ATTACK,
            'start_name' => 'Alpha', 'end_name' => 'Beta', 'winner' => BattleLog::WINNER_ATTACKER,
        ]);
        $battleLog->units()->attach(3, ['owner' => BattleLog::OWNER_ATTACKER, 'quantity' => 2000, 'losses' => 100]);

        return $battleLog;
    }

    protected function answer($texts = ['de' => 'Sensoren ruhig.', 'en' => 'Sensors calm.'], $reason = 'end_turn')
    {
        return ['stop_reason' => $reason, 'content' => [
            ['type' => 'thinking', 'thinking' => '', 'signature' => 'x'], ['type' => 'text', 'text' => json_encode($texts)],
        ]];
    }

    public function testStory()
    {
        Http::fake(['api.anthropic.com/*' => Http::response($this->answer())]);

        $log = $this->log();
        $this->log(['type' => BattleLog::TYPE_SCOUT]);
        $this->log(['created_at' => now()->subDays(2)]);

        $this->artisan('news:run')->assertExitCode(0);
        $this->artisan('news:run')->assertExitCode(0);

        // The bot, the scout and the old battle get no story.
        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            $facts = json_decode($request['messages'][0]['content'], true);

            return $request->url() === 'https://api.anthropic.com/v1/messages'
                && $request->hasHeader('x-api-key', static::KEY)
                && $facts['you'] === $this->player->username
                && str_contains($facts['de']['losses'].$facts['de']['start'], '100')
                && ! isset($facts['en']['comment'])
                && ! str_contains($request->body(), $this->player->email);
        });

        $story = BattleStory::sole();
        $this->assertSame([$log->id, $this->player->id], [(int) $story->battle_log_id, (int) $story->user_id]);

        $data = collect($this->by($this->player)->getJson('/api/battle-log')->assertOk()->json('data'))->keyBy('id');
        $this->assertSame('Sensors calm.', $data[$log->id]['report']['story']);
        $this->assertNotEmpty($data[$log->id]['report']['entries']);
        $this->assertSame(1, $data->pluck('report.story')->filter()->count());

        // The other side does not read it.
        $this->assertNull($this->by($this->other)->getJson('/api/battle-log')->assertOk()->json('data.0.report.story'));
    }

    public function testBothPlayersAndLimit()
    {
        Http::fake(['api.anthropic.com/*' => Http::response($this->answer())]);
        config(['game.story.daily_limit' => 3]);
        $this->other->forceFill(['is_bot' => false])->save();

        $this->log();
        $this->log();

        foreach (range(1, 3) as $i) {
            app(StoryManager::class)->run();
        }

        $this->assertSame(3, BattleStory::count());
        $this->assertSame(2, BattleStory::distinct()->count('user_id'));
    }

    public function testUnusableAnswers()
    {
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($this->answer(reason: 'refusal'))->push($this->answer(['de' => 'x']))
            ->push($this->answer(['de' => 'x', 'en' => str_repeat('x', 1501)]))->push(['stop_reason' => 'end_turn', 'content' => []]), ]);

        foreach (range(1, 4) as $i) {
            $this->log();
        }

        $this->assertSame([2, 2, 0], [app(StoryManager::class)->run(), app(StoryManager::class)->run(), app(StoryManager::class)->run()]);
        $this->assertSame(4, BattleStory::whereNull('texts')->count());
        $this->assertNull($this->by($this->player)->getJson('/api/battle-log')->assertOk()->json('data.0.report.story'));
    }

    public function testErrors()
    {
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'credit balance is too low']], 400)->push($this->answer())]);

        $manager = app(StoryManager::class);
        $this->log();

        $this->assertSame([0, 0], [$manager->run(), $manager->run()]);
        Http::assertSentCount(1);
        $this->assertSame(0, BattleStory::count());

        $this->by($this->admin)->get('/admin/einstellungen')->assertOk()->assertSee('credit balance is too low')->assertDontSee(static::KEY);

        $this->travel(StoryManager::PAUSE + 1)->seconds();
        $this->assertSame(1, $manager->run());
        $this->assertNull($manager->problem());
    }

    public function testDisabled()
    {
        Http::fake();
        $this->log();

        config(['game.story.is_enabled' => false]);
        $this->assertSame(0, app(StoryManager::class)->run());

        config(['game.story.is_enabled' => true, 'game.story.api_key' => null]);
        $this->assertSame(0, app(StoryManager::class)->run());

        Http::assertNothingSent();
    }

    protected function free($texts = ['de' => 'Frei.', 'en' => 'Free.'], $reason = 'stop')
    {
        return ['choices' => [['finish_reason' => $reason, 'message' => ['content' => "```json\n".json_encode($texts)."\n```"]]]];
    }

    public function testFreeModels()
    {
        config([
            'game.story.groq_key' => 'groq-key', 'game.story.cloudflare_key' => 'cloudflare-key',
            'game.story.cloudflare_account' => 'abc', 'game.story.openrouter_key' => 'openrouter-key',
        ]);
        Http::fake([
            'api.groq.com/*' => Http::sequence()->push($this->free())->push(['error' => ['message' => 'Rate limit']], 429, ['retry-after' => '120'])->push($this->free()),
            'api.cloudflare.com/*' => Http::sequence()->push(['errors' => [['message' => 'neurons']]], 429)->push($this->free()),
            'openrouter.ai/*' => Http::sequence()->push($this->free())->push(['error' => ['code' => 502, 'message' => 'busy']]),
            'api.anthropic.com/*' => Http::response($this->answer()),
        ]);

        $manager = app(StoryManager::class);
        $hosts = function () use ($manager) {
            $count = count(Http::recorded());
            $this->log();
            $this->assertSame(1, $manager->run());

            return Http::recorded()->slice($count)->map(fn ($pair) => parse_url($pair[0]->url(), PHP_URL_HOST))->values()->all();
        };

        $this->assertSame(['api.groq.com'], $hosts());
        $this->assertSame('Free.', BattleStory::sole()->texts['en']);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer groq-key') && $request['model'] === 'openai/gpt-oss-120b');

        // The next one helps and the paid one is the last one.
        $this->assertSame(['api.groq.com', 'api.cloudflare.com', 'openrouter.ai'], $hosts());
        $this->assertStringContainsString('Groq: Das Limit', $manager->problem());
        $this->assertStringContainsString('Cloudflare: Das Limit', $manager->problem());
        $this->assertSame(['openrouter.ai', 'api.anthropic.com'], $hosts());
        Http::assertSent(fn ($request) => str_contains($request->url(), 'openrouter') && count($request['models']) === 3
            && collect($request['models'])->every(fn ($model) => str_ends_with($model, ':free')));

        $this->travel(121)->seconds();
        $this->assertSame(['api.groq.com'], $hosts());
        $this->assertStringNotContainsString('Groq', $manager->problem());
    }

    public function testUnusableFreeAnswer()
    {
        config(['game.story.groq_key' => 'x', 'game.story.openrouter_key' => 'x', 'game.story.model' => 'none']);
        Http::fake([
            'api.groq.com/*' => Http::sequence()->push($this->free(reason: 'length'))->push(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => 'x']]]]),
            'openrouter.ai/*' => Http::sequence()->push($this->free())->push($this->free(['de' => ['x'], 'en' => 'x'])),
        ]);

        $this->log();
        app(StoryManager::class)->run();
        $this->assertSame('Frei.', BattleStory::sole()->texts['de']);

        $this->log();
        app(StoryManager::class)->run();
        $this->assertSame(1, BattleStory::whereNull('texts')->count());
        Http::assertSentCount(4);
    }

    public function testSettings()
    {
        $file = tempnam(sys_get_temp_dir(), 'god');
        config(['game.config_file' => $file, 'game.story.api_key' => null]);
        Http::fake(['api.anthropic.com/*' => Http::sequence()->push(['error' => ['message' => 'invalid x-api-key']], 401)->push(['id' => 'x'])]);

        $values = ['game__story__is_enabled' => '1', 'game__story__model' => 'claude-haiku-5-5', 'game__story__daily_limit' => '20',
            'game__story__groq_model' => 'openai/gpt-oss-120b', 'game__story__cloudflare_model' => 'none', 'game__story__openrouter_model' => 'z-ai/glm-5.3:free', ];
        $url = '/admin/einstellungen/schlachtberichte';

        $this->by($this->player)->post($url, $values)->assertNotFound();
        $this->by($this->admin)->post($url, $values)->assertSessionHasErrors('game__story__is_enabled');
        $this->post($url, ['game__story__model' => 'x'] + $values)->assertSessionHasErrors('game__story__model');
        Http::assertNothingSent();

        $this->post($url, $values + ['game__story__api_key' => static::KEY])->assertSessionHasErrors('game__story__api_key');
        $this->post($url, $values + ['game__story__api_key' => static::KEY])->assertSessionHasNoErrors();

        $this->assertStringNotContainsString(static::KEY, file_get_contents($file));
        $this->assertSame(static::KEY, Crypt::decryptString(json_decode(file_get_contents($file), true)['game.story.api_key']));
        $this->assertSame('claude-haiku-5-5', config('game.story.model'));

        // A saved service is not asked again, but a new one is.
        $this->post($url, $values)->assertSessionHasNoErrors();
        Http::assertSentCount(2);
        Http::fake(['api.groq.com/*' => Http::response(['id' => 'x']), 'api.cloudflare.com/*' => Http::response(['success' => true])]);
        $this->post($url, $values + ['game__story__groq_key' => 'gsk_0123456789-abcdefgh'])->assertSessionHasNoErrors();
        $this->assertSame(['groq', 'anthropic'], app(LanguageModel::class)->providers());
        $cloudflare = ['game__story__cloudflare_model' => '@cf/openai/gpt-oss-120b', 'game__story__cloudflare_key' => 'cf-0123456789-abcdefgh'] + $values;
        $this->post($url, $cloudflare)->assertSessionHasErrors('game__story__cloudflare_key');
        $this->post($url, $cloudflare + ['game__story__cloudflare_account' => '../../x'])->assertSessionHasErrors('game__story__cloudflare_account');
        $this->post($url, $cloudflare + ['game__story__cloudflare_account' => str_repeat('a1', 16)])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('gsk_', file_get_contents($file));
        $this->get('/admin/einstellungen')->assertOk()->assertDontSee('gsk_0123')->assertDontSee('cf-0123')->assertSee('console.groq.com')->assertSee('Schlüssel gespeichert')->assertSee('Was brauche ich dafür?');

        // Switching it off needs no connection.
        $this->post($url, ['game__story__is_enabled' => '0'] + $values)->assertSessionHasNoErrors();
        $this->assertSame(static::KEY, config('game.story.api_key'));
        Http::assertSentCount(2);

        @unlink($file);
        @unlink("{$file}.lock");
    }
}
