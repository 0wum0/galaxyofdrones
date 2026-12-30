<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
    {
        // Who already plays keeps the whole menu, so it is empty for them.
        if (! Schema::hasColumn('users', 'menu_seen')) {
            Schema::table('users', fn (Blueprint $table) => $table->json('menu_seen')->nullable());
        }

        foreach (['mail_scope' => 'string', 'mailed_at' => 'dateTime'] as $name => $type) {
            if (! Schema::hasColumn('announcements', $name)) {
                Schema::table('announcements', fn (Blueprint $table) => $type === 'string'
                    ? $table->string($name, 10)->nullable()
                    : $table->dateTime($name)->nullable());
            }
        }

        if (! Schema::hasTable('announcement_mails')) {
            Schema::create('announcement_mails', function (Blueprint $table) {
                $table->unsignedBigInteger('announcement_id');
                $table->unsignedInteger('user_id');
                $table->unsignedTinyInteger('tries')->default(0);
                $table->dateTime('sent_at')->nullable()->index();
                $table->dateTime('updated_at')->nullable();
                $table->primary(['announcement_id', 'user_id']);
                $table->foreign('announcement_id')->references('id')->on('announcements')->onDelete('cascade');
                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            });
        }

        // Only this website has a new address.
        if (DB::getTablePrefix() === '' && Str::endsWith((string) parse_url(config('app.url'), PHP_URL_HOST), config('game.moved.host')) && DB::table('users')->exists()) {
            $this->announceMove(json_decode(file_get_contents(__DIR__.'/2026_12_30_000099_move.json'), true));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('announcement_mails');
        Schema::table('announcements', fn (Blueprint $table) => $table->dropColumn(['mail_scope', 'mailed_at']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('menu_seen'));
    }

    /**
     * It is the first point of the open draft. If the news are already
     * published, it is a draft of its own.
     */
    protected function announceMove(array $move)
    {
        $draft = DB::table('announcements')->whereNull('published_at')->orderBy('id')->first();
        $encode = fn ($value) => json_encode($value, JSON_UNESCAPED_UNICODE);

        if (! $draft) {
            DB::table('announcements')->insert([
                'image' => $move['entry']['image'],
                'content' => $encode(['title' => $move['entry']['title'], 'intro' => $move['intro'], 'outro' => '', 'entries' => [$move['entry']]]),
                'translations' => $encode($move['translations']),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return;
        }

        $content = json_decode($draft->content, true);

        if (in_array($move['entry']['title'], array_column($content['entries'], 'title'), true)) {
            return;
        }

        array_unshift($content['entries'], $move['entry']);
        $translations = json_decode($draft->translations ?: '[]', true);

        foreach ($move['translations'] as $locale => $texts) {
            unset($texts[$move['intro']]);
            $translations[$locale] = $texts + ($translations[$locale] ?? []);
        }

        DB::table('announcements')->where('id', $draft->id)->update(['content' => $encode($content), 'translations' => $encode($translations), 'updated_at' => now()]);
    }
};
