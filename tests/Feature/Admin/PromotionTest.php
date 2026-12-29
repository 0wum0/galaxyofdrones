<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Admin\PromotionController;

class PromotionTest extends AdminTestCase
{
    public function testIndex()
    {
        $response = $this->get('/admin/bekannt')->assertOk()->assertSee('sitemap.xml');

        foreach (PromotionController::VIDEOS as $name => [$title, $text]) {
            $response->assertSee($title)->assertSee($text);
            $this->assertFileExists(resource_path("video/{$name}.mp4"));
        }
    }
}
