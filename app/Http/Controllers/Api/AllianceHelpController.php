<?php

namespace App\Http\Controllers\Api;

use App\Game\AidManager;
use App\Game\MegastructureManager;
use App\Game\StationManager;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The members of an alliance help each other. Every answer is the new state.
 */
class AllianceHelpController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected AidManager $aidManager, protected StationManager $stationManager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
        $this->middleware(function (Request $request, $next) {
            abort_unless($request->user()->alliance_id, 403);

            return $next($request);
        });
    }

    /**
     * Show the bank, the wishes and what the members have given.
     */
    public function aid(Request $request)
    {
        return $this->aidManager->state($request->user()->fresh());
    }

    /**
     * Give energy to a member.
     */
    public function send(Request $request)
    {
        $this->aidManager->send($request->user(), $this->member($request), $this->energy($request));

        return $this->aid($request);
    }

    public function deposit(Request $request)
    {
        $this->aidManager->deposit($request->user(), $this->energy($request));

        return $this->aid($request);
    }

    /**
     * Give energy of the bank to a member or to a megastructure.
     */
    public function payout(Request $request)
    {
        $data = $request->validate(['type' => ['nullable', Rule::in(array_keys(MegastructureManager::TYPES))]]);

        empty($data['type'])
            ? $this->aidManager->payout($request->user(), $this->member($request), $this->energy($request))
            : $this->aidManager->works($request->user(), $data['type'], $this->energy($request));

        return $this->aid($request);
    }

    public function alert(Request $request)
    {
        $this->aidManager->alert($request->user());

        return $this->aid($request);
    }

    public function wish(Request $request)
    {
        $data = $request->validate(['text' => 'nullable|string|max:200']);
        $this->aidManager->wish($request->user(), $this->energy($request), $data['text'] ?? null);

        return $this->aid($request);
    }

    public function unwish(Request $request)
    {
        $this->aidManager->unwish($request->user());

        return $this->aid($request);
    }

    public function notice(Request $request)
    {
        $data = $request->validate(['text' => 'nullable|string|max:500']);
        $this->aidManager->notice($request->user(), $data['text'] ?? null);

        return $this->aid($request);
    }

    public function circular(Request $request)
    {
        $data = $request->validate(['text' => 'required|string|max:1500']);
        $this->aidManager->circular($request->user(), $data['text']);

        return $this->aid($request);
    }

    /**
     * Show the planets of the members, their guards and the attacks on them.
     */
    public function defense(Request $request)
    {
        return $this->stationManager->state($request->user()->fresh());
    }

    /**
     * Show the own ships which can protect the planet.
     */
    public function hangars(Request $request, $planet)
    {
        $user = $request->user()->fresh();

        return ['planets' => $this->stationManager->hangars($user, $this->stationManager->planet($user, $planet))];
    }

    /**
     * Station a fleet at the planet of an ally.
     */
    public function station(Request $request, $planet)
    {
        $data = $request->validate([
            'planet_id' => 'required|integer',
            'quantity' => 'required|array',
            'quantity.*' => 'nullable|integer|min:0|max:4000000000',
        ]);

        $this->stationManager->send(
            $request->user(), $planet, $data['planet_id'], collect($data['quantity'])->map(fn ($quantity) => (int) $quantity)->filter()
        );

        return $this->defense($request);
    }

    public function recall(Request $request, $fleet)
    {
        $this->stationManager->recall($request->user(), $fleet);

        return $this->defense($request);
    }

    public function shield(Request $request, $planet)
    {
        $this->stationManager->shield($request->user(), $planet);

        return $this->defense($request);
    }

    public function call(Request $request, $movement)
    {
        $this->stationManager->call($request->user(), $movement);

        return $this->defense($request);
    }

    protected function energy(Request $request)
    {
        return (int) $request->validate(['energy' => 'required|integer|min:1|max:1000000000'])['energy'];
    }

    protected function member(Request $request)
    {
        $data = $request->validate(['username' => 'required|string']);

        return User::where('alliance_id', $request->user()->alliance_id)->where('username', $data['username'])->firstOrFail();
    }
}
