<?php

namespace App\Http\Controllers\Web;

use App\Game\ReturnManager;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Universe;

/**
 * The link in the email. The signature replaces the login.
 */
class ReturnController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected ReturnManager $manager)
    {
        $this->middleware('signed');
        $this->middleware('throttle:30,1,return');
    }

    /**
     * Some mail programs open every link, so nothing happens here.
     */
    public function show()
    {
        return view('return.stop', ['isDone' => false]);
    }

    /**
     * No emails anymore.
     */
    public function store($user)
    {
        Universe::inMain(function () use ($user) {
            if ($user = User::find($user)) {
                $this->manager->answer($user, false);
            }
        });

        return view('return.stop', ['isDone' => true]);
    }
}
