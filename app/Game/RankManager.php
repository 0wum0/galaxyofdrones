<?php

namespace App\Game;

use App\Models\Rank;
use App\Models\RankDay;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The ranking of the players and how it has changed.
 */
class RankManager
{
    /**
     * The rankings with the column which decides.
     */
    const BOARDS = [
        'pve' => 'users.experience',
        'pvp' => 'ranks.winning_battle_count',
        'planet' => 'ranks.planet_count',
        'online' => 'users.experience',
    ];

    const KEEP_DAYS = 90;

    /**
     * Only these players are compared, null for all.
     *
     * @var int[]|null
     */
    protected $ids;

    /**
     * Compare only the player and the friends.
     */
    public function onlyFriends(User $user)
    {
        $this->ids = [...app(FriendManager::class)->ids($user->id), $user->id];

        return $this;
    }

    /**
     * Get one page of a ranking with the own place.
     *
     * @return array
     */
    public function page($board, User $user, $perPage = 10)
    {
        $page = $this->query($board)->paginate($perPage);
        $before = $this->before($board, $page->getCollection()->pluck('user_id')->all());
        $from = (int) $page->firstItem();
        $column = str_replace(['users.', 'ranks.'], '', static::BOARDS[$board]);

        $page->setCollection($page->getCollection()->values()->map(
            fn (Rank $rank, $i) => ['place' => $from + $i] + $this->item($rank, $column, $before->get($rank->user_id))
        ));

        $best = $this->query($board)->first();

        return $page->toArray() + [
            'best' => $best ? $this->value($best, $column) : 0,
            'me' => $this->own($board, $user, $column),
            'online_count' => $this->query('online')->count(),
            'team' => $this->ids === null ? $this->team() : [],
        ];
    }

    /**
     * Get the people behind the game, the most important ones first.
     *
     * @return array
     */
    protected function team()
    {
        $ranks = User::teamRanks();
        $users = User::whereKey(array_keys($ranks))->get()->keyBy('id');

        return collect($ranks)
            ->map(fn ($rank, $id) => $users->get($id))
            ->filter()
            ->map(fn (User $user) => [
                'user_id' => $user->id,
                'username' => $user->username,
                'avatar' => $user->avatar(),
                'frame' => SkinManager::chosen($user, SkinManager::FRAME),
                'role' => $ranks[$user->id],
                'is_online' => static::isOnline($user),
            ])
            ->values()
            ->all();
    }

    /**
     * Get the place of a player, nobody has one before the first count.
     *
     * @return int|null
     */
    public function place($board, User $user)
    {
        $rank = $this->query($board)->where('ranks.user_id', $user->id)->first();

        if (! $rank) {
            return null;
        }

        $column = static::BOARDS[$board];
        $value = $column === 'users.experience' ? $user->experience : $rank->{str_replace('ranks.', '', $column)};

        return 1 + $this->query($board)->where(fn ($query) => $query
            ->where($column, '>', $value)
            ->orWhere(fn ($query) => $query->where($column, $value)->where(fn ($query) => $query
                ->where('users.experience', '>', $user->experience)
                ->orWhere(fn ($query) => $query->where('users.experience', $user->experience)->where('users.id', '<', $user->id)))))
            ->count();
    }

    /**
     * Is the player here, and may everybody see it?
     *
     * @return bool
     */
    public static function isOnline(User $user)
    {
        return ! $user->is_bot && $user->is_online_visible && app(PresenceManager::class)->isOnline($user);
    }

    /**
     * Remember the places of today.
     */
    public function remember()
    {
        $today = app(StatisticManager::class)->today();
        $rows = [];

        foreach (['pve', 'pvp', 'planet'] as $board) {
            foreach ($this->query($board)->addSelect('users.experience')->toBase()->get() as $i => $rank) {
                $rows[$rank->user_id]['experience'] = $rank->experience;
                $rows[$rank->user_id][$board] = $i + 1;
            }
        }

        foreach (array_chunk($rows, 200, true) as $chunk) {
            RankDay::upsert(
                collect($chunk)->map(fn ($row, $id) => $row + ['user_id' => $id, 'day' => $today->toDateString()])->values()->all(),
                ['user_id', 'day'], ['experience', 'pve', 'pvp', 'planet']
            );
        }

        RankDay::where('day', '<', $today->subDays(static::KEEP_DAYS)->toDateString())->delete();
    }

    protected function query($board)
    {
        return Rank::query()
            ->join('users', 'ranks.user_id', '=', 'users.id')
            ->select('ranks.*')
            ->with('user.alliance')
            ->when($this->ids !== null, fn ($query) => $query->whereIn('ranks.user_id', $this->ids))
            ->when($board === 'online', fn ($query) => $query
                ->where('users.is_bot', false)
                ->where('users.is_online_visible', true)
                ->where('users.seen_at', '>', Carbon::now()->subSeconds(PresenceManager::ONLINE)))
            ->orderByDesc(static::BOARDS[$board])
            ->orderByDesc('users.experience')
            ->orderBy('users.id');
    }

    /**
     * Get the last places before today.
     *
     * @return Collection
     */
    protected function before($board, array $ids)
    {
        $day = RankDay::where('day', '<', app(StatisticManager::class)->today()->toDateString())->max('day');

        // The places of the last days are the ones among all players.
        return $day && $board !== 'online' && $ids && $this->ids === null
            ? RankDay::where('day', $day)->whereIn('user_id', $ids)->pluck($board, 'user_id')
            : collect();
    }

    protected function own($board, User $user, $column)
    {
        $place = $this->place($board, $user);

        return $place ? ['place' => $place] + $this->item(
            Rank::with('user.alliance')->where('user_id', $user->id)->first(), $column, $this->before($board, [$user->id])->get($user->id)
        ) : null;
    }

    protected function value(Rank $rank, $column)
    {
        return (int) ($column === 'experience' ? $rank->user->experience : $rank->{$column});
    }

    protected function item(Rank $rank, $column, $before)
    {
        $user = $rank->user;
        $battles = $rank->winning_battle_count + $rank->losing_battle_count;

        return [
            'id' => $rank->id,
            'user_id' => $user->id,
            'username' => $user->username,
            'avatar' => $user->avatar(),
            'frame' => SkinManager::chosen($user, SkinManager::FRAME),
            'level' => $user->level,
            'alliance' => $user->alliance?->tag,
            'title' => AchievementManager::title($user->title),
            'role' => $user->teamRank(),
            'is_bot' => $user->isVisibleBot(),
            'is_online' => static::isOnline($user),
            'before' => $before,
            'value' => $this->value($rank, $column),
            'experience' => $user->experience,
            'mission_count' => $rank->mission_count,
            'expedition_count' => $rank->expedition_count,
            'planet_count' => $rank->planet_count,
            'winning_battle_count' => $rank->winning_battle_count,
            'losing_battle_count' => $rank->losing_battle_count,
            'win_rate' => $battles ? (int) round($rank->winning_battle_count / $battles * 100) : null,
        ];
    }
}
