<?php

namespace App\Http\Controllers\Api;

use App\Events\UserUpdated;
use App\Game\PictureManager;
use App\Http\Controllers\Controller;
use App\Models\Alliance;
use App\Models\TeamLog;
use App\Models\User;
use App\Support\Universe;
use Illuminate\Http\Request;

class PictureController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected PictureManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Change the own picture. It belongs to the account of the main game.
     */
    public function avatar(Request $request)
    {
        $picture = $this->picture($request);

        return Universe::inMain(function () use ($request, $picture) {
            $user = User::findOrFail($request->user()->id);
            $this->manager->change($user, $picture);
            event(new UserUpdated($user->id));

            return ['avatar' => $user->avatar(), 'picture' => $user->avatar];
        });
    }

    /**
     * Change the logo of the own alliance.
     */
    public function logo(Request $request)
    {
        $user = $request->user();

        abort_unless($user->alliance_id && $user->alliance_role >= Alliance::ROLE_LEADER, 403);

        $this->manager->change($user->alliance, $this->picture($request));

        return ['logo' => $user->alliance->logo()];
    }

    /**
     * The team removes the picture of a player.
     */
    public function resetAvatar(Request $request, $username)
    {
        return Universe::inMain(function () use ($request, $username) {
            $member = $this->member($request);
            $user = User::where('username', $username)->firstOrFail();

            abort_if($user->isTeam() && ! $member->isAdmin(), 403);

            $this->manager->reset($user);
            TeamLog::write($member, 'picture', $user->username);
            event(new UserUpdated($user->id));
        });
    }

    /**
     * The team removes the logo of an alliance.
     */
    public function resetLogo(Request $request, Alliance $alliance)
    {
        $member = Universe::inMain(fn () => $this->member($request));

        $this->manager->reset($alliance);

        Universe::inMain(fn () => TeamLog::write($member, 'picture', $alliance->name));
    }

    protected function member(Request $request)
    {
        $member = User::findOrFail($request->user()->id);

        abort_unless($member->isTeam(), 403);

        return $member;
    }

    /**
     * Get the own file or the name of a picture of the game.
     */
    protected function picture(Request $request)
    {
        $data = $request->validate([
            'image' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:2048',
            'preset' => 'nullable|string|max:40',
        ], [
            'image.*' => trans('messages.picture.error.file'),
        ]);

        return $request->file('image') ?: ($data['preset'] ?? null);
    }
}
