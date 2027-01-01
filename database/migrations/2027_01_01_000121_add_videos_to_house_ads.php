<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    const ADS = [
        [
            'title' => 'Nur einmal gebraucht? Musst du nicht kaufen!',
            'text' => 'Miete einfach von Menschen in deiner Nähe.',
            'button' => 'Jetzt entdecken',
            'image' => 'ad-leiu-tools',
            'video' => 'ad-leiu-15',
            'seconds' => 15,
        ],
        [
            'title' => 'Brauchst du. Musst du nicht kaufen.',
            'text' => 'Werkzeug, Wohnmobil oder Hüpfburg: Miete, was du brauchst.',
            'button' => 'Jetzt entdecken',
            'image' => 'ad-leiu-travel',
            'video' => 'ad-leiu-30',
            'seconds' => 30,
        ],
    ];

    /**
     * Run the migrations. They can be repeated if the server stopped them.
     */
    public function up()
    {
        if (! Schema::hasColumn('house_ads', 'video')) {
            Schema::table('house_ads', function (Blueprint $table) {
                $table->string('video', 60)->nullable();
            });
        }

        // These ads belong to this one website, not to every copy of the game.
        if (parse_url((string) config('app.url'), PHP_URL_HOST) === 'galaxyofdrones.eu') {
            foreach (static::ADS as $ad) {
                DB::table('house_ads')->updateOrInsert(['video' => $ad['video']], $ad + [
                    'name' => 'leiu', 'url' => 'https://leiu.de/', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        DB::table('house_ads')->whereNotNull('video')->delete();
        Schema::table('house_ads', fn (Blueprint $table) => $table->dropColumn('video'));
    }
};
