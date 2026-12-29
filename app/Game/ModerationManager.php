<?php

namespace App\Game;

use App\Models\AllianceMessage;
use App\Models\ChatMessage;
use App\Models\ForumPost;
use App\Models\Message;
use App\Models\Report;
use App\Models\TeamLog;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The players report others and the administrator decides about it. The reports
 * are always in the main game, because the accounts are there.
 */
class ModerationManager
{
    /**
     * The days of a block, zero is a block without an end.
     */
    const ACTIONS = [
        'dismiss' => null,
        'warn' => null,
        'ban_1' => 1,
        'ban_3' => 3,
        'ban_7' => 7,
        'ban_30' => 30,
        'ban' => 0,
    ];

    /**
     * The days after which a closed report is deleted.
     */
    const KEEP_DAYS = 180;

    /**
     * Report a player.
     *
     * @return Report
     */
    public function report(User $reporter, $type, $target, $reason, $text = null)
    {
        [$user, $content, $contentId] = $this->find($reporter, $type, $target);

        if ($user->id === $reporter->id) {
            $this->fail('self');
        }

        if ($user->is_bot) {
            $this->fail('bot');
        }

        $values = [
            'user_id' => $user->id,
            'reporter_id' => $reporter->id,
            'type' => $type,
            'content_id' => $contentId,
            // The forum and the global chat belong to the main game.
            'is_season' => ! in_array($type, ['post', 'global'], true) && Universe::isSeason(),
        ];

        return Universe::inMain(function () use ($values, $reason, $text, $content, $user) {
            if (Report::where($values)->whereNull('closed_at')->exists()) {
                $this->fail('twice');
            }

            $report = Report::create($values + ['reason' => $reason, 'text' => $text, 'content' => $content]);

            if ($admin = User::find(User::ADMIN_ID)) {
                $this->write($admin, trans('messages.report.message.admin', [
                    'name' => $user->username,
                    'reason' => trans("messages.report.reasons.{$reason}"),
                ]));
            }

            return $report;
        });
    }

    /**
     * Get the open reports of every player, the oldest ones are first.
     *
     * @return Collection
     */
    public function open()
    {
        return Report::with(['user', 'reporter'])
            ->whereNull('closed_at')
            ->orderBy('id')
            ->limit(300)
            ->get()
            ->groupBy('user_id');
    }

    /**
     * Count the open reports.
     *
     * @return int
     */
    public function openCount()
    {
        return Report::whereNull('closed_at')->count();
    }

    /**
     * Close the reports about a player.
     *
     * @param User|null $member who has decided it
     */
    public function close(User $user, array $ids, $action, $note = null, ?User $member = null)
    {
        $reports = Report::with('reporter')
            ->where('user_id', $user->id)
            ->whereNull('closed_at')
            ->whereKey($ids)
            ->get();

        if ($reports->isEmpty()) {
            return false;
        }

        DB::transaction(function () use ($user, $reports, $action, $note, $member) {
            Report::whereKey($reports->modelKeys())->update([
                'action' => $action, 'note' => $note, 'closed_at' => Carbon::now(), 'closed_by' => $member?->id,
            ]);

            $reason = $note ?: $reports->pluck('reason')->unique()
                ->map(fn ($reason) => trans("messages.report.reasons.{$reason}"))
                ->implode(', ');

            $this->punish($user, $action, $reason);
        });

        // The answer does not tell what has been done.
        $answer = trans('messages.report.message.'.($action === 'dismiss' ? 'dismissed' : 'accepted'), [
            'name' => $user->username,
        ]);

        $reports->pluck('reporter')->filter()->unique('id')->each(fn (User $reporter) => $this->write($reporter, $answer));

        return true;
    }

    /**
     * Warn or block a player. Other actions do nothing.
     */
    public function punish(User $user, $action, $reason)
    {
        if ($action === 'warn') {
            $this->write($user, trans('messages.report.message.warning', ['reason' => $reason]));
        } elseif ((static::ACTIONS[$action] ?? null) !== null) {
            $this->ban($user, static::ACTIONS[$action], $reason);
        }
    }

    /**
     * End the block of a player.
     */
    public function release(User $user)
    {
        $user->update(['is_enabled' => true, 'banned_until' => null, 'ban_reason' => null]);
    }

    /**
     * Block the account. A block without days has no end.
     */
    public function ban(User $user, $days, $reason)
    {
        abort_if($user->id === User::ADMIN_ID, 403);

        $user->update([
            'is_enabled' => false,
            'banned_until' => $days ? Carbon::now()->addDays($days) : null,
            'ban_reason' => mb_substr($reason, 0, 255),
        ]);
    }

    /**
     * End the blocks and forget the old reports.
     */
    public function run()
    {
        User::where('is_enabled', false)
            ->whereNotNull('banned_until')
            ->where('banned_until', '<=', Carbon::now())
            ->eachById(fn (User $user) => $user->update([
                'is_enabled' => true, 'banned_until' => null, 'ban_reason' => null,
            ]));

        $limit = Carbon::now()->subDays(static::KEEP_DAYS);

        Report::where('closed_at', '<', $limit)->delete();
        TeamLog::where('created_at', '<', $limit)->delete();
        Ticket::where('status', Ticket::STATUS_CLOSED)->where('updated_at', '<', $limit)->delete();
        app(TicketManager::class)->clearPictures();
        app(ChatManager::class)->clear();
    }

    /**
     * Get the reported player and a copy of the text. A player can only report
     * what the player can read.
     *
     * @return array
     */
    protected function find(User $reporter, $type, $target)
    {
        if ($type === 'message') {
            $message = Message::with('sender')
                ->where('recipient_id', $reporter->id)
                ->whereNotNull('sender_id')
                ->findOrFail($target);

            return [$message->sender, $message->message, $message->id];
        }

        if ($type === 'chat') {
            $message = AllianceMessage::with('user')
                ->where('alliance_id', $reporter->alliance_id ?: 0)
                ->whereNotNull('user_id')
                ->whereNull('event')
                ->findOrFail($target);

            return [$message->user, $message->message, $message->id];
        }

        if ($type === 'global') {
            return Universe::inMain(function () use ($target) {
                $message = ChatMessage::with('user')->findOrFail($target);

                return [$message->user, $message->message, $message->id];
            });
        }

        if ($type === 'post') {
            return Universe::inMain(function () use ($reporter, $target) {
                $post = ForumPost::with(['user', 'topic.category'])->whereNotNull('user_id')->findOrFail($target);

                abort_unless($post->topic->category->allows(User::findOrFail($reporter->id), 'read'), 404);

                return [$post->user, $post->body, $post->id];
            });
        }

        return [User::where('username', $target)->firstOrFail(), null, null];
    }

    protected function write(User $user, $text)
    {
        $message = Message::create(['recipient_id' => $user->id, 'message' => $text]);

        $user->notify(new MessageSended($message->id));
    }

    protected function fail($error)
    {
        throw ValidationException::withMessages(['reason' => trans("messages.report.error.{$error}")]);
    }
}
