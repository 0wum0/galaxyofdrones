<?php

use App\Starmap\Renderer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    /**
     * The game has its own artwork now: remove the files of the former one
     * and draw the map again.
     */
    public function up()
    {
        $names = ['og-website', 'starmap-bg', 'sprite-grid', 'sprite-item', 'sprite-item-sm'];

        for ($i = 1; $i <= 7; ++$i) {
            $names[] = "planet-{$i}-bg";
        }

        foreach ($names as $name) {
            File::delete([public_path("images/{$name}.png"), resource_path("images/{$name}.png")]);
        }

        if (! app()->runningUnitTests()) {
            app(Renderer::class)->clear();
        }
    }
};
