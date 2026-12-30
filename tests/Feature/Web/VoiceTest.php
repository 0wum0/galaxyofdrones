<?php

namespace Tests\Feature\Web;

use App\Game\VoiceManager;
use Illuminate\Support\Facades\Artisan;
use Tests\Feature\Admin\AdminTestCase;

class VoiceTest extends AdminTestCase
{
    /**
     * The same number as in VoiceClips.js and record.py (FNV-1a).
     */
    protected function key($text)
    {
        $value = 0x811C9DC5;

        foreach (unpack('v*', mb_convert_encoding(trim($text), 'UTF-16LE')) as $code) {
            $value = (($value ^ $code) * 0x01000193) & 0xFFFFFFFF;
        }

        return sprintf('%08x', $value);
    }

    /**
     * If this fails, record the changed sentences: resources/voice/README.md.
     */
    public function testAllSentencesAreRecorded()
    {
        Artisan::call('voice:texts');

        foreach (json_decode(Artisan::output(), true) as $locale => $items) {
            $clips = json_decode(file_get_contents(public_path("voice/{$locale}/index.json")), true)['clips'];

            $this->assertGreaterThan(100, count($items));

            foreach ($items as $item) {
                $key = $this->key($item['text']);

                $this->assertContains($key, $clips, "{$locale}: {$item['text']}");
                $this->assertGreaterThan(2000, filesize(public_path("voice/{$locale}/{$key}.mp3")));
            }
        }
    }

    public function testSimpleSentences()
    {
        config()->set('app.default_locale', 'de');
        app()->setLocale('de');
        $manager = app(VoiceManager::class);

        $manager->say($this->player, VoiceManager::BUILDING, 'building', ['name' => 'Mine', 'level' => 3, 'planet' => 'Xyz']);
        $manager->say($this->player, VoiceManager::ATTACK, 'raid');

        $items = $manager->get($this->player);

        $this->assertStringContainsString('Xyz', $items[0]['text']);
        $this->assertSame(['Mine ist fertig.', 'Ein Gebäude ist fertig.'], $items[0]['clips']);
        $this->assertSame([], $items[1]['clips']);
    }
}
