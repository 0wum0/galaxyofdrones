<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    const ADS = [
        [
            'title' => 'Brauchst du. Musst du nicht kaufen.',
            'text' => 'Urlaub auf Rädern? Miete einfach von Menschen in deiner Nähe.',
            'button' => 'Jetzt entdecken',
            'image' => 'ad-leiu-travel',
        ],
        [
            'title' => 'Ich kaufe nicht. Ich leiu.',
            'text' => 'Bohrmaschine, Säge oder Anhänger: Leih dir, was du nur einmal brauchst.',
            'button' => 'Werkzeug finden',
            'image' => 'ad-leiu-tools',
        ],
        [
            'title' => 'Dein Zeug kann mehr.',
            'text' => 'Auto, Anhänger oder Werkzeug steht nur rum? Vermiete es und verdiene dir etwas dazu.',
            'button' => 'Selbst vermieten',
            'image' => 'ad-leiu-share',
        ],
    ];

    /**
     * Run the migrations. They can be repeated if the server stopped them.
     */
    public function up()
    {
        if (! Schema::hasColumn('ad_views', 'house_ad_id')) {
            Schema::table('ad_views', function (Blueprint $table) {
                $table->unsignedBigInteger('house_ad_id')->nullable();
            });
        }

        if (Schema::hasTable('house_ads')) {
            return;
        }

        Schema::create('house_ads', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->string('title', 80);
            $table->string('text', 200);
            $table->string('button', 30);
            $table->string('url');
            $table->string('image', 60);
            $table->string('color', 7)->default('#d3af37');
            $table->unsignedSmallInteger('seconds')->default(10);
            $table->boolean('is_enabled')->default(true)->index();
            $table->unsignedBigInteger('views')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->timestamps();
        });

        // The first ads belong to this one website, not to every copy of the game.
        if (parse_url((string) config('app.url'), PHP_URL_HOST) === 'galaxyofdrones.eu') {
            DB::table('house_ads')->insert(array_map(fn ($ad) => $ad + [
                'name' => 'leiu', 'url' => 'https://leiu.de/', 'created_at' => now(), 'updated_at' => now(),
            ], static::ADS));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('house_ads');
        Schema::table('ad_views', fn (Blueprint $table) => $table->dropColumn('house_ad_id'));
    }
};
