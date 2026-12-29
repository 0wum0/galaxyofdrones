<?php

namespace App\Http\Controllers\Api;

use App\Game\ModerationManager;
use App\Game\WatchManager;
use App\Http\Controllers\Controller;
use App\Models\CheatCase;
use App\Models\Report;
use App\Models\TeamLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The team decides about the reports in the game.
 */
class TeamController extends Controller
{
    /**
     * A moderator can not block anybody for a long time.
     */
    const MODERATOR_ACTIONS = ['dismiss', 'warn', 'ban_1', 'ban_3'];

    /**
     * Constructor.
     */
    public function __construct(protected ModerationManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
        $this->middleware(function (Request $request, $next) {
            abort_unless($request->user()->isTeam(), 403);

            return $next($request);
        });
    }

    /**
     * Show the open reports of every player.
     */
    public function index(Request $request)
    {
        $member = $request->user();

        return [
            'actions' => $this->actions($member),
            'reports' => $this->manager->open()->map(fn ($reports) => [
                'username' => $reports->first()->user->username,
                'can_decide' => $this->canDecide($member, $reports->first()->user),
                'items' => $reports->map(fn (Report $report) => [
                    'id' => $report->id,
                    'type' => $report->type,
                    'reason' => $report->reason,
                    'text' => $report->text,
                    'content' => $report->content,
                    'created_at' => $report->created_at->toDateTimeString(),
                ])->values(),
            ])->values(),
        ];
    }

    /**
     * Decide about the reports of a player.
     */
    public function update(Request $request, $username)
    {
        $member = $request->user();
        $user = User::where('username', $username)->firstOrFail();

        abort_unless($this->canDecide($member, $user), 403);

        $data = $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'integer',
            'action' => ['required', Rule::in($this->actions($member))],
            'note' => 'nullable|string|max:255',
        ]);

        if ($this->manager->close($user, $data['ids'], $data['action'], $data['note'] ?? null, $member)) {
            TeamLog::write($member, 'report', "{$user->username}: {$data['action']}");
        }

        return $this->index($request);
    }

    /**
     * Show the players who could cheat.
     */
    public function watch(Request $request, WatchManager $watchManager)
    {
        $member = $request->user();

        abort_unless($member->isTeamAdmin(), 403);

        return [
            'cases' => $watchManager->cases()->map(fn (CheatCase $case) => [
                'id' => $case->id,
                'username' => $case->user->username,
                'avatar' => $case->user->avatar(),
                'score' => $case->score,
                'level' => WatchManager::level($case->score),
                'is_watched' => $case->status === CheatCase::WATCHED,
                'can_decide' => $this->canDecide($member, $case->user),
                'signals' => $case->signals->sortByDesc(fn ($signal) => $watchManager->points($signal))->map(fn ($signal) => [
                    'id' => $signal->id,
                    'text' => $watchManager->describe($signal),
                    'points' => (int) round($watchManager->points($signal)),
                    'updated_at' => $signal->updated_at->toDateTimeString(),
                ])->values(),
            ]),
        ];
    }

    /**
     * Decide about a player who could cheat.
     */
    public function decide(Request $request, WatchManager $watchManager, CheatCase $case)
    {
        $member = $request->user();

        abort_unless($member->isTeamAdmin() && $this->canDecide($member, $case->user), 403);

        $data = $request->validate([
            'action' => ['required', Rule::in(['watch', ...array_keys(ModerationManager::ACTIONS)])],
            'note' => 'nullable|string|max:255',
        ]);

        $watchManager->decide($case, $member, $data['action'], $data['note'] ?? null);

        return $this->watch($request, $watchManager);
    }

    protected function actions(User $member)
    {
        return $member->isTeamAdmin() ? array_keys(ModerationManager::ACTIONS) : static::MODERATOR_ACTIONS;
    }

    /**
     * Only the administrator decides about the team.
     */
    protected function canDecide(User $member, User $user)
    {
        return ! $user->is($member) && ! $user->isAdmin() && (! $user->isTeam() || $member->isAdmin());
    }
}
