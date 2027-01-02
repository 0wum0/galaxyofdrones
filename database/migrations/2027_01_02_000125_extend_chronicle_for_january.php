<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Put the newest things to the top of the topic with everything that is
     * new. It may have been changed in the meantime, so the rest stays.
     */
    public function up()
    {
        DB::transaction(function () {
            $announcement = DB::table('announcements')->whereNotNull('forum_topic_id')->lockForUpdate()->first();

            if (! $announcement) {
                return;
            }

            $data = json_decode(file_get_contents(__DIR__.'/2027_01_02_000125_chronicle.json'), true);
            $content = json_decode($announcement->content, true);
            $translations = json_decode($announcement->translations ?? '', true) ?: [];
            $titles = array_column($content['entries'], 'title');

            if (in_array($data['entries'][0]['title'], $titles, true)) {
                return;
            }

            $content['entries'] = array_merge($data['entries'], $content['entries']);

            // A chapter is only named at its first entry.
            $chapter = null;

            foreach ($content['entries'] as &$entry) {
                if (empty($entry['chapter'])) {
                    continue;
                }

                if ($entry['chapter'] === $chapter) {
                    unset($entry['chapter'], $entry['chapter_image']);
                } else {
                    $chapter = $entry['chapter'];
                }
            }

            unset($entry);

            foreach ($data['translations'] as $locale => $texts) {
                $translations[$locale] = $texts + ($translations[$locale] ?? []);
            }

            DB::table('announcements')->where('id', $announcement->id)->update([
                'content' => json_encode($content, JSON_UNESCAPED_UNICODE),
                'translations' => json_encode($translations, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
    }
};
