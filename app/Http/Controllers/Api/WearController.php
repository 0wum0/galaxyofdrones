<?php

namespace App\Http\Controllers\Api;

use App\Game\CompletionManager;
use App\Game\WearCommand;
use App\Game\WearDefense;
use App\Game\WearManager;
use App\Game\WearState;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateWear;
use App\Models\Building;
use App\Models\Grid;
use App\Models\Planet;
use Illuminate\Http\Request;

/**
 * The game on the smartwatch.
 */
class WearController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->middleware('throttle:10,1,wear-code')->only('code');
        $this->middleware('throttle:60,1,wear-token')->only('token');
        $this->middleware('auth:api')->except('code', 'token');
        $this->middleware('verified')->except('code', 'token', 'destroy');
        $this->middleware('player')->except('code', 'token', 'destroy');
    }

    /**
     * Get a code which the player types in the game.
     *
     * @return array
     */
    public function code(Request $request, WearManager $manager)
    {
        $data = $request->validate(['name' => 'required|string|max:60']);

        return $manager->code($data['name']);
    }

    /**
     * Has the player typed the code?
     *
     * @return array
     */
    public function token(Request $request, WearManager $manager)
    {
        $data = $request->validate(['code' => 'required|string|max:20', 'secret' => 'required|string|max:100']);

        return ['token' => $manager->token($data['code'], $data['secret'])];
    }

    /**
     * @return array
     */
    public function index(Request $request, CompletionManager $completionManager, WearState $state)
    {
        // Without an open game nobody else finishes the buildings in time.
        $completionManager->finishExpired(25);

        return $state->state($request->user()->fresh());
    }

    /**
     * @return array
     */
    public function planet(Request $request, WearState $state, Planet $planet)
    {
        abort_unless($planet->user_id == $request->user()->id, 403);

        return $state->planet($request->user(), $planet);
    }

    /**
     * What helps against the attack?
     *
     * @return array
     */
    public function threat(Request $request, WearDefense $defense, $fleet)
    {
        return $defense->state($request->user()->fresh(), $fleet);
    }

    /**
     * Send the ships against the attack.
     *
     * @return \Illuminate\Http\Response
     */
    public function defend(Request $request, WearDefense $defense, $fleet)
    {
        $defense->defend($request->user(), $fleet);

        return response()->noContent();
    }

    /**
     * Bring the ships to safety.
     *
     * @return \Illuminate\Http\Response
     */
    public function save(Request $request, WearDefense $defense, $fleet)
    {
        $data = $request->validate(['planet_id' => 'nullable|integer']);

        $defense->save($request->user(), $fleet, $data['planet_id'] ?? null);

        return response()->noContent();
    }

    /**
     * Bring the saved ships home.
     *
     * @return \Illuminate\Http\Response
     */
    public function comeBack(Request $request, WearDefense $defense, $rescue)
    {
        $defense->comeBack($request->user(), $rescue);

        return response()->noContent();
    }

    /**
     * @return array
     */
    public function battles(Request $request, WearCommand $command)
    {
        return ['battles' => $command->battles($request->user()->fresh())];
    }

    /**
     * The places which build drones.
     *
     * @return array
     */
    public function yards(Request $request, WearCommand $command)
    {
        return ['yards' => $command->yards($request->user())];
    }

    /**
     * @return array
     */
    public function yard(WearCommand $command, Grid $grid)
    {
        $this->authorize('friendly', $grid->planet);
        $this->authorize('building', [$grid->building, Building::TYPE_TRAINER]);

        return $command->yard($grid);
    }

    /**
     * @return array
     */
    public function technologies(Request $request, WearCommand $command)
    {
        return ['technologies' => $command->technologies($request->user()->fresh())];
    }

    /**
     * Save where the messages for the watch have to go.
     *
     * @return \Illuminate\Http\Response
     */
    public function push(Request $request, PushController $controller)
    {
        $response = $controller->update($request);

        $request->attributes->get(AuthenticateWear::DEVICE)?->update(['push_hash' => hash('sha256', $request->input('endpoint'))]);

        return $response;
    }

    /**
     * Disconnect this watch.
     *
     * @return \Illuminate\Http\Response
     */
    public function destroy(Request $request)
    {
        $request->attributes->get(AuthenticateWear::DEVICE)?->delete();

        return response()->noContent();
    }
}
