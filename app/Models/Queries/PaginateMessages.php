<?php

namespace App\Models\Queries;

trait PaginateMessages
{
    /**
     * Paginate the messages.
     *
     * @param string|null $type    The messages of the players or of the missions
     * @param int         $perPage
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\App\Models\Message[]
     */
    public function paginateMessages($type = null, $perPage = 5)
    {
        return $this->messages()
            ->with('sender', 'mission.resources')
            ->when($type === 'player', fn ($query) => $query->whereNotNull('sender_id'))
            ->when($type === 'mission', fn ($query) => $query->whereNotNull('mission_id'))
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($perPage);
    }
}
