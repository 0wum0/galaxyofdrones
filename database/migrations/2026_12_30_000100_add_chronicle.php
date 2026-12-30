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
        if (! Schema::hasColumn('announcements', 'forum_topic_id')) {
            Schema::table('announcements', function (Blueprint $table) {
                $table->unsignedBigInteger('forum_topic_id')->nullable()->unique();
                $table->foreign('forum_topic_id')->references('id')->on('forum_topics')->cascadeOnDelete();
            });
        }

        if (DB::getTablePrefix() === '' && DB::table('users')->exists() && ! DB::table('announcements')->whereNotNull('forum_topic_id')->exists()) {
            DB::transaction(fn () => $this->seed());
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        DB::table('announcements')->whereNotNull('forum_topic_id')->delete();

        Schema::table('announcements', function (Blueprint $table) {
            $table->dropForeign(['forum_topic_id']);
            $table->dropUnique(['forum_topic_id']);
            $table->dropColumn('forum_topic_id');
        });
    }

    /**
     * Create the topic with everything that is new.
     */
    protected function seed()
    {
        $news = fn () => DB::table('forum_categories')->whereNotNull('parent_id')->where('read_access', 'all')->where('topic_access', 'team')->orderBy('sort_order');
        $categoryId = $news()->where('image', 'forum-news')->value('id') ?? $news()->value('id');

        if (! $categoryId) {
            return;
        }

        $data = json_decode(file_get_contents(__DIR__.'/2026_12_30_000100_chronicle.json'), true);
        $times = ['created_at' => now(), 'updated_at' => now()];

        $topicId = DB::table('forum_topics')->insertGetId([
            'category_id' => $categoryId, 'title' => $data['content']['title'], 'is_official' => true, 'is_pinned' => true, 'post_count' => 1,
        ] + $times);

        // The search of the forum finds the names, the page shows the pictures.
        $postId = DB::table('forum_posts')->insertGetId([
            'topic_id' => $topicId, 'is_official' => true,
            'body' => implode("\n", [$data['content']['intro'], '', ...array_column($data['content']['entries'], 'title')]),
        ] + $times);

        DB::table('forum_topics')->where('id', $topicId)->update(['last_post_id' => $postId]);
        DB::table('announcements')->insert([
            'image' => $data['image'],
            'content' => json_encode($data['content'], JSON_UNESCAPED_UNICODE),
            'translations' => json_encode($data['translations'], JSON_UNESCAPED_UNICODE),
            'forum_topic_id' => $topicId,
        ] + $times);
    }
};
