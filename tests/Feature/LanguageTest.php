<?php

namespace Tests\Feature;

use App\Game\DiscordManager;
use App\Game\VoiceManager;
use App\Models\Message;
use App\Models\PushMessage;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\Language;
use Database\Seeders\SettingsTableSeeder;
use Database\Seeders\UnitsTableSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LanguageTest extends TestCase
{
    use DatabaseMigrations;

    public function testVisitor()
    {
        $this->seed(SettingsTableSeeder::class);

        $this->get('/login')->assertOk()->assertSee('<html lang="en">', false);
        $this->withHeader('Accept-Language', 'de-AT,de;q=0.9,en;q=0.5')->get('/login')->assertSee('<html lang="de">', false);
        $this->withHeader('Accept-Language', 'xx')->get('/login')->assertSee('<html lang="en">', false);

        $this->get('/login?lang=de')->assertSee('<html lang="de">', false)->assertCookie(Language::COOKIE, 'de');
        $this->get('/login?lang[]=de')->assertOk()->assertSee('<html lang="en">', false);
        $this->get('/login?lang=../en')->assertOk();
        $this->withCookie(Language::COOKIE, 'de')->get('/login')->assertSee('<html lang="de">', false)->assertSee('hreflang="en"', false);
    }

    public function testPlayer()
    {
        $this->seed(SettingsTableSeeder::class);

        $user = User::factory()->create(['locale' => 'de']);
        $this->assertSame('de', $user->preferredLocale());
        $this->actingAs($user)->get('/start')->assertSee('<html lang="de">', false);
        $this->get('/start?lang=en&a=1')->assertRedirect(url('/start?a=1'));
        $this->assertSame('en', $user->fresh()->locale);
    }

    public function testTextsForOthers()
    {
        Http::fake();
        $this->seed(UnitsTableSeeder::class);

        config()->set('game.push.is_enabled', true);
        $user = User::factory()->create(['locale' => 'de']);
        $unit = Unit::first();

        // The game speaks English at the moment.
        $text = trans('messages.enemy.message', [
            'name' => $unit->translation('name'), 'level' => 3, 'share' => 50, 'energy' => '12,345', 'experience' => '1,234,567',
        ])."\n".trans('messages.enemy.message_solarion', ['count' => 5]);

        $message = Message::create(['recipient_id' => $user->id, 'message' => $text]);

        app()->setLocale('de');
        $this->assertSame(trans('messages.enemy.message', [
            'name' => $unit->translation('name'), 'level' => 3, 'share' => 50, 'energy' => '12.345', 'experience' => '1.234.567',
        ])."\n".trans('messages.enemy.message_solarion', ['count' => 5]), $message->message);
        app()->setLocale('en');

        // Nobody changes what the players write.
        $own = Message::create(['sender_id' => User::factory()->create()->id, 'recipient_id' => $user->id, 'message' => trans('messages.laboratory')]);
        $this->assertSame('Laboratory', $own->message);

        app(DiscordManager::class)->notify($user, 'market', trans('messages.laboratory'), 'Laboratory-Fan 1,000');
        $push = PushMessage::latest('id')->first();
        $this->assertSame(['Labor', 'Laboratory-Fan 1.000'], [$push->title, str_replace('Labor-Fan', 'Laboratory-Fan', $push->text)]);

        app(VoiceManager::class)->say($user, VoiceManager::DRONES, 'drones', ['name' => $unit->translation('name')]);
        $item = last(app(VoiceManager::class)->get($user));
        $this->assertSame(Language::in('de', fn () => trans('messages.voice.drones', ['name' => $unit->translation('name')])), $item['text']);

        $this->assertSame('en', app()->getLocale());
        $user->notify(new MessageSended($message->id, false));
        $this->assertSame('1,234.5', Language::number(1234.5, 1));
    }
}
