<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Tests\TestCase;

class AddressTest extends TestCase
{
    public function testConfiguredAddress()
    {
        $file = tempnam(sys_get_temp_dir(), 'config');
        file_put_contents($file, json_encode(['app.url' => 'https://galaxy.example']));

        config(['game.config_file' => $file]);
        (new AppServiceProvider($this->app))->boot();
        unlink($file);

        $this->assertEquals('https://galaxy.example', config('app.url'));
        $this->assertEquals('https://galaxy.example/login', route('login'));
    }
}
