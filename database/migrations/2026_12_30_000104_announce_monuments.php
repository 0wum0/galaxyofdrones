<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Prepare the next news. It is only a draft, an administrator publishes it.
     */
    public function up()
    {
        if (DB::getTablePrefix() !== '' || ! DB::table('users')->exists()) {
            return;
        }

        $data = json_decode(file_get_contents(__DIR__.'/2026_12_30_000104_monuments.json'), true);

        if (DB::table('announcements')->where('image', $data['image'])->exists()) {
            return;
        }

        DB::table('announcements')->insert([
            'image' => $data['image'],
            'content' => json_encode($data['content'], JSON_UNESCAPED_UNICODE),
            'translations' => json_encode($data['translations'], JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        DB::table('announcements')->where('image', 'banner-monuments')->whereNull('published_at')->delete();
    }
};
