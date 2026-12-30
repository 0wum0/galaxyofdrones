<?php

namespace Tests\Unit\Support;

use App\Models\Building;
use App\Models\Resource;
use App\Models\Setting;
use App\Models\Unit;
use App\Support\Language;
use Database\Seeders\BuildingsTableSeeder;
use Database\Seeders\ResourcesTableSeeder;
use Database\Seeders\UnitsTableSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

class TranslationTest extends TestCase
{
    use DatabaseMigrations;

    public function testFilesAreComplete()
    {
        foreach (glob(lang_path('en/*.php')) as $file) {
            $name = basename($file);
            $english = Arr::dot(require $file);

            foreach ($this->languages() as $locale) {
                $texts = Arr::dot(require lang_path("{$locale}/{$name}"));

                // The panel of the admin exists in German and English only.
                $expected = $locale === 'de' ? $english : Arr::where($english, fn ($text, $key) => ! str_starts_with($key, 'watch.'));

                $this->assertEqualsCanonicalizing(array_keys($expected), array_keys($texts), "{$locale}: {$name}");

                foreach ($expected as $key => $text) {
                    $this->assertSame($this->placeholders($text), $this->placeholders($texts[$key]), "{$locale}: {$name}: {$key}");
                }
            }
        }
    }

    public function testGameContentIsTranslated()
    {
        $this->seed([BuildingsTableSeeder::class, ResourcesTableSeeder::class, UnitsTableSeeder::class]);

        foreach ([Building::class, Resource::class, Unit::class] as $class) {
            foreach ($class::all() as $model) {
                foreach (['name', 'description'] as $key) {
                    foreach ($this->languages() as $locale) {
                        $this->assertTrue(Lang::hasForLocale($model->{$key}['en'], $locale), "{$locale}: {$model->{$key}['en']}");
                    }
                }
            }
        }

        $this->assertSame('Kommandozentrale', Building::first()->translation('name', 'de'));
        $this->assertSame('Command Center', Building::first()->translation('name', 'en'));
    }

    public function testCustomTextIsKept()
    {
        $setting = new Setting(['key' => 'title', 'value' => ['en' => 'messages']]);
        $this->assertSame('messages', $setting->translation('value', 'de'));

        $setting->setTranslation('value', 'Mein Spiel', 'de');
        $this->assertSame('Mein Spiel', $setting->translation('value', 'de'));
    }

    protected function languages()
    {
        return array_diff(array_keys(Language::names()), ['en']);
    }

    protected function placeholders($text)
    {
        preg_match_all('/:[a-z]+/', $text, $matches);

        $placeholders = array_unique($matches[0]);
        sort($placeholders);

        return $placeholders;
    }
}
