<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\AppleApp;
use Illuminate\Http\Request;

class AppleController extends Controller
{
    /**
     * The styles of the game with the pictures of the app.
     */
    public function styles(Request $request)
    {
        $response = response(AppleApp::styles(), 200, ['Content-Type' => 'text/css; charset=utf-8']);

        // The address has the version in it.
        $response->setEtag(md5($response->getContent()))->setPublic()->setMaxAge(604800);
        $response->isNotModified($request);

        return $response;
    }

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
