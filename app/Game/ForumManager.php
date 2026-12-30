<?php

namespace App\Game;

use App\Models\Block;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Models\TeamLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The forum of the game. It belongs to the main game, the players of a season
 * use the same one.
 */
class ForumManager
{
    const TOPICS_PER_PAGE = 15;
    const POSTS_PER_PAGE = 10;

    /**
     * The days for which the team can stop a player from writing.
     */
    const MUTE_DAYS = [0, 1, 3, 7, 30];

    /**
     * Get the categories with their newest topics.
     *
     * @return array
     */
    public function state(User $user)
    {
        $categories = $this->categories($user);
        $ids = $categories->modelKeys();
        $counts = ForumTopic::whereIn('category_id', $ids)->groupBy('category_id')
            ->selectRaw('category_id, count(*) as topics, sum(post_count) as posts, max(last_post_id) as last_id')
            ->get()->keyBy('category_id');
        $last = ForumPost::with(['user', 'topic.chronicle'])->whereKey($counts->pluck('last_id'))->get()->keyBy('id');
        $unread = $this->unread($user, $ids)->groupBy('category_id')->selectRaw('category_id, count(*) as total')->pluck('total', 'category_id');

        $items = $categories->map(function (ForumCategory $category) use ($user, $counts, $last, $unread) {
            $count = $counts->get($category->id);
            $post = $last->get($count?->last_id);

            return $this->category($user, $category) + [
                'parent_id' => $category->parent_id,
                'topic_count' => (int) $count?->topics,
                'post_count' => (int) $count?->posts,
                'unread_count' => (int) $unread->get($category->id, 0),
                'last' => $post ? [
                    'topic_id' => $post->topic_id,
                    'title' => $this->title($post->topic),
                    'author' => $this->author($post)['name'],
                    'created_at' => $post->created_at->toDateTimeString(),
                ] : null,
            ];
        })->groupBy('parent_id');

        return $this->own($user) + [
            'groups' => ForumCategory::whereNull('parent_id')->orderBy('sort_order')->orderBy('id')->get()
                ->filter(fn ($group) => $items->has($group->id))
                ->map(fn ($group) => ['id' => $group->id, 'name' => $group->translation('name'), 'categories' => $items[$group->id]])
                ->values(),
        ];
    }

    /**
     * Get the topics of a category, the newest ones or the found ones.
     *
     * @return array
     */
    public function topics(User $user, ?ForumCategory $category = null, $search = '')
    {
        $query = ForumTopic::with(['user', 'category', 'chronicle', 'lastPost.user'])
            ->withCount(['posts as like_count' => fn ($query) => $query->join('forum_likes', 'forum_likes.post_id', '=', 'forum_posts.id')])
            ->whereIn('category_id', $category ? [$category->id] : $this->categories($user)->modelKeys());

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';

            $query->where(fn (Builder $query) => $query->where('title', 'like', $like)
                ->orWhereHas('posts', fn ($query) => $query->where('body', 'like', $like)));
        } elseif ($category) {
            $query->orderByDesc('is_pinned');
        }

        $topics = $query->orderByDesc('last_post_id')->paginate(static::TOPICS_PER_PAGE);
        $reads = $this->reads($user, $topics->getCollection()->modelKeys());

        $topics->setCollection($topics->getCollection()->map(fn (ForumTopic $topic) => $this->topic($topic) + [
            'like_count' => (int) $topic->like_count,
            'is_unread' => $topic->last_post_id > $reads[$topic->id],
            'last' => $topic->lastPost ? [
                'author' => $this->author($topic->lastPost)['name'],
                'created_at' => $topic->lastPost->created_at->toDateTimeString(),
            ] : null,
        ]));

        return $this->own($user) + [
            'category' => $category ? $this->category($user, $category) : null,
            'topics' => $topics,
        ];
    }

    /**
     * Get the posts of a topic. Without a page it starts at the first new post.
     *
     * @return array
     */
    public function show(User $user, ForumTopic $topic, $page = null)
    {
        $readId = $this->reads($user, [$topic->id])[$topic->id];
        $lastPage = max(1, (int) ceil($topic->post_count / static::POSTS_PER_PAGE));

        if (! $page) {
            $page = min($lastPage, intdiv($topic->posts()->where('id', '<=', $readId)->count(), static::POSTS_PER_PAGE) + 1);
        }

        $posts = $topic->posts()->with('user')->withCount('likes')
            ->withExists(['likes as is_liked' => fn ($query) => $query->whereKey($user->id)])
            ->orderBy('id')
            ->paginate(static::POSTS_PER_PAGE, ['*'], 'page', $page);

        $firstId = (int) $topic->posts()->min('id');
        $canReply = $this->canReply($user, $topic);
        $blockedIds = Block::where('user_id', $user->id)->pluck('blocked_id')->all();

        $items = $posts->getCollection()->map(fn (ForumPost $post) => [
            'id' => $post->id,
            'text' => $post->body,
            'body' => $this->format($post->body),
            'chronicle' => $topic->chronicle && $post->id === $firstId ? app(AnnouncementManager::class)->chronicle($topic->chronicle) : null,
            'author' => $this->author($post),
            'is_new' => $post->id > $readId && $post->user_id !== $user->id,
            'is_own' => $post->user_id === $user->id,
            'is_blocked' => in_array($post->user_id, $blockedIds),
            'like_count' => (int) $post->likes_count,
            'is_liked' => (bool) $post->is_liked,
            'can_edit' => $this->canEdit($user, $post, $topic) && ! ($topic->chronicle && $post->id === $firstId),
            'can_delete' => $this->canDelete($user, $post, $topic, $firstId),
            'edited_at' => $post->edited_at?->toDateTimeString(),
            'created_at' => $post->created_at->toDateTimeString(),
        ]);

        if ($items->isNotEmpty()) {
            $this->read($user, $topic, $items->last()['id']);
        }

        return $this->own($user) + [
            'category' => $this->category($user, $topic->category),
            'topic' => $this->topic($topic) + ['can_reply' => $canReply],
            'posts' => $posts->setCollection($items),
        ];
    }

    /**
     * Start a topic.
     *
     * @return ForumTopic
     */
    public function create(User $user, ForumCategory $category, $title, $body)
    {
        abort_unless($category->parent_id && $category->allows($user, 'topic'), 403);

        $this->checkMuted($user);

        return DB::transaction(function () use ($user, $category, $title, $body) {
            $topic = $category->topics()->create([
                'user_id' => $user->id,
                'title' => $title,
                'status' => $category->has_status ? 'open' : null,
            ]);

            $this->write($user, $topic, $body);

            return $topic;
        });
    }

    /**
     * Answer in a topic.
     */
    public function reply(User $user, ForumTopic $topic, $body)
    {
        $this->checkMuted($user);

        abort_unless($this->canReply($user, $topic), 403);

        DB::transaction(fn () => $this->write($user, $topic, $body));
    }

    /**
     * Change a post.
     */
    public function edit(User $user, ForumPost $post, $body)
    {
        $this->checkMuted($user);

        abort_unless($this->canEdit($user, $post, $post->topic), 403);

        if ($post->user_id !== $user->id) {
            $this->log($user, 'post_edit', $post, $post->body);
        }

        $post->update(['body' => $body, 'edited_at' => Carbon::now()]);
    }

    /**
     * Delete a post. The first one takes the whole topic with it.
     *
     * @return bool is the topic still there
     */
    public function delete(User $user, ForumPost $post)
    {
        $topic = $post->topic;
        $firstId = (int) $topic->posts()->min('id');

        abort_unless($this->canDelete($user, $post, $topic, $firstId), 403);

        return DB::transaction(function () use ($user, $post, $topic, $firstId) {
            if ($post->user_id !== $user->id) {
                $this->log($user, 'post_delete', $post, $post->body);
            }

            if ($post->id === $firstId) {
                $topic->delete();

                return false;
            }

            $post->delete();
            $topic->recount();

            return true;
        });
    }

    /**
     * Change the settings of a topic, only for the team.
     */
    public function manage(User $user, ForumTopic $topic, array $data)
    {
        if (isset($data['category_id']) && (int) $data['category_id'] !== $topic->category_id) {
            $category = ForumCategory::whereNotNull('parent_id')->findOrFail($data['category_id']);

            $data['status'] = $category->has_status ? ($topic->status ?? 'open') : null;
        }

        $topic->update($data);

        TeamLog::write($user, 'topic_change', $topic->title.': '.json_encode($topic->getChanges(), JSON_UNESCAPED_UNICODE));
    }

    /**
     * Like a post or take it back.
     */
    public function like(User $user, ForumPost $post)
    {
        abort_if($post->user_id === $user->id, 403);

        $post->likes()->toggle([$user->id]);
    }

    /**
     * Stop a player from writing for some days, zero allows it again.
     */
    public function mute(User $member, User $user, $days)
    {
        abort_if($user->isAdmin() || $user->is($member) || ($user->isTeam() && ! $member->isAdmin()), 403);

        $user->forceFill(['muted_until' => $days ? Carbon::now()->addDays($days) : null])->save();

        TeamLog::write($member, 'mute', "{$user->username}: {$days}");
    }

    /**
     * Mark everything as read.
     */
    public function readAll(User $user)
    {
        DB::table('forum_reads')->where('user_id', $user->id)->delete();
        $user->update(['forum_read_id' => (int) ForumPost::max('id')]);
    }

    /**
     * Count the topics with new posts.
     *
     * @return int
     */
    public function unreadCount(User $user)
    {
        return $this->unread($user, $this->categories($user)->modelKeys())->count();
    }

    /**
     * Get the topic if the player can see it.
     *
     * @return ForumTopic
     */
    public function find(User $user, $id)
    {
        $topic = ForumTopic::with(['category.parent', 'user'])->findOrFail($id);

        abort_unless($topic->category->allows($user, 'read'), 404);

        return $topic;
    }

    /**
     * Get the post if the player can see it.
     *
     * @return ForumPost
     */
    public function findPost(User $user, $id)
    {
        $post = ForumPost::findOrFail($id);

        return $post->setRelation('topic', $this->find($user, $post->topic_id));
    }

    /**
     * Get the category if the player can see it.
     *
     * @return ForumCategory
     */
    public function findCategory(User $user, $id)
    {
        $category = ForumCategory::with('parent')->whereNotNull('parent_id')->findOrFail($id);

        abort_unless($category->allows($user, 'read'), 404);

        return $category;
    }

    /**
     * Make safe html of a text: links and quotes.
     *
     * @return string
     */
    public function format($text)
    {
        $html = '';
        $quote = [];
        $lines = [];

        $flush = function () use (&$html, &$quote, &$lines) {
            if ($quote) {
                $html .= '<blockquote>'.implode('<br>', $quote).'</blockquote>';
            } elseif ($lines) {
                $html .= '<p>'.implode('<br>', $lines).'</p>';
            }

            $quote = $lines = [];
        };

        foreach (preg_split('/\R/u', trim($text)) as $line) {
            $isQuote = str_starts_with($line, '>');

            if ($isQuote ? $lines : ($quote || trim($line) === '')) {
                $flush();
            }

            if ($isQuote) {
                $quote[] = $this->links(e(ltrim(substr($line, 1))));
            } elseif (trim($line) !== '') {
                $lines[] = $this->links(e($line));
            }
        }

        $flush();

        return $html;
    }

    protected function links($html)
    {
        return preg_replace_callback('~https?://(?:(?!&quot;|&#039;|&lt;|&gt;)[^\s<])+~i', function ($match) {
            $url = rtrim($match[0], '.,;:!?)');

            return '<a href="'.$url.'" target="_blank" rel="nofollow ugc noopener noreferrer">'.$url.'</a>'.substr($match[0], strlen($url));
        }, $html);
    }

    /**
     * Get the categories which the player can see.
     *
     * @return Collection
     */
    protected function categories(User $user)
    {
        return ForumCategory::with('parent')->whereNotNull('parent_id')->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn (ForumCategory $category) => $category->allows($user, 'read'));
    }

    /**
     * @return Builder
     */
    protected function unread(User $user, array $categoryIds)
    {
        return ForumTopic::whereIn('category_id', $categoryIds)
            ->where('last_post_id', '>', (int) $user->forum_read_id)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('forum_reads')
                ->whereColumn('forum_reads.topic_id', 'forum_topics.id')
                ->where('forum_reads.user_id', $user->id)
                ->whereColumn('forum_reads.post_id', '>=', 'forum_topics.last_post_id'));
    }

    /**
     * Get the last read post of every topic.
     *
     * @return array
     */
    protected function reads(User $user, array $topicIds)
    {
        $reads = DB::table('forum_reads')->where('user_id', $user->id)->whereIn('topic_id', $topicIds)->pluck('post_id', 'topic_id');
        $result = [];

        foreach ($topicIds as $id) {
            $result[$id] = max((int) $user->forum_read_id, (int) $reads->get($id, 0));
        }

        return $result;
    }

    protected function read(User $user, ForumTopic $topic, $postId)
    {
        if ($postId > $this->reads($user, [$topic->id])[$topic->id]) {
            DB::table('forum_reads')->upsert(
                [['user_id' => $user->id, 'topic_id' => $topic->id, 'post_id' => $postId]], ['user_id', 'topic_id'], ['post_id']
            );
        }
    }

    protected function write(User $user, ForumTopic $topic, $body)
    {
        $post = $topic->posts()->create(['user_id' => $user->id, 'body' => $body]);
        $isRead = $this->reads($user, [$topic->id])[$topic->id] >= $topic->last_post_id;

        $topic->recount();

        // The posts between must stay unread.
        if ($isRead) {
            $this->read($user, $topic, $post->id);
        }
    }

    protected function canReply(User $user, ForumTopic $topic)
    {
        return $topic->category->allows($user, 'reply') && (! $topic->is_closed || $user->isTeam());
    }

    protected function canEdit(User $user, ForumPost $post, ForumTopic $topic)
    {
        return $user->isTeam() || ($post->user_id === $user->id && ! $topic->is_closed && ! $user->isMuted());
    }

    protected function canDelete(User $user, ForumPost $post, ForumTopic $topic, $firstId)
    {
        return $user->isTeam()
            || ($post->user_id === $user->id && ! $topic->is_closed && ($post->id !== $firstId || $topic->post_count < 2));
    }

    protected function checkMuted(User $user)
    {
        if ($user->isMuted()) {
            throw ValidationException::withMessages(['body' => trans('messages.forum.muted', [
                'time' => $user->muted_until->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i'),
            ])]);
        }
    }

    protected function own(User $user)
    {
        return ['is_team' => $user->isTeam()];
    }

    protected function category(User $user, ForumCategory $category)
    {
        return [
            'id' => $category->id,
            'name' => $category->translation('name'),
            'description' => $category->translation('description'),
            'image' => NewsManager::image($category->image),
            'has_status' => $category->has_status,
            'is_team' => ! ($category->read_access === ForumCategory::ACCESS_ALL && $category->parent?->read_access === ForumCategory::ACCESS_ALL),
            'can_create' => $category->allows($user, 'topic'),
        ];
    }

    protected function topic(ForumTopic $topic)
    {
        return [
            'id' => $topic->id,
            'category_id' => $topic->category_id,
            'category' => $topic->category->translation('name'),
            'title' => $this->title($topic),
            'status' => $topic->status,
            'is_pinned' => $topic->is_pinned,
            'is_closed' => $topic->is_closed,
            'reply_count' => max(0, $topic->post_count - 1),
            'author' => $this->author($topic),
            'created_at' => $topic->created_at->toDateTimeString(),
        ];
    }

    /**
     * Get the title, the page with everything that is new has translations.
     *
     * @return string
     */
    protected function title(ForumTopic $topic)
    {
        return $topic->chronicle?->translations[app()->getLocale()][$topic->title] ?? $topic->title;
    }

    /**
     * Get the author of a topic or a post.
     *
     * @param ForumTopic|ForumPost $item
     *
     * @return array
     */
    protected function author($item)
    {
        $user = $item->user;

        return [
            'name' => $item->is_official ? setting('title') : ($user?->username ?? trans('messages.forum.deleted_player')),
            'username' => $user?->username,
            'avatar' => $user ? $user->avatar() : asset('images/app-icon-apple.png'),
            'role' => $item->is_official ? User::ROLE_ADMIN : $user?->teamRole(),
            'is_muted' => (bool) $user?->isMuted(),
        ];
    }

    protected function log(User $user, $action, ForumPost $post, $text)
    {
        TeamLog::write($user, $action, ($post->user?->username ?? '–')." ({$post->topic->title}): {$text}");
    }
}
