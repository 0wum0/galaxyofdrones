<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
    {
        if (! Schema::hasTable('announcements')) {
            Schema::create('announcements', function (Blueprint $table) {
                $table->id();
                $table->string('image', 60);
                $table->json('content');
                $table->json('translations')->nullable();
                $table->dateTime('published_at')->nullable()->index();
                $table->timestamps();
            });
        }

        foreach (['messages', 'users'] as $name) {
            if (! Schema::hasColumn($name, 'announcement_id')) {
                Schema::table($name, function (Blueprint $table) use ($name) {
                    $column = $table->unsignedBigInteger('announcement_id')->nullable();

                    if ($name === 'messages') {
                        $column->index();
                    }
                });
            }
        }

        // The first one is a draft, the administrator decides when it is shown.
        $file = __DIR__.'/2026_12_30_000098_announcement.json';

        if (DB::getTablePrefix() === '' && is_file($file) && DB::table('users')->exists() && ! DB::table('announcements')->exists()) {
            $draft = json_decode(file_get_contents($file), true);

            DB::table('announcements')->insert([
                'image' => $draft['image'],
                'content' => json_encode($draft['content'], JSON_UNESCAPED_UNICODE),
                'translations' => json_encode($draft['translations'], JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex(['announcement_id']);
            $table->dropColumn('announcement_id');
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('announcement_id'));
        Schema::dropIfExists('announcements');
    }
};
