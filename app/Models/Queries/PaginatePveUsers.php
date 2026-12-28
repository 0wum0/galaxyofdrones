<?php

namespace App\Models\Queries;

trait PaginatePveUsers
{
    /**
     * Paginate the PvE users.
     *
     * @param int $perPage
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\App\Models\Rank[]
     */
    public static function paginatePveUsers($perPage = 10)
    {
        return static::join('users', 'ranks.user_id', '=', 'users.id')
            ->leftJoin('alliances', 'alliances.id', '=', 'users.alliance_id')
            ->select(['ranks.*', 'users.username', 'users.is_bot', 'users.title', 'users.experience', 'alliances.tag as alliance_tag'])
            ->orderBy('users.experience', 'desc')
            ->paginate($perPage);
    }
}
