<?php

namespace App\Models\Queries;

trait PaginatePvpUsers
{
    /**
     * Paginate the PvP users.
     *
     * @param int $perPage
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\App\Models\Rank[]
     */
    public static function paginatePvpUsers($perPage = 10)
    {
        return static::join('users', 'ranks.user_id', '=', 'users.id')
            ->leftJoin('alliances', 'alliances.id', '=', 'users.alliance_id')
            ->select(['ranks.*', 'users.username', 'users.is_bot', 'users.title', 'users.experience', 'alliances.tag as alliance_tag'])
            ->orderBy('ranks.winning_battle_count', 'desc')
            ->paginate($perPage);
    }
}
