<?php

namespace App\Http\Controllers\Api;

use App\Game\AnnouncementManager;
use App\Game\AwayManager;
use App\Game\CelebrationManager;
use App\Game\ChatManager;
use App\Game\CompletionManager;
use App\Game\FleetManager;
use App\Game\ForumManager;
use App\Game\FriendManager;
use App\Game\ModerationManager;
use App\Game\PresenceManager;
use App\Game\StatisticManager;
use App\Game\TicketManager;
use App\Game\VoiceManager;
use App\Game\WatchManager;
use App\Http\Controllers\Controller;
use App\Models\CheatCase;
use App\Models\News;
use App\Models\User;
use App\Support\Universe;

class SyncController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Finish the expired items and show the current versions in json format.
     *
     * @return mixed|\Illuminate\Http\JsonResponse
     */
    public function index(CompletionManager $manager, VoiceManager $voiceManager, CelebrationManager $celebrationManager, StatisticManager $statisticManager, AwayManager $awayManager)
    {
        $manager->finishExpired(25);

        $user = auth()->user()->fresh();

        $statisticManager->visit($user);
        $awayManager->touch($user);
        app(PresenceManager::class)->touch($user, (string) request()->userAgent());
        app(WatchManager::class)->trace($user, request()->ip(), (string) request()->userAgent());

        return [
            'user' => [
                'id' => $user->id,
                'version' => (int) $user->sync_version,
            ],
            'planet' => [
                'id' => $user->current_id,
                'version' => (int) $user->current->sync_version,
            ],
            'news' => (int) News::max('id'),
            'forum' => $this->forum($user->id),
            'chat' => app(ChatManager::class)->note($user),
            'fleets' => app(FleetManager::class)->note($user),
            'voice' => $voiceManager->get($user),
            'is_away' => (bool) $user->away_since,
            'announcement' => app(AnnouncementManager::class)->unseen($user),
            'celebrations' => $celebrationManager->get($user),
            'next' => $manager->secondsUntilNext(),
        ];
    }

    /**
     * Count what is new in the forum and in the support. Both belong to the
     * main game.
     *
     * @return array
     */
    protected function forum($userId)
    {
        return Universe::inMain(function () use ($userId) {
            $user = User::find($userId);

            return $user ? [
                'friends' => app(FriendManager::class)->note($user),
                'unread' => app(ForumManager::class)->unreadCount($user),
                'support' => app(TicketManager::class)->unreadCount($user),
                'team' => $user->isTeam()
                    ? app(TicketManager::class)->openCount($user) + app(ModerationManager::class)->openCount()
                        + ($user->isTeamAdmin() ? app(WatchManager::class)->openCount() : 0)
                    : 0,
                // The team sees at once who is suspicious.
                'watch' => $user->isTeamAdmin() ? app(WatchManager::class)->cases((int) config('game.watch.limit'))
                    ->where('status', CheatCase::OPEN)
                    ->take(3)
                    ->map(fn (CheatCase $case) => ['key' => "{$case->id}-{$case->told_at?->timestamp}", 'username' => $case->user->username, 'score' => $case->score])
                    ->values() : [],
            ] : ['unread' => 0, 'support' => 0, 'team' => 0, 'watch' => []];
        });
    }
}
