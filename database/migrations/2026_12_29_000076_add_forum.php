<?php

use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. They can be repeated if the server stopped them.
     */
    public function up()
    {
        // A running season has its own copy of the tables.
        foreach (['', Universe::PREFIX] as $prefix) {
            if (Schema::hasTable("{$prefix}users")) {
                $this->extend($prefix);
            }
        }

        $this->table('forum_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->foreign('parent_id')->references('id')->on('forum_categories')->cascadeOnDelete();
            $table->text('name');
            $table->text('description')->nullable();
            $table->string('image', 50)->default('forum-general');
            $table->unsignedInteger('sort_order')->default(0);
            // Who can see it, start a topic and answer: "all" or "team".
            $table->string('read_access', 10)->default('all');
            $table->string('topic_access', 10)->default('all');
            $table->string('reply_access', 10)->default('all');
            $table->boolean('has_status')->default(false);
            $table->timestamps();
        });

        $this->table('forum_topics', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->foreign('category_id')->references('id')->on('forum_categories')->cascadeOnDelete();
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('title', 120);
            $table->string('status', 20)->nullable();
            $table->boolean('is_official')->default(false);
            $table->boolean('is_pinned')->default(false);
            $table->boolean('is_closed')->default(false);
            $table->unsignedInteger('post_count')->default(0);
            $table->unsignedBigInteger('last_post_id')->default(0)->index();
            $table->timestamps();
        });

        $this->table('forum_posts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('topic_id');
            $table->foreign('topic_id')->references('id')->on('forum_topics')->cascadeOnDelete();
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->text('body');
            $table->boolean('is_official')->default(false);
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
        });

        $this->table('forum_likes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('post_id');
            $table->foreign('post_id')->references('id')->on('forum_posts')->cascadeOnDelete();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['post_id', 'user_id']);
        });

        $this->table('forum_reads', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedBigInteger('topic_id');
            $table->foreign('topic_id')->references('id')->on('forum_topics')->cascadeOnDelete();
            $table->unsignedBigInteger('post_id');
            $table->unique(['user_id', 'topic_id']);
        });

        $this->table('tickets', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('category', 20);
            $table->string('subject', 120);
            $table->string('status', 20)->default('open')->index();
            // The player has not read the last answer yet.
            $table->boolean('is_unread')->default(false);
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
        });

        $this->table('ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ticket_id');
            $table->foreign('ticket_id')->references('id')->on('tickets')->cascadeOnDelete();
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->boolean('is_team')->default(false);
            $table->text('body');
            $table->timestamps();
        });

        // What the team has done, only for the administrator.
        $this->table('team_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('action', 30);
            $table->text('text')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        // The season uses the forum of the main game.
        if (! Universe::isSeason() && ! DB::table('forum_categories')->exists()) {
            DB::transaction(fn () => $this->seed());
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        foreach (['team_logs', 'ticket_messages', 'tickets', 'forum_reads', 'forum_likes', 'forum_posts', 'forum_topics', 'forum_categories'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('reports', fn (Blueprint $table) => $table->dropColumn('closed_by'));
        Schema::table('messages', fn (Blueprint $table) => $table->dropColumn('type'));
        Schema::table('users', fn (Blueprint $table) => $table->dropIndex(['role']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['role', 'muted_until', 'forum_read_id']));
    }

    protected function extend($prefix)
    {
        $this->columns("{$prefix}users", [
            // The role in the game, it does not open the admin panel.
            'role' => fn (Blueprint $table) => $table->string('role', 20)->nullable()->index(),
            'muted_until' => fn (Blueprint $table) => $table->timestamp('muted_until')->nullable(),
            // All posts up to this one count as read.
            'forum_read_id' => fn (Blueprint $table) => $table->unsignedBigInteger('forum_read_id')->default(0),
        ]);

        $this->columns("{$prefix}messages", [
            'type' => fn (Blueprint $table) => $table->string('type', 20)->nullable(),
        ]);

        $this->columns("{$prefix}reports", [
            'closed_by' => fn (Blueprint $table) => $table->unsignedInteger('closed_by')->nullable(),
        ]);
    }

    protected function columns($table, array $columns)
    {
        foreach ($columns as $name => $callback) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, $name)) {
                Schema::table($table, $callback);
            }
        }
    }

    protected function table($name, callable $callback)
    {
        if (! Schema::hasTable($name)) {
            Schema::create($name, $callback);
        }
    }

    /**
     * Create the first categories and topics. The administrator can change all
     * of them.
     */
    protected function seed()
    {
        $now = Carbon::now();
        $order = 0;
        $data = require __DIR__.'/../seeders/data/forum.php';

        foreach ($data as $group) {
            $parentId = $this->category($group, null, ++$order, $now);

            foreach ($group['children'] as $child) {
                $categoryId = $this->category($child, $parentId, ++$order, $now);

                foreach ($child['topics'] ?? [] as $title => $body) {
                    $topicId = DB::table('forum_topics')->insertGetId([
                        'category_id' => $categoryId, 'title' => $title, 'is_official' => true, 'is_pinned' => true,
                        'is_closed' => true, 'post_count' => 1, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                    $postId = DB::table('forum_posts')->insertGetId([
                        'topic_id' => $topicId, 'body' => $body, 'is_official' => true, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                    DB::table('forum_topics')->where('id', $topicId)->update(['last_post_id' => $postId]);
                }
            }
        }
    }

    protected function category(array $data, $parentId, $order, $now)
    {
        return DB::table('forum_categories')->insertGetId([
            'parent_id' => $parentId,
            'name' => json_encode($data['name'], JSON_UNESCAPED_UNICODE),
            'description' => isset($data['description']) ? json_encode($data['description'], JSON_UNESCAPED_UNICODE) : null,
            'image' => $data['image'] ?? 'forum-general',
            'sort_order' => $order * 10,
            'read_access' => $data['read'] ?? 'all',
            'topic_access' => $data['topic'] ?? 'all',
            'reply_access' => $data['reply'] ?? 'all',
            'has_status' => $data['status'] ?? false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
