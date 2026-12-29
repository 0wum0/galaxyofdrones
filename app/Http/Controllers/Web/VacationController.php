<?php

namespace App\Http\Controllers\Web;

use App\Game\VacationManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class VacationController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected VacationManager $manager)
    {
        $this->middleware('auth');
        $this->middleware('verified');
        $this->middleware('throttle:20,1,vacation');
    }

    /**
     * Show the page during the vacation.
     */
    public function show(Request $request)
    {
        $user = $request->user();

        if (! $user->isOnVacation()) {
            return redirect()->route('home');
        }

        return view('vacation.show', [
            'until' => $this->manager->format($user->vacation_until),
            'returnsAt' => $this->manager->returnsAt($user),
            'returnsAtText' => $this->manager->format($this->manager->returnsAt($user)),
        ]);
    }

    /**
     * Start the vacation.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'days' => 'required|integer|min:'.config('game.vacation.min_days').'|max:'.config('game.vacation.max_days'),
        ]);

        $this->manager->start($request->user(), (int) $data['days']);

        return response()->json(['url' => route('vacation')]);
    }

    /**
     * End the vacation.
     */
    public function destroy(Request $request)
    {
        // Too early or already over, the game shows what is right.
        $this->manager->stop($request->user());

        return redirect()->route('home');
    }
}
