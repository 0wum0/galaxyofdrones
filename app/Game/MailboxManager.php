<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\BattleLog;
use App\Models\Message;
use App\Models\User;
use App\Notifications\BattleLogCreated;
use App\Notifications\ExpeditionLogCreated;
use App\Notifications\MessageSended;
use App\Notifications\MissionLogCreated;
use App\Support\Universe;
use Illuminate\Support\Collection;

/**
 * Sorts everything in the mailbox into clear categories. What is new is known
 * from the notifications, they are deleted as soon as it is read.
 */
class MailboxManager
{
    const PLAYERS = 'players';
    const SYSTEM = 'system';
    const MISSIONS = 'missions';
    const ESPIONAGE = 'espionage';
    const BATTLES = 'battles';
    const EXPEDITIONS = 'expeditions';

    const CATEGORIES = [
        self::PLAYERS, self::SYSTEM, self::MISSIONS, self::ESPIONAGE, self::BATTLES, self::EXPEDITIONS,
    ];

    const PER_PAGE = 10;

    /**
     * The message with the pictures and buttons.
     */
    const TYPE_WELCOME = 'welcome';

    /**
     * What is new in the game, with all explanations.
     */
    const TYPE_NEWS = 'news';

    /**
     * What happened to a listening post of the player.
     */
    const TYPE_SPY = 'spy';

    /**
     * The key of the item in every notification.
     */
    const KEYS = [
        MessageSended::class => 'message_id',
        BattleLogCreated::class => 'battle_log_id',
        MissionLogCreated::class => 'mission_log_id',
        ExpeditionLogCreated::class => 'expedition_log_id',
    ];

    /**
     * Count the new items of every category.
     *
     * @return array
     */
    public function counts(User $user)
    {
        $counts = $this->news($user)->countBy('category');

        return collect(static::CATEGORIES)->mapWithKeys(fn ($category) => [$category => (int) $counts->get($category, 0)])->all();
    }

    /**
     * Mark the category as read and get the numbers of the new items.
     *
     * @param string|null $category all without it
     * @param string|null $type     only this kind of notification
     *
     * @return array
     */
    public function read(User $user, $category = null, $type = null)
    {
        $news = $this->news($user, true);

        // The items of the lost notifications do not exist anymore.
        $read = $news->filter(fn ($item) => ! $item['category']
            || ((! $category || $item['category'] === $category) && (! $type || $item['type'] === $type)));

        $this->forget($user, $read->pluck('id')->all());

        return $read->whereNotNull('category')->pluck('item_id')->all();
    }

    /**
     * Mark the messages of a player as read.
     */
    public function readFrom(User $user, User $sender)
    {
        $this->forget($user, $this->news($user)
            ->where('category', static::PLAYERS)
            ->where('sender_id', $sender->id)
            ->pluck('id')->all());
    }

    /**
     * Get the last message of every conversation.
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function conversations(User $user)
    {
        $partner = 'CASE WHEN sender_id = '.(int) $user->id.' THEN recipient_id ELSE sender_id END';

        $pages = Message::selectRaw("MAX(id) as last_id, {$partner} as partner_id")
            ->whereNotNull('sender_id')
            ->where(fn ($query) => $query->where('sender_id', $user->id)->orWhere('recipient_id', $user->id))
            ->groupByRaw($partner)
            ->orderByDesc('last_id')
            ->paginate(static::PER_PAGE);

        $messages = Message::whereKey($pages->pluck('last_id'))->get()->keyBy('id');
        $partners = User::whereKey($pages->pluck('partner_id'))->get()->keyBy('id');
        $news = $this->news($user)->where('category', static::PLAYERS)->countBy('sender_id');

        return $pages->setCollection($pages->getCollection()->map(function ($row) use ($user, $messages, $partners, $news) {
            $message = $messages[$row->last_id];
            $partner = $partners[$row->partner_id];

            return [
                'id' => $message->id,
                'username' => $partner->username,
                'avatar' => $partner->avatar(),
                'text' => mb_strimwidth(preg_replace('/\s+/u', ' ', $message->message), 0, 140, '…'),
                'is_own' => $message->sender_id === $user->id,
                'new_count' => (int) $news->get($partner->id, 0),
                'created_at' => $message->created_at->toDateTimeString(),
            ];
        }));
    }

    /**
     * Send the message for new players. It explains the game and shows the way.
     */
    public function welcome(User $user)
    {
        if ($user->is_bot || Universe::isSeason()) {
            return;
        }

        $message = Message::create([
            'recipient_id' => $user->id,
            'type' => static::TYPE_WELCOME,
            'message' => trans('messages.welcome.intro', ['name' => $user->username, 'title' => setting('title')]),
        ]);

        $user->notify(new MessageSended($message->id, false));
    }

    /**
     * Get the new items with their category.
     *
     * @param bool $hasLost also the ones whose item does not exist anymore
     *
     * @return Collection
     */
    protected function news(User $user, $hasLost = false)
    {
        $items = $user->notifications()->whereIn('type', array_keys(static::KEYS))->toBase()->get(['id', 'type', 'data'])
            ->map(fn ($item) => [
                'id' => $item->id,
                'type' => $item->type,
                'item_id' => (int) (json_decode($item->data, true)[static::KEYS[$item->type]] ?? 0),
            ]);

        $find = fn ($type, $query) => $items->where('type', $type)->pluck('item_id')->chunk(500)
            ->flatMap(fn ($ids) => $query->clone()->whereKey($ids)->get())->keyBy('id');

        $messages = $find(MessageSended::class, Message::select('id', 'sender_id', 'mission_id', 'type'));
        $battles = $find(BattleLogCreated::class, BattleLog::select('id', 'type'));

        return $items->map(function ($item) use ($messages, $battles) {
            $message = $item['type'] === MessageSended::class ? $messages->get($item['item_id']) : null;
            $battle = $item['type'] === BattleLogCreated::class ? $battles->get($item['item_id']) : null;

            return $item + [
                'sender_id' => $message?->sender_id,
                'category' => match ($item['type']) {
                    MessageSended::class => $message ? $this->categoryOf($message) : null,
                    BattleLogCreated::class => $battle ? ($battle->type == BattleLog::TYPE_SCOUT ? static::ESPIONAGE : static::BATTLES) : null,
                    MissionLogCreated::class => static::MISSIONS,
                    ExpeditionLogCreated::class => static::EXPEDITIONS,
                },
            ];
        })->when(! $hasLost, fn (Collection $items) => $items->whereNotNull('category'));
    }

    protected function categoryOf(Message $message)
    {
        if ($message->sender_id) {
            return static::PLAYERS;
        }

        if ($message->type === static::TYPE_SPY) {
            return static::ESPIONAGE;
        }

        return $message->mission_id ? static::MISSIONS : static::SYSTEM;
    }

    protected function forget(User $user, array $ids)
    {
        if ($ids) {
            foreach (array_chunk($ids, 500) as $chunk) {
                $user->notifications()->whereKey($chunk)->delete();
            }

            event(new UserUpdated($user->id));
        }
    }
}
