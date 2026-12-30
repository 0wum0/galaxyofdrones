<?php

namespace App\Http\Controllers\Api;

use App\Game\AchievementManager;
use App\Game\CampaignManager;
use App\Game\CouncilManager;
use App\Game\EventManager;
use App\Game\InvasionManager;
use App\Game\LoginBonusManager;
use App\Game\NewcomerManager;
use App\Game\PassManager;
use App\Game\TaskManager;
use App\Game\TitanManager;
use App\Game\TournamentManager;
use App\Http\Controllers\Controller;
use App\Models\UserActivity;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(
        protected TaskManager $manager,
        protected AchievementManager $achievementManager,
        protected EventManager $eventManager,
    ) {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the introduction and the tasks in json format.
     *
     * @return array
     */
    public function index()
    {
        $user = auth()->user()->fresh();
        $state = $this->manager->state($user);
        $achievements = $this->achievementManager->state($user);

        $state['claimable_count'] += count(array_filter(array_column($achievements, 'is_claimable')));

        return $state + [
            'achievements' => $achievements,
            'campaign' => app(CampaignManager::class)->summary($user),
            'tournament' => app(TournamentManager::class)->summary($user),
            'pass' => app(PassManager::class)->summary($user),
            'title' => $user->title,
            'menu' => app(NewcomerManager::class)->state($user),
            'events' => array_values(array_filter([
                app(InvasionManager::class)->event(),
                app(CouncilManager::class)->event(),
                app(TitanManager::class)->event(),
                ...$this->eventManager->state(),
            ])),
        ];
    }

    /**
     * Claim the reward of the introduction step.
     *
     * @return array
     */
    public function claimTutorial()
    {
        $this->manager->claimTutorial(auth()->user());

        return $this->index();
    }

    /**
     * The player has seen the whole menu.
     *
     * @return array
     */
    public function finishTour()
    {
        $user = auth()->user();

        if (! UserActivity::where('user_id', $user->id)->where('type', TaskManager::TOUR)->exists()) {
            $this->manager->track($user, TaskManager::TOUR);
        }

        return $this->index();
    }

    /**
     * The player has read what is new in the menu.
     *
     * @return array
     */
    public function seeMenu(Request $request)
    {
        $data = $request->validate(['keys' => 'required|array|max:50', 'keys.*' => 'string']);

        app(NewcomerManager::class)->see(auth()->user()->fresh(), $data['keys']);

        return $this->index();
    }

    /**
     * The player wants the whole menu.
     *
     * @return array
     */
    public function openMenu()
    {
        app(NewcomerManager::class)->open(auth()->user()->fresh());

        return $this->index();
    }

    /**
     * Claim the reward of an achievement.
     *
     * @return array
     */
    public function claimAchievement($type)
    {
        $this->achievementManager->claim(auth()->user(), $type);

        return $this->index();
    }

    /**
     * Choose the title.
     *
     * @return array
     */
    public function updateTitle(Request $request)
    {
        $data = $request->validate(['title' => 'nullable|string|max:30']);

        $this->achievementManager->choose(auth()->user(), $data['title'] ?? null);

        return $this->index();
    }

    /**
     * Claim the login bonus.
     *
     * @return array
     */
    public function claimLogin()
    {
        app(LoginBonusManager::class)->claim(auth()->user());

        return $this->index();
    }

    /**
     * Claim the reward of a daily task.
     *
     * @return array
     */
    public function claimDaily($id)
    {
        $this->manager->claimDaily(auth()->user(), (int) $id);

        return $this->index();
    }
}
