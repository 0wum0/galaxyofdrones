<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\AppleApp;

class AppleController extends Controller
{
    /**
     * Tell Apple that the app belongs to this address.
     */
    public function links()
    {
        abort_unless(AppleApp::isReady(), 404);

        $app = config('game.apple.team').'.'.config('game.apple.bundle');

        return response()->json([
            'applinks' => ['details' => [[
                'appIDs' => [$app],
                // The administrator works in the browser, and Apple brings its own messages.
                'components' => [['/' => '/admin*', 'exclude' => true], ['/' => '/shop/meldung/*', 'exclude' => true], ['/' => '*']],
            ]]],
            'webcredentials' => ['apps' => [$app]],
        ], 200, [], JSON_UNESCAPED_SLASHES);
    }
}
