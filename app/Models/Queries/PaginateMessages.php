<?php

namespace App\Models\Queries;

use App\Game\MailboxManager;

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
    public function paginateMessages($type = null, $perPage = 10)
    {
        return $this->messages()
            ->with('sender', 'mission.resources', 'announcement')
            ->when($type === 'player', fn ($query) => $query->whereNotNull('sender_id'))
            ->when($type === 'mission', fn ($query) => $query->whereNotNull('mission_id'))
            ->when($type === 'system', fn ($query) => $query->whereNull('sender_id')->whereNull('mission_id')
                ->where(fn ($query) => $query->whereNull('type')->orWhere('type', '!=', MailboxManager::TYPE_SPY)))
            ->when($type === 'spy', fn ($query) => $query->where('type', MailboxManager::TYPE_SPY))
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($perPage);
    }
}
