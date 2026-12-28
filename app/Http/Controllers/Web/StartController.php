<?php

namespace App\Http\Controllers\Web;

use App\Game\ShieldManager;
use App\Http\Controllers\Controller;
use App\Models\Planet;
use App\Models\Resource;
use App\Models\Shield;
use App\Models\Unit;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class StartController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('verified');
        $this->middleware('recruit');
    }

    /**
     * Show the start page.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $count = Planet::starter()->count();

        return view('start.index', compact('count'));
    }

    /**
     * Store the player start.
     *
     * @throws \Exception|\Throwable
     *
     * @return \Illuminate\Http\Response
     */
    public function store(ShieldManager $manager)
    {
        $capital = Planet::findFreeCapital();

        /** @var \App\Models\User $user */
        $user = auth()->user();

        if (! $capital || ! $user->canOccupy($capital)) {
            return back();
        }

        DB::transaction(function () use ($manager, $capital, $user) {
            $user->occupy($capital);

            $user->update([
                'capital_id' => $capital->id,
                'current_id' => $capital->id,
                'started_at' => Carbon::now(),
            ]);

            // An administrator may already have given something to the player.
            foreach (['resources' => Resource::class, 'units' => Unit::class] as $relation => $model) {
                $unlocked = $model::where('is_unlocked', true)->pluck('id');
                $existing = $user->{$relation}()->get()->modelKeys();

                $user->{$relation}()->attach($unlocked->diff($existing), [
                    'is_researched' => true,
                    'quantity' => 0,
                ]);

                foreach ($unlocked->intersect($existing) as $id) {
                    $user->{$relation}()->updateExistingPivot($id, ['is_researched' => true]);
                }
            }

            $manager->create(
                $capital, config('game.shield.start_expiration_time')
            );
        });

        return redirect()->route('home');
    }
}
