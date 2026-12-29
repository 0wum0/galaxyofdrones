<?php

namespace App\Http\Controllers\Web;

use App\Game\BattleShareManager;
use App\Game\ReferralManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class BattleShareController extends Controller
{
    /**
     * Show the shared battle, also to guests.
     *
     * @return \Illuminate\Http\Response
     */
    public function show(Request $request, BattleShareManager $manager, ReferralManager $referralManager, $token)
    {
        $share = $manager->find($token);

        if (! $share) {
            return response()->view('battle.missing', [], 404);
        }

        $viewer = $request->user();
        $recruiter = $viewer ? null : $referralManager->recruiter($share->user->username);

        $manager->visit($share, $viewer, $request->userAgent());

        return response()->view('battle.show', [
            'share' => $share,
            'battle' => $manager->battle($share, ! $viewer),
            'isWon' => $manager->isWon($share),
            'registerUrl' => $recruiter ? route('invite', $recruiter->username) : route('register'),
            'hasGift' => $recruiter && $referralManager->hasRoom($recruiter),
        ])->header('X-Robots-Tag', 'noindex')->header('Cache-Control', 'no-store, private');
    }
}
