<?php

namespace App\Http\Controllers\Web;

use App\Game\ReferralManager;
use App\Game\StartManager;
use App\Http\Controllers\Controller;
use App\Models\Planet;
use App\Models\Shield;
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
    public function store(StartManager $manager, ReferralManager $referralManager)
    {
        /** @var \App\Models\User $user */
        $user = auth()->user();
        $capital = Planet::findFreeCapital($referralManager->inviterId($user));

        if (! $capital || ! $user->canOccupy($capital)) {
            return back();
        }

        DB::transaction(function () use ($manager, $capital, $user) {
            $manager->start($user, $capital);
        });

        return redirect()->route('home');
    }
}
