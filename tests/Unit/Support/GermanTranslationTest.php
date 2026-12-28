<?php

namespace Tests\Unit\Support;

use App\Models\Building;
use App\Models\Resource;
use App\Models\Setting;
use App\Models\Unit;
use Database\Seeders\BuildingsTableSeeder;
use Database\Seeders\ResourcesTableSeeder;
use Database\Seeders\UnitsTableSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

class GermanTranslationTest extends TestCase
{
    use DatabaseMigrations;

    public function testFilesAreComplete()
    {
        foreach (glob(lang_path('en/*.php')) as $file) {
            $name = basename($file);
            $english = Arr::dot(require $file);
            $german = Arr::dot(require lang_path("de/{$name}"));

            $this->assertSame(array_keys($english), array_keys($german), $name);

            foreach ($english as $key => $text) {
                $this->assertSame($this->placeholders($text), $this->placeholders($german[$key]), "{$name}: {$key}");
            }
        }
    }

    public function testGameContentIsTranslated()
    {
        $this->seed([BuildingsTableSeeder::class, ResourcesTableSeeder::class, UnitsTableSeeder::class]);

        foreach ([Building::class, Resource::class, Unit::class] as $class) {
            foreach ($class::all() as $model) {
                foreach (['name', 'description'] as $key) {
                    $this->assertTrue(Lang::hasForLocale($model->{$key}['en'], 'de'), $model->{$key}['en']);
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

    protected function placeholders($text)
    {
        preg_match_all('/:[a-z]+/', $text, $matches);

        $placeholders = array_unique($matches[0]);
        sort($placeholders);

        return $placeholders;
    }
}
